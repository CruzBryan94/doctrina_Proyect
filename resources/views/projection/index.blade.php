@extends('layouts.artemis')
@section('title', 'Cronograma mensual')
@section('page-class', 'schedule-page')
@section('content')
<div class="page-heading"><div><div class="eyebrow">Cronograma</div><h1>Cronograma mensual</h1>
<p class="page-subtitle">Manuales en proceso y publicados · {{ $calendar->first()->translatedFormat('M Y') }} – {{ $calendar->last()->translatedFormat('M Y') }}</p></div></div>
@include('partials.dashboard-tabs')
<div class="panel schedule-filter">@include('partials.filters',['action'=>route('dashboard.schedule'),'projection'=>true])</div>
<div class="panel schedule">
    <div class="projection-legend">
        <strong>{{ $rows->count() }} manuales</strong>
        @foreach($phases as $phase)<span><i class="projection-key phase-{{ $phase->slug }}"></i>{{ $phase->phase_name }}</span>@endforeach
        <span><i class="projection-key validity"></i>Vigencia de 5 años</span><span>Color sólido · real</span><span>Tono tenue · proyección</span>
    </div>
    <div class="schedule-scroll" tabindex="0" role="region" aria-label="Cronograma por mapa y tipo">
        <div class="schedule-grid" style="--month-count:{{ $months }};min-width:{{ 236 + 51*$months }}px">
            <div class="projection-head"><div>Manual · fase actual</div><div class="projection-months">
                @foreach($calendar as $date)<span @class(['schedule-now'=>$date->isCurrentMonth()])>{{ $date->translatedFormat('M') }}<br>{{ $date->year }}</span>@endforeach
            </div></div>
            @forelse($rows->groupBy('order.0') as $group)
                <h2 class="schedule-map"><span>{{ $group->first()['map'] }}</span> <small>{{ $group->count() }}</small></h2>
                @foreach($group as $row)
                    @if($loop->first || $last !== $row['order'])
                        <div class="schedule-path"><span><b title="{{ $row['manual']->manualType->type_name }}">{{ $row['path'][0] }}</b> {{ $row['path'][1] }} <i aria-hidden="true">›</i> {{ $row['path'][2] }}</span></div>
                    @endif
                    @php($last=$row['order'])
                    @php($manual=$row['manual'])
                    <div class="projection-row">
                        <div class="projection-name">
                            @can('view',$manual)<a href="{{ route('manuals.show',$manual) }}">@include('partials.manual-name')</a>@else<strong>@include('partials.manual-name')</strong>@endcan
                            <small>{{ $manual->is_published ? 'Publicado' : $manual->manualPhase->phase_name }} @if($row['status']) · <b @if($manual->is_published) class="{{ $row['status'] === 'Vigente' ? 'validity-ok' : 'validity-alert' }}" @endif>{{ $row['status'] }}</b>@endif</small>
                        @if($row['validity'] && $row['validity']['start'])<small>Publicación: {{ $row['validity']['start']->format('d/m/Y') }} · Vigencia hasta {{ $row['validity']['expires']->format('d/m/Y') }} · Iniciar reemplazo: {{ $row['validity']['renewal']->format('d/m/Y') }}</small>@endif
                        </div>
                        <div class="projection-track">
                            @foreach($row['bars'] as $bar)
                                @php($width=100*($bar['endPos']-$bar['left'])/$months)
                                <span class="projection-bar {{ ($bar['validity'] ?? false) ? 'validity' : 'phase-'.$bar['phase']->slug }} {{ $bar['projected']?'projected':'actual' }}"
                                      style="left:{{ 100*$bar['left']/$months }}%;width:{{ $width }}%"
                                      title="{{ $bar['label'] ?? $bar['phase']->phase_name }} · {{ $bar['start']->format('d/m/Y') }} – {{ $bar['end']->format('d/m/Y') }} · {{ $bar['projected']?'Proyección':'Real' }}">
                                    @if($width * $months > 25){{ $bar['label'] ?? $bar['phase']->phase_name }}@endif
                                </span>
                            @endforeach
                            @if(!$row['bars'] && $row['status'] !== 'Sin inicio conocido')<small>Fuera del período</small>@endif
                            <div class="projection-month-grid">@foreach($calendar as $date)<span aria-hidden="true" @class(['schedule-now'=>$date->isCurrentMonth()])></span>@endforeach</div>
                        </div>
                    </div>
                @endforeach
            @empty<div class="empty-state">No hay manuales para estos filtros.</div>@endforelse
        </div>
    </div>
    <p class="schedule-foot">Publicados: vigencia de cinco años desde Legalizado; los últimos 15 meses proyectan cinco fases de tres meses para el nuevo manual, sin modificar los plazos del proceso actual. Las fechas proyectadas son orientativas. Si se superó el plazo, las fases siguientes se muestran como ejemplo desde el {{ today()->format('d/m/Y') }}.</p>
</div>
@endsection
