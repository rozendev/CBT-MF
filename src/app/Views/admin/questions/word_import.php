<?= $this->extend('layouts/admin') ?>

<?= $this->section('title') ?>
Import Soal dari Word
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<div class="container-fluid px-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h3 class="mb-0 fw-bold text-primary">Import Soal dari Word (.docx)</h3>
        <a href="<?= base_url('admin/questions') ?>" class="btn btn-secondary">
            <i class="bi bi-arrow-left me-1"></i> Kembali ke Bank Soal
        </a>
    </div>

    <?php if(session()->getFlashdata('error')): ?>
        <div class="alert alert-danger alert-dismissible fade show shadow-sm" role="alert">
            <i class="bi bi-exclamation-triangle-fill me-2"></i><?= esc(session()->getFlashdata('error')) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>

    <div class="row">
        <!-- Form Import -->
        <div class="col-lg-6 mb-4">
            <div class="card shadow-sm border-0 rounded-3">
                <div class="card-header bg-white border-bottom py-3">
                    <h5 class="mb-0 fw-bold text-secondary">
                        <i class="bi bi-cloud-upload me-2"></i> Form Import Soal
                    </h5>
                </div>
                <div class="card-body p-4">
                    <form id="importForm" action="<?= base_url('admin/questions/word-import/process') ?>" method="POST" enctype="multipart/form-data" novalidate>
                        <?= csrf_field() ?>
                        
                        <div class="mb-3">
                            <label class="form-label fw-semibold">Pilih Modul</label>
                            <select name="module_id" class="form-select" id="moduleSelect">
                                <option value="">-- Pilih Modul --</option>
                                <option value="new" class="fw-bold text-primary">+ Buat Modul Baru</option>
                                <?php foreach($modules as $m): ?>
                                    <option value="<?= $m->id ?>"><?= esc($m->name) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="mb-3" id="newModuleGroup" style="display: none;">
                            <label class="form-label fw-semibold text-primary">Nama Modul Baru</label>
                            <input type="text" name="new_module_name" class="form-control border-primary" placeholder="Misal: Ujian Akhir Semester">
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label fw-semibold">Nama Subjek Baru</label>
                            <input type="text" name="subject_name" class="form-control" placeholder="Misal: Matematika Kelas X">
                            <div class="form-text">Soal-soal dari dokumen Word akan dimasukkan ke dalam Subjek baru ini.</div>
                        </div>

                        <div class="mb-4">
                            <label class="form-label fw-semibold" for="importFontSize">Ukuran Font</label>
                            <select name="font_size" class="form-select" id="importFontSize">
                                <option value="">Normal</option>
                                <?php foreach (\App\Libraries\Import\WordImporter::FONT_SIZES as $size): ?>
                                    <option value="<?= $size ?>"><?= $size ?> px</option>
                                <?php endforeach; ?>
                            </select>
                            <div class="form-text">Ukuran teks pertanyaan dan pilihan ganda, tanpa mengubahnya menjadi heading. Kunci isian dan pasangan tetap berupa teks biasa.</div>
                        </div>

                        <div class="mb-4">
                            <label class="form-label fw-semibold">File Dokumen Soal (.docx)</label>
                            <input type="file" name="word_file" class="form-control form-control-lg" accept=".docx">
                            <div class="form-text">Maksimal ukuran file: 15MB. Hanya mendukung file .docx.</div>
                        </div>

                        <div class="d-flex gap-2">
                            <button type="submit" class="btn btn-primary flex-grow-1 py-2 fw-bold" id="btnSubmit">
                                <i class="bi bi-upload me-2"></i> Proses Import Soal
                            </button>
                            <a href="<?= base_url('admin/questions/word-import/template') ?>" class="btn btn-outline-secondary py-2 fw-bold" title="Download Template Format">
                                <i class="bi bi-download"></i>
                            </a>
                        </div>
                    </form>
                    <p id="wordImportProgress" class="small text-muted mt-3" role="status"></p>
                </div>
            </div>
        </div>

        <!-- AI Prompt Optimizer + Panduan Format Manual (Opsional) -->
        <div class="col-lg-6 mb-4">
            <div class="card border-0 shadow-sm rounded-3">
                <div class="card-header bg-white border-bottom py-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <div>
                        <h5 class="mb-0 fw-bold text-primary">
                            <i class="bi bi-stars me-2"></i> AI Prompt Siap Upload (.docx)
                        </h5>
                        <div class="small text-muted">Lampirkan materi ke AI + tempel prompt ini → unduh / salin ke Word → unggah di samping.</div>
                    </div>
                    <button type="button" class="btn btn-sm btn-primary fw-semibold" id="btnCopyAiPrompt">
                        <i class="bi bi-clipboard me-1"></i> Salin Prompt
                    </button>
                </div>
                <div class="card-body p-4">
                    <!-- 3 Langkah Cepat -->
                    <div class="d-flex flex-wrap gap-2 small text-muted mb-3">
                        <span class="badge text-bg-light border fw-normal">1. Pilih AI &amp; atur opsi</span>
                        <span class="badge text-bg-light border fw-normal">2. Salin prompt + lampirkan materi di AI</span>
                        <span class="badge text-bg-light border fw-normal">3. Simpan .docx &amp; upload di kiri</span>
                    </div>

                    <!-- Kontrol Ringan Opsional -->
                    <div class="row g-2 mb-3">
                        <div class="col-sm-4">
                            <label class="form-label small fw-semibold mb-1" for="aiPromptCount">Jumlah Soal</label>
                            <select id="aiPromptCount" class="form-select form-select-sm">
                                <option value="10">10 soal</option>
                                <option value="15">15 soal</option>
                                <option value="20" selected>20 soal</option>
                                <option value="25">25 soal</option>
                                <option value="30">30 soal</option>
                                <option value="40">40 soal</option>
                                <option value="50">50 soal</option>
                                <option value="auto">Sesuai materi</option>
                            </select>
                        </div>
                        <div class="col-sm-4">
                            <label class="form-label small fw-semibold mb-1" for="aiPromptLevel">Jenjang</label>
                            <select id="aiPromptLevel" class="form-select form-select-sm">
                                <option value="auto" selected>Sesuai materi</option>
                                <option value="sd">SD / MI</option>
                                <option value="smp">SMP / MTs</option>
                                <option value="sma">SMA / MA</option>
                            </select>
                        </div>
                        <div class="col-sm-4">
                            <label class="form-label small fw-semibold mb-1" for="aiPromptDifficulty">Kesulitan</label>
                            <select id="aiPromptDifficulty" class="form-select form-select-sm">
                                <option value="mixed" selected>Campuran (LOTS–HOTS)</option>
                                <option value="hots">Fokus HOTS</option>
                                <option value="basic">Dasar–Menengah</option>
                            </select>
                        </div>
                    </div>

                    <!-- Menu Advance (tersembunyi by default agar pemula tidak kewalahan) -->
                    <div class="mb-3">
                        <button type="button"
                                class="btn btn-link btn-sm text-decoration-none px-0 fw-semibold d-inline-flex align-items-center gap-1"
                                data-bs-toggle="collapse"
                                data-bs-target="#collapseAiAdvance"
                                aria-expanded="false"
                                aria-controls="collapseAiAdvance">
                            <i class="bi bi-sliders"></i>
                            <span>Pengaturan Lanjutan (Advance)</span>
                            <span id="aiAdvanceBadge" class="badge text-bg-primary ms-1 d-none"></span>
                        </button>
                        <div class="collapse mt-2" id="collapseAiAdvance">
                            <div class="border rounded-3 bg-light p-3">
                                <div class="d-flex justify-content-between align-items-center mb-2">
                                    <div class="small fw-semibold text-secondary">Komposisi Tipe Soal Eksak (Opsional)</div>
                                    <button type="button" class="btn btn-outline-secondary btn-sm py-0 px-2" id="btnResetAiAdvance" style="font-size: 0.75rem;">
                                        Reset ke Otomatis
                                    </button>
                                </div>
                                <div class="small text-muted mb-2">
                                    Isi jumlah spesifik per tipe jika ingin mengunci komposisi (bukan keputusan AI). Biarkan <code>0</code> semua untuk mode otomatis.
                                </div>
                                <div class="row g-2 mb-2">
                                    <div class="col-6 col-sm-4">
                                        <label class="form-label small mb-1" for="advCountPg">PG Tunggal</label>
                                        <input type="number" id="advCountPg" class="form-control form-control-sm" min="0" max="200" value="0">
                                    </div>
                                    <div class="col-6 col-sm-4">
                                        <label class="form-label small mb-1" for="advCountPgk">PG Kompleks</label>
                                        <input type="number" id="advCountPgk" class="form-control form-control-sm" min="0" max="200" value="0">
                                    </div>
                                    <div class="col-6 col-sm-4">
                                        <label class="form-label small mb-1" for="advCountEsai">Esai</label>
                                        <input type="number" id="advCountEsai" class="form-control form-control-sm" min="0" max="200" value="0">
                                    </div>
                                    <div class="col-6 col-sm-6">
                                        <label class="form-label small mb-1" for="advCountMatch">Menjodohkan</label>
                                        <input type="number" id="advCountMatch" class="form-control form-control-sm" min="0" max="200" value="0">
                                    </div>
                                    <div class="col-12 col-sm-6">
                                        <label class="form-label small mb-1" for="advCountTf">Benar / Salah</label>
                                        <input type="number" id="advCountTf" class="form-control form-control-sm" min="0" max="200" value="0">
                                    </div>
                                </div>
                                <div>
                                    <label class="form-label small mb-1" for="advCustomNotes">Catatan Khusus Guru (Opsional)</label>
                                    <textarea id="advCustomNotes" class="form-control form-control-sm" rows="2" placeholder="Misal: Fokus Bab 3 Fotosintesis, gunakan 4 opsi A-D, bahasa ramah siswa kelas 5..."></textarea>
                                </div>
                                <div id="aiAdvanceError" class="alert alert-danger py-2 px-3 small mt-2 mb-0 d-none" role="alert"></div>
                            </div>
                        </div>
                    </div>

                    <!-- Tab AI (dioptimalkan per arsitektur model) -->
                    <ul class="nav nav-pills nav-fill gap-1 mb-2 small" id="aiPromptTabs" role="tablist">
                        <li class="nav-item" role="presentation">
                            <button type="button" class="nav-link active py-1 px-2 fw-semibold" data-provider="claude" role="tab" aria-selected="true">Claude</button>
                        </li>
                        <li class="nav-item" role="presentation">
                            <button type="button" class="nav-link py-1 px-2 fw-semibold" data-provider="chatgpt" role="tab" aria-selected="false">ChatGPT</button>
                        </li>
                        <li class="nav-item" role="presentation">
                            <button type="button" class="nav-link py-1 px-2 fw-semibold" data-provider="gemini" role="tab" aria-selected="false">Gemini</button>
                        </li>
                        <li class="nav-item" role="presentation">
                            <button type="button" class="nav-link py-1 px-2 fw-semibold" data-provider="universal" role="tab" aria-selected="false">Universal</button>
                        </li>
                    </ul>

                    <div id="aiPromptMeta" class="small text-muted mb-2">
                        Dioptimalkan dengan XML tags terstruktur untuk <strong>Claude</strong> — bahasa soal otomatis mengikuti bahasa materi lampiran.
                    </div>

                    <textarea id="aiPromptOutput" class="form-control font-monospace small bg-light" rows="12" readonly aria-label="Prompt AI siap salin" style="resize: vertical; font-size: 0.78rem; line-height: 1.45;"></textarea>
                    <div id="aiPromptCopyStatus" class="small text-success mt-1" role="status" style="min-height: 1.25rem;"></div>

                    <!-- Accordion Panduan Format Manual (Opsional) -->
                    <div class="accordion mt-2" id="manualFormatAccordion">
                        <div class="accordion-item border rounded-3 overflow-hidden">
                            <h2 class="accordion-header" id="headingManualFormat">
                                <button class="accordion-button collapsed py-2 small fw-semibold bg-light" type="button" data-bs-toggle="collapse" data-bs-target="#collapseManualFormat" aria-expanded="false" aria-controls="collapseManualFormat">
                                    <i class="bi bi-book me-2"></i> Lihat Panduan Format Manual (Opsional)
                                </button>
                            </h2>
                            <div id="collapseManualFormat" class="accordion-collapse collapse" aria-labelledby="headingManualFormat" data-bs-parent="#manualFormatAccordion">
                                <div class="accordion-body p-3">
                                    <div class="bg-light p-2 border rounded font-monospace small mb-2" style="max-height: 200px; overflow-y: auto;">
