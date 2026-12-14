@php($editionKey=$activity->activity_key)
@if(in_array($editionKey,[App\Services\EditionActivity::START,App\Services\EditionActivity::REVIEW]))
<label class="edition-label" for="follow-{{ $state->id }}">Seguimiento</label>
<textarea @disabled(!($canOperate ?? true)) id="follow-{{ $state->id }}" class="edition-field form-control" data-field="follow_up" rows="2" maxlength="500" placeholder="Detalle breve del seguimiento">{{ $state->follow_up }}</textarea>
@endif
@if($editionKey===App\Services\EditionActivity::LAYOUT)
<label class="edition-label" for="activity-start-{{ $state->id }}">Inicio de maquetación</label>
<input @disabled(!($canOperate ?? true)) id="activity-start-{{ $state->id }}" class="edition-field form-control" data-field="started_on" type="date" value="{{ $state->started_on?->format('Y-m-d') }}">
@endif
@if(in_array($editionKey,[App\Services\EditionActivity::REVIEW,App\Services\EditionActivity::LAYOUT]))
<label class="edition-label" for="due-{{ $state->id }}">Fecha máxima de trámite</label>
<input @disabled(!($canOperate ?? true)) id="due-{{ $state->id }}" class="edition-field form-control" data-field="due_on" type="date" value="{{ $state->due_on?->format('Y-m-d') }}">
@endif
@if($editionKey===App\Services\EditionActivity::LAYOUT)
@php($responsibleLabel = $state->responsibleUser ? $state->responsibleUser->name.' · '.$state->responsibleUser->email.($state->responsibleUser->is_active ? '' : ' (inactivo)') : '')
<label class="edition-label" for="responsible-search-{{ $state->id }}">Responsable</label>
<input @disabled(!($canOperate ?? true)) id="responsible-search-{{ $state->id }}" type="text" list="responsible-options-{{ $state->id }}" class="responsible-query form-control" autocomplete="off" placeholder="Sin asignar · busca por apellido" value="{{ $responsibleLabel }}" data-url="{{ route('manuals.responsibleOptions',$manual->id) }}" aria-describedby="responsible-state-{{ $state->id }}">
<datalist id="responsible-options-{{ $state->id }}"><option value="Sin asignar"></option></datalist>
<input type="hidden" class="edition-field" data-field="responsible_user_id" value="{{ $state->responsible_user_id }}">
<small id="responsible-state-{{ $state->id }}" class="responsible-state" role="status">Escribe un apellido y elige una sugerencia.</small>
@endif
<span class="deadline-state">{{ $state->deadlineStatus() }}</span>
