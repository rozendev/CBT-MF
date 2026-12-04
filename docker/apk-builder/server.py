#!/usr/bin/env python3
"""
Isolated Android APK Builder Sidecar Service for CBT-MF.

Security invariants:
1. Never accepts shell strings, arbitrary commands, or arbitrary paths.
   All subprocess calls use fixed argv lists (shell=False).
2. Holds zero database credentials, zero Redis credentials, and zero Docker socket access.
3. Only exposes fixed, parameter-constrained actions over internal Docker HTTP,
   authenticated via HMAC-SHA256 (timestamp + method + path + sha256(body)).
4. Confines all reads/writes to /work/.android-build (toolchain/signing state)
   and /var/www/html/writable/apk (output APK, validated icon uploads, job JSON).
"""

from __future__ import annotations

import collections
import datetime as dt
import hashlib
import hmac
import http.server
import json
import os
import re
import secrets
import socketserver
import subprocess
import sys
import threading
import time
import urllib.parse
from pathlib import Path
from typing import Any

HMAC_SKEW_SECONDS = 60
MAX_JSON_BODY = 16384
MAX_LOG_LINES = 80
MAX_JOB_FILES = 15

HEX32_RE = re.compile(r"^[a-f0-9]{32}$")
APP_NAME_RE = re.compile(r"^[A-Za-z0-9 _.\-()]{1,48}$")
ICON_FILE_RE = re.compile(r"^[a-f0-9]{32}\.(png|jpg|jpeg|webp)$")

WORK_ROOT = Path(os.environ.get("CBT_WORK_ROOT", "/work"))
BUILD_SCRIPT = WORK_ROOT / "scripts" / "android_build.py"
STATE_DIR = Path(os.environ.get("CBT_ANDROID_STATE_DIR", str(WORK_ROOT / ".android-build")))

APK_ROOT = Path(os.environ.get("CBT_APK_ROOT", "/var/www/html/writable/apk"))
ICONS_DIR = APK_ROOT / "icons"
JOBS_DIR = APK_ROOT / "jobs"
IPC_KEY_FILE = APK_ROOT / ".ipc_secret"
OUTPUT_APK = APK_ROOT / "cbt-kiosk.apk"

LISTEN_HOST = os.environ.get("APK_BUILDER_LISTEN_HOST", "0.0.0.0")
LISTEN_PORT = int(os.environ.get("APK_BUILDER_LISTEN_PORT", "8091"))

_BUILD_LOCK = threading.Lock()
_ACTIVE_JOB_ID: str | None = None


def utc_now_iso() -> str:
    return dt.datetime.now(dt.timezone.utc).replace(microsecond=0).isoformat().replace("+00:00", "Z")


def resolve_ipc_secret() -> str:
    env_secret = os.environ.get("APK_BUILDER_SECRET", "").strip()
    if len(env_secret) >= 32:
        return env_secret
    if IPC_KEY_FILE.is_file():
        raw = IPC_KEY_FILE.read_text(encoding="utf-8", errors="ignore").strip()
        if len(raw) >= 32:
            return raw
    raise RuntimeError("IPC secret for apk_builder is not initialized")


def verify_hmac(method: str, path: str, body: bytes, headers: Any) -> tuple[bool, str]:
    ts_raw = (headers.get("X-CBT-Timestamp") or "").strip()
    sig_raw = (headers.get("X-CBT-Signature") or "").strip().lower()
    if not ts_raw or not sig_raw or not re.fullmatch(r"\d+", ts_raw):
        return False, "Missing or invalid authentication headers."
    ts = int(ts_raw)
    if abs(time.time() - ts) > HMAC_SKEW_SECONDS:
        return False, "Request timestamp outside allowed skew."
    try:
        secret = resolve_ipc_secret()
    except RuntimeError as exc:
        return False, str(exc)
    body_hash = hashlib.sha256(body).hexdigest()
    canonical = f"{ts}\n{method.upper()}\n{path}\n{body_hash}".encode("utf-8")
    expected = hmac.new(secret.encode("utf-8"), canonical, hashlib.sha256).hexdigest()
    if not hmac.compare_digest(expected, sig_raw):
        return False, "Invalid HMAC signature."
    return True, ""


def current_apk_info() -> dict[str, Any] | None:
    if not OUTPUT_APK.is_file():
        return None
    st = OUTPUT_APK.stat()
    return {
        "filename": OUTPUT_APK.name,
        "size": st.st_size,
        "mtime": int(st.st_mtime),
    }


