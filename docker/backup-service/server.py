#!/usr/bin/env python3
"""
Isolated Backup & Restore Sidecar Service for CBT-MF.

Security invariants:
1. Never accepts shell strings, table names, SQL fragments, or arbitrary paths.
2. Only exposes fixed, parameter-constrained actions over internal Docker HTTP,
   authenticated via HMAC-SHA256 (timestamp + method + path + sha256(body)).
3. Backup files (.cbtbak) use streaming Encrypt-then-MAC:
   - Header magic: b"CBTBAK01" (8B)
   - Salt: 32B CSPRNG
   - IV: 16B CSPRNG
   - Manifest length: 4B big-endian uint32 + AES-256-CTR encrypted manifest JSON
   - Payload: mariadb-dump | zstd -> AES-256-CTR ciphertext stream
   - Trailer: 32B HMAC-SHA256 over all preceding bytes (verified BEFORE decrypting).
4. Restore executes against an isolated shadow database (<DB>__staging) first,
   verifies core tables + >= 1 active admin, writes a local rollback snapshot,
   engages MaintenanceFlag, swaps data into the live schema with automatic
   rollback on unexpected failure, and purges Redis (FLUSHALL) before unlock.
"""

from __future__ import annotations

import datetime as dt
import hashlib
import hmac
import http.server
import json
import os
import re
import secrets
import shutil
import socket
import socketserver
import struct
import subprocess
import tempfile
import threading
import time
import urllib.parse
from pathlib import Path
from typing import Any

from cryptography.hazmat.primitives.ciphers import Cipher, algorithms, modes

MAGIC = b"CBTBAK01"
PBKDF2_ITERATIONS = 210_000
SALT_LEN = 32
IV_LEN = 16
TAG_LEN = 32
HEADER_FIXED_LEN = len(MAGIC) + SALT_LEN + IV_LEN + 4  # 60 bytes
CHUNK_SIZE = 65536
MAX_MANIFEST_LEN = 1024 * 1024  # 1 MiB ceiling
HMAC_SKEW_SECONDS = 60
MAX_JSON_BODY = 65536
MAX_ROLLBACK_FILES = 3

REQUIRED_TABLES = {"users", "settings", "tests", "questions", "answers", "migrations"}

HEX32_RE = re.compile(r"^[a-f0-9]{32}$")
HEX64_RE = re.compile(r"^[a-f0-9]{64}$")
SAFE_DB_NAME_RE = re.compile(r"^[A-Za-z0-9_+@^-]{1,54}$")
ROLLBACK_FILE_RE = re.compile(r"^pre_restore_\d{8}_\d{6}_[a-f0-9]{8}\.cbtbak$")

BACKUP_ROOT = Path(os.environ.get("CBT_BACKUP_ROOT", "/var/www/html/writable/backups"))
WRITABLE_ROOT = BACKUP_ROOT.parent
EXPORTS_DIR = BACKUP_ROOT / "exports"
INCOMING_DIR = BACKUP_ROOT / "incoming"
JOBS_DIR = BACKUP_ROOT / "jobs"
ROLLBACK_DIR = BACKUP_ROOT / "rollback"
WORK_DIR = BACKUP_ROOT / "work"
IPC_KEY_FILE = BACKUP_ROOT / ".ipc_secret"
MAINTENANCE_MANUAL_FILE = WRITABLE_ROOT / ".maintenance_manual"
POST_RESTORE_MIGRATE_FLAG = WRITABLE_ROOT / ".post_restore_migrate"

DB_HOST = os.environ.get("DB_HOST", "mariadb")
DB_PORT = str(int(os.environ.get("DB_PORT", "3306")))
DB_DATABASE = os.environ.get("DB_DATABASE", "")
DB_ADMIN_USER = os.environ.get("DB_ADMIN_USER", "root")
DB_ADMIN_PASSWORD = os.environ.get("DB_ADMIN_PASSWORD", "")

REDIS_HOST = os.environ.get("REDIS_HOST", "redis")
REDIS_PORT = int(os.environ.get("REDIS_PORT", "6379"))
REDIS_PASSWORD = os.environ.get("REDIS_PASSWORD", "")

LISTEN_HOST = os.environ.get("BACKUP_LISTEN_HOST", "0.0.0.0")
LISTEN_PORT = int(os.environ.get("BACKUP_LISTEN_PORT", "8090"))

_OP_LOCK = threading.Lock()
_ACTIVE_OP: dict[str, Any] | None = None


class BackupError(Exception):
    def __init__(self, code: str, message: str, status: int = 400) -> None:
        super().__init__(message)
        self.code = code
        self.message = message
        self.status = status


def validate_db_name(name: str) -> str:
    if not SAFE_DB_NAME_RE.match(name):
        raise BackupError("invalid_db_config", "Nama database di konfigurasi tidak valid.", 500)
    return name


def load_ipc_secret() -> bytes:
    env_secret = os.environ.get("BACKUP_SERVICE_SECRET", "").strip()
    if len(env_secret) >= 32:
        return env_secret.encode("utf-8")
    if IPC_KEY_FILE.is_file():
        raw = IPC_KEY_FILE.read_text(encoding="utf-8").strip()
        if len(raw) >= 32:
            return raw.encode("utf-8")
    raise RuntimeError("IPC secret is missing or too short")


def derive_keys(passphrase: str, salt: bytes) -> tuple[bytes, bytes]:
    dk = hashlib.pbkdf2_hmac(
        "sha256",
        passphrase.encode("utf-8"),
        salt,
        PBKDF2_ITERATIONS,
        dklen=64,
    )
    return dk[:32], dk[32:]


def mysql_env() -> dict[str, str]:
    env = os.environ.copy()
    env["MYSQL_PWD"] = DB_ADMIN_PASSWORD
    return env


