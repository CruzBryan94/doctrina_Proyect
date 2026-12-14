<?php

namespace App\Http\Controllers;

use App\Models\DoctrinalMap;
use App\Models\Manual;
use App\Services\DoctrineCatalog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DoctrineCatalogController extends Controller
{
    private function authorizeAdmin(Request $request): void
    {
        abort_unless($request->user()->is_active && $request->user()->hasRole('admin'), 403);
    }

    public function index(Request $request)
    {
        $this->authorizeAdmin($request);
        $maps = DoctrinalMap::with(['manualTypes', 'categories.subcategories'])->orderBy('id')->get();
        $map = $request->has('map') ? $maps->find($request->integer('map')) : $maps->first();
        abort_unless($map, 404, 'Mapa no encontrado.');
        $manuals = Manual::withTrashed()->whereIn('manual_types_id', $map->manualTypes->modelKeys());
        $counts = fn ($column) => (clone $manuals)->select($column)->selectRaw('COUNT(*) as total')
            ->groupBy($column)->pluck('total', $column);
        $types = $counts('manual_types_id');
        $subs = $counts('doctrine_subcategory_id');
        [$backupType, $backupCategory, $backupSub] = DoctrineCatalog::backup($map);
        $pending = (clone $manuals)->where(function ($q) use ($backupType, $backupSub) {
            $q->whereNull('doctrine_subcategory_id');
            if ($backupType) {
                $q->orWhere('manual_types_id', $backupType->id);
            }
            if ($backupSub) {
                $q->orWhere('doctrine_subcategory_id', $backupSub->id);
            }
        })->count();
        $events = DB::table('doctrine_catalog_events as e')->join('users as u', 'u.id', '=', 'e.user_id')
            ->latest('e.id')->limit(15)->get(['e.action', 'e.created_at', 'e.details', 'u.name']);

        return view('catalog.index', compact('maps', 'map', 'types', 'subs', 'pending', 'events', 'backupType', 'backupCategory', 'backupSub'));
    }

    public function change(Request $request, DoctrineCatalog $catalog)
    {
        $this->authorizeAdmin($request);
        $map = $request->input('kind') === 'map';
        $action = $request->input('action');
        $data = $request->validate([
            'kind' => ['required', 'in:map,type,category,subcategory'],
            'action' => ['required', $map ? 'in:edit,prepare' : 'in:create,edit,delete'],
            'map_id' => ['required', 'integer', 'min:1'],
            'revision' => ['required', 'integer', 'min:0'],
            'id' => [! $map && $action !== 'create' ? 'required' : 'nullable', 'integer', 'min:1'],
            'parent_id' => [! $map && $action !== 'delete' ? 'required' : 'nullable', 'integer', 'min:1'],
            'name' => [in_array($action, ['delete', 'prepare'], true) ? 'nullable' : 'required', 'string',
                'max:'.($map ? 150 : ($request->input('kind') === 'type' ? 50 : 100))],
            'code' => ['nullable', 'string', 'regex:/^[A-Za-z0-9_-]{1,10}$/'],
            'confirmation' => ['nullable', 'string', 'size:64'],
        ], ['code.regex' => 'Usa hasta 10 letras sin tilde, números, guion o guion bajo.']);

        return response()->json($catalog->apply($data, $request->user()->id));
    }
}
