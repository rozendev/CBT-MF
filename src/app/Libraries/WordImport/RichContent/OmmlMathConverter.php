<?php

declare(strict_types=1);

namespace App\Libraries\WordImport\RichContent;

/**
 * Isolated Pure-PHP (`ext-dom`) OMML (`<m:oMath>` / `<m:oMathPara>`) to MathML Core converter.
 *
 * Security & Resilience Invariants:
 * - Zero `ext-xsl` dependency and zero external `.xsl` stylesheet files.
 * - Constructive DOM allowlist: creates ONLY allowlisted MathML Core tags and attributes
 *   via `DOMDocument::createElementNS()`; `<script>`, `<annotation-xml>`, `href`,
 *   `xlink:href`, `on*`, and freeform `style` attributes can never be emitted.
 * - Hard per-equation recursion & node bounds (`MAX_MATH_DEPTH = 24`, `MAX_MATH_NODES = 500`)
 *   plus per-document circuit breaker (`RichContentState`) so malformed XML never cascades
 *   into FPM/worker OOM or HTTP 503.
 * - Never throws uncaught exceptions; always returns an explicit `OmmlConversionResult`.
 */
final class OmmlMathConverter
{
    public const M_NS      = 'http://schemas.openxmlformats.org/officeDocument/2006/math';
    public const W_NS      = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';
    public const MATHML_NS = 'http://www.w3.org/1998/Math/MathML';

    public const MAX_MATH_DEPTH = 24;
    public const MAX_MATH_NODES = 500;

    /** @var array<string, true> */
    private const ALLOWED_MATHML_TAGS = [
        'math'          => true,
        'mrow'          => true,
        'mfrac'         => true,
        'msqrt'         => true,
        'mroot'         => true,
        'msup'          => true,
        'msub'          => true,
        'msubsup'       => true,
        'munder'        => true,
        'mover'         => true,
        'munderover'    => true,
        'mmultiscripts' => true,
        'mprescripts'   => true,
        'mtable'        => true,
        'mtr'           => true,
        'mtd'           => true,
        'mi'            => true,
        'mn'            => true,
        'mo'            => true,
        'mtext'         => true,
        'mspace'        => true,
        'menclose'      => true,
        'mphantom'      => true,
        'none'          => true,
    ];

    /** @var array<string, list<string>> */
    private const ALLOWED_MATHML_ATTRS = [
        'display'       => ['block'],
        'linethickness' => ['0'],
        'mathvariant'   => ['normal', 'bold', 'italic', 'bold-italic', 'double-struck', 'fraktur', 'script', 'sans-serif', 'monospace'],
        'fence'         => ['true'],
        'separator'     => ['true'],
        'stretchy'      => ['true', 'false'],
        'accent'        => ['true'],
        'accentunder'   => ['true'],
        'columnalign'   => ['left', 'center', 'right'],
        'notation'      => ['box'],
        'width'         => ['0.25em'],
    ];

    /** Benign OOXML math property / formatting metadata elements to skip cleanly. */
    private const IGNORED_M_ELEMENTS = [
        'oMathParaPr' => true,
        'rPr'         => true,
        'ctrlPr'      => true,
        'fPr'         => true,
        'radPr'       => true,
        'naryPr'      => true,
        'dPr'         => true,
        'sSupPr'      => true,
        'sSubPr'      => true,
        'sSubSupPr'   => true,
        'sPrePr'      => true,
        'funcPr'      => true,
        'limLowPr'    => true,
        'limUppPr'    => true,
        'mPr'         => true,
        'mc'          => true,
        'mcPr'        => true,
        'mcs'         => true,
        'eqArrPr'     => true,
        'accPr'       => true,
        'barPr'       => true,
        'boxPr'       => true,
        'borderBoxPr' => true,
        'groupChrPr'  => true,
        'phantPr'     => true,
        'argPr'       => true,
        'brk'         => true,
        'aln'         => true,
        'alnScr'      => true,
        'plcHide'     => true,
    ];

    /** Benign WordprocessingML metadata markers frequently embedded inside `<m:oMath>` by MS Word. */
    private const IGNORED_W_ELEMENTS = [
        'pPr'               => true,
        'rPr'               => true,
        'bookmarkStart'     => true,
        'bookmarkEnd'       => true,
        'proofErr'          => true,
        'commentRangeStart' => true,
        'commentRangeEnd'   => true,
        'commentReference'  => true,
        'permStart'         => true,
        'permEnd'           => true,
        'noProof'           => true,
        'lang'              => true,
        'del'               => true,
        'delText'           => true,
        'instrText'         => true,
        'fldChar'           => true,
    ];

    /** Transparent WordprocessingML wrappers whose children may hold `<m:r>` / `<w:t>`. */
    private const UNWRAP_W_ELEMENTS = [
        'r'          => true,
        'ins'        => true,
        'smartTag'   => true,
        'sdt'        => true,
        'sdtContent' => true,
        'hyperlink'  => true,
    ];

    /** Combining diacritics -> standalone MathML Core `<mo>` accent glyphs. */
    private const ACCENT_CHAR_MAP = [
        "\u{0302}" => '^',
        "\u{0303}" => '~',
        "\u{0304}" => '¯',
        "\u{0305}" => '¯',
        "\u{0306}" => '˘',
        "\u{0307}" => '˙',
        "\u{0308}" => '¨',
        "\u{030C}" => 'ˇ',
        "\u{20D7}" => '→',
        "\u{20D6}" => '←',
        "\u{20E1}" => '↔',
    ];

    /** Operators recognized when splitting a plain `<m:t>` run into MathML tokens. */
    private const OPERATOR_CHARS = [
        '+' => true, '-' => true, '−' => true, '±' => true, '∓' => true,
        '×' => true, '÷' => true, '·' => true, '⋅' => true, '*' => true,
        '/' => true, '=' => true, '≠' => true, '<' => true, '>' => true,
        '≤' => true, '≥' => true, '≈' => true, '≡' => true, '≅' => true,
        '∼' => true, '∝' => true, '→' => true, '←' => true, '↔' => true,
        '⇒' => true, '⇐' => true, '⇔' => true, '⇌' => true, '↑' => true,
        '↓' => true, '∈' => true, '∉' => true, '⊂' => true, '⊃' => true,
        '⊆' => true, '⊇' => true, '∪' => true, '∩' => true, '∅' => true,
        '∀' => true, '∃' => true, '¬' => true, '∧' => true, '∨' => true,
        '⊥' => true, '∥' => true, '∠' => true, '°' => true, '%' => true,
        '!' => true, ':' => true, ';' => true, ',' => true, '(' => true,
        ')' => true, '[' => true, ']' => true, '{' => true, '}' => true,
        '|' => true, '‖' => true,
    ];

