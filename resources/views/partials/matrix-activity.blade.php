@if(array_key_exists($activity->activity_key,App\Services\EditionActivity::NAMES))@include('partials.edition-fields')@endif
@if($phase->slug === 'edition')<span class="edition-label">Cumplimiento</span>@endif
<div class="activity-controls">
<input type="checkbox" class="completion-toggle" @disabled(!$canOperate) aria-label="{{ $manual->manual_name }}: {{ $activity->suphase_name }}" @checked($state->is_completed)>

<input type="date" class="completion-date" aria-label="Fecha de {{ $activity->suphase_name }} para {{ $manual->manual_name }}" max="{{ today()->format('Y-m-d') }}" value="{{ $state->completation_date?->format('Y-m-d') }}" @disabled(!$canOperate || !$state->is_completed)>
</div>
<span class="cell-state" aria-live="polite">{{ $state->is_completed ? 'Guardado' : 'Pendiente' }}</span>