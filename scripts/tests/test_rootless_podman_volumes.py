import base64
import os
import shutil
import socket
import stat
import subprocess
import tempfile
import unittest
from pathlib import Path

import yaml

ROOT = Path(__file__).resolve().parents[2]
CBT_SH = ROOT / 'scripts' / 'cbt.sh'
ENTRYPOINT_SH = ROOT / 'docker' / 'php-fpm' / 'entrypoint.sh'
RESOLVER_SH = ROOT / 'docker' / 'nginx' / '15-cbt-resolver.sh'
NGINX_DEFAULT_CONF = ROOT / 'docker' / 'nginx' / 'default.conf'
COMPOSE_YML = ROOT / 'docker-compose.yml'
DOCKERFILE = ROOT / 'docker' / 'php-fpm' / 'Dockerfile'

# Minimal valid 1x1 PNG bytes for `file --mime-type` checks in logo upload tests.
PNG_1X1 = base64.b64decode(
    'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII='
)

POSIX_TOOLS = [
    'awk', 'basename', 'bash', 'cat', 'chmod', 'cp', 'cut', 'date', 'dirname',
    'du', 'file', 'find', 'grep', 'gzip', 'head', 'mkdir', 'mktemp', 'mv',
    'nproc', 'od', 'readlink', 'rm', 'sed', 'sh', 'sha256sum', 'stat', 'tail',
    'tar', 'touch', 'tr', 'uname', 'wc',
]


def _symlink_posix_tools(bindir: Path) -> None:
    for tool in POSIX_TOOLS:
        resolved = shutil.which(tool)
        if resolved:
            target = bindir / tool
            if not target.exists():
                target.symlink_to(resolved)


def _write_exec(path: Path, body: str) -> None:
    path.write_text(body)
    path.chmod(0o755)


