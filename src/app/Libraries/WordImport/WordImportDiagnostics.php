<?php

namespace App\Libraries\WordImport;

/**
 * Mesin diagnostik gaya `rustc` & deteksi anomali ber-threshold tinggi untuk
 * impor soal Word (.docx).
 *
 * Memisahkan dengan tegas:
 * - `errors` (E001..E010): kesalahan keras (delimiter tidak seimbang, tipe/struktur
 *   tidak valid) yang WAJIB menolak dokumen sebelum masuk DB (fail-closed).
 * - `anomalies` (W001..W005): sinyal kuat kemungkinan human-error (threshold
 *   tinggi agar minim false-positive) yang ditampilkan jelas di gerbang konfirmasi.
 */
final class WordImportDiagnostics
{
    private WordImportValidator $validator;

    public function __construct(?WordImportValidator $validator = null)
    {
        $this->validator = $validator ?? new WordImportValidator();
    }

    /**
     * @param array<int, array<string, mixed>>                   $questions
     * @param array<int, array<string, mixed>>                   $parserDiagnostics
     * @param array<int, array{paragraph: int, text: string}>    $orphanLines
     *
     * @return array{
     *     errors: array<int, array<string, mixed>>,
     *     anomalies: array<int, array<string, mixed>>,
     *     error_messages: string[]
     * }
     */
    public function analyze(array $questions, array $parserDiagnostics = [], array $orphanLines = []): array
    {
        $errors = [];
        $anomalies = [];

        foreach ($parserDiagnostics as $diag) {
            if (($diag['severity'] ?? 'error') === 'error') {
                $errors[] = $diag;
            } else {
                $anomalies[] = $diag;
            }
        }

        if ($questions === [] && $errors === []) {
            $errors[] = [
                'code'      => 'E003',
                'severity'  => 'error',
                'paragraph' => null,
                'snippet'   => '(dokumen)',
                'message'   => 'Tidak ada soal yang terdeteksi di dalam dokumen.',
                'help'      => 'Awali setiap soal dengan nomor (mis. "1. Teks soal") atau bungkus soal panjang dengan "/" dan "\\".',
            ];
        }

        foreach ($questions as $index => $q) {
            foreach ($this->validateQuestionStructured($q, $index + 1) as $err) {
                $errors[] = $err;
            }
        }

        // Deteksi anomali threshold tinggi (hanya menyala pada sinyal kuat)
        $anomalies = array_merge(
            $anomalies,
            $this->detectDelimitedSwallowedOptions($questions),
            $this->detectOptionSwallowedNextQuestion($questions),
            $this->detectMergedQuestions($questions),
            $this->detectOptionCountOutliers($questions),
            $this->detectOrphanLeadingContent($orphanLines, $questions)
        );

        $errorMessages = array_map([$this, 'formatDiagnosticLine'], $errors);

        return [
            'errors'         => $errors,
            'anomalies'      => $anomalies,
            'error_messages' => $errorMessages,
        ];
    }

    /**
     * Format satu baris ringkas bergaya `rustc` untuk fallback teks biasa / log.
     *
     * @param array<string, mixed> $diag
     */
    public function formatDiagnosticLine(array $diag): string
    {
        $prefix = (($diag['severity'] ?? 'error') === 'warning' ? 'warning' : 'error')
            . '[' . ($diag['code'] ?? 'E000') . ']';
        $loc = !empty($diag['paragraph']) ? " (Paragraf #{$diag['paragraph']})" : '';
        $line = "{$prefix}{$loc}: " . ($diag['message'] ?? '');
        if (!empty($diag['help'])) {
            $line .= ' | help: ' . $diag['help'];
        }
        return $line;
    }

