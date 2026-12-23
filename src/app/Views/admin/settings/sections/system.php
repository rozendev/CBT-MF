<div class="pane-head">
    <div class="pane-kicker">Sistem</div>
    <h4 class="pane-title">Sistem &amp; Maintenance</h4>
    <p class="pane-desc">Informasi server, status layanan, dan alat pemeliharaan.</p>
</div>

<div class="s-panel">
    <div class="s-panel-head">
        <div class="ph-icon"><i class="bi bi-broadcast"></i></div>
        <div>
            <h6>Real-Time</h6>
            <p>Kanal WebSocket untuk halaman ujian, EXAMBRO, dan dashboard pengawas.</p>
        </div>
    </div>
    <div class="s-row">
        <div class="s-main">
            <label class="s-label" for="websocket_url">URL WebSocket</label>
            <p class="s-desc">
                <strong>Kosongkan</strong> agar diturunkan otomatis dari alamat aplikasi.
                Isi hanya kalau server WebSocket berada di host atau path yang berbeda.
                Nilai yang dipakai saat ini:
                <code><?= esc(\App\Libraries\WebSocketUrl::resolve()) ?></code>
            </p>
        </div>
        <div class="s-ctrl">
            <input type="text" class="form-control" id="websocket_url" name="settings[websocket_url]"
                   value="<?= esc(settingVal($groupedSettings, 'system', 'websocket_url', '')) ?>"
                   placeholder="<?= esc(\App\Libraries\WebSocketUrl::derive((string) base_url())) ?>"
                   maxlength="255">
        </div>
    </div>
</div>

<div class="s-panel">
    <div class="s-panel-head">
        <div class="ph-icon"><i class="bi bi-journal-bookmark"></i></div>
        <div>
            <h6>Fitur Modular</h6>
            <p>Aktifkan modul tambahan sesuai kebutuhan sekolah. Jika dimatikan, aplikasi tetap berjalan sebagai CBT murni.</p>
        </div>
    </div>
    <div class="s-row">
        <div class="s-main">
            <label class="s-label" for="enable_learning_module">Aktifkan Modul Pembelajaran (Pengumuman, Materi &amp; Tugas)</label>
            <p class="s-desc">
                Menampilkan menu <strong>Pengumuman</strong>, <strong>Materi</strong>, dan <strong>Tugas</strong> untuk Admin/Guru serta
                <strong>Beranda Harian</strong> untuk Siswa. Lampiran dibatasi maksimal 5 MB (PDF/JPG/PNG/DOCX) dan tidak memengaruhi mode Kiosk ujian.
            </p>
        </div>
        <div class="s-ctrl">
            <div class="form-check form-switch">
                <input class="form-check-input" type="checkbox" id="enable_learning_module" name="settings[enable_learning_module]" value="1"
                       <?= settingVal($groupedSettings, 'system', 'enable_learning_module', '0') == '1' ? 'checked' : '' ?>>
            </div>
        </div>
    </div>
</div>

<div class="s-panel">
    <div class="s-panel-head">
        <div class="ph-icon"><i class="bi bi-speedometer2"></i></div>
        <div>
            <h6>Status Layanan</h6>
            <p>Kesehatan komponen yang menopang aplikasi.</p>
        </div>
    </div>
    <div class="s-row">
        <div class="sys-grid w-100">
            <div class="sys-tile">
                <div class="st-value" id="infoPhp"><span class="status-dot loading"></span>...</div>
                <div class="st-label"><i class="bi bi-braces"></i> PHP Version</div>
            </div>
            <div class="sys-tile">
                <div class="st-value" id="infoCi"><span class="status-dot loading"></span>...</div>
                <div class="st-label"><i class="bi bi-stack"></i> CodeIgniter</div>
            </div>
            <div class="sys-tile">
                <div class="st-value" id="infoDb"><span class="status-dot loading"></span>...</div>
                <div class="st-label"><i class="bi bi-database"></i> Database</div>
            </div>
            <div class="sys-tile">
                <div class="st-value" id="infoRedis"><span class="status-dot loading"></span>...</div>
                <div class="st-label"><i class="bi bi-lightning-charge"></i> Redis</div>
            </div>
            <div class="sys-tile">
                <div class="st-value" id="infoSessions"><span class="status-dot loading"></span>...</div>
                <div class="st-label"><i class="bi bi-people"></i> Sesi Aktif</div>
            </div>
            <div class="sys-tile">
                <div class="st-value" id="infoDisk"><span class="status-dot loading"></span>...</div>
                <div class="st-label"><i class="bi bi-hdd"></i> Disk Usage</div>
            </div>
        </div>
    </div>
