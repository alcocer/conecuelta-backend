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
            @php $seccionesOcultas = config('visibilidad.ocultas', []); @endphp
            @if (in_array($rol, ['ADMINISTRADOR', 'DIRECTOR']))
                <a href="{{ route('cursos.index') }}" class="btn btn--secundario">Ver cursos</a>
                @unless (in_array('inscripciones', $seccionesOcultas))
                    <a href="{{ route('inscripciones.index') }}" class="btn btn--secundario">Ver inscripciones</a>
                @endunless
                @unless (in_array('pagos', $seccionesOcultas))
                    <a href="{{ route('pagos.index') }}" class="btn btn--secundario">Ver pagos</a>
                @endunless
            @endif
            @if ($rol === 'MAESTRO')
                @unless (in_array('asistencia', $seccionesOcultas))
                    <a href="{{ route('asistencia.tomar') }}" class="btn btn--secundario">Tomar asistencia</a>
                @endunless
            @endif
            @if ($rol === 'ALUMNO')
                <a href="{{ route('cursos.index') }}" class="btn btn--secundario">Ver catálogo de cursos</a>
                @unless (in_array('constancias', $seccionesOcultas))
                    <a href="{{ route('constancias.index') }}" class="btn btn--secundario">Ver mis reconocimientos</a>
                @endunless
            @endif
        </div>
    </div>
@endsection
