<?php

namespace App\Services;

use RuntimeException;

final class DoctrinalMapWorkbook
{
    public function build(array $report, string $file): void
    {
        $columns = [];
        foreach ($report['groups'] as $groupIndex => $group) {
            foreach ($group['rows'] as $row) {
                $columns[] = ['group' => $groupIndex, 'category' => $group['name'], 'row' => $row];
            }
        }
        $last = max(2, 1 + count($columns) * 3);
        if ($last > 16384) {
            throw new RuntimeException('El mapa supera el límite de columnas de Excel.');
        }
        $widths = [32];
        $categories = [['Tipo de Manual', 13]];
        $subcategories = [[null, 13]];
        $fields = [[null, 13]];
        $merges = ['A3:A5', 'A1:'.ExcelBook::column($last).'1', 'A2:'.ExcelBook::column($last).'2'];
        foreach ($columns as $index => $column) {
            $start = 2 + $index * 3;
            $widths = [...$widths, 44, 19, 20];
            $sameGroup = $index > 0 && $columns[$index - 1]['group'] === $column['group'];
            $categories = [...$categories, [$sameGroup ? null : $column['category'], 13], [null, 13], [null, 13]];
            $subcategories = [...$subcategories, [$column['row']['name'], 13], [null, 13], [null, 13]];
            $fields = [...$fields, ['Nombre', 13], ['Código', 13], ['Fase', 13]];
            $merges[] = ExcelBook::column($start).'4:'.ExcelBook::column($start + 2).'4';
            if (! $sameGroup) {
                $end = $index;
                while (isset($columns[$end + 1]) && $columns[$end + 1]['group'] === $column['group']) {
                    $end++;
                }
                $merges[] = ExcelBook::column($start).'3:'.ExcelBook::column(4 + $end * 3).'3';
            }
        }
        if (! $columns) {
            $widths[] = 24;
        }
        $rows = ExcelBook::row(1, [[$report['map']['name'], 12]], 30)
            .ExcelBook::row(2, [[$report['counts']['total'].' manuales · '.$report['counts']['unclassified'].' por clasificar', 14]], 22)
            .ExcelBook::row(3, $categories, 30).ExcelBook::row(4, $subcategories, 36).ExcelBook::row(5, $fields, 22);
        $number = 6;
        $styles = ['published' => 9, 'planning' => 10, 'in_progress' => 11, 'unknown' => 14];
        foreach ($report['types'] as $type) {
            $start = $number;
            $length = max([1, ...array_map(fn ($column) => count($column['row']['cells'][$type['id']]), $columns)]);
            for ($i = 0; $i < $length; $i++, $number++) {
                if ($number > 1048560) {
                    throw new RuntimeException('El mapa supera el límite de filas de Excel.');
                }
                $label = (trim($type['code'] ?? '') !== '' ? $type['code'].' · ' : '').$type['name'];
                $cells = [[$i === 0 ? $label : null, 14]];
                $height = max(30, (int) ceil(mb_strlen($label) / 28) * 15);
                foreach ($columns as $column) {
                    $manual = $column['row']['cells'][$type['id']][$i] ?? null;
                    $style = $manual ? $styles[$manual['statusKey']] : 14;
                    $cells[] = [$manual ? (string) $manual['name'] : null, $style];
                    $cells[] = [$manual && $manual['code'] !== null ? (string) $manual['code'] : null, $style];
                    $cells[] = [$manual['phaseLabel'] ?? null, $style];
                    if ($manual) {
                        $height = max($height, (int) ceil(mb_strlen($manual['name']) / 38) * 16 + 8);
                    }
                }
                $rows .= ExcelBook::row($number, $cells, min(409, $height));
            }
            if ($number - 1 > $start) {
                $merges[] = 'A'.$start.':A'.($number - 1);
            }
        }
        $number++;
        $rows .= ExcelBook::row($number, [['Leyenda', 12]], 24);
        $merges[] = 'A'.$number.':'.ExcelBook::column($last).$number;
        foreach ($report['legend'] as $key => $entry) {
            $number++;
            $text = $entry['label'].' ('.$report['counts'][$key].')';
            foreach ($entry['abbreviations'] ?? [] as $abbr => $label) {
                $text .= ' · '.$abbr.': '.$label;
            }
            $rows .= ExcelBook::row($number, [[$text, $styles[$key]]], 22);
            $merges[] = 'A'.$number.':'.ExcelBook::column($last).$number;
        }
        $mergeXml = '<mergeCells count="'.count($merges).'">';
        foreach ($merges as $range) {
            $mergeXml .= '<mergeCell ref="'.$range.'"/>';
        }
        $book = new ExcelBook;
        $book->sheet('Mapa', $widths, $rows, $mergeXml.'</mergeCells>', true, [1, 5], ['landscape' => true]);
        $book->save($file);
    }
}