def mysql_base_cmd(database: str | None = None) -> list[str]:
    cmd = [
        "mariadb",
        f"--host={DB_HOST}",
        f"--port={DB_PORT}",
        f"--user={DB_ADMIN_USER}",
        "--protocol=TCP",
        "--default-character-set=utf8mb4",
        "--batch",
        "--skip-column-names",
    ]
    if database is not None:
        cmd.append(database)
    return cmd


def mysql_scalar(sql: str, database: str | None = None, timeout: int = 15) -> str:
    proc = subprocess.run(
        mysql_base_cmd(database) + ["--execute", sql],
        env=mysql_env(),
        capture_output=True,
        text=True,
        timeout=timeout,
        check=False,
    )
    if proc.returncode != 0:
        raise BackupError(
            "db_query_failed",
            f"Query MariaDB gagal: {proc.stderr.strip() or 'exit ' + str(proc.returncode)}",
            500,
        )
    return proc.stdout.strip()


def mysql_list(sql: str, database: str | None = None, timeout: int = 15) -> list[str]:
    out = mysql_scalar(sql, database=database, timeout=timeout)
    if not out:
        return []
    return [line.strip() for line in out.splitlines() if line.strip()]


def mysql_exec(sql: str, database: str | None = None, timeout: int = 60) -> None:
    proc = subprocess.run(
        mysql_base_cmd(database) + ["--execute", sql],
        env=mysql_env(),
        capture_output=True,
        text=True,
        timeout=timeout,
        check=False,
    )
    if proc.returncode != 0:
        raise BackupError(
            "db_exec_failed",
            f"Eksekusi MariaDB gagal: {proc.stderr.strip() or 'exit ' + str(proc.returncode)}",
            500,
        )


def backtick_ident(ident: str) -> str:
    return "`" + ident.replace("`", "``") + "`"


def clear_all_schema_objects(db_name: str) -> None:
    """Drop all views and base tables in db_name without dropping the database itself (preserves GRANTs)."""
    views = mysql_list(
        "SELECT TABLE_NAME FROM information_schema.TABLES "
        "WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'VIEW'",
        database=db_name,
    )
    tables = mysql_list(
        "SELECT TABLE_NAME FROM information_schema.TABLES "
        "WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE'",
        database=db_name,
    )
    stmts = ["SET FOREIGN_KEY_CHECKS = 0;"]
    for v in views:
        stmts.append(f"DROP VIEW IF EXISTS {backtick_ident(v)};")
    if tables:
        joined = ", ".join(backtick_ident(t) for t in tables)
        stmts.append(f"DROP TABLE IF EXISTS {joined};")
    stmts.append("SET FOREIGN_KEY_CHECKS = 1;")
    mysql_exec(" ".join(stmts), database=db_name, timeout=120)


def create_encrypted_backup(passphrase: str, dest_path: Path) -> dict[str, Any]:
    db_name = validate_db_name(DB_DATABASE)
    tables = mysql_list(
        "SELECT TABLE_NAME FROM information_schema.TABLES "
        "WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE' "
        "ORDER BY TABLE_NAME",
        database=db_name,
    )
    migration_count = 0
    if "migrations" in tables:
        try:
            migration_count = int(mysql_scalar("SELECT COUNT(*) FROM `migrations`", database=db_name) or "0")
        except ValueError:
            migration_count = 0

    now_utc = dt.datetime.now(dt.timezone.utc).strftime("%Y-%m-%dT%H:%M:%SZ")
    manifest = {
        "format": 1,
        "app": "CBT-MF",
        "created_at": now_utc,
        "tables": tables,
        "tables_count": len(tables),
        "migration_count": migration_count,
        "compression": "zstd",
    }
    manifest_bytes = json.dumps(manifest, separators=(",", ":")).encode("utf-8")

    salt = os.urandom(SALT_LEN)
    iv = os.urandom(IV_LEN)
    enc_key, mac_key = derive_keys(passphrase, salt)

    cipher = Cipher(algorithms.AES(enc_key), modes.CTR(iv))
    encryptor = cipher.encryptor()
    mac = hmac.new(mac_key, digestmod=hashlib.sha256)
    file_sha256 = hashlib.sha256()

    dump_cmd = [
        "mariadb-dump",
        f"--host={DB_HOST}",
        f"--port={DB_PORT}",
        f"--user={DB_ADMIN_USER}",
        "--protocol=TCP",
        "--default-character-set=utf8mb4",
        "--single-transaction",
        "--quick",
        "--routines",
        "--triggers",
        "--hex-blob",
        "--no-tablespaces",
        db_name,
    ]
    zstd_cmd = ["zstd", "-3", "-q", "-c"]

    tmp_fd, tmp_name = tempfile.mkstemp(prefix=".export_", suffix=".tmp", dir=str(dest_path.parent))
    tmp_path = Path(tmp_name)
    os.chmod(tmp_path, 0o600)

    dump_proc: subprocess.Popen[bytes] | None = None
    zstd_proc: subprocess.Popen[bytes] | None = None

    try:
        with os.fdopen(tmp_fd, "wb") as out_f:
            def write_authenticated(data: bytes) -> None:
                mac.update(data)
                file_sha256.update(data)
                out_f.write(data)

            enc_manifest = encryptor.update(manifest_bytes)
            header = MAGIC + salt + iv + struct.pack(">I", len(enc_manifest))
            write_authenticated(header)
            write_authenticated(enc_manifest)

            dump_proc = subprocess.Popen(
                dump_cmd,
                env=mysql_env(),
                stdout=subprocess.PIPE,
                stderr=subprocess.PIPE,
            )
            assert dump_proc.stdout is not None
            zstd_proc = subprocess.Popen(
                zstd_cmd,
                stdin=dump_proc.stdout,
                stdout=subprocess.PIPE,
                stderr=subprocess.PIPE,
            )
            dump_proc.stdout.close()
            assert zstd_proc.stdout is not None

            while True:
                chunk = zstd_proc.stdout.read(CHUNK_SIZE)
                if not chunk:
                    break
                write_authenticated(encryptor.update(chunk))

            tail = encryptor.finalize()
            if tail:
                write_authenticated(tail)

            zstd_stderr = zstd_proc.stderr.read().decode("utf-8", errors="replace") if zstd_proc.stderr else ""
            zstd_rc = zstd_proc.wait(timeout=30)
            dump_stderr = dump_proc.stderr.read().decode("utf-8", errors="replace") if dump_proc.stderr else ""
            dump_rc = dump_proc.wait(timeout=30)

            if dump_rc != 0:
                raise BackupError("mysqldump_failed", f"mariadb-dump gagal: {dump_stderr.strip()}", 500)
            if zstd_rc != 0:
                raise BackupError("compression_failed", f"Kompresi zstd gagal: {zstd_stderr.strip()}", 500)

            tag = mac.digest()
            file_sha256.update(tag)
            out_f.write(tag)
            out_f.flush()
            os.fsync(out_f.fileno())

        os.replace(tmp_path, dest_path)
        os.chmod(dest_path, 0o600)
        size_bytes = dest_path.stat().st_size
        return {
            "manifest": manifest,
            "size_bytes": size_bytes,
            "sha256": file_sha256.hexdigest(),
        }
    except Exception:
        for p in (zstd_proc, dump_proc):
            if p is not None and p.poll() is None:
                p.kill()
                p.wait()
        if tmp_path.exists():
            tmp_path.unlink(missing_ok=True)
        raise


