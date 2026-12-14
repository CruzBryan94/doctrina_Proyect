<?php

namespace Tests\Feature;

use App\Models\{Manual, ManualPhase, ManualType, User, CommitteeMember};
use App\Services\ManualWorkflow;
use Database\Seeders\{Grade_Seeder, CommitteeTypeSeeder, ManualPhasesSeeder, CatalogSubphasesSeeder, ManualTypesSeeder, RoleSeeder};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdvancedManualEntryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->seed([Grade_Seeder::class, CommitteeTypeSeeder::class, ManualPhasesSeeder::class, CatalogSubphasesSeeder::class, ManualTypesSeeder::class, RoleSeeder::class]);
    }

    private function actor(string|array $roles): User
    {
        $user = User::factory()->create();
        $user->syncRoles((array) $roles);
        $this->actingAs($user);
        return $user;
    }

    private function payload(string $phase = 'experimentation'): array
    {
        $type = ManualType::first();
        return ['manual_name' => 'Alta aislada de prueba', 'manual_types_id' => $type->id, 'doctrinal_map_id' => $type->doctrinal_map_id,
            'classification' => 'generated', 'entry_phase' => $phase, 'research_advances' => 2, 'experimentation_advances' => 2];
    }

    public function test_advanced_entry_has_no_invented_previous_history_or_start_and_requires_current_phase_to_advance(): void
    {
        $this->actor('experimentador');
        $this->post(route('manuals.store'), $this->payload())->assertRedirect()->assertSessionHasNoErrors();
        $manual = Manual::first()->load(ManualWorkflow::RELATIONS);
        $this->assertNull($manual->process_started_on);
        $this->assertNull($manual->currentStart());
        $this->assertNull($manual->timing()['total_days']);
        $prior = ManualPhase::where('slug', 'research')->first();
        $this->assertFalse($manual->phaseStates->contains('manual_phase_id', $prior->id));
        $this->assertFalse($manual->manualPhaseSuphases->contains('manual_phases_id', $prior->id));
        $this->assertEquals(0, $manual->progress());
        $this->patchJson(route('manuals.activity', $manual->id), ['action' => 'advance', 'confirmed' => true, 'version' => 0])->assertUnprocessable();
        $this->patchJson(route('manuals.activity', $manual->id), ['action' => 'start', 'started_on' => today()->toDateString(), 'version' => 0])->assertOk();
        $manual->manualPhaseSuphases()->where('manual_phases_id', $manual->manual_phases_id)->update(['is_completed' => true, 'completation_date' => today()]);
        $this->patchJson(route('manuals.activity', $manual->id), ['action' => 'advance', 'confirmed' => true, 'version' => 1])->assertUnprocessable()->assertJsonValidationErrors('committees');
        $person = CommitteeMember::create(['full_name' => 'Persona de prueba', 'identification' => '00007777', 'grades_id' => 1]);
        foreach ([3, 4] as $type) {
            $manual->manualCommitteeMembers()->create(['committee_members_id' => $person->id, 'committee_type_id' => $type]);
        }
        $this->patchJson(route('manuals.activity', $manual->id), ['action' => 'advance', 'confirmed' => true, 'version' => 1])->assertOk()->assertJsonPath('phase', 'edition');
        $this->assertDatabaseCount('manual_events', 3);
    }

    public function test_phase_operators_can_add_and_assign_individual_catalog_entries(): void
    {
        $member = [
            'surnames' => 'Muñoz Pérez', 'given_names' => 'María José',
            'grades_id' => 1, 'identification' => '0001234567',
        ];
        $unit = ['unit_name' => 'Unidad de instrucción', 'unit_acronym' => 'udi'];
        $memberUrl = route('manuals.assignment-members.store');
        $unitUrl = route('manuals.assignment-units.store');
        foreach (['supervisor', 'none', 'edición'] as $role) {
            $this->actor($role);
            $this->postJson($memberUrl, $member)->assertForbidden();
            $this->postJson($unitUrl, $unit)->assertForbidden();
        }

        $this->actor('investigador');
        $this->get(route('manuals.newManual', ['entry_phase' => 'research']))->assertOk()
            ->assertSee('Agregar integrante')->assertSee('Agregar unidad');
        $this->postJson($memberUrl, array_merge($member, ['grades_id' => 999]))->assertJsonValidationErrors('grades_id');
        $personId = $this->postJson($memberUrl, $member)->assertCreated()->json('id');
        $this->postJson($memberUrl, $member)->assertJsonValidationErrors('identification');
        $this->assertDatabaseHas('committee_members', [
            'id' => $personId, 'full_name' => 'MUÑOZ PÉREZ MARÍA JOSÉ', 'identification' => '0001234567',
        ]);

        $this->actor('experimentador');
        $unitId = $this->postJson($unitUrl, $unit)->assertCreated()->json('id');
        $this->assertDatabaseHas('military_units', ['id' => $unitId, 'unit_name' => 'UNIDAD DE INSTRUCCIÓN', 'unit_acronym' => 'UDI']);
        $this->postJson(route('members.import.commit'), ['token' => 'test'])->assertForbidden();
        $this->post(route('manuals.store'), $this->payload() + [
            'members' => [3 => [$personId]],
            'units' => [3 => [$unitId]],
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('manual_committee_members', ['committee_members_id' => $personId, 'committee_type_id' => 3]);
        $this->assertDatabaseHas('manual_military_units', ['military_units_id' => $unitId, 'committee_type_id' => 3]);
    }

    public function test_manual_code_can_be_set_changed_or_cleared_in_each_phase(): void
    {
        foreach ([
            'planning' => 'planificador', 'research' => 'investigador', 'experimentation' => 'experimentador',
            'edition' => 'edición', 'cgft' => 'cgft', 'published' => 'publicados',
        ] as $phase => $role) {
            $this->actor($role);
            $payload = $this->payload($phase) + ['published_on' => today()->toDateString()];
            $this->get(route('manuals.newManual', ['entry_phase' => $phase]))->assertOk()->assertSee('Código del manual');
            foreach (['AB', str_repeat('A', 21), 'AB C'] as $invalid) {
                $this->postJson(route('manuals.store'), $payload + ['code' => $invalid])->assertJsonValidationErrors('code');
            }
            $this->post(route('manuals.store'), $payload + ['code' => 'CME-33E'])->assertRedirect()->assertSessionHasNoErrors();
            $manual = Manual::latest('id')->firstOrFail();
            $this->assertSame('CME-33E', $manual->code);
            $this->get(route('manuals.show', $manual->id))->assertOk()->assertSee('ALTA AISLADA DE PRUEBA · CME-33E');
            $this->get(route('manuals.editOneManual', $manual->id))->assertOk()->assertSee('value="CME-33E"', false);

            unset($payload['entry_phase']);
            $url = route('manuals.updateOneManual', $manual->id);
            $this->put($url, $payload + ['version' => 0])->assertRedirect()->assertSessionHasNoErrors();
            $this->assertSame('CME-33E', $manual->fresh()->code);
            $this->put($url, $payload + ['version' => 1, 'code' => 'Nuevo/42'])->assertRedirect()->assertSessionHasNoErrors();
            $this->assertSame('Nuevo/42', $manual->fresh()->code);
            $this->put($url, $payload + ['version' => 2, 'code' => ''])->assertRedirect()->assertSessionHasNoErrors();
            $this->assertNull($manual->fresh()->code);
        }
    }

    public function test_future_process_and_phase_starts_report_zero_elapsed_days(): void
    {
        $this->actor('investigador');
        $processStart = today()->addDays(2)->toDateString();
        $phaseStart = today()->addDays(3)->toDateString();
        $this->post(route('manuals.store'), array_replace($this->payload('research'), [
            'manual_name' => 'Manual de instrucción',
            'process_started_on' => $processStart,
            'phase_started_on' => $phaseStart,
        ]))->assertRedirect()->assertSessionHasNoErrors();
        $manual = Manual::first()->load(ManualWorkflow::RELATIONS);
        $this->assertSame('MANUAL DE INSTRUCCIÓN', $manual->manual_name);
        $this->assertSame($processStart, $manual->process_started_on->toDateString());
        $this->assertSame($phaseStart, $manual->currentStart()->toDateString());
        $this->assertSame(0, $manual->timing()['phase_days']);
        $this->assertSame(0, $manual->timing()['total_days']);
        $this->patchJson(route('manuals.activity', $manual->id), [
            'action' => 'start', 'started_on' => today()->addDays(4)->toDateString(), 'version' => 0,
        ])->assertOk()->assertJsonPath('timing.phase_days', 0);
    }

    public function test_future_published_entry_is_immediate_and_preserves_previous_publication_as_separate_record(): void
    {
        $this->actor('publicados');
        $payload = $this->payload('published') + ['published_on' => today()->addYear()->toDateString()];
        $this->post(route('manuals.store'), $payload)->assertRedirect()->assertSessionHasNoErrors();
        $previous = Manual::first();
        $this->assertTrue($previous->is_published);
        $this->assertDatabaseCount('manual_phase_suphases', 0);
        $this->assertDatabaseCount('manual_phase_states', 0);
        $payload['classification'] = 'update';
        $this->post(route('manuals.store'), $payload)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseCount('manuals', 2);
        $this->assertSame('generated', $previous->fresh()->classification);
        $this->assertTrue($previous->fresh()->is_published);
        $this->get(route('manuals.editOneManual', $previous->id))->assertOk()->assertSee('Fecha de publicación declarada');
        unset($payload['entry_phase']);
        $this->put(route('manuals.updateOneManual', $previous->id), $payload + ['version' => 0])->assertRedirect()->assertSessionHasNoErrors();
        $this->putJson(route('manuals.updateOneManual', $previous->id), $payload + ['version' => 0])->assertConflict();
    }

    public function test_roles_consult_all_phases_but_writes_and_published_metadata_are_separate(): void
    {
        $this->actor('admin');
        $this->post(route('manuals.store'), $this->payload('published') + ['published_on' => today()->toDateString()])->assertRedirect();
        $manual = Manual::first();
        foreach (['supervisor', 'planificador', 'investigador', 'experimentador', 'edición', 'cgft', 'publicados'] as $role) {
            $this->actor($role);
            $this->get(route('manuals.index', ['phase' => 'edition']))->assertOk();
            $this->get(route('manuals.history', $manual->id))->assertOk();
        }
        $this->actor('cgft');
        $this->get(route('manuals.editOneManual', $manual->id))->assertForbidden();
        $payload = $this->payload('published');
        unset($payload['entry_phase']);
        $this->putJson(route('manuals.updateOneManual', $manual->id), $payload + ['version' => 0])->assertForbidden();
        foreach (['supervisor', 'none', 'publicados'] as $role) {
            $this->actor($role);
            $this->postJson(route('manuals.store'), $this->payload())->assertForbidden();
        }
        $user = $this->actor('investigador');
        $user->update(['is_active' => false]);
        $this->get(route('manuals.index'))->assertForbidden();
    }

    public function test_classification_and_publication_date_are_required_and_map_type_is_validated(): void
    {
        $this->actor('admin');
        $payload = $this->payload('published');
        unset($payload['classification']);
        $this->postJson(route('manuals.store'), $payload)->assertUnprocessable()->assertJsonValidationErrors(['classification', 'published_on']);
        $payload = $this->payload();
        $payload['doctrinal_map_id'] = 9999;
        $this->postJson(route('manuals.store'), $payload)->assertUnprocessable()->assertJsonValidationErrors(['doctrinal_map_id', 'manual_types_id']);
        $this->assertDatabaseCount('manuals', 0);
    }

    public function test_entry_forms_and_remote_assignments_respect_phase_permissions(): void
    {
        $this->actor('investigador');
        $this->get(route('manuals.newManual', ['entry_phase' => 'research']))->assertOk()->assertSee('Comités de Investigación');
        $this->getJson(route('manuals.newAssignmentOptions', ['entry_phase' => 'research', 'kind' => 'members']))->assertOk();
        $this->getJson(route('manuals.newAssignmentOptions', ['entry_phase' => 'experimentation', 'kind' => 'members']))->assertForbidden();
        $this->get(route('manuals.newManual', ['entry_phase' => 'planning']))->assertForbidden();
    }
}
