<?php

namespace App\Services;

use App\Models\DoctrinalMap;
use App\Models\Manual;
use Illuminate\Support\Facades\DB;

final class DoctrinalMapReport
{
    public const ACCENTS = ['#dc2626', '#4d7c0f', '#1d4ed8', '#ca8a04', '#64748b', '#0f766e'];

    private const PHASES = [
        'planning' => ['planning', 'Planificación', 'Planificación'],
        'research' => ['in_progress', 'Investigación', 'Inv'],
        'experimentation' => ['in_progress', 'Experimentación', 'Exp'],
        'edition' => ['in_progress', 'Edición', 'Ed'],
        'cgft' => ['in_progress', 'CGFT', 'CGFT'],
    ];

    public function build(DoctrinalMap $map): array
    {
        return DB::transaction(function () use ($map) {
            $map = DoctrinalMap::with(['manualTypes', 'categories.subcategories'])->findOrFail($map->id);
            $types = [];
            $reservedTypes = [];
            foreach ($map->manualTypes as $type) {
                $reserved = DoctrineCatalog::reserved($type->type_name);
                $types[] = ['id' => $type->id, 'name' => $type->type_name, 'code' => $type->code, 'reserved' => $reserved];
                if ($reserved) {
                    $reservedTypes[$type->id] = true;
                }
            }
            $emptyCells = array_fill_keys(array_column($types, 'id'), []);
            $groups = [];
            $locations = [];
            foreach ($map->categories as $category) {
                if (DoctrineCatalog::reserved($category->name)) {
                    continue;
                }
                $rows = [];
                foreach ($category->subcategories as $sub) {
                    if (DoctrineCatalog::reserved($sub->name)) {
                        continue;
                    }
                    $locations[$sub->id] = [count($groups), count($rows)];
                    $rows[] = ['id' => $sub->id, 'name' => $sub->name, 'cells' => $emptyCells];
                }
                if (! $rows) {
                    $rows[] = ['id' => null, 'name' => 'Sin subcategorías', 'cells' => $emptyCells];
                }
                $groups[] = ['id' => $category->id, 'name' => $category->name, 'rows' => $rows];
            }

            $counts = ['total' => 0, 'published' => 0, 'planning' => 0, 'in_progress' => 0,
                'unknown' => 0, 'unclassified' => 0];
            $unclassified = ['id' => null, 'name' => 'Por clasificar', 'cells' => $emptyCells];
            $manuals = Manual::query()->where('manuals.is_active', true)
                ->whereHas('manualType', fn ($query) => $query->where('doctrinal_map_id', $map->id))
                ->with('manualPhase:id,slug')
                ->get(['manuals.id', 'manuals.manual_name', 'manuals.code', 'manuals.manual_types_id',
                    'manuals.doctrine_subcategory_id', 'manuals.manual_phases_id', 'manuals.is_published', 'manuals.cover_path']);

            foreach ($manuals as $manual) {
                $phase = $manual->is_published
                    ? ['published', 'Publicado', 'Publicado']
                    : (self::PHASES[$manual->manualPhase?->slug] ?? ['unknown', 'Fase sin registrar', 'Fase sin registrar']);
                [$status, $label, $abbr] = $phase;
                $item = ['id' => $manual->id, 'name' => $manual->manual_name, 'code' => $manual->code,
                    'statusKey' => $status, 'phaseLabel' => $label, 'phaseAbbr' => $abbr,
                    'coverPath' => $manual->is_published ? $manual->cover_path : null, 'coverUrl' => null];
                $typeId = $manual->manual_types_id;
                $location = $locations[$manual->doctrine_subcategory_id] ?? null;
                if ($location === null || isset($reservedTypes[$typeId])) {
                    $unclassified['cells'][$typeId][] = $item;
                    $counts['unclassified']++;
                } else {
                    [$groupIndex, $rowIndex] = $location;
                    $groups[$groupIndex]['rows'][$rowIndex]['cells'][$typeId][] = $item;
                }
                $counts['total']++;
                $counts[$status]++;
            }
            if ($counts['unclassified'] > 0) {
                $groups[] = ['id' => null, 'name' => 'Por clasificar', 'rows' => [$unclassified]];
            }
            foreach ($groups as &$group) {
                foreach ($group['rows'] as &$row) {
                    foreach ($row['cells'] as &$cell) {
                        usort($cell, self::compareManuals(...));
                    }
                    unset($cell);
                }
                unset($row);
            }
            unset($group);

            return [
                'map' => ['id' => $map->id, 'code' => $map->code, 'name' => $map->name],
                'types' => $types, 'groups' => $groups, 'counts' => $counts,
                'legend' => [
                    'published' => ['label' => 'Publicado', 'color' => '#E7F3EA'],
                    'planning' => ['label' => 'Planificación', 'color' => '#EEF0F3'],
                    'in_progress' => ['label' => 'En proceso', 'color' => '#FFF2C2',
                        'abbreviations' => ['Inv' => 'Investigación', 'Exp' => 'Experimentación', 'Ed' => 'Edición', 'CGFT' => 'CGFT']],
                    'unknown' => ['label' => 'Fase sin registrar', 'color' => '#FFFFFF'],
                ],
                'generatedAt' => now()->toIso8601String(),
            ];
        });
    }

    private static function compareManuals(array $a, array $b): int
    {
        $codeA = trim($a['code'] ?? '');
        $codeB = trim($b['code'] ?? '');

        return (($codeA === '') <=> ($codeB === ''))
            ?: strnatcasecmp($codeA, $codeB)
            ?: strcasecmp($a['name'], $b['name'])
            ?: ($a['id'] <=> $b['id']);
    }
}
