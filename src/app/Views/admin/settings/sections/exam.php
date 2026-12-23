<div class="pane-head">
    <div class="pane-kicker">Ujian</div>
    <h4 class="pane-title">Pengaturan Ujian</h4>
    <p class="pane-desc">Nilai bawaan yang otomatis terisi saat membuat ujian baru. Setiap ujian tetap bisa mengubah nilai ini secara terpisah.</p>
</div>

<div class="s-panel">
    <div class="s-panel-head">
        <div class="ph-icon"><i class="bi bi-clock-history"></i></div>
        <div>
            <h6>Durasi &amp; Waktu</h6>
            <p>Kontrol waktu pengerjaan default untuk ujian baru.</p>
        </div>
    </div>
    <div class="s-row">
        <div class="s-main">
            <label class="s-label" for="defaultDuration">Durasi Default Ujian</label>
            <p class="s-desc">Durasi ujian bawaan saat membuka formulir Buat Ujian Baru.</p>
        </div>
        <div class="s-ctrl">
            <div class="s-unit">
                <input type="number" class="form-control text-center" id="defaultDuration" name="settings[default_duration]" value="<?= esc(settingVal($groupedSettings, 'exam', 'default_duration', '90')) ?>" min="5" max="600" style="width: 120px;">
                <span class="unit">menit</span>
            </div>
        </div>
    </div>
    <div class="s-row">
        <div class="s-main">
            <label class="s-label" for="autoSubmit">Auto-Submit Saat Kecurangan (Default Ujian Baru)</label>
            <p class="s-desc">Nilai bawaan opsi <em>Auto-Submit saat Kecurangan</em> ketika membuat ujian baru. (Waktu habis selalu dikumpulkan otomatis oleh timer/server.)</p>
        </div>
        <div class="s-ctrl">
            <label class="toggle">
                <input type="checkbox" id="autoSubmit" name="settings[auto_submit]" value="1" <?= settingChecked($groupedSettings, 'exam', 'auto_submit') ?>>
                <span class="track"></span>
            </label>
        </div>
    </div>
</div>

<div class="s-panel">
    <div class="s-panel-head">
        <div class="ph-icon"><i class="bi bi-star"></i></div>
        <div>
            <h6>Skor &amp; Penilaian</h6>
            <p>Aturan bawaan perhitungan nilai dan kelulusan (mendukung angka desimal).</p>
        </div>
    </div>
    <div class="s-row">
        <div class="s-main">
            <label class="s-label" for="passingGrade">Passing Grade (KKM) Default</label>
            <p class="s-desc">Nilai minimum untuk dinyatakan lulus pada ujian baru.</p>
        </div>
        <div class="s-ctrl">
            <div class="s-unit">
                <input type="number" class="form-control text-center" id="passingGrade" name="settings[default_passing_grade]" value="<?= esc(settingVal($groupedSettings, 'exam', 'default_passing_grade', '75')) ?>" min="0" max="100" step="0.5" style="width: 110px;">
                <span class="unit">%</span>
            </div>
        </div>
    </div>
    <div class="s-row stack">
        <div class="s-grid-3 w-100">
            <div class="s-field">
                <label for="scoreRight">Poin Jawaban Benar</label>
                <input type="number" class="form-control" id="scoreRight" name="settings[default_score_right]" value="<?= esc(settingVal($groupedSettings, 'exam', 'default_score_right', '1')) ?>" min="0" max="100" step="0.5">
            </div>
            <div class="s-field">
                <label for="scoreWrong">Poin Jawaban Salah</label>
                <input type="number" class="form-control" id="scoreWrong" name="settings[default_score_wrong]" value="<?= esc(settingVal($groupedSettings, 'exam', 'default_score_wrong', '0')) ?>" min="-100" max="0" step="0.5">
            </div>
            <div class="s-field">
                <label for="scoreUnanswered">Poin Tidak Dijawab</label>
                <input type="number" class="form-control" id="scoreUnanswered" name="settings[default_score_unanswered]" value="<?= esc(settingVal($groupedSettings, 'exam', 'default_score_unanswered', '0')) ?>" min="-100" max="0" step="0.5">
            </div>
        </div>
    </div>
    <div class="s-row">
        <div class="s-main">
            <label class="s-label" for="partialScore">Skor Parsial (Pilihan Ganda Kompleks)</label>
            <p class="s-desc">Nilai bawaan untuk ujian baru: siswa mendapat poin sebagian untuk setiap opsi benar yang dipilih pada soal multiple-correct.</p>
        </div>
        <div class="s-ctrl">
            <label class="toggle">
                <input type="checkbox" id="partialScore" name="settings[mcma_partial_score]" value="1" <?= settingChecked($groupedSettings, 'exam', 'mcma_partial_score') ?>>
                <span class="track"></span>
            </label>
        </div>
    </div>
