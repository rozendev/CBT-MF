<?php

namespace App\Libraries\TmfImport;

/**
 * Maps normalized TMF questions (types 1..4 + TMF AKM extensions) into CBT-MF's
 * native 5 explicit question types (`1` PG, `2` PG Kompleks, `3` Esai/Isian,
 * `4` Menjodohkan/Urutan, `5` Benar/Salah).
 */
final class TmfQuestionMapper
{
    /**
     * @param array<string, mixed> $tmfQuestion
     * @param 'type2'|'type5'      $untaggedMcmaMode
     * @return array{
     *   ok: bool,
     *   reason?: string,
     *   question?: array<string, mixed>,
     *   warnings: list<string>
     * }
     */
    public static function map(array $tmfQuestion, string $untaggedMcmaMode = 'type5'): array
    {
        $stemInfo = TmfHtmlSanitizer::cleanQuestionStem((string) ($tmfQuestion['description'] ?? ''));
        $warnings = $stemInfo['warnings'];
        $stemHtml = $stemInfo['html'];

        if ($stemHtml === '' || trim(strip_tags($stemHtml, '<img><math><svg>')) === '' && ! preg_match('/<(img|math|svg)\b/i', $stemHtml)) {
            return [
                'ok'       => false,
                'reason'   => 'Teks pertanyaan kosong setelah pembersihan tag TMF.',
                'warnings' => $warnings,
            ];
        }

        $explanation = TmfHtmlSanitizer::cleanAnswerHtml((string) ($tmfQuestion['explanation'] ?? ''), $warnings);
        $difficulty  = $stemInfo['difficulty'] ?? max(1, min(10, (int) ($tmfQuestion['difficulty'] ?? 1)));
        $timer       = $stemInfo['timer'] ?? max(0, (int) ($tmfQuestion['timer'] ?? 0));
        $autoNext    = $stemInfo['auto_next'] || ! empty($tmfQuestion['auto_next']);
        $isEnabled   = array_key_exists('enabled', $tmfQuestion) ? (bool) $tmfQuestion['enabled'] : true;
        $rawType     = (int) ($tmfQuestion['type'] ?? 1);
        $rawAnswers  = is_array($tmfQuestion['answers'] ?? null) ? $tmfQuestion['answers'] : [];

        // Keep only enabled answers (unless all are disabled, in which case keep all)
        $enabledAnswers = array_values(array_filter($rawAnswers, static fn ($a) => ! empty($a['enabled'])));
        $activeAnswers  = $enabledAnswers !== [] ? $enabledAnswers : $rawAnswers;

        // ── TMF Type 3 (Text: Manual Essay vs Auto-Graded Short Answer) ──
        if ($rawType === 3 || $stemInfo['force_essay']) {
            if ($stemInfo['force_essay'] || $activeAnswers === []) {
                return [
                    'ok'       => true,
                    'warnings' => $warnings,
                    'question' => [
                        'type'        => 3,
                        'answer_mode' => 'manual',
                        'description' => $stemHtml,
                        'explanation' => $explanation,
                        'difficulty'  => $difficulty,
                        'timer'       => $timer,
                        'auto_next'   => $autoNext ? 1 : 0,
                        'is_enabled'  => $isEnabled ? 1 : 0,
                        'answers'     => [],
                    ],
                ];
            }

            // Pick first non-empty key (prefer is_right=true if marked, else position 1)
            $keyText = '';
            foreach ($activeAnswers as $ans) {
                if (! empty($ans['is_right'])) {
                    $cand = TmfHtmlSanitizer::toPlainSingleLine((string) ($ans['description'] ?? ''));
                    if ($cand !== '') {
                        $keyText = $cand;
                        break;
                    }
                }
            }
            if ($keyText === '') {
                foreach ($activeAnswers as $ans) {
                    $cand = TmfHtmlSanitizer::toPlainSingleLine((string) ($ans['description'] ?? ''));
                    if ($cand !== '') {
                        $keyText = $cand;
                        break;
                    }
                }
            }

            if ($keyText === '') {
                return [
                    'ok'       => true,
                    'warnings' => $warnings,
                    'question' => [
                        'type'        => 3,
                        'answer_mode' => 'manual',
                        'description' => $stemHtml,
                        'explanation' => $explanation,
                        'difficulty'  => $difficulty,
                        'timer'       => $timer,
                        'auto_next'   => $autoNext ? 1 : 0,
                        'is_enabled'  => $isEnabled ? 1 : 0,
                        'answers'     => [],
                    ],
                ];
            }

            return [
                'ok'       => true,
                'warnings' => $warnings,
                'question' => [
                    'type'        => 3,
                    'answer_mode' => 'exact',
                    'description' => $stemHtml,
                    'explanation' => $explanation,
                    'difficulty'  => $difficulty,
                    'timer'       => $timer,
                    'auto_next'   => $autoNext ? 1 : 0,
                    'is_enabled'  => $isEnabled ? 1 : 0,
                    'answers'     => [
                        [
                            'description' => $keyText,
                            'is_correct'  => 1,
                            'position'    => 1,
                        ],
                    ],
                ],
            ];
        }

        // ── TMF Type 4 (Menjodohkan via <div id="tmfmatchsub"> OR Step Ordering) ──
        if ($rawType === 4) {
            if (count($activeAnswers) < 2) {
                return [
                    'ok'       => false,
                    'reason'   => 'Soal menjodohkan/mengurutkan memiliki kurang dari 2 butir pasangan.',
                    'warnings' => $warnings,
                ];
            }

            $pairs     = [];
            $responses = $stemInfo['match_responses'];
            $pos       = 1;

            if ($responses !== []) {
                foreach ($activeAnswers as $idx => $ans) {
                    $left   = TmfHtmlSanitizer::toPlainSingleLine((string) ($ans['description'] ?? ''));
                    $ansPos = max(1, (int) ($ans['position'] ?? ($idx + 1)));
                    $right  = $responses[$ansPos - 1] ?? ($responses[$idx] ?? '');
                    if ($left === '' || $right === '') {
                        continue;
                    }
                    $pairs[] = [
                        'description' => $left . '|::|' . $right,
                        'is_correct'  => 1,
                        'position'    => $pos++,
                    ];
                }
            } else {
                // Pure Ordering: statement on left -> "Urutan <position>" on right
                usort($activeAnswers, static fn ($a, $b) => ((int) ($a['position'] ?? 0)) <=> ((int) ($b['position'] ?? 0)));
                foreach ($activeAnswers as $idx => $ans) {
                    $left   = TmfHtmlSanitizer::toPlainSingleLine((string) ($ans['description'] ?? ''));
                    $ordNum = $idx + 1;
                    if ($left === '') {
                        continue;
                    }
                    $pairs[] = [
                        'description' => $left . '|::|Urutan ' . $ordNum,
                        'is_correct'  => 1,
                        'position'    => $pos++,
                    ];
                }
            }

            if (count($pairs) < 2) {
                return [
                    'ok'       => false,
                    'reason'   => 'Pasangan menjodohkan/urutan tidak valid setelah pembersihan.',
                    'warnings' => $warnings,
                ];
            }

            return [
                'ok'       => true,
                'warnings' => $warnings,
                'question' => [
                    'type'        => 4,
                    'answer_mode' => 'exact',
                    'description' => $stemHtml,
                    'explanation' => $explanation,
                    'difficulty'  => $difficulty,
                    'timer'       => $timer,
                    'auto_next'   => $autoNext ? 1 : 0,
                    'is_enabled'  => $isEnabled ? 1 : 0,
                    'answers'     => $pairs,
                ],
            ];
        }

        // ── TMF Type 1 (MCSA) & Type 2 (MCMA Checkbox vs Benar/Salah) ──
        $cleanOptions = [];
        $correctCount = 0;
        $pos          = 1;

        foreach ($activeAnswers as $ans) {
            $optHtml   = TmfHtmlSanitizer::cleanAnswerHtml((string) ($ans['description'] ?? ''), $warnings);
            $plainTest = trim(strip_tags($optHtml, '<img><math><svg>'));
            if ($optHtml === '' || ($plainTest === '' && ! preg_match('/<(img|math|svg)\b/i', $optHtml))) {
                continue;
            }
            $isRight = ! empty($ans['is_right']);
            if ($isRight) {
                $correctCount++;
            }
            $cleanOptions[] = [
                'html'       => $optHtml,
                'plain'      => TmfHtmlSanitizer::toPlainSingleLine((string) ($ans['description'] ?? '')),
                'is_correct' => $isRight ? 1 : 0,
                'position'   => $pos++,
            ];
        }

        if (count($cleanOptions) < 2) {
            return [
                'ok'       => false,
                'reason'   => 'Pilihan jawaban kurang dari 2 opsi valid.',
                'warnings' => $warnings,
            ];
        }

        if ($rawType === 2) {
            $useTrueFalse = false;
            if ($stemInfo['has_tmf_checkbox']) {
                $useTrueFalse = false;
            } elseif ($stemInfo['has_mcma_header'] || $correctCount === 0) {
                $useTrueFalse = true;
            } else {
                $useTrueFalse = ($untaggedMcmaMode === 'type5');
            }

            if ($useTrueFalse) {
                $tfRows = [];
                foreach ($cleanOptions as $i => $opt) {
                    $stmt = $opt['plain'] !== '' ? $opt['plain'] : ('Pernyataan ' . ($i + 1));
                    $tfRows[] = [
                        'description' => $stmt . '|::|' . ($opt['is_correct'] === 1 ? 'Benar' : 'Salah'),
                        'is_correct'  => 1,
                        'position'    => $i + 1,
                    ];
                }

                return [
                    'ok'       => true,
                    'warnings' => $warnings,
                    'question' => [
                        'type'        => 5,
                        'answer_mode' => 'exact',
                        'description' => $stemHtml,
                        'explanation' => $explanation,
                        'difficulty'  => $difficulty,
                        'timer'       => $timer,
                        'auto_next'   => $autoNext ? 1 : 0,
                        'is_enabled'  => $isEnabled ? 1 : 0,
                        'answers'     => $tfRows,
                    ],
                ];
            }

            return [
                'ok'       => true,
                'warnings' => $warnings,
                'question' => [
                    'type'        => 2,
                    'answer_mode' => 'exact',
                    'description' => $stemHtml,
                    'explanation' => $explanation,
                    'difficulty'  => $difficulty,
                    'timer'       => $timer,
                    'auto_next'   => $autoNext ? 1 : 0,
                    'is_enabled'  => $isEnabled ? 1 : 0,
                    'answers'     => array_map(static fn ($o) => [
                        'description' => $o['html'],
                        'is_correct'  => $o['is_correct'],
                        'position'    => $o['position'],
                    ], $cleanOptions),
                ],
            ];
        }

        // Default: Type 1 (MCSA)
        if ($correctCount === 0) {
            return [
                'ok'       => false,
                'reason'   => 'Soal Pilihan Ganda tidak memiliki kunci jawaban benar.',
                'warnings' => $warnings,
            ];
        }

        $targetType = $correctCount > 1 ? 2 : 1;
        if ($targetType === 2) {
            $warnings[] = 'Soal bertipe single memiliki >1 kunci benar dan dikonversi otomatis ke Pilihan Ganda Kompleks.';
        }

        return [
            'ok'       => true,
            'warnings' => $warnings,
            'question' => [
                'type'        => $targetType,
                'answer_mode' => 'exact',
                'description' => $stemHtml,
                'explanation' => $explanation,
                'difficulty'  => $difficulty,
                'timer'       => $timer,
                'auto_next'   => $autoNext ? 1 : 0,
                'is_enabled'  => $isEnabled ? 1 : 0,
                'answers'     => array_map(static fn ($o) => [
                    'description' => $o['html'],
                    'is_correct'  => $o['is_correct'],
                    'position'    => $o['position'],
                ], $cleanOptions),
            ],
        ];
    }