    /** Multi-letter upright math function names. */
    private const KNOWN_FUNCTIONS = [
        'sin' => true, 'cos' => true, 'tan' => true, 'cot' => true,
        'sec' => true, 'csc' => true, 'arcsin' => true, 'arccos' => true,
        'arctan' => true, 'sinh' => true, 'cosh' => true, 'tanh' => true,
        'log' => true, 'ln' => true, 'lg' => true, 'lim' => true,
        'max' => true, 'min' => true, 'sup' => true, 'inf' => true,
        'det' => true, 'dim' => true, 'gcd' => true, 'lcm' => true,
        'mod' => true, 'exp' => true,
    ];

    private RichContentState $state;

    public function __construct(?RichContentState $state = null)
    {
        $this->state = $state ?? new RichContentState();
    }

    public function state(): RichContentState
    {
        return $this->state;
    }

    public function convert(\DOMElement $mathElement): OmmlConversionResult
    {
        $rawLinear = $this->extractFallbackPlainText($mathElement);

        if ($this->state->isDisabled()) {
            return OmmlConversionResult::bypassedDisabled($rawLinear);
        }

        if ($this->state->current() === RichContentState::STATE_UNAVAILABLE_MISSING_EXT) {
            return OmmlConversionResult::failed(
                'missing_dom_ext',
                'Ekstensi DOM XML tidak tersedia di server untuk mengonversi rumus Word Equation.',
                $rawLinear
            );
        }

        if ($this->state->isTripped()) {
            $this->state->recordFailure();
            return OmmlConversionResult::failed(
                'circuit_tripped',
                'Konversi rumus dihentikan oleh circuit breaker karena terdapat beberapa rumus tidak valid/bermasalah sebelumnya di dokumen ini.',
                $rawLinear
            );
        }

        try {
            $outDoc = new \DOMDocument('1.0', 'UTF-8');
            $isDisplay = ($mathElement->namespaceURI === self::M_NS && $mathElement->localName === 'oMathPara');

            $mathRoot = $this->createMathElement($outDoc, 'math');
            if ($isDisplay) {
                $this->setSafeAttr($mathRoot, 'display', 'block');
            }

            $nodeCount = 0;
            $inEqArr   = false;
            $built     = $this->convertChildren($mathElement, $outDoc, 1, $nodeCount, $isDisplay, $inEqArr);

            if ($built['nodes'] === [] || trim($built['linear']) === '') {
                $this->state->recordFailure();
                return OmmlConversionResult::failed(
                    'empty_or_malformed',
                    'Ditemukan kotak rumus Word Equation (<m:oMath>) yang kosong atau tidak berisi ekspresi matematika.',
                    $rawLinear
                );
            }

            foreach ($built['nodes'] as $childNode) {
                $mathRoot->appendChild($childNode);
            }
            $outDoc->appendChild($mathRoot);

            $serialized = $outDoc->saveXML($mathRoot);
            if (!is_string($serialized) || $serialized === '') {
                $this->state->recordFailure();
                return OmmlConversionResult::failed(
                    'serialization_failed',
                    'Gagal menghasilkan representasi MathML dari rumus Word Equation.',
                    $rawLinear
                );
            }

            return OmmlConversionResult::converted($serialized, trim($built['linear']));
        } catch (\RuntimeException $knownError) {
            $code = $knownError->getCode() === 1001
                ? 'depth_exceeded'
                : ($knownError->getCode() === 1002 ? 'node_limit_exceeded' : 'unsupported_element');
            $this->state->recordFailure();
            return OmmlConversionResult::failed($code, $knownError->getMessage(), $rawLinear);
        } catch (\Throwable) {
            $this->state->recordFailure();
            return OmmlConversionResult::failed(
                'internal_conversion_error',
                'Struktur XML rumus Word Equation rusak atau tidak dapat diproses.',
                $rawLinear
            );
        }
    }

    /**
     * @return array{nodes: list<\DOMElement>, linear: string}
     */
    private function convertChildren(
        \DOMElement $parent,
        \DOMDocument $outDoc,
        int $depth,
        int &$nodeCount,
        bool $displayMode,
        bool $inEqArr
    ): array {
        if ($depth > self::MAX_MATH_DEPTH) {
            throw new \RuntimeException(
                'Tingkat bersarang rumus Word Equation melebihi batas maksimum (' . self::MAX_MATH_DEPTH . ' lapis).',
                1001
            );
        }

        $nodes       = [];
        $linearParts = [];

        foreach ($parent->childNodes as $child) {
            if (!$child instanceof \DOMElement) {
                continue;
            }
            $converted = $this->convertElement($child, $outDoc, $depth, $nodeCount, $displayMode, $inEqArr);
            foreach ($converted['nodes'] as $n) {
                $nodes[] = $n;
            }
            if ($converted['linear'] !== '') {
                $linearParts[] = $converted['linear'];
            }
        }

        return [
            'nodes'  => $nodes,
            'linear' => implode('', $linearParts),
        ];
    }

    /**
     * Converts children of a required OMML argument slot (`m:num`, `m:den`, `m:e`, `m:sup`, etc.)
     * into a single MathML element (`<mrow>` when multiple children exist).
     *
     * @return array{node: \DOMElement, linear: string, empty: bool}
     */
    private function convertSlot(
        ?\DOMElement $slot,
        \DOMDocument $outDoc,
        int $depth,
        int &$nodeCount,
        bool $displayMode,
        bool $inEqArr = false
    ): array {
        if ($slot === null) {
            return [
                'node'   => $this->createMathElement($outDoc, 'mrow'),
                'linear' => '',
                'empty'  => true,
            ];
        }

        $res = $this->convertChildren($slot, $outDoc, $depth + 1, $nodeCount, $displayMode, $inEqArr);
        if ($res['nodes'] === []) {
            return [
                'node'   => $this->createMathElement($outDoc, 'mrow'),
                'linear' => '',
                'empty'  => true,
            ];
        }

        if (count($res['nodes']) === 1) {
            return [
                'node'   => $res['nodes'][0],
                'linear' => $res['linear'],
                'empty'  => trim($res['linear']) === '',
            ];
        }

        $mrow = $this->createMathElement($outDoc, 'mrow');
        foreach ($res['nodes'] as $n) {
            $mrow->appendChild($n);
        }

        return [
            'node'   => $mrow,
            'linear' => $res['linear'],
            'empty'  => trim($res['linear']) === '',
        ];
    }

