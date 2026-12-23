@extends('layouts.app')

@section('titulo', 'Administradores')

@section('contenido')
    <div class="barra-acciones">
        <span class="texto-suave">{{ $administradores->count() }} administrador(es)</span>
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
                        <td>{{ $a->usuario->nombre }} {{ $a->usuario->apellido }}</td>
                        <td>{{ $a->usuario->usuario_login }}</td>
                        <td>{{ $a->numero_empleado ?: '—' }}</td>
                        <td>{{ $a->area ?: '—' }}</td>
                        <td>{{ $a->usuario->correo_electronico ?: '—' }}</td>
                        <td>{{ $a->es_general ? 'Administrador general' : 'Por áreas' }}</td>
                        <td><span class="badge badge--{{ $a->usuario->estado === 'ACTIVO' ? 'activo' : 'inactivo' }}">{{ $a->usuario->estado }}</span></td>
                        <td class="acciones">
                            <a href="{{ route('administradores.edit', $a) }}" class="btn btn--secundario btn--pequeno">Editar</a>
                            @if ($a->id_administrador !== auth()->user()->id_usuario && ! $a->es_general)
                                <form method="POST" action="{{ route('administradores.destroy', $a) }}" onsubmit="return confirm('¿Eliminar este administrador?');">
                                    @csrf @method('DELETE')
                                    <button type="submit" class="btn btn--peligro btn--pequeno">Eliminar</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="vacio">No hay administradores registrados.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
@endsection
