@extends('layouts.app')

@section('titulo', $casaCultura->exists ? 'Editar casa de cultura' : 'Nueva casa de cultura')

@section('contenido')
    <div class="card">
        <form class="form" method="POST" action="{{ $casaCultura->exists ? route('casas.update', $casaCultura) : route('casas.store') }}">
            @csrf
            @if ($casaCultura->exists) @method('PUT') @endif

            <div class="form-grupo">
                <label for="nombre">Nombre</label>
                <input type="text" id="nombre" name="nombre" value="{{ old('nombre', $casaCultura->nombre) }}" required>
            </div>

            <div class="form-grupo">
                <label for="municipio">Municipio</label>
                <input type="text" id="municipio" name="municipio" value="{{ old('municipio', $casaCultura->municipio) }}">
            </div>

            <div class="form-grupo">
                <label for="direccion">Dirección</label>
                <input type="text" id="direccion" name="direccion" value="{{ old('direccion', $casaCultura->direccion) }}">
            </div>

            <div class="form-fila">
                <div class="form-grupo">
                    <label for="telefono">Teléfono</label>
                    <input type="text" id="telefono" name="telefono" value="{{ old('telefono', $casaCultura->telefono) }}">
                </div>
                <div class="form-grupo">
                    <label for="fecha_fundacion">Fecha de fundación</label>
                    <input type="date" id="fecha_fundacion" name="fecha_fundacion" value="{{ old('fecha_fundacion', optional($casaCultura->fecha_fundacion)->format('Y-m-d')) }}">
                </div>
            </div>

            <button type="submit" class="btn">Guardar</button>
            <a href="{{ route('casas.index') }}" class="btn btn--secundario">Cancelar</a>
        </form>
    </div>
@endsection