    /**
     * @return array{nodes: list<\DOMElement>, linear: string}
     */
    private function convertElement(
        \DOMElement $el,
        \DOMDocument $outDoc,
        int $depth,
        int &$nodeCount,
        bool $displayMode,
        bool $inEqArr
    ): array {
        if ($depth > self::MAX_MATH_DEPTH) {
            throw new \RuntimeException(
                'Tingkat bersarang rumus Word Equation melebihi batas maksimum (' . self::MAX_MATH_DEPTH . ' lapis).',
                1001
            );
        }

        $nodeCount++;
        if ($nodeCount > self::MAX_MATH_NODES) {
            throw new \RuntimeException(
                'Kompleksitas rumus Word Equation melebihi batas maksimum (' . self::MAX_MATH_NODES . ' elemen).',
                1002
            );
        }

        $ns   = (string) $el->namespaceURI;
        $name = $el->localName;

        if ($ns === self::W_NS) {
            if (isset(self::IGNORED_W_ELEMENTS[$name])) {
                return ['nodes' => [], 'linear' => ''];
            }
            if (isset(self::UNWRAP_W_ELEMENTS[$name])) {
                return $this->convertChildren($el, $outDoc, $depth + 1, $nodeCount, $displayMode, $inEqArr);
            }
            if ($name === 't') {
                return $this->convertTextValue($el->textContent, null, $outDoc, $inEqArr);
            }
            if ($name === 'drawing' || $name === 'pict' || $name === 'object') {
                throw new \RuntimeException(
                    "Objek gambar/shape (<w:{$name}>) di dalam kotak Word Equation tidak didukung; letakkan gambar di luar kotak Equation.",
                    1003
                );
            }
            throw new \RuntimeException(
                "Elemen Word (<w:{$name}>) di dalam rumus Equation tidak didukung.",
                1003
            );
        }

        if ($ns !== self::M_NS) {
            throw new \RuntimeException(
                "Elemen XML asing (<{$el->tagName}>) di dalam rumus Word Equation tidak didukung.",
                1003
            );
        }

        if (isset(self::IGNORED_M_ELEMENTS[$name])) {
            return ['nodes' => [], 'linear' => ''];
        }

        return match ($name) {
            'oMathPara' => $this->convertOMathPara($el, $outDoc, $depth, $nodeCount),
            'oMath', 'e' => $this->convertGroup($el, $outDoc, $depth, $nodeCount, $displayMode, $inEqArr),
            'r'         => $this->convertRun($el, $outDoc, $inEqArr),
            't'         => $this->convertTextValue($el->textContent, null, $outDoc, $inEqArr),
            'f'         => $this->convertFraction($el, $outDoc, $depth, $nodeCount, $displayMode),
            'sSup'      => $this->convertSup($el, $outDoc, $depth, $nodeCount, $displayMode),
            'sSub'      => $this->convertSub($el, $outDoc, $depth, $nodeCount, $displayMode),
            'sSubSup'   => $this->convertSubSup($el, $outDoc, $depth, $nodeCount, $displayMode),
            'sPre'      => $this->convertPreScripts($el, $outDoc, $depth, $nodeCount, $displayMode),
            'rad'       => $this->convertRadical($el, $outDoc, $depth, $nodeCount, $displayMode),
            'nary'      => $this->convertNary($el, $outDoc, $depth, $nodeCount, $displayMode),
            'func'      => $this->convertFunc($el, $outDoc, $depth, $nodeCount, $displayMode),
            'limLow'    => $this->convertLim($el, $outDoc, $depth, $nodeCount, $displayMode, false),
            'limUpp'    => $this->convertLim($el, $outDoc, $depth, $nodeCount, $displayMode, true),
            'd'         => $this->convertDelimiter($el, $outDoc, $depth, $nodeCount, $displayMode),
            'm'         => $this->convertMatrix($el, $outDoc, $depth, $nodeCount),
            'eqArr'     => $this->convertEqArr($el, $outDoc, $depth, $nodeCount),
            'acc'       => $this->convertAccent($el, $outDoc, $depth, $nodeCount, $displayMode),
            'bar'       => $this->convertBar($el, $outDoc, $depth, $nodeCount, $displayMode),
            'groupChr'  => $this->convertGroupChr($el, $outDoc, $depth, $nodeCount, $displayMode),
            'box'       => $this->convertBox($el, $outDoc, $depth, $nodeCount, $displayMode, false),
            'borderBox' => $this->convertBox($el, $outDoc, $depth, $nodeCount, $displayMode, true),
            'phant'     => $this->convertPhantom($el, $outDoc, $depth, $nodeCount, $displayMode),
            default     => throw new \RuntimeException(
                "Konstruksi rumus Word (<m:{$name}>) belum didukung konverter MathML; ubah ke notasi standar atau gambar.",
                1003
            ),
        };
    }

    /**
     * @return array{nodes: list<\DOMElement>, linear: string}
     */
    private function convertOMathPara(
        \DOMElement $el,
        \DOMDocument $outDoc,
        int $depth,
        int &$nodeCount
    ): array {
        $mathBlocks = $this->directChildren($el, 'oMath');
        if (count($mathBlocks) <= 1) {
            return $this->convertChildren($el, $outDoc, $depth + 1, $nodeCount, true, false);
        }

        // Multiple `<m:oMath>` equations inside a single `<m:oMathPara>` -> stacked `<mtable>`
        $mtable  = $this->createMathElement($outDoc, 'mtable');
        $linears = [];
        foreach ($mathBlocks as $omath) {
            $slot = $this->convertSlot($omath, $outDoc, $depth + 1, $nodeCount, true, false);
            if ($slot['empty']) {
                continue;
            }
            $mtr = $this->createMathElement($outDoc, 'mtr');
            $mtd = $this->createMathElement($outDoc, 'mtd');
            $mtd->appendChild($slot['node']);
            $mtr->appendChild($mtd);
            $mtable->appendChild($mtr);
            $linears[] = $slot['linear'];
        }

        return $linears === []
            ? ['nodes' => [], 'linear' => '']
            : ['nodes' => [$mtable], 'linear' => implode(' ; ', $linears)];
    }

    /**
     * @return array{nodes: list<\DOMElement>, linear: string}
     */
    private function convertGroup(
        \DOMElement $el,
        \DOMDocument $outDoc,
        int $depth,
        int &$nodeCount,
        bool $displayMode,
        bool $inEqArr
    ): array {
        $res = $this->convertChildren($el, $outDoc, $depth + 1, $nodeCount, $displayMode, $inEqArr);
        if (count($res['nodes']) <= 1) {
            return $res;
        }
        $mrow = $this->createMathElement($outDoc, 'mrow');
        foreach ($res['nodes'] as $n) {
            $mrow->appendChild($n);
        }
        return ['nodes' => [$mrow], 'linear' => $res['linear']];
    }