def verify_and_read_manifest(archive_path: Path, passphrase: str) -> tuple[dict[str, Any], bytes, bytes, int]:
    """
    Streams the entire .cbtbak file to verify MAGIC + Encrypt-then-MAC HMAC-SHA256
    BEFORE decrypting anything. Returns (manifest, enc_key, iv, payload_offset).
    """
    if not archive_path.is_file():
        raise BackupError("archive_not_found", "Berkas cadangan tidak ditemukan.", 404)

    total_size = archive_path.stat().st_size
    if total_size < len(MAGIC):
        raise BackupError(
            "invalid_magic",
            "Format berkas ditolak: hanya arsip terenkripsi resmi (.cbtbak) yang diizinkan.",
            400,
        )

    with archive_path.open("rb") as f:
        fixed = f.read(HEADER_FIXED_LEN)
        if fixed[:8] != MAGIC:
            raise BackupError(
                "invalid_magic",
                "Format berkas ditolak: hanya arsip terenkripsi resmi (.cbtbak) yang diizinkan.",
                400,
            )
        if len(fixed) != HEADER_FIXED_LEN or total_size < HEADER_FIXED_LEN + TAG_LEN + 16:
            raise BackupError("invalid_archive", "Berkas cadangan tidak valid atau terlalu kecil.", 400)
        salt = fixed[8:40]
        iv = fixed[40:56]
        (manifest_len,) = struct.unpack(">I", fixed[56:60])
        if manifest_len == 0 or manifest_len > MAX_MANIFEST_LEN:
            raise BackupError("invalid_manifest_len", "Header manifest arsip rusak.", 400)

        payload_offset = HEADER_FIXED_LEN + manifest_len
        if total_size < payload_offset + TAG_LEN + 1:
            raise BackupError("truncated_archive", "Arsip cadangan terpotong atau tidak lengkap.", 400)

        enc_key, mac_key = derive_keys(passphrase, salt)

        # Stream-verify HMAC over [0 .. total_size - TAG_LEN)
        f.seek(0)
        mac = hmac.new(mac_key, digestmod=hashlib.sha256)
        remaining = total_size - TAG_LEN
        while remaining > 0:
            chunk = f.read(min(CHUNK_SIZE, remaining))
            if not chunk:
                raise BackupError("truncated_archive", "Arsip cadangan terpotong.", 400)
            mac.update(chunk)
            remaining -= len(chunk)

        expected_tag = f.read(TAG_LEN)
        if len(expected_tag) != TAG_LEN or not hmac.compare_digest(mac.digest(), expected_tag):
            raise BackupError(
                "auth_failed",
                "Passphrase cadangan salah atau integritas berkas .cbtbak telah berubah/rusak.",
                400,
            )

        # Safe to decrypt manifest now that MAC passed
        f.seek(HEADER_FIXED_LEN)
        enc_manifest = f.read(manifest_len)
        cipher = Cipher(algorithms.AES(enc_key), modes.CTR(iv))
        decryptor = cipher.decryptor()
        manifest_plain = decryptor.update(enc_manifest)
        try:
            manifest = json.loads(manifest_plain.decode("utf-8"))
        except Exception as exc:
            raise BackupError("corrupt_manifest", f"Manifest arsip tidak valid: {exc}", 400) from exc

        if not isinstance(manifest, dict) or manifest.get("app") != "CBT-MF":
            raise BackupError("unsupported_archive", "Arsip bukan berasal dari sistem CBT-MF.", 400)

        return manifest, enc_key, iv, payload_offset


