<?php
$settingModel = new \App\Models\SettingModel();
$primaryColor = $settingModel->getValue('primary_color', '#0d6efd');
$secondaryColor = $settingModel->getValue('secondary_color', '#f4f6f9');
$textColor = $settingModel->getValue('text_color', '#212529');
$appLogo = $settingModel->getValue('app_logo', '');
$appFavicon = $settingModel->getValue('app_favicon', '');
$faviconUrl = !empty($appFavicon) ? base_url($appFavicon) : (!empty($appLogo) ? base_url($appLogo) : base_url('favicon.ico'));
$appName = $settingModel->getValue('app_name', 'Sistem Ujian');
$antiCheatTitle = $settingModel->getValue('anti_cheat_title', '⚠️ Peringatan Kecurangan!');
$antiCheatMessage = $settingModel->getValue('anti_cheat_message', 'Sistem mendeteksi Anda meninggalkan halaman ujian.');
$antiCheatLogo = $settingModel->getValue('anti_cheat_logo', '');
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Ujian: <?= esc($test->name) ?> - <?= esc($appName) ?></title>
    <link rel="icon" href="<?= $faviconUrl ?>">
    <link rel="shortcut icon" href="<?= $faviconUrl ?>">
    <link href="<?= base_url('vendor/bootstrap/css/bootstrap.min.css') ?>" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="<?= base_url('assets/css/outfit.css?v=1.1') ?>" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/katex@0.16.9/dist/katex.min.css">
    <script defer src="https://cdn.jsdelivr.net/npm/katex@0.16.9/dist/katex.min.js"></script>
    <script defer src="https://cdn.jsdelivr.net/npm/katex@0.16.9/dist/contrib/auto-render.min.js"></script>
    <script>
        window.renderMath = () => {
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
        }
        body {
            background-color: var(--color-background); 
            color: var(--color-text);
            font-family: 'Outfit', sans-serif;
            -webkit-font-smoothing: antialiased;
            text-rendering: optimizeLegibility;
            padding-bottom: 80px; /* Space for bottom nav */
        }

        /* Sidebar Layout */
        .exam-layout {
            display: flex;
            min-height: 100vh;
        }
        .exam-main {
            flex: 1;
            min-width: 0;
        }
        
        /* Beautiful Desktop Drawer */
        .desktop-drawer-wrapper {
            position: fixed;
            right: 0;
            top: 0;
            height: 100vh;
            width: 40px; /* Trigger area */
            z-index: 1040;
        }
        .desktop-drawer-trigger {
            position: absolute;
            right: 0;
            top: 50%;
            transform: translateY(-50%);
            background: var(--color-surface);
            border: 1px solid rgba(0,0,0,0.08);
            border-right: none;
            border-radius: 16px 0 0 16px;
            padding: 20px 8px;
            box-shadow: -4px 0 15px rgba(0,0,0,0.05);
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            transition: all 0.3s ease;
            cursor: pointer;
        }
        .desktop-drawer-wrapper:hover .desktop-drawer-trigger {
            transform: translateY(-50%) translateX(100%);
            opacity: 0;
        }
        .desktop-drawer {
            position: absolute;
            right: -360px; /* Hidden */
            top: 0;
            width: 360px;
            height: 100vh;
            background: var(--color-surface);
            box-shadow: -10px 0 30px rgba(0,0,0,0.1);
            transition: right 0.4s cubic-bezier(0.16, 1, 0.3, 1);
            display: flex;
            flex-direction: column;
            padding: 30px 24px;
            overflow-y: auto;
            border-left: 1px solid rgba(0,0,0,0.05);
        }
        .desktop-drawer-wrapper:hover .desktop-drawer {
            right: 0; /* Slide in on hover */
        }
        .desktop-drawer-wrapper:hover {
            width: 360px; /* Expand hover area so drawer stays open */
        }
        
        .noselect { -webkit-user-select: none; -moz-user-select: none; -ms-user-select: none; user-select: none; }

        /* Anti Cheat Overlay */
        .suspend-overlay {
            position: fixed; inset: 0; z-index: 99998;
            background: #000000;
            display: flex; flex-direction: column; align-items: center; justify-content: center;
            color: white; text-align: center;
        }

        /* Top Navigation */
        .exam-topbar {
            position: sticky;
            top: 0;
            z-index: 1020;
            background: var(--color-surface);
            border-bottom: 1px solid rgba(0,0,0,0.08);
            padding: 12px 16px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .exam-title-area {
            display: flex;
            flex-direction: column;
            overflow: hidden;
            max-width: 60%;
        }
        .exam-title-text {
            font-weight: 700;
            font-size: 16px;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            color: var(--color-text);
        }
        .exam-student-text {
            font-size: 12px;
            color: var(--color-text-muted);
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        .exam-timer-chip {
            background: rgba(var(--color-primary-rgb), 0.1);
            color: var(--color-primary);
            padding: 6px 12px;
            border-radius: 9999px;
            font-weight: 700;
            font-size: 14px;
            display: flex;
            align-items: center;
            gap: 6px;
        }
        .exam-timer-chip.danger {
            background: rgba(220,53,69,0.1);
            color: var(--color-danger);
        }
        
        /* Progress Bar */
        .progress-wrapper {
            width: 100%;
            height: 4px;
            background: rgba(0,0,0,0.05);
            position: sticky;
            top: 61px; /* approximate height of topbar */
            z-index: 1019;
        }
        .progress-fill {
            height: 100%;
            background: var(--color-primary);
            transition: width 0.3s ease;
        }

        /* Question Area */
        .question-container {
            padding: 24px 32px;
            max-width: 900px;
            margin: 0 auto;
        }
        .question-label {
            font-size: 13px;
            color: var(--color-text-muted);
            font-weight: 600;
            margin-bottom: 12px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        .question-text {
            font-size: 16px;
            line-height: 1.6;
            margin-bottom: 16px;
            color: var(--color-text);
        }
        .question-text img {
            max-width: 100%;
            height: auto;
        }
        
        /* Answer Options */
        .answer-option {
            display: flex;
            align-items: flex-start;
            gap: 12px;
            padding: 12px 14px;
            margin-bottom: 8px;
            border: 2px solid rgba(0,0,0,0.08);
            border-radius: 10px;
            background: var(--color-surface);
            cursor: pointer;
            transition: all 150ms ease;
            min-height: 48px;
        }
        .answer-option:hover {
            border-color: rgba(var(--color-primary-rgb), 0.3);
        }
        .answer-option.selected {
            border-color: var(--color-primary);
            background: rgba(var(--color-primary-rgb), 0.05);
        }
        .answer-option .form-check-input {
            margin-top: 3px;
            transform: scale(1.2);
            cursor: pointer;
        }
        .answer-content {
            font-size: 15px;
            line-height: 1.5;
            color: var(--color-text);
            flex-grow: 1;
        }
        .answer-content img {
            max-width: 100%;
            height: auto;
        }

        /* Bottom Navigation */
        .bottom-nav {
            position: fixed;
            bottom: 0;
            left: 0;
            right: 0;
            background: var(--color-surface);
            border-top: 1px solid rgba(0,0,0,0.08);
            padding: 12px 16px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            z-index: 1020;
            box-shadow: 0 -4px 12px rgba(0,0,0,0.05);
        }
        .btn-nav {
            height: 48px;
            border-radius: 9999px;
            font-weight: 600;
            padding: 0 24px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            transition: all 150ms ease;
            border: none;
            cursor: pointer;
        }
        .btn-nav.ghost {
            background: transparent;
            color: var(--color-text-muted);
        }
        .btn-nav.ghost:active { background: rgba(0,0,0,0.05); }
        .btn-nav.filled {
            background: var(--color-primary);
            color: #fff;
        }
        .btn-nav.filled:active { transform: scale(0.96); }
        
        .btn-flag {
            width: 48px;
            height: 48px;
            border-radius: 50%;
            border: 2px solid rgba(0,0,0,0.08);
            background: var(--color-surface);
            color: var(--color-text-muted);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 20px;
            transition: all 150ms ease;
            cursor: pointer;
        }
        .btn-flag.active {
            border-color: var(--color-warning);
            color: var(--color-warning);
            background: rgba(255,193,7,0.1);
        }

        /* End Exam Button */
        .end-exam-container {
            margin-top: 48px;
            padding-top: 32px;
            border-top: 1px dashed rgba(0,0,0,0.1);
            text-align: center;
        }
        .btn-end-exam {
            background: transparent;
            border: 2px solid var(--color-text-muted);
            color: var(--color-text-muted);
            height: 48px;
            border-radius: 9999px;
            padding: 0 32px;
            font-weight: 600;
            transition: all 150ms ease;
        }
        .btn-end-exam:hover {
            border-color: var(--color-danger);
            color: var(--color-danger);
        }

        /* Sidebar Offcanvas (Mobile) */
        .offcanvas-end {
            width: 300px;
        }
        .q-grid-container {
            display: grid;
            grid-template-columns: repeat(5, 1fr);
            gap: 8px;
        }
        .q-grid-btn {
            width: 100%;
            height: 48px;
            padding: 0;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 700;
            border-radius: 12px;
            border: 2px solid transparent;
            font-size: 14px;
            transition: all 150ms ease;
            cursor: pointer;
        }
        .q-grid-btn.answered {
            background-color: var(--color-primary);
            color: white;
        }
        .q-grid-btn.flagged {
            background-color: var(--color-warning);
            color: #000;
        }
        .q-grid-btn.unanswered {
            background-color: rgba(0,0,0,0.04);
            border-color: rgba(0,0,0,0.12);
            color: var(--color-text-muted);
        }
        .q-grid-btn.current {
            border-color: var(--color-text) !important;
        }
        /* Sidebar legend */
        .sidebar-legend {
            display: flex;
            flex-direction: column;
            gap: 8px;
            font-size: 12px;
            margin-top: 16px;
            padding: 12px;
            background: rgba(0,0,0,0.03);
            border-radius: 12px;
        }
        .sidebar-legend-item {
            display: flex;
            align-items: center;
            gap: 8px;
            color: var(--color-text-muted);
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
            bottom: 80px;
            left: 16px;
            background: var(--color-surface);
            color: var(--color-text);
            padding: 6px 12px;
            border-radius: 9999px;
            font-size: 12px;
            font-weight: 600;
            box-shadow: 0 4px 12px rgba(0,0,0,0.1);
            display: flex;
            align-items: center;
            gap: 6px;
            z-index: 1010;
        }
        
        /* Hide sidebar toggle on desktop */
        @media (min-width: 992px) {
            .btn-sidebar-toggle {
                display: none !important;
            }
        }

        /* Image Lightbox Overlay */
        .image-lightbox {
            position: fixed; inset: 0; z-index: 1050;
            background: rgba(0,0,0,0.9);
            display: none; flex-direction: column; align-items: center; justify-content: center;
            backdrop-filter: blur(5px);
        }
        .image-lightbox.active { display: flex; }
        .image-lightbox img {
            max-width: 90vw; max-height: 90vh;
            border-radius: 8px; box-shadow: 0 10px 30px rgba(0,0,0,0.5);
            object-fit: contain;
        }
        .image-lightbox-close {
            position: absolute; top: 20px; right: 20px;
            color: white; font-size: 40px; line-height: 1; cursor: pointer;
            text-shadow: 0 2px 4px rgba(0,0,0,0.5);
        }
        .question-container img { cursor: zoom-in; }
    </style>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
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
        
        <h2 class="fw-bold text-danger mb-3"><?= esc($antiCheatTitle) ?></h2>
        <p class="fs-5 px-4 mb-4" style="max-width: 600px;"><?= esc($antiCheatMessage) ?></p>
        
        <div class="mb-4">
            <span class="fs-1 fw-bold text-white" id="suspendTimerDisplay" style="font-size: 5rem !important;">30</span>
        </div>
        
        <p class="mb-2 text-warning">Pelanggaran: <span id="strikeCount" class="fw-bold fs-5">1</span> / <span id="maxStrikes" class="fw-bold fs-5">2</span></p>
    </div>
    <!-- /suspendOverlay -->

    <!-- ▼ FULLSCREEN CONSENT OVERLAY (Web / iPhone) ▼ -->
    <div id="fullscreenConsentOverlay" style="display:none; position:fixed; inset:0; z-index:99990; background:rgba(15, 23, 42, 0.88); backdrop-filter:blur(6px); align-items:center; justify-content:center; padding:1rem;">
        <div class="bg-white rounded-4 shadow-lg p-4 p-md-5 text-center" style="max-width:480px; width:100%;">
            <div class="mb-3">
                <span class="d-inline-flex align-items-center justify-content-center rounded-circle bg-primary bg-opacity-10 text-primary" style="width:64px; height:64px;">
                    <i class="bi bi-arrows-fullscreen fs-2"></i>
                </span>
            </div>
            <h4 class="fw-bold text-dark mb-2" id="fsConsentTitle">Aktifkan Mode Layar Penuh</h4>
            <p class="text-muted small mb-3" id="fsConsentMessage">Untuk menjaga ketertiban ujian, aktifkan mode layar penuh sebelum memulai atau melanjutkan soal.</p>
            <div class="alert alert-warning text-start small mb-3" id="fsConsentAlert" style="display:none;"></div>
            <div class="d-grid gap-2">
                <button type="button" class="btn btn-primary btn-lg rounded-pill fw-bold" id="btnFsConsentEnter">
                    <i class="bi bi-fullscreen me-2"></i>Aktifkan Layar Penuh &amp; Lanjutkan
                </button>
                <button type="button" class="btn btn-outline-danger rounded-pill fw-semibold" id="btnFsConsentWaive" style="display:none;">
                    Lanjutkan Tanpa Layar Penuh (Dilaporkan ke Pengawas)
                </button>
            </div>
        </div>
    </div>
    <!-- /fullscreenConsentOverlay -->

    <!-- ▼ EXAM CONTENT ▼ -->
    <div id="examContent" style="display:block;" x-data="examApp()">
        <!-- Offline Overlay -->
        <div x-show="isOffline" style="display: none; position: fixed; inset: 0; z-index: 99999; background: rgba(15, 23, 42, 0.95); backdrop-filter: blur(8px); align-items: center; justify-content: center; flex-direction: column;" :class="{'d-flex': isOffline}">
            <div class="bg-white rounded-4 shadow-lg p-5 text-center" style="max-width: 450px; width: 90%;">
                <div class="mb-4 d-flex justify-content-center">
                    <div class="rounded-circle d-flex align-items-center justify-content-center" style="width: 80px; height: 80px; background: rgba(220, 53, 69, 0.1);">
                        <i class="bi bi-wifi-off text-danger" style="font-size: 2.5rem;"></i>
                    </div>
                </div>
                <h3 class="fw-bold text-dark mb-3">Koneksi Terputus!</h3>
                <p class="text-secondary mb-4">Sistem mendeteksi Anda sedang offline. Ujian dihentikan sementara hingga koneksi internet Anda kembali. Harap segera sambungkan ulang perangkat Anda ke jaringan.</p>
                <div class="alert alert-success border-success-subtle py-3 text-start d-flex align-items-center">
                    <i class="bi bi-shield-check text-success fs-3 me-3"></i>
                    <div>
                        <strong class="text-success d-block">Jangan Khawatir!</strong>
                        <span class="text-success small">Jawaban Anda sebelumnya sudah tersimpan dengan aman di dalam perangkat.</span>
                    </div>
                </div>
            </div>
        </div>

        <!-- Penyimpanan server tak terjangkau: ujian dibekukan di tempat.
             Sengaja tidak memindahkan halaman — sesi ada di Redis, jadi kalau
             Redis yang tumbang siswa tidak akan bisa login kembali. Dengan
             bertahan di sini, jawaban di memori utuh dan menyusul sendiri
             begitu server pulih. -->
        <div x-show="storageDown" style="display: none; position: fixed; inset: 0; z-index: 100000; background: rgba(15, 23, 42, 0.97); backdrop-filter: blur(8px); align-items: center; justify-content: center; flex-direction: column;" :class="{'d-flex': storageDown}">
            <div class="bg-white rounded-4 shadow-lg p-5 text-center" style="max-width: 480px; width: 90%;">
                <div class="mb-4 d-flex justify-content-center">
                    <div class="rounded-circle d-flex align-items-center justify-content-center" style="width: 80px; height: 80px; background: rgba(255, 193, 7, 0.15);">
                        <i class="bi bi-database-exclamation text-warning" style="font-size: 2.5rem;"></i>
                    </div>
                </div>
                <h3 class="fw-bold text-dark mb-3">Ujian Dihentikan Sementara</h3>
                <p class="text-secondary mb-2" x-text="storageDownMsg"></p>
                <p class="text-secondary mb-4"><strong>Jangan tutup atau muat ulang halaman ini.</strong> Segera panggil pengawas.</p>
                <div class="alert alert-success border-success-subtle py-3 text-start d-flex align-items-center mb-3">
                    <i class="bi bi-shield-check text-success fs-3 me-3"></i>
                    <div>
                        <strong class="text-success d-block">Jawaban Anda tidak hilang</strong>
                        <span class="text-success small">Jawaban tetap ada di perangkat ini. Pengiriman otomatis sudah berhenti; coba simpan lagi setelah server pulih.</span>
                    </div>
                </div>
                <div class="d-flex align-items-center justify-content-center text-secondary small">
                    <span x-show="storageRetrying">Mencoba menyimpan kembali…</span>
                    <button type="button" class="btn btn-primary" :disabled="storageRetrying" @click="retryStorage()">Coba Simpan Lagi</button>
                </div>
            </div>
        </div>
    <div class="exam-layout">
    <div class="exam-main">
        
        <!-- Top Navigation -->
        <div class="exam-topbar">
            <div class="exam-title-area">
                <div class="exam-title-text"><?= esc($test->name) ?></div>
                <div class="exam-student-text"><?= esc(session('firstname') . ' ' . session('lastname')) ?></div>
            </div>
            <div class="d-flex align-items-center gap-3">
                <?php if ($test->duration_minutes > 0): ?>
                    <div class="exam-timer-chip" :class="{'danger': timeLeft <= ((window.APP_CONFIG||{}).warning_threshold_ms || 300000)}">
                        <i class="bi bi-clock-history"></i> <span x-text="formatTime(timeLeft)">--:--:--</span>
                    </div>
                <?php endif; ?>
                <button type="button" class="btn text-dark border-0 p-1 btn-sidebar-toggle" data-bs-toggle="offcanvas" data-bs-target="#questionGridSheet">
                    <i class="bi bi-grid-fill fs-3"></i>
                </button>
            </div>
        </div>

        <!-- Progress Bar -->
        <div class="progress-wrapper">
            <div class="progress-fill" :style="'width: ' + ((questions && questions.length > 0) ? ((countAnswered() / questions.length) * 100) : 0) + '%'"></div>
        </div>

        <!-- Autosave Indicator -->
        <div class="autosave-chip" x-show="showSavedToast" x-transition.opacity.duration.300ms style="display: none;">
            <i class="bi bi-check-circle-fill" style="color: #198754;"></i> Tersimpan
        </div>
        <div class="autosave-chip" x-show="showErrorToast" x-transition.opacity.duration.300ms style="display: none; background-color: rgba(220, 53, 69, 0.9);">
            <i class="bi bi-x-circle-fill" style="color: #fff;"></i> <span style="color: #fff;">Koneksi Gagal (Offline)</span>
        </div>
        <div class="autosave-chip" x-show="isSaving" x-transition.opacity.duration.150ms style="display: none;">
            <span class="spinner-border spinner-border-sm text-primary" role="status" style="width: 1rem; height: 1rem;"></span> Menyimpan...
        </div>

        <!-- Main Content -->
        <div class="question-container">
            <div class="question-label">Soal No. <span x-text="currentIndex + 1"></span> dari <?= count($questions) ?></div>
            
            <div class="question-text" x-html="currentQuestion.question_text"></div>
            
            <template x-if="currentQuestion.question_type == 1">
                <div>
                    <template x-for="(answer, i) in currentAnswers" :key="answer.answer_id">
                        <label class="answer-option" :class="{'selected': answer.is_selected == 1}" @click="selectRadio(answer.answer_id)">
                            <input type="radio" :name="'q_' + currentQuestion.log_id" class="form-check-input flex-shrink-0" :checked="answer.is_selected == 1">
                            <div class="answer-content" x-html="answer.answer_text"></div>
                        </label>
                    </template>
                </div>
            </template>
            
            <template x-if="currentQuestion.question_type == 2">
                <div>
                    <template x-for="(answer, i) in currentAnswers" :key="answer.answer_id">
                        <label class="answer-option" :class="{'selected': answer.is_selected == 1}">
                            <input type="checkbox" class="form-check-input flex-shrink-0" :checked="answer.is_selected == 1" @change="toggleCheckbox(answer.answer_id, $event.target.checked)">
                            <div class="answer-content" x-html="answer.answer_text"></div>
                        </label>
                    </template>
                </div>
            </template>
            
            <template x-if="currentQuestion.question_type == 3">
                <div>
                    <textarea class="form-control" rows="8" style="border-radius:12px;" x-model="currentQuestion.answer_text" @input="_typingQid = currentQuestion.log_id" @input.debounce.500ms="saveAnswer(_typingQid)" placeholder="Tulis jawaban Anda di sini..."></textarea>
                </div>
            </template>
            
            <template x-if="currentQuestion.question_type == 4">
                <div>
                    <div class="alert alert-info border-0 rounded-3 mb-4" style="font-size:14px;">
                        <i class="bi bi-info-circle me-1"></i> Jodohkan Kiri (Premis) dengan Kanan (Jawaban) yang tepat.
                    </div>
                    <template x-for="(pair, i) in currentQuestion.matchingPairs" :key="i">
                        <div class="row align-items-center mb-3 p-3 rounded-3" style="background: rgba(0,0,0,0.03); border: 1px solid rgba(0,0,0,0.05);">
                            <div class="col-12 col-md-6 fw-bold mb-2 mb-md-0" x-html="pair.left"></div>
                            <div class="col-12 col-md-6">
                                <select class="form-select border-primary" style="border-radius:8px;" :value="pair.selected" @change="updateMatching(i, $event.target.value)">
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
                    <div class="alert alert-info border-0 rounded-3 mb-4" style="font-size:14px;">
                        <i class="bi bi-info-circle me-1"></i> Pilih Benar atau Salah untuk setiap pernyataan di bawah ini.
                    </div>
                    <div class="table-responsive">
                        <table class="table align-middle">
                            <thead class="text-center" style="font-size:14px; opacity:0.8;">
                                <tr>
                                    <th class="text-start border-bottom">Pernyataan</th>
                                    <th class="border-bottom" style="width: 80px;">Benar</th>
                                    <th class="border-bottom" style="width: 80px;">Salah</th>
                                </tr>
                            </thead>
                            <tbody>
                                <template x-for="(pair, i) in currentQuestion.matchingPairs" :key="i">
                                    <tr>
                                        <td x-html="pair.left" class="fs-6 py-3 border-bottom"></td>
                                        <td class="text-center py-3 border-bottom">
                                            <input type="radio" :name="'tf_' + currentQuestion.log_id + '_' + i" value="Benar" :checked="pair.selected === 'Benar'" class="form-check-input" style="transform: scale(1.5);" @change="updateMatching(i, 'Benar')">
                                        </td>
                                        <td class="text-center py-3 border-bottom">
                                            <input type="radio" :name="'tf_' + currentQuestion.log_id + '_' + i" value="Salah" :checked="pair.selected === 'Salah'" class="form-check-input" style="transform: scale(1.5);" @change="updateMatching(i, 'Salah')">
                                        </td>
                                    </tr>
                                </template>
                            </tbody>
                        </table>
                    </div>
                </div>
            </template>
            
            <div class="end-exam-container" x-show="currentIndex === questions.length - 1">
                <button type="button" class="btn-end-exam" @click="confirmFinish()">
                    Akhiri Ujian
                </button>
            </div>
        </div>

        <!-- Bottom Navigation -->
        <div class="bottom-nav">
            <button class="btn-nav ghost" @click="prevQuestion()" :style="currentIndex === 0 ? 'visibility: hidden;' : ''">
                <i class="bi bi-chevron-left"></i> <span class="d-none d-sm-inline">Sebelumnya</span>
            </button>
            <button class="btn-flag" :class="{'active': currentQuestion.is_flagged}" @click="toggleFlag()">
                <i class="bi bi-flag-fill"></i>
            </button>
            <button class="btn-nav filled" @click="nextQuestion()">
                <span class="d-none d-sm-inline" x-text="currentIndex === questions.length - 1 ? 'Selesai' : 'Selanjutnya'"></span>
                <i class="bi bi-chevron-right" x-show="currentIndex !== questions.length - 1"></i>
                <i class="bi bi-check-lg" x-show="currentIndex === questions.length - 1"></i>
            </button>
        </div>

        <!-- Mobile Offcanvas Sidebar (only visible on small screens) -->
        <div class="offcanvas offcanvas-end" tabindex="-1" id="questionGridSheet" aria-labelledby="questionGridSheetLabel">
            <div class="offcanvas-header border-bottom">
                <h5 class="offcanvas-title fw-bold" id="questionGridSheetLabel">Navigasi Soal</h5>
                <button type="button" class="btn-close" data-bs-dismiss="offcanvas"></button>
            </div>
            <div class="offcanvas-body">
                <div class="q-grid-container">
                    <template x-for="(q, idx) in questions" :key="q.log_id">
                        <button class="q-grid-btn" :class="getGridButtonClass(idx)" @click="goToQuestion(idx); closeMobileSidebar()" x-text="idx + 1"></button>
                    </template>
                </div>
                <div class="sidebar-legend">
                    <div class="sidebar-legend-item"><span class="legend-dot" style="background:var(--color-primary);"></span> Dijawab: <strong x-text="countAnswered()"></strong></div>
                    <div class="sidebar-legend-item"><span class="legend-dot" style="background:var(--color-warning);"></span> Ditandai: <strong x-text="countFlagged()"></strong></div>
                    <div class="sidebar-legend-item"><span class="legend-dot" style="background:rgba(0,0,0,0.08); border: 1px solid rgba(0,0,0,0.15);"></span> Belum: <strong x-text="questions.length - countAnswered()"></strong></div>
                </div>
            </div>
        </div>

        <!-- Desktop Sidebar (always visible on lg+, opens on hover) -->
        </div><!-- /exam-main -->
        <div class="desktop-drawer-wrapper d-none d-lg-block">
            <div class="desktop-drawer-trigger">
                <i class="bi bi-grid-3x3-gap-fill text-primary mb-2 fs-5"></i>
                <div style="writing-mode: vertical-rl; text-orientation: mixed; font-size: 13px; font-weight: 700; letter-spacing: 2px; color: var(--color-text-muted);">
                    SOAL
                </div>
            </div>
            
            <div class="desktop-drawer">
                <div class="drawer-header border-bottom pb-3 mb-4">
                    <h5 class="fw-bold mb-0 text-primary"><i class="bi bi-grid-3x3-gap-fill me-2"></i>Navigasi Soal</h5>
                </div>
                
                <div class="q-grid-container mb-4">
                    <template x-for="(q, idx) in questions" :key="q.log_id">
                        <button class="q-grid-btn shadow-sm" :class="getGridButtonClass(idx)" @click="goToQuestion(idx)" x-text="idx + 1"></button>
                    </template>
                </div>
                
                <div class="sidebar-legend mb-4">
                    <div class="sidebar-legend-item"><span class="legend-dot shadow-sm" style="background:var(--color-primary);"></span> Dijawab: <strong x-text="countAnswered()"></strong></div>
                    <div class="sidebar-legend-item"><span class="legend-dot shadow-sm" style="background:var(--color-warning);"></span> Ditandai: <strong x-text="countFlagged()"></strong></div>
                    <div class="sidebar-legend-item"><span class="legend-dot shadow-sm" style="background:rgba(0,0,0,0.04); border: 1px solid rgba(0,0,0,0.1);"></span> Belum: <strong x-text="questions.length - countAnswered()"></strong></div>
                </div>
                
                <div class="mt-auto pt-3 border-top">
                    <button type="button" class="btn btn-danger w-100 rounded-3 fw-bold py-2 shadow-sm" style="height: 48px;" @click="confirmFinish()">
                        <i class="bi bi-stop-circle-fill me-2"></i>Akhiri Ujian
                    </button>
                </div>
            </div>
        </div>
        </div><!-- /exam-layout -->

        <!-- Finish Confirmation Modal -->
        <div class="modal fade" id="finishModal" tabindex="-1" data-bs-backdrop="static">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content rounded-3 border-0 shadow">
                    <div class="modal-header border-bottom-0 pb-0">
                        <h5 class="modal-title fw-bold"><i class="bi bi-exclamation-triangle-fill text-warning me-2"></i>Konfirmasi Selesai</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body py-4 text-center">
                        <div x-show="countAnswered() < questions.length" class="alert alert-warning border-0">
                            <i class="bi bi-exclamation-triangle-fill fs-4 d-block mb-2"></i>
                            Masih ada <strong><span x-text="questions.length - countAnswered()"></span> soal</strong> yang belum dijawab!
                        </div>
                        <p class="mb-0 fs-5">Apakah Anda yakin ingin mengakhiri ujian ini?</p>
                        <p class="text-muted small mt-2">Anda tidak dapat mengubah jawaban lagi setelah ini.</p>
                    </div>
                    <div class="modal-footer border-top-0 pt-0 justify-content-center">
                        <button type="button" class="btn btn-light px-4" data-bs-dismiss="modal">Batal, Lanjut Kerjakan</button>
                        <button type="button" class="btn btn-success px-5 fw-bold" @click="submitFinish()">Ya, Selesai</button>
                    </div>
                </div>
            </div>
        </div>

        <!-- Warning Minimum Score Modal -->
        <div class="modal fade" id="warningFinishModal" tabindex="-1" data-bs-backdrop="static">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content rounded-3 border-0 shadow">
                    <div class="modal-header bg-danger text-white border-bottom-0 pb-3">
                        <h5 class="modal-title fw-bold"><i class="bi bi-x-octagon-fill me-2"></i>Peringatan Nilai Minimum</h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body py-4 text-center">
                        <i class="bi bi-exclamation-triangle text-danger" style="font-size: 4rem;"></i>
                        <h4 class="fw-bold mt-3">Belum Memenuhi Syarat!</h4>
                        <p class="mb-0 fs-5">Nilai ujian Anda saat ini belum memenuhi kriteria batas kelulusan.</p>
                        <p class="text-danger fw-bold mt-2">Anda diwajibkan untuk melanjutkan pengerjaan ujian!</p>
                    </div>
                    <div class="modal-footer border-top-0 pt-0 flex-column">
                        <button type="button" class="btn btn-primary w-100 py-2 fw-bold mb-2" data-bs-dismiss="modal">
                            <i class="bi bi-pencil-square me-2"></i>Kembali Mengerjakan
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
                <div class="modal-content rounded-3 border-0 shadow">
                    <div class="modal-header bg-warning border-bottom-0 pb-3">
                        <h5 class="modal-title fw-bold text-dark"><i class="bi bi-exclamation-circle-fill me-2"></i>Soal Belum Lengkap</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body py-4 text-center">
                        <i class="bi bi-clipboard-x text-warning" style="font-size: 4rem;"></i>
                        <h4 class="fw-bold mt-3">Jawab Semua Soal!</h4>
                        <p class="mb-0 fs-5">Anda masih memiliki <strong><span x-text="questions.length - countAnswered()"></span> soal</strong> yang belum dijawab.</p>
                        <p class="text-muted mt-2">Ujian ini mewajibkan semua soal dijawab sebelum dapat diselesaikan.</p>
                    </div>
                    <div class="modal-footer border-top-0 pt-0">
                        <button type="button" class="btn btn-primary w-100 py-2 fw-bold" data-bs-dismiss="modal">
                            <i class="bi bi-pencil-square me-2"></i>Kembali Mengerjakan
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div><!-- /examContent -->

    <script src="<?= base_url('assets/activity-polling.js?v=' . filemtime(FCPATH . 'assets/activity-polling.js')) ?>" data-client="<?= (int) session('user_id') ?>" data-csrf-name="<?= esc(csrf_token()) ?>"></script>
    <script src="<?= base_url('vendor/jquery/jquery-3.6.0.min.js') ?>"></script>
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
                    const sebBody = new URLSearchParams();
                    sebBody.set('url', window.location.href.split('#')[0]);
                    sebBody.set('config_key_hash', hash);
                    if (CSRF_TOKEN_NAME && currentCsrfToken) sebBody.set(CSRF_TOKEN_NAME, currentCsrfToken);
                    const headers = {
                        'Content-Type': 'application/x-www-form-urlencoded',
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-SafeExamBrowser-ConfigKeyHash': hash,
                    };
                    if (currentCsrfToken) headers['X-CSRF-TOKEN'] = currentCsrfToken;
                    fetch(SEB_VERIFY_URL, {
                        method: 'POST',
                        credentials: 'same-origin',
                        headers: headers,
                        body: sebBody.toString(),
                    }).then(async (r) => {
                        let json = null;
                        try { json = await r.json(); } catch (e) {}
                        applyCsrfToken(null, json);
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

        async function logoutAndRedirect(loginUrl) {
            try {
                await fetchWithRetry('<?= base_url('/logout') ?>', {
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': '<?= csrf_hash() ?>' },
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
            return Swal.fire({
                title: title,
                html: `<div style="margin-bottom:14px;">${safeMsg}</div>` +
                      `<button type="button" id="swalBtnReqUnban" style="width:100%;padding:10px 14px;border:none;border-radius:8px;background:#b91c1c;color:#fff;font-weight:700;font-size:13.5px;cursor:pointer;">🔓 Ajukan Request Unban ke Pengawas/Admin</button>` +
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
                        $.ajax({
                            url: '<?= base_url('/auth/access-request') ?>',
                            type: 'POST',
                            data: { request_type: 'unban', attempt_id: ATTEMPT_ID || 0, access_request_token: token },
                            dataType: 'json'
                        }).done((res) => {
                            st.style.display = 'block';
                            if (res && res.status === 'already_resolved') {
                                st.style.background = '#dcfce7';
                                st.style.color = '#15803d';
                                st.textContent = '✅ ' + res.message;
                                setTimeout(() => window.location.reload(), 1000);
                                return;
                            }
                            if (res && res.status === 'not_required') {
                                st.style.background = '#fef3c7';
                                st.style.color = '#92400e';
                                st.textContent = 'ℹ️ ' + res.message;
                                btn.disabled = false;
                                btn.textContent = '🔓 Ajukan Request Unban ke Pengawas/Admin';
                                return;
                            }
                            if (res && res.status === 'success') {
                                st.style.background = '#eff6ff';
                                st.style.color = '#1e40af';
                                st.textContent = '⏳ ' + res.message;
                                btn.textContent = 'Menunggu Persetujuan Pengawas...';
                                if (res.request && res.request.id && res.request.poll_token) {
                                    pollTimer = setInterval(() => {
                                        $.getJSON('<?= base_url('/auth/access-request-status') ?>', {
                                            request_id: res.request.id,
                                            poll_token: res.request.poll_token
                                        }).done((d) => {
                                            if (!d || d.status !== 'success') return;
                                            if (d.request_status === 'approved' || d.request_status === 'superseded') {
                                                clearInterval(pollTimer);
                                                st.style.background = '#dcfce7';
                                                st.style.color = '#15803d';
                                                st.textContent = '✅ ' + (d.message || 'Disetujui! Memuat ulang ujian...');
                                                setTimeout(() => window.location.reload(), 1200);
                                            } else if (d.request_status === 'rejected') {
                                                clearInterval(pollTimer);
                                                st.style.background = '#fee2e2';
                                                st.style.color = '#b91c1c';
                                                st.textContent = '❌ ' + (d.message || 'Permintaan ditolak oleh Pengawas.');
                                            }
                                        }).fail((xhr2) => {
                                            if (xhr2 && (xhr2.status === 403 || xhr2.status === 404)) {
                                                clearInterval(pollTimer);
                                            }
                                        });
                                    }, 4000);
                                }
                            } else {
                                st.style.background = '#fee2e2';
                                st.style.color = '#b91c1c';
                                st.textContent = (res && res.message) || 'Gagal mengirim permintaan.';
                                btn.disabled = false;
                                btn.textContent = '🔓 Ajukan Request Unban ke Pengawas/Admin';
                            }
                        }).fail((xhr) => {
                            let parsed = xhr && xhr.responseJSON ? xhr.responseJSON : null;
                            if (!parsed && xhr && typeof xhr.responseText === 'string') {
                                try { parsed = JSON.parse(xhr.responseText); } catch (e) { parsed = null; }
                            }
                            st.style.display = 'block';
                            st.style.background = '#fee2e2';
                            st.style.color = '#b91c1c';
                            st.textContent = (parsed && parsed.message) || 'Gagal terhubung ke server.';
                            btn.disabled = false;
                            btn.textContent = '🔓 Ajukan Request Unban ke Pengawas/Admin';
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
                storagePending: {},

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
                    window.addEventListener('offline', () => this.isOffline = true);
                    window.addEventListener('online', () => this.isOffline = false);
                    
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
                            // Kirim satu last-gasp sync request menggunakan sendBeacon agar tidak terpotong
                            const fd = new FormData();
                            fd.append('attempt_id', ATTEMPT_ID);
                            navigator.sendBeacon('<?= base_url('/student/exam/auto-sync') ?>', fd);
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
                            const now = new Date().getTime();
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
                    try { socket = new WebSocket(wsUrl); }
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
                        if (this.ws !== socket || this.realtimeStopped) return;
                        const payload = JSON.parse(e.data);
                        const eventName = payload.event;
                        const data = payload.data || {};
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
                            Swal.fire('Sesi Dihentikan', data.message, 'error').then(() => logoutAndRedirect(LOGIN_URL));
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
                                if (Number.isFinite(Number(data.end_time_ms)) && Number(data.end_time_ms) > 0) {
                                    this.endTimeMs = Number(data.end_time_ms);
                                } else {
                                    this.endTimeMs = (startTime || beginTimeMs || Date.now()) + (durationMin * 60 * 1000);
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
                                window.isSubmitting = true;
                                window.location.href = '<?= base_url() ?>' + data.static_page_path;
                            }
                        }
                        else if (eventName === 'heartbeat') {
                            if (this.ws && this.ws.readyState === WebSocket.OPEN) {
                                this.ws.send(JSON.stringify({event: 'pong'}));
                            }
                        }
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
                    let delay = window.CbtPolling?.delay('exam-status', ATTEMPT_ID, 10000) ?? 10000 + (retryDelay('ws-status-interval', 3) - 4000);
                    try {
                        const response = await (window.CbtPolling?.request || fetchWithTimeout)('<?= base_url('/api/exam/status') ?>/' + ATTEMPT_ID, {
                            method: 'GET', credentials: 'include', headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, cache: 'no-store',
                        });
                        if (!response.ok) throw Object.assign(new Error('HTTP ' + response.status), { status: response.status, headers: response.headers });
                        const status = await response.json();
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
                    if (Number.isFinite(status.end_time_ms) && Number.isFinite(status.server_time_ms) && status.end_time_ms > 0) {
                        this.endTimeMs = Date.now() + status.end_time_ms - status.server_time_ms;
                    }
                    if (Number.isFinite(status.cred_grace_until_ms) && status.cred_grace_until_ms > 0) {
                        this.handleCredentialGrace?.(status.cred_grace_until_ms, status.server_time_ms);
                    }
                    if (status.duration_minutes > durationMin) this.warningShown = false;
                    durationMin = status.duration_minutes;
                    if (status.exam_mode === 'static' && status.static_page_path) { this.stopRealtime(); window.isSubmitting = true; window.location.href = '<?= base_url() ?>' + status.static_page_path; }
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
                    const base = Math.max(0, (APP_CFG.auto_sync_debounce_ms || 60000) - (Date.now() - this.lastSyncTime));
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
                            $.ajax({ url: '<?= base_url('/student/exam/auto-sync') ?>', type: 'POST', data: { attempt_id: ATTEMPT_ID }, timeout: FETCH_TIMEOUT_MS })
                             .always(async (res) => {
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

                            /* $.ajax, bukan $.post: hanya bentuk ini yang menerima
                               timeout. Tanpa batas waktu, jQuery menunggu selamanya —
                               done/fail tidak pernah terpanggil, isSaving tetap true,
                               dan spinner autosave berputar tanpa akhir. */
                            $.ajax({
                                url: '<?= base_url('/student/exam/autosave') ?>',
                                type: 'POST',
                                data: passedData,
                                timeout: FETCH_TIMEOUT_MS
                            })
                             .done((res) => {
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
                             .fail(async (err) => {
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
                             });
                        } else {
                            resolve(); // unknown action
                        }
                    });
                },

                saveAnswer(qIdToSave = null) {
                    let logId = qIdToSave;
                    if (!logId && this.currentQuestion) {
                        logId = this.currentQuestion.log_id;
                    }
                    if (!logId) return;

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
                    return this.questions.filter(q => q.is_flagged).length;
                },

                toggleFlag() {
                    this.currentQuestion.is_flagged = !this.currentQuestion.is_flagged;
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
                    if (ALLOW_NOANSWER === 0 && this.countAnswered() < this.questions.length) {
                        new bootstrap.Modal(document.getElementById('unansweredRequiredModal')).show();
                        return;
                    }

                    if (this.activeQueue) {
                        try { await this.activeQueue; } catch(e) {}
                    }

                    this.isSaving = true;
                    $.ajax({ url: '<?= base_url('/student/exam/check-score') ?>', type: 'POST', data: { attempt_id: ATTEMPT_ID }, timeout: FETCH_TIMEOUT_MS })
                     .done((res) => {
                         this.isSaving = false;
                         if (res.status === 'success') {
                             if (res.score < <?= $test->passing_score ?>) {
                                 new bootstrap.Modal(document.getElementById('warningFinishModal')).show();
                             } else {
                                 new bootstrap.Modal(document.getElementById('finishModal')).show();
                             }
                         } else {
                             new bootstrap.Modal(document.getElementById('finishModal')).show();
                         }
                     })
                     .fail((err) => {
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

                    if (this.activeQueue) {
                        try { await this.activeQueue; } catch(e) {}
                    }

                    if (this.storageDown || Object.keys(this.storagePending).length > 0) {
                        window.isSubmitting = false;
                        Swal.fire('Jawaban Belum Tersimpan', 'Coba simpan lagi dan panggil pengawas sebelum menyelesaikan ujian.', 'error');
                        return;
                    }
                    await waitForRetryCooldown();

                    $.ajax({ url: FINISH_URL, type: 'POST', data: { attempt_id: ATTEMPT_ID }, dataType: 'json', timeout: FINISH_TIMEOUT_MS })
                     .done((res) => {
                         if (!res || typeof res !== 'object' || res.status !== 'success') {
                             window.isSubmitting = false;
                             const errMsg = (res && res.message) ? res.message : 'Gagal menyelesaikan ujian. Silakan coba lagi.';
                             Swal.fire('Error', errMsg, 'error');
                             return;
                         }
                         if (window.CommsBridge) {
                             window.CommsBridge.requestExit("<?= esc($wsToken) ?>");
                         }
                         if (res.redirect) {
                             window.location.href = res.redirect;
                         } else {
                             window.location.href = "<?= base_url('/student/results/view/' . $test->id) ?>";
                         }
                     })
                     .fail(async (err) => {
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

                            this.questions.forEach((q, idx) => {
                                const bq = backup.questions.find(x => (x.log_id || x.question_id) === (q.log_id || q.question_id || q.id));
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
                    if (typeof $ !== 'undefined' && typeof $.ajax === 'function') {
                        return await new Promise((resolve) => {
                            $.ajax({
                                url: endpoint,
                                type: 'POST',
                                data: { attempt_id: ATTEMPT_ID, test_id: testIdVal, fullscreen_status: fullscreenStatus },
                                dataType: 'json',
                                timeout: 3000,
                                success: (data) => {
                                    if (typeof updateCsrf === 'function') updateCsrf(data);
                                    if (data && data.csrf_token && typeof $.ajaxSetup === 'function') {
                                        $.ajaxSetup({ headers: { 'X-CSRF-TOKEN': data.csrf_token } });
                                    }
                                    resolve(data || null);
                                },
                                error: () => resolve(null)
                            });
                        });
                    }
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
                return new Promise((resolve, reject) => {
                    $.ajax({ url: REPORT_CHEAT_URL, type: 'POST',
                        data: { attempt_id: ATTEMPT_ID, type, detail: detail || '' },
                        dataType: 'json', timeout: FETCH_TIMEOUT_MS,
                        success: resolve,
                        error: err => {
                            let parsed = err && err.responseJSON ? err.responseJSON : null;
                            if (!parsed && err && typeof err.responseText === 'string') {
                                try { parsed = JSON.parse(err.responseText); } catch (e) { parsed = null; }
                            }
                            reject(new Error((parsed && parsed.message) || 'Laporan pelanggaran belum dapat disimpan. Hubungi pengawas.'));
                        }
                    });
                });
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

