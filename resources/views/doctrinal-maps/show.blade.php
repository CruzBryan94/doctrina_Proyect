@extends('layouts.artemis')
@section('title', $report['map']['name'])
@section('page-class', 'doctrinal-map-page')
@push('styles')
<link rel="stylesheet" href="{{ asset('css/doctrinal-map.css') }}?v={{ filemtime(public_path('css/doctrinal-map.css')) }}">
@endpush
@section('content')
@php
    $accents = ['#dc2626', '#4d7c0f', '#1d4ed8', '#ca8a04', '#64748b', '#0f766e'];
    $columns = [];
    foreach ($report['groups'] as $groupIndex => $group) {
        foreach ($group['rows'] as $rowIndex => $row) {
            $largest = max(array_merge([0], array_map('count', $row['cells'])));
            $columns[] = ['group' => $groupIndex, 'row' => $rowIndex, 'data' => $row,
                'width' => $largest > 1 ? 410 : 235];
        }
    }
    $matrixWidth = 208 + array_sum(array_column($columns, 'width'));
@endphp
<div id="map-viewer">
<section class="map-heading">
    <div><div class="map-kicker">Mapas doctrinarios</div><h1>{{ $report['map']['name'] }}</h1></div>
    <div class="map-actions">
        <button class="map-button" type="button" disabled title="La carga de portadas se habilitará en la fase 2"><i class="far fa-image" aria-hidden="true"></i> Portadas (Fase 2)</button>
        <button class="map-button" type="button" id="map-density" aria-pressed="false"><i class="fas fa-stream" aria-hidden="true"></i> <span>Densidad: Estándar</span></button>
        <button class="map-button" type="button" id="map-fullscreen" aria-pressed="false"><i class="fas fa-expand" aria-hidden="true"></i> <span>Pantalla completa</span></button>
        <button class="map-button" type="button" id="map-fit" aria-pressed="false"><i class="fas fa-compress-arrows-alt" aria-hidden="true"></i> <span>Ajustar al mapa</span></button>
        <span class="map-action-divider" aria-hidden="true"></span>
        @if(\Illuminate\Support\Facades\Route::has('doctrinal-maps.pdf'))
            <a class="map-button" href="{{ route('doctrinal-maps.pdf', $report['map']['code']) }}"><i class="far fa-file-pdf map-pdf-icon" aria-hidden="true"></i> Exportar PDF</a>
        @else
            <button class="map-button" type="button" disabled title="Exportación pendiente"><i class="far fa-file-pdf map-pdf-icon" aria-hidden="true"></i> Exportar PDF</button>
        @endif
        @if(\Illuminate\Support\Facades\Route::has('doctrinal-maps.xlsx'))
            <a class="map-button" href="{{ route('doctrinal-maps.xlsx', $report['map']['code']) }}"><i class="far fa-file-excel map-excel-icon" aria-hidden="true"></i> Exportar Excel</a>
        @else
            <button class="map-button" type="button" disabled title="Exportación pendiente"><i class="far fa-file-excel map-excel-icon" aria-hidden="true"></i> Exportar Excel</button>
        @endif
    </div>
</section>
<div class="map-toolbar">
    <div class="map-legend" aria-label="Filtrar por estado">
        @foreach(['published', 'planning', 'in_progress'] as $status)
            <button type="button" class="map-pill map-pill-{{ $status }}" data-status="{{ $status }}" aria-pressed="false">
                <span class="map-dot" aria-hidden="true"></span>{{ $report['legend'][$status]['label'] }}
                <span class="map-pill-count">{{ $report['counts'][$status] }}</span>
            </button>
        @endforeach
        <span class="map-legend-divider" aria-hidden="true"></span>
        <span class="map-legend-abbr">
            @foreach($report['legend']['in_progress']['abbreviations'] as $abbr => $label)
                <span><strong>{{ $abbr }}</strong> {{ $label }}</span>
            @endforeach
        </span>
        @if($report['counts']['unknown'])<span>Fase sin registrar ({{ $report['counts']['unknown'] }})</span>@endif
    </div>
    <div class="map-tools">
        <label class="map-search"><i class="fas fa-search" aria-hidden="true"></i><span class="map-sr-only">Buscar manual o código</span><input id="map-search" type="search" placeholder="Buscar manual o código…"></label>
        <span><strong id="map-visible-count" aria-live="polite">{{ $report['counts']['total'] }}</strong> manuales</span>
        <button class="map-unclassified-filter" type="button" aria-pressed="false" id="map-unclassified">{{ $report['counts']['unclassified'] }} por clasificar</button>
    </div>
