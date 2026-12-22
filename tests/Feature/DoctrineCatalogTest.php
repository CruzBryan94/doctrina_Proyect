<?php

namespace Tests\Feature;

use App\Models\DoctrinalMap;
use App\Models\DoctrineCategory;
use App\Models\DoctrineSubcategory;
use App\Models\Manual;
use App\Models\ManualType;
use App\Models\User;
use App\Services\DoctrineCatalog;
use Database\Seeders\CatalogSubphasesSeeder;
use Database\Seeders\CommitteeTypeSeeder;
use Database\Seeders\Grade_Seeder;
use Database\Seeders\ManualPhasesSeeder;
use Database\Seeders\ManualTypesSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DoctrineCatalogTest extends TestCase
{
    use RefreshDatabase;

    private DoctrinalMap $map;

    private DoctrinalMap $other;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->seed([Grade_Seeder::class, CommitteeTypeSeeder::class, ManualPhasesSeeder::class, CatalogSubphasesSeeder::class, ManualTypesSeeder::class, RoleSeeder::class]);
        $this->admin = User::factory()->create()->assignRole('admin');
        $this->actingAs($this->admin);
        $this->map = DoctrinalMap::whereCode('army')->firstOrFail();
        $this->other = DoctrinalMap::whereCode('publications')->firstOrFail();
    }

    private function change(array $params)
    {
        return $this->postJson(route('catalog.change'), $params + [
            'map_id' => $this->map->id, 'revision' => $this->map->fresh()->catalog_revision,
        ]);
    }

    private function attributes(): array
    {
        $category = $this->map->categories->first();

        return [
            'manual_name' => 'Prueba catálogo', 'manual_types_id' => $this->map->manualTypes->first()->id,
            'doctrinal_map_id' => $this->map->id, 'doctrine_category_id' => $category->id,
            'doctrine_subcategory_id' => $category->subcategories->first()->id,
            'classification' => 'generated', 'research_advances' => 2, 'experimentation_advances' => 2,
        ];
    }

    public function test_catalog_order_is_scoped_audited_and_rejects_stale_or_foreign_lists(): void
    {
        $this->change(['kind' => 'category', 'action' => 'create', 'parent_id' => $this->map->id, 'name' => 'Orden A'])->assertOk();
        $this->change(['kind' => 'category', 'action' => 'create', 'parent_id' => $this->map->id, 'name' => 'Orden B'])->assertOk();
        $map = $this->map->fresh();
        $ids = $map->categories->modelKeys();
        $ordered = $ids;
        [$ordered[0], $ordered[1]] = [$ordered[1], $ordered[0]];
        $payload = ['kind' => 'category', 'map_id' => $map->id, 'parent_id' => $map->id,
            'revision' => $map->catalog_revision, 'previous_ids' => $ids, 'ordered_ids' => $ordered];
        $this->patchJson(route('catalog.order'), $payload)->assertOk()->assertJsonPath('saved', true);
        $this->assertSame($ordered, $map->fresh()->categories->modelKeys());
        $this->assertDatabaseHas('doctrine_catalog_events', ['action' => 'reorder', 'user_id' => $this->admin->id]);
        $this->patchJson(route('catalog.order'), $payload)->assertConflict();
        $payload['revision'] = $map->fresh()->catalog_revision;
        $payload['previous_ids'] = $ordered;
        $payload['ordered_ids'] = array_replace($ordered, [0 => $this->other->categories->first()->id]);
        $this->patchJson(route('catalog.order'), $payload)->assertUnprocessable();
        $this->actingAs(User::factory()->create()->assignRole('investigador'));
        $this->patchJson(route('catalog.order'), $payload)->assertForbidden();
    }

    public function test_new_nodes_append_and_renames_preserve_position(): void
    {
        $this->change(['kind' => 'category', 'action' => 'create', 'parent_id' => $this->map->id, 'name' => 'Orden nuevo'])->assertOk();
        $category = DoctrineCategory::whereName('Orden nuevo')->firstOrFail();
        $this->assertNotNull($category->position);
        $position = $category->position;
        $this->change(['kind' => 'category', 'action' => 'edit', 'id' => $category->id,
            'parent_id' => $this->map->id, 'name' => 'Orden renombrado'])->assertOk();
        $this->assertEquals($position, $category->fresh()->position);
        $this->assertSame($category->id, $this->map->fresh()->categories
            ->reject(fn ($node) => DoctrineCatalog::reserved($node->name))->last()->id);
    }

    public function test_types_and_subcategories_can_be_reordered_with_backup_protected(): void
    {
        $this->map->manualTypes()->create(['code' => 'PEND', 'type_name' => 'Por clasificar']);
        $category = $this->map->categories->first(fn ($node) => $node->subcategories->count() >= 2);
        $category->subcategories()->create(['name' => 'Por clasificar']);
        foreach (['type', 'subcategory'] as $kind) {
            $map = $this->map->fresh();
            $siblings = $kind === 'type' ? $map->manualTypes : $category->fresh()->subcategories;
            $ids = $siblings->modelKeys();
            $ordered = $ids;
            [$ordered[0], $ordered[1]] = [$ordered[1], $ordered[0]];
            $payload = ['kind' => $kind, 'map_id' => $map->id,
                'parent_id' => $kind === 'type' ? $map->id : $category->id,
                'revision' => $map->catalog_revision, 'previous_ids' => $ids, 'ordered_ids' => $ordered];
            $bad = $ordered;
            [$bad[0], $bad[count($bad) - 1]] = [$bad[count($bad) - 1], $bad[0]];
            $this->patchJson(route('catalog.order'), array_replace($payload, ['ordered_ids' => $bad]))->assertUnprocessable();
            $this->patchJson(route('catalog.order'), $payload)->assertOk();
            $actual = $kind === 'type' ? $map->fresh()->manualTypes : $category->fresh()->subcategories;
            $this->assertSame($ordered, $actual->modelKeys());
        }
    }

    public function test_tree_and_maintenance_require_an_actual_admin_role(): void
    {
        $this->get(route('catalog.index'))->assertOk()->assertSee('ACCIÓN DECISIVA')->assertSee('MFE');
        $this->get(route('catalog.index', ['map' => $this->other->id]))->assertOk()->assertSee('AGROPECUARIA');
        $this->assertDatabaseCount('doctrine_categories', 9);
        $this->assertDatabaseCount('doctrine_subcategories', 35);
        $user = User::factory()->create()->assignRole('investigador')->givePermissionTo('users.manage');
        $this->actingAs($user);
        $this->get(route('catalog.index'))->assertForbidden();
        $this->change([])->assertForbidden();
    }

    public function test_category_order_controls_are_visible_in_the_summary(): void
    {
        $category = $this->map->categories->first();
        $html = $this->get(route('catalog.index'))->assertOk()->getContent();
        $name = preg_quote(e($category->name), '/');
        $this->assertMatchesRegularExpression(
            '/<summary>(?:(?!<\/summary>).)*aria-label="Subir '.$name.'"(?:(?!<\/summary>).)*aria-label="Bajar '.$name.'"(?:(?!<\/summary>).)*<\/summary>/s',
            $html
        );
    }

    public function test_assignment_in_every_phase_and_publication_and_no_invented_category(): void
    {
        $data = $this->attributes();
        foreach (['planning', 'research', 'experimentation', 'edition', 'cgft', 'published'] as $phase) {
            $publication = $phase === 'published' ? [
                'publication_order_number' => 'PRUEBA', 'publication_order_date' => today()->toDateString(),
            ] : [];
            $this->postJson(route('manuals.store'), $data + ['entry_phase' => $phase, 'published_on' => today()->toDateString()] + $publication)->assertRedirect();
            $manual = Manual::latest('id')->first();
            $this->assertEquals($data['doctrine_subcategory_id'], $manual->doctrine_subcategory_id);
            $this->get(route('manuals.editOneManual', $manual->id))->assertOk()->assertSee('manual-subcategory');
            $this->get(route('manuals.show', $manual->id))->assertOk()->assertSee('ESENCIAL');
            $this->putJson(route('manuals.updateOneManual', $manual->id), ['version' => 0, 'doctrine_category_id' => null, 'doctrine_subcategory_id' => null] + $data)->assertRedirect();
            $this->assertNull($manual->fresh()->doctrine_subcategory_id);
        }
    }

    public function test_unrelated_category_or_subcategory_is_rejected_and_omission_preserves_assignment(): void
    {
        $data = $this->attributes();
        $foreign = $this->other->categories->first();
        foreach ([
            ['doctrine_category_id' => $foreign->id, 'doctrine_subcategory_id' => $foreign->subcategories->first()->id],
            ['doctrine_subcategory_id' => $this->map->categories->last()->subcategories->first()->id],
            ['doctrine_subcategory_id' => null],
        ] as $invalid) {
            $this->postJson(route('manuals.store'), $invalid + $data)->assertUnprocessable();
        }
        $this->assertDatabaseCount('manuals', 0);
        $this->postJson(route('manuals.store'), $data)->assertRedirect();
        $manual = Manual::first();
        unset($data['doctrine_category_id'], $data['doctrine_subcategory_id']);
        $this->putJson(route('manuals.updateOneManual', $manual->id), $data + ['version' => 0])->assertRedirect();
        $this->assertEquals($manual->doctrine_subcategory_id, $manual->fresh()->doctrine_subcategory_id);
    }

    public function test_duplicates_reserved_names_and_stale_catalog_are_rejected(): void
    {
        $new = ['kind' => 'category', 'action' => 'create', 'parent_id' => $this->map->id];
        $this->change($new + ['name' => 'accion  decisiva'])->assertUnprocessable();
        $this->change($new + ['name' => 'por clasificar'])->assertUnprocessable();
        $this->change($new + ['name' => 'Ejemplo'])->assertOk()->assertJsonPath('saved', true);
        $this->change($new + ['revision' => 0, 'name' => 'Obsoleto'])->assertConflict();
        $category = DoctrineCategory::whereName('Ejemplo')->firstOrFail();
        $this->change(['kind' => 'subcategory', 'action' => 'create', 'parent_id' => $category->id, 'name' => 'Detalle'])->assertOk();
        $this->change(['kind' => 'map', 'action' => 'edit', 'name' => 'Nuevo mapa'])->assertOk();
        $this->seed(ManualTypesSeeder::class);
        $this->assertSame('Nuevo mapa', $this->map->fresh()->name);
        $this->assertSame('Detalle', $category->subcategories->first()->name);
    }

    public function test_removing_a_type_cannot_delete_active_or_trashed_manuals(): void
    {
        $this->postJson(route('manuals.store'), $this->attributes())->assertRedirect();
        $this->postJson(route('manuals.store'), $this->attributes())->assertRedirect();
        Manual::first()->delete();
        $params = ['kind' => 'type', 'action' => 'delete', 'id' => $this->attributes()['manual_types_id']];
        $this->change($params)->assertUnprocessable();
        $this->change(['kind' => 'map', 'action' => 'prepare', 'code' => 'PCE'])->assertOk();
        $token = $this->change($params)->assertOk()->assertJsonPath('impact.count', 2)->assertJsonPath('impact.inactive', 1)->json('confirmation');
        Manual::query()->increment('lock_version');
        $this->change($params + ['confirmation' => $token])->assertConflict();
        $token = $this->change($params)->json('confirmation');
        $this->change($params + ['confirmation' => $token])->assertOk()->assertJsonPath('saved', true);
        [$type, , $sub] = DoctrineCatalog::backup($this->map->fresh());
        $this->assertSame(2, Manual::withTrashed()->where('manual_types_id', $type->id)->where('doctrine_subcategory_id', $sub->id)->count());
        $this->assertSame(1, Manual::onlyTrashed()->count());
        $this->assertNull(ManualType::find($params['id']));
        $this->change(['id' => $type->id] + $params)->assertUnprocessable();
        $this->assertDatabaseHas('manual_events', ['action' => 'catalog_changed', 'user_id' => $this->admin->id]);
    }

    public function test_moves_preserve_same_map_links_and_transfer_cross_map_links(): void
    {
        $data = $this->attributes();
        $this->postJson(route('manuals.store'), $data)->assertRedirect();
        $destination = $this->map->categories->last();
        $params = ['action' => 'edit', 'kind' => 'subcategory', 'id' => $data['doctrine_subcategory_id'], 'parent_id' => $destination->id, 'name' => 'Prueba'];
        $preview = $this->change($params)->assertOk()->assertJsonPath('impact.transfer', false);
        $this->change($params + ['confirmation' => $preview->json('confirmation')])->assertOk();
        $this->assertEquals($destination->id, Manual::first()->subcategory->doctrine_category_id);
        $this->change(['kind' => 'map', 'action' => 'prepare', 'code' => 'PCE'])->assertOk();
        $move = ['action' => 'edit', 'kind' => 'category', 'id' => $destination->id, 'parent_id' => $this->other->id, 'name' => 'Grupo'];
        $token = $this->change($move)->assertOk()->assertJsonPath('impact.transfer', true)->json('confirmation');
        $this->change($move + ['confirmation' => $token])->assertOk();
        $this->assertEquals($this->other->id, $destination->fresh()->doctrinal_map_id);
        $this->assertSame(DoctrineCatalog::PENDING, Manual::first()->subcategory->name);
        $this->assertEquals($this->map->id, Manual::first()->manualType->doctrinal_map_id);
        $this->assertSame('Prueba', DoctrineSubcategory::findOrFail($data['doctrine_subcategory_id'])->name);
    }
}
