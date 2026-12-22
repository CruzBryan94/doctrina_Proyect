<?php

namespace App\Http\Controllers;

use App\Models\DoctrinalMap;
use App\Models\Manual;
use App\Models\ManualPublicationType;
use App\Services\DoctrineCatalog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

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

        $publicationTypes = ManualPublicationType::withCount('manuals')->orderBy('id')->get();

        return view('catalog.index', compact('maps', 'map', 'types', 'subs', 'pending', 'events', 'backupType', 'backupCategory', 'backupSub', 'publicationTypes'));
    }

    public function publicationType(Request $request)
    {
        $this->authorizeAdmin($request);
        if (is_string($request->input('name'))) {
            $request->merge(['name' => Str::squish($request->input('name'))]);
        }
        $data = $request->validateWithBag('publicationType', [
            'action' => ['required', Rule::in(['create', 'edit', 'delete'])],
            'id' => ['required_unless:action,create', 'nullable', 'integer', 'min:1'],
            'revision' => ['required_unless:action,create', 'nullable', 'integer', 'min:0'],
            'name' => ['required_unless:action,delete', 'nullable', 'string', 'max:100'],
            'map_id' => ['required', 'integer', 'exists:doctrinal_maps,id'],
        ]);

        DB::transaction(function () use ($data, $request) {
            // Use the same lock order as manual assignment and catalog changes.
            DoctrinalMap::orderBy('id')->lockForUpdate()->get();
            $node = $data['action'] === 'create' ? new ManualPublicationType
                : ManualPublicationType::lockForUpdate()->findOrFail($data['id']);
            $reject = function (bool $condition, string $message): void {
                if ($condition) {
                    throw ValidationException::withMessages(['name' => $message])->errorBag('publicationType');
                }
            };
            $reject($node->exists && $node->revision !== (int) $data['revision'],
                'La opción cambió. Recarga el catálogo antes de volver a editarla.');
            $before = $node->getAttributes();
            if ($data['action'] === 'delete') {
                $reject($node->manuals()->exists(), 'No se puede eliminar una opción asignada a manuales, incluidos los inactivos o en papelera.');
                $node->delete();
            } else {
                $normalized = DoctrineCatalog::normalized($data['name']);
                $reject(ManualPublicationType::where('normalized_name', $normalized)
                    ->when($node->exists, fn ($q) => $q->where('id', '!=', $node->id))->exists(),
                    'Ya existe una opción con ese nombre.');
                $node->fill(['name' => $data['name'], 'normalized_name' => $normalized]);
                if (! $node->exists) {
                    $node->code = 'pub_'.Str::lower(Str::random(16));
                } else {
                    $node->revision++;
                }
                $node->save();
            }
            DB::table('doctrine_catalog_events')->insert([
                'user_id' => $request->user()->id, 'action' => $data['action'],
                'details' => json_encode([
                    'map' => 'Manual publicado · Todos los mapas', 'kind' => 'publication_type',
                    'before' => $before,
                    'after' => $data['action'] === 'delete' ? null : $node->getAttributes(),
                ], JSON_THROW_ON_ERROR),
                'created_at' => now(),
            ]);
        });

        return redirect()->to(route('catalog.index', ['map' => $data['map_id']]).'#manual-publicado')
            ->with('publicationTypeStatus', 'Catálogo de manual publicado actualizado.');
    }

    public function order(Request $request, DoctrineCatalog $catalog)
    {
        $this->authorizeAdmin($request);
        $data = $request->validate([
            'kind' => ['required', Rule::in(['type', 'category', 'subcategory'])],
            'map_id' => ['required', 'integer', 'min:1'],
            'parent_id' => ['required', 'integer', 'min:1'],
            'revision' => ['required', 'integer', 'min:0'],
            'previous_ids' => ['required', 'array'],
            'previous_ids.*' => ['required', 'integer', 'min:1', 'distinct'],
            'ordered_ids' => ['required', 'array'],
            'ordered_ids.*' => ['required', 'integer', 'min:1', 'distinct'],
        ]);

        abort_unless(array_is_list($data['previous_ids']) && array_is_list($data['ordered_ids']), 422, 'El orden debe ser una lista.');

        return response()->json($catalog->reorder($data, $request->user()->id));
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
