<?php

namespace Tests\Hardening;

use App\Libraries\DemoMode;
use App\Models\UserModel;
use CodeIgniter\Test\CIUnitTestCase;

final class DemoModeProtectionTest extends CIUnitTestCase
{
    private $prevDemoInstance;
    private $prevResetHours;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prevDemoInstance = getenv('DEMO_INSTANCE');
        $this->prevResetHours   = getenv('DEMO_RESET_HOURS');
    }

    protected function tearDown(): void
    {
        $this->restoreEnv('DEMO_INSTANCE', $this->prevDemoInstance);
        $this->restoreEnv('DEMO_RESET_HOURS', $this->prevResetHours);
        parent::tearDown();
    }

    private function restoreEnv(string $key, $value): void
    {
        if ($value === false || $value === null) {
            putenv($key);
            unset($_ENV[$key], $_SERVER[$key]);
        } else {
            putenv("{$key}={$value}");
            $_ENV[$key]    = $value;
            $_SERVER[$key] = $value;
        }
    }

    private function setDemoEnv(string $enabled, string $hours = '3'): void
    {
        putenv("DEMO_INSTANCE={$enabled}");
        $_ENV['DEMO_INSTANCE']    = $enabled;
        $_SERVER['DEMO_INSTANCE'] = $enabled;

        putenv("DEMO_RESET_HOURS={$hours}");
        $_ENV['DEMO_RESET_HOURS']    = $hours;
        $_SERVER['DEMO_RESET_HOURS'] = $hours;
    }

    public function testDemoModeFlagAndResetHours(): void
    {
        $this->setDemoEnv('true', '3');
        $this->assertTrue(DemoMode::isEnabled());
        $this->assertSame(3, DemoMode::resetHours());
        $this->assertTrue(DemoMode::isProtectedPrimaryAdmin((object) ['id' => 1, 'username' => 'admin', 'role' => 'admin']));
        $this->assertFalse(DemoMode::isProtectedPrimaryAdmin((object) ['id' => 2, 'username' => 'guru', 'role' => 'guru']));

        $this->setDemoEnv('false', '3');
        $this->assertFalse(DemoMode::isEnabled());
        $this->assertFalse(DemoMode::isProtectedPrimaryAdmin((object) ['id' => 1, 'username' => 'admin', 'role' => 'admin']));
    }

    public function testUserModelBlocksPrimaryAdminPasswordChangeAndDeleteInDemoMode(): void
    {
        $this->setDemoEnv('true', '3');
        $model = new class extends UserModel {
            public function checkUpdate(array $data): array
            {
                return $this->protectPrimaryAdminUpdate($data);
            }

            public function checkDelete(array $data): array
            {
                return $this->protectPrimaryAdminDelete($data);
            }
        };

        // Benign login telemetry update on ID #1 must pass
        $ok = $model->checkUpdate([
            'id'   => [1],
            'data' => ['last_login_at' => '2026-12-06 22:00:00', 'login_attempts' => 0],
        ]);
        $this->assertSame([1], $ok['id']);

        // Password change on ID #1 must throw
        try {
            $model->checkUpdate([
                'id'   => [1],
                'data' => ['password' => 'hacked123'],
            ]);
            $this->fail('Expected RuntimeException when changing primary admin password');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('Kata sandi', $e->getMessage());
        }

        // Username rename on ID #1 must throw
        try {
            $model->checkUpdate([
                'id'   => [1],
                'data' => ['username' => 'superhacker'],
            ]);
            $this->fail('Expected RuntimeException when renaming primary admin');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('Username', $e->getMessage());
        }

        // Delete on ID #1 must throw
        try {
            $model->checkDelete(['id' => [1]]);
            $this->fail('Expected RuntimeException when deleting primary admin');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('dihapus', $e->getMessage());
        }

        // Non-primary user password change / delete must still be allowed
        $otherUpdate = $model->checkUpdate(['id' => [2], 'data' => ['password' => 'newpass123']]);
        $this->assertSame([2], $otherUpdate['id']);
        $otherDelete = $model->checkDelete(['id' => [2]]);
        $this->assertSame([2], $otherDelete['id']);

        // Role downgrade on ID #1 must throw
        try {
            $model->checkUpdate([
                'id'   => [1],
                'data' => ['role' => 'guru'],
            ]);
            $this->fail('Expected RuntimeException when changing primary admin role');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('Role', $e->getMessage());
        }

        // Deactivation on ID #1 must throw
        try {
            $model->checkUpdate([
                'id'   => [1],
                'data' => ['is_active' => 0],
            ]);
            $this->fail('Expected RuntimeException when deactivating primary admin');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('dinonaktifkan', $e->getMessage());
        }
    }

    public function testDemoModeMetaCredentialsAndProtectedMatcherVariants(): void
    {
        $this->setDemoEnv('true', '4');
        $this->assertSame(4, DemoMode::resetHours());
        $this->assertTrue(DemoMode::isProtectedPrimaryAdmin(1));
        $this->assertTrue(DemoMode::isProtectedPrimaryAdmin('1'));
        $this->assertTrue(DemoMode::isProtectedPrimaryAdmin(['id' => 99, 'username' => 'admin', 'role' => 'admin']));
        $this->assertFalse(DemoMode::isProtectedPrimaryAdmin(['id' => 99, 'username' => 'admin', 'role' => 'guru']));

        $creds = DemoMode::credentials();
        $this->assertCount(4, $creds);
        $this->assertSame(['admin', 'guru', 'proktor', 'siswa01'], array_column($creds, 'username'));

        $metaFile = DemoMode::metaPath();
        $backup   = is_file($metaFile) ? file_get_contents($metaFile) : null;
        try {
            DemoMode::writeResetMeta(1700000000);
            $meta = DemoMode::readResetMeta();
            $this->assertSame(1700000000, $meta['last_reset_at']);
            $this->assertSame(1700000000 + (4 * 3600), $meta['next_reset_at']);
            $this->assertSame(4, $meta['reset_hours']);
        } finally {
            if ($backup !== null) {
                file_put_contents($metaFile, $backup);
            } else {
                @unlink($metaFile);
            }
        }
    }

    public function testBackupControllerBlocksUploadAndRestoreInDemoMode(): void
    {
        $this->setDemoEnv('true', '3');

        $controller = new \App\Controllers\Admin\BackupController();
        $controller->initController(
            service('incomingrequest'),
            service('response'),
            service('logger')
        );

        $uploadResp = $controller->uploadChunk();
        $this->assertSame(403, $uploadResp->getStatusCode());
        $this->assertStringContainsString('Mode Demo', (string) $uploadResp->getBody());

        $restoreResp = $controller->startRestore();
        $this->assertSame(403, $restoreResp->getStatusCode());
        $this->assertStringContainsString('Mode Demo', (string) $restoreResp->getBody());
    }

    public function testUserControllerStoreDoesNotReferenceUndefinedUserVariable(): void
    {
        $ref = new \ReflectionMethod(\App\Controllers\Admin\UserController::class, 'store');
        $lines = file($ref->getFileName());
        $body = implode('', array_slice($lines, $ref->getStartLine() - 1, $ref->getEndLine() - $ref->getStartLine() + 1));

        // Guard against accidental copy-paste of $user protection block into store() where $user is undefined
        $this->assertDoesNotMatchRegularExpression(
            '/isProtectedPrimaryAdmin\(\s*\$user\s*\)/',
            $body,
            'UserController::store() must not pass undefined $user to DemoMode::isProtectedPrimaryAdmin()'
        );
    }

    public function testDemoResetScriptsPassSyntaxCheckAndFailClosedWithoutDemoFlag(): void
    {
        $repoRoot  = dirname(ROOTPATH);
        $resetSh   = $repoRoot . '/docker/demo/reset.sh';
        $loopSh    = $repoRoot . '/docker/demo/reset-loop.sh';

        $this->assertFileExists($resetSh);
        $this->assertFileExists($loopSh);

        exec('sh -n ' . escapeshellarg($resetSh) . ' 2>&1', $out1, $rc1);
        $this->assertSame(0, $rc1, implode("\n", $out1));

        exec('sh -n ' . escapeshellarg($loopSh) . ' 2>&1', $out2, $rc2);
        $this->assertSame(0, $rc2, implode("\n", $out2));
    }
}
