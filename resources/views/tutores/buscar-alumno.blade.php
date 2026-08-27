@extends('layouts.app')

@section('titulo', 'Buscar alumno')

@section('contenido')
    <div class="card">
        <form class="form" method="GET" action="{{ route('tutores.buscarAlumno') }}" style="display:flex;gap:10px;align-items:flex-end;flex-wrap:wrap;">
            <div class="form-grupo" style="margin:0;flex:1;min-width:240px;">
                <label for="q">Nombre, apellido o CURP del alumno</label>
                <input type="text" id="q" name="q" value="{{ $termino }}" placeholder="Ej. Sofía Ramírez o RACS120310MCSMRF01" autofocus>
            </div>
            <button type="submit" class="btn">Buscar</button>
            <a href="{{ route('tutores.index') }}" class="btn btn--secundario">Volver a tutores</a>
        </form>
    </div>

    @if ($termino)
        <div class="card">
            <h2 class="card__titulo">Resultados</h2>
            <div class="tabla-wrap">
                <table>
                    <thead><tr><th>Alumno</th><th>CURP</th><th>Tutor asignado</th><th>Acciones</th></tr></thead>
                    <tbody>
                        @forelse ($alumnos as $a)
                            <tr>
                                <td>{{ $a->usuario->nombre }} {{ $a->usuario->apellido_paterno }} {{ $a->usuario->apellido_materno }}</td>
                                <td>{{ $a->curp }}</td>
                                <td>{{ $a->tutor->nombre }} {{ $a->tutor->apellido_paterno }} {{ $a->tutor->apellido_materno }}</td>
                                <td class="acciones">
                                    <a href="{{ route('alumnos.show', $a) }}" class="btn btn--secundario btn--pequeno">Ver alumno</a>
                                    <a href="{{ route('tutores.show', $a->tutor) }}" class="btn btn--secundario btn--pequeno">Ver tutor</a>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="vacio">No se encontraron alumnos con ese criterio.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    @endif
@endsection
