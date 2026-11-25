<?php

declare(strict_types=1);

// Jalankan dari root src:
//   php tests/WordImport/rich-content.integration.php [--database]
//
// Mode default menjalankan verifikasi mandiri OOXML (.docx) -> MathML Core,
// colspan/rowspan tabel referensi, E011/E008 fail-closed, circuit breaker,
// kill-switch env, resolusi slot kontekstual, triage x^2 vs x_2, dan StateRegistry
// tanpa membutuhkan instalasi vendor/bin/phpunit.
//
// Flag `--database` menambahkan pengujian end-to-end terhadap MariaDB aktif
// melalui `WordImporter::process()` (dry_run=1, dry_run=0, fail-closed, dedup)
// serta pencocokan kunci jawaban di `ScoringEngine::calculateAndSaveScore()`.
// Seluruh data uji DB dibungkus transaksi dan di-rollback bersih pada blok finally.

require __DIR__ . '/../../vendor/autoload.php';

use App\Libraries\Import\WordImporter;
use App\Libraries\ScoringEngine;
use App\Libraries\StateRegistry;
use App\Libraries\WordImport\RichContent\MathTokenVault;
use App\Libraries\WordImport\RichContent\OmmlMathConverter;
use App\Libraries\WordImport\RichContent\RichContentState;
use App\Libraries\WordImport\WordBlockExtractor;
use App\Libraries\WordImport\WordImportDiagnostics;
use App\Libraries\WordImport\WordImportTriage;
use App\Libraries\WordImport\WordQuestionParser;

$failures = 0;
$checks   = 0;

function check(bool $condition, string $label): void
{
    global $failures, $checks;
    $checks++;
    echo ($condition ? 'PASS ' : 'FAIL ') . $label . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
}