def decrypt_payload_to_sql(
    archive_path: Path,
    enc_key: bytes,
    iv: bytes,
    manifest_len: int,
    sql_dest: Path,
) -> int:
    """Decrypts the verified payload stream through zstd -d into sql_dest."""
    total_size = archive_path.stat().st_size
    payload_offset = HEADER_FIXED_LEN + manifest_len
    payload_len = total_size - TAG_LEN - payload_offset

    cipher = Cipher(algorithms.AES(enc_key), modes.CTR(iv))
    decryptor = cipher.decryptor()

    with archive_path.open("rb") as src_f:
        src_f.seek(HEADER_FIXED_LEN)
        # Advance CTR keystream past manifest bytes
        rem_manifest = manifest_len
        while rem_manifest > 0:
            mchunk = src_f.read(min(CHUNK_SIZE, rem_manifest))
            decryptor.update(mchunk)
            rem_manifest -= len(mchunk)

        with sql_dest.open("wb") as out_sql:
            os.chmod(sql_dest, 0o600)
            zstd_proc = subprocess.Popen(
                ["zstd", "-d", "-q", "-c"],
                stdin=subprocess.PIPE,
                stdout=out_sql,
                stderr=subprocess.PIPE,
            )
            try:
                assert zstd_proc.stdin is not None
                remaining = payload_len
                while remaining > 0:
                    cchunk = src_f.read(min(CHUNK_SIZE, remaining))
                    if not cchunk:
                        break
                    zstd_proc.stdin.write(decryptor.update(cchunk))
                    remaining -= len(cchunk)
                tail = decryptor.finalize()
                if tail:
                    zstd_proc.stdin.write(tail)
                zstd_proc.stdin.close()
                zstd_proc.stdin = None
                stderr_txt = zstd_proc.stderr.read().decode("utf-8", errors="replace") if zstd_proc.stderr else ""
                rc = zstd_proc.wait(timeout=120)
                if rc != 0:
                    raise BackupError("decompress_failed", f"Dekompresi zstd gagal: {stderr_txt.strip()}", 400)
            finally:
                if zstd_proc.poll() is None:
                    zstd_proc.kill()
                    zstd_proc.wait()

    sql_size = sql_dest.stat().st_size
    if sql_size < 64:
        raise BackupError("empty_sql", "Isi SQL di dalam cadangan kosong atau tidak valid.", 400)
    return sql_size


def strip_definer_clauses(sql_line: bytes) -> bytes:
    """Strip DEFINER=`user`@`host` so dumps restore cleanly even if DB_USERNAME changed on a new server."""
    if b"DEFINER=" not in sql_line:
        return sql_line
    return re.sub(rb"DEFINER\s*=\s*`[^`]+`@`[^`]+`\s*", b"", sql_line)


def import_sql_file(sql_path: Path, target_db: str) -> None:
    proc = subprocess.Popen(
        [
            "mariadb",
            f"--host={DB_HOST}",
            f"--port={DB_PORT}",
            f"--user={DB_ADMIN_USER}",
            "--protocol=TCP",
            "--default-character-set=utf8mb4",
            target_db,
        ],
        env=mysql_env(),
        stdin=subprocess.PIPE,
        stdout=subprocess.PIPE,
        stderr=subprocess.PIPE,
    )
    try:
        assert proc.stdin is not None
        with sql_path.open("rb") as f:
            for line in f:
                proc.stdin.write(strip_definer_clauses(line))
        proc.stdin.close()
        proc.stdin = None
        stderr_txt = proc.stderr.read().decode("utf-8", errors="replace") if proc.stderr else ""
        rc = proc.wait(timeout=900)
        if rc != 0:
            raise BackupError("sql_import_failed", f"Impor SQL gagal pada {target_db}: {stderr_txt.strip()}", 400)
    finally:
        if proc.poll() is None:
            proc.kill()
            proc.wait()


def dump_plain_zstd(db_name: str, dest_zst: Path) -> None:
    dump_cmd = [
        "mariadb-dump",
        f"--host={DB_HOST}",
        f"--port={DB_PORT}",
        f"--user={DB_ADMIN_USER}",
        "--protocol=TCP",
        "--default-character-set=utf8mb4",
        "--single-transaction",
        "--quick",
        "--routines",
        "--triggers",
        "--hex-blob",
        "--no-tablespaces",
        db_name,
    ]
    with dest_zst.open("wb") as out_f:
        os.chmod(dest_zst, 0o600)
        p1 = subprocess.Popen(dump_cmd, env=mysql_env(), stdout=subprocess.PIPE, stderr=subprocess.PIPE)
        assert p1.stdout is not None
        p2 = subprocess.Popen(["zstd", "-1", "-q", "-c"], stdin=p1.stdout, stdout=out_f, stderr=subprocess.PIPE)
        p1.stdout.close()
        err2 = p2.stderr.read().decode("utf-8", errors="replace") if p2.stderr else ""
        rc2 = p2.wait(timeout=300)
        err1 = p1.stderr.read().decode("utf-8", errors="replace") if p1.stderr else ""
        rc1 = p1.wait(timeout=300)
        if rc1 != 0 or rc2 != 0 or dest_zst.stat().st_size == 0:
            raise BackupError("rollback_dump_failed", f"Gagal membuat snapshot darurat: {err1 or err2}", 500)


def restore_plain_zstd(src_zst: Path, target_db: str) -> None:
    clear_all_schema_objects(target_db)
    p1 = subprocess.Popen(["zstd", "-d", "-q", "-c", str(src_zst)], stdout=subprocess.PIPE, stderr=subprocess.PIPE)
    assert p1.stdout is not None
    p2 = subprocess.Popen(
        [
            "mariadb",
            f"--host={DB_HOST}",
            f"--port={DB_PORT}",
            f"--user={DB_ADMIN_USER}",
            "--protocol=TCP",
            "--default-character-set=utf8mb4",
            target_db,
        ],
        env=mysql_env(),
        stdin=p1.stdout,
        stdout=subprocess.PIPE,
        stderr=subprocess.PIPE,
    )
    p1.stdout.close()
    p2.wait(timeout=600)
    p1.wait(timeout=600)


