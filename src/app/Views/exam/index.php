<?= $this->extend('layouts/exam') ?>

<?= $this->section('page_title') ?>Daftar Ujian<?= $this->endSection() ?>

<?= $this->section('styles') ?>
<style>
    .exlist {
        --s-1: 4px; --s-2: 8px; --s-3: 12px; --s-4: 16px; --s-5: 24px; --s-6: 32px; --s-7: 48px;
        --ex-r: calc(var(--custom-radius, 12px) + 4px);
        --ex-foot-p: 6px;
        --ex-ctl-r: max(8px, calc(var(--ex-r) - var(--ex-foot-p)));
        --ex-ink: var(--text-primary, var(--color-text, #131517));
        --ex-ink-2: var(--text-secondary, #5c626a);
        --ex-ink-3: var(--color-text-muted, #8a9099);
        --ex-line: var(--border-color, #e6e8ea);
        --ex-line-strong: var(--border-strong, #d7dade);
        --ex-soft: var(--bg-body, var(--color-background, #f3f4f6));
        --ex-surface: var(--bg-surface, var(--color-surface, #ffffff));
        --ex-shadow: 0 0 0 1px var(--ex-line), 0 1px 2px rgba(16, 24, 40, 0.05), 0 12px 28px -20px rgba(16, 24, 40, 0.20);
        --ex-ease: cubic-bezier(0.16, 1, 0.3, 1);
        max-width: 1040px;
        margin: var(--s-4) auto var(--s-6);
    }
    .exlist .num { font-variant-numeric: tabular-nums; }
    .exlist-head { margin-bottom: var(--s-5); }
    .exlist-title {
        font-size: clamp(1.375rem, 1.1rem + 1vw, 1.75rem);
        font-weight: 700;
        line-height: 1.15;
        letter-spacing: -0.02em;
        color: var(--ex-ink);
        margin: 0 0 var(--s-1);
        text-wrap: balance;
    }
    .exlist-sub {
        font-size: 0.9375rem;
        line-height: 1.55;
        color: var(--ex-ink-2);
        margin: 0;
        max-width: 60ch;
        text-wrap: pretty;
    }
    .exlist-grid {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(min(100%, 320px), 1fr));
        gap: var(--s-4);
    }
    .exlist-card {
        display: flex;
        flex-direction: column;
        background: var(--ex-surface);
        border-radius: var(--ex-r);
        box-shadow: var(--ex-shadow);
        overflow: clip;
        transition: box-shadow 0.2s var(--ex-ease);
    }
    .exlist-card:hover {
        box-shadow: 0 0 0 1px var(--ex-line-strong), 0 1px 2px rgba(16, 24, 40, 0.06), 0 16px 32px -20px rgba(16, 24, 40, 0.26);
    }
    @supports (grid-template-rows: subgrid) {
        .exlist-card { display: grid; grid-template-rows: subgrid; grid-row: span 3; row-gap: 0; }
    }
    .exlist-card-head {
        display: flex;
        align-items: flex-start;
        justify-content: space-between;
        gap: var(--s-3);
        padding: var(--s-5) var(--s-5) 0;
    }
    .exlist-card-title {
        font-size: 1.0625rem;
        font-weight: 700;
        line-height: 1.25;
        letter-spacing: -0.01em;
        color: var(--ex-ink);
        margin: 0;
        text-wrap: balance;
    }
    .exlist-dur {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        font-size: 0.8125rem;
        font-weight: 600;
        color: var(--ex-ink-2);
        white-space: nowrap;
        font-variant-numeric: tabular-nums;
    }
    .exlist-card-body {
        padding: var(--s-2) var(--s-5) var(--s-5);
    }
    .exlist-desc {
        font-size: 0.875rem;
        line-height: 1.55;
        color: var(--ex-ink-2);
        margin: 0;
        max-width: 65ch;
        text-wrap: pretty;
    }
    .exlist-card-foot {
        align-self: end;
        padding: var(--ex-foot-p);
        border-top: 1px solid var(--ex-line);
        background: var(--ex-soft);
        margin-top: auto;
    }
    @supports (grid-template-rows: subgrid) { .exlist-card-foot { margin-top: 0; } }
    .exlist-btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: var(--s-2);
        width: 100%;
        height: 44px;
        padding-inline: var(--s-4);
        border-radius: var(--ex-ctl-r);
        background: var(--color-primary, #0e8a6b);
        color: #ffffff;
        font-size: 0.9375rem;
        font-weight: 600;
        line-height: 1;
        text-decoration: none;
        transition: background-color 0.15s var(--ex-ease);
    }
    .exlist-btn:hover { background: var(--color-primary-dark, #0b7259); color: #ffffff; }
    .exlist-btn .bi-play-fill { transform: translateX(1px); }
    .exlist-empty {
        display: grid;
        justify-items: center;
        gap: var(--s-2);
        text-align: center;
        padding: var(--s-7) var(--s-5);
        background: var(--ex-surface);
        border-radius: var(--ex-r);
        box-shadow: var(--ex-shadow);
    }
    .exlist-empty-icon {
        width: 56px;
        height: 56px;
        display: grid;
        place-items: center;
        border-radius: max(6px, calc(var(--ex-r) - 4px));
        background: var(--ex-soft);
        color: var(--ex-ink-3);
        font-size: 1.5rem;
    }
</style>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<div class="exlist">
    <div class="exlist-head">
        <h1 class="exlist-title"><i class="bi bi-card-checklist me-2" style="color: var(--color-primary, #0e8a6b);" aria-hidden="true"></i>Daftar Ujian Tersedia</h1>
        <p class="exlist-sub">Pilih ujian yang ingin Anda kerjakan.</p>
    </div>

    <?php if (!empty($tests)): ?>
        <div class="exlist-grid">
            <?php foreach ($tests as $test): ?>
            <article class="exlist-card">
                <div class="exlist-card-head">
                    <h2 class="exlist-card-title"><?= esc($test->name) ?></h2>
                    <span class="exlist-dur num">
                        <i class="bi bi-clock" aria-hidden="true"></i>
                        <?= (int) $test->duration_minutes > 0 ? (int) $test->duration_minutes . ' menit' : 'Tanpa batas' ?>
                    </span>
                </div>
                <div class="exlist-card-body">
                    <p class="exlist-desc"><?= !empty($test->description) ? esc($test->description) : 'Tidak ada deskripsi tambahan.' ?></p>
                </div>
                <div class="exlist-card-foot">
                    <a href="<?= base_url('/student/exam/prepare/' . $test->id) ?>" class="exlist-btn">
                        <i class="bi bi-play-fill" aria-hidden="true"></i> Mulai Ujian
                    </a>
                </div>
            </article>
            <?php endforeach; ?>
        </div>
    <?php else: ?>
        <div class="exlist-empty">
            <div class="exlist-empty-icon"><i class="bi bi-inbox" aria-hidden="true"></i></div>
            <p class="mb-0" style="color: var(--ex-ink-2);">Belum ada ujian yang tersedia saat ini.</p>
        </div>
    <?php endif; ?>
</div>
<?= $this->endSection() ?>