def toolchain_ready() -> bool:
    return (
        (STATE_DIR / "jdk" / "bin" / "java").is_file()
        and (STATE_DIR / "sdk" / "platforms").is_dir()
        and (STATE_DIR / "gradle").is_dir()
    )


def job_path(job_id: str) -> Path:
    if not HEX32_RE.fullmatch(job_id):
        raise ValueError("Invalid job_id")
    return JOBS_DIR / f"{job_id}.json"


def write_job(job: dict[str, Any]) -> None:
    JOBS_DIR.mkdir(parents=True, exist_ok=True)
    target = job_path(job["job_id"])
    tmp = target.with_suffix(".tmp")
    tmp.write_text(json.dumps(job, ensure_ascii=False, indent=2), encoding="utf-8")
    tmp.replace(target)


def read_job(job_id: str) -> dict[str, Any] | None:
    try:
        p = job_path(job_id)
    except ValueError:
        return None
    if not p.is_file():
        return None
    try:
        return json.loads(p.read_text(encoding="utf-8"))
    except (OSError, json.JSONDecodeError):
        return None


def prune_old_jobs() -> None:
    if not JOBS_DIR.is_dir():
        return
    files = sorted(JOBS_DIR.glob("*.json"), key=lambda p: p.stat().st_mtime, reverse=True)
    for old in files[MAX_JOB_FILES:]:
        try:
            old.unlink()
        except OSError:
            pass


def validate_icon_file(icon_name: str | None) -> str:
    if not icon_name or icon_name.strip().lower() == "default":
        return "default"
    clean = icon_name.strip()
    if not ICON_FILE_RE.fullmatch(clean):
        raise ValueError("Nama berkas ikon tidak valid.")
    base = ICONS_DIR.resolve()
    candidate = (ICONS_DIR / clean).resolve()
    if not candidate.is_relative_to(base) or not candidate.is_file():
        raise ValueError("Berkas ikon tidak ditemukan di direktori staging.")
    if candidate.stat().st_size > 2 * 1024 * 1024:
        raise ValueError("Ukuran ikon melebihi 2 MB.")
    header = candidate.read_bytes()[:12]
    is_png = header.startswith(b"\x89PNG\r\n\x1a\n")
    is_jpg = header.startswith(b"\xff\xd8\xff")
    is_webp = header[:4] == b"RIFF" and header[8:12] == b"WEBP"
    if not (is_png or is_jpg or is_webp):
        raise ValueError("Format ikon harus PNG, JPEG, atau WebP yang valid.")
    return str(candidate)


