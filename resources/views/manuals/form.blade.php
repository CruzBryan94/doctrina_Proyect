@extends('layouts.artemis')
@section('title', $manual->exists ? 'Editar manual' : 'Nuevo manual')
@section('content')
<div class="page-heading"><div><div class="eyebrow">Gestión del manual</div><h1>{{ $manual->exists ? 'Editar manual' : 'Crear nuevo manual' }}</h1><p class="page-subtitle">{{ $manual->exists ? 'Los cambios generales conservan el avance y el historial.' : 'Elige la fase de incorporación. Los antecedentes desconocidos se conservan sin información.' }}</p></div><a href="{{ $returnTo }}" class="btn btn-light">Volver a la matriz</a></div>
@if(!$manual->exists)
<form method="GET" action="{{ route('manuals.newManual') }}" class="filters"><div><label for="entry-choice">Fase de incorporación</label><select id="entry-choice" name="entry_phase" class="form-select" onchange="this.form.requestSubmit()">@foreach($entryPhases as $slug=>$name)<option value="{{ $slug }}" @selected($entryPhase===$slug)>{{ $name }}</option>@endforeach</select></div><span class="form-text">Elige antes de llenar los datos.</span></form>
@endif
<form method="POST" action="{{ $manual->exists ? route('manuals.updateOneManual',$manual->id) : route('manuals.store') }}" id="manual-form">
@csrf @if(!$manual->exists)<input type="hidden" name="entry_phase" value="{{ $entryPhase }}">@endif <input type="hidden" name="return_to" value="{{ $returnTo }}"> @if($manual->exists)@method('PUT')<input type="hidden" name="version" value="{{ $manual->lock_version }}">@endif
<div class="form-grid"><div>
<div class="panel"><div class="panel-heading"><h2>Datos generales</h2><span class="badge-soft">{{ $entryPhases[$entryPhase] ?? ($manual->is_published ? 'Publicado' : $manual->manualPhase?->phase_name) }}</span></div><div class="panel-body"><div class="row g-3">
<div class="col-12"><label class="form-label" for="manual_name">Nombre del manual</label><input class="form-control" id="manual_name" name="manual_name" maxlength="250" value="{{ old('manual_name',$manual->manual_name) }}" required></div>
<div class="col-md-6">
    <label class="form-label" for="manual-code">Código del manual (opcional)</label>
    <input class="form-control" id="manual-code" name="code" value="{{ old('code', $manual->code) }}" minlength="3" maxlength="20" aria-describedby="manual-code-help">
    <div class="form-text" id="manual-code-help">De 3 a 20 caracteres. Admite letras, números, símbolos y espacios internos; los espacios al inicio o al final se eliminan.</div>
</div>
<div class="col-md-6"><label class="form-label" for="map">Mapa doctrinario</label><select class="form-select" name="doctrinal_map_id" id="map" required><option value="">Selecciona un mapa</option>@foreach($maps as $map)<option value="{{ $map->id }}" @selected(old('doctrinal_map_id',$manual->exists ? $manual->manualType->doctrinal_map_id : null)==$map->id)>{{ $map->name }}</option>@endforeach</select></div>
<div class="col-md-6"><label class="form-label" for="manual_type">Tipo de manual</label><select id="manual_type" name="manual_types_id" class="form-select" required><option value="">Selecciona un tipo</option>@foreach($maps as $map)@foreach($map->manualTypes as $type)<option data-map="{{ $map->id }}" value="{{ $type->id }}" @selected(old('manual_types_id',$manual->manual_types_id)==$type->id)>{{ $type->code }} · {{ $type->type_name }}</option>@endforeach @endforeach</select></div>
<div class="col-md-6">
    <label class="form-label" for="manual-category">Categoría</label>
    <select class="form-select" id="manual-category" name="doctrine_category_id" aria-describedby="catalog-hint">
        <option value="">Sin asignar</option>
        @foreach($maps as $map)
            @foreach($map->categories as $category)
                <option data-map="{{ $map->id }}" value="{{ $category->id }}" @selected(old('doctrine_category_id', $manual->subcategory?->doctrine_category_id) == $category->id)>{{ $category->name }}</option>
            @endforeach
        @endforeach
    </select>
