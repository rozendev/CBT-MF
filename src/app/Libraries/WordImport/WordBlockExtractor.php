<?php

namespace App\Libraries\WordImport;

use App\Libraries\WordImport\RichContent\DocxTableSpanHelper;
use App\Libraries\WordImport\RichContent\MathTokenVault;
use App\Libraries\WordImport\RichContent\OmmlConversionResult;
use App\Libraries\WordImport\RichContent\OmmlMathConverter;
use App\Libraries\WordImport\RichContent\RichContentState;
use PhpOffice\PhpWord\Element\Image;
use PhpOffice\PhpWord\Element\ListItem;
use PhpOffice\PhpWord\Element\ListItemRun;
use PhpOffice\PhpWord\Element\Table;
use PhpOffice\PhpWord\Element\TextBreak;
use PhpOffice\PhpWord\PhpWord;

/**
 * Membaca dokumen Word (.docx) menjadi array blok terstruktur (paragraf/tabel)
 * yang siap dibaca WordQuestionParser.
 *
 * Jalur utama membaca OOXML langsung dari arsip ZIP (word/document.xml,
 * word/_rels/document.xml.rels, word/numbering.xml, word/styles.xml) agar
 * seluruh bentuk gambar Word modern/lama (inline, anchored, AlternateContent,
 * VML w:pict, preview w:object, grouped shapes, textbox, WebP/BMP) terekstrak
 * konsisten tanpa bergantung pada batas & celah reader PhpWord.
 *
 * Lihat docs/superpowers/specs/2026-08-17-humane-word-import-format-design.md
 * untuk aturan format lengkapnya.
 */
class WordBlockExtractor
{
    private const W_NS    = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';
    private const R_NS    = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
    private const REL_NS  = 'http://schemas.openxmlformats.org/package/2006/relationships';
    private const WP_NS   = 'http://schemas.openxmlformats.org/drawingml/2006/wordprocessingDrawing';
    private const A_NS    = 'http://schemas.openxmlformats.org/drawingml/2006/main';
    private const PIC_NS  = 'http://schemas.openxmlformats.org/drawingml/2006/picture';
    private const MC_NS   = 'http://schemas.openxmlformats.org/markup-compatibility/2006';
    private const V_NS    = 'urn:schemas-microsoft-com:vml';
    private const O_NS    = 'urn:schemas-microsoft-com:office:office';
    private const M_NS    = 'http://schemas.openxmlformats.org/officeDocument/2006/math';
    private const WPS_NS  = 'http://schemas.microsoft.com/office/word/2010/wordprocessingShape';
    private const WPG_NS  = 'http://schemas.microsoft.com/office/word/2010/wordprocessingGroup';

    /** Batas ukuran satu bagian XML di dalam .docx (16 MiB). */
    private const MAX_XML_BYTES = 16 * 1024 * 1024;

    /** Batas ukuran mentah satu file gambar di dalam .docx (8 MiB). */
    private const MAX_IMAGE_BYTES = 8 * 1024 * 1024;

    /** Batas jumlah gambar yang boleh diproses dari satu dokumen. */
    private const MAX_IMAGES_PER_DOC = 500;

    /** Batas dimensi piksel sebelum decode GD (anti decompression / pixel bomb). */
    private const MAX_IMAGE_PIXELS_SIDE = 8000;
    private const MAX_IMAGE_TOTAL_PIXELS = 36_000_000;

    /** Dimensi maksimum gambar hasil simpan (selaras QuestionController::uploadImage). */
    private const MAX_STORED_DIMENSION = 1920;

    /** Pola nama berkas hasil ekstraksi yang sah (content-addressed, bebas traversal). */
    public const SAFE_FILENAME_RE = '/^wi_[a-f0-9]{64}\.(png|jpg|gif|webp)$/';

    /** Peta MIME terverifikasi => [IMAGETYPE_*, ekstensi akhir]. */
    private const ALLOWED_MIME_MAP = [
        'image/png'     => [IMAGETYPE_PNG, 'png'],
        'image/jpeg'    => [IMAGETYPE_JPEG, 'jpg'],
        'image/gif'     => [IMAGETYPE_GIF, 'gif'],
        'image/webp'    => [IMAGETYPE_WEBP, 'webp'],
        'image/bmp'     => [IMAGETYPE_BMP, 'bmp'],
        'image/x-ms-bmp'=> [IMAGETYPE_BMP, 'bmp'],
        'image/x-bmp'   => [IMAGETYPE_BMP, 'bmp'],
    ];

    private string $uploadDir;
    private string $uploadUrlPrefix;

    /**
     * Peta numId => [ilvl => 'letter'|'number'|'bullet'], dibaca dari
     * word/numbering.xml.
     *
     * @var array<int, array<int, string>>
     */
    private array $listFormats = [];

    /**
     * Peta styleId => ['numId' => int, 'ilvl' => int], dibaca dari word/styles.xml.
     *
     * @var array<string, array{numId: int, ilvl: int}>
     */
    private array $styleListProps = [];

    /**
     * Relasi milik dokumen utama: rId => ['external' => bool, 'target' => ?string, 'raw_target' => string].
     *
     * @var array<string, array{external: bool, target: ?string, raw_target: string}>
     */
    private array $documentRels = [];

    /**
     * Peta huruf-kecil nama entry ZIP => nama entry ZIP asli (toleran casing Windows).
     *
     * @var array<string, string>
     */
    private array $zipEntryMap = [];

    /**
     * Cache per-ekstraksi untuk relasi media: zipEntryName => ['tag' => ?string, 'warning' => ?string].
     *
     * @var array<string, array{tag: ?string, warning: ?string}>
     */
    private array $extractedEntryCache = [];

    /**
     * Gambar yang sudah ditandai di HTML tapi belum ditulis ke disk:
     * nama file aman => data biner final.
     *
     * @var array<string, string>
     */
    private array $pendingImages = [];

    /**
     * Daftar seluruh peringatan gambar pada ekstraksi terakhir.
     *
     * @var string[]
     */
    private array $imageWarnings = [];

    /** Jumlah gambar yang sudah diproses pada ekstraksi berjalan. */
    private int $processedImageCount = 0;

    private RichContentState $richContentState;
    private OmmlMathConverter $mathConverter;
    private DocxTableSpanHelper $tableSpanHelper;
    private MathTokenVault $activeVault;

    /** @var array<int, array<string, mixed>> Diagnostik fail-closed (mis. E011 OMML). */
    private array $richDiagnostics = [];

    private int $paragraphCursor = 0;
    private bool $circuitDiagnosticRecorded = false;
    private ?\Closure $heartbeat = null;

    public function __construct(
        ?string $uploadDir = null,
        string $uploadUrlPrefix = '/uploads/questions/',
        ?OmmlMathConverter $mathConverter = null,
        ?DocxTableSpanHelper $tableSpanHelper = null
    ) {
        $dir = $uploadDir ?? (defined('FCPATH') ? FCPATH . 'uploads/questions/' : sys_get_temp_dir() . '/uploads/questions/');
        $this->uploadDir = rtrim($dir, "/\\") . DIRECTORY_SEPARATOR;
        $this->uploadUrlPrefix = '/' . trim($uploadUrlPrefix, '/') . '/';

        $sharedState = $mathConverter?->state() ?? new RichContentState();
        $this->richContentState = $sharedState;
        $this->mathConverter    = $mathConverter ?? new OmmlMathConverter($sharedState);
        $this->tableSpanHelper  = $tableSpanHelper ?? new DocxTableSpanHelper($sharedState);
        $this->activeVault      = new MathTokenVault();
    }

    /**
     * Peringatan gambar yang terkumpul selama panggilan extract()/extractFromDocx() terakhir.
     *
     * @return string[]
     */
    public function getImageWarnings(): array
    {
        return $this->imageWarnings;
    }

