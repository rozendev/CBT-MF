<?php

namespace App\Libraries\WordImport;

/**
 * Mengubah array blok terstruktur (dari WordBlockExtractor) jadi daftar soal
 * siap divalidasi & disimpan.
 *
 * Mendukung format humane biasa serta delimiter opsional `/ ... \` untuk
 * mengunci badan soal paragraf panjang/kompleks (wacana, sub-poin 1) 2),
 * bullet, tabel data, dialog) agar tidak pernah terpecah oleh heuristik.
 *
 * Lihat docs/superpowers/specs/2026-08-17-humane-word-import-format-design.md
 * dan SPECS.md untuk aturan format lengkapnya.
 */
class WordQuestionParser
{
    private const QUESTION_NUMBER_RE = '/^\p{Nd}+\s*[.\-):]+\s*(.*)$/u';
    private const OPTION_LETTER_RE   = '/^(\*?)([A-Za-zأإآابجدهو])ـ?\s*[.\-):]+\s*(.*)$/u';
    private const ARABIC_OPTION_LETTERS = [
        'أ' => 'A', 'إ' => 'A', 'آ' => 'A', 'ا' => 'A',
        'ب' => 'B', 'ج' => 'C', 'د' => 'D', 'ه' => 'E', 'و' => 'F',
    ];
    private const JAWABAN_RE         = '/^Jawaban\s*:\s*(.*)$/i';
    private const TIPE_RE            = '/^Tipe\s*:\s*(Menjodohkan|Benar\s*\/?\s*Salah|Esai|Essay|Uraian)/i';

    /** @var string[] Peringatan gambar yang muncul sebelum soal pertama terdeteksi. */
    private array $orphanWarnings = [];

    /** @var array<int, array<string, mixed>> Diagnostik struktural parser (mis. E001/E002 delimiter). */
    private array $diagnostics = [];

    /** @var array<int, array{paragraph: int, text: string}> Paragraf teks sebelum soal pertama. */
    private array $orphanLines = [];

    /** @return string[] */
    public function getOrphanWarnings(): array
    {
        return $this->orphanWarnings;
    }

    /** @return array<int, array<string, mixed>> */
    public function getDiagnostics(): array
    {
        return $this->diagnostics;
    }

    /** @return array<int, array{paragraph: int, text: string}> */
    public function getOrphanLines(): array
    {
        return $this->orphanLines;
    }

