@extends('layouts.app')

@section('titulo', 'Historial de cambios')

@section('contenido')
    <div class="card no-imprimir">
        <form class="form" method="GET" action="{{ route('modificaciones.index') }}" style="display:flex;gap:10px;align-items:flex-end;flex-wrap:wrap;">
            <div class="form-grupo" style="margin:0;min-width:240px;">
                <label for="persona">Persona que hizo el cambio</label>
                {{-- Un solo select: "u:<id>" para usuarios que existen y "e:<nombre>" para eliminados. --}}
                @php
                    $personaElegida = request('id_usuario') ? 'u:'.request('id_usuario') : (request('eliminado') ? 'e:'.request('eliminado') : '');
                @endphp
                <select id="persona" onchange="filtrarPersona(this)">
                    <option value="">Todas</option>
                    <optgroup label="Activas">
                        @foreach ($usuarios->where('estado', 'ACTIVO') as $u)
                            <option value="u:{{ $u->id_usuario }}" @selected($personaElegida === 'u:'.$u->id_usuario)>{{ $u->nombreCompleto() }} ({{ $u->rol }})</option>
                        @endforeach
                    </optgroup>
                    <optgroup label="Dadas de baja">
                        @foreach ($usuarios->where('estado', '!=', 'ACTIVO') as $u)
                            <option value="u:{{ $u->id_usuario }}" @selected($personaElegida === 'u:'.$u->id_usuario)>{{ $u->nombreCompleto() }} ({{ $u->rol }}, inactivo)</option>
                        @endforeach
                    </optgroup>
                    @if ($eliminados->isNotEmpty())
                        <optgroup label="Eliminadas">
                            @foreach ($eliminados as $nombre)
                                <option value="e:{{ $nombre }}" @selected($personaElegida === 'e:'.$nombre)>{{ $nombre }} (eliminado)</option>
                            @endforeach
                        </optgroup>
                    @endif
                </select>
                <input type="hidden" name="id_usuario" value="{{ request('id_usuario') }}">
                <input type="hidden" name="eliminado" value="{{ request('eliminado') }}">
            </div>
            <div class="form-grupo" style="margin:0;min-width:150px;">
                <label for="accion">Acción</label>
                <select id="accion" name="accion" onchange="this.form.submit()">
                    <option value="">Todas</option>
                    @foreach ($acciones as $a)
                        <option value="{{ $a }}" @selected(request('accion') === $a)>{{ $a }}</option>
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
            @if (request('id_usuario') || request('eliminado') || request('accion') || request('entidad'))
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
                Persona: {{ $usuarios->firstWhere('id_usuario', request('id_usuario'))?->nombreCompleto() }} —
            @elseif (request('eliminado'))
                Persona: {{ request('eliminado') }} (eliminado) —
            @endif
            @if (request('accion'))
                Acción: {{ request('accion') }} —
            @endif
            @if (request('entidad'))
                Tipo: {{ request('entidad') }} —
            @endif
            Generado el {{ now()->format('d/m/Y H:i') }}
        </p>
    </div>

    <div class="card">
        <h2 class="card__titulo no-imprimir">Historial de cambios</h2>
        <p class="texto-suave no-imprimir">Registro de todas las altas, ediciones, bajas y eliminaciones realizadas por administradores y directores: quién lo hizo, qué hizo y cuándo. Si la persona ya fue eliminada se muestra su nombre guardado con la marca "(eliminado)".</p>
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
                            <td style="white-space:nowrap;">{{ $m->nombreDeQuienLoHizo() ?? '—' }}</td>
                            <td style="white-space:nowrap;">
                                <span class="badge badge--{{ match ($m->accion) { 'CREAR' => 'activo', 'ELIMINAR' => 'error', 'BAJA' => 'inactivo', default => 'advertencia' } }}">{{ $m->accion }}</span>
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

    <script>
        // Pasa la persona elegida a id_usuario (existe) o eliminado (solo su nombre guardado).
        function filtrarPersona(select) {
            var form = select.form;
            var valor = select.value;
            form.elements['id_usuario'].value = valor.indexOf('u:') === 0 ? valor.slice(2) : '';
            form.elements['eliminado'].value = valor.indexOf('e:') === 0 ? valor.slice(2) : '';
            form.submit();
        }
    </script>

    @if ($imprimiendo)
        <script>window.onload = () => window.print();</script>
    @endif
@endsection
