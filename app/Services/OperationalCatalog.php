<?php

namespace App\Services;

use App\Models\ManualPhase;
use App\Models\ManualPhaseSuphase;
use Illuminate\Support\Collection;

final class OperationalCatalog
{
    public const RESEARCH_EXCLUDED = [
        'research.1', 'research.three-months',
        'research.validation-meeting.1', 'research.validation-meeting.2',
        'research.validation-meeting.3', 'research.validation-meeting.4',
    ];

    public static function includes(string $slug, $activity, ?int $advances = null): bool
    {
        return ($slug !== 'research' || ! in_array($activity->activity_key, self::RESEARCH_EXCLUDED, true))
            && ($advances === null || ! $activity->advance_number || $activity->advance_number <= $advances);
    }

    public static function columns(ManualPhase $phase): Collection
    {
        return $phase->catalogSubphases->filter(fn ($activity) => self::includes($phase->slug, $activity))->values();
    }

    public static function rows(Collection $rows, string $slug, ?int $advances = null): Collection
    {
        return $rows->filter(fn ($row) => self::includes($slug, $row->catalogSubphase, $advances));
    }

    public static function constrain($query, string $slug, bool $summary = false)
    {
        if ($slug === 'research') {
            $query->whereHas('catalogSubphase', function ($catalog) use ($summary) {
                $catalog->whereNotIn('activity_key', self::RESEARCH_EXCLUDED);
                if ($summary) {
                    $catalog->where(fn ($q) => $q->whereNull('advance_number')->orWhereColumn('advance_number', '<=', 'manuals.research_advances'));
                }
            });
        }

        return $query;
    }

    public static function completed(ManualPhaseSuphase $row, string $slug, $start = null): bool
    {
        return $row->isWorkflowComplete() && ($slug !== 'research'
            || (! $start || $row->completation_date->gte($start)));
    }

    public static function validResearchDates($query)
    {
        return $query->whereNotExists(function ($states) {
                $states->selectRaw('1')->from('manual_phase_states')
                    ->whereColumn('manual_phase_states.manual_id', 'manual_phase_suphases.manuals_id')
                    ->whereColumn('manual_phase_states.manual_phase_id', 'manual_phase_suphases.manual_phases_id')
                    ->whereRaw('DATE(manual_phase_states.started_on) > DATE(manual_phase_suphases.completation_date)');
            });
    }
}
