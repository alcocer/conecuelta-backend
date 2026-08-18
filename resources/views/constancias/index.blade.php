@extends('layouts.app')

@section('titulo', auth()->user()->rol === 'ALUMNO' ? 'Mis reconocimientos' : 'Reconocimientos')

@section('contenido')
    <div class="barra-acciones">
        <span class="texto-suave">{{ $constancias->count() }} reconocimiento(s) emitidos</span>
        @if (in_array(auth()->user()->rol, ['ADMINISTRADOR', 'DIRECTOR']))
            <a href="{{ route('constancias.create') }}" class="btn">+ Emitir reconocimiento</a>
        @endif
    </div>

    <div class="tabla-wrap">
        <table>
            <thead>
                <tr>
                    @unless (auth()->user()->rol === 'ALUMNO')
                        <th>Alumno</th>
                    @endunless
                    <th>Curso</th>
                    <th>Código</th>
                    <th>Fecha de emisión</th>
                    <th>% Asistencia</th>
                    <th>Acciones</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($constancias as $c)
                    <tr>
                        @unless (auth()->user()->rol === 'ALUMNO')
                            <td>{{ $c->inscripcion->alumno->usuario->nombre }} {{ $c->inscripcion->alumno->usuario->apellido }}</td>
                        @endunless
                        <td>{{ $c->inscripcion->curso->nombre_curso }}</td>
                        <td>{{ $c->codigo_verificacion }}</td>
                        <td>{{ $c->fecha_emision }}</td>
                        <td>{{ $c->porcentaje_asistencia ?? '—' }}%</td>
                        <td class="acciones">
                            <a href="{{ route('constancias.show', $c) }}" class="btn btn--secundario btn--pequeno">Ver / imprimir</a>
                            @if (in_array(auth()->user()->rol, ['ADMINISTRADOR', 'DIRECTOR']))
                                <form method="POST" action="{{ route('constancias.destroy', $c) }}" onsubmit="return confirm('¿Eliminar este reconocimiento?');">
                                    @csrf @method('DELETE')
                                    <button type="submit" class="btn btn--peligro btn--pequeno">Eliminar</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="vacio">No hay reconocimientos emitidos.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
@endsection
