<?= $this->extend('layouts/student') ?>

<?= $this->section('page_title') ?><?= lang('App.dashboard_student') ?><?= $this->endSection() ?>

<?= $this->section('styles') ?>
<style>
    .greeting-card {
        background: linear-gradient(135deg, var(--color-primary), var(--color-primary-dark));
        color: #fff;
        border-radius: 16px;
        padding: 24px 20px;
        margin-bottom: 24px;
        box-shadow: 0 4px 12px rgba(var(--color-primary-rgb), 0.3);
    }
    .greeting-name {
        font-size: 26px;
        font-weight: 700;
        letter-spacing: -0.02em;
        margin-bottom: 4px;
        text-wrap: balance;
    }
    .greeting-subtitle {
        font-size: 14px;
        opacity: 0.9;
        margin: 0;
    }
    .exam-card {
        background: var(--color-surface);
        border: none;
        border-radius: 16px;
        box-shadow: 0 2px 8px rgba(0,0,0,0.08);
        padding: 20px;
        margin-bottom: 16px;
        position: relative;
        transition: transform 0.2s ease, box-shadow 0.2s ease;
    }
    .exam-card:active {
        transform: scale(0.98);
    }
    .exam-title {
        font-size: 18px;
        font-weight: 700;
        color: var(--color-text);
        margin-bottom: 8px;
        padding-right: 70px; /* space for badge */
    }
    .exam-desc {
        font-size: 13px;
        color: var(--color-text-muted);
        margin-bottom: 16px;
        display: -webkit-box;
        -webkit-line-clamp: 2;
        -webkit-box-orient: vertical;
        overflow: hidden;
    }
    .exam-schedule {
        font-size: 13px;
        color: var(--color-text-muted);
        display: flex;
        align-items: center;
        gap: 6px;
        margin-bottom: 16px;
    }
    .duration-badge {
        position: absolute;
        top: 20px;
        right: 20px;
        background: rgba(var(--color-primary-rgb), 0.1);
        color: var(--color-primary);
        font-size: 12px;
        font-weight: 600;
        padding: 4px 10px;
        border-radius: 9999px;
    }
    .btn-exam-action {
        width: 100%;
        height: 52px;
        border-radius: 9999px;
        font-weight: 600;
        display: flex;
        align-items: center;
        justify-content: center;
        gap: 8px;
        font-size: 15px;
        border: none;
        transition: transform 0.15s ease, box-shadow 0.15s ease, filter 0.15s ease;
    }
    .btn-exam-action:hover {
        transform: translateY(-1px);
        filter: brightness(1.04);
        box-shadow: 0 6px 16px -6px rgba(15, 23, 42, 0.25);
    }
    .btn-exam-action:active {
        transform: translateY(0) scale(0.98);
        filter: brightness(0.95);
    }
    .btn-exam-action.primary {
        background-color: var(--color-primary);
        color: #fff;
    }
    .btn-exam-action.warning {
        background-color: var(--color-warning);
        color: #000;
    }
    .btn-exam-action.success {
        background-color: #198754;
        color: #fff;
    }
    .btn-exam-action.disabled {
        background-color: #e9ecef;
        color: #adb5bd;
    }
    .empty-state {
        text-align: center;
        padding: 40px 20px;
    }
    .empty-icon {
        font-size: 64px;
        color: #dee2e6;
        margin-bottom: 16px;
    }
    .empty-title {
        font-size: 18px;
        font-weight: 700;
        color: var(--color-text);
        margin-bottom: 8px;
    }
    .empty-desc {
        font-size: 14px;
        color: var(--color-text-muted);
    }
</style>
<?= $this->endSection() ?>

<?= $this->section('content') ?>

<?php if (session()->has('error')): ?>
    <div class="alert alert-danger shadow-sm rounded-3 mt-3">
        <i class="bi bi-exclamation-triangle-fill me-2"></i> <?= esc(session('error')) ?>
    </div>
<?php endif; ?>

<?php
    $sebOfferSsr = \App\Libraries\SebService::shouldOfferLaunch(service('request'));
    $sebCanShowBanner = $sebOfferSsr || (\App\Libraries\SebService::isEnabled() && !\App\Libraries\SebService::isSebRequest(service('request')));