class RootlessPodmanAndVolumesTest(unittest.TestCase):
    def _make_cli_workspace(self) -> tuple[tempfile.TemporaryDirectory, Path, Path]:
        tmp = tempfile.TemporaryDirectory()
        root = Path(tmp.name)
        (root / 'scripts').mkdir()
        bindir = root / 'bin'
        bindir.mkdir()
        _symlink_posix_tools(bindir)

        cli = root / 'scripts' / 'cbt.sh'
        cli.write_text(CBT_SH.read_text())
        cli.chmod(0o755)

        (root / '.env').write_text(
            "CONTAINER_PHP='cbt_php'\n"
            "CONTAINER_DB='cbt_db'\n"
            "CONTAINER_REDIS='cbt_redis'\n"
            "CONTAINER_CLOUDFLARED='cbt_cf'\n"
            "DB_DATABASE='cbt_test'\n"
            "MYSQL_ROOT_PASSWORD='rootpass'\n"
            "REDIS_PASSWORD='redispass'\n"
        )
        src_dir = root / 'src'
        src_dir.mkdir()
        (src_dir / '.env').write_text(
            "app.baseURL = 'https://lama.example.id/'\n"
            "CORS_ALLOWED_ORIGINS=\n"
            "KIOSK_APP_SECRET=\n"
        )
        (src_dir / '.env').chmod(0o600)
        return tmp, root, bindir

    def _run_cli(
        self,
        cli: Path,
        bindir: Path,
        args: list[str],
        extra_env: dict[str, str] | None = None,
        stdin_text: str = '',
    ) -> subprocess.CompletedProcess:
        env = {
            'PATH': str(bindir),
            'HOME': str(cli.parents[1]),
            'TERM': 'xterm',
            'NO_COLOR': '1',
        }
        if extra_env:
            env.update(extra_env)
        return subprocess.run(
            ['bash', str(cli), *args],
            input=stdin_text,
            capture_output=True,
            text=True,
            timeout=20,
            env=env,
        )

    def test_shell_scripts_pass_syntax_checks(self):
        for shell_bin, path in [
            ('bash', CBT_SH),
            ('sh', ENTRYPOINT_SH),
            ('sh', RESOLVER_SH),
        ]:
            res = subprocess.run([shell_bin, '-n', str(path)], capture_output=True, text=True)
            self.assertEqual(0, res.returncode, f'{path}: {res.stderr}')

    def test_non_root_runs_unmodified_cbt_sh_without_root_guard(self):
        tmp, root, bindir = self._make_cli_workspace()
        try:
            res = self._run_cli(root / 'scripts' / 'cbt.sh', bindir, ['help'])
            self.assertEqual(0, res.returncode, res.stderr)
            self.assertIn('config', res.stdout)
            self.assertIn('sync', res.stdout)
            self.assertNotIn('sudo ./scripts/cbt.sh', res.stdout)
        finally:
            tmp.cleanup()

    def test_podman_and_podman_compose_auto_detected_and_host_mountpoints_created(self):
        tmp, root, bindir = self._make_cli_workspace()
        try:
            log = root / 'podman.log'
            _write_exec(
                bindir / 'podman',
                '''#!/bin/bash
printf 'PODMAN:%s\\n' "$*" >> "$STUB_LOG"
case "${1:-}" in
    info) exit 0 ;;
    compose) exit 1 ;;
    ps) printf 'cbt_php\\n'; exit 0 ;;
    exec)
        if [[ "$*" == *"cat > /var/www/cbt-config/.env.tmp"* ]]; then
            cat > "$STUB_SYNCED_ENV"
        fi
        exit 0 ;;
esac
exit 0
''',
            )
            _write_exec(
                bindir / 'podman-compose',
                '''#!/bin/bash
printf 'PODMAN_COMPOSE:%s\\n' "$*" >> "$STUB_LOG"
exit 0
''',
            )
            synced_env = root / 'synced_container.env'
            res = self._run_cli(
                root / 'scripts' / 'cbt.sh',
                bindir,
                ['docker', 'up'],
                extra_env={'STUB_LOG': str(log), 'STUB_SYNCED_ENV': str(synced_env)},
            )
            self.assertEqual(0, res.returncode, res.stderr)
            logged = log.read_text()
            self.assertIn(f'PODMAN_COMPOSE:-p cbt-mf -f {root}/docker-compose.yml up -d --build', logged)
            self.assertTrue((root / 'src' / 'vendor').is_dir())
            self.assertTrue((root / 'src' / 'public' / 'static').is_dir())
            self.assertTrue((root / 'src' / 'public' / 'ui-bundle').is_dir())
            self.assertTrue((root / '.runtime' / 'nginx' / 'html').is_dir())
            self.assertTrue((root / 'docker' / 'mariadb' / 'init').is_dir())
            self.assertTrue(synced_env.is_file())
            self.assertIn("app.baseURL = 'https://lama.example.id/'", synced_env.read_text())
        finally:
            tmp.cleanup()

    def test_docker_up_migrates_legacy_host_bindmounts_into_volumes(self):
        tmp, root, bindir = self._make_cli_workspace()
        try:
            (root / 'src' / 'vendor').mkdir(parents=True)
            (root / 'src' / 'vendor' / 'autoload.php').write_text('<?php // legacy autoload\n')
            (root / 'src' / 'public' / 'ui-bundle').mkdir(parents=True)
            (root / 'src' / 'public' / 'ui-bundle' / 'manifest.json').write_text('{"version":"legacy1"}')
            (root / 'src' / 'public' / 'static').mkdir(parents=True)
            (root / 'src' / 'public' / 'static' / 'ujian1.html').write_text('<html>legacy</html>')
            (root / 'src' / 'public' / 'uploads' / 'questions').mkdir(parents=True)
            (root / 'src' / 'public' / 'uploads' / 'questions' / 'q1.png').write_bytes(PNG_1X1)
            (root / 'src' / 'writable' / 'logs').mkdir(parents=True)
            (root / 'src' / 'writable' / 'logs' / 'log-2026-11-01.log').write_text('legacy log\n')

            log = root / 'migrate.log'
            _write_exec(
                bindir / 'docker',
                '''#!/bin/bash
printf 'DOCKER:%s\\n' "$*" >> "$STUB_LOG"
case "${1:-}" in
    info) exit 0 ;;
    compose) exit 0 ;;
    ps) printf 'cbt_php\\n'; exit 0 ;;
    exec)
        if [[ "$*" == *"test -f "* ]] || [[ "$*" == *"ls -A /var/www/html/public/static"* ]]; then
            exit 1
        fi
        # Drain streamed tar stdin cleanly so pipe does not break.
        cat >/dev/null
        exit 0 ;;
esac
exit 0
''',
            )

            res = self._run_cli(
                root / 'scripts' / 'cbt.sh',
                bindir,
                ['docker', 'up'],
                extra_env={'STUB_LOG': str(log)},
            )
            self.assertEqual(0, res.returncode, res.stderr)
            logged = log.read_text()
            self.assertIn("tar -C '/var/www/html/vendor'", logged)
            self.assertIn("tar -C '/var/www/html/public/ui-bundle'", logged)
            self.assertIn("tar -C '/var/www/html/public/static'", logged)
            self.assertIn("tar -C '/var/www/html/public/uploads' --skip-old-files", logged)
            self.assertIn("tar -C '/var/www/html/writable' --skip-old-files", logged)
            self.assertIn('--user 33:33 cbt_php touch /var/www/html/writable/.cbt-host-migrated', logged)
        finally:
            tmp.cleanup()

    def test_falls_back_to_podman_when_docker_daemon_unreachable(self):
        tmp, root, bindir = self._make_cli_workspace()
        try:
            log = root / 'runtime.log'
            _write_exec(
                bindir / 'docker',
                '''#!/bin/bash
printf 'DOCKER:%s\\n' "$*" >> "$STUB_LOG"
if [ "${1:-}" = "info" ]; then
    exit 1
fi
exit 1
''',
            )
            _write_exec(
                bindir / 'podman',
                '''#!/bin/bash
printf 'PODMAN:%s\\n' "$*" >> "$STUB_LOG"
case "${1:-}" in
    info) exit 0 ;;
    compose)
        if [ "${2:-}" = "version" ]; then exit 0; fi
        exit 0 ;;
    ps) printf 'cbt_php\\n'; exit 0 ;;
esac
exit 0
''',
            )
            res = self._run_cli(
                root / 'scripts' / 'cbt.sh',
                bindir,
                ['docker', 'status'],
                extra_env={'STUB_LOG': str(log)},
            )
            self.assertEqual(0, res.returncode, res.stderr)
            logged = log.read_text()
            self.assertIn('PODMAN:compose version', logged)
            self.assertIn(f'PODMAN:compose -p cbt-mf -f {root}/docker-compose.yml ps', logged)
        finally:
            tmp.cleanup()

    def test_missing_podman_compose_fails_fast_before_install_prompts(self):
        tmp, root, bindir = self._make_cli_workspace()
        try:
            env_file = root / 'src' / '.env'
            before_env = env_file.read_text()
            _write_exec(
                bindir / 'podman',
                '''#!/bin/bash
if [ "${1:-}" = "info" ]; then exit 0; fi
if [ "${1:-}" = "compose" ]; then
    echo "Error: looking up compose provider failed" >&2
    exit 125
fi
exit 0
''',
            )
            for cmd in (['install'], ['docker', 'status']):
                with self.subTest(cmd=cmd):
                    res = self._run_cli(root / 'scripts' / 'cbt.sh', bindir, cmd)
                    self.assertNotEqual(0, res.returncode)
                    self.assertIn('Provider Compose untuk Podman belum terpasang', res.stderr)
                    self.assertIn('podman-compose', res.stderr)
                    self.assertNotIn('looking up compose provider failed', res.stderr)
            self.assertEqual(before_env, env_file.read_text())
        finally:
            tmp.cleanup()

    def test_podman_prefers_docker_compose_via_podman_socket_when_available(self):
        tmp, root, bindir = self._make_cli_workspace()
        sock_server = None
        try:
            log = root / 'compose.log'
            _write_exec(
                bindir / 'podman',
                '''#!/bin/bash
if [ "${1:-}" = "info" ]; then exit 0; fi
if [ "${1:-}" = "compose" ]; then exit 125; fi
exit 0
''',
            )
            _write_exec(
                bindir / 'docker-compose',
                '''#!/bin/bash
printf 'DOCKER_COMPOSE:%s|HOST=%s\\n' "$*" "${DOCKER_HOST:-}" >> "$STUB_LOG"
exit 0
''',
            )
            _write_exec(
                bindir / 'podman-compose',
                '''#!/bin/bash
printf 'PODMAN_COMPOSE:%s\\n' "$*" >> "$STUB_LOG"
exit 0
''',
            )

            # 1) Tanpa socket & tanpa DOCKER_HOST -> fallback ke podman-compose
            res_fallback = self._run_cli(
                root / 'scripts' / 'cbt.sh',
                bindir,
                ['docker', 'status'],
                extra_env={'STUB_LOG': str(log), 'XDG_RUNTIME_DIR': str(root / 'no-sock')},
            )
            self.assertEqual(0, res_fallback.returncode, res_fallback.stderr)
            self.assertIn(f'PODMAN_COMPOSE:-p cbt-mf -f {root}/docker-compose.yml ps', log.read_text())

            # 2) Dengan podman.sock aktif -> pilih docker-compose + injeksi DOCKER_HOST
            log.unlink()
            xdg_dir = Path(tempfile.mkdtemp(prefix='cbt-sock-'))
            try:
                sock_dir = xdg_dir / 'podman'
                sock_dir.mkdir(parents=True)
                sock_path = sock_dir / 'podman.sock'
                sock_server = socket.socket(socket.AF_UNIX, socket.SOCK_STREAM)
                sock_server.bind(str(sock_path))

                res_sock = self._run_cli(
                    root / 'scripts' / 'cbt.sh',
                    bindir,
                    ['docker', 'status'],
                    extra_env={'STUB_LOG': str(log), 'XDG_RUNTIME_DIR': str(xdg_dir)},
                )
                self.assertEqual(0, res_sock.returncode, res_sock.stderr)
                logged = log.read_text()
                self.assertIn(f'DOCKER_COMPOSE:-p cbt-mf -f {root}/docker-compose.yml ps|HOST=unix://{sock_path}', logged)
                self.assertNotIn('PODMAN_COMPOSE:', logged)
            finally:
                if sock_server is not None:
                    sock_server.close()
                shutil.rmtree(xdg_dir, ignore_errors=True)
        finally:
            tmp.cleanup()

    def test_explicit_cbt_container_cli_and_compose_overrides(self):
        tmp, root, bindir = self._make_cli_workspace()
        try:
            log = root / 'override.log'
            _write_exec(
                bindir / 'docker',
                '''#!/bin/bash
printf 'DOCKER:%s\\n' "$*" >> "$STUB_LOG"
exit 0
''',
            )
            _write_exec(
                bindir / 'podman',
                '''#!/bin/bash
printf 'PODMAN:%s\\n' "$*" >> "$STUB_LOG"
exit 0
''',
            )
            res = self._run_cli(
                root / 'scripts' / 'cbt.sh',
                bindir,
                ['docker', 'status'],
                extra_env={
                    'STUB_LOG': str(log),
                    'CBT_CONTAINER_CLI': 'podman',
                    'CBT_COMPOSE_CMD': 'podman compose',
                },
            )
            self.assertEqual(0, res.returncode, res.stderr)
            logged = log.read_text()
            self.assertIn(f'PODMAN:compose -p cbt-mf -f {root}/docker-compose.yml ps', logged)
            self.assertNotIn('DOCKER:', logged)
        finally:
            tmp.cleanup()

    def test_config_updates_keep_host_env_0600_and_sync_to_volume(self):
        tmp, root, bindir = self._make_cli_workspace()
        try:
            log = root / 'sync.log'
            synced = root / 'volume_env'
            _write_exec(
                bindir / 'podman',
                '''#!/bin/bash
printf 'PODMAN:%s\\n' "$*" >> "$STUB_LOG"
case "${1:-}" in
    ps) printf 'cbt_php\\n'; exit 0 ;;
    exec)
        if [[ "$*" == *"cat > /var/www/cbt-config/.env.tmp"* ]]; then
            cat > "$STUB_SYNCED_ENV"
        fi
        exit 0 ;;
esac
exit 0
''',
            )
            res = self._run_cli(
                root / 'scripts' / 'cbt.sh',
                bindir,
                ['config', 'base-url', 'https://baru.example.sch.id/'],
                extra_env={'STUB_LOG': str(log), 'STUB_SYNCED_ENV': str(synced)},
            )
            self.assertEqual(0, res.returncode, res.stderr)
            host_env = root / 'src' / '.env'
            self.assertEqual(0o600, stat.S_IMODE(host_env.stat().st_mode))
            self.assertIn("app.baseURL = 'https://baru.example.sch.id/'", host_env.read_text())
            self.assertIn("app.baseURL = 'https://baru.example.sch.id/'", synced.read_text())

            # Manual edit on host + explicit `config sync`
            host_env.write_text(host_env.read_text() + "INTRUDER_TOKEN='tok123'\n")
            res2 = self._run_cli(
                root / 'scripts' / 'cbt.sh',
                bindir,
                ['config', 'sync'],
                extra_env={'STUB_LOG': str(log), 'STUB_SYNCED_ENV': str(synced)},
            )
            self.assertEqual(0, res2.returncode, res2.stderr)
            self.assertIn("INTRUDER_TOKEN='tok123'", synced.read_text())
        finally:
            tmp.cleanup()

    def test_composer_bundle_logo_log_rotate_and_reset_target_container_volumes(self):
        tmp, root, bindir = self._make_cli_workspace()
        try:
            log = root / 'ops.log'
            streamed_logo = root / 'container_logo.png'
            _write_exec(
                bindir / 'docker',
                '''#!/bin/bash
printf 'DOCKER:%s\\n' "$*" >> "$STUB_LOG"
case "${1:-}" in
    info) exit 0 ;;
    ps) printf 'cbt_php\\ncbt_db\\ncbt_redis\\n'; exit 0 ;;
    exec)
        if [[ "$*" == *"redis-cli FLUSHALL"* ]]; then
            printf 'OK\\n'
        elif [[ "$*" == *"/var/www/html/public/uploads/kiosk/"* ]]; then
            cat > "$STUB_LOGO_OUT"
        fi
        exit 0 ;;
esac
exit 0
''',
            )

            # 1. app composer passes --user 33:33 & writable COMPOSER_HOME
            res_comp = self._run_cli(
                root / 'scripts' / 'cbt.sh',
                bindir,
                ['app', 'composer', 'install', '--no-dev'],
                extra_env={'STUB_LOG': str(log), 'STUB_LOGO_OUT': str(streamed_logo)},
            )
            self.assertEqual(0, res_comp.returncode, res_comp.stderr)
            self.assertIn(
                'DOCKER:exec --user 33:33 -e COMPOSER_HOME=/tmp/.composer -it cbt_php composer install --no-dev',
                log.read_text(),
            )

            # 2. bundle build --logo streams into container volume without writing host src/public/uploads
            logo_src = root / 'school.png'
            logo_src.write_bytes(PNG_1X1)
            log.write_text('')
            res_bundle = self._run_cli(
                root / 'scripts' / 'cbt.sh',
                bindir,
                ['bundle', 'build', '--logo', str(logo_src)],
                extra_env={'STUB_LOG': str(log), 'STUB_LOGO_OUT': str(streamed_logo)},
            )
            self.assertEqual(0, res_bundle.returncode, res_bundle.stderr)
            self.assertEqual(PNG_1X1, streamed_logo.read_bytes())
            self.assertFalse((root / 'src' / 'public' / 'uploads').exists())
            bundle_log = log.read_text()
            self.assertIn('--user 33:33 cbt_php mkdir -p /var/www/html/public/uploads/kiosk', bundle_log)
            self.assertIn('--user 33:33 cbt_php php spark cbt:build-ui-bundle --logo uploads/kiosk/logo_', bundle_log)

            # 3. log-rotate executes inside container volume as 33:33
            log.write_text('')
            res_rot = self._run_cli(
                root / 'scripts' / 'cbt.sh',
                bindir,
                ['log-rotate'],
                extra_env={'STUB_LOG': str(log), 'STUB_LOGO_OUT': str(streamed_logo)},
            )
            self.assertEqual(0, res_rot.returncode, res_rot.stderr)
            self.assertIn('DOCKER:exec --user 33:33 cbt_php sh -eu -c', log.read_text())

            # 4. reset-install removes host src/.env AND container /var/www/cbt-config/.env + volume data
            log.write_text('')
            res_reset = self._run_cli(
                root / 'scripts' / 'cbt.sh',
                bindir,
                ['reset-install'],
                stdin_text='reset-install\n',
                extra_env={'STUB_LOG': str(log), 'STUB_LOGO_OUT': str(streamed_logo)},
            )
            self.assertEqual(0, res_reset.returncode, res_reset.stderr)
            self.assertFalse((root / 'src' / '.env').exists())
            reset_log = log.read_text()
            self.assertIn('DOCKER:exec cbt_php rm -f /var/www/cbt-config/.env', reset_log)
            self.assertIn('DOCKER:exec --user 33:33 cbt_php sh -c rm -rf /var/www/html/public/uploads/questions/*', reset_log)
        finally:
            tmp.cleanup()

    def test_nginx_resolver_entrypoint_handles_docker_podman_and_ipv6(self):
        original_default = NGINX_DEFAULT_CONF.read_text()
        with tempfile.TemporaryDirectory() as td:
            root = Path(td)
            cases = [
                ('docker_dns', 'nameserver 127.0.0.11\noptions ndots:0\n', 'resolver 127.0.0.11 valid=30s;'),
                ('podman_aardvark', 'search dns.podman\nnameserver 10.89.0.1\nnameserver 8.8.8.8\n', 'resolver 10.89.0.1 valid=30s;'),
                ('ipv6_dns', 'nameserver fd00:10::1%eth0\n', 'resolver [fd00:10::1] valid=30s;'),
                ('empty_resolv', '# no nameservers\n', 'resolver 127.0.0.11 valid=30s;'),
            ]
            for name, resolv_txt, expected_line in cases:
                with self.subTest(name=name):
                    resolv = root / f'{name}.resolv'
                    dst = root / f'{name}.conf'
                    resolv.write_text(resolv_txt)
                    res = subprocess.run(
                        ['sh', str(RESOLVER_SH)],
                        capture_output=True,
                        text=True,
                        env={
                            'PATH': os.environ.get('PATH', '/usr/bin:/bin'),
                            'CBT_NGINX_SRC_CONF': str(NGINX_DEFAULT_CONF),
                            'CBT_NGINX_DST_CONF': str(dst),
                            'CBT_RESOLV_CONF': str(resolv),
                        },
                    )
                    self.assertEqual(0, res.returncode, res.stderr)
                    rendered = dst.read_text()
                    self.assertIn(expected_line, rendered)
                    self.assertNotIn('resolver 8.8.8.8', rendered)

            # IPv6 availability handling: keep `listen [::]:80;` only when if_inet6 has entries
            resolv_v4 = root / 'ipv4_only.resolv'
            resolv_v4.write_text('nameserver 10.89.0.1\n')
            inet6_present = root / 'if_inet6_on'
            inet6_present.write_text('00000000000000000000000000000001 01 80 10 80       lo\n')
            inet6_empty = root / 'if_inet6_empty'
            inet6_empty.write_text('')

            for label, proc_path, expect_v6 in [
                ('ipv6_enabled', str(inet6_present), True),
                ('ipv6_empty_proc', str(inet6_empty), False),
                ('ipv6_missing_proc', str(root / 'no_such_if_inet6'), False),
            ]:
                with self.subTest(ipv6_case=label):
                    dst = root / f'{label}.conf'
                    res = subprocess.run(
                        ['sh', str(RESOLVER_SH)],
                        capture_output=True,
                        text=True,
                        env={
                            'PATH': os.environ.get('PATH', '/usr/bin:/bin'),
                            'CBT_NGINX_SRC_CONF': str(NGINX_DEFAULT_CONF),
                            'CBT_NGINX_DST_CONF': str(dst),
                            'CBT_RESOLV_CONF': str(resolv_v4),
                            'CBT_IPV6_PROC': proc_path,
                        },
                    )
                    self.assertEqual(0, res.returncode, res.stderr)
                    rendered = dst.read_text()
                    self.assertIn('listen 80;', rendered)
                    if expect_v6:
                        self.assertIn('listen [::]:80;', rendered)
                    else:
                        self.assertNotIn('listen [::]:80;', rendered)
        # Source file in repo must stay completely unmodified.
        self.assertEqual(original_default, NGINX_DEFAULT_CONF.read_text())

    def test_php_entrypoint_seeds_volumes_fixes_permissions_and_syncs_env(self):
        with tempfile.TemporaryDirectory() as td:
            root = Path(td)
            bindir = root / 'bin'
            bindir.mkdir()
            _symlink_posix_tools(bindir)

            chown_log = root / 'chown.log'
            exec_log = root / 'exec.log'
            _write_exec(bindir / 'id', '#!/bin/bash\n[ "${1:-}" = "-u" ] && echo 0 || /usr/bin/id "$@"\n')
            _write_exec(bindir / 'chown', '#!/bin/bash\nprintf "%s\\n" "$*" >> "$TEST_CHOWN_LOG"\nexit 0\n')
            _write_exec(bindir / 'docker-php-entrypoint', '#!/bin/bash\nprintf "EXEC:%s\\n" "$*" >> "$TEST_EXEC_LOG"\nexit 0\n')

            tuning_conf = root / 'zzz-tuning.conf'
            patched_entrypoint = root / 'entrypoint.sh'
            patched_entrypoint.write_text(
                ENTRYPOINT_SH.read_text().replace(
                    '/usr/local/etc/php-fpm.d/zzz-tuning.conf',
                    str(tuning_conf),
                )
            )
            patched_entrypoint.chmod(0o755)

            app_dir = root / 'app'
            cfg_dir = root / 'cbt-config'
            seed_dir = root / 'seed'
            (app_dir / 'public').mkdir(parents=True)
            cfg_dir.mkdir()
            (seed_dir / 'writable' / 'uploads').mkdir(parents=True)
            (seed_dir / 'writable' / '.htaccess').write_text('Deny from all\n')
            (seed_dir / 'writable' / 'index.html').write_text('no access\n')
            (seed_dir / 'uploads').mkdir(parents=True)
            (seed_dir / 'uploads' / '.gitkeep').write_text('')
            (seed_dir / 'uploads' / 'sample.png').write_bytes(PNG_1X1)
            (app_dir / '.env').write_text("app.baseURL = 'https://cbt.example/'\n")
            (app_dir / '.env').chmod(0o600)

            env = {
                'PATH': str(bindir),
                'CBT_APP_DIR': str(app_dir),
                'CBT_CONFIG_DIR': str(cfg_dir),
                'CBT_SEED_DIR': str(seed_dir),
                'TEST_CHOWN_LOG': str(chown_log),
                'TEST_EXEC_LOG': str(exec_log),
            }

            res = subprocess.run(['sh', str(patched_entrypoint), 'php-fpm'], capture_output=True, text=True, env=env)
            self.assertEqual(0, res.returncode, res.stderr)
            self.assertTrue((app_dir / 'writable' / '.htaccess').is_file())
            self.assertTrue((app_dir / 'writable' / 'index.html').is_file())
            self.assertEqual(PNG_1X1, (app_dir / 'public' / 'uploads' / 'sample.png').read_bytes())
            self.assertTrue((cfg_dir / '.env').is_file())
            self.assertEqual(0o640, stat.S_IMODE((cfg_dir / '.env').stat().st_mode))
            self.assertEqual(0o700, stat.S_IMODE((app_dir / 'writable' / 'imports').stat().st_mode))
            self.assertIn('0:33', chown_log.read_text())
            self.assertIn('EXEC:php-fpm', exec_log.read_text())

            # Removing host .env removes stale synced .env on next boot
            (app_dir / '.env').unlink()
            res2 = subprocess.run(['sh', str(patched_entrypoint), 'php-fpm'], capture_output=True, text=True, env=env)
            self.assertEqual(0, res2.returncode, res2.stderr)
            self.assertFalse((cfg_dir / '.env').exists())

    def test_compose_dockerfile_and_env_resolution_invariants(self):
        compose = yaml.safe_load(COMPOSE_YML.read_text())
        services = compose['services']

        for svc_name in ('nginx', 'cloudflared', 'mariadb', 'redis'):
            self.assertTrue(
                services[svc_name]['image'].startswith('docker.io/'),
                f'{svc_name} image must be qualified with docker.io/',
            )

        dockerfile_txt = DOCKERFILE.read_text()
        self.assertIn('FROM docker.io/library/php:8.3-fpm', dockerfile_txt)
        self.assertIn('COPY --from=docker.io/library/composer:latest', dockerfile_txt)

        nginx_vols = services['nginx']['volumes']
        self.assertTrue(any(v.startswith('./src/public:/var/www/html/public') for v in nginx_vols))
        self.assertFalse(any(v.startswith('./src:/var/www/html') for v in nginx_vols))
        self.assertFalse(any('app_config_data' in v for v in nginx_vols))
        self.assertTrue(any(v == 'writable_data:/var/www/html/writable:ro' for v in nginx_vols))
        self.assertTrue(any('/etc/nginx/cbt/default.conf:ro' in v for v in nginx_vols))
        self.assertTrue(any('/docker-entrypoint.d/15-cbt-resolver.sh:ro' in v for v in nginx_vols))

        self.assertEqual([], services['cron']['entrypoint'])
        self.assertEqual('33:33', services['cron']['user'])
        self.assertIn('healthcheck', services['php'])
        php_env = '\n'.join(services['php']['environment'])
        for env_key in (
            'PHP_FPM_MAX_CHILDREN',
            'PHP_FPM_START_SERVERS',
            'PHP_FPM_MIN_SPARE_SERVERS',
            'PHP_FPM_MAX_SPARE_SERVERS',
            'PHP_FPM_MAX_REQUESTS',
            'PHP_FPM_REQUEST_TERMINATE_TIMEOUT',
        ):
            self.assertIn(env_key, php_env)
        for dependent in ('nginx', 'import-worker', 'websocket', 'cron'):
            self.assertEqual('service_healthy', services[dependent]['depends_on']['php']['condition'])

        for vol_name in ('vendor_data', 'writable_data', 'uploads_data', 'static_data', 'ui_bundle_data', 'app_config_data'):
            self.assertIn(vol_name, compose['volumes'])

        self.assertTrue((ROOT / 'docker' / 'mariadb' / 'init' / '.gitkeep').is_file())
        paths_php = (ROOT / 'src' / 'app' / 'Config' / 'Paths.php').read_text()
        index_php = (ROOT / 'src' / 'public' / 'index.php').read_text()
        self.assertIn('/var/www/cbt-config', paths_php)
        self.assertIn('CBT_ENV_DIR', paths_php)
        self.assertIn('/var/www/cbt-config/.env', index_php)
        self.assertIn('CBT_ENV_DIR', index_php)

    def test_tune_set_validates_and_writes_expanded_tuning_keys(self):
        tmp, root, bindir = self._make_cli_workspace()
        try:
            _write_exec(bindir / 'docker', '#!/bin/bash\n[ "${1:-}" = "compose" ] && [ "${2:-}" = "version" ] && exit 0\nexit 0\n')
            env_file = root / '.env'
            env_file.chmod(0o600)

            updates = [
                ('PHP_FPM_MAX_CHILDREN', '24', 'docker up'),
                ('PHP_FPM_START_SERVERS', '6', 'docker up'),
                ('PHP_FPM_MIN_SPARE_SERVERS', '4', 'docker up'),
                ('PHP_FPM_MAX_SPARE_SERVERS', '12', 'docker up'),
                ('PHP_FPM_MAX_REQUESTS', '500', 'docker up'),
                ('PHP_FPM_REQUEST_TERMINATE_TIMEOUT', '60s', 'docker up'),
                ('DB_BUFFER_POOL', '1G', 'up -d mariadb'),
                ('DB_MAX_CONNECTIONS', '600', 'up -d mariadb'),
            ]
            for key, value, hint in updates:
                res = self._run_cli(root / 'scripts' / 'cbt.sh', bindir, ['tune', 'set', key, value])
                self.assertEqual(0, res.returncode, res.stderr)
                self.assertIn(hint, res.stdout)

            text = env_file.read_text()
            self.assertEqual(0o600, stat.S_IMODE(env_file.stat().st_mode))
            for key, value, _ in updates:
                self.assertIn(f"{key}='{value}'", text)

            for key, bad_val in [
                ('PHP_FPM_MAX_CHILDREN', '0'),
                ('PHP_FPM_REQUEST_TERMINATE_TIMEOUT', '60ms'),
                ('DB_BUFFER_POOL', 'bad'),
                ('UNKNOWN_TUNE_KEY', '1'),
            ]:
                bad = self._run_cli(root / 'scripts' / 'cbt.sh', bindir, ['tune', 'set', key, bad_val])
                self.assertNotEqual(0, bad.returncode)
            self.assertEqual(text, env_file.read_text())
        finally:
            tmp.cleanup()


if __name__ == '__main__':
    unittest.main()
