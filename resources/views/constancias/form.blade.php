@extends('layouts.app')

@section('titulo', 'Emitir reconocimiento')

@section('contenido')
    <div class="card">
        <form class="form" method="POST" action="{{ route('constancias.store') }}">
            @csrf

            <div class="form-grupo">
                <label for="id_inscripcion">Inscripción (sin reconocimiento previo)</label>
                <select id="id_inscripcion" name="id_inscripcion" required>
                    <option value="">Seleccione...</option>
                    @foreach ($inscripciones as $i)
                        <option value="{{ $i->id_inscripcion }}" @selected($seleccionada == $i->id_inscripcion)>
                            {{ $i->numero_folio }} — {{ $i->alumno->usuario->nombre }} {{ $i->alumno->usuario->apellido }} ({{ $i->curso->nombre_curso }})
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="form-grupo">
                <label for="fecha_emision">Fecha de emisión</label>
                <input type="date" id="fecha_emision" name="fecha_emision" value="{{ old('fecha_emision', now()->toDateString()) }}" required>
            </div>

            <p class="ayuda texto-suave">El código de verificación y el porcentaje de asistencia se calculan automáticamente.</p>

            <button type="submit" class="btn">Emitir reconocimiento</button>
            <a href="{{ route('constancias.index') }}" class="btn btn--secundario">Cancelar</a>
        </form>
    </div>
@endsection