</div>

<div class="s-panel">
    <div class="s-panel-head">
        <div class="ph-icon"><i class="bi bi-shuffle"></i></div>
        <div>
            <h6>Pengacakan Soal</h6>
            <p>Mengurangi peluang kecurangan antar peserta pada ujian baru.</p>
        </div>
    </div>
    <div class="s-row">
        <div class="s-main">
            <label class="s-label" for="randomQuestions">Acak Urutan Soal Secara Default</label>
            <p class="s-desc">Otomatis aktif saat membuat ujian baru. Bisa di-override per ujian.</p>
        </div>
        <div class="s-ctrl">
            <label class="toggle">
                <input type="checkbox" id="randomQuestions" name="settings[default_random_questions]" value="1" <?= settingChecked($groupedSettings, 'exam', 'default_random_questions') ?>>
                <span class="track"></span>
            </label>
        </div>
    </div>
    <div class="s-row">
        <div class="s-main">
            <label class="s-label" for="randomAnswers">Acak Urutan Jawaban Secara Default</label>
            <p class="s-desc">Opsi jawaban pilihan ganda diacak urutannya secara default pada ujian baru.</p>
        </div>
        <div class="s-ctrl">
            <label class="toggle">
                <input type="checkbox" id="randomAnswers" name="settings[default_random_answers]" value="1" <?= settingChecked($groupedSettings, 'exam', 'default_random_answers') ?>>
                <span class="track"></span>
            </label>
        </div>
    </div>
</div>

<div class="s-panel">
    <div class="s-panel-head">
        <div class="ph-icon"><i class="bi bi-eye"></i></div>
        <div>
            <h6>Setelah Ujian Selesai (Aturan Global)</h6>
            <p>Berlaku langsung untuk semua ujian yang opsi visibilitasnya dibiarkan pada pilihan <em>Default</em>.</p>
        </div>
    </div>
    <div class="s-row">
        <div class="s-main">
            <label class="s-label" for="showScore">Tampilkan Skor Setelah Selesai</label>
            <p class="s-desc">Siswa langsung melihat skor mereka setelah mengumpulkan ujian.</p>
        </div>
        <div class="s-ctrl">
            <label class="toggle">
                <input type="checkbox" id="showScore" name="settings[show_score_after_exam]" value="1" <?= settingChecked($groupedSettings, 'exam', 'show_score_after_exam') ?>>
                <span class="track"></span>
            </label>
        </div>
    </div>
    <div class="s-row">
        <div class="s-main">
            <label class="s-label" for="showCorrect">Tampilkan Kunci Jawaban</label>
            <p class="s-desc">Siswa bisa melihat jawaban yang benar saat review hasil ujian.</p>
        </div>
        <div class="s-ctrl">
            <label class="toggle">
                <input type="checkbox" id="showCorrect" name="settings[show_correct_answers]" value="1" <?= settingChecked($groupedSettings, 'exam', 'show_correct_answers') ?>>
                <span class="track"></span>
            </label>
        </div>
    </div>
    <div class="s-row">
        <div class="s-main">
            <label class="s-label" for="allowReview">Izinkan Review Ujian</label>
            <p class="s-desc">Siswa bisa membuka kembali halaman review untuk melihat soal dan jawaban mereka.</p>
        </div>
        <div class="s-ctrl">
            <label class="toggle">
                <input type="checkbox" id="allowReview" name="settings[allow_review]" value="1" <?= settingChecked($groupedSettings, 'exam', 'allow_review') ?>>
                <span class="track"></span>
            </label>
        </div>
    </div>
</div>
