<?php

declare(strict_types=1);

namespace Tests\WordImport;

use App\Libraries\StateRegistry;
use App\Libraries\WordImport\RichContent\MathTokenVault;
use App\Libraries\WordImport\RichContent\OmmlMathConverter;
use App\Libraries\WordImport\RichContent\RichContentState;
use App\Libraries\WordImport\WordBlockExtractor;
use App\Libraries\WordImport\WordImportDiagnostics;
use App\Libraries\WordImport\WordImportTriage;
use App\Libraries\WordImport\WordQuestionParser;
use PHPUnit\Framework\TestCase;

final class WordRichContentTest extends TestCase
{
    private string $uploadDir;

    /** @var list<string> */
    private array $tempFiles = [];

    protected function setUp(): void
    {
        $this->uploadDir = sys_get_temp_dir() . '/cbt_rich_test_' . bin2hex(random_bytes(4)) . '/';
        mkdir($this->uploadDir, 0777, true);
        unset($_ENV['CBT_WORD_RICH_CONTENT'], $_SERVER['CBT_WORD_RICH_CONTENT']);
        putenv('CBT_WORD_RICH_CONTENT');
    }

    protected function tearDown(): void
    {
        foreach ($this->tempFiles as $file) {
            if (is_file($file)) {
                @unlink($file);
            }
        }
        foreach (glob($this->uploadDir . '*') ?: [] as $f) {
            @unlink($f);
        }
        @rmdir($this->uploadDir);
        unset($_ENV['CBT_WORD_RICH_CONTENT'], $_SERVER['CBT_WORD_RICH_CONTENT']);
        putenv('CBT_WORD_RICH_CONTENT');
    }

