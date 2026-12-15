<dialog id="edit-{{ $pickerId }}" class="rounded border p-3 shadow" aria-labelledby="edit-title-{{ $pickerId }}">
    <form method="POST" action="{{ route('manuals.assignment-members.update',['member'=>'__MEMBER__']) }}">
        @csrf
        <h2 id="edit-title-{{ $pickerId }}" class="h5">Editar contacto</h2>
        <label class="form-label mt-2" for="{{ $pickerId }}-edit-name">Nombre completo</label>
        <input class="form-control" id="{{ $pickerId }}-edit-name" name="full_name" maxlength="250" required>
        <label class="form-label mt-2" for="{{ $pickerId }}-edit-grade">Grado</label>
        <select class="form-select" id="{{ $pickerId }}-edit-grade" name="grades_id" required>
            <option value="">Selecciona un grado</option>
            @foreach($grades as $grade)
                <option value="{{ $grade->id }}">{{ $grade->grade_name }}</option>
            @endforeach
        </select>
        <label class="form-label mt-2" for="{{ $pickerId }}-edit-identification">Cédula</label>
        <input class="form-control" id="{{ $pickerId }}-edit-identification" name="identification" inputmode="numeric" pattern="[0-9]{10}" maxlength="10" required>
        <label class="form-label mt-2" for="{{ $pickerId }}-edit-cellphone">Celular (opcional)</label>
        <input class="form-control" id="{{ $pickerId }}-edit-cellphone" name="cellphone" type="tel" maxlength="20">
        <p class="text-danger mt-2 mb-0 assignment-edit-error" role="alert"></p>
        <div class="d-flex justify-content-end gap-2 mt-3">
            <button type="button" class="btn btn-light assignment-edit-cancel">Cancelar</button>
            <button type="submit" class="btn btn-primary">Guardar contacto</button>
        </div>
    </form>
</dialog>
