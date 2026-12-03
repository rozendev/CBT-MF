import importlib.util
import os
import re
import socket
import stat
import subprocess
import tempfile
import unittest
from pathlib import Path

import yaml

ROOT = Path(__file__).resolve().parents[2]
CBT_SH = ROOT / 'scripts' / 'cbt.sh'
INSTALL_SH = ROOT / 'install.sh'
COMPOSE_YML = ROOT / 'docker-compose.yml'
COMPOSE_HOST_PORT_YML = ROOT / 'docker-compose.host-port.yml'
ENV_EXAMPLE = ROOT / '.env.example'
BACKUP_SERVER_PY = ROOT / 'docker' / 'backup-service' / 'server.py'


class CbtInstallCliTest(unittest.TestCase):
    def _make_workspace(self, with_docker: bool = True) -> tuple[tempfile.TemporaryDirectory, Path, Path, Path]:
        tmp = tempfile.TemporaryDirectory()
        root = Path(tmp.name)
        (root / 'scripts').mkdir()
        (root / 'src').mkdir()
        (root / 'docker' / 'nginx' / 'html' / 'errors').mkdir(parents=True)
        bindir = root / 'bin'
        bindir.mkdir()

        cli = root / 'scripts' / 'cbt.sh'
        cli.write_text(CBT_SH.read_text())
        cli.chmod(0o755)

        wrapper = root / 'install.sh'
        wrapper.write_text(INSTALL_SH.read_text())
        wrapper.chmod(0o755)

        (root / 'docker-compose.yml').write_text(COMPOSE_YML.read_text())
        (root / 'docker-compose.host-port.yml').write_text(COMPOSE_HOST_PORT_YML.read_text())

        for err_page in ('403.html', '404.html'):
            (root / 'docker' / 'nginx' / 'html' / 'errors' / err_page).write_text(
                "<script>var TOKEN = 'PLACEHOLDER';</script>\n"
            )

        log_file = root / 'docker.log'
        if with_docker:
            docker_stub = bindir / 'docker'
            docker_stub.write_text(f'''#!/bin/bash
printf '%s\\n' "$*" >> "$FAKE_DOCKER_LOG"
case "${{1:-}}" in
    compose)
        if [ "${{2:-}}" = "version" ]; then
            echo "Docker Compose version v2.29.0"
            exit 0
        fi
        exit 0
        ;;
    ps)
        if [ -f "{root}/.env" ]; then
            if [[ "$*" == *"Ports"* ]]; then
                exit 0
            fi
            grep -E '^CONTAINER_(PHP|DB|NGINX|REDIS|WEBSOCKET)=' "{root}/.env" \
                | sed -E "s/^[^=]+='?([^']*)'?$/\\1/"
        fi
        exit 0
        ;;
    exec)
        if [[ "$*" == *"password_hash"* ]]; then
            printf '$2y$10$fakehashedpasswordvalue12345678901234567890123456789012'
            exit 0
        fi
        if [[ "$*" == *"addslashes"* ]]; then
            cat
            exit 0
        fi
        exit 0
        ;;
    *)
        exit 0
        ;;
esac
''')
            docker_stub.chmod(0o755)

        return tmp, root, bindir, log_file

    def _run(
        self,
        script: Path,
        bindir: Path,
        log_file: Path,
        args: list[str],
        stdin_text: str = '',
        bare_path: bool = False,
        extra_env: dict[str, str] | None = None,
    ) -> subprocess.CompletedProcess:
        env = dict(os.environ)
        env['PATH'] = str(bindir) if bare_path else f"{bindir}:{env.get('PATH', '')}"
        env['FAKE_DOCKER_LOG'] = str(log_file)
        env['NO_COLOR'] = '1'
        if extra_env:
            env.update(extra_env)
        return subprocess.run(
            ['bash', str(script), *args],
            input=stdin_text,
            capture_output=True,
            text=True,
            timeout=25,
            env=env,
        )

    def test_bash_syntax_for_install_and_cbt_scripts(self):
        for path in (CBT_SH, INSTALL_SH):
            res = subprocess.run(['bash', '-n', str(path)], capture_output=True, text=True, timeout=10)
            self.assertEqual(0, res.returncode, f"{path}: {res.stderr}")

    def test_compose_is_fail_closed_and_env_example_has_zero_defaults(self):
        compose = yaml.safe_load(COMPOSE_YML.read_text())
        self.assertNotIn('name', compose, 'docker-compose.yml tidak boleh meng-hardcode name:')
        self.assertNotIn('ports', compose['services']['nginx'], 'docker-compose.yml harus fail-closed (0 port host)')
        self.assertIn('80', [str(p) for p in compose['services']['nginx'].get('expose', [])])

        host_port = yaml.safe_load(COMPOSE_HOST_PORT_YML.read_text())
        self.assertEqual(['${APP_PORT}:80'], host_port['services']['nginx']['ports'])

        # Pastikan .env.example tidak menyertakan default kredensial/nama/port apa pun
        for raw_line in ENV_EXAMPLE.read_text().splitlines():
            line = raw_line.strip()
            if not line or line.startswith('#'):
                continue
            key, _, val = line.partition('=')
            self.assertEqual('', val.strip(), f".env.example tidak boleh memiliki default untuk {key}: {val!r}")

    def test_install_help_lists_auto_custom_port_and_project_options(self):
        tmp, root, bindir, log_file = self._make_workspace()
        try:
            res = self._run(root / 'install.sh', bindir, log_file, ['--help'])
            self.assertEqual(0, res.returncode, res.stderr)
            for flag in ('--auto', '--custom', '--admin-pass', '--port', '--project', '--cf-token'):
                self.assertIn(flag, res.stdout)
        finally:
            tmp.cleanup()

    def test_auto_install_generates_zero_default_random_identity_db_with_symbols_and_idempotent_reinstall(self):
        tmp, root, bindir, log_file = self._make_workspace()
        try:
            res = self._run(
                root / 'install.sh',
                bindir,
                log_file,
                ['--auto', '--url', 'https://cbt.sekolah.sch.id'],
            )
            self.assertEqual(0, res.returncode, f"STDOUT:\n{res.stdout}\nSTDERR:\n{res.stderr}")

            root_env = (root / '.env').read_text()
            app_env = (root / 'src' / '.env').read_text()

            # Izin 0600 pada kedua berkas .env
            self.assertEqual(0o600, stat.S_IMODE((root / '.env').stat().st_mode))
            self.assertEqual(0o600, stat.S_IMODE((root / 'src' / '.env').stat().st_mode))

            # Identitas instance acak (bukan cbt-mf / ujian)
            proj_m = re.search(r"^COMPOSE_PROJECT_NAME='(cbt-[a-f0-9]{10})'$", root_env, re.M)
            self.assertIsNotNone(proj_m, root_env)
            prefix_m = re.search(r"^CONTAINER_PHP='(cbt_[a-f0-9]{10})_php'$", root_env, re.M)
            self.assertIsNotNone(prefix_m, root_env)

            # Nama DB acak: diawali huruf, panjang 22 <= 54, memuat huruf besar, huruf kecil, angka, DAN simbol
            db_name_m = re.search(r"^DB_DATABASE='([^']+)'$", root_env, re.M)
            self.assertIsNotNone(db_name_m, root_env)
            db_name = db_name_m.group(1)
            self.assertNotEqual('cbt-mf', db_name)
            self.assertTrue(db_name[0].isalpha(), db_name)
            self.assertLessEqual(len(db_name), 54)
            self.assertTrue(any(c.isupper() for c in db_name), db_name)
            self.assertTrue(any(c.islower() for c in db_name), db_name)
            self.assertTrue(any(c.isdigit() for c in db_name), db_name)
            self.assertTrue(any(c in '_+@-' or c == '^' for c in db_name), db_name)
            self.assertIn(f"database.default.database = '{db_name}'", app_env)

            # Validasi kompatibilitas DB_DATABASE bersimbol terhadap regex sidecar backup Python
            backup_re_m = re.search(r'SAFE_DB_NAME_RE\s*=\s*re\.compile\(r"([^"]+)"\)', BACKUP_SERVER_PY.read_text())
            self.assertIsNotNone(backup_re_m)
            self.assertRegex(db_name, backup_re_m.group(1))

            # DB_USERNAME acak (bukan cbt_user)
            db_user_m = re.search(r"^DB_USERNAME='(u_[A-Za-z0-9]{14})'$", root_env, re.M)
            self.assertIsNotNone(db_user_m, root_env)
            self.assertIn(f"database.default.username = '{db_user_m.group(1)}'", app_env)

            # URL dinormalisasi dengan trailing slash
            self.assertIn("app.baseURL = 'https://cbt.sekolah.sch.id/'", app_env)
            self.assertIn("INSTALLER_LOCKED=true", app_env)

            # Kredensial DB, Root, Redis ter-generate acak 48 hex & konsisten
            db_pass = re.search(r"^DB_PASSWORD='([a-f0-9]{48})'$", root_env, re.M)
            root_pass = re.search(r"^MYSQL_ROOT_PASSWORD='([a-f0-9]{48})'$", root_env, re.M)
            redis_pass = re.search(r"^REDIS_PASSWORD='([a-f0-9]{48})'$", root_env, re.M)
            self.assertIsNotNone(db_pass, root_env)
            self.assertIsNotNone(root_pass, root_env)
            self.assertIsNotNone(redis_pass, root_env)
            self.assertNotEqual(db_pass.group(1), root_pass.group(1))
            self.assertIn(f"database.default.password = '{db_pass.group(1)}'", app_env)

            # Username & Password Admin acak (bukan 'admin') dicetak di ringkasan
            admin_user_m = re.search(r'Username\s*:\s*(adm_[a-z0-9]{8})\b', res.stdout)
            self.assertIsNotNone(admin_user_m, res.stdout)
            admin_pw_m = re.search(r'Password\s*:\s*([A-Za-z0-9_+@^-]{16})\s', res.stdout)
            self.assertIsNotNone(admin_pw_m, res.stdout)
            gen_pw = admin_pw_m.group(1)
            self.assertTrue(any(c.isupper() for c in gen_pw), gen_pw)
            self.assertTrue(any(c.islower() for c in gen_pw), gen_pw)
            self.assertTrue(any(c.isdigit() for c in gen_pw), gen_pw)
            self.assertTrue(any(c in '_+@-' or c == '^' for c in gen_pw), gen_pw)

            # Token honeypot disulih ke .runtime tanpa mengubah template
            token_match = re.search(r"^INTRUDER_TOKEN='([a-f0-9]{64})'$", app_env, re.M)
            self.assertIsNotNone(token_match, app_env)
            runtime_403 = (root / '.runtime' / 'nginx' / 'html' / 'errors' / '403.html').read_text()
            self.assertIn(f"var TOKEN = '{token_match.group(1)}';", runtime_403)
            self.assertIn("PLACEHOLDER", (root / 'docker' / 'nginx' / 'html' / 'errors' / '403.html').read_text())

            # Re-install --auto mempertahankan project, prefix, DB, kredensial, & token yang ada
            res2 = self._run(root / 'install.sh', bindir, log_file, ['--auto'])
            self.assertEqual(0, res2.returncode, res2.stderr)
            root_env2 = (root / '.env').read_text()
            app_env2 = (root / 'src' / '.env').read_text()
            self.assertIn(f"COMPOSE_PROJECT_NAME='{proj_m.group(1)}'", root_env2)
            self.assertIn(f"DB_DATABASE='{db_name}'", root_env2)
            self.assertIn(f"DB_USERNAME='{db_user_m.group(1)}'", root_env2)
            self.assertIn(f"DB_PASSWORD='{db_pass.group(1)}'", root_env2)
            self.assertIn(f"MYSQL_ROOT_PASSWORD='{root_pass.group(1)}'", root_env2)
            self.assertIn(f"REDIS_PASSWORD='{redis_pass.group(1)}'", root_env2)
            self.assertIn(f"INTRUDER_TOKEN='{token_match.group(1)}'", app_env2)
            self.assertIn("app.baseURL = 'https://cbt.sekolah.sch.id/'", app_env2)
        finally:
            tmp.cleanup()

    def test_auto_port_allocation_skips_busy_ports_and_multi_instance_isolated(self):
        tmp1, root1, bindir1, log1 = self._make_workspace()
        tmp2, root2, bindir2, log2 = self._make_workspace()
        try:
            # Simulasikan port 8080 dan 8081 sedang terpakai -> harus naik ke 8082
            res1 = self._run(
                root1 / 'install.sh',
                bindir1,
                log1,
                ['--auto'],
                extra_env={'CBT_PORT_BUSY_LIST': '8080,8081'},
            )
            self.assertEqual(0, res1.returncode, f"STDOUT:\n{res1.stdout}\nSTDERR:\n{res1.stderr}")
            env1 = (root1 / '.env').read_text()
            app1 = (root1 / 'src' / '.env').read_text()
            self.assertIn("APP_PORT='8082'", env1)
            self.assertIn("COMPOSE_FILE='docker-compose.yml:docker-compose.host-port.yml'", env1)
            self.assertIn(':8082/', app1)
            self.assertIn('docker-compose.host-port.yml', log1.read_text())

            # Instance ke-2 di folder terpisah (8080, 8081, 8082 terpakai -> 8083)
            res2 = self._run(
                root2 / 'install.sh',
                bindir2,
                log2,
                ['--auto'],
                extra_env={'CBT_PORT_BUSY_LIST': '8080,8081,8082'},
            )
            self.assertEqual(0, res2.returncode, f"STDOUT:\n{res2.stdout}\nSTDERR:\n{res2.stderr}")
            env2 = (root2 / '.env').read_text()
            self.assertIn("APP_PORT='8083'", env2)

            # Seluruh identitas & kredensial berbeda total antara instance 1 dan 2
            for key in ('COMPOSE_PROJECT_NAME', 'CONTAINER_PHP', 'DB_DATABASE', 'DB_USERNAME', 'DB_PASSWORD'):
                v1 = re.search(rf"^{key}='([^']+)'$", env1, re.M).group(1)
                v2 = re.search(rf"^{key}='([^']+)'$", env2, re.M).group(1)
                self.assertNotEqual(v1, v2, f"{key} bentrok antar instance!")
        finally:
            tmp1.cleanup()
            tmp2.cleanup()

    def test_auto_port_allocation_detects_real_listening_tcp_socket(self):
        tmp, root, bindir, log_file = self._make_workspace()
        sock = socket.socket(socket.AF_INET, socket.SOCK_STREAM)
        try:
            sock.setsockopt(socket.SOL_SOCKET, socket.SO_REUSEADDR, 1)
            sock.bind(('0.0.0.0', 0))
            sock.listen(1)
            busy_port = sock.getsockname()[1]

            # Uji langsung penolakan --port pada port yang benar-benar sedang LISTEN di OS
            res = self._run(
                root / 'install.sh',
                bindir,
                log_file,
                ['--auto', '--port', str(busy_port)],
            )
            self.assertNotEqual(0, res.returncode)
            self.assertIn(f'Port host {busy_port} sudah dipakai', res.stderr)
        finally:
            sock.close()
            tmp.cleanup()

    def test_cloudflare_active_closes_host_port_and_pause_resume_off_toggles_it(self):
        tmp, root, bindir, log_file = self._make_workspace()
        fake_cf_token = 'eyJhIjoiYWJjZGVmZ2hpamtsbW5vcHFyc3R1dnd4eXoxMjM0NTY3ODkwIn0='
        try:
            # 1. Instalasi dengan Cloudflare Tunnel aktif -> 0 port dibuka ke host
            res = self._run(
                root / 'install.sh',
                bindir,
                log_file,
                ['--auto', '--url', 'https://ujian.sekolah.sch.id/', '--cf-token', fake_cf_token],
            )
            self.assertEqual(0, res.returncode, f"STDOUT:\n{res.stdout}\nSTDERR:\n{res.stderr}")
            env_cf = (root / '.env').read_text()
            self.assertIn("COMPOSE_FILE='docker-compose.yml'", env_cf)
            self.assertIn("CF_TUNNEL_PAUSED='false'", env_cf)
            self.assertIn("APP_PORT=''", env_cf)
            self.assertIn('Tertutup (0 port host; Cloudflare Tunnel aktif)', res.stdout)
            nginx_c = re.search(r"^CONTAINER_NGINX='([^']+)'$", env_cf, re.M).group(1)
            proj_c = re.search(r"^COMPOSE_PROJECT_NAME='([^']+)'$", env_cf, re.M).group(1)
            self.assertIn(f'http://{nginx_c}:80', res.stdout)
            self.assertIn(f'{proj_c}_ujian_network', res.stdout)
            self.assertIn('JANGAN arahkan ke localhost:8080', res.stdout)
            compose_lines = [l for l in log_file.read_text().splitlines() if l.startswith('compose ')]
            self.assertTrue(any('up -d --build --remove-orphans' in l for l in compose_lines))
            self.assertFalse(any('docker-compose.host-port.yml' in l for l in compose_lines))

            # 1b. config show menampilkan CF Origin URL siap-copy
            res_show = self._run(root / 'scripts' / 'cbt.sh', bindir, log_file, ['config', 'show'])
            self.assertEqual(0, res_show.returncode, res_show.stderr)
            self.assertIn(f'http://{nginx_c}:80', res_show.stdout)
            self.assertIn(f'{proj_c}_ujian_network', res_show.stdout)

            # 2. Pause sementara -> token tetap tersimpan, port host dibuka (auto-allocate melewati 8080 yg sibuk -> 8081)
            log_file.write_text('')
            res_pause = self._run(
                root / 'scripts' / 'cbt.sh',
                bindir,
                log_file,
                ['config', 'cloudflare', 'pause', '--apply'],
                extra_env={'CBT_PORT_BUSY_LIST': '8080'},
            )
            self.assertEqual(0, res_pause.returncode, f"STDOUT:\n{res_pause.stdout}\nSTDERR:\n{res_pause.stderr}")
            env_paused = (root / '.env').read_text()
            self.assertIn(f"CF_TUNNEL_TOKEN='{fake_cf_token}'", env_paused)
            self.assertIn("CF_TUNNEL_PAUSED='true'", env_paused)
            self.assertIn("APP_PORT='8081'", env_paused)
            self.assertIn("COMPOSE_FILE='docker-compose.yml:docker-compose.host-port.yml'", env_paused)
            pause_log = log_file.read_text()
            self.assertIn('docker-compose.host-port.yml up -d --no-deps --force-recreate nginx', pause_log)

            # 3. Resume -> port host langsung tertutup lagi (tanpa docker-compose.host-port.yml)
            log_file.write_text('')
            res_resume = self._run(
                root / 'scripts' / 'cbt.sh',
                bindir,
                log_file,
                ['config', 'cloudflare', 'resume', '--apply'],
            )
            self.assertEqual(0, res_resume.returncode, f"STDOUT:\n{res_resume.stdout}\nSTDERR:\n{res_resume.stderr}")
            env_resumed = (root / '.env').read_text()
            self.assertIn("CF_TUNNEL_PAUSED='false'", env_resumed)
            self.assertIn("COMPOSE_FILE='docker-compose.yml'", env_resumed)
            resume_log = log_file.read_text()
            self.assertIn('up -d --no-deps --force-recreate nginx cloudflared', resume_log)
            self.assertNotIn('docker-compose.host-port.yml', resume_log)
            self.assertIn(f'http://{nginx_c}:80', res_resume.stdout)

            # 4. Off -> token dihapus & port host terbuka
            log_file.write_text('')
            res_off = self._run(
                root / 'scripts' / 'cbt.sh',
                bindir,
                log_file,
                ['config', 'cloudflare', 'off', '--apply'],
            )
            self.assertEqual(0, res_off.returncode, f"STDOUT:\n{res_off.stdout}\nSTDERR:\n{res_off.stderr}")
            env_off = (root / '.env').read_text()
            self.assertIn("CF_TUNNEL_TOKEN=''", env_off)
            self.assertIn("COMPOSE_FILE='docker-compose.yml:docker-compose.host-port.yml'", env_off)
            self.assertIn('docker-compose.host-port.yml up -d --no-deps --force-recreate nginx', log_file.read_text())
        finally:
            tmp.cleanup()

    def test_rejects_weak_and_default_admin_passwords(self):
        for bad_pass in ('1234567', 'admin', 'admin123', 'password123', '12345678'):
            with self.subTest(password=bad_pass):
                tmp, root, bindir, log_file = self._make_workspace()
                try:
                    res = self._run(
                        root / 'install.sh',
                        bindir,
                        log_file,
                        ['--auto', '--admin-user', 'admin', '--admin-pass', bad_pass],
                    )
                    self.assertNotEqual(0, res.returncode)
                    self.assertFalse((root / '.env').exists(), 'Env tidak boleh ditulis saat sandi lemah ditolak')
                finally:
                    tmp.cleanup()

    def test_quick_interactive_mode_needs_no_db_or_redis_prompts(self):
        tmp, root, bindir, log_file = self._make_workspace()
        try:
            # 4 baris kosong: URL auto (Enter), username acak (Enter), password acak (Enter), CF token kosong (Enter)
            res = self._run(
                root / 'scripts' / 'cbt.sh',
                bindir,
                log_file,
                ['install'],
                stdin_text='\n\n\n\n',
            )
            self.assertEqual(0, res.returncode, f"STDOUT:\n{res.stdout}\nSTDERR:\n{res.stderr}")
            self.assertNotIn('Masukkan nama database', res.stdout)
            self.assertNotIn('Masukkan password database', res.stdout)
            self.assertIn('AKSES LOGIN ADMIN', res.stdout)
            self.assertTrue((root / '.env').exists())
            self.assertTrue((root / 'src' / '.env').exists())
        finally:
            tmp.cleanup()

    def test_custom_mode_accepts_symbol_db_name_and_strong_manual_passwords(self):
        tmp, root, bindir, log_file = self._make_workspace()
        try:
            stdin_lines = '\n'.join([
                'Sekolah_9+Db@2026^a',
                'sekolah_usr',
                'smp1',
                '',
                'https://ujian.smp1.sch.id',
                'superadmin',
                '',
                'DbPassSangatKuat123!',
                'DbPassSangatKuat123!',
                'AdminKuat#2026',
                'AdminKuat#2026',
                '',
            ])
            res = self._run(
                root / 'scripts' / 'cbt.sh',
                bindir,
                log_file,
                ['install', '--custom'],
                stdin_text=stdin_lines,
            )
            self.assertEqual(0, res.returncode, f"STDOUT:\n{res.stdout}\nSTDERR:\n{res.stderr}")
            root_env = (root / '.env').read_text()
            app_env = (root / 'src' / '.env').read_text()
            self.assertIn("DB_DATABASE='Sekolah_9+Db@2026^a'", root_env)
            self.assertIn("DB_USERNAME='sekolah_usr'", root_env)
            self.assertIn("DB_PASSWORD='DbPassSangatKuat123!'", root_env)
            self.assertIn("CONTAINER_PHP='smp1_php'", root_env)
            self.assertIn("app.baseURL = 'https://ujian.smp1.sch.id/'", app_env)
            # Password manual tidak dicetak plaintext di ringkasan
            self.assertNotIn('AdminKuat#2026', res.stdout)
        finally:
            tmp.cleanup()

    def test_db_rename_admin_targets_only_default_superadmin_and_invalidates_redis(self):
        tmp, root, bindir, log_file = self._make_workspace()
        sql_log = root / 'sql.log'
        try:
            # Siapkan .env terpasang
            (root / '.env').write_text(
                "COMPOSE_PROJECT_NAME='cbt-1122334455'\n"
                "DB_DATABASE='Db_9+Test@2026^x'\n"
                "DB_USERNAME='u_TestUser123456'\n"
                "DB_PASSWORD='secret_password_123456'\n"
                "MYSQL_ROOT_PASSWORD='root_password_123456'\n"
                "REDIS_PASSWORD='redis_password_123456'\n"
                "CONTAINER_PHP='cbt_1122334455_php'\n"
                "CONTAINER_DB='cbt_1122334455_mariadb'\n"
                "CONTAINER_REDIS='cbt_1122334455_redis'\n"
                "CONTAINER_NGINX='cbt_1122334455_nginx'\n"
            )
            (root / '.env').chmod(0o600)

            # Ganti stub docker agar merespons query SELECT/UPDATE mariadb & mencatat SQL
            (bindir / 'docker').write_text(f'''#!/bin/bash
printf '%s\\n' "$*" >> "$FAKE_DOCKER_LOG"
case "${{1:-}}" in
    ps)
        printf 'cbt_1122334455_php\\ncbt_1122334455_mariadb\\ncbt_1122334455_redis\\ncbt_1122334455_nginx\\n'
        exit 0
        ;;
    exec)
        if [[ "$*" == *"mariadb "* ]]; then
            sql=$(cat)
            printf '%s\\n---\\n' "$sql" >> "{sql_log}"
            if [[ "$sql" == *"SELECT id, username FROM users"* ]]; then
                printf '1\\tadm_k7x9p2m4\\n'
            elif [[ "$sql" == *"SELECT id FROM users WHERE username"* ]]; then
                if [[ "$sql" == *"'taken_user'"* ]]; then
                    printf '9\\n'
                fi
            elif [[ "$sql" == *"UPDATE users SET username"* ]]; then
                printf '1\\n'
            fi
            exit 0
        fi
        exit 0
        ;;
    *)
        exit 0
        ;;
esac
''')
            (bindir / 'docker').chmod(0o755)

            # 1. Tolak username yang sudah dipakai user lain
            res_dup = self._run(root / 'scripts' / 'cbt.sh', bindir, log_file, ['db', 'rename-admin', 'taken_user'])
            self.assertNotEqual(0, res_dup.returncode)
            self.assertIn('sudah digunakan', res_dup.stderr)

            # 2. Tolak username tidak valid (< 3 karakter)
            res_bad = self._run(root / 'scripts' / 'cbt.sh', bindir, log_file, ['db', 'rename-admin', 'ab'])
            self.assertNotEqual(0, res_bad.returncode)
            self.assertIn('minimal 3 karakter', res_bad.stderr)

            # 3. Berhasil rename HANYA superadmin default (ID #1) + invalidate Redis
            res_ok = self._run(root / 'scripts' / 'cbt.sh', bindir, log_file, ['db', 'rename-admin', 'kepsek_utama'])
            self.assertEqual(0, res_ok.returncode, f"STDOUT:\n{res_ok.stdout}\nSTDERR:\n{res_ok.stderr}")
            self.assertIn('adm_k7x9p2m4', res_ok.stdout)
            self.assertIn('kepsek_utama', res_ok.stdout)
            sql_recorded = sql_log.read_text()
            self.assertIn("WHERE role = 'admin' AND deleted_at IS NULL ORDER BY id ASC LIMIT 1", sql_recorded)
            self.assertIn("UPDATE users SET username = @new_u, auth_version = COALESCE(auth_version, 1) + 1 WHERE id = 1 AND role = 'admin' LIMIT 1", sql_recorded)
            self.assertIn('redis-cli DEL user_auth_state:1 user_login_token:1', log_file.read_text())
        finally:
            tmp.cleanup()

    def test_install_wrapper_fails_cleanly_when_no_container_runtime(self):
        tmp, root, bindir, log_file = self._make_workspace(with_docker=False)
        try:
            for util in ('dirname', 'bash', 'cat'):
                found = subprocess.run(['which', util], capture_output=True, text=True).stdout.strip()
                if found:
                    os.symlink(found, bindir / util)
            res = self._run(root / 'install.sh', bindir, log_file, ['--auto'], bare_path=True)
            self.assertNotEqual(0, res.returncode)
            self.assertIn('Docker atau Podman belum terpasang', res.stderr)
        finally:
            tmp.cleanup()


if __name__ == '__main__':
    unittest.main()
