@extends('layouts.app')

@section('titulo', 'Directores')

@section('contenido')
    <div class="barra-acciones">
        <div style="display:flex;gap:14px;align-items:center;flex-wrap:wrap;">
            <span class="texto-suave">{{ $directores->count() }} director(es)</span>
            <x-filtro-estado :estado="$estado" />
        </div>
        <div style="display:flex;gap:10px;">
            @if (auth()->user()->tieneArea('modificaciones'))
                <a href="{{ route('modificaciones.index') }}" class="btn btn--secundario">Historial de cambios</a>
            @endif
            <a href="{{ route('directores.create') }}" class="btn">+ Nuevo director</a>
        </div>
    </div>

    <div class="tabla-wrap">
        <table>
            <thead><tr><th>Nombre</th><th>Usuario</th><th>Número de empleado</th><th>Área</th><th>Casa de cultura</th><th>Nombramiento</th><th>Estado</th><th>Acciones</th></tr></thead>
            <tbody>
                @forelse ($directores as $d)
                    <tr>
                        <td><a href="{{ route('directores.show', $d) }}">{{ $d->usuario->nombre }} {{ $d->usuario->apellido }}</a></td>
                        <td>{{ $d->usuario->usuario_login }}</td>
                        <td>{{ $d->numero_empleado ?: '—' }}</td>
                        <td>{{ $d->area ?: '—' }}</td>
                        <td>{{ $d->casaCultura->nombre }}</td>
                        <td>{{ $d->numero_nombramiento ?: '—' }}</td>
                        <td><x-estado-persona :estado="$d->usuario->estado" /></td>
                        <td class="acciones">
                            <a href="{{ route('directores.show', $d) }}" class="btn btn--secundario btn--pequeno">Ver</a>
                            <a href="{{ route('directores.edit', $d) }}" class="btn btn--secundario btn--pequeno">Editar</a>
                            <x-acciones-persona :modelo="$d" />
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="vacio">No hay directores para mostrar.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
@endsection