    /**
     * @param array<string, mixed> $q
     * @return array<int, array<string, mixed>>
     */
    private function validateQuestionStructured(array $q, int $questionNumber): array
    {
        $snippet = $this->validator->snippet((string) ($q['question'] ?? ''));
        $paragraph = isset($q['source_paragraph']) ? (int) $q['source_paragraph'] : null;
        $type = (int) ($q['type'] ?? 3);
        $errors = [];

        if ($type === 1 || $type === 2) {
            $options = is_array($q['options'] ?? null) ? $q['options'] : [];
            $correct = is_array($q['correct'] ?? null) ? $q['correct'] : [];

            if (count($options) < 2) {
                $errors[] = [
                    'code'      => 'E004',
                    'severity'  => 'error',
                    'paragraph' => $paragraph,
                    'snippet'   => $snippet,
                    'message'   => "Soal #{$questionNumber} \"{$snippet}\" hanya punya " . count($options) . ' pilihan jawaban (minimal 2).',
                    'help'      => 'Tambahkan minimal 2 opsi (mis. A. ... dan B. ...) atau hapus huruf opsi jika memang dimaksudkan sebagai Esai.',
                ];
            }

            if ($correct === []) {
                $errors[] = [
                    'code'      => 'E005',
                    'severity'  => 'error',
                    'paragraph' => $paragraph,
                    'snippet'   => $snippet,
                    'message'   => "Soal #{$questionNumber} \"{$snippet}\" belum memiliki kunci jawaban bertanda (*).",
                    'help'      => 'Tambahkan tanda bintang "*" tepat di depan huruf opsi yang benar (contoh: *B. Jawaban Benar).',
                ];
            }

            foreach ($q['duplicate_letters'] ?? [] as $letter) {
                $errors[] = [
                    'code'      => 'E006',
                    'severity'  => 'error',
                    'paragraph' => $paragraph,
                    'snippet'   => $snippet,
                    'message'   => "Soal #{$questionNumber} \"{$snippet}\" memiliki huruf opsi duplikat \"{$letter}\".",
                    'help'      => "Perbaiki huruf opsi \"{$letter}\" yang ganda agar tidak saling menimpa.",
                ];
            }

            $blank = [];
            foreach ($options as $letter => $text) {
                if ($this->isBlankHtml((string) $text)) {
                    $blank[] = (string) $letter;
                }
            }
            if ($blank !== []) {
                $daftar = implode(', ', $blank);
                $errors[] = [
                    'code'      => 'E007',
                    'severity'  => 'error',
                    'paragraph' => $paragraph,
                    'snippet'   => $snippet,
                    'message'   => "Soal #{$questionNumber} \"{$snippet}\" memiliki opsi kosong tanpa teks/gambar: {$daftar}.",
                    'help'      => "Isi teks atau gambar pada opsi {$daftar}, atau hapus opsi yang kosong.",
                ];
            }
        } elseif ($type === 4 || $type === 5) {
            $label = $type === 5 ? 'Benar/Salah' : 'Menjodohkan';
            $matches = is_array($q['matches'] ?? null) ? $q['matches'] : [];
            if (!empty($q['pair_table_has_merge'])) {
                $errors[] = [
                    'code'      => 'E008',
                    'severity'  => 'error',
                    'paragraph' => $paragraph,
                    'snippet'   => $snippet,
                    'message'   => "Soal #{$questionNumber} \"{$snippet}\" bertipe {$label} menggunakan sel gabungan (merge cell / colspan / rowspan) pada tabel pasangan.",
                    'help'      => "Pisahkan seluruh sel gabungan (Unmerge Cells) agar tabel pasangan {$label} murni terdiri dari 2 kolom datar.",
                ];
            }
            if ($matches === []) {
                $errors[] = [
                    'code'      => 'E008',
                    'severity'  => 'error',
                    'paragraph' => $paragraph,
                    'snippet'   => $snippet,
                    'message'   => "Soal #{$questionNumber} \"{$snippet}\" bertipe {$label} tetapi tidak ditemukan tabel pasangan di bawahnya.",
                    'help'      => "Letakkan tabel Word 2 kolom tepat di bawah baris \"Tipe: {$label}\".",
                ];
            } else {
                foreach ($matches as $pair) {
                    $left = trim((string) ($pair['left'] ?? ''));
                    $right = trim((string) ($pair['right'] ?? ''));
                    $leftLabel = $left === '' ? '(kosong)' : "\"{$left}\"";
                    $rightLabel = $right === '' ? '(kosong)' : "\"{$right}\"";

                    if ($left === '' || $right === '') {
                        $errors[] = [
                            'code'      => 'E008',
                            'severity'  => 'error',
                            'paragraph' => $paragraph,
                            'snippet'   => $snippet,
                            'message'   => "Soal #{$questionNumber} \"{$snippet}\" baris pasangan {$leftLabel} → {$rightLabel} tidak lengkap.",
                            'help'      => 'Lengkapi kolom kiri dan kanan pada baris tabel tersebut, atau hapus baris kosongnya.',
                        ];
                        continue;
                    }
                    if (str_contains($left, '|::|') || str_contains($right, '|::|')) {
                        $errors[] = [
                            'code'      => 'E008',
                            'severity'  => 'error',
                            'paragraph' => $paragraph,
                            'snippet'   => $snippet,
                            'message'   => "Soal #{$questionNumber} \"{$snippet}\" baris pasangan {$leftLabel} → {$rightLabel} memuat pemisah internal \"|::|\".",
                            'help'      => 'Hapus teks "|::|" dari sel tabel tersebut.',
                        ];
                        continue;
                    }
                    if ($type === 5 && !in_array(mb_strtolower($right), ['benar', 'salah'], true)) {
                        $errors[] = [
                            'code'      => 'E009',
                            'severity'  => 'error',
                            'paragraph' => $paragraph,
                            'snippet'   => $snippet,
                            'message'   => "Soal #{$questionNumber} \"{$snippet}\" baris {$leftLabel} → {$rightLabel} bukan nilai \"Benar\"/\"Salah\" yang valid.",
                            'help'      => 'Ubah kolom kanan menjadi tepat "Benar" atau "Salah".',
                        ];
                    }
                }
            }
        }

        return $errors;
    }

