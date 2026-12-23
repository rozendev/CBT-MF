<?= $this->extend('layouts/admin') ?>

<?= $this->section('page_title') ?>Analisis Butir: <?= esc($test->name) ?><?= $this->endSection() ?>

<?= $this->section('styles') ?>
<style>
    /* layouts/admin tidak menyediakan aturan ini; tanpa x-cloak, blok yang
       kondisional sempat berkedip sebelum Alpine sempat jalan. */
    [x-cloak] { display: none !important; }

    .result-analysis {
        --s-1: 4px; --s-2: 8px; --s-3: 12px; --s-4: 16px; --s-5: 24px; --s-6: 32px;
        --ra-r: var(--radius-lg, 20px);
        --ra-ctl-r: 8px;
        --ra-inner-r: 10px;
        --ra-shadow:
            0 0 0 1px var(--border-color),
            0 1px 2px rgba(16, 24, 40, 0.05),
            0 12px 32px -20px rgba(16, 24, 40, 0.18);
    }
    [data-theme="dark"] .result-analysis {
        --ra-shadow: 0 0 0 1px var(--border-color), inset 0 1px 0 rgba(255, 255, 255, 0.04);
    }

    .ra-surface {
        background: var(--bg-surface);
        border-radius: var(--ra-r);
        box-shadow: var(--ra-shadow);
        overflow: clip;
    }
    [data-theme="dark"] .ra-surface { background: var(--bg-raised); }

    /* Hairline summary strip (menggantikan 4 kartu KPI terpisah) */
    .ra-strip {
        display: grid;
        grid-template-columns: repeat(4, minmax(0, 1fr));
        margin-bottom: var(--s-5);
    }
    .ra-stat {
        padding: var(--s-4) var(--s-5);
        display: grid;
        gap: var(--s-1);
    }
    .ra-stat + .ra-stat { border-left: 1px solid var(--border-color); }
    .ra-stat-label {
        font-family: var(--mono);
        font-size: 0.6875rem;
        font-weight: 600;
        letter-spacing: 0.06em;
        text-transform: uppercase;
        color: var(--text-tertiary);
        line-height: 1.3;
    }
    .ra-stat-val {
        font-family: var(--mono);
        font-variant-numeric: tabular-nums;
        font-size: 1.625rem;
        font-weight: 600;
        line-height: 1.15;
        letter-spacing: -0.02em;
        color: var(--text-primary);
    }
    .ra-stat-meta {
        font-size: 0.8125rem;
        line-height: 1.35;
        color: var(--text-secondary);
        font-variant-numeric: tabular-nums;
    }
    @media (max-width: 991.98px) {
        .ra-strip { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        .ra-stat:nth-child(3) { border-left: none; }
        .ra-stat:nth-child(n+3) { border-top: 1px solid var(--border-color); }
    }
    @media (max-width: 575.98px) {
        .ra-strip { grid-template-columns: minmax(0, 1fr); }
        .ra-stat { padding: var(--s-3) var(--s-4); }
        .ra-stat + .ra-stat { border-left: none; border-top: 1px solid var(--border-color); }
    }

    /* Notes */
    .ra-notes { display: grid; gap: var(--s-2); margin-bottom: var(--s-5); }
    .ra-note {
        display: flex;
        align-items: flex-start;
        gap: var(--s-2);
        padding: var(--s-3) var(--s-4);
        border-radius: 12px;
        background: var(--warn-soft);
        color: var(--warn);
        font-size: 0.8125rem;
        line-height: 1.45;
    }
    .ra-note.is-neutral {
        background: var(--bg-soft);
        color: var(--text-secondary);
        border: 1px solid var(--border-color);
    }

    /* Card header & filters */
    .ra-head {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: var(--s-3);
        flex-wrap: wrap;
        min-height: 60px;
        padding: var(--s-3) var(--s-5);
        border-bottom: 1px solid var(--border-color);
    }
    .ra-title {
        display: flex;
        align-items: center;
        gap: var(--s-2);
        margin: 0;
        font-size: 1rem;
        font-weight: 700;
        color: var(--text-primary);
    }
    .ra-filters {
        display: flex;
        align-items: center;
        gap: var(--s-2);
        flex-wrap: wrap;
    }
    .ra-select {
        height: 34px;
        padding: 0 var(--s-6) 0 var(--s-3);
        border-radius: var(--ra-ctl-r);
        font-size: 0.8125rem;
        width: auto;
        min-width: 11rem;
    }

    /* Table */
    .ra-table { margin: 0; }
    .ra-table thead th {
        padding: 10px var(--s-3);
        font-size: 0.6875rem;
        letter-spacing: 0.06em;
        background: var(--bg-raised) !important;
    }
    [data-theme="dark"] .ra-table thead th { background: var(--bg-soft) !important; }
    .ra-table td { padding: 10px var(--s-3); }
    .ra-table th:first-child, .ra-table td:first-child { padding-left: var(--s-5); }
    .ra-table th:last-child, .ra-table td:last-child { padding-right: var(--s-5); }

    .ra-num {
        font-family: var(--mono);
        font-variant-numeric: tabular-nums;
    }
    .ra-qtext {
        font-size: 0.875rem;
        line-height: 1.45;
        color: var(--text-primary);
        max-width: 48ch;
        text-wrap: pretty;
    }
    .ra-type-tag {
        display: inline-flex;
        align-items: center;
        height: 20px;
        padding-inline: 6px;
        margin-top: var(--s-1);
        border-radius: 4px;
        border: 1px solid var(--border-color);
        font-size: 0.72rem;
        font-weight: 500;
        color: var(--text-secondary);
    }
    .ra-metric-val {
        font-family: var(--mono);
        font-variant-numeric: tabular-nums;
        font-size: 0.875rem;
        font-weight: 600;
        line-height: 1.2;
    }
    .ra-metric-sub {
        font-size: 0.72rem;
        line-height: 1.3;
        color: var(--text-tertiary);
    }
    .ra-counts {
        font-family: var(--mono);
        font-variant-numeric: tabular-nums;
        font-size: 0.8125rem;
        white-space: nowrap;
    }
    .ra-reason {
        font-size: 0.75rem;
        line-height: 1.35;
        color: var(--text-secondary);
        margin-top: var(--s-1);
        max-width: 30ch;
    }

    /* Row semantic accent without harsh Bootstrap table-danger/warning */
    tr.ra-row-reject > td:first-child { box-shadow: inset 3px 0 0 var(--danger); }
    tr.ra-row-reject > td { background-color: rgba(214, 69, 80, 0.04) !important; }
    tr.ra-row-revise > td:first-child { box-shadow: inset 3px 0 0 var(--warn); }
    tr.ra-row-revise > td { background-color: rgba(176, 125, 31, 0.04) !important; }

    .ra-icon-btn {
        width: 32px;
        height: 32px;
        display: inline-grid;
        place-items: center;
        padding: 0;
        border: 1px solid var(--border-color);
        border-radius: var(--ra-ctl-r);
        background: transparent;
        color: var(--text-secondary);
        font-size: 0.875rem;
        line-height: 1;
        cursor: pointer;
        transition: background-color 0.15s var(--ease), color 0.15s var(--ease);
    }
    .ra-icon-btn:hover { background: var(--bg-soft); color: var(--text-primary); }

    /* Distractor Drawer */
    .ra-drawer-cell {
        padding: var(--s-3) var(--s-5) var(--s-4) !important;
        background: var(--bg-soft) !important;
    }
    [data-theme="dark"] .ra-drawer-cell { background: var(--bg-body) !important; }
    .ra-drawer {
        background: var(--bg-surface);
        border: 1px solid var(--border-color);
        border-radius: var(--ra-inner-r);
        overflow: clip;
    }
    [data-theme="dark"] .ra-drawer { background: var(--bg-raised); }
    .ra-drawer-head {
        padding: var(--s-2) var(--s-3);
        border-bottom: 1px solid var(--border-color);
        font-size: 0.75rem;
        font-weight: 700;
        color: var(--text-secondary);
        font-variant-numeric: tabular-nums;
    }
    .ra-drawer-table { margin: 0; }
    .ra-drawer-table thead th {
        padding: 8px var(--s-3);
        font-size: 0.65rem;
        background: var(--bg-raised) !important;
    }
    [data-theme="dark"] .ra-drawer-table thead th { background: var(--bg-soft) !important; }
    .ra-drawer-table td { padding: 8px var(--s-3); font-size: 0.8125rem; }

    .ra-foot {
        padding: var(--s-3) var(--s-5);
        border-top: 1px solid var(--border-color);
        background: var(--bg-raised);
        font-size: 0.78rem;
        line-height: 1.5;
        color: var(--text-secondary);
    }
    [data-theme="dark"] .ra-foot { background: var(--bg-soft); }

    @media (max-width: 767.98px) {
        .ra-head, .ra-foot { padding-inline: var(--s-4); }
        .ra-table th:first-child, .ra-table td:first-child { padding-left: var(--s-4); }
        .ra-table th:last-child, .ra-table td:last-child { padding-right: var(--s-4); }
        .ra-drawer-cell { padding-inline: var(--s-4) !important; }
    }
</style>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<div x-data="analysisApp()" class="result-analysis pb-5">

    <div class="page-head rise">
        <div>
            <div class="eyebrow">Hasil Ujian · Psikometrik</div>
            <h1>Analisis Butir Soal</h1>
            <p class="sub"><?= esc($test->name) ?></p>
        </div>
        <div class="actions">
            <a href="<?= base_url('/admin/results/analysis-export/' . $test->id) ?>"
               class="btn btn-accent btn-sm" x-show="loaded && !loadError && hasil.butir_dianalisis > 0" x-cloak>
                <i class="bi bi-download me-1" aria-hidden="true"></i>Unduh CSV
            </a>
            <a href="<?= base_url('/admin/results/view/' . $test->id) ?>" class="btn btn-ghost btn-sm">
                <i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Daftar Nilai
            </a>
        </div>
    </div>

    <div class="cbt-skel-stack" x-show="!loaded" role="status" aria-label="Menghitung statistik butir">
        <div class="cbt-skel-card">
            <div class="row g-3">
                <div class="col-6 col-md-3"><span class="cbt-skel cbt-skel-line is-sm mb-2" style="width:45%;"></span><span class="cbt-skel cbt-skel-line is-lg" style="width:65%;"></span></div>
                <div class="col-6 col-md-3"><span class="cbt-skel cbt-skel-line is-sm mb-2" style="width:55%;"></span><span class="cbt-skel cbt-skel-line is-lg" style="width:60%;"></span></div>
                <div class="col-6 col-md-3"><span class="cbt-skel cbt-skel-line is-sm mb-2" style="width:40%;"></span><span class="cbt-skel cbt-skel-line is-lg" style="width:55%;"></span></div>
                <div class="col-6 col-md-3"><span class="cbt-skel cbt-skel-line is-sm mb-2" style="width:50%;"></span><span class="cbt-skel cbt-skel-line is-lg" style="width:70%;"></span></div>
            </div>
        </div>
        <div class="cbt-skel-card cbt-skel-stack">
            <span class="cbt-skel cbt-skel-line is-lg" style="width:32%;"></span>
            <span class="cbt-skel cbt-skel-line"></span>
            <span class="cbt-skel cbt-skel-line" style="width:94%;"></span>
            <span class="cbt-skel cbt-skel-line" style="width:88%;"></span>
            <span class="cbt-skel cbt-skel-line" style="width:96%;"></span>
        </div>
        <span class="visually-hidden">Menghitung statistik butir…</span>
    </div>

    <div class="alert alert-danger" x-show="loadError" x-text="loadError" x-cloak></div>

    <template x-if="loaded && !loadError">
        <div>
            <!-- Hairline Summary Strip -->
            <section class="ra-surface ra-strip rise" style="--d:40ms" aria-label="Ringkasan psikometrik">
                <div class="ra-stat">
                    <span class="ra-stat-label">Peserta</span>
                    <span class="ra-stat-val" x-text="hasil.peserta"></span>
                    <span class="ra-stat-meta">attempt selesai</span>
                </div>
                <div class="ra-stat">
                    <span class="ra-stat-label">Butir Dianalisis</span>
                    <span class="ra-stat-val" x-text="hasil.butir_dianalisis"></span>
                    <span class="ra-stat-meta" x-text="hasil.butir_dikeluarkan.length + ' dikeluarkan'"></span>
                </div>
                <div class="ra-stat">
                    <span class="ra-stat-label">Rata-rata</span>
                    <span class="ra-stat-val" x-text="fmt(hasil.ringkasan.rata_rata_persen, 1) + '%'"></span>
                    <span class="ra-stat-meta">
                        <span x-text="fmt(hasil.ringkasan.rata_rata, 2)"></span> dari
                        <span x-text="hasil.ringkasan.skor_maksimum"></span> ·
                        SB <span x-text="fmt(hasil.ringkasan.simpangan_baku, 2)"></span>
                    </span>
                </div>
                <div class="ra-stat">
                    <span class="ra-stat-label">Reliabilitas (α)</span>
                    <template x-if="hasil.ringkasan.alpha !== null">
                        <div style="display: contents;">
                            <span class="ra-stat-val" x-text="fmt(hasil.ringkasan.alpha, 3)"></span>
                            <span class="ra-stat-meta">
                                <span x-text="hasil.ringkasan.alpha_label"></span>
                                · SEM <span x-text="fmt(hasil.ringkasan.sem, 2)"></span>
                            </span>
                        </div>
                    </template>
                    <template x-if="hasil.ringkasan.alpha === null">
                        <div style="display: contents;">
                            <span class="ra-stat-val text-tertiary">—</span>
                            <span class="ra-stat-meta" x-text="hasil.ringkasan.alpha_alasan"></span>
                        </div>
                    </template>
                </div>
            </section>

            <!-- Catatan batas keberlakuan -->
            <div class="ra-notes" x-show="hasil.catatan.length > 0 || hasil.butir_dianalisis === 0">
                <template x-for="(c, i) in hasil.catatan" :key="i">
                    <div class="ra-note">
                        <i class="bi bi-info-circle mt-1 flex-shrink-0" aria-hidden="true"></i>
                        <span x-text="c"></span>
                    </div>
                </template>
                <div class="ra-note is-neutral" x-show="hasil.butir_dianalisis === 0" x-cloak>
                    <i class="bi bi-exclamation-circle mt-1 flex-shrink-0" aria-hidden="true"></i>
                    <span>Tidak ada butir yang bisa dianalisis untuk ujian ini.</span>
                </div>
            </div>

            <!-- Tabel butir -->
            <section class="ra-surface mb-4 rise" style="--d:80ms" x-show="hasil.butir_dianalisis > 0">
                <header class="ra-head">
                    <h2 class="ra-title">
                        <i class="bi bi-list-ol text-primary" aria-hidden="true"></i>
                        <span>Statistik per Butir</span>
                    </h2>
                    <div class="ra-filters">
                        <select x-model="filter" class="form-select ra-select" aria-label="Saring menurut rekomendasi">
                            <option value="">Semua rekomendasi</option>
                            <option value="Tolak">Hanya Tolak</option>
                            <option value="Revisi">Hanya Revisi</option>
                            <option value="Terima">Hanya Terima</option>
                        </select>
                        <select x-model="urut" class="form-select ra-select" style="min-width: 13rem;" aria-label="Urutkan butir">
                            <option value="nomor">Urut nomor</option>
                            <option value="d">Urut daya beda terburuk</option>
                            <option value="p">Urut tersukar</option>
                        </select>
                    </div>
                </header>

                <div class="table-responsive">
                    <table class="table table-hover align-middle ra-table">
                        <thead>
                            <tr>
                                <th>No</th>
                                <th>Soal</th>
                                <th class="text-center" title="Proporsi peserta yang menguasai butir ini">P</th>
                                <th class="text-center" title="Selisih kelompok atas dan bawah 27%">D</th>
                                <th class="text-center" title="Korelasi butir dengan total sisanya">r</th>
                                <th class="text-center">B / Sb / S / K</th>
                                <th>Rekomendasi</th>
                                <th class="text-end">Pengecoh</th>
                            </tr>
                        </thead>
                        <template x-for="b in tampil()" :key="b.question_id">
                            <tbody>
                                <tr :class="b.saran === 'Tolak' ? 'ra-row-reject' : (b.saran === 'Revisi' ? 'ra-row-revise' : '')">
                                    <td class="ra-num fw-bold" x-text="b.nomor"></td>
                                    <td style="min-width: 240px;">
                                        <div class="ra-qtext" x-text="b.teks"></div>
                                        <span class="ra-type-tag" x-text="labelTipe(b.tipe)"></span>
                                    </td>
                                    <td class="text-center">
                                        <div class="ra-metric-val" x-text="fmt(b.p, 2)"></div>
                                        <div class="ra-metric-sub" x-text="b.p_label"></div>
                                    </td>
                                    <td class="text-center">
                                        <div class="ra-metric-val" :class="warnaD(b.d)" x-text="b.d === null ? '—' : fmt(b.d, 2)"></div>
                                        <div class="ra-metric-sub" x-text="b.d_label ?? 'tidak dihitung'"></div>
                                    </td>
                                    <td class="text-center ra-metric-val" x-text="b.rpb === null ? '—' : fmt(b.rpb, 2)"></td>
                                    <td class="text-center ra-counts">
                                        <span class="text-success fw-bold" x-text="b.cacah.benar"></span> /
                                        <span x-text="b.cacah.sebagian"></span> /
                                        <span class="text-danger" x-text="b.cacah.salah"></span> /
                                        <span class="text-secondary" x-text="b.cacah.kosong"></span>
                                    </td>
                                    <td style="min-width: 200px;">
                                        <span class="chip" :class="warnaSaran(b.saran)">
                                            <span class="dot"></span>
                                            <span x-text="b.saran"></span>
                                        </span>
                                        <div class="ra-reason" x-text="b.alasan"></div>
                                    </td>
                                    <td class="text-end">
                                        <button type="button" class="ra-icon-btn"
                                                x-show="b.pengecoh.length > 0"
                                                @click="buka = (buka === b.question_id ? null : b.question_id)"
                                                :aria-expanded="buka === b.question_id"
                                                aria-label="Lihat efektivitas pengecoh">
                                            <i class="bi" :class="buka === b.question_id ? 'bi-chevron-up' : 'bi-chevron-down'" aria-hidden="true"></i>
                                        </button>
                                    </td>
                                </tr>
                                <tr x-show="buka === b.question_id" x-cloak>
                                    <td colspan="8" class="ra-drawer-cell">
                                        <div class="ra-drawer">
                                            <div class="ra-drawer-head">
                                                Efektivitas pengecoh — soal <span x-text="b.nomor"></span>
                                            </div>
                                            <div class="table-responsive">
                                                <table class="table table-sm ra-drawer-table">
                                                    <thead>
                                                        <tr>
                                                            <th>Opsi</th>
                                                            <th class="text-center">Dipilih</th>
                                                            <th class="text-center">%</th>
                                                            <th class="text-center">Kel. atas</th>
                                                            <th class="text-center">Kel. bawah</th>
                                                            <th>Catatan</th>
                                                        </tr>
                                                    </thead>
                                                    <tbody>
                                                        <template x-for="(o, oi) in b.pengecoh" :key="oi">
                                                            <tr>
                                                                <td>
                                                                    <i class="bi bi-key-fill text-success me-1" x-show="o.kunci" title="Kunci jawaban" aria-hidden="true"></i>
                                                                    <span x-text="o.teks"></span>
                                                                </td>
                                                                <td class="text-center ra-num" x-text="o.jumlah"></td>
                                                                <td class="text-center ra-num" x-text="fmt(o.proporsi * 100, 1) + '%'"></td>
                                                                <td class="text-center ra-num" x-text="o.atas === null ? '—' : o.atas"></td>
                                                                <td class="text-center ra-num" x-text="o.bawah === null ? '—' : o.bawah"></td>
                                                                <td>
                                                                    <template x-for="(t, ti) in o.tanda" :key="ti">
                                                                        <span class="chip warn me-1" x-text="t"></span>
                                                                    </template>
                                                                </td>
                                                            </tr>
                                                        </template>
                                                    </tbody>
                                                </table>
                                            </div>
                                        </div>
                                    </td>
                                </tr>
                            </tbody>
                        </template>
                    </table>
                </div>

                <footer class="ra-foot">
                    <strong>P</strong> tingkat kesukaran (proporsi penguasaan) ·
                    <strong>D</strong> daya beda kelompok atas−bawah 27% ·
                    <strong>r</strong> korelasi butir dengan total di luar butirnya ·
                    <strong>B/Sb/S/K</strong> benar / sebagian / salah / kosong.
                    Nilai D negatif hampir selalu berarti kunci jawaban perlu diperiksa.
                </footer>
            </section>

            <!-- Butir yang dikeluarkan -->
            <section class="ra-surface rise" style="--d:120ms" x-show="hasil.butir_dikeluarkan.length > 0" x-cloak>
                <header class="ra-head">
                    <h2 class="ra-title">
                        <i class="bi bi-exclamation-triangle text-warning" aria-hidden="true"></i>
                        <span>Butir di Luar Perhitungan</span>
                    </h2>
                </header>
                <div class="table-responsive">
                    <table class="table ra-table">
                        <thead>
                            <tr><th>No</th><th>Soal</th><th>Alasan</th></tr>
                        </thead>
                        <tbody>
                            <template x-for="b in hasil.butir_dikeluarkan" :key="b.question_id">
                                <tr>
                                    <td class="ra-num fw-bold" x-text="b.nomor"></td>
                                    <td class="ra-qtext" x-text="b.teks"></td>
                                    <td class="small text-secondary" x-text="b.alasan"></td>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                </div>
            </section>
        </div>
    </template>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<!-- Alpine.js: layouts/admin tidak memuatnya, jadi tiap halaman yang
     memakai x-data wajib menyertakan sendiri. Dipakai berkas vendor lokal
     (bukan CDN) agar halaman admin tetap hidup di server sekolah yang
     jaringan luarnya diblokir saat ujian berlangsung. -->
<script defer src="<?= base_url('vendor/alpinejs/alpine.min.js?v=3.14.8') ?>"></script>
<script>
function analysisApp() {
    return {
        dataUrl: '<?= base_url('/admin/results/analysis-data/' . $test->id) ?>',
        csrfToken: '<?= csrf_hash() ?>',

        loaded: false,
        loadError: '',
        hasil: null,
        filter: '',
        urut: 'nomor',
        buka: null,

        async init() {
            try {
                const res = await fetch(this.dataUrl, {
                    headers: { 'X-CSRF-TOKEN': this.csrfToken, 'X-Requested-With': 'XMLHttpRequest' }
                });
                const data = await res.json();
                if (data.status !== 'success') throw new Error(data.message || 'Gagal memuat analisis.');
                this.hasil = data.hasil;
            } catch (e) {
                this.loadError = e.message || 'Gagal memuat analisis butir.';
            } finally {
                this.loaded = true;
            }
        },

        // null dirender '—', bukan 'NaN' atau '0'. Angka yang tidak dihitung
        // tidak boleh menyamar jadi angka yang kebetulan nol.
        fmt(v, digits) {
            if (v === null || v === undefined || Number.isNaN(v)) return '—';
            return Number(v).toFixed(digits);
        },

        labelTipe(t) {
            return { 1: 'PG', 2: 'PG Kompleks', 3: 'Esai', 4: 'Menjodohkan', 5: 'Benar/Salah' }[t] ?? 'Lainnya';
        },

        warnaD(d) {
            if (d === null) return 'text-secondary';
            if (d < 0) return 'text-danger';
            if (d < 0.20) return 'text-danger';
            if (d < 0.30) return 'text-warning';
            return 'text-success';
        },

        warnaSaran(s) {
            return { 'Terima': 'ok', 'Revisi': 'warn', 'Tolak': 'danger' }[s] ?? 'ghost';
        },

        tampil() {
            let rows = this.hasil.butir.slice();
            if (this.filter) rows = rows.filter(b => b.saran === this.filter);

            if (this.urut === 'd') {
                // Butir yang daya bedanya tidak dihitung ditaruh paling akhir,
                // supaya tidak menyamar sebagai butir terburuk.
                rows.sort((a, b) => (a.d ?? 99) - (b.d ?? 99));
            } else if (this.urut === 'p') {
                rows.sort((a, b) => a.p - b.p);
            } else {
                rows.sort((a, b) => a.nomor - b.nomor);
            }

            return rows;
        },
    };
}
</script>
<?= $this->endSection() ?>
