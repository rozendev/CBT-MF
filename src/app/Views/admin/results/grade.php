<?= $this->extend('layouts/admin') ?>

<?= $this->section('page_title') ?>Koreksi Cepat: <?= esc($test->name) ?><?= $this->endSection() ?>

<?= $this->section('styles') ?>
<style>
    [x-cloak] { display: none !important; }

    .result-grade {
        --s-1: 4px; --s-2: 8px; --s-3: 12px; --s-4: 16px; --s-5: 24px; --s-6: 32px;
        --rg-r: var(--radius-lg, 20px);
        --rg-ctl-r: 8px;
        --rg-inner-r: 12px;
        --rg-shadow:
            0 0 0 1px var(--border-color),
            0 1px 2px rgba(16, 24, 40, 0.05),
            0 12px 32px -20px rgba(16, 24, 40, 0.18);
    }
    [data-theme="dark"] .result-grade {
        --rg-shadow: 0 0 0 1px var(--border-color), inset 0 1px 0 rgba(255, 255, 255, 0.04);
    }

    .rg-surface {
        background: var(--bg-surface);
        border-radius: var(--rg-r);
        box-shadow: var(--rg-shadow);
        overflow: clip;
    }
    [data-theme="dark"] .rg-surface { background: var(--bg-raised); }

    /* Header bar */
    .rg-head {
        display: grid;
        gap: var(--s-3);
        padding: var(--s-4) var(--s-5);
        border-bottom: 1px solid var(--border-color);
        background: var(--bg-raised);
    }
    [data-theme="dark"] .rg-head { background: var(--bg-soft); }
    .rg-head-row {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: var(--s-3);
        flex-wrap: wrap;
    }
    /* Teks soal esai bisa panjang. Tanpa batas, select ini melar melebihi
       ruang yang ada dan teksnya terpotong tepat di bawah panah dropdown —
       terbaca seolah judul soalnya memang berhenti di tengah kata. Dibatasi
       lalu diberi ellipsis supaya pemotongannya terlihat sebagai pemotongan;
       teks utuhnya tetap bisa dibaca lewat tooltip dan saat dropdown dibuka. */
    .pemilih-soal {
        flex: 1 1 20rem;
        min-width: 0;
        max-width: 46rem;
        height: 38px;
        border-radius: var(--rg-ctl-r);
        font-size: 0.875rem;
        text-overflow: ellipsis;
    }
    .rg-progress {
        font-family: var(--mono);
        font-variant-numeric: tabular-nums;
        font-size: 0.8125rem;
        font-weight: 600;
        padding: 6px var(--s-3);
        border-radius: 9999px;
        background: var(--brand-soft);
        color: var(--brand-strong);
        white-space: nowrap;
    }
    .rg-done-banner {
        display: flex;
        align-items: center;
        gap: var(--s-2);
        padding: var(--s-2) var(--s-3);
        border-radius: var(--rg-ctl-r);
        background: var(--ok-soft);
        color: var(--ok);
        font-size: 0.8125rem;
        font-weight: 600;
    }

    /* Asymmetric grading workspace: 7fr answer + 5fr score inspector */
    .rg-workspace {
        display: grid;
        grid-template-columns: minmax(0, 7fr) minmax(260px, 5fr);
        gap: var(--s-5);
        padding: var(--s-5);
        align-items: start;
    }
    @media (max-width: 991.98px) {
        .rg-workspace { grid-template-columns: minmax(0, 1fr); gap: var(--s-4); padding: var(--s-4); }
        .rg-head { padding: var(--s-3) var(--s-4); }
    }

    .rg-student-head {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: var(--s-3);
        flex-wrap: wrap;
        margin-bottom: var(--s-3);
    }
    .rg-student-info {
        display: flex;
        align-items: center;
        gap: var(--s-2);
        flex-wrap: wrap;
        min-width: 0;
    }
    .rg-student-name {
        font-size: 1rem;
        font-weight: 700;
        color: var(--text-primary);
    }
    .rg-student-nis {
        font-family: var(--mono);
        font-variant-numeric: tabular-nums;
        font-size: 0.8125rem;
        color: var(--text-tertiary);
    }

    /* Stepper */
    .rg-stepper {
        display: inline-flex;
        align-items: center;
        border: 1px solid var(--border-color);
        border-radius: var(--rg-ctl-r);
        overflow: clip;
        background: var(--bg-raised);
    }
    [data-theme="dark"] .rg-stepper { background: var(--bg-soft); }
    .rg-step-btn {
        width: 32px;
        height: 32px;
        display: inline-grid;
        place-items: center;
        border: none;
        background: transparent;
        color: var(--text-primary);
        font-size: 0.875rem;
        cursor: pointer;
        transition: background-color 0.15s var(--ease);
    }
    .rg-step-btn:hover:not(:disabled) { background: var(--bg-soft); }
    .rg-step-btn:disabled { opacity: 0.35; cursor: not-allowed; }
    .rg-step-count {
        font-family: var(--mono);
        font-variant-numeric: tabular-nums;
        font-size: 0.8125rem;
        font-weight: 600;
        color: var(--text-secondary);
        padding-inline: var(--s-3);
        border-inline: 1px solid var(--border-color);
        line-height: 32px;
        white-space: nowrap;
    }

    /* Answer card */
    .rg-answer-box {
        padding: var(--s-4);
        border-radius: var(--rg-inner-r);
        border: 1px solid var(--border-color);
        background: var(--bg-soft);
    }
    [data-theme="dark"] .rg-answer-box { background: var(--bg-body); }
    .rg-micro-label {
        font-family: var(--mono);
        font-size: 0.6875rem;
        font-weight: 600;
        letter-spacing: 0.06em;
        text-transform: uppercase;
        color: var(--text-tertiary);
        margin-bottom: var(--s-2);
    }
    .rg-answer-text {
        font-size: 0.9375rem;
        line-height: 1.6;
        max-width: 65ch;
        color: var(--text-primary);
        white-space: pre-wrap;
        min-height: 120px;
        text-wrap: pretty;
        margin: 0;
    }
    .rg-key-box {
        margin-top: var(--s-3);
        padding: var(--s-3) var(--s-4);
        border-radius: var(--rg-inner-r);
        border: 1px dashed var(--border-strong);
        font-size: 0.875rem;
        line-height: 1.5;
        color: var(--text-secondary);
    }

    /* Score Inspector Panel */
    .rg-inspector {
        padding: var(--s-4);
        border-radius: var(--rg-inner-r);
        border: 1px solid var(--border-color);
        background: var(--bg-raised);
        display: grid;
        gap: var(--s-4);
    }
    [data-theme="dark"] .rg-inspector { background: var(--bg-soft); }
    .rg-inspector.is-saving { background: var(--warn-soft); border-color: color-mix(in srgb, var(--warn) 35%, transparent); }
    .rg-inspector.is-failed { background: var(--danger-soft); border-color: color-mix(in srgb, var(--danger) 35%, transparent); }

    .rg-score-readout {
        text-align: center;
        padding-block: var(--s-3);
        border-bottom: 1px solid var(--border-color);
    }
    .rg-score-num {
        font-family: var(--mono);
        font-variant-numeric: tabular-nums;
        font-size: 3rem;
        font-weight: 700;
        line-height: 1.05;
        letter-spacing: -0.03em;
        color: var(--text-primary);
    }
    .rg-score-max {
        font-family: var(--mono);
        font-variant-numeric: tabular-nums;
        font-size: 0.8125rem;
        color: var(--text-secondary);
        margin-top: var(--s-1);
    }

    /* Quick action buttons for touch/mouse accessibility */
    .rg-quick-actions {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: var(--s-2);
    }
    .rg-quick-btn {
        height: 38px;
        border-radius: var(--rg-ctl-r);
        font-family: var(--mono);
        font-variant-numeric: tabular-nums;
        font-size: 0.8125rem;
        font-weight: 600;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 6px;
        padding-inline: var(--s-2);
    }
    .rg-custom-row {
        display: grid;
        grid-template-columns: minmax(0, 1fr) auto;
        gap: var(--s-2);
        align-items: center;
    }
    .rg-custom-input {
        height: 38px;
        border-radius: var(--rg-ctl-r);
        font-family: var(--mono);
        font-variant-numeric: tabular-nums;
        font-size: 0.9375rem;
        font-weight: 600;
        text-align: center;
    }
    .rg-custom-btn {
        height: 38px;
        border-radius: var(--rg-ctl-r);
        font-size: 0.8125rem;
        font-weight: 600;
        padding-inline: 12px;
        white-space: nowrap;
    }

    /* Keyboard shortcut legend */
    .rg-kbd-list {
        display: flex;
        flex-wrap: wrap;
        gap: var(--s-2) var(--s-3);
        font-size: 0.75rem;
        color: var(--text-secondary);
        font-variant-numeric: tabular-nums;
        padding-top: var(--s-2);
        border-top: 1px solid var(--border-color);
    }
    .rg-kbd-item { display: inline-flex; align-items: center; gap: 4px; }
    .rg-kbd {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        min-width: 22px;
        height: 20px;
        padding-inline: 5px;
        border-radius: 4px;
        border: 1px solid var(--border-strong);
        background: var(--bg-surface);
        color: var(--text-primary);
        font-family: var(--mono);
        font-variant-numeric: tabular-nums;
        font-size: 0.6875rem;
        font-weight: 600;
    }
    [data-theme="dark"] .rg-kbd { background: var(--bg-body); }
