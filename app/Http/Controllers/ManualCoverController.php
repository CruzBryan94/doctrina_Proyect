<?php

namespace App\Http\Controllers;

use App\Models\Manual;
use App\Services\ManualCoverStorage;
use App\Services\ManualWorkflow;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class ManualCoverController extends Controller
{
    public function store(Request $request, int $id, ManualCoverStorage $storage, ManualWorkflow $workflow)
    {
        $manual = Manual::findOrFail($id);
        Gate::authorize('updateMetadata', $manual);
        abort_unless($manual->is_active && $manual->is_published, 409, 'El manual debe estar activo y publicado.');
        $data = $request->validate([
            'version' => ['required', 'integer', 'min:0'],
            'cover' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png', 'max:4096',
                Rule::dimensions()->maxWidth(3000)->maxHeight(3000)],
        ]);
        $key = $storage->store($id, $request->file('cover'));
        try {
            DB::transaction(function () use ($id, $data, $key, $storage, $workflow) {
                $manual = $workflow->lock($id, (int) $data['version'], 'updateMetadata');
                abort_unless($manual->is_active && $manual->is_published, 409, 'El manual debe estar activo y publicado.');
                $old = $manual->cover_path;
                $manual->cover_path = $key;
                $manual->lock_version++;
                $manual->save();
                $workflow->event($manual, $old ? 'cover_replaced' : 'cover_uploaded',
                    ['cover' => $old ? 'Portada anterior' : null], ['cover' => 'Portada registrada']);
                if ($old && $old !== $key) {
                    DB::afterCommit(fn () => $storage->delete($id, $old));
                }
            });
        } catch (\Throwable $error) {
            $storage->delete($id, $key);
            throw $error;
        }

        return redirect()->route('manuals.show', $id)->with('success', 'Portada guardada correctamente.');
    }

    public function show(int $id, ManualCoverStorage $storage)
    {
        $manual = Manual::findOrFail($id);
        Gate::authorize('view', $manual);
        abort_unless($manual->is_active && $manual->is_published, 404);
        $path = $storage->resolve($id, $manual->cover_path);
        abort_unless($path, 404);

        return response()->file($path, [
            'Content-Type' => 'image/jpeg',
            'Content-Disposition' => 'inline; filename="portada.jpg"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ])->setPrivate();
    }
}
