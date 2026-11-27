<?php

namespace App\Libraries\WordImport;

/**
 * Memilah hasil parser jadi tiga keranjang: soal yang masuk, soal yang kembar,
 * dan soal yang ditolak karena formatnya bermasalah.
 *
 * Deteksi kembar memakai sidik jari komposit (teks soal + referensi gambar soal
 * + tipe + seluruh opsi/gambar opsi/kunci jawaban/pasangan), sehingga dua soal
 * dengan kalimat perintah yang sama (mis. "Pilihlah opsi dibawah ini") tetapi
 * opsi, gambar, atau kunci jawabannya berbeda TIDAK lagi dibuang sebagai duplikat.
 */
class WordImportTriage
{
    private WordImportValidator $validator;

    public function __construct(?WordImportValidator $validator = null)
    {
        $this->validator = $validator ?? new WordImportValidator();
    }

    /**
     * @param array<int, array<string, mixed>>        $questions hasil WordQuestionParser::parse()
     * @param array<int, array<string, mixed>|string> $existing  daftar soal yang sudah ada di subjek tujuan
     *                                                           (struktur penuh dari WordImporter, atau string
     *                                                           deskripsi untuk kompatibilitas pemanggil lama)
     *
     * @return array{
     *     accepted: array<int, array<string, mixed>>,
     *     duplicates: array<int, array{soal: string, alasan: string}>,
     *     rejected: array<int, array{soal: string, alasan: string[]}>
     * }
     */
    public function classify(array $questions, array $existing = []): array
    {
        $seenComposite = [];
        $seenLegacyText = [];

        foreach ($existing as $item) {
            if (is_array($item)) {
                $fp = $this->questionFingerprint($item);
                if ($fp !== null) {
                    $seenComposite[$fp] = 'subjek';
                }
            } elseif (is_string($item)) {
                $legacy = $this->textOnlyFingerprint($item);
                if ($legacy !== null) {
                    $seenLegacyText[$legacy] = 'subjek';
                }
            }
        }

        $accepted = [];
        $duplicates = [];
        $rejected = [];

        $errorsPerQuestion = $this->validator->validateEach($questions);

        foreach ($questions as $index => $q) {
            $snippet = $this->validator->snippet($q['question']);
            $errors = $errorsPerQuestion[$index] ?? [];

            if ($errors !== []) {
                $rejected[] = [
                    'soal'   => $snippet,
                    'alasan' => array_map(fn (string $e) => $this->trimSnippetPrefix($e, $snippet), array_values($errors)),
                ];
                continue;
            }

            $compositeFp = $this->questionFingerprint($q);
            $duplicateSource = null;

            if ($compositeFp !== null && isset($seenComposite[$compositeFp])) {
                $duplicateSource = $seenComposite[$compositeFp];
            } elseif ($seenLegacyText !== []) {
                $legacyFp = $this->textOnlyFingerprint((string) $q['question']);
                if ($legacyFp !== null && isset($seenLegacyText[$legacyFp])) {
                    $duplicateSource = $seenLegacyText[$legacyFp];
                }
            }

            if ($duplicateSource !== null) {
                $duplicates[] = [
                    'soal'   => $snippet,
                    'alasan' => $duplicateSource === 'subjek'
                        ? 'Sudah ada di subjek tujuan.'
                        : 'Ditulis lebih dari sekali di dokumen ini.',
                ];
                continue;
            }

            if ($compositeFp !== null) {
                $seenComposite[$compositeFp] = 'dokumen';
            }
            $accepted[] = $q;
        }

        return ['accepted' => $accepted, 'duplicates' => $duplicates, 'rejected' => $rejected];
    }

    /**
     * Membuang awalan 'Soal "..." ' dari pesan validator: di daftar hasil,
     * teks soalnya sudah tampil sebagai judul barisnya sendiri, jadi mengulangnya
     * di dalam alasan cuma bikin panjang.
     */
    private function trimSnippetPrefix(string $message, string $snippet): string
    {
        $prefix = 'Soal "' . $snippet . '" ';
        if (!str_starts_with($message, $prefix)) {
            return $message;
        }

        $rest = substr($message, strlen($prefix));

        return mb_strtoupper(mb_substr($rest, 0, 1)) . mb_substr($rest, 1);
    }

