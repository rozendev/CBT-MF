<?php

declare(strict_types=1);

namespace App\Libraries\WordImport\RichContent;

/**
 * Per-document cryptographic nonce placeholder vault.
 *
 * Keeps converted `<math>` fragments out of `WordQuestionParser` heuristics
 * (delimiter `/ ... \`, option letters, blank checks) during parsing, then
 * resolves tokens contextually per slot:
 * - HTML `<math>` in question stem & multiple-choice options
 * - Clean linear plain text in `Jawaban:` short-answer keys & pair-table cells
 */
final class MathTokenVault
{
    private string $nonce = '';

    /** @var array<int, array{mathml: string, linear: string}> */
    private array $entries = [];

    public function __construct()
    {
        $this->reset();
    }

    public function reset(): void
    {
        $this->nonce   = bin2hex(random_bytes(16));
        $this->entries = [];
    }

    public function store(string $mathml, string $linearText): string
    {
        $idx = count($this->entries);
        // Strip internal pair separator `|::|` if any linear math ever resembled it.
        $cleanLinear = str_replace('|::|', '| : : |', trim($linearText));
        if ($cleanLinear === '') {
            $cleanLinear = trim(strip_tags($mathml));
        }

        $this->entries[$idx] = [
            'mathml' => $mathml,
            'linear' => $cleanLinear,
        ];

        return '@@CBT_MATH_' . $this->nonce . '_' . $idx . '@@';
    }

    public function isEmpty(): bool
    {
        return $this->entries === [];
    }

    public function resolveHtml(string $content): string
    {
        if ($this->entries === [] || !str_contains($content, '@@CBT_MATH_' . $this->nonce . '_')) {
            return $content;
        }

        $pattern = '/@@CBT_MATH_' . preg_quote($this->nonce, '/') . '_(\d+)@@/';
        return (string) preg_replace_callback($pattern, function (array $m): string {
            $idx = (int) $m[1];
            return $this->entries[$idx]['mathml'] ?? $m[0];
        }, $content);
    }

    public function resolveLinear(string $content): string
    {
        if ($this->entries === [] || !str_contains($content, '@@CBT_MATH_' . $this->nonce . '_')) {
            return $content;
        }

        $pattern = '/@@CBT_MATH_' . preg_quote($this->nonce, '/') . '_(\d+)@@/';
        return (string) preg_replace_callback($pattern, function (array $m): string {
            $idx = (int) $m[1];
            return $this->entries[$idx]['linear'] ?? $m[0];
        }, $content);
    }

    /**
     * Resolves tokens across parsed questions according to each slot's target contract:
     * - `question` & `options[*]`: full MathML Core `<math>`
     * - `answer_key`, `matches[*][left|right]`, `delimited_lines[*]`: plain linear math text
     *
     * @param array<int, array<string, mixed>> $questions
     * @return array<int, array<string, mixed>>
     */
    public function resolveQuestions(array $questions): array
    {
        if ($this->entries === []) {
            return $questions;
        }

        foreach ($questions as &$q) {
            if (isset($q['question']) && is_string($q['question'])) {
                $q['question'] = $this->resolveHtml($q['question']);
            }

            if (isset($q['options']) && is_array($q['options'])) {
                foreach ($q['options'] as $letter => $optHtml) {
                    if (is_string($optHtml)) {
                        $q['options'][$letter] = $this->resolveHtml($optHtml);
                    }
                }
            }

            if (isset($q['answer_key']) && is_string($q['answer_key'])) {
                $q['answer_key'] = trim($this->resolveLinear($q['answer_key']));
            }

            if (isset($q['matches']) && is_array($q['matches'])) {
                foreach ($q['matches'] as $i => $pair) {
                    if (!is_array($pair)) {
                        continue;
                    }
                    if (isset($pair['left']) && is_string($pair['left'])) {
                        $q['matches'][$i]['left'] = trim($this->resolveLinear($pair['left']));
                    }
                    if (isset($pair['right']) && is_string($pair['right'])) {
                        $q['matches'][$i]['right'] = trim($this->resolveLinear($pair['right']));
                    }
                }
            }

            if (isset($q['delimited_lines']) && is_array($q['delimited_lines'])) {
                foreach ($q['delimited_lines'] as $i => $line) {
                    if (is_string($line)) {
                        $q['delimited_lines'][$i] = $this->resolveLinear($line);
                    }
                }
            }
        }
        unset($q);

        return $questions;
    }

    /**
     * Resolves tokens directly inside extracted blocks when `WordBlockExtractor`
     * is called standalone without deferred parser resolution.
     *
     * @param array<int, array<string, mixed>> $blocks
     * @return array<int, array<string, mixed>>
     */
    public function resolveBlocks(array $blocks): array
    {
        if ($this->entries === []) {
            return $blocks;
        }

        foreach ($blocks as &$block) {
            $kind = $block['kind'] ?? '';
            if ($kind === 'line' && isset($block['text']) && is_string($block['text'])) {
                $block['text'] = $this->resolveHtml($block['text']);
            } elseif ($kind === 'table') {
                if (isset($block['html']) && is_string($block['html'])) {
                    $block['html'] = $this->resolveHtml($block['html']);
                }
                if (isset($block['rows']) && is_array($block['rows'])) {
                    foreach ($block['rows'] as $rIdx => $row) {
                        if (!is_array($row)) {
                            continue;
                        }
                        foreach ($row as $cIdx => $cellText) {
                            if (is_string($cellText)) {
                                $block['rows'][$rIdx][$cIdx] = trim($this->resolveLinear($cellText));
                            }
                        }
                    }
                }
            }
        }
        unset($block);

        return $blocks;
    }
}
