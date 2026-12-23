@extends('layouts.app')

@section('titulo', 'Directores')

@section('contenido')
    <div class="barra-acciones">
        <span class="texto-suave">{{ $directores->count() }} director(es)</span>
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
                        <td>{{ $d->usuario->nombre }} {{ $d->usuario->apellido }}</td>
                        <td>{{ $d->usuario->usuario_login }}</td>
                        <td>{{ $d->numero_empleado ?: '—' }}</td>
                        <td>{{ $d->area ?: '—' }}</td>
                        <td>{{ $d->casaCultura->nombre }}</td>
                        <td>{{ $d->numero_nombramiento ?: '—' }}</td>
                        <td><span class="badge badge--{{ $d->usuario->estado === 'ACTIVO' ? 'activo' : 'inactivo' }}">{{ $d->usuario->estado }}</span></td>
                        <td class="acciones">
                            <a href="{{ route('directores.edit', $d) }}" class="btn btn--secundario btn--pequeno">Editar</a>
                            <form method="POST" action="{{ route('directores.destroy', $d) }}" onsubmit="return confirm('¿Eliminar este director?');">
                                @csrf @method('DELETE')
                                <button type="submit" class="btn btn--peligro btn--pequeno">Eliminar</button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="vacio">No hay directores registrados.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
@endsection
