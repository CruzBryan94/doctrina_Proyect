<!doctype html><html lang="es"><head><meta charset="utf-8"><style>
@page{margin:26px}body{font-family:DejaVu Sans,Arial,sans-serif;font-size:8px;color:#152438}h1{font-size:18px;margin:0}h2{font-size:10px;color:#29445C;margin-top:6px}.summary{margin:15px 0;padding:10px;background:#F3F6F9;border-left:4px solid #B52C39}table{width:100%;border-collapse:collapse;table-layout:fixed}th{background:#29445C;color:white;padding:8px 5px;text-align:left;font-size:8px}td{border-bottom:1px solid #D9E2EA;padding:7px 5px;vertical-align:middle;overflow-wrap:break-word}.muted{color:#29445C;font-size:7px}.alert{color:#B52C39;font-weight:bold}tr{page-break-inside:avoid}.time-status{display:block;box-sizing:border-box;width:100%;padding:6px 7px;border:1px solid transparent;border-radius:5px;font-size:7px;font-weight:bold;line-height:1.35}.time-status strong{display:block;margin-top:2px}.time-status-neutral,.time-status-unknown{background:#F3F6F9;border-color:#D9E2EA;color:#29445C}.time-status-alert,.time-status-expired{background:#F9E9EB;border-color:#F0C7CC;color:#B52C39}.time-status-valid{background:#E5F3E9;border-color:#CDE8D4;color:#235B35}footer{position:fixed;bottom:-12px;font-size:7px;color:#29445C}
</style></head><body>
@inject('publishedValidity', 'App\\Services\\PublishedManualValidity')
<h1>ARTEMIS · Consolidado de manuales</h1><h2>Control de generación de doctrina · {{ now()->format('d/m/Y H:i') }} · America/Guayaquil</h2>
<div class="summary"><strong>Total: {{ $total }}</strong> @foreach($phases as $phase) | {{ $phase->phase_name }}: {{ $counts[$phase->slug] }} @endforeach | Publicados: {{ $published }} | Con alertas por plazo: {{ $overdue }}</div>
<p class="muted">Selección: {{ request('q') ? 'Nombre: '.request('q').' · ' : '' }}{{ request('phase') === 'published' ? 'Publicados' : ($phases->firstWhere('slug',request('phase'))?->phase_name ?? 'Todas las fases y publicados') }} · {{ request('map') ? ($maps->firstWhere('id',(int)request('map'))?->name ?? 'Mapa sin coincidencias') : 'Todos los mapas' }}{{ request('type') ? ' · Tipo: '.($maps->flatMap->manualTypes->firstWhere('id',(int)request('type'))?->code ?? 'Sin coincidencias') : '' }}</p>
<p class="muted">Clasificación: {{ App\Models\Manual::classifications()[request('classification')] ?? (request('classification')==='unknown' ? 'Sin información' : 'Todas') }}. @foreach(App\Models\Manual::classifications() + ['unknown'=>'Sin información'] as $value=>$label) {{ $label }}: {{ $classificationCounts[$value] ?? 0 }}. @endforeach</p>
<p class="muted">Manuales activos y filtros seleccionados. Publicados se cuenta por separado, sin duplicarlo en CGFT. Planificación no genera alertas de permanencia.</p>
<table><thead><tr><th style="width:25%">Manual / mapa</th><th style="width:6%">Tipo</th><th style="width:10%">Fase</th><th style="width:20%">Actividad pendiente</th><th style="width:10%">Avance de fase</th><th style="width:12%">Tiempo total</th><th style="width:17%">Tiempo en fase</th></tr></thead><tbody>
@foreach($manuals as $manual)@php($time=$manual->timing())
<tr><td><strong>@include('partials.manual-name')</strong><div class="muted">{{ $manual->manualType->doctrinalMap->name }} · {{ App\Models\Manual::classifications()[$manual->classification] ?? 'Sin información de clasificación' }}</div></td><td>{{ $manual->manualType->code }}</td><td>{{ $manual->is_published ? 'Publicado' : $manual->manualPhase->phase_name }}</td><td>{{ $manual->is_published ? 'Publicado' : $manual->currentActivity() }}</td><td>
@php($hasNoPriorTracking=$manual->is_published && $manual->manualPhaseSuphases->isEmpty())
@if($hasNoPriorTracking)
<span class="muted">Sin seguimiento previo</span>
@else
{{ number_format($manual->progress(),2,',','.') }} %
@endif
</td><td>{{ $time['total_days']===null ? 'Sin inicio conocido' : $time['total_days'].' días' }} @if($time['research_overdue'])<div class="alert">Más de un año calendario desde Investigación</div>@endif</td><td>@if($manual->is_published)
@php($validityStatus=$publishedValidity->dashboardStatus($manual, today()))<span class="time-status time-status-{{ $validityStatus['class'] }}">{{ $validityStatus['message'] }}</span>
@else
<span class="time-status {{ $time['phase_overdue'] ? 'time-status-alert' : 'time-status-neutral' }}"><span>{{ $time['phase_days']===null ? 'Sin inicio registrado' : $time['phase_days'].' días' }}</span>@if($time['phase_overdue'])<strong>Más de {{ $time['phase_duration_months'] }} meses en esta fase</strong>@endif</span>
@endif</td></tr>
@endforeach</tbody></table><footer>ARTEMIS · Los tiempos se detienen al publicar; las publicaciones futuras muestran días hasta hoy. Fechas de inicio registradas por fase.</footer></body></html>
