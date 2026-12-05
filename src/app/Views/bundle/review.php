<?= view('bundle/_head', ['pageTitle' => 'Review', 'assetVersion' => $assetVersion, 'baseUrl' => $baseUrl, 'school' => $school]) ?>
<body class="k-bundle">
<?= view('bundle/_appbar', ['school' => $school]) ?>
<main class="k-wrap k-review">
    <div class="k-pagehead">
        <h1>Review Jawaban</h1>
        <p>Bandingkan jawaban Anda dengan kuncinya.</p>
    </div>
    <div id="review" class="k-review-list" aria-live="polite">
        <div class="k-card cbt-skel-stack" role="status" aria-label="Memuat review">
            <span class="cbt-skel cbt-skel-line is-sm" style="width:28%;"></span>
            <span class="cbt-skel cbt-skel-block"></span>
            <span class="cbt-skel cbt-skel-line" style="width:76%;"></span>
            <span class="cbt-skel cbt-skel-line" style="width:62%;"></span>
        </div>
    </div>
    <button class="k-btn k-btn--ghost k-review-back" type="button"
            onclick="location.href='dashboard.html'">Kembali ke Beranda</button>
</main>

<script>
    (function () {
        if (window.CommsBridge && typeof window.CommsBridge.setExamActive === 'function') {
            window.CommsBridge.setExamActive(false);
        }
        var base = window.KIOSK_BASE_URL;
        var params = new URLSearchParams(location.search);
        var wrap = document.getElementById('review');

        function el(tag, cls, text) {
            var n = document.createElement(tag);
            if (cls) n.className = cls;
            if (text !== undefined && text !== null) n.textContent = text;
            return n;
        }

        function note(cls, msg) {
            wrap.innerHTML = '';
            wrap.appendChild(el('div', 'k-note ' + cls, msg));
        }

        // Teks pasangan berasal dari bank soal (boleh mengandung apa saja), jadi
        // seluruhnya lewat textContent — beda dari question_text yang memang
        // markup dari editor guru.
        function matchingBlock(pairs, showCorrect) {
            var box = el('div');
            box.style.cssText = 'margin-top:4px';

            pairs.forEach(function (p) {
                var answered = p.user !== '';
                var accent = !answered ? 'var(--kiosk-border)'
                    : (showCorrect ? (p.is_correct ? 'var(--kiosk-ok)' : 'var(--kiosk-danger)') : 'var(--kiosk-primary)');

                var row = el('div', 'k-review-pair');
                row.style.borderLeftColor = accent;

                row.appendChild(el('div', 'k-muted', p.left));

                var val = el('div', 'k-review-pair__value', answered ? p.user : '(tidak dijawab)');
                if (!answered) val.style.color = 'var(--kiosk-muted)';
                row.appendChild(val);

                // Kunci hanya ditampilkan pada pasangan yang memang salah —
                // membocorkan semuanya membuat blok ini sulit dibaca.
                if (showCorrect && p.correct !== null && !p.is_correct) {
                    var key = el('div', 'k-review-pair__key', 'Seharusnya: ' + p.correct);
                    row.appendChild(key);
                }
                box.appendChild(row);
            });
            return box;
        }

        CbtProto.get(base + '/api/student/review?test_id=' + encodeURIComponent(params.get('test_id') || ''), 'StudentReviewResponse', {
            credentials: 'include', headers: { 'X-Requested-With': 'kiosk-bundle' }
        })
            .then(function (r) { return r.data || {}; })
            .then(function (j) {
                if (j.status !== 'success') { note('k-error', j.message || 'Gagal memuat review.'); return; }
                if (!j.allow_review) { note('k-error', 'Review jawaban tidak tersedia untuk ujian ini.'); return; }

                wrap.innerHTML = '';
                j.questions.forEach(function (q, i) {
                    var card = el('article', 'k-card k-review-card');

                    card.appendChild(el('h2', 'k-question-index', 'Soal ' + (i + 1) + ' dari ' + j.questions.length));

                    // question_text & answer_text berasal dari editor guru dan memang
                    // boleh mengandung markup (gambar, format) — innerHTML disengaja
                    // di sini, berbeda dengan nama ujian di dashboard yang teks polos.
                    var qt = el('div', 'k-review-question');
                    qt.innerHTML = q.question_text || '';
                    card.appendChild(qt);

                    // Menjodohkan & Benar/Salah punya bentuk sendiri: satu baris per
                    // pasangan, supaya terlihat mana yang cocok dan mana yang tidak.
                    if (q.matching && q.matching.length) {
                        card.appendChild(matchingBlock(q.matching, j.show_correct));
                        wrap.appendChild(card);
                        return;
                    }

                    var userAns = (q.user_answers || []).map(function (a) { return a.answer_text; });
                    var answered = userAns.length > 0;

                    var comparison = el('div', 'k-answer-comparison');
                    var mine = el('div', 'k-review-answer');
                    mine.style.borderLeftColor = answered ? 'var(--kiosk-primary)' : 'var(--kiosk-border)';
                    mine.appendChild(el('div', 'k-muted', 'Jawaban Anda'));
                    var mineVal = el('div', 'k-review-answer__value');
                    if (answered) { mineVal.innerHTML = userAns.join(', '); }
                    else { mineVal.textContent = '(tidak dijawab)'; mineVal.style.color = 'var(--kiosk-muted)'; }
                    mine.appendChild(mineVal);
                    comparison.appendChild(mine);

                    var correct = (q.correct_answers || []).map(function (a) { return a.answer_text; });
                    if (j.show_correct && correct.length) {
                        var key = el('div', 'k-review-answer');
                        key.style.borderLeftColor = 'var(--kiosk-ok)';
                        key.appendChild(el('div', 'k-muted', 'Kunci jawaban'));
                        var keyVal = el('div', 'k-review-answer__key');
                        keyVal.innerHTML = correct.join(', ');
                        key.appendChild(keyVal);
                        comparison.appendChild(key);
                    }

                    card.appendChild(comparison);
                    wrap.appendChild(card);
                });
            })
            .catch(function () { note('k-error', 'Tidak dapat terhubung ke server.'); });
    })();
</script>
</body></html>
