<?php
$settingModel = new \App\Models\SettingModel();
$primaryColor = $settingModel->getValue('primary_color', '#0d6efd');
$secondaryColor = $settingModel->getValue('secondary_color', '#f4f6f9');
$textColor = $settingModel->getValue('text_color', '#212529');
$appLogo = $settingModel->getValue('app_logo', '');
$appFavicon = $settingModel->getValue('app_favicon', '');
$faviconUrl = !empty($appFavicon) ? base_url($appFavicon) : (!empty($appLogo) ? base_url($appLogo) : base_url('favicon.ico'));
$appName = $settingModel->getValue('app_name', 'CBT-MF');
$antiCheatTitle = $settingModel->getValue('anti_cheat_title', 'Peringatan Kecurangan!');
$antiCheatMessage = $settingModel->getValue('anti_cheat_message', 'Sistem mendeteksi Anda meninggalkan halaman ujian.');
$antiCheatLogo = $settingModel->getValue('anti_cheat_logo', '');

/* ── Lighthouse/payload guard untuk perangkat entry-level ──
   Select2 hanya diperlukan untuk soal menjodohkan (type 4); KaTeX hanya
   bila ada indikasi rumus. Bila tidak ada, jangan kirim ~300KB CSS/JS. */
$hasMatching = false;
$hasMath = false;
$mathNeedles = ['ql-formula', '$$', '\(', '\['];
$scanForMath = static function ($text) use ($mathNeedles) {
    if (!is_string($text) || $text === '') {
        return false;
    }
    foreach ($mathNeedles as $needle) {
        if (strpos($text, $needle) !== false) {
            return true;
        }
    }
    return false;
};
$questionList = is_array($questions ?? null) ? $questions : [];
foreach ($questionList as $q) {
    if ((int) ($q->question_type ?? 0) === 4) {
        $hasMatching = true;
    }
    if (!$hasMath) {
        if ($scanForMath($q->question_text ?? '') || $scanForMath($q->answer_text ?? '')) {
            $hasMath = true;
        }
    }
}
if (!$hasMath && is_array($answers ?? null)) {
    foreach ($answers as $answerGroup) {
        foreach ((array) $answerGroup as $ans) {
            if ($scanForMath($ans->answer_text ?? '')) {
                $hasMath = true;
                break 2;
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>Ujian: <?= esc($test->name) ?> - <?= esc($appName) ?></title>
    <link rel="icon" href="<?= $faviconUrl ?>">
    <link rel="shortcut icon" href="<?= $faviconUrl ?>">
    <link href="<?= base_url('vendor/bootstrap/css/bootstrap.min.css?v=1.1') ?>" rel="stylesheet">
    <link href="<?= base_url('vendor/bootstrap-icons/font/bootstrap-icons.min.css?v=1.1') ?>" rel="stylesheet">
    <link href="<?= base_url('assets/css/outfit.css?v=2') ?>" rel="stylesheet">
    <link href="<?= base_url('assets/css/cbt-theme.css?v=' . (@filemtime(FCPATH . 'assets/css/cbt-theme.css') ?: '1')) ?>" rel="stylesheet">
    <script src="<?= base_url('assets/cbt-theme.js?v=' . (@filemtime(FCPATH . 'assets/cbt-theme.js') ?: '1')) ?>"></script>
    <?php if ($hasMatching): ?>
    <link href="<?= base_url('vendor/select2/select2.min.css') ?>" rel="stylesheet">
    <link href="<?= base_url('vendor/select2/select2-bootstrap-5-theme.min.css') ?>" rel="stylesheet">
    <link href="<?= base_url('assets/css/cbt-select2.css?v=' . (@filemtime(FCPATH . 'assets/css/cbt-select2.css') ?: '1')) ?>" rel="stylesheet">
    <?php endif; ?>
    <?php if ($hasMath): ?>
    <link rel="stylesheet" href="<?= base_url('vendor/katex/katex.min.css') ?>">
    <script defer src="<?= base_url('vendor/katex/katex.min.js') ?>"></script>
    <script defer src="<?= base_url('vendor/katex/auto-render.min.js') ?>"></script>
    <?php endif; ?>
    <script>
        window.renderMath = () => {
            // No-op bila halaman tidak memuat KaTeX (tidak ada soal berumus).
            if (typeof window.katex === 'undefined') return;
            const container = document.querySelector('.question-container');
            if (!container) return;

            // 1. Render Quill Editor Formulas
            container.querySelectorAll('.ql-formula').forEach(function(el) {
                if (!el.hasAttribute('data-rendered')) {
                    var math = el.getAttribute('data-value');
                    if(math) {
                        try { katex.render(math, el, { throwOnError: false }); } catch(e){}
                    }
                    el.setAttribute('data-rendered', 'true');
                }
            });
            
            // 2. Auto-Render Text Formulas (for Word Imports via $$)
            if (typeof renderMathInElement !== 'undefined') {
                renderMathInElement(container, {
                    delimiters: [
                        {left: '$$', right: '$$', display: true},
                        {left: '\\(', right: '\\)', display: false},
                        {left: '\\[', right: '\\]', display: true}
                    ],
                    throwOnError: false
                });
            }
        };
        
        document.addEventListener('DOMContentLoaded', function() {
            // Initial render delay to ensure auto-render is loaded
            setTimeout(window.renderMath, 500);
        });
    </script>
    <script defer src="<?= base_url('vendor/alpinejs/alpine.min.js') ?>"></script>
    <style>
        :root {
            --color-background: <?= $secondaryColor ?>;
            --color-primary: <?= $primaryColor ?>;
            --color-primary-rgb: <?= sscanf($primaryColor, "#%02x%02x%02x")[0] ?>, <?= sscanf($primaryColor, "#%02x%02x%02x")[1] ?>, <?= sscanf($primaryColor, "#%02x%02x%02x")[2] ?>;
            --color-primary-dark: color-mix(in srgb, var(--color-primary) 85%, black);
            --color-surface: #ffffff;
            --color-text: <?= $textColor ?>;
            --color-text-muted: #6c757d;
            --color-danger: #dc3545;
            --color-warning: #ffc107;
            --s-1: 4px; --s-2: 8px; --s-3: 12px; --s-4: 16px; --s-5: 24px; --s-6: 32px; --s-7: 48px;
            --exam-r: 16px;
            --exam-card-p: 24px;
            --exam-opt-r: max(8px, calc(var(--exam-r) - 6px));
            --exam-badge-r: max(4px, calc(var(--exam-opt-r) - 4px));
            --exam-ctl-r: 10px;
            --exam-line: rgba(16, 24, 40, 0.09);
            --exam-line-strong: rgba(16, 24, 40, 0.16);
            --exam-shadow: 0 0 0 1px var(--exam-line), 0 1px 2px rgba(16, 24, 40, 0.05), 0 12px 28px -20px rgba(16, 24, 40, 0.16);
        }
        body {
            --q-font-size: 16px;
            --a-font-size: 15px;
            background-color: var(--color-background); 
            color: var(--color-text);
            font-family: 'Outfit', sans-serif;
            -webkit-font-smoothing: antialiased;
            padding-bottom: calc(88px + env(safe-area-inset-bottom, 0px));
            overflow-x: hidden;
        }
        body[data-font-scale="sm"] { --q-font-size: 14.5px; --a-font-size: 14px; }
        body[data-font-scale="lg"] { --q-font-size: 18px; --a-font-size: 16.5px; }
        .num { font-variant-numeric: tabular-nums; }

        /* Sidebar Layout */
        .exam-layout {
            display: flex;
            min-height: 100vh;
        }
        .exam-main {
            flex: 1;
            min-width: 0;
        }
        
        /* Desktop Drawer */
        .desktop-drawer-wrapper {
            display: none;
            position: fixed;
            right: 0;
            top: 0;
            height: 100vh;
            width: 40px;
            z-index: 1040;
        }
        @media (min-width: 992px) {
            .desktop-drawer-wrapper { display: block; }
        }
        .desktop-drawer-trigger {
            position: absolute;
            right: 0;
            top: 50%;
            transform: translateY(-50%);
            background: var(--color-surface);
            border: 1px solid var(--exam-line);
            border-right: none;
            border-radius: var(--exam-r) 0 0 var(--exam-r);
            padding: 20px 8px;
            box-shadow: -4px 0 16px rgba(16, 24, 40, 0.06);
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            transition: transform 0.3s ease, opacity 0.3s ease;
            cursor: pointer;
        }
        .desktop-drawer-wrapper:hover .desktop-drawer-trigger {
            transform: translateY(-50%) translateX(100%);
            opacity: 0;
        }
        .desktop-drawer {
            position: absolute;
            right: -360px;
            top: 0;
            width: 360px;
            height: 100vh;
            background: var(--color-surface);
            box-shadow: -10px 0 30px rgba(16, 24, 40, 0.10);
            transition: right 0.4s cubic-bezier(0.16, 1, 0.3, 1);
            display: flex;
            flex-direction: column;
            padding: 24px;
            overflow-y: auto;
            border-left: 1px solid var(--exam-line);
        }
        .desktop-drawer-wrapper:hover .desktop-drawer {
            right: 0;
        }
        .desktop-drawer-wrapper:hover {
            width: 360px;
        }
        
        .noselect { -webkit-user-select: none; -moz-user-select: none; -ms-user-select: none; user-select: none; }

        /* Anti Cheat Overlay */
        .suspend-overlay {
            position: fixed; inset: 0; z-index: 99998;
            background: #0f172a;
            display: flex; flex-direction: column; align-items: center; justify-content: center;
            color: white; text-align: center;
            padding: 24px;
        }
        #suspendTimerDisplay,
        #strikeCount,
        #maxStrikes {
            font-variant-numeric: tabular-nums;
        }

        /* Unified Sticky Top Header (Topbar + Progress) */
        .exam-header-sticky {
            position: sticky;
            top: 0;
            z-index: 1020;
            background: var(--color-surface);
        }
        .exam-topbar {
            background: var(--color-surface);
            border-bottom: 1px solid var(--exam-line);
            padding: 10px 16px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 10px;
        }
        .exam-title-area {
            display: flex;
            flex-direction: column;
            overflow: hidden;
            min-width: 0;
            flex: 1;
        }
        .exam-title-text {
            font-weight: 700;
            font-size: 15px;
            line-height: 1.25;
            letter-spacing: -0.015em;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            color: var(--color-text);
        }
        .exam-student-text {
            font-size: 12px;
            line-height: 1.3;
            color: var(--color-text-muted);
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        .exam-timer-chip {
            background: rgba(var(--color-primary-rgb), 0.10);
            color: var(--color-primary);
            height: 36px;
            padding: 0 12px;
            border-radius: 9999px;
            font-weight: 700;
            font-size: 13.5px;
            line-height: 1;
            font-variant-numeric: tabular-nums;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            white-space: nowrap;
            flex-shrink: 0;
        }
        .exam-timer-chip.danger {
            background: rgba(220, 53, 69, 0.12);
            color: var(--color-danger);
        }
        .btn-grid-trigger {
            height: 36px;
            padding: 0 10px;
            border-radius: 8px;
            border: 1px solid var(--exam-line-strong);
            background: var(--color-surface);
            color: var(--color-text);
            font-size: 13px;
            font-weight: 700;
            line-height: 1;
            font-variant-numeric: tabular-nums;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            cursor: pointer;
            flex-shrink: 0;
        }
        .btn-grid-trigger:active { background: rgba(16, 24, 40, 0.05); }
        
        /* Progress Bar */
        .progress-wrapper {
            width: 100%;
            height: 3px;
            background: rgba(16, 24, 40, 0.06);
        }
        .progress-fill {
            height: 100%;
            background: var(--color-primary);
            transition: width 0.3s ease;
        }

        /* Question Area */
        .question-container {
            padding: 24px 32px;
            max-width: 880px;
            margin: 0 auto;
        }
        .question-card {
            background: var(--color-surface);
            border-radius: var(--exam-r);
            padding: var(--exam-card-p);
            box-shadow: var(--exam-shadow);
            overflow: clip;
        }
        .question-card-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
            margin-bottom: 16px;
            padding-bottom: 12px;
            border-bottom: 1px solid var(--exam-line);
        }
        .question-label {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            font-size: 12px;
            line-height: 1.3;
            color: var(--color-text-muted);
            font-weight: 700;
            margin: 0;
            text-transform: uppercase;
            letter-spacing: 0.06em;
            font-variant-numeric: tabular-nums;
        }
        .question-label span {
            font-variant-numeric: tabular-nums;
            color: var(--color-text);
        }
        .font-sizer {
            display: inline-flex;
            align-items: center;
            gap: 2px;
            padding: 2px;
            border-radius: 8px;
            background: rgba(16, 24, 40, 0.04);
            border: 1px solid var(--exam-line);
        }
        .font-sizer button {
            height: 26px;
            min-width: 28px;
            padding: 0 6px;
            border: 0;
            border-radius: 6px;
            background: transparent;
            color: var(--color-text-muted);
            font-size: 11.5px;
            font-weight: 700;
            line-height: 1;
            cursor: pointer;
        }
        .font-sizer button.is-active {
            background: var(--color-surface);
            color: var(--color-text);
            box-shadow: 0 1px 2px rgba(16, 24, 40, 0.08);
        }
        .question-text {
            font-size: var(--q-font-size, 16px);
            line-height: 1.65;
            margin-bottom: 20px;
            color: var(--color-text);
            max-width: 68ch;
            overflow-wrap: break-word;
        }
        .question-text img {
            max-width: 100%;
            height: auto;
            border-radius: var(--exam-opt-r);
        }
        .question-text .katex-display,
        .answer-content .katex-display {
            overflow-x: auto;
            overflow-y: hidden;
            max-width: 100%;
            padding-block: 4px;
        }
        .question-text table,
        .answer-content table {
            display: block;
            max-width: 100%;
            overflow-x: auto;
        }
        .question-type-hint {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            font-size: 12.5px;
            font-weight: 600;
            color: var(--color-text-muted);
            margin-bottom: 10px;
        }
        
        /* Answer Options — konsentris: kartu (16px) -> opsi (10px) -> badge huruf (6px) */
        .answer-option {
            display: flex;
            align-items: flex-start;
            gap: 12px;
            padding: 12px 14px;
            margin-bottom: 8px;
            border: 1.5px solid var(--exam-line);
            border-radius: var(--exam-opt-r);
            background: var(--color-surface);
            cursor: pointer;
            transition: border-color 150ms ease, background-color 150ms ease;
            min-height: 48px;
            -webkit-tap-highlight-color: transparent;
        }
        .answer-option:last-child { margin-bottom: 0; }
        .answer-option:hover {
            border-color: rgba(var(--color-primary-rgb), 0.35);
            background: rgba(var(--color-primary-rgb), 0.02);
        }
        .answer-option.selected {
            border-color: var(--color-primary);
            background: rgba(var(--color-primary-rgb), 0.06);
        }
        .answer-option .form-check-input {
            margin-top: 5px;
            width: 18px;
            height: 18px;
            border-radius: 4px;
            cursor: pointer;
            flex-shrink: 0;
        }
        .answer-letter-badge {
            width: 30px;
            height: 30px;
            border-radius: var(--exam-badge-r);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 13px;
            font-weight: 700;
            line-height: 1;
            font-variant-numeric: tabular-nums;
            background: rgba(16, 24, 40, 0.05);
            color: var(--color-text-muted);
            border: 1px solid var(--exam-line);
            flex-shrink: 0;
            transition: background-color 150ms ease, color 150ms ease, border-color 150ms ease;
        }
        .answer-option.selected .answer-letter-badge {
            background: var(--color-primary);
            border-color: var(--color-primary);
            color: #ffffff;
        }
        .answer-content {
            font-size: var(--a-font-size, 15px);
            line-height: 1.55;
            color: var(--color-text);
            flex-grow: 1;
            min-width: 0;
            padding-top: 3px;
            overflow-wrap: break-word;
        }
        .answer-content p:last-child { margin-bottom: 0; }
        .answer-content img {
            max-width: 100%;
            height: auto;
            border-radius: var(--exam-badge-r);
        }

        /* 16px mencegah auto-zoom paksa di iOS Safari / SEB WKWebView */
        .exam-essay-input {
            border-radius: var(--exam-opt-r) !important;
            border-color: var(--exam-line-strong);
            font-size: 16px;
            line-height: 1.6;
            padding: 12px 14px;
        }
        .exam-essay-input:focus {
            border-color: var(--color-primary);
            box-shadow: 0 0 0 3px rgba(var(--color-primary-rgb), 0.18);
        }

        .exam-match-row {
            border-radius: var(--exam-opt-r);
            background: rgba(16, 24, 40, 0.025);
            border: 1px solid var(--exam-line);
            padding: 12px 14px;
            margin-bottom: 10px;
        }
        .exam-match-row .form-select {
            border-radius: var(--exam-badge-r);
            min-height: 44px;
            font-size: 16px;
            border-color: var(--exam-line-strong);
        }

        /* Benar / Salah responsif: sebaris di desktop, tumpuk 2 tombol 44px penuh di mobile */
        .exam-tf-list {
            display: grid;
            gap: 10px;
        }
        .exam-tf-item {
            display: grid;
            grid-template-columns: minmax(0, 1fr) auto;
            align-items: center;
            gap: 12px;
            padding: 12px 14px;
            border: 1px solid var(--exam-line);
            border-radius: var(--exam-opt-r);
            background: rgba(16, 24, 40, 0.02);
        }
        .exam-tf-stmt {
            font-size: var(--a-font-size, 15px);
            line-height: 1.5;
            color: var(--color-text);
            min-width: 0;
            overflow-wrap: break-word;
        }
        .exam-tf-stmt p:last-child { margin-bottom: 0; }
        .exam-tf-choices {
            display: grid;
            grid-template-columns: repeat(2, minmax(88px, 1fr));
            gap: 6px;
            flex-shrink: 0;
        }
        .exam-tf-choice {
            height: 42px;
            padding: 0 12px;
            border-radius: var(--exam-badge-r);
            border: 1.5px solid var(--exam-line-strong);
            background: var(--color-surface);
            color: var(--color-text);
            font-size: 14px;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            cursor: pointer;
            user-select: none;
            transition: border-color 150ms ease, background-color 150ms ease, color 150ms ease;
        }
        .exam-tf-choice.is-true.is-selected {
            border-color: #15803d;
            background: #15803d;
            color: #ffffff;
        }
        .exam-tf-choice.is-false.is-selected {
            border-color: #dc2626;
            background: #dc2626;
            color: #ffffff;
        }

        /* Bottom Navigation — ramah jempol di mobile + safe-area inset */
        .bottom-nav {
            position: fixed;
            bottom: 0;
            left: 0;
            right: 0;
            background: var(--color-surface);
            border-top: 1px solid var(--exam-line);
            padding: 10px 14px calc(10px + env(safe-area-inset-bottom, 0px));
            z-index: 1020;
            box-shadow: 0 -4px 16px rgba(16, 24, 40, 0.05);
        }
        .bottom-nav-inner {
            max-width: 880px;
            margin: 0 auto;
            display: grid;
            grid-template-columns: minmax(0, 1fr) auto minmax(0, 1fr);
            align-items: center;
            gap: 8px;
        }
        .btn-nav {
            height: 46px;
            border-radius: var(--exam-ctl-r);
            font-weight: 600;
            font-size: 14.5px;
            padding: 0 16px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            transition: background-color 150ms ease, border-color 150ms ease, color 150ms ease, opacity 150ms ease, transform 150ms ease;
            border: 1px solid transparent;
            cursor: pointer;
            white-space: nowrap;
            -webkit-tap-highlight-color: transparent;
        }
        .btn-nav.is-prev { justify-self: start; }
        .btn-nav.is-next { justify-self: end; }
        .btn-nav:disabled { opacity: 0.36; cursor: not-allowed; pointer-events: none; }
        .btn-nav.ghost {
            background: transparent;
            border-color: var(--exam-line-strong);
            color: var(--color-text);
        }
        .btn-nav.ghost:hover { background: rgba(16, 24, 40, 0.04); }
        .btn-nav.ghost:active { background: rgba(16, 24, 40, 0.08); }
        .btn-nav.filled {
            background: var(--color-primary);
            color: #ffffff;
        }
        .btn-nav.filled:hover { background: var(--color-primary-dark); }
        .btn-nav.filled:active { transform: scale(0.98); }
        
        .btn-flag {
            height: 46px;
            padding: 0 14px;
            border-radius: var(--exam-ctl-r);
            border: 1.5px solid var(--exam-line-strong);
            background: var(--color-surface);
            color: var(--color-text-muted);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            font-size: 13.5px;
            font-weight: 600;
            transition: border-color 150ms ease, background-color 150ms ease, color 150ms ease;
            cursor: pointer;
            flex-shrink: 0;
            -webkit-tap-highlight-color: transparent;
        }
        .btn-flag i { font-size: 15px; line-height: 1; }
        .btn-flag.active {
            border-color: #d97706;
            color: #92400e;
            background: rgba(245, 158, 11, 0.14);
        }

        /* End Exam Button */
        .end-exam-container {
            margin-top: 32px;
            padding-top: 24px;
            border-top: 1px dashed var(--exam-line-strong);
            text-align: center;
        }
        .btn-end-exam {
            background: var(--color-surface);
            border: 1.5px solid var(--exam-line-strong);
            color: var(--color-text);
            height: 48px;
            border-radius: var(--exam-ctl-r);
            padding: 0 28px;
            font-weight: 600;
            transition: border-color 150ms ease, color 150ms ease;
            cursor: pointer;
        }
        .btn-end-exam:hover {
            border-color: var(--color-danger);
            color: var(--color-danger);
            background: rgba(220, 53, 69, 0.05);
        }

        /* Sidebar Offcanvas (Mobile) */
        .offcanvas-end {
            width: min(336px, 88vw) !important;
        }
        .offcanvas-foot {
            padding: 12px 16px calc(12px + env(safe-area-inset-bottom, 0px));
            border-top: 1px solid var(--exam-line);
            background: var(--color-surface);
        }
        .q-grid-container {
            display: grid;
            grid-template-columns: repeat(5, minmax(0, 1fr));
            gap: 8px;
        }
        .q-grid-btn {
            width: 100%;
            height: 44px;
            padding: 0;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 700;
            font-variant-numeric: tabular-nums;
            border-radius: 8px;
            border: 1.5px solid transparent;
            font-size: 14px;
            transition: border-color 150ms ease, background-color 150ms ease, color 150ms ease;
            cursor: pointer;
        }
        .q-grid-btn.answered {
            background-color: var(--color-primary);
            color: #ffffff;
        }
        .q-grid-btn.flagged {
            background-color: #fef3c7;
            border-color: #f59e0b;
            color: #92400e;
        }
        .q-grid-btn.unanswered {
            background-color: rgba(16, 24, 40, 0.04);
            border-color: var(--exam-line-strong);
            color: var(--color-text-muted);
        }
        .q-grid-btn.current {
            border-color: var(--color-text) !important;
            box-shadow: 0 0 0 2px rgba(var(--color-primary-rgb), 0.25);
        }
        /* Sidebar legend */
        .sidebar-legend {
            display: flex;
            flex-direction: column;
            gap: 8px;
            font-size: 13px;
            margin-top: 16px;
            padding: 12px;
            background: rgba(16, 24, 40, 0.025);
            border: 1px solid var(--exam-line);
            border-radius: var(--exam-ctl-r);
        }
        .sidebar-legend-item {
            display: flex;
            align-items: center;
            gap: 8px;
            color: var(--color-text-muted);
        }
        .sidebar-legend-item strong {
            font-variant-numeric: tabular-nums;
            color: var(--color-text);
            margin-left: auto;
        }
        .legend-dot {
            width: 12px;
            height: 12px;
            border-radius: 4px;
            flex-shrink: 0;
        }

        /* Auto-save chip */
        .autosave-chip {
            position: fixed;
            bottom: calc(80px + env(safe-area-inset-bottom, 0px));
            left: 16px;
            background: var(--color-surface);
            color: var(--color-text);
            border: 1px solid var(--exam-line);
            padding: 6px 12px;
            border-radius: 9999px;
            font-size: 12px;
            font-weight: 600;
            box-shadow: 0 4px 12px rgba(16, 24, 40, 0.10);
            display: flex;
            align-items: center;
            gap: 6px;
            z-index: 1010;
        }

        /* Overlays & Modals konsentris */
        .exam-overlay-card {
            background: var(--color-surface);
            border-radius: var(--exam-r);
            box-shadow: 0 24px 48px -12px rgba(16, 24, 40, 0.28);
            padding: 28px 24px;
            width: 100%;
            text-align: center;
        }
        .exam-overlay-btn {
            height: 48px;
            border-radius: var(--exam-ctl-r) !important;
            font-weight: 600;
        }
        .exam-modal-content {
            border-radius: var(--exam-r) !important;
            border: 0;
            overflow: clip;
            box-shadow: 0 24px 48px -12px rgba(16, 24, 40, 0.25);
        }
        .exam-modal-btn {
            height: 48px;
            border-radius: var(--exam-ctl-r) !important;
            font-weight: 600;
        }
        
        /* Hide sidebar toggle on desktop */
        @media (min-width: 992px) {
            .btn-sidebar-toggle {
                display: none !important;
            }
        }
        @media (max-width: 575.98px) {
            .exam-topbar { padding: 8px 12px; }
            .exam-student-text { display: none; }
            .question-container { padding: 12px; }
            .question-card { padding: 16px; --exam-card-p: 16px; }
            .answer-option { padding: 11px 12px; gap: 10px; }
            .exam-tf-item { grid-template-columns: minmax(0, 1fr); gap: 10px; }
            .exam-tf-choices { width: 100%; }
            .exam-tf-choice { height: 44px; }
            .bottom-nav-inner { grid-template-columns: 1fr auto 1fr; gap: 6px; }
            .btn-nav { width: 100%; padding: 0 10px; font-size: 13.5px; }
            .btn-flag { padding: 0 10px; font-size: 12.5px; }
            #finishModal .modal-footer { flex-direction: column-reverse; }
            #finishModal .modal-footer .btn { width: 100%; margin: 0; }
        }
        @media (max-width: 359.98px) {
            .btn-flag .flag-label { display: none; }
        }

        /* Image Lightbox Overlay */
        .image-lightbox {
            position: fixed; inset: 0; z-index: 1050;
            background: rgba(0,0,0,0.9);
            display: none; flex-direction: column; align-items: center; justify-content: center;
        }
        .image-lightbox.active { display: flex; }
        .image-lightbox img {
            max-width: 92vw; max-height: 88vh;
            border-radius: 8px; box-shadow: 0 10px 30px rgba(0,0,0,0.5);
            object-fit: contain;
        }
        .image-lightbox-close {
            position: absolute; top: 16px; right: 16px;
            width: 44px; height: 44px;
            border-radius: 10px;
            background: rgba(255,255,255,0.14);
            display: inline-flex; align-items: center; justify-content: center;
            color: white; font-size: 28px; line-height: 1; cursor: pointer;
        }
        .question-container img { cursor: zoom-in; }
    </style>
    <?php include __DIR__ . '/../../layouts/_frontend_config.php'; ?>
</head>
<body class="noselect">

    <!-- Image Lightbox Overlay -->
    <div class="image-lightbox" id="imageLightbox">
        <div class="image-lightbox-close" id="imageLightboxClose">&times;</div>
        <img src="" id="imageLightboxImg" alt="Preview">
    </div>

    <!-- ▼ SUSPEND OVERLAY (Anti-Cheat) ▼ -->
    <div class="suspend-overlay" id="suspendOverlay" style="display:none;">
        <?php if ($antiCheatLogo): ?>
            <img src="<?= base_url($antiCheatLogo) ?>" alt="Warning Logo" class="mb-4" style="max-height: 120px;">
        <?php endif; ?>
        
        <h2 class="fw-bold text-danger mb-3"><i class="bi bi-exclamation-triangle-fill me-2" aria-hidden="true"></i><?= esc(trim(str_replace(["\u{26A0}\u{FE0F}", "\u{26A0}"], '', $antiCheatTitle))) ?></h2>
        <p class="fs-5 px-4 mb-4" style="max-width: 60ch; line-height: 1.55;"><?= esc($antiCheatMessage) ?></p>
        
        <div class="mb-4">
            <span class="fs-1 fw-bold text-white num" id="suspendTimerDisplay" style="font-size: 5rem !important;">30</span>
        </div>
        
        <p class="mb-2 text-warning">Pelanggaran: <span id="strikeCount" class="fw-bold fs-5 num">1</span> / <span id="maxStrikes" class="fw-bold fs-5 num">2</span></p>
    </div>
    <!-- /suspendOverlay -->

    <!-- ▼ FULLSCREEN CONSENT OVERLAY (Web / iPhone) ▼ -->
    <div id="fullscreenConsentOverlay" style="display:none; position:fixed; inset:0; z-index:99990; background:rgba(15, 23, 42, 0.92); align-items:center; justify-content:center; padding:1rem;">
        <div class="exam-overlay-card" style="max-width:480px;">
            <div class="mb-3">
                <span class="d-inline-flex align-items-center justify-content-center rounded-circle bg-primary bg-opacity-10 text-primary" style="width:64px; height:64px;">
                    <i class="bi bi-arrows-fullscreen fs-2" aria-hidden="true"></i>
                </span>
            </div>
            <h4 class="fw-bold mb-2" style="color: var(--color-text);" id="fsConsentTitle">Aktifkan Mode Layar Penuh</h4>
            <p class="small mb-3" style="color: var(--color-text-muted); line-height: 1.55;" id="fsConsentMessage">Untuk menjaga ketertiban ujian, aktifkan mode layar penuh sebelum memulai atau melanjutkan soal.</p>
            <div class="alert alert-warning text-start small mb-3" id="fsConsentAlert" style="display:none; border-radius: var(--exam-opt-r);"></div>
            <div class="d-grid gap-2">
                <button type="button" class="btn btn-primary exam-overlay-btn" id="btnFsConsentEnter">
                    <i class="bi bi-fullscreen me-2" aria-hidden="true"></i>Aktifkan Layar Penuh &amp; Lanjutkan
                </button>
                <button type="button" class="btn btn-outline-danger exam-overlay-btn" id="btnFsConsentWaive" style="display:none;">
                    Lanjutkan Tanpa Layar Penuh (Dilaporkan ke Pengawas)
                </button>
            </div>
        </div>
    </div>
    <!-- /fullscreenConsentOverlay -->

    <!-- ▼ EXAM CONTENT ▼ -->
    <div id="examContent" style="display:block;" x-data="examApp()">
        <!-- Offline Overlay -->
        <div x-show="isOffline" style="display: none; position: fixed; inset: 0; z-index: 99999; background: rgba(15, 23, 42, 0.96); align-items: center; justify-content: center; flex-direction: column; padding: 1rem;" :class="{'d-flex': isOffline}">
            <div class="exam-overlay-card" style="max-width: 450px;">
                <div class="mb-4 d-flex justify-content-center">
                    <div class="rounded-circle d-flex align-items-center justify-content-center" style="width: 72px; height: 72px; background: rgba(220, 53, 69, 0.1);">
                        <i class="bi bi-wifi-off text-danger" style="font-size: 2.25rem;" aria-hidden="true"></i>
                    </div>
                </div>
                <h3 class="fw-bold mb-2" style="color: var(--color-text);">Koneksi Terputus!</h3>
                <p class="mb-4" style="color: var(--color-text-muted); line-height: 1.55;">Sistem mendeteksi Anda sedang offline. Ujian dihentikan sementara hingga koneksi internet Anda kembali. Harap segera sambungkan ulang perangkat Anda ke jaringan.</p>
                <div class="alert alert-success border-success-subtle py-3 text-start d-flex align-items-center mb-0" style="border-radius: var(--exam-opt-r);">
                    <i class="bi bi-shield-check text-success fs-3 me-3" aria-hidden="true"></i>
                    <div>
                        <strong class="text-success d-block">Jangan Khawatir!</strong>
                        <span class="text-success small">Jawaban Anda sebelumnya sudah tersimpan di dalam perangkat.</span>
                    </div>
                </div>
            </div>
        </div>

        <!-- Penyimpanan server tak terjangkau: ujian dibekukan di tempat.
             Sengaja tidak memindahkan halaman — sesi ada di Redis, jadi kalau
             Redis yang tumbang siswa tidak akan bisa login kembali. Dengan
             bertahan di sini, jawaban di memori utuh dan menyusul sendiri
             begitu server pulih. -->
        <div x-show="storageDown" style="display: none; position: fixed; inset: 0; z-index: 100000; background: rgba(15, 23, 42, 0.97); align-items: center; justify-content: center; flex-direction: column; padding: 1rem;" :class="{'d-flex': storageDown}">
            <div class="exam-overlay-card" style="max-width: 480px;">
                <div class="mb-4 d-flex justify-content-center">
                    <div class="rounded-circle d-flex align-items-center justify-content-center" style="width: 72px; height: 72px; background: rgba(255, 193, 7, 0.15);">
                        <i class="bi bi-database-exclamation text-warning" style="font-size: 2.25rem;" aria-hidden="true"></i>
                    </div>
                </div>
                <h3 class="fw-bold mb-2" style="color: var(--color-text);">Ujian Dihentikan Sementara</h3>
                <p class="mb-2" style="color: var(--color-text-muted); line-height: 1.55;" x-text="storageDownMsg"></p>
                <p class="mb-4" style="color: var(--color-text-muted); line-height: 1.55;"><strong>Jangan tutup atau muat ulang halaman ini.</strong> Segera panggil pengawas.</p>
                <div class="alert alert-success border-success-subtle py-3 text-start d-flex align-items-center mb-3" style="border-radius: var(--exam-opt-r);">
                    <i class="bi bi-shield-check text-success fs-3 me-3" aria-hidden="true"></i>
                    <div>
                        <strong class="text-success d-block">Jawaban Anda tidak hilang</strong>
                        <span class="text-success small">Jawaban tetap ada di perangkat ini. Pengiriman otomatis sudah berhenti; coba simpan lagi setelah server pulih.</span>
                    </div>
                </div>
                <div class="d-flex flex-column align-items-center justify-content-center gap-2 small" style="color: var(--color-text-muted);">
                    <span x-show="storageRetrying">Mencoba menyimpan kembali…</span>
                    <button type="button" class="btn btn-primary w-100 exam-overlay-btn" :disabled="storageRetrying" @click="retryStorage()">Coba Simpan Lagi</button>
                </div>
            </div>
        </div>
    <div class="exam-layout">
    <div class="exam-main">
        
        <!-- Unified Sticky Top Header (Topbar + Progress) -->
        <header class="exam-header-sticky">
            <div class="exam-topbar">
                <div class="exam-title-area">
                    <div class="exam-title-text"><?= esc($test->name) ?></div>
                    <div class="exam-student-text"><?= esc(session('firstname') . ' ' . session('lastname')) ?></div>
                </div>
                <div class="d-flex align-items-center gap-2 flex-shrink-0">
                    <?php if ($test->duration_minutes > 0): ?>
                        <div class="exam-timer-chip num" :class="{'danger': timeLeft <= ((window.APP_CONFIG||{}).warning_threshold_ms || 300000)}">
                            <i class="bi bi-clock-history" aria-hidden="true"></i> <span x-text="formatTime(timeLeft)">--:--:--</span>
                        </div>
                    <?php endif; ?>
                    <button type="button" class="btn-grid-trigger btn-sidebar-toggle" x-show="showMenu" data-bs-toggle="offcanvas" data-bs-target="#questionGridSheet" aria-label="Buka navigasi soal">
                        <i class="bi bi-grid-3x3-gap-fill text-primary" aria-hidden="true"></i>
                        <span class="num" x-text="(currentIndex + 1) + '/' + questions.length"></span>
                    </button>
                </div>
            </div>

            <div class="progress-wrapper">
                <div class="progress-fill" :style="'width: ' + ((questions && questions.length > 0) ? ((answeredCount / questions.length) * 100) : 0) + '%'"></div>
            </div>
        </header>

        <!-- Autosave Indicator -->
        <div class="autosave-chip" x-show="showSavedToast" x-transition.opacity.duration.300ms style="display: none;">
            <i class="bi bi-check-circle-fill" style="color: #15803d;" aria-hidden="true"></i> Tersimpan
        </div>
        <div class="autosave-chip" x-show="showErrorToast" x-transition.opacity.duration.300ms style="display: none; background-color: #b91c1c; border-color: #b91c1c;">
            <i class="bi bi-x-circle-fill" style="color: #fff;" aria-hidden="true"></i> <span style="color: #fff;">Koneksi Gagal (Offline)</span>
        </div>
        <div class="autosave-chip" x-show="isSaving" x-transition.opacity.duration.150ms style="display: none;">
            <span class="spinner-border spinner-border-sm text-primary" role="status" style="width: 1rem; height: 1rem;"></span> Menyimpan...
        </div>

        <!-- Banner Peringatan Simpan Menetap (x-show di wrapper luar agar tidak ditimpa .d-flex !important Bootstrap) -->
        <div x-show="saveState === 'failed' || Boolean(saveErrorMsg)" style="display: none;">
            <div class="alert alert-danger d-flex align-items-center justify-content-between gap-2 mx-3 mt-2 mb-0" style="max-width:920px; margin-left:auto !important; margin-right:auto !important;" role="alert">
                <div>
                    <i class="bi bi-exclamation-triangle-fill me-1" aria-hidden="true"></i>
                    <strong>Gagal menyimpan jawaban:</strong> <span x-text="saveErrorMsg || 'Koneksi terputus. Jangan tutup halaman ini.'"></span>
                </div>
                <button type="button" class="btn btn-sm btn-danger flex-shrink-0" @click="retryStorage()" :disabled="storageRetrying">Coba Simpan Lagi</button>
            </div>
        </div>

        <!-- Main Content -->
        <div class="question-container">
            <div class="question-card">
                <div class="question-card-head">
                    <div class="question-label">Soal No. <span class="num" x-text="currentIndex + 1"></span> dari <span class="num"><?= count($questions) ?></span></div>
                    <div class="font-sizer" role="group" aria-label="Ukuran teks soal">
                        <button type="button" :class="{'is-active': fontScale === 'sm'}" @click="setFontScale('sm')" aria-label="Teks kecil">A-</button>
                        <button type="button" :class="{'is-active': fontScale === 'md'}" @click="setFontScale('md')" aria-label="Teks normal">A</button>
                        <button type="button" :class="{'is-active': fontScale === 'lg'}" @click="setFontScale('lg')" aria-label="Teks besar">A+</button>
                    </div>
                </div>
                
                <div class="question-text" x-html="currentQuestion.question_text"></div>
                
                <template x-if="currentQuestion.question_type == 1">
                    <div>
                        <template x-for="(answer, i) in currentAnswers" :key="answer.answer_id">
                            <label class="answer-option" :class="{'selected': answer.is_selected == 1}" @click="selectRadio(answer.answer_id)">
                                <input type="radio" :name="'q_' + currentQuestion.log_id" class="visually-hidden" :checked="answer.is_selected == 1" @change="selectRadio(answer.answer_id)">
                                <span class="answer-letter-badge" aria-hidden="true" x-text="i < 26 ? String.fromCharCode(65 + i) : (i + 1)"></span>
                                <div class="answer-content" x-html="answer.answer_text"></div>
                            </label>
                        </template>
                    </div>
                </template>
                
                <template x-if="currentQuestion.question_type == 2">
                    <div>
                        <div class="question-type-hint">
                            <i class="bi bi-check2-square" aria-hidden="true"></i> Pilih satu atau lebih jawaban yang tepat
                        </div>
                        <template x-for="(answer, i) in currentAnswers" :key="answer.answer_id">
                            <label class="answer-option" :class="{'selected': answer.is_selected == 1}">
                                <input type="checkbox" class="form-check-input flex-shrink-0" :checked="answer.is_selected == 1" @change="toggleCheckbox(answer.answer_id, $event.target.checked)">
                                <span class="answer-letter-badge" aria-hidden="true" x-text="i < 26 ? String.fromCharCode(65 + i) : (i + 1)"></span>
                                <div class="answer-content" x-html="answer.answer_text"></div>
                            </label>
                        </template>
                    </div>
                </template>
                
                <template x-if="currentQuestion.question_type == 3">
                    <div>
                        <textarea class="form-control exam-essay-input" rows="7" x-model="currentQuestion.answer_text" @input="scheduleEssaySave(currentQuestion.log_id)" placeholder="Tulis jawaban Anda di sini..."></textarea>
                    </div>
                </template>
                
                <template x-if="currentQuestion.question_type == 4">
                    <div>
                        <div class="alert alert-info border-0 mb-3" style="font-size:13.5px; border-radius: var(--exam-opt-r);">
                            <i class="bi bi-info-circle me-1" aria-hidden="true"></i> Jodohkan Kiri (Premis) dengan Kanan (Jawaban) yang tepat.
                        </div>
                        <template x-for="(pair, i) in currentQuestion.matchingPairs" :key="i">
                            <div class="row align-items-center mx-0 exam-match-row">
                                <div class="col-12 col-md-6 fw-bold mb-2 mb-md-0 ps-0" x-html="pair.left"></div>
                                <div class="col-12 col-md-6 px-0">
                                    <select class="form-select" :value="pair.selected" @change="updateMatching(i, $event.target.value)">
                                        <option value="" :selected="pair.selected === ''">-- Pilih Jawaban --</option>
                                        <template x-for="opt in currentQuestion.matchingOptions" :key="opt">
                                            <option :value="opt" x-text="opt" :selected="pair.selected === opt"></option>
                                        </template>
                                    </select>
                                </div>
                            </div>
                        </template>
                    </div>
                </template>
                
                <template x-if="currentQuestion.question_type == 5">
                    <div>
                        <div class="alert alert-info border-0 mb-3" style="font-size:13.5px; border-radius: var(--exam-opt-r);">
                            <i class="bi bi-info-circle me-1" aria-hidden="true"></i> Pilih Benar atau Salah untuk setiap pernyataan di bawah ini.
                        </div>
                        <div class="exam-tf-list">
                            <template x-for="(pair, i) in currentQuestion.matchingPairs" :key="i">
                                <div class="exam-tf-item">
                                    <div class="exam-tf-stmt" x-html="pair.left"></div>
                                    <div class="exam-tf-choices" role="radiogroup">
                                        <label class="exam-tf-choice is-true" :class="{'is-selected': pair.selected === 'Benar'}" @click="updateMatching(i, 'Benar')">
                                            <input type="radio" class="visually-hidden" :name="'tf_' + currentQuestion.log_id + '_' + i" value="Benar" :checked="pair.selected === 'Benar'" @change="updateMatching(i, 'Benar')">
                                            <i class="bi bi-check2" aria-hidden="true"></i> Benar
                                        </label>
                                        <label class="exam-tf-choice is-false" :class="{'is-selected': pair.selected === 'Salah'}" @click="updateMatching(i, 'Salah')">
                                            <input type="radio" class="visually-hidden" :name="'tf_' + currentQuestion.log_id + '_' + i" value="Salah" :checked="pair.selected === 'Salah'" @change="updateMatching(i, 'Salah')">
                                            <i class="bi bi-x-lg" aria-hidden="true"></i> Salah
                                        </label>
                                    </div>
                                </div>
                            </template>
                        </div>
                    </div>
                </template>
            </div>
            
            <div class="end-exam-container" x-show="currentIndex === questions.length - 1">
                <button type="button" class="btn-end-exam" @click="confirmFinish()">
                    <i class="bi bi-check2-circle me-1" aria-hidden="true"></i> Akhiri Ujian
                </button>
            </div>
        </div>

        <!-- Bottom Navigation -->
        <div class="bottom-nav">
            <div class="bottom-nav-inner">
                <button type="button" class="btn-nav ghost is-prev" @click="prevQuestion()" :disabled="currentIndex === 0">
                    <i class="bi bi-chevron-left" aria-hidden="true"></i> <span>Sebelumnya</span>
                </button>
                <button type="button" class="btn-flag" :class="{'active': currentQuestion.is_flagged}" :aria-pressed="currentQuestion.is_flagged ? 'true' : 'false'" @click="toggleFlag()" aria-label="Tandai ragu-ragu">
                    <i class="bi bi-flag-fill" aria-hidden="true"></i> <span class="flag-label">Ragu</span>
                </button>
                <button type="button" class="btn-nav filled is-next" @click="nextQuestion()">
                    <span x-text="currentIndex === questions.length - 1 ? 'Selesai' : 'Selanjutnya'"></span>
                    <i class="bi bi-chevron-right" x-show="currentIndex !== questions.length - 1" aria-hidden="true"></i>
                    <i class="bi bi-check-lg" x-show="currentIndex === questions.length - 1" aria-hidden="true"></i>
                </button>
            </div>
        </div>

        <!-- Mobile Offcanvas Sidebar (dirender hanya di layar < 992px) -->
        <template x-if="!isDesktop">
            <div class="offcanvas offcanvas-end" tabindex="-1" id="questionGridSheet" aria-labelledby="questionGridSheetLabel">
                <div class="offcanvas-header border-bottom">
                    <h5 class="offcanvas-title fw-bold" id="questionGridSheetLabel">Navigasi Soal</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="Tutup"></button>
                </div>
                <div class="offcanvas-body">
                    <div class="q-grid-container">
                        <template x-for="(q, idx) in questions" :key="q.log_id">
                            <button type="button" class="q-grid-btn num" :class="getGridButtonClass(idx)" @click="goToQuestion(idx); closeMobileSidebar()" x-text="idx + 1"></button>
                        </template>
                    </div>
                    <div class="sidebar-legend">
                        <div class="sidebar-legend-item"><span class="legend-dot" style="background:var(--color-primary);"></span> Dijawab <strong class="num" x-text="answeredCount"></strong></div>
                        <div class="sidebar-legend-item"><span class="legend-dot" style="background:#f59e0b;"></span> Ditandai <strong class="num" x-text="flaggedCount"></strong></div>
                        <div class="sidebar-legend-item"><span class="legend-dot" style="background:rgba(16,24,40,0.06); border: 1px solid rgba(16,24,40,0.16);"></span> Belum <strong class="num" x-text="questions.length - answeredCount"></strong></div>
                    </div>
                </div>
                <div class="offcanvas-foot">
                    <button type="button" class="btn-end-exam w-100" @click="closeMobileSidebar(); confirmFinish()">
                        <i class="bi bi-check2-circle me-1" aria-hidden="true"></i> Akhiri Ujian
                    </button>
                </div>
            </div>
        </template>

        <!-- Desktop Sidebar (dirender hanya di layar >= 992px) -->
        </div><!-- /exam-main -->
        <template x-if="isDesktop">
            <div class="desktop-drawer-wrapper" x-show="showMenu">
                <div class="desktop-drawer-trigger">
                    <i class="bi bi-grid-3x3-gap-fill text-primary mb-2 fs-5" aria-hidden="true"></i>
                    <div style="writing-mode: vertical-rl; text-orientation: mixed; font-size: 13px; font-weight: 700; letter-spacing: 2px; color: var(--color-text-muted);">
                        SOAL
                    </div>
                </div>

                <div class="desktop-drawer">
                    <div class="drawer-header border-bottom pb-3 mb-4">
                        <h5 class="fw-bold mb-0 text-primary"><i class="bi bi-grid-3x3-gap-fill me-2" aria-hidden="true"></i>Navigasi Soal</h5>
                    </div>

                    <div class="q-grid-container mb-4">
                        <template x-for="(q, idx) in questions" :key="q.log_id">
                            <button class="q-grid-btn num" :class="getGridButtonClass(idx)" @click="goToQuestion(idx)" x-text="idx + 1"></button>
                        </template>
                    </div>

                    <div class="sidebar-legend mb-4">
                        <div class="sidebar-legend-item"><span class="legend-dot" style="background:var(--color-primary);"></span> Dijawab <strong class="num" x-text="answeredCount"></strong></div>
                        <div class="sidebar-legend-item"><span class="legend-dot" style="background:#f59e0b;"></span> Ditandai <strong class="num" x-text="flaggedCount"></strong></div>
                        <div class="sidebar-legend-item"><span class="legend-dot" style="background:rgba(16,24,40,0.06); border: 1px solid rgba(16,24,40,0.16);"></span> Belum <strong class="num" x-text="questions.length - answeredCount"></strong></div>
                    </div>

                    <div class="mt-auto pt-3 border-top">
                        <button type="button" class="btn btn-danger w-100 exam-modal-btn" @click="confirmFinish()">
                            <i class="bi bi-stop-circle-fill me-2" aria-hidden="true"></i>Akhiri Ujian
                        </button>
                    </div>
                </div>
            </div>
        </template>
        </div><!-- /exam-layout -->

        <!-- Finish Confirmation Modal -->
        <div class="modal fade" id="finishModal" tabindex="-1" data-bs-backdrop="static">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content exam-modal-content">
                    <div class="modal-header border-bottom-0 pb-0">
                        <h5 class="modal-title fw-bold"><i class="bi bi-exclamation-triangle-fill text-warning me-2" aria-hidden="true"></i>Konfirmasi Selesai</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                    </div>
                    <div class="modal-body py-4 text-center">
                        <div x-show="answeredCount < questions.length" class="alert alert-warning border-0" style="border-radius: var(--exam-opt-r);">
                            <i class="bi bi-exclamation-triangle-fill fs-4 d-block mb-2" aria-hidden="true"></i>
                            Masih ada <strong class="num"><span x-text="questions.length - answeredCount"></span> soal</strong> yang belum dijawab!
                        </div>
                        <p class="mb-0 fs-5">Apakah Anda yakin ingin mengakhiri ujian ini?</p>
                        <p class="text-muted small mt-2">Anda tidak dapat mengubah jawaban lagi setelah ini.</p>
                    </div>
                    <div class="modal-footer border-top-0 pt-0 justify-content-center gap-2">
                        <button type="button" class="btn btn-outline-secondary px-4 exam-modal-btn" data-bs-dismiss="modal">Batal, Lanjut Kerjakan</button>
                        <button type="button" class="btn btn-success px-4 exam-modal-btn" @click="submitFinish()">Ya, Selesai</button>
                    </div>
                </div>
            </div>
        </div>

        <!-- Warning Minimum Score Modal -->
        <div class="modal fade" id="warningFinishModal" tabindex="-1" data-bs-backdrop="static">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content exam-modal-content">
                    <div class="modal-header bg-danger text-white border-bottom-0 pb-3">
                        <h5 class="modal-title fw-bold"><i class="bi bi-x-octagon-fill me-2" aria-hidden="true"></i>Peringatan Nilai Minimum</h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Tutup"></button>
                    </div>
                    <div class="modal-body py-4 text-center">
                        <i class="bi bi-exclamation-triangle text-danger" style="font-size: 3.5rem;" aria-hidden="true"></i>
                        <h4 class="fw-bold mt-3">Belum Memenuhi Syarat!</h4>
                        <p class="mb-0 fs-6" style="line-height: 1.55;">Nilai ujian Anda saat ini belum memenuhi kriteria batas kelulusan.</p>
                        <p class="text-danger fw-bold mt-2 mb-0">Anda diwajibkan untuk melanjutkan pengerjaan ujian!</p>
                    </div>
                    <div class="modal-footer border-top-0 pt-0 flex-column gap-2">
                        <button type="button" class="btn btn-primary w-100 exam-modal-btn" data-bs-dismiss="modal">
                            <i class="bi bi-pencil-square me-2" aria-hidden="true"></i>Kembali Mengerjakan
                        </button>
                        <button type="button" class="btn btn-link text-danger w-100 text-decoration-none" @click="forceSubmit()">
                            Akhiri sekarang juga (Nyerah)
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <!-- Unanswered Required Modal (allow_noanswer = 0) -->
        <div class="modal fade" id="unansweredRequiredModal" tabindex="-1" data-bs-backdrop="static">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content exam-modal-content">
                    <div class="modal-header bg-warning border-bottom-0 pb-3">
                        <h5 class="modal-title fw-bold text-dark"><i class="bi bi-exclamation-circle-fill me-2" aria-hidden="true"></i>Soal Belum Lengkap</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                    </div>
                    <div class="modal-body py-4 text-center">
                        <i class="bi bi-clipboard-x text-warning" style="font-size: 3.5rem;" aria-hidden="true"></i>
                        <h4 class="fw-bold mt-3">Jawab Semua Soal!</h4>
                        <p class="mb-0 fs-6">Anda masih memiliki <strong class="num"><span x-text="questions.length - answeredCount"></span> soal</strong> yang belum dijawab.</p>
                        <p class="text-muted small mt-2 mb-0">Ujian ini mewajibkan semua soal dijawab sebelum dapat diselesaikan.</p>
                    </div>
                    <div class="modal-footer border-top-0 pt-0">
                        <button type="button" class="btn btn-primary w-100 exam-modal-btn" data-bs-dismiss="modal">
                            <i class="bi bi-pencil-square me-2" aria-hidden="true"></i>Kembali Mengerjakan
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div><!-- /examContent -->

    <script src="<?= base_url('vendor/sweetalert2/sweetalert2.min.js?v=1.1') ?>"></script>
    <script src="<?= base_url('assets/cbt-proto.js?v=' . (@filemtime(FCPATH . 'assets/cbt-proto.js') ?: '1')) ?>"></script>
    <script src="<?= base_url('assets/activity-polling.js?v=' . filemtime(FCPATH . 'assets/activity-polling.js')) ?>" data-client="<?= (int) session('user_id') ?>" data-csrf-name="<?= esc(csrf_token()) ?>"></script>
    <script src="<?= base_url('vendor/jquery/jquery-3.6.0.min.js') ?>"></script>
    <?php if ($hasMatching): ?>
    <script src="<?= base_url('vendor/select2/select2.min.js') ?>"></script>
    <script src="<?= base_url('assets/cbt-select2.js?v=' . (@filemtime(FCPATH . 'assets/cbt-select2.js') ?: '1')) ?>"></script>
    <?php endif; ?>
    <script src="<?= base_url('vendor/bootstrap/js/bootstrap.bundle.min.js') ?>"></script>
    <script>
        const RAW_QUESTIONS = <?= json_encode(!empty($questions) ? $questions : []) ?>;
        const RAW_ANSWERS = <?= json_encode(!empty($answers) ? $answers : (object)[]) ?>;
        const SAVE_URL = '<?= base_url('/student/exam/save-answer') ?>';
        const REPORT_CHEAT_URL = '<?= base_url('/student/exam/report-cheat') ?>';
        const DEVICE_STATUS_URL = '<?= base_url('/api/exam/device-status') ?>';
        const TEST_ID = <?= (int) $test->id ?>;
        const DASHBOARD_URL = "<?= base_url('/student/dashboard') ?>";
        const FINISH_URL = '<?= base_url('/student/exam/finish/' . $test->id) ?>';
        const ATTEMPT_ID = <?= (int) $attempt->id ?>;
        const STUDENT_NAME = <?= json_encode(session('firstname') . ' ' . session('lastname')) ?>;
        const ALLOW_NOANSWER = <?= (int) $test->allow_noanswer ?>;
        const SHOW_MENU = <?= (int) ($test->show_menu ?? 1) ?>;
        const serverNowMs = <?= time() * 1000 ?>;
        
        let durationMin = <?= (int) $test->duration_minutes ?>;
        const beginTimeMs = <?= !empty($test->begin_time) ? (strtotime($test->begin_time) * 1000) : 0 ?>;
        const startTime = <?= !empty($attempt->started_at) ? (strtotime($attempt->started_at) * 1000) : 0 ?>;
        const endTimeMs = <?= !empty($test->end_time) ? (strtotime($test->end_time) * 1000) : 0 ?>;

        $.ajaxSetup({
            headers: {
                'X-CSRF-TOKEN': '<?= csrf_hash() ?>'
            }
        });

        const APP_CFG = window.APP_CONFIG || {};

        let currentCsrfToken = '<?= csrf_hash() ?>';
        const SEB_VERIFY_URL = '<?= base_url('/api/seb/verify') ?>';
        const CSRF_TOKEN_NAME = '<?= csrf_token() ?>';

        function applyCsrfToken(nextToken, payload) {
            const token = nextToken || (payload && (payload.csrf_token || payload.csrf_hash)) || '';
            if (!token) return;
            currentCsrfToken = token;
            if (typeof $ !== 'undefined' && typeof $.ajaxSetup === 'function') {
                try { $.ajaxSetup({ headers: { 'X-CSRF-TOKEN': currentCsrfToken } }); } catch (e) {}
            }
        }

        function isSebRetryableReason(payload) {
            const reason = payload && (payload.kiosk_reason || payload.reason);
            return reason === 'seb_unverified' || reason === 'seb_required' || reason === 'kiosk_required';
        }

        async function trySebSelfHeal(payload) {
            if (typeof window === 'undefined' || !window.SafeExamBrowser || !window.SafeExamBrowser.security) {
                return false;
            }
            applyCsrfToken(null, payload);
            return await new Promise((resolve) => {
                let settled = false;
                function finishSeb() {
                    if (settled) return;
                    settled = true;
                    clearTimeout(timer);
                    const hash = (window.SafeExamBrowser.security && window.SafeExamBrowser.security.configKey) || '';
                    if (!hash) { resolve(false); return; }
                    protoPost(SEB_VERIFY_URL, 'SebVerifyRequest', 'SebVerifyResponse', {
                        url: window.location.href.split('#')[0],
                        config_key_hash: hash,
                    }, FETCH_TIMEOUT_MS, {
                        'X-SafeExamBrowser-ConfigKeyHash': hash,
                    }).then((r) => {
                        applyCsrfToken(null, r.data);
                        resolve(r.ok);
                    }).catch(() => {
                        resolve(false);
                    });
                }
                const timer = setTimeout(finishSeb, 1500);
                try {
                    if (typeof window.SafeExamBrowser.security.updateKeys === 'function') {
                        // Named global callback untuk SEB iOS/macOS WKWebView
                        window.__cbtSebTakeHealReady = function __cbtSebTakeHealReady() { finishSeb(); };
                        window.SafeExamBrowser.security.updateKeys(window.__cbtSebTakeHealReady);
                    } else {
                        finishSeb();
                    }
                } catch (e) {
                    finishSeb();
                }
            });
        }
        if (typeof window !== 'undefined') window.trySebSelfHeal = trySebSelfHeal;

        const FETCH_TIMEOUT_MS = APP_CFG.fetch_timeout_ms || 15000;
        /* Penyelesaian ujian menyiram Redis ke MariaDB lalu menilai seluruh
           attempt — pekerjaan nyata yang boleh lama. */
        const FINISH_TIMEOUT_MS = 60000;
        // Satu request awal + maksimal tiga retry. Tidak ada loop pemulihan kedua.
        const MAX_RETRIES = 3;
        let retryNotBefore = 0;
        const LOGIN_URL = '<?= base_url('/login') ?>';

        function redirectReplace(url) {
            window.location.replace(url);
        }

        function isRetryableStatus(status) {
            return status === 0 || status === 408 || status === 429 || status >= 500;
        }

        function retryDelay(key, retry, response = null) {
            const base = Math.min(1000 * Math.pow(2, retry - 1), 30000);
            const seed = String(ATTEMPT_ID) + ':' + key + ':' + retry;
            let hash = 2166136261;
            for (let i = 0; i < seed.length; i++) hash = Math.imul(hash ^ seed.charCodeAt(i), 16777619);
            const jitter = (hash >>> 0) % (base + 1);
            const header = response && (response.getResponseHeader ? response.getResponseHeader('Retry-After') : response.headers?.get('Retry-After'));
            let wait = NaN;
            if (header) {
                wait = /^\d+$/.test(header) ? Number(header) * 1000 : Math.max(0, Date.parse(header) - Date.now());
            }
            if (!Number.isFinite(wait)) wait = response && response.status === 429 ? 10000 : 0;
            if (response && response.status === 429) {
                retryNotBefore = Math.max(retryNotBefore, Date.now() + wait + jitter);
                window.CbtPolling?.defer(String(Math.ceil((wait + jitter) / 1000)));
            }
            return Math.max(base, wait) + jitter;
        }

        async function waitForRetryCooldown() {
            while (retryNotBefore > Date.now()) {
                await new Promise(resolve => setTimeout(resolve, retryNotBefore - Date.now()));
            }
        }

        async function fetchWithTimeout(url, options = {}, timeoutMs = FETCH_TIMEOUT_MS) {
            await waitForRetryCooldown();
            return fetch(url, {
                ...options,
                credentials: 'same-origin',
                signal: AbortSignal.timeout(timeoutMs),
            });
        }

        async function fetchWithRetry(url, options = {}, maxRetries = 3, timeoutMs = FETCH_TIMEOUT_MS) {
            maxRetries = Math.max(0, Math.min(maxRetries, MAX_RETRIES));
            let lastError;
            for (let attempt = 0; attempt <= maxRetries; attempt++) {
                let res;
                try {
                    res = await fetchWithTimeout(url, options, timeoutMs);
                    if (res.ok) return res;
                    lastError = new Error('HTTP ' + res.status);
                } catch (err) {
                    lastError = err;
                }
                if (res && !isRetryableStatus(res.status)) throw lastError;
                const delay = retryDelay(url, attempt + 1, res);
                if (attempt < maxRetries) {
                    await new Promise(r => setTimeout(r, delay));
                }
            }
            throw lastError;
        }

        async function protoPost(url, reqSchema, resSchema, payload, timeoutMs = FETCH_TIMEOUT_MS, extraHeaders = null) {
            const headers = Object.assign({
                'Accept': window.CbtProto.CONTENT_TYPE,
                'Content-Type': window.CbtProto.CONTENT_TYPE,
                'X-Requested-With': 'XMLHttpRequest',
            }, extraHeaders || {});
            if (currentCsrfToken && !headers['X-CSRF-TOKEN']) {
                headers['X-CSRF-TOKEN'] = currentCsrfToken;
            }
            const res = await fetchWithTimeout(url, {
                method: 'POST',
                headers: headers,
                body: window.CbtProto.encode(reqSchema, payload || {}),
            }, timeoutMs);
            const hdrToken = res.headers ? res.headers.get('X-CSRF-TOKEN') : '';
            if (hdrToken) applyCsrfToken(hdrToken);
            let data = null;
            try { data = await window.CbtProto.decodeResponse(res, res.ok ? resSchema : 'ErrorResponse'); } catch (e) { data = null; }
            if (data) applyCsrfToken(null, data);
            return {
                ok: res.ok,
                status: res.status,
                data: data,
                responseJSON: data,
                headers: res.headers,
                getResponseHeader: (name) => (res.headers ? res.headers.get(name) : null),
            };
        }

        async function logoutAndRedirect(loginUrl) {
            try {
                await fetchWithRetry('<?= base_url('/logout') ?>', {
                    method: 'POST',
                    headers: {
                        'Accept': window.CbtProto.CONTENT_TYPE,
                        'Content-Type': window.CbtProto.CONTENT_TYPE,
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-CSRF-TOKEN': currentCsrfToken || '<?= csrf_hash() ?>',
                    },
                    body: window.CbtProto.encode('LogoutRequest', {}),
                });
            } catch (e) {
                console.warn('Logout request failed, redirecting anyway:', e);
            }
            redirectReplace(loginUrl);
        }

        function promptUnbanOrRedirect(title, message, loginUrl, accessToken) {
            let pollTimer = null;
            if (accessToken) window.__lastAccessRequestToken = accessToken;
            const safeMsg = String(message || 'Ujian Anda dihentikan.').replace(/</g, '&lt;').replace(/>/g, '&gt;');
            const unbanBtnHtml = `<i class="bi bi-unlock me-1"></i> Ajukan Request Unban ke Pengawas/Admin`;
            return Swal.fire({
                title: title,
                html: `<div style="margin-bottom:14px;">${safeMsg}</div>` +
                      `<button type="button" id="swalBtnReqUnban" style="width:100%;padding:10px 14px;border:none;border-radius:8px;background:#b91c1c;color:#fff;font-weight:700;font-size:13.5px;cursor:pointer;display:inline-flex;align-items:center;justify-content:center;gap:5px;">${unbanBtnHtml}</button>` +
                      `<div id="swalReqUnbanStatus" style="display:none;margin-top:10px;padding:10px 12px;border-radius:8px;font-size:13px;font-weight:600;"></div>`,
                icon: 'error',
                allowOutsideClick: false,
                allowEscapeKey: false,
                confirmButtonText: 'Ke Halaman Login',
                didOpen: () => {
                    const btn = document.getElementById('swalBtnReqUnban');
                    const st = document.getElementById('swalReqUnbanStatus');
                    if (!btn || !st) return;
                    btn.addEventListener('click', () => {
                        btn.disabled = true;
                        btn.textContent = 'Mengirim permintaan...';
                        const token = accessToken || window.__lastAccessRequestToken || '';
                        protoPost('<?= base_url('/auth/access-request') ?>', 'AccessRequestSubmitRequest', 'AccessRequestSubmitResponse', {
                            request_type: 'unban',
                            attempt_id: ATTEMPT_ID || 0,
                            access_request_token: token,
                        }).then((r) => {
                            if (!r.ok) {
                                st.style.display = 'block';
                                st.style.background = '#fee2e2';
                                st.style.color = '#b91c1c';
                                st.textContent = (r.data && r.data.message) || 'Gagal mengirim permintaan.';
                                btn.disabled = false;
                                btn.innerHTML = unbanBtnHtml;
                                return;
                            }
                            const res = r.data;
                            st.style.display = 'block';
                            if (res && res.status === 'already_resolved') {
                                st.style.background = '#dcfce7';
                                st.style.color = '#15803d';
                                st.textContent = res.message;
                                window.isSubmitting = true;
                                setTimeout(() => window.location.reload(), 1200);
                                return;
                            }
                            if (res && res.status === 'not_required') {
                                st.style.background = '#fef3c7';
                                st.style.color = '#92400e';
                                st.textContent = res.message;
                                btn.disabled = false;
                                btn.innerHTML = unbanBtnHtml;
                                return;
                            }
                            if (res && res.status === 'success') {
                                st.style.background = '#eff6ff';
                                st.style.color = '#1e40af';
                                st.textContent = res.message;
                                btn.textContent = 'Menunggu Persetujuan Pengawas...';
                                if (res.request && res.request.id && res.request.poll_token) {
                                    const pollMs = (window.APP_CONFIG && window.APP_CONFIG.polling && Number(window.APP_CONFIG.polling.access_request_poll_ms)) || 2500;
                                    pollTimer = setInterval(() => {
                                        window.CbtProto.get(
                                            '<?= base_url('/auth/access-request-status') ?>?request_id=' + encodeURIComponent(res.request.id) + '&poll_token=' + encodeURIComponent(res.request.poll_token),
                                            'AccessRequestStatusResponse'
                                        ).then((r2) => {
                                            if (r2.status === 403 || r2.status === 404) {
                                                clearInterval(pollTimer);
                                                return;
                                            }
                                            const d = r2.data;
                                            if (!d || d.status !== 'success') return;
                                            if (d.request_status === 'approved' || d.request_status === 'superseded') {
                                                clearInterval(pollTimer);
                                                st.style.background = '#dcfce7';
                                                st.style.color = '#15803d';
                                                st.textContent = d.message || 'Disetujui! Memuat ulang ujian...';
                                                window.isSubmitting = true;
                                                setTimeout(() => window.location.reload(), 1200);
                                            } else if (d.request_status === 'rejected') {
                                                clearInterval(pollTimer);
                                                st.style.background = '#fee2e2';
                                                st.style.color = '#b91c1c';
                                                st.textContent = d.message || 'Permintaan ditolak oleh Pengawas.';
                                            }
                                        }).catch(() => {});
                                    }, pollMs);
                                }
                            } else {
                                st.style.background = '#fee2e2';
                                st.style.color = '#b91c1c';
                                st.textContent = (res && res.message) || 'Gagal mengirim permintaan.';
                                btn.disabled = false;
                                btn.innerHTML = unbanBtnHtml;
                            }
                        }).catch(() => {
                            st.style.display = 'block';
                            st.style.background = '#fee2e2';
                            st.style.color = '#b91c1c';
                            st.textContent = 'Gagal terhubung ke server.';
                            btn.disabled = false;
                            btn.innerHTML = unbanBtnHtml;
                        });
                    });
                },
                willClose: () => {
                    if (pollTimer) clearInterval(pollTimer);
                }
            }).then(() => logoutAndRedirect(loginUrl));
        }

        // Automatically update CSRF token on every AJAX response
        $(document).ajaxComplete(function(event, xhr, settings) {
            const csrfHeader = xhr.getResponseHeader('X-CSRF-TOKEN');
            if (csrfHeader) {
                $.ajaxSetup({
                    headers: {
                        'X-CSRF-TOKEN': csrfHeader
                    }
                });
            }
        });

        // ═══════════════════════════════════════════════════════
        //  1. AUTO FULLSCREEN ON INTERACTION
        // ═══════════════════════════════════════════════════════
        let examStarted = true;
        let isSuspended = false;
        let isLocked = false;
        
        <?php if ($isAntiCheatEnabled || !empty($test->auto_submit_on_cheat)): ?>
        ['click', 'touchstart', 'keydown'].forEach(evt => {
            document.addEventListener(evt, function() {
                if (window.__KIOSK_BUNDLE__ || window.CommsBridge || window.SafeExamBrowser || (typeof navigator !== 'undefined' && /\bSEB\/[0-9]/i.test(navigator.userAgent || ''))) return;
                if (window.__fullscreenConsent?.isWaived?.() || window.__fullscreenConsent?.isActive?.()) return;
                const fsEl = window.__fullscreenConsent?.getElement?.() ?? (document.fullscreenElement || document.webkitFullscreenElement || document.msFullscreenElement || null);
                if (!fsEl && !isLocked && !isSuspended && !window.__antiCheat?.isBusy()) {
                    const el = document.documentElement;
                    const rfs = el && (el.requestFullscreen || el.webkitRequestFullscreen || el.msRequestFullscreen);
                    if (rfs) {
                        window.__fullscreenConsent?.request?.(el);
                    }
                }
            });
        });
        <?php endif; ?>

        // ═══════════════════════════════════════════════════════
        //  2. ALPINE.JS EXAM APP
        // ═══════════════════════════════════════════════════════
        document.addEventListener('alpine:init', () => {
            Alpine.data('examApp', () => ({
                questions: Array.isArray(RAW_QUESTIONS) ? RAW_QUESTIONS : [],
                allAnswers: (RAW_ANSWERS && typeof RAW_ANSWERS === 'object') ? RAW_ANSWERS : {},
                currentIndex: 0,
                fontScale: 'md',
                isSaving: false,
                showSavedToast: false,
                showErrorToast: false,
                /* Soal yang SEDANG diketik. Dicatat saat @input, dibaca 500ms kemudian
                   oleh handler debounce -- siswa yang berpindah soal sebelum debounce
                   habis akan membuat autosave menyimpan soal yang salah tanpa ini.
                   Wajib dideklarasikan di sini: nama yang tidak ada di x-data tidak
                   ditangkap `with (scope)` milik Alpine dan malah jadi variabel global. */
                _typingQid: null,
                timeLeft: 0,
                endTimeMs: 0,
                timerInterval: null,
                warningShown: false,
                isOffline: !navigator.onLine,
                /* Penyimpanan server tak terjangkau. Berbeda dari isOffline,
                   yang hanya membaca navigator.onLine: perangkat bisa online
                   sempurna sementara Redis di server membeku. */
                storageDown: false,
                storageDownMsg: '',
                storageRetrying: false,
                saveState: 'idle',
                saveErrorMsg: '',
                saveTimers: {},
                showMenu: SHOW_MENU !== 0,
                serverTimeOffsetMs: (serverNowMs ? (serverNowMs - Date.now()) : 0),
                storagePending: {},

                /* Satu grid soal dirender saja: desktop (drawer) atau mobile
                   (offcanvas). matchMedia dipakai alih-alih dua x-for ganda agar
                   DOM di perangkat entry-level tidak dua kali lipat. */
                isDesktop: (typeof window !== 'undefined' && typeof window.matchMedia === 'function')
                    ? window.matchMedia('(min-width: 992px)').matches
                    : false,
                _desktopMedia: null,
                /* Cache hitungan progres: filter() atas seluruh daftar soal tiap
                   render mahal di HP kelas bawah, jadi hasilnya disimpan dan
                   dihitung ulang hanya saat jawaban/flag benar-benar berubah. */
                answeredCount: 0,
                flaggedCount: 0,
                _answeredState: {},

                activeQueue: Promise.resolve(),
                syncTimeout: null,
                statusPolling: false,
                statusPollTimer: null,
                statusPollInFlight: false,
                statusPollFailures: 0,
                statusPollGeneration: 0,
                realtimeStopped: false,
                wsReconnectTimeout: null,
                wsLivenessTimeout: null,
                wsAuthenticated: false,
                lastSyncTime: Date.now(),
                syncRevision: 0,
                syncedRevision: 0,
                syncQueued: false,
                syncRetryStopped: false,
                realtimeLifecycleBound: false,
                realtimePaused: false,
                pausedSaves: {},

                init() {
                    try {
                        const savedScale = localStorage.getItem('cbt_exam_font_scale');
                        if (savedScale === 'sm' || savedScale === 'md' || savedScale === 'lg') {
                            this.setFontScale(savedScale);
                        }
                    } catch (_) {}
                    window.addEventListener('offline', () => this.isOffline = true);
                    window.addEventListener('online', () => this.isOffline = false);

                    if (typeof window.matchMedia === 'function') {
                        this._desktopMedia = window.matchMedia('(min-width: 992px)');
                        this.isDesktop = this._desktopMedia.matches;
                        const onViewportChange = (e) => {
                            // Saat beralih ke desktop, tutup offcanvas mobile SEBELUM
                            // x-if melepas #questionGridSheet agar backdrop Bootstrap tidak tertinggal.
                            if (e.matches) {
                                this.closeMobileSidebar();
                                document.querySelectorAll('.offcanvas-backdrop').forEach((bd) => bd.remove());
                                document.body.style.overflow = '';
                                document.body.style.paddingRight = '';
                            }
                            this.isDesktop = e.matches;
                        };
                        if (typeof this._desktopMedia.addEventListener === 'function') {
                            this._desktopMedia.addEventListener('change', onViewportChange);
                        } else if (typeof this._desktopMedia.addListener === 'function') {
                            this._desktopMedia.addListener(onViewportChange);
                        }
                    }
                    
                    this.$watch('currentIndex', (val) => {
                        setTimeout(() => { if (typeof window.renderMath === 'function') window.renderMath(); }, 50);
                        if (ATTEMPT_ID && val !== undefined && val !== null) {
                            localStorage.setItem('current_question_index_' + ATTEMPT_ID, val);
                        }
                    });
                    
                    // Parse Matching Options for Type 4 and Type 5
                    if (Array.isArray(this.questions)) {
                        this.questions.forEach(q => {
                            q.is_flagged = false;
                            if (q.question_type == 4 || q.question_type == 5) {
                                q.matchingPairs = [];
                                let rights = [];
                                let savedMatching = {};
                                try { if (q.answer_text) savedMatching = JSON.parse(q.answer_text); } catch(e){}

                                let ansList = (this.allAnswers && q.log_id && this.allAnswers[q.log_id]) ? this.allAnswers[q.log_id] : [];
                                ansList.forEach(a => {
                                    let parts = (a.answer_text || '').split('|::|');
                                    let left = parts[0] || '';
                                    let right = parts[1] || '';
                                    if (left && right) {
                                        q.matchingPairs.push({
                                            left: left,
                                            right: right,
                                            selected: savedMatching[left] || ''
                                        });
                                        rights.push(right);
                                    }
                                });
                                q.matchingOptions = rights.sort(() => 0.5 - Math.random());
                            }
                        });
                    }

                    // Restore offline progress from localStorage if any
                    this.restoreLocalBackup();

                    // Hitungan progres awal (setelah parsing matching & restore backup)
                    this.recalcCounts();

                    // Restore saved question index from localStorage if any
                    if (ATTEMPT_ID) {
                        const savedIndex = localStorage.getItem('current_question_index_' + ATTEMPT_ID);
                        if (savedIndex !== null) {
                            const parsed = parseInt(savedIndex, 10);
                            if (!isNaN(parsed) && parsed >= 0 && parsed < this.questions.length) {
                                this.currentIndex = parsed;
                            }
                        }
                    }

                    // Init Auto Sync (Debounce + Max-Wait Hybrid)
                    this.scheduleAutoSync();

                    // Fallback saat tab ditutup/refresh
                    window.addEventListener('beforeunload', (e) => {
                        if (this.isSaving) {
                            e.preventDefault();
                            e.returnValue = ''; // Memicu konfirmasi penutupan pada browser modern
                        }
                        if (ATTEMPT_ID && this.syncRevision > this.syncedRevision) {
                            // Kirim satu last-gasp sync request menggunakan fetch keepalive Protobuf + CSRF header
                            try {
                                fetch('<?= base_url('/student/exam/auto-sync') ?>', {
                                    method: 'POST',
                                    credentials: 'same-origin',
                                    keepalive: true,
                                    headers: {
                                        'Accept': window.CbtProto.CONTENT_TYPE,
                                        'Content-Type': window.CbtProto.CONTENT_TYPE,
                                        'X-Requested-With': 'XMLHttpRequest',
                                        'X-CSRF-TOKEN': currentCsrfToken || ''
                                    },
                                    body: window.CbtProto.encode('ExamAutoSyncRequest', { attempt_id: ATTEMPT_ID, client_ts: Date.now() })
                                }).catch(() => {});
                            } catch (err) {}
                        }
                    });

                    // ═══ SSE: Real-time Ban/Kick Detection ═══
                    this.initWebSocket();

                    // ═══ Countdown Timer (if timed exam) ═══
                    if (durationMin > 0) {
                        const attemptDeadline = (startTime || beginTimeMs) + (durationMin * 60 * 1000);
                        this.endTimeMs = (typeof endTimeMs !== 'undefined' && endTimeMs > 0)
                            ? Math.min(endTimeMs, attemptDeadline)
                            : attemptDeadline;
                        this.timerInterval = setInterval(() => {
                            const now = Date.now() + this.serverTimeOffsetMs;
                            const distance = this.endTimeMs - now;

                            if (distance <= 0) {
                                clearInterval(this.timerInterval);
                                this.timeLeft = 0;
                                Swal.fire('Waktu Habis!', 'Waktu Anda telah habis! Ujian akan disubmit otomatis.', 'info').then(() => {
                                    this.submitFinish();
                                });
                            } else {
                                this.timeLeft = distance;
                                
                                // Tampilkan notifikasi peringatan jika sisa waktu <= 5 menit (300000 ms)
                                if (distance <= (APP_CFG.warning_threshold_ms || 300000) && !this.warningShown) {
                                    this.warningShown = true;
                                    Swal.fire({
                                        title: 'Peringatan Waktu!',
                                        text: 'Waktu ujian Anda tersisa 5 menit lagi.',
                                        icon: 'warning',
                                        toast: true,
                                        position: 'top-end',
                                        showConfirmButton: false,
                                        timer: 5000,
                                        timerProgressBar: true
                                    });
                                }
                            }
                        }, 1000);
                    }
                },

                /**
                 * Initialize WebSocket connection for real-time ban/kick detection.
                 * Automatically reconnects on connection loss.
                 */
                initRealtimeLifecycle() {
                    if (this.realtimeLifecycleBound || !window.addEventListener || !document.addEventListener) return;
                    this.realtimeLifecycleBound = true;
                    const refresh = () => {
                        if (this.realtimeStopped) return;
                        clearTimeout(this.statusPollTimer);
                        if (window.CbtPolling?.suspended()) return;
                        if (!this.wsAuthenticated && this.statusPolling && !this.statusPollInFlight) {
                            const delay = window.CbtPolling?.delay('exam-status', ATTEMPT_ID, 0, true) ?? 1000;
                            this.statusPollTimer = setTimeout(() => this.pollExamStatus(), delay);
                        }
                        this.scheduleAutoSync();
                    };
                    document.addEventListener('visibilitychange', refresh);
                    window.addEventListener('offline', refresh);
                    window.addEventListener('online', () => { if (!this.wsAuthenticated) this.startStatusPolling(); refresh(); });
                    window.addEventListener('pagehide', () => {
                        this.realtimePaused = !this.realtimeStopped;
                        clearTimeout(this.syncTimeout);
                        this.stopRealtime(false);
                    });
                    window.addEventListener('pageshow', () => {
                        if (!this.realtimePaused) return;
                        this.realtimePaused = false; this.realtimeStopped = false; this.ws = null;
                        this.initWebSocket(); this.scheduleAutoSync();
                        for (const id of Object.keys(this.pausedSaves || {})) this.enqueueRequest('autosave', { logId: isNaN(id) ? id : Number(id), retries: MAX_RETRIES });
                    });
                },

                initWebSocket() {
                    this.initRealtimeLifecycle?.();
                    // URL ditentukan server (App\Libraries\WebSocketUrl).
                    const wsBase = '<?= esc($wsUrl ?? '') ?>' || APP_CFG.websocket_url || '';
                    if (!wsBase) {
                        console.error('URL WebSocket tidak tersedia dari server');
                        this.startStatusPolling();
                        return;
                    }
                    const wsUrl = wsBase.replace(/\/+$/, '') + '/?ws_token=<?= esc($wsToken) ?>';
                    
                    this.connectWebSocket(wsUrl);
                },

                connectWebSocket(wsUrl) {
                    if (this.realtimeStopped || window.isSubmitting) return;
                    if (this.ws && this.ws.readyState < 2) return;
                    let socket;
                    try { socket = new WebSocket(wsUrl); socket.binaryType = 'arraybuffer'; }
                    catch (error) { this.startStatusPolling(); this.reconnectWebSocket(wsUrl); return; }
                    this.ws = socket;
                    this.wsAuthenticated = false;
                    this.armWebSocketTimeout(socket, FETCH_TIMEOUT_MS);

                    this.ws.onopen = () => {
                        if (this.ws !== socket || this.realtimeStopped) return;
                        // The server validates Redis tokens AFTER the transport opens.
                        // Keep polling and retry budgets until its connected acknowledgement.
                        this.armWebSocketTimeout(socket, FETCH_TIMEOUT_MS);
                    };

                    this.ws.onmessage = (e) => {
                        window.CbtProto.wsDispatch(e.data, (payload) => {
                        if (this.ws !== socket || this.realtimeStopped) return;
                        const eventName = payload.event || payload.type;
                        const data = payload.data || payload || {};
                        if (eventName === 'connected' && String(data.attempt_id) === String(ATTEMPT_ID)) {
                            this.wsAuthenticated = true;
                            clearTimeout(this.wsReconnectTimeout);
                            this.wsReconnectTimeout = null;
                            this.wsErrorCount = 0;
                            this.statusPollFailures = 0;
                            this.stopStatusPolling();
                        }
                        if (!this.wsAuthenticated) return;
                        this.armWebSocketTimeout(socket, 45000);

                        if (eventName === 'ban' || eventName === 'ejected') {
                            this.stopRealtime();
                            if (data && data.access_request_token) window.__lastAccessRequestToken = data.access_request_token;
                            promptUnbanOrRedirect(eventName === 'ban' ? 'Akun Di-Ban' : 'Ujian Dihentikan', data.message, LOGIN_URL, data && data.access_request_token);
                        } 
                        else if (eventName === 'kick') {
                            this.stopRealtime();
                            if (data && (data.reason === 'locked' || data.access_request_token)) {
                                if (data.access_request_token) window.__lastAccessRequestToken = data.access_request_token;
                                promptUnbanOrRedirect('Ujian Dihentikan', data.message, LOGIN_URL, data.access_request_token);
                            } else {
                                Swal.fire('Sesi Dihentikan', data.message, 'error').then(() => logoutAndRedirect(LOGIN_URL));
                            }
                        }
                        else if (eventName === 'cred_updated') {
                            this.handleCredentialGrace?.(Number(data.grace_until_ms), Number(data.server_time_ms), data.message);
                        }
                        else if (eventName === 'finished') {
                            this.stopRealtime();
                            Swal.fire('Ujian Selesai', data.message, 'info').then(() => {
                                window.location.href = DASHBOARD_URL;
                            });
                        }
                        else if (eventName === 'extend_time') {
                            if (data.test_id == <?= (int) $test->id ?>) {
                                durationMin = Number(data.duration_minutes) || 0;
                                const explicitEnd = Number.isFinite(Number(data.end_time_ms)) && Number(data.end_time_ms) > 0
                                    ? Number(data.end_time_ms)
                                    : 0;
                                const attemptCap = durationMin > 0
                                    ? ((startTime || beginTimeMs || Date.now()) + (durationMin * 60 * 1000))
                                    : 0;
                                if (explicitEnd > 0 && attemptCap > 0) {
                                    this.endTimeMs = Math.min(explicitEnd, attemptCap);
                                } else if (explicitEnd > 0) {
                                    this.endTimeMs = explicitEnd;
                                } else if (attemptCap > 0) {
                                    this.endTimeMs = attemptCap;
                                }
                                this.warningShown = false;
                                
                                Swal.fire({
                                    title: 'Waktu Ditambahkan!',
                                    text: 'Admin telah menambahkan waktu ujian. Silakan periksa sisa waktu Anda.',
                                    icon: 'success',
                                    toast: true,
                                    position: 'top-end',
                                    showConfirmButton: false,
                                    timer: 5000,
                                    timerProgressBar: true
                                });
                            }
                        }
                        else if (eventName === 'sync_mode') {
                            if (data.test_id !== null && data.test_id !== undefined && Number(data.test_id) > 0 && Number(data.test_id) === <?= (int) $test->id ?> && data.exam_mode === 'static' && data.static_page_path) {
                                this.redirectForModeDrift('<?= base_url() ?>' + data.static_page_path);
                            }
                        }
                        else if (eventName === 'heartbeat') {
                            if (this.ws && this.ws.readyState === WebSocket.OPEN) {
                                this.ws.send(window.CbtProto.wsEncode({ type: 'pong', event: 'pong' }));
                            }
                        }
                        });
                    };

                    this.ws.onclose = (e) => {
                        if (this.ws !== socket || this.realtimeStopped) return;
                        clearTimeout(this.wsLivenessTimeout);
                        console.warn('WebSocket closed', e);
                        if (window.examWebSocket === socket) window.examWebSocket = null;
                        this.startStatusPolling();
                        this.reconnectWebSocket(wsUrl);
                    };

                    this.ws.onerror = (err) => {
                        if (this.ws !== socket || this.realtimeStopped) return;
                        console.warn('WebSocket unavailable; polling exam status', err);
                        this.startStatusPolling();
                        socket.close();
                    };
                },

                reconnectWebSocket(wsUrl) {
                    if (this.realtimeStopped || window.isSubmitting || this.wsReconnectTimeout) return;
                    if (!this.wsErrorCount) this.wsErrorCount = 0;
                    this.wsErrorCount++;
                    
                    if (this.wsErrorCount > MAX_RETRIES) {
                        console.warn('WebSocket reconnect limit reached, relying on fallback');
                        return;
                    }
                    
                    const delay = retryDelay('websocket', this.wsErrorCount);
                    console.log(`Reconnecting WebSocket in ${delay}ms...`);
                    
                    this.wsReconnectTimeout = setTimeout(() => {
                        this.wsReconnectTimeout = null;
                        this.connectWebSocket(wsUrl);
                    }, delay);
                },

                armWebSocketTimeout(socket, delay) {
                    clearTimeout(this.wsLivenessTimeout);
                    this.wsLivenessTimeout = setTimeout(() => {
                        if (this.ws !== socket || this.realtimeStopped || window.isSubmitting) return;
                        this.startStatusPolling();
                        socket.close();
                    }, delay);
                },

                startStatusPolling() {
                    if (window.CbtPolling?.suspended() || !ATTEMPT_ID || this.statusPolling || this.realtimeStopped || window.isSubmitting || this.statusPollFailures > MAX_RETRIES) return;
                    this.statusPolling = true;
                    // Stagger failover too: a stopped daemon must not cause one HTTP burst.
                    this.statusPollTimer = setTimeout(() => this.pollExamStatus(), window.CbtPolling?.delay('exam-status', ATTEMPT_ID, 0, true) ?? retryDelay('ws-status-start', 1) - 1000);
                },

                stopStatusPolling() {
                    this.statusPollGeneration = (this.statusPollGeneration || 0) + 1;
                    this.statusPolling = false;
                    clearTimeout(this.statusPollTimer);
                    this.statusPollTimer = null;
                },

                async pollExamStatus() {
                    if (window.CbtPolling?.suspended() || !this.statusPolling || this.statusPollInFlight || this.realtimeStopped || window.isSubmitting) return;
                    this.statusPollInFlight = true;
                    const generation = this.statusPollGeneration;
                    const fallbackStatusBase = Number(APP_CFG.polling?.exam_fallback_status_ms) || 4000;
                    let delay = window.CbtPolling?.delay('exam-status', ATTEMPT_ID, fallbackStatusBase) ?? fallbackStatusBase;
                    try {
                        const response = await (window.CbtPolling?.request || fetchWithTimeout)('<?= base_url('/api/exam/status') ?>/' + ATTEMPT_ID, {
                            method: 'GET', credentials: 'include', headers: { 'Accept': window.CbtProto.CONTENT_TYPE, 'X-Requested-With': 'XMLHttpRequest' }, cache: 'no-store',
                        });
                        if (!response.ok) throw Object.assign(new Error('HTTP ' + response.status), { status: response.status, headers: response.headers });
                        const status = await window.CbtProto.decodeResponse(response, 'ExamStatusResponse');
                        if (!status || !['success', 'ban', 'ejected', 'finished'].includes(status.status)) {
                            throw Object.assign(new Error('Invalid exam status response'), { status: 400 });
                        }
                        if (generation !== this.statusPollGeneration || !this.statusPolling || this.realtimeStopped || window.isSubmitting) return;
                        this.statusPollFailures = 0;
                        this.applyExamStatus(status);
                    } catch (error) {
                        if (generation !== this.statusPollGeneration || !this.statusPolling || this.realtimeStopped) return;
                        this.statusPollFailures = (this.statusPollFailures || 0) + 1;
                        if (error.status === 401 || error.status === 403) {
                            this.stopRealtime();
                            logoutAndRedirect(LOGIN_URL);
                        } else if (this.statusPollFailures > MAX_RETRIES || !isRetryableStatus(error.status || 0)) {
                            this.stopStatusPolling();
                            console.warn('Exam status polling stopped after HTTP failure', error);
                        } else {
                            delay = retryDelay('ws-status', this.statusPollFailures, error);
                        }
                    } finally {
                        this.statusPollInFlight = false;
                        if (this.statusPolling && !this.realtimeStopped && !window.isSubmitting && !window.CbtPolling?.suspended()) {
                            clearTimeout(this.statusPollTimer);
                            delay = Math.max(delay, window.CbtPolling?.delay('exam-status', ATTEMPT_ID, 0) || 0);
                            this.statusPollTimer = setTimeout(() => this.pollExamStatus(), delay);
                        }
                    }
                },

                applyExamStatus(status) {
                    if (['ban', 'ejected', 'finished'].includes(status.status)) {
                        this.stopRealtime();
                        if (status && status.access_request_token) window.__lastAccessRequestToken = status.access_request_token;
                        if (status.status === 'finished') Swal.fire('Ujian Selesai', status.message, 'info').then(() => { window.location.href = DASHBOARD_URL; });
                        else promptUnbanOrRedirect(status.status === 'ban' ? 'Akun Di-Ban' : 'Sesi Dihentikan', status.message, LOGIN_URL, status && status.access_request_token);
                        return;
                    }
                    if (status.status !== 'success') return;
                    if (Number.isFinite(status.server_time_ms) && status.server_time_ms > 0) {
                        this.serverTimeOffsetMs = status.server_time_ms - Date.now();
                    }
                    if (Number.isFinite(status.end_time_ms) && status.end_time_ms > 0) {
                        this.endTimeMs = Number(status.end_time_ms);
                    }
                    if (Number.isFinite(status.cred_grace_until_ms) && status.cred_grace_until_ms > 0) {
                        this.handleCredentialGrace?.(status.cred_grace_until_ms, status.server_time_ms);
                    }
                    if (status.duration_minutes > durationMin) this.warningShown = false;
                    durationMin = status.duration_minutes;
                    if (status.exam_mode === 'static' && status.static_page_path) {
                        this.redirectForModeDrift('<?= base_url() ?>' + status.static_page_path);
                    }
                },

                redirectForModeDrift(targetUrl) {
                    if (!targetUrl || this.modeDriftRedirecting) return;
                    this.modeDriftRedirecting = true;
                    this.stopRealtime();
                    window.isSubmitting = true;
                    if (typeof Swal !== 'undefined') {
                        Swal.fire({
                            title: 'Mode Ujian Diperbarui',
                            text: 'Mengalihkan ke halaman ujian terbaru...',
                            icon: 'info',
                            toast: true,
                            position: 'top-end',
                            showConfirmButton: false,
                            timer: 800
                        });
                    }
                    setTimeout(() => { window.location.href = targetUrl; }, 800);
                },

                handleCredentialGrace(graceUntilMs, serverTimeMs, message) {
                    if (!Number.isFinite(graceUntilMs) || graceUntilMs <= 0 || this.realtimeStopped) return;
                    if (this.credGraceNotifiedFor === graceUntilMs) return;
                    this.credGraceNotifiedFor = graceUntilMs;

                    const refNowMs = Number.isFinite(serverTimeMs) ? serverTimeMs : Date.now();
                    const remainingMs = Math.max(0, graceUntilMs - refNowMs);
                    const mins = Math.max(1, Math.ceil(remainingMs / 60000));

                    Swal.fire({
                        title: 'Informasi Akun Diperbarui',
                        text: message || ('Username atau password akun Anda telah diperbarui. Sesi ini akan berakhir dalam ' + mins + ' menit.'),
                        icon: 'warning',
                        toast: true,
                        position: 'top-end',
                        showConfirmButton: false,
                        timer: 10000,
                        timerProgressBar: true
                    });

                    clearTimeout(this.credGraceFlushTimer);
                    clearTimeout(this.credGraceLogoutTimer);

                    const flushDelay = Math.max(0, remainingMs - 5000);
                    this.credGraceFlushTimer = setTimeout(() => {
                        if (this.realtimeStopped || window.isSubmitting) return;
                        if (typeof this.flushPendingSaves === 'function') this.flushPendingSaves();
                        clearTimeout(this.syncTimeout);
                        if ((this.syncRevision || 0) > (this.syncedRevision || 0) && typeof this.enqueueRequest === 'function') {
                            this.enqueueRequest('sync');
                        }
                    }, flushDelay);

                    this.credGraceLogoutTimer = setTimeout(async () => {
                        if (this.realtimeStopped || window.isSubmitting) return;
                        if (typeof this.flushPendingSaves === 'function') this.flushPendingSaves();
                        if (this.activeQueue) {
                            try { await this.activeQueue; } catch (e) {}
                        }
                        this.stopRealtime();
                        logoutAndRedirect(LOGIN_URL);
                    }, remainingMs);
                },

                stopRealtime(terminal = true) {
                    if (terminal) window.__antiCheat?.stop();
                    this.realtimeStopped = true;
                    this.stopStatusPolling();
                    clearTimeout(this.wsReconnectTimeout);
                    clearTimeout(this.wsLivenessTimeout);
                    clearTimeout(this.credGraceFlushTimer);
                    clearTimeout(this.credGraceLogoutTimer);
                    if (window.examWebSocket === this.ws) window.examWebSocket = null;
                    if (this.ws) this.ws.close();
                },

                get currentQuestion() { 
                    return (Array.isArray(this.questions) && this.questions[this.currentIndex]) ? this.questions[this.currentIndex] : {}; 
                },
                get currentAnswers() { 
                    const q = this.currentQuestion;
                    if (!q || !q.log_id) return [];
                    return (this.allAnswers && this.allAnswers[q.log_id]) ? this.allAnswers[q.log_id] : []; 
                },

                formatTime(ms) {
                    if (ms <= 0) return "00:00:00";
                    let h = Math.floor(ms / 3600000);
                    let m = Math.floor((ms % 3600000) / 60000);
                    let s = Math.floor((ms % 60000) / 1000);
                    return (h<10?"0"+h:h)+":"+(m<10?"0"+m:m)+":"+(s<10?"0"+s:s);
                },

                nextQuestion() {
                    if (this.currentIndex < this.questions.length - 1) this.currentIndex++;
                    else this.confirmFinish();
                },
                prevQuestion() { if (this.currentIndex > 0) this.currentIndex--; },
                goToQuestion(idx) { 
                    this.currentIndex = idx; 
                    if (ATTEMPT_ID) {
                        localStorage.setItem('current_question_index_' + ATTEMPT_ID, idx);
                    }
                },
                setFontScale(scale) {
                    const next = (scale === 'sm' || scale === 'lg') ? scale : 'md';
                    this.fontScale = next;
                    document.body.setAttribute('data-font-scale', next);
                    try { localStorage.setItem('cbt_exam_font_scale', next); } catch (_) {}
                },

                closeMobileSidebar() {
                    const el = document.getElementById('questionGridSheet');
                    if (el) {
                        const bs = bootstrap.Offcanvas.getInstance(el);
                        if (bs) bs.hide();
                    }
                },

                selectRadio(answerId) {
                    // Prevent saving if the answer is already selected
                    let currentSelected = this.currentAnswers.find(a => a.is_selected == 1);
                    if (currentSelected && currentSelected.answer_id == answerId) {
                        return; 
                    }
                    this.currentAnswers.forEach(a => { a.is_selected = (a.answer_id == answerId) ? 1 : 0; });
                    this.saveAnswer();
                },
                toggleCheckbox(answerId, isChecked) {
                    let ans = this.currentAnswers.find(a => a.answer_id == answerId);
                    if (ans) {
                        // Prevent saving if state is unchanged
                        if (ans.is_selected == (isChecked ? 1 : 0)) return;
                        ans.is_selected = isChecked ? 1 : 0;
                    }
                    this.saveAnswer();
                },
                updateMatching(index, value) {
                    // Prevent saving if value is unchanged
                    if (this.questions[this.currentIndex].matchingPairs[index].selected === value) return;
                    this.questions[this.currentIndex].matchingPairs[index].selected = value;
                    this.saveAnswer();
                },

                /* Pesan dari server kalau terbaca; saat nginx yang menjawab,
                   badannya HTML, bukan JSON. */
                readServerMessage(err) {
                    try {
                        const body = err && err.responseJSON;
                        if (body && typeof body.message === 'string' && body.message) {
                            return body.message;
                        }
                    } catch (e) { /* badan bukan JSON */ }
                    return 'Penyimpanan jawaban di server sedang tidak dapat dijangkau.';
                },

                /* Bekukan ujian di tempat. Sengaja TIDAK memindahkan halaman:
                   sesi tersimpan di Redis, jadi kalau Redis yang tumbang siswa
                   tidak akan bisa login kembali. Dengan bertahan di sini,
                   jawaban di memori utuh sampai siswa mencoba simpan ulang. */
                enterStorageDown(logId, message) {
                    if (logId !== undefined && logId !== null) {
                        this.storagePending[logId] = true;
                    }
                    this.storageDownMsg = message || 'Penyimpanan jawaban di server sedang tidak dapat dijangkau.';
                    this.isSaving = false;
                    this.showErrorToast = false;

                    this.storageDown = true;
                    this.saveState = 'failed';
                    this.saveErrorMsg = this.storageDownMsg || 'Gagal menyimpan ke server. Periksa koneksi Anda.';
                    if (this.syncTimeout) clearTimeout(this.syncTimeout);
                },

                async retryStorage() {
                    if (!this.storageDown || this.storageRetrying) return;
                    this.storageRetrying = true;

                    let pending = Object.keys(this.storagePending);
                    if (pending.length === 0) {
                        /* Denyutnya harus autosave, bukan auto-sync: auto-sync
                           menjawab 'success' walau penyiraman Redis ke MariaDB
                           gagal, jadi ia akan mencabut status beku tanpa satu
                           pun jawaban benar-benar tersimpan. */
                        const current = this.currentQuestion ? this.currentQuestion.log_id : null;
                        if (current) pending = [current];
                    }

                    try {
                        for (const id of pending) {
                            await this.enqueueRequest('autosave', { logId: isNaN(id) ? id : Number(id), retries: MAX_RETRIES, storageRecovery: true });
                            if (this.storagePending[id]) break;
                        }
                    } finally {
                        this.storageRetrying = false;
                    }
                },

                /* Satu penyimpanan yang benar-benar berhasil adalah satu-satunya
                   bukti sah bahwa penyimpanan server sudah pulih. */
                exitStorageDown(logId) {
                    if (logId !== undefined && logId !== null) {
                        delete this.storagePending[logId];
                    }
                    if (Object.keys(this.storagePending).length > 0) return;
                    this.saveState = 'saved';
                    this.saveErrorMsg = '';
                    if (!this.storageDown) return;

                    this.storageDown = false;
                    this.storageDownMsg = '';
                    this.storagePending = {};
                    this.scheduleAutoSync();
                },

                scheduleAutoSync() {
                    clearTimeout(this.syncTimeout);
                    if (this.storageDown || this.syncQueued || this.syncRetryStopped || this.realtimeStopped || window.CbtPolling?.suspended()) return;
                    if (!(this.syncRevision > this.syncedRevision)) return;
                    const base = Math.max(0, (APP_CFG.auto_sync_debounce_ms || 12000) - (Date.now() - this.lastSyncTime));
                    const delay = window.CbtPolling?.delay('exam-sync', ATTEMPT_ID, base) ?? base;
                    this.syncTimeout = setTimeout(() => {
                        this.syncQueued = true;
                        this.enqueueRequest('sync').finally(() => { this.syncQueued = false; this.scheduleAutoSync(); });
                    }, delay);
                },

                enqueueRequest(action, params = {}) {
                    if (action === 'autosave') this.saveLocalBackup();
                    this.activeQueue = this.activeQueue.then(() => {
                        return this.performNetworkRequest(action, params);
                    }).catch((err) => {
                        console.warn("Recovered from queue error:", err);
                        // Telan error agar chain berikutnya tidak mati
                        return Promise.resolve();
                    });
                    return this.activeQueue;
                },

                async performNetworkRequest(action, params) {
                    if (this.storageDown && !params.storageRecovery) {
                        if (action === 'autosave') this.storagePending[params.logId] = true;
                        return;
                    }
                    await waitForRetryCooldown();
                    if (window.CbtPolling) {
                        try { await window.CbtPolling.pace(); }
                        catch (error) {
                            if (error.name !== 'AbortError') throw error;
                            if (action === 'autosave') {
                                this.pausedSaves = this.pausedSaves || {};
                                this.pausedSaves[params.logId] = true;
                                this.storagePending[params.logId] = true; this.saveState = 'failed';
                            }
                            return;
                        }
                    }
                    return new Promise((resolve) => {
                        if (action === 'sync') {
                            if (!ATTEMPT_ID || !(this.syncRevision > this.syncedRevision)) return resolve();
                            const revision = this.syncRevision;
                            protoPost('<?= base_url('/student/exam/auto-sync') ?>', 'ExamAutoSyncRequest', 'ExamAutoSyncResponse', {
                                attempt_id: ATTEMPT_ID,
                                client_ts: Date.now(),
                            }, FETCH_TIMEOUT_MS).then(async (r) => {
                                 const res = r.ok ? r.data : r;
                                 if (!res || res.status !== 'success') {
                                     if (res && res.status === 'kicked' && res.reason === 'locked') {
                                         this.syncRetryStopped = true;
                                         this.stopRealtime?.();
                                         window.__antiCheat?.stop();
                                         window.__fullscreenConsent?.exit?.();
                                         if (res.access_request_token) window.__lastAccessRequestToken = res.access_request_token;
                                         promptUnbanOrRedirect('Ujian Dihentikan', res.message, LOGIN_URL, res.access_request_token);
                                         resolve();
                                         return;
                                     }
                                     const status = typeof res?.status === 'number' ? res.status : 400;
                                     const errPayload = (res && res.responseJSON) || res;
                                     if (status === 403 && !params.sebRetried && isSebRetryableReason(errPayload) && await trySebSelfHeal(errPayload)) {
                                         this.performNetworkRequest('sync', { ...params, sebRetried: true }).then(resolve);
                                         return;
                                     }
                                     if (status === 401 || status === 403 || res?.action === 'logout') {
                                         this.syncRetryStopped = true;
                                         this.stopRealtime?.();
                                         window.__antiCheat?.stop();
                                         window.__fullscreenConsent?.exit?.();
                                         const msg = res?.responseJSON?.message || res?.message || 'Sesi Anda telah berakhir atau dihentikan.';
                                         Swal.fire('Sesi Berakhir', msg, 'error').then(() => {
                                             if (typeof logoutAndRedirect === 'function') logoutAndRedirect('<?= base_url('/login') ?>');
                                             else window.location.href = '<?= base_url('/login') ?>';
                                         });
                                         resolve();
                                         return;
                                     }
                                     const retry = params.retryAttempt || 0;
                                     if (isRetryableStatus(status) && retry < MAX_RETRIES) {
                                         const delay = retryDelay('sync', retry + 1, res);
                                         setTimeout(() => this.performNetworkRequest('sync', { retryAttempt: retry + 1 }).then(resolve), delay);
                                     } else { this.syncRetryStopped = true; resolve(); }
                                     return;
                                 }
                                 this.syncedRevision = Math.max(this.syncedRevision, revision);
                                 this.lastSyncTime = Date.now();
                                 this.scheduleAutoSync();
                                 resolve();
                             }).catch(() => {
                                 const retry = params.retryAttempt || 0;
                                 if (retry < MAX_RETRIES) {
                                     const delay = retryDelay('sync', retry + 1, { status: 0 });
                                     setTimeout(() => this.performNetworkRequest('sync', { retryAttempt: retry + 1 }).then(resolve), delay);
                                 } else { this.syncRetryStopped = true; resolve(); }
                             });
                        } else if (action === 'autosave') {
                            const { logId } = params;
                            const retries = Math.max(0, Math.min(params.retries ?? MAX_RETRIES, MAX_RETRIES));
                            const retryAttempt = params.retryAttempt || 0;
                            const q = this.questions.find(x => x.log_id === logId);
                            if (!q) return resolve();

                            let passedData = { log_id: logId, question_type: q.question_type };
                            if (q.question_type == 3) {
                                passedData.answer_text = q.answer_text;
                            } else if (q.question_type == 4 || q.question_type == 5) {
                                let matches = {};
                                (q.matchingPairs || []).forEach(p => { matches[p.left] = p.selected; });
                                passedData.matching_answers_json = JSON.stringify(matches);
                            } else {
                                const ansList = this.allAnswers[logId] || [];
                                passedData.selected_answers = ansList.filter(a => a.is_selected == 1).map(a => a.answer_id);
                            }

                            this.isSaving = true;
                            this.showErrorToast = false;
                            this.saveState = 'saving';

                            const failed = (err) => {
                                const delay = retryDelay('autosave:' + logId, retryAttempt + 1, err);
                                if (isRetryableStatus(err.status) && retries > 0) {
                                    setTimeout(() => {
                                        this.performNetworkRequest('autosave', {
                                            ...params, retries: retries - 1, retryAttempt: retryAttempt + 1
                                        }).then(resolve);
                                    }, delay);
                                    return;
                                }
                                this.enterStorageDown(logId, this.readServerMessage(err));
                                resolve();
                            };

                            protoPost('<?= base_url('/student/exam/autosave') ?>', 'ExamAutosaveRequest', 'ExamAutosaveResponse', passedData, FETCH_TIMEOUT_MS)
                             .then(async (r) => {
                                 if (!r.ok) {
                                     const err = r;
                                     const errPayload = (err && err.responseJSON) || err;
                                     if (err.status === 403 && !params.sebRetried && isSebRetryableReason(errPayload) && await trySebSelfHeal(errPayload)) {
                                         this.performNetworkRequest('autosave', { ...params, sebRetried: true }).then(resolve);
                                         return;
                                     }
                                     if (err.status === 401 || err.status === 403) {
                                         window.__antiCheat?.stop();
                                         this.isSaving = false;
                                         window.__fullscreenConsent?.exit?.();
                                         const msg = (errPayload && errPayload.message) || 'Sesi Anda telah habis atau dihentikan.';
                                         Swal.fire('Sesi Berakhir', msg, 'error').then(() => {
                                             redirectReplace(LOGIN_URL);
                                         });
                                         resolve();
                                     } else {
                                         failed(err);
                                     }
                                     return;
                                 }
                                 const res = r.data;
                                 this.isSaving = false;
                                 if (res && res.status === 'kicked') {
                                     window.__antiCheat?.stop();
                                     window.__fullscreenConsent?.exit?.();
                                     if (res.reason === 'locked') {
                                         if (res.access_request_token) window.__lastAccessRequestToken = res.access_request_token;
                                         promptUnbanOrRedirect('Ujian Dihentikan', res.message, LOGIN_URL, res.access_request_token);
                                     } else {
                                         Swal.fire('Informasi', res.message, 'info').then(() => {
                                             redirectReplace(LOGIN_URL);
                                         });
                                     }
                                     resolve();
                                     return;
                                 }
                                 if (!res || res.status !== 'success') {
                                     failed({ status: 400, responseJSON: res });
                                     return;
                                 }
                                 if (this.pausedSaves) delete this.pausedSaves[logId];
                                 this.syncRevision = (this.syncRevision || 0) + 1;
                                 this.syncRetryStopped = false;
                                 this.scheduleAutoSync();
                                 this.exitStorageDown(logId);
                                 this.showSavedToast = true;
                                 setTimeout(() => { this.showSavedToast = false; }, 2000);
                                 resolve();
                             })
                             .catch(() => {
                                 failed({ status: 0, responseJSON: null });
                             });
                        } else {
                            resolve(); // unknown action
                        }
                    });
                },

                scheduleEssaySave(logId) {
                    if (!logId) return;
                    this._typingQid = logId;
                    this.syncAnsweredCount(logId);
                    if (this.saveTimers && this.saveTimers[logId]) {
                        clearTimeout(this.saveTimers[logId]);
                    }
                    this.saveTimers[logId] = setTimeout(() => {
                        delete this.saveTimers[logId];
                        this.saveAnswer(logId);
                    }, 500);
                },

                flushPendingSaves() {
                    if (!this.saveTimers) return;
                    Object.keys(this.saveTimers).forEach((logId) => {
                        clearTimeout(this.saveTimers[logId]);
                        delete this.saveTimers[logId];
                        this.syncAnsweredCount(logId);
                        this.enqueueRequest('autosave', { logId: isNaN(logId) ? logId : Number(logId), retries: 3 });
                    });
                },

                saveAnswer(qIdToSave = null) {
                    let logId = qIdToSave;
                    if (!logId && this.currentQuestion) {
                        logId = this.currentQuestion.log_id;
                    }
                    if (!logId) return;
                    // Jawaban berubah → update cache progres dengan delta, bukan filter penuh.
                    this.syncAnsweredCount(logId);
                    if (this.saveTimers && this.saveTimers[logId]) {
                        clearTimeout(this.saveTimers[logId]);
                        delete this.saveTimers[logId];
                    }

                    // Meng-update jadwal sync setiap ada interaksi user
                    this.scheduleAutoSync();
                    
                    // Masukkan ke antrean tunggal
                    this.enqueueRequest('autosave', { logId: logId, retries: 3 });
                },

                isQuestionAnswered(q) {
                    if (!q) return false;
                    if (q.question_type == 3) {
                        return Boolean(q.answer_text && q.answer_text.trim() !== '');
                    }
                    if (q.question_type == 4 || q.question_type == 5) {
                        return Boolean(q.matchingPairs && q.matchingPairs.length > 0 && q.matchingPairs.every(p => p.selected !== ''));
                    }
                    const ansList = (this.allAnswers && q.log_id && this.allAnswers[q.log_id]) ? this.allAnswers[q.log_id] : [];
                    return ansList.some(a => a.is_selected == 1);
                },

                countAnswered() {
                    if (!Array.isArray(this.questions)) return 0;
                    return this.questions.filter(q => this.isQuestionAnswered(q)).length;
                },

                countFlagged() {
                    if (!Array.isArray(this.questions)) return 0;
                    return this.questions.filter(q => q.is_flagged).length;
                },

                recalcCounts() {
                    // Full pass hanya saat init/restore. Perubahan jawaban memakai delta.
                    if (!Array.isArray(this.questions)) {
                        this._answeredState = {};
                        this.answeredCount = 0;
                        this.flaggedCount = 0;
                        return;
                    }
                    const answeredState = {};
                    let answered = 0;
                    let flagged = 0;
                    this.questions.forEach((q) => {
                        const key = String(q.log_id);
                        const isAnswered = this.isQuestionAnswered(q);
                        answeredState[key] = isAnswered;
                        if (isAnswered) answered++;
                        if (q.is_flagged) flagged++;
                    });
                    this._answeredState = answeredState;
                    this.answeredCount = answered;
                    this.flaggedCount = flagged;
                },

                syncAnsweredCount(logId) {
                    if (logId === undefined || logId === null || !Array.isArray(this.questions)) return;
                    const key = String(logId);
                    const q = this.questions.find((item) => String(item.log_id) === key);
                    if (!q) return;
                    const nowAnswered = this.isQuestionAnswered(q);
                    const wasAnswered = !!this._answeredState[key];
                    if (nowAnswered === wasAnswered) return;
                    this._answeredState[key] = nowAnswered;
                    this.answeredCount = Math.max(0, this.answeredCount + (nowAnswered ? 1 : -1));
                },

                toggleFlag() {
                    if (!this.currentQuestion) return;
                    const next = !this.currentQuestion.is_flagged;
                    this.currentQuestion.is_flagged = next;
                    this.flaggedCount = Math.max(0, this.flaggedCount + (next ? 1 : -1));
                },

                getGridButtonClass(idx) {
                    const q = (Array.isArray(this.questions) && this.questions[idx]) ? this.questions[idx] : {};
                    let classes = [];
                    if (q.is_flagged) {
                        classes.push('flagged');
                    } else {
                        classes.push(this.isQuestionAnswered(q) ? 'answered' : 'unanswered');
                    }
                    if (idx === this.currentIndex) classes.push('current');
                    return classes.join(' ');
                },

                async confirmFinish() {
                    // Hitung ulang dari sumber (bukan cache) sebagai gerbang final
                    // agar siswa tidak bisa lolos lewat cache yang basi.
                    const answered = this.countAnswered();
                    if (ALLOW_NOANSWER === 0 && answered < this.questions.length) {
                        new bootstrap.Modal(document.getElementById('unansweredRequiredModal')).show();
                        return;
                    }

                    if (this.activeQueue) {
                        try { await this.activeQueue; } catch(e) {}
                    }

                    this.isSaving = true;
                    protoPost('<?= base_url('/student/exam/check-score') ?>', 'ExamCheckScoreRequest', 'ExamCheckScoreResponse', { attempt_id: ATTEMPT_ID }, FETCH_TIMEOUT_MS)
                     .then((r) => {
                         this.isSaving = false;
                         const res = r.data || {};
                         if (r.ok && res.status === 'success') {
                             if (res.score < <?= $test->passing_score ?>) {
                                 new bootstrap.Modal(document.getElementById('warningFinishModal')).show();
                             } else {
                                 new bootstrap.Modal(document.getElementById('finishModal')).show();
                             }
                         } else {
                             new bootstrap.Modal(document.getElementById('finishModal')).show();
                         }
                     })
                     .catch(() => {
                         this.isSaving = false;
                         new bootstrap.Modal(document.getElementById('finishModal')).show();
                     });
                },

                async forceSubmit() {
                    const w1 = await Swal.fire({
                        title: 'Peringatan 1',
                        text: "Apakah Anda yakin ingin mengakhiri ujian?",
                        icon: 'warning',
                        showCancelButton: true,
                        confirmButtonText: 'Yakin',
                        cancelButtonText: 'Batal'
                    });
                    if (!w1.isConfirmed) return;
                    
                    const w2 = await Swal.fire({
                        title: 'Peringatan 2',
                        text: "Anda masih memiliki waktu. Yakin ingin benar-benar menyerah?",
                        icon: 'warning',
                        showCancelButton: true,
                        confirmButtonText: 'Yakin Menyerah',
                        cancelButtonText: 'Batal'
                    });
                    if (!w2.isConfirmed) return;
                    
                    const w3 = await Swal.fire({
                        title: 'Peringatan Terakhir',
                        text: "Ujian akan diakhiri secara permanen. Lanjutkan?",
                        icon: 'error',
                        showCancelButton: true,
                        confirmButtonText: 'Akhiri Ujian',
                        cancelButtonText: 'Batal',
                        confirmButtonColor: '#d33'
                    });
                    if (w3.isConfirmed) {
                        document.querySelectorAll('.modal.show').forEach(m => {
                            bootstrap.Modal.getInstance(m)?.hide();
                        });
                        this.submitFinish();
                    }
                },

                async submitFinish(sebRetried = false) {
                    window.isSubmitting = true;
                    window.__fullscreenConsent?.exit?.();

                    this.flushPendingSaves();

                    if (this.activeQueue) {
                        try { await this.activeQueue; } catch(e) {}
                    }

                    if (this.storageDown || Object.keys(this.storagePending).length > 0) {
                        window.isSubmitting = false;
                        Swal.fire('Jawaban Belum Tersimpan', 'Coba simpan lagi dan panggil pengawas sebelum menyelesaikan ujian.', 'error');
                        return;
                    }
                    await waitForRetryCooldown();

                    protoPost(FINISH_URL, 'ExamFinishRequest', 'ExamFinishResponse', { attempt_id: ATTEMPT_ID }, FINISH_TIMEOUT_MS)
                     .then((r) => {
                         if (!r.ok) throw r;
                         const res = r.data;
                         if (!res || typeof res !== 'object' || res.status !== 'success') {
                             window.isSubmitting = false;
                             const errMsg = (res && res.message) ? res.message : 'Gagal menyelesaikan ujian. Silakan coba lagi.';
                             Swal.fire('Error', errMsg, 'error');
                             return;
                         }
                         try {
                             if (ATTEMPT_ID) {
                                 localStorage.removeItem('cbt_backup_attempt_' + ATTEMPT_ID);
                                 localStorage.removeItem('current_question_index_' + ATTEMPT_ID);
                             }
                         } catch (_) {}
                         if (window.CommsBridge) {
                             window.CommsBridge.requestExit("<?= esc($wsToken) ?>");
                         }
                         if (res.redirect) {
                             window.location.href = res.redirect;
                         } else {
                             window.location.href = "<?= base_url('/student/results/view/' . $test->id) ?>";
                         }
                     })
                     .catch(async (err) => {
                         const errPayload = (err && err.responseJSON) || err;
                         if (err && err.status === 403 && !sebRetried && isSebRetryableReason(errPayload) && await trySebSelfHeal(errPayload)) {
                             return this.submitFinish(true);
                         }
                         window.isSubmitting = false;
                         const errMsg = (err && err.responseJSON && err.responseJSON.message)
                             ? err.responseJSON.message
                             : 'Gagal menyelesaikan ujian. Silakan coba lagi.';
                         Swal.fire('Error', errMsg, 'error');
                     });
                },

                saveLocalBackup() {
                    if (!ATTEMPT_ID) return;
                    const backupData = {
                        questions: this.questions.map(q => ({
                            question_id: q.question_id || null,
                            log_id: q.log_id || q.id || null,
                            answer_text: q.answer_text || '',
                            is_flagged: q.is_flagged || false,
                            matchingPairs: q.matchingPairs ? q.matchingPairs.map(p => ({ left: p.left, selected: p.selected })) : null
                        })),
                        answers: this.allAnswers
                    };
                    localStorage.setItem("cbt_backup_attempt_" + ATTEMPT_ID, JSON.stringify(backupData));
                },

                restoreLocalBackup() {
                    if (!ATTEMPT_ID) return;
                    const raw = localStorage.getItem("cbt_backup_attempt_" + ATTEMPT_ID);
                    if (!raw) return;
                    try {
                        const backup = JSON.parse(raw);
                        if (backup && backup.questions && backup.answers) {
                            let needsSaveIds = [];

                            const keyOf = (x) => {
                                if (!x) return '';
                                return (x.log_id !== undefined && x.log_id !== null)
                                    ? String(x.log_id)
                                    : String(x.question_id || x.id || '');
                            };
                            this.questions.forEach((q, idx) => {
                                const qKeyStr = keyOf(q);
                                const bq = qKeyStr ? backup.questions.find(x => keyOf(x) === qKeyStr) : null;
                                if (!bq) return;

                                q.is_flagged = bq.is_flagged || q.is_flagged;

                                if (q.question_type == 3) {
                                    if (bq.answer_text && (!q.answer_text || q.answer_text.trim() === '')) {
                                        q.answer_text = bq.answer_text;
                                        needsSaveIds.push(idx);
                                    }
                                } else if (q.question_type == 4 || q.question_type == 5) {
                                    let backupMatching = {};
                                    bq.matchingPairs.forEach(p => { backupMatching[p.left] = p.selected; });

                                    let changed = false;
                                    q.matchingPairs.forEach(p => {
                                        if (backupMatching[p.left] && !p.selected) {
                                            p.selected = backupMatching[p.left];
                                            changed = true;
                                        }
                                    });
                                    if (changed) {
                                        needsSaveIds.push(idx);
                                    }
                                } else {
                                    const serverAnswers = this.allAnswers[q.question_id || q.log_id] || [];
                                    const backupAnswers = backup.answers[q.question_id || q.log_id] || [];

                                    let changed = false;
                                    serverAnswers.forEach(sa => {
                                        const ba = backupAnswers.find(x => x.answer_id === sa.answer_id);
                                        if (ba && ba.is_selected == 1 && sa.is_selected == 0) {
                                            sa.is_selected = 1;
                                            changed = true;
                                        }
                                    });
                                    if (changed) {
                                        needsSaveIds.push(idx);
                                    }
                                }
                            });

                            // Sequentially sync any unsaved offline answers back to the server
                            if (needsSaveIds.length > 0) {
                                let saveSequence = Promise.resolve();
                                needsSaveIds.forEach(idx => {
                                    saveSequence = saveSequence.then(() => {
                                        return new Promise((resolve) => {
                                            const prevIndex = this.currentIndex;
                                            this.currentIndex = idx;
                                            this.saveAnswer();
                                            setTimeout(() => {
                                                this.currentIndex = prevIndex;
                                                resolve();
                                            }, 250);
                                        });
                                    });
                                });
                            }
                        }
                    } catch (e) {
                        console.error("Failed to restore local backup", e);
                    }
                }
            }));
        });

        // ═══════════════════════════════════════════════════════
        //  3. ANTI-CHEAT ENGINE
        // ═══════════════════════════════════════════════════════
        
        (function() {
            let reportInFlight = false;
            let lastReportAt = -Infinity;
            let suspendInterval = null;
            // Read fresh configuration after static/bundle initialization.
            const getAC = window.getAC = function() { return <?= json_encode(['enabled' => (bool) $isAntiCheatEnabled,
                    'auto_submit_on_cheat' => !empty($test->auto_submit_on_cheat),
                    'max_strikes' => (int) $settingModel->getValue('max_cheat_strikes', 2),
                    'suspend_timer' => (int) $settingModel->getValue('suspend_timer_seconds', 30)]) ?>; };
            const enabled = () => getAC().enabled !== false || !!getAC().auto_submit_on_cheat;
            const isKioskApp = () => !!(window.__KIOSK_BUNDLE__ || window.CommsBridge);
            const isSebApp = () => !!(window.SafeExamBrowser || (typeof navigator !== 'undefined' && /\bSEB\/[0-9]/i.test(navigator.userAgent || '')));
            const isLockedBrowserApp = () => isKioskApp() || isSebApp();
            const getFullscreenElement = () => document.fullscreenElement || document.webkitFullscreenElement || document.msFullscreenElement || null;
            const getRequestFullscreenMethod = (el) => el ? (el.requestFullscreen || el.webkitRequestFullscreen || el.msRequestFullscreen || null) : null;

            function exitFullscreenCross() {
                const efs = document.exitFullscreen || document.webkitExitFullscreen || document.msExitFullscreen;
                if (!efs || !getFullscreenElement()) return Promise.resolve();
                try {
                    const res = efs.call(document);
                    return (res && typeof res.catch === 'function') ? res.catch(() => {}) : Promise.resolve(res);
                } catch (e) {
                    return Promise.resolve();
                }
            }

            function requestFullscreenCross(el) {
                const target = el || document.documentElement;
                const rfs = getRequestFullscreenMethod(target);
                if (!rfs) return Promise.resolve(false);
                try {
                    const res = rfs.call(target);
                    if (res && typeof res.then === 'function') {
                        return res.then(() => {
                            if (getFullscreenElement()) return true;
                            return new Promise((resolve) => setTimeout(() => resolve(!!getFullscreenElement()), 80));
                        }).catch(() => false);
                    }
                    return new Promise((resolve) => setTimeout(() => resolve(!!getFullscreenElement()), 150));
                } catch (e) {
                    return Promise.resolve(false);
                }
            }

            let consentOverlayOpen = false;
            let consentFlowPending = false;
            let fullscreenWaived = false;
            let fullscreenActivatedOnce = !!getFullscreenElement();
            let consentFallbackReason = 'denied';
            const isConsentBusy = () => consentOverlayOpen || consentFlowPending;
            const busy = () => reportInFlight || isSuspended || isLocked || !!window.isSubmitting || isConsentBusy();

            async function sendDeviceStatus(fullscreenStatus) {
                if (!ATTEMPT_ID || isLockedBrowserApp() || !fullscreenStatus) return null;
                const endpoint = typeof DEVICE_STATUS_URL !== 'undefined'
                    ? DEVICE_STATUS_URL
                    : ((typeof API === 'string' ? API : '') + '/api/exam/device-status');
                const testIdVal = typeof TEST_ID !== 'undefined'
                    ? TEST_ID
                    : ((typeof EXAM_CONFIG !== 'undefined' && EXAM_CONFIG.testId) || 0);
                try {
                    const r = await protoPost(endpoint, 'ExamDeviceStatusRequest', 'ExamDeviceStatusResponse', {
                        attempt_id: ATTEMPT_ID,
                        test_id: testIdVal,
                        fullscreen_status: fullscreenStatus,
                    }, 3000);
                    return r.data || null;
                } catch (err) {
                    console.warn('Device status update failed:', err);
                }
                return null;
            }

            function showConsentOverlay(opts = {}) {
                if (isLockedBrowserApp() || !enabled() || isLocked || window.isSubmitting || isSuspended || fullscreenWaived) return false;
                if (getFullscreenElement()) {
                    fullscreenActivatedOnce = true;
                    consentOverlayOpen = false;
                    return false;
                }
                const overlay = document.getElementById('fullscreenConsentOverlay');
                if (!overlay) return false;

                consentOverlayOpen = true;
                const supported = !!getRequestFullscreenMethod(document.documentElement);
                const enterBtn = document.getElementById('btnFsConsentEnter');
                const waiveBtn = document.getElementById('btnFsConsentWaive');
                const alertBox = document.getElementById('fsConsentAlert');

                if (!supported) {
                    consentFallbackReason = 'unsupported';
                    if (enterBtn) enterBtn.style.display = 'none';
                    if (waiveBtn) waiveBtn.style.display = 'block';
                    if (alertBox) {
                        alertBox.textContent = 'Perangkat/browser Anda (mis. Safari iPhone) tidak mendukung Layar Penuh penuh. Anda dapat melanjutkan tanpa layar penuh dan status perangkat akan dilaporkan ke pengawas.';
                        alertBox.style.display = 'block';
                    }
                } else if (opts.denied) {
                    consentFallbackReason = 'denied';
                    if (enterBtn) {
                        enterBtn.style.display = 'block';
                        enterBtn.textContent = 'Coba Layar Penuh Lagi';
                    }
                    if (waiveBtn) waiveBtn.style.display = 'block';
                    if (alertBox) {
                        alertBox.textContent = 'Permintaan layar penuh ditolak atau gagal. Anda dapat mencoba lagi atau melanjutkan tanpa layar penuh (dilaporkan ke pengawas).';
                        alertBox.style.display = 'block';
                    }
                } else {
                    consentFallbackReason = 'denied';
                    if (enterBtn) {
                        enterBtn.style.display = 'block';
                        enterBtn.textContent = 'Aktifkan Layar Penuh & Lanjutkan';
                    }
                    if (waiveBtn) waiveBtn.style.display = 'none';
                    if (alertBox) alertBox.style.display = 'none';
                }

                overlay.style.display = 'flex';
                return true;
            }

            async function handleEnterFullscreenClick() {
                if (!consentOverlayOpen || consentFlowPending) return;
                const overlay = document.getElementById('fullscreenConsentOverlay');
                const enterBtn = document.getElementById('btnFsConsentEnter');
                consentFlowPending = true;
                if (enterBtn) enterBtn.disabled = true;
                try {
                    const entered = await requestFullscreenCross(document.documentElement);
                    if (entered || getFullscreenElement()) {
                        fullscreenActivatedOnce = true;
                        fullscreenWaived = false;
                        consentOverlayOpen = false;
                        if (overlay) overlay.style.display = 'none';
                        await sendDeviceStatus('active');
                    } else {
                        showConsentOverlay({ denied: true });
                    }
                } finally {
                    if (enterBtn) enterBtn.disabled = false;
                    consentFlowPending = false;
                }
            }

            async function handleWaiveFullscreenClick() {
                if (consentFlowPending) return;
                const overlay = document.getElementById('fullscreenConsentOverlay');
                const waiveBtn = document.getElementById('btnFsConsentWaive');
                consentFlowPending = true;
                if (waiveBtn) waiveBtn.disabled = true;
                try {
                    const statusToReport = consentFallbackReason === 'unsupported' ? 'unsupported' : 'denied';
                    fullscreenWaived = true;
                    fullscreenActivatedOnce = false;
                    consentOverlayOpen = false;
                    if (overlay) overlay.style.display = 'none';
                    await sendDeviceStatus(statusToReport);
                } finally {
                    if (waiveBtn) waiveBtn.disabled = false;
                    consentFlowPending = false;
                }
            }

            function bindConsentButtons() {
                const enterBtn = document.getElementById('btnFsConsentEnter');
                const waiveBtn = document.getElementById('btnFsConsentWaive');
                if (enterBtn && enterBtn.addEventListener && !enterBtn.__boundFsConsent) {
                    enterBtn.__boundFsConsent = true;
                    enterBtn.addEventListener('click', handleEnterFullscreenClick);
                }
                if (waiveBtn && waiveBtn.addEventListener && !waiveBtn.__boundFsConsent) {
                    waiveBtn.__boundFsConsent = true;
                    waiveBtn.addEventListener('click', handleWaiveFullscreenClick);
                }
            }

            function maybePromptConsent() {
                bindConsentButtons();
                if (!examStarted) return false;
                return showConsentOverlay();
            }

            function onSuspendEnded() {
                if (isLockedBrowserApp() || fullscreenWaived || !enabled() || isLocked || window.isSubmitting) return false;
                if (fullscreenActivatedOnce && !getFullscreenElement()) {
                    bindConsentButtons();
                    return showConsentOverlay();
                }
                return false;
            }

            window.__fullscreenConsent = {
                getElement: getFullscreenElement,
                canRequest: () => !!getRequestFullscreenMethod(document.documentElement),
                request: requestFullscreenCross,
                exit: exitFullscreenCross,
                maybePrompt: maybePromptConsent,
                onSuspendEnd: onSuspendEnded,
                enterClick: handleEnterFullscreenClick,
                waiveClick: handleWaiveFullscreenClick,
                isActive: () => isConsentBusy(),
                isWaived: () => fullscreenWaived,
            };

            function stop() {
                isLocked = true;
                isSuspended = false;
                consentOverlayOpen = false;
                consentFlowPending = false;
                clearInterval(suspendInterval);
                document.getElementById('suspendOverlay').style.display = 'none';
                const consentEl = document.getElementById('fullscreenConsentOverlay');
                if (consentEl) consentEl.style.display = 'none';
                document.getElementById('examContent').style.display = 'none';
            }

            function suspend(data) {
                isSuspended = true;
                consentOverlayOpen = false;
                const consentEl = document.getElementById('fullscreenConsentOverlay');
                if (consentEl) consentEl.style.display = 'none';
                document.getElementById('examContent').style.display = 'none';
                document.getElementById('suspendOverlay').style.display = 'flex';
                document.getElementById('strikeCount').innerText = data.current_strikes ?? data.strike ?? 0;
                document.getElementById('maxStrikes').innerText = data.max_strikes ?? getAC().max_strikes;
                let seconds = Math.max(1, Number(data.timer ?? getAC().suspend_timer ?? 30));
                const timer = document.getElementById('suspendTimerDisplay');
                timer.innerText = seconds;
                clearInterval(suspendInterval);
                suspendInterval = setInterval(function() {
                    timer.innerText = --seconds;
                    if (seconds <= 0) {
                        clearInterval(suspendInterval);
                        isSuspended = false;
                        document.getElementById('suspendOverlay').style.display = 'none';
                        document.getElementById('examContent').style.display = 'block';
                        onSuspendEnded();
                    }
                }, 1000);
            }

            async function sendReport(type, detail) {
                const r = await protoPost(REPORT_CHEAT_URL, 'ExamReportCheatRequest', 'ExamReportCheatResponse', {
                    attempt_id: ATTEMPT_ID,
                    type: type,
                    detail: detail || '',
                }, FETCH_TIMEOUT_MS);
                if (!r.ok) {
                    throw new Error((r.data && r.data.message) || 'Laporan pelanggaran belum dapat disimpan. Hubungi pengawas.');
                }
                return r.data;
            }

            async function reportCheat(type, detail) {
                if (!ATTEMPT_ID || !examStarted || !enabled() || busy()) return;
                const now = Date.now();
                if (now - lastReportAt < 2000) return;
                // Reserve the incident BEFORE exitFullscreen dispatches more events.
                lastReportAt = now;
                reportInFlight = true;
                exitFullscreenCross();
                try {
                    const data = await sendReport(type, detail);
                    if (isLocked || window.isSubmitting) return;
                    if (typeof updateCsrf === 'function') updateCsrf(data);
                    if (!data || data.status !== 'success') {
                        throw new Error(data?.message || 'Laporan pelanggaran belum dapat disimpan. Hubungi pengawas.');
                    }
                    if (type === 'fullscreen_exit' && document.getElementById('fullscreenConsentOverlay') && !isLockedBrowserApp() && !fullscreenWaived && (data.action === 'suspend' || data.action === 'none')) {
                        sendDeviceStatus('exited');
                    }
                    if (data.action === 'none') return;
                    if (data.action === 'suspend') {
                        suspend(data);
                        return;
                    }
                    if (data.action === 'lock' || data.action === 'auto_submitted') {
                        stop();
                        window.isSubmitting = true;
                        const submitted = data.action === 'auto_submitted';
                        if (submitted) {
                            await Swal.fire({
                                title: 'Ujian Dikumpulkan Otomatis',
                                text: data.message,
                                icon: 'warning',
                                allowOutsideClick: false, allowEscapeKey: false,
                                confirmButtonText: 'Lihat Hasil Ujian'
                            });
                            window.location.href = data.redirect || DASHBOARD_URL;
                        } else {
                            if (data && data.access_request_token) window.__lastAccessRequestToken = data.access_request_token;
                            await promptUnbanOrRedirect('Ujian Dikunci', data.message, LOGIN_URL, data && data.access_request_token);
                        }
                        return;
                    }
                    throw new Error('Respons laporan tidak dikenali. Hubungi pengawas.');
                } catch (err) {
                    if (isLocked || window.isSubmitting) return;
                    console.warn('Violation report failed:', err);
                    await Swal.fire('Laporan Belum Terkirim', err.message || 'Hubungi pengawas untuk memeriksa koneksi.', 'warning');
                } finally {
                    reportInFlight = false;
                }
            }

            window.__antiCheat = { isBusy: busy, stop, report: reportCheat };
            document.addEventListener('visibilitychange', function() {
                if (document.hidden) reportCheat('tab_switch');
            });
            window.addEventListener('blur', function() { reportCheat('tab_switch'); });

            // BROWSER INTEGRITY: stale event timestamps do not prove suppression.
            // Heuristics share the incident guard and the server's normal counter.
            let integrityReported = false;
            let expectedScreenW = 0, expectedScreenH = 0;
            let lastFrame = 0, frameDeltas = [], slowChecks = 0;

            function onFullscreenChange() {
                const fsEl = getFullscreenElement();
                if (fsEl) {
                    expectedScreenW = screen.width;
                    expectedScreenH = screen.height;
                    fullscreenActivatedOnce = true;
                    if (consentOverlayOpen && !isLockedBrowserApp()) {
                        consentOverlayOpen = false;
                        const ov = document.getElementById('fullscreenConsentOverlay');
                        if (ov) ov.style.display = 'none';
                        sendDeviceStatus('active');
                    }
                    return;
                }
                if (isLockedBrowserApp() || fullscreenWaived || isConsentBusy()) return;
                reportCheat('fullscreen_exit');
            }
            document.addEventListener('fullscreenchange', onFullscreenChange);
            document.addEventListener('webkitfullscreenchange', onFullscreenChange);

            function frame(timestamp) {
                if (busy() || document.hidden || !document.hasFocus() || !enabled()) {
                    lastFrame = 0;
                    frameDeltas = [];
                    slowChecks = 0;
                } else {
                    if (lastFrame > 0) frameDeltas.push(timestamp - lastFrame);
                    if (frameDeltas.length > 30) frameDeltas.shift();
                    lastFrame = timestamp;
                }
                if (!isLocked && !window.isSubmitting) requestAnimationFrame(frame);
            }
            requestAnimationFrame(frame);
            setInterval(function() {
                if (integrityReported || !examStarted || busy() || !enabled() || document.hidden || !document.hasFocus()) return;
                let detail = '';
                if (!fullscreenWaived && getFullscreenElement() && expectedScreenW > 0
                    && (Math.abs(window.innerWidth - expectedScreenW) > 100 || Math.abs(window.innerHeight - expectedScreenH) > 100)) {
                    detail = 'dimension_mismatch';
                }
                if (frameDeltas.length >= 10) {
                    const average = frameDeltas.reduce((sum, delta) => sum + delta, 0) / frameDeltas.length;
                    slowChecks = average > 200 ? slowChecks + 1 : 0;
                    if (slowChecks >= 3) detail = 'raf_timing_anomaly';
                }
                if (detail && Date.now() - lastReportAt >= 2000) {
                    integrityReported = true;
                    reportCheat('modified_browser', detail);
                }
            }, 10000);

            if (examStarted && document.getElementById('fullscreenConsentOverlay')) {
                maybePromptConsent();
            }
        })();

        // ═══════════════════════════════════════════════════════
        //  4. IMAGE LIGHTBOX PREVIEW
        // ═══════════════════════════════════════════════════════
        (function() {
            const lightbox = document.getElementById('imageLightbox');
            const lightboxImg = document.getElementById('imageLightboxImg');

            // Listen for clicks on images inside the question container
            const qContainer = document.querySelector('.question-container');
            if (qContainer) {
                qContainer.addEventListener('click', function(e) {
                    if (e.target.tagName === 'IMG') {
                        lightboxImg.src = e.target.src;
                        lightbox.classList.add('active');
                    }
                });
            }

            // Close lightbox when clicking the close button or outside the image
            lightbox.addEventListener('click', function(e) {
                if (e.target !== lightboxImg) {
                    lightbox.classList.remove('active');
                    lightboxImg.src = '';
                }
            });
        })();
    </script>
    <script>
        window.CBT_EXAM_CONFIG = {
            examId: "<?= $test->id ?>",
            token: "<?= esc($wsToken) ?>"
        };
    </script>
    <script src="<?= base_url('js/kiosk-integration.js') ?>"></script>
</body>
</html>

