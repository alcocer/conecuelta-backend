@extends('layouts.app')

@section('titulo', 'Nueva inscripción')

@section('contenido')
    <div class="card">
        <form class="form" method="POST" action="{{ route('inscripciones.store') }}">
            @csrf

            <div class="form-grupo">
                <label for="id_alumno">Alumno</label>
                <select id="id_alumno" name="id_alumno" required>
                    <option value="">Seleccione...</option>
                    @foreach ($alumnos as $alumno)
                        <option value="{{ $alumno->id_alumno }}" @selected(old('id_alumno') == $alumno->id_alumno)>{{ $alumno->usuario->nombre }} {{ $alumno->usuario->apellido }}</option>
                    @endforeach
                </select>
            </div>

            <div class="form-grupo">
                <label for="id_curso">Curso / taller</label>
                <select id="id_curso" name="id_curso" required>
                    <option value="">Seleccione...</option>
                    @foreach ($cursos as $curso)
                        <option value="{{ $curso->id_curso }}" @selected(old('id_curso') == $curso->id_curso)>
                            {{ $curso->nombre_curso }} — {{ $curso->casaCultura->nombre }} (${{ number_format($curso->costo_inscripcion, 2) }} MXN)
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="form-fila">
                <div class="form-grupo">
                    <label for="fecha_inscripcion">Fecha de inscripción</label>
                    <input type="date" id="fecha_inscripcion" name="fecha_inscripcion" value="{{ old('fecha_inscripcion', now()->toDateString()) }}" required>
                </div>
                <div class="form-grupo">
                    <label for="direccion_actual">Dirección actual</label>
                    <input type="text" id="direccion_actual" name="direccion_actual" value="{{ old('direccion_actual') }}">
                </div>
            </div>

            <div class="form-grupo">
                <label for="situacion_pago">Situación de pago</label>
                <select id="situacion_pago" name="situacion_pago" required>
                    <option value="PAGO_COMPLETO" @selected(old('situacion_pago') === 'PAGO_COMPLETO')>Pago completo</option>
                    <option value="BECADO" @selected(old('situacion_pago') === 'BECADO')>Becado</option>
                    <option value="DESCUENTO" @selected(old('situacion_pago') === 'DESCUENTO')>Con descuento</option>
                </select>
            </div>

            <button type="submit" class="btn">Registrar inscripción</button>
            <a href="{{ route('inscripciones.index') }}" class="btn btn--secundario">Cancelar</a>
        </form>
    </div>
@endsection
