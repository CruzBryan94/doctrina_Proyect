<form class="filters" data-auto-filter method="GET" action="{{ $action }}">
@if($matrix ?? false)<input type="hidden" name="phase" value="{{ $phase->slug }}"><input type="hidden" name="published" value="{{ request()->boolean('published') ? 1 : 0 }}">@endif
<div><label for="filter-q">Buscar manual</label><input class="form-control" id="filter-q" name="q" value="{{ request('q') }}" placeholder="Nombre del manual"></div>
<div><label for="filter-map">Mapa doctrinario</label><select class="form-select" id="filter-map" name="map"><option value="">Todos los mapas</option>@foreach($maps as $map)<option value="{{ $map->id }}" @selected(request('map')==$map->id)>{{ $map->name }}</option>@endforeach</select></div>
<div><label for="filter-type">Tipo</label><select class="form-select" id="filter-type" name="type"><option value="">Todos los tipos</option>@foreach($maps as $map)@foreach($map->manualTypes as $type)<option data-map="{{ $map->id }}" value="{{ $type->id }}" @selected(request('type')==$type->id)>{{ $type->code }}</option>@endforeach @endforeach</select></div>
<div><label for="filter-classification">Clasificación</label><select class="form-select" id="filter-classification" name="classification"><option value="">Todas</option>@foreach(App\Models\Manual::CLASSIFICATIONS as $value=>$label)<option value="{{ $value }}" @selected(request('classification')===$value)>{{ $label }}</option>@endforeach<option value="unknown" @selected(request('classification')==='unknown')>Sin información</option></select></div>
@if(!($matrix ?? false))<div><label for="filter-phase">{{ ($projection ?? false) ? 'Fase' : 'Fase o publicación' }}</label><select class="form-select" id="filter-phase" name="phase"><option value="">{{ ($projection ?? false) ? 'Todas las fases' : 'Todas las fases y publicados' }}</option>@foreach($phases as $filterPhase)<option value="{{ $filterPhase->slug }}" @selected(request('phase')===$filterPhase->slug)>{{ $filterPhase->phase_name }}</option>@endforeach @unless($projection ?? false)<option value="process" @selected(request('phase')==='process')>En proceso (todas las fases)</option><option value="published" @selected(request('phase')==='published')>Publicados</option>@endunless</select></div>@endif
@if($projection ?? false)
    @include('projection.options')
@endif
<div class="filter-actions">
    <button class="btn btn-primary" type="submit">Filtrar</button>
    <a class="btn btn-light" href="{{ $action }}{{ ($matrix ?? false) ? '?'.http_build_query(['phase' => $phase->slug, 'published' => request()->boolean('published') ? 1 : 0]) : '' }}">Limpiar</a>
    @if($projection ?? false)
        @can('reports.view')
            <button class="btn btn-outline-secondary" formaction="{{ route('reports.schedule') }}" type="submit"><i class="fas fa-file-pdf" aria-hidden="true"></i> Descargar PDF</button>
        @endcan
    @endif
</div>
</form>