</div>
<div class="col-md-6">
    <label class="form-label" for="manual-subcategory">Subcategoría</label>
    <select class="form-select" id="manual-subcategory" name="doctrine_subcategory_id" aria-describedby="catalog-hint">
        <option value="">Sin asignar</option>
        @foreach($maps as $map)
            @foreach($map->categories as $category)
                @foreach($category->subcategories as $sub)
                    <option data-category="{{ $category->id }}" value="{{ $sub->id }}" @selected(old('doctrine_subcategory_id', $manual->doctrine_subcategory_id) == $sub->id)>{{ $sub->name }}</option>
                @endforeach
            @endforeach
        @endforeach
    </select>
</div>
<div class="col-12 form-text" id="catalog-hint">Puedes completar ambos campos en cualquier fase. El tipo y la categoría dependen del mapa.</div>
<div class="col-md-6"><label class="form-label" for="classification">Clasificación</label><select class="form-select" id="classification" name="classification" @required(!$manual->exists)><option value="">{{ $manual->exists ? 'Sin información' : 'Selecciona una clasificación' }}</option>@foreach(App\Models\Manual::CLASSIFICATIONS as $value=>$label)<option value="{{ $value }}" @selected(old('classification',$manual->classification)===$value)>{{ $label }}</option>@endforeach</select></div>
@if(!$manual->exists && $entryPhase === 'published')<div class="col-md-4"><label class="form-label" for="published_on">Fecha de publicación</label><input class="form-control" id="published_on" name="published_on" type="date" required value="{{ old('published_on') }}"></div><div class="col-md-4"><label class="form-label" for="publication_order_number">Número de orden general</label><input class="form-control" id="publication_order_number" name="publication_order_number" maxlength="60" required value="{{ old('publication_order_number') }}"></div><div class="col-md-4"><label class="form-label" for="publication_order_date">Fecha de la orden general</label><input class="form-control" id="publication_order_date" name="publication_order_date" type="date" required value="{{ old('publication_order_date') }}"></div>@else
<div class="col-12"><label class="form-label" for="observations">Observaciones</label><textarea class="form-control" name="observations" id="observations" maxlength="255" rows="3">{{ old('observations',$manual->observations) }}</textarea></div>
@endif
@if($entryPhase !== 'published')<div class="col-md-6"><label for="process_started_on" class="form-label">Inicio del proceso (si se conoce)</label><input type="date" class="form-control" name="process_started_on" id="process_started_on" value="{{ old('process_started_on', $manual->exists ? $manual->process_started_on?->format('Y-m-d') : ($entryPhase === 'planning' ? today()->format('Y-m-d') : '')) }}"></div><div class="col-md-6"><label for="phase_started_on" class="form-label">Inicio de esta fase (si se conoce)</label><input type="date" class="form-control" name="phase_started_on" id="phase_started_on" value="{{ old('phase_started_on', $manual->exists ? $manual->currentStart()?->format('Y-m-d') : null) }}"></div>@endif
</div>@if($entryPhase === 'published')<div class="d-flex justify-content-start mt-3"><button class="btn btn-primary" type="submit"><i class="fas fa-save" aria-hidden="true"></i> {{ $manual->exists ? 'Guardar cambios' : 'Guardar manual' }}</button></div>@endif</div></div>
@if($committeeTypes->isNotEmpty())
<div class="panel"><div class="panel-heading"><h2>Comités de {{ $entryPhases[$entryPhase] ?? $manual->manualPhase?->phase_name }}</h2></div><div class="panel-body"><p class="form-text">Asigna los integrantes de ambos comités antes de finalizar esta fase. Las unidades son asociaciones independientes.</p>
@foreach($committeeTypes as $committee)
@php($selectedMembers=old('members.'.$committee->code,$manual->manualCommitteeMembers->where('committee_type_id',$committee->id)->pluck('committee_members_id')->all()))
<section class="committee-group mb-4" aria-labelledby="committee-title-{{ $committee->id }}"><h3 class="committee-group-title" id="committee-title-{{ $committee->id }}"><i class="fas fa-users" aria-hidden="true"></i><span>{{ $committee->name }}</span></h3>
@include('partials.assignment-picker', ['kind'=>'members', 'options'=>$members->whereIn('id',$selectedMembers)])
<p class="form-text assignment-help"><i class="fas fa-info-circle" aria-hidden="true"></i> Busca y marca los integrantes de este comité. Las selecciones se conservan al buscar. Dejarlo vacío retira sus asignaciones.</p><input type="hidden" name="present_members[]" value="{{ $committee->id }}">
@if(in_array($committee->code,[1,2,3,4]))
@php($selectedUnits=old('units.'.$committee->code,$manual->manualMilitaryUnits->where('committee_type_id',$committee->id)->pluck('military_units_id')->all()))
<h4 class="military-units-title"><i class="fas fa-layer-group" aria-hidden="true"></i> Unidades militares</h4>
@include('partials.assignment-picker', ['kind'=>'units', 'options'=>$units->whereIn('id',$selectedUnits)])
<p class="form-text assignment-help"><i class="fas fa-info-circle" aria-hidden="true"></i> Unidades de {{ $committee->name }}. Asignación opcional e independiente de los otros comités.</p>
<input type="hidden" name="present_units[]" value="{{ $committee->id }}">
@endif
</section>@endforeach</div></div>
@elseif($entryPhase === 'planning')<div class="status-banner"><i class="fas fa-info-circle" aria-hidden="true"></i> En Planificación no se asignan comités. Los comités se gestionan únicamente durante Investigación y Experimentación, cada fase con sus propios integrantes.</div>@endif
</div>@if($entryPhase !== 'published')<div>
<div class="panel"><div class="panel-heading"><h2>Avances por fase</h2></div><div class="panel-body"><p class="form-text">Investigación admite de 2 a 6 avances y Experimentación de 2 a 5. Las actividades fijas se mantienen.</p>
@foreach(['research_advances'=>'Investigación','experimentation_advances'=>'Experimentación'] as $field=>$label)
<div class="mb-4"><label class="form-label" for="{{ $field }}">{{ $label }}</label><input class="form-control advance-count" type="number" min="2" max="{{ $field === 'research_advances' ? 6 : max(5, $manual->experimentation_advances ?? 2) }}" required name="{{ $field }}" id="{{ $field }}" value="{{ old($field,$manual->$field ?? 2) }}"><div class="form-text">{{ $field === 'research_advances' ? ($manual->exists ? $manual->expectedActivities('research') - $manual->research_advances : 11) : 6 }} actividades fijas + avances configurados.</div></div>@endforeach
@if($manual->exists)<p class="form-text">Aumentar avances puede reducir el porcentaje. No se pueden retirar avances con historial ni cambiar fases ya superadas.</p>@endif
<hr><button class="btn btn-primary w-100" type="submit"><i class="fas fa-save" aria-hidden="true"></i> {{ $manual->exists ? 'Guardar cambios' : 'Guardar manual' }}</button></div></div>
</div>@endif</div>
</form>
@stack('assignment-dialogs')
@endsection
@push('scripts')
<script src="{{ asset('js/assignment-picker.js') }}?v={{ filemtime(public_path('js/assignment-picker.js')) }}" defer></script>
<script>
(() => {
    const map = document.getElementById('map');
    const type = document.getElementById('manual_type');
    const category = document.getElementById('manual-category');
    const sub = document.getElementById('manual-subcategory');
    function filter(select, key, value, placeholder) {
        for (const option of select.options) {
            if (option.value) option.disabled = option.hidden = option.dataset[key] !== value;
        }
        if (select.selectedOptions[0]?.disabled) select.value = '';
        select.options[0].textContent = placeholder;
    }
    function refresh() {
        filter(type, 'map', map.value, map.value ? 'Selecciona un tipo' : 'Elige primero el mapa');
        filter(category, 'map', map.value, map.value ? 'Sin asignar' : 'Elige primero el mapa');
        filter(sub, 'category', category.value, category.value ? 'Selecciona una subcategoría' : 'Elige primero la categoría');
        sub.required = !!category.value;
    }
    map.addEventListener('change', refresh);
    category.addEventListener('change', refresh);
    refresh();
})();
</script>
@endpush