</style>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<div x-data="gradeApp()" @keydown.window="onKey($event)" class="result-grade pb-5">

    <div class="page-head rise">
        <div>
            <div class="eyebrow">Hasil Ujian · Penilaian Esai</div>
            <h1>Koreksi Cepat</h1>
            <p class="sub"><?= esc($test->name) ?></p>
        </div>
        <div class="actions">
            <a href="<?= base_url('/admin/results/view/' . $test->id) ?>" class="btn btn-ghost btn-sm">
                <i class="bi bi-arrow-left me-1" aria-hidden="true"></i> Daftar Nilai
            </a>
        </div>
    </div>

    <div class="alert alert-danger" x-show="loadError" x-text="loadError" x-cloak></div>

    <section class="rg-surface rise" style="--d:60ms" x-show="loaded && !loadError" x-cloak>
        <header class="rg-head">
            <div class="rg-head-row">
                <select x-model.number="currentQuestionId" @change="loadQuestion()"
                        class="form-select pemilih-soal" aria-label="Pilih soal"
                        :title="labelSoalTerpilih()">
                    <template x-for="q in questions" :key="q.id">
                        <option :value="q.id" x-text="'[' + q.pending + ' belum] ' + q.label"></option>
                    </template>
                </select>
                <span class="rg-progress" x-text="gradedCount() + ' / ' + students.length + ' terkoreksi'"></span>
            </div>
            <div class="rg-done-banner" x-show="allDone()">
                <i class="bi bi-check-circle-fill" aria-hidden="true"></i>
                <span>Semua esai pada soal ini sudah dikoreksi — nilai tetap bisa disesuaikan.</span>
            </div>
        </header>

        <div class="rg-workspace" x-show="current">
            <template x-if="current">
                <div style="display: contents;">
                    <!-- Kolom Kiri: Identitas & Jawaban Siswa -->
                    <div>
                        <div class="rg-student-head">
                            <div class="rg-student-info">
                                <span class="rg-student-name" x-text="current.name"></span>
                                <span class="rg-student-nis" x-text="'NIS ' + (current.nis || '-')"></span>
                                <span class="chip"
                                      :class="current._failed ? 'danger' : (current.score === null ? 'info' : 'ok')">
                                    <span class="dot"></span>
                                    <span x-text="current._failed ? 'Gagal simpan' : (current.score === null ? 'Belum dinilai' : 'Sudah dinilai')"></span>
                                </span>
                            </div>
                            <div class="rg-stepper" role="group" aria-label="Navigasi peserta">
                                <button type="button" class="rg-step-btn" @click="prevStudent()" :disabled="qIndex <= 0" aria-label="Peserta sebelumnya">
                                    <i class="bi bi-chevron-left" aria-hidden="true"></i>
                                </button>
                                <span class="rg-step-count" x-text="(qIndex + 1) + ' / ' + students.length"></span>
                                <button type="button" class="rg-step-btn" @click="nextStudent()" :disabled="qIndex >= students.length - 1" aria-label="Peserta berikutnya">
                                    <i class="bi bi-chevron-right" aria-hidden="true"></i>
                                </button>
                            </div>
                        </div>

                        <div class="rg-answer-box">
                            <div class="rg-micro-label">Jawaban Siswa</div>
                            <p class="rg-answer-text" x-text="current.answer || 'Tidak diisi'"></p>
                        </div>

                        <div class="rg-key-box" x-show="current.key">
                            <i class="bi bi-key me-1" aria-hidden="true"></i>
                            <strong>Kunci:</strong> <span x-text="current.key"></span>
                        </div>
                    </div>

                    <!-- Kolom Kanan: Panel Nilai & Pintasan -->
                    <aside class="rg-inspector"
                           :class="saving ? 'is-saving' : (current._failed ? 'is-failed' : '')">
                        <div class="rg-score-readout">
                            <div class="rg-micro-label">Nilai Diberikan</div>
                            <div class="rg-score-num" x-text="current.score === null ? '—' : current.score"></div>
                            <div class="rg-score-max">dari maksimum <span x-text="maxPoints"></span> poin</div>
                            <div class="text-danger small mt-2" x-show="current._failed"
                                 x-text="saveError + ' — tekan ulang aksinya.'"></div>
                        </div>

                        <div class="rg-quick-actions">
                            <button type="button" class="btn btn-ghost rg-quick-btn"
                                    :disabled="saving" @click="applyScore(0)">
                                0 (Nol)
                            </button>
                            <button type="button" class="btn btn-ghost rg-quick-btn"
                                    :disabled="saving || maxPoints <= 0"
                                    @click="applyScore(Math.round(maxPoints * 0.5 * 100) / 100)">
                                50%
                            </button>
                            <button type="button" class="btn btn-accent rg-quick-btn"
                                    :disabled="saving || maxPoints <= 0"
                                    @click="applyScore(maxPoints)">
                                Penuh
                            </button>
                        </div>

                        <div class="rg-custom-row">
                            <input type="number" step="0.01" min="0" :max="maxPoints > 0 ? maxPoints : null"
                                   class="form-control rg-custom-input"
                                   x-model="customScore"
                                   :disabled="saving"
                                   @keydown.enter.prevent="applyCustomScore()"
                                   @keydown.ctrl.enter.prevent="applyCustomScore()"
                                   aria-label="Nilai kustom"
                                   placeholder="Nilai eksak...">
                            <button type="button" class="btn btn-accent rg-custom-btn"
                                    :disabled="saving || customScore === '' || customScore === null"
                                    @click="applyCustomScore()">
                                Simpan &amp; Lanjut
                            </button>
                        </div>

                        <button type="button" class="btn btn-ghost btn-sm w-100"
                                style="height: 34px; border-radius: var(--rg-ctl-r);"
                                x-show="lastAction" :disabled="saving" @click="undo()">
                            <i class="bi bi-arrow-counterclockwise me-1" aria-hidden="true"></i> Urungkan Simpanan Terakhir (U)
                        </button>

                        <div class="rg-kbd-list">
                            <span class="rg-kbd-item"><kbd class="rg-kbd">↑</kbd> penuh</span>
                            <span class="rg-kbd-item"><kbd class="rg-kbd">↓</kbd> nol</span>
                            <span class="rg-kbd-item"><kbd class="rg-kbd">1–9</kbd> parsial %</span>
                            <span class="rg-kbd-item"><kbd class="rg-kbd">Enter</kbd> simpan eksak</span>
                            <span class="rg-kbd-item"><kbd class="rg-kbd">←/→</kbd> pindah</span>
                            <span class="rg-kbd-item"><kbd class="rg-kbd">U</kbd> urungkan</span>
                        </div>
                    </aside>
                </div>
            </template>
        </div>

        <div class="empty" x-show="loaded && students.length === 0">
            <div class="empty-icon"><i class="bi bi-journal-check" aria-hidden="true"></i></div>
            <h6>Belum ada jawaban esai</h6>
            <p>Belum ada siswa yang menyelesaikan ujian ini dengan soal tersebut.</p>
        </div>
    </section>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<!-- Alpine.js: layouts/admin tidak memuatnya, jadi tiap halaman yang
     memakai x-data wajib menyertakan sendiri. Dipakai berkas vendor lokal
     (bukan CDN) agar halaman admin tetap hidup di server sekolah yang
     jaringan luarnya diblokir saat ujian berlangsung. -->
