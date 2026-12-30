@extends('layouts.app')

@section('titulo', 'Reconocimientos')

@section('contenido')
    <div class="barra-acciones">
        <span class="texto-suave">{{ $constancias->count() }} reconocimiento(s) emitidos</span>
        @if (auth()->user()->rol === 'DIRECTOR')
            <a href="{{ route('constancias.create') }}" class="btn">+ Emitir reconocimiento</a>
        @endif
    </div>

    <div class="tabla-wrap">
        <table>
            <thead>
                <tr>
                    <th>Alumno</th>
                    <th>Curso</th>
                    <th>Fecha de emisión</th>
                    <th>Acciones</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($constancias as $c)
                    <tr>
                        <td>{{ $c->inscripcion->alumno->usuario->nombre }} {{ $c->inscripcion->alumno->usuario->apellido }}</td>
                        <td>{{ $c->inscripcion->curso->nombre_curso }}</td>
                        <td>{{ $c->fecha_emision }}</td>
                        <td class="acciones">
                            <a href="{{ route('constancias.show', $c) }}" class="btn btn--secundario btn--pequeno">Ver / imprimir</a>
                            @if (auth()->user()->rol === 'DIRECTOR')
                                <form method="POST" action="{{ route('constancias.destroy', $c) }}" onsubmit="return confirm('¿Eliminar este reconocimiento?');">
                                    @csrf @method('DELETE')
                                    <button type="submit" class="btn btn--peligro btn--pequeno">Eliminar</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="vacio">No hay reconocimientos emitidos.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
@endsection
