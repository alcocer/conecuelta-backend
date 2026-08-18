@extends('layouts.app')

@section('titulo', 'Inicio')

@section('contenido')
    <p class="texto-suave mt-0">Bienvenido(a), este es tu resumen como <strong>{{ $rol }}</strong>.</p>

    <div class="grid-stats">
        @forelse ($stats as $s)
            <div class="stat">
                <div class="stat__valor">{{ $s['valor'] }}</div>
                <div class="stat__etiqueta">{{ $s['etiqueta'] }}</div>
            </div>
        @empty
            <p class="texto-suave">No hay estadísticas disponibles.</p>
        @endforelse
    </div>

    <div class="card">
        <h2 class="card__titulo">Accesos rápidos</h2>
        <div class="acciones">
            @if (in_array($rol, ['ADMINISTRADOR', 'DIRECTOR']))
                <a href="{{ route('cursos.index') }}" class="btn btn--secundario">Ver cursos</a>
                <a href="{{ route('inscripciones.index') }}" class="btn btn--secundario">Ver inscripciones</a>
                <a href="{{ route('pagos.index') }}" class="btn btn--secundario">Ver pagos</a>
            @endif
            @if ($rol === 'MAESTRO')
                <a href="{{ route('asistencia.tomar') }}" class="btn btn--secundario">Tomar asistencia</a>
            @endif
            @if ($rol === 'ALUMNO')
                <a href="{{ route('cursos.index') }}" class="btn btn--secundario">Ver catálogo de cursos</a>
                <a href="{{ route('constancias.index') }}" class="btn btn--secundario">Ver mis reconocimientos</a>
            @endif
        </div>
    </div>
@endsection
