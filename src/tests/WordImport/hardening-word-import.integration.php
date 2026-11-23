<?php

// Jalankan dari root src:
//   php tests/WordImport/hardening-word-import.integration.php [--database]
// --database memakai koneksi MariaDB aplikasi; seluruh fixture DB di-rollback dan file uji dihapus.

require __DIR__ . '/../../vendor/autoload.php';

use App\Libraries\Import\ImportFailure;
use App\Libraries\Import\ImportUpload;
use App\Libraries\Import\WordImporter;
use App\Libraries\WordImport\WordBlockExtractor;
use App\Libraries\WordImport\WordImportException;
use App\Libraries\WordImport\WordImportTriage;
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

function makePng(int $w, int $h, array $rgb): string
{
    $im = imagecreatetruecolor($w, $h);
    $color = imagecolorallocate($im, $rgb[0], $rgb[1], $rgb[2]);
    imagefilledrectangle($im, 0, 0, $w - 1, $h - 1, $color);
    ob_start();
    imagepng($im);
    $bytes = (string) ob_get_clean();
    imagedestroy($im);
    return $bytes;
}

function makeWebp(int $w, int $h, array $rgb): string
{
    $im = imagecreatetruecolor($w, $h);
    $color = imagecolorallocate($im, $rgb[0], $rgb[1], $rgb[2]);
    imagefilledrectangle($im, 0, 0, $w - 1, $h - 1, $color);
    ob_start();
    imagewebp($im);
    $bytes = (string) ob_get_clean();
    imagedestroy($im);
    return $bytes;
}

function makeBmp(int $w, int $h, array $rgb): string
{
    $im = imagecreatetruecolor($w, $h);
    $color = imagecolorallocate($im, $rgb[0], $rgb[1], $rgb[2]);
    imagefilledrectangle($im, 0, 0, $w - 1, $h - 1, $color);
    ob_start();
    imagebmp($im);
    $bytes = (string) ob_get_clean();
    imagedestroy($im);
    return $bytes;
}

/**
 * Membangun arsip .docx kustom dengan document.xml, rels, dan media bebas.
 *
 * @param array<string, string> $entries
 */