def redis_flushall() -> None:
    """Minimal dependency-free RESP2 client to execute AUTH (if configured) + FLUSHALL."""
    def encode_cmd(*parts: str) -> bytes:
        out = [f"*{len(parts)}\r\n".encode("utf-8")]
        for part in parts:
            b = part.encode("utf-8")
            out.append(f"${len(b)}\r\n".encode("utf-8") + b + b"\r\n")
        return b"".join(out)

    def read_line(sock_file: Any) -> str:
        line = sock_file.readline()
        if not line:
            raise BackupError("redis_eof", "Koneksi Redis terputus saat FLUSHALL.", 500)
        return line.decode("utf-8", errors="replace").rstrip("\r\n")

    with socket.create_connection((REDIS_HOST, REDIS_PORT), timeout=10) as sock:
        sock.settimeout(10)
        rf = sock.makefile("rb")
        if REDIS_PASSWORD:
            sock.sendall(encode_cmd("AUTH", REDIS_PASSWORD))
            resp = read_line(rf)
            if not resp.startswith("+"):
                raise BackupError("redis_auth_failed", f"Redis AUTH gagal: {resp}", 500)
        sock.sendall(encode_cmd("FLUSHALL"))
        resp = read_line(rf)
        if not resp.startswith("+OK"):
            raise BackupError("redis_flush_failed", f"Redis FLUSHALL gagal: {resp}", 500)


def write_maintenance_flag(message: str) -> None:
    payload = json.dumps(
        {"mode": "manual", "message": message, "down": [], "ts": int(time.time())},
        separators=(",", ":"),
    )
    tmp_path = MAINTENANCE_MANUAL_FILE.with_suffix(".tmp")
    tmp_path.write_text(payload, encoding="utf-8")
    os.chmod(tmp_path, 0o664)
    os.replace(tmp_path, MAINTENANCE_MANUAL_FILE)


def sync_maintenance_flag_from_db(db_name: str) -> None:
    try:
        mode_val = mysql_scalar(
            "SELECT `value` FROM `settings` WHERE `key` = 'maintenance_mode' LIMIT 1",
            database=db_name,
        )
        if mode_val == "1":
            msg = mysql_scalar(
                "SELECT `value` FROM `settings` WHERE `key` = 'maintenance_message' LIMIT 1",
                database=db_name,
            )
            write_maintenance_flag(msg or "Sistem sedang dalam pemeliharaan.")
        else:
            MAINTENANCE_MANUAL_FILE.unlink(missing_ok=True)
    except Exception:
        MAINTENANCE_MANUAL_FILE.unlink(missing_ok=True)


def prune_old_rollbacks() -> None:
    files = sorted(
        [p for p in ROLLBACK_DIR.iterdir() if p.is_file() and ROLLBACK_FILE_RE.match(p.name)],
        key=lambda p: p.stat().st_mtime,
        reverse=True,
    )
    for old in files[MAX_ROLLBACK_FILES:]:
        old.unlink(missing_ok=True)


def write_job_state(job_id: str, data: dict[str, Any]) -> None:
    job_path = JOBS_DIR / f"{job_id}.json"
    tmp_path = JOBS_DIR / f".{job_id}.tmp"
    data["updated_at"] = int(time.time())
    tmp_path.write_text(json.dumps(data, ensure_ascii=False), encoding="utf-8")
    os.chmod(tmp_path, 0o600)
    os.replace(tmp_path, job_path)


