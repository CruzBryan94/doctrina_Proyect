<?php

namespace App\Services;

use App\Models\Manual;
use App\Models\ManualPhase;
use Carbon\Carbon;

class PublishedManualValidity
{
    private ?\Illuminate\Support\Collection $phases = null;

    public function dashboardStatus(Manual $manual, Carbon $asOf): array
    {
        if (! $manual->is_published) {
            return ['message' => '', 'class' => 'unknown'];
        }

        $plan = $this->build($manual, $asOf);
        if (! $plan['start']) {
            return ['message' => 'Sin fecha de publicación', 'class' => 'unknown'];
        }

        $today = $asOf->copy()->startOfDay();
        if ($today->gte($plan['expires'])) {
            return ['message' => 'Vigencia vencida: '.$plan['expires']->format('d/m/Y'), 'class' => 'expired'];
        }

        $remaining = $today->diff($plan['expires']);
        if ($remaining->y === 0 && $remaining->m === 0) {
            return ['message' => 'Vigente: menos de un mes', 'class' => 'valid'];
        }

        $parts = [];
        if ($remaining->y > 0) {
            $parts[] = $remaining->y.' '.($remaining->y === 1 ? 'año' : 'años');
        }
        if ($remaining->m > 0) {
            $parts[] = $remaining->m.' '.($remaining->m === 1 ? 'mes' : 'meses');
        }

        return ['message' => 'Vigente: quedan '.implode(' y ', $parts), 'class' => 'valid'];
    }

    public function remainingMessage(Manual $manual, Carbon $asOf): string
    {
        if (! $manual->is_published) {
            return '';
        }
        $plan = $this->build($manual, $asOf);
        if (! $plan['start']) {
            return 'Sin fecha de publicación acreditada para calcular la vigencia.';
        }
        $today = $asOf->copy()->startOfDay();
        if ($today->gte($plan['expires'])) {
            return 'El manual perdió su vigencia el '.$plan['expires']->format('d/m/Y').'.';
        }
        $remaining = $today->diff($plan['expires']);
        if ($remaining->y === 0 && $remaining->m === 0) {
            return 'El manual perderá su vigencia en menos de un mes.';
        }
        return 'El manual perderá su vigencia en '.$remaining->y.' '.($remaining->y === 1 ? 'año' : 'años')
            .' y '.$remaining->m.' '.($remaining->m === 1 ? 'mes' : 'meses').'.';
    }

    public function build(Manual $manual, Carbon $asOf): array
    {
        if (! $manual->is_published) {
            return ['start' => null, 'phases' => [], 'status' => ''];
        }
        // Legalizado is authoritative when tracking exists. Direct entries have only a declared date.
        $legalized = $manual->manualPhaseSuphases->first(fn ($row) => $row->catalogSubphase?->activity_key === 'cgft.2');
        $start = $legalized ? ($legalized->is_completed ? $legalized->completation_date?->copy() : null) : $manual->published_on?->copy();
        if (! $start) {
            return ['start' => null, 'phases' => [], 'status' => 'Sin fecha de publicación acreditada'];
        }
        $start->startOfDay();
        $expires = $start->copy()->addYearsNoOverflow(5);
        $renewal = $expires->copy()->subMonthsNoOverflow(15);
        $phases = [['phase' => null, 'label' => 'Vigencia de 5 años', 'validity' => true,
            'start' => $start->copy(), 'end' => $renewal->copy()->subDay(), 'projected' => false]];
        foreach (($this->phases ??= ManualPhase::orderBy('position')->get()->values()) as $index => $phase) {
            $phases[] = ['phase' => $phase, 'label' => $phase->phase_name.' · Nuevo manual', 'validity' => false,
                'start' => $renewal->copy()->addMonthsNoOverflow($index * 3),
                'end' => $renewal->copy()->addMonthsNoOverflow(($index + 1) * 3)->subDay(), 'projected' => true];
        }
        return ['start' => $start, 'expires' => $expires, 'renewal' => $renewal, 'phases' => $phases,
            'status' => $asOf->gte($expires) ? 'Vigencia de 5 años cumplida · debe existir un nuevo manual'
                : ($asOf->gte($renewal) ? 'Iniciar generación del nuevo manual · últimos 15 meses' : 'Vigente')];
    }
}