<script defer src="<?= base_url('vendor/alpinejs/alpine.min.js?v=3.14.8') ?>"></script>
<script>
function gradeApp() {
    return {
        csrfToken: '<?= csrf_hash() ?>',
        baseUrl: '<?= base_url('/admin/results') ?>',
        testId: <?= (int) $test->id ?>,
        initialQuestionId: <?= (int) $questionId ?>,

        loaded: false,
        loadError: '',
        saving: false,
        saveError: '',
        lastAction: null,

        questions: [],
        students: [],
        maxPoints: 0,
        currentQuestionId: null,
        qIndex: 0,
        customScore: '',

        async init() {
            await this.loadQuestion(this.initialQuestionId);
        },

        get current() { return this.students[this.qIndex] ?? null; },

        syncCustomScore() {
            const s = this.current;
            this.customScore = (s && s.score !== null && s.score !== undefined) ? String(s.score) : '';
        },

        syncQuestionPending() {
            const q = this.questions.find(item => item.id === this.currentQuestionId);
            if (q) q.pending = this.students.filter(s => s.score === null).length;
        },

        gradedCount() { return this.students.filter(s => s.score !== null).length; },
        allDone() { return this.students.length > 0 && this.gradedCount() === this.students.length; },

        // Judul lengkap untuk tooltip select — labelnya sendiri sudah dipotong
        // di layar, jadi teks penuhnya perlu tetap bisa dibaca.
        labelSoalTerpilih() {
            return this.questions.find(q => q.id === this.currentQuestionId)?.label ?? '';
        },

        async loadQuestion(questionId = null) {
            const id = questionId ?? this.currentQuestionId;
            this.loadError = '';
            try {
                const res = await fetch(`${this.baseUrl}/grade-data/${this.testId}/${id}`, {
                    headers: { 'X-CSRF-TOKEN': this.csrfToken, 'X-Requested-With': 'XMLHttpRequest' }
                });
                const data = await res.json();
                const nextCsrf = res.headers.get('X-CSRF-TOKEN') || data.csrf_token;
                if (nextCsrf) this.csrfToken = nextCsrf;
                if (data.status !== 'success') throw new Error(data.message || 'Gagal memuat data.');
                this.questions = data.questions ?? [];
                this.students = data.students.map(s => ({ ...s, _failed: false }));
                this.maxPoints = parseFloat(data.question.max_points) || 0;
                this.currentQuestionId = parseInt(data.question.id, 10);
                const firstPending = this.students.findIndex(s => s.score === null);
                this.qIndex = firstPending >= 0 ? firstPending : 0;
                this.lastAction = null;
                this.syncCustomScore();
                this.loaded = true;
            } catch (e) {
                this.loadError = e.message || 'Gagal memuat data koreksi.';
                this.loaded = true;
            }
        },

        async applyCustomScore() {
            const raw = String(this.customScore ?? '').trim();
            if (raw === '') return;
            const parsed = parseFloat(raw);
            if (!Number.isFinite(parsed) || parsed < 0) return;
            const bounded = this.maxPoints > 0 ? Math.min(parsed, this.maxPoints) : parsed;
            await this.applyScore(Math.round(bounded * 100) / 100);
        },

        async applyScore(value) {
            const s = this.current;
            if (!s || this.saving) return;
            this.saving = true;
            this.saveError = '';
            const prev = s.score;
            try {
                const body = new FormData();
                body.append('log_id', s.log_id);
                body.append('score', value);
                await this.post(body);
                s.score = value;
                s._failed = false;
                this.lastAction = { log_id: s.log_id, prev };
                this.syncQuestionPending();
                this.advance();
                this.syncCustomScore();
            } catch (e) {
                s._failed = true;
                this.saveError = e.message || 'Gagal menyimpan.';
            } finally {
                this.saving = false;
            }
        },

        // Setelah simpan, lompat ke siswa berikutnya yang BELUM dinilai.
        // Kalau tak ada lagi, lanjut index+1 biasa supaya review tetap urut.
        advance() {
            let next = -1;
            for (let i = this.qIndex + 1; i < this.students.length; i++) {
                if (this.students[i].score === null && !this.students[i]._failed) { next = i; break; }
            }
            if (next < 0) next = Math.min(this.qIndex + 1, this.students.length - 1);
            this.qIndex = next;
        },

        prevStudent() { if (this.qIndex > 0) { this.qIndex--; this.syncCustomScore(); } },
        nextStudent() { if (this.qIndex < this.students.length - 1) { this.qIndex++; this.syncCustomScore(); } },

        // Undo satu langkah: kembalikan simpanan terakhir ke nilai semula
        // ('' = NULL = belum dikoreksi), lalu kursor balik ke siswa itu.
        async undo() {
            const action = this.lastAction;
            if (!action || this.saving) return;
            const idx = this.students.findIndex(s => s.log_id === action.log_id);
            if (idx < 0) { this.lastAction = null; return; }
            const s = this.students[idx];
            this.saving = true;
            try {
                const body = new FormData();
                body.append('log_id', s.log_id);
                body.append('score', action.prev === null ? '' : action.prev);
                await this.post(body);
                s.score = action.prev;
                s._failed = false;
                this.lastAction = null;
                this.qIndex = idx;
                this.syncQuestionPending();
                this.syncCustomScore();
            } catch (e) {
                s._failed = true;
                this.saveError = e.message || 'Gagal mengembalikan nilai.';
            } finally {
                this.saving = false;
            }
        },

        async post(body) {
            const res = await fetch(`${this.baseUrl}/grade-save`, {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': this.csrfToken, 'X-Requested-With': 'XMLHttpRequest' },
                body
            });
            const data = await res.json();
            const nextCsrf = res.headers.get('X-CSRF-TOKEN') || data.csrf_token;
            if (nextCsrf) this.csrfToken = nextCsrf;
            if (data.status !== 'success') throw new Error(data.message || 'Permintaan gagal.');
            return data;
        },

        onKey(e) {
            if (!this.loaded || !this.current || this.saving) return;
            const tag = (e.target.tagName || '').toUpperCase();
            if (tag === 'INPUT' || tag === 'TEXTAREA' || tag === 'SELECT') return;

            // preventDefault hanya untuk tombol yang memang kita tangani,
            // supaya panah tidak menggulir halaman dan ketikan normal di
            // elemen lain tidak ikut terblokir.
            switch (e.key) {
                case 'ArrowUp':
                    e.preventDefault();
                    if (this.maxPoints > 0) this.applyScore(this.maxPoints);
                    break;
                case 'ArrowDown':
                    e.preventDefault();
                    this.applyScore(0);
                    break;
                case 'ArrowLeft':
                    e.preventDefault();
                    this.prevStudent();
                    break;
                case 'ArrowRight':
                    e.preventDefault();
                    this.nextStudent();
                    break;
                case 'u':
                case 'U':
                    e.preventDefault();
                    this.undo();
                    break;
                default:
                    if (/^[1-9]$/.test(e.key) && this.maxPoints > 0) {
                        e.preventDefault();
                        this.applyScore(Math.round(this.maxPoints * (parseInt(e.key, 10) / 10) * 100) / 100);
                    }
            }
        },
    };
}
</script>
<?= $this->endSection() ?>