def run_restore_job(
    job_id: str,
    upload_path: Path,
    passphrase: str,
    force_abort_active: bool,
    poll_token_hash: str,
) -> None:
    global _ACTIVE_OP
    job_state: dict[str, Any] = {
        "job_id": job_id,
        "state": "running",
        "phase": "verifying",
        "progress": 10,
        "message": "Memverifikasi tanda tangan kriptografi & integritas berkas .cbtbak...",
        "poll_token_hash": poll_token_hash,
        "created_at": int(time.time()),
        "expires_at": int(time.time()) + 1800,
    }
    write_job_state(job_id, job_state)

    db_name = validate_db_name(DB_DATABASE)
    staging_db = f"{db_name}__staging"
    sql_work = WORK_DIR / f"restore_{job_id}.sql"
    rollback_zst = WORK_DIR / f"rollback_{job_id}.sql.zst"
    maintenance_engaged = False

    try:
        # Check disk headroom first
        archive_size = upload_path.stat().st_size if upload_path.exists() else 0
        free_bytes = shutil.disk_usage(BACKUP_ROOT).free
        if free_bytes < max(archive_size * 6, 64 * 1024 * 1024):
            raise BackupError(
                "insufficient_disk",
                "Ruang disk tidak mencukupi untuk ekstraksi aman & snapshot rollback.",
                507,
            )

        # Phase 1: Cryptographic HMAC verification + decrypt/decompress
        manifest, enc_key, iv, payload_offset = verify_and_read_manifest(upload_path, passphrase)
        manifest_len = payload_offset - HEADER_FIXED_LEN
        decrypt_payload_to_sql(upload_path, enc_key, iv, manifest_len, sql_work)

        # Phase 2: Active exam guard
        job_state.update(
            phase="guard_check",
            progress=25,
            message="Memeriksa sesi ujian peserta yang sedang berlangsung...",
        )
        write_job_state(job_id, job_state)

        active_attempts = int(
            mysql_scalar("SELECT COUNT(*) FROM `test_attempts` WHERE `status` IN (1, 2, 4)", database=db_name) or "0"
        )
        if active_attempts > 0 and not force_abort_active:
            raise BackupError(
                "active_exams_running",
                f"Ditolak: terdapat {active_attempts} peserta yang sedang aktif/terjeda mengerjakan ujian.",
                409,
            )

        # Phase 3: Full dry-run import & invariant checks in Shadow DB
        job_state.update(
            phase="staging_import",
            progress=45,
            message="Menguji impor penuh pada Shadow Database terisolasi...",
        )
        write_job_state(job_id, job_state)

        mysql_exec(
            f"DROP DATABASE IF EXISTS {backtick_ident(staging_db)}; "
            f"CREATE DATABASE {backtick_ident(staging_db)} CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;",
            timeout=30,
        )
        try:
            import_sql_file(sql_work, staging_db)
            staged_tables = set(
                mysql_list(
                    "SELECT TABLE_NAME FROM information_schema.TABLES "
                    "WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE'",
                    database=staging_db,
                )
            )
            missing = REQUIRED_TABLES - staged_tables
            if missing:
                raise BackupError(
                    "missing_core_tables",
                    f"Arsip tidak valid: tabel inti tidak ditemukan ({', '.join(sorted(missing))}).",
                    400,
                )
            admin_count = int(
                mysql_scalar(
                    "SELECT COUNT(*) FROM `users` "
                    "WHERE `role` = 'admin' AND `is_active` = 1 AND `deleted_at` IS NULL",
                    database=staging_db,
                )
                or "0"
            )
            if admin_count < 1:
                raise BackupError(
                    "no_active_admin",
                    "Ditolak: arsip cadangan tidak memiliki akun Administrator aktif (mencegah terkunci dari sistem).",
                    400,
                )
        finally:
            mysql_exec(f"DROP DATABASE IF EXISTS {backtick_ident(staging_db)};", timeout=60)

        # Phase 4: Create automatic pre-restore undo point (.cbtbak + fast local .sql.zst)
        job_state.update(
            phase="snapshot",
            progress=65,
            message="Membuat titik pemulihan otomatis (Pre-Restore Snapshot) dari data saat ini...",
        )
        write_job_state(job_id, job_state)

        ts_label = dt.datetime.now().strftime("%Y%m%d_%H%M%S")
        rollback_cbtbak = ROLLBACK_DIR / f"pre_restore_{ts_label}_{job_id[:8]}.cbtbak"
        create_encrypted_backup(passphrase, rollback_cbtbak)
        prune_old_rollbacks()
        dump_plain_zstd(db_name, rollback_zst)

        # Phase 5: Lock Maintenance + Apply verified SQL to live DB (with auto-rollback)
        job_state.update(
            phase="applying",
            progress=82,
            message="Mengaktifkan kunci pemeliharaan & menerapkan basis data baru...",
        )
        write_job_state(job_id, job_state)

        write_maintenance_flag("Pemulihan basis data sedang berlangsung. Mohon tunggu beberapa detik...")
        maintenance_engaged = True

        try:
            clear_all_schema_objects(db_name)
            import_sql_file(sql_work, db_name)
        except Exception as apply_exc:
            # Self-heal from local pre-restore zstd snapshot!
            try:
                restore_plain_zstd(rollback_zst, db_name)
            except Exception:
                pass
            raise BackupError(
                "live_apply_failed_rolled_back",
                f"Gagal menerapkan ke DB utama (data lama telah dipulihkan otomatis): {apply_exc}",
                500,
            ) from apply_exc

        # Phase 6: Flush Redis (sessions, WS tokens, answer buffers, model caches) & sync MaintenanceFlag
        job_state.update(
            phase="flushing_cache",
            progress=94,
            message="Menyinkronkan ulang sesi & membersihkan cache Redis...",
        )
        write_job_state(job_id, job_state)

        redis_flushall()
        sync_maintenance_flag_from_db(db_name)
        maintenance_engaged = False

        try:
            POST_RESTORE_MIGRATE_FLAG.write_text(
                json.dumps({"job_id": job_id, "ts": int(time.time())}),
                encoding="utf-8",
            )
            os.chmod(POST_RESTORE_MIGRATE_FLAG, 0o664)
        except Exception:
            pass

        job_state.update(
            state="completed",
            phase="completed",
            progress=100,
            message="Pemulihan basis data berhasil diselesaikan! Mengalihkan ke halaman Login...",
            restored_created_at=manifest.get("created_at"),
            rollback_snapshot=rollback_cbtbak.name,
        )
        write_job_state(job_id, job_state)

    except BackupError as berr:
        if maintenance_engaged:
            sync_maintenance_flag_from_db(db_name)
        job_state.update(
            state="failed",
            phase="failed",
            error_code=berr.code,
            message=berr.message,
        )
        write_job_state(job_id, job_state)
    except Exception as exc:
        if maintenance_engaged:
            sync_maintenance_flag_from_db(db_name)
        job_state.update(
            state="failed",
            phase="failed",
            error_code="unexpected_error",
            message=f"Kesalahan internal pemulihan: {exc}",
        )
        write_job_state(job_id, job_state)
    finally:
        sql_work.unlink(missing_ok=True)
        rollback_zst.unlink(missing_ok=True)
        upload_path.unlink(missing_ok=True)
        with _OP_LOCK:
            _ACTIVE_OP = None


class ThreadingHTTPServer(socketserver.ThreadingMixIn, http.server.HTTPServer):
    daemon_threads = True


