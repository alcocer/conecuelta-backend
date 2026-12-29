@extends('layouts.app')

@section('titulo', $curso->nombre_curso)

@section('contenido')
    <div class="card">
        <h2 class="card__titulo">Datos del curso</h2>
        <p><strong>Disciplina:</strong> {{ $curso->disciplina_artistica ?: '—' }}</p>
        <p><strong>Casa de cultura:</strong> {{ $curso->casaCultura->nombre }}</p>
        <p><strong>Instructor:</strong> {{ $curso->maestro?->usuario ? $curso->maestro->usuario->nombre.' '.$curso->maestro->usuario->apellido : '—' }}</p>
        <p><strong>Período:</strong> {{ $curso->periodo }}</p>
        <p><strong>Días / horario:</strong> {{ $curso->dias_texto ?: '—' }} {{ $curso->hora_inicio ? '· '.$curso->hora_inicio.' a '.$curso->hora_fin : '' }}</p>
        <p><strong>Inscritos / cupo:</strong> {{ $curso->inscritos_activos }} / {{ $curso->cupo_maximo ?: 'sin límite' }}
            <span class="texto-suave" style="font-size:13px;">(solo cuentan las inscripciones activas)</span></p>
        <p><strong>Carta compromiso:</strong>
            @if ($curso->tiene_carta_compromiso)
                <a href="{{ route('cursos.carta', $curso) }}" target="_blank">Descargar</a>
            @else
                <span class="texto-suave">No cargada</span>
            @endif
        </p>
        <p><strong>Costo de inscripción:</strong> ${{ number_format($curso->costo_inscripcion, 2) }} MXN</p>
        <p><strong>Estado:</strong> <span class="badge badge--{{ $curso->estado === 'ACTIVO' ? 'activo' : ($curso->estado === 'CANCELADO' ? 'error' : 'inactivo') }}">{{ $curso->estado }}</span></p>
    </div>

    @if (in_array(auth()->user()->rol, ['ADMINISTRADOR', 'DIRECTOR', 'MAESTRO']))
        <div class="card">
            <h2 class="card__titulo">Alumnos inscritos ({{ $curso->inscripciones->count() }})</h2>
            <div class="tabla-wrap">
                <table>
                    <thead><tr><th>Alumno</th><th>Folio</th><th>Fecha de inscripción</th><th>Estado</th><th>Situación de pago</th><th>Pagado</th></tr></thead>
                    <tbody>
                        @forelse ($curso->inscripciones as $i)
                            <tr>
                                <td><a href="{{ route('inscripciones.show', $i) }}">{{ $i->alumno->usuario->nombre }} {{ $i->alumno->usuario->apellido }}</a></td>
                                <td>{{ $i->numero_folio }}</td>
                                <td>{{ $i->fecha_inscripcion }}</td>
                                <td><span class="badge badge--{{ $i->estado === 'COMPLETADA' ? 'activo' : ($i->estado === 'RETIRADA' ? 'error' : 'advertencia') }}">{{ $i->estado }}</span></td>
                                <td><span class="badge badge--{{ $i->situacion_pago === 'BECADO' ? 'advertencia' : ($i->situacion_pago === 'DESCUENTO' ? 'inactivo' : 'activo') }}">{{ str_replace('_', ' ', $i->situacion_pago) }}</span></td>
                                <td>${{ number_format($i->monto_pagado, 2) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="vacio">Aún no hay alumnos inscritos.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    <a href="{{ route('cursos.index') }}" class="btn btn--secundario">&larr; Volver</a>
@endsection
