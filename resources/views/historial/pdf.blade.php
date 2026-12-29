<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <style>
        body { font-family: DejaVu Sans, sans-serif; color: #2a2a2a; font-size: 11px; }
        .encabezado { text-align: center; margin-bottom: 10px; border-bottom: 2px solid #6b1f2a; padding-bottom: 6px; }
        .encabezado img { max-width: 200px; width: 100%; height: auto; margin: 0 auto 4px; }
        .encabezado h1 { font-size: 16px; margin: 4px 0 2px; color: #6b1f2a; letter-spacing: 1px; }
        .encabezado p { margin: 2px 0; font-size: 11px; color: #555; }
        h2 { font-size: 13px; color: #4d1620; border-bottom: 1px solid #e2e0dc; padding-bottom: 3px; margin: 10px 0 6px; }
        h3 { font-size: 12px !important; }
        table.datos { width: 100%; border-collapse: collapse; margin-bottom: 4px; }
        table.datos td { padding: 3px 6px; vertical-align: top; }
        table.datos td.etiqueta { width: 25%; color: #6b6b6b; font-weight: bold; }
        table.tabla { width: 100%; border-collapse: collapse; margin-bottom: 6px; }
        table.tabla th { background: #f4f3f1; text-align: left; font-size: 10px; padding: 4px; border: 1px solid #e2e0dc; }
        table.tabla td { font-size: 10px; padding: 4px; border: 1px solid #e2e0dc; vertical-align: top; }
        .texto-suave { color: #777; }
        .pie { margin-top: 10px; font-size: 9px; color: #777; text-align: center; }
    </style>
</head>
<body>
    @php $registro = $persona->registroEstado(); @endphp
    <div class="encabezado">
        <img src="{{ public_path('images/logo-coneculta.png') }}" alt="CONECULTA">
        <p>CONECULTA — Consejo Estatal para las Culturas y las Artes de Chiapas</p>
        <h1>HISTORIAL</h1>
        <p>{{ ucfirst($persona->etiqueta()) }}{{ $persona->nombreCasa() ? ' · '.$persona->nombreCasa() : '' }}</p>
    </div>

    <h2>Datos de la persona</h2>
    <table class="datos">
        <tr><td class="etiqueta">Nombre</td><td>{{ $persona->nombre() }}</td></tr>
        <tr><td class="etiqueta">Estado</td><td>{{ $persona->estaActiva() ? 'Activo' : 'Inactivo' }}</td></tr>
        @if (! $persona->estaActiva())
            <tr><td class="etiqueta">Fecha de baja</td><td>{{ $registro->fecha_baja?->format('d/m/Y H:i') ?? '—' }}</td></tr>
            <tr><td class="etiqueta">Motivo de la baja</td><td>{{ $registro->motivo_baja ?: '—' }}</td></tr>
        @endif
        <tr><td class="etiqueta">Periodo</td><td>
            @if ($desde || $hasta)
                {{ $desde ? 'Del '.\Illuminate\Support\Carbon::parse($desde)->format('d/m/Y') : 'Desde el inicio' }}
                {{ $hasta ? 'al '.\Illuminate\Support\Carbon::parse($hasta)->format('d/m/Y') : 'a la fecha' }}
            @else
                Todo el historial
            @endif
        </td></tr>
    </table>

    @foreach ($secciones as $seccion)
        @include('partials.historial-lista', ['seccion' => $seccion, 'pdf' => true])
    @endforeach

    <div class="pie">Generado el {{ now()->format('d/m/Y H:i') }} · SIGREC</div>
</body>
</html>
