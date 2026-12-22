<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Builder;

trait OrdersDoctrineCatalog
{
    public function scopeInCatalogOrder(Builder $query, string $nameColumn = 'name'): Builder
    {
        $table = $query->getModel()->getTable();

        return $query->orderByRaw("CASE WHEN UPPER(TRIM({$table}.{$nameColumn})) = 'POR CLASIFICAR' THEN 1 ELSE 0 END")
            ->orderByRaw("COALESCE({$table}.position, {$table}.id)")
            ->orderBy("{$table}.id");
    }
}