1. Siapa penemu bola lampu?<br>
A. Albert Einstein<br>
*B. Thomas Alva Edison<br>
C. Isaac Newton<br>
<br>
2. /<br>
Bacalah pernyataan berikut:<br>
1) Suhu air naik 2°C per menit.<br>
2) Volume tetap konstan.<br>
Kesimpulan yang tepat adalah...<br>
\<br>
*A. Air memanas stabil<br>
B. Air membeku<br>
<br>
3. Jelaskan pentingnya menjaga lingkungan.<br>
Tipe: Esai<br>
<br>
4. Pasangkan negara dengan ibukotanya!<br>
Tipe: Menjodohkan<br>
[Tabel 2 kolom: Negara | Ibukota]
                                    </div>
                                    <ul class="text-muted small mb-0 ps-3">
                                        <li class="mb-1">Soal baru diawali angka polos (<code>1.</code> / <code>1)</code>) atau List/Numbering bawaan Word.</li>
                                        <li class="mb-1"><strong>PG / PG Kompleks:</strong> opsi <code>A.</code>–<code>D.</code>, tandai benar dengan <code>*</code> (mis. <code>*B.</code>). Lebih dari satu <code>*</code> otomatis menjadi PG Kompleks.</li>
                                        <li class="mb-1"><strong>Soal paragraf panjang / sub-poin:</strong> bungkus badan soal dengan <code>/</code> di awal dan <code>\</code> di akhir (selalu tutup <code>\</code> sebelum opsi <code>A.</code>).</li>
                                        <li class="mb-1"><strong>Esai:</strong> tanpa opsi A–D; opsional <code>Tipe: Esai</code> atau <code>Jawaban: ...</code>.</li>
                                        <li class="mb-1"><strong>Menjodohkan / Benar-Salah:</strong> tulis <code>Tipe: Menjodohkan</code> atau <code>Tipe: Benar/Salah</code> + tabel 2 kolom di bawahnya (kolom kanan <code>Benar</code>/<code>Salah</code> untuk Benar/Salah).</li>
                                        <li>Mendukung gambar, tabel referensi biasa, dan teks Arab/RTL (<code>١.</code>, <code>أ.</code>, <code>ب.</code>).</li>
                                    </ul>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script src="<?= base_url('assets/word-import-prompts.js?v=' . filemtime(FCPATH . 'assets/word-import-prompts.js')) ?>"></script>
