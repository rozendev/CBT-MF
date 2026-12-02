import os
import re
import stat
import subprocess
import tempfile
import unittest
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
CBT_SH = ROOT / 'scripts' / 'cbt.sh'
INSTALL_SH = ROOT / 'install.sh'


class CbtInstallCliTest(unittest.TestCase):
    def _make_workspace(self, with_docker: bool = True, prefix: str = 'ujian') -> tuple[tempfile.TemporaryDirectory, Path, Path, Path]:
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
        printf '{prefix}_php\\n{prefix}_mariadb\\n{prefix}_nginx\\n{prefix}_redis\\n'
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

    def _run(self, script: Path, bindir: Path, log_file: Path, args: list[str], stdin_text: str = '', bare_path: bool = False) -> subprocess.CompletedProcess:
        env = dict(os.environ)
        env['PATH'] = str(bindir) if bare_path else f"{bindir}:{env.get('PATH', '')}"
        env['FAKE_DOCKER_LOG'] = str(log_file)
        env['NO_COLOR'] = '1'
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

    def test_install_help_lists_auto_and_custom_modes(self):
        tmp, root, bindir, log_file = self._make_workspace()
        try:
            res = self._run(root / 'install.sh', bindir, log_file, ['--help'])
            self.assertEqual(0, res.returncode, res.stderr)
            self.assertIn('--auto', res.stdout)
            self.assertIn('--custom', res.stdout)
            self.assertIn('--admin-pass', res.stdout)
        finally:
            tmp.cleanup()

    def test_auto_install_generates_strong_secrets_normalizes_url_and_sets_0600(self):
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

            # URL dinormalisasi dengan trailing slash
            self.assertIn("app.baseURL = 'https://cbt.sekolah.sch.id/'", app_env)
            self.assertIn("INSTALLER_LOCKED=true", app_env)

            # Kredensial DB, Root, Redis ter-generate acak 48 hex & konsisten antara .env dan src/.env
            db_pass = re.search(r"^DB_PASSWORD='([a-f0-9]{48})'$", root_env, re.M)
            root_pass = re.search(r"^MYSQL_ROOT_PASSWORD='([a-f0-9]{48})'$", root_env, re.M)
            redis_pass = re.search(r"^REDIS_PASSWORD='([a-f0-9]{48})'$", root_env, re.M)
            self.assertIsNotNone(db_pass, root_env)
            self.assertIsNotNone(root_pass, root_env)
            self.assertIsNotNone(redis_pass, root_env)
            self.assertNotEqual(db_pass.group(1), root_pass.group(1))
            self.assertIn(f"database.default.password = '{db_pass.group(1)}'", app_env)

            # Password Admin acak 16 karakter kuat dicetak di ringkasan
            admin_pw_match = re.search(r'Password\s*:\s*([A-Za-z0-9]{16})\b', res.stdout)
            self.assertIsNotNone(admin_pw_match, res.stdout)
            gen_pw = admin_pw_match.group(1)
            self.assertTrue(any(c.isupper() for c in gen_pw))
            self.assertTrue(any(c.islower() for c in gen_pw))
            self.assertTrue(any(c.isdigit() for c in gen_pw))

            # Token honeypot disulih ke .runtime tanpa mengubah template
            token_match = re.search(r"^INTRUDER_TOKEN='([a-f0-9]{64})'$", app_env, re.M)
            self.assertIsNotNone(token_match, app_env)
            runtime_403 = (root / '.runtime' / 'nginx' / 'html' / 'errors' / '403.html').read_text()
            self.assertIn(f"var TOKEN = '{token_match.group(1)}';", runtime_403)
            self.assertIn("PLACEHOLDER", (root / 'docker' / 'nginx' / 'html' / 'errors' / '403.html').read_text())

            # Re-install --auto mempertahankan kredensial DB/Redis/Token yang sudah ada di .env
            res2 = self._run(root / 'install.sh', bindir, log_file, ['--auto'])
            self.assertEqual(0, res2.returncode, res2.stderr)
            root_env2 = (root / '.env').read_text()
            app_env2 = (root / 'src' / '.env').read_text()
            self.assertIn(f"DB_PASSWORD='{db_pass.group(1)}'", root_env2)
            self.assertIn(f"MYSQL_ROOT_PASSWORD='{root_pass.group(1)}'", root_env2)
            self.assertIn(f"REDIS_PASSWORD='{redis_pass.group(1)}'", root_env2)
            self.assertIn(f"INTRUDER_TOKEN='{token_match.group(1)}'", app_env2)
            self.assertIn("app.baseURL = 'https://cbt.sekolah.sch.id/'", app_env2)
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
            # Hanya 4 baris: URL default (Enter), username default (Enter), password auto (Enter), CF token kosong (Enter)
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

    def test_custom_mode_accepts_custom_db_prefix_and_strong_manual_passwords(self):
        tmp, root, bindir, log_file = self._make_workspace(prefix='smp1')
        try:
            # Urutan prompt --custom:
            # dbname, dbuser, prefix, cf_token, baseurl, admin_user, redis_pass(empty=auto),
            # db_pass(manual >=12), db_pass_verify, admin_pass(manual >=8), admin_pass_verify
            stdin_lines = '\n'.join([
                'sekolah_db',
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
            self.assertIn("DB_DATABASE='sekolah_db'", root_env)
            self.assertIn("DB_USERNAME='sekolah_usr'", root_env)
            self.assertIn("DB_PASSWORD='DbPassSangatKuat123!'", root_env)
            self.assertIn("CONTAINER_PHP='smp1_php'", root_env)
            self.assertIn("app.baseURL = 'https://ujian.smp1.sch.id/'", app_env)
            # Password manual tidak dicetak plaintext di ringkasan
            self.assertNotIn('AdminKuat#2026', res.stdout)
        finally:
            tmp.cleanup()

    def test_install_wrapper_fails_cleanly_when_no_container_runtime(self):
        tmp, root, bindir, log_file = self._make_workspace(with_docker=False)
        try:
            # Sediakan utilitas minimal tanpa docker/podman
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