def _run_build_worker(job_id: str, app_name: str, icon_arg: str) -> None:
    global _ACTIVE_JOB_ID
    tail: collections.deque[str] = collections.deque(maxlen=MAX_LOG_LINES)
    job = read_job(job_id) or {
        "job_id": job_id,
        "status": "running",
        "stage": "starting",
        "app_name": app_name,
        "created_at": utc_now_iso(),
    }

    def flush(status: str, stage: str, error: str | None = None) -> None:
        job["status"] = status
        job["stage"] = stage
        job["updated_at"] = utc_now_iso()
        job["log_tail"] = list(tail)
        if error is not None:
            job["error"] = error
        if status in ("succeeded", "failed"):
            job["finished_at"] = utc_now_iso()
            job["apk"] = current_apk_info()
        write_job(job)

    try:
        if not BUILD_SCRIPT.is_file():
            raise RuntimeError("android_build.py tidak ditemukan pada mount read-only.")

        (STATE_DIR / ".android" / "cache").mkdir(parents=True, exist_ok=True)
        gradle_home = STATE_DIR / ".gradle"
        gradle_home.mkdir(parents=True, exist_ok=True)
        # Keep Gradle + Kotlin inside a single bounded JVM so container builds
        # do not OOM-kill on 4 GB VPS hosts (project gradle.properties defaults to -Xmx2g).
        (gradle_home / "gradle.properties").write_text(
            "org.gradle.jvmargs=-Xmx1152m -XX:MaxMetaspaceSize=384m -Dfile.encoding=UTF-8\n"
            "org.gradle.parallel=false\n"
            "org.gradle.workers.max=1\n"
            "kotlin.compiler.execution.strategy=in-process\n",
            encoding="utf-8",
        )

        env = {
            "PATH": os.environ.get("PATH", "/usr/local/bin:/usr/bin:/bin"),
            "HOME": str(STATE_DIR),
            "ANDROID_USER_HOME": str(STATE_DIR / ".android"),
            "ANDROID_SDK_HOME": str(STATE_DIR),
            "GRADLE_USER_HOME": str(gradle_home),
            "JAVA_TOOL_OPTIONS": f"-Duser.home={STATE_DIR}",
            "CBT_ANDROID_STATE_DIR": str(STATE_DIR),
            "KIOSK_APP_SECRET": os.environ.get("KIOSK_APP_SECRET", ""),
            "PYTHONUNBUFFERED": "1",
        }

        cmd = [
            sys.executable,
            str(BUILD_SCRIPT),
            "build",
            "--yes",
            "--name",
            app_name,
            "--icon",
            icon_arg,
            "--output",
            str(OUTPUT_APK),
        ]

        stage = "installing_toolchain" if not toolchain_ready() else "compiling_apk"
        flush("running", stage)

        proc = subprocess.Popen(
            cmd,
            stdout=subprocess.PIPE,
            stderr=subprocess.STDOUT,
            text=True,
            encoding="utf-8",
            errors="replace",
            env=env,
            cwd=str(WORK_ROOT),
        )
        last_flush = time.monotonic()
        assert proc.stdout is not None
        for raw_line in proc.stdout:
            line = raw_line.rstrip("\r\n")
            if not line:
                continue
            # Never leak secrets if any ever appeared
            if "KIOSK_APP_SECRET" in line:
                continue
            tail.append(line[:240])
            if "Memasang JDK" in line or "Memasang Android" in line or "Memasang Gradle" in line:
                stage = "installing_toolchain"
            elif ":app:compileReleaseKotlin" in line or "Welcome to Gradle" in line:
                stage = "compiling_apk"
            elif ":app:minifyReleaseWithR8" in line or ":app:packageRelease" in line:
                stage = "packaging_apk"
            elif "Verified using" in line or "APK rilis:" in line:
                stage = "verifying_apk"

            now = time.monotonic()
            if now - last_flush >= 1.5:
                flush("running", stage)
                last_flush = now

        rc = proc.wait()
        if rc != 0:
            last_err = tail[-1] if tail else f"Proses build keluar dengan kode {rc}."
            flush("failed", "failed", error=last_err)
        elif not OUTPUT_APK.is_file():
            flush("failed", "failed", error="Build selesai tetapi berkas APK tidak ditemukan.")
        else:
            flush("succeeded", "done")
    except Exception as exc:
        tail.append(f"Error: {exc}")
        flush("failed", "failed", error=str(exc))
    finally:
        # Remove one-off uploaded icon after build attempt
        if icon_arg != "default":
            try:
                Path(icon_arg).unlink(missing_ok=True)
            except OSError:
                pass
        prune_old_jobs()
        with _BUILD_LOCK:
            _ACTIVE_JOB_ID = None


