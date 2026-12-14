<!doctype html><html lang="es"><head><meta charset="utf-8">
<style>
@page {margin:25pt}
body{font:8pt "DejaVu Sans";color:#152438;margin:0}
h1{font-size:15pt;margin:0 0 4pt}p{margin:4pt 0;word-wrap:break-word}
table{width:100%;border-collapse:collapse;table-layout:fixed;margin-top:9pt}
td,th{padding:0;vertical-align:middle;word-wrap:break-word}
thead th{background:#152438;color:white;text-align:left;padding:6pt}
.month{font-size:6.5pt;text-align:center;background:#e6eef4;padding:3pt 0}
.path{background:#e3f3f4;color:#16445c;padding:4pt;font-size:7pt}
.name{font-weight:bold;padding:4pt;font-size:7pt}
small{font-size:6.5pt;color:#40566b;font-weight:normal}
tr{page-break-inside:avoid;border-bottom:0.5pt solid #d9e2ea}
.key{padding:2pt 4pt;font-size:7pt}
</style></head><body>
@foreach($calendar->chunk(12) as $part)
<section style="{{ $loop->first ? '' : 'page-break-before:always' }}">
<h1>ARTEMIS · Cronograma mensual</h1>
<strong>{{ $part->first()->translatedFormat('M Y') }} – {{ $part->last()->translatedFormat('M Y') }}</strong>
 · {{ $rows->count() }} manuales · Corte {{ today()->format('d/m/Y') }}
<p>Filtros · {{ implode(' / ', $labels) ?: 'Todos los manuales' }}</p>
<p>@foreach($phases as $phase)<span class="key" style="background:{{ $colors[$phase->slug] }};color:{{ in_array($phase->slug,['research','experimentation'])?'#152438':'white' }}">{{ $phase->phase_name }}</span> @endforeach</p>
<p>Verde tenue = Vigencia de 5 años; últimos 15 meses = proyección del nuevo manual.</p><p>Color sólido = real · Claro con borde discontinuo = proyección. Tras el plazo, las fases siguientes son ejemplos desde el corte.</p>
@php $offset=$part->keys()->first(); @endphp
@php $n=$part->count(); @endphp
@forelse($rows->groupBy('order.0') as $group)
<table>
<thead><tr><th colspan="{{ $n+1 }}">{{ $group->first()['map'] }} · {{ $part->first()->translatedFormat('M Y') }} – {{ $part->last()->translatedFormat('M Y') }}</th></tr>
<tr><td class="month" style="width:31%">Manual · fase actual</td>
@foreach($part as $date)<td class="month" style="width:{{ 69/$n }}%">{{ $date->translatedFormat('M') }}<br>{{ $date->year }}</td>@endforeach</tr></thead>
<tbody>
@foreach($group as $row)
<tr><td colspan="{{ $n+1 }}">
@if($loop->first || $last !== $row['order'])<div class="path"><b>{{ implode('   /   ', $row['path']) }}</b></div>@endif
@php $last=$row['order']; @endphp
<table style="margin:0"><tr>
<td class="name" style="width:31%">@include('partials.manual-name', ['manual' => $row['manual']])<br><small>{{ $row['manual']->is_published ? 'Publicado' : $row['manual']->manualPhase->phase_name }} {{ $row['status'] ? '· '.$row['status'] : '' }}</small>@if($row['validity'] && $row['validity']['start'])<br><small>Publicación {{ $row['validity']['start']->format('d/m/Y') }} · Vigencia {{ $row['validity']['expires']->format('d/m/Y') }}</small>@endif</td>
<td style="width:69%">
<div style="position:relative;height:17pt;background:#f3f6f9">
@for($k=0;$k<$n;$k++)
<div style="position:absolute;left:{{ $k*100/$n }}%;height:17pt;border-left:0.5pt solid #c4cfda"></div>
@endfor
@foreach($row['bars'] as $bar)
@php
$x = max(0,$bar['left']-$offset);
$width = min($n,$bar['endPos']-$offset)-$x;
$color = ($bar['validity'] ?? false) ? '#cde8d4' : $colors[$bar['phase']->slug];
@endphp
@if($width>0)
<div style="position:absolute;top:2pt;left:{{ $x*100/$n }}%;width:{{ $width*100/$n }}%;height:12pt;background:{{ $color }};{{ $bar['projected'] ? 'opacity:0.55;border:0.6pt dashed #152438' : '' }}"></div>
@endif
@endforeach
</div>
</td></tr></table>
</td></tr>
@endforeach
</tbody></table>
@empty<p>No hay manuales para estos filtros.</p>@endforelse
</section>
@endforeach
</body></html>
