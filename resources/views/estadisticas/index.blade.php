@extends('layouts.app')

@section('titulo', 'Estadísticas')

@section('contenido')
    <div class="card no-imprimir">
        <div class="barra-acciones" style="align-items:flex-end;flex-wrap:wrap;gap:12px;">
            @if ($esAdmin)
                <form method="GET" action="{{ route('estadisticas.index') }}" style="display:flex;gap:12px;align-items:flex-end;flex-wrap:wrap;margin:0;">
                    <div class="form-grupo" style="margin:0;min-width:260px;">
                        <label for="id_casa_cultura">Casa de cultura</label>
                        <select id="id_casa_cultura" name="id_casa_cultura" onchange="this.form.submit()">
                            <option value="">Todas (reporte general)</option>
                            @foreach ($casas as $c)
                                <option value="{{ $c->id_casa_cultura }}" @selected($idCasaFiltro === $c->id_casa_cultura)>{{ $c->nombre }}</option>
                            @endforeach
                        </select>
                    </div>
                    <noscript><button type="submit" class="btn btn--secundario">Ver</button></noscript>
                </form>
            @endif
            <button type="button" class="btn" onclick="window.print()">Imprimir</button>
        </div>
    </div>

    <div class="solo-imprimir encabezado-impresion">
        <img src="{{ asset('images/logo-coneculta.png') }}" alt="CONECULTA">
        <h1>Estadísticas {{ $casaFiltro ? '— '.$casaFiltro->nombre : 'generales' }}</h1>
        <p>Generado el {{ now()->format('d/m/Y H:i') }}</p>
    </div>

    <div class="card">
        <h2 class="card__titulo">Recaudación {{ $esAdmin && ! $casaFiltro ? 'por casa de cultura' : '' }}</h2>
        <div class="tabla-wrap">
            <table>
                <thead><tr><th>Casa de cultura</th><th># Pagos</th><th>Total recaudado</th></tr></thead>
                <tbody>
                    @forelse ($recaudacionPorCasa as $r)
                        <tr><td>{{ $r->nombre_casa }}</td><td>{{ $r->total_pagos }}</td><td>${{ number_format($r->total_recaudado, 2) }} MXN</td></tr>
                    @empty
                        <tr><td colspan="3" class="vacio">Sin datos.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="card">
        <h2 class="card__titulo">Cursos por estado</h2>
        <div class="tabla-wrap">
            <table>
                <thead><tr>@if($esAdmin && ! $casaFiltro)<th>Casa de cultura</th>@endif<th>Estado</th><th>Total</th></tr></thead>
                <tbody>
                    @forelse ($cursosPorCasa as $c)
                        <tr>@if($esAdmin && ! $casaFiltro)<td>{{ $c->nombre_casa }}</td>@endif<td>{{ $c->estado }}</td><td>{{ $c->total_cursos }}</td></tr>
                    @empty
                        <tr><td colspan="{{ $esAdmin && ! $casaFiltro ? 3 : 2 }}" class="vacio">Sin datos.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="card">
        <h2 class="card__titulo">Cursos con más inscritos</h2>
        <div class="tabla-wrap">
            <table>
                <thead><tr><th>Curso</th><th>Casa de cultura</th><th>Inscritos</th></tr></thead>
                <tbody>
                    @forelse ($topCursos as $t)
                        <tr><td>{{ $t->nombre_curso }}</td><td>{{ $t->nombre_casa }}</td><td>{{ $t->total_inscritos }}</td></tr>
                    @empty
                        <tr><td colspan="3" class="vacio">Sin datos.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    @if ($esAdmin && ! $casaFiltro)
        <div class="card">
            <h2 class="card__titulo">Alumnos por disciplina artística</h2>
            <div class="tabla-wrap">
                <table>
                    <thead><tr><th>Disciplina</th><th>Alumnos</th></tr></thead>
                    <tbody>
                        @forelse ($alumnosPorDisciplina as $a)
                            <tr><td>{{ $a->disciplina_artistica }}</td><td>{{ $a->total_alumnos }}</td></tr>
                        @empty
                            <tr><td colspan="2" class="vacio">Sin datos.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="card">
            <h2 class="card__titulo">Alumnos por grupo indígena</h2>
            <div class="tabla-wrap">
                <table>
                    <thead><tr><th>Grupo</th><th>Alumnos</th></tr></thead>
                    <tbody>
                        @forelse ($alumnosPorGrupoIndigena as $a)
                            <tr><td>{{ $a->grupo_indigena }}</td><td>{{ $a->total_alumnos }}</td></tr>
                        @empty
                            <tr><td colspan="2" class="vacio">Sin datos.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    @endif
@endsection
