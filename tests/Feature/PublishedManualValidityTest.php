<?php

namespace Tests\Feature;

use App\Models\Manual;
use App\Models\ManualPhase;
use App\Models\ManualType;
use App\Models\User;
use App\Services\PublishedManualValidity;
use App\Services\ManualWorkflow;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublishedManualValidityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([\Database\Seeders\ManualPhasesSeeder::class, \Database\Seeders\CatalogSubphasesSeeder::class, \Database\Seeders\ManualTypesSeeder::class, \Database\Seeders\RoleSeeder::class]);
        $user = User::factory()->create();
        $user->assignRole('admin');
        $this->actingAs($user);
    }

    private function published(array $extra = []): Manual
    {
        return Manual::create($extra + ['manual_name'=>'Manual vigente', 'manual_types_id'=>ManualType::first()->id,
            'manual_phases_id'=>ManualPhase::whereSlug('cgft')->value('id'), 'is_active'=>true, 'is_published'=>true,
            'published_on'=>'2020-02-29', 'research_advances'=>2, 'experimentation_advances'=>2]);
    }

    public function test_consolidated_countdown_uses_calendar_years_and_months_and_handles_expiry(): void
    {
        $manual = $this->published();
        $service = new PublishedManualValidity();
        $this->assertSame('El manual perderá su vigencia en 4 años y 6 meses.', $service->remainingMessage($manual, Carbon::parse('2020-08-28')));
        $this->assertSame('El manual perderá su vigencia en 1 año y 1 mes.', $service->remainingMessage($manual, Carbon::parse('2024-01-28')));
        $this->assertSame('El manual perderá su vigencia en menos de un mes.', $service->remainingMessage($manual, Carbon::parse('2025-02-27')));
        $this->assertSame('El manual perdió su vigencia el 28/02/2025.', $service->remainingMessage($manual, Carbon::parse('2025-02-28')));
        $this->assertSame(['message' => 'Vigente: quedan 1 año y 1 mes', 'class' => 'valid'], $service->dashboardStatus($manual, Carbon::parse('2024-01-28')));
        $this->assertSame(['message' => 'Vigencia vencida: 28/02/2025', 'class' => 'expired'], $service->dashboardStatus($manual, Carbon::parse('2025-02-28')));
        $manual->is_published = false;
        $this->assertSame('', $service->remainingMessage($manual, today()));
        $manual->is_published = true;
        $manual->published_on = null;
        $this->assertStringContainsString('Sin fecha', $service->remainingMessage($manual, today()));
    }

    public function test_consolidated_message_is_only_shown_for_published_manuals(): void
    {
        $this->travelTo(Carbon::parse('2024-01-28'));
        $this->published();
        $this->get(route('dashboard', ['phase'=>'published']))->assertOk()
            ->assertSee('Vigente: quedan 1 año y 1 mes')
            ->assertDontSee('El manual perderá su vigencia en 1 año y 1 mes.');
        $this->published(['manual_name'=>'Manual en proceso', 'is_published'=>false]);
        $this->get(route('dashboard', ['phase'=>'process']))->assertOk()->assertDontSee('El manual perderá su vigencia');
    }

    public function test_calendar_anniversary_and_fifteen_month_window_have_exact_boundaries(): void
    {
        $manual = $this->published();
        $service = new PublishedManualValidity();
        $plan = $service->build($manual, Carbon::parse('2023-11-27'));
        $this->assertSame('2025-02-28', $plan['expires']->toDateString());
        $this->assertSame('2023-11-28', $plan['renewal']->toDateString());
        $this->assertSame('Vigente', $plan['status']);
        $this->assertCount(6, $plan['phases']);
        $this->assertSame('2023-11-27', $plan['phases'][0]['end']->toDateString());
        $this->assertSame('planning', $plan['phases'][1]['phase']->slug);
        $this->assertSame('2025-02-27', $plan['phases'][5]['end']->toDateString());
        $this->assertStringContainsString('últimos 15 meses', $service->build($manual, Carbon::parse('2023-11-28'))['status']);
        $this->assertStringContainsString('cumplida', $service->build($manual, Carbon::parse('2025-02-28'))['status']);
        $manual->is_published = false;
        $this->assertSame([], $service->build($manual, today())['phases']);
    }

    public function test_legalizado_is_authoritative_and_missing_evidence_is_not_invented(): void
    {
        $manual = $this->published();
        app(ManualWorkflow::class)->configure($manual, true);
        $legal = $manual->manualPhaseSuphases()->whereHas('catalogSubphase', fn ($q) => $q->where('activity_key','cgft.2'))->firstOrFail();
        $legal->update(['is_completed'=>true, 'completation_date'=>'2021-04-30']);
        $plan = (new PublishedManualValidity())->build($manual->fresh(), today());
        $this->assertSame('2021-04-30', $plan['start']->toDateString());
        $this->assertSame('2026-04-30', $plan['expires']->toDateString());
        $legal->update(['is_completed'=>false, 'completation_date'=>null]);
        $this->assertNull((new PublishedManualValidity())->build($manual->fresh(), today())['start']);
    }

    public function test_publication_stores_legalizado_instead_of_an_unrelated_declared_date(): void
    {
        $manual = $this->published(['is_published'=>false, 'published_on'=>null]);
        app(ManualWorkflow::class)->configure($manual, true);
        $manual->phaseStates()->where('manual_phase_id',$manual->manual_phases_id)->update(['started_on'=>'2020-01-01']);
        $manual->manualPhaseSuphases()->update(['is_completed'=>true, 'completation_date'=>'2020-03-01']);
        $manual->manualPhaseSuphases()->whereHas('catalogSubphase', fn ($q) => $q->where('activity_key','cgft.2'))
            ->update(['completation_date'=>'2020-02-29']);
        $this->patchJson(route('manuals.activity',$manual->id), ['action'=>'advance','confirmed'=>true,
            'version'=>$manual->fresh()->lock_version, 'published_on'=>'2025-01-01'])->assertOk();
        $this->assertSame('2020-02-29', $manual->fresh()->published_on->toDateString());
    }

    public function test_schedule_and_pdf_include_published_validity_without_changing_tracking(): void
    {
        $manual = $this->published(['published_on'=>'2026-01-01']);
        $filters = ['phase'=>'published','year'=>2026,'start_month'=>1,'months'=>60];
        $this->get(route('dashboard.schedule',$filters))->assertOk()->assertSee('Vigencia de 5 años')
            ->assertSee('Nuevo manual')->assertViewHas('rows', fn ($rows) => count($rows[0]['bars']) === 6);
        $this->get(route('reports.schedule',$filters))->assertOk()->assertHeader('Content-Type','application/pdf');
        $this->assertSame(0, $manual->manualPhaseSuphases()->count());
        $this->assertSame('2026-01-01', $manual->fresh()->published_on->toDateString());
    }
}