class ApkBuilderHandler(http.server.BaseHTTPRequestHandler):
    server_version = "CBT-ApkBuilder/1.0"

    def log_message(self, fmt: str, *args: Any) -> None:
        sys.stdout.write(f"[apk-builder] {self.address_string()} - {fmt % args}\n")

    def _send_json(self, code: int, payload: dict[str, Any]) -> None:
        raw = json.dumps(payload, ensure_ascii=False).encode("utf-8")
        self.send_response(code)
        self.send_header("Content-Type", "application/json; charset=utf-8")
        self.send_header("Content-Length", str(len(raw)))
        self.send_header("Cache-Control", "no-store")
        self.end_headers()
        self.wfile.write(raw)

    def _read_body(self) -> bytes | None:
        length_raw = self.headers.get("Content-Length", "0").strip()
        if not re.fullmatch(r"\d+", length_raw):
            self._send_json(400, {"status": "error", "message": "Invalid Content-Length."})
            return None
        length = int(length_raw)
        if length > MAX_JSON_BODY:
            self._send_json(413, {"status": "error", "message": "Payload terlalu besar."})
            return None
        return self.rfile.read(length) if length > 0 else b""

    def do_GET(self) -> None:
        parsed = urllib.parse.urlsplit(self.path)
        path = parsed.path

        if path == "/internal-docker-health":
            self._send_json(200, {"status": "ok"})
            return

        ok, err = verify_hmac("GET", path, b"", self.headers)
        if not ok:
            self._send_json(401, {"status": "error", "message": err})
            return

        if path == "/v1/status":
            with _BUILD_LOCK:
                active_id = _ACTIVE_JOB_ID
            active_job = read_job(active_id) if active_id else None
            self._send_json(
                200,
                {
                    "status": "ok",
                    "toolchain_ready": toolchain_ready(),
                    "busy": active_id is not None,
                    "active_job": active_job,
                    "apk": current_apk_info(),
                },
            )
            return

        if path.startswith("/v1/jobs/"):
            job_id = path[len("/v1/jobs/") :]
            if not HEX32_RE.fullmatch(job_id):
                self._send_json(400, {"status": "error", "message": "job_id tidak valid."})
                return
            job = read_job(job_id)
            if job is None:
                self._send_json(404, {"status": "error", "message": "Job build tidak ditemukan."})
                return
            self._send_json(200, {"status": "ok", "job": job})
            return

        self._send_json(404, {"status": "error", "message": "Endpoint tidak ditemukan."})

    def do_POST(self) -> None:
        global _ACTIVE_JOB_ID
        parsed = urllib.parse.urlsplit(self.path)
        path = parsed.path

        body = self._read_body()
        if body is None:
            return

        ok, err = verify_hmac("POST", path, body, self.headers)
        if not ok:
            self._send_json(401, {"status": "error", "message": err})
            return

        if path != "/v1/build":
            self._send_json(404, {"status": "error", "message": "Endpoint tidak ditemukan."})
            return

        try:
            payload = json.loads(body.decode("utf-8")) if body else {}
            if not isinstance(payload, dict):
                raise ValueError("Payload harus berupa objek JSON.")
        except (UnicodeDecodeError, json.JSONDecodeError, ValueError) as exc:
            self._send_json(400, {"status": "error", "message": str(exc)})
            return

        app_name = str(payload.get("app_name") or "CBT-MF Kiosk").strip()
        if not APP_NAME_RE.fullmatch(app_name):
            self._send_json(
                422,
                {
                    "status": "error",
                    "message": "Nama aplikasi hanya boleh huruf, angka, spasi, titik, strip, garis bawah, atau tanda kurung (1-48 karakter).",
                },
            )
            return

        try:
            icon_arg = validate_icon_file(payload.get("icon_file"))
        except ValueError as exc:
            self._send_json(422, {"status": "error", "message": str(exc)})
            return

        with _BUILD_LOCK:
            if _ACTIVE_JOB_ID is not None:
                self._send_json(
                    409,
                    {
                        "status": "busy",
                        "message": "Build APK lain sedang berjalan.",
                        "active_job_id": _ACTIVE_JOB_ID,
                    },
                )
                return
            job_id = secrets.token_hex(16)
            _ACTIVE_JOB_ID = job_id
            job = {
                "job_id": job_id,
                "status": "running",
                "stage": "queued",
                "app_name": app_name,
                "created_at": utc_now_iso(),
                "updated_at": utc_now_iso(),
                "log_tail": [],
            }
            write_job(job)

        worker = threading.Thread(
            target=_run_build_worker,
            args=(job_id, app_name, icon_arg),
            daemon=True,
            name=f"apk-build-{job_id[:8]}",
        )
        worker.start()
        self._send_json(202, {"status": "accepted", "job_id": job_id, "job": job})


class ThreadedHTTPServer(socketserver.ThreadingMixIn, http.server.HTTPServer):
    daemon_threads = True
    allow_reuse_address = True


def main() -> int:
    APK_ROOT.mkdir(parents=True, exist_ok=True)
    ICONS_DIR.mkdir(parents=True, exist_ok=True)
    JOBS_DIR.mkdir(parents=True, exist_ok=True)
    STATE_DIR.mkdir(parents=True, exist_ok=True)

    srv = ThreadedHTTPServer((LISTEN_HOST, LISTEN_PORT), ApkBuilderHandler)
    print(f"[apk-builder] Listening on {LISTEN_HOST}:{LISTEN_PORT} (state={STATE_DIR}, output={OUTPUT_APK})")
    try:
        srv.serve_forever()
    except KeyboardInterrupt:
        pass
    finally:
        srv.server_close()
    return 0


if __name__ == "__main__":
    sys.exit(main())