    /**
     * @return array{nodes: list<\DOMElement>, linear: string}
     */
    private function convertRun(\DOMElement $run, \DOMDocument $outDoc, bool $inEqArr): array
    {
        $rPr   = $this->firstChild($run, 'rPr');
        $isNor = $rPr !== null && $this->firstChild($rPr, 'nor') !== null;

        $variant = null;
        if ($rPr !== null && !$isNor) {
            $sty = $this->propVal($rPr, 'sty');
            $scr = $this->propVal($rPr, 'scr');
            $variant = $this->resolveMathVariant($sty, $scr);
        }

        $texts = [];
        foreach ($run->childNodes as $child) {
            if (!$child instanceof \DOMElement) {
                continue;
            }
            if (($child->namespaceURI === self::M_NS || $child->namespaceURI === self::W_NS) && $child->localName === 't') {
                $texts[] = $child->textContent;
            }
        }

        $combined = implode('', $texts);
        if ($combined === '') {
            return ['nodes' => [], 'linear' => ''];
        }

        if ($isNor) {
            $clean = $inEqArr ? str_replace('&', '', $combined) : $combined;
            if ($clean === '') {
                return ['nodes' => [], 'linear' => ''];
            }
            $mtext = $this->createMathElement($outDoc, 'mtext', $clean);
            return ['nodes' => [$mtext], 'linear' => $clean];
        }

        return $this->convertTextValue($combined, $variant, $outDoc, $inEqArr);
    }

    /**
     * Tokenizes run text into `<mn>`, `<mo>`, `<mi>`, or `<mtext>`.
     *
     * @return array{nodes: list<\DOMElement>, linear: string}
     */
    private function convertTextValue(
        string $rawText,
        ?string $variant,
        \DOMDocument $outDoc,
        bool $inEqArr
    ): array {
        $text = $inEqArr ? str_replace('&', '', $rawText) : $rawText;
        if ($text === '') {
            return ['nodes' => [], 'linear' => ''];
        }

        // Normalize minus sign `-` in math runs into proper mathematical minus in `<mo>`, keeping ASCII in linearText
        $pattern = '/(\d+(?:[.,]\d+)?)|([\p{L}\p{M}]+)|(\s+)|(.)/u';
        preg_match_all($pattern, $text, $matches, PREG_SET_ORDER);

        $nodes = [];
        foreach ($matches as $tok) {
            $full = $tok[0];
            if (($tok[1] ?? '') !== '') {
                $nodes[] = $this->createMathElement($outDoc, 'mn', $full);
                continue;
            }
            if (($tok[2] ?? '') !== '') {
                $lower = mb_strtolower($full, 'UTF-8');
                if (isset(self::KNOWN_FUNCTIONS[$lower])) {
                    $mi = $this->createMathElement($outDoc, 'mi', $full);
                    $this->setSafeAttr($mi, 'mathvariant', 'normal');
                    $nodes[] = $mi;
                } elseif (mb_strlen($full, 'UTF-8') === 1) {
                    $mi = $this->createMathElement($outDoc, 'mi', $full);
                    if ($variant !== null) {
                        $this->setSafeAttr($mi, 'mathvariant', $variant);
                    }
                    $nodes[] = $mi;
                } else {
                    $mi = $this->createMathElement($outDoc, 'mi', $full);
                    $this->setSafeAttr($mi, 'mathvariant', $variant ?? 'normal');
                    $nodes[] = $mi;
                }
                continue;
            }
            if (($tok[3] ?? '') !== '') {
                $mspace = $this->createMathElement($outDoc, 'mspace');
                $this->setSafeAttr($mspace, 'width', '0.25em');
                $nodes[] = $mspace;
                continue;
            }

            // Single non-letter symbol / operator
            $opChar = $full === '-' ? '−' : $full;
            if (isset(self::OPERATOR_CHARS[$full]) || preg_match('/[\p{Sm}\p{So}\p{P}]/u', $full) === 1) {
                $nodes[] = $this->createMathElement($outDoc, 'mo', $opChar);
            } else {
                $nodes[] = $this->createMathElement($outDoc, 'mtext', $full);
            }
        }

        // Drop standalone leading/trailing `<mspace>` if mixed with real tokens, or keep if sole spacer
        if (count($nodes) === 1) {
            return ['nodes' => $nodes, 'linear' => $text];
        }

        $mrow = $this->createMathElement($outDoc, 'mrow');
        foreach ($nodes as $n) {
            $mrow->appendChild($n);
        }
        return ['nodes' => [$mrow], 'linear' => $text];
    }

    /**
     * @return array{nodes: list<\DOMElement>, linear: string}
     */
    private function convertFraction(
        \DOMElement $el,
        \DOMDocument $outDoc,
        int $depth,
        int &$nodeCount,
        bool $displayMode
    ): array {
        $fPr  = $this->firstChild($el, 'fPr');
        $type = $fPr !== null ? ($this->propVal($fPr, 'type') ?? 'bar') : 'bar';

        $num = $this->convertSlot($this->firstChild($el, 'num'), $outDoc, $depth, $nodeCount, $displayMode);
        $den = $this->convertSlot($this->firstChild($el, 'den'), $outDoc, $depth, $nodeCount, $displayMode);

        if ($num['empty'] && $den['empty']) {
            throw new \RuntimeException('Pecahan (<m:f>) kosong tanpa pembilang dan penyebut.', 1003);
        }

        $numLin = $this->wrapAtomIfCompound($num['linear']);
        $denLin = $this->wrapAtomIfCompound($den['linear']);

        if ($type === 'lin') {
            $mrow = $this->createMathElement($outDoc, 'mrow');
            $mrow->appendChild($num['node']);
            $mrow->appendChild($this->createMathElement($outDoc, 'mo', '/'));
            $mrow->appendChild($den['node']);
            return ['nodes' => [$mrow], 'linear' => $numLin . '/' . $denLin];
        }

        $mfrac = $this->createMathElement($outDoc, 'mfrac');
        if ($type === 'noBar') {
            $this->setSafeAttr($mfrac, 'linethickness', '0');
            $mfrac->appendChild($num['node']);
            $mfrac->appendChild($den['node']);
            return ['nodes' => [$mfrac], 'linear' => 'C(' . trim($num['linear']) . ', ' . trim($den['linear']) . ')'];
        }

        $mfrac->appendChild($num['node']);
        $mfrac->appendChild($den['node']);
        return ['nodes' => [$mfrac], 'linear' => $numLin . '/' . $denLin];
    }