?>
<?php if ($sebCanShowBanner): ?>
    <div id="sebLaunchBanner" data-ipados-check="<?= $sebOfferSsr ? '0' : '1' ?>" class="<?= $sebOfferSsr ? '' : 'd-none ' ?>alert alert-primary border-primary-subtle shadow-sm rounded-4 mt-3 p-3">
        <div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3">
            <div>
                <h6 class="fw-bold mb-1"><i class="bi bi-shield-lock-fill me-1"></i> Gunakan Safe Exam Browser (SEB) untuk iPhone/iPad</h6>
                <p class="small mb-0 text-dark">
                    Untuk mengerjakan ujian yang mewajibkan aplikasi, buka konfigurasi sekolah langsung di aplikasi <strong>Safe Exam Browser</strong> (tersedia di App Store). Jika membuka SEB langsung dan diminta <em>Institution URL</em>, cukup ketik <code class="user-select-all"><?= esc(\App\Libraries\SebService::institutionUrl()) ?></code>.
                </p>
            </div>
            <div class="d-flex flex-wrap gap-2 flex-shrink-0">
                <a href="<?= esc(\App\Libraries\SebService::launchUrl()) ?>" class="btn btn-primary rounded-pill fw-bold px-4">
                    <i class="bi bi-box-arrow-up-right me-1"></i> Buka di Safe Exam Browser
                </a>
                <a href="<?= esc(\App\Libraries\SebService::configUrl()) ?>" class="btn btn-outline-primary rounded-pill fw-semibold px-3">
                    <i class="bi bi-download me-1"></i> Unduh .seb
                </a>
            </div>
        </div>
    </div>
    <?php if (!$sebOfferSsr): ?>
    <script>
    (function () {
        var el = document.getElementById('sebLaunchBanner');
        if (!el) return;
        var ua = navigator.userAgent || '';
        var isIpadDesktop = /Macintosh/i.test(ua) && Number(navigator.maxTouchPoints || 0) > 1;
        var inLockedApp = !!(window.CommsBridge || window.SafeExamBrowser || /\bSEB\//i.test(ua));
        if (isIpadDesktop && !inLockedApp) {
            el.classList.remove('d-none');
        }
    })();
    </script>
    <?php endif; ?>
<?php elseif (\App\Libraries\SebService::isEnabled() && \App\Libraries\SebService::isSebRequest(service('request')) && !\App\Libraries\SebService::hasPendingAttempts((int) session('user_id'))): ?>
    <div class="alert alert-success border-success-subtle shadow-sm rounded-4 mt-3 p-3 d-flex flex-column flex-sm-row align-items-sm-center justify-content-between gap-2">
        <div class="small fw-medium text-dark">
            <i class="bi bi-check-circle-fill text-success me-1"></i> Tidak ada sesi ujian aktif. Anda dapat keluar dari Safe Exam Browser dengan aman.
        </div>
        <a href="<?= esc(\App\Libraries\SebService::quitUrl(\App\Libraries\SebService::getOrCreateQuitToken())) ?>" class="btn btn-outline-danger btn-sm rounded-pill fw-bold px-3 flex-shrink-0">
            <i class="bi bi-box-arrow-right me-1"></i> Keluar dari SEB
        </a>
    </div>
<?php endif; ?>

<?php if (\App\Libraries\SebService::isEnabled() && \App\Libraries\SebService::isSebRequest(service('request')) && !\App\Libraries\SebService::isVerifiedRequest(service('request'), (int) session('user_id'))): ?>
    <div id="sebDashVerifyBanner" class="alert alert-warning border-warning-subtle shadow-sm rounded-4 mt-3 p-3 d-none">
        <div class="small fw-medium text-dark" id="sebDashVerifyMsg"></div>
    </div>
    <script>
    (function () {
        var verifyUrl = '<?= base_url('api/seb/verify') ?>';
        var csrfName = '<?= esc(csrf_token()) ?>';
        var csrfToken = '<?= esc(csrf_hash()) ?>';
        var banner = document.getElementById('sebDashVerifyBanner');
        var msgEl = document.getElementById('sebDashVerifyMsg');

        function updateCsrfInputs(tok) {
            if (!tok) return;
            csrfToken = tok;
            var els = document.querySelectorAll('input[name="' + csrfName + '"]');
            for (var i = 0; i < els.length; i++) els[i].value = tok;
        }

        function sendVerify(attempt) {
            var seb = window.SafeExamBrowser;
            if (!seb || !seb.security) {
                if (attempt < 5) setTimeout(function () { sendVerify(attempt + 1); }, 350);
                return;
            }
            var submitted = false;
            function submitHash() {
                if (submitted) return;
                var hash = (seb.security && seb.security.configKey) ? String(seb.security.configKey).trim() : '';
                if (!hash) return;
                submitted = true;
                var body = new URLSearchParams();
                body.set('url', window.location.href.split('#')[0]);
                body.set('config_key_hash', hash);
                if (csrfName && csrfToken) body.set(csrfName, csrfToken);
                fetch(verifyUrl, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded',
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-SafeExamBrowser-ConfigKeyHash': hash,
                        'X-CSRF-TOKEN': csrfToken
                    },
                    body: body.toString()
                }).then(function (r) {
                    return r.json().catch(function () { return null; }).then(function (j) { return { ok: r.ok, j: j }; });
                }).then(function (res) {
                    if (res && res.j && res.j.csrf_token) updateCsrfInputs(res.j.csrf_token);
                    if (res && !res.ok && res.j && res.j.message && banner && msgEl) {
                        msgEl.textContent = res.j.message;
                        banner.classList.remove('d-none');
                    }
                }).catch(function () {});
            }

            if (typeof seb.security.updateKeys === 'function') {
                // Named global function wajib untuk SEB iOS/macOS WKWebView
                window.__cbtSebDashKeysReady = function __cbtSebDashKeysReady() {
                    submitHash();
                };
                try {
                    seb.security.updateKeys(window.__cbtSebDashKeysReady);
                } catch (e) {}
                setTimeout(submitHash, 1200);
            } else {
                submitHash();
            }
        }

        if (document.readyState === 'complete') {
            sendVerify(0);
        } else {
            window.addEventListener('load', function () { sendVerify(0); });
        }
    })();
    </script>