    /** @return array<int, array<string, mixed>> */
    public function parse(array $blocks): array
    {
        $this->orphanWarnings = [];
        $this->diagnostics = [];
        $this->orphanLines = [];

        $questions = [];
        $current = null;
        $section = 'none'; // 'question' | 'option' | 'after_delimited' | 'none'
        $lastOptionLetter = null;

        $inDelimitedStem = false;
        $delimitedOpenParagraph = null;
        $delimitedOpenSnippet = '';
        $paragraphNo = 0;

        foreach ($blocks as $block) {
            $blockWarnings = is_array($block['warnings'] ?? null) ? $block['warnings'] : [];

            if (($block['kind'] ?? '') === 'warning') {
                $this->attachWarnings($current, $blockWarnings);
                continue;
            }

            if ($block['kind'] === 'table') {
                $paragraphNo++;
                if ($inDelimitedStem && $current !== null) {
                    $current['question'] .= ($current['question'] !== '' ? '<br>' : '') . $block['html'];
                    $this->attachWarnings($current, $blockWarnings);
                    continue;
                }

                $wasPairTable = $current !== null
                    && ($current['declared_pair_type'] ?? null) !== null
                    && $current['matches'] === null;
                $current = $this->handleTable($current, $block);
                $this->attachWarnings($current, $blockWarnings);
                // Tabel pasangan menutup bagian soal; tabel data referensi biasa
                // tetap mempertahankan $section = 'question' agar kalimat pertanyaan
                // sesudah tabel tidak terbuang.
                if ($wasPairTable) {
                    $section = 'none';
                } elseif ($current !== null && $section === 'none') {
                    $section = 'question';
                }
                continue;
            }

            // Word menyisipkan penanda bidi yang tidak terlihat di sekitar
            // nomor/huruf daftar RTL. Penanda ini bukan bagian teks soal.
            $text = trim(preg_replace('/[\x{061C}\x{200E}\x{200F}\x{202A}-\x{202E}\x{2066}-\x{2069}]/u', '', (string) ($block['text'] ?? '')) ?? (string) ($block['text'] ?? ''));
            if ($text === '') {
                $this->attachWarnings($current, $blockWarnings);
                continue;
            }

            $paragraphNo++;

            // ── Mode Verbatim di Dalam Delimiter `/ ... \` ───────────────────
            if ($inDelimitedStem && $current !== null) {
                // Cek apakah ketemu pembuka baru sebelum penutup `\` (E001)
                $nestedOpen = $this->detectNestedDelimiterOpen($text);
                if ($nestedOpen !== null) {
                    $this->diagnostics[] = [
                        'code'      => 'E001',
                        'severity'  => 'error',
                        'paragraph' => $delimitedOpenParagraph,
                        'snippet'   => $this->snippetFrom($current['question'] !== '' ? $current['question'] : $delimitedOpenSnippet),
                        'message'   => "Pembuka \"/\" di paragraf #{$delimitedOpenParagraph} belum ditutup dengan \"\\\" sebelum pembuka baru di paragraf #{$paragraphNo}.",
                        'help'      => "Tambahkan tanda \"\\\" di akhir badan soal (sebelum opsi A atau soal berikutnya) sebelum paragraf #{$paragraphNo}.",
                    ];

                    // Pulihkan state agar error lain di dokumen tetap bisa dilaporkan
                    if ($current['question'] !== '') {
                        $questions[] = $this->finalize($current);
                    }
                    $current = $this->emptyQuestion($paragraphNo, true);
                    $this->attachWarnings($current, $blockWarnings);
                    $inDelimitedStem = true;
                    $delimitedOpenParagraph = $paragraphNo;
                    $delimitedOpenSnippet = $nestedOpen['text'];
                    $section = 'question';
                    $lastOptionLetter = null;

                    $closedSameLine = $this->extractDelimiterClose($nestedOpen['text']);
                    if ($closedSameLine !== null) {
                        $body = $closedSameLine['before'];
                        if ($body === '') {
                            $this->recordEmptyDelimitedBlock($paragraphNo);
                        } else {
                            $current['question'] = $body;
                            $current['delimited_lines'][] = $body;
                        }
                        $inDelimitedStem = false;
                        $delimitedOpenParagraph = null;
                        $section = 'after_delimited';
                    } elseif ($nestedOpen['text'] !== '') {
                        $current['question'] = $nestedOpen['text'];
                        $current['delimited_lines'][] = $nestedOpen['text'];
                    }
                    continue;
                }

                // Cek penutup `\`
                $closed = $this->extractDelimiterClose($text);
                if ($closed !== null) {
                    $before = $closed['before'];
                    if ($before !== '') {
                        $current['question'] .= ($current['question'] !== '' ? '<br>' : '') . $before;
                        $current['delimited_lines'][] = $before;
                    }
                    if ($this->isEffectivelyEmpty($current['question'])) {
                        $this->recordEmptyDelimitedBlock($delimitedOpenParagraph ?? $paragraphNo);
                    }
                    $this->attachWarnings($current, $blockWarnings);
                    $inDelimitedStem = false;
                    $delimitedOpenParagraph = null;
                    $delimitedOpenSnippet = '';
                    $section = 'after_delimited';
                    continue;
                }

                // Isi literal badan soal — nomor 1) 2), bullet, A. Yani, dll. tidak memecah soal
                $current['question'] .= ($current['question'] !== '' ? '<br>' : '') . $text;
                $current['delimited_lines'][] = $text;
                $this->attachWarnings($current, $blockWarnings);
                continue;
            }

            // ── Mode Normal (di luar `/ ... \`) ──────────────────────────────

            // Deteksi penutup `\` yatim tanpa pembuka `/` (E002), kecuali baris ini
            // sekaligus membuka dan menutup delimiter di baris yang sama (mis. `2. /Teks\`).
            $orphanClose = $this->extractDelimiterClose($text);
            if ($orphanClose !== null && !$this->lineOpensDelimiter($text)) {
                $this->diagnostics[] = [
                    'code'      => 'E002',
                    'severity'  => 'error',
                    'paragraph' => $paragraphNo,
                    'snippet'   => $this->snippetFrom($text),
                    'message'   => "Ditemukan penutup \"\\\" di paragraf #{$paragraphNo} tanpa pembuka \"/\" sebelumnya.",
                    'help'      => "Hapus tanda \"\\\" di paragraf #{$paragraphNo}, atau tambahkan pembuka \"/\" di awal badan soal tersebut.",
                ];
                $this->attachWarnings($current, $blockWarnings);
                continue;
            }

            // Pembuka `/` berdiri sendiri di satu baris
            if ($this->isStandaloneSlash($text)) {
                if ($current !== null && $section === 'question' && !$current['is_delimited']) {
                    // Melanjutkan soal saat ini ke mode verbatim (mis. `1. Perhatikan:` lalu `/` di baris berikutnya)
                    $current['is_delimited'] = true;
                    $inDelimitedStem = true;
                    $delimitedOpenParagraph = $paragraphNo;
                    $delimitedOpenSnippet = $current['question'] !== '' ? $current['question'] : '/';
                    $this->attachWarnings($current, $blockWarnings);
                    continue;
                }

                // Memulai soal baru ber-delimiter
                if ($current !== null && $current['question'] !== '') {
                    $questions[] = $this->finalize($current);
                }
                $current = $this->emptyQuestion($paragraphNo, true);
                $this->attachWarnings($current, $blockWarnings);
                $inDelimitedStem = true;
                $delimitedOpenParagraph = $paragraphNo;
                $delimitedOpenSnippet = '/';
                $section = 'question';
                $lastOptionLetter = null;
                continue;
            }

            if (preg_match(self::TIPE_RE, $text, $m)) {
                if ($current !== null) {
                    if (preg_match('/Esai|Essay|Uraian/i', $m[1])) {
                        // Esai tetap tipe 3; yang membedakannya dari isian
                        // singkat hanya cara menilainya.
                        $current['declared_answer_mode'] = 'manual';
                    } else {
                        $current['declared_pair_type'] = stripos($m[1], 'Menjodohkan') !== false ? 'MENJODOHKAN' : 'BENARSALAH';
                    }
                    $this->attachWarnings($current, $blockWarnings);
                } else {
                    $this->attachWarnings($current, $blockWarnings);
                }
                $section = 'none';
                continue;
            }

            if (preg_match(self::JAWABAN_RE, $text, $m)) {
                if ($current !== null) {
                    // Kunci isian adalah teks biasa, dibandingkan langsung
                    // dengan jawaban siswa; bukan fragmen HTML seperti opsi PG.
                    $current['answer_key'] = html_entity_decode(trim($m[1]), ENT_QUOTES, 'UTF-8');
                    $current['jawaban_count']++;
                }
                $this->attachWarnings($current, $blockWarnings);
                $section = 'none';
                continue;
            }

            $option = $current === null ? null : $this->matchOptionBoundary($block, $text);

            // Opsi menang lebih dulu kalau penandanya eksplisit ("A." / "*C.")
            // atau kalau list-nya bernomor huruf: dua-duanya bukti jauh lebih
            // kuat daripada kedalaman list, yang gampang meleset di dokumen
            // Word asli.
            if ($option === null || !$option['explicit']) {
                $questionText = $this->matchQuestionBoundary($block, $text);
                if ($questionText !== null) {
                    if ($current !== null && $current['question'] !== '') {
                        $questions[] = $this->finalize($current);
                    }

                    $openAfterNum = $this->extractLeadingSlash($questionText);
                    if ($openAfterNum !== null) {
                        $current = $this->emptyQuestion($paragraphNo, true);
                        $this->attachWarnings($current, $blockWarnings);
                        $lastOptionLetter = null;

                        $closedSameLine = $this->extractDelimiterClose($openAfterNum);
                        if ($closedSameLine !== null) {
                            $body = $closedSameLine['before'];
                            if ($this->isEffectivelyEmpty($body)) {
                                $this->recordEmptyDelimitedBlock($paragraphNo);
                            } else {
                                $current['question'] = $body;
                                $current['delimited_lines'][] = $body;
                            }
                            $section = 'after_delimited';
                        } else {
                            $inDelimitedStem = true;
                            $delimitedOpenParagraph = $paragraphNo;
                            $delimitedOpenSnippet = $openAfterNum !== '' ? $openAfterNum : $text;
                            $section = 'question';
                            if ($openAfterNum !== '') {
                                $current['question'] = $openAfterNum;
                                $current['delimited_lines'][] = $openAfterNum;
                            }
                        }
                        continue;
                    }

                    $current = $this->emptyQuestion($paragraphNo, false);
                    $current['question'] = $questionText;
                    $this->attachWarnings($current, $blockWarnings);
                    $section = 'question';
                    $lastOptionLetter = null;
                    continue;
                }
            }

            // Pembuka `/` menempel di awal paragraf tanpa nomor (mis. `/Bacalah teks...`)
            $leadingSlash = $this->extractLeadingSlash($text);
            if ($leadingSlash !== null && ($current === null || $section !== 'question')) {
                if ($current !== null && $current['question'] !== '') {
                    $questions[] = $this->finalize($current);
                }
                $current = $this->emptyQuestion($paragraphNo, true);
                $this->attachWarnings($current, $blockWarnings);
                $lastOptionLetter = null;

                $closedSameLine = $this->extractDelimiterClose($leadingSlash);
                if ($closedSameLine !== null) {
                    $body = $closedSameLine['before'];
                    if ($this->isEffectivelyEmpty($body)) {
                        $this->recordEmptyDelimitedBlock($paragraphNo);
                    } else {
                        $current['question'] = $body;
                        $current['delimited_lines'][] = $body;
                    }
                    $section = 'after_delimited';
                } else {
                    $inDelimitedStem = true;
                    $delimitedOpenParagraph = $paragraphNo;
                    $delimitedOpenSnippet = $leadingSlash !== '' ? $leadingSlash : $text;
                    $section = 'question';
                    if ($leadingSlash !== '') {
                        $current['question'] = $leadingSlash;
                        $current['delimited_lines'][] = $leadingSlash;
                    }
                }
                continue;
            }

            if ($current === null) {
                $this->orphanLines[] = ['paragraph' => $paragraphNo, 'text' => $text];
                $this->attachWarnings($current, $blockWarnings);
                continue;
            }

            if ($option !== null) {
                $letter = $option['letter'] ?? $this->nextLetter($current['options']);
                if (array_key_exists($letter, $current['options'])) {
                    // Huruf yang sama ditulis dua kali: teksnya sudah pasti
                    // saling menimpa, jadi tanda benarnya ikut menimpa juga
                    // supaya tidak tertinggal menunjuk teks yang sudah hilang.
                    $current['duplicate_letters'][$letter] = true;
                    $current['correct'] = array_values(array_diff($current['correct'], [$letter]));
                }
                $current['options'][$letter] = $option['text'];
                if ($option['is_correct']) {
                    $current['correct'][] = $letter;
                }
                $this->attachWarnings($current, $blockWarnings);
                $section = 'option';
                $lastOptionLetter = $letter;
                continue;
            }

            if ($section === 'question') {
                $current['question'] .= ($current['question'] !== '' ? '<br>' : '') . $text;
            } elseif ($section === 'option' && $lastOptionLetter !== null) {
                $current['options'][$lastOptionLetter] .= '<br>' . $text;
            }
            $this->attachWarnings($current, $blockWarnings);
        }

        if ($inDelimitedStem && $current !== null) {
            $this->diagnostics[] = [
                'code'      => 'E001',
                'severity'  => 'error',
                'paragraph' => $delimitedOpenParagraph,
                'snippet'   => $this->snippetFrom($current['question'] !== '' ? $current['question'] : $delimitedOpenSnippet),
                'message'   => "Pembuka \"/\" di paragraf #{$delimitedOpenParagraph} tidak ditutup dengan \"\\\" sampai akhir dokumen.",
                'help'      => 'Tambahkan tanda "\\" di akhir badan soal tersebut (sebelum opsi A atau di akhir soal).',
            ];
        }

        if ($current !== null && $current['question'] !== '') {
            $questions[] = $this->finalize($current);
        }

        return $questions;
    }

