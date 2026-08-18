@extends('layouts.app')

@section('titulo', 'Reconocimiento')

@section('contenido')
    <div class="card" style="max-width:720px;margin:0 auto;text-align:center;padding:50px 40px;border-top:6px solid var(--color-secundario);">
        <img src="{{ asset('images/logo-coneculta.png') }}" alt="Consejo Estatal para las Culturas y las Artes de Chiapas" style="max-width:320px;width:100%;height:auto;margin:0 auto 10px;">
        <p style="letter-spacing:2px;text-transform:uppercase;color:var(--color-texto-suave);font-size:12px;">Sistema de administración de cursos artísticos</p>
        <h1 style="color:var(--color-primario-oscuro);margin:18px 0 6px;letter-spacing:2px;">RECONOCIMIENTO</h1>
        <p class="texto-suave">Se otorga el presente reconocimiento a</p>
        <h2 style="margin:10px 0;">{{ $constancia->inscripcion->alumno->usuario->nombre }} {{ $constancia->inscripcion->alumno->usuario->apellido }}</h2>
        <p>
            por haber participado en el taller <strong>{{ $constancia->inscripcion->curso->nombre_curso }}</strong>,
            impartido en la <strong>{{ $constancia->inscripcion->curso->casaCultura->nombre }}</strong>,
            durante el período <strong>{{ $constancia->inscripcion->curso->periodo }}</strong>,
            con un {{ $constancia->porcentaje_asistencia ?? '—' }}% de asistencia.
        </p>

        <div style="margin-top:40px;display:flex;justify-content:space-between;font-size:13px;color:var(--color-texto-suave);">
            <span>Fecha de emisión: {{ $constancia->fecha_emision }}</span>
            <span>Código de verificación: {{ $constancia->codigo_verificacion }}</span>
        </div>
    </div>

    <div style="max-width:720px;margin:16px auto 0;text-align:center;" class="no-imprimir">
        <button onclick="window.print()" class="btn">Imprimir</button>
        <a href="{{ route('constancias.index') }}" class="btn btn--secundario">&larr; Volver a reconocimientos</a>
    </div>

    <style>
        @media print {
            .sidebar, .topbar, .no-imprimir { display: none !important; }
            .main { width: 100%; }
        }
    </style>
@endsection
