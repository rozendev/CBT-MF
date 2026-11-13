import os
import re
import shutil
import subprocess
import tempfile
import unittest
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
CBT_SH = ROOT / 'scripts' / 'cbt.sh'

ROOT_GUARD = (
    '[ "$EUID" -eq 0 ] || die "Script ini harus dijalankan sebagai root (gunakan sudo).\n'
    'Contoh: sudo bash scripts/cbt.sh"'
)


class CbtDbUnbanCliTest(unittest.TestCase):
    def _make_workspace(self, env_content: str | None = None, running_containers: tuple[str, ...] = ('test_php', 'test_db')) -> tuple[tempfile.TemporaryDirectory, Path, Path, Path]:
        tmp = tempfile.TemporaryDirectory()
        root = Path(tmp.name)
        scripts = root / 'scripts'
        scripts.mkdir()
        bindir = root / 'bin'
        bindir.mkdir()

        raw = CBT_SH.read_text()
        self.assertIn(ROOT_GUARD, raw)
        cli = scripts / 'cbt.sh'
        cli.write_text(raw.replace(ROOT_GUARD, ':', 1))
        cli.chmod(0o755)

        if env_content is not None:
            (root / '.env').write_text(env_content)

        log_file = root / 'docker.log'
        containers_str = '\\n'.join(running_containers)
        docker_stub = bindir / 'docker'
        docker_stub.write_text(f'''#!/bin/bash
printf '%s\\n' "$*" >> "$FAKE_DOCKER_LOG"
if [ "${{1:-}}" = "ps" ]; then
    printf '{containers_str}\\n'
    exit 0
fi
if [ "${{1:-}}" = "exec" ]; then
    printf 'DOCKER_EXEC:%s\\n' "$*"
    exit "${{FAKE_DOCKER_EXEC_EXIT:-0}}"
fi
exit 0
''')
        docker_stub.chmod(0o755)
        return tmp, cli, bindir, log_file

    def _run_cli(self, cli: Path, bindir: Path, log_file: Path, args: list[str], stdin_text: str = '', exec_exit: int = 0) -> subprocess.CompletedProcess:
        env = dict(os.environ)
        env['PATH'] = f"{bindir}:{env.get('PATH', '')}"
        env['FAKE_DOCKER_LOG'] = str(log_file)
        env['FAKE_DOCKER_EXEC_EXIT'] = str(exec_exit)
        env['NO_COLOR'] = '1'
        return subprocess.run(
            ['bash', str(cli), *args],
            input=stdin_text,
            capture_output=True,
            text=True,
            timeout=20,
            env=env,
        )

    def test_bash_syntax_check(self):
        res = subprocess.run(['bash', '-n', str(CBT_SH)], capture_output=True, text=True, timeout=10)
        self.assertEqual(0, res.returncode, res.stderr)

    def test_help_and_menu_render_under_three_env_states(self):
        for label, env_content in [
            ('complete', "CONTAINER_PHP='test_php'\nCONTAINER_DB='test_db'\nCONTAINER_REDIS='test_redis'\n"),
            ('empty', ''),
            ('absent', None),
        ]:
            with self.subTest(env=label):
                tmp, cli, bindir, log_file = self._make_workspace(env_content=env_content)
                try:
                    help_res = self._run_cli(cli, bindir, log_file, ['help'])
                    self.assertEqual(0, help_res.returncode, help_res.stderr)
                    self.assertRegex(help_res.stdout, r'unban-admin\s+Buka ban atau kunci akun admin')

                    menu_res = self._run_cli(cli, bindir, log_file, [], stdin_text='00\n')
                    self.assertEqual(0, menu_res.returncode, menu_res.stderr)
                    db_match = re.search(r'^\s*\[(\d+)\]\s+Database\b', menu_res.stdout, re.M)
                    self.assertIsNotNone(db_match, menu_res.stdout)

                    submenu_res = self._run_cli(cli, bindir, log_file, [], stdin_text=f"{db_match.group(1)}\n00\n00\n")
                    self.assertEqual(0, submenu_res.returncode, submenu_res.stderr)
                    self.assertRegex(submenu_res.stdout, r'\[06\]\s+unban-admin\s+Buka ban atau kunci akun admin')
                finally:
                    tmp.cleanup()

    def test_interactive_db_submenu_dispatches_unban_admin_default_and_all(self):
        tmp, cli, bindir, log_file = self._make_workspace(
            env_content="CONTAINER_PHP='test_php'\nCONTAINER_DB='test_db'\n"
        )
        try:
            menu_res = self._run_cli(cli, bindir, log_file, [], stdin_text='00\n')
            db_num = re.search(r'^\s*\[(\d+)\]\s+Database\b', menu_res.stdout, re.M).group(1)

            sub_res = self._run_cli(cli, bindir, log_file, [], stdin_text=f'{db_num}\n00\n00\n')
            unban_num = re.search(r'^\s*\[(\d+)\]\s+unban-admin\b', sub_res.stdout, re.M).group(1)

            # Select Database -> unban-admin -> press Enter (default admin) -> Enter pause -> 00 -> 00
            run_default = self._run_cli(cli, bindir, log_file, [], stdin_text=f'{db_num}\n{unban_num}\n\n\n00\n00\n')
            self.assertEqual(0, run_default.returncode, run_default.stderr)
            logged = log_file.read_text()
            self.assertIn('exec --user 33:33 test_php php spark auth:unban-admin --list', logged)
            self.assertIn('exec --user 33:33 test_php php spark auth:unban-admin --user admin', logged)

            log_file.write_text('')
            run_all = self._run_cli(cli, bindir, log_file, [], stdin_text=f'{db_num}\n{unban_num}\n--all\n\n00\n00\n')
            self.assertEqual(0, run_all.returncode, run_all.stderr)
            self.assertIn('exec --user 33:33 test_php php spark auth:unban-admin --all', log_file.read_text())

            log_file.write_text('')
            run_cancel = self._run_cli(cli, bindir, log_file, [], stdin_text=f'{db_num}\n{unban_num}\nq\n\n00\n00\n')
            self.assertEqual(0, run_cancel.returncode, run_cancel.stderr)
            self.assertIn('Dibatalkan.', run_cancel.stdout)
            self.assertNotIn('auth:unban-admin --user', log_file.read_text())
            self.assertNotIn('auth:unban-admin --all', log_file.read_text())
        finally:
            tmp.cleanup()

    def test_cli_flags_and_positional_username(self):
        tmp, cli, bindir, log_file = self._make_workspace(
            env_content="CONTAINER_PHP='test_php'\nCONTAINER_DB='test_db'\n"
        )
        try:
            cases = [
                (['db', 'unban-admin', 'panitia1'], 'exec --user 33:33 test_php php spark auth:unban-admin --user panitia1'),
                (['db', 'unban-admin', '--user', 'panitia2'], 'exec --user 33:33 test_php php spark auth:unban-admin --user panitia2'),
                (['db', 'unban-admin', '--all'], 'exec --user 33:33 test_php php spark auth:unban-admin --all'),
                (['db', 'unban-admin', '--list'], 'exec --user 33:33 test_php php spark auth:unban-admin --list'),
            ]
            for args, expected in cases:
                with self.subTest(args=args):
                    log_file.write_text('')
                    res = self._run_cli(cli, bindir, log_file, args)
                    self.assertEqual(0, res.returncode, res.stderr)
                    self.assertIn(expected, log_file.read_text())

            help_res = self._run_cli(cli, bindir, log_file, ['db', 'unban-admin', '--help'])
            self.assertEqual(0, help_res.returncode, help_res.stderr)
            self.assertIn('Pemakaian:', help_res.stdout)

            bad_res = self._run_cli(cli, bindir, log_file, ['db', 'unban-admin', '--bogus'])
            self.assertNotEqual(0, bad_res.returncode)
            self.assertIn('Opsi tidak dikenal', bad_res.stderr)
        finally:
            tmp.cleanup()

    def test_missing_container_fails_with_clear_error(self):
        tmp, cli, bindir, log_file = self._make_workspace(
            env_content="CONTAINER_PHP='test_php'\nCONTAINER_DB='test_db'\n",
            running_containers=('test_php',),
        )
        try:
            res = self._run_cli(cli, bindir, log_file, ['db', 'unban-admin', '--all'])
            self.assertNotEqual(0, res.returncode)
            self.assertIn("Container 'test_db' tidak berjalan", res.stderr)
        finally:
            tmp.cleanup()


if __name__ == '__main__':
    unittest.main()