    /**
     * W001: Di dalam blok `/ ... \` terdeteksi set opsi berurutan (A. lalu B.),
     * sinyal kuat bahwa penutup `\` ditaruh setelah opsi (bukan sebelum opsi A).
     *
     * @param array<int, array<string, mixed>> $questions
     * @return array<int, array<string, mixed>>
     */
    private function detectDelimitedSwallowedOptions(array $questions): array
    {
        $warnings = [];
        foreach ($questions as $index => $q) {
            if (empty($q['is_delimited']) || empty($q['delimited_lines'])) {
                continue;
            }
            $lines = $q['delimited_lines'];
            $hasA = false;
            $hasB = false;
            $hasStarOption = false;

            foreach ($lines as $line) {
                $plain = trim(html_entity_decode(strip_tags((string) $line), ENT_QUOTES, 'UTF-8'));
                if (preg_match('/^(\*?)([A-Ea-e])\s*[.\-):]+\s+\S/u', $plain, $m) === 1) {
                    $letter = strtoupper($m[2]);
                    if ($letter === 'A') {
                        $hasA = true;
                    } elseif ($letter === 'B') {
                        $hasB = true;
                    }
                    if ($m[1] === '*') {
                        $hasStarOption = true;
                    }
                }
            }

            // Threshold tinggi: wajib ada A. DAN B. (dan soal tidak punya opsi di luar, atau ada opsi ber-*)
            if ($hasA && $hasB && (empty($q['options']) || $hasStarOption)) {
                $num = $index + 1;
                $snippet = $this->validator->snippet((string) $q['question']);
                $warnings[] = [
                    'code'      => 'W001',
                    'severity'  => 'warning',
                    'paragraph' => $q['source_paragraph'] ?? null,
                    'snippet'   => $snippet,
                    'message'   => "Soal #{$num} \"{$snippet}\" tampak memiliki pilihan jawaban (A, B, ...) yang ikut terbungkus di dalam \"/ ... \\\".",
                    'help'      => 'Pindahkan penutup "\\" ke sebelum opsi A agar pilihan ganda terbaca sebagai opsi, bukan teks soal.',
                ];
            }
        }
        return $warnings;
    }

    /**
     * W002: Opsi terakhir pada soal PG panjangnya ekstrem (>= 220 karakter DAN
     * >= 5x rata-rata opsi lain) serta memuat `?` atau baris bernomor baru.
     *
     * @param array<int, array<string, mixed>> $questions
     * @return array<int, array<string, mixed>>
     */
    private function detectOptionSwallowedNextQuestion(array $questions): array
    {
        $warnings = [];
        foreach ($questions as $index => $q) {
            $options = is_array($q['options'] ?? null) ? $q['options'] : [];
            if (count($options) < 2) {
                continue;
            }

            $keys = array_keys($options);
            $lastKey = end($keys);
            $lastHtml = (string) $options[$lastKey];
            $lastPlain = $this->plainText($lastHtml);
            $lastLen = mb_strlen($lastPlain);

            if ($lastLen < 220) {
                continue;
            }

            $otherLens = [];
            foreach ($options as $k => $v) {
                if ($k === $lastKey) {
                    continue;
                }
                $otherLens[] = max(1, mb_strlen($this->plainText((string) $v)));
            }
            $avgOther = array_sum($otherLens) / count($otherLens);

            $hasQuestionCue = str_contains($lastPlain, '?')
                || preg_match('/<br>\s*\p{Nd}+\s*[.\-):]/u', $lastHtml) === 1;

            if ($lastLen >= $avgOther * 5 && $hasQuestionCue) {
                $num = $index + 1;
                $snippet = $this->validator->snippet((string) $q['question']);
                $warnings[] = [
                    'code'      => 'W002',
                    'severity'  => 'warning',
                    'paragraph' => $q['source_paragraph'] ?? null,
                    'snippet'   => $snippet,
                    'message'   => "Opsi {$lastKey} pada Soal #{$num} \"{$snippet}\" jauh lebih panjang ({$lastLen} karakter) dari opsi lain dan mengandung tanda tanya/nomor.",
                    'help'      => 'Periksa apakah teks soal berikutnya ikut menempel ke opsi terakhir karena lupa memberi nomor soal baru.',
                ];
            }
        }
        return $warnings;
    }

