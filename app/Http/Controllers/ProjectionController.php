<?php

namespace App\Http\Controllers;

use App\Models\DoctrinalMap;
use App\Models\Manual;
use App\Models\ManualPhase;
use App\Services\DashboardQuery;
use App\Services\ManualProjection;
use App\Services\PhaseDurationService;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\Request;

class ProjectionController extends Controller
{
    public function index(Request $request, DashboardQuery $dashboard, PhaseDurationService $durations, ManualProjection $projection, \App\Services\PublishedManualValidity $validity)
    {
        $filters = $request->validate([
            'category' => ['nullable', 'integer'], 'subcategory' => ['nullable', 'integer'],
            'q' => ['nullable', 'string', 'max:250'], 'map' => ['nullable', 'integer'],
            'type' => ['nullable', 'integer'], 'classification' => ['nullable', \Illuminate\Validation\Rule::in(array_merge(array_keys(\App\Models\Manual::classifications()), ['unknown']))],
            'phase' => ['nullable', 'in:planning,research,experimentation,edition,cgft,published,process'],
            'year' => ['nullable', 'integer', 'between:2000,2200'], 'start_month' => ['nullable', 'integer', 'between:1,12'],
            'months' => ['nullable', 'integer', 'between:1,60'],
        ]);
        $query = $dashboard->query($request);
        if ($request->filled('category')) {
            $query->whereHas('subcategory', fn ($q) => $q->where('doctrine_category_id', $filters['category']));
        }
        if ($request->filled('subcategory')) {
            $query->where('doctrine_subcategory_id', $filters['subcategory']);
        }
        $manuals = $query->with(['manualType.doctrinalMap', 'subcategory.category', 'manualPhase', 'phaseStates', 'manualPhaseSuphases.catalogSubphase'])
            ->orderBy('manual_name')->orderBy('id')->get();
        $values = $durations->all();
        $year = (int) ($filters['year'] ?? today()->year);
        $month = (int) ($filters['start_month'] ?? ($year === today()->year ? today()->month : 1));
        $months = (int) ($filters['months'] ?? 12);
        $rangeStart = today()->copy()->setDate($year, $month, 1)->startOfMonth();
        $calendar = collect(range(0, $months - 1))->map(fn ($i) => $rangeStart->copy()->addMonthsNoOverflow($i));
        $rows = $manuals->map(function ($manual) use ($projection, $validity, $values, $rangeStart, $months) {
            $plan = $manual->is_published
                ? $validity->build($manual, today())
                : $projection->build($manual, $values, today());
            $sub = $manual->subcategory;
            $type = $manual->manualType;
            $bars = [];
            foreach ($plan['phases'] as $phase) {
                $left = max(0, $this->position($phase['start'], $rangeStart));
                $end = min($months, $this->position($phase['end']->copy()->addDay(), $rangeStart));
                if ($end > $left) {
                    $bars[] = $phase + ['left' => $left, 'endPos' => $end];
                }
            }
            $status = $manual->is_published ? $plan['status'] : (! $plan['start'] ? 'Sin inicio conocido' : ($plan['late'] ? 'Fase vencida' : ($plan['example'] ? 'Ejemplo' : '')));

            return [
                'validity' => $manual->is_published ? $plan : null,
                'manual' => $manual, 'bars' => $bars, 'status' => $status,
                'map' => $type->doctrinalMap?->name ?? 'Sin mapa',
                'path' => [$type->code, $sub?->category?->name ?? 'Sin categoría', $sub?->name ?? 'Sin subcategoría'],
                'order' => [$type->doctrinal_map_id, $type->id, $sub?->doctrine_category_id ?? PHP_INT_MAX, $sub?->id ?? PHP_INT_MAX],
            ];
        })->sortBy('order')->values();
        $maps = DoctrinalMap::with(['manualTypes', 'categories.subcategories'])->get();
        $phases = ManualPhase::orderBy('position')->get();
        $colors = ['planning' => '#29445c', 'research' => '#00a7b5', 'experimentation' => '#d8a64b', 'edition' => '#b52c39', 'cgft' => '#152438'];
        $data = compact('rows', 'calendar', 'year', 'month', 'months', 'maps', 'phases', 'colors');
        if ($request->routeIs('reports.schedule')) {
            $categories = $maps->flatMap->categories;
            $labels = array_filter([
                $filters['q'] ?? null, $maps->find($request->integer('map'))?->name,
                $maps->flatMap->manualTypes->firstWhere('id', $request->integer('type'))?->code,
                $categories->firstWhere('id', $request->integer('category'))?->name,
                $categories->flatMap->subcategories->firstWhere('id', $request->integer('subcategory'))?->name,
                (Manual::classifications() + ['unknown' => 'Sin información'])[$filters['classification'] ?? ''] ?? null,
                ($filters['phase'] ?? '') === 'published' ? 'Publicados' : $phases->firstWhere('slug', $filters['phase'] ?? '')?->phase_name,
            ], fn ($label) => $label !== null && $label !== '');

            return Pdf::loadView('report.schedule', $data + ['labels' => $labels])
                ->setPaper('a4', 'portrait')->download('ARTEMIS-cronograma-'.today()->format('Ymd').'.pdf');
        }

        return view('projection.index', $data);
    }

    // Each calendar month has the same width, including February.
    private function position(Carbon $date, Carbon $start): float
    {
        return 12 * ($date->year - $start->year) + $date->month - $start->month + ($date->day - 1) / $date->daysInMonth;
    }
}
