@extends('layouts.app')

@section('titulo', 'Historial de cambios')

@section('contenido')
    <div class="card no-imprimir">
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
            <a href="{{ request()->fullUrlWithQuery(['imprimir' => 1]) }}" target="_blank" class="btn">Imprimir</a>
        </form>
    </div>

    <div class="solo-imprimir encabezado-impresion">
        <img src="{{ asset('images/logo-coneculta.png') }}" alt="CONECULTA">
        <h1>Historial de cambios</h1>
        <p>
            @if (request('id_usuario'))
                Administrador/director: {{ $usuarios->firstWhere('id_usuario', request('id_usuario'))?->nombre }} {{ $usuarios->firstWhere('id_usuario', request('id_usuario'))?->apellido }} —
            @endif
            @if (request('entidad'))
                Tipo: {{ request('entidad') }} —
            @endif
            Generado el {{ now()->format('d/m/Y H:i') }}
        </p>
    </div>

    <div class="card">
        <h2 class="card__titulo no-imprimir">Historial de cambios</h2>
        <p class="texto-suave no-imprimir">Registro de todas las altas, ediciones y bajas realizadas por administradores y directores: quién lo hizo, qué hizo y cuándo.</p>
        <div class="tabla-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Quién</th>
                        <th>Acción</th>
                        <th>Descripción</th>
                        <th>Fecha</th>
                        <th>Hora</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($modificaciones as $m)
                        <tr>
                            <td style="white-space:nowrap;">{{ $m->usuario->nombre ?? '—' }} {{ $m->usuario->apellido ?? '' }}</td>
                            <td style="white-space:nowrap;">
                                <span class="badge badge--{{ $m->accion === 'CREAR' ? 'activo' : ($m->accion === 'ELIMINAR' ? 'error' : 'advertencia') }}">{{ $m->accion }}</span>
                            </td>
                            <td style="white-space:normal;min-width:280px;">{{ $m->descripcion }}</td>
                            <td style="white-space:nowrap;">{{ $m->fecha_hora->format('d/m/Y') }}</td>
                            <td style="white-space:nowrap;">{{ $m->fecha_hora->format('H:i') }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="vacio">No hay modificaciones registradas.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @unless ($imprimiendo)
            <div class="paginacion">
                {{ $modificaciones->links() }}
            </div>
        @endunless
    </div>

    @if ($imprimiendo)
        <script>window.onload = () => window.print();</script>
    @endif
@endsection
