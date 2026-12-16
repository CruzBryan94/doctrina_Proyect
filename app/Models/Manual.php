<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Database\Eloquent\SoftDeletes;

class Manual extends Model
{
    use SoftDeletes;

    public static function classifications(): array
    {
        return ManualPublicationType::orderBy('id')->pluck('name', 'code')->all();
    }

    protected function manualName(): Attribute
    {
        return Attribute::make(set: fn (string $value) => mb_strtoupper($value, 'UTF-8'));
    }

    protected $fillable = ['classification', 'manual_types_id', 'doctrine_subcategory_id', 'manual_name', 'manual_phases_id', 'code', 'observations', 'publication_year', 'is_published', 'is_active', 'research_advances', 'experimentation_advances', 'process_started_on', 'research_started_on', 'published_on'];

    protected $casts = [
        'is_published' => 'boolean', 'is_active' => 'boolean', 'manual_phases_id' => 'integer',
        'research_advances' => 'integer', 'experimentation_advances' => 'integer',
        'lock_version' => 'integer', 'process_started_on' => 'date',
        'research_started_on' => 'date', 'published_on' => 'date',
    ];

    public function scopeMatchingName(Builder $query, string $name): Builder
    {
        return $query->where(fn ($names) => $names->where('manuals.manual_name', 'like', '%'.$name.'%')
            ->orWhere('manuals.manual_name', 'like', '%'.mb_strtoupper($name, 'UTF-8').'%'));
    }

    public function scopeMatchingFilters(Builder $query, Request $request): Builder
    {
        return $query->when($request->filled('q'), fn ($q) => $q->matchingName((string) $request->string('q')))
            ->when($request->filled('map'), fn ($q) => $q->whereHas('manualType', fn ($type) => $type->where('doctrinal_map_id', $request->integer('map'))))
            ->when($request->filled('type'), fn ($q) => $q->where('manual_types_id', $request->integer('type')))
            ->when($request->filled('classification'), fn ($q) => $request->query('classification') === 'unknown'
                ? $q->whereNull('classification') : $q->where('classification', $request->query('classification')));
    }

    public function subcategory()
    {
        return $this->belongsTo(DoctrineSubcategory::class, 'doctrine_subcategory_id');
    }

    public function manualType()
    {
        return $this->belongsTo(ManualType::class, 'manual_types_id');
    }

    public function manualPhase()
    {
        return $this->belongsTo(ManualPhase::class, 'manual_phases_id');
    }

    public function manualCommitteeMembers()
    {
        return $this->hasMany(ManualCommitteeMember::class, 'manuals_id');
    }

    public function manualMilitaryUnits()
    {
        return $this->hasMany(ManualMilitaryUnit::class, 'manuals_id');
    }

    public function manualPhaseSuphases()
    {
        return $this->hasMany(ManualPhaseSuphase::class, 'manuals_id')->where('is_legacy', false);
    }

    public function legacyActivities()
    {
        return $this->hasMany(ManualPhaseSuphase::class, 'manuals_id')->where('is_legacy', true);
    }

    public function phaseStates()
    {
        return $this->hasMany(ManualPhaseState::class);
    }

    public function events()
    {
        return $this->hasMany(ManualEvent::class)->latest('id');
    }

    public function publicationRecord(): array
    {
        $event = $this->events()->where('action', 'publication_recorded')->first();
        $publication = $event?->after['publication'] ?? [];

        return array_replace(
            ['order_number' => null, 'order_date' => null],
            is_array($publication) ? $publication : [],
            ['published_on' => $this->published_on?->toDateString()],
        );
    }

    public function publicationPending(): bool
    {
        if ($this->is_published) return false;
        $cgft = ManualPhase::where('slug', 'cgft')->first();
        return $cgft && $this->manual_phases_id === $cgft->id && $this->progress() >= 100;
    }

    public function deletedBy()
    {
        return $this->belongsTo(User::class, 'deleted_by');
    }

    public function progress(?int $phaseId = null): float
    {
        $rows = $this->manualPhaseSuphases->where('manual_phases_id', $phaseId ?? $this->manual_phases_id);
        $slug = $phaseId && $phaseId !== $this->manual_phases_id ? ManualPhase::findOrFail($phaseId)->slug : $this->manualPhase->slug;

        $rows = $this->operationalRows($rows, $slug);

        return round(100 * $rows->filter(fn ($row) => $this->operationalComplete($row, $slug))->count() / $this->expectedActivities($slug), 2);
    }

