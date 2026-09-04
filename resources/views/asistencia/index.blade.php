@extends('layouts.app')

@section('titulo', 'Asistencia')

@section('contenido')
    <div class="card">
        <div class="barra-acciones">
            <h2 class="card__titulo" style="margin:0;">
                @if ($maestroFiltro)
                    Cursos de {{ $maestroFiltro->usuario->nombre }} {{ $maestroFiltro->usuario->apellido }}
                @else
                    Cursos
                @endif
            </h2>
            <div style="display:flex;gap:10px;">
                @if ($maestroFiltro)
                    <a href="{{ route('asistencia.index') }}" class="btn btn--secundario">Quitar filtro</a>
                @endif
                <a href="{{ route('asistencia.tomar') }}" class="btn">Tomar asistencia</a>
            </div>
        </div>
        <div class="tabla-wrap">
            <table>
                <thead><tr><th>Curso</th><th>Maestro</th><th>Casa de cultura</th><th>Acciones</th></tr></thead>
                <tbody>
                    @forelse ($cursos as $c)
                        <tr>
                            <td>{{ $c->nombre_curso }}</td>
                            <td>
                                @if ($c->maestro?->usuario)
                                    <a href="{{ route('asistencia.index', ['id_maestro' => $c->id_maestro]) }}">{{ $c->maestro->usuario->nombre }} {{ $c->maestro->usuario->apellido }}</a>
                                @else
                                    —
                                @endif
                            </td>
                            <td>{{ $c->casaCultura->nombre }}</td>
                            <td class="acciones">
                                <a href="{{ route('asistencia.pdf', ['id_curso' => $c->id_curso]) }}" target="_blank" class="btn btn--secundario btn--pequeno">Lista de asistencia</a>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="vacio">No hay cursos para mostrar.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    @if ($cursoSeleccionado)
        <div class="card">
            <div class="barra-acciones">
                <h2 class="card__titulo" style="margin:0;">Historial — {{ $cursoSeleccionado->nombre_curso }}</h2>
                <a href="{{ route('asistencia.pdf', ['id_curso' => $cursoSeleccionado->id_curso]) }}" target="_blank" class="btn btn--secundario">Lista de asistencia</a>
            </div>
            <div class="tabla-wrap">
                <table>
                    <thead><tr><th>Alumno</th><th>Fecha</th><th>Presente</th></tr></thead>
                    <tbody>
                        @forelse ($registros as $r)
                            <tr>
                                <td>{{ $r->inscripcion->alumno->usuario->nombre }} {{ $r->inscripcion->alumno->usuario->apellido }}</td>
                                <td>{{ $r->fecha_clase }}</td>
                                <td><span class="badge badge--{{ $r->presente ? 'activo' : 'error' }}">{{ $r->presente ? 'Presente' : 'Ausente' }}</span></td>
                            </tr>
                        @empty
                            <tr><td colspan="3" class="vacio">Sin registros de asistencia para este curso.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    @endif
@endsection