    /**
     * Sidik jari komposit satu soal: mencakup teks soal ternormalisasi, daftar
     * gambar pada soal, tipe soal, serta seluruh isi jawaban/kunci/pasangan.
     *
     * @param array<string, mixed> $q
     */
    public function questionFingerprint(array $q): ?string
    {
        $questionHtml = (string) ($q['question'] ?? '');
        $qText = $this->normalizeText($questionHtml);
        $qImgs = $this->extractImageRefs($questionHtml);
        $qMath = $this->extractMathSignatures($questionHtml);

        if ($qText === '' && $qImgs === [] && $qMath === []) {
            return null;
        }

        $type = (int) ($q['type'] ?? 1);
        $payload = [
            'type' => $type,
            'text' => $qText,
            'imgs' => $qImgs,
            'math' => $qMath,
        ];

        if ($type === 1 || $type === 2) {
            $correctSet = [];
            foreach ($q['correct'] ?? [] as $letter) {
                $correctSet[(string) $letter] = true;
            }
            $items = [];
            foreach ($q['options'] ?? [] as $letter => $optHtml) {
                $optStr = (string) $optHtml;
                $items[] = [
                    't' => $this->normalizeText($optStr),
                    'i' => $this->extractImageRefs($optStr),
                    'm' => $this->extractMathSignatures($optStr),
                    'c' => isset($correctSet[(string) $letter]),
                ];
            }
            usort($items, static fn (array $a, array $b): int => [$a['t'], $a['i'], $a['m'], $a['c']] <=> [$b['t'], $b['i'], $b['m'], $b['c']]);
            $payload['options'] = $items;
        } elseif ($type === 3) {
            $payload['mode'] = (string) ($q['answer_mode'] ?? 'exact');
            $payload['key'] = $this->normalizeText((string) ($q['answer_key'] ?? ''));
        } elseif ($type === 4 || $type === 5) {
            $pairs = [];
            foreach ($q['matches'] ?? [] as $pair) {
                $pairs[] = [
                    $this->normalizeText((string) ($pair['left'] ?? '')),
                    $this->normalizeText((string) ($pair['right'] ?? '')),
                ];
            }
            $payload['pairs'] = $pairs;
        }

        return hash('sha256', json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }

    /**
     * Sidik jari teks-saja khusus kompatibilitas pemanggil lama yang hanya
     * mengirimkan string deskripsi soal ke $existing.
     */
    private function textOnlyFingerprint(string $description): ?string
    {
        $text = $this->normalizeText($description);

        return $text === '' ? null : $text;
    }

    private function normalizeText(string $html): string
    {
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES, 'UTF-8');
        $text = trim(preg_replace('/[\pZ\s]+/u', ' ', $text) ?? '');

        return mb_strtolower($text);
    }

    /**
     * Mengekstrak identitas berkas gambar (<img src="...">) dalam urutan kemunculan
     * agar soal dengan teks identik tetapi gambar berbeda menghasilkan sidik jari berbeda.
     *
     * @return string[]
     */
    private function extractImageRefs(string $html): array
    {
        if ($html === '' || stripos($html, '<img') === false) {
            return [];
        }

        $refs = [];
        if (preg_match_all('/<img\b[^>]*\bsrc\s*=\s*(?:"([^"]+)"|\'([^\']+)\')/i', $html, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $m) {
                $src = trim($m[1] !== '' ? $m[1] : ($m[2] ?? ''));
                if ($src === '') {
                    continue;
                }
                $clean = preg_split('/[#?]/', $src, 2)[0] ?? $src;
                $refs[] = strtolower(basename($clean));
            }
        }

        return $refs;
    }

    /**
     * Mengekstrak struktur kanonik elemen `<math>...</math>` agar dua soal dengan
     * teks identik tetapi struktur rumus berbeda (mis. `<msup>x,2</msup>` vs
     * `<msub>x,2</msub>`) tidak mengalami tabrakan sidik jari akibat `strip_tags()`.
     *
     * @return string[]
     */
    private function extractMathSignatures(string $html): array
    {
        if ($html === '' || stripos($html, '<math') === false) {
            return [];
        }

        $sigs = [];
        if (preg_match_all('/<math\b[^>]*>.*?<\/math>/isu', $html, $matches)) {
            foreach ($matches[0] as $rawMath) {
                $normalized = preg_replace('/>\s+</u', '><', trim($rawMath)) ?? trim($rawMath);
                $sigs[]     = strtolower(preg_replace('/\s+/u', ' ', $normalized) ?? $normalized);
            }
        }

        return $sigs;
    }
}
