<?= $this->extend($layout ?? 'layouts/admin') ?>
<?php
$suspendBase = rtrim((string) ($suspendBasePath ?? '/admin/suspend'), '/');
$showIpBlockSection = ($canUnblockIp ?? true);
?>

<?= $this->section('page_title') ?>Suspend & Blokir<?= $this->endSection() ?>

<?= $this->section('styles') ?>
<style>
    /* ════════════════════════════════════════════════════════════
       SUSPEND & BLOKIR — scoped tokens
       Spacing: 4 · 8 · 12 · 16 · 24 · 32
       Radius: micro 4px · control 8px · surface --sp-r · pill
       ════════════════════════════════════════════════════════════ */
    .sp {
        --s-1: 4px;  --s-2: 8px;  --s-3: 12px; --s-4: 16px; --s-5: 24px; --s-6: 32px;
        --sp-r: var(--radius-lg, 20px);
        --sp-ctl-r: 8px;
        --sp-ctl-h: 36px;
        --sp-shadow:
            0 0 0 1px var(--border-color),
            0 1px 2px rgba(16, 24, 40, 0.05),
            0 12px 32px -20px rgba(16, 24, 40, 0.18);
    }
    [data-theme="dark"] .sp {
        --sp-shadow:
            0 0 0 1px var(--border-color),
            inset 0 1px 0 rgba(255, 255, 255, 0.04);
    }

    .sp-surface {
        background: var(--bg-surface);
        border-radius: var(--sp-r);
        box-shadow: var(--sp-shadow);
        overflow: clip;
    }
    [data-theme="dark"] .sp-surface { background: var(--bg-raised); }

    .sp-mono { font-family: var(--mono); font-variant-numeric: tabular-nums; }

    /* ── Toolbar konsentris ─────────────────────────────── */
    .sp-toolbar {
        --tb-p: var(--s-3);
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: var(--s-3);
        flex-wrap: wrap;
        padding: var(--tb-p);
        margin-bottom: var(--s-5);
    }
    .sp-bulk-bar { display: flex; align-items: center; gap: var(--s-2); flex-wrap: wrap; }
    .sp-bulk-bar .form-select {
        height: var(--sp-ctl-h);
        padding: 0 var(--s-6) 0 var(--s-3);
        border-radius: max(0px, calc(var(--sp-r) - var(--tb-p)));
        font-size: 0.8125rem;
        font-weight: 600;
        width: auto;
        background-color: var(--bg-raised);
        border-color: var(--border-color);
    }
    [data-theme="dark"] .sp-bulk-bar .form-select { background-color: var(--bg-body); }
    .sp-bulk-bar .btn {
        height: var(--sp-ctl-h);
        border-radius: max(0px, calc(var(--sp-r) - var(--tb-p)));
        display: inline-flex;
        align-items: center;
        gap: var(--s-2);
        padding-inline: var(--s-3);
        font-size: 0.8125rem;
    }

    .sp-search { display: flex; align-items: center; gap: var(--s-2); flex: 1 1 280px; justify-content: flex-end; }
    .sp-search-field { position: relative; flex: 0 1 320px; min-width: 0; }
    .sp-search-field i {
        position: absolute;
        left: var(--s-3);
        top: 50%;
        transform: translateY(-50%);
        font-size: 0.875rem;
        line-height: 1;
        color: var(--text-tertiary);
        pointer-events: none;
    }
    .sp-search-field .form-control {
        height: var(--sp-ctl-h);
        padding: 0 var(--s-3) 0 calc(var(--s-3) + 14px + var(--s-2));
        border-radius: max(0px, calc(var(--sp-r) - var(--tb-p)));
        font-size: 0.875rem;
        background: var(--bg-raised);
        border-color: var(--border-color);
    }
    [data-theme="dark"] .sp-search-field .form-control { background: var(--bg-body); }
    .sp-search .btn {
        height: var(--sp-ctl-h);
        border-radius: max(0px, calc(var(--sp-r) - var(--tb-p)));
        display: inline-flex;
        align-items: center;
        gap: var(--s-1);
        padding-inline: var(--s-3);
        font-size: 0.8125rem;
    }

    /* ── Header permukaan & tabel operasional kompak ───── */
    .sp-head {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: var(--s-3);
        flex-wrap: wrap;
        min-height: 60px;
        padding: var(--s-3) var(--s-5);
        border-bottom: 1px solid var(--border-color);
    }
    .sp-title {
        display: flex;
        align-items: baseline;
        gap: var(--s-2);
        margin: 0;
        font-size: 1rem;
        font-weight: 700;
        line-height: 1.25;
        color: var(--text-primary);
        text-wrap: balance;
    }
    .sp-count {
        font-family: var(--mono);
        font-variant-numeric: tabular-nums;
        font-size: 0.8125rem;
        font-weight: 500;
        color: var(--text-tertiary);
    }

    .sp-table { margin: 0; }
    .sp-table thead th {
        padding: 10px var(--s-4);
        font-size: 0.6875rem;
        letter-spacing: 0.06em;
        background: var(--bg-raised) !important;
    }
    [data-theme="dark"] .sp-table thead th { background: var(--bg-soft) !important; }
    .sp-table td { padding: 10px var(--s-4); }
    .sp-table th:first-child, .sp-table td:first-child { padding-left: var(--s-5); }
    .sp-table th:last-child, .sp-table td:last-child { padding-right: var(--s-5); }

    .sp-table .form-check-input { margin: 0; width: 16px; height: 16px; border-radius: 4px; cursor: pointer; }
    [data-theme="dark"] .sp-table .form-check-input:not(:checked) { background-color: var(--bg-body); border-color: var(--border-strong); }
    .sp-table tbody tr:has(.checkItem:checked) > * { background-color: var(--brand-softer) !important; }

    .danger-row > td { background: var(--danger-soft) !important; }
    .danger-row:hover > td { background: rgba(214, 69, 80, 0.16) !important; }

    .sp-who { display: flex; align-items: center; gap: var(--s-3); min-width: 0; }
    .sp-who .avatar-tile { width: 32px; height: 32px; border-radius: var(--sp-ctl-r); font-size: 0.8125rem; }
    .sp-who-name { font-size: 0.875rem; font-weight: 600; line-height: 1.3; color: var(--text-primary); }
    .sp-who-user { font-family: var(--mono); font-size: 0.75rem; line-height: 1.3; color: var(--text-tertiary); }

    /* Strike & counter badges: pill strictly for status/strike tags */
    .strike-chip {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        font-family: var(--mono);
        font-variant-numeric: tabular-nums;
        font-size: 0.75rem;
        font-weight: 600;
        padding: 3px var(--s-2);
        border-radius: 9999px;
        background: var(--danger-soft);
        color: var(--danger);
        white-space: nowrap;
    }
    .strike-chip.zero { background: var(--bg-soft); color: var(--text-tertiary); }

    .sp-tag {
        display: inline-flex;
        align-items: center;
        height: 24px;
        padding-inline: var(--s-2);
        border: 1px solid var(--border-color);
        border-radius: 4px;
        background: var(--bg-soft);
        font-family: var(--mono);
        font-variant-numeric: tabular-nums;
        font-size: 0.75rem;
        font-weight: 500;
        color: var(--text-secondary);
        white-space: nowrap;
    }

    /* Aksi baris: netral secara default, warna semantik muncul saat hover/intent */
    .sp-actions { display: inline-flex; align-items: center; justify-content: flex-end; gap: var(--s-1); flex-wrap: wrap; }
    .sp-act-btn {
        height: 30px;
        padding: 0 10px;
        display: inline-flex;
        align-items: center;
        gap: 5px;
        border: 1px solid var(--border-color);
        border-radius: var(--sp-ctl-r);
        background: transparent;
        color: var(--text-secondary);
        font-size: 0.75rem;
        font-weight: 600;
        line-height: 1;
        white-space: nowrap;
        cursor: pointer;
        transition: color 0.15s var(--ease), background-color 0.15s var(--ease), border-color 0.15s var(--ease);
    }
    .sp-act-btn:hover { color: var(--text-primary); background: var(--bg-soft); border-color: var(--border-strong); }
    .sp-act-btn:focus-visible { outline: 2px solid var(--brand-ring); outline-offset: 1px; }
    .sp-act-btn.is-danger:hover { color: var(--danger); background: var(--danger-soft); border-color: transparent; }
    .sp-act-btn.is-warn:hover { color: var(--warn); background: var(--warn-soft); border-color: transparent; }
    .sp-act-btn.is-ok { color: var(--ok); background: var(--ok-soft); border-color: color-mix(in srgb, var(--ok) 30%, transparent); }
    .sp-act-btn.is-ok:hover { color: #fff; background: var(--ok); border-color: var(--ok); }

    .sp-foot {
        display: flex;
        align-items: center;
        justify-content: center;
        padding: var(--s-3) var(--s-5);
        border-top: 1px solid var(--border-color);
    }
    .sp-foot .pagination { margin: 0; }
    .sp-foot .page-link {
        font-variant-numeric: tabular-nums;
        min-width: 32px;
        text-align: center;
        border-radius: var(--sp-ctl-r) !important;
    }

    .sp-ip-section { margin-top: var(--s-5); }
    .sp-empty-inline {
        padding: var(--s-5);
        font-size: 0.875rem;
        color: var(--text-tertiary);
        text-align: center;
    }

    /* Modal reset konsentris */
    .sp .modal-content { --m-r: 20px; --m-p: 20px; border-radius: var(--m-r); overflow: clip; }
    .sp .modal-header, .sp .modal-body, .sp .modal-footer { padding-inline: var(--m-p); }
    .sp .modal-body .sp-table th:first-child,
    .sp .modal-body .sp-table td:first-child { padding-left: var(--s-3); }
    .sp .modal-body .sp-table th:last-child,
    .sp .modal-body .sp-table td:last-child { padding-right: var(--s-3); }
    .sp .modal-footer { background: var(--bg-raised); border-top: 1px solid var(--border-color); }
    [data-theme="dark"] .sp .modal-footer { background: var(--bg-soft); }

    @media (max-width: 767.98px) {
        .sp-search { justify-content: stretch; }
        .sp-search-field { flex: 1 1 auto; }
        .sp-head, .sp-foot { padding-inline: var(--s-4); }
        .sp-table th:first-child, .sp-table td:first-child { padding-left: var(--s-4); }
        .sp-table th:last-child, .sp-table td:last-child { padding-right: var(--s-4); }
    }
</style>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<div class="sp">
<?php
$totalStudents = $pager ? (int) $pager->getTotal('users') : count($users);
$fmtNum = static fn ($n): string => number_format((int) $n, 0, ',', '.');
?>

<!-- Page Head -->
<div class="page-head rise">
    <div>
        <div class="eyebrow">Keamanan · Kontrol Akses</div>
        <h1>Manajemen Akses Siswa</h1>
        <p class="sub">
            <?php if (!empty($scopeGroupNames)): ?>
                Daftar siswa khusus ruang/grup <strong><?= esc(implode(', ', $scopeGroupNames)) ?></strong>. Anda dapat mem-ban, me-release, reset sesi login, atau reset strike pelanggaran siswa di ruang Anda.
            <?php else: ?>
                Daftar seluruh siswa terdaftar. Anda dapat mem-ban, me-release, atau mereset seluruh sesi ujian siswa.
            <?php endif; ?>
        </p>
    </div>
    <?php if (!empty($scopeGroupNames)): ?>
        <div class="actions">
            <span class="chip">
                <i class="bi bi-door-open text-primary" aria-hidden="true"></i>
                <span>Ruang: <?= esc(implode(', ', $scopeGroupNames)) ?></span>
            </span>
        </div>
    <?php endif; ?>
</div>

<!-- Toolbar: bulk action + search -->
<div class="sp-surface sp-toolbar rise" style="--d:60ms">
    <div class="sp-bulk-bar">
        <select id="bulkActionSelect" class="form-select form-select-sm" aria-label="Pilih aksi massal">
            <option value="">-- Aksi Massal --</option>
            <option value="ban">Ban (Suspend)</option>
            <option value="unban">Release (Unban)</option>
            <option value="reset_strikes">Reset Strike</option>
            <option value="reset_login">Reset Sesi Login</option>
        </select>
        <button type="button" class="btn btn-accent btn-sm" onclick="submitBulkAction()">
            <i class="bi bi-lightning-charge-fill" aria-hidden="true"></i> Terapkan
        </button>
    </div>

    <!-- Search Form -->
    <form action="<?= base_url($suspendBase) ?>" method="GET" class="sp-search m-0" role="search">
        <label class="sp-search-field mb-0">
            <span class="visually-hidden">Cari siswa</span>
            <i class="bi bi-search" aria-hidden="true"></i>
            <input type="text" name="search" class="form-control" placeholder="Cari nama/username..." value="<?= esc($search ?? '') ?>">
        </label>
        <button class="btn btn-ghost" type="submit">Cari</button>
        <?php if (!empty($search)): ?>
            <a href="<?= base_url($suspendBase) ?>" class="btn btn-link text-decoration-none" style="color: var(--text-secondary);" title="Reset Pencarian">Reset</a>
        <?php endif; ?>
    </form>
</div>

<!-- Main Table Surface -->
<form id="bulkForm" action="<?= base_url($suspendBase . '/bulk-action') ?>" method="POST">
    <?= csrf_field() ?>
    <input type="hidden" name="action" id="bulkActionHidden">

    <section class="sp-surface rise" style="--d:100ms" aria-labelledby="suspendUsersTitle">
        <header class="sp-head">
            <h2 class="sp-title" id="suspendUsersTitle">
                Daftar Siswa
                <span class="sp-count"><?= $fmtNum($totalStudents) ?></span>
            </h2>
            <?php if (!empty($search)): ?>
                <span class="chip ghost"><i class="bi bi-search" aria-hidden="true"></i> <?= esc($search) ?></span>
            <?php endif; ?>
        </header>

        <div class="table-responsive" style="border-radius: 0;">
            <table class="table table-hover align-middle sp-table">
                <thead>
                    <tr>
                        <th scope="col" style="width: 44px;"><input type="checkbox" id="checkAll" class="form-check-input" aria-label="Pilih semua siswa"></th>
                        <th scope="col" style="width: 48px;">No</th>
                        <th scope="col">Siswa</th>
                        <th scope="col">Status Akun</th>
                        <th scope="col">Ujian Aktif</th>
                        <th scope="col">Total Ujian</th>
                        <th scope="col">Total Strikes</th>
                        <th scope="col" class="text-end">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($users)): ?>
                    <tr>
                        <td colspan="8">
                            <div class="empty">
                                <div class="empty-icon"><i class="bi bi-person-slash" aria-hidden="true"></i></div>
                                <h6>Belum ada siswa terdaftar</h6>
                                <p>Data siswa muncul di sini setelah akun dibuat atau diimpor melalui menu Pengguna.</p>
                            </div>
                        </td>
                    </tr>
                    <?php else: ?>
                        <?php $no = 1 + (int)($pager->getCurrentPage('users') - 1) * $pager->getPerPage('users'); foreach ($users as $u): ?>
                        <tr class="<?= !$u->is_active ? 'danger-row' : '' ?>">
                            <td><input type="checkbox" name="user_ids[]" value="<?= $u->id ?>" class="form-check-input checkItem" aria-label="Pilih <?= esc($u->username) ?>"></td>
                            <td class="sp-mono" style="color: var(--text-tertiary); font-size: 0.8125rem;"><?= $no++ ?></td>
                            <td>
                                <div class="sp-who">
                                    <div class="avatar-tile ink"><?= esc(strtoupper(substr($u->firstname, 0, 1))) ?></div>
                                    <div class="min-w-0">
                                        <div class="sp-who-name text-truncate"><?= esc($u->firstname . ' ' . $u->lastname) ?></div>
                                        <div class="sp-who-user">@<?= esc($u->username) ?></div>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <?php if ($u->is_active): ?>
                                    <span class="chip ok"><span class="dot breathe" aria-hidden="true"></span> Aktif</span>
                                <?php else: ?>
                                    <span class="chip danger"><i class="bi bi-slash-circle" aria-hidden="true"></i> Banned</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($u->active_attempts > 0): ?>
                                    <span class="chip warn sp-mono"><i class="bi bi-broadcast" aria-hidden="true"></i> <?= (int) $u->active_attempts ?> sesi</span>
                                <?php else: ?>
                                    <span class="row-meta">—</span>
                                <?php endif; ?>
                            </td>
                            <td><span class="sp-tag"><?= (int) $u->total_attempts ?></span></td>
                            <td>
                                <?php if ($u->total_strikes > 0): ?>
                                    <span class="strike-chip"><i class="bi bi-flag-fill" aria-hidden="true"></i> <?= (int) $u->total_strikes ?> strike</span>
                                <?php else: ?>
                                    <span class="strike-chip zero">0</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-end">
                                <div class="sp-actions">
                                    <?php if ($u->is_active): ?>
                                        <button type="button" onclick="singleAction('<?= base_url($suspendBase . '/ban/' . $u->id) ?>', 'Konfirmasi', 'BAN user <?= esc(addslashes($u->username)) ?>? User tidak akan bisa login.', 'Ya, Ban', '--danger')" class="sp-act-btn is-danger" title="Ban Akun">
                                            <i class="bi bi-ban" aria-hidden="true"></i> Ban
                                        </button>

                                        <button type="button" onclick="singleAction('<?= base_url($suspendBase . '/reset-login/' . $u->id) ?>', 'Konfirmasi Reset Sesi', 'Hapus sesi login <?= esc(addslashes($u->username)) ?>?', 'Ya, Reset', '--brand-color')" class="sp-act-btn" title="Reset Sesi Login (Multi-Login)">
                                            <i class="bi bi-box-arrow-right" aria-hidden="true"></i> Reset Sesi
                                        </button>
                                    <?php else: ?>
                                        <button type="button" onclick="singleAction('<?= base_url($suspendBase . '/release/' . $u->id) ?>', 'Konfirmasi', 'RELEASE user <?= esc(addslashes($u->username)) ?>?', 'Ya, Release', '--ok')" class="sp-act-btn is-ok" title="Lepas Ban">
                                            <i class="bi bi-unlock-fill" aria-hidden="true"></i> Release
                                        </button>
                                    <?php endif; ?>

                                    <?php if ($u->total_strikes > 0): ?>
                                        <button type="button" onclick="singleAction('<?= base_url($suspendBase . '/reset-strikes/' . $u->id) ?>', 'Konfirmasi Reset Strike', 'Reset seluruh strike pelanggaran <?= esc(addslashes($u->username)) ?> tanpa menghapus jawaban?', 'Ya, Reset Strike', '--warn')" class="sp-act-btn is-warn" title="Reset Strike Pelanggaran">
                                            <i class="bi bi-flag" aria-hidden="true"></i> Reset Strike
                                        </button>
                                    <?php endif; ?>

                                    <?php if ($u->total_attempts > 0): ?>
                                        <button type="button" class="sp-act-btn is-danger" onclick="showResetModal(<?= $u->id ?>, '<?= esc($u->username) ?>')" title="Kelola & Reset Ujian">
                                            <i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i> Reset Ujian
                                        </button>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <footer class="sp-foot">
            <?= $pager->links('users', 'bootstrap_pagination') ?>
        </footer>
    </section>