    /**
     * Compute canonical fingerprint of a mapped question for idempotent duplicate skipping.
     * Normalizes base64 data URIs to the deterministic `/uploads/questions/q_<sha256>.<ext>`
     * path produced by `InlineImageExtractor` so pre-commit and post-commit fingerprints match.
     *
     * @param array<string, mixed> $mappedQuestion
     */
    public static function fingerprint(array $mappedQuestion): string
    {
        $normDesc = self::normalizeDataUris((string) ($mappedQuestion['description'] ?? ''));
        $normStem = mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', strip_tags($normDesc, '<img><math>'))));
        $ansParts = [];
        foreach ($mappedQuestion['answers'] ?? [] as $a) {
            $normAns    = self::normalizeDataUris((string) ($a['description'] ?? ''));
            $ansParts[] = ((int) ($a['is_correct'] ?? 0)) . ':' . mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', strip_tags($normAns, '<img><math>'))));
        }

        return hash('sha256', ($mappedQuestion['type'] ?? 1) . '|' . ($mappedQuestion['answer_mode'] ?? 'exact') . '|' . $normStem . '|' . implode('||', $ansParts));
    }

    /**
     * Mode-agnostic signature of stem + option/statement texts so re-importing the same
     * TMF export with a different `mcma_mode` (`type2` vs `type5`) skips duplicates
     * instead of inserting a second copy of untagged MCMA questions.
     *
     * @param array<string, mixed> $mappedQuestion
     */
    public static function contentSignature(array $mappedQuestion): string
    {
        $qType = (int) ($mappedQuestion['type'] ?? 1);
        if ($qType !== 2 && $qType !== 5) {
            return self::fingerprint($mappedQuestion);
        }

        $normDesc = self::normalizeDataUris((string) ($mappedQuestion['description'] ?? ''));
        $normStem = mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', strip_tags($normDesc, '<img><math>'))));

        $stmts = [];
        foreach ($mappedQuestion['answers'] ?? [] as $a) {
            $rawAns = (string) ($a['description'] ?? '');
            $truth  = (int) ($a['is_correct'] ?? 0);
            if ($qType === 5 && str_contains($rawAns, '|::|')) {
                [$rawAns, $verdict] = explode('|::|', $rawAns, 2);
                $truth = (mb_strtolower(trim($verdict)) === 'benar') ? 1 : 0;
            }
            $normAns = self::normalizeDataUris($rawAns);
            $stmts[] = $truth . ':' . mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', strip_tags($normAns, '<img><math>'))));
        }

        return hash('sha256', 'mcma_tf|' . $normStem . '||' . implode('||', $stmts));
    }

    private static function normalizeDataUris(string $html): string
    {
        if ($html === '' || stripos($html, 'data:image/') === false) {
            return $html;
        }

        $allowed = [
            'image/png'  => 'png',
            'image/jpeg' => 'jpg',
            'image/jpg'  => 'jpg',
            'image/gif'  => 'gif',
            'image/webp' => 'webp',
        ];

        return (string) preg_replace_callback(
            '/data:image\/([a-zA-Z0-9.+-]+);base64,([A-Za-z0-9+\/=\s]+)/',
            static function (array $m) use ($allowed): string {
                $mime = 'image/' . strtolower($m[1]);
                if (! isset($allowed[$mime])) {
                    return $m[0];
                }
                $raw = base64_decode((string) preg_replace('/\s+/', '', $m[2]), true);
                if ($raw === false || $raw === '' || strlen($raw) > 5 * 1024 * 1024) {
                    return $m[0];
                }

                return '/uploads/questions/q_' . hash('sha256', $raw) . '.' . $allowed[$mime];
            },
            $html
        );
    }
}