    /**
     * Cek apakah baris hanya berisi karakter `/` (boleh dibungkus tag inline sederhana).
     */
    private function isStandaloneSlash(string $html): bool
    {
        if (stripos($html, '<img') !== false) {
            return false;
        }
        $plain = trim(html_entity_decode(strip_tags($html), ENT_QUOTES, 'UTF-8'));
        return $plain === '/';
    }

    /**
     * Mengekstrak sisa teks setelah pembuka `/` di awal paragraf, sambil
     * mengeliminasi pemakaian inline seperti `/fonetik/`, `/uploads/foo.png`, atau `//`.
     */
    private function extractLeadingSlash(string $html): ?string
    {
        if ($this->isStandaloneSlash($html)) {
            return '';
        }

        $plain = trim(html_entity_decode(strip_tags($html), ENT_QUOTES, 'UTF-8'));
        if ($plain === '' || $plain[0] !== '/') {
            return null;
        }

        // Eliminasi `//` (komentar/URL) dan pasangan inline seperti `/a/`, `/baca/`, `/path/file`
        if (str_starts_with($plain, '//')) {
            return null;
        }
        if (preg_match('/^\/[^\/\s]+\/(?:\s|$|[.,;:!?)\]])/u', $plain) === 1) {
            return null;
        }
        if (preg_match('/^\/[A-Za-z0-9._-]+\/[A-Za-z0-9._\/-]+/u', $plain) === 1) {
            return null;
        }

        // Buang `/` terdepan dengan tetap menjaga tag inline pembuka (mis. `<b>/Teks</b>` -> `<b>Teks</b>`)
        if (preg_match('/^((?:<(?:b|i|u|s|sup|sub|span|strong|em)\b[^>]*>\s*)*)\/\s*(.*)$/su', $html, $m) === 1) {
            return trim($m[1] . $m[2]);
        }

        return null;
    }

