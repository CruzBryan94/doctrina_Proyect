@php($isMember = $kind === 'members')
<dialog id="add-{{ $pickerId }}" class="rounded border p-3 shadow" aria-labelledby="title-{{ $pickerId }}">
    <form method="POST" action="{{ route($isMember ? 'manuals.assignment-members.store' : 'manuals.assignment-units.store') }}">
        @csrf
        <h2 id="title-{{ $pickerId }}" class="h5">{{ $isMember ? 'Agregar integrante' : 'Agregar unidad militar' }}</h2>
        @if($isMember)
            <label class="form-label mt-2" for="{{ $pickerId }}-grade">Grado</label>
            <select class="form-select" id="{{ $pickerId }}-grade" name="grades_id" required>
                <option value="">Selecciona un grado</option>
                @foreach($grades as $grade)
                    <option value="{{ $grade->id }}">{{ $grade->grade_name }}</option>
                @endforeach
            </select>
            <label class="form-label mt-2" for="{{ $pickerId }}-surnames">Apellidos</label>
            <input class="form-control" id="{{ $pickerId }}-surnames" name="surnames" maxlength="250" required>
            <label class="form-label mt-2" for="{{ $pickerId }}-names">Nombres</label>
            <input class="form-control" id="{{ $pickerId }}-names" name="given_names" maxlength="250" required>
            <label class="form-label mt-2" for="{{ $pickerId }}-identification">Cédula</label>
            <input class="form-control" id="{{ $pickerId }}-identification" name="identification" inputmode="numeric" pattern="[0-9]{10}" maxlength="10" title="Escribe los 10 dígitos de la cédula" required>
            <label class="form-label mt-2" for="{{ $pickerId }}-cellphone">Celular (opcional)</label>
            <input class="form-control" id="{{ $pickerId }}-cellphone" name="cellphone" type="tel" maxlength="20">
        @else
            <label class="form-label mt-2" for="{{ $pickerId }}-unit">Nombre de la unidad</label>
            <input class="form-control" id="{{ $pickerId }}-unit" name="unit_name" maxlength="150" required>
            <label class="form-label mt-2" for="{{ $pickerId }}-acronym">Abreviatura</label>
            <input class="form-control" id="{{ $pickerId }}-acronym" name="unit_acronym" maxlength="10" required>
        @endif
        <p class="text-danger mt-2 mb-0 assignment-create-error" role="alert"></p>
        <div class="d-flex justify-content-end gap-2 mt-3">
            <button type="button" class="btn btn-light assignment-cancel">Cancelar</button>
            <button type="submit" class="btn btn-primary">Guardar y seleccionar</button>
        </div>
    </form>
</dialog>
