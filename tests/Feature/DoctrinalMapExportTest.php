<?php

namespace Tests\Feature;

use App\Models\DoctrinalMap;
use App\Models\Manual;
use App\Models\ManualPhase;
use App\Models\User;
use App\Services\DoctrinalMapPdfPages;
use App\Services\DoctrinalMapReport;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use ZipArchive;

class DoctrinalMapExportTest extends TestCase
{
    use RefreshDatabase;

    private function pdfPageCount(string $pdf): int
    {
        $this->assertSame(1, preg_match('~/Type\s*/Pages\s*/Kids\s*\[[^\]]*\]\s*/Count\s*(\d+)~', $pdf, $match));

        return (int) $match[1];
    }

    private function fixture(): DoctrinalMap
    {
        $map = DoctrinalMap::firstOrCreate(['code' => 'army'], ['name' => 'Mapa de prueba']);
        $category = $map->categories()->create(['name' => 'Categoría de prueba']);
        $sub = $category->subcategories()->create(['name' => 'Subcategoría de prueba']);
        $phase = ManualPhase::create(['code' => 990, 'phase_name' => 'Investigación', 'slug' => 'research']);
        for ($i = 0; $i < 4; $i++) {
            $type = $map->manualTypes()->create(['code' => 'TEST'.$i, 'type_name' => 'Tipo '.$i]);
            foreach (['0001', '=1+1', null] as $code) {
                Manual::create(['manual_name' => 'Título largo de prueba '.$i, 'code' => $code,
                    'manual_types_id' => $type->id, 'doctrine_subcategory_id' => $sub->id,
                    'manual_phases_id' => $phase->id, 'is_active' => true]);
            }
        }

        return $map;
    }

    public function test_exports_are_authorized_and_pdf_is_one_sheet(): void
    {
        $this->seed(RoleSeeder::class);
        $map = $this->fixture();
        foreach (['pdf', 'xlsx'] as $format) {
            $this->get(route('doctrinal-maps.'.$format, 'army'))->assertRedirect(route('login'));
        }
        foreach (['pdf', 'xlsx'] as $format) {
            $url = route('doctrinal-maps.'.$format, 'army');
            $this->actingAs(User::factory()->create()->assignRole('none'))->get($url)->assertForbidden();
            $this->actingAs(User::factory()->create()->assignRole('supervisor'))->get($url)->assertOk();
        }
        $this->get('/doctrinal-maps/foreign/pdf')->assertNotFound();
        $this->get('/doctrinal-maps/publications/xlsx')->assertNotFound();
        $response = $this->get(route('doctrinal-maps.pdf', 'army'))->assertOk();
        $this->assertStringStartsWith('%PDF', $response->getContent());
        $report = app(DoctrinalMapReport::class)->build($map);
        $layout = app(DoctrinalMapPdfPages::class)->build($report, app('dompdf.wrapper')->getDomPDF()->getFontMetrics());
        $this->assertGreaterThan(0, $layout['width']);
        $this->assertSame(1, $this->pdfPageCount($response->getContent()));
        $ids = [];
        foreach ($layout['rows'] as $row) {
            foreach ($row['cells'] as $cell) {
                foreach ($cell as $manual) {
                    $ids[] = $manual['id'];
                }
            }
        }
        $this->assertCount(12, $ids);
        $this->assertCount(12, array_unique($ids));
    }

    public function test_workbook_has_valid_xml_text_codes_merges_and_frozen_headers(): void
    {
        $this->seed(RoleSeeder::class);
        $this->fixture();
        $response = $this->actingAs(User::factory()->create()->assignRole('admin'))
            ->get(route('doctrinal-maps.xlsx', 'army'))->assertOk();
        $file = $response->baseResponse->getFile()->getPathname();
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($file) === true);
        foreach (['xl/worksheets/sheet1.xml', 'xl/styles.xml', 'xl/workbook.xml'] as $entry) {
            $xml = $zip->getFromName($entry);
            $this->assertNotFalse($xml);
            $this->assertNotFalse(simplexml_load_string($xml));
        }
        $sheet = $zip->getFromName('xl/worksheets/sheet1.xml');
        $this->assertStringContainsString('topLeftCell="B6"', $sheet);
        $this->assertStringContainsString('orientation="landscape"', $sheet);
        $this->assertStringContainsString('fitToWidth="1" fitToHeight="1"', $sheet);
        $this->assertStringContainsString('Leyenda', $sheet);
        $this->assertStringNotContainsString('sheet name="Leyenda"', $zip->getFromName('xl/workbook.xml'));
        $this->assertStringContainsString('<mergeCells', $sheet);
        $this->assertStringContainsString('0001', $sheet);
        $this->assertStringContainsString('=1+1', $sheet);
        $this->assertStringNotContainsString('<f>', $sheet);
        $this->assertStringContainsString('inlineStr', $sheet);
        $zip->close();
        @unlink($file);
    }

    public function test_long_titles_fit_a_single_custom_pdf_sheet_without_losing_records(): void
    {
        $report = app(DoctrinalMapReport::class)->build($this->fixture());
        foreach ($report['groups'][0]['rows'][0]['cells'] as &$cell) {
            $sample = $cell[0];
            for ($i = 0; $i < 24; $i++) {
                $cell[] = array_replace($sample, ['id' => 1000 + $i, 'name' => str_repeat('Título extenso con acentos áéí ', 7)]);
            }
        }
        unset($cell);
        $layout = app(DoctrinalMapPdfPages::class)->build($report, app('dompdf.wrapper')->getDomPDF()->getFontMetrics());
        $pdf = app(DoctrinalMapPdfPages::class)->render($report)->output();
        $this->assertSame(1, $this->pdfPageCount($pdf));
        $this->assertSame(108, array_sum(array_map(fn ($row) => array_sum(array_map('count', $row['cells'])), $layout['rows'])));
    }

    public function test_wide_map_uses_one_sheet_with_every_column(): void
    {
        $report = app(DoctrinalMapReport::class)->build($this->fixture());
        $sample = $report['groups'][0]['rows'][0];
        $report['groups'][0]['rows'] = [];
        for ($i = 0; $i < 24; $i++) {
            $report['groups'][0]['rows'][] = array_replace($sample, ['name' => 'Subcategoría '.$i]);
        }
        $layout = app(DoctrinalMapPdfPages::class)->build($report, app('dompdf.wrapper')->getDomPDF()->getFontMetrics());
        $this->assertCount(24, $layout['columns']);
        $this->assertSame(204, $layout['columnWidth']);
        $this->assertSame(156, $layout['typeWidth']);
        $this->assertGreaterThan($layout['height'], $layout['width']);
        $pdf = app(DoctrinalMapPdfPages::class)->render($report)->output();
        $this->assertSame(1, $this->pdfPageCount($pdf));
    }
}