class BackupRequestHandler(http.server.BaseHTTPRequestHandler):
    server_version = "CBTBackupSidecar/1.0"

    def log_message(self, fmt: str, *args: Any) -> None:
        print(f"[backup-sidecar] {self.address_string()} - {fmt % args}", flush=True)

    def send_json(self, status: int, payload: dict[str, Any]) -> None:
        body = json.dumps(payload, ensure_ascii=False).encode("utf-8")
        self.send_response(status)
        self.send_header("Content-Type", "application/json; charset=utf-8")
        self.send_header("Content-Length", str(len(body)))
        self.send_header("Cache-Control", "no-store")
        self.end_headers()
        self.wfile.write(body)

    def read_authenticated_body(self) -> bytes:
        content_len = int(self.headers.get("Content-Length", "0") or "0")
        if content_len < 0 or content_len > MAX_JSON_BODY:
            raise BackupError("payload_too_large", "Ukuran payload melebihi batas.", 413)
        body = self.rfile.read(content_len) if content_len > 0 else b""

        ts_hdr = self.headers.get("X-CBT-Timestamp", "").strip()
        sig_hdr = self.headers.get("X-CBT-Signature", "").strip()
        if not ts_hdr.isdigit() or not HEX64_RE.match(sig_hdr):
            raise BackupError("unauthorized_ipc", "Header autentikasi internal tidak valid.", 401)

        ts_val = int(ts_hdr)
        if abs(int(time.time()) - ts_val) > HMAC_SKEW_SECONDS:
            raise BackupError("expired_ipc", "Timestamp autentikasi internal kedaluwarsa.", 401)

        parsed_path = urllib.parse.urlsplit(self.path).path
        body_hash = hashlib.sha256(body).hexdigest()
        canonical = f"{ts_val}\n{self.command.upper()}\n{parsed_path}\n{body_hash}".encode("utf-8")
        expected = hmac.new(load_ipc_secret(), canonical, hashlib.sha256).hexdigest()
        if not hmac.compare_digest(expected, sig_hdr):
            raise BackupError("invalid_ipc_signature", "Tanda tangan IPC tidak sah.", 401)

        return body

    def do_GET(self) -> None:
        try:
            parsed = urllib.parse.urlsplit(self.path)
            if parsed.path == "/internal-docker-health":
                # Local container healthcheck only (loopback)
                if self.client_address[0] not in ("127.0.0.1", "::1"):
                    self.send_json(403, {"status": "error", "message": "Forbidden"})
                    return
                self.send_json(200, {"status": "ok"})
                return

            self.read_authenticated_body()

            if parsed.path == "/v1/health":
                db_name = validate_db_name(DB_DATABASE)
                mysql_scalar("SELECT 1", database=db_name, timeout=5)
                active_attempts = int(
                    mysql_scalar("SELECT COUNT(*) FROM `test_attempts` WHERE `status` IN (1, 2, 4)", database=db_name) or "0"
                )
                usage = shutil.disk_usage(BACKUP_ROOT)
                rollbacks = []
                for p in sorted(ROLLBACK_DIR.iterdir(), key=lambda x: x.stat().st_mtime, reverse=True):
                    if p.is_file() and ROLLBACK_FILE_RE.match(p.name):
                        st = p.stat()
                        rollbacks.append(
                            {
                                "filename": p.name,
                                "size_bytes": st.st_size,
                                "created_at": int(st.st_mtime),
                            }
                        )
                with _OP_LOCK:
                    busy = _ACTIVE_OP is not None
                self.send_json(
                    200,
                    {
                        "status": "ok",
                        "db_reachable": True,
                        "active_exam_attempts": active_attempts,
                        "disk_free_bytes": usage.free,
                        "disk_total_bytes": usage.total,
                        "busy": busy,
                        "rollbacks": rollbacks,
                    },
                )
                return

            self.send_json(404, {"status": "error", "code": "not_found", "message": "Endpoint tidak ditemukan."})
        except BackupError as err:
            self.send_json(err.status, {"status": "error", "code": err.code, "message": err.message})
        except Exception as exc:
            self.send_json(500, {"status": "error", "code": "internal_error", "message": str(exc)})

    def do_POST(self) -> None:
        global _ACTIVE_OP
        try:
            body = self.read_authenticated_body()
            data = json.loads(body.decode("utf-8")) if body else {}
            if not isinstance(data, dict):
                raise BackupError("invalid_json", "Payload JSON harus berupa objek.", 400)

            parsed = urllib.parse.urlsplit(self.path)

            if parsed.path == "/v1/export":
                if set(data.keys()) - {"passphrase"}:
                    raise BackupError("illegal_params", "Parameter tidak diizinkan.", 400)
                passphrase = str(data.get("passphrase", ""))
                if len(passphrase) < 8 or len(passphrase) > 256:
                    raise BackupError("invalid_passphrase", "Passphrase cadangan wajib 8–256 karakter.", 400)

                with _OP_LOCK:
                    if _ACTIVE_OP is not None:
                        raise BackupError("busy", "Operasi cadangan/pemulihan lain sedang berjalan.", 409)
                    export_id = secrets.token_hex(16)
                    _ACTIVE_OP = {"type": "export", "id": export_id, "started_at": int(time.time())}

                try:
                    dest = EXPORTS_DIR / f"{export_id}.cbtbak"
                    info = create_encrypted_backup(passphrase, dest)
                    dl_name = f"cbt_backup_{dt.datetime.now().strftime('%Y%m%d_%H%M%S')}.cbtbak"
                    self.send_json(
                        200,
                        {
                            "status": "ok",
                            "export_id": export_id,
                            "download_filename": dl_name,
                            "size_bytes": info["size_bytes"],
                            "sha256": info["sha256"],
                            "manifest": info["manifest"],
                        },
                    )
                finally:
                    with _OP_LOCK:
                        _ACTIVE_OP = None
                return

            if parsed.path == "/v1/inspect":
                if set(data.keys()) - {"upload_id", "passphrase"}:
                    raise BackupError("illegal_params", "Parameter tidak diizinkan.", 400)
                upload_id = str(data.get("upload_id", ""))
                passphrase = str(data.get("passphrase", ""))
                if not HEX32_RE.match(upload_id):
                    raise BackupError("invalid_upload_id", "ID unggahan tidak valid.", 400)
                if len(passphrase) < 8 or len(passphrase) > 256:
                    raise BackupError("invalid_passphrase", "Passphrase cadangan wajib 8–256 karakter.", 400)

                archive_path = INCOMING_DIR / f"{upload_id}.cbtbak"
                manifest, _, _, _ = verify_and_read_manifest(archive_path, passphrase)
                self.send_json(
                    200,
                    {
                        "status": "ok",
                        "manifest": manifest,
                        "size_bytes": archive_path.stat().st_size,
                    },
                )
                return

            if parsed.path == "/v1/restore":
                allowed = {"upload_id", "passphrase", "force_abort_active", "poll_token_hash", "source_rollback"}
                if set(data.keys()) - allowed:
                    raise BackupError("illegal_params", "Parameter tidak diizinkan.", 400)

                passphrase = str(data.get("passphrase", ""))
                poll_token_hash = str(data.get("poll_token_hash", ""))
                force_abort = bool(data.get("force_abort_active", False))

                if len(passphrase) < 8 or len(passphrase) > 256:
                    raise BackupError("invalid_passphrase", "Passphrase cadangan wajib 8–256 karakter.", 400)
                if not HEX64_RE.match(poll_token_hash):
                    raise BackupError("invalid_poll_token", "Token pemantauan tidak valid.", 400)

                source_rollback = str(data.get("source_rollback", "")).strip()
                if source_rollback:
                    if not ROLLBACK_FILE_RE.match(source_rollback):
                        raise BackupError("invalid_rollback_name", "Nama snapshot rollback tidak valid.", 400)
                    rb_src = ROLLBACK_DIR / source_rollback
                    if not rb_src.is_file():
                        raise BackupError("rollback_not_found", "Snapshot rollback tidak ditemukan.", 404)
                    # Copy rollback to incoming work copy so run_restore_job cleanup doesn't delete the original unless succeeded
                    upload_id = secrets.token_hex(16)
                    archive_path = INCOMING_DIR / f"{upload_id}.cbtbak"
                    shutil.copy2(rb_src, archive_path)
                    os.chmod(archive_path, 0o600)
                else:
                    upload_id = str(data.get("upload_id", ""))
                    if not HEX32_RE.match(upload_id):
                        raise BackupError("invalid_upload_id", "ID unggahan tidak valid.", 400)
                    archive_path = INCOMING_DIR / f"{upload_id}.cbtbak"
                    if not archive_path.is_file():
                        raise BackupError("archive_not_found", "Berkas unggahan tidak ditemukan.", 404)

                with _OP_LOCK:
                    if _ACTIVE_OP is not None:
                        raise BackupError("busy", "Operasi cadangan/pemulihan lain sedang berjalan.", 409)
                    job_id = secrets.token_hex(16)
                    _ACTIVE_OP = {"type": "restore", "id": job_id, "started_at": int(time.time())}

                t = threading.Thread(
                    target=run_restore_job,
                    args=(job_id, archive_path, passphrase, force_abort, poll_token_hash),
                    daemon=True,
                )
                t.start()
                self.send_json(202, {"status": "accepted", "job_id": job_id})
                return

            self.send_json(404, {"status": "error", "code": "not_found", "message": "Endpoint tidak ditemukan."})
        except BackupError as err:
            self.send_json(err.status, {"status": "error", "code": err.code, "message": err.message})
        except Exception as exc:
            self.send_json(500, {"status": "error", "code": "internal_error", "message": str(exc)})

    def do_DELETE(self) -> None:
        try:
            self.read_authenticated_body()
            parsed = urllib.parse.urlsplit(self.path)
            if parsed.path.startswith("/v1/rollback/"):
                fname = parsed.path[len("/v1/rollback/") :]
                if not ROLLBACK_FILE_RE.match(fname):
                    raise BackupError("invalid_rollback_name", "Nama snapshot rollback tidak valid.", 400)
                target = ROLLBACK_DIR / fname
                if not target.is_file():
                    raise BackupError("rollback_not_found", "Snapshot tidak ditemukan.", 404)
                target.unlink()
                self.send_json(200, {"status": "ok"})
                return
            self.send_json(404, {"status": "error", "code": "not_found", "message": "Endpoint tidak ditemukan."})
        except BackupError as err:
            self.send_json(err.status, {"status": "error", "code": err.code, "message": err.message})
        except Exception as exc:
            self.send_json(500, {"status": "error", "code": "internal_error", "message": str(exc)})


