@extends('layouts.legacy')
@php($editing = $militaryUnit->exists)
@section('title', $editing ? 'Editar unidad militar' : 'Crear unidad militar')
@section('content')
    <form class="catalog-editor" action="{{ route($editing ? 'militaryUnits.update' : 'militaryUnits.store') }}" method="POST">
        @csrf
        @if($editing)<input type="hidden" name="id" value="{{ $militaryUnit->id }}">@endif
        <h1>@yield('title')</h1>
        @if($errors->any())
            <div class="alert alert-danger" role="alert">
                @foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach
            </div>
        @endif
        <div class="row">
            <div class="form-group col-md-8">
                <label for="unit_name">Nombre de la unidad</label>
                <input name="unit_name" id="unit_name" class="form-control" maxlength="150" required value="{{ old('unit_name', $militaryUnit->unit_name) }}">
            </div>
            <div class="form-group col-md-4">
                <label for="unit_acronym">Abreviatura</label>
                <input name="unit_acronym" id="unit_acronym" class="form-control" maxlength="10" required value="{{ old('unit_acronym', $militaryUnit->unit_acronym) }}" aria-describedby="acronym-help">
                <small id="acronym-help" class="form-text">Hasta 10 caracteres.</small>
            </div>
        </div>
        <div class="catalog-actions">
            <a href="{{ route('militaryUnits.index') }}" class="btn btn-outline-secondary">Cancelar</a>
            <button type="submit" class="btn btn-primary">{{ $editing ? 'Guardar cambios' : 'Crear unidad militar' }}</button>
        </div>
    </form>
@stop
