<?= $this->extend('layouts/student') ?>

<?= $this->section('page_title') ?>Persiapan Ujian: <?= esc($test->name) ?><?= $this->endSection() ?>

<?= $this->section('styles') ?>
<style>
    /* ════════════════════════════════════════════════════════════
       EXAM PREPARE — scoped tokens (aligned with student/dashboard)
       Spacing: 4 · 8 · 12 · 16 · 24 · 32 · 48
       Radius: surface --prep-r · inner = --prep-r - 8px · ctl = --prep-r - 6px
       ════════════════════════════════════════════════════════════ */
    .prep {
        --s-1: 4px; --s-2: 8px; --s-3: 12px; --s-4: 16px; --s-5: 24px; --s-6: 32px; --s-7: 48px;
        --prep-r: calc(var(--custom-radius, 12px) + 4px);
        --prep-inner-r: max(6px, calc(var(--prep-r) - 8px));
        --prep-ctl-r: max(8px, calc(var(--prep-r) - 6px));
        --prep-ink: var(--text-primary, var(--color-text, #131517));
        --prep-ink-2: var(--text-secondary, #5c626a);
        --prep-ink-3: var(--color-text-muted, #8a9099);
        --prep-line: var(--border-color, #e6e8ea);
        --prep-line-strong: var(--border-strong, #d7dade);
        --prep-soft: var(--bg-body, var(--color-background, #f3f4f6));
        --prep-surface: var(--bg-surface, var(--color-surface, #ffffff));
        --prep-warn: #a16207;
        --prep-warn-soft: rgba(161, 98, 7, 0.10);
        --prep-danger: #b91c1c;
        --prep-danger-soft: rgba(185, 28, 28, 0.08);
        --prep-info: #0369a1;
        --prep-info-soft: rgba(3, 105, 161, 0.08);
        --prep-brand-soft: rgba(var(--color-primary-rgb), 0.10);
        --prep-shadow: 0 0 0 1px var(--prep-line), 0 1px 2px rgba(16, 24, 40, 0.05), 0 12px 28px -20px rgba(16, 24, 40, 0.22);
        --prep-ease: cubic-bezier(0.16, 1, 0.3, 1);
        max-width: 780px;
        margin: var(--s-4) auto var(--s-6);
    }
    .prep .num { font-variant-numeric: tabular-nums; }

    .prep-card {
        background: var(--prep-surface);
        border-radius: var(--prep-r);
        box-shadow: var(--prep-shadow);
        overflow: clip;
    }

    /* Header editorial tanpa box gradient/solid berat */
    .prep-head {
        padding: var(--s-6) var(--s-6) var(--s-5);
        border-bottom: 1px solid var(--prep-line);
        display: flex;
        flex-direction: column;
        gap: var(--s-2);
    }
    .prep-eyebrow {
        display: inline-flex;
        align-items: center;
        gap: var(--s-2);
        font-size: 0.75rem;
        font-weight: 700;
        line-height: 1.3;
        letter-spacing: 0.06em;
        text-transform: uppercase;
        color: var(--color-primary);
    }
    .prep-title {
        font-size: clamp(1.375rem, 1.1rem + 1vw, 1.875rem);
        font-weight: 700;
        line-height: 1.15;
        letter-spacing: -0.02em;
        color: var(--prep-ink);
        margin: 0;
        text-wrap: balance;
    }
    .prep-subtitle {
        font-size: 0.875rem;
        line-height: 1.5;
        color: var(--prep-ink-2);
        margin: 0;
    }

    /* Step indicator wizard */
    .prep-wizard {
        display: flex;
        align-items: center;
        flex-wrap: wrap;
        gap: var(--s-3);
        margin-top: var(--s-3);
        padding-top: var(--s-4);
        border-top: 1px solid var(--prep-line);
    }
    .prep-step {
        display: inline-flex;
        align-items: center;
        gap: var(--s-2);
    }
    .prep-step-badge {
        width: 28px;
        height: 28px;
        border-radius: 9999px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-size: 0.8125rem;
        font-weight: 700;
        font-variant-numeric: tabular-nums;
        background: var(--prep-soft);
        color: var(--prep-ink-3);
        border: 1px solid var(--prep-line);
        transition: background-color 0.15s var(--prep-ease), color 0.15s var(--prep-ease), border-color 0.15s var(--prep-ease);
    }
    .prep-step-badge.is-active {
        background: var(--color-primary);
        color: #ffffff;
        border-color: var(--color-primary);
    }
    .prep-step-title {
        font-size: 0.8125rem;
        font-weight: 600;
        line-height: 1.3;
        color: var(--prep-ink-3);
    }
    .prep-step-title.is-active {
        color: var(--prep-ink);
    }

    .prep-body {
        padding: var(--s-6);
        display: flex;
        flex-direction: column;
        gap: var(--s-5);
    }

    /* Strip metrik hairline-divided (bukan 3 kartu terpisah) */
    .prep-metrics {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
        border: 1px solid var(--prep-line);
        border-radius: var(--prep-inner-r);
        background: var(--prep-soft);
        overflow: clip;
    }
    .prep-metric {
        padding: var(--s-4);
        display: flex;
        flex-direction: column;
        gap: var(--s-1);
    }
    .prep-metric + .prep-metric {
        border-left: 1px solid var(--prep-line);
    }
    .prep-metric-label {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        font-size: 0.75rem;
        font-weight: 600;
        line-height: 1.3;
        letter-spacing: 0.04em;
        text-transform: uppercase;
        color: var(--prep-ink-3);
    }
    .prep-metric-val {
        font-size: 1.0625rem;
        font-weight: 700;
        line-height: 1.25;
        color: var(--prep-ink);
        font-variant-numeric: tabular-nums;
    }

    /* Seksi aturan / petunjuk */
    .prep-section-title {
        font-size: 0.9375rem;
        font-weight: 700;
        line-height: 1.3;
        color: var(--prep-ink);
        margin: 0 0 var(--s-3);
        padding-bottom: var(--s-2);
        border-bottom: 1px solid var(--prep-line);
    }
    .prep-rules {
        max-width: 65ch;
        font-size: 0.9375rem;
        line-height: 1.55;
        color: var(--prep-ink-2);
        text-wrap: pretty;
    }
    .prep-rules p:last-child,
    .prep-rules ul:last-child,
    .prep-rules ol:last-child { margin-bottom: 0; }

    /* Input password / token ujian */
    .prep-token-box {
        padding: var(--s-4);
        border-radius: var(--prep-inner-r);
        background: var(--prep-soft);
        border: 1px solid var(--prep-line-strong);
    }
    .prep-token-box .form-label {
        font-size: 0.875rem;
        font-weight: 600;
        line-height: 1.3;
        color: var(--prep-ink);
        margin-bottom: var(--s-2);
    }
    .prep-token-group .form-control {
        min-height: 48px;
        border-radius: max(6px, calc(var(--prep-inner-r) - 2px)) 0 0 max(6px, calc(var(--prep-inner-r) - 2px));
        border-color: var(--prep-line-strong);
        background: var(--prep-surface);
        color: var(--prep-ink);
        font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, "Liberation Mono", monospace;
        font-size: 1rem;
        letter-spacing: 0.06em;
    }
    .prep-token-group .form-control::placeholder {
        font-family: inherit;
        letter-spacing: 0;
        font-size: 0.9375rem;
    }
    .prep-token-group .form-control:focus {
        border-color: var(--color-primary);
        box-shadow: 0 0 0 3px rgba(var(--color-primary-rgb), 0.18);
    }
    .prep-token-group .toggle-password {
        min-width: 48px;
        border-radius: 0 max(6px, calc(var(--prep-inner-r) - 2px)) max(6px, calc(var(--prep-inner-r) - 2px)) 0;
        border-color: var(--prep-line-strong);
        background: var(--prep-surface);
        color: var(--prep-ink-2);
    }
    .prep-token-help {
        font-size: 0.8125rem;
        line-height: 1.5;
        color: var(--prep-ink-2);
        margin-top: var(--s-2);
        max-width: 65ch;
    }

    /* Callout semantik */
    .prep-callout {
        display: flex;
        align-items: flex-start;
        gap: var(--s-3);
        padding: var(--s-4);
        border-radius: var(--prep-inner-r);
        border: 1px solid var(--prep-line);
        background: var(--prep-soft);
        font-size: 0.875rem;
        line-height: 1.55;
        color: var(--prep-ink-2);
    }
    .prep-callout > i {
        font-size: 1.125rem;
        line-height: 1.2;
        flex: 0 0 auto;
        margin-top: 2px;
    }
    .prep-callout-content { max-width: 65ch; text-wrap: pretty; }
    .prep-callout-title {
        display: block;
        font-weight: 700;
        line-height: 1.3;
        color: var(--prep-ink);
        margin-bottom: var(--s-1);
    }
    .prep-callout.is-info {
        background: var(--prep-info-soft);
        border-color: rgba(3, 105, 161, 0.25);
    }
    .prep-callout.is-info > i,
    .prep-callout.is-info .prep-callout-title { color: var(--prep-info); }
    .prep-callout.is-danger {
        background: var(--prep-danger-soft);
        border-color: rgba(185, 28, 28, 0.28);
    }
    .prep-callout.is-danger > i,
    .prep-callout.is-danger .prep-callout-title { color: var(--prep-danger); }
    .prep-callout.is-advice {
        background: var(--prep-brand-soft);
        border-color: rgba(var(--color-primary-rgb), 0.28);
    }
    .prep-callout.is-advice > i,
    .prep-callout.is-advice .prep-callout-title { color: var(--color-primary); }

    .prep-callout-sub {
        margin-top: var(--s-3);
        padding: var(--s-3);
        border-radius: max(4px, calc(var(--prep-inner-r) - 4px));
        background: var(--prep-surface);
        border: 1px solid var(--prep-line);
        font-size: 0.8125rem;
        line-height: 1.55;
        color: var(--prep-ink-2);
    }

    /* Checklist kesiapan perangkat (Step 2) */
    .prep-checklist {
        border: 1px solid var(--prep-line);
        border-radius: var(--prep-inner-r);
        background: var(--prep-surface);
        overflow: clip;
    }
    .prep-check-item {
        display: flex;
        align-items: flex-start;
        gap: var(--s-3);
        padding: var(--s-4);
    }
    .prep-check-item + .prep-check-item {
        border-top: 1px solid var(--prep-line);
    }
    .prep-check-icon {
        width: 36px;
        height: 36px;
        border-radius: max(6px, calc(var(--prep-inner-r) - 2px));
        background: var(--prep-soft);
        color: var(--prep-ink-2);
        display: grid;
        place-items: center;
        font-size: 1rem;
        flex: 0 0 auto;
    }
    .prep-check-title {
        font-size: 0.9375rem;
        font-weight: 700;
        line-height: 1.3;
        color: var(--prep-ink);
        margin: 0 0 var(--s-1);
        font-variant-numeric: tabular-nums;
    }
    .prep-check-desc {
        font-size: 0.875rem;
        line-height: 1.55;
        color: var(--prep-ink-2);
        margin: 0;
        max-width: 65ch;
        text-wrap: pretty;
    }

    /* Action Footer — 1 CTA primer 48px konsentris, tanpa tombol kapsul */
    .prep-actions {
        display: grid;
        gap: var(--s-2);
        padding-top: var(--s-2);
    }
    .prep-btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: var(--s-2);
        width: 100%;
        height: 48px;
        padding-inline: var(--s-5);
        border: 1px solid transparent;
        border-radius: var(--prep-ctl-r);
        font-size: 0.9375rem;
        font-weight: 600;
        line-height: 1;
        text-decoration: none;
        cursor: pointer;
        transition: background-color 0.15s var(--prep-ease), border-color 0.15s var(--prep-ease), color 0.15s var(--prep-ease), transform 0.1s var(--prep-ease);
    }
    .prep-btn:active { transform: scale(0.99); }
    .prep-btn .bi-play-fill { transform: translateX(1px); }
    .prep-btn.is-primary {
        background: var(--color-primary);
        color: #ffffff;
    }
    .prep-btn.is-primary:hover:not(:disabled) {
        background: var(--color-primary-dark);
        color: #ffffff;
    }
    .prep-btn.is-primary:disabled,
    .prep-btn.is-primary.disabled {
        opacity: 0.7;
        cursor: not-allowed;
    }
    .prep-btn.is-secondary {
        background: var(--prep-surface);
        border-color: var(--prep-line-strong);
        color: var(--prep-ink);
    }
    .prep-btn.is-secondary:hover {
        background: var(--prep-soft);
        color: var(--prep-ink);
    }
    .prep-btn:focus-visible {
        outline: 3px solid rgba(var(--color-primary-rgb), 0.35);
        outline-offset: 2px;
    }

    #exam_password::-ms-reveal,
    #exam_password::-ms-clear {
        display: none;
    }

    @media (max-width: 575.98px) {
        .prep { margin-top: var(--s-2); }
        .prep-head, .prep-body { padding: var(--s-4); }
        .prep-metrics { grid-template-columns: 1fr; }
        .prep-metric + .prep-metric { border-left: 0; border-top: 1px solid var(--prep-line); }
    }
</style>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<div class="prep">
    <div class="prep-card">

        <!-- Header Card -->
        <div class="prep-head">
            <span class="prep-eyebrow">
                <i class="bi bi-file-earmark-text" aria-hidden="true"></i>
                Konfirmasi Ujian
            </span>
            <h1 class="prep-title"><?= esc($test->name) ?></h1>
            <p class="prep-subtitle">Periksa informasi ujian dan tata tertib sebelum memulai sesi pengerjaan.</p>

            <?php if (!empty($test->auto_submit_on_cheat)): ?>
            <!-- Step Indicator Wizard -->
            <div class="prep-wizard" id="wizardHeader">
                <div class="prep-step">
                    <span id="badgeStep1" class="prep-step-badge is-active">1</span>
                    <span id="titleStep1" class="prep-step-title is-active">Petunjuk Ujian</span>
                </div>
                <i class="bi bi-chevron-right" style="color: var(--prep-ink-3); font-size: 0.75rem;" aria-hidden="true"></i>
                <div class="prep-step">
                    <span id="badgeStep2" class="prep-step-badge">2</span>
                    <span id="titleStep2" class="prep-step-title">Kesiapan Perangkat</span>
                </div>
            </div>
            <?php endif; ?>
        </div>

        <div class="prep-body">
            <?php if (session()->has('error')): ?>
                <div class="prep-callout is-danger" role="alert">
                    <i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i>
                    <div class="prep-callout-content"><?= session('error') ?></div>
                </div>
            <?php endif; ?>

            <form action="<?= base_url('/student/exam/start/' . $test->id) ?>" method="POST" id="startForm">
                <?= csrf_field() ?>

                <!-- ═══════════════════════════════════════════════════════ -->
                <!--  STEP 1: PETUNJUK & INFORMASI UJIAN                    -->
                <!-- ═══════════════════════════════════════════════════════ -->
                <div id="step1Container" style="display: flex; flex-direction: column; gap: var(--s-5);">
                    <div class="prep-metrics">
                        <div class="prep-metric">
                            <span class="prep-metric-label"><i class="bi bi-clock" aria-hidden="true"></i> Durasi</span>
                            <span class="prep-metric-val num"><?= $test->duration_minutes > 0 ? (int) $test->duration_minutes . ' Menit' : 'Tanpa Batas' ?></span>
                        </div>
                        <div class="prep-metric">
                            <span class="prep-metric-label"><i class="bi bi-journal-check" aria-hidden="true"></i> Batas Lulus</span>
                            <span class="prep-metric-val num"><?= esc($test->passing_score) ?> / <?= esc($test->max_score) ?></span>
                        </div>
                        <div class="prep-metric">
                            <span class="prep-metric-label"><i class="bi bi-arrow-repeat" aria-hidden="true"></i> Pengulangan</span>
                            <span class="prep-metric-val"><?= $test->is_repeatable ? 'Diizinkan' : 'Satu Kali' ?></span>
                        </div>
                        <?php if (isset($questionCount) || !empty($test->question_count)): ?>
                        <div class="prep-metric">
                            <span class="prep-metric-label"><i class="bi bi-list-ol" aria-hidden="true"></i> Jumlah Soal</span>
                            <span class="prep-metric-val num"><?= (int) ($questionCount ?? $test->question_count) ?> Butir</span>
                        </div>
                        <?php endif; ?>
                        <?php if (!empty($test->begin_time) || !empty($test->end_time)): ?>
                        <div class="prep-metric">
                            <span class="prep-metric-label"><i class="bi bi-calendar-event" aria-hidden="true"></i> Jadwal</span>
                            <span class="prep-metric-val num" style="font-size: 0.875rem;">
                                <?= !empty($test->begin_time) ? date('d M, H:i', strtotime($test->begin_time)) : '—' ?>
                                –
                                <?= !empty($test->end_time) ? date('d M, H:i', strtotime($test->end_time)) : '—' ?>
                            </span>
                        </div>
                        <?php endif; ?>
                    </div>

                    <div>
                        <h2 class="prep-section-title">Petunjuk &amp; Tata Tertib Ujian</h2>
                        <div class="prep-rules">
                            <?= empty($test->description) ? '<p>Tidak ada petunjuk khusus untuk ujian ini.</p>' : $test->description ?>
                        </div>
                    </div>

                    <?php if (!empty($test->password)): ?>
                        <div class="prep-token-box">
                            <label for="exam_password" class="form-label">
                                <i class="bi bi-key-fill me-1" style="color: var(--color-primary);" aria-hidden="true"></i> Password / Token Ujian
                            </label>
                            <div class="input-group prep-token-group">
                                <input type="password" class="form-control" id="exam_password" name="password" required placeholder="Masukkan password atau token ujian...">
                                <button type="button" class="btn toggle-password" data-target="exam_password" data-label-show="Tampilkan password ujian" data-label-hide="Sembunyikan password ujian" aria-label="Tampilkan password ujian" aria-pressed="false">
                                    <i class="bi bi-eye" aria-hidden="true"></i>
                                    <i class="bi bi-eye-slash d-none" aria-hidden="true"></i>
                                </button>
                            </div>
                            <div class="prep-token-help">Ujian ini dilindungi password/token. Hubungi pengawas jika Anda belum mengetahuinya.</div>
                        </div>
                    <?php endif; ?>

                    <?php if (!empty($isAntiCheatEnabled) || !empty($test->auto_submit_on_cheat)): ?>
                        <div class="prep-callout is-info">
                            <i class="bi bi-arrows-fullscreen" aria-hidden="true"></i>
                            <div class="prep-callout-content">
                                <strong class="prep-callout-title">Konfirmasi Layar Penuh (Browser Web &amp; iPhone)</strong>
                                Saat memasuki halaman soal dari browser web, Anda akan diminta mengaktifkan mode layar penuh. Jika perangkat (seperti Safari iPhone) tidak mendukung atau menolak layar penuh, Anda tetap dapat melanjutkan melalui opsi konfirmasi dan statusnya akan dilaporkan ke pengawas.
                            </div>
                        </div>
                    <?php endif; ?>

                    <?php if (!empty($test->auto_submit_on_cheat)): ?>
                        <div class="prep-callout is-danger">
                            <i class="bi bi-shield-exclamation" aria-hidden="true"></i>
                            <div class="prep-callout-content">
                                <strong class="prep-callout-title">Mode Auto-Submit Terdeteksi Curang Aktif</strong>
                                Ujian ini menerapkan sistem pengumpulan otomatis jika Anda terdeteksi keluar dari ujian walau hanya <span class="num">1</span> kali. Tekan tombol <strong>Lanjutkan ke Kesiapan Perangkat</strong> untuk memeriksa perangkat Anda.
                            </div>
                        </div>

                        <div class="prep-actions">
                            <button type="button" class="prep-btn is-primary" id="btnGoToStep2">
                                Lanjutkan ke Kesiapan Perangkat <i class="bi bi-arrow-right" aria-hidden="true"></i>
                            </button>
                            <a href="<?= base_url('/student/dashboard') ?>" class="prep-btn is-secondary">Batal dan Kembali</a>
                        </div>
                    <?php else: ?>
                        <div class="prep-actions">
                            <button type="button" class="prep-btn is-primary" id="btnStart" data-seb-start="1">
                                <i class="bi bi-play-fill" aria-hidden="true"></i> Mulai Kerjakan
                            </button>
                            <a href="<?= base_url('/student/dashboard') ?>" class="prep-btn is-secondary">Batal dan Kembali</a>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- ═══════════════════════════════════════════════════════ -->
                <!--  STEP 2: CEK KESIAPAN PERANGKAT & ADVICE BERSAHABAT     -->
                <!-- ═══════════════════════════════════════════════════════ -->
                <?php if (!empty($test->auto_submit_on_cheat)): ?>
                <div id="step2Container" style="display: none; flex-direction: column; gap: var(--s-5);">
                    <div>
                        <h2 class="prep-section-title">
                            <i class="bi bi-sliders me-2" style="color: var(--color-primary);" aria-hidden="true"></i>Checklist Kesiapan Perangkat
                        </h2>
                        <p class="prep-rules mb-3">Pastikan pengaturan perangkat Anda sudah sesuai agar ujian berjalan lancar tanpa terputus secara tidak sengaja.</p>

                        <div class="prep-checklist">
                            <div class="prep-check-item">
                                <div class="prep-check-icon"><i class="bi bi-bell-slash" aria-hidden="true"></i></div>
                                <div>
                                    <h3 class="prep-check-title">1. Aktifkan Mode Jangan Ganggu (Do Not Disturb / DND)</h3>
                                    <p class="prep-check-desc">Aktifkan mode DND/Silent di HP atau komputer Anda. Pop-up notifikasi masuk dari WhatsApp, Email, atau media sosial dapat memicu perpindahan layar dan terdeteksi sebagai pelanggaran.</p>
                                </div>
                            </div>

                            <div class="prep-check-item">
                                <div class="prep-check-icon"><i class="bi bi-display" aria-hidden="true"></i></div>
                                <div>
                                    <h3 class="prep-check-title">2. Atur Timeout Mati Layar Ke Paling Maksimal</h3>
                                    <p class="prep-check-desc">Setel batas waktu mati layar (screen timeout) ke durasi paling lama (misal 10–30 menit) dan matikan penghemat daya agar layar tidak mati saat Anda membaca soal.</p>
                                </div>
                            </div>

                            <div class="prep-check-item">
                                <div class="prep-check-icon"><i class="bi bi-wifi" aria-hidden="true"></i></div>
                                <div>
                                    <h3 class="prep-check-title">3. Pastikan Daya Baterai &amp; Koneksi Stabil</h3>
                                    <p class="prep-check-desc">Pastikan baterai cukup dan Anda terhubung ke koneksi internet yang stabil selama ujian berlangsung.</p>
                                </div>
                            </div>

                            <div class="prep-check-item">
                                <div class="prep-check-icon"><i class="bi bi-arrows-fullscreen" aria-hidden="true"></i></div>
                                <div>
                                    <h3 class="prep-check-title">4. Izin Layar Penuh Browser Web / Perangkat iPhone</h3>
                                    <p class="prep-check-desc">Setelah ujian terbuka, izinkan mode layar penuh saat diminta. Pengguna iPhone/iOS atau browser tanpa dukungan layar penuh dapat menekan <strong>Lanjutkan Tanpa Layar Penuh</strong> dan pengawas akan menerima penanda perangkat secara otomatis.</p>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- IRREVERSIBLE WARNING BANNER -->
                    <div class="prep-callout is-danger">
                        <i class="bi bi-exclamation-octagon-fill" aria-hidden="true"></i>
                        <div class="prep-callout-content">
                            <strong class="prep-callout-title">Peringatan Mutlak: Auto-Submit Bersifat Permanen</strong>
                            Sekali sistem mendeteksi kecurangan (berpindah tab, me-minimize browser, keluar layar penuh), ujian Anda akan <strong>langsung dikumpulkan dan dinilai secara permanen</strong> oleh server saat itu juga.
                            <div class="prep-callout-sub">
                                <strong>Pilihan Anda Setelah Ter-Submit:</strong>
                                <ul class="mb-1 mt-1 ps-3">
                                    <li><strong>Menerima skor apa adanya</strong> yang terhitung pada detik pelanggaran terdeteksi, atau</li>
                                    <li><strong>Mengulang ujian dari awal</strong> (hanya jika ujian diizinkan diulang oleh kebijakan pengawas/sekolah).</li>
                                </ul>
                                <span class="d-block mt-2 fw-bold" style="color: var(--prep-danger);">Tidak ada tombol batal submit atau pemulihan sesi di tengah jalan. Keputusan server bersifat final.</span>
                            </div>
                        </div>
                    </div>

                    <!-- FRIENDLY ADVICE BOX -->
                    <div class="prep-callout is-advice">
                        <i class="bi bi-lightbulb-fill" aria-hidden="true"></i>
                        <div class="prep-callout-content">
                            <strong class="prep-callout-title">Tips &amp; Nasihat Bagi Siswa yang Penasaran</strong>
                            Jika Anda ingin tahu bagaimana cara kerja deteksi Anti-Cheat ini, <strong>uji langsung pada <span class="num">5</span> detik pertama begitu ujian dimulai</strong> (misalnya mencoba minimize browser atau pindah tab sebentar).
                            <div class="prep-callout-sub">
                                <strong>Mengapa di awal?</strong> Di <span class="num">5</span> detik pertama Anda belum kehilangan waktu atau tenaga pengerjaan. Jangan mencoba mengujinya di pertengahan atau akhir ujian saat sudah menjawab banyak soal, karena skor akan langsung dikumpulkan.
                            </div>
                        </div>
                    </div>

                    <div class="prep-actions">
                        <button type="button" class="prep-btn is-primary" id="btnStart" data-seb-start="1">
                            <i class="bi bi-play-fill" aria-hidden="true"></i> Mulai Kerjakan
                        </button>
                        <button type="button" class="prep-btn is-secondary" id="btnBackToStep1">
                            <i class="bi bi-arrow-left" aria-hidden="true"></i> Kembali ke Petunjuk Ujian
                        </button>
                    </div>
                </div>
                <?php endif; ?>

            </form>

        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const btnGoToStep2 = document.getElementById('btnGoToStep2');
    const btnBackToStep1 = document.getElementById('btnBackToStep1');
    const step1 = document.getElementById('step1Container');
    const step2 = document.getElementById('step2Container');
    const badge1 = document.getElementById('badgeStep1');
    const badge2 = document.getElementById('badgeStep2');
    const title1 = document.getElementById('titleStep1');
    const title2 = document.getElementById('titleStep2');

    if (btnGoToStep2) {
        btnGoToStep2.addEventListener('click', function(e) {
            e.preventDefault();

            // Validate password if required
            const passwordInput = document.querySelector('input[name="password"]');
            if (passwordInput && !passwordInput.checkValidity()) {
                passwordInput.reportValidity();
                return;
            }

            if (step1 && step2) {
                step1.style.display = 'none';
                step2.style.display = 'flex';
            }

            if (badge1 && badge2) {
                badge1.classList.remove('is-active');
                if (title1) title1.classList.remove('is-active');

                badge2.classList.add('is-active');
                if (title2) title2.classList.add('is-active');
            }

            window.scrollTo({ top: 0, behavior: 'smooth' });
        });
    }

    if (btnBackToStep1) {
        btnBackToStep1.addEventListener('click', function(e) {
            e.preventDefault();

            if (step1 && step2) {
                step2.style.display = 'none';
                step1.style.display = 'flex';
            }

            if (badge1 && badge2) {
                badge2.classList.remove('is-active');
                if (title2) title2.classList.remove('is-active');

                badge1.classList.add('is-active');
                if (title1) title1.classList.add('is-active');
            }

            window.scrollTo({ top: 0, behavior: 'smooth' });
        });
    }

    const btnStart = document.getElementById('btnStart');
    const startForm = document.getElementById('startForm');
    if (btnStart && startForm) {
        const submitWithSeb = function() {
            if (typeof startForm.reportValidity === 'function' && !startForm.reportValidity()) {
                return;
            }
            if (btnStart.classList.contains('disabled')) return;
            btnStart.innerHTML = '<i class="bi bi-hourglass-split" aria-hidden="true"></i> Mempersiapkan Soal...';
            btnStart.classList.add('disabled');
            btnStart.disabled = true;
            const pendingSeb = window.__cbtVerifySebPromise;
            if (pendingSeb && typeof pendingSeb.then === 'function') {
                pendingSeb.finally(function() { startForm.submit(); });
            } else {
                startForm.submit();
            }
        };
        btnStart.addEventListener('click', submitWithSeb);
        startForm.addEventListener('submit', function(e) {
            e.preventDefault();
            submitWithSeb();
        });
    }
});
</script>
<?php include __DIR__ . '/../../layouts/_password_toggle.php'; ?>
<?= $this->endSection() ?>
