'use strict';

const assert = require('node:assert/strict');
const { Core } = require('../../public/assets/result-analytics.js');

let passed = 0;
function test(name, fn) {
  try {
    fn();
    passed++;
    console.log(`  PASS  ${name}`);
  } catch (err) {
    console.error(`  FAIL  ${name}`);
    console.error(err);
    process.exitCode = 1;
  }
}

console.log('Running Result Analytics JS engine tests...');

test('expandRows + computeStats + annotateStudents compute accurate descriptive statistics', () => {
  const payload = {
    meta: { id: 7, name: 'SAS Bahasa', max_score: 100, passing_score: 75, duration_minutes: 90 },
    groups: [
      { id: 1, name: 'XII-A' },
      { id: 2, name: 'XII-B' },
    ],
    rows: [
      // [attemptId, userId, name, username, regNo, groupIds, score, durSec, start, end, status, compReason, pauseReason, strikes, device, bypass]
      [1, 10, 'Andi', 'u1', '001', [1], 95, 2400, '2026-12-05 08:00:00', '2026-12-05 08:40:00', 3, 'manual_submit', 'none', 0, 'kiosk', 0],
      [2, 11, 'Budi', 'u2', '002', [1], 85, 2100, '2026-12-05 08:02:00', '2026-12-05 08:37:00', 3, 'manual_submit', 'none', 0, 'kiosk', 0],
      [3, 12, 'Cici', 'u3', '003', [2], 75, 1800, '2026-12-05 08:05:00', '2026-12-05 08:35:00', 3, 'expiry_cron', 'none', 0, 'desktop', 0],
      [4, 13, 'Dedi', 'u4', '004', [2], 65, 1200, '2026-12-05 08:10:00', '2026-12-05 08:30:00', 3, 'force_finish', 'none', 1, 'mobile', 0],
      [5, 14, 'Eka', 'u5', '005', [2], 30, 300, '2026-12-05 08:12:00', '2026-12-05 08:17:00', 3, 'auto_submit_cheat', 'none', 3, 'desktop', 1],
      // Active attempt (unfinished) must NOT distort score statistics
      [6, 15, 'Fani', 'u6', '006', [1], null, 900, '2026-12-05 08:15:00', '', 1, 'none', 'none', 0, 'kiosk', 0],
    ],
  };

  const expanded = Core.expandRows(payload);
  assert.equal(expanded.length, 6);

  const completed = expanded.filter((s) => s.isCompleted);
  assert.equal(completed.length, 5);

  const stats = Core.computeStats(completed, payload.meta);
  assert.equal(stats.count, 5);
  assert.equal(stats.mean, 70); // (95+85+75+65+30)/5 = 350/5
  assert.equal(stats.median, 75);
  assert.equal(stats.min, 30);
  assert.equal(stats.max, 95);
  assert.equal(stats.range, 65);
  assert.equal(stats.q1, 65);
  assert.equal(stats.q3, 85);
  assert.equal(stats.iqr, 20);
  assert.ok(stats.pearsonR > 0.9, `Expected strong positive correlation, got ${stats.pearsonR}`);

  Core.annotateStudents(expanded, stats, payload.meta);
  const byId = new Map(expanded.map((s) => [s.attemptId, s]));

  assert.equal(byId.get(1).rank, 1);
  assert.equal(byId.get(1).grade, 'A');
  assert.equal(byId.get(1).percentile, 100);
  assert.equal(byId.get(5).rank, 5);
  assert.equal(byId.get(5).grade, 'E');
  assert.equal(byId.get(5).isFast, true); // 300s < 600s
  assert.equal(byId.get(5).hasCheatSignal, true);
  assert.equal(byId.get(3).isTimeoutOrForce, true);
  assert.equal(byId.get(4).isTimeoutOrForce, true);
  assert.equal(byId.get(4).hasCheatSignal, true);
  assert.equal(byId.get(6).rank, null);
  assert.equal(byId.get(6).zScore, null);
  assert.equal(byId.get(6).grade, null);
});

test('non-100 max_score scales grade, scorePct, and histogram bins properly', () => {
  const payload = {
    meta: { id: 8, name: 'Kuis 40', max_score: 40, passing_score: 30, duration_minutes: 20 },
    groups: [{ id: 1, name: 'X-1' }],
    rows: [
      [1, 1, 'A', 'a', '', [1], 36, 900, '2026-12-05 08:00:00', '2026-12-05 08:15:00', 3, 'manual_submit', 'none', 0, '', 0],
      [2, 2, 'B', 'b', '', [1], 20, 120, '2026-12-05 08:00:00', '2026-12-05 08:02:00', 3, 'manual_submit', 'none', 0, '', 0],
    ],
  };

  const expanded = Core.expandRows(payload);
  assert.equal(expanded[0].scorePct, 90);
  assert.equal(expanded[0].grade, 'A');
  assert.equal(expanded[1].scorePct, 50);
  assert.equal(expanded[1].grade, 'E');

  const stats = Core.computeStats(expanded, payload.meta);
  // Duration 20m (<30m): fastThreshold = 15% of 1200s = 180s
  assert.equal(stats.fastThresholdSec, 180);
  Core.annotateStudents(expanded, stats, payload.meta);
  assert.equal(expanded[1].isFast, true); // 120s < 180s
  assert.equal(expanded[0].isFast, false);

  const bins = Core.buildHistogramBins(40);
  assert.equal(bins.length, 8);
  assert.equal(bins[0].min, 0);
  assert.equal(bins[0].max, 20);
  assert.ok(bins[bins.length - 1].max >= 40);
});

