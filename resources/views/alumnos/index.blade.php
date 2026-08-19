@extends('layouts.app')

@section('titulo', 'Alumnos')

@section('contenido')
    <div class="barra-acciones">
        <span class="texto-suave">{{ $alumnos->count() }} alumno(s)</span>
        @if (in_array(auth()->user()->rol, ['ADMINISTRADOR', 'DIRECTOR']))
            <a href="{{ route('alumnos.create') }}" class="btn">+ Nuevo alumno</a>
        @endif
    </div>

    <div class="tabla-wrap">
        <table>
            <thead>
                <tr>
                    <th>Nombre</th>
                    <th>CURP</th>
                    <th>Escolaridad</th>
                    <th>Tutor</th>
                    <th>Grupo indígena</th>
                    <th>Estado</th>
                    <th>Acciones</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($alumnos as $alumno)
                    <tr>
                        <td><a href="{{ route('alumnos.show', $alumno) }}">{{ $alumno->usuario->nombre }} {{ $alumno->usuario->apellido }}</a></td>
                        <td>{{ $alumno->curp }}</td>
                        <td>{{ $alumno->escolaridad }}</td>
                        <td>{{ $alumno->nombre_padre_madre_tutor ?: '—' }}</td>
                        <td>{{ $alumno->grupo_indigena }}</td>
                        <td><span class="badge badge--{{ $alumno->usuario->estado === 'ACTIVO' ? 'activo' : 'inactivo' }}">{{ $alumno->usuario->estado }}</span></td>
                        <td class="acciones">
                            <a href="{{ route('alumnos.show', $alumno) }}" class="btn btn--secundario btn--pequeno">Ver</a>
                            @if (in_array(auth()->user()->rol, ['ADMINISTRADOR', 'DIRECTOR']))
                                <a href="{{ route('alumnos.edit', $alumno) }}" class="btn btn--secundario btn--pequeno">Editar</a>
                                <form method="POST" action="{{ route('alumnos.destroy', $alumno) }}" onsubmit="return confirm('¿Eliminar este alumno?');">
                                    @csrf @method('DELETE')
                                    <button type="submit" class="btn btn--peligro btn--pequeno">Eliminar</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="vacio">No hay alumnos para mostrar.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
@endsection