    private function lineOpensDelimiter(string $text): bool
    {
        if ($this->extractLeadingSlash($text) !== null) {
            return true;
        }
        if (preg_match(self::QUESTION_NUMBER_RE, $text, $m) === 1) {
            return $this->extractLeadingSlash(trim($m[1])) !== null;
        }
        return false;
    }

    /**
     * Saat sudah berada di dalam blok `/ ... \`, deteksi apakah baris ini
     * jelas merupakan pembuka `/` baru (tanda lupa tutup `\` di soal sebelumnya).
     *
     * @return array{text: string}|null
     */
    private function detectNestedDelimiterOpen(string $text): ?array
    {
        if ($this->isStandaloneSlash($text)) {
            return ['text' => ''];
        }

        if (preg_match(self::QUESTION_NUMBER_RE, $text, $m) === 1) {
            $after = $this->extractLeadingSlash(trim($m[1]));
            if ($after !== null) {
                return ['text' => $after];
            }
        }

        return null;
    }

    /**
     * Mengekstrak penutup `\` jika berdiri sendiri di satu baris atau berada di
     * ujung paling akhir paragraf, sambil mengeliminasi path Windows (`C:\Users\`).
     *
     * @return array{before: string}|null
     */
    private function extractDelimiterClose(string $html): ?array
    {
        $plain = trim(html_entity_decode(strip_tags($html), ENT_QUOTES, 'UTF-8'));
        if ($plain === '' || !str_ends_with($plain, '\\')) {
            return null;
        }

        // Eliminasi path Windows seperti `C:\Users\` atau `D:\Data\`
        if (preg_match('/(?:^|[\s(\'"])[A-Za-z]:\\\\/u', $plain) === 1) {
            return null;
        }

        // Standalone `\` (tanpa gambar)
        if ($plain === '\\' && stripos($html, '<img') === false) {
            return ['before' => ''];
        }

        // Buang `\` terakhir dengan tetap menjaga tag penutup inline (mis. `<b>teks\</b>` -> `<b>teks</b>`)
        if (preg_match('/^(.*?)\\\\((?:\s*<\/(?:b|i|u|s|sup|sub|span|strong|em)>)*)$/su', $html, $m) === 1) {
            return ['before' => rtrim($m[1]) . $m[2]];
        }

        return null;
    }

