@extends('layouts.app')

@section('titulo', 'Alumnos')

@section('contenido')
    <div class="barra-acciones">
        <div style="display:flex;gap:14px;align-items:center;flex-wrap:wrap;">
            <span class="texto-suave">{{ $alumnos->count() }} alumno(s)</span>
            <x-filtro-estado :estado="$estado" />
        </div>
        @if (auth()->user()->rol === 'DIRECTOR')
            <a href="{{ route('alumnos.create') }}" class="btn">+ Nuevo alumno</a>
        @endif
    </div>

    <div class="tabla-wrap">
        <table>
            <thead>
                <tr>
                    <th>Nombre</th>
                    <th>CURP</th>
                    <th>Tutor</th>
                    <th>Estado</th>
                    <th>Acciones</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($alumnos as $alumno)
                    <tr>
                        <td><a href="{{ route('alumnos.show', $alumno) }}">{{ $alumno->usuario->nombre }} {{ $alumno->usuario->apellido }}</a></td>
                        <td>{{ $alumno->curp }}</td>
                        <td>{{ $alumno->tutorConParentesco() }}</td>
                        <td><x-estado-persona :estado="$alumno->usuario->estado" /></td>
                        <td class="acciones">
                            <a href="{{ route('alumnos.show', $alumno) }}" class="btn btn--secundario btn--pequeno">Ver</a>
                            @if (auth()->user()->rol === 'DIRECTOR')
                                <a href="{{ route('alumnos.edit', $alumno) }}" class="btn btn--secundario btn--pequeno">Editar</a>
                            @endif
                            <x-acciones-persona :modelo="$alumno" />
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="vacio">No hay alumnos para mostrar.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
@endsection
