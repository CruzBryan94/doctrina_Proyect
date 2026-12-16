<?php

namespace Tests\Feature;

use App\Models\CatalogSubphase;
use App\Models\Manual;
use App\Models\ManualPhase;
use App\Models\ManualType;
use App\Models\User;
use App\Services\ManualWorkflow;
use Database\Seeders\CatalogSubphasesSeeder;
use Database\Seeders\ManualPhasesSeeder;
use Database\Seeders\ManualTypesSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class VariableActivityCatalogTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([\Database\Seeders\Grade_Seeder::class, \Database\Seeders\CommitteeTypeSeeder::class, ManualPhasesSeeder::class, CatalogSubphasesSeeder::class, ManualTypesSeeder::class, RoleSeeder::class]);
        $actor = User::factory()->create();
        $actor->assignRole('admin');
        $this->actingAs($actor);
    }

    private function manual(string $slug, int $research = 2, int $experimentation = 2): Manual
    {
        $manual = Manual::create([
            'manual_name' => 'Catálogo aislado', 'manual_types_id' => ManualType::first()->id,
            'manual_phases_id' => ManualPhase::where('slug', $slug)->value('id'),
            'research_advances' => $research, 'experimentation_advances' => $experimentation,
            'process_started_on' => today()->subDays(10), 'is_active' => true, 'is_published' => false,
        ]);
        app(ManualWorkflow::class)->configure($manual);
        $manual->phaseStates()->update(['started_on' => today()->subDays(10)]);

        return $manual->fresh()->load(ManualWorkflow::RELATIONS);
    }

    public function test_current_catalog_has_35_templates_and_stable_final_keys(): void
    {
        $this->assertSame(35, CatalogSubphase::where('is_active', true)->count());
        $research = ManualPhase::where('slug', 'research')->first();
        $keys = $research->catalogSubphases->pluck('activity_key')->all();
        $this->assertSame(['research.validation-meeting.3', 'research.validation-meeting.4', 'research.14'], array_slice($keys, -3));
        $this->assertDatabaseHas('catalog_subphases', ['activity_key' => 'experimentation.12', 'suphase_name' => 'INFORME FINAL DE LA EXPERIMENTACIÓN', 'position' => 9]);
        $this->assertDatabaseHas('catalog_subphases', ['activity_key' => 'experimentation.14', 'position' => 11]);
    }

    public function test_applicable_denominators_exclude_retired_research_activities(): void
    {
        foreach ([[2, 2, 7, 8, 22], [6, 5, 11, 11, 29]] as [$research, $experimentation, $expectedResearch, $expectedExperimentation, $total]) {
            $manual = $this->manual('research', $research, $experimentation);
            $this->assertSame($expectedResearch, $manual->expectedActivities('research'));
            $this->assertSame($expectedExperimentation, $manual->expectedActivities('experimentation'));
            $this->assertCount($total, $manual->manualPhaseSuphases);
            $this->assertFalse($manual->manualPhaseSuphases->contains(fn ($row) => in_array($row->catalogSubphase->activity_key, \App\Services\OperationalCatalog::RESEARCH_EXCLUDED, true)));
            $rows = $manual->manualPhaseSuphases()->where('manual_phases_id', $manual->manual_phases_id);
            $last = (clone $rows)->get()->last();
            $rows->update(['is_completed' => true, 'completation_date' => today()]);
            $last->fresh()->update(['is_completed' => false, 'completation_date' => null]);
            $this->assertEquals(round(100 * ($expectedResearch - 1) / $expectedResearch, 2), $manual->fresh()->load(ManualWorkflow::RELATIONS)->progress());
            $this->patchJson(route('manuals.activity', $manual->id), ['action' => 'advance', 'confirmed' => true, 'version' => 0])->assertUnprocessable()->assertJsonValidationErrors('phase');
        }
    }

    public function test_research_history_is_preserved_and_closure_requires_committees(): void
    {
        $manual = $this->manual('research');
        $phaseId = $manual->manual_phases_id;
        foreach (CatalogSubphase::whereIn('activity_key', \App\Services\OperationalCatalog::RESEARCH_EXCLUDED)->get() as $catalog) {
            $manual->manualPhaseSuphases()->create([
                'catalog_subphases_id' => $catalog->id, 'manual_phases_id' => $phaseId,
                'is_completed' => false,
            ]);
        }
        $visible = $manual->operationalRows($manual->manualPhaseSuphases->where('manual_phases_id', $phaseId), 'research');
        $manual->manualPhaseSuphases()->whereIn('id', $visible->pluck('id'))->update(['is_completed' => true, 'completation_date' => today()]);
        $last = $visible->last()->fresh();
        $last->update(['is_completed' => false, 'completation_date' => null, 'due_on' => today()]);
        $this->get(route('manuals.index', ['phase' => 'research', 'q' => 'Catálogo aislado']))
            ->assertOk()->assertViewHas('summary', fn ($summary) => (int) $summary->ready === 0);
        $this->patchJson(route('manuals.activity', $manual->id), [
            'action' => 'activity', 'activity_id' => $last->catalog_subphases_id,
            'is_completed' => true, 'completation_date' => today()->toDateString(), 'version' => 0,
        ])->assertOk()->assertJsonPath('progress', 100);
        $this->get(route('manuals.index', ['phase' => 'research', 'q' => 'Catálogo aislado']))
            ->assertOk()->assertViewHas('summary', fn ($summary) => (int) $summary->ready === 1);
        $manual = $manual->fresh()->load(ManualWorkflow::RELATIONS);
        $this->assertEquals(100, $manual->progress());
        $retired = $manual->manualPhaseSuphases->first(fn ($row) => $row->catalogSubphase->activity_key === 'research.1');
        $this->patchJson(route('manuals.activity', $manual->id), [
            'action' => 'activity', 'activity_id' => $retired->catalog_subphases_id,
            'is_completed' => true, 'completation_date' => today()->toDateString(), 'version' => 1,
        ])->assertUnprocessable();
        $this->assertFalse($retired->fresh()->is_completed);
        $this->patchJson(route('manuals.activity', $manual->id), ['action' => 'advance', 'confirmed' => true, 'version' => 1])
            ->assertUnprocessable()->assertJsonValidationErrors('committees');
        $this->assertSame($phaseId, $manual->fresh()->manual_phases_id);
        $member = \App\Models\CommitteeMember::create(['grades_id' => 1, 'full_name' => 'Integrante de prueba', 'identification' => '0000000099']);
        foreach ([1, 2] as $type) {
            $manual->manualCommitteeMembers()->create(['committee_type_id' => $type, 'committee_members_id' => $member->id]);
        }
        $this->patchJson(route('manuals.activity', $manual->id), ['action' => 'advance', 'version' => 1])->assertUnprocessable();
        $this->patchJson(route('manuals.activity', $manual->id), ['action' => 'advance', 'confirmed' => true, 'version' => 1])->assertOk();
        $this->assertSame('experimentation', $manual->fresh()->manualPhase->slug);
        $this->assertDatabaseHas('manual_phase_suphases', ['id' => $retired->id, 'is_completed' => false]);
    }

    public function test_completed_historical_rows_cannot_replace_missing_or_pending_visible_activities(): void
    {
        $manual = $this->manual('research', 6);
        foreach (CatalogSubphase::whereIn('activity_key', \App\Services\OperationalCatalog::RESEARCH_EXCLUDED)->get() as $catalog) {
            $manual->manualPhaseSuphases()->create([
                'catalog_subphases_id' => $catalog->id, 'manual_phases_id' => $manual->manual_phases_id,
                'is_completed' => true, 'completation_date' => today(),
            ]);
        }
        $visible = $manual->operationalRows($manual->fresh()->manualPhaseSuphases->where('manual_phases_id', $manual->manual_phases_id), 'research');
        $last = $visible->last();
        $manual->manualPhaseSuphases()->whereIn('id', $visible->pluck('id'))->update(['is_completed' => true, 'completation_date' => today()]);
        $last->fresh()->update(['is_completed' => false, 'completation_date' => null]);
        $this->assertEquals(90.91, $manual->fresh()->load(ManualWorkflow::RELATIONS)->progress());
        $last->delete(); // Simulate an incomplete local fixture.
        $this->assertEquals(90.91, $manual->fresh()->load(ManualWorkflow::RELATIONS)->progress());
        $this->patchJson(route('manuals.activity', $manual->id), ['action' => 'advance', 'confirmed' => true, 'version' => 0])
            ->assertUnprocessable()->assertJsonValidationErrors('phase');
        $this->assertSame(6, $manual->manualPhaseSuphases()->whereHas('catalogSubphase', fn ($q) =>
            $q->whereIn('activity_key', \App\Services\OperationalCatalog::RESEARCH_EXCLUDED))->whereNotNull('completation_date')->count());
    }

    public function test_research_planning_is_independent_of_completion_and_alerts(): void
    {
        $manual = $this->manual('research');
        $rows = $manual->manualPhaseSuphases->where('manual_phases_id', $manual->manual_phases_id)->values();
        $this->assertCount(7, $rows);
        $patch = function (array $payload) use ($manual) {
            return $this->patchJson(route('manuals.activity', $manual->id), $payload + ['version' => $manual->fresh()->lock_version]);
        };
        $patch(['action' => 'activity', 'activity_id' => $rows[0]->catalog_subphases_id, 'is_completed' => true])
            ->assertUnprocessable()->assertJsonValidationErrors('completation_date');
        foreach ($rows as $row) {
            $patch(['action' => 'plan', 'activity_id' => $row->catalog_subphases_id, 'due_on' => today()->addDays(3)->toDateString()])
                ->assertOk()->assertJsonPath('progress', 0)->assertJsonPath('activity_state.schedule.label', 'Programada');
            $this->assertFalse($row->fresh()->is_completed);
            $this->assertNull($row->fresh()->completation_date);
            $this->assertSame(today()->addDays(3)->toDateString(), $row->fresh()->due_on->toDateString());
        }
        $patch(['action' => 'activity', 'activity_id' => $rows[0]->catalog_subphases_id, 'is_completed' => true])
            ->assertOk()->assertJsonPath('progress', 14.29)
            ->assertJsonPath('activity_state.completation_date', today()->addDays(3)->toDateString());
        $patch(['action' => 'activity', 'activity_id' => $rows[0]->catalog_subphases_id, 'is_completed' => false])
            ->assertOk()->assertJsonPath('progress', 0);
        foreach ([0 => [-1, 'Vencida'], 1 => [0, 'Vence hoy'], 2 => [1, 'Vence mañana']] as $index => [$days, $label]) {
            $patch(['action' => 'plan', 'activity_id' => $rows[$index]->catalog_subphases_id, 'due_on' => today()->addDays($days)->toDateString()])
                ->assertOk()->assertJsonPath('activity_state.schedule.label', $label);
        }
        $this->get(route('manuals.index', ['phase' => 'research']))->assertOk()
            ->assertSee('schedule-alert')->assertSee('Vencida')->assertSee('Vence hoy')->assertSee('Vence mañana');
        $due = today()->subDay()->toDateString();
        $patch(['action' => 'activity', 'activity_id' => $rows[0]->catalog_subphases_id, 'is_completed' => true])
            ->assertOk()->assertJsonPath('progress', 14.29)->assertJsonPath('activity_state.due_on', $due)
            ->assertJsonPath('activity_state.completation_date', $due)
            ->assertJsonPath('activity_state.schedule.label', 'Cumplida');
        $patch(['action' => 'activity', 'activity_id' => $rows[0]->catalog_subphases_id, 'is_completed' => false])
            ->assertOk()->assertJsonPath('progress', 0)->assertJsonPath('activity_state.schedule.label', 'Vencida');
        $patch(['action' => 'plan', 'activity_id' => $rows[0]->catalog_subphases_id, 'due_on' => today()->addDays(2)->toDateString()])
            ->assertOk()->assertJsonPath('progress', 0)->assertJsonPath('activity_state.schedule.label', 'Programada');
        $patch(['action' => 'plan', 'activity_id' => $rows[0]->catalog_subphases_id, 'due_on' => null])
            ->assertOk()->assertJsonPath('activity_state.schedule.label', 'Sin programar');
        $this->patchJson(route('manuals.activity', $manual->id), [
            'action' => 'plan', 'activity_id' => $rows[0]->catalog_subphases_id, 'due_on' => $due, 'version' => 0,
        ])->assertConflict();
        $this->assertNull($rows[0]->fresh()->due_on);
    }

    public function test_future_planned_dates_count_when_marked_complete_in_research(): void
    {
        $manual = $this->manual('research');
        $rows = $manual->manualPhaseSuphases->where('manual_phases_id', $manual->manual_phases_id)->values();
        $future = today()->addDays(5);
        $manual->manualPhaseSuphases()->whereIn('id', $rows->pluck('id'))->update([
            'due_on' => $future, 'is_completed' => true, 'completation_date' => $future,
        ]);
        $rows->last()->fresh()->update(['is_completed' => false, 'completation_date' => null]);
        $this->patchJson(route('manuals.activity', $manual->id), [
            'action' => 'activity', 'activity_id' => $rows->last()->catalog_subphases_id,
            'is_completed' => true, 'version' => 0,
        ])->assertOk()->assertJsonPath('progress', 100)->assertJsonPath('activity_state.completation_date', $future->toDateString());
        $this->get(route('manuals.index', ['phase' => 'research']))
            ->assertOk()->assertViewHas('summary', fn ($summary) => (int) $summary->ready === 1);
    }

    public function test_planning_rejects_retired_other_phase_and_unauthorized_edits(): void
    {
        $manual = $this->manual('research');
        $retired = CatalogSubphase::where('activity_key', 'research.1')->firstOrFail();
        $manual->manualPhaseSuphases()->create([
            'catalog_subphases_id' => $retired->id, 'manual_phases_id' => $manual->manual_phases_id,
            'is_completed' => true, 'completation_date' => today()->subDay(),
        ]);
        $this->patchJson(route('manuals.activity', $manual->id), [
            'action' => 'plan', 'activity_id' => $retired->id, 'due_on' => today()->toDateString(), 'version' => 0,
        ])->assertUnprocessable();
        $row = $manual->manualPhaseSuphases()->where('manual_phases_id', $manual->manual_phases_id)->firstOrFail();
        $other = User::factory()->create()->assignRole('none');
        $this->actingAs($other)->patchJson(route('manuals.activity', $manual->id), [
            'action' => 'plan', 'activity_id' => $row->catalog_subphases_id, 'due_on' => today()->toDateString(), 'version' => 0,
        ])->assertForbidden();
        $this->assertNull($row->fresh()->due_on);
        $experiment = $this->manual('experimentation');
        $this->actingAs(User::role('admin')->first())->patchJson(route('manuals.activity', $experiment->id), [
            'action' => 'plan', 'activity_id' => $experiment->manualPhaseSuphases->firstWhere('manual_phases_id', $experiment->manual_phases_id)->catalog_subphases_id,
            'due_on' => today()->toDateString(), 'version' => 0,
        ])->assertUnprocessable();
    }

    private function legacyManual(string $slug): Manual
    {
        $manual = $this->manual($slug, 2, 8);
        $fourth = CatalogSubphase::where('activity_key', 'research.validation-meeting.4')->value('id');
        $manual->manualPhaseSuphases()->where('catalog_subphases_id', $fourth)->delete(); // Build a pre-upgrade fixture only in SQLite memory.
        $manual->phaseStates()->whereIn('manual_phase_id', ManualPhase::whereIn('slug', ['research', 'experimentation'])->pluck('id'))->update(['catalog_version' => 2]);
        $exp = ManualPhase::where('slug', 'experimentation')->first();
        foreach ([6, 7, 8] as $number) {
            $catalog = CatalogSubphase::firstOrCreate(['activity_key' => 'experimentation.'.($number + 3)], ['manual_phases_id' => $exp->id, 'suphase_name' => 'AVANCE LEGADO '.$number, 'position' => $number + 3, 'advance_number' => $number, 'is_active' => true]);
            $manual->manualPhaseSuphases()->firstOrCreate(['catalog_subphases_id' => $catalog->id], ['manual_phases_id' => $exp->id, 'is_completed' => false]);
        }
        $manual->manualPhaseSuphases()->whereIn('manual_phases_id', ManualPhase::whereIn('slug', ['research', 'experimentation'])->pluck('id'))->update(['is_completed' => true, 'completation_date' => today()->subDay()]);

        return $manual->fresh()->load(ManualWorkflow::RELATIONS);
    }

    public function test_prepared_migration_archives_evidence_without_rewriting_closed_history(): void
    {
        $open = $this->legacyManual('research');
        $closed = $this->legacyManual('cgft');
        $beforeClosed = DB::table('manual_phase_suphases')->where('manuals_id', $closed->id)->orderBy('id')->get()->toArray();
        $beforeOpen = DB::table('manual_phase_suphases')->where('manuals_id', $open->id)->orderBy('id')->get();
        $catalogIds = CatalogSubphase::pluck('id', 'activity_key');
        $migration = require database_path('migrations/2026_10_24_000002_upgrade_variable_activity_catalogs.php');
        $migration->up();
        $open = $open->fresh()->load(ManualWorkflow::RELATIONS);
        $closed = $closed->fresh()->load(ManualWorkflow::RELATIONS);
        $this->assertEquals($beforeClosed, DB::table('manual_phase_suphases')->where('manuals_id', $closed->id)->orderBy('id')->get()->toArray());
        $this->assertSame(8, $closed->experimentation_advances);
        $this->assertSame(7, $closed->expectedActivities('research'));
        $this->assertSame(14, $closed->expectedActivities('experimentation'));
        $this->assertEquals(100, $closed->progress(ManualPhase::where('slug', 'research')->value('id')));
        $this->assertSame(5, $open->experimentation_advances);
        $this->assertCount(3, $open->legacyActivities);
        $this->assertTrue($open->legacyActivities->every(fn ($row) => $row->is_completed && $row->completation_date->isSameDay(today()->subDay())));
        $fourth = $open->manualPhaseSuphases->first(fn ($row) => $row->catalogSubphase->activity_key === 'research.validation-meeting.4');
        $this->assertFalse($fourth->is_completed);
        $this->assertNull($fourth->completation_date);
        foreach ($beforeOpen as $row) {
            $after = DB::table('manual_phase_suphases')->find($row->id);
            $this->assertSame($row->is_completed, $after->is_completed);
            $this->assertSame($row->completation_date, $after->completation_date);
        }
        foreach ($catalogIds as $key => $id) {
            $this->assertSame($id, CatalogSubphase::where('activity_key', $key)->value('id'));
        }
        $this->assertSame(35, CatalogSubphase::where('is_active', true)->count());
        $this->assertSame(2, DB::table('manual_events')->where('action', 'variable_catalog_updated')->count());
        $this->assertCount(7, $open->events()->where('action', 'variable_catalog_updated')->first()->before['phases']['research']['activities']);
        $version = $open->lock_version;
        $migration->up();
        $this->assertSame($version, $open->fresh()->lock_version);
        $this->assertSame(2, DB::table('manual_events')->where('action', 'variable_catalog_updated')->count());
    }

    public function test_reopening_a_closed_legacy_phase_uses_current_catalog_and_preserves_retired_rows(): void
    {
        $manual = $this->legacyManual('edition');
        $phase = ManualPhase::where('slug', 'experimentation')->first();
        $manual->manual_phases_id = $phase->id;
        $manual->save();
        app(ManualWorkflow::class)->reopenVariablePhase($manual, $phase);
        $manual = $manual->fresh()->load(ManualWorkflow::RELATIONS);
        $this->assertSame(5, $manual->experimentation_advances);
        $this->assertSame(11, $manual->expectedActivities('experimentation'));
        $this->assertCount(3, $manual->legacyActivities);
        $this->assertDatabaseHas('manual_events', ['manual_id' => $manual->id, 'action' => 'variable_catalog_reopened']);
    }
}
