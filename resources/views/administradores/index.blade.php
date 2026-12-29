@extends('layouts.app')

@section('titulo', 'Administradores')

@section('contenido')
    <div class="barra-acciones">
        <div style="display:flex;gap:14px;align-items:center;flex-wrap:wrap;">
            <span class="texto-suave">{{ $administradores->count() }} administrador(es)</span>
            <x-filtro-estado :estado="$estado" />
        </div>
        <div style="display:flex;gap:10px;">
            <a href="{{ route('modificaciones.index') }}" class="btn btn--secundario">Historial de cambios</a>
            <a href="{{ route('administradores.create') }}" class="btn">+ Nuevo administrador</a>
        </div>
    </div>

    <div class="tabla-wrap">
        <table>
            <thead><tr><th>Nombre</th><th>Usuario</th><th>Número de empleado</th><th>Área</th><th>Correo</th><th>Acceso</th><th>Estado</th><th>Acciones</th></tr></thead>
            <tbody>
                @forelse ($administradores as $a)
                    <tr>
                        <td><a href="{{ route('administradores.show', $a) }}">{{ $a->usuario->nombre }} {{ $a->usuario->apellido }}</a></td>
                        <td>{{ $a->usuario->usuario_login }}</td>
                        <td>{{ $a->numero_empleado ?: '—' }}</td>
                        <td>{{ $a->area ?: '—' }}</td>
                        <td>{{ $a->usuario->correo_electronico ?: '—' }}</td>
                        <td>{{ $a->es_general ? 'Administrador general' : 'Por áreas' }}</td>
                        <td><x-estado-persona :estado="$a->usuario->estado" /></td>
                        <td class="acciones">
                            <a href="{{ route('administradores.show', $a) }}" class="btn btn--secundario btn--pequeno">Ver</a>
                            <a href="{{ route('administradores.edit', $a) }}" class="btn btn--secundario btn--pequeno">Editar</a>
                            <x-acciones-persona :modelo="$a" />
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="vacio">No hay administradores para mostrar.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
@endsection
