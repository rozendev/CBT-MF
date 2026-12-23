<?php

declare(strict_types=1);

namespace App\Libraries\WordImport\RichContent;

/**
 * Isolated helper for resolving OOXML `<w:gridSpan>` (`colspan`) and
 * `<w:vMerge>` (`rowspan`) on Word tables without ever throwing or allocating
 * unbounded grid memory.
 *
 * Pair tables (`Menjodohkan` / `Benar/Salah`) continue to read raw rows and
 * fail-closed via `E008` when `has_merged_cells` is `true`.
 */
final class DocxTableSpanHelper
{
    public const W_NS          = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';
    public const MAX_SPAN      = 32;
    public const MAX_GRID_COLS = 64;

    private RichContentState $state;

    public function __construct(?RichContentState $state = null)
    {
        $this->state = $state ?? new RichContentState();
    }

    /**
     * Reads `w:gridSpan` and `w:vMerge` metadata from a `<w:tc>` element.
     *
     * @return array{grid_span: int, v_merge: ?string}
     */
    public function extractCellSpanMeta(\DOMElement $tcNode, \DOMXPath $xpath): array
    {
        $tcPr = $xpath->query('./w:tcPr', $tcNode)?->item(0);
        if (!$tcPr instanceof \DOMElement) {
            return ['grid_span' => 1, 'v_merge' => null];
        }

        $gridSpan = 1;
        $gsNode   = $xpath->query('./w:gridSpan', $tcPr)?->item(0);
        if ($gsNode instanceof \DOMElement) {
            $rawVal = $gsNode->getAttributeNS(self::W_NS, 'val');
            if ($rawVal === '') {
                $rawVal = $gsNode->getAttribute('w:val') ?: $gsNode->getAttribute('val');
            }
            if (is_numeric($rawVal) && (int) $rawVal > 1) {
                $gridSpan = (int) $rawVal;
            }
        }

        $vMerge = null;
        $vmNode = $xpath->query('./w:vMerge', $tcPr)?->item(0);
        if ($vmNode instanceof \DOMElement) {
            $rawVm = $vmNode->getAttributeNS(self::W_NS, 'val');
            if ($rawVm === '') {
                $rawVm = $vmNode->getAttribute('w:val') ?: $vmNode->getAttribute('val');
            }
            // ECMA-376 §17.4.84: omitted `w:val` on `<w:vMerge/>` means `continue`.
            $vMerge = strtolower(trim($rawVm)) === 'restart' ? 'restart' : 'continue';
        }

        return [
            'grid_span' => $gridSpan,
            'v_merge'   => $vMerge,
        ];
    }

