<!doctype html>
<html lang="es">
<head>
<meta charset="utf-8">
<style>
@page { margin:32pt 32pt 76pt; }
body { font-family:"DejaVu Sans",sans-serif; color:#000; font-size:13pt; }
h1 { font-size:24pt; text-align:center; margin:0 0 18pt; color:#000; }
table { width:100%; border-collapse:collapse; table-layout:fixed; }
th, td { border:0.8pt solid #cbd5e1; padding:8pt; vertical-align:top; color:#000; word-wrap:break-word; }
.category { background:#fff; text-align:center; border-top:4pt solid #cbd5e1; font-size:15pt; }
.subcategory { background:#dce6ef; text-align:center; font-size:13pt; }
.corner { background:#dce6ef; text-align:left; }
.type { background:#f1f5f9; border-left:4pt solid #64748b; }
.type strong { font-size:17pt; }
.type-name { font-size:13pt; margin-top:4pt; }
.card { border:1pt solid #cbd5e1; border-left:3pt solid #94a3b8; padding:8pt; margin:0 0 6pt; color:#000; }
.card strong { font-size:14pt; }
.cover-wrap { margin:0 0 6pt; line-height:0; }
.cover { display:block; margin:0 auto; }
.published { background:#e7f3ea; border-left-color:#16a34a; }
.planning { background:#eef0f3; border-left-color:#64748b; }
.in_progress { background:#fff2c2; border-left-color:#d97706; }
.unknown { background:#fff; }
.code { font-size:11pt; margin-top:4pt; color:#000; }
.legend { position:fixed; bottom:-48pt; left:0; right:0; border-top:0.7pt solid #cbd5e1; padding-top:5pt; font-size:11pt; color:#000; }
.legend span { padding:2pt 5pt; border:0.5pt solid #cbd5e1; }
</style>
</head>
<body>
<div class="legend">
    @foreach(['published','planning','in_progress'] as $status)
        <span style="background:{{ $report['legend'][$status]['color'] }}">{{ $report['legend'][$status]['label'] }} ({{ $report['counts'][$status] }})</span>
    @endforeach
    · Inv: Investigación · Exp: Experimentación · Ed: Edición · CGFT
    · {{ $report['counts']['total'] }} manuales · {{ $report['counts']['unclassified'] }} por clasificar
</div>
<h1>{{ $report['map']['name'] }}</h1>
<table>
    <thead>
        <tr><th class="corner" rowspan="2" style="width:{{ $layout['typeWidth'] }}pt">Área de desempeño / jerarquía<br>Tipo de Manual</th>
            @foreach($layout['headers'] as $header)
                <th class="category" colspan="{{ $header['span'] }}" style="border-top-color:{{ \App\Services\DoctrinalMapReport::ACCENTS[$header['group'] % count(\App\Services\DoctrinalMapReport::ACCENTS)] }}">{{ $header['name'] }}</th>
            @endforeach
        </tr>
        <tr>@foreach($layout['columns'] as $column)<th class="subcategory" style="width:{{ $layout['columnWidth'] }}pt">{{ $column['subcategory'] }}</th>@endforeach</tr>
    </thead>
    <tbody>
        @foreach($layout['rows'] as $row)
            <tr>
                <td class="type" style="border-left-color:{{ $row['type']['accent'] }}"><strong>{{ $row['type']['code'] }}</strong><div class="type-name">{{ $row['type']['name'] }}</div></td>
                @foreach($row['cells'] as $cell)
                    <td>
                        @foreach($cell as $manual)
                            <div class="card {{ $manual['statusKey'] }}">
                                @if (!empty($manual['coverFile']))
                                    <div class="cover-wrap"><img class="cover" src="{{ $manual['coverFile'] }}" style="width:{{ $manual['coverWidth'] }}pt;max-width:100%;height:auto;max-height:330pt" alt=""></div>
                                @endif
                                <div class="card-title"><strong>{{ $manual['name'] }}</strong></div>
                                <div class="code">{{ trim($manual['code'] ?? '') !== '' ? $manual['code'] : 'Sin código' }} · {{ $manual['phaseAbbr'] }}</div>
                            </div>
                        @endforeach
                    </td>
                @endforeach
            </tr>
        @endforeach
    </tbody>
</table>
</body>
</html>
