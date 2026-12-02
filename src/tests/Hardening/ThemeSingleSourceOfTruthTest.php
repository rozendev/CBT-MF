<?php

declare(strict_types=1);

namespace Tests\Hardening;

use PHPUnit\Framework\TestCase;

/**
 * Guard anti-regresi Single Source of Truth tema & dark mode lintas permukaan
 * (Admin, Proctor, Siswa Web, Ujian Dinamis/Statis, dan Kiosk EXAMBRO).
 */
final class ThemeSingleSourceOfTruthTest extends TestCase
{
    private function readRepoFile(string $relativePath): string
    {
        $fullPath = dirname(ROOTPATH) . '/' . ltrim($relativePath, '/');
        $this->assertFileExists($fullPath);
        return (string) file_get_contents($fullPath);
    }

    public function testThemeSsotCssAndJsDefineDualAttributesAndSwal2Skin(): void
    {
        $css = $this->readRepoFile('src/public/assets/css/cbt-theme.css');
        $this->assertStringContainsString(':root[data-theme="dark"]', $css);
        $this->assertStringContainsString(':root[data-kiosk-theme="dark"]', $css);
        $this->assertStringContainsString('.swal2-popup', $css);
        $this->assertStringContainsString('background: var(--bg-surface', $css);
        $this->assertStringContainsString('--color-background:', $css);
        $this->assertStringContainsString('--kiosk-card:', $css);

        $js = $this->readRepoFile('src/public/assets/cbt-theme.js');
        $this->assertStringContainsString('window.CbtTheme', $js);
        $this->assertStringContainsString("root.setAttribute('data-theme'", $js);
        $this->assertStringContainsString("window.addEventListener('kiosk_theme_changed'", $js);
    }

    public function testAllWebLayoutsAndExamShellsLoadThemeSsotWithoutDuplicatedSwal2Surface(): void
    {
        $targets = [
            'src/app/Views/layouts/admin.php',
            'src/app/Views/layouts/proctor.php',
            'src/app/Views/layouts/student.php',
            'src/app/Views/student/exam/take.php',
            'src/app/Views/admin/static/static_exam_template.php',
        ];

        foreach ($targets as $path) {
            $src = $this->readRepoFile($path);
            $this->assertStringContainsString('assets/css/cbt-theme.css', $src, "{$path} wajib memuat cbt-theme.css");
        }

        // Admin & Proctor tidak lagi menduplikasi .swal2-title / .swal2-cancel lokal
        $admin   = $this->readRepoFile('src/app/Views/layouts/admin.php');
        $proctor = $this->readRepoFile('src/app/Views/layouts/proctor.php');
        $this->assertStringNotContainsString('.swal2-title {', $admin);
        $this->assertStringNotContainsString('.swal2-title {', $proctor);

        // Siswa memiliki toggle tema dan memuat cbt-theme.js
        $student = $this->readRepoFile('src/app/Views/layouts/student.php');
        $this->assertStringContainsString('assets/cbt-theme.js', $student);
        $this->assertStringContainsString('data-theme-toggle', $student);
    }

    public function testKioskBundleSelect2AndKotlinSyncBothThemeAttributes(): void
    {
        $select2Css = $this->readRepoFile('src/public/assets/css/cbt-select2.css');
        $this->assertStringContainsString('[data-kiosk-theme="dark"]', $select2Css);
        $this->assertStringContainsString('select.swal2-select + .select2-container', $select2Css);

        $kioskCss = $this->readRepoFile('src/public/assets/kiosk-bundle.css');
        $this->assertStringContainsString(':root[data-theme="dark"] .kiosk-bundle', $kioskCss);
        $this->assertStringContainsString(':root[data-kiosk-theme="dark"] .kiosk-bundle', $kioskCss);
        $this->assertStringContainsString('background: var(--kiosk-card) !important;', $kioskCss);

        $kt = $this->readRepoFile('cbt-kiosk-app/app/src/main/java/id/sch/cbt/kiosk/KioskAccessibility.kt');
        $this->assertStringContainsString("setAttribute('data-theme','dark')", $kt);
        $this->assertStringContainsString("setAttribute('data-kiosk-theme','dark')", $kt);
        $this->assertStringContainsString("setAttribute('data-theme','light')", $kt);
    }

    public function testEntranceFadeInAnimationsAreDisabledAndSkeletonPrimitivesExist(): void
    {
        $themeCss = $this->readRepoFile('src/public/assets/css/cbt-theme.css');
        $this->assertStringContainsString('animation: none !important;', $themeCss);
        $this->assertStringContainsString('.cbt-skel', $themeCss);
        $this->assertStringContainsString('@keyframes cbt-skel-sweep', $themeCss);

        $admin   = $this->readRepoFile('src/app/Views/layouts/admin.php');
        $proctor = $this->readRepoFile('src/app/Views/layouts/proctor.php');
        $result  = $this->readRepoFile('src/app/Views/student/exam/result.php');

        $this->assertStringNotContainsString('@keyframes rise', $admin);
        $this->assertStringNotContainsString('@keyframes rise', $proctor);
        $this->assertStringNotContainsString('@keyframes resFadeIn', $result);
        $this->assertStringNotContainsString('@keyframes ripple-expand', $admin);
        $this->assertStringNotContainsString('@keyframes ripple-expand', $proctor);
        $this->assertStringNotContainsString('@keyframes breathe', $admin);

        $logging = $this->readRepoFile('src/app/Views/admin/logging/index.php');
        $this->assertStringNotContainsString('@keyframes orb', $logging);

        $adminDash = $this->readRepoFile('src/app/Views/admin/dashboard.php');
        $this->assertStringContainsString('animation: false,', $adminDash);

        // Async Region top progress bar exists in SSOT
        $this->assertStringContainsString('@keyframes cbt-async-bar', $themeCss);
        $this->assertStringContainsString('[data-cbt-async-region].is-loading::before', $themeCss);

        // Admin & Kiosk/Static skeleton replacements
        foreach ([
            'src/app/Views/admin/results/analysis.php',
            'src/app/Views/admin/questions/index.php',
            'src/app/Views/admin/suspend/index.php',
            'src/app/Views/admin/analytics.php',
            'src/app/Views/admin/static/static_exam_template.php',
            'src/app/Views/bundle/dashboard.php',
            'src/app/Views/bundle/exam.php',
            'src/app/Views/bundle/results.php',
            'src/app/Views/bundle/review.php',
        ] as $path) {
            $this->assertStringContainsString('cbt-skel', $this->readRepoFile($path), "{$path} harus memakai fast skeleton cbt-skel");
        }

        // Student dashboard bebas hardcoded #fafbfb
        $studentDash = $this->readRepoFile('src/app/Views/student/dashboard.php');
        $this->assertStringNotContainsString('background: #fafbfb;', $studentDash);
        $this->assertStringContainsString('var(--bg-soft', $studentDash);
    }
}