</form>

<!-- IP Rate Limit Blocks -->
<?php if ($showIpBlockSection): ?>
<section class="sp-surface sp-ip-section rise" style="--d:160ms" aria-labelledby="ipBlocksTitle">
    <header class="sp-head">
        <h2 class="sp-title" id="ipBlocksTitle">
            Blokir Login per-IP (Rate Limit)
            <span class="sp-count"><?= count($ipBlocks ?? []) ?></span>
        </h2>
        <?php if (!empty($ipBlocks)): ?>
            <form action="<?= base_url($suspendBase . '/unblock-ip') ?>" method="POST" class="m-0"
                  onsubmit="event.preventDefault(); const f = this; Swal.fire({title: 'Buka Semua Blokir IP?', text: 'Seluruh pembatasan percobaan login per-IP yang aktif saat ini akan direset.', icon: 'warning', showCancelButton: true, confirmButtonText: 'Ya, Buka Semua', cancelButtonText: 'Batal', confirmButtonColor: getTokenColor('--danger', '#d64550')}).then((r) => { if (r.isConfirmed) f.submit(); });">
                <?= csrf_field() ?>
                <input type="hidden" name="all" value="1">
                <button type="submit" class="btn btn-sm btn-danger-soft" style="border-radius: var(--sp-ctl-r);">
                    <i class="bi bi-unlock me-1" aria-hidden="true"></i> Unblock Semua
                </button>
            </form>
        <?php endif; ?>
    </header>

    <?php if (empty($ipBlocks)): ?>
        <div class="sp-empty-inline">Tidak ada IP dengan percobaan login aktif.</div>
    <?php else: ?>
        <div class="table-responsive" style="border-radius: 0;">
            <table class="table table-hover align-middle sp-table">
                <thead>
                    <tr>
                        <th scope="col">IP</th>
                        <th scope="col">Percobaan</th>
                        <th scope="col">Status</th>
                        <th scope="col" class="text-end">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($ipBlocks as $bip => $count): ?>
                    <tr>
                        <td><code class="sp-mono" style="font-size: 0.8125rem; color: var(--text-primary);"><?= esc($bip) ?></code></td>
                        <td class="sp-mono" style="font-size: 0.8125rem;"><?= esc($count) ?></td>
                        <td>
                            <?php if ($count > $ipBlockMax): ?>
                                <span class="chip danger sp-mono">Terblokir (&gt; <?= esc($ipBlockMax) ?>)</span>
                            <?php else: ?>
                                <span class="sp-tag">Aktif</span>
                            <?php endif; ?>
                        </td>
                        <td class="text-end">
                            <form action="<?= base_url($suspendBase . '/unblock-ip') ?>" method="POST" class="m-0 d-inline">
                                <?= csrf_field() ?>
                                <input type="hidden" name="ip" value="<?= esc($bip) ?>">
                                <button type="submit" class="sp-act-btn">Unblock</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
