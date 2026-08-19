@extends('layouts.app')

@section('titulo', $alumno->usuario->nombre.' '.$alumno->usuario->apellido)

@section('contenido')
    <div class="card">
        <h2 class="card__titulo">Datos del alumno</h2>
        <p><strong>CURP:</strong> {{ $alumno->curp ?: '—' }}</p>
        <p><strong>Escolaridad:</strong> {{ $alumno->escolaridad ?: '—' }}</p>
        <p><strong>Dirección:</strong> {{ $alumno->usuario->direccion ?: '—' }}</p>
        <p><strong>Teléfonos:</strong> {{ $alumno->telefono_1 ?: '—' }} {{ $alumno->telefono_2 ? ' / '.$alumno->telefono_2 : '' }}</p>
        <p><strong>En caso de emergencia llamar a:</strong> {{ $alumno->telefono_emergencia ?: '—' }}</p>
        <p><strong>Grupo indígena:</strong> {{ $alumno->grupo_indigena }}</p>
        <p><strong>Enfermedad / alergia:</strong>
            @if ($alumno->padece_enfermedad)
                <span class="badge badge--advertencia">Sí — {{ $alumno->descripcion_enfermedad_alergia }}</span>
            @else
                <span class="badge badge--activo">Ninguna reportada</span>
            @endif
        </p>
        <p><strong>Padre/madre/tutor:</strong> {{ $alumno->nombre_padre_madre_tutor ?: '—' }} ({{ $alumno->parentesco_tutor ?: '—' }})</p>
    </div>

    <div class="card">
        <h2 class="card__titulo">Inscripciones</h2>
        <div class="tabla-wrap">
            <table>
                <thead><tr><th>Curso</th><th>Folio</th><th>Fecha</th><th>Estado</th></tr></thead>
                <tbody>
                    @forelse ($alumno->inscripciones as $i)
                        <tr>
                            <td><a href="{{ route('inscripciones.show', $i) }}">{{ $i->curso->nombre_curso }}</a></td>
                            <td>{{ $i->numero_folio }}</td>
                            <td>{{ $i->fecha_inscripcion }}</td>
                            <td><span class="badge badge--{{ $i->estado === 'COMPLETADA' ? 'activo' : ($i->estado === 'RETIRADA' ? 'error' : 'advertencia') }}">{{ $i->estado }}</span></td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="vacio">Sin inscripciones.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <a href="{{ route('alumnos.index') }}" class="btn btn--secundario">&larr; Volver</a>
@endsection