test('interactive KKM & group breakdown recalculate cleanly without mutating scores', () => {
  const payload = {
    meta: { id: 9, name: 'PTS', max_score: 100, passing_score: 75, duration_minutes: 60 },
    groups: [
      { id: 1, name: 'XI-A' },
      { id: 2, name: 'XI-B' },
    ],
    rows: [
      [1, 1, 'S1', 's1', '', [1], 80, 1800, '', '', 3, 'manual_submit', 'none', 0, '', 0],
      [2, 2, 'S2', 's2', '', [1], 72, 1800, '', '', 3, 'manual_submit', 'none', 0, '', 0],
      [3, 3, 'S3', 's3', '', [2], 90, 1500, '', '', 3, 'manual_submit', 'none', 2, '', 0],
      [4, 4, 'S4', 's4', '', [2], null, 400, '', '', 2, 'none', 'proctor_eject', 0, '', 0],
    ],
  };

  const expanded = Core.expandRows(payload);
  const gb75 = Core.computeGroupBreakdown(expanded, payload.groups, 75);
  const xiA75 = gb75.find((g) => g.id === 1);
  const xiB75 = gb75.find((g) => g.id === 2);
  assert.equal(xiA75.mean, 76);
  assert.equal(xiA75.passRate, 50); // only 80 >= 75
  assert.equal(xiB75.mean, 90); // unfinished S4 excluded from mean
  assert.equal(xiB75.unfinished, 1);
  assert.equal(xiB75.cheatCount, 1);

  // Lower KKM to 70 -> XI-A becomes 100% pass
  const gb70 = Core.computeGroupBreakdown(expanded, payload.groups, 70);
  assert.equal(gb70.find((g) => g.id === 1).passRate, 100);

  // Filter checks
  const unfinished = Core.filterAndSortStudents(expanded, { statusFilter: 'unfinished', kkm: 75 });
  assert.equal(unfinished.length, 1);
  assert.equal(unfinished[0].attemptId, 4);

  const failed75 = Core.filterAndSortStudents(expanded, { statusFilter: 'fail', kkm: 75 });
  assert.equal(failed75.length, 1);
  assert.equal(failed75[0].attemptId, 2);
});

test('decimateScatterPoints preserves extremes, outliers, and cheat signals above 1500 threshold', () => {
  const rows = [];
  for (let i = 1; i <= 2400; i++) {
    const score = i === 1 ? 5 : (i === 2400 ? 100 : 50 + ((i * 37) % 45));
    const dur = i === 2 ? 45 : (i === 3 ? 5400 : 600 + ((i * 53) % 3000));
    rows.push({
      attemptId: i,
      score,
      durationSec: dur,
      isCompleted: true,
      isOutlier: i === 1 || i === 50,
      hasCheatSignal: i === 77,
    });
  }

  const small = Core.decimateScatterPoints(rows.slice(0, 500), 1500);
  assert.equal(small.isDecimated, false);
  assert.equal(small.sampledCount, 500);

  const big = Core.decimateScatterPoints(rows, 1500);
  assert.equal(big.isDecimated, true);
  assert.equal(big.totalCount, 2400);
  assert.equal(big.sampledCount, 1500);

  const ids = new Set(big.items.map((x) => x.attemptId));
  assert.ok(ids.has(1), 'min score / outlier preserved');
  assert.ok(ids.has(2400), 'max score preserved');
  assert.ok(ids.has(2), 'min duration preserved');
  assert.ok(ids.has(3), 'max duration preserved');
  assert.ok(ids.has(50), 'outlier preserved');
  assert.ok(ids.has(77), 'cheat signal preserved');
});

test('buildCsv outputs UTF-8 BOM and neutralizes Excel formula injection', () => {
  const payload = {
    meta: { id: 1, name: 'Ujian', max_score: 100, passing_score: 75, duration_minutes: 60 },
    groups: [{ id: 1, name: '=HYPERLINK("http://evil")' }],
    rows: [
      [1, 1, '=SUM(A1:A2)', '+admin', '@reg', [1], 82.5, 1200, '2026-12-05 08:00:00', '2026-12-05 08:20:00', 3, 'manual_submit', 'none', 0, 'kiosk', 0],
    ],
  };

  const expanded = Core.expandRows(payload);
  const stats = Core.computeStats(expanded, payload.meta);
  Core.annotateStudents(expanded, stats, payload.meta);
  const csv = Core.buildCsv(expanded, payload.meta, 75);

  assert.ok(csv.startsWith('\uFEFF'), 'CSV starts with UTF-8 BOM');
  assert.ok(csv.includes('Status KKM (>=75)'));
  assert.ok(csv.includes('"\'=SUM(A1:A2)"'), 'leading = neutralized');
  assert.ok(csv.includes('"\'+admin"'), 'leading + neutralized');
  assert.ok(csv.includes('"\'@reg"'), 'leading @ neutralized');
  assert.ok(csv.includes('"\'=HYPERLINK(""http://evil"")"'), 'quoted formula neutralized');
});

if (!process.exitCode) {
  console.log(`All ${passed} result analytics JS tests passed.`);
}