<?php endif; ?>

<?php if (!\App\Libraries\SebService::hasPendingAttempts((int) session('user_id'))): ?>
    <div id="webKioskDashExitWrap" class="d-none alert alert-light border shadow-sm rounded-4 mt-3 p-3">
        <div class="d-flex flex-column flex-sm-row align-items-sm-center justify-content-between gap-2">
            <div class="small fw-medium text-dark">
                <i class="bi bi-door-open-fill text-danger me-1"></i> Tidak ada ujian aktif. Anda dapat keluar dari Aplikasi Kiosk sekarang.
                <div id="webKioskDashExitErr" class="text-danger small mt-1 d-none"></div>
            </div>
            <button type="button" id="btnWebKioskDashExit" class="btn btn-outline-danger btn-sm rounded-pill fw-bold px-3 flex-shrink-0">
                <i class="bi bi-box-arrow-right me-1"></i> Keluar dari Aplikasi Kiosk
            </button>
        </div>
    </div>
    <script>
    (function () {
        var wrap = document.getElementById('webKioskDashExitWrap');
        var btn = document.getElementById('btnWebKioskDashExit');
        var err = document.getElementById('webKioskDashExitErr');
        if (!wrap || !btn || !window.CommsBridge || typeof window.CommsBridge.requestExit !== 'function') return;
        wrap.classList.remove('d-none');
        var usedFinishedExit = false;
        var fallbackTried = false;
        function clearStaleFinishedState() {
            try {
                if (window.CBTKioskClearExamState) window.CBTKioskClearExamState();
                else if (window.sessionStorage) {
                    sessionStorage.removeItem('cbt_kiosk_exam_finished');
                    sessionStorage.removeItem('cbt_kiosk_ws_token');
                }
            } catch (e) {}
            usedFinishedExit = false;
        }
        function requestLoginExitToken() {
            var devId = '';
            try {
                if (typeof window.CommsBridge.getDeviceId === 'function') devId = window.CommsBridge.getDeviceId() || '';
            } catch (e) {}
            btn.disabled = true;
            btn.textContent = 'Memeriksa…';
            if (err) err.classList.add('d-none');
            fetch('<?= base_url('api/kiosk/login-exit-token') ?>', {
                method: 'POST',
                credentials: 'include',
                headers: {
                    'Accept': 'application/json',
                    'Content-Type': 'application/x-www-form-urlencoded',
                    'X-Requested-With': 'kiosk-bundle'
                },
                body: 'device_id=' + encodeURIComponent(devId)
            }).then(function (r) {
                return r.json().catch(function () { return null; }).then(function (j) { return { ok: r.ok, j: j }; });
            }).then(function (res) {
                if (res && res.ok && res.j && res.j.status === 'ok' && res.j.token) {
                    btn.textContent = 'Melepas kunci…';
                    window.CommsBridge.requestExit(res.j.token);
                } else {
                    btn.disabled = false;
                    btn.innerHTML = '<i class="bi bi-box-arrow-right me-1"></i> Keluar dari Aplikasi Kiosk';
                    if (err) {
                        err.textContent = (res && res.j && res.j.message) ? res.j.message : 'Kunci kiosk belum bisa dilepas.';
                        err.classList.remove('d-none');
                    }
                }
            }).catch(function () {
                btn.disabled = false;
                btn.innerHTML = '<i class="bi bi-box-arrow-right me-1"></i> Keluar dari Aplikasi Kiosk';
                if (err) {
                    err.textContent = 'Gagal terhubung ke server.';
                    err.classList.remove('d-none');
                }
            });
        }
        window.addEventListener('exit_denied', function () {
            if (usedFinishedExit && !fallbackTried) {
                fallbackTried = true;
                clearStaleFinishedState();
                requestLoginExitToken();
                return;
            }
            btn.disabled = false;
            btn.innerHTML = '<i class="bi bi-box-arrow-right me-1"></i> Keluar dari Aplikasi Kiosk';
            if (err) {
                err.textContent = 'Kunci kiosk belum bisa dilepas. Hubungi pengawas.';
                err.classList.remove('d-none');
            }
        });
        btn.addEventListener('click', function () {
            if (window.CBTKioskHasFinishedExam && window.CBTKioskHasFinishedExam() && window.CBTKioskRequestExit) {
                if (window.CBTKioskRequestExit()) {
                    usedFinishedExit = true;
                    btn.disabled = true;
                    btn.textContent = 'Melepas kunci…';
                }
                return;
            }
            if (!confirm('Keluar dari aplikasi CBT Kiosk?')) return;
            requestLoginExitToken();
        });
    })();
    </script>
