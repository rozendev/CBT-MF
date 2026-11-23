<?php

namespace App\Libraries\WordImport;

/**
 * Mengubah array blok terstruktur (dari WordBlockExtractor) jadi daftar soal
 * siap divalidasi & disimpan.
 *
 * Lihat docs/superpowers/specs/2026-08-17-humane-word-import-format-design.md
 * untuk aturan format lengkapnya.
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

    /** @return string[] */
    public function getOrphanWarnings(): array
    {
        return $this->orphanWarnings;
    }

    /** @return array<int, array<string, mixed>> */
    public function parse(array $blocks): array
    {
        $this->orphanWarnings = [];
        $questions = [];
        $current = null;
        $section = 'none'; // 'question' | 'option' | 'none'
        $lastOptionLetter = null;

        foreach ($blocks as $block) {
            $blockWarnings = is_array($block['warnings'] ?? null) ? $block['warnings'] : [];

            if (($block['kind'] ?? '') === 'warning') {
                $this->attachWarnings($current, $blockWarnings);
                continue;
            }

            if ($block['kind'] === 'table') {
                $current = $this->handleTable($current, $block);
                $this->attachWarnings($current, $blockWarnings);
                $section = 'none';
                continue;
            }

            // Word menyisipkan penanda bidi yang tidak terlihat di sekitar
            // nomor/huruf daftar RTL. Penanda ini bukan bagian teks soal.
            $text = trim(preg_replace('/[\x{061C}\x{200E}\x{200F}\x{202A}-\x{202E}\x{2066}-\x{2069}]/u', '', $block['text']) ?? $block['text']);
            if ($text === '') {
                $this->attachWarnings($current, $blockWarnings);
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
                    $current = $this->emptyQuestion();
                    $current['question'] = $questionText;
                    $this->attachWarnings($current, $blockWarnings);
                    $section = 'question';
                    $lastOptionLetter = null;
                    continue;
                }
            }

            if ($current === null) {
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

        if ($current !== null && $current['question'] !== '') {
            $questions[] = $this->finalize($current);
        }

        return $questions;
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

    private function emptyQuestion(): array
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
