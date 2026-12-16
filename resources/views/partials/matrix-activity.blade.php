@if(array_key_exists($activity->activity_key,App\Services\EditionActivity::NAMES))@include('partials.edition-fields')@endif
@if($phase->slug === 'edition')<span class="edition-label">Cumplimiento</span>@endif
@if($phase->slug === 'research')
<div class="research-plan">
<input type="date" class="planned-date" data-editable="{{ $canOperate ? '1' : '0' }}" aria-label="Fecha prevista de {{ $activity->suphase_name }} para {{ $manual->manual_name }}" value="{{ $state->due_on?->format('Y-m-d') }}" @disabled(!$canOperate || $state->is_completed)>
<button type="button" class="clear-plan btn btn-sm btn-light" @disabled(!$canOperate || $state->is_completed || !$state->due_on)>Quitar fecha</button>
</div>
@endif
<div class="activity-controls">
<input type="checkbox" class="completion-toggle" @disabled(!$canOperate) aria-label="{{ $manual->manual_name }}: {{ $activity->suphase_name }}" @checked($state->is_completed)>

@if($phase->slug !== 'research')
<input type="date" class="completion-date" aria-label="Fecha de {{ $activity->suphase_name }} para {{ $manual->manual_name }}" max="{{ today()->format('Y-m-d') }}" value="{{ $state->completation_date?->format('Y-m-d') }}" @disabled(!$canOperate || !$state->is_completed)>
@endif
</div>
@if($phase->slug === 'research')
@php($schedule=App\Services\ResearchSchedule::status($state))
<span class="cell-state schedule-state {{ $schedule['level'] }}" aria-live="polite">{{ $schedule['label'] }}</span>
@else
<span class="cell-state" aria-live="polite">{{ $state->is_completed ? 'Guardado' : 'Pendiente' }}</span>
@endif
