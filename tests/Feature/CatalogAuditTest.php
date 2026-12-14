<?php

namespace Tests\Feature;

use App\Models\Manual;
use App\Models\ManualPhase;
use App\Models\ManualType;
use App\Models\MilitaryUnit;
use App\Models\User;
use Database\Seeders\CommitteeTypeSeeder;
use Database\Seeders\Grade_Seeder;
use Database\Seeders\ManualPhasesSeeder;
use Database\Seeders\ManualTypesSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CatalogAuditTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([Grade_Seeder::class, CommitteeTypeSeeder::class, ManualPhasesSeeder::class, ManualTypesSeeder::class, RoleSeeder::class]);
        $this->actingAs(User::factory()->create()->assignRole('admin'));
    }

    public function test_units_validate_before_saving_and_edit_can_be_reloaded(): void
    {
        $this->post(route('militaryUnits.store'), ['unit_name' => '', 'unit_acronym' => str_repeat('a', 11)])
            ->assertSessionHasErrors(['unit_name', 'unit_acronym']);
        $this->assertDatabaseCount('military_units', 0);
        $this->post(route('militaryUnits.store'), ['unit_name' => 'Ejemplo', 'unit_acronym' => 'EJ'])
            ->assertRedirect(route('militaryUnits.index'));
        $unit = MilitaryUnit::firstOrFail();
        $edit = route('militaryUnits.edit', $unit);
        $this->get($edit)->assertOk()->assertSee('Ejemplo');
        $this->from($edit)->post(route('militaryUnits.update'), ['id' => $unit->id, 'unit_name' => [], 'unit_acronym' => 'T'])
            ->assertRedirect($edit)->assertSessionHasErrors('unit_name');
        $this->assertSame('Ejemplo', $unit->fresh()->unit_name);
        $this->post(route('militaryUnits.update'), ['id' => $unit->id, 'unit_name' => 'Cambio', 'unit_acronym' => 'T'])
            ->assertRedirect(route('militaryUnits.index'));
        $this->assertSame('Cambio', $unit->fresh()->unit_name);
    }

    public function test_a_unit_in_two_committees_counts_one_manual(): void
    {
        $unit = MilitaryUnit::create(['unit_name' => 'Ejemplo', 'unit_acronym' => 'EJ']);
        $manual = Manual::create(['manual_name' => 'Manual', 'manual_types_id' => ManualType::first()->id,
            'manual_phases_id' => ManualPhase::whereSlug('research')->first()->id]);
        foreach ([1, 2] as $type) {
            $manual->manualMilitaryUnits()->create(['committee_type_id' => $type, 'military_units_id' => $unit->id]);
        }
        $this->get(route('militaryUnits.index'))->assertOk()
            ->assertViewHas('militaryUnits', fn ($units) => (int) $units->first()->manuals === 1);
    }
}
