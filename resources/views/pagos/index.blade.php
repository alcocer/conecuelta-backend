@extends('layouts.app')

@section('titulo', auth()->user()->rol === 'ALUMNO' ? 'Mis pagos' : 'Pagos')

@section('contenido')
    <div class="barra-acciones">
        <span class="texto-suave">{{ $pagos->count() }} pago(s) — total ${{ number_format($pagos->sum('monto'), 2) }} MXN</span>
        @if (in_array(auth()->user()->rol, ['ADMINISTRADOR', 'DIRECTOR']))
            <a href="{{ route('pagos.create') }}" class="btn">+ Registrar pago</a>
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
                    <th>Fecha</th>
                    <th>Monto</th>
                    <th>Método</th>
                    <th>Recibo</th>
                    @if (in_array(auth()->user()->rol, ['ADMINISTRADOR', 'DIRECTOR']))
                        <th>Acciones</th>
                    @endif
                </tr>
            </thead>
            <tbody>
                @forelse ($pagos as $p)
                    <tr>
                        @unless (auth()->user()->rol === 'ALUMNO')
                            <td>{{ $p->inscripcion->alumno->usuario->nombre }} {{ $p->inscripcion->alumno->usuario->apellido }}</td>
                        @endunless
                        <td><a href="{{ route('inscripciones.show', $p->inscripcion) }}">{{ $p->inscripcion->curso->nombre_curso }}</a></td>
                        <td>{{ $p->fecha_pago }}</td>
                        <td>${{ number_format($p->monto, 2) }}</td>
                        <td>{{ $p->metodo_pago }}</td>
                        <td>{{ $p->numero_recibo }}</td>
                        @if (in_array(auth()->user()->rol, ['ADMINISTRADOR', 'DIRECTOR']))
                            <td>
                                <form method="POST" action="{{ route('pagos.destroy', $p) }}" onsubmit="return confirm('¿Eliminar este pago?');">
                                    @csrf @method('DELETE')
                                    <button type="submit" class="btn btn--peligro btn--pequeno">Eliminar</button>
                                </form>
                            </td>
                        @endif
                    </tr>
                @empty
                    <tr><td colspan="7" class="vacio">No hay pagos para mostrar.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
@endsection
