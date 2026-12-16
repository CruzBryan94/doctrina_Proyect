<?php

namespace App\Services;

use App\Models\ManualPhaseSuphase;
use Carbon\CarbonImmutable;

final class ResearchSchedule
{
    public static function status(ManualPhaseSuphase $row): array
    {
        $today = CarbonImmutable::today('America/Guayaquil');
        $due = $row->due_on?->toDateString();
        if ($row->is_completed) {
            return ['label' => 'Cumplida', 'level' => ''];
        }

        return match (true) {
            ! $due => ['label' => 'Sin programar', 'level' => ''],
            $due < $today->toDateString() => ['label' => 'Vencida', 'level' => 'late'],
            $due === $today->toDateString() => ['label' => 'Vence hoy', 'level' => 'soon'],
            $due === $today->addDay()->toDateString() => ['label' => 'Vence mañana', 'level' => 'soon'],
            default => ['label' => 'Programada', 'level' => ''],
        };
    }
}