</div>
<div class="map-scroll" tabindex="0" role="region" aria-label="Matriz de {{ $report['map']['name'] }}">
    <table class="map-matrix" style="width:calc(var(--map-type-width) + {{ $matrixWidth - 208 }}px)">
        <colgroup><col style="width:var(--map-type-width)">
            @foreach($columns as $column)<col style="width:{{ $column['width'] }}px">@endforeach
        </colgroup>
        <thead>
            <tr>
                <th class="map-corner" rowspan="2" scope="col"><small>Área de desempeño / jerarquía</small>Tipo de Manual</th>
                @foreach($report['groups'] as $groupIndex => $group)
                    <th class="map-group-head" id="map-group-{{ $groupIndex }}" scope="colgroup" colspan="{{ count($group['rows']) }}" @if($group['id'] === null) data-unclassified-heading @endif style="--accent:{{ $accents[$groupIndex % count($accents)] }}">{{ $group['name'] }}</th>
                @endforeach
            </tr>
            <tr>
                @foreach($columns as $columnIndex => $column)
                    <th class="map-sub-head" scope="col" id="map-column-{{ $columnIndex }}" headers="map-group-{{ $column['group'] }}">{{ $column['data']['name'] }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
        @foreach($report['types'] as $typeIndex => $type)
            @php($typeCount = array_sum(array_map(fn ($column) => count($column['data']['cells'][$type['id']]), $columns)))
            <tr>
                <th class="map-type-head" scope="row" id="map-type-{{ $type['id'] }}" style="--accent:{{ $accents[$typeIndex % count($accents)] }}">
                    <strong>{{ $type['code'] }}</strong><span>{{ $type['name'] }}</span><small>{{ $typeCount }} manuales</small>
                </th>
                @foreach($columns as $columnIndex => $column)
                    <td class="map-cell" headers="map-type-{{ $type['id'] }} map-group-{{ $column['group'] }} map-column-{{ $columnIndex }}">
                        <div class="map-cards {{ count($column['data']['cells'][$type['id']]) > 1 && $column['width'] > 235 ? 'map-cards-paired' : '' }}">
                            @foreach($column['data']['cells'][$type['id']] as $manual)
                                <article class="map-card map-status-{{ $manual['statusKey'] }}" data-manual-id="{{ $manual['id'] }}" data-status="{{ $manual['statusKey'] }}" data-unclassified="{{ $report['groups'][$column['group']]['id'] === null ? '1' : '0' }}">
                                    <a class="map-card-name" href="{{ route('manuals.show', $manual['id']) }}">{{ $manual['name'] }}</a>
                                    <div class="map-card-footer">
                                        <span class="map-card-code {{ trim($manual['code'] ?? '') === '' ? 'map-no-code' : '' }}">{{ trim($manual['code'] ?? '') !== '' ? $manual['code'] : 'Sin código' }}</span>
                                        @if($manual['statusKey'] === 'in_progress')
                                            <span class="map-card-phase" title="{{ $manual['phaseLabel'] }}" aria-label="Fase: {{ $manual['phaseLabel'] }}">{{ $manual['phaseAbbr'] }}</span>
                                        @elseif($manual['statusKey'] === 'unknown')
                                            <span class="map-card-phase">{{ $manual['phaseLabel'] }}</span>
                                        @endif
                                    </div>
                                </article>
                            @endforeach
                        </div>
                    </td>
                @endforeach
            </tr>
        @endforeach
        </tbody>
    </table>
    @if(!$report['groups'] || !$report['types'])<p class="map-empty">El catálogo aún no tiene tipos o categorías disponibles.</p>@endif
</div>
</div>
@endsection
@push('scripts')
<script src="{{ asset('js/doctrinal-map.js') }}?v={{ filemtime(public_path('js/doctrinal-map.js')) }}" defer></script>
@endpush
