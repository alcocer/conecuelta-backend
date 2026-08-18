@extends('layouts.app')

@section('titulo', $maestro->usuario->nombre.' '.$maestro->usuario->apellido)

@section('contenido')
    <div class="card">
        <h2 class="card__titulo">Datos del maestro</h2>
        <p><strong>Usuario de acceso:</strong> {{ $maestro->usuario->usuario_login }}</p>
        <p><strong>Especialidad:</strong> {{ $maestro->especialidad_artistica ?: '—' }}</p>
        <p><strong>Formación académica:</strong> {{ $maestro->formacion_academica ?: '—' }}</p>
        <p><strong>Casa de cultura:</strong> {{ $maestro->casaCultura->nombre }}</p>
        <p><strong>Tipo de contrato:</strong> {{ $maestro->tipo_contrato }}</p>
        <p><strong>Horas asignadas:</strong> {{ $maestro->horas_asignadas ?: '—' }}</p>
        <p><strong>Correo:</strong> {{ $maestro->usuario->correo_electronico ?: '—' }}</p>
        <p><strong>Teléfono:</strong> {{ $maestro->usuario->telefono ?: '—' }}</p>
        @if ($maestro->semblanza)
            <p><strong>Semblanza:</strong><br>{{ $maestro->semblanza }}</p>
        @endif
    </div>

    @php $campos = ['ine_documento' => 'INE', 'comprobante_domicilio' => 'Comprobante de domicilio', 'hoja_trayectoria' => 'Hoja de trayectoria', 'carta_compromiso_1' => 'Carta compromiso 1', 'carta_compromiso_2' => 'Carta compromiso 2']; @endphp
    <div class="card">
        <h2 class="card__titulo">Documentos</h2>
        <div class="doc-links">
            @foreach ($campos as $campo => $etiqueta)
                @if ($maestro->{$campo})
                    <a href="{{ route('maestros.documento', [$maestro, $campo]) }}" target="_blank" class="btn btn--secundario btn--pequeno">{{ $etiqueta }}</a>
                @else
                    <span class="badge badge--inactivo">{{ $etiqueta }}: no cargado</span>
                @endif
            @endforeach
        </div>
    </div>

    <a href="{{ route('maestros.index') }}" class="btn btn--secundario">&larr; Volver</a>
@endsection