    private function buildRawOoxmlDocx(string $bodyInnerXml): string
    {
        $path = tempnam(sys_get_temp_dir(), 'cbt_rich_docx_') . '.docx';
        $this->tempFiles[] = $path;

        $zip = new \ZipArchive();
        $this->assertTrue($zip->open($path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) === true);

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
    private function runFullPipeline(string $docxPath, ?WordBlockExtractor $customExtractor = null): array
    {
        $extractor = $customExtractor ?? new WordBlockExtractor($this->uploadDir);
        $vault     = new MathTokenVault();
        $blocks    = $extractor->extractFromDocx($docxPath, $vault);

        $parser    = new WordQuestionParser();
        $questions = $vault->resolveQuestions($parser->parse($blocks));
        $diags     = array_merge($extractor->getDiagnostics(), $parser->getDiagnostics());
        $analysis  = (new WordImportDiagnostics())->analyze($questions, $diags, $parser->getOrphanLines());

        return [
            'questions' => $questions,
            'analysis'  => $analysis,
            'state'     => $extractor->getRichContentState(),
        ];
    }

    public function testStateRegistryIncludesAndVerifiesWordRichContentState(): void
    {
        $payload = StateRegistry::toArray();
        $this->assertTrue($payload['consistency']['ok'], implode('; ', $payload['consistency']['errors']));
        $this->assertArrayHasKey('word_rich_content_state', $payload['machines']);
        $this->assertSame(
            RichContentState::STATES,
            array_keys($payload['machines']['word_rich_content_state']['states'])
        );
    }

    public function testConvertsComprehensiveSchoolMathConstructionsToCleanMathMlCore(): void
    {
        $docx = $this->buildRawOoxmlDocx(<<<'XML'
<w:p>
  <w:r><w:t>1. Hitung ekspresi berikut: </w:t></w:r>
  <!-- Fraction bar + noBar binomial + lin -->
  <m:oMath>
    <m:f><m:num><m:r><m:t>2x+1</m:t></m:r></m:num><m:den><m:r><m:t>x-3</m:t></m:r></m:den></m:f>
    <m:r><m:t>+</m:t></m:r>
    <m:f><m:fPr><m:type m:val="noBar"/></m:fPr><m:num><m:r><m:t>n</m:t></m:r></m:num><m:den><m:r><m:t>k</m:t></m:r></m:den></m:f>
  </m:oMath>
</w:p>
<w:p>
  <!-- Display oMathPara with nary sum (undOvr), integral (default chr + subSup), radical sqrt + cube root -->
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
      <m:rad><m:deg><m:r><m:t>3</m:t></m:r></m:deg><m:e><m:r><m:t>8</m:t></m:r></m:e></m:rad>
    </m:oMath>
  </m:oMathPara>
</w:p>
<w:p>
  <!-- Isotope sPre, func + limLow, delimiter piecewise, matrix, eqArr, accent, bar, borderBox -->
  <m:oMath>
    <w:bookmarkStart w:id="0" w:name="_GoBack"/>
    <m:sPre><m:sub><m:r><m:t>6</m:t></m:r></m:sub><m:sup><m:r><m:t>14</m:t></m:r></m:sup><m:e><m:r><m:t>C</m:t></m:r></m:e></m:sPre>
    <m:limLow><m:e><m:r><m:t>lim</m:t></m:r></m:e><m:lim><m:r><m:t>x→0</m:t></m:r></m:lim></m:limLow>
    <m:func><m:fName><m:r><m:t>sin</m:t></m:r></m:fName><m:e><m:r><m:t>θ</m:t></m:r></m:e></m:func>
    <m:d><m:dPr><m:begChr m:val="{"/><m:endChr m:val=""/></m:dPr><m:e><m:eqArr><m:e><m:r><m:t>x&amp;=1</m:t></m:r></m:e><m:e><m:r><m:t>y&amp;=2</m:t></m:r></m:e></m:eqArr></m:e></m:d>
    <m:m><m:mr><m:e><m:r><m:t>1</m:t></m:r></m:e><m:e><m:r><m:t>0</m:t></m:r></m:e></m:mr><m:mr><m:e><m:r><m:t>0</m:t></m:r></m:e><m:e><m:r><m:t>1</m:t></m:r></m:e></m:mr></m:m>
    <m:acc><m:accPr><m:chr m:val="⃗"/></m:accPr><m:e><m:r><m:t>v</m:t></m:r></m:e></m:acc>
    <m:bar><m:barPr><m:pos m:val="top"/></m:barPr><m:e><m:r><m:t>x</m:t></m:r></m:e></m:bar>
    <m:borderBox><m:e><m:r><m:t>E=mc</m:t></m:r></m:e></m:borderBox>
    <w:bookmarkEnd w:id="0"/>
  </m:oMath>
</w:p>
<w:p><w:r><w:t>*A. </w:t></w:r><m:oMath><m:sSup><m:e><m:r><m:t>x</m:t></m:r></m:e><m:sup><m:r><m:t>2</m:t></m:r></m:sup></m:sSup></m:oMath></w:p>
<w:p><w:r><w:t>B. </w:t></w:r><m:oMath><m:sSub><m:e><m:r><m:t>x</m:t></m:r></m:e><m:sub><m:r><m:t>2</m:t></m:r></m:sub></m:sSub></m:oMath></w:p>
XML);

        $res = $this->runFullPipeline($docx);
        $this->assertSame([], $res['analysis']['errors']);
        $this->assertCount(1, $res['questions']);

        $qHtml = $res['questions'][0]['question'];
        $this->assertStringContainsString('<math xmlns="http://www.w3.org/1998/Math/MathML">', $qHtml);
        $this->assertStringContainsString('display="block"', $qHtml);
        $this->assertStringContainsString('<mfrac>', $qHtml);
        $this->assertStringContainsString('linethickness="0"', $qHtml);
        $this->assertStringContainsString('<munderover>', $qHtml);
        $this->assertStringContainsString('<msubsup>', $qHtml);
        $this->assertStringContainsString('<msqrt>', $qHtml);
        $this->assertStringContainsString('<mroot>', $qHtml);
        $this->assertStringContainsString('<mmultiscripts>', $qHtml);
        $this->assertStringContainsString('<mprescripts/>', $qHtml);
        $this->assertStringContainsString('<munder>', $qHtml);
        $this->assertStringContainsString('<mtable', $qHtml);
        $this->assertStringContainsString('<menclose notation="box">', $qHtml);
        $this->assertStringNotContainsString('@@CBT_MATH_', $qHtml);

        // Math-only options A and B are preserved and not flagged blank (E007)
        $this->assertStringContainsString('<msup>', $res['questions'][0]['options']['A']);
        $this->assertStringContainsString('<msub>', $res['questions'][0]['options']['B']);
    }

    public function testContextualSlotResolutionKeepsShortAnswerAndMatchingLinearAndClean(): void
    {
        $docx = $this->buildRawOoxmlDocx(<<<'XML'
<w:p><w:r><w:t>1. Berapa hasil pecahan setengah?</w:t></w:r></w:p>
<w:p>
  <w:r><w:t>Jawaban: </w:t></w:r>
  <m:oMath><m:f><m:num><m:r><m:t>1</m:t></m:r></m:num><m:den><m:r><m:t>2</m:t></m:r></m:den></m:f></m:oMath>
</w:p>
<w:p><w:r><w:t>2. Jodohkan rumus dengan nilainya!</w:t></w:r></w:p>
<w:p><w:r><w:t>Tipe: Menjodohkan</w:t></w:r></w:p>
<w:tbl>
  <w:tr>
    <w:tc><w:p><w:r><w:t>Ekspresi</w:t></w:r></w:p></w:tc>
    <w:tc><w:p><w:r><w:t>Hasil</w:t></w:r></w:p></w:tc>
  </w:tr>
  <w:tr>
    <w:tc><w:p><m:oMath><m:sSup><m:e><m:r><m:t>x</m:t></m:r></m:e><m:sup><m:r><m:t>2</m:t></m:r></m:sup></m:sSup></m:oMath></w:p></w:tc>
    <w:tc><w:p><m:oMath><m:rad><m:radPr><m:degHide m:val="1"/></m:radPr><m:deg/><m:e><m:r><m:t>4</m:t></m:r></m:e></m:rad></m:oMath></w:p></w:tc>
  </w:tr>
</w:tbl>
XML);

        $res = $this->runFullPipeline($docx);
        $this->assertSame([], $res['analysis']['errors']);
        $this->assertCount(2, $res['questions']);

        // Question 1: short answer exact key must be clean plain string "1/2"
        $this->assertSame('exact', $res['questions'][0]['answer_mode']);
        $this->assertSame('1/2', $res['questions'][0]['answer_key']);
        $this->assertStringNotContainsString('<math', $res['questions'][0]['answer_key']);
        $this->assertStringNotContainsString('@@CBT_MATH_', $res['questions'][0]['answer_key']);

        // Question 2: matching pair cells must be clean linear strings
        $this->assertSame('x^2', $res['questions'][1]['matches'][0]['left']);
        $this->assertSame('√4', $res['questions'][1]['matches'][0]['right']);
    }

    public function testNeutralizesXssPayloadsAndPreventsFakeNonceSpoofing(): void
    {
        $docx = $this->buildRawOoxmlDocx(<<<'XML'
<w:p>
  <w:r><w:t>1. Uji @@CBT_MATH_deadbeef_0@@ injeksi </w:t></w:r>
  <m:oMath onclick="alert(9)" href="javascript:alert(8)" style="position:fixed">
    <m:r><m:t>&lt;script&gt;alert(1)&lt;/script&gt;&lt;img src=x onerror=alert(2)&gt;</m:t></m:r>
    <m:r><m:rPr><m:nor/></m:rPr><m:t>&lt;svg onload=alert(3)&gt;</m:t></m:r>
  </m:oMath>
</w:p>
<w:p><w:r><w:t>*A. Valid</w:t></w:r></w:p>
<w:p><w:r><w:t>B. Salah</w:t></w:r></w:p>
XML);

        $res = $this->runFullPipeline($docx);
        $this->assertSame([], $res['analysis']['errors']);
        $html = $res['questions'][0]['question'];

        // Parse resulting HTML fragment as DOM and verify zero executable elements or dangerous attributes exist
        $dom = new \DOMDocument();
        libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="UTF-8"><div id="root">' . $html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();

        foreach ($dom->getElementsByTagName('*') as $el) {
            $tag = strtolower($el->tagName);
            $this->assertNotContains($tag, ['script', 'img', 'svg', 'iframe', 'object', 'annotation-xml']);
            foreach ($el->attributes ?? [] as $attr) {
                $attrName = strtolower($attr->nodeName);
                $this->assertFalse(str_starts_with($attrName, 'on'), "Dangerous event attribute {$attrName} leaked");
                $this->assertNotContains($attrName, ['href', 'xlink:href', 'style', 'src']);
            }
        }
        $this->assertStringContainsString('<mo>&lt;</mo>', $html);
        $this->assertStringContainsString('<mtext>&lt;svg onload=alert(3)&gt;</mtext>', $html);
        $this->assertStringContainsString('@@CBT_MATH_deadbeef_0@@', $html);
    }

    public function testFailsClosedWithE011AndTripsCircuitBreakerWithoutCascade(): void
    {
        // Build 5 unsupported/empty `<m:oMath>` nodes in one document -> trips circuit at 3rd failure
        $brokenItems = '';
        for ($i = 1; $i <= 5; $i++) {
            $brokenItems .= "<w:p><w:r><w:t>{$i}. Rumus rusak </w:t></w:r><m:oMath><m:futureUnknownTag><m:r><m:t>x</m:t></m:r></m:futureUnknownTag></m:oMath></w:p>"
                . "<w:p><w:r><w:t>*A. Opsi 1</w:t></w:r></w:p>"
                . "<w:p><w:r><w:t>B. Opsi 2</w:t></w:r></w:p>";
        }
        $docxBroken = $this->buildRawOoxmlDocx($brokenItems);

        $extractor = new WordBlockExtractor($this->uploadDir);
        $resBroken = $this->runFullPipeline($docxBroken, $extractor);

        $this->assertSame(RichContentState::STATE_TRIPPED, $resBroken['state']->current());
        $codes = array_column($resBroken['analysis']['errors'], 'code');
        $this->assertContains('E011', $codes);
        // 3 direct E011 errors + 1 deduplicated circuit-breaker E011 summary = 4 (not 5+)
        $this->assertCount(4, array_filter($codes, static fn (string $c): bool => $c === 'E011'));

        // Next valid document on the SAME extractor instance resets circuit back to `ready`
        $docxValid = $this->buildRawOoxmlDocx(<<<'XML'
<w:p><w:r><w:t>1. Rumus normal </w:t></w:r><m:oMath><m:sSup><m:e><m:r><m:t>a</m:t></m:r></m:e><m:sup><m:r><m:t>2</m:t></m:r></m:sup></m:sSup></m:oMath></w:p>
<w:p><w:r><w:t>*A. Benar</w:t></w:r></w:p>
<w:p><w:r><w:t>B. Salah</w:t></w:r></w:p>
XML);
        $resValid = $this->runFullPipeline($docxValid, $extractor);
        $this->assertSame(RichContentState::STATE_READY, $resValid['state']->current());
        $this->assertSame([], $resValid['analysis']['errors']);
        $this->assertStringContainsString('<msup>', $resValid['questions'][0]['question']);
    }

    public function testDepthBombExceedingMaxDepthFailsClosedWithE011(): void
    {
        $nested = '<m:r><m:t>1</m:t></m:r>';
        for ($d = 0; $d < OmmlMathConverter::MAX_MATH_DEPTH + 4; $d++) {
            $nested = "<m:f><m:num>{$nested}</m:num><m:den><m:r><m:t>2</m:t></m:r></m:den></m:f>";
        }
        $docx = $this->buildRawOoxmlDocx(
            "<w:p><w:r><w:t>1. Bom kedalaman </w:t></w:r><m:oMath>{$nested}</m:oMath></w:p>"
            . "<w:p><w:r><w:t>*A. 1</w:t></w:r></w:p><w:p><w:r><w:t>B. 2</w:t></w:r></w:p>"
        );

        $res = $this->runFullPipeline($docx);
        $this->assertNotEmpty($res['analysis']['errors']);
        $this->assertSame('E011', $res['analysis']['errors'][0]['code']);
        $this->assertStringContainsString('batas maksimum', $res['analysis']['errors'][0]['message']);
    }

    public function testKillSwitchEnvRevertsToLegacyPlainTextAndFlatTable(): void
    {
        $_ENV['CBT_WORD_RICH_CONTENT'] = '0';

        $docx = $this->buildRawOoxmlDocx(<<<'XML'
<w:p><w:r><w:t>1. /</w:t></w:r></w:p>
<w:p><w:r><w:t>Rumus </w:t></w:r><m:oMath><m:futureUnknownTag/><m:sSup><m:e><m:r><m:t>x</m:t></m:r></m:e><m:sup><m:r><m:t>2</m:t></m:r></m:sup></m:sSup></m:oMath></w:p>
<w:tbl>
  <w:tr><w:tc><w:tcPr><w:gridSpan w:val="2"/></w:tcPr><w:p><w:r><w:t>Judul</w:t></w:r></w:p></w:tc></w:tr>
</w:tbl>
<w:p><w:r><w:t>\</w:t></w:r></w:p>
<w:p><w:r><w:t>*A. Ya</w:t></w:r></w:p>
<w:p><w:r><w:t>B. Tidak</w:t></w:r></w:p>
XML);

        $res = $this->runFullPipeline($docx);
        $this->assertSame(RichContentState::STATE_DISABLED_BY_CONFIG, $res['state']->current());
        $this->assertSame([], $res['analysis']['errors']);
        $this->assertStringNotContainsString('<math', $res['questions'][0]['question']);
        $this->assertStringNotContainsString('colspan=', $res['questions'][0]['question']);
        $this->assertStringContainsString('x2', $res['questions'][0]['question']);
    }

    public function testReferenceTableRendersColspanRowspanWhileMergedPairTableFailsWithE008(): void
    {
        // 1. Valid reference table inside `/ ... \` with colspan=2, rowspan=2, and clamped huge span
        $docxRef = $this->buildRawOoxmlDocx(<<<'XML'
<w:p><w:r><w:t>1. /</w:t></w:r></w:p>
<w:p><w:r><w:t>Perhatikan tabel data berikut:</w:t></w:r></w:p>
<w:tbl>
  <w:tr>
    <w:tc><w:tcPr><w:vMerge w:val="restart"/></w:tcPr><w:p><w:r><w:t>No</w:t></w:r></w:p></w:tc>
    <w:tc><w:tcPr><w:gridSpan w:val="999"/></w:tcPr><w:p><w:r><w:t>Nilai Ujian</w:t></w:r></w:p></w:tc>
  </w:tr>
  <w:tr>
    <w:tc><w:tcPr><w:vMerge/></w:tcPr><w:p/></w:tc>
    <w:tc><w:p><w:r><w:t>Teori</w:t></w:r></w:p></w:tc>
    <w:tc><w:p><w:r><w:t>Praktik</w:t></w:r></w:p></w:tc>
  </w:tr>
</w:tbl>
<w:p><w:r><w:t>Berapa kolom nilai?</w:t></w:r></w:p>
<w:p><w:r><w:t>\</w:t></w:r></w:p>
<w:p><w:r><w:t>*A. Dua</w:t></w:r></w:p>
<w:p><w:r><w:t>B. Tiga</w:t></w:r></w:p>
XML);

        $resRef = $this->runFullPipeline($docxRef);
        $this->assertSame([], $resRef['analysis']['errors']);
        $html = $resRef['questions'][0]['question'];
        $this->assertStringContainsString('rowspan="2"', $html);
        $this->assertStringContainsString('colspan="32"', $html);
        $this->assertStringNotContainsString('colspan="999"', $html);

        // 2. Pair table (`Menjodohkan`) with merged cell -> MUST fail-closed with E008
        $docxMergedPair = $this->buildRawOoxmlDocx(<<<'XML'
<w:p><w:r><w:t>1. Pasangkan item berikut:</w:t></w:r></w:p>
<w:p><w:r><w:t>Tipe: Menjodohkan</w:t></w:r></w:p>
<w:tbl>
  <w:tr>
    <w:tc><w:tcPr><w:gridSpan w:val="2"/></w:tcPr><w:p><w:r><w:t>Header Gabung</w:t></w:r></w:p></w:tc>
  </w:tr>
  <w:tr>
    <w:tc><w:p><w:r><w:t>Kiri</w:t></w:r></w:p></w:tc>
    <w:tc><w:p><w:r><w:t>Kanan</w:t></w:r></w:p></w:tc>
  </w:tr>
</w:tbl>
XML);

        $resPair = $this->runFullPipeline($docxMergedPair);
        $codes = array_column($resPair['analysis']['errors'], 'code');
        $this->assertContains('E008', $codes);
        $this->assertStringContainsString('merge cell', $resPair['analysis']['error_messages'][0]);
    }

    public function testTriageDistinguishesSuperscriptFromSubscriptWithIdenticalPlainText(): void
    {
        $docx = $this->buildRawOoxmlDocx(<<<'XML'
<w:p><w:r><w:t>1. Sederhanakan </w:t></w:r><m:oMath><m:sSup><m:e><m:r><m:t>x</m:t></m:r></m:e><m:sup><m:r><m:t>2</m:t></m:r></m:sup></m:sSup></m:oMath></w:p>
<w:p><w:r><w:t>*A. Satu</w:t></w:r></w:p>
<w:p><w:r><w:t>B. Dua</w:t></w:r></w:p>
<w:p><w:r><w:t>2. Sederhanakan </w:t></w:r><m:oMath><m:sSub><m:e><m:r><m:t>x</m:t></m:r></m:e><m:sub><m:r><m:t>2</m:t></m:r></m:sub></m:sSub></m:oMath></w:p>
<w:p><w:r><w:t>*A. Satu</m:t></w:r></w:p>
<w:p><w:r><w:t>B. Dua</w:t></w:r></w:p>
<w:p><w:r><w:t>3. Sederhanakan </w:t></w:r><m:oMath><m:sSup><m:e><m:r><m:t>x</m:t></m:r></m:e><m:sup><m:r><m:t>2</m:t></m:r></m:sup></m:sSup></m:oMath></w:p>
<w:p><w:r><w:t>*A. Satu</w:t></w:r></w:p>
<w:p><w:r><w:t>B. Dua</w:t></w:r></w:p>
XML);

        // Fix typo `</m:t>` -> `</w:t>` in question 2 option A before running
        $docx = $this->buildRawOoxmlDocx(<<<'XML'
<w:p><w:r><w:t>1. Sederhanakan </w:t></w:r><m:oMath><m:sSup><m:e><m:r><m:t>x</m:t></m:r></m:e><m:sup><m:r><m:t>2</m:t></m:r></m:sup></m:sSup></m:oMath></w:p>
<w:p><w:r><w:t>*A. Satu</w:t></w:r></w:p>
<w:p><w:r><w:t>B. Dua</w:t></w:r></w:p>
<w:p><w:r><w:t>2. Sederhanakan </w:t></w:r><m:oMath><m:sSub><m:e><m:r><m:t>x</m:t></m:r></m:e><m:sub><m:r><m:t>2</m:t></m:r></m:sub></m:sSub></m:oMath></w:p>
<w:p><w:r><w:t>*A. Satu</w:t></w:r></w:p>
<w:p><w:r><w:t>B. Dua</w:t></w:r></w:p>
<w:p><w:r><w:t>3. Sederhanakan </w:t></w:r><m:oMath><m:sSup><m:e><m:r><m:t>x</m:t></m:r></m:e><m:sup><m:r><m:t>2</m:t></m:r></m:sup></m:sSup></m:oMath></w:p>
<w:p><w:r><w:t>*A. Satu</w:t></w:r></w:p>
<w:p><w:r><w:t>B. Dua</w:t></w:r></w:p>
XML);

        $res    = $this->runFullPipeline($docx);
        $this->assertSame([], $res['analysis']['errors']);
        $triage = (new WordImportTriage())->classify($res['questions'], []);

        // Q1 (x^2) and Q2 (x_2) accepted; Q3 (duplicate x^2) detected as duplicate
        $this->assertCount(2, $triage['accepted']);
        $this->assertCount(1, $triage['duplicates']);
    }
}