    /**
     * @return array{nodes: list<\DOMElement>, linear: string}
     */
    private function convertSup(
        \DOMElement $el,
        \DOMDocument $outDoc,
        int $depth,
        int &$nodeCount,
        bool $displayMode
    ): array {
        $base = $this->convertSlot($this->firstChild($el, 'e'), $outDoc, $depth, $nodeCount, $displayMode);
        $sup  = $this->convertSlot($this->firstChild($el, 'sup'), $outDoc, $depth, $nodeCount, false);

        $msup = $this->createMathElement($outDoc, 'msup');
        $msup->appendChild($base['node']);
        $msup->appendChild($sup['node']);

        return [
            'nodes'  => [$msup],
            'linear' => $this->wrapAtomIfCompound($base['linear']) . '^' . $this->wrapScriptLinear($sup['linear']),
        ];
    }

    /**
     * @return array{nodes: list<\DOMElement>, linear: string}
     */
    private function convertSub(
        \DOMElement $el,
        \DOMDocument $outDoc,
        int $depth,
        int &$nodeCount,
        bool $displayMode
    ): array {
        $base = $this->convertSlot($this->firstChild($el, 'e'), $outDoc, $depth, $nodeCount, $displayMode);
        $sub  = $this->convertSlot($this->firstChild($el, 'sub'), $outDoc, $depth, $nodeCount, false);

        $msub = $this->createMathElement($outDoc, 'msub');
        $msub->appendChild($base['node']);
        $msub->appendChild($sub['node']);

        return [
            'nodes'  => [$msub],
            'linear' => $this->wrapAtomIfCompound($base['linear']) . '_' . $this->wrapScriptLinear($sub['linear']),
        ];
    }

    /**
     * @return array{nodes: list<\DOMElement>, linear: string}
     */
    private function convertSubSup(
        \DOMElement $el,
        \DOMDocument $outDoc,
        int $depth,
        int &$nodeCount,
        bool $displayMode
    ): array {
        $base = $this->convertSlot($this->firstChild($el, 'e'), $outDoc, $depth, $nodeCount, $displayMode);
        $sub  = $this->convertSlot($this->firstChild($el, 'sub'), $outDoc, $depth, $nodeCount, false);
        $sup  = $this->convertSlot($this->firstChild($el, 'sup'), $outDoc, $depth, $nodeCount, false);

        $msubsup = $this->createMathElement($outDoc, 'msubsup');
        $msubsup->appendChild($base['node']);
        $msubsup->appendChild($sub['node']);
        $msubsup->appendChild($sup['node']);

        return [
            'nodes'  => [$msubsup],
            'linear' => $this->wrapAtomIfCompound($base['linear'])
                . '_' . $this->wrapScriptLinear($sub['linear'])
                . '^' . $this->wrapScriptLinear($sup['linear']),
        ];
    }

    /**
     * Pre-sub/superscript (`<m:sPre>`, e.g. nuclear/chemical isotope notation `^{14}_{6}C`).
     *
     * @return array{nodes: list<\DOMElement>, linear: string}
     */
    private function convertPreScripts(
        \DOMElement $el,
        \DOMDocument $outDoc,
        int $depth,
        int &$nodeCount,
        bool $displayMode
    ): array {
        $base = $this->convertSlot($this->firstChild($el, 'e'), $outDoc, $depth, $nodeCount, $displayMode);
        $sub  = $this->convertSlot($this->firstChild($el, 'sub'), $outDoc, $depth, $nodeCount, false);
        $sup  = $this->convertSlot($this->firstChild($el, 'sup'), $outDoc, $depth, $nodeCount, false);

        $mm = $this->createMathElement($outDoc, 'mmultiscripts');
        $mm->appendChild($base['node']);
        $mm->appendChild($this->createMathElement($outDoc, 'mprescripts'));
        $mm->appendChild($sub['empty'] ? $this->createMathElement($outDoc, 'none') : $sub['node']);
        $mm->appendChild($sup['empty'] ? $this->createMathElement($outDoc, 'none') : $sup['node']);

        $linPrefix = '';
        if (!$sup['empty']) {
            $linPrefix .= '^' . $this->wrapScriptLinear($sup['linear']);
        }
        if (!$sub['empty']) {
            $linPrefix .= '_' . $this->wrapScriptLinear($sub['linear']);
        }

        return [
            'nodes'  => [$mm],
            'linear' => $linPrefix . $base['linear'],
        ];
    }

    /**
     * @return array{nodes: list<\DOMElement>, linear: string}
     */
    private function convertRadical(
        \DOMElement $el,
        \DOMDocument $outDoc,
        int $depth,
        int &$nodeCount,
        bool $displayMode
    ): array {
        $radPr   = $this->firstChild($el, 'radPr');
        $degHide = $radPr !== null && $this->isBoolPropOn($radPr, 'degHide');

        $base = $this->convertSlot($this->firstChild($el, 'e'), $outDoc, $depth, $nodeCount, $displayMode);
        $deg  = $this->convertSlot($this->firstChild($el, 'deg'), $outDoc, $depth, $nodeCount, false);

        if ($degHide || $deg['empty']) {
            $msqrt = $this->createMathElement($outDoc, 'msqrt');
            $msqrt->appendChild($base['node']);
            $radLin = mb_strlen(trim($base['linear']), 'UTF-8') <= 1
                ? '√' . trim($base['linear'])
                : '√(' . trim($base['linear']) . ')';
            return ['nodes' => [$msqrt], 'linear' => $radLin];
        }

        $mroot = $this->createMathElement($outDoc, 'mroot');
        $mroot->appendChild($base['node']);
        $mroot->appendChild($deg['node']);

        return [
            'nodes'  => [$mroot],
            'linear' => 'root(' . trim($deg['linear']) . ', ' . trim($base['linear']) . ')',
        ];
    }