function buildRawDocx(array $entries): string
{
    $path = sys_get_temp_dir() . '/cbt_hardening_' . bin2hex(random_bytes(6)) . '.docx';
    $zip = new \ZipArchive();
    if ($zip->open($path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
        throw new \RuntimeException('Gagal membuat arsip uji .docx');
    }
    if (!isset($entries['_rels/.rels'])) {
        $entries['_rels/.rels'] = '<?xml version="1.0" encoding="UTF-8"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/>'
            . '</Relationships>';
    }
    foreach ($entries as $name => $content) {
        $zip->addFromString($name, $content);
    }
    $zip->close();
    return $path;
}

$tmpFiles = [];
$tmpDirs = [];

try {
    // -------------------------------------------------------------------------
    // 1. Path Traversal & Zip Slip Guards
    // -------------------------------------------------------------------------
    check(WordBlockExtractor::resolveZipTarget('word', 'media/image1.png') === 'word/media/image1.png', 'resolveZipTarget: relative normal');
    check(WordBlockExtractor::resolveZipTarget('word', '/word/media/image1.png') === 'word/media/image1.png', 'resolveZipTarget: leading slash (Google Docs/LibreOffice)');
    check(WordBlockExtractor::resolveZipTarget('word', '../media/image1.png') === 'media/image1.png', 'resolveZipTarget: parent dalam arsip tetap valid');
    check(WordBlockExtractor::resolveZipTarget('word', '../../etc/passwd') === null, 'resolveZipTarget: tolak traversal keluar root arsip');
    check(WordBlockExtractor::resolveZipTarget('word', '%2e%2e/%2e%2e/etc/passwd') === null, 'resolveZipTarget: tolak traversal URL-encoded');
    check(WordBlockExtractor::resolveZipTarget('word', 'media\\..\\evil.png') === null, 'resolveZipTarget: tolak backslash');
    check(WordBlockExtractor::resolveZipTarget('word', 'http://169.254.169.254/latest/meta-data/') === null, 'resolveZipTarget: tolak skema HTTP');
    check(WordBlockExtractor::resolveZipTarget('word', 'file:///etc/passwd') === null, 'resolveZipTarget: tolak skema file://');
    check(WordBlockExtractor::resolveZipTarget('word', "media/a\0.png") === null, 'resolveZipTarget: tolak null byte');

    // ImportUpload::checkArchive tolak entry zip-slip & symlink
    $evilZip = sys_get_temp_dir() . '/cbt_zipslip_' . bin2hex(random_bytes(5)) . '.docx';
    $tmpFiles[] = $evilZip;
    $z = new \ZipArchive();
    $z->open($evilZip, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
    $z->addFromString('../outside.png', 'x');
    $z->close();
    $blockedZipSlip = false;
    try {
        ImportUpload::checkArchive($evilZip);
    } catch (ImportFailure $e) {
        $blockedZipSlip = true;
    }
    check($blockedZipSlip, 'ImportUpload::checkArchive menolak entry ZIP path traversal (../)');

    $symlinkZip = sys_get_temp_dir() . '/cbt_symlink_' . bin2hex(random_bytes(5)) . '.docx';
    $tmpFiles[] = $symlinkZip;
    $z = new \ZipArchive();
    $z->open($symlinkZip, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
    $z->addFromString('word/media/link.png', '/etc/passwd');
    $z->setExternalAttributesName('word/media/link.png', \ZipArchive::OPSYS_UNIX, (0120777 << 16));
    $z->close();
    $blockedSymlink = false;
    try {
        ImportUpload::checkArchive($symlinkZip);
    } catch (ImportFailure $e) {
        $blockedSymlink = true;
    }
    check($blockedSymlink, 'ImportUpload::checkArchive menolak arsip berisi Unix symlink');

    // XXE / DOCTYPE ditolak
    $xxeDocx = buildRawDocx([
        'word/document.xml' => '<?xml version="1.0"?><!DOCTYPE foo [<!ENTITY xxe SYSTEM "file:///etc/passwd">]><w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body><w:p><w:r><w:t>&xxe;</w:t></w:r></w:p></w:body></w:document>',
    ]);
    $tmpFiles[] = $xxeDocx;
    $xxeRejected = false;
    try {
        (new WordBlockExtractor())->extractFromDocx($xxeDocx);
    } catch (WordImportException $e) {
        $xxeRejected = true;
    }
    check($xxeRejected, 'WordBlockExtractor menolak dokumen XML berisi DOCTYPE/ENTITY (anti XXE)');

    // -------------------------------------------------------------------------
    // 2. Ekstraksi Gambar Konsisten Lintas Format OOXML + Optimasi + Warnings
    // -------------------------------------------------------------------------
    $pngRed   = makePng(20, 20, [220, 30, 30]);
    $pngBlue  = makePng(20, 20, [30, 30, 220]);
    $pngGreen = makePng(20, 20, [30, 180, 30]);
    $pngYel   = makePng(20, 20, [230, 200, 20]);
    $pngPurp  = makePng(20, 20, [150, 40, 180]);
    $pngBig   = makePng(2400, 1200, [10, 120, 160]);
    $webpImg  = function_exists('imagewebp') ? makeWebp(30, 30, [90, 90, 90]) : makePng(30, 30, [90, 90, 90]);
    $bmpImg   = function_exists('imagebmp') ? makeBmp(24, 24, [120, 80, 40]) : makePng(24, 24, [120, 80, 40]);

    $relsXml = <<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">
  <Relationship Id="rIdInline" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/image" Target="/word/media/inline_red.png"/>
  <Relationship Id="rIdAnchor" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/image" Target="media/anchor_blue.png"/>
  <Relationship Id="rIdWebp" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/image" Target="media/Pic_Webp.WEBP"/>
  <Relationship Id="rIdFallbackPng" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/image" Target="media/fallback_green.png"/>
  <Relationship Id="rIdChoiceSvg" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/image" Target="media/choice_vector.svg"/>
  <Relationship Id="rIdVml" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/image" Target="media/vml_yellow.png"/>
  <Relationship Id="rIdOlePreview" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/image" Target="media/ole_purple.png"/>
  <Relationship Id="rIdBig" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/image" Target="media/big_banner.png"/>
  <Relationship Id="rIdBmp" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/image" Target="media/legacy.bmp"/>
  <Relationship Id="rIdEmf" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/image" Target="media/old_diagram.emf"/>
  <Relationship Id="rIdFakePhp" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/image" Target="media/fake.png"/>
  <Relationship Id="rIdExternal" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/image" Target="http://127.0.0.1:9/ssrf.png" TargetMode="External"/>
  <Relationship Id="rIdTraversal" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/image" Target="../../../etc/passwd"/>
</Relationships>
XML;

    $docXml = <<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<w:document
  xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"
  xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"
  xmlns:wp="http://schemas.openxmlformats.org/drawingml/2006/wordprocessingDrawing"
  xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main"
  xmlns:pic="http://schemas.openxmlformats.org/drawingml/2006/picture"
  xmlns:mc="http://schemas.openxmlformats.org/markup-compatibility/2006"
  xmlns:v="urn:schemas-microsoft-com:vml"
  xmlns:o="urn:schemas-microsoft-com:office:office"
  xmlns:wpg="http://schemas.microsoft.com/office/word/2010/wordprocessingGroup"
  xmlns:wps="http://schemas.microsoft.com/office/word/2010/wordprocessingShape"
  xmlns:asvg="http://schemas.microsoft.com/office/drawing/2016/SVG/main">
  <w:body>
    <!-- Soal 1: Inline (leading slash rel) + Anchored + WebP (case-insensitive) + opsi bergambar BMP -->
    <w:p>
      <w:r><w:t>1. Perhatikan gambar berikut:</w:t></w:r>
      <w:r><w:drawing><wp:inline><a:graphic><a:graphicData><pic:pic><pic:blipFill><a:blip r:embed="rIdInline"><a:extLst><a:ext><asvg:svgBlip r:embed="rIdChoiceSvg"/></a:ext></a:extLst></a:blip></pic:blipFill></pic:pic></a:graphicData></a:graphic></wp:inline></w:drawing></w:r>
      <w:r><w:drawing><wp:anchor><a:graphic><a:graphicData><pic:pic><pic:blipFill><a:blip r:embed="rIdAnchor"/></pic:blipFill></pic:pic></a:graphicData></a:graphic></wp:anchor></w:drawing></w:r>
    </w:p>
    <w:p>
      <w:r><w:t>*A. </w:t></w:r>
      <w:r><w:drawing><wp:inline><a:graphic><a:graphicData><pic:pic><pic:blipFill><a:blip r:embed="rIdWebp"/></pic:blipFill></pic:pic></a:graphicData></a:graphic></wp:inline></w:drawing></w:r>
    </w:p>
    <w:p>
      <w:r><w:t>B. </w:t></w:r>
      <w:r><w:drawing><wp:inline><a:graphic><a:graphicData><pic:pic><pic:blipFill><a:blip r:embed="rIdBmp"/></pic:blipFill></pic:pic></a:graphicData></a:graphic></wp:inline></w:drawing></w:r>
    </w:p>

    <!-- Soal 2: AlternateContent (Choice SVG ditolak -> jatuh ke Fallback PNG) + VML w:pict + OLE w:object preview -->
    <w:sdt>
      <w:sdtContent>
        <w:p>
          <w:r><w:t>2. Soal di dalam Content Control dengan AlternateContent, VML, dan OLE:</w:t></w:r>
          <w:r>
            <mc:AlternateContent>
              <mc:Choice Requires="wps">
                <w:drawing><wp:inline><a:graphic><a:graphicData><pic:pic><pic:blipFill><a:blip r:embed="rIdChoiceSvg"/></pic:blipFill></pic:pic></a:graphicData></a:graphic></wp:inline></w:drawing>
              </mc:Choice>
              <mc:Fallback>
                <w:pict><v:shape><v:imagedata r:id="rIdFallbackPng"/></v:shape></w:pict>
              </mc:Fallback>
            </mc:AlternateContent>
          </w:r>
          <w:r><w:pict><v:rect><v:fill o:relid="rIdVml"/></v:rect></w:pict></w:r>
          <w:r><w:object><v:shape><v:imagedata r:id="rIdOlePreview"/></v:shape><o:OLEObject Type="Embed"/></w:object></w:r>
        </w:p>
        <w:p><w:r><w:t>*A. Opsi Satu</w:t></w:r></w:p>
        <w:p><w:r><w:t>B. Opsi Dua</w:t></w:r></w:p>
      </w:sdtContent>
    </w:sdt>

    <!-- Soal 3: Gambar besar (>1920px auto-resize) + gambar EMF/SVG/fake PHP/external/traversal yang menghasilkan warning tanpa crash -->
    <w:p>
      <w:r><w:t>3. Soal dengan gambar besar dan beberapa media tidak didukung:</w:t></w:r>
      <w:r><w:drawing><wp:inline><a:graphic><a:graphicData><pic:pic><pic:blipFill><a:blip r:embed="rIdBig"/></pic:blipFill></pic:pic></a:graphicData></a:graphic></wp:inline></w:drawing></w:r>
      <w:r><w:drawing><wp:inline><a:graphic><a:graphicData><pic:pic><pic:blipFill><a:blip r:embed="rIdEmf"/></pic:blipFill></pic:pic></a:graphicData></a:graphic></wp:inline></w:drawing></w:r>
      <w:r><w:drawing><wp:inline><a:graphic><a:graphicData><pic:pic><pic:blipFill><a:blip r:embed="rIdFakePhp"/></pic:blipFill></pic:pic></a:graphicData></a:graphic></wp:inline></w:drawing></w:r>
      <w:r><w:pict><v:shape><v:imagedata r:id="rIdExternal"/></v:shape></w:pict></w:r>
      <w:r><w:pict><v:shape><v:imagedata r:id="rIdTraversal"/></v:shape></w:pict></w:r>
    </w:p>
    <w:p><w:r><w:t>*A. Tetap Masuk</w:t></w:r></w:p>
    <w:p><w:r><w:t>B. Tidak Crash</w:t></w:r></w:p>
  </w:body>
</w:document>
XML;

    $complexDocx = buildRawDocx([
        'word/document.xml'            => $docXml,
        'word/_rels/document.xml.rels' => $relsXml,
        'word/media/inline_red.png'    => $pngRed,
        'word/media/anchor_blue.png'   => $pngBlue,
        'word/media/pic_webp.webp'     => $webpImg,
        'word/media/fallback_green.png'=> $pngGreen,
        'word/media/choice_vector.svg' => '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>',
        'word/media/vml_yellow.png'    => $pngYel,
        'word/media/ole_purple.png'    => $pngPurp,
        'word/media/big_banner.png'    => $pngBig,
        'word/media/legacy.bmp'        => $bmpImg,
        'word/media/old_diagram.emf'   => "\x01\x00\x00\x00EMF_BINARY_STUB",
        'word/media/fake.png'          => '<?php echo "not a png"; ?>',
    ]);
    $tmpFiles[] = $complexDocx;

    $uploadDir = sys_get_temp_dir() . '/cbt_hardening_img_' . bin2hex(random_bytes(5)) . '/';
    $tmpDirs[] = $uploadDir;

    $extractor = new WordBlockExtractor($uploadDir);
    $blocks = $extractor->extractFromDocx($complexDocx);
    $parser = new WordQuestionParser();
    $questions = $parser->parse($blocks);

    check(count($questions) === 3, 'Ketiga soal dari dokumen OOXML kompleks berhasil terbaca tanpa crash');

    $q1Imgs = preg_match_all('/<img\b[^>]*src="\/uploads\/questions\/wi_[a-f0-9]{64}\.(?:png|jpg|gif|webp)"/', $questions[0]['question']);
    check($q1Imgs === 2, 'Soal 1 mengekstrak 2 gambar (inline leading-slash + anchored) dengan nama content-addressed aman');

    $optAImg = preg_match('/<img\b[^>]*src="\/uploads\/questions\/wi_[a-f0-9]{64}\.(?:webp|png)"/', $questions[0]['options']['A'] ?? '') === 1;
    $optBImg = preg_match('/<img\b[^>]*src="\/uploads\/questions\/wi_[a-f0-9]{64}\.png"/', $questions[0]['options']['B'] ?? '') === 1;
    check($optAImg, 'Opsi A mengekstrak gambar WebP (case-insensitive zip entry)');
    check($optBImg, 'Opsi B mengonversi gambar BMP ke PNG');

    $q2Imgs = preg_match_all('/<img\b[^>]*src="\/uploads\/questions\/wi_[a-f0-9]{64}\.png"/', $questions[1]['question']);
    check($q2Imgs === 3, 'Soal 2 di dalam w:sdt mengekstrak AlternateContent Fallback PNG + VML o:relid + OLE w:object preview (3 gambar)');
    check(($questions[1]['image_warnings'] ?? []) === [], 'AlternateContent yang berhasil jatuh ke Fallback PNG tidak memicu warning palsu');

    $q3Imgs = preg_match_all('/<img\b[^>]*src="\/uploads\/questions\/wi_[a-f0-9]{64}\.png"/', $questions[2]['question']);
    check($q3Imgs === 1, 'Soal 3 hanya mengekstrak gambar valid (big_banner), menolak EMF/PHP palsu/external/traversal');
    check(count($questions[2]['image_warnings'] ?? []) === 4, 'Soal 3 merekam 4 peringatan gambar (EMF, fake PHP, external SSRF, path traversal)');

    // Cek nol base64 di seluruh hasil
    $allHtml = '';
    foreach ($questions as $q) {
        $allHtml .= $q['question'] . implode('', $q['options']);
    }
    check(stripos($allHtml, 'data:image/') === false, 'Tidak ada satu pun string data:image/ (nol base64)');

    // Flush & cek dimensi gambar big_banner yang di-resize + uji anti-traversal di flushImages
    $written = $extractor->flushImages();
    check(count($written) === 8, 'flushImages menulis tepat 8 berkas gambar unik valid ke disk');
    preg_match('/src="\/uploads\/questions\/([^"]+)"/', $questions[2]['question'], $mBig);
    $bigPath = realpath($uploadDir) . DIRECTORY_SEPARATOR . ($mBig[1] ?? '');
    $bigInfo = is_file($bigPath) ? getimagesize($bigPath) : false;
    check($bigInfo !== false && $bigInfo[0] === 1920 && $bigInfo[1] === 960, 'Gambar 2400x1200 otomatis di-resize proporsional ke 1920x960');

    // Uji non-destructive flush: mengulang ekstraksi gambar yang sama mengembalikan [] agar rollback tidak menghapus file lama
    $extractor2 = new WordBlockExtractor($uploadDir);
    $extractor2->extractFromDocx($complexDocx);
    $writtenAgain = $extractor2->flushImages();
    check($writtenAgain === [], 'flushImages mengembalikan [] untuk berkas yang sudah ada (rollback aman tidak menghapus gambar lama)');

    // -------------------------------------------------------------------------
    // 3. Integrasi Database MariaDB: Deduplikasi Komposit & Fix insertChunk()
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
        $prefix = 'hardening_word_' . bin2hex(random_bytes(6));
        $createdPublicImages = [];

        try {
            $db->table('users')->insert([
                'username'  => $prefix,
                'password'  => password_hash('fixture-only', PASSWORD_BCRYPT, ['cost' => 4]),
                'firstname' => 'Fixture',
                'role'      => 'admin',
                'is_active' => 1,
            ]);
            $owner = (int) $db->insertID();

            // Dokumen A: 2 soal dengan teks prompt PERSIS SAMA ("Pilihlah opsi dibawah ini") tetapi opsi berbeda,
            // + 2 soal dengan teks prompt SAMA + opsi SAMA tetapi gambar berbeda,
            // + 1 soal dengan gambar EMF (warning tapi tetap masuk).
            $relsA = <<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">
  <Relationship Id="rIdRed" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/image" Target="media/red.png"/>
  <Relationship Id="rIdBlue" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/image" Target="media/blue.png"/>
  <Relationship Id="rIdEmf" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/image" Target="media/bad.emf"/>
</Relationships>
XML;
            $docA = <<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"
  xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"
  xmlns:wp="http://schemas.openxmlformats.org/drawingml/2006/wordprocessingDrawing"
  xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main"
  xmlns:pic="http://schemas.openxmlformats.org/drawingml/2006/picture">
  <w:body>
    <w:p><w:r><w:t>1. Pilihlah opsi dibawah ini</w:t></w:r></w:p>
    <w:p><w:r><w:t>*A. Kucing</w:t></w:r></w:p>
    <w:p><w:r><w:t>B. Anjing</w:t></w:r></w:p>

    <w:p><w:r><w:t>2. Pilihlah opsi dibawah ini</w:t></w:r></w:p>
    <w:p><w:r><w:t>A. Meja</w:t></w:r></w:p>
    <w:p><w:r><w:t>*B. Kursi</w:t></w:r></w:p>

    <w:p>
      <w:r><w:t>3. Perhatikan gambar berikut!</w:t></w:r>
      <w:r><w:drawing><wp:inline><a:graphic><a:graphicData><pic:pic><pic:blipFill><a:blip r:embed="rIdRed"/></pic:blipFill></pic:pic></a:graphicData></a:graphic></wp:inline></w:drawing></w:r>
    </w:p>
    <w:p><w:r><w:t>*A. Benar</w:t></w:r></w:p>
    <w:p><w:r><w:t>B. Salah</w:t></w:r></w:p>

    <w:p>
      <w:r><w:t>4. Perhatikan gambar berikut!</w:t></w:r>
      <w:r><w:drawing><wp:inline><a:graphic><a:graphicData><pic:pic><pic:blipFill><a:blip r:embed="rIdBlue"/></pic:blipFill></pic:pic></a:graphicData></a:graphic></wp:inline></w:drawing></w:r>
    </w:p>
    <w:p><w:r><w:t>*A. Benar</w:t></w:r></w:p>
    <w:p><w:r><w:t>B. Salah</w:t></w:r></w:p>

    <w:p>
      <w:r><w:t>5. Soal dengan gambar EMF tidak didukung</w:t></w:r>
      <w:r><w:drawing><wp:inline><a:graphic><a:graphicData><pic:pic><pic:blipFill><a:blip r:embed="rIdEmf"/></pic:blipFill></pic:pic></a:graphicData></a:graphic></wp:inline></w:drawing></w:r>
    </w:p>
    <w:p><w:r><w:t>*A. Ya</w:t></w:r></w:p>
    <w:p><w:r><w:t>B. Tidak</w:t></w:r></w:p>
  </w:body>
</w:document>
XML;
            $docxA = buildRawDocx([
                'word/document.xml'            => $docA,
                'word/_rels/document.xml.rels' => $relsA,
                'word/media/red.png'           => $pngRed,
                'word/media/blue.png'          => $pngBlue,
                'word/media/bad.emf'           => "\x01\x00\x00\x00EMF_STUB",
            ]);
            $tmpFiles[] = $docxA;

            $importer = new WordImporter();
            $jobA = [
                'source'   => $docxA,
                'owner'    => $owner,
                'progress' => [],
                'options'  => [
                    'module_id'       => 'new',
                    'new_module_name' => $prefix,
                    'subject_name'    => $prefix,
                    'font_size'       => '',
                ],
            ];
            $resA = $importer->process($jobA, function (array $p) use (&$createdPublicImages): void {
                if (!empty($p['_word_receipt']['images'])) {
                    $createdPublicImages = array_merge($createdPublicImages, $p['_word_receipt']['images']);
                }
            });

            check(($resA['status'] ?? null) === 'success', 'Impor Dokumen A ke MariaDB sukses');
            check(($resA['summary']['masuk'] ?? null) === 5 && ($resA['summary']['duplikat'] ?? null) === 0, 'Semua 5 soal masuk (2 prompt identik opsi beda + 2 prompt identik gambar beda + 1 warning EMF)');
            check(count($resA['warnings'] ?? []) === 1 && str_contains($resA['warnings'][0]['alasan'][0] ?? '', 'EMF/WMF'), 'Ringkasan impor menyertakan peringatan EMF untuk soal #5');

            $subject = $db->table('subjects')->where('name', $prefix)->get()->getRow();
            $storedQ = $db->table('questions')->where('subject_id', $subject->id)->orderBy('id', 'ASC')->get()->getResult();
            check(count($storedQ) === 5, 'Tersimpan 5 baris soal di tabel questions');

            // Verifikasi FIX insertChunk(): Soal 1 & Soal 2 punya description identik,
            // masing-masing HARUS memiliki 2 opsi miliknya sendiri (tidak kosong & tidak tercampur 4 opsi!)
            $ans1 = $db->table('answers')->where('question_id', $storedQ[0]->id)->orderBy('position', 'ASC')->get()->getResult();
            $ans2 = $db->table('answers')->where('question_id', $storedQ[1]->id)->orderBy('position', 'ASC')->get()->getResult();
            check(
                count($ans1) === 2 && $ans1[0]->description === 'Kucing' && (int) $ans1[0]->is_correct === 1 && $ans1[1]->description === 'Anjing',
                'Soal #1 ("Pilihlah opsi dibawah ini") terikat ke opsi Kucing(*)/Anjing miliknya sendiri'
            );
            check(
                count($ans2) === 2 && $ans2[0]->description === 'Meja' && $ans2[1]->description === 'Kursi' && (int) $ans2[1]->is_correct === 1,
                'Soal #2 ("Pilihlah opsi dibawah ini") terikat ke opsi Meja/Kursi(*) miliknya sendiri'
            );
            check(
                stripos($storedQ[2]->description, '/uploads/questions/wi_') !== false && stripos($storedQ[2]->description, 'data:image/') === false,
                'Soal #3 menyimpan path /uploads/questions/wi_... tanpa base64'
            );

            // Dokumen B ke subjek yang SAMA:
            // - Soal 1 identik dengan Soal #1 di DB -> DUPLIKAT
            // - Soal 2 prompt SAMA ("Pilihlah opsi dibawah ini") tapi opsi BARU (Mangga/Jeruk) -> MASUK!
            $docB = <<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main">
  <w:body>
    <w:p><w:r><w:t>1. Pilihlah opsi dibawah ini</w:t></w:r></w:p>
    <w:p><w:r><w:t>*A. Kucing</w:t></w:r></w:p>
    <w:p><w:r><w:t>B. Anjing</w:t></w:r></w:p>

    <w:p><w:r><w:t>2. Pilihlah opsi dibawah ini</w:t></w:r></w:p>
    <w:p><w:r><w:t>A. Mangga</w:t></w:r></w:p>
    <w:p><w:r><w:t>*B. Jeruk</w:t></w:r></w:p>
  </w:body>
</w:document>
XML;
            $docxB = buildRawDocx(['word/document.xml' => $docB]);
            $tmpFiles[] = $docxB;
            $jobB = $jobA;
            $jobB['source'] = $docxB;
            $resB = $importer->process($jobB, static function (): void {});
            check(
                ($resB['summary']['masuk'] ?? null) === 1 && ($resB['summary']['duplikat'] ?? null) === 1,
                'Impor kedua ke subjek sama: soal identik jadi duplikat, soal ber-prompt sama dengan opsi baru tetap masuk'
            );
        } finally {
            $db->transRollback();
            foreach (array_unique($createdPublicImages) as $imgFile) {
                if (is_file($imgFile)) {
                    @unlink($imgFile);
                }
            }
        }

        check(
            $db->table('users')->where('username', $prefix)->countAllResults() === 0
            && $db->table('subjects')->where('name', $prefix)->countAllResults() === 0,
            'Seluruh fixture database MariaDB bersih lewat rollback'
        );
    }
} finally {
    foreach ($tmpFiles as $f) {
        if (is_file($f)) {
            @unlink($f);
        }
    }
    foreach ($tmpDirs as $d) {
        if (is_dir($d)) {
            foreach (glob($d . '*') ?: [] as $f) {
                if (is_file($f)) {
                    @unlink($f);
                }
            }
            @rmdir($d);
        }
    }
}

echo PHP_EOL . "Total checks: {$checks}, Failures: {$failures}" . PHP_EOL;
exit($failures === 0 ? 0 : 1);
