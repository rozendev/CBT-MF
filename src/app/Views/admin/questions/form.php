<?= $this->extend('layouts/admin') ?>

<?= $this->section('page_title') ?><?= $question ? 'Edit Soal' : 'Tambah Soal Baru' ?><?= $this->endSection() ?>

<?= $this->section('styles') ?>
<link href="<?= base_url('vendor/quill/quill.snow.css') ?>" rel="stylesheet">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/katex@0.16.9/dist/katex.min.css">
<style>
    .answer-row { transition: all 0.2s ease; }
    .answer-row:hover { background-color: #f8f9fa; }
    .ql-editor { font-size: 1rem; min-height: 150px; }
    .ql-editor img { max-width: 100%; height: auto; cursor: zoom-in; }
    .ql-toolbar.ql-snow { border: none; border-bottom: 1px solid #dee2e6; }
    .ql-snow .ql-picker.ql-size { width: 80px; }
    .ql-snow .ql-picker.ql-size .ql-picker-label[data-value]::before,
    .ql-snow .ql-picker.ql-size .ql-picker-item[data-value]::before { content: attr(data-value); }
    .image-limit-hint {
        font-size: 11px;
        color: #6c757d;
        padding: 4px 12px;
        background: #f8f9fa;
        border-bottom: 1px solid #dee2e6;
    }
</style>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<form action="<?= base_url('/admin/questions/' . ($question ? 'update/'.$question->id : 'store')) ?>" method="POST">
    <?= csrf_field() ?>
    
    <div class="row g-4">
        <!-- Kolom Kiri: Editor Soal & Jawaban -->
        <div class="col-lg-8">
            <?php if (session()->has('errors')): ?>
                <div class="alert alert-danger rounded-3">
                    <ul class="mb-0 ps-3">
                    <?php foreach (session('errors') as $error): ?>
                        <li><?= esc($error) ?></li>
                    <?php endforeach ?>
                    </ul>
                </div>
            <?php endif ?>

            <!-- Editor Soal -->
            <div class="card mb-4 shadow-sm">
                <div class="card-header bg-white border-bottom py-3">
                    <h6 class="m-0 fw-bold text-primary"><i class="bi bi-pencil-square me-2"></i>Teks Pertanyaan</h6>
                </div>
                <div class="card-body p-0">
                    <div id="editor-description" style="min-height: 200px; border: none;"><?= old('description', $question->description ?? '') ?></div>
                    <div class="image-limit-hint"><i class="bi bi-info-circle me-1"></i>Gambar otomatis dikecilkan jika lebih dari 1920px. Maksimal upload: 5 MB. Format: JPG, PNG, GIF, WebP.</div>
                    <textarea style="display: none;" id="description" name="description"><?= old('description', $question->description ?? '') ?></textarea>
                </div>
            </div>

            <!-- Pilihan Jawaban -->
            <div class="card shadow-sm" id="answers-card">
                <div class="card-header bg-white border-bottom py-3 d-flex justify-content-between align-items-center">
                    <h6 class="m-0 fw-bold text-primary"><i class="bi bi-list-check me-2"></i>Pilihan Jawaban</h6>
                    <button type="button" class="btn btn-sm btn-outline-primary rounded-pill" onclick="addAnswerRow()">
                        <i class="bi bi-plus"></i> Tambah Opsi
                    </button>
                </div>
                <div class="card-body p-0" id="answers-container">
                    <!-- Placeholder Jawaban (Di-render via JS tergantung tipe) -->
                </div>
            </div>
            
            <!-- Penjelasan (Opsional) -->
            <div class="card shadow-sm mt-4">
                <div class="card-header bg-white border-bottom py-3">
                    <h6 class="m-0 fw-bold text-secondary"><i class="bi bi-info-circle me-2"></i>Penjelasan Jawaban (Opsional)</h6>
                </div>
                <div class="card-body p-0">
                    <div id="editor-explanation" style="min-height: 150px; border: none;"><?= old('explanation', $question->explanation ?? '') ?></div>
                    <textarea style="display: none;" id="explanation" name="explanation"><?= old('explanation', $question->explanation ?? '') ?></textarea>
                </div>
                <div class="card-footer bg-white border-top py-2">
                    <div class="form-text">Penjelasan ini dapat ditampilkan kepada siswa setelah ujian selesai.</div>
                </div>
            </div>
        </div>

        <!-- Kolom Kanan: Pengaturan Soal -->
        <div class="col-lg-4">
            <div class="card shadow-sm sticky-top" style="top: 80px; z-index: 1;">
                <div class="card-header bg-white border-bottom py-3">
                    <h6 class="m-0 fw-bold"><i class="bi bi-gear me-2"></i>Pengaturan Soal</h6>
                </div>
                <div class="card-body">
                    <div class="mb-3">
                        <label class="form-label fw-semibold small text-muted">Subjek / Topik <span class="text-danger">*</span></label>
                        <select class="form-select" name="subject_id" id="subject_id" required>
                            <option value="">-- Pilih Subjek --</option>
                            <?php 
                                $selectedSubject = old('subject_id', $subjectId ?? '');
                            ?>
                            <?php foreach ($subjectsByModule as $moduleName => $subjects): ?>
                                <optgroup label="<?= esc($moduleName) ?>">
                                    <?php foreach ($subjects as $sub): ?>
                                        <option value="<?= $sub->id ?>" <?= $selectedSubject == $sub->id ? 'selected' : '' ?>>
                                            <?= esc($sub->name) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </optgroup>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-semibold small text-muted">Topik / Bab <span class="text-muted">(opsional)</span></label>
                        <select class="form-select" name="topic_id" id="topic_id">
                            <option value="">Tanpa Topik (Umum)</option>
                            <?php $selectedTopic = old('topic_id', $question->topic_id ?? ''); ?>
                            <?php foreach (($topics ?? []) as $t): ?>
                                <option value="<?= $t->id ?>" <?= $selectedTopic == $t->id ? 'selected' : '' ?>>
                                    <?= esc($t->name) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <div class="form-text small">Pilih bab/kompetensi agar soal masuk ke pengelompokan topik.</div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-semibold small text-muted">Tipe Soal <span class="text-danger">*</span></label>
                        <select class="form-select" name="type" id="question_type" onchange="renderAnswerUI()" required>
                            <?php $selectedType = old('type', $question->type ?? 1); ?>
                            <option value="1" <?= $selectedType == 1 ? 'selected' : '' ?>>Pilihan Ganda (1 Benar)</option>
                            <option value="2" <?= $selectedType == 2 ? 'selected' : '' ?>>Pilihan Ganda (Banyak Benar)</option>
                            <option value="3" <?= $selectedType == 3 ? 'selected' : '' ?>>Esai / Isian Singkat</option>
                            <option value="4" <?= $selectedType == 4 ? 'selected' : '' ?>>Menjodohkan (Pasangan)</option>
                            <option value="5" <?= $selectedType == 5 ? 'selected' : '' ?>>Pilihan Ganda Kompleks (Benar/Salah)</option>
                        </select>
                    </div>

                    <?php $selectedMode = old('answer_mode', $question->answer_mode ?? 'exact'); ?>
                    <div class="mb-3" id="answer_mode_wrap" style="display:none">
                        <label class="form-label fw-semibold small text-muted">Cara Penilaian <span class="text-danger">*</span></label>
                        <select class="form-select" name="answer_mode" id="answer_mode" onchange="renderAnswerUI()">
                            <option value="exact" <?= $selectedMode === 'manual' ? '' : 'selected' ?>>Isian Singkat — dinilai otomatis</option>
                            <option value="manual" <?= $selectedMode === 'manual' ? 'selected' : '' ?>>Esai — dikoreksi guru</option>
                        </select>
                        <div class="form-text small">Isian singkat dinilai dengan mencocokkan teks persis. Esai tidak pernah dinilai mesin; nilainya menunggu koreksi Anda.</div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-semibold small text-muted">Tingkat Kesulitan (1-10) <span class="text-danger">*</span></label>
                        <input type="number" class="form-control" name="difficulty" min="1" max="10" 
                               value="<?= old('difficulty', $question->difficulty ?? 1) ?>" required>
                    </div>

                    <div class="mb-4">
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" role="switch" id="is_enabled" name="is_enabled" value="1" 
                                   <?= old('is_enabled', $question->is_enabled ?? '1') == '1' ? 'checked' : '' ?>>
                            <label class="form-check-label fw-semibold ms-2" for="is_enabled">Soal Aktif</label>
                        </div>
                    </div>

                    <div class="d-grid gap-2">
                        <button type="submit" class="btn btn-primary btn-lg">
                            <i class="bi bi-save me-1"></i> Simpan Soal
                        </button>
                        <a href="<?= base_url('/admin/questions'. ($subjectId ? '?subject_id='.$subjectId : '')) ?>" class="btn btn-light">Batal</a>
                    </div>
                </div>
            </div>
        </div>
    </div>
</form>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/katex@0.16.9/dist/katex.min.js"></script>
<script src="<?= base_url('vendor/quill/quill.js') ?>"></script>
<script>
    $(document).ready(function() {
        // ── Dropdown dinamis Topik/Bab: isi ulang sesuai subjek terpilih ──
        const topicSelect = document.getElementById('topic_id');
        function escapeHtml(s) {
            return String(s).replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
        }
        function loadTopics(subjectId, keepSelection) {
            const prev = keepSelection ? topicSelect.value : '';
            topicSelect.innerHTML = '<option value="">Tanpa Topik (Umum)</option>';
            if (!subjectId) return;
            fetch('<?= base_url('/admin/questions/topics') ?>?subject_id=' + subjectId)
                .then(r => r.json())
                .then(topics => {
                    topics.forEach(t => {
                        const opt = document.createElement('option');
                        opt.value = t.id;
                        opt.textContent = t.name;
                        topicSelect.appendChild(opt);
                    });
                    if (prev && [...topicSelect.options].some(o => o.value === prev)) {
                        topicSelect.value = prev;
                    }
                })
                .catch(() => {});
        }
        document.getElementById('subject_id').addEventListener('change', function() {
            loadTopics(this.value, false);
        });

        // Simpan ukuran sebagai inline style agar tetap tampil di luar editor.
        const fontSizes = <?= json_encode(array_map(static fn ($size) => $size . 'px', \App\Libraries\Import\WordImporter::FONT_SIZES)) ?>;
        const SizeStyle = Quill.import('attributors/style/size');
        SizeStyle.whitelist = fontSizes;
        Quill.register(SizeStyle, true);
        Quill.register(Quill.import('attributors/style/direction'), true);
        Quill.register(Quill.import('attributors/style/align'), true);

        // Quill Toolbar configuration
        const toolbarOptions = [
            [{ 'size': [false, ...fontSizes] }],
            [{ 'header': [1, 2, 3, false] }],
            ['bold', 'italic', 'underline', 'strike'],
            [{ 'color': [] }, { 'background': [] }],
            [{ 'script': 'sub'}, { 'script': 'super' }],
            [{ 'list': 'ordered'}, { 'list': 'bullet' }],
            [{ 'indent': '-1'}, { 'indent': '+1' }],
            [{ 'direction': 'rtl' }, { 'align': [] }],
            ['link', 'image', 'video', 'formula'],
            ['clean']
        ];

        // ── Guard Pelindung Konten Kaya (<math> & <table>) dari perataan Quill 1.x ──
        function hasProtectedRichContent(html) {
            return /<(?:math|table)\b/i.test(String(html || ''));
        }

        const rawInitialDesc = $('#description').val() || '';
        const rawInitialExpl = $('#explanation').val() || '';
        const richGuardState = {
            description: {
                mode: hasProtectedRichContent(rawInitialDesc) ? 'locked' : 'quill',
                originalHtml: rawInitialDesc,
                rawEditorEl: null,
            },
            explanation: {
                mode: hasProtectedRichContent(rawInitialExpl) ? 'locked' : 'quill',
                originalHtml: rawInitialExpl,
                rawEditorEl: null,
            },
        };

        // Kosongkan div target sebelum inisialisasi Quill bila mode locked aktif
        // agar Parchment Quill 1.x tidak merusak struktur <math> atau <table colspan/rowspan>.
        if (richGuardState.description.mode === 'locked') {
            document.getElementById('editor-description').innerHTML = '';
        }
        if (richGuardState.explanation.mode === 'locked') {
            document.getElementById('editor-explanation').innerHTML = '';
        }

        // Initialize Quill editors
        const quillDescription = new Quill('#editor-description', {
            theme: 'snow',
            modules: {
                toolbar: toolbarOptions
            }
        });

        const quillExplanation = new Quill('#editor-explanation', {
            theme: 'snow',
            modules: {
                toolbar: toolbarOptions
            }
        });

        function mountRichContentGuard(fieldKey, editorId, quillInstance) {
            const state = richGuardState[fieldKey];
            if (state.mode !== 'locked') return;

            const editorEl = document.getElementById(editorId);
            if (!editorEl) return;
            const prevToolbar = editorEl.previousElementSibling;
            const setQuillVisible = (visible) => {
                if (prevToolbar && prevToolbar.classList && prevToolbar.classList.contains('ql-toolbar')) {
                    prevToolbar.style.display = visible ? '' : 'none';
                }
                editorEl.style.display = visible ? '' : 'none';
            };
            setQuillVisible(false);

            const wrapper = document.createElement('div');
            wrapper.className = 'p-3 border-bottom bg-light rich-content-guard';
            wrapper.dataset.field = fieldKey;

            const notice = document.createElement('div');
            notice.className = 'd-flex flex-wrap justify-content-between align-items-center gap-2 mb-2';
            notice.innerHTML = `
                <div class="small text-dark">
                    <i class="bi bi-shield-check text-primary me-1"></i>
                    <strong>Pratinjau Konten Kaya Terkunci:</strong> Rumus <code>&lt;math&gt;</code> / tabel terstruktur dipertahankan utuh saat menyimpan perubahan opsi atau pengaturan.
                </div>
                <div class="d-flex gap-2">
                    <button type="button" class="btn btn-sm btn-outline-secondary btn-toggle-raw-html">
                        <i class="bi bi-code-slash me-1"></i>Edit HTML
                    </button>
                    <button type="button" class="btn btn-sm btn-outline-warning btn-unlock-quill">
                        <i class="bi bi-unlock me-1"></i>Buka Editor Visual
                    </button>
                </div>
            `;

            const previewBox = document.createElement('div');
            previewBox.className = 'p-3 bg-white border rounded rich-guard-preview';
            previewBox.innerHTML = state.originalHtml;

            const rawEditor = document.createElement('textarea');
            rawEditor.className = 'form-control font-monospace small mt-2';
            rawEditor.rows = 6;
            rawEditor.style.display = 'none';
            rawEditor.value = state.originalHtml;
            state.rawEditorEl = rawEditor;

            rawEditor.addEventListener('input', function() {
                previewBox.innerHTML = rawEditor.value;
            });

            notice.querySelector('.btn-toggle-raw-html').addEventListener('click', function() {
                if (state.mode === 'locked') {
                    state.mode = 'raw';
                    rawEditor.style.display = '';
                    this.classList.replace('btn-outline-secondary', 'btn-secondary');
                    this.innerHTML = '<i class="bi bi-eye me-1"></i>Kunci Pratinjau';
                } else if (state.mode === 'raw') {
                    state.originalHtml = rawEditor.value;
                    state.mode = 'locked';
                    rawEditor.style.display = 'none';
                    this.classList.replace('btn-secondary', 'btn-outline-secondary');
                    this.innerHTML = '<i class="bi bi-code-slash me-1"></i>Edit HTML';
                }
            });

            notice.querySelector('.btn-unlock-quill').addEventListener('click', async function() {
                const res = await Swal.fire({
                    icon: 'warning',
                    title: 'Buka di Editor Visual?',
                    text: 'Editor visual (Quill) tidak mendukung tag <math> dan <table colspan/rowspan>. Membukanya akan meratakan rumus atau struktur tabel saat disimpan.',
                    showCancelButton: true,
                    confirmButtonText: 'Ya, Buka & Ratakan',
                    cancelButtonText: 'Batal'
                });
                if (!res.isConfirmed) return;
                const currentHtml = state.mode === 'raw' ? rawEditor.value : state.originalHtml;
                state.mode = 'quill';
                wrapper.remove();
                setQuillVisible(true);
                quillInstance.clipboard.dangerouslyPasteHTML(currentHtml);
            });

            wrapper.appendChild(notice);
            wrapper.appendChild(previewBox);
            wrapper.appendChild(rawEditor);
            editorEl.parentNode.insertBefore(wrapper, editorEl);
        }

        mountRichContentGuard('description', 'editor-description', quillDescription);
        mountRichContentGuard('explanation', 'editor-explanation', quillExplanation);

        // Reusable upload function
        async function uploadImageFile(file, quill) {
            const maxSizeMB = 5;
            const fileSizeMB = file.size / (1024 * 1024);
            
            if (fileSizeMB > maxSizeMB) {
                Swal.fire({
                    icon: 'error',
                    title: 'File Terlalu Besar',
                    text: `Ukuran file ${fileSizeMB.toFixed(1)} MB melebihi batas maksimal ${maxSizeMB} MB. Silakan kompres gambar terlebih dahulu.`,
                    confirmButtonText: 'OK'
                });
                return;
            }

            const formData = new FormData();
            formData.append('image', file);
            
            const csrfName = '<?= csrf_token() ?>';
            let csrfHash = '<?= csrf_hash() ?>';
            formData.append(csrfName, csrfHash);

            const Toast = Swal.mixin({
                toast: true,
                position: 'top-end',
                showConfirmButton: false,
                timer: 3000,
                timerProgressBar: true
            });
            
            Toast.fire({ icon: 'info', title: 'Mengunggah gambar...' });

            try {
                const res = await $.ajax({
                    url: '<?= base_url('/admin/questions/upload-image') ?>',
                    type: 'POST',
                    data: formData,
                    processData: false,
                    contentType: false,
                    dataType: 'json'
                });

                if (res.status === 'success' && res.url) {
                    const range = quill.getSelection(true);
                    quill.insertEmbed(range.index, 'image', res.url);
                    quill.setSelection(range.index + 1);
                    Toast.fire({ icon: 'success', title: 'Gambar berhasil diunggah' });
                } else {
                    Swal.fire({
                        icon: 'error',
                        title: 'Gagal Mengunggah',
                        text: res.message || 'Terjadi kesalahan saat mengunggah gambar.',
                        confirmButtonText: 'OK'
                    });
                }
            } catch (err) {
                console.error(err);
                Swal.fire({
                    icon: 'error',
                    title: 'Error',
                    text: 'Terjadi kesalahan saat mengunggah gambar. Pastikan koneksi internet stabil.',
                    confirmButtonText: 'OK'
                });
            }
        }

        // Setup image upload handler for Quill (server-side URL uploads)
        function setupImageUpload(quill) {
            const toolbar = quill.getModule('toolbar');
            
            // 1. Toolbar button handler
            toolbar.addHandler('image', function() {
                const input = document.createElement('input');
                input.setAttribute('type', 'file');
                input.setAttribute('accept', 'image/*');
                input.click();
                input.onchange = () => {
                    const file = input.files[0];
                    if (file) uploadImageFile(file, quill);
                };
            });

            // 2. Intercept Paste (Ctrl+V)
            quill.root.addEventListener('paste', function(e) {
                if (e.clipboardData && e.clipboardData.items) {
                    const items = e.clipboardData.items;
                    for (let i = 0; i < items.length; i++) {
                        if (items[i].type.indexOf('image') !== -1) {
                            e.preventDefault();
                            const file = items[i].getAsFile();
                            uploadImageFile(file, quill);
                            return;
                        }
                    }
                }
            });

            // 3. Intercept Drop
            quill.root.addEventListener('drop', function(e) {
                if (e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files.length) {
                    const file = e.dataTransfer.files[0];
                    if (file.type.indexOf('image') !== -1) {
                        e.preventDefault();
                        uploadImageFile(file, quill);
                        return;
                    }
                }
            });
        }

        setupImageUpload(quillDescription);
        setupImageUpload(quillExplanation);

        // Initialize answers UI
        renderAnswerUI();

        // Hook for form submission to copy Quill content & handle Type 4/5
        $('form').on('submit', function(e) {
            function resolveProtectedEditorValue(fieldKey, quillInstance) {
                const state = richGuardState[fieldKey];
                let html = '';
                if (state.mode === 'locked') {
                    html = state.originalHtml;
                } else if (state.mode === 'raw' && state.rawEditorEl) {
                    html = state.rawEditorEl.value;
                } else {
                    html = quillInstance.root.innerHTML;
                }
                return html.trim() === '<p><br></p>' ? '' : html;
            }

            // Get HTML from protected state or Quill and clean empty editor values
            let descHtml = resolveProtectedEditorValue('description', quillDescription);
            let explHtml = resolveProtectedEditorValue('explanation', quillExplanation);

            if (descHtml === '') {
                e.preventDefault();
                Swal.fire('Validasi Gagal', 'Teks pertanyaan tidak boleh kosong!', 'warning');
                return false;
            }

            $('#description').val(descHtml);
            $('#explanation').val(explHtml);

            const type = parseInt($('#question_type').val());
            if (type === 1 || type === 2) {
                $('#answers-container .pg-answer').each(function() {
                    const original = this.dataset.originalHtml;
                    if (this.value === this.dataset.originalText) {
                        this.value = original;
                    } else if (this.dataset.answerFormat === 'plain') {
                        const parsed = new DOMParser().parseFromString(original, 'text/html');
                        const wrapper = parsed.body.firstElementChild;
                        if (wrapper) {
                            wrapper.textContent = this.value;
                            this.value = wrapper.outerHTML;
                        } else {
                            this.value = escapeAnswerValue(this.value);
                        }
                    }
                });
            }
            if (type === 4 || type === 5) {
                $('.matching-hidden').remove();
                $('#answers-container .answer-row').each(function(i) {
                    let left = $(this).find('.match-left').val();
                    let right = '';
                    if (type === 4) {
                        right = $(this).find('.match-right').val();
                    } else if (type === 5) {
                        right = $(this).find('input[type="radio"]:checked').val() || 'Benar';
                    }
                    let combined = left + '|::|' + right;
                    // append to form
                    $('<input>', { type: 'hidden', name: `answers[${i}]`, value: combined, class: 'matching-hidden' }).appendTo(this);
                    $('<input>', { type: 'hidden', name: 'correct_answers[]', value: i, class: 'matching-hidden' }).appendTo(this);
                });
            }
        });
    });

    // Existing Answers from PHP to JS
    const existingAnswers = <?= json_encode($answers ?? [], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    let answerCount = existingAnswers.length > 0 ? existingAnswers.length : 4; 

    function escapeAnswerValue(value) {
        return String(value).replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
    }

    function editableAnswer(html) {
        const parsed = new DOMParser().parseFromString(html, 'text/html');
        const wrapper = parsed.body.firstElementChild;
        // Opsi teks biasa atau wrapper typography import dapat diedit sebagai
        // teks. Konten kaya lama (gambar/tabel/dll.) tetap mempertahankan HTML.
        const plain = !wrapper || (parsed.body.childNodes.length === 1 && wrapper.tagName === 'DIV' && wrapper.children.length === 0);
        return { text: plain ? parsed.body.textContent : html, format: plain ? 'plain' : 'html' };
    }

    function renderAnswerUI() {
        const type = parseInt($('#question_type').val());
        const container = $('#answers-container');

        $('#answer_mode_wrap').toggle(type === 3);
        
        if (type === 3) {
            // Esai / Isian Singkat
            let desc = '';
            let id = '';
            if (existingAnswers[0]) {
                desc = existingAnswers[0].description;
                id = existingAnswers[0].id;
            }

            const manual = $('#answer_mode').val() === 'manual';
            const safeDesc = escapeAnswerValue(desc);

            container.html(manual ? `
                <div class="p-4 bg-light rounded-3">
                    <h6 class="fw-bold mb-3"><i class="bi bi-pencil-square text-primary me-2"></i>Rambu-rambu Jawaban</h6>
                    <p class="text-muted small mb-3">Acuan Anda saat mengoreksi. Tidak dipakai untuk menilai otomatis, dan tidak ditampilkan ke siswa saat ujian.</p>
                    <input type="hidden" name="correct_answers[]" value="0">
                    <input type="hidden" name="answer_ids[0]" value="${id}">
                    <textarea class="form-control" name="answers[0]" rows="4" placeholder="Poin-poin yang diharapkan muncul di jawaban siswa...">${safeDesc}</textarea>
                </div>
            ` : `
                <div class="p-4 bg-light rounded-3">
                    <h6 class="fw-bold mb-3"><i class="bi bi-key text-success me-2"></i>Kunci Jawaban Persis (Isian Singkat)</h6>
                    <p class="text-muted small mb-3">Jawaban siswa harus persis sama (mengabaikan huruf besar/kecil dan spasi berlebih) untuk dianggap benar. Untuk jawaban yang bisa ditulis bermacam-macam, pakai mode Esai.</p>
                    <input type="hidden" name="correct_answers[]" value="0">
                    <input type="hidden" name="answer_ids[0]" value="${id}">
                    <input type="text" class="form-control form-control-lg" name="answers[0]" value="${safeDesc}" placeholder="Ketik kunci jawaban di sini..." required>
                </div>
            `);
            $('#answers-card .btn-outline-primary').hide(); // Hide Add button
            return;
        } else if (type === 5) {
            $('#answers-card .btn-outline-primary').show();
            let html = `
                <div class="alert alert-info border-0 rounded-0 mb-0">
                    <i class="bi bi-info-circle me-1"></i> Masukkan daftar pernyataan dan tentukan kunci jawabannya (Benar atau Salah).
                </div>
            `;
            
            const loops = Math.max(answerCount, existingAnswers.length > 0 ? existingAnswers.length : 3);
            for (let i = 0; i < loops; i++) {
                let left = ''; let right = 'Benar';
                if (existingAnswers[i]) {
                    let parts = existingAnswers[i].description.split('|::|');
                    left = parts[0] || ''; right = parts[1] || 'Benar';
                }
                html += `
                    <div class="answer-row d-flex align-items-center p-3 border-bottom" id="ans-row-${i}">
                        <div class="flex-grow-1 row g-3 align-items-center">
                            <div class="col-md-8">
                                <label class="form-label small text-muted mb-1">Pernyataan</label>
                                <input type="text" class="form-control match-left" value="${escapeAnswerValue(left)}" dir="auto" placeholder="Contoh: Matahari terbit dari timur" required>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small text-muted mb-1 d-block">Kunci Jawaban</label>
                                <div class="btn-group w-100" role="group">
                                    <input type="radio" class="btn-check" name="bs_key_${i}" id="bs_benar_${i}" value="Benar" ${right === 'Benar' ? 'checked' : ''}>
                                    <label class="btn btn-outline-success" for="bs_benar_${i}">Benar</label>

                                    <input type="radio" class="btn-check" name="bs_key_${i}" id="bs_salah_${i}" value="Salah" ${right === 'Salah' ? 'checked' : ''}>
                                    <label class="btn btn-outline-danger" for="bs_salah_${i}">Salah</label>
                                </div>
                            </div>
                        </div>
                        <div class="ms-3 pe-2 mt-4">
                            <button type="button" class="btn btn-sm btn-outline-danger" onclick="$('#ans-row-${i}').remove()"><i class="bi bi-x-lg"></i></button>
                        </div>
                    </div>
                `;
            }
            container.html(html);
            answerCount = loops;
            return;
        } else if (type === 4) {
            $('#answers-card .btn-outline-primary').show();
            let html = `
                <div class="alert alert-info border-0 rounded-0 mb-0">
                    <i class="bi bi-info-circle me-1"></i> Masukkan pasangan yang benar. Saat ujian, sistem otomatis mengacak jawaban Kanan.
                </div>
            `;
            
            const loops = Math.max(answerCount, existingAnswers.length > 0 ? existingAnswers.length : 3);
            for (let i = 0; i < loops; i++) {
                let left = ''; let right = '';
                if (existingAnswers[i]) {
                    let parts = existingAnswers[i].description.split('|::|');
                    left = parts[0] || ''; right = parts[1] || '';
                }
                html += `
                    <div class="answer-row d-flex align-items-center p-3 border-bottom" id="ans-row-${i}">
                        <div class="flex-grow-1 row g-2">
                            <div class="col-md-6">
                                <label class="form-label small text-muted mb-1">Kiri (Premis)</label>
                                <input type="text" class="form-control match-left" value="${escapeAnswerValue(left)}" dir="auto" placeholder="Contoh: Ibukota Indonesia" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small text-muted mb-1">Kanan (Jawaban)</label>
                                <input type="text" class="form-control match-right" value="${escapeAnswerValue(right)}" dir="auto" placeholder="Contoh: Jakarta" required>
                            </div>
                        </div>
                        <div class="ms-3 pe-2 mt-4">
                            <button type="button" class="btn btn-sm btn-outline-danger" onclick="$('#ans-row-${i}').remove()"><i class="bi bi-x-lg"></i></button>
                        </div>
                    </div>
                `;
            }
            container.html(html);
            answerCount = loops;
            return;
        }

        $('#answers-card .btn-outline-primary').show();
        
        let html = '';
        const inputType = (type === 2) ? 'checkbox' : 'radio';
        
        // Use existing if we have them and match logic
        const loops = Math.max(answerCount, existingAnswers.length > 0 ? existingAnswers.length : 4);
        
        for (let i = 0; i < loops; i++) {
            let desc = '';
            let isCorrect = false;
            let id = '';

            if (existingAnswers[i]) {
                desc = existingAnswers[i].description;
                isCorrect = existingAnswers[i].is_correct == 1;
                id = existingAnswers[i].id;
            }

            const editable = editableAnswer(desc);

            html += `
                <div class="answer-row d-flex align-items-center p-3 border-bottom" id="ans-row-${i}">
                    <div class="me-3 ps-2">
                        <input class="form-check-input fs-4" type="${inputType}" name="correct_answers[]" value="${i}" ${isCorrect ? 'checked' : ''}>
                    </div>
                    <div class="flex-grow-1">
                        <input type="hidden" name="answer_ids[${i}]" value="${id}">
                        <input type="text" class="form-control pg-answer" name="answers[${i}]" value="${escapeAnswerValue(editable.text)}" data-original-html="${escapeAnswerValue(desc)}" data-original-text="${escapeAnswerValue(editable.text)}" data-answer-format="${editable.format}" dir="auto" placeholder="Ketik pilihan jawaban..." required>
                    </div>
                    <div class="ms-3 pe-2">
                        <button type="button" class="btn btn-sm btn-outline-danger" onclick="$('#ans-row-${i}').remove()"><i class="bi bi-x-lg"></i></button>
                    </div>
                </div>
            `;
        }
        
        container.html(html);
        answerCount = loops;
    }

    function addAnswerRow() {
        const type = parseInt($('#question_type').val());
        if (type === 3) return; // Not for essay

        const i = answerCount++;
        let html = '';
        
        if (type === 4) {
            html = `
                <div class="answer-row d-flex align-items-center p-3 border-bottom" id="ans-row-${i}">
                    <div class="flex-grow-1 row g-2">
                        <div class="col-md-6">
                            <label class="form-label small text-muted mb-1">Kiri (Premis)</label>
                            <input type="text" class="form-control match-left" placeholder="Contoh: Ibukota Indonesia" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small text-muted mb-1">Kanan (Jawaban)</label>
                            <input type="text" class="form-control match-right" placeholder="Contoh: Jakarta" required>
                        </div>
                    </div>
                    <div class="ms-3 pe-2 mt-4">
                        <button type="button" class="btn btn-sm btn-outline-danger" onclick="$('#ans-row-${i}').remove()"><i class="bi bi-x-lg"></i></button>
                    </div>
                </div>
            `;
        } else if (type === 5) {
            html = `
                <div class="answer-row d-flex align-items-center p-3 border-bottom" id="ans-row-${i}">
                    <div class="flex-grow-1 row g-3 align-items-center">
                        <div class="col-md-8">
                            <label class="form-label small text-muted mb-1">Pernyataan</label>
                            <input type="text" class="form-control match-left" placeholder="Ketik pernyataan baru..." required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small text-muted mb-1 d-block">Kunci Jawaban</label>
                            <div class="btn-group w-100" role="group">
                                <input type="radio" class="btn-check" name="bs_key_${i}" id="bs_benar_${i}" value="Benar" checked>
                                <label class="btn btn-outline-success" for="bs_benar_${i}">Benar</label>

                                <input type="radio" class="btn-check" name="bs_key_${i}" id="bs_salah_${i}" value="Salah">
                                <label class="btn btn-outline-danger" for="bs_salah_${i}">Salah</label>
                            </div>
                        </div>
                    </div>
                    <div class="ms-3 pe-2 mt-4">
                        <button type="button" class="btn btn-sm btn-outline-danger" onclick="$('#ans-row-${i}').remove()"><i class="bi bi-x-lg"></i></button>
                    </div>
                </div>
            `;
        } else {
            const inputType = (type === 2) ? 'checkbox' : 'radio';
            html = `
                <div class="answer-row d-flex align-items-center p-3 border-bottom" id="ans-row-${i}">
                    <div class="me-3 ps-2">
                        <input class="form-check-input fs-4" type="${inputType}" name="correct_answers[]" value="${i}">
                    </div>
                    <div class="flex-grow-1">
                        <input type="hidden" name="answer_ids[${i}]" value="">
                        <input type="text" class="form-control pg-answer" name="answers[${i}]" data-original-html="" data-original-text="" data-answer-format="plain" dir="auto" placeholder="Ketik pilihan jawaban..." required>
                    </div>
                    <div class="ms-3 pe-2">
                        <button type="button" class="btn btn-sm btn-outline-danger" onclick="$('#ans-row-${i}').remove()"><i class="bi bi-x-lg"></i></button>
                    </div>
                </div>
            `;
        }
        $('#answers-container').append(html);
    }
</script>
<?= $this->endSection() ?>