    private function recordEmptyDelimitedBlock(int $paragraphNo): void
    {
        $this->diagnostics[] = [
            'code'      => 'E010',
            'severity'  => 'error',
            'paragraph' => $paragraphNo,
            'snippet'   => '/ ... \\',
            'message'   => "Blok soal \"/ ... \\\" di paragraf #{$paragraphNo} tidak berisi teks maupun gambar.",
            'help'      => 'Isi teks/gambar soal di antara "/" dan "\\", atau hapus pasangan delimiter kosong tersebut.',
        ];
    }

    private function isEffectivelyEmpty(string $html): bool
    {
        if (stripos($html, '<img') !== false || stripos($html, '<table') !== false) {
            return false;
        }
        return preg_replace('/[\pZ\s]+/u', '', strip_tags($html)) === '';
    }

    private function snippetFrom(string $html): string
    {
        $plain = html_entity_decode(strip_tags($html), ENT_QUOTES, 'UTF-8');
        $text = trim(preg_replace('/[\pZ\s]+/u', ' ', $plain) ?? '');
        if ($text === '') {
            return '(blok tanpa teks)';
        }
        return mb_strlen($text) > 55 ? mb_substr($text, 0, 55) . '...' : $text;
    }

    /** @param string[] $warnings */
    private function attachWarnings(?array &$current, array $warnings): void
    {
        if ($warnings === []) {
            return;
        }
        if ($current === null) {
            foreach ($warnings as $w) {
                $this->orphanWarnings[] = $w;
            }
            return;
        }
        foreach ($warnings as $w) {
            $current['image_warnings'][] = $w;
        }
    }

