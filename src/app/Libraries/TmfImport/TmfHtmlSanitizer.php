<?php

namespace App\Libraries\TmfImport;

/**
 * Decodes TMF double-encoded HTML / tcecode BBCode, extracts TMF magic markers
 * (`[[TMF_CHECKBOX]]`, `[[DIFFICULTY=...]]`, `<div id="tmfmatchsub">`, etc.),
 * and strips active XSS vectors before text enters CBT-MF's database.
 */
final class TmfHtmlSanitizer
{
    /**
     * Extract TMF metadata tags from raw question description and return clean HTML + flags.
     *
     * @return array{
     *   html: string,
     *   difficulty: int|null,
     *   timer: int|null,
     *   auto_next: bool,
     *   has_tmf_checkbox: bool,
     *   has_mcma_header: bool,
     *   force_essay: bool,
     *   match_responses: list<string>,
     *   warnings: list<string>
     * }
     */
    public static function cleanQuestionStem(string $raw): array
    {
        $decoded  = self::decodeTmfMarkup($raw);
        $warnings = [];

        $difficulty = null;
        if (preg_match('/\[\[DIFFICULTY\s*=\s*(\d+)\]\]/i', $decoded, $m)) {
            $difficulty = max(1, min(10, (int) $m[1]));
            $decoded    = (string) preg_replace('/\[\[DIFFICULTY\s*=\s*\d+\]\]/i', '', $decoded);
        }

        $timer = null;
        if (preg_match('/\[\[QTIMER\s*=\s*(\d+)\]\]/i', $decoded, $m)) {
            $timer   = max(0, (int) $m[1]);
            $decoded = (string) preg_replace('/\[\[QTIMER\s*=\s*\d+\]\]/i', '', $decoded);
        }

        $autoNext = false;
        if (stripos($decoded, '[[AUTONEXT]]') !== false) {
            $autoNext = true;
            $decoded  = str_ireplace('[[AUTONEXT]]', '', $decoded);
        }

        $hasCheckbox = false;
        if (stripos($decoded, '[[TMF_CHECKBOX]]') !== false) {
            $hasCheckbox = true;
            $decoded     = str_ireplace('[[TMF_CHECKBOX]]', '', $decoded);
        }

        $hasMcmaHeader = false;
        if (preg_match('/\[\[MCMA_HEADER\s*:=\s*(.*?)\]\]/is', $decoded)) {
            $hasMcmaHeader = true;
            $decoded       = (string) preg_replace('/\[\[MCMA_HEADER\s*:=\s*.*?\]\]/is', '', $decoded);
        }

        $forceEssay = false;
        if (preg_match('/\[\[QTYPE\s*=\s*([A-Za-z]+)\]\]/i', $decoded, $m)) {
            if (in_array(strtolower($m[1]), ['essay', 'esay', 'esai', 'uraian'], true)) {
                $forceEssay = true;
            }
            $decoded = (string) preg_replace('/\[\[QTYPE\s*=\s*[A-Za-z]+\]\]/i', '', $decoded);
        }

        // Strip remaining TMF runtime markers
        $decoded = (string) preg_replace(
            '/\[\[(?:MAX_SEL\s*=\s*\d+|NO_RANDOM|RESPONSES_RIGHT|SIMILARITY_CORRECTION|PERC\s*=\s*\d+)\]\]/i',
            '',
            $decoded
        );

        // Extract TMF Matching target list (<div id="tmfmatchsub">...<li>...</li>...</div>)
        $matchResponses = [];
        if (preg_match('/<div\b[^>]*\bid\s*=\s*["\']tmfmatchsub["\'][^>]*>(.*?)<\/div>/is', $decoded, $mMatch)) {
            if (preg_match_all('/<li\b[^>]*>(.*?)<\/li>/is', $mMatch[1], $mLis)) {
                foreach ($mLis[1] as $liHtml) {
                    $txt = self::toPlainSingleLine($liHtml);
                    if ($txt !== '') {
                        $matchResponses[] = $txt;
                    }
                }
            }
            $decoded = str_replace($mMatch[0], '', $decoded);
        }

        $sanitized = self::sanitizeHtml($decoded, $warnings);

        return [
            'html'             => $sanitized,
            'difficulty'       => $difficulty,
            'timer'            => $timer,
            'auto_next'        => $autoNext,
            'has_tmf_checkbox' => $hasCheckbox,
            'has_mcma_header'  => $hasMcmaHeader,
            'force_essay'      => $forceEssay,
            'match_responses'  => $matchResponses,
            'warnings'         => $warnings,
        ];
    }