    /**
     * Resolves `colspan`/`rowspan` grid layout and renders safe HTML `<table>`.
     *
     * @param array<int, array<int, array{html: string, grid_span?: int, v_merge?: ?string}>> $cellMatrix
     *
     * @return array{html: string, has_merged_cells: bool, warnings: list<string>}
     */
    public function renderHtmlTable(array $cellMatrix): array
    {
        // Tetap laporkan has_merged_cells walau CBT_WORD_RICH_CONTENT=0 agar tabel pasangan
        // Menjodohkan / Benar-Salah dengan merge cell tetap ditolak E008 (fail-closed).
        if ($this->state->isDisabled()) {
            $hasMerged = false;
            foreach ($cellMatrix as $cells) {
                foreach ($cells as $cell) {
                    if ((int) ($cell['grid_span'] ?? 1) > 1 || ($cell['v_merge'] ?? null) !== null) {
                        $hasMerged = true;
                        break 2;
                    }
                }
            }
            return [
                'html'             => $this->buildFlatHtml($cellMatrix),
                'has_merged_cells' => $hasMerged,
                'warnings'         => [],
            ];
        }

        $renderedRows   = [];
        $activeVMerges  = [];
        $hasMergedCells = false;
        $warnings       = [];
        $clampedWarned  = false;

        foreach ($cellMatrix as $rIdx => $cells) {
            $renderedRows[$rIdx] = [];
            $gridCol = 0;

            foreach ($cells as $cell) {
                $html    = (string) ($cell['html'] ?? '');
                $rawSpan = (int) ($cell['grid_span'] ?? 1);
                $vMerge  = $cell['v_merge'] ?? null;

                if ($rawSpan > 1) {
                    $hasMergedCells = true;
                }
                if ($rawSpan > self::MAX_SPAN && !$clampedWarned) {
                    $warnings[]    = 'Lebar gabungan kolom tabel (colspan) dibatasi maksimum ' . self::MAX_SPAN . ' kolom.';
                    $clampedWarned = true;
                }
                $colspan = max(1, min(self::MAX_SPAN, $rawSpan));

                if ($gridCol >= self::MAX_GRID_COLS) {
                    $renderedRows[$rIdx][] = [
                        'html'    => $html,
                        'colspan' => 1,
                        'rowspan' => 1,
                    ];
                    $gridCol++;
                    continue;
                }

                $endCol = min(self::MAX_GRID_COLS - 1, $gridCol + $colspan - 1);

                if ($vMerge === 'continue') {
                    $hasMergedCells = true;
                    $origin = $activeVMerges[$gridCol] ?? null;

                    if (
                        is_array($origin)
                        && $origin['last_row'] === $rIdx - 1
                        && $origin['start_col'] === $gridCol
                        && $origin['colspan'] === $colspan
                    ) {
                        $origRow  = $origin['row'];
                        $origCell = $origin['cell'];
                        if ($renderedRows[$origRow][$origCell]['rowspan'] < self::MAX_SPAN) {
                            $renderedRows[$origRow][$origCell]['rowspan']++;
                        }
                        if (trim(strip_tags($html)) !== '' || stripos($html, '<img') !== false) {
                            $existingHtml = $renderedRows[$origRow][$origCell]['html'];
                            $renderedRows[$origRow][$origCell]['html'] = $existingHtml !== ''
                                ? $existingHtml . '<br>' . $html
                                : $html;
                        }
                        for ($c = $gridCol; $c <= $endCol; $c++) {
                            $activeVMerges[$c]['last_row'] = $rIdx;
                        }
                        $gridCol += $colspan;
                        continue;
                    }
                    // Orphan `vMerge="continue"` without matching `restart` above -> degrade safely to 1x1 cell
                }

                // Clear stale active vertical merges in spanned columns
                for ($c = $gridCol; $c <= $endCol; $c++) {
                    unset($activeVMerges[$c]);
                }

                $cellIdx = count($renderedRows[$rIdx]);
                $renderedRows[$rIdx][] = [
                    'html'    => $html,
                    'colspan' => $colspan,
                    'rowspan' => 1,
                ];

                if ($vMerge === 'restart') {
                    $mergeMeta = [
                        'row'       => $rIdx,
                        'cell'      => $cellIdx,
                        'start_col' => $gridCol,
                        'colspan'   => $colspan,
                        'last_row'  => $rIdx,
                    ];
                    for ($c = $gridCol; $c <= $endCol; $c++) {
                        $activeVMerges[$c] = $mergeMeta;
                    }
                }

                $gridCol += $colspan;
            }
        }

        $html = '<div class="table-responsive my-3"><table class="table table-bordered table-sm" style="border-collapse: collapse; width: 100%;" border="1">';
        foreach ($renderedRows as $rowCells) {
            if ($rowCells === []) {
                continue;
            }
            $html .= '<tr>';
            foreach ($rowCells as $rc) {
                $attrs = '';
                if ($rc['colspan'] > 1) {
                    $attrs .= ' colspan="' . (int) $rc['colspan'] . '"';
                }
                if ($rc['rowspan'] > 1) {
                    $attrs .= ' rowspan="' . (int) $rc['rowspan'] . '"';
                }
                $html .= '<td' . $attrs . ' style="padding: 8px; border: 1px solid #dee2e6;">' . $rc['html'] . '</td>';
            }
            $html .= '</tr>';
        }
        $html .= '</table></div>';

        return [
            'html'             => $html,
            'has_merged_cells' => $hasMergedCells,
            'warnings'         => $warnings,
        ];
    }

    /**
     * @param array<int, array<int, array{html: string}>> $cellMatrix
     */
    private function buildFlatHtml(array $cellMatrix): string
    {
        $html = '<div class="table-responsive my-3"><table class="table table-bordered table-sm" style="border-collapse: collapse; width: 100%;" border="1">';
        foreach ($cellMatrix as $cells) {
            $html .= '<tr>';
            foreach ($cells as $cell) {
                $html .= '<td style="padding: 8px; border: 1px solid #dee2e6;">' . ($cell['html'] ?? '') . '</td>';
            }
            $html .= '</tr>';
        }
        $html .= '</table></div>';
        return $html;
    }
}