    private function handleTable(?array $current, array $block): ?array
    {
        if ($current === null) {
            return $current;
        }
        if (($current['declared_pair_type'] ?? null) !== null && $current['matches'] === null) {
            $current['matches'] = $this->rowsToMatches($block['rows']);
            if (!empty($block['has_merged_cells'])) {
                $current['pair_table_has_merge'] = true;
            }
            return $current;
        }
        $current['question'] .= ($current['question'] !== '' ? '<br>' : '') . $block['html'];
        return $current;
    }

    private function rowsToMatches(array $rows): array
    {
        $pairs = [];
        foreach (array_slice($rows, 1) as $row) {
            $left = trim($row[0] ?? '');
            $right = trim($row[1] ?? '');
            if ($left === '' && $right === '') {
                continue;
            }
            $pairs[] = ['left' => $left, 'right' => $right];
        }
        return $pairs;
    }

    private function matchQuestionBoundary(array $block, string $text): ?string
    {
        if (preg_match(self::QUESTION_NUMBER_RE, $text, $m)) {
            return trim($m[1]);
        }
        // Bullet tidak membawa nomor urut, jadi tidak pernah menandai soal baru.
        // Di dokumen Word asli, opsi sering ditulis sebagai bullet tanpa
        // diindentasi, sehingga mendarat di depth 0 -- sejajar dengan soal.
        if ($block['is_list_item']
            && $block['list_depth'] === 0
            && ($block['list_format'] ?? null) !== 'bullet') {
            return $text;
        }
        return null;
    }

