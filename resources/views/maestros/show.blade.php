@extends('layouts.app')

@section('titulo', $maestro->usuario->nombre.' '.$maestro->usuario->apellido)

@section('contenido')
    <div class="card">
        <h2 class="card__titulo">Fotografía</h2>
        @if ($maestro->foto)
            <img src="{{ route('maestros.foto', $maestro) }}" alt="Fotografía de {{ $maestro->usuario->nombre }}" style="max-width:160px;border-radius:8px;display:block;margin-bottom:12px;">
        @else
            <p class="texto-suave">Sin fotografía cargada.</p>
        @endif
        @if (auth()->user()->rol === 'DIRECTOR')
            <form method="POST" action="{{ route('maestros.foto.subir', $maestro) }}" enctype="multipart/form-data" style="display:flex;gap:10px;align-items:center;flex-wrap:wrap;">
                @csrf
                <input type="file" name="foto" accept="image/*" required>
                <button type="submit" class="btn btn--secundario btn--pequeno">Subir archivo</button>
            </form>
        @endif
    </div>

    <div class="card">
        <h2 class="card__titulo">Datos del maestro</h2>
        <p><strong>Usuario de acceso:</strong> {{ $maestro->usuario->usuario_login }}</p>
        <p><strong>Número de empleado:</strong> {{ $maestro->numero_empleado ?: '—' }}</p>
        <p><strong>Número de contrato:</strong> {{ $maestro->numero_contrato ?: '—' }}</p>
        <p><strong>Especialidad:</strong> {{ $maestro->especialidad_artistica ?: '—' }}</p>
        <p><strong>Formación académica:</strong> {{ $maestro->formacion_academica ?: '—' }}</p>
        <p><strong>Casa de cultura:</strong> {{ $maestro->casaCultura->nombre }}</p>
        <p><strong>Tipo de contrato:</strong> {{ str_replace('_', ' ', $maestro->tipo_contrato) }}</p>
        <p><strong>Horas asignadas:</strong> {{ $maestro->horas_asignadas ?: '—' }}</p>
        <p><strong>Correo:</strong> {{ $maestro->usuario->correo_electronico ?: '—' }}</p>
        <p><strong>Teléfono:</strong> {{ $maestro->usuario->telefono ?: '—' }}</p>
        <p><strong>Dirección:</strong> {{ $maestro->usuario->direccionCompleta() ?: '—' }}</p>
        <p><strong>Referencias:</strong> {{ $maestro->usuario->referencia ?: '—' }}</p>
        @if ($maestro->semblanza)
            <p><strong>Semblanza:</strong><br>{{ $maestro->semblanza }}</p>
        @endif
    </div>

    @php $persona = \App\Support\Persona::desde($maestro); @endphp
    @include('partials.estado-persona-card', ['persona' => $persona])

    @php $campos = ['ine_documento' => 'INE', 'comprobante_domicilio' => 'Comprobante de domicilio', 'hoja_trayectoria' => 'Hoja de trayectoria']; @endphp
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

    {{-- La carta compromiso ahora se sube en cada curso; las que ya tenía el
         maestro se conservan solo para consultarlas. --}}
    @if ($maestro->carta_compromiso_1 || $maestro->carta_compromiso_2)
        <div class="card">
            <h2 class="card__titulo">Cartas compromiso anteriores</h2>
            <p class="texto-suave" style="font-size:13px;">Solo para consulta. Las cartas compromiso nuevas se suben en cada curso.</p>
            <div class="doc-links">
                @foreach (['carta_compromiso_1' => 'Carta compromiso 1', 'carta_compromiso_2' => 'Carta compromiso 2'] as $campo => $etiqueta)
                    @if ($maestro->{$campo})
                        <a href="{{ route('maestros.documento', [$maestro, $campo]) }}" target="_blank" class="btn btn--secundario btn--pequeno">{{ $etiqueta }}</a>
                    @endif
                @endforeach
            </div>
        </div>
    @endif

    @include('partials.historial-persona', ['persona' => $persona])

    <a href="{{ route('maestros.index') }}" class="btn btn--secundario">&larr; Volver</a>
@endsection
