@extends('layouts.app')

@section('titulo', $casaCultura->nombre)

@section('contenido')
    <div class="card">
        <h2 class="card__titulo">Datos generales</h2>
        <p><strong>Municipio:</strong> {{ $casaCultura->municipio ?: '—' }}</p>
        <p><strong>Dirección:</strong> {{ $casaCultura->direccion ?: '—' }}</p>
        <p><strong>Teléfono:</strong> {{ $casaCultura->telefono ?: '—' }}</p>
        <p><strong>Director:</strong>
            {{ $casaCultura->director?->usuario ? $casaCultura->director->usuario->nombre.' '.$casaCultura->director->usuario->apellido : 'Sin asignar' }}
        </p>
    </div>

    <div class="card">
        <h2 class="card__titulo">Cursos de esta casa</h2>
        <div class="tabla-wrap">
            <table>
                <thead><tr><th>Curso</th><th>Disciplina</th><th>Período</th><th>Estado</th></tr></thead>
                <tbody>
                    @forelse ($cursos as $curso)
                        <tr>
                            <td><a href="{{ route('cursos.show', $curso) }}">{{ $curso->nombre_curso }}</a></td>
                            <td>{{ $curso->disciplina_artistica }}</td>
                            <td>{{ $curso->periodo }}</td>
                            <td><span class="badge badge--{{ $curso->estado === 'ACTIVO' ? 'activo' : ($curso->estado === 'CANCELADO' ? 'error' : 'inactivo') }}">{{ $curso->estado }}</span></td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="vacio">Sin cursos registrados.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <a href="{{ route('casas.index') }}" class="btn btn--secundario">&larr; Volver</a>
@endsection