    /**
     * Diagnostik terstruktur (mis. E011 kegagalan konversi OMML) pada ekstraksi terakhir.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getDiagnostics(): array
    {
        return $this->richDiagnostics;
    }

    public function getRichContentState(): RichContentState
    {
        return $this->richContentState;
    }

    /**
     * Mengekstrak blok langsung dari file .docx tanpa melalui PhpWord\Reader.
     * Ini jalur utama WordImporter agar seluruh gambar dan struktur OOXML
     * terbaca konsisten serta terlindungi dari SSRF, XXE, dan Zip Slip.
     *
     * Bila `$deferredVault` diberikan (oleh `WordImporter`), token rumus
     * dipertahankan berbentuk placeholder bernonce selama `WordQuestionParser`
     * lalu di-resolve kontekstual per slot sesudahnya. Bila `null` (pemanggil
     * langsung), token langsung di-resolve ke `<math>` pada blok yang dikembalikan.
     *
     * @return array<int, array<string, mixed>>
     *
     * @throws WordImportException jika arsip .docx atau XML utamanya rusak/tidak valid
     */
    public function extractFromDocx(string $docxPath, ?MathTokenVault $deferredVault = null, ?callable $heartbeat = null): array
    {
        $this->resetState();
        $this->heartbeat = $heartbeat !== null ? \Closure::fromCallable($heartbeat) : null;
        if ($deferredVault !== null) {
            $deferredVault->reset();
            $this->activeVault = $deferredVault;
        } else {
            $this->activeVault = new MathTokenVault();
        }

        $zip = new \ZipArchive();
        if ($zip->open($docxPath) !== true) {
            throw new WordImportException('File Word rusak atau bukan arsip .docx yang valid.');
        }

        try {
            $this->indexZipEntries($zip);

            $docEntry = $this->resolveDocumentEntry($zip);
            $docDir = dirname($docEntry);
            if ($docDir === '.') {
                $docDir = '';
            }

            $relsEntry = ($docDir !== '' ? $docDir . '/' : '') . '_rels/' . basename($docEntry) . '.rels';
            $this->documentRels = $this->readRelationships($zip, $relsEntry, $docDir);

            $numberingEntry = $this->resolvePartEntry($docDir, 'numbering', 'word/numbering.xml');
            $this->listFormats = $this->readListFormatsFromZip($zip, $numberingEntry);

            $stylesEntry = $this->resolvePartEntry($docDir, 'styles', 'word/styles.xml');
            $this->styleListProps = $this->readStyleListPropsFromZip($zip, $stylesEntry);

            $docXml = $this->readZipEntryBounded($zip, $docEntry, self::MAX_XML_BYTES);
            if ($docXml === null || $docXml === '') {
                throw new WordImportException('Isi dokumen Word (document.xml) tidak ditemukan atau terlalu besar.');
            }

            $dom = $this->loadXmlSafely($docXml);
            if ($dom === null) {
                throw new WordImportException('Struktur XML dokumen Word tidak valid atau ditolak demi keamanan.');
            }

            $xpath = $this->createXPath($dom);
            $body = $xpath->query('/w:document/w:body')->item(0);
            if (!$body instanceof \DOMElement) {
                throw new WordImportException('Bagian isi dokumen Word (w:body) tidak ditemukan.');
            }

            $blocks = $this->extractContainerNodes($body, $xpath, $zip);
            return $deferredVault !== null ? $blocks : $this->activeVault->resolveBlocks($blocks);
        } finally {
            $zip->close();
        }
    }

    /**
     * Ekstrak blok dari objek PhpWord (kompatibilitas pemanggil lama).
     * Bila $docxPath tersedia dan valid, otomatis memakai jalur OOXML langsung
     * (extractFromDocx) agar mendapat penanganan gambar & keamanan penuh.
     *
     * @param ?string $docxPath Path file .docx sumbernya.
     *
     * @return array<int, array<string, mixed>>
     */
    public function extract(PhpWord $phpWord, ?string $docxPath = null): array
    {
        if ($docxPath !== null && is_file($docxPath)) {
            return $this->extractFromDocx($docxPath);
        }

        $this->resetState();

        $blocks = [];
        foreach ($phpWord->getSections() as $section) {
            foreach ($section->getElements() as $element) {
                $blocks = array_merge($blocks, $this->processPhpWordElement($element));
            }
        }
        return $blocks;
    }

    private function resetState(): void
    {
        $this->listFormats = [];
        $this->styleListProps = [];
        $this->documentRels = [];
        $this->zipEntryMap = [];
        $this->extractedEntryCache = [];
        $this->pendingImages = [];
        $this->imageWarnings = [];
        $this->processedImageCount = 0;
        $this->richDiagnostics = [];
        $this->paragraphCursor = 0;
        $this->circuitDiagnosticRecorded = false;
        $this->richContentState->resetDocumentCircuit();
    }

    // -------------------------------------------------------------------------
    // OOXML Direct Extraction
    // -------------------------------------------------------------------------