def cleanup_stale_files() -> None:
    """Periodic janitor for expired temporary uploads/exports/jobs."""
    while True:
        time.sleep(300)
        now = time.time()
        for folder, max_age in ((EXPORTS_DIR, 900), (INCOMING_DIR, 1800), (JOBS_DIR, 3600)):
            try:
                for p in folder.iterdir():
                    if p.is_file() and (now - p.stat().st_mtime) > max_age:
                        p.unlink(missing_ok=True)
            except Exception:
                pass


def recover_on_startup() -> None:
    """Bersihkan work/ & job 'running' yang terputus restart container, lalu sinkronkan mode maintenance."""
    for p in WORK_DIR.iterdir():
        try:
            if p.is_dir():
                shutil.rmtree(p, ignore_errors=True)
            else:
                p.unlink(missing_ok=True)
        except Exception:
            pass

    for job_file in JOBS_DIR.glob("*.json"):
        try:
            raw = json.loads(job_file.read_text(encoding="utf-8"))
            if isinstance(raw, dict) and raw.get("state") == "running":
                raw["state"] = "failed"
                raw["phase"] = "failed"
                raw["error_code"] = "sidecar_restarted"
                raw["message"] = "Proses pemulihan terhenti karena layanan backup dimulai ulang."
                write_job_state(job_file.stem, raw)
        except Exception:
            pass

    try:
        db_name = validate_db_name(DB_DATABASE)
        sync_maintenance_flag_from_db(db_name)
    except Exception:
        pass


def main() -> None:
    for d in (EXPORTS_DIR, INCOMING_DIR, JOBS_DIR, ROLLBACK_DIR, WORK_DIR):
        d.mkdir(parents=True, exist_ok=True)
    recover_on_startup()
    load_ipc_secret()
    janitor = threading.Thread(target=cleanup_stale_files, daemon=True)
    janitor.start()
    server = ThreadingHTTPServer((LISTEN_HOST, LISTEN_PORT), BackupRequestHandler)
    print(f"[backup-sidecar] Listening on {LISTEN_HOST}:{LISTEN_PORT} (UID={os.getuid()})", flush=True)
    server.serve_forever()


if __name__ == "__main__":
    main()
