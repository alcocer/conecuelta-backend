@extends('layouts.app')

@section('titulo', 'Maestros')

@section('contenido')
    <div class="barra-acciones">
        <div style="display:flex;gap:14px;align-items:center;flex-wrap:wrap;">
            <span class="texto-suave">{{ $maestros->count() }} maestro(s)</span>
            <x-filtro-estado :estado="$estado" />
        </div>
        @if (auth()->user()->rol === 'DIRECTOR')
            <a href="{{ route('maestros.create') }}" class="btn">+ Nuevo maestro</a>
        @endif
    </div>

    <div class="tabla-wrap">
        <table>
            <thead>
                <tr>
                    <th>Nombre</th>
                    <th>Usuario</th>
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
                        <td>{{ $maestro->casaCultura->nombre }}</td>
                        <td>{{ str_replace('_', ' ', $maestro->tipo_contrato) }}</td>
                        <td><x-estado-persona :estado="$maestro->usuario->estado" /></td>
                        <td class="acciones">
                            <a href="{{ route('maestros.show', $maestro) }}" class="btn btn--secundario btn--pequeno">Ver</a>
                            @if (auth()->user()->rol === 'DIRECTOR')
                                <a href="{{ route('maestros.edit', $maestro) }}" class="btn btn--secundario btn--pequeno">Editar</a>
                            @endif
                            <x-acciones-persona :modelo="$maestro" />
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="vacio">No hay maestros para mostrar.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
@endsection
