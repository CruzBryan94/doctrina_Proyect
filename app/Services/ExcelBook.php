<?php

namespace App\Services;

use DateTimeInterface;
use RuntimeException;
use ZipArchive;

/** Small OOXML writer for phase backups. Only explicitly marked formulas are executable. */
final class ExcelBook
{
    private const MAIN = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';

    private const REL = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

    private array $sheets = [];

    public static function column(int $index): string
    {
        return ($index > 26 ? self::column(intdiv($index - 1, 26)) : '').chr(65 + ($index - 1) % 26);
    }

    public static function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_XML1 | ENT_DISALLOWED | ENT_SUBSTITUTE, 'UTF-8');
    }

    public static function row(int $number, array $cells, int $height = 32, bool $hidden = false): string
    {
        $xml = '<row r="'.$number.'" ht="'.$height.'" customHeight="1" hidden="'.(int) $hidden.'">';
        foreach (array_values($cells) as $i => $cell) {
            [$value, $style, $formula] = is_array($cell) ? $cell + [1 => 0, 2 => false] : [$cell, 0, false];
            $ref = self::column($i + 1).$number;
            $tag = '<c r="'.$ref.'" s="'.$style.'"';
            if ($formula) {
                $xml .= $tag.'><f>'.self::escape($value).'</f></c>';
            } elseif ($value === null || $value === '') {
                $xml .= $tag.'/>';
            } elseif ($value instanceof DateTimeInterface) {
                $xml .= $tag.'><v>'.(25569 + intdiv(strtotime($value->format('Y-m-d').' UTC'), 86400)).'</v></c>';
            } elseif (is_int($value) || is_float($value)) {
                $xml .= $tag.'><v>'.$value.'</v></c>';
            } else {
                $text = preg_replace('/_(x[0-9a-f]{4}_)/i', '_x005F_$1', (string) $value);
                $xml .= $tag.' t="inlineStr"><is><t xml:space="preserve">'.self::escape($text).'</t></is></c>';
            }
        }

        return $xml.'</row>';
    }

    public function sheet(string $name, array $widths, string $rows, string $options = '', bool $freeze = true, ?array $freezePane = null, ?array $print = null): void
    {
        $cols = '';
        foreach (array_values($widths) as $i => $width) {
            $n = $i + 1;
            $cols .= '<col min="'.$n.'" max="'.$n.'" width="'.abs($width).'" customWidth="1" hidden="'.(int) ($width < 0).'"/>';
        }
        [$x, $y] = $freezePane ?? [1, 3];
        $activePane = $x && $y ? 'bottomRight' : ($y ? 'bottomLeft' : 'topRight');
        $pane = $freeze ? '<pane xSplit="'.(int) $x.'" ySplit="'.(int) $y.'" topLeftCell="'.self::column($x + 1).($y + 1).'" activePane="'.$activePane.'" state="frozen"/>' : '';
        $sheetPr = $print ? '<sheetPr><pageSetUpPr fitToPage="1"/></sheetPr>' : '';
        $printXml = $print ? '<printOptions horizontalCentered="1"/><pageMargins left="0.25" right="0.25" top="0.35" bottom="0.35" header="0.15" footer="0.15"/>'
            .'<pageSetup paperSize="8" orientation="landscape" fitToWidth="1" fitToHeight="1"/>' : '';
        $this->sheets[$name] = '<worksheet xmlns="'.self::MAIN.'">'.$sheetPr.'<sheetViews><sheetView showGridLines="0" workbookViewId="0">'
            .$pane.'</sheetView></sheetViews><cols>'.$cols.'</cols><sheetData>'.$rows.'</sheetData>'.$options.$printXml.'</worksheet>';
    }

    public function save(string $file): void
    {
        $zip = new ZipArchive;
        if ($zip->open($file, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('No se pudo crear el archivo Excel.');
        }
        $package = 'http://schemas.openxmlformats.org/package/2006';
        $type = 'application/vnd.openxmlformats-officedocument.spreadsheetml.';
        $rels = '<Relationships xmlns="'.$package.'/relationships">';
        $zip->addFromString('_rels/.rels', $rels.'<Relationship Id="rId1" Type="'.self::REL.'/officeDocument" Target="xl/workbook.xml"/></Relationships>');
        $types = '<Types xmlns="'.$package.'/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="'.$type.'sheet.main+xml"/>'
            .'<Override PartName="/xl/styles.xml" ContentType="'.$type.'styles+xml"/>';
        $zip->addFile(resource_path('excel/styles.xml'), 'xl/styles.xml');
        $rels .= '<Relationship Id="styles" Type="'.self::REL.'/styles" Target="styles.xml"/>';
        $book = '<workbook xmlns="'.self::MAIN.'" xmlns:r="'.self::REL.'"><sheets>';
        $id = 0;
        foreach ($this->sheets as $name => $xml) {
            $id++;
            $path = "worksheets/sheet$id.xml";
            $zip->addFromString('xl/'.$path, $xml);
            $types .= '<Override PartName="/xl/'.$path.'" ContentType="'.$type.'worksheet+xml"/>';
            $rels .= '<Relationship Id="rId'.$id.'" Type="'.self::REL.'/worksheet" Target="'.$path.'"/>';
            $book .= '<sheet name="'.self::escape($name).'" sheetId="'.$id.'" r:id="rId'.$id.'"/>';
        }
        $zip->addFromString('xl/workbook.xml', $book.'</sheets><calcPr calcMode="auto" fullCalcOnLoad="1"/></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', $rels.'</Relationships>');
        $zip->addFromString('[Content_Types].xml', $types.'</Types>');
        if (! $zip->close()) {
            throw new RuntimeException('No se pudo guardar el archivo Excel.');
        }
    }
}
