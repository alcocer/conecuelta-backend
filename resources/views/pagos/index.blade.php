@extends('layouts.app')

@section('titulo', auth()->user()->rol === 'ALUMNO' ? 'Mis pagos' : 'Pagos')

@section('contenido')
    <div class="barra-acciones no-imprimir">
        <span class="texto-suave">{{ $pagos->count() }} pago(s) — total ${{ number_format($pagos->sum('monto'), 2) }} MXN</span>
        <div style="display:flex;gap:10px;">
            <button type="button" class="btn btn--secundario" onclick="window.print()">Imprimir pagos</button>
            @if (in_array(auth()->user()->rol, ['ADMINISTRADOR', 'DIRECTOR']))
                <a href="{{ route('pagos.create') }}" class="btn">+ Registrar pago</a>
            @endif
        </div>
    </div>

    <div class="solo-imprimir encabezado-impresion">
        <img src="{{ asset('images/logo-coneculta.png') }}" alt="CONECULTA">
        <h1>{{ auth()->user()->rol === 'ALUMNO' ? 'Mis pagos' : 'Pagos' }}</h1>
        <p>{{ $pagos->count() }} pago(s) — total ${{ number_format($pagos->sum('monto'), 2) }} MXN</p>
        <p>Generado el {{ now()->format('d/m/Y H:i') }}</p>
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
                    <th>Método</th>
                    @if (in_array(auth()->user()->rol, ['ADMINISTRADOR', 'DIRECTOR']))
                        <th class="no-imprimir">Acciones</th>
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
                        <td>{{ $p->metodo_pago }}</td>
                        @if (in_array(auth()->user()->rol, ['ADMINISTRADOR', 'DIRECTOR']))
                            <td class="no-imprimir">
                                <form method="POST" action="{{ route('pagos.destroy', $p) }}" onsubmit="return confirm('¿Eliminar este pago?');">
                                    @csrf @method('DELETE')
                                    <button type="submit" class="btn btn--peligro btn--pequeno">Eliminar</button>
                                </form>
                            </td>
                        @endif
                    </tr>
                @empty
                    <tr><td colspan="5" class="vacio">No hay pagos para mostrar.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
@endsection
