<?php

namespace Tests\Feature;

use App\Models\CommitteeMember;
use App\Models\Manual;
use App\Models\ManualPhase;
use App\Models\ManualPhaseNote;
use App\Models\ManualPhaseVisit;
use App\Models\ManualType;
use App\Models\MilitaryUnit;
use App\Models\User;
use App\Services\ManualWorkflow;
use Database\Seeders\CatalogSubphasesSeeder;
use Database\Seeders\CommitteeTypeSeeder;
use Database\Seeders\Grade_Seeder;
use Database\Seeders\ManualPhasesSeeder;
use Database\Seeders\ManualTypesSeeder;
use Database\Seeders\MilitaryUnitsSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use ZipArchive;

class PhaseExcelTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([Grade_Seeder::class, CommitteeTypeSeeder::class, MilitaryUnitsSeeder::class, ManualPhasesSeeder::class, CatalogSubphasesSeeder::class, ManualTypesSeeder::class, RoleSeeder::class]);
    }

    public function test_only_assigned_roles_can_export_even_with_admin_access(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        foreach (['supervisor', 'admin', 'investigador', 'publicados'] as $role) {
            $user->syncRoles([$role]);
            $this->get('/manuals/excel/planning')->assertForbidden();
            $this->get('/manuals?phase=planning')->assertOk()->assertDontSee('Descargar Excel');
        }
        $user->syncRoles(['admin', 'planificador']);
        $this->get('/manuals?phase=planning')->assertOk()->assertSee('Descargar Excel');
        $response = $this->get('/manuals/excel/planning')->assertOk();
        unlink($response->getFile()->getPathname());
        $this->get('/manuals/excel/edition')->assertForbidden();
        $this->get('/manuals/excel/unknown')->assertNotFound();
        $user->update(['is_active' => false]);
        $this->assertFalse($user->canExportPhase(ManualPhase::whereSlug('planning')->first()));
    }

    private function manual(ManualPhase $phase, string $name): Manual
    {
        $manual = Manual::create([
            'manual_name' => $name, 'manual_types_id' => ManualType::first()->id, 'manual_phases_id' => $phase->id,
            'research_advances' => 2, 'experimentation_advances' => 2, 'is_active' => true, 'is_published' => false,
        ]);
        app(ManualWorkflow::class)->configure($manual);
        $manual->phaseStates()->where('manual_phase_id', $phase->id)->update(['started_on' => today()->subWeek()]);
        $manual->manualPhaseSuphases()->where('manual_phases_id', $phase->id)->first()
            ->update(['is_completed' => true, 'completation_date' => today()]);

        return $manual;
    }

    private function sheets(string $slug): array
    {
        $response = $this->get('/manuals/excel/'.$slug);
        $response->assertOk()->assertDownload()->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $path = $response->getFile()->getPathname();
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($path));
        $sheets = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $xml = $zip->getFromIndex($i);
            $this->assertNotFalse(simplexml_load_string($xml));
            if (str_starts_with($zip->getNameIndex($i), 'xl/worksheets/')) {
                $sheets[] = $xml;
            }
        }
        $zip->close();
        unlink($path);

        return $sheets;
    }

    public function test_each_phase_includes_formulas_for_existing_and_new_manuals(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        foreach (ManualPhase::all() as $phase) {
            $user->syncRoles([ManualPhase::ROLES[$phase->slug]]);
            $this->manual($phase, '=2+2 & prueba');
            [$summary, $sheet] = $this->sheets($phase->slug);
            $this->assertStringContainsString('AVERAGE(Seguimiento!', $summary);
            $this->assertStringContainsString('=2+2 &amp; PRUEBA</t>', $sheet);
            $this->assertStringContainsString('r="B204" s="5"><f>', $sheet);
            $this->assertStringContainsString('dataValidations', $sheet);
            $this->assertStringContainsString('sqref="D4:D204"><formula1>1</formula1><formula2>2958465</formula2>', $sheet);
            $this->assertStringContainsString($phase->catalogSubphases->first()->activity_key, $sheet);
        }
    }

    public function test_history_and_names_are_scoped_to_the_phase(): void
    {
        $this->actingAs(User::factory()->create()->assignRole('investigador'));
        $phase = ManualPhase::whereSlug('research')->first();
        $other = ManualPhase::whereSlug('experimentation')->first();
        $manual = $this->manual($phase, 'Actual');
        $manual->update(['doctrine_subcategory_id' => \App\Models\DoctrineSubcategory::whereName('MANIOBRA')->firstOrFail()->id]);
        $past = $this->manual($other, 'Transferido');
        $this->manual($other, 'Excluido');
        foreach ([1 => 'Integrante local', 3 => 'Integrante externo'] as $id => $name) {
            $member = CommitteeMember::create(['grades_id' => 1, 'full_name' => $name, 'identification' => '000000000'.$id]);
            $manual->manualCommitteeMembers()->create(['committee_type_id' => $id, 'committee_members_id' => $member->id]);
        }
        $unit = MilitaryUnit::first();
        $manual->manualMilitaryUnits()->create(['committee_type_id' => 1, 'military_units_id' => $unit->id]);
        ManualPhaseNote::create(['manual_id' => $manual->id, 'manual_phase_id' => $other->id, 'note' => 'Nota externa']);
        $past->manualPhaseSuphases()->where('manual_phases_id', $phase->id)->first()->update(['is_legacy' => true]);
        foreach (['advance', 'retreat'] as $action) {
            $event = $past->events()->create(['action' => $action]);
            ManualPhaseVisit::create(['manual_id' => $past->id, 'manual_phase_id' => $phase->id, 'exit_event_id' => $event->id,
                'entered_recorded_at' => now(), 'entry_basis' => 'unknown', 'source' => 'live']);
        }
        [, $tracking, $history, $tasks] = $this->sheets('research');
        $this->assertStringContainsString('ACCIÓN DECISIVA', $tracking);
        $this->assertStringContainsString('MANIOBRA', $tracking);
        $this->assertStringContainsString('INTEGRANTE LOCAL', $tracking);
        $this->assertStringContainsString($unit->unit_name, html_entity_decode($tracking));
        $this->assertSame(2, substr_count($history, '>TRANSFERIDO</t>'));
        $this->assertStringContainsString('research.2</t>', $tasks);
        $this->assertStringNotContainsString('research.1</t>', $tracking);
        $this->assertStringContainsString('Anterior</t>', $tasks);
        $this->assertStringNotContainsString('TRANSFERIDO', $tracking);
        foreach (['Nota externa', 'INTEGRANTE EXTERNO', 'EXCLUIDO', 'experimentation.1'] as $secret) {
            $this->assertStringNotContainsString($secret, $tracking.$history.$tasks);
        }
    }
}
