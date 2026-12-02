<?= $this->extend('layouts/admin') ?>

<?= $this->section('page_title') ?>Konfigurasi Ujian: <?= esc($test->name) ?><?= $this->endSection() ?>

<?= $this->section('styles') ?>
<style>
    /* ════════════════════════════════════════════════════════════
       TEST CONFIG — scoped tokens
       Spacing: 4 · 8 · 12 · 16 · 24 · 32
       Radius: micro 4px · control 8px · inner concentric · surface --tc-r
       ════════════════════════════════════════════════════════════ */
    .tc {
        --s-1: 4px;  --s-2: 8px;  --s-3: 12px; --s-4: 16px; --s-5: 24px; --s-6: 32px;
        --tc-r: var(--radius-lg, 20px);
        --tc-ctl-r: 8px;
        --tc-micro-r: 4px;
        --tc-ctl-h: 38px;
        --tc-shadow:
            0 0 0 1px var(--border-color),
            0 1px 2px rgba(16, 24, 40, 0.05),
            0 12px 32px -20px rgba(16, 24, 40, 0.18);
    }
    [data-theme="dark"] .tc {
        --tc-shadow:
            0 0 0 1px var(--border-color),
            inset 0 1px 0 rgba(255, 255, 255, 0.04);
    }

    .tc-alert {
        border-radius: var(--tc-r);
        padding: var(--s-4) var(--s-5);
        margin-bottom: var(--s-5);
        display: flex;
        align-items: flex-start;
        gap: var(--s-3);
    }
    .tc-alert i { font-size: 1.0625rem; line-height: 1.4; flex: 0 0 auto; }
    .tc-alert-title { font-size: 0.875rem; font-weight: 700; line-height: 1.35; margin: 0 0 var(--s-1); }
    .tc-alert ul { margin: 0; padding-left: 1.1rem; font-size: 0.8125rem; line-height: 1.5; }

    /* Asymmetric 8fr / 4fr topology */
    .tc-grid {
        display: grid;
        grid-template-columns: minmax(0, 8fr) minmax(min(100%, 320px), 4fr);
        gap: var(--s-5);
        align-items: start;
    }
    @media (max-width: 991.98px) {
        .tc-grid { grid-template-columns: minmax(0, 1fr); }
    }

    .tc-surface {
        background: var(--bg-surface);
        border-radius: var(--tc-r);
        box-shadow: var(--tc-shadow);
        overflow: clip;
    }
    [data-theme="dark"] .tc-surface { background: var(--bg-raised); }

    .tc-rail {
        position: sticky;
        top: 80px;
    }
    @media (max-width: 991.98px) {
        .tc-rail { position: static; }
    }

    .tc-head {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: var(--s-3);
        flex-wrap: wrap;
        min-height: 58px;
        padding: var(--s-3) var(--s-5);
        border-bottom: 1px solid var(--border-color);
    }
    .tc-kicker {
        font-family: var(--mono);
        font-size: 0.6875rem;
        line-height: 1.3;
        font-weight: 600;
        letter-spacing: 0.06em;
        text-transform: uppercase;
        color: var(--text-tertiary);
        display: inline-flex;
        align-items: center;
        gap: var(--s-2);
        margin: 0;
    }
    .tc-kicker i { font-size: 0.8125rem; line-height: 1; color: var(--text-secondary); }
    .tc-title {
        display: flex;
        align-items: baseline;
        gap: var(--s-2);
        margin: 2px 0 0;
        font-size: 1rem;
        font-weight: 700;
        line-height: 1.25;
        color: var(--text-primary);
    }
    .tc-stat-pill {
        font-family: var(--mono);
        font-variant-numeric: tabular-nums;
        font-size: 0.75rem;
        font-weight: 600;
        color: var(--text-secondary);
        padding: 3px 10px;
        border-radius: 9999px;
        background: var(--bg-soft);
        border: 1px solid var(--border-color);
        white-space: nowrap;
    }

    /* Operational table */
    .tc-table { margin: 0; }
    .tc-table thead th {
        padding: 10px var(--s-4);
        font-size: 0.6875rem;
        font-weight: 600;
        letter-spacing: 0.06em;
        text-transform: uppercase;
        color: var(--text-tertiary);
        background: var(--bg-raised) !important;
        border-bottom: 1px solid var(--border-color);
        white-space: nowrap;
    }
    [data-theme="dark"] .tc-table thead th { background: var(--bg-soft) !important; }
    .tc-table td {
        padding: 10px var(--s-4);
        border-bottom: 1px solid var(--border-color);
        vertical-align: middle;
    }
    .tc-table tbody tr:last-child td { border-bottom: 0; }
    .tc-table th:first-child, .tc-table td:first-child { padding-left: var(--s-5); }
    .tc-table th:last-child, .tc-table td:last-child { padding-right: var(--s-5); }

    .tc-tags { display: flex; flex-wrap: wrap; gap: var(--s-1); }
    .tc-tag {
        display: inline-flex;
        align-items: center;
        gap: 4px;
        min-height: 22px;
        padding: 2px var(--s-2);
        border: 1px solid var(--border-color);
        border-radius: var(--tc-micro-r);
        background: var(--bg-soft);
        font-size: 0.75rem;
        font-weight: 500;
        line-height: 1.25;
        color: var(--text-secondary);
    }
    .tc-tag.is-topic {
        color: var(--text-primary);
        border-color: var(--border-strong);
        font-weight: 600;
    }
    .tc-tag i { font-size: 0.75rem; line-height: 1; color: var(--text-tertiary); }

    .tc-num {
        font-family: var(--mono);
        font-variant-numeric: tabular-nums;
        font-size: 0.8125rem;
        font-weight: 700;
        color: var(--text-primary);
        white-space: nowrap;
    }
    .tc-type { font-size: 0.8125rem; color: var(--text-secondary); }

    .icon-btn {
        width: 32px;
        height: 32px;
        display: inline-grid;
        place-items: center;
        padding: 0;
        border: 1px solid transparent;
        border-radius: var(--tc-ctl-r);
        background: transparent;
        color: var(--text-tertiary);
        font-size: 0.9375rem;
        line-height: 1;
        cursor: pointer;
        transition: color 0.15s var(--ease), background-color 0.15s var(--ease);
    }
    .icon-btn:hover { color: var(--text-primary); background: var(--bg-soft); }
    .icon-btn.is-danger:hover { color: var(--danger); background: var(--danger-soft); }
    .icon-btn:focus-visible { outline: 2px solid var(--brand-ring); outline-offset: 1px; }

    /* Add set form section */
    .tc-add-sec {
        padding: var(--s-5);
        border-top: 1px solid var(--border-color);
        background: var(--bg-raised);
    }
    [data-theme="dark"] .tc-add-sec { background: var(--bg-soft); }
    .tc-add-title {
        font-size: 0.9375rem;
        font-weight: 700;
        line-height: 1.3;
        color: var(--text-primary);
        margin: 0 0 var(--s-4);
        display: flex;
        align-items: center;
        gap: var(--s-2);
    }
    .tc-add-title i { color: var(--brand-color); }

    .tc .form-label {
        font-size: 0.8125rem;
        font-weight: 600;
        line-height: 1.3;
        color: var(--text-primary);
        margin-bottom: 6px;
    }
    .tc-req { color: var(--danger); margin-left: 2px; }
    .tc-opt {
        font-family: var(--mono);
        font-size: 0.6875rem;
        font-weight: 500;
        color: var(--text-tertiary);
        margin-left: 4px;
    }

    .tc .form-control,
    .tc .form-select {
        height: var(--tc-ctl-h);
        padding: 0 var(--s-3);
        border-radius: var(--tc-ctl-r);
        font-size: 0.875rem;
        line-height: 1.35;
    }
    .tc .form-select[multiple] {
        height: 132px;
        padding: var(--s-2);
        border-radius: var(--tc-ctl-r);
    }
    .tc .form-control.mono {
        font-family: var(--mono);
        font-variant-numeric: tabular-nums;
    }
    .tc-hint {
        font-size: 0.75rem;
        line-height: 1.45;
        color: var(--text-tertiary);
        margin-top: 6px;
        text-wrap: pretty;
    }
    .tc-fields-3 {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: var(--s-3);
    }
    @media (max-width: 575.98px) {
        .tc-fields-3 { grid-template-columns: minmax(0, 1fr); }
        .tc-add-sec { padding: var(--s-4); }
        .tc-head { padding-inline: var(--s-4); }
        .tc-table th:first-child, .tc-table td:first-child { padding-left: var(--s-4); }
        .tc-table th:last-child, .tc-table td:last-child { padding-right: var(--s-4); }
    }

    .tc-submit-btn {
        height: 40px;
        border-radius: var(--tc-ctl-r);
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: var(--s-2);
        width: 100%;
        font-size: 0.875rem;
        font-weight: 600;
    }

    /* Right inspector: participant groups */
    .tc-grp-sub {
        padding: var(--s-3) var(--s-4) var(--s-2);
        font-size: 0.75rem;
        line-height: 1.45;
        color: var(--text-tertiary);
        margin: 0;
        text-wrap: pretty;
    }
    .tc-grp-tools {
        padding: 0 var(--s-3) var(--s-2);
        display: grid;
        gap: var(--s-2);
    }
    .tc-grp-bulk {
        display: flex;
        align-items: center;
        gap: 6px;
    }
    .tc-grp-bulk-btn {
        flex: 1 1 0;
        height: 28px;
        padding: 0 8px;
        border-radius: var(--tc-micro-r);
        border: 1px solid var(--border-color);
        background: var(--bg-surface);
        color: var(--text-secondary);
        font-size: 0.72rem;
        font-weight: 600;
        cursor: pointer;
        transition: border-color 0.12s var(--ease), color 0.12s var(--ease), background-color 0.12s var(--ease);
    }
    .tc-grp-bulk-btn:hover {
        border-color: var(--brand-color);
        color: var(--brand-color);
        background: var(--brand-softer);
    }
    .tc-grp-meta-row {
        display: flex;
        align-items: baseline;
        justify-content: space-between;
        gap: var(--s-2);
    }
    .tc-grp-count {
        font-family: var(--mono);
        font-variant-numeric: tabular-nums;
        font-size: 0.7rem;
        color: var(--text-tertiary);
        white-space: nowrap;
    }
    .tc-stock-hint {
        font-size: 0.75rem;
        line-height: 1.45;
        color: var(--text-tertiary);
        margin-top: 6px;
    }
    .tc-stock-hint.is-warn {
        color: #b45309;
        font-weight: 600;
    }
    [data-theme="dark"] .tc-stock-hint.is-warn { color: #fbbf24; }
    .tc-grp-search { position: relative; display: block; }
    .tc-grp-search i {
        position: absolute;
        left: 10px;
        top: 50%;
        transform: translateY(-50%);
        font-size: 0.8125rem;
        color: var(--text-tertiary);
        pointer-events: none;
    }
    .tc-grp-search .form-control {
        height: 32px;
        padding-left: 30px;
        font-size: 0.8125rem;
        border-radius: var(--tc-ctl-r);
    }

    .tc-grp-list {
        --gl-p: var(--s-2);
        max-height: 340px;
        overflow-y: auto;
        padding: var(--gl-p);
        border-top: 1px solid var(--border-color);
        display: grid;
        gap: 2px;
    }
    .tc-grp-item {
        display: flex;
        align-items: flex-start;
        gap: 10px;
        padding: var(--s-2) var(--s-3);
        border-radius: max(0px, calc(var(--tc-r) - var(--gl-p)));
        cursor: pointer;
        margin: 0;
        user-select: none;
        transition: background-color 0.12s var(--ease);
    }
    .tc-grp-item:hover { background: var(--bg-soft); }
    .tc-grp-item:has(.tc-grp-cb:checked) { background: var(--brand-softer); }
    .tc-grp-item .form-check-input {
        margin: 2px 0 0;
        width: 16px;
        height: 16px;
        border-radius: var(--tc-micro-r);
        flex: 0 0 auto;
        cursor: pointer;
    }
    [data-theme="dark"] .tc-grp-item .form-check-input:not(:checked) {
        background-color: var(--bg-body);
        border-color: var(--border-strong);
    }
    .tc-grp-name {
        display: block;
        font-size: 0.84375rem;
        font-weight: 600;
        line-height: 1.3;
        color: var(--text-primary);
    }
    .tc-grp-desc {
        display: block;
        font-size: 0.75rem;
        line-height: 1.35;
        color: var(--text-tertiary);
        margin-top: 2px;
    }
    .tc-grp-item[hidden] { display: none !important; }
    .tc-grp-empty {
        padding: var(--s-4) var(--s-3);
        text-align: center;
        font-size: 0.8125rem;
        color: var(--text-tertiary);
    }

    .tc-rail-foot {
        padding: var(--s-3) var(--s-4);
        border-top: 1px solid var(--border-color);
        background: var(--bg-raised);
    }
    [data-theme="dark"] .tc-rail-foot { background: var(--bg-soft); }

    /* Secondary high-contrast action so only ONE saturated primary CTA exists */
    .tc-btn-secondary {
        height: 40px;
        width: 100%;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: var(--s-2);
        border-radius: var(--tc-ctl-r);
        border: 1px solid var(--border-strong);
        background: var(--bg-surface);
        color: var(--text-primary);
        font-size: 0.875rem;
        font-weight: 600;
        cursor: pointer;
        transition: background-color 0.15s var(--ease), border-color 0.15s var(--ease);
    }
    .tc-btn-secondary:hover { background: var(--bg-soft); border-color: var(--text-secondary); }
    .tc-btn-secondary:focus-visible { outline: 2px solid var(--brand-ring); outline-offset: 2px; }
    [data-theme="dark"] .tc-btn-secondary { background: var(--bg-raised); }

    @media (prefers-reduced-motion: reduce) {
        .icon-btn, .tc-grp-item, .tc-btn-secondary { transition: none; }
    }
</style>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<?php
$totalSets = count($subjectSets);
$totalDrawn = 0;
foreach ($subjectSets as $s) {
    $totalDrawn += (int) ($s->quantity ?? 0);
}
$totalGroups = is_array($allGroups ?? null) ? count($allGroups) : 0;
$selectedGroupCount = is_array($testGroups ?? null) ? count($testGroups) : 0;
$subjectQuestionCounts = is_array($subjectQuestionCounts ?? null) ? $subjectQuestionCounts : [];
$groupStudentCounts    = is_array($groupStudentCounts ?? null) ? $groupStudentCounts : [];
$selectedStudentTotal  = 0;
if (is_array($testGroups ?? null)) {
    foreach ($testGroups as $gid) {
        $selectedStudentTotal += (int) ($groupStudentCounts[(int) $gid] ?? 0);
    }
}
?>
<div class="tc">

<div class="page-head rise">
    <div>
        <div class="eyebrow">Manajemen Ujian · Komposisi Soal</div>
        <h1><?= esc($test->name) ?></h1>
        <p class="sub">Atur sumber subjek penarikan soal acak dan tentukan grup kelas peserta ujian.</p>
    </div>
    <div class="actions">
        <a href="<?= base_url('/admin/tests/edit/' . $test->id) ?>" class="btn btn-ghost btn-sm">
            <i class="bi bi-pencil me-1" aria-hidden="true"></i> Edit Dasar
        </a>
        <a href="<?= base_url('/admin/tests') ?>" class="btn btn-ghost btn-sm">
            <i class="bi bi-arrow-left me-1" aria-hidden="true"></i> Kembali ke Ujian
        </a>
    </div>
</div>

<?php if (session()->has('errors')): ?>
    <div class="alert alert-danger tc-alert rise" role="alert">
        <i class="bi bi-exclamation-circle-fill" aria-hidden="true"></i>
        <div>
            <p class="tc-alert-title">Periksa kembali konfigurasi soal</p>
            <ul>
                <?php foreach (session('errors') as $error): ?>
                    <li><?= esc($error) ?></li>
                <?php endforeach ?>
            </ul>
        </div>
    </div>
<?php endif ?>

<div class="tc-grid">
    <!-- Kolom Kiri (8fr): Penarikan Soal & Form Tambah Set -->
    <section class="tc-surface rise" style="--d:60ms" aria-labelledby="secSetsTitle">
        <header class="tc-head">
            <div>
                <p class="tc-kicker"><i class="bi bi-collection" aria-hidden="true"></i> Komposisi Bank Soal</p>
                <h2 class="tc-title" id="secSetsTitle">Set Penarikan Soal</h2>
            </div>
            <span class="tc-stat-pill"><?= $totalSets ?> set · <?= $totalDrawn ?> soal</span>
        </header>

        <div class="table-responsive" style="border-radius: 0;">
            <table class="table table-hover align-middle tc-table">
                <thead>
                    <tr>
                        <th scope="col">Sumber Subjek</th>
                        <th scope="col">Tipe</th>
                        <th scope="col">Level</th>
                        <th scope="col">Jumlah</th>
                        <th scope="col" class="text-end">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($subjectSets)): ?>
                        <tr>
                            <td colspan="5">
                                <div class="empty">
                                    <div class="empty-icon"><i class="bi bi-journal-plus" aria-hidden="true"></i></div>
                                    <h6>Belum ada set penarikan soal</h6>
                                    <p>Tambahkan minimal satu sumber subjek di bawah agar peserta mendapatkan soal saat ujian dimulai.</p>
                                </div>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php
                        $types = [
                            0 => 'Semua Tipe',
                            1 => 'Pilihan Ganda',
                            2 => 'Pilihan Ganda (Banyak)',
                            3 => 'Esai / Teks',
                            4 => 'Menjodohkan / Isian',
                            5 => 'Benar / Salah',
                        ];
                        foreach ($subjectSets as $set):
                        ?>
                            <tr>
                                <td>
                                    <div class="tc-tags">
                                        <?php foreach ($set->subjects as $sub): ?>
                                            <span class="tc-tag"><?= esc($sub->name) ?></span>
                                        <?php endforeach; ?>
                                        <?php if (!empty($set->topic)): ?>
                                            <span class="tc-tag is-topic"><i class="bi bi-tag" aria-hidden="true"></i><?= esc($set->topic->name) ?></span>
                                        <?php endif; ?>
                                    </div>
                                </td>
                                <td class="tc-type"><?= esc($types[$set->question_type] ?? 'Semua Tipe') ?></td>
                                <td>
                                    <span class="tc-tag" style="font-family: var(--mono); font-variant-numeric: tabular-nums;">
                                        <?= $set->difficulty == 0 ? 'Semua Level' : 'Level ' . (int) $set->difficulty ?>
                                    </span>
                                </td>
                                <td class="tc-num"><?= (int) $set->quantity ?> soal</td>
                                <td class="text-end">
                                    <form action="<?= base_url('/admin/tests/config/subjects/' . $set->id) ?>" method="POST" class="d-inline" onsubmit="event.preventDefault(); Swal.fire({title: 'Konfirmasi', text: 'Hapus set soal ini?', icon: 'warning', showCancelButton: true, confirmButtonText: 'Ya, Hapus', cancelButtonText: 'Batal', confirmButtonColor: '#d64550'}).then((res) => { if(res.isConfirmed) this.submit(); });">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="_method" value="DELETE">
                                        <button type="submit" class="icon-btn is-danger" title="Hapus Set" aria-label="Hapus set soal">
                                            <i class="bi bi-trash" aria-hidden="true"></i>
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <div class="tc-add-sec">
            <h3 class="tc-add-title"><i class="bi bi-plus-circle" aria-hidden="true"></i> Tambah Set Soal Baru</h3>
            <form action="<?= base_url('/admin/tests/config/' . $test->id . '/subjects') ?>" method="POST">
                <?= csrf_field() ?>
                <div class="mb-3">
                    <label class="form-label" for="set_subjects">Pilih Subjek (Bisa lebih dari 1)<span class="tc-req" aria-hidden="true">*</span></label>
                    <select class="form-select" name="subjects[]" id="set_subjects" multiple required>
                        <?php foreach ($subjectsByModule as $moduleName => $subjects): ?>
                            <optgroup label="<?= esc($moduleName) ?>">
                                <?php foreach ($subjects as $sub): $qCnt = (int) ($subjectQuestionCounts[(int) $sub->id] ?? 0); ?>
                                    <option value="<?= (int) $sub->id ?>" data-qcount="<?= $qCnt ?>"><?= esc($sub->name) ?> (<?= $qCnt ?> soal)</option>
                                <?php endforeach; ?>
                            </optgroup>
                        <?php endforeach; ?>
                    </select>
                    <div class="tc-hint">Pilih satu atau beberapa subjek. Sistem akan mengacak soal aktif dari subjek yang dipilih.</div>
                </div>

                <div class="mb-3">
                    <label class="form-label" for="set_topic_id">Topik / Bab <span class="tc-opt">(opsional)</span></label>
                    <select class="form-select" name="topic_id" id="set_topic_id">
                        <option value="">Tanpa Topik (Semua Bab)</option>
                    </select>
                    <div class="tc-hint">Memilih topik akan membatasi pengambilan soal hanya pada mata pelajaran pemilik topik ini.</div>
                </div>

                <div class="tc-fields-3 mb-3">
                    <div>
                        <label class="form-label" for="question_type">Tipe Soal</label>
                        <select class="form-select" id="question_type" name="question_type" required>
                            <option value="0">Semua Tipe Acak</option>
                            <option value="1">Pilihan Ganda</option>
                            <option value="2">Pilihan Ganda (Banyak)</option>
                            <option value="3">Esai / Teks</option>
                            <option value="4">Menjodohkan / Isian</option>
                            <option value="5">Benar / Salah</option>
                        </select>
                    </div>
                    <div>
                        <label class="form-label" for="difficulty">Level Kesulitan</label>
                        <input type="number" class="form-control mono" id="difficulty" name="difficulty" value="0" min="0" max="10" required>
                        <div class="tc-hint"><code>0</code> = Semua level</div>
                    </div>
                    <div>
                        <label class="form-label" for="quantity">Jumlah Soal</label>
                        <input type="number" class="form-control mono" id="quantity" name="quantity" value="5" min="1" required>
                    </div>
                </div>
                <div class="tc-stock-hint mb-3" id="subjectStockHint" aria-live="polite" style="display:none;"></div>

                <button type="submit" class="btn btn-accent tc-submit-btn">
                    <i class="bi bi-plus-lg" aria-hidden="true"></i> Tambahkan Set
                </button>
            </form>
        </div>
    </section>

    <!-- Kolom Kanan (4fr): Inspector Target Peserta Ujian -->
    <aside class="tc-surface tc-rail rise" style="--d:120ms" aria-labelledby="secGroupsTitle">
        <header class="tc-head">
            <div>
                <p class="tc-kicker"><i class="bi bi-people" aria-hidden="true"></i> Akses Kelas</p>
                <h2 class="tc-title" id="secGroupsTitle">Target Peserta</h2>
            </div>
            <span class="tc-stat-pill" id="grpSelectedCount"><?= $selectedGroupCount ?> / <?= $totalGroups ?> · <?= $selectedStudentTotal ?> siswa</span>
        </header>

        <p class="tc-grp-sub">Pilih grup/kelas mana saja yang berhak mengikuti ujian ini.</p>

        <form action="<?= base_url('/admin/tests/config/' . $test->id . '/groups') ?>" method="POST" id="testGroupsForm">
            <?= csrf_field() ?>

            <?php if ($totalGroups > 0): ?>
                <div class="tc-grp-tools">
                    <?php if ($totalGroups > 5): ?>
                        <label class="tc-grp-search mb-0">
                            <span class="visually-hidden">Cari grup peserta</span>
                            <i class="bi bi-search" aria-hidden="true"></i>
                            <input type="search" class="form-control" id="grpFilterInput" placeholder="Cari grup / kelas…" autocomplete="off">
                        </label>
                    <?php endif; ?>
                    <div class="tc-grp-bulk">
                        <button type="button" class="tc-grp-bulk-btn" id="btnGrpSelectVisible">
                            <i class="bi bi-check2-all me-1" aria-hidden="true"></i>Pilih tampil
                        </button>
                        <button type="button" class="tc-grp-bulk-btn" id="btnGrpClearVisible">
                            <i class="bi bi-x-lg me-1" aria-hidden="true"></i>Bersihkan
                        </button>
                    </div>
                </div>
            <?php endif; ?>

            <div class="tc-grp-list" id="grpList">
                <?php if ($totalGroups === 0): ?>
                    <div class="tc-grp-empty">Belum ada grup peserta tersedia.</div>
                <?php else: ?>
                    <?php foreach ($allGroups as $group):
                        $isChecked = in_array($group->id, $testGroups);
                        $gStudents = (int) ($groupStudentCounts[(int) $group->id] ?? 0);
                    ?>
                        <label class="tc-grp-item" data-group-name="<?= esc(strtolower((string) $group->name), 'attr') ?>">
                            <input class="form-check-input tc-grp-cb" type="checkbox" name="groups[]" value="<?= (int) $group->id ?>"
                                   data-students="<?= $gStudents ?>" <?= $isChecked ? 'checked' : '' ?>>
                            <span style="min-width:0; flex:1;">
                                <span class="tc-grp-meta-row">
                                    <span class="tc-grp-name"><?= esc($group->name) ?></span>
                                    <span class="tc-grp-count"><?= $gStudents ?> siswa</span>
                                </span>
                                <?php if (!empty($group->description)): ?>
                                    <span class="tc-grp-desc"><?= esc($group->description) ?></span>
                                <?php endif; ?>
                            </span>
                        </label>
                    <?php endforeach; ?>
                    <div class="tc-grp-empty d-none" id="grpFilterEmpty">Tidak ada grup yang cocok.</div>
                <?php endif; ?>
            </div>

            <div class="tc-rail-foot">
                <div id="grpDraftNotice" class="d-none mb-2" style="font-size: 0.75rem; color: var(--warn, #b45309); display: flex; align-items: center; gap: 6px; font-weight: 600;">
                    <i class="bi bi-exclamation-circle-fill" aria-hidden="true"></i>
                    <span>Pilihan grup belum disimpan</span>
                </div>
                <button type="submit" class="tc-btn-secondary" id="btnSaveGroups">
                    <i class="bi bi-check2-circle" aria-hidden="true"></i> Simpan Akses Peserta
                </button>
            </div>
        </form>
    </aside>