<script src="<?= base_url('assets/admin-import.js?v=' . filemtime(FCPATH . 'assets/admin-import.js')) ?>"></script>
<script>
document.addEventListener('DOMContentLoaded', function() {
    const moduleSelect = document.getElementById('moduleSelect');
    const newModuleGroup = document.getElementById('newModuleGroup');
    const newModuleInput = document.querySelector('input[name="new_module_name"]');
    const importForm = document.getElementById('importForm');

    // ── AI Prompt Optimizer (Claude, ChatGPT, Gemini, Universal) ─────────────
    const aiPromptOutput = document.getElementById('aiPromptOutput');
    const aiPromptMeta = document.getElementById('aiPromptMeta');
    const aiPromptTabs = document.getElementById('aiPromptTabs');
    const aiPromptCount = document.getElementById('aiPromptCount');
    const aiPromptLevel = document.getElementById('aiPromptLevel');
    const aiPromptDifficulty = document.getElementById('aiPromptDifficulty');
    const aiAdvanceBadge = document.getElementById('aiAdvanceBadge');
    const advCountPg = document.getElementById('advCountPg');
    const advCountPgk = document.getElementById('advCountPgk');
    const advCountEsai = document.getElementById('advCountEsai');
    const advCountMatch = document.getElementById('advCountMatch');
    const advCountTf = document.getElementById('advCountTf');
    const advCustomNotes = document.getElementById('advCustomNotes');
    const aiAdvanceError = document.getElementById('aiAdvanceError');
    const btnResetAiAdvance = document.getElementById('btnResetAiAdvance');
    const btnCopyAiPrompt = document.getElementById('btnCopyAiPrompt');
    const aiPromptCopyStatus = document.getElementById('aiPromptCopyStatus');
    const PROVIDER_META = {
        claude: 'Dioptimalkan dengan XML tags terstruktur untuk Claude — bahasa soal otomatis mengikuti bahasa materi lampiran.',
        chatgpt: 'Dioptimalkan dengan struktur Markdown + instruksi python-docx (.docx langsung) untuk ChatGPT.',
        gemini: 'Dioptimalkan dengan instruksi direktif ringkas & task anchor akhir untuk Gemini.',
        universal: 'Format universal bersih untuk DeepSeek, Qwen, Grok, Llama, atau model AI lainnya.',
    };
    let activeProvider = 'claude';

    function renderAiPrompt() {
        if (!aiPromptOutput || !window.WordImportPrompts) return;
        const countVal = aiPromptCount ? aiPromptCount.value : '20';
        const composition = {
            pg: advCountPg ? advCountPg.value : 0,
            pg_kompleks: advCountPgk ? advCountPgk.value : 0,
            esai: advCountEsai ? advCountEsai.value : 0,
            menjodohkan: advCountMatch ? advCountMatch.value : 0,
            benar_salah: advCountTf ? advCountTf.value : 0,
        };
        const customNotes = advCustomNotes ? advCustomNotes.value.trim() : '';
        const validation = window.WordImportPrompts.validateComposition
            ? window.WordImportPrompts.validateComposition(composition, countVal)
            : { valid: true, state: 'auto', total: 0, max: null, message: '' };

        if (!validation.valid) {
            if (aiAdvanceError) {
                aiAdvanceError.textContent = validation.message;
                aiAdvanceError.classList.remove('d-none');
            }
            if (aiAdvanceBadge) {
                aiAdvanceBadge.textContent = `Melebihi batas (${validation.total}/${validation.max})`;
                aiAdvanceBadge.classList.remove('d-none', 'text-bg-primary');
                aiAdvanceBadge.classList.add('text-bg-danger');
            }
            if (btnCopyAiPrompt) btnCopyAiPrompt.disabled = true;
            aiPromptOutput.value = '[ILLEGAL STATE] ' + validation.message;
            if (aiPromptCopyStatus) {
                aiPromptCopyStatus.textContent = '';
            }
            return;
        }

        if (aiAdvanceError) {
            aiAdvanceError.textContent = '';
            aiAdvanceError.classList.add('d-none');
        }
        if (btnCopyAiPrompt) btnCopyAiPrompt.disabled = false;

        if (aiAdvanceBadge) {
            aiAdvanceBadge.classList.remove('text-bg-danger');
            aiAdvanceBadge.classList.add('text-bg-primary');
            if (validation.total > 0) {
                aiAdvanceBadge.textContent = validation.max
                    ? `Aktif: ${validation.total}/${validation.max} soal`
                    : `Aktif: ${validation.total} soal`;
                aiAdvanceBadge.classList.remove('d-none');
            } else if (customNotes !== '') {
                aiAdvanceBadge.textContent = 'Catatan aktif';
                aiAdvanceBadge.classList.remove('d-none');
            } else {
                aiAdvanceBadge.textContent = '';
                aiAdvanceBadge.classList.add('d-none');
            }
        }

        const prompt = window.WordImportPrompts.generatePrompt(activeProvider, {
            count: countVal,
            level: aiPromptLevel ? aiPromptLevel.value : 'auto',
            difficulty: aiPromptDifficulty ? aiPromptDifficulty.value : 'mixed',
            composition: composition,
            custom_notes: customNotes,
        });
        aiPromptOutput.value = prompt;
        if (aiPromptMeta) {
            aiPromptMeta.textContent = PROVIDER_META[activeProvider] || PROVIDER_META.universal;
        }
    }

    if (aiPromptTabs) {
        aiPromptTabs.addEventListener('click', function(e) {
            const btn = e.target.closest ? e.target.closest('button[data-provider]') : null;
            if (!btn) return;
            activeProvider = btn.getAttribute('data-provider') || 'claude';
            aiPromptTabs.querySelectorAll('button[data-provider]').forEach(el => {
                const isActive = el === btn;
                el.classList.toggle('active', isActive);
                el.setAttribute('aria-selected', isActive ? 'true' : 'false');
            });
            renderAiPrompt();
        });
    }
    [aiPromptCount, aiPromptLevel, aiPromptDifficulty].forEach(sel => {
        if (sel) sel.addEventListener('change', renderAiPrompt);
    });
    [advCountPg, advCountPgk, advCountEsai, advCountMatch, advCountTf, advCustomNotes].forEach(el => {
        if (el) el.addEventListener('input', renderAiPrompt);
    });
    if (btnResetAiAdvance) {
        btnResetAiAdvance.addEventListener('click', function() {
            [advCountPg, advCountPgk, advCountEsai, advCountMatch, advCountTf].forEach(el => {
                if (el) el.value = '0';
            });
            if (advCustomNotes) advCustomNotes.value = '';
            renderAiPrompt();
        });
    }
    if (btnCopyAiPrompt && aiPromptOutput) {
        btnCopyAiPrompt.addEventListener('click', async function() {
            const text = aiPromptOutput.value || '';
            let copied = false;
            try {
                if (navigator.clipboard && navigator.clipboard.writeText) {
                    await navigator.clipboard.writeText(text);
                    copied = true;
                }
            } catch (_) {}
            if (!copied) {
                aiPromptOutput.focus();
                aiPromptOutput.select();
                try { copied = document.execCommand('copy'); } catch (_) {}
            }
            if (aiPromptCopyStatus) {
                aiPromptCopyStatus.textContent = copied
                    ? 'Prompt tersalin! Tempel ke AI bersama lampiran materi Anda.'
                    : 'Gagal menyalin otomatis — silakan blok teks di atas lalu tekan Ctrl+C.';
                aiPromptCopyStatus.classList.toggle('text-success', copied);
                aiPromptCopyStatus.classList.toggle('text-danger', !copied);
            }
        });
    }
    renderAiPrompt();

    moduleSelect.addEventListener('change', function() {
        if (this.value === 'new') {
            newModuleGroup.style.display = 'block';
        } else {
            newModuleGroup.style.display = 'none';
        }
    });

    const BANK_SOAL_URL = '<?= base_url('admin/questions') ?>';

    function statCard(count, label, tone, icon) {
        return `
            <div class="col-4">
                <div class="border border-${tone}-subtle bg-${tone}-subtle rounded-3 py-3 px-2 h-100">
                    <div class="text-${tone} fs-3 fw-bold lh-1">${count}</div>
                    <div class="small text-muted mt-1"><i class="bi ${icon} me-1"></i>${label}</div>
                </div>
            </div>`;
    }

    // Ringkasan berisi teks biasa, termasuk kutip dan simbol dari sel tabel.
    // Escape tepat di batas HTML agar karakter tampil tanpa menjadi markup.
    function escapeImportText(value) {
        return String(value ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
    }

    function listSection(title, rows, more, tone, renderReason) {
        if (!rows || rows.length === 0) {
            return '';
        }

        let html = `<div class="mt-3 text-start">
            <div class="fw-semibold text-${tone} mb-1"><i class="bi bi-list-ul me-1"></i>${title}</div>
            <ul class="list-group list-group-flush small" style="max-height: 220px; overflow-y: auto;">`;

        rows.forEach(row => {
            html += `<li class="list-group-item px-2 py-2">
                <div class="fw-semibold" dir="auto">${escapeImportText(row.soal)}</div>
                <div class="text-muted">${renderReason(row)}</div>
            </li>`;
        });

        html += '</ul>';
        if (more > 0) {
            html += `<div class="small text-muted mt-1">...dan ${more} soal lainnya.</div>`;
        }

        return html + '</div>';
    }

    function renderDiagnosticsBlock(items, tone, title) {
        if (!items || items.length === 0) return '';
        let html = `<div class="mt-3 text-start">
            <div class="fw-semibold text-${tone} mb-2"><i class="bi ${tone === 'danger' ? 'bi-x-octagon-fill' : 'bi-exclamation-triangle-fill'} me-1"></i>${title}</div>
            <div class="d-flex flex-column gap-2" style="max-height: 260px; overflow-y: auto;">`;

        items.forEach(item => {
            const code = escapeImportText(item.code || (tone === 'danger' ? 'ERR' : 'WARN'));
            const loc = item.paragraph ? `Paragraf #${escapeImportText(item.paragraph)}` : '';
            const snippet = item.snippet ? `<div class="font-monospace small text-muted bg-light rounded px-2 py-1 mt-1" dir="auto">${escapeImportText(item.snippet)}</div>` : '';
            const help = item.help ? `<div class="small text-primary mt-1"><i class="bi bi-lightbulb me-1"></i><strong>Saran:</strong> ${escapeImportText(item.help)}</div>` : '';
            html += `<div class="border border-${tone}-subtle bg-white rounded-3 p-2">
                <div class="d-flex align-items-center gap-2 mb-1">
                    <span class="badge text-bg-${tone} font-monospace">${code}</span>
                    ${loc ? `<span class="small text-muted">${loc}</span>` : ''}
                </div>
                <div class="small fw-semibold">${escapeImportText(item.message || '')}</div>
                ${snippet}
                ${help}
            </div>`;
        });

        return html + '</div></div>';
    }

    function showValidationDiagnostics(res) {
        const diagnostics = res.diagnostics || [];
        const anomalies = res.anomalies || [];

        if (diagnostics.length === 0) {
            Swal.fire({
                icon: 'error',
                title: 'Validasi Format Gagal',
                text: (res.errors || []).join('\n'),
                customClass: { popup: 'rounded-4' }
            });
            return;
        }

        let html = `<p class="text-muted small mb-2">Impor dibatalkan agar tidak ada soal rusak atau kurang delimiter yang masuk ke bank soal. Perbaiki item berikut di Word lalu unggah ulang:</p>`;
        html += renderDiagnosticsBlock(diagnostics, 'danger', `${diagnostics.length} Kesalahan Ditemukan (Wajib Diperbaiki)`);
        html += renderDiagnosticsBlock(anomalies, 'warning', `${anomalies.length} Catatan Anomali`);

        Swal.fire({
            icon: 'error',
            title: 'Dokumen Ditolak — Perlu Perbaikan',
            html: html,
            width: 760,
            confirmButtonText: 'Perbaiki Dokumen',
            customClass: { popup: 'rounded-4' }
        });
    }

    function formatTypeBreakdown(byType) {
        if (!byType) return '';
        const parts = [];
        if (byType.pg > 0) parts.push(`${byType.pg} PG`);
        if (byType.pg_kompleks > 0) parts.push(`${byType.pg_kompleks} PG Kompleks`);
        if (byType.esai > 0) parts.push(`${byType.esai} Esai`);
        if (byType.menjodohkan > 0) parts.push(`${byType.menjodohkan} Menjodohkan`);
        if (byType.benar_salah > 0) parts.push(`${byType.benar_salah} Benar/Salah`);
        return parts.length > 0 ? ` (${parts.join(', ')})` : '';
    }

    function showPreviewConfirm(res) {
        const s = res.summary || { total: 0, siap_masuk: 0, duplikat: 0, anomali: 0, by_type: {} };
        const siap = s.siap_masuk || 0;
        const typeText = formatTypeBreakdown(s.by_type);

        let html = `<p class="mb-3">Di dokumen ini terdeteksi <strong>${siap} soal</strong> siap masuk${escapeImportText(typeText)} untuk Subjek <strong>${escapeImportText(res.subject)}</strong>.${siap > 0 ? ' Lanjutkan masukkan ke bank soal?' : ''}</p>
            <div class="row g-2 text-center">
                ${statCard(siap, 'Siap Masuk', 'success', 'bi-check-circle')}
                ${statCard(s.duplikat || 0, 'Duplikat', 'warning', 'bi-files')}
                ${statCard(s.anomali || 0, 'Anomali', (s.anomali || 0) > 0 ? 'warning' : 'secondary', 'bi-exclamation-triangle')}
            </div>`;

        html += renderDiagnosticsBlock(res.anomalies, 'warning', 'Catatan Anomali (Periksa Sebelum Memasukkan)');

        if (res.preview_items && res.preview_items.length > 0) {
            html += `<div class="mt-3 text-start">
                <div class="fw-semibold text-secondary mb-1"><i class="bi bi-eye me-1"></i>Ringkasan Soal Terbaca</div>
                <ul class="list-group list-group-flush small" style="max-height: 200px; overflow-y: auto;">`;
            res.preview_items.forEach(item => {
                const badge = `<span class="badge text-bg-light border me-1">${escapeImportText(item.type_label)}</span>`;
                const delim = item.delimited ? `<span class="badge text-bg-info-subtle text-info-emphasis border me-1">/…\\</span>` : '';
                html += `<li class="list-group-item px-2 py-1 d-flex align-items-start gap-2">
                    <span class="text-muted font-monospace">#${item.no}</span>
                    <div class="flex-grow-1" dir="auto">${badge}${delim}${escapeImportText(item.snippet)}</div>
                </li>`;
            });
            html += '</ul>';
            if ((res.preview_items_more || 0) > 0) {
                html += `<div class="small text-muted mt-1">...dan ${res.preview_items_more} soal lainnya.</div>`;
            }
            html += '</div>';
        }

        html += listSection(
            'Duplikat (akan dilewati)', res.duplicates, res.duplicates_more, 'warning',
            row => escapeImportText(row.alasan)
        );
        html += listSection(
            'Peringatan Gambar (soal tetap bisa masuk, cek gambarnya)', res.warnings, res.warnings_more, 'info',
            row => (row.alasan || []).map(escapeImportText).join('<br>')
        );

        Swal.fire({
            icon: siap === 0 ? 'info' : ((s.anomali || 0) > 0 ? 'warning' : 'question'),
            title: siap > 0 ? `Konfirmasi Import (${siap} Soal)` : 'Semua Soal Sudah Ada (Duplikat)',
            html: html,
            width: 760,
            showCancelButton: siap > 0,
            confirmButtonText: siap > 0 ? `Ya, Masukkan ${siap} Soal` : 'Tutup',
            cancelButtonText: 'Batal',
            customClass: { popup: 'rounded-4' }
        }).then(result => {
            if (siap > 0 && result.isConfirmed) {
                runWordImport(false, false);
            }
        });
    }

    function showImportSummary(res) {
        const s = res.summary || { total: 0, masuk: 0, duplikat: 0, ditolak: 0 };
        const masuk = s.masuk || 0;

        let html = `<p class="text-muted mb-3">${s.total} soal terbaca dari dokumen untuk Subjek
            <strong>${escapeImportText(res.subject)}</strong>.</p>
            <div class="row g-2 text-center">
                ${statCard(masuk, 'Masuk', 'success', 'bi-check-circle')}
                ${statCard(s.duplikat || 0, 'Duplikat', 'warning', 'bi-files')}
                ${statCard(s.ditolak || 0, 'Ditolak', 'danger', 'bi-x-circle')}
            </div>`;

        html += listSection(
            'Duplikat (tidak disimpan)', res.duplicates, res.duplicates_more, 'warning',
            row => escapeImportText(row.alasan)
        );
        html += listSection(
            'Ditolak (perlu diperbaiki)', res.rejected, res.rejected_more, 'danger',
            row => (row.alasan || []).map(escapeImportText).join('<br>')
        );
        html += listSection(
            'Peringatan Gambar (soal tetap masuk, cek gambarnya)', res.warnings, res.warnings_more, 'info',
            row => (row.alasan || []).map(escapeImportText).join('<br>')
        );

        Swal.fire({
            icon: masuk > 0 ? 'success' : 'warning',
            title: masuk > 0 ? 'Import Selesai' : 'Tidak Ada Soal yang Masuk',
            html: html,
            width: 720,
            showCancelButton: masuk > 0,
            confirmButtonText: masuk > 0 ? 'Ke Bank Soal' : 'Perbaiki Dokumen',
            cancelButtonText: 'Tetap di Sini',
            customClass: { popup: 'rounded-4' }
        }).then(result => {
            if (masuk > 0 && result.isConfirmed) {
                window.location.href = BANK_SOAL_URL;
            }
        });
    }

    const jobKey = 'cbt-import:<?= (int) session('user_id') ?>:word';
    const statusBase = '<?= base_url('admin/imports/status') ?>/';
    let importBusy = false;
    async function runWordImport(resume, dryRun = true) {
        if (importBusy) return;
        importBusy = true;
        const btn = document.getElementById('btnSubmit');
        const progress = document.getElementById('wordImportProgress');
        btn.disabled = true;
        progress.textContent = resume ? 'Membaca progres impor...'
            : (dryRun ? 'Menganalisis dan memvalidasi dokumen...' : 'Mengunggah & menyimpan soal...');
        const update = job => {
            const phase = job.progress && job.progress.phase;
            progress.textContent = phase === 'parsing' ? 'Membaca dan memvalidasi dokumen di latar belakang...'
                : phase === 'saving' ? 'Menyimpan soal dan jawaban...'
                : job.message || 'Menunggu giliran impor.';
        };
        try {
            let res;
            if (resume) {
                res = await AdminImport.resume(statusBase, jobKey, update);
            } else {
                const fd = new FormData(importForm);
                fd.set('dry_run', dryRun ? '1' : '0');
                res = await AdminImport.submit(importForm.action, fd, statusBase, jobKey, update);
            }
            if (!res) return;
            if (res.status === 'validation_error') {
                showValidationDiagnostics(res);
            } else if (res.status === 'preview') {
                showPreviewConfirm(res);
            } else if (res.status === 'success') {
                showImportSummary(res);
            } else {
                Swal.fire({ icon: 'error', title: 'Gagal Import', text: res.message || 'Dokumen tidak dapat diimpor.' });
            }
        } catch (error) {
            progress.textContent = error.message + (AdminImport.pending(jobKey) ? ' Job tetap tersimpan. Tekan Lanjutkan Memantau untuk membaca progres kembali.' : '');
        } finally {
            importBusy = false;
            btn.disabled = false;
            btn.textContent = AdminImport.pending(jobKey) ? 'Lanjutkan Memantau' : 'Proses Import Soal';
        }
    }
    importForm.addEventListener('submit', function(e) {
        e.preventDefault();
        if (AdminImport.pending(jobKey)) { runWordImport(true); return; }

        const moduleId = moduleSelect.value;
        const newModuleName = newModuleInput.value.trim();
        const subjectInput = document.querySelector('input[name="subject_name"]');
        const subjectName = subjectInput.value.trim();
        const fileInput = document.querySelector('input[name="word_file"]');

        // SweetAlert2 Client Validation Enforcements
        if (!moduleId) {
            Swal.fire({
                icon: 'warning',
                title: 'Modul Belum Dipilih',
                text: 'Silakan pilih Modul terlebih dahulu.',
                customClass: { popup: 'rounded-4' }
            });
            return;
        }

        if (moduleId === 'new' && !newModuleName) {
            Swal.fire({
                icon: 'warning',
                title: 'Nama Modul Kosong',
                text: 'Silakan isi nama untuk modul baru.',
                customClass: { popup: 'rounded-4' }
            });
            return;
        }

        if (!subjectName) {
            Swal.fire({
                icon: 'warning',
                title: 'Nama Subjek Kosong',
                text: 'Silakan isi nama Subjek terlebih dahulu.',
                customClass: { popup: 'rounded-4' }
            });
            return;
        }

        if (!fileInput.files || fileInput.files.length === 0) {
            Swal.fire({
                icon: 'warning',
                title: 'File Belum Dipilih',
                text: 'Silakan pilih file dokumen Word (.docx) untuk diimport.',
                customClass: { popup: 'rounded-4' }
            });
            return;
        }

        const fileName = fileInput.files[0].name;
        if (!fileName.toLowerCase().endsWith('.docx')) {
            Swal.fire({
                icon: 'error',
                title: 'Format File Salah',
                text: 'Hanya file dokumen dengan ekstensi .docx yang didukung.',
                customClass: { popup: 'rounded-4' }
            });
            return;
        }

        runWordImport(false);
    });
    if (AdminImport.pending(jobKey)) runWordImport(true);
});
</script>
<?= $this->endSection() ?>