    private function indexZipEntries(\ZipArchive $zip): void
    {
        $this->zipEntryMap = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = $zip->getNameIndex($i);
            if (!is_string($name) || $name === '' || str_ends_with($name, '/')) {
                continue;
            }
            if (!$this->isSafeZipEntryName($name)) {
                continue;
            }
            $this->zipEntryMap[strtolower($name)] = $name;
        }
    }

    private function isSafeZipEntryName(string $name): bool
    {
        if ($name === '' || str_contains($name, "\0") || str_contains($name, '\\')) {
            return false;
        }
        if (str_starts_with($name, '/') || preg_match('/^[a-zA-Z]:/', $name) === 1) {
            return false;
        }
        return !in_array('..', explode('/', $name), true);
    }

    private function resolveDocumentEntry(\ZipArchive $zip): string
    {
        $rootRels = $this->readRelationships($zip, '_rels/.rels', '');
        foreach ($rootRels as $rel) {
            if (!$rel['external'] && $rel['target'] !== null
                && str_ends_with($rel['type'] ?? '', '/officeDocument')) {
                return $rel['target'];
            }
        }
        return 'word/document.xml';
    }

    private function resolvePartEntry(string $docDir, string $relSuffix, string $default): string
    {
        foreach ($this->documentRels as $rel) {
            if (!$rel['external'] && $rel['target'] !== null
                && str_ends_with($rel['type'] ?? '', '/' . $relSuffix)) {
                return $rel['target'];
            }
        }
        return $default;
    }

    /**
     * Membaca entry ZIP secara streaming dengan batas byte ketat (anti zip bomb
     * meskipun header ukuran di arsip dipalsukan).
     */
    private function readZipEntryBounded(\ZipArchive $zip, string $entryName, int $maxBytes): ?string
    {
        $normalized = $this->resolveZipTarget('', $entryName);
        if ($normalized === null) {
            return null;
        }

        $actualName = $this->zipEntryMap[strtolower($normalized)] ?? null;
        if ($actualName === null) {
            return null;
        }

        $stream = $zip->getStream($actualName);
        if (!is_resource($stream)) {
            return null;
        }

        $buffer = '';
        $total = 0;
        try {
            while (!feof($stream)) {
                $chunk = fread($stream, 65536);
                if ($chunk === false) {
                    return null;
                }
                if ($chunk === '') {
                    continue;
                }
                $total += strlen($chunk);
                if ($total > $maxBytes) {
                    return null;
                }
                $buffer .= $chunk;
            }
        } finally {
            fclose($stream);
        }

        return $buffer;
    }

    /**
     * Resolusi path target relasi OOXML menjadi nama entry internal ZIP.
     * Menolak traversal keluar root ZIP, null byte, backslash, dan skema URI.
     */
    public static function resolveZipTarget(string $baseDir, string $target): ?string
    {
        $target = trim($target);
        if ($target === '' || str_contains($target, "\0") || str_contains($target, '\\')) {
            return null;
        }

        // Buang fragment/query bila ada.
        $target = preg_split('/[#?]/', $target, 2)[0] ?? '';
        $decoded = rawurldecode($target);
        if ($decoded === '' || str_contains($decoded, "\0") || str_contains($decoded, '\\')) {
            return null;
        }

        // Tolak skema URI (http:, https:, file:, php:, zip:, data:, dll.) dan drive letter.
        if (preg_match('/^[a-zA-Z][a-zA-Z0-9+.-]*:/', $decoded) === 1) {
            return null;
        }

        if (str_starts_with($decoded, '/')) {
            $combined = ltrim($decoded, '/');
        } else {
            $base = trim($baseDir, '/');
            $combined = $base === '' ? $decoded : $base . '/' . $decoded;
        }

        $stack = [];
        foreach (explode('/', $combined) as $segment) {
            if ($segment === '' || $segment === '.') {
                continue;
            }
            if ($segment === '..') {
                if ($stack === []) {
                    // Mencoba keluar dari root arsip -> path traversal!
                    return null;
                }
                array_pop($stack);
                continue;
            }
            $stack[] = $segment;
        }

        return $stack === [] ? null : implode('/', $stack);
    }

    private function loadXmlSafely(string $xml): ?\DOMDocument
    {
        if ($xml === '' || preg_match('/<!DOCTYPE\b|<!ENTITY\b/i', $xml) === 1) {
            return null;
        }

        $prevUseErrors = libxml_use_internal_errors(true);
        try {
            $dom = new \DOMDocument();
            $dom->resolveExternals = false;
            $dom->substituteEntities = false;
            $ok = $dom->loadXML($xml, LIBXML_NONET | LIBXML_COMPACT | LIBXML_PARSEHUGE);
            return $ok ? $dom : null;
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($prevUseErrors);
        }
    }

    private function createXPath(\DOMDocument $dom): \DOMXPath
    {
        $xpath = new \DOMXPath($dom);
        $xpath->registerNamespace('w', self::W_NS);
        $xpath->registerNamespace('r', self::R_NS);
        $xpath->registerNamespace('rel', self::REL_NS);
        $xpath->registerNamespace('wp', self::WP_NS);
        $xpath->registerNamespace('a', self::A_NS);
        $xpath->registerNamespace('pic', self::PIC_NS);
        $xpath->registerNamespace('mc', self::MC_NS);
        $xpath->registerNamespace('v', self::V_NS);
        $xpath->registerNamespace('o', self::O_NS);
        $xpath->registerNamespace('m', self::M_NS);
        $xpath->registerNamespace('wps', self::WPS_NS);
        $xpath->registerNamespace('wpg', self::WPG_NS);
        return $xpath;
    }

    /**
     * @return array<string, array{external: bool, target: ?string, raw_target: string, type: string}>
     */
    private function readRelationships(\ZipArchive $zip, string $relsEntry, string $baseDir): array
    {
        $xml = $this->readZipEntryBounded($zip, $relsEntry, self::MAX_XML_BYTES);
        if ($xml === null || $xml === '') {
            return [];
        }

        $dom = $this->loadXmlSafely($xml);
        if ($dom === null) {
            return [];
        }

        $rels = [];
        foreach ($dom->getElementsByTagName('*') as $node) {
            if ($node->localName !== 'Relationship') {
                continue;
            }
            $id = $node->getAttribute('Id');
            $rawTarget = $node->getAttribute('Target');
            $type = $node->getAttribute('Type');
            $mode = strtolower($node->getAttribute('TargetMode'));
            if ($id === '') {
                continue;
            }

            $isExternal = $mode === 'external';
            $resolved = $isExternal ? null : self::resolveZipTarget($baseDir, $rawTarget);

            $rels[$id] = [
                'external'   => $isExternal,
                'target'     => $resolved,
                'raw_target' => $rawTarget,
                'type'       => $type,
            ];
        }

        return $rels;
    }

    /**
     * @return array<int, array<int, string>>
     */
    private function readListFormatsFromZip(\ZipArchive $zip, string $numberingEntry): array
    {
        $xml = $this->readZipEntryBounded($zip, $numberingEntry, self::MAX_XML_BYTES);
        if ($xml === null || $xml === '') {
            return [];
        }

        $dom = $this->loadXmlSafely($xml);
        if ($dom === null) {
            return [];
        }

        $xpath = $this->createXPath($dom);

        $abstract = [];
        foreach ($xpath->query('//w:abstractNum') ?: [] as $abstractNode) {
            if (!$abstractNode instanceof \DOMElement) {
                continue;
            }
            $abstractId = $abstractNode->getAttributeNS(self::W_NS, 'abstractNumId');
            foreach ($xpath->query('./w:lvl', $abstractNode) ?: [] as $levelNode) {
                if (!$levelNode instanceof \DOMElement) {
                    continue;
                }
                $ilvl = (int) $levelNode->getAttributeNS(self::W_NS, 'ilvl');
                $fmtNode = $xpath->query('./w:numFmt', $levelNode)?->item(0);
                if (!$fmtNode instanceof \DOMElement) {
                    continue;
                }
                $kind = $this->numFmtToKind($fmtNode->getAttributeNS(self::W_NS, 'val'));
                if ($kind !== null) {
                    $abstract[$abstractId][$ilvl] = $kind;
                }
            }
        }

        $formats = [];
        foreach ($xpath->query('//w:num') ?: [] as $numNode) {
            if (!$numNode instanceof \DOMElement) {
                continue;
            }
            $numId = (int) $numNode->getAttributeNS(self::W_NS, 'numId');
            $refNode = $xpath->query('./w:abstractNumId', $numNode)?->item(0);
            if (!$refNode instanceof \DOMElement) {
                continue;
            }
            $abstractId = $refNode->getAttributeNS(self::W_NS, 'val');
            if (isset($abstract[$abstractId])) {
                $formats[$numId] = $abstract[$abstractId];
            }
        }

        return $formats;
    }

    /**
     * Membaca definisi list/numbering yang melekat pada Paragraph Style di word/styles.xml.
     *
     * @return array<string, array{numId: int, ilvl: int}>
     */
    private function readStyleListPropsFromZip(\ZipArchive $zip, string $stylesEntry): array
    {
        $xml = $this->readZipEntryBounded($zip, $stylesEntry, self::MAX_XML_BYTES);
        if ($xml === null || $xml === '') {
            return [];
        }

        $dom = $this->loadXmlSafely($xml);
        if ($dom === null) {
            return [];
        }

        $xpath = $this->createXPath($dom);
        $props = [];
        foreach ($xpath->query('//w:style[@w:type="paragraph"]') ?: [] as $styleNode) {
            if (!$styleNode instanceof \DOMElement) {
                continue;
            }
            $styleId = $styleNode->getAttributeNS(self::W_NS, 'styleId');
            if ($styleId === '') {
                continue;
            }
            $numPr = $xpath->query('./w:pPr/w:numPr', $styleNode)?->item(0);
            if (!$numPr instanceof \DOMElement) {
                continue;
            }
            $numIdNode = $xpath->query('./w:numId', $numPr)?->item(0);
            $numId = $numIdNode instanceof \DOMElement ? (int) $numIdNode->getAttributeNS(self::W_NS, 'val') : 0;
            if ($numId <= 0) {
                continue;
            }
            $ilvlNode = $xpath->query('./w:ilvl', $numPr)?->item(0);
            $ilvl = $ilvlNode instanceof \DOMElement ? (int) $ilvlNode->getAttributeNS(self::W_NS, 'val') : 0;
            $props[$styleId] = ['numId' => $numId, 'ilvl' => $ilvl];
        }

        return $props;
    }

    /**
     * Memproses anak-anak blok dalam kontainer (w:body, w:tc, w:sdtContent, w:txbxContent).
     *
     * @return array<int, array<string, mixed>>
     */
    private function extractContainerNodes(\DOMElement $container, \DOMXPath $xpath, \ZipArchive $zip): array
    {
        $isBody = ($container->namespaceURI === self::W_NS && $container->localName === 'body');
        $blocks = [];
        foreach ($container->childNodes as $child) {
            if (!$child instanceof \DOMElement) {
                continue;
            }
            $name = $child->localName;
            if ($name === 'p') {
                if ($isBody) {
                    $this->paragraphCursor++;
                    if ($this->heartbeat !== null && ($this->paragraphCursor % 50) === 0) {
                        ($this->heartbeat)();
                    }
                }
                $blocks = array_merge($blocks, $this->parseParagraphNode($child, $xpath, $zip));
            } elseif ($name === 'tbl') {
                if ($isBody) {
                    $this->paragraphCursor++;
                    if ($this->heartbeat !== null && ($this->paragraphCursor % 50) === 0) {
                        ($this->heartbeat)();
                    }
                }
                $blocks[] = $this->parseTableNode($child, $xpath, $zip);
            } elseif ($child->namespaceURI === self::M_NS && ($name === 'oMathPara' || $name === 'oMath')) {
                if ($isBody) {
                    $this->paragraphCursor++;
                }
                $tokens = [];
                $this->collectMathToken($child, $xpath, $tokens);
                $blocks = array_merge($blocks, $this->tokensToLineBlocks($tokens, false, 0, null, []));
            } elseif ($name === 'sdt') {
                $sdtContent = $xpath->query('./w:sdtContent', $child)?->item(0);
                if ($sdtContent instanceof \DOMElement) {
                    $blocks = array_merge($blocks, $this->extractContainerNodes($sdtContent, $xpath, $zip));
                }
            } elseif (in_array($name, ['ins', 'customXml', 'smartTag'], true)) {
                $blocks = array_merge($blocks, $this->extractContainerNodes($child, $xpath, $zip));
            }
        }
        return $blocks;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function parseParagraphNode(\DOMElement $pNode, \DOMXPath $xpath, \ZipArchive $zip): array
    {
        [$isListItem, $depth, $format] = $this->resolveParagraphListMeta($pNode, $xpath);

        $tokens = [];
        $warnings = [];
        $extraBlocks = [];

        $this->collectInlineTokens($pNode, $xpath, $zip, $tokens, $warnings, $extraBlocks);

        foreach (array_values(array_unique($warnings)) as $w) {
            $this->imageWarnings[] = $w;
        }

        $blocks = $this->tokensToLineBlocks($tokens, $isListItem, $depth, $format, $warnings);

        if ($extraBlocks !== []) {
            $blocks = array_merge($blocks, $extraBlocks);
        }

        return $blocks;
    }

    /**
     * @return array{0: bool, 1: int, 2: ?string}
     */
    private function resolveParagraphListMeta(\DOMElement $pNode, \DOMXPath $xpath): array
    {
        $pPr = $xpath->query('./w:pPr', $pNode)?->item(0);
        if (!$pPr instanceof \DOMElement) {
            return [false, 0, null];
        }

        $numPr = $xpath->query('./w:numPr', $pPr)?->item(0);
        if ($numPr instanceof \DOMElement) {
            $numIdNode = $xpath->query('./w:numId', $numPr)?->item(0);
            $rawNumId = $numIdNode instanceof \DOMElement ? trim($numIdNode->getAttributeNS(self::W_NS, 'val')) : '';
            if ($rawNumId === '0') {
                // OOXML §17.9.18: numId="0" secara eksplisit mematikan numbering.
                return [false, 0, null];
            }

            $ilvlNode = $xpath->query('./w:ilvl', $numPr)?->item(0);
            $depth = $ilvlNode instanceof \DOMElement ? (int) $ilvlNode->getAttributeNS(self::W_NS, 'val') : 0;
            $numId = ctype_digit($rawNumId) ? (int) $rawNumId : 0;
            $format = $numId > 0 ? ($this->listFormats[$numId][$depth] ?? null) : null;

            return [true, $depth, $format];
        }

        // Fallback: numbering yang diturunkan dari Paragraph Style (word/styles.xml).
        $pStyleNode = $xpath->query('./w:pStyle', $pPr)?->item(0);
        if ($pStyleNode instanceof \DOMElement) {
            $styleId = $pStyleNode->getAttributeNS(self::W_NS, 'val');
            if ($styleId !== '' && isset($this->styleListProps[$styleId])) {
                $meta = $this->styleListProps[$styleId];
                $format = $this->listFormats[$meta['numId']][$meta['ilvl']] ?? null;
                return [true, $meta['ilvl'], $format];
            }
        }

        return [false, 0, null];
    }

    /**
     * Mengumpulkan token teks, baris baru, dan tag gambar secara terurut dari
     * anak-anak elemen paragraf / run / wrapper.
     *
     * @param array<int, array{type: string, value: string}> $tokens
     * @param string[]                                       $warnings
     * @param array<int, array<string, mixed>>               $extraBlocks
     */
    private function collectInlineTokens(
        \DOMElement $parent,
        \DOMXPath $xpath,
        \ZipArchive $zip,
        array &$tokens,
        array &$warnings,
        array &$extraBlocks
    ): void {
        foreach ($parent->childNodes as $child) {
            if (!$child instanceof \DOMElement) {
                continue;
            }
            $ns = $child->namespaceURI;
            $name = $child->localName;

            // Abaikan properti, teks terhapus (Track Changes), dan field instruction.
            if (in_array($name, ['pPr', 'rPr', 'del', 'delText', 'instrText', 'fldChar', 'bookmarkStart', 'bookmarkEnd', 'commentRangeStart', 'commentRangeEnd', 'commentReference', 'proofErr'], true)) {
                continue;
            }

            if ($ns === self::MC_NS && $name === 'AlternateContent') {
                $this->collectAlternateContent($child, $xpath, $zip, $tokens, $warnings, $extraBlocks);
                continue;
            }

            if ($ns === self::W_NS && $name === 't') {
                $text = $child->textContent;
                if ($text !== '') {
                    $tokens[] = ['type' => 'text', 'value' => $this->escapeRawText($text)];
                }
                continue;
            }

            if ($ns === self::W_NS && ($name === 'br' || $name === 'cr')) {
                $tokens[] = ['type' => 'break', 'value' => "\n"];
                continue;
            }

            if ($ns === self::W_NS && $name === 'tab') {
                $tokens[] = ['type' => 'text', 'value' => ' '];
                continue;
            }

            if ($ns === self::W_NS && $name === 'noBreakHyphen') {
                $tokens[] = ['type' => 'text', 'value' => '-'];
                continue;
            }

            if ($ns === self::W_NS && $name === 'drawing') {
                $this->collectDrawingContent($child, $xpath, $zip, $tokens, $warnings, $extraBlocks);
                continue;
            }

            if ($ns === self::W_NS && $name === 'pict') {
                $this->collectPictContent($child, $xpath, $zip, $tokens, $warnings, $extraBlocks);
                continue;
            }

            if ($ns === self::W_NS && $name === 'object') {
                $this->collectObjectContent($child, $xpath, $zip, $tokens, $warnings);
                continue;
            }

            if ($ns === self::M_NS && ($name === 'oMath' || $name === 'oMathPara')) {
                $this->collectMathToken($child, $xpath, $tokens);
                continue;
            }

            if ($ns === self::W_NS && $name === 'sdt') {
                $sdtContent = $xpath->query('./w:sdtContent', $child)?->item(0);
                if ($sdtContent instanceof \DOMElement) {
                    $this->collectInlineTokens($sdtContent, $xpath, $zip, $tokens, $warnings, $extraBlocks);
                }
                continue;
            }

            if (in_array($name, ['r', 'hyperlink', 'ins', 'smartTag', 'fldSimple', 'customXml', 'ruby', 'rubyBase'], true)) {
                $this->collectInlineTokens($child, $xpath, $zip, $tokens, $warnings, $extraBlocks);
            }
        }
    }

    /**
     * Memilih satu cabang dari <mc:AlternateContent> (Choice terlebih dahulu;
     * bila Choice tidak menghasilkan gambar/teks yang didukung, gunakan Fallback)
     * sehingga gambar tidak hilang dan konten tidak pernah terduplikasi.
     */
    private function collectAlternateContent(
        \DOMElement $altNode,
        \DOMXPath $xpath,
        \ZipArchive $zip,
        array &$tokens,
        array &$warnings,
        array &$extraBlocks
    ): void {
        $choice = $xpath->query('./mc:Choice', $altNode)?->item(0);
        $fallback = $xpath->query('./mc:Fallback', $altNode)?->item(0);

        $choiceTokens = [];
        $choiceWarnings = [];
        $choiceExtra = [];
        if ($choice instanceof \DOMElement) {
            $this->collectInlineTokens($choice, $xpath, $zip, $choiceTokens, $choiceWarnings, $choiceExtra);
            if ($this->hasMeaningfulTokens($choiceTokens) || $choiceExtra !== []) {
                $tokens = array_merge($tokens, $choiceTokens);
                $warnings = array_merge($warnings, $choiceWarnings);
                $extraBlocks = array_merge($extraBlocks, $choiceExtra);
                return;
            }
        }

        if ($fallback instanceof \DOMElement) {
            $fallbackTokens = [];
            $fallbackWarnings = [];
            $fallbackExtra = [];
            $this->collectInlineTokens($fallback, $xpath, $zip, $fallbackTokens, $fallbackWarnings, $fallbackExtra);
            if ($this->hasMeaningfulTokens($fallbackTokens) || $fallbackExtra !== []) {
                $tokens = array_merge($tokens, $fallbackTokens);
                $warnings = array_merge($warnings, $fallbackWarnings);
                $extraBlocks = array_merge($extraBlocks, $fallbackExtra);
                return;
            }
            $warnings = array_merge($warnings, $fallbackWarnings !== [] ? $fallbackWarnings : $choiceWarnings);
            return;
        }

        $warnings = array_merge($warnings, $choiceWarnings);
    }

    /**
     * Mengekstrak gambar dan teks kotak-teks (txbxContent) dari <w:drawing>
     * termasuk wp:inline, wp:anchor, wpg:wgp (group), wps:wsp (shape).
     */
    private function collectDrawingContent(
        \DOMElement $drawingNode,
        \DOMXPath $xpath,
        \ZipArchive $zip,
        array &$tokens,
        array &$warnings,
        array &$extraBlocks
    ): void {
        // 1. Ekstrak seluruh <a:blip> secara rekursif dengan fallback cerdas untuk
        //    <mc:AlternateContent>: jika Choice gagal/non-raster, otomatis coba Fallback.
        $this->extractBlipsFromNode($drawingNode, $zip, $tokens, $warnings);

        // 2. Jika drawing berisi TextBox (<wps:txbx>/<w:txbxContent>), ekstrak isinya.
        foreach ($xpath->query('.//w:txbxContent', $drawingNode) ?: [] as $txbx) {
            if (!$txbx instanceof \DOMElement || $this->isInsideSkippedFallback($txbx, $drawingNode)) {
                continue;
            }
            $txbxBlocks = $this->extractContainerNodes($txbx, $xpath, $zip);
            foreach ($txbxBlocks as $tb) {
                $extraBlocks[] = $tb;
            }
        }
    }

    /**
     * Menelusuri subtree drawing untuk mengekstrak semua <a:blip>,
     * menghormati <mc:AlternateContent> (coba Choice dulu, jatuh ke Fallback bila
     * Choice tidak menghasilkan gambar valid) dan mengabaikan <asvg:svgBlip>.
     *
     * @param array<int, array{type: string, value: string}> $tokens
     * @param string[]                                       $warnings
     */
    private function extractBlipsFromNode(
        \DOMElement $node,
        \ZipArchive $zip,
        array &$tokens,
        array &$warnings
    ): void {
        if ($node->namespaceURI === self::MC_NS && $node->localName === 'AlternateContent') {
            $choiceNode = null;
            $fallbackNode = null;
            foreach ($node->childNodes as $child) {
                if (!$child instanceof \DOMElement) {
                    continue;
                }
                if ($child->namespaceURI === self::MC_NS && $child->localName === 'Choice' && $choiceNode === null) {
                    $choiceNode = $child;
                } elseif ($child->namespaceURI === self::MC_NS && $child->localName === 'Fallback' && $fallbackNode === null) {
                    $fallbackNode = $child;
                }
            }

            $choiceTokens = [];
            $choiceWarnings = [];
            if ($choiceNode instanceof \DOMElement) {
                $this->extractBlipsFromNode($choiceNode, $zip, $choiceTokens, $choiceWarnings);
                if ($choiceTokens !== []) {
                    $tokens = array_merge($tokens, $choiceTokens);
                    $warnings = array_merge($warnings, $choiceWarnings);
                    return;
                }
            }

            if ($fallbackNode instanceof \DOMElement) {
                $fallbackTokens = [];
                $fallbackWarnings = [];
                $this->extractBlipsFromNode($fallbackNode, $zip, $fallbackTokens, $fallbackWarnings);
                if ($fallbackTokens !== []) {
                    $tokens = array_merge($tokens, $fallbackTokens);
                    $warnings = array_merge($warnings, $fallbackWarnings);
                    return;
                }
                $warnings = array_merge($warnings, $fallbackWarnings !== [] ? $fallbackWarnings : $choiceWarnings);
                return;
            }

            $warnings = array_merge($warnings, $choiceWarnings);
            return;
        }

        // Jangan turun ke w:txbxContent di sini; textbox diproses tersendiri
        // sebagai kontainer blok agar urutan teks & gambar di dalamnya utuh.
        if ($node->namespaceURI === self::W_NS && $node->localName === 'txbxContent') {
            return;
        }

        if ($node->namespaceURI === self::A_NS && $node->localName === 'blip') {
            $embed = trim($node->getAttributeNS(self::R_NS, 'embed'));
            $link = trim($node->getAttributeNS(self::R_NS, 'link'));
            $relId = $embed !== '' ? $embed : $link;
            if ($relId !== '') {
                $this->stageRelImageToken($relId, $zip, $tokens, $warnings);
            }
            // Jangan turun ke <a:extLst>/<asvg:svgBlip> karena <a:blip/@r:embed>
            // sudah menunjuk fallback PNG raster bawaan Word.
            return;
        }

        foreach ($node->childNodes as $child) {
            if ($child instanceof \DOMElement) {
                $this->extractBlipsFromNode($child, $zip, $tokens, $warnings);
            }
        }
    }

    /**
     * Mengekstrak gambar VML (<w:pict>: v:imagedata, v:fill) dan textbox VML.
     */
    private function collectPictContent(
        \DOMElement $pictNode,
        \DOMXPath $xpath,
        \ZipArchive $zip,
        array &$tokens,
        array &$warnings,
        array &$extraBlocks
    ): void {
        $seenInPict = [];
        foreach ($xpath->query('.//v:imagedata | .//v:fill', $pictNode) ?: [] as $imgNode) {
            if (!$imgNode instanceof \DOMElement) {
                continue;
            }
            $rId = trim($imgNode->getAttributeNS(self::R_NS, 'id'));
            if ($rId === '') {
                $rId = trim($imgNode->getAttributeNS(self::O_NS, 'relid'));
            }
            if ($rId === '' || isset($seenInPict[$rId])) {
                continue;
            }
            $seenInPict[$rId] = true;
            $this->stageRelImageToken($rId, $zip, $tokens, $warnings);
        }

        foreach ($xpath->query('.//v:textbox/w:txbxContent', $pictNode) ?: [] as $txbx) {
            if (!$txbx instanceof \DOMElement) {
                continue;
            }
            $txbxBlocks = $this->extractContainerNodes($txbx, $xpath, $zip);
            foreach ($txbxBlocks as $tb) {
                $extraBlocks[] = $tb;
            }
        }
    }

    /**
     * Mengekstrak gambar preview VML pada objek tertanam (<w:object>, mis. MathType / Equation 3.0).
     */
    private function collectObjectContent(
        \DOMElement $objectNode,
        \DOMXPath $xpath,
        \ZipArchive $zip,
        array &$tokens,
        array &$warnings
    ): void {
        $seen = [];
        foreach ($xpath->query('.//v:imagedata | .//v:fill', $objectNode) ?: [] as $imgNode) {
            if (!$imgNode instanceof \DOMElement) {
                continue;
            }
            $rId = trim($imgNode->getAttributeNS(self::R_NS, 'id'));
            if ($rId === '') {
                $rId = trim($imgNode->getAttributeNS(self::O_NS, 'relid'));
            }
            if ($rId === '' || isset($seen[$rId])) {
                continue;
            }
            $seen[$rId] = true;
            $this->stageRelImageToken($rId, $zip, $tokens, $warnings);
        }
    }

    /**
     * Mengonversi `<m:oMath>` / `<m:oMathPara>` melalui `OmmlMathConverter` terisolasi:
     * - `converted`: simpan MathML + teks linear di `MathTokenVault` dan sisipkan token bernonce.
     * - `bypassed_disabled` (`CBT_WORD_RICH_CONTENT=0`): kembali ke ekstraksi teks datar legacy.
     * - `failed`: catat diagnostik fail-closed `E011` (dengan dedup saat circuit breaker `tripped`).
     *
     * @param array<int, array{type: string, value: string}> $tokens
     */
    private function collectMathToken(\DOMElement $mathNode, \DOMXPath $xpath, array &$tokens): void
    {
        $result = $this->mathConverter->convert($mathNode);

        if ($result->status === OmmlConversionResult::STATUS_CONVERTED) {
            $placeholder = $this->activeVault->store($result->mathml, $result->linearText);
            $tokens[]    = ['type' => 'text', 'value' => $placeholder];
            return;
        }

        if ($result->status === OmmlConversionResult::STATUS_BYPASSED_DISABLED) {
            $mathText = $this->extractOfficeMathText($mathNode, $xpath);
            if ($mathText !== '') {
                $tokens[] = ['type' => 'text', 'value' => $this->escapeRawText($mathText)];
            }
            return;
        }

        // STATUS_FAILED -> Fail-Closed E011
        $snippet = $result->linearText !== ''
            ? (mb_strlen($result->linearText, 'UTF-8') > 55 ? mb_substr($result->linearText, 0, 55, 'UTF-8') . '...' : $result->linearText)
            : '(rumus Word Equation)';

        if ($result->reasonCode === 'circuit_tripped') {
            if (!$this->circuitDiagnosticRecorded) {
                $this->circuitDiagnosticRecorded = true;
                $this->richDiagnostics[] = [
                    'code'      => 'E011',
                    'severity'  => 'error',
                    'paragraph' => $this->paragraphCursor > 0 ? $this->paragraphCursor : null,
                    'snippet'   => $snippet,
                    'message'   => $result->reasonMessage ?? 'Pemrosesan rumus dihentikan oleh circuit breaker setelah kegagalan beruntun.',
                    'help'      => 'Perbaiki rumus Word Equation yang dilaporkan di atas terlebih dahulu, lalu unggah ulang dokumen.',
                ];
            }
        } else {
            $this->richDiagnostics[] = [
                'code'      => 'E011',
                'severity'  => 'error',
                'paragraph' => $this->paragraphCursor > 0 ? $this->paragraphCursor : null,
                'snippet'   => $snippet,
                'message'   => $result->reasonMessage ?? 'Rumus Word Equation tidak dapat dikonversi penuh ke MathML.',
                'help'      => 'Gunakan konstruksi Word Equation standar (pecahan, pangkat, akar, sigma/integral/limit, matriks), tulis dalam simbol Unicode bersih, atau sisipkan rumus tersebut sebagai gambar.',
            ];
        }

        // Tetap masukkan penanda teks non-kosong agar opsi ber-rumus tidak memicu error sekunder E007 palsu di atas E011.
        $fallbackLabel = $result->linearText !== '' ? $result->linearText : '[rumus tidak valid]';
        $tokens[]      = ['type' => 'text', 'value' => $this->escapeRawText($fallbackLabel)];
    }

    private function extractOfficeMathText(\DOMElement $mathNode, \DOMXPath $xpath): string
    {
        $parts = [];
        foreach ($xpath->query('.//m:t', $mathNode) ?: [] as $tNode) {
            $parts[] = $tNode->textContent;
        }
        return trim(implode('', $parts));
    }

    private function isInsideSkippedFallback(\DOMElement $node, \DOMElement $stopAt): bool
    {
        $cur = $node->parentNode;
        while ($cur instanceof \DOMElement && $cur !== $stopAt) {
            if ($cur->namespaceURI === self::MC_NS && $cur->localName === 'Fallback') {
                $alt = $cur->parentNode;
                if ($alt instanceof \DOMElement && $alt->namespaceURI === self::MC_NS && $alt->localName === 'AlternateContent') {
                    foreach ($alt->childNodes as $sibling) {
                        if ($sibling instanceof \DOMElement && $sibling->namespaceURI === self::MC_NS && $sibling->localName === 'Choice') {
                            return true;
                        }
                    }
                }
            }
            $cur = $cur->parentNode;
        }
        return false;
    }

    /**
     * @param array<int, array{type: string, value: string}> $tokens
     */
    private function hasMeaningfulTokens(array $tokens): bool
    {
        foreach ($tokens as $tok) {
            if ($tok['type'] === 'image') {
                return true;
            }
            if ($tok['type'] === 'text' && trim($tok['value']) !== '') {
                return true;
            }
        }
        return false;
    }

    /**
     * Mengubah urutan token (text/image/break) menjadi array blok 'line' bersih.
     *
     * @param array<int, array{type: string, value: string}> $tokens
     * @param string[]                                       $warnings
     *
     * @return array<int, array<string, mixed>>
     */
    private function tokensToLineBlocks(
        array $tokens,
        bool $isListItem,
        int $depth,
        ?string $format,
        array $warnings
    ): array {
        $lines = [[]];
        $lineIdx = 0;
        foreach ($tokens as $tok) {
            if ($tok['type'] === 'break') {
                $lineIdx++;
                $lines[$lineIdx] = [];
            } else {
                $lines[$lineIdx][] = $tok;
            }
        }

        $blocks = [];
        $isFirstLine = true;
        $pendingWarnings = array_values(array_unique($warnings));

        foreach ($lines as $lineTokens) {
            $html = $this->renderLineTokens($lineTokens);
            if ($html === '') {
                continue;
            }
            $block = $this->line(
                $html,
                $isListItem && $isFirstLine,
                $isFirstLine ? $depth : 0,
                $isFirstLine ? $format : null
            );
            if ($pendingWarnings !== []) {
                $block['warnings'] = $pendingWarnings;
                $pendingWarnings = [];
            }
            $blocks[] = $block;
            $isFirstLine = false;
        }

        // Bila paragraf hanya berisi gambar yang gagal diekstrak sehingga tidak
        // menghasilkan teks/img apa pun, tetap bawa warning agar tidak hilang diam-diam.
        if ($blocks === [] && $pendingWarnings !== []) {
            $blocks[] = [
                'kind'         => 'warning',
                'warnings'     => $pendingWarnings,
            ];
        }

        return $blocks;
    }

    /**
     * Merender token dalam 1 baris logis: menaruh <br> di sekitar gambar hanya
     * bila ada teks non-kosong di sampingnya, tanpa <br> menggantung di ujung.
     *
     * @param array<int, array{type: string, value: string}> $lineTokens
     */
    private function renderLineTokens(array $lineTokens): string
    {
        $parts = [];
        $textBuf = '';

        $flushText = static function () use (&$parts, &$textBuf): void {
            if ($textBuf !== '') {
                $parts[] = ['type' => 'text', 'value' => $textBuf];
                $textBuf = '';
            }
        };

        foreach ($lineTokens as $tok) {
            if ($tok['type'] === 'image') {
                $flushText();
                $parts[] = $tok;
            } else {
                $textBuf .= $tok['value'];
            }
        }
        $flushText();

        $out = '';
        $count = count($parts);
        for ($i = 0; $i < $count; $i++) {
            $part = $parts[$i];
            if ($part['type'] === 'text') {
                $chunk = $part['value'];
                if ($i === 0) {
                    $chunk = ltrim($chunk);
                }
                if ($i === $count - 1) {
                    $chunk = rtrim($chunk);
                }
                if ($chunk === '') {
                    continue;
                }
                if ($out !== '' && str_ends_with($out, '>')) {
                    $out .= '<br>';
                }
                $out .= $chunk;
            } else {
                if ($out !== '' && !str_ends_with($out, '<br>')) {
                    $out .= '<br>';
                }
                $out .= $part['value'];
            }
        }

        return trim($out);
    }

    private function parseTableNode(\DOMElement $tblNode, \DOMXPath $xpath, \ZipArchive $zip): array
    {
        $cellMatrix = [];
        $rawRows = [];
        $tableWarnings = [];

        foreach ($xpath->query('./w:tr | ./w:sdt/w:sdtContent/w:tr', $tblNode) ?: [] as $trNode) {
            if (!$trNode instanceof \DOMElement) {
                continue;
            }
            $matrixRow = [];
            $rawCells = [];
            foreach ($xpath->query('./w:tc | ./w:sdt/w:sdtContent/w:tc', $trNode) ?: [] as $tcNode) {
                if (!$tcNode instanceof \DOMElement) {
                    continue;
                }
                $spanMeta = $this->tableSpanHelper->extractCellSpanMeta($tcNode, $xpath);
                $cellBlocks = $this->extractContainerNodes($tcNode, $xpath, $zip);
                $contentBlocks = [];
                foreach ($cellBlocks as $cb) {
                    if (!empty($cb['warnings'])) {
                        $tableWarnings = array_merge($tableWarnings, $cb['warnings']);
                    }
                    if (($cb['kind'] ?? '') !== 'warning') {
                        $contentBlocks[] = $cb;
                    }
                }
                $cellHtml = implode('<br>', array_map(
                    static fn (array $b): string => $b['kind'] === 'table' ? $b['html'] : $b['text'],
                    $contentBlocks
                ));
                $matrixRow[] = [
                    'html'      => $cellHtml,
                    'grid_span' => $spanMeta['grid_span'],
                    'v_merge'   => $spanMeta['v_merge'],
                ];
                $rawCellText = trim(implode(' ', array_map(
                    static fn (array $b): string => html_entity_decode(
                        trim(strip_tags($b['kind'] === 'table' ? $b['html'] : $b['text'])),
                        ENT_QUOTES,
                        'UTF-8'
                    ),
                    $contentBlocks
                )));
                $rawCells[] = trim($this->activeVault->resolveLinear($rawCellText));
            }
            $cellMatrix[] = $matrixRow;
            $rawRows[] = $rawCells;
        }

        $rendered = $this->tableSpanHelper->renderHtmlTable($cellMatrix);
        if ($rendered['warnings'] !== []) {
            $tableWarnings = array_merge($tableWarnings, $rendered['warnings']);
            foreach ($rendered['warnings'] as $tw) {
                $this->imageWarnings[] = $tw;
            }
        }

        $block = [
            'kind' => 'table',
            'html' => $rendered['html'],
            'rows' => $rawRows,
        ];
        if ($rendered['has_merged_cells']) {
            $block['has_merged_cells'] = true;
        }
        if ($tableWarnings !== []) {
            $block['warnings'] = array_values(array_unique($tableWarnings));
        }
        return $block;
    }

    /**
     * Memecahkan relasi rId -> entry ZIP -> validasi biner -> stage gambar.
     *
     * @param array<int, array{type: string, value: string}> $tokens
     * @param string[]                                       $warnings
     */
    private function stageRelImageToken(string $rId, \ZipArchive $zip, array &$tokens, array &$warnings): void
    {
        if (!isset($this->documentRels[$rId])) {
            $this->recordWarning("Referensi gambar ({$rId}) tidak ditemukan di relasi dokumen.", $warnings);
            return;
        }

        $rel = $this->documentRels[$rId];
        if ($rel['external']) {
            $this->recordWarning('Gambar tautan eksternal (URL/file di luar dokumen) dilewati demi keamanan.', $warnings);
            return;
        }

        $entryTarget = $rel['target'];
        if ($entryTarget === null) {
            $this->recordWarning('Referensi gambar memiliki path tidak valid dan ditolak demi keamanan.', $warnings);
            return;
        }

        $cacheKey = strtolower($entryTarget);
        if (isset($this->extractedEntryCache[$cacheKey])) {
            $cached = $this->extractedEntryCache[$cacheKey];
            if ($cached['tag'] !== null) {
                $tokens[] = ['type' => 'image', 'value' => $cached['tag']];
            }
            if ($cached['warning'] !== null) {
                $this->recordWarning($cached['warning'], $warnings);
            }
            return;
        }

        $raw = $this->readZipEntryBounded($zip, $entryTarget, self::MAX_IMAGE_BYTES);
        if ($raw === null) {
            $exists = isset($this->zipEntryMap[$cacheKey]);
            $msg = $exists
                ? 'Ukuran salah satu gambar melebihi batas 8 MiB atau gagal dibaca.'
                : 'Berkas gambar (' . basename($entryTarget) . ') tidak ditemukan di dalam dokumen.';
            $this->extractedEntryCache[$cacheKey] = ['tag' => null, 'warning' => $msg];
            $this->recordWarning($msg, $warnings);
            return;
        }

        [$tag, $warn] = $this->stageRawImage($raw, basename($entryTarget));
        $this->extractedEntryCache[$cacheKey] = ['tag' => $tag, 'warning' => $warn];

        if ($tag !== null) {
            $tokens[] = ['type' => 'image', 'value' => $tag];
        }
        if ($warn !== null) {
            $this->recordWarning($warn, $warnings);
        }
    }

    // -------------------------------------------------------------------------
    // Hardened Image Validation, Auto-Resize & Storage Staging
    // -------------------------------------------------------------------------

    /**
     * Memvalidasi magic bytes + dimensi, mengonversi BMP ke PNG, auto-resize >1920px,
     * dan menyiapkan nama berkas content-addressed bebas path traversal.
     *
     * @return array{0: ?string, 1: ?string} [imgHtmlTag|null, warningMessage|null]
     */
    private function stageRawImage(string $raw, string $sourceHint = ''): array
    {
        if ($this->processedImageCount >= self::MAX_IMAGES_PER_DOC) {
            return [null, 'Jumlah gambar dalam dokumen melebihi batas maksimum (' . self::MAX_IMAGES_PER_DOC . ').'];
        }
        $this->processedImageCount++;

        $hintExt = strtolower(pathinfo($sourceHint, PATHINFO_EXTENSION));

        if ($raw === '') {
            return [null, 'Salah satu gambar kosong atau gagal dibaca dari dokumen.'];
        }
        if (strlen($raw) > self::MAX_IMAGE_BYTES) {
            return [null, 'Ukuran salah satu gambar melebihi batas 8 MiB.'];
        }

        // Deteksi format yang tidak didukung / berbahaya dengan pesan spesifik.
        $mime = $this->detectMime($raw);
        if ($mime === 'image/svg+xml' || $hintExt === 'svg' || preg_match('/^\s*(?:<\?xml\b[^>]*>\s*)?<svg\b/i', substr($raw, 0, 512)) === 1) {
            return [null, 'Gambar format SVG tidak didukung demi keamanan; konversi ke PNG/JPG terlebih dahulu.'];
        }
        if (in_array($hintExt, ['emf', 'wmf'], true) || in_array($mime, ['image/x-emf', 'image/x-wmf', 'image/emf', 'image/wmf', 'application/x-msmetafile'], true)) {
            return [null, 'Gambar format vektor Word lama (EMF/WMF) tidak didukung browser; simpan ulang sebagai PNG/JPG.'];
        }
        if (in_array($hintExt, ['tif', 'tiff'], true) || $mime === 'image/tiff') {
            return [null, 'Gambar format TIFF tidak didukung penuh oleh browser; simpan ulang sebagai PNG/JPG.'];
        }

        if ($mime === null || !isset(self::ALLOWED_MIME_MAP[$mime])) {
            $label = $sourceHint !== '' ? " ({$sourceHint})" : '';
            return [null, "Format gambar{$label} tidak didukung atau berkas gambar rusak."];
        }

        [$expectedType, $ext] = self::ALLOWED_MIME_MAP[$mime];

        $info = @getimagesizefromstring($raw);
        if ($info === false || !isset($info[0], $info[1], $info[2])) {
            return [null, 'Berkas gambar tidak valid atau rusak dan tidak dapat diproses.'];
        }

        $width = (int) $info[0];
        $height = (int) $info[1];
        $imageType = (int) $info[2];

        if ($imageType !== $expectedType) {
            return [null, 'Tipe isi gambar tidak konsisten dengan header berkasnya.'];
        }
        if ($width <= 0 || $height <= 0
            || $width > self::MAX_IMAGE_PIXELS_SIDE
            || $height > self::MAX_IMAGE_PIXELS_SIDE
            || ($width * $height) > self::MAX_IMAGE_TOTAL_PIXELS) {
            return [null, "Dimensi gambar ({$width}×{$height}px) terlalu besar untuk diproses."];
        }

        $finalBytes = $raw;
        $finalExt = $ext;

        $needsResize = $width > self::MAX_STORED_DIMENSION || $height > self::MAX_STORED_DIMENSION;
        $needsConvert = $ext === 'bmp';

        if ($needsResize || $needsConvert) {
            $processed = $this->transformImage($raw, $imageType, $width, $height, $needsResize);
            if ($processed === null) {
                if ($needsConvert) {
                    return [null, 'Gambar format BMP gagal dikonversi ke PNG.'];
                }
                // Bila resize gagal (mis. ekstensi GD terbatas), pertahankan bytes asli yang sudah tervalidasi.
            } else {
                [$finalBytes, $finalExt] = $processed;
            }
        }

        // Nama file content-addressed 100% server-side -> bebas path traversal
        // dan gambar identik hanya tersimpan sekali di disk.
        $filename = 'wi_' . hash('sha256', $finalBytes) . '.' . $finalExt;
        $this->pendingImages[$filename] = $finalBytes;

        $src = rtrim($this->uploadUrlPrefix, '/') . '/' . $filename;
        $tag = '<img src="' . $src . '" style="max-width:100%; height:auto; margin:10px 0;" class="img-fluid rounded shadow-sm">';

        return [$tag, null];
    }

    private function detectMime(string $raw): ?string
    {
        if (class_exists(\finfo::class)) {
            $finfo = new \finfo(FILEINFO_MIME_TYPE);
            $detected = $finfo->buffer($raw);
            if (is_string($detected) && $detected !== '') {
                return strtolower(trim(explode(';', $detected, 2)[0]));
            }
        }

        $info = @getimagesizefromstring($raw);
        if (is_array($info) && !empty($info['mime'])) {
            return strtolower((string) $info['mime']);
        }

        return null;
    }

    /**
     * Auto-resize gambar > 1920px (menjaga rasio aspek & transparansi) dan/atau
     * mengonversi BMP ke PNG via GD.
     *
     * @return array{0: string, 1: string}|null [binaryData, finalExt]
     */
    private function transformImage(string $raw, int $imageType, int $width, int $height, bool $resize): ?array
    {
        if (!function_exists('imagecreatefromstring')) {
            return null;
        }

        $src = @imagecreatefromstring($raw);
        if ($src === false) {
            return null;
        }

        $targetImg = $src;
        if ($resize) {
            $ratio = min(self::MAX_STORED_DIMENSION / $width, self::MAX_STORED_DIMENSION / $height);
            $newW = max(1, (int) round($width * $ratio));
            $newH = max(1, (int) round($height * $ratio));

            $resized = imagecreatetruecolor($newW, $newH);
            if ($resized === false) {
                imagedestroy($src);
                return null;
            }

            if (in_array($imageType, [IMAGETYPE_PNG, IMAGETYPE_GIF, IMAGETYPE_WEBP], true)) {
                imagealphablending($resized, false);
                imagesavealpha($resized, true);
                $transparent = imagecolorallocatealpha($resized, 255, 255, 255, 127);
                imagefilledrectangle($resized, 0, 0, $newW, $newH, $transparent);
            }

            imagecopyresampled($resized, $src, 0, 0, 0, 0, $newW, $newH, $width, $height);
            imagedestroy($src);
            $targetImg = $resized;
        }

        ob_start();
        $ok = false;
        $outExt = 'png';

        switch ($imageType) {
            case IMAGETYPE_JPEG:
                $ok = imagejpeg($targetImg, null, 85);
                $outExt = 'jpg';
                break;
            case IMAGETYPE_GIF:
                $ok = imagegif($targetImg);
                $outExt = 'gif';
                break;
            case IMAGETYPE_WEBP:
                if (function_exists('imagewebp')) {
                    imagesavealpha($targetImg, true);
                    $ok = imagewebp($targetImg, null, 85);
                    $outExt = 'webp';
                } else {
                    imagesavealpha($targetImg, true);
                    $ok = imagepng($targetImg, null, 6);
                    $outExt = 'png';
                }
                break;
            case IMAGETYPE_PNG:
            case IMAGETYPE_BMP:
            default:
                imagesavealpha($targetImg, true);
                $ok = imagepng($targetImg, null, 6);
                $outExt = 'png';
                break;
        }

        $bytes = ob_get_clean();
        imagedestroy($targetImg);

        if (!$ok || !is_string($bytes) || $bytes === '') {
            return null;
        }

        return [$bytes, $outExt];
    }

    /**
     * @param string[] $blockWarnings
     */
    private function recordWarning(string $message, array &$blockWarnings): void
    {
        $blockWarnings[] = $message;
    }

    // -------------------------------------------------------------------------
    // Disk Flush (Atomic, Path-Traversal-Safe, Non-Destructive Rollback List)
    // -------------------------------------------------------------------------

    /**
     * Menulis gambar hasil ekstraksi ke folder upload secara atomik.
     *
     * @param string[]|null $onlyFilenames Kalau diisi, hanya nama file inilah yang ditulis.
     *
     * @return string[] Path berkas yang BARU dibuat oleh panggilan ini (bukan file
     *                  lama yang sudah ada), agar rollback transaksi tidak pernah
     *                  menghapus gambar yang masih dipakai soal lain.
     *
     * @throws WordImportException kalau folder tidak bisa dibuat atau berkas gagal ditulis.
     */
    public function flushImages(?array $onlyFilenames = null): array
    {
        if ($onlyFilenames !== null) {
            $safeFilter = [];
            foreach ($onlyFilenames as $name) {
                $base = basename((string) $name);
                if (preg_match(self::SAFE_FILENAME_RE, $base) === 1) {
                    $safeFilter[$base] = true;
                }
            }
            $this->pendingImages = array_intersect_key($this->pendingImages, $safeFilter);
        }

        if ($this->pendingImages === []) {
            return [];
        }

        if (!is_dir($this->uploadDir) && !mkdir($this->uploadDir, 0755, true) && !is_dir($this->uploadDir)) {
            throw new WordImportException('Folder penyimpanan gambar tidak bisa dibuat. Hubungi administrator.');
        }

        $realDir = realpath($this->uploadDir);
        if ($realDir === false || !is_dir($realDir)) {
            throw new WordImportException('Folder penyimpanan gambar tidak valid.');
        }

        $written = [];
        try {
            foreach ($this->pendingImages as $filename => $raw) {
                $safeName = basename((string) $filename);
                if ($safeName !== $filename || preg_match(self::SAFE_FILENAME_RE, $safeName) !== 1) {
                    throw new WordImportException('Nama berkas gambar tidak valid dan ditolak demi keamanan.');
                }

                $targetPath = $realDir . DIRECTORY_SEPARATOR . $safeName;
                if (dirname($targetPath) !== $realDir || is_link($targetPath)) {
                    throw new WordImportException('Lokasi penyimpanan gambar tidak valid.');
                }

                // Content-addressed: berkas dengan isi identik sudah ada di disk.
                if (is_file($targetPath)) {
                    continue;
                }

                $tmpPath = $realDir . DIRECTORY_SEPARATOR . '.wi_tmp_' . bin2hex(random_bytes(8));
                if (@file_put_contents($tmpPath, $raw, LOCK_EX) === false) {
                    @unlink($tmpPath);
                    throw new WordImportException('Gagal menyimpan gambar dari dokumen ke folder upload.');
                }
                @chmod($tmpPath, 0644);
                if (!@rename($tmpPath, $targetPath)) {
                    @unlink($tmpPath);
                    if (is_file($targetPath)) {
                        continue;
                    }
                    throw new WordImportException('Gagal memindahkan gambar hasil ekstraksi ke folder upload.');
                }

                $written[] = $targetPath;
            }
        } catch (\Throwable $e) {
            foreach ($written as $created) {
                if (is_file($created)) {
                    @unlink($created);
                }
            }
            throw $e;
        } finally {
            $this->pendingImages = [];
        }

        return $written;
    }

    // -------------------------------------------------------------------------
    // Fallback PhpWord Object Extraction (untuk pemanggil tanpa $docxPath)
    // -------------------------------------------------------------------------

    /** @return array<int, array<string, mixed>> */
    private function processPhpWordElement($element): array
    {
        if ($element instanceof Table) {
            return [$this->processPhpWordTable($element)];
        }

        if ($element instanceof Image) {
            $warnings = [];
            $tag = $this->stagePhpWordImage($element, $warnings);
            foreach (array_values(array_unique($warnings)) as $w) {
                $this->imageWarnings[] = $w;
            }
            if ($tag !== null) {
                return [$this->line($tag, false, 0)];
            }
            return $warnings === [] ? [] : [['kind' => 'warning', 'warnings' => $warnings]];
        }

        if (method_exists($element, 'getElements')) {
            return $this->processPhpWordRun($element);
        }

        if (method_exists($element, 'getText')) {
            $text = trim((string) $element->getText());
            return $text === '' ? [] : [$this->line($this->escapePhpWordText($text), false, 0)];
        }

        return [];
    }

    /** @return array<int, array<string, mixed>> */
    private function processPhpWordRun($element): array
    {
        $isListItem = $element instanceof ListItemRun || $element instanceof ListItem;
        $depth = $isListItem ? ($element->getDepth() ?? 0) : 0;
        $format = $isListItem ? $this->listFormatOfPhpWord($element, $depth) : null;

        $tokens = [];
        $warnings = [];

        if ($element instanceof ListItem) {
            $tokens[] = ['type' => 'text', 'value' => $this->escapePhpWordText((string) $element->getText())];
        } else {
            $this->collectPhpWordChildren($element, $tokens, $warnings);
        }

        foreach (array_values(array_unique($warnings)) as $w) {
            $this->imageWarnings[] = $w;
        }

        return $this->tokensToLineBlocks($tokens, $isListItem, $depth, $format, $warnings);
    }

    /**
     * @param array<int, array{type: string, value: string}> $tokens
     * @param string[]                                       $warnings
     */
    private function collectPhpWordChildren($container, array &$tokens, array &$warnings): void
    {
        foreach ($container->getElements() as $child) {
            if ($child instanceof TextBreak) {
                $tokens[] = ['type' => 'break', 'value' => "\n"];
            } elseif ($child instanceof Image) {
                $tag = $this->stagePhpWordImage($child, $warnings);
                if ($tag !== null) {
                    $tokens[] = ['type' => 'image', 'value' => $tag];
                }
            } elseif (method_exists($child, 'getElements')) {
                $this->collectPhpWordChildren($child, $tokens, $warnings);
            } elseif (method_exists($child, 'getText')) {
                $text = (string) $child->getText();
                if ($text !== '') {
                    $tokens[] = ['type' => 'text', 'value' => $this->escapePhpWordText($text)];
                }
            }
        }
    }

    /** @param string[] $warnings */
    private function stagePhpWordImage(Image $image, array &$warnings): ?string
    {
        // Gunakan getImageString() (biner mentah), BUKAN getImageStringData()
        // yang di PhpWord mengembalikan bin2hex() sehingga menghasilkan berkas
        // teks hex rusak yang tidak bisa dirender browser.
        $raw = $image->getImageString();
        if (!is_string($raw) || $raw === '') {
            $this->recordWarning('Gambar gagal dibaca dari objek dokumen.', $warnings);
            return null;
        }
        $ext = (string) $image->getImageExtension();
        $hint = $ext !== '' ? 'image.' . $ext : '';
        [$tag, $warn] = $this->stageRawImage($raw, $hint);
        if ($warn !== null) {
            $this->recordWarning($warn, $warnings);
        }
        return $tag;
    }

    private function processPhpWordTable(Table $table): array
    {
        $htmlRows = [];
        $rawRows = [];
        $tableWarnings = [];

        foreach ($table->getRows() as $row) {
            $htmlCells = [];
            $rawCells = [];
            foreach ($row->getCells() as $cell) {
                $cellBlocks = [];
                foreach ($cell->getElements() as $cellElement) {
                    $cellBlocks = array_merge($cellBlocks, $this->processPhpWordElement($cellElement));
                }
                $contentBlocks = [];
                foreach ($cellBlocks as $cb) {
                    if (!empty($cb['warnings'])) {
                        $tableWarnings = array_merge($tableWarnings, $cb['warnings']);
                    }
                    if (($cb['kind'] ?? '') !== 'warning') {
                        $contentBlocks[] = $cb;
                    }
                }
                $htmlCells[] = implode('<br>', array_map(
                    static fn (array $b): string => $b['kind'] === 'table' ? $b['html'] : $b['text'],
                    $contentBlocks
                ));
                $rawCells[] = trim(implode(' ', array_map(
                    static fn (array $b): string => html_entity_decode(
                        trim(strip_tags($b['kind'] === 'table' ? $b['html'] : $b['text'])),
                        ENT_QUOTES,
                        'UTF-8'
                    ),
                    $contentBlocks
                )));
            }
            $htmlRows[] = $htmlCells;
            $rawRows[] = $rawCells;
        }

        $html = '<div class="table-responsive my-3"><table class="table table-bordered table-sm" style="border-collapse: collapse; width: 100%;" border="1">';
        foreach ($htmlRows as $htmlCells) {
            $html .= '<tr>';
            foreach ($htmlCells as $cellHtml) {
                $html .= '<td style="padding: 8px; border: 1px solid #dee2e6;">' . $cellHtml . '</td>';
            }
            $html .= '</tr>';
        }
        $html .= '</table></div>';

        $block = [
            'kind' => 'table',
            'html' => $html,
            'rows' => $rawRows,
        ];
        if ($tableWarnings !== []) {
            $block['warnings'] = array_values(array_unique($tableWarnings));
        }
        return $block;
    }

    private function listFormatOfPhpWord($element, int $depth): ?string
    {
        if (!method_exists($element, 'getStyle')) {
            return null;
        }
        $style = $element->getStyle();
        if ($style === null || !method_exists($style, 'getNumStyle')) {
            return null;
        }
        if (!preg_match('/^PHPWordList(\d+)$/', (string) $style->getNumStyle(), $m)) {
            return null;
        }

        return $this->listFormats[(int) $m[1]][$depth] ?? null;
    }

    // -------------------------------------------------------------------------
    // Shared Helpers
    // -------------------------------------------------------------------------

    private function line(string $text, bool $isListItem, int $depth, ?string $format = null): array
    {
        return [
            'kind'         => 'line',
            'text'         => $text,
            'is_list_item' => $isListItem,
            'list_depth'   => $depth,
            'list_format'  => $format,
        ];
    }

    /** Escape teks mentah dari DOM XML (belum di-escape PhpWord). */
    private function escapeRawText(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8', true);
    }

    /** Escape teks dari objek PhpWord yang mungkin sudah di-escape oleh Reader-nya. */
    private function escapePhpWordText(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8', false);
    }

    private function numFmtToKind(string $numFmt): ?string
    {
        return match ($numFmt) {
            'upperLetter', 'lowerLetter', 'arabicAlpha', 'arabicAbjad' => 'letter',
            'decimal', 'decimalZero', 'ordinal' => 'number',
            'bullet' => 'bullet',
            default => null,
        };
    }
}
