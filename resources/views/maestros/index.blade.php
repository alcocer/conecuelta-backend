@extends('layouts.app')

@section('titulo', 'Maestros')

@section('contenido')
    <div class="barra-acciones">
        <span class="texto-suave">{{ $maestros->count() }} maestro(s)</span>
        @if (in_array(auth()->user()->rol, ['ADMINISTRADOR', 'DIRECTOR']))
            <a href="{{ route('maestros.create') }}" class="btn">+ Nuevo maestro</a>
        @endif
    </div>

    <div class="tabla-wrap">
        <table>
            <thead>
                <tr>
                    <th>Nombre</th>
                    <th>Usuario</th>
                    <th>Especialidad</th>
                    <th>Casa de cultura</th>
                    <th>Contrato</th>
                    <th>Estado</th>
                    <th>Acciones</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($maestros as $maestro)
                    <tr>
                        <td><a href="{{ route('maestros.show', $maestro) }}">{{ $maestro->usuario->nombre }} {{ $maestro->usuario->apellido }}</a></td>
                        <td>{{ $maestro->usuario->usuario_login }}</td>
                        <td>{{ $maestro->especialidad_artistica }}</td>
                        <td>{{ $maestro->casaCultura->nombre }}</td>
                        <td>{{ $maestro->tipo_contrato }}</td>
                        <td><span class="badge badge--{{ $maestro->usuario->estado === 'ACTIVO' ? 'activo' : 'inactivo' }}">{{ $maestro->usuario->estado }}</span></td>
                        <td class="acciones">
                            <a href="{{ route('maestros.show', $maestro) }}" class="btn btn--secundario btn--pequeno">Ver</a>
                            @if (in_array(auth()->user()->rol, ['ADMINISTRADOR', 'DIRECTOR']))
                                <a href="{{ route('maestros.edit', $maestro) }}" class="btn btn--secundario btn--pequeno">Editar</a>
                                <form method="POST" action="{{ route('maestros.destroy', $maestro) }}" onsubmit="return confirm('¿Eliminar este maestro?');">
                                    @csrf @method('DELETE')
                                    <button type="submit" class="btn btn--peligro btn--pequeno">Eliminar</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="vacio">No hay maestros registrados.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
@endsection
