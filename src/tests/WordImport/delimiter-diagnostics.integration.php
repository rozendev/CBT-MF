<?php

// Jalankan dari root src:
//   php tests/WordImport/delimiter-diagnostics.integration.php [--database]
// --database memakai koneksi MariaDB aplikasi; seluruh fixture DB di-rollback dan file uji dihapus.

require __DIR__ . '/../../vendor/autoload.php';

use App\Libraries\Import\WordImporter;
use App\Libraries\WordImport\WordImportDiagnostics;
use App\Libraries\WordImport\WordQuestionParser;

$failures = 0;
$checks = 0;

function check(bool $condition, string $label): void
{
    global $failures, $checks;
    $checks++;
    echo ($condition ? 'PASS ' : 'FAIL ') . $label . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
}

function line(string $text, bool $isListItem = false, int $depth = 0, ?string $format = null): array
{
    return [
        'kind'         => 'line',
        'text'         => $text,
        'is_list_item' => $isListItem,
        'list_depth'   => $depth,
        'list_format'  => $format,
    ];
}

function tableBlock(array $rows, string $html = '<table><tr><td>A</td><td>B</td></tr></table>'): array
{
    return ['kind' => 'table', 'html' => $html, 'rows' => $rows];
}

function buildDocxFromParagraphs(array $paragraphs): string
{
    $path = sys_get_temp_dir() . '/cbt_delim_' . bin2hex(random_bytes(6)) . '.docx';
    $zip = new \ZipArchive();
    if ($zip->open($path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
        throw new \RuntimeException('Gagal membuat arsip uji .docx');
    }
    $rels = '<?xml version="1.0" encoding="UTF-8"?>'
        . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
        . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/>'
        . '</Relationships>';

    $body = '';
    foreach ($paragraphs as $p) {
        $escaped = htmlspecialchars($p, ENT_XML1 | ENT_QUOTES, 'UTF-8');
        $body .= '<w:p><w:r><w:t xml:space="preserve">' . $escaped . '</w:t></w:r></w:p>';
    }
    $docXml = '<?xml version="1.0" encoding="UTF-8"?>'
        . '<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body>'
        . $body
        . '</w:body></w:document>';

    $zip->addFromString('_rels/.rels', $rels);
    $zip->addFromString('word/document.xml', $docXml);
    $zip->close();
    return $path;
}

$tmpFiles = [];

try {
    // -------------------------------------------------------------------------
    // 1. Delimiter `/ ... \` menjaga soal paragraf panjang/berantakan tetap utuh
    // -------------------------------------------------------------------------
    $parser = new WordQuestionParser();
    $blocks = [
        line('1. /'),
        line('Bacalah wacana berikut dengan saksama!'),
        line('1) Suhu air naik 2 derajat per menit.'),
        line('2) Volume air tetap 500 ml.'),
        line('A. Yani adalah salah satu tokoh pahlawan revolusi.'),
        line('Catatan bullet', true, 1, 'bullet'),
        tableBlock([['Menit', 'Suhu'], ['1', '30']], '<table><tr><td>Menit</td><td>Suhu</td></tr></table>'),
        line('Berdasarkan data di atas, kesimpulan yang benar adalah...'),
        line('\\'),
        line('A. Air membeku'),
        line('*B. Air memanas stabil'),
        line('C. Volume bertambah'),
    ];
    $qs = $parser->parse($blocks);
    check(count($qs) === 1, 'Soal panjang ber-delimiter / ... \\ tetap terbaca 1 soal utuh');
    check($parser->getDiagnostics() === [], 'Soal ber-delimiter valid menghasilkan 0 error diagnostik');
    check($qs[0]['is_delimited'] === true, 'Metadata is_delimited tercatat true');
    check(
        str_contains($qs[0]['question'], '1) Suhu air naik')
        && str_contains($qs[0]['question'], 'A. Yani adalah')
        && str_contains($qs[0]['question'], '<table><tr><td>Menit</td><td>Suhu</td></tr></table>')
        && str_contains($qs[0]['question'], 'Berdasarkan data di atas'),
        'Sub-poin 1) 2), huruf A. Yani, tabel, dan paragraf lanjutan semua menyatu ke question'
    );
    check(array_keys($qs[0]['options']) === ['A', 'B', 'C'] && $qs[0]['correct'] === ['B'], 'Opsi A/B/C di luar \\ terbaca normal dengan kunci B');

    // Bentuk menempel (forgiving): `1. /Teks awal` ... `akhir\` dan satu baris `2. /Singkat\`
    $parser2 = new WordQuestionParser();
    $qs2 = $parser2->parse([
        line('1. /Paragraf pertama soal panjang'),
        line('2) Sub-poin di dalam soal'),
        line('Pertanyaan penutup?\\'),
        line('*A. Ya'),
        line('B. Tidak'),
        line('2. /Soal satu baris dengan delimiter\\'),
        line('Jawaban: Ringkas'),
    ]);
    check(count($qs2) === 2 && $parser2->getDiagnostics() === [], 'Bentuk delimiter menempel (awal/akhir & satu baris) valid tanpa error');
    check(str_contains($qs2[0]['question'], '2) Sub-poin di dalam soal') && str_ends_with($qs2[0]['question'], 'Pertanyaan penutup?'), 'Delimiter menempel menghapus / dan \\ dengan bersih');
    check($qs2[1]['question'] === 'Soal satu baris dengan delimiter' && $qs2[1]['answer_key'] === 'Ringkas', 'Delimiter satu baris terbaca bersih');

    // -------------------------------------------------------------------------
    // 2. Eliminasi & Defense-in-Depth: pecahan, satuan, fonetik, path Windows
    // -------------------------------------------------------------------------
    $parser3 = new WordQuestionParser();
    $qs3 = $parser3->parse([
        line('1. Kecepatan mobil 60 km/jam pada tanggal 17/08/1945 dan/atau 1/2 jam kemudian.'),
        line('Buka folder C:\\Users\\Admin\\ pada Windows.'),
        line('/a/ adalah bunyi vokal terbuka.'),
        line('*A. Benar'),
        line('B. Salah'),
    ]);
    check(count($qs3) === 1 && $parser3->getDiagnostics() === [], 'Slash inline (km/jam, 17/08/1945, 1/2, /a/) & path Windows C:\\Users\\Admin\\ tidak memicu delimiter atau E002');
    check(str_contains($qs3[0]['question'], 'C:\\Users\\Admin\\') && str_contains($qs3[0]['question'], '/a/ adalah bunyi'), 'Teks path Windows dan fonetik tetap utuh di badan soal');

    // -------------------------------------------------------------------------
    // 3. Perbaikan bug tabel referensi di luar delimiter
    // -------------------------------------------------------------------------
    $parser4 = new WordQuestionParser();
    $qs4 = $parser4->parse([
        line('1. Perhatikan tabel berikut:'),
        tableBlock([['Nama', 'Usia'], ['Andi', '15']], '<table><tr><td>Andi</td><td>15</td></tr></table>'),
        line('Berdasarkan tabel di atas, berapakah usia Andi?'),
        line('A. 10 Tahun'),
        line('*B. 15 Tahun'),
    ]);
    check(str_contains($qs4[0]['question'], 'Berdasarkan tabel di atas, berapakah usia Andi?'), 'Paragraf pertanyaan sesudah tabel referensi (tanpa delimiter) tidak lagi terbuang');

    // -------------------------------------------------------------------------
    // 4. Hard Diagnostics gaya rustc (E001, E002, E004..E010)
    // -------------------------------------------------------------------------
    $pE1 = new WordQuestionParser();
    $qE1 = $pE1->parse([
        line('1. /'),
        line('Paragraf soal yang lupa ditutup'),
        line('*A. Opsi'),
        line('B. Opsi 2'),
    ]);
    $diagE1 = (new WordImportDiagnostics())->analyze($qE1, $pE1->getDiagnostics(), $pE1->getOrphanLines());
    $codesE1 = array_column($diagE1['errors'], 'code');
    check(in_array('E001', $codesE1, true), 'Delimiter / tanpa \\ sampai EOF menghasilkan error E001');

    $pE1Nested = new WordQuestionParser();
    $qE1Nested = $pE1Nested->parse([
        line('1. /Soal pertama lupa tutup'),
        line('2. /Soal kedua\\'),
        line('*A. Ya'),
        line('B. Tidak'),
    ]);
    $diagNested = (new WordImportDiagnostics())->analyze($qE1Nested, $pE1Nested->getDiagnostics());
    check(in_array('E001', array_column($diagNested['errors'], 'code'), true), 'Delimiter / baru sebelum \\ penutup menghasilkan error E001');

    $pE2 = new WordQuestionParser();
    $qE2 = $pE2->parse([
        line('1. Soal normal tanpa pembuka'),
        line('\\'),
        line('*A. Ya'),
        line('B. Tidak'),
    ]);
    $diagE2 = (new WordImportDiagnostics())->analyze($qE2, $pE2->getDiagnostics());
    check(in_array('E002', array_column($diagE2['errors'], 'code'), true), 'Penutup \\ yatim tanpa pembuka / menghasilkan error E002');

    $pE10 = new WordQuestionParser();
    $qE10 = $pE10->parse([
        line('1. /'),
        line('\\'),
        line('*A. Ya'),
        line('B. Tidak'),
    ]);
    $diagE10 = (new WordImportDiagnostics())->analyze($qE10, $pE10->getDiagnostics());
    check(in_array('E010', array_column($diagE10['errors'], 'code'), true), 'Blok / ... \\ kosong menghasilkan error E010');

    // Type error: PG tanpa * (E005)
    $pE5 = new WordQuestionParser();
    $qE5 = $pE5->parse([
        line('1. Soal tanpa kunci'),
        line('A. Satu'),
        line('B. Dua'),
    ]);
    $diagE5 = (new WordImportDiagnostics())->analyze($qE5, $pE5->getDiagnostics());
    check(in_array('E005', array_column($diagE5['errors'], 'code'), true), 'PG tanpa tanda * menghasilkan error E005 dengan help');

    // -------------------------------------------------------------------------
    // 5. High-Threshold Anomaly Detection (W001..W005)
    // -------------------------------------------------------------------------
    // W001: Opsi ikut terbungkus di dalam / ... \
    $pW1 = new WordQuestionParser();
    $qW1 = $pW1->parse([
        line('1. /'),
        line('Apa ibukota Indonesia?'),
        line('A. Bandung'),
        line('*B. Jakarta'),
        line('C. Surabaya'),
        line('\\'),
    ]);
    $diagW1 = (new WordImportDiagnostics())->analyze($qW1, $pW1->getDiagnostics());
    check(in_array('W001', array_column($diagW1['anomalies'], 'code'), true), 'W001 mendeteksi opsi A/B yang tidak sengaja terbungkus di dalam / ... \\');

    // W002: Opsi terakhir menelan soal berikutnya
    $pW2 = new WordQuestionParser();
    $qW2 = $pW2->parse([
        line('1. Hewan berkaki empat adalah?'),
        line('*A. Kucing'),
        line('B. Ayam'),
        line('C. Ikan'),
        line('D. Burung. ' . str_repeat('Kalimat soal berikutnya yang tidak sengaja menempel di opsi terakhir karena lupa menaruh nomor soal baru di dokumen Word. ', 2) . 'Siapakah nama presiden pertama?'),
    ]);
    $diagW2 = (new WordImportDiagnostics())->analyze($qW2, $pW2->getDiagnostics());
    check(in_array('W002', array_column($diagW2['anomalies'], 'code'), true), 'W002 mendeteksi opsi terakhir yang menelan soal berikutnya');

    // W003: Dua baris Jawaban: dalam 1 soal
    $pW3 = new WordQuestionParser();
    $qW3 = $pW3->parse([
        line('1. Soal esai pertama'),
        line('Jawaban: Satu'),
        line('Jawaban: Dua'),
    ]);
    $diagW3 = (new WordImportDiagnostics())->analyze($qW3, $pW3->getDiagnostics());
    check(in_array('W003', array_column($diagW3['anomalies'], 'code'), true), 'W003 mendeteksi 2 baris Jawaban: dalam 1 soal');

    // W004: Outlier jumlah opsi (4 soal punya 4 opsi, 1 soal punya 2 opsi)
    $blocksW4 = [];
    for ($i = 1; $i <= 4; $i++) {
        $blocksW4[] = line("{$i}. Soal normal {$i}?");
        $blocksW4[] = line('*A. Satu');
        $blocksW4[] = line('B. Dua');
        $blocksW4[] = line('C. Tiga');
        $blocksW4[] = line('D. Empat');
    }
    $blocksW4[] = line('5. Soal outlier hanya 2 opsi?');
    $blocksW4[] = line('*A. Ya');
    $blocksW4[] = line('B. Tidak');
    $pW4 = new WordQuestionParser();
    $qW4 = $pW4->parse($blocksW4);
    $diagW4 = (new WordImportDiagnostics())->analyze($qW4, $pW4->getDiagnostics());
    check(in_array('W004', array_column($diagW4['anomalies'], 'code'), true), 'W004 mendeteksi outlier jumlah opsi PG dalam dokumen');

    // W005: Teks panjang sebelum soal pertama vs judul pendek (tidak boleh false positive)
    $pW5Short = new WordQuestionParser();
    $qW5Short = $pW5Short->parse([
        line('UJIAN TENGAH SEMESTER'),
        line('1. Soal pertama?'),
        line('*A. Ya'),
        line('B. Tidak'),
    ]);
    $diagW5Short = (new WordImportDiagnostics())->analyze($qW5Short, $pW5Short->getDiagnostics(), $pW5Short->getOrphanLines());
    check(!in_array('W005', array_column($diagW5Short['anomalies'], 'code'), true), 'Judul singkat sebelum soal #1 TIDAK memicu false positive W005');

    $pW5Long = new WordQuestionParser();
    $qW5Long = $pW5Long->parse([
        line(str_repeat('Wacana soal pertama yang sangat panjang tapi guru lupa memberi nomor atau pembuka delimiter di depannya. ', 2)),
        line('2. Soal kedua?'),
        line('*A. Ya'),
        line('B. Tidak'),
    ]);
    $diagW5Long = (new WordImportDiagnostics())->analyze($qW5Long, $pW5Long->getDiagnostics(), $pW5Long->getOrphanLines());
    check(in_array('W005', array_column($diagW5Long['anomalies'], 'code'), true), 'W005 mendeteksi teks substansial yatim sebelum soal pertama');

    // -------------------------------------------------------------------------
    // 6. Integrasi Database MariaDB: Dry-Run Preview, Fail-Closed, & Commit
    // -------------------------------------------------------------------------
    if (in_array('--database', $argv, true)) {
        define('FCPATH', dirname(__DIR__, 2) . '/public/');
        define('ENVIRONMENT', getenv('CI_ENVIRONMENT') ?: 'production');
        require FCPATH . '../app/Config/Paths.php';
        $paths = new \Config\Paths();
        require $paths->systemDirectory . '/Boot.php';
        \CodeIgniter\Boot::bootConsole($paths);

        $db = \Config\Database::connect();
        $db->transException(true);
        $db->transBegin();
        $prefix = 'delim_diag_' . bin2hex(random_bytes(6));

        try {
            $db->table('users')->insert([
                'username'  => $prefix,
                'password'  => password_hash('fixture-only', PASSWORD_BCRYPT, ['cost' => 4]),
                'firstname' => 'Fixture',
                'role'      => 'admin',
                'is_active' => 1,
            ]);
            $owner = (int) $db->insertID();

            $validDocx = buildDocxFromParagraphs([
                '1. /',
                'Bacalah pernyataan berikut:',
                '1) Pernyataan satu.',
                '2) Pernyataan dua.',
                'Manakah yang benar?',
                '\\',
                'A. Hanya 1',
                '*B. Keduanya',
                '2. Jelaskan singkat apa itu fotosintesis.',
                'Jawaban: Proses tumbuhan membuat makanan',
            ]);
            $tmpFiles[] = $validDocx;

            $brokenDocx = buildDocxFromParagraphs([
                '1. Soal sehat?',
                '*A. Ya',
                'B. Tidak',
                '2. /',
                'Soal panjang yang lupa ditutup dengan backslash',
                '*A. Opsi 1',
                'B. Opsi 2',
            ]);
            $tmpFiles[] = $brokenDocx;

            $importer = new WordImporter();
            $baseJob = [
                'owner'    => $owner,
                'progress' => [],
                'options'  => [
                    'module_id'       => 'new',
                    'new_module_name' => $prefix,
                    'subject_name'    => $prefix,
                    'font_size'       => '',
                ],
            ];

            // 6a. Fail-closed: dokumen kurang delimiter DITOLAK (0 baris masuk DB)
            $jobBroken = $baseJob;
            $jobBroken['source'] = $brokenDocx;
            $jobBroken['options']['dry_run'] = false;
            $resBroken = $importer->process($jobBroken, static function (): void {});
            check(($resBroken['status'] ?? null) === 'validation_error', 'Fail-closed: dokumen kurang delimiter mengembalikan validation_error');
            check(in_array('E001', array_column($resBroken['diagnostics'] ?? [], 'code'), true), 'Fail-closed menyertakan diagnostik terstruktur E001');
            check($db->table('modules')->where('name', $prefix)->countAllResults() === 0, 'Fail-closed tidak menulis modul/soal apa pun ke DB');

            // 6b. Dry-Run Preview: mengembalikan preview (2 soal: 1 PG + 1 Esai), 0 baris ditulis ke DB
            $jobPreview = $baseJob;
            $jobPreview['source'] = $validDocx;
            $jobPreview['options']['dry_run'] = true;
            $resPreview = $importer->process($jobPreview, static function (): void {});
            check(($resPreview['status'] ?? null) === 'preview', 'Dry-run mengembalikan status preview');
            check(
                ($resPreview['summary']['siap_masuk'] ?? null) === 2
                && ($resPreview['summary']['by_type']['pg'] ?? null) === 1
                && ($resPreview['summary']['by_type']['esai'] ?? null) === 1,
                'Dry-run melaporkan 2 soal siap masuk (1 PG, 1 Esai)'
            );
            check($db->table('modules')->where('name', $prefix)->countAllResults() === 0, 'Dry-run tidak menulis apa pun ke DB');

            // 6c. Commit setelah konfirmasi (dry_run = false)
            $jobCommit = $baseJob;
            $jobCommit['source'] = $validDocx;
            $jobCommit['options']['dry_run'] = false;
            $resCommit = $importer->process($jobCommit, static function (): void {});
            check(($resCommit['status'] ?? null) === 'success' && ($resCommit['summary']['masuk'] ?? null) === 2, 'Commit menyimpan tepat 2 soal ke DB');

            $subject = $db->table('subjects')->where('name', $prefix)->get()->getRow();
            $storedQ = $db->table('questions')->where('subject_id', $subject->id)->orderBy('id', 'ASC')->get()->getResult();
            check(
                count($storedQ) === 2
                && str_contains((string) $storedQ[0]->description, '1) Pernyataan satu.')
                && str_contains((string) $storedQ[0]->description, 'Manakah yang benar?'),
                'Soal panjang ber-delimiter tersimpan utuh di tabel questions'
            );
        } finally {
            $db->transRollback();
        }
    }
} finally {
    foreach ($tmpFiles as $f) {
        if (is_file($f)) {
            @unlink($f);
        }
    }
}

echo PHP_EOL . "Total checks: {$checks}, Failures: {$failures}" . PHP_EOL;
exit($failures === 0 ? 0 : 1);
