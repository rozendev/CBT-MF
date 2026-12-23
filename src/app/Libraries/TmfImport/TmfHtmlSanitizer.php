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

        // 1. TMF stores htmlentities() inside DB/XML; decode outer layer once
        //    (`&lt;br /&gt;` -> `<br />`, while `&amp;lt;` -> `&lt;`).
        $decoded = html_entity_decode($raw, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        // 2. TMF Word Importer (`tmf_word_import3`) + XML/JSON exporter often double- or
        //    triple-escape entities (`&amp;amp;quot;`, `&amp;amp;#39;`, `&amp;amp;amp;`).
        //    Collapse remaining `&amp;` prefixes before valid entity bodies without turning
        //    `&lt;` / `&gt;` into raw `<` / `>`.
        if (str_contains($decoded, '&amp;')) {
            $decoded = (string) preg_replace(
                '/&amp;(?:amp;)*([a-zA-Z][a-zA-Z0-9]*;|#[0-9]+;|#x[0-9a-fA-F]+;)/',
                '&$1',
                $decoded
            );
            $decoded = (string) preg_replace('/&amp;(?:amp;)+/', '&amp;', $decoded);
        }

        // 3. Decode non-structural character entities (`&quot;` -> `"`, `&#39;` -> `'`, etc.)
        //    inside HTML text nodes while keeping `<`, `>`, `&`, and `&nbsp;` HTML-safe.
        $decoded = self::decodeTextNodeEntities($decoded);

        // 4. Convert common legacy TCExam BBCode (`tcecode`) tags if present
        $bbMap = [
            '/\[b\](.*?)\[\/b\]/is'         => '<strong>$1</strong>',
            '/\[i\](.*?)\[\/i\]/is'         => '<em>$1</em>',
            '/\[u\](.*?)\[\/u\]/is'         => '<u>$1</em>',
            '/\[s\](.*?)\[\/s\]/is'         => '<s>$1</s>',
            '/\[sup\](.*?)\[\/sup\]/is'     => '<sup>$1</sup>',
            '/\[sub\](.*?)\[\/sub\]/is'     => '<sub>$1</sub>',
            '/\[small\](.*?)\[\/small\]/is' => '<small>$1</small>',
            '/\[code\](.*?)\[\/code\]/is'   => '<code>$1</code>',
            '/\[br\s*\/?\]/i'               => '<br>',
        ];
        $bbMap['/\[u\](.*?)\[\/u\]/is'] = '<u>$1</u>';
        foreach ($bbMap as $pat => $rep) {
            if (str_contains($decoded, '[')) {
                $decoded = (string) preg_replace($pat, $rep, $decoded);
            }
        }

        return trim($decoded);
    }

    /**
     * Decode character entities in text segments outside `<...>` HTML tags while keeping
     * `&lt;`, `&gt;`, `&amp;`, and `&nbsp;` escaped so math inequalities (`x+5y&lt;15`)
     * and tag attributes remain intact.
     */
    private static function decodeTextNodeEntities(string $html): string
    {
        if (! str_contains($html, '&')) {
            return $html;
        }

        $parts = preg_split('/(<[^>]*>)/s', $html, -1, PREG_SPLIT_DELIM_CAPTURE);
        if (! is_array($parts)) {
            return $html;
        }

        foreach ($parts as $idx => $segment) {
            if ($idx % 2 === 1 || ! str_contains($segment, '&')) {
                continue; // odd indices are `<...>` HTML tags
            }
            $parts[$idx] = (string) preg_replace_callback(
                '/&(?:#[0-9]+|#x[0-9a-fA-F]+|[a-zA-Z][a-zA-Z0-9]*);/',
                static function (array $m): string {
                    if (strtolower($m[0]) === '&nbsp;') {
                        return '&nbsp;';
                    }
                    $chr = html_entity_decode($m[0], ENT_QUOTES | ENT_HTML5, 'UTF-8');
                    if ($chr === $m[0]) {
                        return $m[0];
                    }

                    return match ($chr) {
                        '<'     => '&lt;',
                        '>'     => '&gt;',
                        '&'     => '&amp;',
                        default => $chr,
                    };
                },
                $segment
            );
        }

        return implode('', $parts);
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

        // Strip default Google Docs / MS Word black-on-white inline colors so Dark Mode stays readable
        if (stripos($html, 'style=') !== false) {
            $html = (string) preg_replace_callback(
                '/\sstyle\s*=\s*(["\'])(.*?)\1/is',
                static function (array $m): string {
                    $q     = $m[1];
                    $style = $m[2];
                    $style = (string) preg_replace('/\bbackground-color\s*:\s*(?:transparent|#fff(?:fff)?|white)\s*;?/i', '', $style);
                    $style = (string) preg_replace('/(?<!-)\bcolor\s*:\s*(?:#000(?:000)?|#171717|black|rgb\(\s*0\s*,\s*0\s*,\s*0\s*\))\s*;?/i', '', $style);
                    $style = trim($style, " \t\r\n;");

                    return $style === '' ? '' : (' style=' . $q . $style . $q);
                },
                $html
            );
        }

        // Trim leading/trailing empty <br> tags left behind after stripping [[TMF_...]] markers
        $html = (string) preg_replace('/^(?:\s*<br\s*\/?>\s*)+|(?:\s*<br\s*\/?>\s*)+$/i', '', $html);

        return trim($html);
    }
}