    /**
     * Clean an answer or explanation field from TMF.
     *
     * @param list<string> $warnings
     */
    public static function cleanAnswerHtml(string $raw, array &$warnings = []): string
    {
        $decoded = self::decodeTmfMarkup($raw);
        $decoded = (string) preg_replace('/\[\[PERC\s*=\s*\d+\]\]/i', '', $decoded);

        return self::sanitizeHtml($decoded, $warnings);
    }

    public static function toPlainSingleLine(string $htmlOrEncoded): string
    {
        $decoded = self::decodeTmfMarkup($htmlOrEncoded);
        $decoded = (string) preg_replace('/\[\[PERC\s*=\s*\d+\]\]/i', '', $decoded);
        $decoded = (string) preg_replace('/<\s*br\s*\/?>/i', ' ', $decoded);
        $plain   = html_entity_decode(strip_tags($decoded), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $plain   = str_replace(["\xC2\xA0", '|::|'], [' ', ' - '], $plain);
        $plain   = (string) preg_replace('/\s+/u', ' ', $plain);

        return trim($plain);
    }

    public static function decodeTmfMarkup(string $raw): string
    {
        if ($raw === '') {
            return '';
        }

        // TMF stores htmlentities() inside DB/XML, so decode once when HTML tags are escaped
        $decoded = html_entity_decode($raw, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        // Convert common legacy TCExam BBCode (`tcecode`) tags if present
        $bbMap = [
            '/\[b\](.*?)\[\/b\]/is'         => '<strong>$1</strong>',
            '/\[i\](.*?)\[\/i\]/is'         => '<em>$1</em>',
            '/\[u\](.*?)\[\/u\]/is'         => '<u>$1</u>',
            '/\[s\](.*?)\[\/s\]/is'         => '<s>$1</s>',
            '/\[sup\](.*?)\[\/sup\]/is'     => '<sup>$1</sup>',
            '/\[sub\](.*?)\[\/sub\]/is'     => '<sub>$1</sub>',
            '/\[small\](.*?)\[\/small\]/is' => '<small>$1</small>',
            '/\[code\](.*?)\[\/code\]/is'   => '<code>$1</code>',
            '/\[br\s*\/?\]/i'               => '<br>',
        ];
        foreach ($bbMap as $pat => $rep) {
            if (str_contains($decoded, '[')) {
                $decoded = (string) preg_replace($pat, $rep, $decoded);
            }
        }

        return trim($decoded);
    }

    /**
     * @param list<string> $warnings
     */
    public static function sanitizeHtml(string $html, array &$warnings = []): string
    {
        if ($html === '') {
            return '';
        }

        // Strip dangerous container elements along with their inner content
        $html = (string) preg_replace(
            '/<(script|iframe|object|embed|applet|form|style|link|meta|base)\b[^>]*>.*?<\/\1>/is',
            '',
            $html
        );
        $html = (string) preg_replace(
            '/<(script|iframe|object|embed|applet|form|input|button|textarea|select|link|meta|base)\b[^>]*\/?>/is',
            '',
            $html
        );

        // Strip inline event handlers (onclick=, onerror=, onload=, etc.)
        $html = (string) preg_replace('/\s+on[a-z0-9_-]+\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $html);

        // Neutralize javascript: / vbscript: / data:text/html URIs in href/src
        $html = (string) preg_replace(
            '/\b(href|src|xlink:href)\s*=\s*(["\'])\s*(?:javascript|vbscript|data\s*:\s*text\/html)[^"\']*\2/i',
            '$1="#"',
            $html
        );

        // Detect unbundled local TMF relative images (../../cache/..., ../images/...)
        if (preg_match_all('/<img\b[^>]*\bsrc\s*=\s*["\']([^"\']+)["\'][^>]*>/i', $html, $mImgs, PREG_SET_ORDER)) {
            foreach ($mImgs as $imgMatch) {
                $src = trim($imgMatch[1]);
                if (
                    $src !== ''
                    && ! str_starts_with($src, 'data:image/')
                    && ! str_starts_with($src, 'http://')
                    && ! str_starts_with($src, 'https://')
                    && ! str_starts_with($src, '/uploads/')
                ) {
                    $warnings[] = 'Gambar lokal TMF (' . basename($src) . ') tidak tertanam sebagai base64/URL publik dan perlu diunggah ulang.';
                    $html       = str_replace($imgMatch[0], '[Gambar TMF: ' . htmlspecialchars(basename($src), ENT_QUOTES, 'UTF-8') . ']', $html);
                }
            }
        }

        // Trim leading/trailing empty <br> tags left behind after stripping [[TMF_...]] markers
        $html = (string) preg_replace('/^(?:\s*<br\s*\/?>\s*)+|(?:\s*<br\s*\/?>\s*)+$/i', '', $html);

        return trim($html);
    }
}
