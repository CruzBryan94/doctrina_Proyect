<?php

namespace App\Http\Controllers;

use App\Models\DoctrinalMap;
use App\Models\Manual;
use App\Services\DoctrinalMapReport;
use Illuminate\Support\Facades\Gate;

class DoctrinalMapController extends Controller
{
    public function show(DoctrinalMap $map, DoctrinalMapReport $report)
    {
        Gate::authorize('viewAny', Manual::class);

        return view('doctrinal-maps.show', ['report' => $report->build($map)]);
    }
}