    /**
     * N-ary operators (`∑`, `∏`, `∫`, `∮`, `⋃`, `⋂`) with ECMA-376 default `∫` and limit placement (`fixLimits`).
     *
     * @return array{nodes: list<\DOMElement>, linear: string}
     */
    private function convertNary(
        \DOMElement $el,
        \DOMDocument $outDoc,
        int $depth,
        int &$nodeCount,
        bool $displayMode
    ): array {
        $naryPr  = $this->firstChild($el, 'naryPr');
        $chr     = ($naryPr !== null ? $this->propVal($naryPr, 'chr') : null) ?? '∫';
        if ($chr === '') {
            $chr = '∫';
        }
        $limLoc  = $naryPr !== null ? $this->propVal($naryPr, 'limLoc') : null;
        $subHide = $naryPr !== null && $this->isBoolPropOn($naryPr, 'subHide');
        $supHide = $naryPr !== null && $this->isBoolPropOn($naryPr, 'supHide');

        $sub  = $subHide ? ['node' => $this->createMathElement($outDoc, 'mrow'), 'linear' => '', 'empty' => true]
            : $this->convertSlot($this->firstChild($el, 'sub'), $outDoc, $depth, $nodeCount, false);
        $sup  = $supHide ? ['node' => $this->createMathElement($outDoc, 'mrow'), 'linear' => '', 'empty' => true]
            : $this->convertSlot($this->firstChild($el, 'sup'), $outDoc, $depth, $nodeCount, false);
        $body = $this->convertSlot($this->firstChild($el, 'e'), $outDoc, $depth, $nodeCount, $displayMode);

        // fixLimits: `undOvr` places limits below/above; if unspecified, sum/prod/union/intersection in display mode also use under/over.
        $bigUnderOverOps = ['∑' => true, '∏' => true, '∐' => true, '⋃' => true, '⋂' => true, '⋁' => true, '⋀' => true];
        $useUnderOver    = $limLoc === 'undOvr' || ($limLoc === null && $displayMode && isset($bigUnderOverOps[$chr]));

        $opMo = $this->createMathElement($outDoc, 'mo', $chr);
        $this->setSafeAttr($opMo, 'stretchy', 'true');

        $hasSub = !$sub['empty'];
        $hasSup = !$sup['empty'];

        if ($hasSub && $hasSup) {
            $opNode = $this->createMathElement($outDoc, $useUnderOver ? 'munderover' : 'msubsup');
            $opNode->appendChild($opMo);
            $opNode->appendChild($sub['node']);
            $opNode->appendChild($sup['node']);
        } elseif ($hasSub) {
            $opNode = $this->createMathElement($outDoc, $useUnderOver ? 'munder' : 'msub');
            $opNode->appendChild($opMo);
            $opNode->appendChild($sub['node']);
        } elseif ($hasSup) {
            $opNode = $this->createMathElement($outDoc, $useUnderOver ? 'mover' : 'msup');
            $opNode->appendChild($opMo);
            $opNode->appendChild($sup['node']);
        } else {
            $opNode = $opMo;
        }

        $mrow = $this->createMathElement($outDoc, 'mrow');
        $mrow->appendChild($opNode);
        $mrow->appendChild($body['node']);

        $lin = $chr;
        if ($hasSub) {
            $lin .= '_' . $this->wrapScriptLinear($sub['linear']);
        }
        if ($hasSup) {
            $lin .= '^' . $this->wrapScriptLinear($sup['linear']);
        }
        $lin .= ' ' . trim($body['linear']);

        return ['nodes' => [$mrow], 'linear' => trim($lin)];
    }

    /**
     * @return array{nodes: list<\DOMElement>, linear: string}
     */
    private function convertFunc(
        \DOMElement $el,
        \DOMDocument $outDoc,
        int $depth,
        int &$nodeCount,
        bool $displayMode
    ): array {
        $fName = $this->convertSlot($this->firstChild($el, 'fName'), $outDoc, $depth, $nodeCount, $displayMode);
        $arg   = $this->convertSlot($this->firstChild($el, 'e'), $outDoc, $depth, $nodeCount, $displayMode);

        $mrow = $this->createMathElement($outDoc, 'mrow');
        $mrow->appendChild($fName['node']);
        $mrow->appendChild($this->createMathElement($outDoc, 'mo', "\u{2061}"));
        $mrow->appendChild($arg['node']);

        return [
            'nodes'  => [$mrow],
            'linear' => trim($fName['linear']) . '(' . trim($arg['linear']) . ')',
        ];
    }

    /**
     * @return array{nodes: list<\DOMElement>, linear: string}
     */
    private function convertLim(
        \DOMElement $el,
        \DOMDocument $outDoc,
        int $depth,
        int &$nodeCount,
        bool $displayMode,
        bool $upper
    ): array {
        $base = $this->convertSlot($this->firstChild($el, 'e'), $outDoc, $depth, $nodeCount, $displayMode);
        $lim  = $this->convertSlot($this->firstChild($el, 'lim'), $outDoc, $depth, $nodeCount, false);

        $tag  = $upper ? 'mover' : 'munder';
        $node = $this->createMathElement($outDoc, $tag);
        $node->appendChild($base['node']);
        $node->appendChild($lim['node']);

        $sep = $upper ? '^' : '_';
        return [
            'nodes'  => [$node],
            'linear' => trim($base['linear']) . $sep . '(' . trim($lim['linear']) . ')',
        ];
    }

    /**
     * Delimiters (`<m:d>`): parentheses, brackets, absolute value, determinants, or piecewise `{` with empty `endChr`.
     *
     * @return array{nodes: list<\DOMElement>, linear: string}
     */
    private function convertDelimiter(
        \DOMElement $el,
        \DOMDocument $outDoc,
        int $depth,
        int &$nodeCount,
        bool $displayMode
    ): array {
        $dPr = $this->firstChild($el, 'dPr');

        $begChr = $dPr !== null && $this->hasProp($dPr, 'begChr') ? ($this->propVal($dPr, 'begChr') ?? '') : '(';
        $endChr = $dPr !== null && $this->hasProp($dPr, 'endChr') ? ($this->propVal($dPr, 'endChr') ?? '') : ')';
        $sepChr = $dPr !== null && $this->hasProp($dPr, 'sepChr') ? ($this->propVal($dPr, 'sepChr') ?? '|') : '|';

        $eElements = $this->directChildren($el, 'e');
        $mrow      = $this->createMathElement($outDoc, 'mrow');
        $linParts  = [];

        if ($begChr !== '') {
            $openMo = $this->createMathElement($outDoc, 'mo', $begChr);
            $this->setSafeAttr($openMo, 'fence', 'true');
            $this->setSafeAttr($openMo, 'stretchy', 'true');
            $mrow->appendChild($openMo);
        }

        foreach ($eElements as $idx => $eNode) {
            if ($idx > 0 && $sepChr !== '') {
                $sepMo = $this->createMathElement($outDoc, 'mo', $sepChr);
                $this->setSafeAttr($sepMo, 'separator', 'true');
                $mrow->appendChild($sepMo);
            }
            $slot = $this->convertSlot($eNode, $outDoc, $depth, $nodeCount, $displayMode);
            $mrow->appendChild($slot['node']);
            $linParts[] = trim($slot['linear']);
        }

        if ($endChr !== '') {
            $closeMo = $this->createMathElement($outDoc, 'mo', $endChr);
            $this->setSafeAttr($closeMo, 'fence', 'true');
            $this->setSafeAttr($closeMo, 'stretchy', 'true');
            $mrow->appendChild($closeMo);
        }

        $sepLinear = $sepChr !== '' ? ' ' . $sepChr . ' ' : ', ';
        $linear    = $begChr . implode($sepLinear, $linParts) . $endChr;

        return ['nodes' => [$mrow], 'linear' => $linear];
    }