</div>

<div class="s-panel">
    <div class="s-panel-head">
        <div class="ph-icon"><i class="bi bi-hdd-stack"></i></div>
        <div>
            <h6>Optimasi &amp; Pembersihan Log</h6>
            <p>Kompresi teks soal berulang pada <code>test_logs</code> saat jam sepi (0 ujian aktif) dan pembersihan otomatis log lama.</p>
        </div>
    </div>

    <div class="s-row">
        <div class="w-100">
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                <div class="d-flex flex-wrap gap-2" id="logSleepBadges">
                    <span class="badge bg-secondary-subtle text-secondary border" id="badgeSleepGate">Memuat status...</span>
                    <span class="badge bg-secondary-subtle text-secondary border" id="badgeSnapRatio">Kompresi: ...</span>
                </div>
                <div class="d-flex flex-wrap gap-2">
                    <button type="button" class="btn btn-sm btn-ghost fw-semibold" id="btnLogDryRun">
                        <i class="bi bi-search me-1"></i> Simulasi (Dry-Run)
                    </button>
                    <button type="button" class="btn btn-sm btn-primary fw-semibold" id="btnLogRunNow">
                        <i class="bi bi-play-fill me-1"></i> Jalankan Sekarang
                    </button>
                </div>
            </div>

            <div id="logRunFeedback" class="alert d-none small py-2 px-3 mb-3" role="status"></div>

            <!-- Indikator Progres Kompresi -->
            <div class="row g-3 mb-3">
                <div class="col-md-6">
                    <div class="p-3 rounded-3 border" style="background: var(--bg-subtle, rgba(0,0,0,0.02));">
                        <div class="d-flex justify-content-between small mb-1">
                            <span class="fw-semibold">Kompresi <code>test_logs</code> (soal ujian selesai)</span>
                            <span class="sp-num" id="backlogLogsPct">...</span>
                        </div>
                        <div class="progress" style="height: 6px;">
                            <div class="progress-bar bg-success" id="backlogLogsBar" style="width: 0%"></div>
                        </div>
                        <div class="small text-secondary mt-1 sp-num" id="backlogLogsDetail">Memuat...</div>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="p-3 rounded-3 border" style="background: var(--bg-subtle, rgba(0,0,0,0.02));">
                        <div class="d-flex justify-content-between small mb-1">
                            <span class="fw-semibold">Kompresi <code>test_log_answers</code> (opsi jawaban)</span>
                            <span class="sp-num" id="backlogAnsPct">...</span>
                        </div>
                        <div class="progress" style="height: 6px;">
                            <div class="progress-bar bg-success" id="backlogAnsBar" style="width: 0%"></div>
                        </div>
                        <div class="small text-secondary mt-1 sp-num" id="backlogAnsDetail">Memuat...</div>
                    </div>
                </div>
            </div>

            <!-- Tabel Ukuran Aktual -->
            <div class="table-responsive mb-3">
                <table class="table table-sm align-middle mb-0 small">
                    <thead>
                        <tr class="text-secondary">
                            <th>Tabel</th>
                            <th class="text-end">Perkiraan Baris</th>
                            <th class="text-end">Ukuran Aktif</th>
                            <th class="text-end">Ruang Bebas (InnoDB)</th>
                        </tr>
                    </thead>
                    <tbody id="logTableMetricsBody">
                        <tr><td colspan="4" class="text-center text-secondary py-2">Memuat metrik tabel...</td></tr>
                    </tbody>
                </table>
            </div>

            <!-- Riwayat 5 Siklus Terakhir -->
            <div class="small fw-semibold text-secondary mb-1">5 Riwayat Terakhir</div>
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0 small">
                    <thead>
                        <tr class="text-secondary">
                            <th>Waktu</th>
                            <th>Pemicu</th>
                            <th>Status</th>
                            <th class="text-end">Terkompresi</th>
                            <th class="text-end">Log Dihapus</th>
                            <th class="text-end">Est. Hemat</th>
                        </tr>
                    </thead>
                    <tbody id="logRecentRunsBody">
                        <tr><td colspan="6" class="text-center text-secondary py-2">Belum ada riwayat.</td></tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="s-row">
        <div class="s-main">
            <label class="s-label" for="log_sleep_enabled">Aktifkan Optimasi Log Otomatis</label>
            <p class="s-desc">Menjalankan optimasi secara berkala saat 0 ujian aktif dan berada dalam jadwal jam sepi.</p>
        </div>
        <div class="s-ctrl">
            <div class="form-check form-switch">
                <input class="form-check-input" type="checkbox" id="log_sleep_enabled" name="settings[log_sleep_enabled]" value="1"
                       <?= settingVal($groupedSettings, 'system', 'log_sleep_enabled', '1') == '1' ? 'checked' : '' ?>>
            </div>
        </div>
    </div>

    <div class="s-row">
        <div class="s-main">
            <label class="s-label">Jadwal Jam Sepi (24 Jam, Waktu Server)</label>
            <p class="s-desc">Optimasi otomatis hanya berjalan pada rentang jam ini dalam format 24 jam (<code>00:00</code>–<code>23:59</code>, mendukung lintas tengah malam, mis. <code>23:00</code>–<code>05:00</code>).</p>
        </div>
        <div class="s-ctrl d-flex gap-2 align-items-center">
            <input type="text" class="form-control form-control-sm sp-num text-center" style="width: 84px;"
                   inputmode="numeric" maxlength="5" pattern="^([01]\d|2[0-3]):[0-5]\d$"
                   placeholder="01:00" title="Format 24 jam (HH:MM), contoh 01:00"
                   name="settings[log_sleep_window_start]"
                   value="<?= esc(settingVal($groupedSettings, 'system', 'log_sleep_window_start', '01:00')) ?>">
            <span class="text-secondary small">s/d</span>
            <input type="text" class="form-control form-control-sm sp-num text-center" style="width: 84px;"
                   inputmode="numeric" maxlength="5" pattern="^([01]\d|2[0-3]):[0-5]\d$"
                   placeholder="05:00" title="Format 24 jam (HH:MM), contoh 05:00"
                   name="settings[log_sleep_window_end]"
                   value="<?= esc(settingVal($groupedSettings, 'system', 'log_sleep_window_end', '05:00')) ?>">
        </div>
    </div>

    <div class="s-row">
        <div class="s-main">
            <label class="s-label" for="log_snapshot_cool_days">Masa Tunggu Kompresi Ujian Selesai (Hari)</label>
            <p class="s-desc">Ujian yang selesai lebih dari N hari otomatis dideduplikasi &amp; dikompresi tanpa menghilangkan lembar jawaban siswa.</p>
        </div>
        <div class="s-ctrl">
            <input type="number" min="0" max="3650" class="form-control form-control-sm" id="log_snapshot_cool_days"
                   name="settings[log_snapshot_cool_days]"
                   value="<?= esc(settingVal($groupedSettings, 'system', 'log_snapshot_cool_days', '7')) ?>">
        </div>
    </div>

    <div class="s-row">
        <div class="s-main">
            <label class="s-label" for="log_prune_archived_test_logs">Hapus Rincian Ujian Arsip Lama (Opsional)</label>
            <p class="s-desc">Jika aktif, rincian baris mentah <code>test_logs</code> &amp; <code>test_log_answers</code> untuk ujian yang sudah diarsipkan/dihapus dan melewati batas hari akan dihapus. <strong>Nilai akhir peserta tetap utuh.</strong></p>
        </div>
        <div class="s-ctrl d-flex flex-column align-items-end gap-2">
            <div class="form-check form-switch">
                <input class="form-check-input" type="checkbox" id="log_prune_archived_test_logs" name="settings[log_prune_archived_test_logs]" value="1"
                       <?= settingVal($groupedSettings, 'system', 'log_prune_archived_test_logs', '0') == '1' ? 'checked' : '' ?>>
            </div>
            <div class="input-group input-group-sm" style="max-width: 150px;">
                <input type="number" min="7" max="3650" class="form-control" name="settings[log_prune_archived_days]"
                       value="<?= esc(settingVal($groupedSettings, 'system', 'log_prune_archived_days', '180')) ?>">
                <span class="input-group-text">hari</span>
            </div>
        </div>
    </div>

    <div class="s-row">
        <div class="w-100">
            <div class="mb-2">
                <label class="s-label mb-1">Retensi &amp; Batas Ukuran Log Sistem</label>
                <p class="s-desc mb-0">Log rutin diringkas per hari sebelum dihapus. Log keamanan penting disimpan lebih lama. Jika ukuran tabel melebihi batas MB, baris rutin tertua akan dibersihkan lebih dulu.</p>
            </div>
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0 small" style="min-width: 540px;">
                    <thead>
                        <tr class="text-secondary">
                            <th style="width: 34%;">Jenis Log</th>
                            <th style="width: 22%;">Simpan Rutin</th>
                            <th style="width: 22%;">Simpan Penting</th>
                            <th style="width: 22%;">Batas Ukuran</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td>
                                <div class="fw-semibold">Log Aktivitas</div>
                                <div class="text-secondary" style="font-size: 0.75rem;"><code>activity_logs</code></div>
                            </td>
                            <td>
                                <div class="input-group input-group-sm">
                                    <input type="number" min="1" max="3650" class="form-control sp-num" name="settings[log_retention_activity_low_days]"
                                           value="<?= esc(settingVal($groupedSettings, 'system', 'log_retention_activity_low_days', '30')) ?>">
                                    <span class="input-group-text">hari</span>
                                </div>
                            </td>
                            <td>
                                <div class="input-group input-group-sm">
                                    <input type="number" min="1" max="3650" class="form-control sp-num" name="settings[log_retention_activity_high_days]"
                                           value="<?= esc(settingVal($groupedSettings, 'system', 'log_retention_activity_high_days', '180')) ?>">
                                    <span class="input-group-text">hari</span>
                                </div>
                            </td>
                            <td>
                                <div class="input-group input-group-sm">
                                    <input type="number" min="8" max="10240" class="form-control sp-num" name="settings[log_max_mb_activity]"
                                           value="<?= esc(settingVal($groupedSettings, 'system', 'log_max_mb_activity', '128')) ?>">
                                    <span class="input-group-text">MB</span>
                                </div>
                            </td>
                        </tr>
                        <tr>
                            <td>
                                <div class="fw-semibold">Log Kiosk</div>
                                <div class="text-secondary" style="font-size: 0.75rem;"><code>exam_kiosk_events</code></div>
                            </td>
                            <td>
                                <div class="input-group input-group-sm">
                                    <input type="number" min="1" max="3650" class="form-control sp-num" name="settings[log_retention_kiosk_low_days]"
                                           value="<?= esc(settingVal($groupedSettings, 'system', 'log_retention_kiosk_low_days', '30')) ?>">
                                    <span class="input-group-text">hari</span>
                                </div>
                            </td>
                            <td>
                                <div class="input-group input-group-sm">
                                    <input type="number" min="1" max="3650" class="form-control sp-num" name="settings[log_retention_kiosk_high_days]"
                                           value="<?= esc(settingVal($groupedSettings, 'system', 'log_retention_kiosk_high_days', '180')) ?>">
                                    <span class="input-group-text">hari</span>
                                </div>
                            </td>
                            <td>
                                <div class="input-group input-group-sm">
                                    <input type="number" min="8" max="10240" class="form-control sp-num" name="settings[log_max_mb_kiosk]"
                                           value="<?= esc(settingVal($groupedSettings, 'system', 'log_max_mb_kiosk', '128')) ?>">
                                    <span class="input-group-text">MB</span>
                                </div>
                            </td>
                        </tr>
                        <tr>
                            <td>
                                <div class="fw-semibold">Laporan Intruder</div>
                                <div class="text-secondary" style="font-size: 0.75rem;"><code>intruder_reports</code></div>
                            </td>
                            <td class="text-secondary text-center">&mdash;</td>
                            <td>
                                <div class="input-group input-group-sm">
                                    <input type="number" min="1" max="3650" class="form-control sp-num" name="settings[log_retention_intruder_days]"
                                           value="<?= esc(settingVal($groupedSettings, 'system', 'log_retention_intruder_days', '90')) ?>">
                                    <span class="input-group-text">hari</span>
                                </div>
                            </td>
                            <td>
                                <div class="input-group input-group-sm">
                                    <input type="number" min="4" max="10240" class="form-control sp-num" name="settings[log_max_mb_intruder]"
                                           value="<?= esc(settingVal($groupedSettings, 'system', 'log_max_mb_intruder', '64')) ?>">
                                    <span class="input-group-text">MB</span>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="s-row">
        <div class="s-main">
            <label class="s-label" for="log_auto_optimize_tables">Bebaskan Ruang Disk Database (<code>OPTIMIZE TABLE</code>, Opsional)</label>
            <p class="s-desc">Hanya berjalan saat jam sepi, 0 ujian aktif, fragmentasi &gt; 20% (&gt; 32 MB), dan ruang disk bebas mencukupi (&ge; 2&times; tabel + 256 MB).</p>
        </div>
        <div class="s-ctrl">
            <div class="form-check form-switch">
                <input class="form-check-input" type="checkbox" id="log_auto_optimize_tables" name="settings[log_auto_optimize_tables]" value="1"
                       <?= settingVal($groupedSettings, 'system', 'log_auto_optimize_tables', '0') == '1' ? 'checked' : '' ?>>
            </div>
        </div>
    </div>
