<?php

namespace Tests\Feature;

use App\Models\DoctrinalMap;
use App\Models\Manual;
use App\Models\ManualPhase;
use App\Models\ManualType;
use App\Services\DoctrinalMapReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DoctrinalMapReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_report_groups_active_manuals_and_resolves_phases_and_fallbacks(): void
    {
        $map = DoctrinalMap::create(['code' => 'test-a', 'name' => 'Mapa A']);
        $other = DoctrinalMap::create(['code' => 'test-b', 'name' => 'Mapa B']);
        $type = $map->manualTypes()->create(['code' => 'TA', 'type_name' => 'Tipo A']);
        $backup = $map->manualTypes()->create(['code' => 'TB', 'type_name' => 'Por clasificar']);
        $otherType = $other->manualTypes()->create(['code' => 'TC', 'type_name' => 'Tipo C']);
        $category = $map->categories()->create(['name' => 'Categoría A']);
        $sub = $category->subcategories()->create(['name' => 'Sub A']);
        $reserved = $category->subcategories()->create(['name' => 'Por clasificar']);
        $map->categories()->create(['name' => 'Categoría vacía']);
        $foreign = $other->categories()->create(['name' => 'Categoría B'])->subcategories()->create(['name' => 'Sub B']);
        $reservedCategory = $map->categories()->create(['name' => 'Por clasificar']);
        $reservedChild = $reservedCategory->subcategories()->create(['name' => 'Reserva']);
        $orphanType = ManualType::create(['code' => 'ORPH', 'type_name' => 'Sin mapa']);
        $phases = [];
        foreach (['planning', 'research', 'experimentation', 'edition', 'cgft', 'legacy'] as $i => $slug) {
            $phases[$slug] = ManualPhase::create(['code' => 900 + $i, 'phase_name' => $slug, 'slug' => $slug]);
        }
        $make = fn ($name, $code, $phase, $typeId, $subId, $extra = []) => Manual::create($extra + [
            'manual_name' => $name, 'code' => $code, 'manual_phases_id' => $phases[$phase]->id,
            'manual_types_id' => $typeId, 'doctrine_subcategory_id' => $subId, 'is_active' => true,
        ]);
        $ten = $make('Diez', 'MEM 10.01', 'planning', $type->id, $sub->id);
        $two = $make('Dos B', 'MEM 2.02', 'research', $type->id, $sub->id);
        $duplicate = $make('Dos A', 'MEM 2.02', 'experimentation', $type->id, $sub->id);
        $noCode = $make('Sin código', null, 'edition', $type->id, $sub->id);
        $make('CGFT', 'C', 'cgft', $type->id, $sub->id);
        $make('Antiguo', 'D', 'legacy', $type->id, $sub->id);
        $make('Publicado', 'E', 'research', $type->id, $sub->id, ['is_published' => true]);
        $make('Sin sub', null, 'planning', $type->id, null);
        $make('Sub ajena', null, 'planning', $type->id, $foreign->id);
        $make('Sub reservada', null, 'planning', $type->id, $reserved->id);
        $make('Tipo reservado', null, 'planning', $backup->id, $sub->id);
        $make('Categoría reservada', null, 'planning', $type->id, $reservedChild->id);
        $make('Tipo sin mapa', null, 'planning', $orphanType->id, null);
        $make('Inactivo', null, 'planning', $type->id, $sub->id, ['is_active' => false]);
        $make('Papelera', null, 'planning', $type->id, $sub->id)->delete();
        $make('Otro mapa', null, 'planning', $otherType->id, $foreign->id);

        $report = app(DoctrinalMapReport::class)->build($map);
        $this->assertSame(12, $report['counts']['total']);
        $this->assertSame(5, $report['counts']['unclassified']);
        $this->assertSame(1, $report['counts']['published']);
        $this->assertSame(1, $report['counts']['unknown']);
        $this->assertSame(4, $report['counts']['in_progress']);
        $this->assertSame(6, $report['counts']['planning']);
        $this->assertSame([$type->id, $backup->id], array_column($report['types'], 'id'));
        $cell = $report['groups'][0]['rows'][0]['cells'][$type->id];
        $this->assertSame([$duplicate->id, $two->id, $ten->id], array_column(
            array_values(array_filter($cell, fn ($item) => str_starts_with($item['code'] ?? '', 'MEM'))), 'id'
        ));
        $this->assertSame($noCode->id, end($cell)['id']);
        $this->assertSame('published', collect($cell)->firstWhere('phaseLabel', 'Publicado')['statusKey']);
        $this->assertSame('Sin subcategorías', $report['groups'][1]['rows'][0]['name']);
        $last = end($report['groups']);
        $this->assertSame('Por clasificar', $last['rows'][0]['name']);
        $this->assertCount(4, $last['rows'][0]['cells'][$type->id]);
        $this->assertCount(1, $last['rows'][0]['cells'][$backup->id]);
    }

    public function test_empty_catalogs_and_configured_order_are_preserved(): void
    {
        $map = DoctrinalMap::create(['code' => 'empty-test', 'name' => 'Vacío']);
        $service = app(DoctrinalMapReport::class);
        $this->assertSame([], $service->build($map)['groups']);
        $this->assertSame(0, $service->build($map)['counts']['total']);
        $a = $map->categories()->create(['name' => 'A']);
        $b = $map->categories()->create(['name' => 'B']);
        $a->position = 30;
        $a->save();
        $b->position = 10;
        $b->save();
        $this->assertSame([$b->id, $a->id], array_column($service->build($map)['groups'], 'id'));
    }
}
