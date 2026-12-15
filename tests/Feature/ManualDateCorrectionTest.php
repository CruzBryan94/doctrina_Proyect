<?php
namespace Tests\Feature;

use App\Models\{Manual, ManualType, User, ManualEvent, ManualPhaseVisit};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ManualDateCorrectionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([\Database\Seeders\ManualPhasesSeeder::class, \Database\Seeders\CatalogSubphasesSeeder::class, \Database\Seeders\ManualTypesSeeder::class, \Database\Seeders\RoleSeeder::class]);
        $user=User::factory()->create(); $user->assignRole('admin'); $this->actingAs($user);
    }
    private function payload(): array
    {
        $type=ManualType::first();
        return ['manual_name'=>'Prueba fechas', 'manual_types_id'=>$type->id,'doctrinal_map_id'=>$type->doctrinal_map_id,
            'classification'=>'generated','research_advances'=>2,'experimentation_advances'=>2];
    }
    private function manual(): Manual
    {
        $this->post(route('manuals.store'),$this->payload()+['entry_phase'=>'planning','process_started_on'=>'2026-01-01','phase_started_on'=>'2026-01-02'])->assertSessionHasNoErrors();
        return Manual::first();
    }
    public function test_edit_dates_is_atomic_audited_and_preserves_creation_and_activities(): void
    {
        $manual=$this->manual(); $created=$manual->created_at->toDateTimeString();
        $activities=$manual->manualPhaseSuphases()->get()->toArray();
        $this->get(route('manuals.editOneManual',$manual->id))->assertOk()->assertSee('name="process_started_on"',false)->assertSee('name="phase_started_on"',false);
        $this->put(route('manuals.updateOneManual',$manual->id),$this->payload()+['version'=>0,'process_started_on'=>'2026-01-03','phase_started_on'=>'2026-01-04'])->assertSessionHasNoErrors()->assertRedirect();
        $manual->refresh();
        $this->assertSame('2026-01-03',$manual->process_started_on->toDateString());
        $this->assertSame('2026-01-04',$manual->currentStart()->toDateString());
        $this->assertSame($created,$manual->created_at->toDateTimeString());
        $this->assertSame($activities,$manual->manualPhaseSuphases()->get()->toArray());
        $this->assertSame(1,$manual->lock_version);
        $this->assertSame('2026-01-04',ManualPhaseVisit::first()->entered_on->toDateString());
        $event=ManualEvent::whereAction('start')->firstOrFail();
        $this->assertSame('2026-01-02',$event->before['started_on']);
        $this->assertSame('2026-01-04',$event->after['started_on']);
        $edited=ManualEvent::whereAction('edited')->firstOrFail();
        $this->assertStringStartsWith('2026-01-01',$edited->before['process_started_on']);
        $this->assertStringStartsWith('2026-01-03',$edited->after['process_started_on']);
    }
    public function test_incompatible_dates_roll_back_the_whole_edit_and_stale_version_is_rejected(): void
    {
        $manual=$this->manual();
        $manual->manualPhaseSuphases()->first()->update(['is_completed'=>true,'completation_date'=>'2026-01-05']);
        $this->putJson(route('manuals.updateOneManual',$manual->id),$this->payload()+['version'=>0,'process_started_on'=>'2026-01-03','phase_started_on'=>'2026-01-06'])->assertUnprocessable();
        $this->assertSame('2026-01-01',$manual->fresh()->process_started_on->toDateString());
        $this->assertSame('2026-01-02',$manual->fresh()->currentStart()->toDateString());
        $this->assertSame(1,ManualEvent::count());
        $this->putJson(route('manuals.updateOneManual',$manual->id),$this->payload()+['version'=>99,'phase_started_on'=>'2026-01-04'])->assertStatus(409);
    }
    public function test_permissions_and_omission_preserve_existing_dates(): void
    {
        $manual=$this->manual();
        $this->put(route('manuals.updateOneManual',$manual->id),$this->payload()+['version'=>0])->assertSessionHasNoErrors();
        $this->assertSame('2026-01-01',$manual->fresh()->process_started_on->toDateString());
        $user=User::factory()->create();$user->assignRole('supervisor');$this->actingAs($user);
        $this->putJson(route('manuals.updateOneManual',$manual->id),$this->payload()+['version'=>1,'phase_started_on'=>'2026-01-04'])->assertForbidden();
    }
}
