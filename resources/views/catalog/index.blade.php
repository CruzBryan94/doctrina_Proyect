@extends('layouts.artemis')
@section('title', 'Catálogo doctrinario')
@section('content')
@php($manualCount = fn ($n) => $n.($n == 1 ? ' manual' : ' manuales'))
@php($ready = $backupType && $backupCategory && $backupSub)
<div class="page-heading artemis-page-title">
    <div>
        <div class="eyebrow">Administración</div>
        <h1>Catálogo doctrinario</h1>
        <p class="page-subtitle">Selecciona un mapa para organizar sus tipos y categorías. Los conteos incluyen manuales inactivos y en papelera.</p>
    </div>
</div>
<nav class="catalog-maps" aria-label="Mapas doctrinarios">
    @foreach($maps as $item)
        <a href="{{ route('catalog.index', ['map' => $item->id]) }}" @if($item->is($map)) aria-current="page" @endif>
            <i class="fas fa-map" aria-hidden="true"></i> {{ $item->name }}
        </a>
    @endforeach
</nav>
<section class="doctrine-tree" id="catalog-tree" data-map="{{ $map->id }}" data-revision="{{ $map->catalog_revision }}" data-url="{{ route('catalog.change') }}" data-order-url="{{ route('catalog.order') }}">
    <div class="catalog-root" data-kind="map" data-name="{{ $map->name }}">
        <div>
            <h2>{{ $map->name }}</h2>
            <span>{{ $manualCount($types->sum()) }} · {{ $pending }} por clasificar</span>
        </div>
        <button type="button" class="btn btn-sm btn-outline-light" data-command="edit"><i class="fas fa-pen" aria-hidden="true"></i> Renombrar mapa</button>
    </div>
    <div class="catalog-branches">
        <section class="catalog-branch">
            <div class="catalog-bar">
                <h2>Tipos <small>{{ $map->manualTypes->count() }}</small></h2>
                <button type="button" class="btn btn-sm btn-primary" data-command="create" data-new="type">+ Agregar tipo</button>
            </div>
            @forelse($map->manualTypes as $type)
                <div class="catalog-node" data-kind="type" data-id="{{ $type->id }}" data-name="{{ $type->type_name }}" data-code="{{ $type->code }}" data-parent="{{ $map->id }}">
                    <span class="catalog-code">{{ $type->code }}</span>
                    <div class="catalog-label">{{ $type->type_name }}<small>{{ $manualCount($types[$type->id] ?? 0) }}</small></div>
                    @include('catalog.actions', ['name' => $type->type_name, 'siblings' => $map->manualTypes, 'index' => $loop->index, 'nameField' => 'type_name'])
                </div>
            @empty
                <p class="p-3">Agrega el primer tipo de este mapa.</p>
            @endforelse
        </section>
        <section class="catalog-branch">
            <div class="catalog-bar">
                <h2>Categorías <small>{{ $map->categories->count() }}</small></h2>
                <button type="button" class="btn btn-sm btn-primary" data-command="create" data-new="category">+ Agregar categoría</button>
            </div>
            @forelse($map->categories as $category)
                <details class="catalog-group" data-kind="category" data-id="{{ $category->id }}" data-name="{{ $category->name }}" data-parent="{{ $map->id }}" @if($loop->first) open @endif>
                    <summary>
                        <span class="catalog-label">{{ $category->name }}
                            <small>{{ $category->subcategories->count() }} {{ $category->subcategories->count() === 1 ? 'subcategoría' : 'subcategorías' }} · {{ $manualCount($category->subcategories->sum(fn ($s) => $subs[$s->id] ?? 0)) }}</small>
                        </span>
                        @unless(App\Services\DoctrineCatalog::reserved($category->name))
                            <span class="catalog-actions-inline">
                                @include('catalog.order', ['name' => $category->name, 'siblings' => $map->categories, 'index' => $loop->index, 'nameField' => 'name'])
                            </span>
                        @endunless
                    </summary>
                    <div class="catalog-toolbar">
                        @unless(App\Services\DoctrineCatalog::reserved($category->name))
                            <button type="button" class="btn btn-sm btn-outline-primary" data-command="create" data-new="subcategory">+ Agregar subcategoría</button>
                        @endunless
                        @include('catalog.actions', ['name' => $category->name, 'siblings' => $map->categories, 'index' => $loop->index, 'nameField' => 'name', 'hideOrder' => true])
                    </div>
                    <div class="catalog-children">
                        @foreach($category->subcategories as $sub)
                            <div class="catalog-node" data-kind="subcategory" data-id="{{ $sub->id }}" data-name="{{ $sub->name }}" data-parent="{{ $category->id }}">
                                <div class="catalog-label">{{ $sub->name }}<small>{{ $manualCount($subs[$sub->id] ?? 0) }}</small></div>
                                @unless(App\Services\DoctrineCatalog::reserved($category->name))
                                    @include('catalog.actions', ['name' => $sub->name, 'siblings' => $category->subcategories, 'index' => $loop->index, 'nameField' => 'name'])
                                @endunless
                            </div>
                        @endforeach
                    </div>
                </details>
            @empty
                <p class="p-3">Agrega la primera categoría de este mapa.</p>
            @endforelse
        </section>
    </div>
    <div class="catalog-backup" data-kind="map" data-name="{{ $map->name }}" data-needs-code="{{ $backupType ? 0 : 1 }}">
        <div><strong><i class="fas fa-shield-alt" aria-hidden="true"></i> Por clasificar · {{ $ready ? 'Respaldo preparado' : 'Respaldo pendiente' }}</strong>
        <p>Al retirar un elemento en uso o moverlo a otro mapa, los manuales conservan su mapa original y pasan al tipo y la subcategoría de respaldo.</p></div>
        @unless($ready)<button type="button" class="btn btn-outline-secondary" data-command="prepare">Preparar respaldo</button>@endunless
    </div>
