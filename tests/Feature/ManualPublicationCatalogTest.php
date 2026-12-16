<?php

namespace Tests\Feature;

use App\Models\DoctrinalMap;
use App\Models\Manual;
use App\Models\ManualPublicationType;
use App\Models\ManualType;
use App\Models\User;
use Database\Seeders\CatalogSubphasesSeeder;
use Database\Seeders\CommitteeTypeSeeder;
use Database\Seeders\Grade_Seeder;
use Database\Seeders\ManualPhasesSeeder;
use Database\Seeders\ManualTypesSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ManualPublicationCatalogTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->seed([Grade_Seeder::class, CommitteeTypeSeeder::class, ManualPhasesSeeder::class, CatalogSubphasesSeeder::class, ManualTypesSeeder::class, RoleSeeder::class]);
        $this->actingAs(User::factory()->create()->assignRole('admin'));
    }

    private function change(array $data)
    {
        return $this->post(route('catalog.publication-types.change'), $data + ['map_id' => DoctrinalMap::first()->id]);
    }

    public function test_create_edit_delete_and_validation(): void
    {
        $this->get(route('catalog.index'))->assertOk()->assertSee('manual-publicado')->assertSee('Generado')->assertSee('Actualización');
        $this->change(['action' => 'create', 'name' => ' actualizacion '])->assertSessionHasErrors('name', null, 'publicationType');
        $this->change(['action' => 'create', 'name' => '   '])->assertSessionHasErrors('name', null, 'publicationType');
        $this->change(['action' => 'create', 'name' => 'Revisión'])->assertSessionHasNoErrors()->assertRedirect();
        $node = ManualPublicationType::whereName('Revisión')->firstOrFail();
        $this->assertSame('Revisión', Manual::classifications()[$node->code]);
        $this->get(route('manuals.newManual'))->assertOk()->assertSee('Revisión');
        $this->change(['action' => 'edit', 'id' => $node->id, 'revision' => 0, 'name' => 'Reedición'])->assertSessionHasNoErrors();
        $this->assertSame('Reedición', $node->fresh()->name);
        $this->change(['action' => 'delete', 'id' => $node->id, 'revision' => 0])->assertSessionHasErrors('name', null, 'publicationType');
        $this->change(['action' => 'delete', 'id' => $node->id, 'revision' => 1])->assertSessionHasNoErrors();
        $this->assertModelMissing($node);
        $this->assertDatabaseCount('doctrine_catalog_events', 3);
    }

    public function test_custom_option_is_accepted_by_manuals_and_all_filters(): void
    {
        $this->change(['action' => 'create', 'name' => 'Revisión']);
        $node = ManualPublicationType::whereName('Revisión')->firstOrFail();
        $type = ManualType::firstOrFail();
        $this->post(route('manuals.store'), [
            'manual_name' => 'Manual de revisión', 'manual_types_id' => $type->id,
            'doctrinal_map_id' => $type->doctrinal_map_id, 'classification' => $node->code,
            'research_advances' => 2, 'experimentation_advances' => 2,
        ])->assertSessionHasNoErrors()->assertRedirect();
        $manual = Manual::firstOrFail();
        $this->assertSame($node->code, $manual->classification);
        $this->get(route('manuals.show', $manual->id))->assertOk()->assertSee('Revisión');
        foreach (['dashboard', 'dashboard.history', 'dashboard.schedule', 'reports.manuals', 'reports.history'] as $route) {
            $this->get(route($route, ['classification' => $node->code]))->assertOk();
        }
        $this->change(['action' => 'edit', 'id' => $node->id, 'revision' => 0, 'name' => 'Reedición'])->assertSessionHasNoErrors();
        $this->assertSame($node->code, $manual->fresh()->classification);
        $this->get(route('manuals.show', $manual->id))->assertOk()->assertSee('Reedición');
        $this->change(['action' => 'delete', 'id' => $node->id, 'revision' => 1])->assertSessionHasErrors('name', null, 'publicationType');
        $manual->update(['is_active' => false]);
        $manual->delete();
        $this->change(['action' => 'delete', 'id' => $node->id, 'revision' => 1])->assertSessionHasErrors('name', null, 'publicationType');
        $this->assertModelExists($node);
    }

    public function test_only_active_admins_can_change_publication_options(): void
    {
        $this->actingAs(User::factory()->create()->assignRole('investigador')->givePermissionTo('users.manage'));
        foreach (['create', 'edit', 'delete'] as $action) {
            $this->change(['action' => $action, 'id' => 1, 'revision' => 0, 'name' => 'Otra'])->assertForbidden();
        }
        $this->actingAs(User::factory()->create(['is_active' => false])->assignRole('admin'));
        $this->change(['action' => 'create', 'name' => 'Otra'])->assertForbidden();
        $this->assertDatabaseCount('manual_publication_types', 2);
    }
}