    public function operationalRows($rows, string $slug)
    {
        $advances = match ($slug) {
            'research' => $this->research_advances,
            'experimentation' => $this->experimentation_advances,
            default => null,
        };

        return \App\Services\OperationalCatalog::rows($rows, $slug, $advances);
    }

    public function operationalComplete(ManualPhaseSuphase $row, string $slug): bool
    {
        $start = $slug === 'research' ? $this->phaseStates->firstWhere('manual_phase_id', $row->manual_phases_id)?->started_on : null;

        return \App\Services\OperationalCatalog::completed($row, $slug, $start);
    }

    public function expectedActivities(string $slug): int
    {
        $edition = $slug === 'edition' ? $this->manualPhaseSuphases->first(fn ($row) => $row->catalogSubphase->manualPhase->slug === 'edition') : null;
        $legacyEdition = $edition && $this->phaseStates->firstWhere('manual_phase_id', $edition->manual_phases_id)?->catalog_version === 1;

        return match ($slug) {
            'planning', 'cgft' => 2, 'research' => 5 + $this->research_advances, 'experimentation' => 6 + $this->experimentation_advances, 'edition' => $legacyEdition ? 6 : 3, default => throw new \LogicException('Fase desconocida')
        };
    }

    public function currentActivity(): string
    {
        $row = $this->operationalRows($this->manualPhaseSuphases->where('manual_phases_id', $this->manual_phases_id), $this->manualPhase->slug)
            ->sortBy(fn ($row) => $row->catalogSubphase->position)->first(fn ($row) => ! $this->operationalComplete($row, $this->manualPhase->slug));

        if ($this->manualPhase->slug === 'research') {
            $rows = $this->operationalRows($this->manualPhaseSuphases->where('manual_phases_id', $this->manual_phases_id), 'research');
            $pending = \App\Services\OperationalCatalog::columns($this->manualPhase)
                ->filter(fn ($activity) => \App\Services\OperationalCatalog::includes('research', $activity, $this->research_advances))
                ->first(fn ($activity) => ! $rows->contains('catalog_subphases_id', $activity->id));
            if ($pending && (! $row || $pending->position < $row->catalogSubphase->position)) {
                return $pending->suphase_name;
            }
        }

        return $row?->catalogSubphase->suphase_name ?? 'Fase completada';
    }

    public function currentStart()
    {
        return $this->phaseStates->firstWhere('manual_phase_id', $this->manual_phases_id)?->started_on;
    }

    public function currentSubstate(): ?array
    {
        if (! isset(ManualPhaseState::VALIDATION_BOUNDARIES[$this->manualPhase->slug])) {
            return null;
        }
        $state = $this->phaseStates->firstWhere('manual_phase_id', $this->manual_phases_id);
        if (! $state?->substate) {
            return null;
        }

        return [
            'code' => $state->substate,
            'label' => $state->substate === 'validation' ? 'Validación' : 'Desarrollo',
            'started_on' => ($state->substate === 'validation' ? $state->validation_started_on : $state->started_on)?->toDateString(),
        ];
    }

    public function timing(): array
    {
        $end = ($this->is_published && $this->published_on && $this->published_on->lte(today()) ? $this->published_on : today())->copy()->startOfDay();
        $start = $this->currentStart();
        $total = $this->process_started_on;
        $durationService = app(\App\Services\PhaseDurationService::class);
        $phaseMonths = $durationService->forPhase($this->manualPhase);
        $phaseLimit = $start?->copy()->addMonthsNoOverflow($phaseMonths);
        $researchLimit = $this->research_started_on?->copy()->addYearNoOverflow();

        return [
            'total_days' => $total ? max(0, (int) $total->copy()->startOfDay()->diffInDays($end, false)) : null,
            'phase_days' => $start ? max(0, (int) $start->copy()->startOfDay()->diffInDays($end, false)) : null,
            'phase_duration_months' => $phaseMonths,
            'phase_deadline' => $phaseLimit?->toDateString(),
            'phase_overdue' => ! $this->is_published && $this->manualPhase->slug !== 'planning' && $phaseLimit && today()->gt($phaseLimit),
            'research_overdue' => ! $this->is_published && $this->manualPhase->slug !== 'planning' && $researchLimit && today()->gt($researchLimit),
        ];
    }
}