    /**
     * 'explicit' menandai opsi yang pengenalnya tidak bergantung pada kedalaman
     * list: huruf yang diketik sendiri, atau list yang penomorannya memang
     * huruf (hasil AutoCorrect Word saat user mengetik "A. ").
     *
     * @return array{letter: ?string, text: string, is_correct: bool, explicit: bool}|null
     */
    private function matchOptionBoundary(array $block, string $text): ?array
    {
        $isLetterList = $block['is_list_item'] && ($block['list_format'] ?? null) === 'letter';
        $isBulletList = $block['is_list_item'] && ($block['list_format'] ?? null) === 'bullet';

        if (preg_match(self::OPTION_LETTER_RE, $text, $m)) {
            return [
                'letter'     => self::ARABIC_OPTION_LETTERS[$m[2]] ?? strtoupper($m[2]),
                'text'       => trim($m[3]),
                'is_correct' => $m[1] === '*',
                'explicit'   => true,
            ];
        }
        if ($block['is_list_item'] && ($block['list_depth'] >= 1 || $isLetterList || $isBulletList)) {
            $isCorrect = str_starts_with($text, '*');
            return [
                'letter'     => null,
                'text'       => $isCorrect ? trim(substr($text, 1)) : $text,
                'is_correct' => $isCorrect,
                'explicit'   => $isLetterList,
            ];
        }
        return null;
    }

    private function nextLetter(array $options): string
    {
        // Setelah Z lanjut ke AA, AB, ... seperti kolom spreadsheet: chr(65 + n)
        // sendirian menghasilkan '[', '\\', ']' begitu opsinya lewat 26.
        $index = count($options);
        $letter = '';
        do {
            $letter = chr(65 + $index % 26) . $letter;
            $index = intdiv($index, 26) - 1;
        } while ($index >= 0);

        return $letter;
    }

    private function emptyQuestion(?int $paragraphNo = null, bool $isDelimited = false): array
    {
        return [
            'question'             => '',
            'options'              => [],
            'correct'              => [],
            'answer_key'           => '',
            'matches'              => null,
            'duplicate_letters'    => [],
            'image_warnings'       => [],
            'declared_pair_type'   => null,
            'declared_answer_mode' => null,
            'source_paragraph'     => $paragraphNo,
            'is_delimited'         => $isDelimited,
            'delimited_lines'      => [],
            'jawaban_count'        => 0,
        ];
    }

    private function finalize(array $q): array
    {
        if ($q['declared_pair_type'] !== null) {
            $q['type'] = $q['declared_pair_type'] === 'BENARSALAH' ? 5 : 4;
            $q['matches'] = $q['matches'] ?? [];
        } elseif (!empty($q['options'])) {
            $q['type'] = count($q['correct']) > 1 ? 2 : 1;
        } else {
            $q['type'] = 3; // Esai: tidak ada opsi berlabel.
        }
        $q['answer_mode'] = 'exact';
        if ($q['type'] === 3) {
            // Sejajar dengan penanda "Tipe: Esai": tanpa kunci yang benar-benar
            // berisi, satu-satunya penilaian yang jujur adalah koreksi guru.
            // Mengizinkan exact berkunci kosong berarti mesin mencocokkan
            // persis dengan "tidak ada apa-apa" dan selalu menghasilkan 0.
            $hasKey = trim($q['answer_key']) !== '';
            $q['answer_mode'] = ($q['declared_answer_mode'] === 'manual' || !$hasKey) ? 'manual' : 'exact';
        }
        $q['duplicate_letters'] = array_keys($q['duplicate_letters']);
        $q['image_warnings'] = array_values(array_unique($q['image_warnings']));
        unset($q['declared_pair_type'], $q['declared_answer_mode']);
        return $q;
    }
}