<?php endif; ?>

<div class="greeting-card mt-3">
    <div class="greeting-name"><?= lang('App.hello') ?>, <?= esc(session('firstname')) ?>! 👋</div>
    <p class="greeting-subtitle"><?= lang('App.greeting_subtitle') ?></p>
</div>

<?php if (empty($availableTests)): ?>
    <div class="empty-state">
        <div class="empty-icon"><i class="bi bi-calendar-x"></i></div>
        <div class="empty-title"><?= lang('App.no_active_exam') ?></div>
        <div class="empty-desc"><?= lang('App.no_active_exam_desc') ?></div>
    </div>
<?php else: ?>
    <?php foreach ($availableTests as $test): ?>
        <div class="exam-card">
            <h2 class="exam-title"><?= esc($test->name) ?></h2>
            
            <?php if ($test->duration_minutes > 0): ?>
                <div class="duration-badge"><i class="bi bi-clock me-1"></i> <?= $test->duration_minutes ?><?= lang('App.minutes_abbr') ?></div>
            <?php endif; ?>
            
            <p class="exam-desc">
                <?= strip_tags($test->description) ?: lang('App.no_description') ?>
            </p>
            
            <div class="exam-schedule">
                <i class="bi bi-calendar2-event text-primary"></i>
                <?php if ($test->begin_time || $test->end_time): ?>
                    <span><?= $test->begin_time ? date('d/m/Y H:i', strtotime($test->begin_time)) : lang('App.now') ?> - <?= $test->end_time ? date('H:i', strtotime($test->end_time)) : lang('App.finished') ?></span>
                <?php else: ?>
                    <span><?= lang('App.available_anytime') ?></span>
                <?php endif; ?>
            </div>
            
            <?php 
                $status = $test->attempt_status ?? -1; 
                // 0=created, 1=active, 2=paused, 3=completed, 4=locked
                
                $isExpired = false;
                if ($test->end_time && time() > strtotime($test->end_time)) {
                    $isExpired = true;
                }
                
                $isUpcoming = false;
                if ($test->begin_time && time() < strtotime($test->begin_time)) {
                    $isUpcoming = true;
                }
            ?>
            
            <?php
                $attemptEnum = \App\Libraries\AttemptStatus::fromRaw($test->attempt_status ?? null);
            ?>

            <?php if ($attemptEnum === \App\Libraries\AttemptStatus::COMPLETED): ?>
                <?php 
                    $canShowScore = !empty($test->can_show_score);
                    $canAllowReview = !empty($test->can_allow_review);
                    $isRepeatable = !empty($test->is_repeatable) && !$isExpired && $attemptEnum === \App\Libraries\AttemptStatus::COMPLETED;
                ?>
                <?php if ($canShowScore || $canAllowReview || $isRepeatable): ?>
                    <div class="d-flex flex-column gap-2">
                        <?php if ($canShowScore): ?>
                            <a href="<?= base_url('/student/results/view/' . $test->id) ?>" class="btn-exam-action success text-decoration-none">
                                <i class="bi bi-award-fill fs-5"></i> <?= lang('App.view_score') ?>
                            </a>
                        <?php elseif ($canAllowReview): ?>
                            <a href="<?= base_url('/student/results/view/' . $test->id) ?>" class="btn-exam-action primary text-decoration-none">
                                <i class="bi bi-journal-check fs-5"></i> <?= lang('App.review_questions') ?>
                            </a>
                        <?php endif; ?>
                        <?php if ($isRepeatable): ?>
                            <a href="<?= base_url('/student/exam/prepare/' . $test->id) ?>" class="btn-exam-action warning text-decoration-none">
                                <i class="bi bi-arrow-repeat fs-5"></i> <?= lang('App.retry_exam') ?>
                            </a>
                        <?php endif; ?>
                    </div>
                <?php else: ?>
                    <button class="btn-exam-action disabled" disabled>
                        <i class="bi bi-check-circle-fill fs-5"></i> <?= lang('App.finished') ?>
                    </button>
                <?php endif; ?>
            <?php elseif ($attemptEnum !== null && $attemptEnum->blocksResumption()): ?>
                <button class="btn-exam-action disabled" disabled>
                    <i class="bi bi-shield-lock-fill fs-5"></i> Dikunci Pengawas
                </button>
            <?php elseif ($isExpired): ?>
                <button class="btn-exam-action disabled" disabled>
                    <i class="bi bi-lock-fill fs-5"></i> <?= lang('App.locked_time_up') ?>
                </button>
            <?php elseif ($isUpcoming): ?>
                <button class="btn-exam-action disabled" disabled>
                    <i class="bi bi-clock-fill fs-5"></i> <?= lang('App.not_started_yet') ?>
                </button>
            <?php elseif ($attemptEnum !== null && $attemptEnum->canAcceptWork()): ?>
                <a href="<?= base_url('/student/exam/take/' . $test->id) ?>" class="btn-exam-action warning text-decoration-none">
                    <i class="bi bi-play-fill fs-5"></i> <?= lang('App.continue_exam') ?>
                </a>
            <?php else: ?>
                <a href="<?= base_url('/student/exam/prepare/' . $test->id) ?>" class="btn-exam-action primary text-decoration-none">
                    <i class="bi bi-play-fill fs-5"></i> <?= lang('App.start_exam') ?>
                </a>
            <?php endif; ?>
        </div>
    <?php endforeach; ?>
<?php endif; ?>

<?= $this->endSection() ?>
