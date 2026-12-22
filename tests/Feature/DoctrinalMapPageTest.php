<?php

namespace Tests\Feature;

use App\Models\DoctrinalMap;
use App\Models\Manual;
use App\Models\ManualPhase;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DoctrinalMapPageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->seed(RoleSeeder::class);
    }

    public function test_authorized_roles_can_open_both_maps_and_see_current_labels(): void
    {
        $army = DoctrinalMap::firstOrCreate(['code' => 'army'], ['name' => 'Mapa A']);
        $publications = DoctrinalMap::firstOrCreate(['code' => 'publications'], ['name' => 'Mapa B']);
        $army->update(['name' => 'Mapa renombrado']);
        $publications->update(['name' => 'Publicaciones renombradas']);
        foreach (['admin', 'supervisor', 'publicados', 'planificador', 'investigador', 'experimentador', 'edición', 'cgft'] as $role) {
            $this->actingAs(User::factory()->create()->assignRole($role));
            $this->get(route('doctrinal-maps.show', 'army'))->assertOk()
                ->assertSee('Mapa renombrado')->assertSee('Publicaciones renombradas')
                ->assertSee('aria-current="page"', false)->assertSee('Matriz de Mapa renombrado');
            $this->get(route('doctrinal-maps.show', 'publications'))->assertOk();
        }
        $this->assertSame($army->id, $army->fresh()->id);
    }

    public function test_access_and_unknown_codes_are_rejected(): void
    {
        DoctrinalMap::firstOrCreate(['code' => 'army'], ['name' => 'Mapa A']);
        DoctrinalMap::create(['code' => 'other-test', 'name' => 'Otro']);
        $this->get(route('doctrinal-maps.show', 'army'))->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create()->assignRole('none'))
            ->get(route('doctrinal-maps.show', 'army'))->assertForbidden();
        $this->actingAs(User::factory()->create(['is_active' => false])->assignRole('admin'))
            ->get(route('doctrinal-maps.show', 'army'))->assertForbidden();
        $this->actingAs(User::factory()->create()->assignRole('admin'))
            ->get('/doctrinal-maps/other-test')->assertNotFound();
        $this->get('/doctrinal-maps/publications')->assertNotFound();
    }

    public function test_matrix_escapes_titles_and_shows_uncoded_manuals(): void
    {
        $map = DoctrinalMap::firstOrCreate(['code' => 'army'], ['name' => 'Mapa A']);
        $type = $map->manualTypes()->create(['code' => 'TTEST', 'type_name' => 'Tipo de prueba']);
        $category = $map->categories()->create(['name' => 'Categoría de prueba']);
        $sub = $category->subcategories()->create(['name' => 'Sub de prueba']);
        $phase = ManualPhase::create(['code' => 999, 'phase_name' => 'Investigación', 'slug' => 'research']);
        $manual = Manual::create(['manual_name' => '<b>Título</b>', 'manual_types_id' => $type->id,
            'doctrine_subcategory_id' => $sub->id, 'manual_phases_id' => $phase->id, 'is_active' => true]);
        $this->actingAs(User::factory()->create()->assignRole('supervisor'))
            ->get(route('doctrinal-maps.show', 'army'))->assertOk()
            ->assertSee('Categoría de prueba')->assertSee('Sub de prueba')
            ->assertSee($manual->manual_name)->assertDontSee($manual->manual_name, false)
            ->assertSee('Sin código')->assertSee('Investigación');
    }
}
