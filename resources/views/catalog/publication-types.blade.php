<section class="catalog-branch mt-4" id="manual-publicado" aria-labelledby="publication-types-title">
    <div class="catalog-bar">
        <h2 id="publication-types-title">Manual publicado <small>{{ $publicationTypes->count() }}</small></h2>
    </div>
    <div class="p-3">
        <p>Administra las opciones de clasificación, como Generado y Actualización. Están disponibles para los manuales de todos los mapas.</p>
        @if(session('publicationTypeStatus'))
            <div class="alert alert-success" role="status">{{ session('publicationTypeStatus') }}</div>
        @endif
        @if($errors->publicationType->any())
            <div class="alert alert-danger" role="alert">{{ $errors->publicationType->first() }}</div>
        @endif
        <form method="POST" action="{{ route('catalog.publication-types.change') }}" class="d-flex flex-wrap align-items-end gap-2 mb-3">
            @csrf
            <input type="hidden" name="action" value="create">
            <input type="hidden" name="map_id" value="{{ $map->id }}">
            <div class="flex-grow-1">
                <label class="form-label" for="publication-type-new">Nueva opción</label>
                <input class="form-control" id="publication-type-new" name="name" required maxlength="100" value="{{ old('action') === 'create' ? old('name') : '' }}" placeholder="Nombre de la opción">
            </div>
            <button class="btn btn-primary" type="submit">Agregar opción</button>
        </form>
        @forelse($publicationTypes as $publicationType)
            <div class="border-top py-3 d-flex flex-wrap align-items-end gap-2">
                <form method="POST" action="{{ route('catalog.publication-types.change') }}" class="d-flex flex-wrap align-items-end gap-2 flex-grow-1">
                    @csrf
                    <input type="hidden" name="action" value="edit">
                    <input type="hidden" name="map_id" value="{{ $map->id }}">
                    <input type="hidden" name="id" value="{{ $publicationType->id }}">
                    <input type="hidden" name="revision" value="{{ $publicationType->revision }}">
                    <div class="flex-grow-1">
                        <label class="form-label" for="publication-type-{{ $publicationType->id }}">{{ $publicationType->name }} · {{ $manualCount($publicationType->manuals_count) }}</label>
                        <input class="form-control" id="publication-type-{{ $publicationType->id }}" name="name" required maxlength="100" value="{{ old('action') === 'edit' && (int) old('id') === $publicationType->id ? old('name') : $publicationType->name }}">
                    </div>
                    <button class="btn btn-outline-primary" type="submit">Guardar</button>
                </form>
                <form method="POST" action="{{ route('catalog.publication-types.change') }}" data-publication-delete="{{ $publicationType->name }}">
                    @csrf
                    <input type="hidden" name="action" value="delete">
                    <input type="hidden" name="map_id" value="{{ $map->id }}">
                    <input type="hidden" name="id" value="{{ $publicationType->id }}">
                    <input type="hidden" name="revision" value="{{ $publicationType->revision }}">
                    <button class="btn btn-outline-danger" type="submit" @disabled($publicationType->manuals_count > 0) aria-label="Eliminar {{ $publicationType->name }}">Eliminar</button>
                </form>
            </div>
        @empty
            <p>Aún no hay opciones. Agrega la primera para clasificar los manuales.</p>
        @endforelse
        <small>Las opciones asignadas a manuales se pueden renombrar. Solo se pueden eliminar las que no están en uso, incluyendo manuales inactivos y en papelera.</small>
    </div>
</section>
