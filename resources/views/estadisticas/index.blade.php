@extends('layouts.app')

@section('titulo', 'Estadísticas')

@section('contenido')
    <div class="card">
        <h2 class="card__titulo">Recaudación {{ $esAdmin ? 'por casa de cultura' : '' }}</h2>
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
                <thead><tr>@if($esAdmin)<th>Casa de cultura</th>@endif<th>Estado</th><th>Total</th></tr></thead>
                <tbody>
                    @forelse ($cursosPorCasa as $c)
                        <tr>@if($esAdmin)<td>{{ $c->nombre_casa }}</td>@endif<td>{{ $c->estado }}</td><td>{{ $c->total_cursos }}</td></tr>
                    @empty
                        <tr><td colspan="{{ $esAdmin ? 3 : 2 }}" class="vacio">Sin datos.</td></tr>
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

    @if ($esAdmin)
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
