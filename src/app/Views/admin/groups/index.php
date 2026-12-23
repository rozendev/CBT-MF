<?= $this->extend('layouts/admin') ?>

<?= $this->section('page_title') ?>Manajemen Grup<?= $this->endSection() ?>

<?= $this->section('styles') ?>
<style>
    /* ════════════════════════════════════════════════════════════
       GROUPS — scoped tokens
       Spacing: 4 · 8 · 12 · 16 · 24 · 32 · Radius: 4 · 8 · surface · pill
       ════════════════════════════════════════════════════════════ */
    .gr {
        --s-1: 4px; --s-2: 8px; --s-3: 12px; --s-4: 16px; --s-5: 24px; --s-6: 32px;
        --gr-r: var(--radius-lg, 20px);
        --gr-ctl-r: 8px;
        --gr-micro-r: 4px;
        --gr-ctl-h: 36px;
        --gr-shadow:
            0 0 0 1px var(--border-color),
            0 1px 2px rgba(16, 24, 40, 0.05),
            0 12px 32px -20px rgba(16, 24, 40, 0.18);
    }
    [data-theme="dark"] .gr {
        --gr-shadow:
            0 0 0 1px var(--border-color),
            inset 0 1px 0 rgba(255, 255, 255, 0.04);
    }

    .gr-surface {
        background: var(--bg-surface);
        border-radius: var(--gr-r);
        box-shadow: var(--gr-shadow);
        overflow: clip;
    }
    [data-theme="dark"] .gr-surface { background: var(--bg-raised); }

    .gr-head {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: var(--s-3);
        flex-wrap: wrap;
        min-height: 60px;
        padding: var(--s-3) var(--s-5);
        border-bottom: 1px solid var(--border-color);
    }
    .gr-title {
        display: flex;
        align-items: baseline;
        gap: var(--s-2);
        margin: 0;
        font-size: 1rem;
        font-weight: 700;
        line-height: 1.25;
        letter-spacing: -0.01em;
        color: var(--text-primary);
        text-wrap: balance;
    }
    .gr-count {
        font-family: var(--mono);
        font-variant-numeric: tabular-nums;
        font-size: 0.8125rem;
        font-weight: 500;
        color: var(--text-tertiary);
    }

    .gr-table { margin: 0; }
    .gr-table thead th {
        padding: 10px var(--s-4);
        font-size: 0.6875rem;
        letter-spacing: 0.06em;
        background: var(--bg-raised) !important;
    }
    [data-theme="dark"] .gr-table thead th { background: var(--bg-soft) !important; }
    .gr-table td { padding: 10px var(--s-4); }
    .gr-table th:first-child, .gr-table td:first-child { padding-left: var(--s-5); }
    .gr-table th:last-child, .gr-table td:last-child { padding-right: var(--s-5); }

    .gr-item { display: flex; align-items: center; gap: var(--s-3); min-width: 0; }
    .gr-icon {
        width: 32px;
        height: 32px;
        border-radius: var(--gr-ctl-r);
        background: var(--bg-soft);
        border: 1px solid var(--border-color);
        display: inline-grid;
        place-items: center;
        color: var(--text-secondary);
        font-size: 0.9375rem;
        line-height: 1;
        flex: 0 0 auto;
    }
    .gr-name {
        font-size: 0.875rem;
        font-weight: 600;
        line-height: 1.3;
        color: var(--text-primary);
    }
    .gr-id {
        font-family: var(--mono);
        font-variant-numeric: tabular-nums;
        font-size: 0.75rem;
        line-height: 1.35;
        color: var(--text-tertiary);
        margin-top: 2px;
    }
    .gr-desc {
        font-size: 0.8125rem;
        line-height: 1.45;
        color: var(--text-secondary);
        max-width: 40ch;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }

    .gr-member-pill {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        height: 24px;
        padding-inline: 10px 12px;
        border: 1px solid var(--border-color);
        border-radius: 9999px;
        background: var(--bg-soft);
        font-size: 0.75rem;
        font-weight: 600;
        line-height: 1;
        color: var(--text-secondary);
        white-space: nowrap;
    }
    .gr-member-pill i { font-size: 0.75rem; color: var(--text-tertiary); line-height: 1; }
    .gr-member-pill .num {
        font-family: var(--mono);
        font-variant-numeric: tabular-nums;
        color: var(--text-primary);
    }

    /* Status: sinyal semantik saja */
    .st {
        display: inline-flex;
        align-items: center;
        gap: var(--s-2);
        font-size: 0.8125rem;
        font-weight: 500;
        line-height: 1.3;
        white-space: nowrap;
    }
    .st-dot { width: 6px; height: 6px; border-radius: 50%; flex: 0 0 auto; }
    .st.ok { color: var(--text-primary); }
    .st.ok .st-dot { background: var(--ok); box-shadow: 0 0 0 3px var(--ok-soft); }
    .st.off { color: var(--text-tertiary); }
    .st.off .st-dot { background: var(--border-strong); }

    /* Aksi baris: tombol ikon 32x32 netral */
    .row-actions { display: inline-flex; align-items: center; justify-content: flex-end; gap: 2px; }
    .icon-btn {
        width: 32px;
        height: 32px;
        display: inline-grid;
        place-items: center;
        padding: 0;
        border: 1px solid transparent;
        border-radius: var(--gr-ctl-r);
        background: transparent;
        color: var(--text-tertiary);
        font-size: 0.9375rem;
        line-height: 1;
        text-decoration: none;
        cursor: pointer;
        transition: color 0.15s var(--ease), background-color 0.15s var(--ease), border-color 0.15s var(--ease);
    }
    .icon-btn:hover { color: var(--text-primary); background: var(--bg-soft); }
    .icon-btn:focus-visible { outline: 2px solid var(--brand-ring); outline-offset: 1px; }
    .icon-btn.is-danger:hover { color: var(--danger); background: var(--danger-soft); }

    /* Footer & pagination */
    .gr-foot {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: var(--s-3);
        flex-wrap: wrap;
        padding: var(--s-3) var(--s-5);
        border-top: 1px solid var(--border-color);
    }
    .gr-foot .range {
        font-family: var(--mono);
        font-variant-numeric: tabular-nums;
        font-size: 0.75rem;
        color: var(--text-tertiary);
    }
    .gr-foot .pagination { margin: 0; }
    .gr-foot .page-link {
        font-variant-numeric: tabular-nums;
        min-width: 32px;
        text-align: center;
        border-radius: var(--gr-ctl-r) !important;
    }

    /* Delete modal */
    .gr-modal-content {
        border-radius: var(--gr-r);
        overflow: clip;
        border: 1px solid var(--border-color);
        background: var(--bg-surface);
    }
    [data-theme="dark"] .gr-modal-content { background: var(--bg-raised); }
    .gr-modal-sub {
        font-size: 0.8125rem;
        line-height: 1.5;
        color: var(--text-secondary);
        max-width: 44ch;
        margin-inline: auto;
        text-wrap: pretty;
    }
    .gr-modal-foot .btn {
        height: var(--gr-ctl-h);
        display: inline-flex;
        align-items: center;
        padding-inline: var(--s-4);
        border-radius: var(--gr-ctl-r);
        font-size: 0.875rem;
    }

    @media (max-width: 767.98px) {
        .gr-head, .gr-foot { padding-inline: var(--s-4); }
        .gr-table th:first-child, .gr-table td:first-child { padding-left: var(--s-4); }
        .gr-table th:last-child, .gr-table td:last-child { padding-right: var(--s-4); }
    }
    @media (prefers-reduced-motion: reduce) {
        .icon-btn { transition: none; }
    }