    /**
     * @return array{nodes: list<\DOMElement>, linear: string}
     */
    private function convertMatrix(
        \DOMElement $el,
        \DOMDocument $outDoc,
        int $depth,
        int &$nodeCount
    ): array {
        $mtable  = $this->createMathElement($outDoc, 'mtable');
        $rowLins = [];

        foreach ($this->directChildren($el, 'mr') as $mr) {
            $mtr      = $this->createMathElement($outDoc, 'mtr');
            $cellLins = [];
            foreach ($this->directChildren($mr, 'e') as $cell) {
                $slot = $this->convertSlot($cell, $outDoc, $depth + 1, $nodeCount, false);
                $mtd  = $this->createMathElement($outDoc, 'mtd');
                $mtd->appendChild($slot['node']);
                $mtr->appendChild($mtd);
                $cellLins[] = trim($slot['linear']);
            }
            $mtable->appendChild($mtr);
            $rowLins[] = '[' . implode(', ', $cellLins) . ']';
        }

        if ($rowLins === []) {
            throw new \RuntimeException('Matriks (<m:m>) kosong tanpa baris.', 1003);
        }

        return [
            'nodes'  => [$mtable],
            'linear' => '[' . implode('; ', $rowLins) . ']',
        ];
    }

    /**
     * @return array{nodes: list<\DOMElement>, linear: string}
     */
    private function convertEqArr(
        \DOMElement $el,
        \DOMDocument $outDoc,
        int $depth,
        int &$nodeCount
    ): array {
        $mtable = $this->createMathElement($outDoc, 'mtable');
        $this->setSafeAttr($mtable, 'columnalign', 'left');

        $eqLins = [];
        foreach ($this->directChildren($el, 'e') as $eqNode) {
            $slot = $this->convertSlot($eqNode, $outDoc, $depth + 1, $nodeCount, true, true);
            $mtr  = $this->createMathElement($outDoc, 'mtr');
            $mtd  = $this->createMathElement($outDoc, 'mtd');
            $this->setSafeAttr($mtd, 'columnalign', 'left');
            $mtd->appendChild($slot['node']);
            $mtr->appendChild($mtd);
            $mtable->appendChild($mtr);
            if (trim($slot['linear']) !== '') {
                $eqLins[] = trim($slot['linear']);
            }
        }

        if ($eqLins === []) {
            throw new \RuntimeException('Susunan persamaan (<m:eqArr>) kosong.', 1003);
        }

        return [
            'nodes'  => [$mtable],
            'linear' => implode(' ; ', $eqLins),
        ];
    }

    /**
     * @return array{nodes: list<\DOMElement>, linear: string}
     */
    private function convertAccent(
        \DOMElement $el,
        \DOMDocument $outDoc,
        int $depth,
        int &$nodeCount,
        bool $displayMode
    ): array {
        $accPr  = $this->firstChild($el, 'accPr');
        $rawChr = ($accPr !== null ? $this->propVal($accPr, 'chr') : null) ?? "\u{0302}";
        $glyph  = self::ACCENT_CHAR_MAP[$rawChr] ?? ($rawChr !== '' ? $rawChr : '^');

        $base  = $this->convertSlot($this->firstChild($el, 'e'), $outDoc, $depth, $nodeCount, $displayMode);
        $mover = $this->createMathElement($outDoc, 'mover');
        $this->setSafeAttr($mover, 'accent', 'true');
        $mover->appendChild($base['node']);

        $mo = $this->createMathElement($outDoc, 'mo', $glyph);
        $this->setSafeAttr($mo, 'stretchy', 'true');
        $mover->appendChild($mo);

        return [
            'nodes'  => [$mover],
            'linear' => trim($base['linear']) . $glyph,
        ];
    }

    /**
     * @return array{nodes: list<\DOMElement>, linear: string}
     */
    private function convertBar(
        \DOMElement $el,
        \DOMDocument $outDoc,
        int $depth,
        int &$nodeCount,
        bool $displayMode
    ): array {
        $barPr = $this->firstChild($el, 'barPr');
        $pos   = ($barPr !== null ? $this->propVal($barPr, 'pos') : null) ?? 'top';

        $base = $this->convertSlot($this->firstChild($el, 'e'), $outDoc, $depth, $nodeCount, $displayMode);
        if ($pos === 'bot') {
            $munder = $this->createMathElement($outDoc, 'munder');
            $this->setSafeAttr($munder, 'accentunder', 'true');
            $munder->appendChild($base['node']);
            $mo = $this->createMathElement($outDoc, 'mo', '_');
            $this->setSafeAttr($mo, 'stretchy', 'true');
            $munder->appendChild($mo);
            return ['nodes' => [$munder], 'linear' => '_' . trim($base['linear'])];
        }

        $mover = $this->createMathElement($outDoc, 'mover');
        $this->setSafeAttr($mover, 'accent', 'true');
        $mover->appendChild($base['node']);
        $mo = $this->createMathElement($outDoc, 'mo', '¯');
        $this->setSafeAttr($mo, 'stretchy', 'true');
        $mover->appendChild($mo);

        return ['nodes' => [$mover], 'linear' => 'bar(' . trim($base['linear']) . ')'];
    }

    /**
     * @return array{nodes: list<\DOMElement>, linear: string}
     */
    private function convertGroupChr(
        \DOMElement $el,
        \DOMDocument $outDoc,
        int $depth,
        int &$nodeCount,
        bool $displayMode
    ): array {
        $pr  = $this->firstChild($el, 'groupChrPr');
        $chr = ($pr !== null ? $this->propVal($pr, 'chr') : null) ?? '⏟';
        if ($chr === '') {
            $chr = '⏟';
        }
        $pos  = ($pr !== null ? $this->propVal($pr, 'pos') : null) ?? 'bot';
        $base = $this->convertSlot($this->firstChild($el, 'e'), $outDoc, $depth, $nodeCount, $displayMode);

        $tag  = $pos === 'top' ? 'mover' : 'munder';
        $node = $this->createMathElement($outDoc, $tag);
        $node->appendChild($base['node']);
        $mo = $this->createMathElement($outDoc, 'mo', $chr);
        $this->setSafeAttr($mo, 'stretchy', 'true');
        $node->appendChild($mo);

        return ['nodes' => [$node], 'linear' => trim($base['linear'])];
    }

