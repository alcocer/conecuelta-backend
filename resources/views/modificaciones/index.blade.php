@extends('layouts.app')

@section('titulo', 'Historial de modificaciones')

@section('contenido')
    <div class="card">
        <form class="form" method="GET" action="{{ route('modificaciones.index') }}" style="display:flex;gap:10px;align-items:flex-end;flex-wrap:wrap;">
            <div class="form-grupo" style="margin:0;min-width:220px;">
                <label for="id_usuario">Administrador o director</label>
                <select id="id_usuario" name="id_usuario" onchange="this.form.submit()">
                    <option value="">Todos</option>
                    @foreach ($usuarios as $u)
                        <option value="{{ $u->id_usuario }}" @selected(request('id_usuario') == $u->id_usuario)>{{ $u->nombre }} {{ $u->apellido }} ({{ $u->rol }})</option>
                    @endforeach
                </select>
            </div>
            <div class="form-grupo" style="margin:0;min-width:180px;">
                <label for="entidad">Tipo de registro</label>
                <select id="entidad" name="entidad" onchange="this.form.submit()">
                    <option value="">Todos</option>
                    @foreach ($entidades as $e)
                        <option value="{{ $e }}" @selected(request('entidad') === $e)>{{ $e }}</option>
                    @endforeach
                </select>
            </div>
            <noscript><button type="submit" class="btn btn--secundario">Filtrar</button></noscript>
            @if (request('id_usuario') || request('entidad'))
                <a href="{{ route('modificaciones.index') }}" class="btn btn--secundario">Quitar filtros</a>
            @endif
        </form>
    </div>

    <div class="card">
        <h2 class="card__titulo">Historial de modificaciones</h2>
        <p class="texto-suave">Registro de todas las altas, ediciones y bajas realizadas por administradores y directores: quién lo hizo, qué hizo y cuándo.</p>
        <div class="tabla-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Quién</th>
                        <th>Rol</th>
                        <th>Acción</th>
                        <th>Tipo</th>
                        <th>Descripción</th>
                        <th>Fecha</th>
                        <th>Hora</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($modificaciones as $m)
                        <tr>
                            <td>{{ $m->usuario->nombre ?? '—' }} {{ $m->usuario->apellido ?? '' }}</td>
                            <td>{{ $m->usuario->rol ?? '—' }}</td>
                            <td>
                                <span class="badge badge--{{ $m->accion === 'CREAR' ? 'activo' : ($m->accion === 'ELIMINAR' ? 'error' : 'advertencia') }}">{{ $m->accion }}</span>
                            </td>
                            <td>{{ $m->entidad }}</td>
                            <td>{{ $m->descripcion }}</td>
                            <td>{{ $m->fecha_hora->format('d/m/Y') }}</td>
                            <td>{{ $m->fecha_hora->format('H:i:s') }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="vacio">No hay modificaciones registradas.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="paginacion">
            {{ $modificaciones->links() }}
        </div>
    </div>
@endsection