</style>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<?php
$totalGroups = $pager ? (int) $pager->getTotal() : count($groups);
$fmtNum      = static fn ($n): string => number_format((int) $n, 0, ',', '.');
?>
<div class="gr">

<!-- Page Head -->
<div class="page-head rise">
    <div>
        <div class="eyebrow">Organisasi Peserta</div>
        <h1>Manajemen Grup</h1>
        <p class="sub">Kelompokkan siswa ke dalam kelas atau rombel untuk penugasan ujian dan laporan.</p>
    </div>
    <div class="actions">
        <a href="<?= base_url('/admin/groups/create') ?>" class="btn btn-accent btn-sm">
            <i class="bi bi-plus-circle me-1" aria-hidden="true"></i> Tambah Grup
        </a>
    </div>
</div>

<!-- Daftar Grup -->
<section class="gr-surface rise" style="--d:80ms" aria-labelledby="groupsListTitle">
    <header class="gr-head">
        <h2 class="gr-title" id="groupsListTitle">
            Daftar Grup
            <span class="gr-count"><?= $fmtNum($totalGroups) ?></span>
        </h2>
    </header>

    <div class="table-responsive" style="border-radius: 0;">
        <table class="table table-hover align-middle gr-table">
            <thead>
                <tr>
                    <th scope="col">Nama Grup</th>
                    <th scope="col">Deskripsi</th>
                    <th scope="col">Jumlah Anggota</th>
                    <th scope="col">Status</th>
                    <th scope="col" class="text-end">Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($groups)): ?>
                    <tr>
                        <td colspan="5">
                            <div class="empty">
                                <div class="empty-icon"><i class="bi bi-collection" aria-hidden="true"></i></div>
                                <h6>Belum ada grup</h6>
                                <p>Buat grup pertama — misalnya kelas atau rombel — untuk menata peserta ujian.</p>
                            </div>
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($groups as $group): ?>
                        <tr>
                            <td>
                                <div class="gr-item">
                                    <div class="gr-icon" aria-hidden="true">
                                        <i class="bi bi-collection"></i>
                                    </div>
                                    <div style="min-width: 0;">
                                        <div class="gr-name"><?= esc($group->name) ?></div>
                                        <div class="gr-id">#<?= (int) $group->id ?></div>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <div class="gr-desc" title="<?= esc($group->description ?? '', 'attr') ?>">
                                    <?= esc(!empty($group->description) ? $group->description : '—') ?>
                                </div>
                            </td>
                            <td>
                                <span class="gr-member-pill">
                                    <i class="bi bi-people" aria-hidden="true"></i>
                                    <span class="num"><?= $fmtNum($group->member_count) ?></span>
                                </span>
                            </td>
                            <td>
                                <?php if ($group->is_active): ?>
                                    <span class="st ok"><span class="st-dot" aria-hidden="true"></span> Aktif</span>
                                <?php else: ?>
                                    <span class="st off"><span class="st-dot" aria-hidden="true"></span> Nonaktif</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-end">
                                <div class="row-actions">
                                    <a href="<?= base_url('/admin/groups/edit/' . (int) $group->id) ?>"
                                       class="icon-btn"
                                       title="Edit"
                                       aria-label="Edit <?= esc($group->name, 'attr') ?>">
                                        <i class="bi bi-pencil" aria-hidden="true"></i>
                                    </a>
                                    <?php if ($group->id != 1): ?>
                                        <button type="button"
                                                class="icon-btn is-danger"
                                                title="Hapus"
                                                aria-label="Hapus <?= esc($group->name, 'attr') ?>"
                                                onclick="confirmDelete(<?= (int) $group->id ?>, '<?= esc(addslashes((string) $group->name)) ?>')">
                                            <i class="bi bi-trash" aria-hidden="true"></i>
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

    <?php if ($pager && $totalGroups > 0): ?>
        <?php
            $perPage = max(1, (int) $pager->getPerPage());
            $page    = max(1, (int) $pager->getCurrentPage());
            $from    = (($page - 1) * $perPage) + 1;
            $to      = min($totalGroups, $from + count($groups) - 1);
        ?>
        <footer class="gr-foot">
            <span class="range"><?php if (count($groups) > 0): ?><?= $fmtNum($from) ?>–<?= $fmtNum($to) ?> dari <?= $fmtNum($totalGroups) ?><?php else: ?><?= $fmtNum($totalGroups) ?> grup<?php endif; ?></span>
            <?= $pager->links('default', 'bootstrap_pagination') ?>
        </footer>
    <?php endif; ?>