<?php endif; ?>

<!-- Modal Reset Ujian -->
<div class="modal fade" id="resetModal" tabindex="-1" aria-labelledby="resetModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-bold text-danger" id="resetModalLabel"><i class="bi bi-exclamation-triangle-fill me-2" aria-hidden="true"></i>Reset Progress Ujian</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p style="max-width: 65ch; text-wrap: pretty;">Pilih progress ujian dari user <strong id="resetUserName" class="sp-mono"></strong> yang ingin dihapus. Tindakan ini <b>tidak dapat dibatalkan</b>.</p>

                <div class="table-responsive" style="border: 1px solid var(--border-color); border-radius: var(--sp-ctl-r); overflow: clip;">
                    <table class="table table-hover align-middle sp-table">
                        <thead>
                            <tr>
                                <th scope="col">Nama Ujian</th>
                                <th scope="col">Status</th>
                                <th scope="col">Strikes</th>
                                <th scope="col">Skor</th>
                                <th scope="col">Waktu Mulai</th>
                                <th scope="col" style="width: 24%;">Aksi</th>
                            </tr>
                        </thead>
                        <tbody id="attemptsTableBody">
                            <tr><td colspan="6" class="py-3"><div class="cbt-skel-stack" role="status" aria-label="Memuat data"><span class="cbt-skel cbt-skel-line"></span><span class="cbt-skel cbt-skel-line" style="width:86%;"></span><span class="visually-hidden">Memuat data...</span></div></td></tr>
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="modal-footer d-flex justify-content-between">
                <form id="formResetAll" action="" method="POST" onsubmit="event.preventDefault(); confirmResetAll();">
                    <?= csrf_field() ?>
                    <button type="submit" class="btn btn-danger btn-sm fw-bold" style="border-radius: var(--sp-ctl-r);">
                        <i class="bi bi-trash-fill me-1" aria-hidden="true"></i> Hapus Semua Progress
                    </button>
                </form>
                <button type="button" class="btn btn-ghost btn-sm" data-bs-dismiss="modal" style="border-radius: var(--sp-ctl-r);">Tutup</button>
            </div>
        </div>
    </div>