</div>

</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
document.addEventListener('DOMContentLoaded', function() {
    const subjectsSelect = document.getElementById('set_subjects');
    const topicSelect    = document.getElementById('set_topic_id');
    const quantityInput  = document.getElementById('quantity');
    const stockHintEl    = document.getElementById('subjectStockHint');
    let topicSubjectMap = {};   // topicId -> subjectId (pemilik topik)
    let lockedSubject   = null; // subject terkunci saat topik dipilih
    let lastTopicSubject = null;

    function getSelectedSubjectIds() {
        return Array.from(subjectsSelect?.selectedOptions || []).map(o => o.value).filter(Boolean);
    }

    function setSingleSelectedSubject(subjectId) {
        if (!subjectsSelect) return;
        const target = String(subjectId);
        Array.from(subjectsSelect.options).forEach(o => {
            o.selected = (o.value === target);
        });
        if (window.jQuery && window.jQuery(subjectsSelect).data('select2')) {
            window.jQuery(subjectsSelect).trigger('change.select2');
        }
    }

    function updateStockHint() {
        if (!stockHintEl || !subjectsSelect) return;
        const selected = Array.from(subjectsSelect.selectedOptions || []);
        if (selected.length === 0) {
            stockHintEl.style.display = 'none';
            stockHintEl.classList.remove('is-warn');
            return;
        }
        const totalStock = selected.reduce((sum, opt) => sum + (parseInt(opt.dataset.qcount || '0', 10) || 0), 0);
        const qty = parseInt(quantityInput?.value || '0', 10) || 0;
        stockHintEl.style.display = '';
        if (qty > totalStock) {
            stockHintEl.classList.add('is-warn');
            stockHintEl.innerHTML = `<i class="bi bi-exclamation-triangle-fill me-1" aria-hidden="true"></i>Jumlah diminta (${qty}) melebihi stok aktif subjek terpilih (${totalStock} soal). Siswa hanya akan mendapat maksimal ${totalStock} soal.`;
        } else {
            stockHintEl.classList.remove('is-warn');
            stockHintEl.textContent = `Stok soal aktif dari ${selected.length} subjek terpilih: ${totalStock} soal (sebelum filter topik/tipe/level).`;
        }
    }

    // Dropdown dinamis Topik/Bab: ikuti subjek pertama yang dipilih (pakai ID utuh, bukan string[0])
    function loadTopics(subjectId, keepSelection) {
        const prev = keepSelection ? topicSelect.value : '';
        topicSubjectMap = {};
        lastTopicSubject = subjectId || null;
        topicSelect.innerHTML = '<option value="">Tanpa Topik (Semua Bab)</option>';
        if (window.jQuery && window.jQuery(topicSelect).data('select2')) {
            window.jQuery(topicSelect).trigger('change.select2');
        }
        if (!subjectId) return;
        fetch('<?= base_url('/admin/questions/topics') ?>?subject_id=' + encodeURIComponent(subjectId), {
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        })
            .then(r => r.json())
            .then(topics => {
                if (lastTopicSubject !== subjectId) return;
                (Array.isArray(topics) ? topics : []).forEach(t => {
                    topicSubjectMap[t.id] = subjectId;
                    const opt = document.createElement('option');
                    opt.value = t.id;
                    opt.textContent = t.name;
                    topicSelect.appendChild(opt);
                });
                if (prev && [...topicSelect.options].some(o => o.value === prev)) {
                    topicSelect.value = prev;
                }
                if (window.jQuery && window.jQuery(topicSelect).data('select2')) {
                    window.jQuery(topicSelect).trigger('change.select2');
                }
            })
            .catch(() => {});
    }

    subjectsSelect.addEventListener('change', function() {
        // Saat topik aktif, pilihan subjek dikunci ke pemilik topik
        if (lockedSubject) {
            setSingleSelectedSubject(lockedSubject);
            updateStockHint();
            return;
        }
        const ids = getSelectedSubjectIds();
        const primaryId = ids.length > 0 ? ids[0] : null;
        if (primaryId !== lastTopicSubject) {
            loadTopics(primaryId, false);
        }
        updateStockHint();
    });

    if (quantityInput) {
        quantityInput.addEventListener('input', updateStockHint);
    }

    // Binding Topik-Subjek: pilih topik => bersihkan multi-subject & kunci ke subject pemilik
    topicSelect.addEventListener('change', function() {
        const topicId = this.value;
        if (topicId && topicSubjectMap[topicId]) {
            lockedSubject = String(topicSubjectMap[topicId]);
            setSingleSelectedSubject(lockedSubject);
            subjectsSelect.style.opacity = '0.6';
            subjectsSelect.style.borderColor = 'var(--brand-color)';
        } else {
            lockedSubject = null;
            subjectsSelect.style.opacity = '';
            subjectsSelect.style.borderColor = '';
        }
        updateStockHint();
    });

    // Inspector group counter + live filter + bulk select visible + draft persistence across set add/delete reloads
    const grpCbs = document.querySelectorAll('.tc-grp-cb');
    const grpCountEl = document.getElementById('grpSelectedCount');
    const grpForm = document.getElementById('testGroupsForm');
    const grpDraftNotice = document.getElementById('grpDraftNotice');
    const totalGrps = grpCbs.length;
    const draftKey = 'cbt_test_config_groups_draft_' + <?= (int) $test->id ?>;
    const serverSavedIds = Array.from(grpCbs).filter(cb => cb.checked).map(cb => String(cb.value)).sort();

    function getCheckedGroupIds() {
        return Array.from(grpCbs).filter(cb => cb.checked).map(cb => String(cb.value)).sort();
    }

    function arraysEqual(a, b) {
        if (a.length !== b.length) return false;
        for (let i = 0; i < a.length; i++) {
            if (a[i] !== b[i]) return false;
        }
        return true;
    }

    function syncGroupDraft(saveToStorage) {
        const current = getCheckedGroupIds();
        const isDirty = !arraysEqual(current, serverSavedIds);
        if (grpDraftNotice) {
            grpDraftNotice.classList.toggle('d-none', !isDirty);
        }
        if (saveToStorage) {
            try {
                if (isDirty) {
                    sessionStorage.setItem(draftKey, JSON.stringify(current));
                } else {
                    sessionStorage.removeItem(draftKey);
                }
            } catch (e) {}
        }
    }

    function updateGrpCount() {
        if (!grpCountEl) return;
        let checked = 0;
        let students = 0;
        grpCbs.forEach(cb => {
            if (cb.checked) {
                checked++;
                students += parseInt(cb.dataset.students || '0', 10) || 0;
            }
        });
        grpCountEl.textContent = `${checked} / ${totalGrps} · ${students} siswa`;
    }

    // Pulihkan pilihan grup yang belum disimpan bila halaman reload setelah tambah/hapus set soal
    try {
        const rawDraft = sessionStorage.getItem(draftKey);
        if (rawDraft) {
            const draftIds = JSON.parse(rawDraft);
            if (Array.isArray(draftIds)) {
                const draftSet = new Set(draftIds.map(String));
                grpCbs.forEach(cb => {
                    cb.checked = draftSet.has(String(cb.value));
                });
                updateGrpCount();
                syncGroupDraft(false);
            }
        }
    } catch (e) {}

    grpCbs.forEach(cb => cb.addEventListener('change', function() {
        updateGrpCount();
        syncGroupDraft(true);
    }));

    if (grpForm) {
        grpForm.addEventListener('submit', function() {
            try { sessionStorage.removeItem(draftKey); } catch (e) {}
        });
    }

    const btnSelectVisible = document.getElementById('btnGrpSelectVisible');
    const btnClearVisible  = document.getElementById('btnGrpClearVisible');
    function setVisibleGroupsChecked(checked) {
        document.querySelectorAll('.tc-grp-item').forEach(item => {
            if (item.hidden) return;
            const cb = item.querySelector('.tc-grp-cb');
            if (cb) cb.checked = checked;
        });
        updateGrpCount();
        syncGroupDraft(true);
    }
    if (btnSelectVisible) btnSelectVisible.addEventListener('click', () => setVisibleGroupsChecked(true));
    if (btnClearVisible)  btnClearVisible.addEventListener('click', () => setVisibleGroupsChecked(false));

    const grpFilter = document.getElementById('grpFilterInput');
    const grpEmpty  = document.getElementById('grpFilterEmpty');
    if (grpFilter) {
        grpFilter.addEventListener('input', function() {
            const q = this.value.trim().toLowerCase();
            let visible = 0;
            document.querySelectorAll('.tc-grp-item').forEach(item => {
                const match = !q || (item.dataset.groupName || '').includes(q);
                item.hidden = !match;
                if (match) visible++;
            });
            if (grpEmpty) grpEmpty.classList.toggle('d-none', visible > 0);
        });
    }
    updateStockHint();
});
</script>
<?= $this->endSection() ?>
