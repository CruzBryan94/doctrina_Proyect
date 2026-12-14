@extends('layouts.legacy')
@php($editing = $committeeMember->exists)
@section('title', $editing ? 'Editar integrante' : 'Crear integrante')
@section('content')
    <form class="catalog-editor" action="{{ route($editing ? 'members.update' : 'members.store') }}" method="POST">
        @csrf
        @if($editing)<input type="hidden" name="id" value="{{ $committeeMember->id }}">@endif
        <h1>@yield('title')</h1>
        @if($errors->any())
            <div class="alert alert-danger" role="alert">
                @foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach
            </div>
        @endif
        <div class="row">
            @if($editing)
            <div class="form-group col-12">
                <label for="full_name">Apellidos y nombres</label>
                <input id="full_name" name="full_name" class="form-control" maxlength="250" required value="{{ old('full_name', $committeeMember->full_name) }}">
            </div>
            @else
            <div class="form-group col-md-6">
                <label for="surnames">Apellidos</label>
                <input id="surnames" name="surnames" class="form-control" maxlength="250" required value="{{ old('surnames') }}">
            </div>
            <div class="form-group col-md-6">
                <label for="given_names">Nombres</label>
                <input id="given_names" name="given_names" class="form-control" maxlength="250" required value="{{ old('given_names') }}">
            </div>
            @endif
            <div class="form-group col-md-6">
                <label for="grades_id">Grado</label>
                <select id="grades_id" name="grades_id" class="form-control" required>
                    <option value="">Selecciona un grado</option>
                    @foreach ($grades as $grade)
                        <option value="{{ $grade->id }}" @selected(old('grades_id', $committeeMember->grades_id) == $grade->id)>{{ $grade->grade_name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="form-group col-md-6">
                <label for="identification">Cédula</label>
                <input id="identification" name="identification" class="form-control" inputmode="numeric" pattern="[0-9]{10}" title="Escribe los 10 dígitos de la cédula" required value="{{ old('identification', $committeeMember->identification) }}" aria-describedby="id-help">
                <small class="form-text" id="id-help">10 dígitos, incluidos los ceros iniciales.</small>
            </div>
            <div class="form-group col-md-6">
                <label for="cellphone">Celular (opcional)</label>
                <input type="tel" id="cellphone" name="cellphone" maxlength="20" autocomplete="tel" class="form-control" value="{{ old('cellphone', $committeeMember->cellphone) }}" aria-describedby="cellphone-help">
                <small id="cellphone-help" class="form-text">Ejemplo: 0991234567 o +593991234567.</small>
            </div>
        </div>
        <div class="catalog-actions">
            <a href="{{ route('members.index') }}" class="btn btn-outline-secondary">Cancelar</a>
            <button type="submit" class="btn btn-primary">{{ $editing ? 'Guardar cambios' : 'Crear integrante' }}</button>
        </div>
    </form>
@stop