</section>

</div>

<!-- Delete Modal -->
<div class="modal fade" id="deleteModal" tabindex="-1" aria-labelledby="deleteGroupModalTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content gr-modal-content">
            <div class="modal-header border-0 pb-0">
                <h5 class="modal-title fw-bold text-danger" id="deleteGroupModalTitle">
                    <i class="bi bi-exclamation-triangle-fill me-2" aria-hidden="true"></i>Konfirmasi Hapus
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body py-4 text-center">
                <p class="mb-0">Apakah Anda yakin ingin menghapus grup<br><strong id="deleteGroupName" class="fs-5 mt-2 d-block"></strong></p>
                <p class="gr-modal-sub mt-2 mb-0">Semua data yang terkait dengan grup ini (termasuk akses ujian) akan terpengaruh.</p>
            </div>
            <div class="modal-footer border-0 pt-0 justify-content-center gr-modal-foot">
                <button type="button" class="btn btn-ghost" data-bs-dismiss="modal">Batal</button>
                <form id="deleteForm" method="POST" class="d-inline">
                    <?= csrf_field() ?>
                    <input type="hidden" name="_method" value="DELETE">
                    <button type="submit" class="btn btn-danger">Ya, Hapus</button>
                </form>
            </div>
        </div>
    </div>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
    function confirmDelete(id, name) {
        document.getElementById('deleteGroupName').textContent = name;
        document.getElementById('deleteForm').action = '<?= base_url('/admin/groups/delete/') ?>' + id;
        new bootstrap.Modal(document.getElementById('deleteModal')).show();
    }
</script>
<?= $this->endSection() ?>
