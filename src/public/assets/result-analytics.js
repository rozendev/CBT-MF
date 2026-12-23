/**
 * CBT-MF Result Analytics Engine & Dashboard Controller
 * 0% external CDN — uses local Chart.js UMD, Bootstrap 5, Bootstrap Icons, and cbt-theme.css tokens.
 * UMD export so the pure statistical, filtering, CSV, and scatter-decimation core can be unit-tested in Node.js.
 */
(function (root, factory) {
  'use strict';
  const api = factory();
  if (typeof module === 'object' && module.exports) {
    module.exports = api;
  } else {
    root.CbtResultAnalytics = api;
  }
})(typeof self !== 'undefined' ? self : this, function () {
  'use strict';

  // ── Pure Formatting & Utility Helpers ───────────────────────────────

  function escapeHtml(str) {
    return String(str == null ? '' : str)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#39;');
  }

  function formatDurationHms(sec) {
    const s = Math.max(0, Math.round(Number(sec) || 0));
    const h = Math.floor(s / 3600);
    const m = Math.floor((s % 3600) / 60);
    const r = s % 60;
    return [h, m, r].map((n) => String(n).padStart(2, '0')).join(':');
  }

  function formatDurationReadable(sec) {
    const s = Math.max(0, Math.round(Number(sec) || 0));
    const h = Math.floor(s / 3600);
    const m = Math.floor((s % 3600) / 60);
    const r = s % 60;
    if (h > 0) return h + 'j ' + m + 'm';
    if (m > 0) return m + 'm ' + r + 'd';
    return r + 'd';
  }

  function formatTimeOnly(dtStr) {
    if (!dtStr || typeof dtStr !== 'string') return '—';
    const parts = dtStr.trim().split(' ');
    return parts[1] ? parts[1].slice(0, 5) : dtStr.slice(0, 5);
  }

  function getInitials(name) {
    const parts = String(name || '').trim().split(/\s+/).filter(Boolean);
    if (!parts.length) return '--';
    if (parts.length === 1) return parts[0].slice(0, 2).toUpperCase();
    return (parts[0][0] + parts[parts.length - 1][0]).toUpperCase();
  }

  function scoreToGrade(scorePct) {
    if (scorePct >= 90) return 'A';
    if (scorePct >= 80) return 'B';
    if (scorePct >= 70) return 'C';
    if (scorePct >= 60) return 'D';
    return 'E';
  }

  function quantile(sortedArr, q) {
    const n = sortedArr.length;
    if (!n) return 0;
    const pos = (n - 1) * q;
    const base = Math.floor(pos);
    const rest = pos - base;
    if (sortedArr[base + 1] !== undefined) {
      return sortedArr[base] + rest * (sortedArr[base + 1] - sortedArr[base]);
    }
    return sortedArr[base];
  }

  function completionReasonLabel(reason) {
    switch (reason) {
      case 'manual_submit': return 'Kumpul manual';
      case 'auto_submit_cheat': return 'Auto-submit pelanggaran';
      case 'expiry_cron': return 'Waktu habis (timeout)';
      case 'force_finish': return 'Paksa kumpul pengawas';
      default: return '—';
    }
  }

  function attemptStatusLabel(status, pauseReason) {
    switch (Number(status)) {
      case 1: return 'Sedang mengerjakan';
      case 2:
        if (pauseReason === 'cheat_ban') return 'Dipause (cheat ban)';
        if (pauseReason === 'proctor_eject') return 'Dikeluarkan pengawas';
        if (pauseReason === 'device_ban_eject') return 'Perangkat diblokir';
        if (pauseReason === 'account_ban') return 'Akun ditangguhkan';
        return 'Dipause';
      case 3: return 'Selesai';
      case 4: return 'Terkunci (hard lock)';
      default: return 'Aktif';
    }
  }

  function deviceClassLabel(dc) {
    switch (String(dc || '').toLowerCase()) {
      case 'kiosk': return 'Kiosk APK';
      case 'seb': return 'SEB';
      case 'desktop': return 'Desktop';
      case 'mobile': return 'Mobile';
      case 'tablet': return 'Tablet';
      case 'unknown': return 'Lainnya';
      default: return '—';
    }
  }

  // ── Pure Analytical Core ────────────────────────────────────────────

  function expandRows(payload) {
    const meta = (payload && payload.meta) || {};
    const maxScore = Number(meta.max_score) > 0 ? Number(meta.max_score) : 100;
    const durMin = Math.max(0, Number(meta.duration_minutes) || 0);
    const quotaSec = durMin > 0 ? durMin * 60 : 0;

    const groupMap = new Map();
    ((payload && payload.groups) || []).forEach((g) => {
      groupMap.set(Number(g.id), String(g.name));
    });

    const rawRows = (payload && payload.rows) || [];
    return rawRows.map((r) => {
      const attemptId = Number(r[0]) || 0;
      const userId = Number(r[1]) || 0;
      const name = String(r[2] || '').trim() || ('Peserta #' + userId);
      const username = String(r[3] || '').trim();
      const regNo = String(r[4] || '').trim();
      const groupIds = Array.isArray(r[5]) && r[5].length ? r[5].map((x) => Number(x)) : [0];
      const groupNames = groupIds.map((gid) => groupMap.get(gid) || 'Tanpa Kelas');
      const status = Number(r[10]) || 1;
      const isCompleted = status === 3 && r[6] !== null && r[6] !== undefined;
      const score = isCompleted ? Number(r[6]) : null;
      const scorePct = isCompleted ? Math.max(0, Math.min(100, (score / maxScore) * 100)) : null;
      const durationSec = Math.max(0, Number(r[7]) || 0);
      const startedAt = String(r[8] || '');
      const finishedAt = String(r[9] || '');
      const completionReason = String(r[11] || 'none');
      const pauseReason = String(r[12] || 'none');
      const cheatStrikes = Math.max(0, Number(r[13]) || 0);
      const deviceClass = String(r[14] || '');
      const kioskBypass = Boolean(r[15]);

      const ptsPerMin = isCompleted && durationSec > 0 ? (score / (durationSec / 60)) : 0;
      const quotaPct = quotaSec > 0 ? (durationSec / quotaSec) * 100 : 0;

      const hasCheatSignal = cheatStrikes > 0 || kioskBypass || completionReason === 'auto_submit_cheat' || pauseReason === 'cheat_ban';
      const isTimeoutOrForce = completionReason === 'expiry_cron' || completionReason === 'force_finish';

      return {
        attemptId,
        userId,
        name,
        username,
        regNo,
        groupIds,
        groupNames,
        groupLabel: groupNames.join(', '),
        score,
        scorePct,
        durationSec,
        timeDiff: formatDurationHms(durationSec),
        startedAt,
        finishedAt,
        status,
        isCompleted,
        completionReason,
        pauseReason,
        cheatStrikes,
        deviceClass,
        kioskBypass,
        ptsPerMin,
        quotaPct,
        hasCheatSignal,
        isTimeoutOrForce,
        // Computed after stats
        rank: null,
        percentile: null,
        zScore: null,
        grade: isCompleted ? scoreToGrade(scorePct) : null,
        isFast: false,
        isOutlier: false,
      };
    });
  }

  function computeFastThresholdSec(meta) {
    const durMin = Math.max(0, Number(meta && meta.duration_minutes) || 0);
    if (durMin > 0 && durMin < 30) {
      return Math.max(60, Math.round(durMin * 60 * 0.15));
    }
    return 600; // 10 menit untuk ujian >= 30 menit
  }

  function computeStats(completedList, meta) {
    const n = completedList.length;
    const maxScore = Number(meta && meta.max_score) > 0 ? Number(meta.max_score) : 100;
    const durMin = Math.max(0, Number(meta && meta.duration_minutes) || 0);
    const maxDurQuotaSec = durMin * 60;
    const fastThresholdSec = computeFastThresholdSec(meta);

    if (!n) {
      return {
        count: 0,
        maxScore,
        mean: 0,
        trimmedMean: 0,
        median: 0,
        mode: 0,
        q1: 0,
        q3: 0,
        iqr: 0,
        p10: 0,
        p90: 0,
        min: 0,
        max: 0,
        range: 0,
        variance: 0,
        stdDev: 0,
        cv: 0,
        skewness: 0,
        kurtosis: 0,
        pearsonR: 0,
        avgDurSec: 0,
        medDurSec: 0,
        minDurSec: 0,
        maxDurSec: 0,
        maxDurQuotaSec,
        fastThresholdSec,
      };
    }

    const scores = completedList.map((s) => s.score).sort((a, b) => a - b);
    const durs = completedList.map((s) => s.durationSec).sort((a, b) => a - b);

    const sum = scores.reduce((a, b) => a + b, 0);
    const mean = sum / n;

    // 10% trimmed mean
    const trimK = Math.floor(n * 0.1);
    const trimmedSlice = n > 2 * trimK ? scores.slice(trimK, n - trimK) : scores;
    const trimmedMean = trimmedSlice.reduce((a, b) => a + b, 0) / (trimmedSlice.length || 1);

    const p10 = quantile(scores, 0.1);
    const q1 = quantile(scores, 0.25);
    const median = quantile(scores, 0.5);
    const q3 = quantile(scores, 0.75);
    const p90 = quantile(scores, 0.9);
    const iqr = q3 - q1;
    const min = scores[0];
    const max = scores[n - 1];
    const range = max - min;

    // Mode (dibulatkan 1 desimal agar nilai kontinu seperti 74.667 berkelompok wajar)
    const freq = new Map();
    let mode = scores[0];
    let maxFreq = 0;
    scores.forEach((v) => {
      const k = Math.round(v * 10) / 10;
      const c = (freq.get(k) || 0) + 1;
      freq.set(k, c);
      if (c > maxFreq) {
        maxFreq = c;
        mode = k;
      }
    });

    const variance = scores.reduce((acc, v) => acc + Math.pow(v - mean, 2), 0) / n;
    const stdDev = Math.sqrt(variance);
    const cv = mean > 0 ? (stdDev / mean) * 100 : 0;

    let skewness = 0;
    let kurtosis = 0;
    if (stdDev > 0) {
      skewness = scores.reduce((acc, v) => acc + Math.pow((v - mean) / stdDev, 3), 0) / n;
      kurtosis = (scores.reduce((acc, v) => acc + Math.pow((v - mean) / stdDev, 4), 0) / n) - 3;
    }

    // Pearson correlation r(duration, score)
    const avgDurSec = durs.reduce((a, b) => a + b, 0) / n;
    let num = 0;
    let denX = 0;
    let denY = 0;
    completedList.forEach((s) => {
      const dx = s.durationSec - avgDurSec;
      const dy = s.score - mean;
      num += dx * dy;
      denX += dx * dx;
      denY += dy * dy;
    });
    const pearsonR = denX > 0 && denY > 0 ? num / Math.sqrt(denX * denY) : 0;

    const medDurSec = quantile(durs, 0.5);
    const minDurSec = durs[0];
    const maxDurSec = durs[n - 1];

    return {
      count: n,
      maxScore,
      mean,
      trimmedMean,
      median,
      mode,
      q1,
      q3,
      iqr,
      p10,
      p90,
      min,
      max,
      range,
      variance,
      stdDev,
      cv,
      skewness,
      kurtosis,
      pearsonR,
      avgDurSec,
      medDurSec,
      minDurSec,
      maxDurSec,
      maxDurQuotaSec,
      fastThresholdSec,
    };
  }

  function annotateStudents(allList, stats, meta) {
    const fastThresholdSec = stats.fastThresholdSec || computeFastThresholdSec(meta);
    const completed = allList.filter((s) => s.isCompleted);

    // Peringkat kompetitif (tie-break: durasi lebih singkat)
    const ranked = [...completed].sort((a, b) => b.score - a.score || a.durationSec - b.durationSec || a.attemptId - b.attemptId);
    const n = ranked.length;
    ranked.forEach((s, idx) => {
      s.rank = idx + 1;
      s.percentile = n > 1 ? Math.round(((n - 1 - idx) / (n - 1)) * 100) : 100;
      s.zScore = stats.stdDev > 0 ? (s.score - stats.mean) / stats.stdDev : 0;
      s.isFast = s.durationSec > 0 && s.durationSec < fastThresholdSec;
      s.isOutlier = s.zScore < -2;
    });

    allList.forEach((s) => {
      if (!s.isCompleted) {
        s.rank = null;
        s.percentile = null;
        s.zScore = null;
        s.isFast = false;
        s.isOutlier = false;
      }
    });

    return allList;
  }

  function computeGroupBreakdown(allList, groups, kkm) {
    const map = new Map();
    (groups || []).forEach((g) => {
      map.set(Number(g.id), {
        id: Number(g.id),
        name: String(g.name),
        total: 0,
        completed: 0,
        unfinished: 0,
        scores: [],
        durSum: 0,
        passCount: 0,
        cheatCount: 0,
      });
    });

    allList.forEach((s) => {
      const gids = s.groupIds && s.groupIds.length ? s.groupIds : [0];
      gids.forEach((gid) => {
        if (!map.has(gid)) {
          map.set(gid, {
            id: gid,
            name: gid === 0 ? 'Tanpa Kelas' : ('Kelas #' + gid),
            total: 0,
            completed: 0,
            unfinished: 0,
            scores: [],
            durSum: 0,
            passCount: 0,
            cheatCount: 0,
          });
        }
        const rec = map.get(gid);
        rec.total += 1;
        if (s.hasCheatSignal) rec.cheatCount += 1;
        if (s.isCompleted) {
          rec.completed += 1;
          rec.scores.push(s.score);
          rec.durSum += s.durationSec;
          if (s.score >= kkm) rec.passCount += 1;
        } else {
          rec.unfinished += 1;
        }
      });
    });

    const out = [];
    map.forEach((rec) => {
      if (rec.total === 0) return;
      rec.scores.sort((a, b) => a - b);
      const c = rec.completed;
      const mean = c > 0 ? rec.scores.reduce((a, b) => a + b, 0) / c : 0;
      out.push({
        id: rec.id,
        name: rec.name,
        total: rec.total,
        completed: c,
        unfinished: rec.unfinished,
        mean,
        median: c > 0 ? quantile(rec.scores, 0.5) : 0,
        min: c > 0 ? rec.scores[0] : 0,
        max: c > 0 ? rec.scores[c - 1] : 0,
        passCount: rec.passCount,
        passRate: c > 0 ? (rec.passCount / c) * 100 : 0,
        avgDurSec: c > 0 ? rec.durSum / c : 0,
        cheatCount: rec.cheatCount,
      });
    });

    return out.sort((a, b) => b.mean - a.mean || a.name.localeCompare(b.name, 'id'));
  }

  /**
   * Decimation deterministik berstrata untuk scatter plot bila peserta > threshold.
   * Mempertahankan ekstrem (min/maks skor & durasi), outlier (Z < -2), dan sinyal cheat,
   * lalu mengambil sampel merata sepanjang urutan skor sehingga pola sebaran tetap akurat.
   */
  function decimateScatterPoints(completedList, maxPoints) {
    const limit = Math.max(50, Number(maxPoints) || 1500);
    const totalCount = completedList.length;
    if (totalCount <= limit) {
      return {
        items: completedList,
        totalCount,
        sampledCount: totalCount,
        isDecimated: false,
      };
    }

    const pickedSet = new Set();
    const picked = [];
    const add = (item) => {
      if (!item || pickedSet.has(item.attemptId)) return;
      pickedSet.add(item.attemptId);
      picked.push(item);
    };

    // 1. Pertahankan 4 ekstrem utama
    let minS = completedList[0];
    let maxS = completedList[0];
    let minD = completedList[0];
    let maxD = completedList[0];
    for (let i = 1; i < totalCount; i++) {
      const s = completedList[i];
      if (s.score < minS.score) minS = s;
      if (s.score > maxS.score) maxS = s;
      if (s.durationSec < minD.durationSec) minD = s;
      if (s.durationSec > maxD.durationSec) maxD = s;
    }
    add(minS);
    add(maxS);
    add(minD);
    add(maxD);

    // 2. Pertahankan outlier & sinyal cheat (hingga maks 20% kuota agar distribusi umum tak kalah)
    const priorityCap = Math.floor(limit * 0.2);
    for (let i = 0; i < totalCount && picked.length < priorityCap; i++) {
      const s = completedList[i];
      if (s.isOutlier || s.hasCheatSignal) {
        add(s);
      }
    }

    // 3. Sampling berstrata merata berdasarkan urutan skor lalu durasi
    const remaining = completedList
      .filter((s) => !pickedSet.has(s.attemptId))
      .sort((a, b) => a.score - b.score || a.durationSec - b.durationSec || a.attemptId - b.attemptId);

    const slots = Math.max(0, limit - picked.length);
    if (slots > 0 && remaining.length > 0) {
      const step = remaining.length / slots;
      for (let i = 0; i < slots; i++) {
        const idx = Math.min(remaining.length - 1, Math.floor(i * step));
        add(remaining[idx]);
      }
    }

    return {
      items: picked,
      totalCount,
      sampledCount: picked.length,
      isDecimated: true,
    };
  }

  function filterAndSortStudents(list, filters) {
    const f = filters || {};
    const q = String(f.search || '').trim().toLowerCase();
    const kkm = Number(f.kkm) || 0;
    const statusFilter = f.statusFilter || 'all';
    const bracketFilter = f.bracketFilter || 'all';
    const sortBy = f.sortBy || 'score_desc';

    return list
      .filter((s) => {
        if (q) {
          const hay = (s.name + ' ' + s.username + ' ' + s.regNo + ' ' + s.groupLabel).toLowerCase();
          if (!hay.includes(q)) return false;
        }

        if (statusFilter === 'unfinished') {
          if (s.isCompleted) return false;
        } else if (statusFilter === 'pass') {
          if (!s.isCompleted || s.score < kkm) return false;
        } else if (statusFilter === 'fail') {
          if (!s.isCompleted || s.score >= kkm) return false;
        } else if (statusFilter === 'fast') {
          if (!s.isFast) return false;
        } else if (statusFilter === 'cheat') {
          if (!s.hasCheatSignal) return false;
        } else if (statusFilter === 'forced_timeout') {
          if (!s.isTimeoutOrForce) return false;
        } else if (statusFilter === 'outlier') {
          if (!s.isOutlier) return false;
        }

        if (bracketFilter !== 'all') {
          if (!s.isCompleted) return false;
          const pct = s.scorePct;
          if (bracketFilter === '90-100' && pct < 90) return false;
          if (bracketFilter === '80-89' && (pct < 80 || pct >= 90)) return false;
          if (bracketFilter === '70-79' && (pct < 70 || pct >= 80)) return false;
          if (bracketFilter === '60-69' && (pct < 60 || pct >= 70)) return false;
          if (bracketFilter === '0-59' && pct >= 60) return false;
        }

        return true;
      })
      .sort((a, b) => {
        // Selalu letakkan peserta belum selesai di bawah saat mengurutkan berdasarkan nilai
        const scoreVal = (s, fallback) => (s.isCompleted ? s.score : fallback);
        switch (sortBy) {
          case 'score_desc':
            return scoreVal(b, -Infinity) - scoreVal(a, -Infinity) || a.durationSec - b.durationSec;
          case 'score_asc':
            return scoreVal(a, Infinity) - scoreVal(b, Infinity) || a.durationSec - b.durationSec;
          case 'name_asc':
            return a.name.localeCompare(b.name, 'id');
          case 'name_desc':
            return b.name.localeCompare(a.name, 'id');
          case 'time_asc':
            return a.durationSec - b.durationSec;
          case 'time_desc':
            return b.durationSec - a.durationSec;
          case 'start_asc':
            return a.startedAt.localeCompare(b.startedAt);
          case 'strikes_desc':
            return b.cheatStrikes - a.cheatStrikes || scoreVal(a, Infinity) - scoreVal(b, Infinity);
          default:
            return 0;
        }
      });
  }

  function csvCell(val) {
    const s = String(val == null ? '' : val);
    // Cegah CSV formula injection (=, +, -, @ di awal sel Excel)
    const safe = /^[=+\-@\t\r]/.test(s) ? ("'" + s) : s;
    return '"' + safe.replace(/"/g, '""') + '"';
  }

  function buildCsv(rows, meta, kkm) {
    const headers = [
      'Peringkat',
      'Username',
      'No. Registrasi',
      'Nama Peserta',
      'Kelas',
      'Nilai',
      'Persentase (%)',
      'Predikat',
      'Z-Score',
      'Durasi',
      'Poin/Menit',
      'Waktu Mulai',
      'Waktu Selesai',
      'Status Attempt',
      'Alasan Selesai',
      'Cheat Strikes',
      'Perangkat',
      'Status KKM (>=' + kkm + ')',
    ];
    const lines = [headers.map(csvCell).join(',')];
    rows.forEach((s) => {
      const kkmStatus = !s.isCompleted
        ? 'Belum Selesai'
        : (s.score >= kkm ? 'Tuntas' : 'Belum Tuntas');
      lines.push([
        s.rank != null ? s.rank : '',
        s.username,
        s.regNo,
        s.name,
        s.groupLabel,
        s.isCompleted ? s.score.toFixed(3) : '',
        s.isCompleted ? s.scorePct.toFixed(1) : '',
        s.grade || '',
        s.zScore != null ? s.zScore.toFixed(3) : '',
        s.timeDiff,
        s.isCompleted ? s.ptsPerMin.toFixed(2) : '',
        s.startedAt,
        s.finishedAt,
        attemptStatusLabel(s.status, s.pauseReason),
        completionReasonLabel(s.completionReason),
        s.cheatStrikes,
        deviceClassLabel(s.deviceClass) + (s.kioskBypass ? ' (Bypass)' : ''),
        kkmStatus,
      ].map(csvCell).join(','));
    });
    return '\uFEFF' + lines.join('\r\n');
  }

  function buildDurationBins(maxDurQuotaSec, maxObservedDurSec) {
    const refMin = Math.max(
      Math.ceil((maxDurQuotaSec || 0) / 60),
      Math.ceil((maxObservedDurSec || 0) / 60),
      30
    );
    if (refMin <= 30) {
      return [
        { label: '< 5m', min: 0, max: 300 },
        { label: '5–9m', min: 300, max: 600 },
        { label: '10–14m', min: 600, max: 900 },
        { label: '15–19m', min: 900, max: 1200 },
        { label: '20–24m', min: 1200, max: 1500 },
        { label: '≥ 25m', min: 1500, max: Infinity },
      ];
    }
    if (refMin <= 65) {
      return [
        { label: '< 10m', min: 0, max: 600 },
        { label: '10–19m', min: 600, max: 1200 },
        { label: '20–29m', min: 1200, max: 1800 },
        { label: '30–39m', min: 1800, max: 2400 },
        { label: '40–49m', min: 2400, max: 3000 },
        { label: '≥ 50m', min: 3000, max: Infinity },
      ];
    }
    return [
      { label: '< 15m', min: 0, max: 900 },
      { label: '15–29m', min: 900, max: 1800 },
      { label: '30–44m', min: 1800, max: 2700 },
      { label: '45–59m', min: 2700, max: 3600 },
      { label: '60–74m', min: 3600, max: 4500 },
      { label: '≥ 75m', min: 4500, max: Infinity },
    ];
  }

  function buildHistogramBins(maxScore) {
    const m = maxScore > 0 ? maxScore : 100;
    const fmt = (v) => (Number.isInteger(v) ? String(v) : v.toFixed(1));
    const specs = [
      { p0: 0, p1: 50, filter: '0-59' },
      { p0: 50, p1: 60, filter: '0-59' },
      { p0: 60, p1: 70, filter: '60-69' },
      { p0: 70, p1: 75, filter: '70-79' },
      { p0: 75, p1: 80, filter: '70-79' },
      { p0: 80, p1: 85, filter: '80-89' },
      { p0: 85, p1: 90, filter: '80-89' },
      { p0: 90, p1: 100.01, filter: '90-100' },
    ];
    return specs.map((sp, idx) => {
      const min = (sp.p0 / 100) * m;
      const max = sp.p1 > 100 ? m + 0.001 : (sp.p1 / 100) * m;
      const label = idx === 0
        ? '< ' + fmt((50 / 100) * m)
        : (idx === specs.length - 1
          ? fmt((90 / 100) * m) + '–' + fmt(m)
          : fmt(min) + '–' + fmt(max - (m >= 50 ? 1 : 0.1)));
      return { label, min, max, filter: sp.filter };
    });
  }

  const Core = {
    escapeHtml,
    formatDurationHms,
    formatDurationReadable,
    formatTimeOnly,
    getInitials,
    scoreToGrade,
    quantile,
    completionReasonLabel,
    attemptStatusLabel,
    deviceClassLabel,
    expandRows,
    computeFastThresholdSec,
    computeStats,
    annotateStudents,
    computeGroupBreakdown,
    decimateScatterPoints,
    filterAndSortStudents,
    buildCsv,
    buildDurationBins,
    buildHistogramBins,
  };

  // ── Browser UI Orchestrator ─────────────────────────────────────────

  function readThemePalette() {
    const cs = getComputedStyle(document.documentElement);
    const get = (name, fb) => (cs.getPropertyValue(name) || '').trim() || fb;
    const isDark = document.documentElement.getAttribute('data-theme') === 'dark';
    return {
      isDark,
      brand: get('--brand-color', '#0e8a6b'),
      brandSoft: get('--brand-soft', 'rgba(14, 138, 107, 0.14)'),
      ok: get('--ok', '#0e8a6b'),
      danger: get('--danger', '#d64550'),
      warn: get('--warn', '#b07d1f'),
      info: get('--info', '#1479a8'),
      textPrimary: get('--text-primary', isDark ? '#eceef0' : '#131517'),
      textSecondary: get('--text-secondary', isDark ? '#9ba2ab' : '#5c626a'),
      grid: isDark ? 'rgba(255, 255, 255, 0.08)' : 'rgba(16, 24, 40, 0.08)',
      tooltipBg: isDark ? '#0b0d0f' : '#131517',
    };
  }

  function hexOrCssWithAlpha(color, alpha) {
    if (color.startsWith('#')) {
      const hex = color.slice(1);
      const full = hex.length === 3 ? hex.split('').map((c) => c + c).join('') : hex;
      if (full.length === 6) {
        const r = parseInt(full.slice(0, 2), 16);
        const g = parseInt(full.slice(2, 4), 16);
        const b = parseInt(full.slice(4, 6), 16);
        return 'rgba(' + r + ',' + g + ',' + b + ',' + alpha + ')';
      }
    }
    if (color.startsWith('rgb(')) {
      return color.replace('rgb(', 'rgba(').replace(')', ',' + alpha + ')');
    }
    return color;
  }

  function mount(config) {
    const rootEl = document.getElementById(config.rootId || 'resultAnalyticsRoot');
    if (!rootEl) return null;

    const state = {
      payload: null,
      meta: null,
      groups: [],
      allStudents: [],
      scopedStudents: [],
      scopedCompleted: [],
      stats: null,
      groupBreakdown: [],
      selectedGroupId: 'all',
      kkm: 75,
      systemKkm: 75,
      maxScore: 100,
      scatterThreshold: 1500,
      activeTab: 'overview',
      search: '',
      statusFilter: 'all',
      bracketFilter: 'all',
      sortBy: 'score_desc',
      pageSize: 25,
      currentPage: 1,
      charts: {
        dist: null,
        scatter: null,
        wave: null,
        dur: null,
        group: null,
      },
      toastTimer: null,
      modalInstance: null,
    };

    const $ = (id) => document.getElementById(id);

    function showToast(msg) {
      const el = $('anToast');
      const txt = $('anToastMsg');
      if (!el || !txt) return;
      txt.textContent = msg;
      el.classList.add('is-visible');
      if (state.toastTimer) clearTimeout(state.toastTimer);
      state.toastTimer = setTimeout(() => el.classList.remove('is-visible'), 2800);
    }

    function destroyChart(key) {
      if (state.charts[key]) {
        state.charts[key].destroy();
        state.charts[key] = null;
      }
    }

    function recomputeScope() {
      const gid = state.selectedGroupId;
      state.scopedStudents = gid === 'all'
        ? state.allStudents.slice()
        : state.allStudents.filter((s) => s.groupIds.includes(Number(gid)));

      state.scopedCompleted = state.scopedStudents.filter((s) => s.isCompleted);
      state.stats = computeStats(state.scopedCompleted, state.meta);
      annotateStudents(state.scopedStudents, state.stats, state.meta);
      state.groupBreakdown = computeGroupBreakdown(state.allStudents, state.groups, state.kkm);
    }

    function renderMetaAndControls() {
      const m = state.meta;
      const sum = state.payload.server_summary || {};
      const maxS = state.maxScore;

      const metaLine = [];
      if (m.begin_time) {
        const endPart = m.end_time ? (' – ' + formatTimeOnly(m.end_time)) : '';
        metaLine.push('Jadwal ' + m.begin_time.slice(0, 16) + endPart);
      }
      if (m.duration_minutes > 0) metaLine.push('Durasi ' + m.duration_minutes + ' menit');
      metaLine.push('Skor maks ' + maxS);
      if (m.exam_mode === 'static') metaLine.push('Mode Statis');
      if (m.require_kiosk) metaLine.push('Wajib Kiosk');

      const subEl = $('anHeroMeta');
      if (subEl) subEl.textContent = metaLine.join(' · ');

      const kkmInput = $('anKkmInput');
      if (kkmInput) {
        kkmInput.min = '0';
        kkmInput.max = String(maxS);
        kkmInput.step = maxS <= 20 ? '0.5' : '1';
        kkmInput.value = String(state.kkm);
      }
      if ($('anKkmDisplay')) $('anKkmDisplay').textContent = String(state.kkm) + ' / ' + maxS;

      // Preset buttons relative to max_score
      const p70 = Math.round(maxS * 0.7);
      const p75 = Math.round(maxS * 0.75);
      const p80 = Math.round(maxS * 0.8);
      const presetsWrap = $('anKkmPresets');
      if (presetsWrap) {
        const items = [
          { key: 'system', label: 'Sistem (' + state.systemKkm + ')', val: state.systemKkm },
          { key: 'p70', label: String(p70), val: p70 },
          { key: 'p75', label: String(p75), val: p75 },
          { key: 'p80', label: String(p80), val: p80 },
        ];
        presetsWrap.innerHTML = items.map((it) => {
          const active = Math.abs(state.kkm - it.val) < 0.01;
          return '<button type="button" class="an-preset-btn' + (active ? ' is-active' : '') + '" data-kkm-val="' + it.val + '">' + escapeHtml(it.label) + '</button>';
        }).join('');
        presetsWrap.querySelectorAll('.an-preset-btn').forEach((btn) => {
          btn.addEventListener('click', () => {
            state.kkm = Number(btn.dataset.kkmVal);
            onKkmChange();
          });
        });
      }

      // Group filter dropdown
      const groupSel = $('anGroupFilter');
      if (groupSel) {
        if (state.groups.length > 1) {
          groupSel.closest('.an-group-ctl').hidden = false;
          const prev = state.selectedGroupId;
          groupSel.innerHTML = '<option value="all">Semua Kelas (' + (sum.total_attempts || state.allStudents.length) + ')</option>' +
            state.groups.map((g) => {
              const cnt = state.allStudents.filter((s) => s.groupIds.includes(g.id)).length;
              return '<option value="' + g.id + '">' + escapeHtml(g.name) + ' (' + cnt + ')</option>';
            }).join('');
          groupSel.value = prev;
        } else {
          groupSel.closest('.an-group-ctl').hidden = true;
        }
      }
    }

    function renderKpisAndBoxplot() {
      const st = state.stats;
      const completed = state.scopedCompleted;
      const totalScoped = state.scopedStudents.length;
      const unfinishedCount = totalScoped - completed.length;
      const maxS = state.maxScore;

      // 1. Total Peserta
      $('anKpiTotal').textContent = String(completed.length);
      $('anKpiTotalMeta').textContent = unfinishedCount > 0
        ? (completed.length + ' selesai · ' + unfinishedCount + ' aktif/terkunci')
        : (completed.length + ' attempt selesai');

      // 2. Rata-rata
      $('anKpiMean').textContent = st.count ? st.mean.toFixed(2) : '—';
      $('anKpiTrim').textContent = st.count ? ('Trim ' + st.trimmedMean.toFixed(1)) : '';
      $('anKpiMedMod').textContent = st.count
        ? ('Med ' + st.median.toFixed(2) + ' · Mod ' + st.mode.toFixed(1))
        : 'Belum ada nilai selesai';

      // 3. Ketuntasan Dinamis
      const passed = completed.filter((s) => s.score >= state.kkm);
      const failed = completed.filter((s) => s.score < state.kkm);
      const passPct = st.count ? (passed.length / st.count) * 100 : 0;
      const avgMargin = passed.length ? passed.reduce((a, s) => a + (s.score - state.kkm), 0) / passed.length : 0;
      const avgDeficit = failed.length ? failed.reduce((a, s) => a + (state.kkm - s.score), 0) / failed.length : 0;

      $('anKpiPassLabel').textContent = 'Tuntas (≥ ' + state.kkm + ')';
      $('anKpiPassPct').textContent = st.count ? (passPct.toFixed(1) + '%') : '—';
      $('anKpiPassCount').textContent = '(' + passed.length + '/' + st.count + ')';
      $('anKpiPassBar').style.width = passPct.toFixed(1) + '%';
      $('anKpiPassGap').textContent = !st.count
        ? '—'
        : (failed.length
          ? ('Margin +' + avgMargin.toFixed(1) + ' · Defisit -' + avgDeficit.toFixed(1))
          : ('Semua tuntas (margin +' + avgMargin.toFixed(1) + ')'));

      // 4. Kuartil & IQR
      $('anKpiIqr').textContent = st.count ? st.iqr.toFixed(2) : '—';
      $('anKpiQuartiles').textContent = st.count
        ? ('Q1 ' + st.q1.toFixed(1) + ' · Q3 ' + st.q3.toFixed(1))
        : 'Q1 — · Q3 —';

      // 5. Rentang & SD
      $('anKpiRange').textContent = st.count ? (st.min.toFixed(1) + '–' + st.max.toFixed(1)) : '—';
      $('anKpiStd').textContent = st.count
        ? ('SD ' + st.stdDev.toFixed(2) + ' · CV ' + st.cv.toFixed(1) + '%')
        : 'SD — · CV —';

      // 6. Durasi & Pace
      const quotaPct = st.maxDurQuotaSec > 0 ? (st.avgDurSec / st.maxDurQuotaSec) * 100 : 0;
      $('anKpiDur').textContent = st.count ? formatDurationReadable(st.avgDurSec) : '—';
      $('anKpiQuota').textContent = (st.count && st.maxDurQuotaSec > 0) ? (quotaPct.toFixed(0) + '% kuota') : '';
      $('anKpiDurSub').textContent = st.count
        ? ('Min ' + formatDurationReadable(st.minDurSec) + ' · Maks ' + formatDurationReadable(st.maxDurSec))
        : '—';

      $('anTabCountBadge').textContent = String(totalScoped);

      // Box-plot visual
      const toPct = (v) => Math.max(0, Math.min(100, (v / maxS) * 100));
      const bpTitle = $('anBoxplotTitle');
      if (bpTitle) bpTitle.textContent = 'Peta Sebaran Persentil & Kuartil (Skala 0 – ' + maxS + ')';

      const bpEl = $('anBoxplotVisual');
      if (bpEl) {
        if (!st.count) {
          bpEl.innerHTML = '<div class="text-secondary small py-2">Belum ada attempt selesai untuk memetakan kuartil.</div>';
        } else {
          const ticks = [0, 0.25, 0.5, 0.75, 1].map((f) => {
            const val = maxS * f;
            return '<span>' + (Number.isInteger(val) ? val : val.toFixed(1)) + '</span>';
          }).join('');
          bpEl.innerHTML =
            '<div class="an-bp-track-wrap">' +
              '<div class="an-bp-track">' +
                '<div class="an-bp-whisker" style="left:' + toPct(st.min) + '%;width:' + Math.max(0, toPct(st.max) - toPct(st.min)) + '%"></div>' +
                '<div class="an-bp-cap" style="left:' + toPct(st.min) + '%"></div>' +
                '<div class="an-bp-cap" style="left:' + toPct(st.max) + '%"></div>' +
                '<div class="an-bp-iqr" style="left:' + toPct(st.q1) + '%;width:' + Math.max(1, toPct(st.q3) - toPct(st.q1)) + '%" title="IQR: ' + st.q1.toFixed(1) + ' – ' + st.q3.toFixed(1) + '"></div>' +
                '<div class="an-bp-kkm" style="left:' + toPct(state.kkm) + '%" title="KKM Simulasi: ' + state.kkm + '"></div>' +
                '<div class="an-bp-dot is-mean" style="left:' + toPct(st.mean) + '%" title="Mean: ' + st.mean.toFixed(2) + '"></div>' +
                '<div class="an-bp-dot is-median" style="left:' + toPct(st.median) + '%" title="Median: ' + st.median.toFixed(2) + '"></div>' +
              '</div>' +
            '</div>' +
            '<div class="an-bp-ticks">' + ticks + '</div>';
        }
      }

      const pillsEl = $('anPercentilePills');
      if (pillsEl) {
        const items = [
          { k: 'Min', v: st.count ? st.min.toFixed(1) : '—' },
          { k: 'P10', v: st.count ? st.p10.toFixed(1) : '—' },
          { k: 'Q1 (25%)', v: st.count ? st.q1.toFixed(1) : '—' },
          { k: 'Median', v: st.count ? st.median.toFixed(1) : '—', cls: 'is-brand' },
          { k: 'Mean', v: st.count ? st.mean.toFixed(1) : '—', cls: 'is-warn' },
          { k: 'Q3 (75%)', v: st.count ? st.q3.toFixed(1) : '—' },
          { k: 'P90', v: st.count ? st.p90.toFixed(1) : '—' },
          { k: 'Maks', v: st.count ? st.max.toFixed(1) : '—' },
        ];
        pillsEl.innerHTML = items.map((it) =>
          '<div class="an-pct-pill">' +
            '<span class="an-pct-k">' + it.k + '</span>' +
            '<span class="an-pct-v ' + (it.cls || '') + '">' + it.v + '</span>' +
          '</div>'
        ).join('');
      }
    }

    function renderSignalsAndGrades() {
      const st = state.stats;
      const scoped = state.scopedStudents;
      const completed = state.scopedCompleted;

      const fastMin = Math.round((st.fastThresholdSec || 600) / 60);
      const fastCount = completed.filter((s) => s.isFast).length;
      const cheatCount = scoped.filter((s) => s.hasCheatSignal).length;
      const timeoutForceCount = completed.filter((s) => s.isTimeoutOrForce).length;
      const outlierCount = completed.filter((s) => s.isOutlier).length;
      const unfinishedCount = scoped.length - completed.length;

      const sigWrap = $('anSignalsGrid');
      if (sigWrap) {
        const cards = [
          {
            key: 'fast',
            label: 'Selesai Ekspres (<' + fastMin + 'm)',
            count: fastCount,
            icon: 'bi-lightning-charge',
            tone: fastCount > 0 ? 'is-warn' : '',
            hint: 'Durasi sangat singkat',
          },
          {
            key: 'cheat',
            label: 'Pelanggaran / Strikes',
            count: cheatCount,
            icon: 'bi-shield-exclamation',
            tone: cheatCount > 0 ? 'is-danger' : '',
            hint: 'Cheat strike / bypass / auto-submit',
          },
          {
            key: 'forced_timeout',
            label: 'Timeout / Paksa Kumpul',
            count: timeoutForceCount,
            icon: 'bi-alarm',
            tone: timeoutForceCount > 0 ? 'is-info' : '',
            hint: 'Selesai otomatis atau oleh pengawas',
          },
          {
            key: 'outlier',
            label: 'Outlier Rendah (Z < -2)',
            count: outlierCount,
            icon: 'bi-exclamation-octagon',
            tone: outlierCount > 0 ? 'is-danger' : '',
            hint: 'Jauh di bawah rata-rata',
          },
        ];
        if (unfinishedCount > 0) {
          cards.push({
            key: 'unfinished',
            label: 'Belum Selesai / Terkunci',
            count: unfinishedCount,
            icon: 'bi-hourglass-split',
            tone: 'is-warn',
            hint: 'Tidak dihitung ke rata-rata',
          });
        }

        sigWrap.innerHTML = cards.map((c) =>
          '<button type="button" class="an-sig-card ' + c.tone + '" data-signal="' + c.key + '">' +
            '<div class="an-sig-top">' +
              '<span class="an-sig-label">' + escapeHtml(c.label) + '</span>' +
              '<i class="bi ' + c.icon + '" aria-hidden="true"></i>' +
            '</div>' +
            '<div class="an-sig-bot">' +
              '<span class="an-sig-val">' + c.count + '</span>' +
              '<span class="an-sig-link">' + escapeHtml(c.hint) + '</span>' +
            '</div>' +
          '</button>'
        ).join('');

        sigWrap.querySelectorAll('.an-sig-card').forEach((btn) => {
          btn.addEventListener('click', () => {
            state.statusFilter = btn.dataset.signal;
            state.bracketFilter = 'all';
            state.currentPage = 1;
            $('anStatusFilter').value = state.statusFilter;
            $('anBracketFilter').value = 'all';
            switchTab('students');
            renderTable();
          });
        });
      }

      // Pearson r badge
      const rAbs = Math.abs(st.pearsonR);
      const rDesc = rAbs < 0.2 ? 'sangat lemah' : rAbs < 0.4 ? 'lemah' : rAbs < 0.6 ? 'sedang' : 'kuat';
      const pearsonEl = $('anPearsonBadge');
      if (pearsonEl) {
        pearsonEl.textContent = st.count > 1
          ? ('Korelasi Durasi–Nilai (r): ' + (st.pearsonR >= 0 ? '+' : '') + st.pearsonR.toFixed(3) + ' (' + rDesc + ')')
          : 'Korelasi Durasi–Nilai (r): —';
      }

      // Grade matrix A–E
      const maxS = state.maxScore;
      const fmtR = (pct) => {
        const v = (pct / 100) * maxS;
        return Number.isInteger(v) ? String(v) : v.toFixed(1);
      };
      const grades = [
        { code: 'A', label: 'Sangat Baik', range: fmtR(90) + '–' + fmtR(100), filter: '90-100', cls: 'is-a' },
        { code: 'B', label: 'Baik', range: fmtR(80) + '–' + fmtR(89.9), filter: '80-89', cls: 'is-b' },
        { code: 'C', label: 'Cukup', range: fmtR(70) + '–' + fmtR(79.9), filter: '70-79', cls: 'is-c' },
        { code: 'D', label: 'Kurang', range: fmtR(60) + '–' + fmtR(69.9), filter: '60-69', cls: 'is-d' },
        { code: 'E', label: 'Bimbingan', range: '< ' + fmtR(60), filter: '0-59', cls: 'is-e' },
      ];

      const gradeStats = grades.map((g) => {
        const members = completed.filter((s) => s.grade === g.code);
        const pct = st.count ? (members.length / st.count) * 100 : 0;
        const avgD = members.length ? members.reduce((a, s) => a + s.durationSec, 0) / members.length : 0;
        return Object.assign({}, g, { count: members.length, pct, avgD });
      });

      const barEl = $('anGradeStackedBar');
      if (barEl) {
        barEl.innerHTML = gradeStats
          .filter((g) => g.count > 0)
          .map((g) => '<div class="an-grade-seg ' + g.cls + '" style="width:' + g.pct.toFixed(2) + '%" title="Predikat ' + g.code + ': ' + g.count + ' siswa (' + g.pct.toFixed(1) + '%)"></div>')
          .join('');
      }

      const gridEl = $('anGradeCardsGrid');
      if (gridEl) {
        gridEl.innerHTML = gradeStats.map((g) =>
          '<button type="button" class="an-grade-card" data-grade-filter="' + g.filter + '">' +
            '<div class="an-grade-top">' +
              '<span class="an-grade-badge ' + g.cls + '">' + g.code + '</span>' +
              '<span class="an-grade-range">' + escapeHtml(g.range) + '</span>' +
            '</div>' +
            '<div class="an-grade-mid">' +
              '<span class="an-grade-cnt">' + g.count + '</span>' +
              '<span class="an-grade-pct">' + g.pct.toFixed(1) + '%</span>' +
            '</div>' +
            '<span class="an-grade-sub">' + escapeHtml(g.label) + ' · ' + (g.count ? formatDurationReadable(g.avgD) : '—') + '</span>' +
          '</button>'
        ).join('');

        gridEl.querySelectorAll('.an-grade-card').forEach((btn) => {
          btn.addEventListener('click', () => {
            state.bracketFilter = btn.dataset.gradeFilter;
            state.statusFilter = 'all';
            state.currentPage = 1;
            $('anBracketFilter').value = state.bracketFilter;
            $('anStatusFilter').value = 'all';
            switchTab('students');
            renderTable();
          });
        });
      }
    }

    function renderGroupComparison() {
      const section = $('anGroupComparisonSection');
      if (!section) return;
      const list = state.groupBreakdown;
      if (list.length < 2) {
        section.hidden = true;
        destroyChart('group');
        return;
      }
      section.hidden = false;

      const tbody = $('anGroupTableBody');
      if (tbody) {
        tbody.innerHTML = list.map((g) => {
          const isSelected = String(state.selectedGroupId) === String(g.id);
          return (
            '<tr class="an-group-row' + (isSelected ? ' is-selected' : '') + '" data-group-id="' + g.id + '">' +
              '<td class="fw-semibold">' + escapeHtml(g.name) + '</td>' +
              '<td class="an-num text-end">' + g.completed + (g.unfinished > 0 ? ' <span class="text-secondary">(' + g.unfinished + ' aktif)</span>' : '') + '</td>' +
              '<td class="an-num text-end fw-semibold">' + (g.completed ? g.mean.toFixed(2) : '—') + '</td>' +
              '<td class="an-num text-end">' + (g.completed ? g.median.toFixed(1) : '—') + '</td>' +
              '<td class="an-num text-end">' + (g.completed ? (g.passRate.toFixed(1) + '%') : '—') + '</td>' +
              '<td class="an-num text-end">' + (g.completed ? formatDurationReadable(g.avgDurSec) : '—') + '</td>' +
              '<td class="an-num text-end">' + (g.cheatCount > 0 ? ('<span class="an-pill is-danger">' + g.cheatCount + '</span>') : '<span class="text-secondary">0</span>') + '</td>' +
            '</tr>'
          );
        }).join('');

        tbody.querySelectorAll('.an-group-row').forEach((tr) => {
          tr.addEventListener('click', () => {
            const clickedId = tr.dataset.groupId;
            state.selectedGroupId = String(state.selectedGroupId) === clickedId ? 'all' : clickedId;
            if ($('anGroupFilter')) $('anGroupFilter').value = state.selectedGroupId;
            state.currentPage = 1;
            recomputeScope();
            renderAll();
          });
        });
      }

      if (typeof Chart === 'undefined') return;
      const pal = readThemePalette();
      destroyChart('group');
      const canvas = $('anGroupChart');
      if (!canvas) return;

      const labels = list.map((g) => g.name);
      const means = list.map((g) => +(g.mean.toFixed(2)));
      const passRates = list.map((g) => +(g.passRate.toFixed(1)));

      state.charts.group = new Chart(canvas.getContext('2d'), {
        type: 'bar',
        data: {
          labels,
          datasets: [
            {
              type: 'bar',
              label: 'Rata-rata Nilai',
              data: means,
              backgroundColor: hexOrCssWithAlpha(pal.brand, 0.72),
              borderColor: pal.brand,
              borderWidth: 1,
              borderRadius: 6,
              maxBarThickness: 36,
              yAxisID: 'y',
            },
            {
              type: 'line',
              label: 'Ketuntasan (%)',
              data: passRates,
              borderColor: pal.info,
              backgroundColor: pal.info,
              tension: 0.25,
              pointRadius: 3.5,
              yAxisID: 'y1',
            },
          ],
        },
        options: {
          animation: false,
          responsive: true,
          maintainAspectRatio: false,
          onClick: (_, elems) => {
            if (!elems.length) return;
            const grp = list[elems[0].index];
            if (!grp) return;
            const nextId = String(grp.id);
            state.selectedGroupId = String(state.selectedGroupId) === nextId ? 'all' : nextId;
            if ($('anGroupFilter')) $('anGroupFilter').value = state.selectedGroupId;
            state.currentPage = 1;
            recomputeScope();
            renderAll();
          },
          plugins: {
            legend: {
              position: 'bottom',
              labels: { color: pal.textSecondary, boxWidth: 10, font: { size: 11 } },
            },
            tooltip: { backgroundColor: pal.tooltipBg, padding: 10, cornerRadius: 8 },
          },
          scales: {
            x: { grid: { display: false }, ticks: { color: pal.textSecondary, font: { size: 11 } } },
            y: {
              min: 0,
              max: state.maxScore,
              position: 'left',
              title: { display: true, text: 'Rata-rata', color: pal.textSecondary, font: { size: 10 } },
              grid: { color: pal.grid },
              ticks: { color: pal.textSecondary, font: { size: 10 } },
            },
            y1: {
              min: 0,
              max: 100,
              position: 'right',
              title: { display: true, text: 'Tuntas (%)', color: pal.textSecondary, font: { size: 10 } },
              grid: { drawOnChartArea: false },
              ticks: { color: pal.textSecondary, font: { size: 10 } },
            },
          },
        },
      });
    }

    function renderCharts() {
      if (typeof Chart === 'undefined') return;
      const pal = readThemePalette();
      const completed = state.scopedCompleted;
      const st = state.stats;
      const maxS = state.maxScore;

      $('anAvgDurPill').textContent = 'Rata-rata: ' + (st.count ? formatDurationReadable(st.avgDurSec) : '—');
      $('anMedDurPill').textContent = 'Median: ' + (st.count ? formatDurationReadable(st.medDurSec) : '—');

      // 1. Histogram Distribusi Nilai
      const bins = buildHistogramBins(maxS);
      const counts = bins.map((b) => completed.filter((s) => s.score >= b.min && s.score < b.max).length);
      const bgColors = bins.map((b) =>
        b.min >= state.kkm
          ? hexOrCssWithAlpha(pal.ok, 0.8)
          : (b.max <= state.kkm ? hexOrCssWithAlpha(pal.danger, 0.78) : hexOrCssWithAlpha(pal.warn, 0.8))
      );

      destroyChart('dist');
      state.charts.dist = new Chart($('anDistChart').getContext('2d'), {
        type: 'bar',
        data: {
          labels: bins.map((b) => b.label),
          datasets: [{
            label: 'Jumlah Peserta',
            data: counts,
            backgroundColor: bgColors,
            borderRadius: 6,
            borderSkipped: false,
            maxBarThickness: 40,
          }],
        },
        options: {
          animation: false,
          responsive: true,
          maintainAspectRatio: false,
          onClick: (_, elems) => {
            if (!elems.length) return;
            state.bracketFilter = bins[elems[0].index].filter;
            state.statusFilter = 'all';
            state.currentPage = 1;
            $('anBracketFilter').value = state.bracketFilter;
            $('anStatusFilter').value = 'all';
            switchTab('students');
            renderTable();
          },
          plugins: {
            legend: { display: false },
            tooltip: {
              backgroundColor: pal.tooltipBg,
              padding: 10,
              cornerRadius: 8,
              callbacks: {
                label: (ctx) => ctx.parsed.y + ' siswa (' + ((ctx.parsed.y / (completed.length || 1)) * 100).toFixed(1) + '%)',
              },
            },
          },
          scales: {
            x: { grid: { display: false }, ticks: { color: pal.textSecondary, font: { size: 11 } } },
            y: { beginAtZero: true, grid: { color: pal.grid }, ticks: { color: pal.textSecondary, precision: 0, font: { size: 11 } } },
          },
        },
      });

      // 2. Scatter Plot (Duration vs Score) dengan Decimation Otomatis > 1500
      const dec = decimateScatterPoints(completed, state.scatterThreshold);
      const decBadge = $('anScatterDecimationNote');
      if (decBadge) {
        if (dec.isDecimated) {
          decBadge.hidden = false;
          decBadge.textContent = 'Menampilkan sampel representatif ' + dec.sampledCount + ' dari ' + dec.totalCount + ' peserta (ekstrem & anomali dipertahankan).';
        } else {
          decBadge.hidden = true;
        }
      }

      const passPts = [];
      const failPts = [];
      dec.items.forEach((s) => {
        const pt = { x: +(s.durationSec / 60).toFixed(1), y: +(s.score.toFixed(2)), student: s };
        if (s.score >= state.kkm) passPts.push(pt);
        else failPts.push(pt);
      });

      destroyChart('scatter');
      state.charts.scatter = new Chart($('anScatterChart').getContext('2d'), {
        type: 'scatter',
        data: {
          datasets: [
            {
              label: 'Tuntas (≥ ' + state.kkm + ')',
              data: passPts,
              backgroundColor: hexOrCssWithAlpha(pal.brand, 0.72),
              borderColor: pal.brand,
              pointRadius: dec.sampledCount > 500 ? 3 : 4.5,
              pointHoverRadius: 6,
            },
            {
              label: 'Belum Tuntas (< ' + state.kkm + ')',
              data: failPts,
              backgroundColor: hexOrCssWithAlpha(pal.danger, 0.76),
              borderColor: pal.danger,
              pointRadius: dec.sampledCount > 500 ? 3 : 4.5,
              pointHoverRadius: 6,
            },
          ],
        },
        options: {
          animation: false,
          responsive: true,
          maintainAspectRatio: false,
          onClick: (_, elems) => {
            if (!elems.length) return;
            const pt = state.charts.scatter.data.datasets[elems[0].datasetIndex].data[elems[0].index];
            if (pt && pt.student) openStudentModal(pt.student);
          },
          plugins: {
            legend: {
              position: 'bottom',
              labels: { color: pal.textSecondary, boxWidth: 10, usePointStyle: true, font: { size: 11 } },
            },
            tooltip: {
              backgroundColor: pal.tooltipBg,
              padding: 10,
              cornerRadius: 8,
              callbacks: {
                label: (ctx) => {
                  const s = ctx.raw.student;
                  return [
                    s.name + ' (' + s.groupLabel + ')',
                    'Nilai: ' + s.score.toFixed(2) + ' · Durasi: ' + s.timeDiff,
                  ];
                },
              },
            },
          },
          scales: {
            x: {
              title: { display: true, text: 'Durasi (menit)', color: pal.textSecondary, font: { size: 11 } },
              grid: { color: pal.grid },
              ticks: { color: pal.textSecondary, font: { size: 11 } },
            },
            y: {
              min: 0,
              max: Math.ceil(maxS * 1.05),
              title: { display: true, text: 'Nilai', color: pal.textSecondary, font: { size: 11 } },
              grid: { color: pal.grid },
              ticks: { color: pal.textSecondary, font: { size: 11 } },
            },
          },
        },
      });

      // 3. Gelombang Waktu Mulai (15-menit) vs Rata-Rata Nilai
      const waveMap = new Map();
      completed.forEach((s) => {
        const hm = formatTimeOnly(s.startedAt);
        if (!hm || hm === '—') return;
        const parts = hm.split(':');
        const hh = parseInt(parts[0], 10) || 0;
        const mm = parseInt(parts[1], 10) || 0;
        const bMin = Math.floor(mm / 15) * 15;
        const key = String(hh).padStart(2, '0') + ':' + String(bMin).padStart(2, '0');
        if (!waveMap.has(key)) waveMap.set(key, { count: 0, sum: 0 });
        const rec = waveMap.get(key);
        rec.count += 1;
        rec.sum += s.score;
      });
      const waveKeys = Array.from(waveMap.keys()).sort();
      const waveCounts = waveKeys.map((k) => waveMap.get(k).count);
      const waveAvgs = waveKeys.map((k) => +(waveMap.get(k).sum / waveMap.get(k).count).toFixed(1));
      if (waveKeys.length) {
        let maxIdx = 0;
        waveCounts.forEach((c, i) => { if (c > waveCounts[maxIdx]) maxIdx = i; });
        $('anPeakWavePill').textContent = 'Puncak: ' + waveKeys[maxIdx] + ' (' + waveCounts[maxIdx] + ' siswa)';
      } else {
        $('anPeakWavePill').textContent = 'Puncak: —';
      }

      destroyChart('wave');
      state.charts.wave = new Chart($('anWaveChart').getContext('2d'), {
        type: 'bar',
        data: {
          labels: waveKeys,
          datasets: [
            {
              type: 'bar',
              label: 'Peserta Masuk',
              data: waveCounts,
              backgroundColor: hexOrCssWithAlpha(pal.info, 0.32),
              borderColor: pal.info,
              borderWidth: 1,
              borderRadius: 6,
              yAxisID: 'y',
            },
            {
              type: 'line',
              label: 'Rata-rata Nilai',
              data: waveAvgs,
              borderColor: pal.ok,
              backgroundColor: pal.ok,
              tension: 0.25,
              pointRadius: 3.5,
              yAxisID: 'y1',
            },
          ],
        },
        options: {
          animation: false,
          responsive: true,
          maintainAspectRatio: false,
          plugins: {
            legend: { position: 'bottom', labels: { color: pal.textSecondary, boxWidth: 10, font: { size: 11 } } },
            tooltip: { backgroundColor: pal.tooltipBg, padding: 10, cornerRadius: 8 },
          },
          scales: {
            x: { grid: { display: false }, ticks: { color: pal.textSecondary, font: { size: 10 } } },
            y: {
              beginAtZero: true,
              position: 'left',
              title: { display: true, text: 'Peserta', color: pal.textSecondary, font: { size: 10 } },
              grid: { color: pal.grid },
              ticks: { color: pal.textSecondary, precision: 0, font: { size: 10 } },
            },
            y1: {
              min: 0,
              max: maxS,
              position: 'right',
              title: { display: true, text: 'Rata-rata', color: pal.textSecondary, font: { size: 10 } },
              grid: { drawOnChartArea: false },
              ticks: { color: pal.textSecondary, font: { size: 10 } },
            },
          },
        },
      });

      // 4. Distribusi Durasi Pengerjaan vs Rata-Rata Nilai
      const durBins = buildDurationBins(st.maxDurQuotaSec, st.maxDurSec);
      const durCounts = [];
      const durAvgs = [];
      durBins.forEach((b) => {
        const list = completed.filter((s) => s.durationSec >= b.min && s.durationSec < b.max);
        durCounts.push(list.length);
        durAvgs.push(list.length ? +(list.reduce((a, s) => a + s.score, 0) / list.length).toFixed(1) : null);
      });

      destroyChart('dur');
      state.charts.dur = new Chart($('anDurChart').getContext('2d'), {
        type: 'bar',
        data: {
          labels: durBins.map((b) => b.label),
          datasets: [
            {
              type: 'bar',
              label: 'Jumlah Siswa',
              data: durCounts,
              backgroundColor: hexOrCssWithAlpha(pal.brand, 0.34),
              borderColor: pal.brand,
              borderWidth: 1,
              borderRadius: 6,
              yAxisID: 'y',
            },
            {
              type: 'line',
              label: 'Rata-rata Nilai',
              data: durAvgs,
              borderColor: pal.warn,
              backgroundColor: pal.warn,
              tension: 0.25,
              pointRadius: 3.5,
              spanGaps: true,
              yAxisID: 'y1',
            },
          ],
        },
        options: {
          animation: false,
          responsive: true,
          maintainAspectRatio: false,
          plugins: {
            legend: { position: 'bottom', labels: { color: pal.textSecondary, boxWidth: 10, font: { size: 11 } } },
            tooltip: { backgroundColor: pal.tooltipBg, padding: 10, cornerRadius: 8 },
          },
          scales: {
            x: { grid: { display: false }, ticks: { color: pal.textSecondary, font: { size: 11 } } },
            y: {
              beginAtZero: true,
              position: 'left',
              title: { display: true, text: 'Siswa', color: pal.textSecondary, font: { size: 10 } },
              grid: { color: pal.grid },
              ticks: { color: pal.textSecondary, precision: 0, font: { size: 10 } },
            },
            y1: {
              min: 0,
              max: maxS,
              position: 'right',
              title: { display: true, text: 'Rata-rata', color: pal.textSecondary, font: { size: 10 } },
              grid: { drawOnChartArea: false },
              ticks: { color: pal.textSecondary, font: { size: 10 } },
            },
          },
        },
      });
    }

    function renderSpotlightsAndStats() {
      const completed = state.scopedCompleted;
      const sortedDesc = [...completed].sort((a, b) => b.score - a.score || a.durationSec - b.durationSec);
      const top5 = sortedDesc.slice(0, 5);
      const low5 = [...sortedDesc].reverse().slice(0, 5);

      const renderMiniRow = (s, isTop) => {
        const passed = s.score >= state.kkm;
        return (
          '<button type="button" class="an-spot-row" data-attempt-id="' + s.attemptId + '">' +
            '<div class="an-spot-left">' +
              '<span class="an-spot-rank ' + (isTop ? (s.rank === 1 ? 'is-gold' : '') : 'is-low') + '">' + (isTop ? ('#' + s.rank) : '!') + '</span>' +
              '<div class="an-spot-info">' +
                '<div class="an-spot-name">' + escapeHtml(s.name) + '</div>' +
                '<div class="an-spot-sub">' + escapeHtml(s.groupLabel) + ' · ' + escapeHtml(s.timeDiff) + '</div>' +
              '</div>' +
            '</div>' +
            '<div class="an-spot-right">' +
              '<span class="an-spot-score ' + (passed ? 'is-pass' : 'is-fail') + '">' + s.score.toFixed(2) + '</span>' +
              '<span class="an-spot-pct">' + s.scorePct.toFixed(0) + '%</span>' +
            '</div>' +
          '</button>'
        );
      };

      const emptyMsg = '<div class="text-secondary small py-3 text-center">Belum ada peserta selesai.</div>';
      $('anTopList').innerHTML = top5.length ? top5.map((s) => renderMiniRow(s, true)).join('') : emptyMsg;
      $('anLowList').innerHTML = low5.length ? low5.map((s) => renderMiniRow(s, false)).join('') : emptyMsg;

      rootEl.querySelectorAll('.an-spot-row').forEach((btn) => {
        btn.addEventListener('click', () => {
          const st = state.scopedStudents.find((x) => x.attemptId === Number(btn.dataset.attemptId));
          if (st) openStudentModal(st);
        });
      });

      const st = state.stats;
      const statItems = [
        { label: 'Mean', val: st.count ? st.mean.toFixed(3) : '—', hint: 'Rata-rata aritmetika' },
        { label: 'Trimmed Mean (10%)', val: st.count ? st.trimmedMean.toFixed(3) : '—', hint: 'Tanpa 10% ekstrem' },
        { label: 'Median (Q2)', val: st.count ? st.median.toFixed(3) : '—', hint: 'Persentil ke-50' },
        { label: 'Modus', val: st.count ? st.mode.toFixed(1) : '—', hint: 'Nilai tersering' },
        { label: 'Kuartil 1 (Q1)', val: st.count ? st.q1.toFixed(3) : '—', hint: 'Persentil ke-25' },
        { label: 'Kuartil 3 (Q3)', val: st.count ? st.q3.toFixed(3) : '—', hint: 'Persentil ke-75' },
        { label: 'IQR (Q3 − Q1)', val: st.count ? st.iqr.toFixed(3) : '—', hint: 'Sebaran 50% tengah' },
        { label: 'Persentil 10 (P10)', val: st.count ? st.p10.toFixed(3) : '—', hint: 'Batas 10% terbawah' },
        { label: 'Persentil 90 (P90)', val: st.count ? st.p90.toFixed(3) : '—', hint: 'Batas 10% teratas' },
        { label: 'Minimum', val: st.count ? st.min.toFixed(3) : '—', hint: 'Skor terendah' },
        { label: 'Maksimum', val: st.count ? st.max.toFixed(3) : '—', hint: 'Skor tertinggi' },
        { label: 'Rentang (Range)', val: st.count ? st.range.toFixed(3) : '—', hint: 'Maks − Min' },
        { label: 'Varians (σ²)', val: st.count ? st.variance.toFixed(3) : '—', hint: 'Sebaran kuadrat skor' },
        { label: 'Std. Deviasi (σ)', val: st.count ? st.stdDev.toFixed(3) : '—', hint: 'Simpangan baku nilai' },
        { label: 'Koef. Variasi (CV)', val: st.count ? (st.cv.toFixed(2) + '%') : '—', hint: 'SD / Mean' },
        { label: 'Skewness', val: st.count ? st.skewness.toFixed(3) : '—', hint: st.skewness < 0 ? 'Condong ke skor tinggi' : 'Condong ke skor rendah' },
        { label: 'Kurtosis', val: st.count ? st.kurtosis.toFixed(3) : '—', hint: 'Keruncingan puncak' },
        { label: 'Korelasi Pearson (r)', val: st.count > 1 ? ((st.pearsonR >= 0 ? '+' : '') + st.pearsonR.toFixed(3)) : '—', hint: 'Hubungan durasi & nilai' },
      ];

      $('anStatsGrid').innerHTML = statItems.map((it) =>
        '<div class="an-stat-tile">' +
          '<span class="an-stat-tile-k">' + escapeHtml(it.label) + '</span>' +
          '<span class="an-stat-tile-v">' + escapeHtml(it.val) + '</span>' +
          '<span class="an-stat-tile-h">' + escapeHtml(it.hint) + '</span>' +
        '</div>'
      ).join('');
    }

    function getFilteredRows() {
      return filterAndSortStudents(state.scopedStudents, {
        search: state.search,
        kkm: state.kkm,
        statusFilter: state.statusFilter,
        bracketFilter: state.bracketFilter,
        sortBy: state.sortBy,
      });
    }

    function renderTable() {
      const filtered = getFilteredRows();
      const totalFiltered = filtered.length;
      const pageSize = state.pageSize === 'all' ? Math.max(totalFiltered, 1) : Number(state.pageSize);
      const totalPages = Math.max(1, Math.ceil(totalFiltered / pageSize));
      if (state.currentPage > totalPages) state.currentPage = totalPages;

      const startIdx = (state.currentPage - 1) * pageSize;
      const pageRows = filtered.slice(startIdx, startIdx + pageSize);

      const hasFilters = state.search.trim() !== '' || state.statusFilter !== 'all' || state.bracketFilter !== 'all';
      $('anBtnResetFilters').hidden = !hasFilters;

      $('anTableSummary').textContent = totalFiltered === state.scopedStudents.length
        ? ('Menampilkan ' + pageRows.length + ' dari ' + state.scopedStudents.length + ' peserta')
        : ('Ditemukan ' + totalFiltered + ' peserta dari ' + state.scopedStudents.length);

      const tbody = $('anTableBody');
      const emptyEl = $('anEmptyTable');
      const pagEl = $('anPaginationBar');

      if (!pageRows.length) {
        tbody.innerHTML = '';
        emptyEl.hidden = false;
        pagEl.hidden = true;
        return;
      }

      emptyEl.hidden = true;
      pagEl.hidden = false;

      tbody.innerHTML = pageRows.map((s) => {
        const passed = s.isCompleted && s.score >= state.kkm;
        const barCls = !s.isCompleted ? '' : (s.scorePct >= 85 ? 'is-ok' : (passed ? 'is-brand' : 'is-danger'));
        const zCls = s.zScore == null ? '' : (s.zScore >= 0.5 ? 'is-pass' : (s.zScore <= -1.5 ? 'is-fail' : ''));

        const flags = [];
        if (s.isFast) {
          flags.push('<span class="an-flag is-warn" title="Selesai sangat cepat"><i class="bi bi-lightning-charge-fill" aria-hidden="true"></i></span>');
        }
        if (s.hasCheatSignal) {
          flags.push('<span class="an-flag is-danger" title="Pelanggaran / Strikes: ' + s.cheatStrikes + '"><i class="bi bi-shield-exclamation" aria-hidden="true"></i>' + (s.cheatStrikes > 0 ? (' ' + s.cheatStrikes) : '') + '</span>');
        }
        if (s.isTimeoutOrForce) {
          flags.push('<span class="an-flag is-info" title="' + escapeHtml(completionReasonLabel(s.completionReason)) + '"><i class="bi bi-alarm" aria-hidden="true"></i></span>');
        }

        let statusBadge;
        if (!s.isCompleted) {
          statusBadge = '<span class="an-pill is-warn">' + escapeHtml(attemptStatusLabel(s.status, s.pauseReason)) + '</span>';
        } else if (passed) {
          statusBadge = '<span class="an-pill is-ok">Tuntas</span>';
        } else {
          statusBadge = '<span class="an-pill is-danger">Belum Tuntas</span>';
        }

        const scoreCell = s.isCompleted
          ? (
            '<div class="an-score-cell">' +
              '<div class="an-score-top">' +
                '<span class="an-num fw-bold">' + s.score.toFixed(2) + '</span>' +
                '<span class="an-num text-secondary">' + s.scorePct.toFixed(0) + '%</span>' +
              '</div>' +
              '<div class="an-bar-track"><div class="an-bar-fill ' + barCls + '" style="width:' + s.scorePct.toFixed(1) + '%"></div></div>' +
            '</div>'
          )
          : '<span class="an-num text-secondary">—</span>';

        return (
          '<tr class="an-student-row" data-attempt-id="' + s.attemptId + '">' +
            '<td class="an-num">' + (s.rank != null ? ('#' + s.rank) : '—') + '</td>' +
            '<td>' +
              '<div class="an-stu-name">' +
                '<span>' + escapeHtml(s.name) + '</span>' +
                flags.join('') +
              '</div>' +
              '<div class="an-stu-sub">' + escapeHtml(s.username) + ' · ' + escapeHtml(s.groupLabel) + '</div>' +
            '</td>' +
            '<td>' + scoreCell + '</td>' +
            '<td class="text-center d-none d-sm-table-cell">' +
              (s.grade ? ('<span class="an-grade-badge is-' + s.grade.toLowerCase() + '">' + s.grade + '</span>') : '<span class="text-secondary">—</span>') +
            '</td>' +
            '<td class="an-num text-end d-none d-lg-table-cell ' + zCls + '">' +
              (s.zScore != null ? ((s.zScore >= 0 ? '+' : '') + s.zScore.toFixed(2) + 'σ') : '—') +
            '</td>' +
            '<td class="an-num text-nowrap">' +
              '<div>' + escapeHtml(s.timeDiff) + '</div>' +
              (s.isCompleted ? ('<div class="an-stu-sub">' + s.ptsPerMin.toFixed(1) + ' pt/m</div>') : '') +
            '</td>' +
            '<td class="d-none d-xl-table-cell text-nowrap">' +
              '<span class="an-device-tag">' + escapeHtml(deviceClassLabel(s.deviceClass)) + '</span>' +
            '</td>' +
            '<td class="text-end text-nowrap">' + statusBadge + '</td>' +
          '</tr>'
        );
      }).join('');

      tbody.querySelectorAll('.an-student-row').forEach((tr) => {
        tr.addEventListener('click', () => {
          const st = state.scopedStudents.find((x) => x.attemptId === Number(tr.dataset.attemptId));
          if (st) openStudentModal(st);
        });
      });

      $('anPageInfo').textContent = 'Halaman ' + state.currentPage + ' dari ' + totalPages;
      $('anBtnPrevPage').disabled = state.currentPage <= 1;
      $('anBtnNextPage').disabled = state.currentPage >= totalPages;
    }

    function openStudentModal(s) {
      const modalEl = $('anStudentModal');
      if (!modalEl) return;

      const passed = s.isCompleted && s.score >= state.kkm;
      const diffMean = s.isCompleted ? (s.score - state.stats.mean) : null;
      const diffLabel = diffMean == null
        ? '—'
        : (diffMean >= 0 ? ('+' + diffMean.toFixed(2) + ' di atas rata-rata') : (diffMean.toFixed(2) + ' di bawah rata-rata'));

      $('anModalAvatar').textContent = getInitials(s.name);
      $('anModalName').textContent = s.name;
      $('anModalSub').textContent = s.username + (s.regNo ? (' · ' + s.regNo) : '') + ' · ' + s.groupLabel;

      const detailBtn = $('anModalDetailLink');
      if (detailBtn) {
        if (s.attemptId > 0 && config.detailBaseUrl) {
          detailBtn.href = config.detailBaseUrl.replace(/\/$/, '') + '/' + s.attemptId;
          detailBtn.hidden = false;
        } else {
          detailBtn.hidden = true;
        }
      }

      $('anModalBody').innerHTML =
        '<div class="an-modal-kpis">' +
          '<div class="an-modal-kpi">' +
            '<span class="an-modal-kpi-k">Nilai Akhir</span>' +
            '<span class="an-modal-kpi-v ' + (s.isCompleted ? (passed ? 'is-pass' : 'is-fail') : '') + '">' + (s.isCompleted ? s.score.toFixed(2) : '—') + '</span>' +
            '<span class="an-modal-kpi-s">' + (s.isCompleted ? (s.scorePct.toFixed(1) + '% dari ' + state.maxScore) : 'Belum selesai') + '</span>' +
          '</div>' +
          '<div class="an-modal-kpi">' +
            '<span class="an-modal-kpi-k">Peringkat</span>' +
            '<span class="an-modal-kpi-v">' + (s.rank != null ? ('#' + s.rank) : '—') + '</span>' +
            '<span class="an-modal-kpi-s">' + (s.percentile != null ? ('Persentil ' + s.percentile + '%') : '—') + '</span>' +
          '</div>' +
          '<div class="an-modal-kpi">' +
            '<span class="an-modal-kpi-k">Durasi</span>' +
            '<span class="an-modal-kpi-v is-sm">' + escapeHtml(s.timeDiff) + '</span>' +
            '<span class="an-modal-kpi-s">' + formatDurationReadable(s.durationSec) + '</span>' +
          '</div>' +
        '</div>' +
        '<dl class="an-modal-dl">' +
          '<div><dt>Kelas / Rombel</dt><dd>' + escapeHtml(s.groupLabel) + '</dd></div>' +
          '<div><dt>Status KKM Simulasi (≥ ' + state.kkm + ')</dt><dd class="' + (s.isCompleted ? (passed ? 'is-pass' : 'is-fail') : '') + '">' +
            (!s.isCompleted ? escapeHtml(attemptStatusLabel(s.status, s.pauseReason)) : (passed ? 'Tuntas' : 'Belum Tuntas')) +
          '</dd></div>' +
          '<div><dt>Predikat &amp; Z-Score</dt><dd class="an-num">' + (s.isCompleted ? ('Grade ' + s.grade + ' · ' + (s.zScore >= 0 ? '+' : '') + s.zScore.toFixed(2) + 'σ') : '—') + '</dd></div>' +
          '<div><dt>Selisih dari Rata-rata</dt><dd class="an-num">' + escapeHtml(diffLabel) + '</dd></div>' +
          '<div><dt>Efisiensi &amp; Kuota Waktu</dt><dd class="an-num">' + (s.isCompleted ? (s.ptsPerMin.toFixed(2) + ' pt/m (' + s.quotaPct.toFixed(1) + '% kuota)') : '—') + '</dd></div>' +
          '<div><dt>Waktu Mulai – Selesai</dt><dd class="an-num">' + escapeHtml(s.startedAt || '—') + ' → ' + escapeHtml(s.finishedAt || '—') + '</dd></div>' +
          '<div><dt>Alasan Selesai</dt><dd>' + escapeHtml(completionReasonLabel(s.completionReason)) + '</dd></div>' +
          '<div><dt>Pelanggaran (Cheat Strikes)</dt><dd class="an-num ' + (s.hasCheatSignal ? 'is-fail' : '') + '">' + s.cheatStrikes + (s.kioskBypass ? ' · Kiosk Bypass' : '') + '</dd></div>' +
          '<div><dt>Perangkat Terdeteksi</dt><dd>' + escapeHtml(deviceClassLabel(s.deviceClass)) + '</dd></div>' +
        '</dl>';

      if (window.bootstrap && window.bootstrap.Modal) {
        if (!state.modalInstance) {
          state.modalInstance = new window.bootstrap.Modal(modalEl);
        }
        state.modalInstance.show();
      }
    }

    function switchTab(tabName) {
      state.activeTab = tabName;
      rootEl.querySelectorAll('.an-tab-panel').forEach((p) => {
        p.hidden = p.id !== ('anPanel-' + tabName);
      });
      rootEl.querySelectorAll('.an-tab-btn').forEach((btn) => {
        const active = btn.dataset.tab === tabName;
        btn.classList.toggle('is-active', active);
        btn.setAttribute('aria-selected', active ? 'true' : 'false');
      });
    }

    function onKkmChange() {
      state.groupBreakdown = computeGroupBreakdown(state.allStudents, state.groups, state.kkm);
      renderMetaAndControls();
      renderKpisAndBoxplot();
      renderGroupComparison();
      renderCharts();
      renderSpotlightsAndStats();
      renderTable();
    }

    function renderAll() {
      renderMetaAndControls();
      renderKpisAndBoxplot();
      renderSignalsAndGrades();
      renderGroupComparison();
      renderCharts();
      renderSpotlightsAndStats();
      renderTable();
    }

    function exportCsv() {
      const rows = getFilteredRows();
      if (!rows.length) {
        showToast('Tidak ada baris peserta yang cocok untuk diekspor.');
        return;
      }
      const csv = buildCsv(rows, state.meta, state.kkm);
      const blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
      const url = URL.createObjectURL(blob);
      const a = document.createElement('a');
      const slug = (state.meta.name || 'ujian').toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '') || 'ujian';
      a.href = url;
      a.download = 'analitik-' + slug + '-test-' + state.meta.id + '.csv';
      document.body.appendChild(a);
      a.click();
      document.body.removeChild(a);
      URL.revokeObjectURL(url);
      showToast('Berhasil mengunduh ' + rows.length + ' baris peserta ke CSV.');
    }

    function bindEvents() {
      rootEl.querySelectorAll('.an-tab-btn').forEach((btn) => {
        btn.addEventListener('click', () => switchTab(btn.dataset.tab));
      });

      const kkmInput = $('anKkmInput');
      if (kkmInput) {
        kkmInput.addEventListener('input', (e) => {
          state.kkm = Number(e.target.value) || 0;
          onKkmChange();
        });
      }

      const grpSel = $('anGroupFilter');
      if (grpSel) {
        grpSel.addEventListener('change', (e) => {
          state.selectedGroupId = e.target.value;
          state.currentPage = 1;
          recomputeScope();
          renderAll();
        });
      }

      $('anSearchInput').addEventListener('input', (e) => {
        state.search = e.target.value;
        state.currentPage = 1;
        renderTable();
      });

      $('anStatusFilter').addEventListener('change', (e) => {
        state.statusFilter = e.target.value;
        state.currentPage = 1;
        renderTable();
      });

      $('anBracketFilter').addEventListener('change', (e) => {
        state.bracketFilter = e.target.value;
        state.currentPage = 1;
        renderTable();
      });

      $('anSortSelect').addEventListener('change', (e) => {
        state.sortBy = e.target.value;
        state.currentPage = 1;
        renderTable();
      });

      $('anPageSizeSelect').addEventListener('change', (e) => {
        state.pageSize = e.target.value;
        state.currentPage = 1;
        renderTable();
      });

      $('anBtnResetFilters').addEventListener('click', () => {
        state.search = '';
        state.statusFilter = 'all';
        state.bracketFilter = 'all';
        state.currentPage = 1;
        $('anSearchInput').value = '';
        $('anStatusFilter').value = 'all';
        $('anBracketFilter').value = 'all';
        renderTable();
      });

      $('anBtnPrevPage').addEventListener('click', () => {
        if (state.currentPage > 1) {
          state.currentPage -= 1;
          renderTable();
        }
      });

      $('anBtnNextPage').addEventListener('click', () => {
        state.currentPage += 1;
        renderTable();
      });

      $('anBtnViewTop').addEventListener('click', () => {
        state.sortBy = 'score_desc';
        $('anSortSelect').value = 'score_desc';
        switchTab('students');
        renderTable();
      });

      $('anBtnViewLow').addEventListener('click', () => {
        state.sortBy = 'score_asc';
        $('anSortSelect').value = 'score_asc';
        switchTab('students');
        renderTable();
      });

      const btnCsv = $('anBtnExportCsv');
      if (btnCsv) btnCsv.addEventListener('click', exportCsv);

      const btnPrint = $('anBtnPrint');
      if (btnPrint) btnPrint.addEventListener('click', () => window.print());

      // Sinkronkan warna Chart.js saat toggle Light/Dark mode di topbar admin
      if (typeof MutationObserver !== 'undefined') {
        const obs = new MutationObserver(() => {
          if (state.payload) {
            renderGroupComparison();
            renderCharts();
          }
        });
        obs.observe(document.documentElement, { attributes: true, attributeFilter: ['data-theme'] });
      }
    }

    async function load() {
      const skel = $('anSkeleton');
      const errBox = $('anErrorBox');
      const emptyBox = $('anEmptyData');
      const stage = $('anStage');
      try {
        const resp = await fetch(config.dataUrl, {
          headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
          credentials: 'same-origin',
        });
        const body = await resp.json();
        if (!resp.ok || !body || body.status !== 'success') {
          throw new Error((body && body.message) || 'Gagal memuat data analitik hasil ujian.');
        }

        state.payload = body.data;
        state.meta = body.data.meta || {};
        state.groups = body.data.groups || [];
        state.maxScore = Number(state.meta.max_score) > 0 ? Number(state.meta.max_score) : 100;
        const sysPass = Number(state.meta.passing_score) || 0;
        state.systemKkm = Math.round(sysPass * 10) / 10;
        state.kkm = sysPass > 0 ? state.systemKkm : Math.round(state.maxScore * 0.75);
        state.scatterThreshold = Number(body.data.server_summary && body.data.server_summary.scatter_decimation_threshold) || 1500;
        state.allStudents = expandRows(body.data);

        if (skel) skel.hidden = true;

        if (!state.allStudents.length) {
          if (emptyBox) emptyBox.hidden = false;
          return;
        }

        recomputeScope();
        if (stage) stage.hidden = false;
        if ($('anBtnExportCsv')) $('anBtnExportCsv').hidden = false;
        if ($('anBtnPrint')) $('anBtnPrint').hidden = false;
        renderAll();
      } catch (err) {
        if (skel) skel.hidden = true;
        if (errBox) {
          errBox.textContent = err && err.message ? err.message : 'Terjadi kesalahan memuat data.';
          errBox.hidden = false;
        }
      }
    }

    bindEvents();
    load();
    return { state, reload: load };
  }

  return { Core, mount };
});