</div>

<script>
(function () {
    const statsUrl = '<?= base_url('/admin/settings/log-consolidation-stats') ?>';
    const runUrl   = '<?= base_url('/admin/settings/run-log-consolidation') ?>';
    const csrfName = '<?= csrf_token() ?>';
    let csrfHash   = '<?= csrf_hash() ?>';

    function fmtBytes(b) {
        b = Number(b || 0);
        if (b < 1024) return b + ' B';
        if (b < 1048576) return (b / 1024).toFixed(1) + ' KB';
        if (b < 1073741824) return (b / 1048576).toFixed(2) + ' MB';
        return (b / 1073741824).toFixed(2) + ' GB';
    }

    function escHtml(s) {
        return String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
    }

    function renderMetrics(data) {
        if (!data) return;
        const gateEl = document.getElementById('badgeSleepGate');
        if (gateEl) {
            if (!data.schema_ready) {
                gateEl.className = 'badge bg-warning-subtle text-warning border';
                gateEl.textContent = 'Migrasi skema belum dijalankan';
            } else if (data.active_attempts > 0) {
                gateEl.className = 'badge bg-danger-subtle text-danger border';
                gateEl.textContent = 'Ada ' + data.active_attempts + ' ujian aktif (ditunda sementara)';
            } else if (data.in_sleep_window) {
                gateEl.className = 'badge bg-success-subtle text-success border';
                gateEl.textContent = 'Siap berjalan (jam sepi, 0 ujian aktif)';
            } else {
                gateEl.className = 'badge bg-secondary-subtle text-secondary border';
                gateEl.textContent = 'Siaga (di luar jam sepi, 0 ujian aktif)';
            }
        }

        const snapEl = document.getElementById('badgeSnapRatio');
        if (snapEl && data.snapshots) {
            snapEl.textContent = 'Teks unik tersimpan: ' + Number(data.snapshots.unique_snapshots || 0).toLocaleString('id-ID')
                + ' (' + fmtBytes(data.snapshots.total_gz_bytes) + ', hemat ' + Number(data.snapshots.compression_pct || 0).toFixed(1) + '%)';
        }

        const bl = data.backlog || {};
        const setBar = (pctId, barId, detId, pct, comp, pend) => {
            const p = Math.min(100, Math.max(0, Number(pct || 0)));
            const elP = document.getElementById(pctId);
            const elB = document.getElementById(barId);
            const elD = document.getElementById(detId);
            if (elP) elP.textContent = p.toFixed(1) + '%';
            if (elB) elB.style.width = p + '%';
            if (elD) elD.textContent = Number(comp || 0).toLocaleString('id-ID') + ' terkompresi · ' + Number(pend || 0).toLocaleString('id-ID') + ' menunggu';
        };
        setBar('backlogLogsPct', 'backlogLogsBar', 'backlogLogsDetail', bl.test_logs_percent, bl.test_logs_compacted, bl.test_logs_pending);
        setBar('backlogAnsPct', 'backlogAnsBar', 'backlogAnsDetail', bl.test_log_answers_percent, bl.test_log_answers_compacted, bl.test_log_answers_pending);

        const tbody = document.getElementById('logTableMetricsBody');
        if (tbody && data.tables) {
            const rows = Object.entries(data.tables).map(([name, t]) => {
                if (!t.exists) {
                    return '<tr><td><code>' + escHtml(name) + '</code></td><td colspan="3" class="text-end text-secondary">Belum ada</td></tr>';
                }
                return '<tr>'
                    + '<td><code>' + escHtml(name) + '</code></td>'
                    + '<td class="text-end sp-num">' + Number(t.rows || 0).toLocaleString('id-ID') + '</td>'
                    + '<td class="text-end sp-num">' + fmtBytes(t.total_bytes) + '</td>'
                    + '<td class="text-end sp-num text-secondary">' + fmtBytes(t.data_free_bytes) + '</td>'
                    + '</tr>';
            });
            tbody.innerHTML = rows.join('');
        }

        const runsBody = document.getElementById('logRecentRunsBody');
        if (runsBody) {
            const runs = Array.isArray(data.recent_runs) ? data.recent_runs : [];
            if (runs.length === 0) {
                runsBody.innerHTML = '<tr><td colspan="6" class="text-center text-secondary py-2">Belum ada riwayat siklus.</td></tr>';
            } else {
                runsBody.innerHTML = runs.map(r => {
                    const snapCnt = Number(r.test_logs_compacted || 0) + Number(r.test_log_answers_compacted || 0);
                    const logCnt  = Number(r.activity_logs_pruned || 0) + Number(r.kiosk_events_pruned || 0) + Number(r.intruder_reports_pruned || 0);
                    return '<tr>'
                        + '<td class="sp-num">' + escHtml(r.started_at || '-') + '</td>'
                        + '<td>' + escHtml(r.trigger_mode || '-') + '</td>'
                        + '<td><span class="badge ' + (r.status === 'completed' ? 'bg-success-subtle text-success' : 'bg-warning-subtle text-warning') + '">' + escHtml(r.status || '-') + '</span></td>'
                        + '<td class="text-end sp-num">' + snapCnt.toLocaleString('id-ID') + '</td>'
                        + '<td class="text-end sp-num">' + logCnt.toLocaleString('id-ID') + '</td>'
                        + '<td class="text-end sp-num">' + fmtBytes(r.bytes_saved_estimate) + '</td>'
                        + '</tr>';
                }).join('');
            }
        }
    }

    function loadStats() {
        fetch(statsUrl, { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
            .then(r => r.json())
            .then(j => { if (j && j.data) renderMetrics(j.data); })
            .catch(() => {});
    }

    function triggerRun(dryRun) {
        const fb = document.getElementById('logRunFeedback');
        const btnDry = document.getElementById('btnLogDryRun');
        const btnNow = document.getElementById('btnLogRunNow');
        if (btnDry) btnDry.disabled = true;
        if (btnNow) btnNow.disabled = true;
        if (fb) {
            fb.className = 'alert alert-info small py-2 px-3 mb-3';
            fb.textContent = dryRun ? 'Menjalankan simulasi (dry-run)...' : 'Menjalankan konsolidasi log...';
        }

        const fd = new FormData();
        fd.append(csrfName, csrfHash);
        fd.append('dry_run', dryRun ? '1' : '0');

        fetch(runUrl, {
            method: 'POST',
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            body: fd
        })
            .then(r => r.json())
            .then(j => {
                if (j && j.csrf_hash) csrfHash = j.csrf_hash;
                if (j && j.metrics) renderMetrics(j.metrics);
                const res = j && j.result ? j.result : {};
                if (fb) {
                    const tag = dryRun ? '[Simulasi] ' : '';
                    if (res.status === 'skipped') {
                        fb.className = 'alert alert-warning small py-2 px-3 mb-3';
                        fb.textContent = tag + 'Dilewati: ' + (res.reason || '-');
                    } else if (res.status === 'failed') {
                        fb.className = 'alert alert-danger small py-2 px-3 mb-3';
                        fb.textContent = tag + 'Gagal: ' + (res.reason || '-');
                    } else {
                        fb.className = 'alert alert-success small py-2 px-3 mb-3';
                        fb.textContent = tag + 'Selesai (' + (res.duration_ms || 0) + ' ms): '
                            + (res.test_logs_compacted || 0) + ' test_logs, '
                            + (res.test_log_answers_compacted || 0) + ' test_log_answers, '
                            + ((res.activity_logs_pruned || 0) + (res.kiosk_events_pruned || 0) + (res.intruder_reports_pruned || 0)) + ' log sistem, '
                            + 'estimasi hemat ' + fmtBytes(res.bytes_saved_estimate) + '.';
                    }
                }
            })
            .catch(() => {
                if (fb) {
                    fb.className = 'alert alert-danger small py-2 px-3 mb-3';
                    fb.textContent = 'Gagal menghubungi server untuk menjalankan konsolidasi.';
                }
            })
            .finally(() => {
                if (btnDry) btnDry.disabled = false;
                if (btnNow) btnNow.disabled = false;
            });
    }

    document.getElementById('btnLogDryRun')?.addEventListener('click', () => triggerRun(true));
    document.getElementById('btnLogRunNow')?.addEventListener('click', () => triggerRun(false));
    loadStats();
})();
</script>

<div class="s-panel">
    <div class="s-panel-head">
        <div class="ph-icon"><i class="bi bi-wrench-adjustable"></i></div>
        <div>
            <h6>Aksi Sistem</h6>
            <p>Operasi pemeliharaan yang memengaruhi seluruh aplikasi.</p>
        </div>
    </div>
    <div class="s-row">
        <div class="s-main">
            <label class="s-label">Bersihkan Cache Aplikasi</label>
            <p class="s-desc">Hapus cache aplikasi CodeIgniter (termasuk cache pengaturan, dashboard, dan metadata ujian) tanpa memutus sesi login atau buffer jawaban siswa di Redis.</p>
        </div>
        <div class="s-ctrl">
            <button type="button" class="btn btn-ghost fw-semibold" id="btnClearCache">
                <i class="bi bi-trash3 me-1"></i> Bersihkan
            </button>
        </div>
    </div>
    <div class="s-row" style="border-top: 1px dashed var(--border-color);">
        <div class="s-main">
            <label class="s-label" style="color: var(--danger);">Reset Pengaturan Sistem ke Default</label>
            <p class="s-desc">Kembalikan 5 kategori Pengaturan Sistem (Website, Logo &amp; Tampilan, Ujian, Keamanan, Sistem) ke nilai awal serta hapus file upload lama. <strong>Pengaturan Kiosk / EXAMBRO &amp; SEB tidak diubah.</strong></p>
        </div>
        <div class="s-ctrl">
            <button type="button" class="btn btn-outline-danger fw-semibold" id="btnResetSettings">
                <i class="bi bi-arrow-counterclockwise me-1"></i> Reset Sistem
            </button>
        </div>
    </div>
</div>

<div class="s-panel">
    <div class="s-panel-head">
        <div class="ph-icon"><i class="bi bi-hexagon"></i></div>
        <div>
            <h6>Tentang Aplikasi</h6>
            <p>Informasi rilis dan lingkungan berjalan.</p>
        </div>
    </div>
    <div class="s-row">
        <div class="d-flex align-items-center gap-3 w-100">
            <div class="about-mark">
                <i class="bi bi-hexagon-fill" aria-hidden="true"></i>
            </div>
            <div class="s-main">
                <h6 class="fw-bold mb-1" style="font-size: 0.95rem;"><?= esc(settingVal($groupedSettings, 'general', 'app_name', 'CBT-MF')) ?></h6>
                <p class="s-desc mb-1 sp-num">Versi <?= esc(settingVal($groupedSettings, 'general', 'app_version', '2.0.0')) ?> &middot; PHP <?= PHP_VERSION ?> &middot; CodeIgniter <?= \CodeIgniter\CodeIgniter::CI_VERSION ?></p>
                <p class="s-desc mb-0">Aplikasi ujian berbasis komputer dengan fitur bank soal, anti-cheat, dan scoring otomatis.</p>
            </div>
        </div>
    </div>
</div>