    /**
     * W003: Indikasi 2 soal tergabung (mis. 2 baris `Jawaban:` dalam 1 soal).
     *
     * @param array<int, array<string, mixed>> $questions
     * @return array<int, array<string, mixed>>
     */
    private function detectMergedQuestions(array $questions): array
    {
        $warnings = [];
        foreach ($questions as $index => $q) {
            $num = $index + 1;
            if ((int) ($q['jawaban_count'] ?? 0) >= 2) {
                $snippet = $this->validator->snippet((string) $q['question']);
                $warnings[] = [
                    'code'      => 'W003',
                    'severity'  => 'warning',
                    'paragraph' => $q['source_paragraph'] ?? null,
                    'snippet'   => $snippet,
                    'message'   => "Soal #{$num} \"{$snippet}\" memiliki lebih dari satu baris \"Jawaban:\" ({$q['jawaban_count']} kali).",
                    'help'      => 'Periksa apakah ada dua soal esai yang tergabung karena lupa memberi nomor soal di antaranya.',
                ];
            }
        }
        return $warnings;
    }

    /**
     * W004: Outlier jumlah opsi PG dalam satu dokumen (threshold tinggi: >= 4 soal PG,
     * >= 75% seragam pada jumlah opsi N, lalu ada soal yang menyimpang >= 2 dari N).
     *
     * @param array<int, array<string, mixed>> $questions
     * @return array<int, array<string, mixed>>
     */
    private function detectOptionCountOutliers(array $questions): array
    {
        $mcCounts = [];
        foreach ($questions as $index => $q) {
            $type = (int) ($q['type'] ?? 3);
            if ($type === 1 || $type === 2) {
                $mcCounts[$index] = count($q['options'] ?? []);
            }
        }

        if (count($mcCounts) < 4) {
            return [];
        }

        $freq = array_count_values($mcCounts);
        arsort($freq);
        $dominantCount = (int) array_key_first($freq);
        $dominantFreq = (int) reset($freq);

        if (($dominantFreq / count($mcCounts)) < 0.75) {
            return [];
        }

        $warnings = [];
        foreach ($mcCounts as $index => $count) {
            if (abs($count - $dominantCount) >= 2) {
                $num = $index + 1;
                $q = $questions[$index];
                $snippet = $this->validator->snippet((string) $q['question']);
                $warnings[] = [
                    'code'      => 'W004',
                    'severity'  => 'warning',
                    'paragraph' => $q['source_paragraph'] ?? null,
                    'snippet'   => $snippet,
                    'message'   => "Soal #{$num} \"{$snippet}\" memiliki {$count} opsi, padahal mayoritas soal di dokumen ini memiliki {$dominantCount} opsi.",
                    'help'      => 'Cek apakah ada opsi yang terlewat atau paragraf lain ikut terbaca sebagai opsi.',
                ];
            }
        }

        return $warnings;
    }

    /**
     * W005: Teks substansial tertinggal sebelum soal pertama (threshold tinggi:
     * >= 120 karakter atau >= 3 paragraf non-judul sebelum soal #1).
     *
     * @param array<int, array{paragraph: int, text: string}> $orphanLines
     * @param array<int, array<string, mixed>>                $questions
     * @return array<int, array<string, mixed>>
     */
    private function detectOrphanLeadingContent(array $orphanLines, array $questions): array
    {
        if ($orphanLines === [] || $questions === []) {
            return [];
        }

        $combined = [];
        foreach ($orphanLines as $row) {
            $plain = $this->plainText($row['text']);
            if ($plain !== '') {
                $combined[] = $plain;
            }
        }

        $totalChars = mb_strlen(implode(' ', $combined));
        if ($totalChars < 120 && count($combined) < 4) {
            return [];
        }

        $first = $orphanLines[0];
        $snippet = $this->validator->snippet($first['text']);

        return [[
            'code'      => 'W005',
            'severity'  => 'warning',
            'paragraph' => $first['paragraph'],
            'snippet'   => $snippet,
            'message'   => "Ada teks cukup panjang ({$totalChars} karakter) sebelum soal pertama yang tidak masuk ke soal mana pun.",
            'help'      => 'Jika bagian tersebut adalah wacana soal #1, awali dengan nomor soal (mis. "1.") atau bungkus dengan "/" dan "\\".',
        ]];
    }

    private function isBlankHtml(string $html): bool
    {
        if (stripos($html, '<img') !== false || stripos($html, '<math') !== false) {
            return false;
        }
        return preg_replace('/[\pZ\s]+/u', '', strip_tags($html)) === '';
    }

    private function plainText(string $html): string
    {
        $decoded = html_entity_decode(strip_tags($html), ENT_QUOTES, 'UTF-8');
        return trim(preg_replace('/[\pZ\s]+/u', ' ', $decoded) ?? '');
    }
}