    /**
     * @return array{nodes: list<\DOMElement>, linear: string}
     */
    private function convertBox(
        \DOMElement $el,
        \DOMDocument $outDoc,
        int $depth,
        int &$nodeCount,
        bool $displayMode,
        bool $bordered
    ): array {
        $base = $this->convertSlot($this->firstChild($el, 'e'), $outDoc, $depth, $nodeCount, $displayMode);
        if (!$bordered) {
            return ['nodes' => [$base['node']], 'linear' => $base['linear']];
        }

        $menclose = $this->createMathElement($outDoc, 'menclose');
        $this->setSafeAttr($menclose, 'notation', 'box');
        $menclose->appendChild($base['node']);
        return ['nodes' => [$menclose], 'linear' => trim($base['linear'])];
    }

    /**
     * @return array{nodes: list<\DOMElement>, linear: string}
     */
    private function convertPhantom(
        \DOMElement $el,
        \DOMDocument $outDoc,
        int $depth,
        int &$nodeCount,
        bool $displayMode
    ): array {
        $base  = $this->convertSlot($this->firstChild($el, 'e'), $outDoc, $depth, $nodeCount, $displayMode);
        $phant = $this->createMathElement($outDoc, 'mphantom');
        $phant->appendChild($base['node']);
        return ['nodes' => [$phant], 'linear' => $base['linear']];
    }

    // -------------------------------------------------------------------------
    // Constructive Allowlist & OOXML Property Helpers
    // -------------------------------------------------------------------------

    private function createMathElement(\DOMDocument $doc, string $tag, ?string $textContent = null): \DOMElement
    {
        if (!isset(self::ALLOWED_MATHML_TAGS[$tag])) {
            throw new \RuntimeException("Tag MathML tidak diizinkan: {$tag}", 1003);
        }

        $el = $doc->createElementNS(self::MATHML_NS, $tag);
        if ($textContent !== null && $textContent !== '') {
            $el->appendChild($doc->createTextNode($textContent));
        }

        return $el;
    }

    private function setSafeAttr(\DOMElement $el, string $attr, string $value): void
    {
        $allowed = self::ALLOWED_MATHML_ATTRS[$attr] ?? null;
        if ($allowed === null || !in_array($value, $allowed, true)) {
            return;
        }
        $el->setAttribute($attr, $value);
    }

    private function resolveMathVariant(?string $sty, ?string $scr): ?string
    {
        if ($scr === 'double-struck') {
            return 'double-struck';
        }
        if ($scr === 'frak') {
            return 'fraktur';
        }
        if ($scr === 'script') {
            return 'script';
        }
        if ($scr === 'monospace') {
            return 'monospace';
        }
        if ($scr === 'sans-serif') {
            return 'sans-serif';
        }

        return match ($sty) {
            'p'  => 'normal',
            'b'  => 'bold',
            'bi' => 'bold-italic',
            default => null,
        };
    }

    private function firstChild(\DOMElement $parent, string $localName): ?\DOMElement
    {
        foreach ($parent->childNodes as $child) {
            if ($child instanceof \DOMElement && $child->namespaceURI === self::M_NS && $child->localName === $localName) {
                return $child;
            }
        }
        return null;
    }

    /**
     * @return list<\DOMElement>
     */
    private function directChildren(\DOMElement $parent, string $localName): array
    {
        $out = [];
        foreach ($parent->childNodes as $child) {
            if ($child instanceof \DOMElement && $child->namespaceURI === self::M_NS && $child->localName === $localName) {
                $out[] = $child;
            }
        }
        return $out;
    }

    private function hasProp(\DOMElement $prNode, string $propName): bool
    {
        return $this->firstChild($prNode, $propName) !== null;
    }

    private function propVal(\DOMElement $prNode, string $propName): ?string
    {
        $prop = $this->firstChild($prNode, $propName);
        if ($prop === null) {
            return null;
        }
        if ($prop->hasAttributeNS(self::M_NS, 'val')) {
            return $prop->getAttributeNS(self::M_NS, 'val');
        }
        if ($prop->hasAttribute('m:val')) {
            return $prop->getAttribute('m:val');
        }
        if ($prop->hasAttribute('val')) {
            return $prop->getAttribute('val');
        }
        return null;
    }

    private function isBoolPropOn(\DOMElement $prNode, string $propName): bool
    {
        $prop = $this->firstChild($prNode, $propName);
        if ($prop === null) {
            return false;
        }
        $val = $this->propVal($prNode, $propName);
        if ($val === null || $val === '') {
            // In OOXML `<m:degHide/>` with omitted `@m:val` defaults to true/on!
            return true;
        }
        return !in_array(strtolower($val), ['0', 'off', 'false'], true);
    }

    private function wrapAtomIfCompound(string $linear): string
    {
        $trimmed = trim($linear);
        if ($trimmed === '' || preg_match('/^[A-Za-z0-9α-ωΑ-Ωπ]+$/u', $trimmed) === 1) {
            return $trimmed;
        }
        if (str_starts_with($trimmed, '(') && str_ends_with($trimmed, ')')) {
            return $trimmed;
        }
        return '(' . $trimmed . ')';
    }

    private function wrapScriptLinear(string $linear): string
    {
        $trimmed = trim($linear);
        if (mb_strlen($trimmed, 'UTF-8') <= 1) {
            return $trimmed;
        }
        if (str_starts_with($trimmed, '(') && str_ends_with($trimmed, ')')) {
            return $trimmed;
        }
        return '(' . $trimmed . ')';
    }

    private function extractFallbackPlainText(\DOMElement $node): string
    {
        $parts = [];
        $walker = function (\DOMNode $n) use (&$parts, &$walker): void {
            if ($n instanceof \DOMElement) {
                if (isset(self::IGNORED_W_ELEMENTS[$n->localName]) && $n->namespaceURI === self::W_NS) {
                    return;
                }
                if (($n->namespaceURI === self::M_NS || $n->namespaceURI === self::W_NS) && $n->localName === 't') {
                    $parts[] = $n->textContent;
                    return;
                }
            }
            foreach ($n->childNodes as $child) {
                $walker($child);
            }
        };
        $walker($node);
        return trim(implode('', $parts));
    }
}
