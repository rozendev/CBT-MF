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

        <!-- Panduan Format -->
        <div class="col-lg-6 mb-4">
            <div class="card bg-light border-0 shadow-sm rounded-3">
                <div class="card-body p-4">
                    <h5 class="fw-bold mb-3 text-secondary">
                        <i class="bi bi-info-circle me-2"></i> Panduan Format Penulisan Word
                    </h5>
                    <p class="mb-3">Format sekarang jauh lebih natural — tidak perlu hafal kode "Q:", "RIGHT:", dsb. Contoh:</p>

                    <div class="bg-white p-3 border rounded font-monospace small mb-3" style="max-height: 280px; overflow-y: auto;">
1. Siapa penemu bola lampu?<br>
A. Albert Einstein<br>
*B. Thomas Alva Edison<br>
C. Isaac Newton<br>
<br>
2. Siapa nama presiden pertama Republik Indonesia?<br>
Jawaban: Ir. Soekarno<br>
<br>
3. Pasangkan negara berikut dengan ibukotanya!<br>
Tipe: Menjodohkan<br>
[Tabel 2 kolom: Negara | Ibukota]<br>
<br>
4. Tentukan benar atau salah pernyataan berikut!<br>
Tipe: Benar/Salah<br>
[Tabel 2 kolom: Pernyataan | Benar/Salah]
                    </div>

                    <ul class="text-muted small">
                        <li class="mb-1">Soal baru diawali angka polos, mis. <code>1.</code> atau <code>1)</code> — atau pakai fitur List/Numbering bawaan Word (tidak perlu mengetik angka sama sekali).</li>
                        <li class="mb-1"><strong>Pilihan Ganda:</strong> opsi diawali huruf polos, mis. <code>A.</code> atau <code>A)</code>. Tandai jawaban benar dengan <code>*</code> tepat di depan huruf, mis. <code>*B. Thomas Alva Edison</code>. Boleh lebih dari satu opsi ber-<code>*</code> (otomatis jadi Pilihan Ganda Kompleks).</li>
                        <li class="mb-1"><strong>Esai:</strong> cukup tulis soalnya saja. Baris <code>Jawaban: ...</code> di bawahnya sifatnya opsional, hanya untuk referensi.</li>
                        <li class="mb-1"><strong>Menjodohkan:</strong> tambahkan baris <code>Tipe: Menjodohkan</code> di bawah soal, lalu buat tabel Word 2 kolom tepat di bawahnya — baris pertama tabel jadi judul kolom (dilewati), baris berikutnya jadi pasangan.</li>
                        <li class="mb-1"><strong>Benar/Salah:</strong> sama seperti Menjodohkan, tapi tulis <code>Tipe: Benar/Salah</code> dan isi kolom kanan tabel dengan "Benar" atau "Salah".</li>
                        <li class="mb-1"><strong>Soal paragraf panjang / banyak sub-poin (opsional):</strong> bungkus badan soal dengan <code>/</code> di awal dan <code>\</code> di akhir (sama ringannya seperti tanda <code>*</code>). Semua paragraf, nomor <code>1) 2)</code>, bullet, dialog, atau tabel di dalam <code>/ ... \</code> dijamin menyatu sebagai 1 soal utuh.</li>
                        <li class="mb-1">Tabel biasa (tanpa <code>Tipe:</code> di atasnya) tetap bisa dipakai sebagai data pendukung soal, seperti sebelumnya.</li>
                        <li class="mb-1">Mendukung teks multi-baris, gambar yang disisipkan di dalam dokumen, dan opsi/soal lewat list bawaan Word.</li>
                        <li class="mb-1">Teks Arab beserta harakat didukung. Nomor soal boleh memakai <code>١.</code> / <code>۱.</code>; opsi boleh memakai <code>أ.</code>, <code>ب.</code>, <code>ج.</code>, dan seterusnya. Penanda <code>Jawaban:</code> dan <code>Tipe:</code> tetap mengikuti contoh di atas.</li>
                    </ul>
                </div>
            </div>
        </div>
    </div>
</div>

<script src="<?= base_url('assets/admin-import.js?v=' . filemtime(FCPATH . 'assets/admin-import.js')) ?>"></script>
<script>
document.addEventListener('DOMContentLoaded', function() {
    const moduleSelect = document.getElementById('moduleSelect');
    const newModuleGroup = document.getElementById('newModuleGroup');
    const newModuleInput = document.querySelector('input[name="new_module_name"]');
    const importForm = document.getElementById('importForm');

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
