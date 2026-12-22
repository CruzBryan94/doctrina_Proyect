<?php

namespace App\Services;

use App\Models\DoctrinalMap;
use App\Models\DoctrineCategory;
use App\Models\DoctrineSubcategory;
use App\Models\Manual;
use App\Models\ManualType;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class DoctrineCatalog
{
    public const PENDING = 'POR CLASIFICAR';

    public static function normalized(string $name): string
    {
        return Str::upper(Str::ascii(Str::squish($name)));
    }

    public static function reserved(string $name): bool
    {
        return self::normalized($name) === self::PENDING;
    }

    public static function backup(DoctrinalMap $map): array
    {
        $type = $map->manualTypes->first(fn ($t) => self::reserved($t->type_name));
        $category = $map->categories->first(fn ($c) => self::reserved($c->name));
        $sub = $category?->subcategories->first(fn ($s) => self::reserved($s->name));

        return [$type, $category, $sub];
    }

    private function reject(bool $condition, string $message): void
    {
        if ($condition) {
            throw ValidationException::withMessages(['catalog' => $message]);
        }
    }

    public function reorder(array $data, int $actor): array
    {
        return DB::transaction(function () use ($data, $actor) {
            $maps = DoctrinalMap::orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $map = $maps->get($data['map_id']);
            abort_unless($map, 404);
            abort_if((int) $map->catalog_revision !== (int) $data['revision'], 409, 'El catálogo cambió. Recarga para revisar la versión actual.');
            $map->load(['manualTypes', 'categories.subcategories']);
            $kind = $data['kind'];
            if ($kind === 'subcategory') {
                $parent = $map->categories->find($data['parent_id']);
                abort_unless($parent, 422, 'El grupo no pertenece al mapa.');
                $this->reject(self::reserved($parent->name), 'El respaldo está protegido.');
                $siblings = $parent->subcategories;
            } else {
                abort_unless((int) $data['parent_id'] === (int) $map->id, 422, 'El grupo no pertenece al mapa.');
                $siblings = $kind === 'type' ? $map->manualTypes : $map->categories;
            }
            $current = array_map('intval', $siblings->modelKeys());
            $previous = array_map('intval', $data['previous_ids']);
            $ordered = array_map('intval', $data['ordered_ids']);
            abort_if($current !== $previous, 409, 'La lista cambió. Recarga el catálogo.');
            $sorted = $ordered;
            $expected = $current;
            sort($sorted);
            sort($expected);
            abort_unless($sorted === $expected, 422, 'El orden debe contener todos los elementos del grupo.');
            $field = $kind === 'type' ? 'type_name' : 'name';
            $reserved = $siblings->filter(fn ($node) => self::reserved($node->$field))->modelKeys();
            if ($reserved) {
                abort_unless(array_slice($ordered, -count($reserved)) === array_map('intval', array_values($reserved)), 422, 'El respaldo debe permanecer al final.');
            }
            if ($current === $ordered) {
                return ['saved' => true];
            }
            foreach ($ordered as $index => $id) {
                $node = $siblings->find($id);
                if (! self::reserved($node->$field)) {
                    $node->position = ($index + 1) * 10;
                    $node->save();
                }
            }

            return $this->record($map, $actor, 'reorder', [
                'map' => $map->name, 'kind' => $kind, 'parent_id' => (int) $data['parent_id'],
                'previous_ids' => $current, 'ordered_ids' => $ordered,
            ]);
        }, 3);
    }

    public function apply(array $data, int $actor): array
    {
        return DB::transaction(function () use ($data, $actor) {
            // Serialize structural changes and prevent new assignments during an impact check.
            $maps = DoctrinalMap::orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $map = $maps->get($data['map_id']);
            abort_unless($map, 404);
            abort_if((int) $map->catalog_revision !== (int) $data['revision'], 409, 'El catálogo cambió. Recarga para revisar la versión actual.');
            $maps->load(['manualTypes', 'categories.subcategories']);
            $kind = $data['kind'];
            $action = $data['action'];
            $create = $action === 'create';
            $delete = $action === 'delete';
            $name = Str::squish($data['name'] ?? '');
            $code = Str::upper($data['code'] ?? '');
            $isSub = $kind === 'subcategory';
            $field = $kind === 'type' ? 'type_name' : 'name';
            $parentField = $isSub ? 'doctrine_category_id' : 'doctrinal_map_id';
            $categories = $maps->flatMap->categories->keyBy('id');
            $node = match ($kind) {
                'map' => $map,
                'type' => $create ? new ManualType : $map->manualTypes->find($data['id']),
                'category' => $create ? new DoctrineCategory : $map->categories->find($data['id']),
                'subcategory' => $create ? new DoctrineSubcategory : $map->categories->flatMap->subcategories->firstWhere('id', $data['id']),
            };
            abort_unless($node, 404);
            $before = $node->getAttributes();
            $details = ['map' => $map->name, 'kind' => $kind, 'before' => $before];
            [$backupType, $backupCategory, $backupSub] = self::backup($map);
            if ($action === 'prepare') {
                $this->reject($backupType && $backupCategory && $backupSub, 'El respaldo ya está preparado.');
                if (! $backupType) {
                    $this->checkCode($code);
                    $map->manualTypes()->create(['code' => $code, 'type_name' => self::PENDING]);
                }
                $backupCategory ??= $map->categories()->create(['name' => self::PENDING]);
                if (! $backupSub) {
                    $backupCategory->subcategories()->create(['name' => self::PENDING]);
                }

                return $this->record($map, $actor, $action, $details + ['code' => $code]);
            }
            $this->reject(! $delete && ($name === '' || self::reserved($name)), 'Escribe un nombre válido. «Por clasificar» está reservado.');
            if ($kind === 'map') {
                $this->uniqueName($maps, $node, $field, $name);
                $map->update(['name' => $name]);

                return $this->record($map, $actor, $action, $details + ['after' => $map->getAttributes()]);
            }
            $this->reject(! $create && self::reserved($node->$field), 'El respaldo está protegido.');
            if ($isSub && ! $create) {
                $this->reject(self::reserved($categories[$node->$parentField]->name), 'La categoría de respaldo está protegida.');
            }
            $parentId = (int) ($delete ? $node->$parentField : $data['parent_id']);
            $parent = ($isSub ? $categories : $maps)->get($parentId);
            $this->reject(! $parent || ($isSub && self::reserved($parent->name)), 'Elige un destino válido.');
            $target = $isSub ? $maps[$parent->doctrinal_map_id] : $parent;
            $cross = ! $map->is($target);
            $this->reject($create && $cross, 'Crea el elemento desde el mapa de destino.');
            if (! $delete) {
                $siblings = match ($kind) {
                    'type' => $parent->manualTypes,
                    'category' => $parent->categories,
                    'subcategory' => $parent->subcategories,
                };
                $this->uniqueName($siblings, $node, $field, $name);
            }
            if ($kind === 'type' && $create) {
                $this->checkCode($code);
                $node->code = $code;
            }
            $moving = ! $create && (int) $node->$parentField !== $parentId;
            if ($create || $moving) {
                $siblings ??= collect();
                $lastPosition = $siblings->reject(fn ($s) => self::reserved($s->$field))
                    ->max(fn ($s) => $s->position ?? $s->id) ?? 0;
                $node->position = $lastPosition + 10;
            }
            if ($delete || $moving) {
                $children = $kind === 'category' ? $node->subcategories : collect();
                $this->reject($children->contains(fn ($child) => self::reserved($child->name)), 'Esta categoría contiene un respaldo protegido.');
                $node->newQuery()->whereKey($node->id)->lockForUpdate()->firstOrFail();
                $affected = Manual::withTrashed()->when($kind === 'type',
                    fn ($q) => $q->where('manual_types_id', $node->id),
                    fn ($q) => $q->whereIn('doctrine_subcategory_id', $isSub ? [$node->id] : $children->pluck('id'))
                )->orderBy('id')->lockForUpdate()->get();
                $transfer = ($delete || $cross) && $affected->isNotEmpty();
                $this->reject($transfer && (! $backupType || ! $backupSub), 'Prepara primero «Por clasificar» en el mapa de origen.');
                $impact = [
                    'count' => $affected->count(),
                    'inactive' => $affected->filter(fn ($m) => ! $m->is_active || $m->trashed())->count(),
                    'children' => $children->pluck('name')->all(),
                    'transfer' => $transfer,
                    'destination' => $delete ? null : $parent->name,
                    'origin' => $map->name,
                    'node' => $node->$field,
                ];
                $token = hash_hmac('sha256', json_encode([
                    $actor, collect($data)->except('confirmation')->sortKeys(), $impact,
                    $target->catalog_revision, $affected->pluck('lock_version', 'id'),
                ], JSON_THROW_ON_ERROR), config('app.key'));
                if (empty($data['confirmation'])) {
                    return ['impact' => $impact, 'confirmation' => $token];
                }
                abort_unless(hash_equals($token, $data['confirmation']), 409, 'El impacto cambió. Revisa y confirma nuevamente.');
                $details['impact'] = $impact;
                foreach ($affected as $manual) {
                    $old = $manual->only(['manual_types_id', 'doctrine_subcategory_id']);
                    if ($transfer) {
                        $manual->manual_types_id = $backupType->id;
                        $manual->doctrine_subcategory_id = $backupSub->id;
                    }
                    $manual->lock_version++;
                    $manual->save();
                    $manual->events()->create([
                        'user_id' => $actor, 'action' => 'catalog_changed',
                        'before' => $old + ['catalog_name' => $node->$field],
                        'after' => $manual->only(['manual_types_id', 'doctrine_subcategory_id']) + ['catalog_name' => $transfer ? self::PENDING : $name],
                        'reason' => $transfer ? 'Reasignación a Por clasificar en '.$map->name : 'Cambio de categoría a '.$parent->name,
                    ]);
                }
            }
            if ($delete) {
                if ($kind === 'category') {
                    $node->subcategories()->delete();
                }
                // The original schema cascades type deletion. Never delete a referenced type.
                if ($kind === 'type') {
                    abort_if(Manual::withTrashed()->where('manual_types_id', $node->id)->lockForUpdate()->first(), 409, 'Aún hay manuales asociados.');
                }
                $node->delete();
            } else {
                $node->$field = $name;
                $node->$parentField = $parentId;
                $node->save();
                $details['after'] = $node->getAttributes();
            }
            if ($cross) {
                $target->increment('catalog_revision');
            }

            return $this->record($map, $actor, $action, $details);
        }, 3);
    }

    private function checkCode(string $code): void
    {
        $this->reject($code === '' || ManualType::where('code', $code)->exists(), 'Indica un código único para el tipo.');
    }

    private function uniqueName($siblings, $node, string $field, string $name): void
    {
        $this->reject($siblings->contains(fn ($other) => ! $other->is($node)
            && self::normalized($other->$field) === self::normalized($name)), 'Ese nombre ya existe en el destino.');
    }

    private function record(DoctrinalMap $map, int $actor, string $action, array $details): array
    {
        $map->increment('catalog_revision');
        DB::table('doctrine_catalog_events')->insert([
            'action' => $action, 'user_id' => $actor, 'details' => json_encode($details, JSON_THROW_ON_ERROR),
            'created_at' => now(),
        ]);

        return ['saved' => true];
    }
}
