@extends('layouts.app')

@section('titulo', auth()->user()->rol === 'ALUMNO' ? 'Mis inscripciones' : 'Inscripciones')

@section('contenido')
    <div class="barra-acciones">
        <form method="GET" class="filtros">
            <div class="form-grupo" style="margin-bottom:0;">
                <label for="estado">Estado</label>
                <select name="estado" id="estado" onchange="this.form.submit()">
                    <option value="">Todos</option>
                    @foreach (['ACTIVA', 'RETIRADA', 'COMPLETADA'] as $e)
                        <option value="{{ $e }}" @selected(request('estado') === $e)>{{ $e }}</option>
                    @endforeach
                </select>
            </div>
        </form>

        @if (auth()->user()->rol === 'DIRECTOR')
            <a href="{{ route('inscripciones.create') }}" class="btn">+ Nueva inscripción</a>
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
                    <th>Casa de cultura</th>
                    <th>Fecha</th>
                    <th>Costo acordado</th>
                    <th>Pago</th>
                    <th>Situación de pago</th>
                    <th>Estado</th>
                    <th>Acciones</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($inscripciones as $i)
                    <tr>
                        @unless (auth()->user()->rol === 'ALUMNO')
                            <td>{{ $i->alumno->usuario->nombre }} {{ $i->alumno->usuario->apellido }}</td>
                        @endunless
                        <td>{{ $i->curso->nombre_curso }}</td>
                        <td>{{ $i->curso->casaCultura->nombre ?? '—' }}</td>
                        <td>{{ $i->fecha_inscripcion }}</td>
                        <td>${{ number_format($i->costo_acordado, 2) }}</td>
                        <td><span class="badge badge--{{ $i->estaPagada() ? 'activo' : 'advertencia' }}">{{ $i->estaPagada() ? 'Pagada' : 'Sin pagar' }}</span></td>
                        <td><span class="badge badge--{{ $i->situacion_pago === 'BECADO' ? 'advertencia' : ($i->situacion_pago === 'DESCUENTO' ? 'inactivo' : 'activo') }}">{{ str_replace('_', ' ', $i->situacion_pago) }}</span></td>
                        <td><span class="badge badge--{{ $i->estado === 'COMPLETADA' ? 'activo' : ($i->estado === 'RETIRADA' ? 'error' : 'advertencia') }}">{{ $i->estado }}</span></td>
                        <td class="acciones">
                            <a href="{{ route('inscripciones.show', $i) }}" class="btn btn--secundario btn--pequeno">Ver</a>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="9" class="vacio">No hay inscripciones para mostrar.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
@endsection
