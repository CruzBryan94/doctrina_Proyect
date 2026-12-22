<?php

namespace App\Services;

use Dompdf\FontMetrics;
use Barryvdh\DomPDF\PDF;
use RuntimeException;

final class DoctrinalMapPdfPages
{
    public function render(array $report): PDF
    {
        $layout = $this->build($report, app('dompdf.wrapper')->getDomPDF()->getFontMetrics());
        $height = $layout['height'];
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $pdf = app('dompdf.wrapper')->loadView('report.doctrinal-map', compact('report', 'layout'))
                ->setPaper([0, 0, $layout['width'], $height]);
            $pdf->render();
            if ($pdf->getDomPDF()->getCanvas()->get_page_count() === 1) {
                return $pdf;
            }
            $height = (int) ceil($height * 1.5);
        }

        throw new RuntimeException('No se pudo ajustar el mapa a una sola lámina PDF.');
    }

    public function build(array $report, FontMetrics $metrics): array
    {
        $font = $metrics->getFont('DejaVu Sans', 'normal');
        $bold = $metrics->getFont('DejaVu Sans', 'bold');
        $columns = [];
        $headers = [];
        $columnWidth = 204;
        $typeWidth = 156;
        $headerLines = 1;
        foreach ($report['groups'] as $groupIndex => $group) {
            $headers[] = ['group' => $groupIndex, 'name' => $group['name'], 'span' => count($group['rows'])];
            foreach ($group['rows'] as $row) {
                $columns[] = ['subcategory' => $row['name'], 'cells' => $row['cells']];
                $headerLines = max($headerLines, $this->lines($row['name'], $columnWidth - 24, $metrics, $bold, 13));
            }
        }
        $rows = [];
        $contentHeight = 130 + $headerLines * 18;
        foreach ($report['types'] as $typeIndex => $type) {
            $type['accent'] = DoctrinalMapReport::ACCENTS[$typeIndex % count(DoctrinalMapReport::ACCENTS)];
            $cells = [];
            $rowHeight = 36 + 18 * $this->lines($type['name'], $typeWidth - 30, $metrics, $font, 13);
            foreach ($columns as $column) {
                $cell = $column['cells'][$type['id']];
                $height = 16;
                foreach ($cell as &$manual) {
                    $code = trim($manual['code'] ?? '') !== '' ? $manual['code'] : 'Sin código';
                    $titleLines = $this->lines($manual['name'], $columnWidth - 40, $metrics, $bold, 14);
                    $codeLines = $this->lines($code.' · '.$manual['phaseAbbr'], $columnWidth - 40, $metrics, $font, 11);
                    $height += $titleLines * 19 + $codeLines * 15 + 30;
                    if (! empty($manual['coverFile'])) {
                        $size = @getimagesize($manual['coverFile']);
                        if ($size && $size[0] > 0 && $size[1] > 0) {
                            // Match the HTML card's available width and proportional height limit.
                            $maxWidth = $columnWidth - 38;
                            $maxHeight = $maxWidth * 320 / 161;
                            $scale = min($maxWidth / $size[0], $maxHeight / $size[1]);
                            $manual['coverWidth'] = round($size[0] * $scale, 2);
                            $manual['coverHeight'] = round($size[1] * $scale, 2);
                            $height += $manual['coverHeight'] + 6;
                        } else {
                            $manual['coverFile'] = null;
                        }
                    }
                }
                unset($manual);
                $cells[] = $cell;
                $rowHeight = max($rowHeight, $height);
            }
            $rows[] = ['type' => $type, 'cells' => $cells];
            $contentHeight += $rowHeight;
        }

        return [
            'width' => 64 + $typeWidth + max(1, count($columns)) * $columnWidth,
            'height' => (int) ceil(($contentHeight + 180) * 1.2),
            'columnWidth' => $columnWidth, 'typeWidth' => $typeWidth,
            'columns' => $columns, 'headers' => $headers, 'rows' => $rows,
        ];
    }

    private function lines(string $text, float $width, FontMetrics $metrics, string $font, float $size): int
    {
        $lines = 1;
        $line = '';
        foreach (preg_split('/\s+/u', trim($text)) ?: [] as $word) {
            $candidate = $line === '' ? $word : $line.' '.$word;
            if ($metrics->getTextWidth($candidate, $font, $size) <= $width) {
                $line = $candidate;
                continue;
            }
            if ($line !== '') {
                $lines++;
            }
            $line = '';
            foreach (mb_str_split($word) as $character) {
                if ($line !== '' && $metrics->getTextWidth($line.$character, $font, $size) > $width) {
                    $lines++;
                    $line = '';
                }
                $line .= $character;
            }
        }

        return $lines;
    }
}
