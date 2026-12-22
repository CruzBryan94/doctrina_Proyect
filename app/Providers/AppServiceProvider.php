<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use App\Models\DoctrinalMap;
use App\Models\Manual;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\View;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->scoped(\App\Services\PhaseDurationService::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        View::composer('layouts.artemis', function ($view) {
            $maps = collect();
            if (auth()->check() && Gate::allows('viewAny', Manual::class)) {
                $maps = DoctrinalMap::whereIn('code', ['army', 'publications'])
                    ->orderByRaw("CASE WHEN code = 'army' THEN 0 ELSE 1 END")
                    ->get(['id', 'code', 'name']);
            }
            $view->with('navigationMaps', $maps);
        });
    }
}
