<?php

declare(strict_types=1);

namespace Tests\Hardening;

use PHPUnit\Framework\TestCase;

/**
 * Verifikasi kontrak standarisasi Page Refresh, Auto-Reload & Async Region
 * agar tidak ada regresi auto-reload mendadak atau inkonsistensi UX.
 */
final class PageRefreshStandardizationTest extends TestCase
{
    private function readRepoFile(string $relativePath): string
    {
        $fullPath = dirname(ROOTPATH) . '/' . ltrim($relativePath, '/');
        $this->assertFileExists($fullPath);
        return (string) file_get_contents($fullPath);
    }

    public function testSuspendAndBackupHaveNoSuddenAutoReload(): void
    {
        $suspend = $this->readRepoFile('src/app/Views/admin/suspend/index.php');
        $this->assertStringNotContainsString(
            'window.location.reload()',
            $suspend,
            'suspend/index.php tidak boleh memanggil window.location.reload() saat modal progress kosong.'
        );

        $backup = $this->readRepoFile('src/app/Views/admin/settings/backup.php');
        $this->assertStringNotContainsString(
            'window.location.reload()',
            $backup,
            'settings/backup.php tidak boleh auto-reload saat timer Vault mencapai 00:00.'
        );
        $this->assertStringContainsString('id="vaultExpiredBanner"', $backup);
        $this->assertStringContainsString('Buka Ulang Vault', $backup);
    }

    public function testKioskDevicesAndUsersAvoidUnnecessaryFullReload(): void
    {
        $devices = $this->readRepoFile('src/app/Views/admin/kiosk/devices.php');
        $this->assertStringNotContainsString(
            'window.location.reload()',
            $devices,
            'kiosk/devices.php harus menghapus baris secara in-place di Alpine tanpa reload.'
        );
        $this->assertStringContainsString('this.devices = this.devices.filter', $devices);

        $users = $this->readRepoFile('src/app/Views/admin/users/index.php');
        $this->assertStringContainsString('window.__refreshUsersAsyncRegion', $users);
        $this->assertStringContainsString('syncGroupSelects: true', $users);
    }

    public function testAdminListPagesUseAsyncRegionWithoutOnchangeFormSubmit(): void
    {
        $helper = $this->readRepoFile('src/public/assets/admin-async-region.js');
        $this->assertStringContainsString('window.CbtAdminAsyncRegion', $helper);
        $this->assertStringContainsString('history.pushState', $helper);
        $this->assertStringContainsString("window.addEventListener('popstate'", $helper);

        $pages = [
            'src/app/Views/admin/modules/index.php'  => 'modulesAsyncRegion',
            'src/app/Views/admin/subjects/index.php' => 'subjectsAsyncRegion',
            'src/app/Views/admin/tests/index.php'    => 'testsAsyncRegion',
        ];

        foreach ($pages as $path => $regionId) {
            $src = $this->readRepoFile($path);
            $this->assertStringNotContainsString(
                'onchange="this.form.submit()"',
                $src,
                "{$path} tidak boleh lagi memakai onchange=\"this.form.submit()\"."
            );
            $this->assertStringContainsString('id="' . $regionId . '"', $src);
            $this->assertStringContainsString('admin-async-region.js', $src);
            $this->assertStringContainsString("regionId: '{$regionId}'", $src);
        }

        $tests = $this->readRepoFile('src/app/Views/admin/tests/index.php');
        $this->assertStringContainsString('window.__testsAsyncRegion.refresh()', $tests);
    }

    public function testExamUnbanReloadAndModeDriftTransitionsAreStandardized(): void
    {
        $take   = $this->readRepoFile('src/app/Views/student/exam/take.php');
        $examJs = $this->readRepoFile('src/public/assets/exam-app.js');
        $bundle = $this->readRepoFile('src/app/Views/bundle/exam.php');
        $static = $this->readRepoFile('src/app/Views/admin/static/static_exam_template.php');

        // Tidak ada lagi jeda tidak seragam 1000ms pada reload unban
        $this->assertStringNotContainsString('setTimeout(() => window.location.reload(), 1000)', $take);
        $this->assertStringNotContainsString('setTimeout(() => window.location.reload(), 1000)', $examJs);

        // Semua reload unban men-set window.isSubmitting = true & jeda 1200ms
        $this->assertMatchesRegularExpression('/window\.isSubmitting\s*=\s*true;\s*setTimeout\(\(\)\s*=>\s*window\.location\.reload\(\),\s*1200\)/', $take);
        $this->assertMatchesRegularExpression('/window\.isSubmitting\s*=\s*true;\s*setTimeout\(\(\)\s*=>\s*window\.location\.reload\(\),\s*1200\)/', $examJs);
        $this->assertMatchesRegularExpression('/window\.isSubmitting\s*=\s*true;\s*setTimeout\(function\s*\(\)\s*\{\s*window\.location\.reload\(\);\s*\},\s*1200\)/', $bundle);

        // Mode drift memakai transisi informatif (~800ms)
        $this->assertStringContainsString('redirectForModeDrift(', $take);
        $this->assertStringContainsString('redirectForModeDrift(', $examJs);
        $this->assertStringContainsString('Mode ujian diperbarui', $static);
    }
}