function buildOoxmlDocx(string $bodyInnerXml): string
{
    $path = sys_get_temp_dir() . '/cbt_rich_int_' . bin2hex(random_bytes(6)) . '.docx';
    $zip  = new \ZipArchive();
    if ($zip->open($path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
        throw new \RuntimeException('Gagal membuat arsip uji .docx');
    }

    $zip->addFromString('[Content_Types].xml', <<<'XML'
<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">
  <Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>
  <Default Extension="xml" ContentType="application/xml"/>
  <Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/>
</Types>
XML);

    $zip->addFromString('_rels/.rels', <<<'XML'
<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">
  <Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/>
</Relationships>
XML);

    $docXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"'
        . ' xmlns:m="http://schemas.openxmlformats.org/officeDocument/2006/math"'
        . ' xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
        . '<w:body>' . $bodyInnerXml . '</w:body></w:document>';

    $zip->addFromString('word/document.xml', $docXml);
    $zip->close();

    return $path;
}

/**
 * @return array{
 *   questions: array<int, array<string, mixed>>,
 *   analysis: array{errors: array<int, array<string, mixed>>, anomalies: array<int, array<string, mixed>>, error_messages: string[]},
 *   state: RichContentState
 * }
 */
function runRichPipeline(string $docxPath, string $uploadDir, ?WordBlockExtractor $extractor = null): array
{
    $ext   = $extractor ?? new WordBlockExtractor($uploadDir);
    $vault = new MathTokenVault();

    $blocks    = $ext->extractFromDocx($docxPath, $vault);
    $parser    = new WordQuestionParser();
    $questions = $vault->resolveQuestions($parser->parse($blocks));
    $diags     = array_merge($ext->getDiagnostics(), $parser->getDiagnostics());
    $analysis  = (new WordImportDiagnostics())->analyze($questions, $diags, $parser->getOrphanLines());

    return [
        'questions' => $questions,
        'analysis'  => $analysis,
        'state'     => $ext->getRichContentState(),
    ];
}

$tmpFiles  = [];
$uploadDir = sys_get_temp_dir() . '/cbt_rich_uploads_' . bin2hex(random_bytes(4)) . '/';
@mkdir($uploadDir, 0777, true);

try {
    unset($_ENV['CBT_WORD_RICH_CONTENT'], $_SERVER['CBT_WORD_RICH_CONTENT']);
    putenv('CBT_WORD_RICH_CONTENT');

    // -------------------------------------------------------------------------
    // 1. StateRegistry & Explicit Lifecycle Verification
    // -------------------------------------------------------------------------
    $registry = StateRegistry::toArray();
    check(
        ($registry['consistency']['ok'] ?? false) === true
        && isset($registry['machines']['word_rich_content_state'])
        && array_keys($registry['machines']['word_rich_content_state']['states']) === RichContentState::STATES,
        'StateRegistry memuat word_rich_content_state secara konsisten'
    );

    // -------------------------------------------------------------------------
    // 2. Konversi ~18 Konstruksi OMML Sekolah -> MathML Core Murni
    // -------------------------------------------------------------------------
    $docxMath = buildOoxmlDocx(<<<'XML'
<w:p>
  <w:r><w:t>1. Hitung nilai ekspresi gabungan: </w:t></w:r>
  <m:oMath>
    <m:f><m:num><m:r><m:t>2x+1</m:t></m:r></m:num><m:den><m:r><m:t>x-3</m:t></m:r></m:den></m:f>
    <m:r><m:t>+</m:t></m:r>
    <m:f><m:fPr><m:type m:val="noBar"/></m:fPr><m:num><m:r><m:t>n</m:t></m:r></m:num><m:den><m:r><m:t>k</m:t></m:r></m:den></m:f>
    <m:r><m:t>+</m:t></m:r>
    <m:f><m:fPr><m:type m:val="lin"/></m:fPr><m:num><m:r><m:t>a</m:t></m:r></m:num><m:den><m:r><m:t>b</m:t></m:r></m:den></m:f>
  </m:oMath>
</w:p>
<w:p>
  <m:oMathPara>
    <m:oMath>
      <m:nary>
        <m:naryPr><m:chr m:val="∑"/><m:limLoc m:val="undOvr"/></m:naryPr>
        <m:sub><m:r><m:t>i=1</m:t></m:r></m:sub>
        <m:sup><m:r><m:t>n</m:t></m:r></m:sup>
        <m:e><m:sSubSup><m:e><m:r><m:t>a</m:t></m:r></m:e><m:sub><m:r><m:t>i</m:t></m:r></m:sub><m:sup><m:r><m:t>2</m:t></m:r></m:sup></m:sSubSup></m:e>
      </m:nary>
      <m:r><m:t>=</m:t></m:r>
      <m:nary>
        <m:naryPr><m:limLoc m:val="subSup"/></m:naryPr>
        <m:sub><m:r><m:t>0</m:t></m:r></m:sub>
        <m:sup><m:r><m:t>1</m:t></m:r></m:sup>
        <m:e><m:rad><m:radPr><m:degHide m:val="1"/></m:radPr><m:deg/><m:e><m:r><m:t>x</m:t></m:r></m:e></m:rad></m:e>
      </m:nary>
      <m:r><m:t>+</m:t></m:r>
      <m:rad><m:deg><m:r><m:t>3</m:t></m:r></m:deg><m:e><m:r><m:t>27</m:t></m:r></m:e></m:rad>
    </m:oMath>
  </m:oMathPara>
</w:p>
<w:p>
  <m:oMath>
    <w:bookmarkStart w:id="1" w:name="_GoBack"/>
    <m:sPre><m:sub><m:r><m:t>6</m:t></m:r></m:sub><m:sup><m:r><m:t>14</m:t></m:r></m:sup><m:e><m:r><m:t>C</m:t></m:r></m:e></m:sPre>
    <m:limLow><m:e><m:r><m:t>lim</m:t></m:r></m:e><m:lim><m:r><m:t>x→0</m:t></m:r></m:lim></m:limLow>
    <m:func><m:fName><m:r><m:t>sin</m:t></m:r></m:fName><m:e><m:r><m:t>θ</m:t></m:r></m:e></m:func>
    <m:d><m:dPr><m:begChr m:val="{"/><m:endChr m:val=""/></m:dPr><m:e><m:eqArr><m:e><m:r><m:t>x&amp;=1</m:t></m:r></m:e><m:e><m:r><m:t>y&amp;=2</m:t></m:r></m:e></m:eqArr></m:e></m:d>
    <m:m><m:mr><m:e><m:r><m:t>1</m:t></m:r></m:e><m:e><m:r><m:t>0</m:t></m:r></m:e></m:mr><m:mr><m:e><m:r><m:t>0</m:t></m:r></m:e><m:e><m:r><m:t>1</m:t></m:r></m:e></m:mr></m:m>
    <m:acc><m:accPr><m:chr m:val="⃗"/></m:accPr><m:e><m:r><m:t>F</m:t></m:r></m:e></m:acc>
    <m:bar><m:barPr><m:pos m:val="top"/></m:barPr><m:e><m:r><m:t>x</m:t></m:r></m:e></m:bar>
    <m:groupChr><m:groupChrPr><m:pos m:val="bot"/></m:groupChrPr><m:e><m:r><m:t>a+b</m:t></m:r></m:e></m:groupChr>
    <m:borderBox><m:e><m:r><m:t>E=mc</m:t></m:r></m:e></m:borderBox>
    <m:phant><m:e><m:r><m:t>0</m:t></m:r></m:e></m:phant>
    <w:bookmarkEnd w:id="1"/>
  </m:oMath>
</w:p>
<w:p><w:r><w:t>*A. </w:t></w:r><m:oMath><m:sSup><m:e><m:r><m:t>x</m:t></m:r></m:e><m:sup><m:r><m:t>2</m:t></m:r></m:sup></m:sSup></m:oMath></w:p>
<w:p><w:r><w:t>B. </w:t></w:r><m:oMath><m:sSub><m:e><m:r><m:t>x</m:t></m:r></m:e><m:sub><m:r><m:t>2</m:t></m:r></m:sub></m:sSub></m:oMath></w:p>
XML);
    $tmpFiles[] = $docxMath;
    $resMath    = runRichPipeline($docxMath, $uploadDir);
    $qMathHtml  = $resMath['questions'][0]['question'] ?? '';

    check($resMath['analysis']['errors'] === [] && count($resMath['questions']) === 1, 'Seluruh konstruksi OMML sekolah dikonversi tanpa error diagnostik');
    check(
        str_contains($qMathHtml, '<math xmlns="http://www.w3.org/1998/Math/MathML">')
        && str_contains($qMathHtml, 'display="block"')
        && str_contains($qMathHtml, '<mfrac>')
        && str_contains($qMathHtml, 'linethickness="0"')
        && str_contains($qMathHtml, '<munderover>')
        && str_contains($qMathHtml, '<msubsup>')
        && str_contains($qMathHtml, '<msqrt>')
        && str_contains($qMathHtml, '<mroot>')
        && str_contains($qMathHtml, '<mmultiscripts>')
        && str_contains($qMathHtml, '<mtable')
        && str_contains($qMathHtml, '<menclose notation="box">')
        && !str_contains($qMathHtml, '@@CBT_MATH_'),
        'Output MathML memuat mfrac, munderover, msubsup, msqrt, mroot, mmultiscripts, mtable, menclose tanpa kebocoran placeholder'
    );
    check(
        str_contains($resMath['questions'][0]['options']['A'] ?? '', '<msup>')
        && str_contains($resMath['questions'][0]['options']['B'] ?? '', '<msub>'),
        'Opsi PG yang hanya berisi rumus tetap terbaca utuh dan tidak ditolak kosong (E007)'
    );

    // -------------------------------------------------------------------------
    // 3. Sanitasi Allowlist DOM & Anti-Pemalsuan Token Nonce
    // -------------------------------------------------------------------------
    $docxXss = buildOoxmlDocx(<<<'XML'
<w:p>
  <w:r><w:t>1. Token palsu @@CBT_MATH_0011223344556677_0@@ </w:t></w:r>
  <m:oMath onclick="alert(1)" href="javascript:alert(2)" style="position:fixed">
    <m:r><m:t>&lt;script&gt;window.__xss=1&lt;/script&gt;&lt;img src=x onerror=alert(3)&gt;</m:t></m:r>
    <m:r><m:rPr><m:nor/></m:rPr><m:t>&lt;svg onload=alert(4)&gt;</m:t></m:r>
  </m:oMath>
</w:p>
<w:p><w:r><w:t>*A. Benar</w:t></w:r></w:p>
<w:p><w:r><w:t>B. Salah</w:t></w:r></w:p>
XML);
    $tmpFiles[] = $docxXss;
    $resXss     = runRichPipeline($docxXss, $uploadDir);
    $xssHtml    = $resXss['questions'][0]['question'] ?? '';

    $domCheck = new \DOMDocument();
    libxml_use_internal_errors(true);
    $domCheck->loadHTML('<?xml encoding="UTF-8"><div id="wrap">' . $xssHtml . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
    libxml_clear_errors();

    $dangerousFound = false;
    foreach ($domCheck->getElementsByTagName('*') as $el) {
        $tag = strtolower($el->tagName);
        if (in_array($tag, ['script', 'img', 'svg', 'iframe', 'object', 'annotation-xml'], true)) {
            $dangerousFound = true;
        }
        foreach ($el->attributes ?? [] as $attr) {
            $an = strtolower($attr->nodeName);
            if (str_starts_with($an, 'on') || in_array($an, ['href', 'xlink:href', 'style', 'src'], true)) {
                $dangerousFound = true;
            }
        }
    }
    check(
        !$dangerousFound && str_contains($xssHtml, '@@CBT_MATH_0011223344556677_0@@'),
        'Sanitasi konstruktif DOM menolak tag/atribut eksekusi skrip serta menolak pemalsuan nonce teks'
    );

    // -------------------------------------------------------------------------
    // 4. Resolusi Kontekstual Slot Non-HTML & Sidik Jari Triage x^2 vs x_2
    // -------------------------------------------------------------------------
    $docxSlots = buildOoxmlDocx(<<<'XML'
<w:p><w:r><w:t>1. Nilai dari satu dibagi dua adalah...</w:t></w:r></w:p>
<w:p><w:r><w:t>Jawaban: </w:t></w:r><m:oMath><m:f><m:num><m:r><m:t>1</m:t></m:r></m:num><m:den><m:r><m:t>2</m:t></m:r></m:den></m:f></m:oMath></w:p>
<w:p><w:r><w:t>2. Jodohkan ekspresi berikut!</w:t></w:r></w:p>
<w:p><w:r><w:t>Tipe: Menjodohkan</w:t></w:r></w:p>
<w:tbl>
  <w:tr><w:tc><w:p><w:r><w:t>Kiri</w:t></w:r></w:p></w:tc><w:tc><w:p><w:r><w:t>Kanan</w:t></w:r></w:p></w:tc></w:tr>
  <w:tr>
    <w:tc><w:p><m:oMath><m:sSup><m:e><m:r><m:t>x</m:t></m:r></m:e><m:sup><m:r><m:t>2</m:t></m:r></m:sup></m:sSup></m:oMath></w:p></w:tc>
    <w:tc><w:p><m:oMath><m:rad><m:radPr><m:degHide m:val="1"/></m:radPr><m:deg/><m:e><m:r><m:t>4</m:t></m:r></m:e></m:rad></m:oMath></w:p></w:tc>
  </w:tr>
</w:tbl>
<w:p><w:r><w:t>3. Sederhanakan </w:t></w:r><m:oMath><m:sSup><m:e><m:r><m:t>x</m:t></m:r></m:e><m:sup><m:r><m:t>2</m:t></m:r></m:sup></m:sSup></m:oMath></w:p>
<w:p><w:r><w:t>*A. Satu</w:t></w:r></w:p><w:p><w:r><w:t>B. Dua</w:t></w:r></w:p>
<w:p><w:r><w:t>4. Sederhanakan </w:t></w:r><m:oMath><m:sSub><m:e><m:r><m:t>x</m:t></m:r></m:e><m:sub><m:r><m:t>2</m:t></m:r></m:sub></m:sSub></m:oMath></w:p>
<w:p><w:r><w:t>*A. Satu</w:t></w:r></w:p><w:p><w:r><w:t>B. Dua</w:t></w:r></w:p>
<w:p><w:r><w:t>5. Sederhanakan </w:t></w:r><m:oMath><m:sSup><m:e><m:r><m:t>x</m:t></m:r></m:e><m:sup><m:r><m:t>2</m:t></m:r></m:sup></m:sSup></m:oMath></w:p>
<w:p><w:r><w:t>*A. Satu</w:t></w:r></w:p><w:p><w:r><w:t>B. Dua</w:t></w:r></w:p>
XML);
    $tmpFiles[] = $docxSlots;
    $resSlots   = runRichPipeline($docxSlots, $uploadDir);
    $triageRes  = (new WordImportTriage())->classify($resSlots['questions'], []);

    check(
        ($resSlots['questions'][0]['answer_key'] ?? '') === '1/2'
        && ($resSlots['questions'][1]['matches'][0]['left'] ?? '') === 'x^2'
        && ($resSlots['questions'][1]['matches'][0]['right'] ?? '') === '√4',
        'Slot Jawaban: dan pasangan Menjodohkan di-resolve menjadi teks linear bersih'
    );
    check(
        count($triageRes['accepted']) === 4 && count($triageRes['duplicates']) === 1,
        'WordImportTriage membedakan x^2 vs x_2 namun tetap menangkap duplikat x^2 kedua'
    );

    // -------------------------------------------------------------------------
    // 5. Fail-Closed E011, Bom Rekursi, Circuit Breaker, Tabel Span & E008, Kill-Switch
    // -------------------------------------------------------------------------
    $brokenXml = '';
    for ($i = 1; $i <= 5; $i++) {
        $brokenXml .= "<w:p><w:r><w:t>{$i}. Soal rusak </w:t></w:r><m:oMath><m:unsupportedFutureNode/></m:oMath></w:p>"
            . '<w:p><w:r><w:t>*A. 1</w:t></w:r></w:p><w:p><w:r><w:t>B. 2</w:t></w:r></w:p>';
    }
    $docxCircuit = buildOoxmlDocx($brokenXml);
    $tmpFiles[]  = $docxCircuit;

    $sharedExt  = new WordBlockExtractor($uploadDir);
    $resCircuit = runRichPipeline($docxCircuit, $uploadDir, $sharedExt);
    $e011Count  = count(array_filter($resCircuit['analysis']['errors'], static fn (array $e): bool => ($e['code'] ?? '') === 'E011'));
    check(
        $resCircuit['state']->current() === RichContentState::STATE_TRIPPED && $e011Count === 4,
        'Circuit breaker berpindah ke tripped setelah 3 gagal dan merangkum sisa error E011 tanpa banjir log'
    );

    $resReset = runRichPipeline($docxMath, $uploadDir, $sharedExt);
    check(
        $resReset['state']->current() === RichContentState::STATE_READY && $resReset['analysis']['errors'] === [],
        'Circuit breaker otomatis pulih ke ready pada dokumen berikutnya'
    );

    $deepXml = '<m:r><m:t>1</m:t></m:r>';
    for ($d = 0; $d < OmmlMathConverter::MAX_MATH_DEPTH + 3; $d++) {
        $deepXml = "<m:f><m:num>{$deepXml}</m:num><m:den><m:r><m:t>2</m:t></m:r></m:den></m:f>";
    }
    $docxDeep   = buildOoxmlDocx("<w:p><w:r><w:t>1. Uji batas </w:t></w:r><m:oMath>{$deepXml}</m:oMath></w:p><w:p><w:r><w:t>*A. 1</w:t></w:r></w:p><w:p><w:r><w:t>B. 2</w:t></w:r></w:p>");
    $tmpFiles[] = $docxDeep;
    $resDeep    = runRichPipeline($docxDeep, $uploadDir);
    check(($resDeep['analysis']['errors'][0]['code'] ?? '') === 'E011', 'Bom kedalaman bersarang (> 24 lapis) ditolak keras via E011 tanpa crash');

    $docxMergedPair = buildOoxmlDocx(<<<'XML'
<w:p><w:r><w:t>1. Pasangkan!</w:t></w:r></w:p>
<w:p><w:r><w:t>Tipe: Menjodohkan</w:t></w:r></w:p>
<w:tbl>
  <w:tr><w:tc><w:tcPr><w:gridSpan w:val="2"/></w:tcPr><w:p><w:r><w:t>Gabung</w:t></w:r></w:p></w:tc></w:tr>
  <w:tr><w:tc><w:p><w:r><w:t>A</w:t></w:r></w:p></w:tc><w:tc><w:p><w:r><w:t>1</w:t></w:r></w:p></w:tc></w:tr>
</w:tbl>
XML);
    $tmpFiles[]    = $docxMergedPair;
    $resMergedPair = runRichPipeline($docxMergedPair, $uploadDir);
    check(
        in_array('E008', array_column($resMergedPair['analysis']['errors'], 'code'), true),
        'Tabel pasangan Menjodohkan dengan merge cell ditolak keras via E008'
    );

    $_ENV['CBT_WORD_RICH_CONTENT'] = '0';
    $resKill = runRichPipeline($docxCircuit, $uploadDir);
    unset($_ENV['CBT_WORD_RICH_CONTENT']);
    check(
        $resKill['state']->current() === RichContentState::STATE_DISABLED_BY_CONFIG && $resKill['analysis']['errors'] === [],
        'Kill-switch CBT_WORD_RICH_CONTENT=0 mengaktifkan disabled_by_config dan kembali ke ekstraksi teks datar legacy'
    );

    // -------------------------------------------------------------------------
    // 6. Integrasi End-to-End MariaDB (`--database`): WordImporter + ScoringEngine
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
        $prefix = 'rich_e2e_' . bin2hex(random_bytes(6));

        try {
            $db->table('users')->insert([
                'username'  => $prefix,
                'password'  => password_hash('fixture-only', PASSWORD_BCRYPT, ['cost' => 4]),
                'firstname' => 'RichFixture',
                'role'      => 'admin',
                'is_active' => 1,
            ]);
            $ownerId = (int) $db->insertID();

            $importer = new WordImporter();
            $baseJob  = [
                'owner'    => $ownerId,
                'progress' => [],
                'options'  => [
                    'owner_role'      => 'admin',
                    'module_id'       => 'new',
                    'new_module_name' => $prefix,
                    'subject_name'    => $prefix,
                    'font_size'       => '16',
                ],
            ];

            // 6a. Fail-Closed E011 di WordImporter::process(): 0 baris masuk DB
            $jobBadMath = $baseJob;
            $jobBadMath['source'] = $docxCircuit;
            $jobBadMath['options']['dry_run'] = false;
            $resBadMath = $importer->process($jobBadMath, static function (): void {});
            check(
                ($resBadMath['status'] ?? null) === 'validation_error'
                && in_array('E011', array_column($resBadMath['diagnostics'] ?? [], 'code'), true)
                && $db->table('modules')->where('name', $prefix)->countAllResults() === 0,
                'DB E2E: dokumen ber-rumus rusak ditolak E011 (0 modul/soal tertulis ke MariaDB)'
            );

            // 6b. Fail-Closed E008 merge cell pasangan di WordImporter::process(): 0 baris masuk DB
            $jobBadPair = $baseJob;
            $jobBadPair['source'] = $docxMergedPair;
            $jobBadPair['options']['dry_run'] = false;
            $resBadPair = $importer->process($jobBadPair, static function (): void {});
            check(
                ($resBadPair['status'] ?? null) === 'validation_error'
                && in_array('E008', array_column($resBadPair['diagnostics'] ?? [], 'code'), true)
                && $db->table('modules')->where('name', $prefix)->countAllResults() === 0,
                'DB E2E: dokumen dengan tabel pasangan ber-merge ditolak E008 (0 baris tertulis ke MariaDB)'
            );

            // 6c. Dokumen komplit valid (PG Rumus + Tabel Span, PG x_2 vs x^2, Isian Singkat 1/2, Menjodohkan Rumus)
            $docxValidE2e = buildOoxmlDocx(<<<'XML'
<w:p><w:r><w:t>1. /</w:t></w:r></w:p>
<w:p><w:r><w:t>Perhatikan tabel pengamatan dan rumus </w:t></w:r><m:oMath><m:f><m:num><m:r><m:t>v</m:t></m:r></m:num><m:den><m:r><m:t>t</m:t></m:r></m:den></m:f></m:oMath></w:p>
<w:tbl>
  <w:tr>
    <w:tc><w:tcPr><w:vMerge w:val="restart"/></w:tcPr><w:p><w:r><w:t>Kelompok</w:t></w:r></w:p></w:tc>
    <w:tc><w:tcPr><w:gridSpan w:val="2"/></w:tcPr><w:p><w:r><w:t>Hasil Ukur</w:t></w:r></w:p></w:tc>
  </w:tr>
  <w:tr>
    <w:tc><w:tcPr><w:vMerge/></w:tcPr><w:p/></w:tc>
    <w:tc><w:p><w:r><w:t>Awal</w:t></w:r></w:p></w:tc>
    <w:tc><w:p><w:r><w:t>Akhir</w:t></w:r></w:p></w:tc>
  </w:tr>
</w:tbl>
<w:p><w:r><w:t>Manakah simbol pangkat dua?</w:t></w:r></w:p>
<w:p><w:r><w:t>\</w:t></w:r></w:p>
<w:p><w:r><w:t>*A. </w:t></w:r><m:oMath><m:sSup><m:e><m:r><m:t>x</m:t></m:r></m:e><m:sup><m:r><m:t>2</m:t></m:r></m:sup></m:sSup></m:oMath></w:p>
<w:p><w:r><w:t>B. </w:t></w:r><m:oMath><m:sSub><m:e><m:r><m:t>x</m:t></m:r></m:e><m:sub><m:r><m:t>2</m:t></m:r></m:sub></m:sSub></m:oMath></w:p>

<w:p><w:r><w:t>2. Tuliskan hasil pecahan satu per dua!</w:t></w:r></w:p>
<w:p><w:r><w:t>Jawaban: </w:t></w:r><m:oMath><m:f><m:num><m:r><m:t>1</m:t></m:r></m:num><m:den><m:r><m:t>2</m:t></m:r></m:den></m:f></m:oMath></w:p>

<w:p><w:r><w:t>3. Jodohkan lambang berikut!</w:t></w:r></w:p>
<w:p><w:r><w:t>Tipe: Menjodohkan</w:t></w:r></w:p>
<w:tbl>
  <w:tr><w:tc><w:p><w:r><w:t>Rumus</w:t></w:r></w:p></w:tc><w:tc><w:p><w:r><w:t>Nilai</w:t></w:r></w:p></w:tc></w:tr>
  <w:tr>
    <w:tc><w:p><m:oMath><m:rad><m:radPr><m:degHide m:val="1"/></m:radPr><m:deg/><m:e><m:r><m:t>9</m:t></m:r></m:e></m:rad></m:oMath></w:p></w:tc>
    <w:tc><w:p><w:r><w:t>3</w:t></w:r></w:p></w:tc>
  </w:tr>
</w:tbl>
XML);
            $tmpFiles[] = $docxValidE2e;

            // Dry-run preview
            $jobDry = $baseJob;
            $jobDry['source'] = $docxValidE2e;
            $jobDry['options']['dry_run'] = true;
            $resDry = $importer->process($jobDry, static function (): void {});
            check(
                ($resDry['status'] ?? null) === 'preview'
                && ($resDry['summary']['siap_masuk'] ?? null) === 3
                && $db->table('modules')->where('name', $prefix)->countAllResults() === 0,
                'DB E2E: dry_run=1 mengembalikan preview 3 soal siap masuk tanpa menyentuh MariaDB'
            );

            // Commit
            $jobSave = $baseJob;
            $jobSave['source'] = $docxValidE2e;
            $jobSave['options']['dry_run'] = false;
            $resSave = $importer->process($jobSave, static function (): void {});
            check(
                ($resSave['status'] ?? null) === 'success' && ($resSave['summary']['masuk'] ?? null) === 3,
                'DB E2E: dry_run=0 berhasil menyimpan 3 soal kaya ke MariaDB'
            );

            $subject = $db->table('subjects')->where('name', $prefix)->get()->getRow();
            $qRows   = $db->table('questions')->where('subject_id', $subject->id)->orderBy('id', 'ASC')->get()->getResult();
            check(
                count($qRows) === 3
                && str_contains((string) $qRows[0]->description, '<mfrac>')
                && str_contains((string) $qRows[0]->description, 'colspan="2"')
                && str_contains((string) $qRows[0]->description, 'rowspan="2"'),
                'DB E2E: kolom questions.description di MariaDB menyimpan <math> dan <td colspan/rowspan> utuh'
            );

            $shortAnsRow = $db->table('answers')->where('question_id', $qRows[1]->id)->get()->getRow();
            $matchAnsRow = $db->table('answers')->where('question_id', $qRows[2]->id)->get()->getRow();
            check(
                ($shortAnsRow->description ?? '') === '1/2'
                && ($matchAnsRow->description ?? '') === '√9|::|3',
                'DB E2E: kolom answers.description menyimpan kunci linear bersih ("1/2" dan "√9|::|3")'
            );

            // Re-import deduplication check against live MariaDB rows
            $resDedup = $importer->process($jobSave, static function (): void {});
            check(
                ($resDedup['summary']['masuk'] ?? null) === 0 && ($resDedup['summary']['duplikat'] ?? null) === 3,
                'DB E2E: impor ulang dokumen ber-rumus yang sama ke subjek tujuan mendeteksi seluruh 3 soal sebagai duplikat'
            );

            // End-to-end ScoringEngine verification on imported short-answer ("1/2") AND matching ("√9" => "3")
            $db->table('tests')->insert([
                'name'             => $prefix . '_exam',
                'user_id'          => $ownerId,
                'begin_time'       => date('Y-m-d H:i:s', time() - 3600),
                'end_time'         => date('Y-m-d H:i:s', time() + 3600),
                'duration_minutes' => 60,
                'score_right'      => 10,
                'score_wrong'      => 0,
                'score_unanswered' => 0,
                'max_score'        => 100,
                'is_enabled'       => 1,
            ]);
            $testId = (int) $db->insertID();

            $db->table('test_attempts')->insert([
                'test_id'    => $testId,
                'user_id'    => $ownerId,
                'status'     => 1,
                'started_at' => date('Y-m-d H:i:s'),
            ]);
            $attemptId = (int) $db->insertID();

            // Log 1: Short-answer question imported from <m:f>1/2</m:f>
            $db->table('test_logs')->insert([
                'test_attempt_id' => $attemptId,
                'question_id'     => (int) $qRows[1]->id,
                'question_text'   => (string) $qRows[1]->description,
                'question_type'   => 3,
                'answer_text'     => ' 1/2 ',
                'display_order'   => 1,
            ]);
            $logShortId = (int) $db->insertID();

            $db->table('test_log_answers')->insert([
                'test_log_id'   => $logShortId,
                'answer_id'     => (int) $shortAnsRow->id,
                'answer_text'   => (string) $shortAnsRow->description,
                'is_correct'    => 1,
                'is_selected'   => 0,
                'display_order' => 1,
            ]);

            // Log 2: Matching question imported from <m:rad>9</m:rad> -> "√9|::|3"
            $db->table('test_logs')->insert([
                'test_attempt_id' => $attemptId,
                'question_id'     => (int) $qRows[2]->id,
                'question_text'   => (string) $qRows[2]->description,
                'question_type'   => 4,
                'answer_text'     => json_encode(['√9' => '3'], JSON_UNESCAPED_UNICODE),
                'display_order'   => 2,
            ]);
            $logMatchId = (int) $db->insertID();

            $db->table('test_log_answers')->insert([
                'test_log_id'   => $logMatchId,
                'answer_id'     => (int) $matchAnsRow->id,
                'answer_text'   => (string) $matchAnsRow->description,
                'is_correct'    => 1,
                'is_selected'   => 0,
                'display_order' => 1,
            ]);

            $scoredOk   = (new ScoringEngine())->calculateAndSaveScore($attemptId);
            $attemptRow = $db->table('test_attempts')->where('id', $attemptId)->get()->getRow();
            $logShort   = $db->table('test_logs')->where('id', $logShortId)->get()->getRow();
            $logMatch   = $db->table('test_logs')->where('id', $logMatchId)->get()->getRow();
            check(
                $scoredOk === true
                && abs(((float) ($attemptRow->score ?? 0.0)) - 100.0) < 0.001
                && abs(((float) ($logShort->score ?? 0.0)) - 10.0) < 0.001
                && abs(((float) ($logMatch->score ?? 0.0)) - 10.0) < 0.001,
                'DB E2E: ScoringEngine memberi skor penuh (100) untuk Isian Singkat "1/2" dan Menjodohkan "√9 -> 3" hasil impor Equation'
            );
        } finally {
            while ($db->transDepth > 0) {
                $db->transRollback();
            }
        }

        check(
            $db->table('users')->where('username', $prefix)->countAllResults() === 0
            && $db->table('modules')->where('name', $prefix)->countAllResults() === 0
            && $db->table('subjects')->where('name', $prefix)->countAllResults() === 0,
            'DB E2E: seluruh transaksi uji MariaDB bersih di-rollback tanpa residu data'
        );
    }
} finally {
    foreach ($tmpFiles as $f) {
        if (is_file($f)) {
            @unlink($f);
        }
    }
    foreach (glob($uploadDir . '*') ?: [] as $f) {
        if (is_file($f)) {
            @unlink($f);
        }
    }
    @rmdir($uploadDir);
}

echo PHP_EOL . "Total checks: {$checks}, Failures: {$failures}" . PHP_EOL;
exit($failures === 0 ? 0 : 1);