</div>

</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
    function getTokenColor(tokenName, fallback) {
        if (!tokenName || !tokenName.startsWith('--')) return tokenName || fallback;
        return getComputedStyle(document.documentElement).getPropertyValue(tokenName).trim() || fallback;
    }

    function escHtml(str) {
        return String(str ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function singleAction(url, confirmTitle, confirmText, confirmBtnText, btnColorToken) {
        Swal.fire({
            title: confirmTitle,
            text: confirmText,
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: confirmBtnText,
            cancelButtonText: 'Batal',
            confirmButtonColor: getTokenColor(btnColorToken, '#0e8a6b')
        }).then((res) => {
            if (res.isConfirmed) {
                const form = document.createElement('form');
                form.method = 'POST';
                form.action = url;

                const csrfInput = document.createElement('input');
                csrfInput.type = 'hidden';
                csrfInput.name = '<?= csrf_token() ?>';
                csrfInput.value = '<?= csrf_hash() ?>';
                form.appendChild(csrfInput);

                document.body.appendChild(form);
                form.submit();
            }
        });
    }

    let currentUserId = null;
    let currentUsername = '';

    document.getElementById('checkAll')?.addEventListener('change', function() {
        const checkboxes = document.querySelectorAll('.checkItem');
        checkboxes.forEach(cb => cb.checked = this.checked);
    });

    function submitBulkAction() {
        const select = document.getElementById('bulkActionSelect').value;
        const checked = document.querySelectorAll('.checkItem:checked');

        if (!select) {
            Swal.fire('Peringatan', 'Silakan pilih aksi massal terlebih dahulu.', 'warning');
            return;
        }

        if (checked.length === 0) {
            Swal.fire('Peringatan', 'Pilih minimal satu siswa.', 'warning');
            return;
        }

        const actionText = document.querySelector('#bulkActionSelect option:checked').text;

        Swal.fire({
            title: 'Konfirmasi Aksi Massal',
            text: `Anda akan menerapkan aksi "${actionText}" pada ${checked.length} siswa. Lanjutkan?`,
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'Ya, Lanjutkan',
            cancelButtonText: 'Batal',
            confirmButtonColor: getTokenColor('--brand-color', '#0e8a6b')
        }).then((res) => {
            if (res.isConfirmed) {
                document.getElementById('bulkActionHidden').value = select;
                document.getElementById('bulkForm').submit();
            }
        });
    }

    function getStatusBadge(status) {
        switch(parseInt(status, 10)) {
            case 0: return '<span class="chip ghost">Dibuat</span>';
            case 1: return '<span class="chip info">Aktif</span>';
            case 2: return '<span class="chip warn">Paused</span>';
            case 3: return '<span class="chip ok">Selesai</span>';
            case 4: return '<span class="chip danger">Terkunci</span>';
            default: return '<span class="chip ghost">Unknown</span>';
        }
    }

    function showResetModal(userId, username) {
        currentUserId = userId;
        currentUsername = username;
        document.getElementById('resetUserName').textContent = '@' + username;
        document.getElementById('formResetAll').setAttribute('action', '<?= base_url($suspendBase . '/reset/') ?>' + userId);

        const tbody = document.getElementById('attemptsTableBody');
        tbody.innerHTML = '<tr><td colspan="6" class="py-3"><div class="cbt-skel-stack" role="status" aria-label="Memuat data"><span class="cbt-skel cbt-skel-line"></span><span class="cbt-skel cbt-skel-line" style="width:86%;"></span><span class="visually-hidden">Memuat data...</span></div></td></tr>';

        const modal = new bootstrap.Modal(document.getElementById('resetModal'));
        modal.show();

        fetchAttempts();
    }

    function fetchAttempts() {
        fetch('<?= base_url($suspendBase . '/user-attempts/') ?>' + currentUserId)
            .then(response => {
                if (!response.ok) throw new Error('Network response was not ok');
                return response.json();
            })
            .then(data => {
                const tbody = document.getElementById('attemptsTableBody');
                tbody.innerHTML = '';

                if (data.length === 0) {
                    tbody.innerHTML = '<tr><td colspan="6" class="text-center py-3 text-muted">Tidak ada progress ujian.</td></tr>';
                    return;
                }

                data.forEach(attempt => {
                    const strikes = parseInt(attempt.cheat_strikes || 0, 10);
                    const status = parseInt(attempt.status || 0, 10);
                    const canResetStrike = strikes > 0 || status === 2 || status === 4;
                    const tr = document.createElement('tr');
                    tr.innerHTML = `
                        <td class="fw-semibold">${escHtml(attempt.title)}</td>
                        <td>${getStatusBadge(attempt.status)}</td>
                        <td>${strikes > 0 ? `<span class="strike-chip"><i class="bi bi-flag-fill" aria-hidden="true"></i> ${strikes}</span>` : '<span class="strike-chip zero">0</span>'}</td>
                        <td class="sp-mono">${attempt.score !== null ? parseFloat(attempt.score).toFixed(2) : '-'}</td>
                        <td class="sp-mono small text-muted">${escHtml(attempt.started_at || '-')}</td>
                        <td>
                            <div class="d-flex gap-1">
                                ${canResetStrike ? `
                                <button type="button" class="sp-act-btn is-warn flex-fill justify-content-center" onclick="resetAttemptStrikes(${attempt.id})" title="Reset Strike &amp; Buka Pause">
                                    <i class="bi bi-flag" aria-hidden="true"></i> Reset Strike
                                </button>` : ''}
                                <button type="button" class="sp-act-btn is-danger flex-fill justify-content-center" onclick="deleteAttempt(${attempt.id})" title="Hapus Progress">
                                    <i class="bi bi-trash" aria-hidden="true"></i> Hapus
                                </button>
                            </div>
                        </td>
                    `;
                    tbody.appendChild(tr);
                });
            })
            .catch(error => {
                document.getElementById('attemptsTableBody').innerHTML = '<tr><td colspan="6" class="text-center py-3 text-danger">Gagal memuat data.</td></tr>';
            });
    }

    function resetAttemptStrikes(attemptId) {
        Swal.fire({
            title: 'Reset Strike Ujian Ini?',
            text: 'Strike pelanggaran akan diatur ulang ke 0 (dan sesi Paused dibuka kembali) tanpa menghapus jawaban siswa.',
            icon: 'question',
            showCancelButton: true,
            confirmButtonText: 'Ya, Reset Strike',
            cancelButtonText: 'Batal',
            confirmButtonColor: getTokenColor('--warn', '#b07d1f')
        }).then((result) => {
            if (result.isConfirmed) {
                const formData = new FormData();
                formData.append('<?= csrf_token() ?>', '<?= csrf_hash() ?>');

                fetch('<?= base_url($suspendBase . '/reset-attempt-strikes/') ?>' + attemptId, {
                    method: 'POST',
                    body: formData
                })
                .then(response => response.json())
                .then(res => {
                    if (res.status === 'success') {
                        Swal.fire({
                            title: 'Berhasil',
                            text: res.message,
                            icon: 'success',
                            toast: true,
                            position: 'top-end',
                            timer: 2000,
                            showConfirmButton: false
                        });
                        fetchAttempts();
                    } else {
                        Swal.fire('Gagal', res.message, 'error');
                    }
                })
                .catch(error => {
                    Swal.fire('Error', 'Terjadi kesalahan pada server.', 'error');
                });
            }
        });
    }

    function deleteAttempt(attemptId) {
        Swal.fire({
            title: 'Hapus Progress Ini?',
            text: 'Progress, jawaban, dan skor untuk ujian ini akan dihapus permanen!',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'Ya, Hapus',
            cancelButtonText: 'Batal',
            confirmButtonColor: getTokenColor('--danger', '#d64550')
        }).then((result) => {
            if (result.isConfirmed) {
                const formData = new FormData();
                formData.append('<?= csrf_token() ?>', '<?= csrf_hash() ?>');

                fetch('<?= base_url($suspendBase . '/reset-attempt/') ?>' + attemptId, {
                    method: 'POST',
                    body: formData
                })
                .then(response => response.json())
                .then(res => {
                    if (res.status === 'success') {
                        Swal.fire({
                            title: 'Berhasil',
                            text: res.message,
                            icon: 'success',
                            toast: true,
                            position: 'top-end',
                            timer: 2000,
                            showConfirmButton: false
                        });
                        fetchAttempts();
                    } else {
                        Swal.fire('Gagal', res.message, 'error');
                    }
                })
                .catch(error => {
                    Swal.fire('Error', 'Terjadi kesalahan pada server.', 'error');
                });
            }
        });
    }

    function confirmResetAll() {
        Swal.fire({
            title: 'Konfirmasi Reset Semua',
            text: 'RESET semua ujian ' + currentUsername + '? Semua skor dan jawaban akan DIHAPUS PERMANEN!',
            icon: 'error',
            showCancelButton: true,
            confirmButtonText: 'Ya, Hapus Permanen',
            cancelButtonText: 'Batal',
            confirmButtonColor: getTokenColor('--danger', '#d64550')
        }).then((res) => {
            if(res.isConfirmed) {
                document.getElementById('formResetAll').submit();
            }
        });
    }
</script>
<?= $this->endSection() ?>