</section>
<details class="catalog-audit">
    <summary>Últimos cambios de todos los mapas</summary>
    @forelse($events as $event)
        @php($detail = json_decode($event->details, true))
        <p><strong>{{ $event->name }}</strong> · {{ $event->created_at }} · {{ $detail['map'] }}<br>
            {{ ['create'=>'Creación','edit'=>'Edición','delete'=>'Eliminación','prepare'=>'Preparación de respaldo','reorder'=>'Cambio de orden'][$event->action] ?? $event->action }}
            · {{ $detail['before']['name'] ?? $detail['before']['type_name'] ?? '' }}
            {{ isset($detail['after']) ? ' → '.($detail['after']['name'] ?? $detail['after']['type_name']) : '' }}
            @if(isset($detail['impact'])) · {{ $manualCount($detail['impact']['count']) }} @endif
        </p>
    @empty
        <p>Aún no hay cambios registrados.</p>
    @endforelse
</details>

@include('catalog.publication-types')

<dialog id="catalog-editor" aria-labelledby="catalog-title">
    <form id="catalog-form">
        <h2 id="catalog-title"></h2>
        <p id="catalog-context"></p>
        <label>Nombre<input class="form-control" name="name" required></label>
        <label>Código del tipo<input class="form-control" name="code" required maxlength="10" pattern="[A-Za-z0-9_\-]{1,10}" title="Hasta 10 letras, números, guiones o guiones bajos."></label>
        <small id="fixed-code" hidden>El código del tipo se conserva al editar.</small>
        <label>Mapa<select class="form-select" name="map">
            @foreach($maps as $option)<option value="{{ $option->id }}">{{ $option->name }}</option>@endforeach
        </select></label>
        <label>Categoría<select class="form-select" name="category">
            @foreach($maps as $option)
                <optgroup label="{{ $option->name }}">
                    @foreach($option->categories as $choice)
                        @unless(App\Services\DoctrineCatalog::reserved($choice->name))
                            <option value="{{ $choice->id }}" data-map="{{ $option->id }}">{{ $choice->name }}</option>
                        @endunless
                    @endforeach
                </optgroup>
            @endforeach
        </select></label>
        <p id="catalog-error" role="alert"></p>
        <div class="catalog-toolbar">
            <button class="btn btn-light" type="button" data-close>Cancelar</button>
            <button class="btn btn-primary" type="submit">Guardar</button>
        </div>
    </form>
</dialog>
@endsection
@push('scripts')
<script src="{{ asset('js/doctrine-catalog.js') }}?v={{ filemtime(public_path('js/doctrine-catalog.js')) }}" defer></script>
@endpush
