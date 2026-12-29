<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <style>
        /* Hoja carta horizontal. El margen inferior deja lugar a la firma del instructor. */
        @page { margin: 12mm 12mm 26mm 12mm; }
        body { font-family: DejaVu Sans, sans-serif; color: #2a2a2a; font-size: 11px; }
        .encabezado { text-align: center; margin-bottom: 10px; }
        .encabezado img { max-width: 180px; width: 100%; height: auto; margin: 0 auto 4px; }
        .encabezado h1 { font-size: 15px; margin: 0 0 2px; color: #6b1f2a; }
        .encabezado p { margin: 2px 0; }
        table.lista { width: 100%; border-collapse: collapse; margin-top: 8px; }
        /* El encabezado de la tabla se repite en cada página. */
        table.lista thead { display: table-header-group; }
        table.lista tr { page-break-inside: avoid; }
        table.lista th, table.lista td { border: 1px solid #999; padding: 3px 6px; text-align: left; }
        table.lista th { background: #f0ece9; font-size: 10px; text-transform: uppercase; }
        table.lista th.num, table.lista td.num { width: 8mm; text-align: center; }
        /* Columnas de las 10 clases: número arriba y espacio para la fecha abajo. */
        table.lista th.clase, table.lista td.clase { width: 14mm; text-align: center; padding: 2px; }
        table.lista th.fecha { height: 9mm; background: #fff; }
        table.lista td.nombre { height: 9mm; }
        /* Casilla cuadrada de 8 mm para marcar con pluma. */
        .casilla { width: 8mm; height: 8mm; border: 1px solid #333; margin: 0 auto; }
        .total { margin-top: 10px; font-size: 10px; color: #555; }
        /* Aviso discreto de alergia, sin el detalle (se consulta en la ficha). */
        .alergia { font-size: 9px; color: #8a4b00; white-space: nowrap; }
        /* Línea para la firma del instructor, una vez al pie de cada hoja. */
        .firma { position: fixed; bottom: -18mm; left: 0; right: 0; text-align: center; font-size: 10px; }
        .firma .linea { width: 90mm; border-top: 1px solid #333; margin: 0 auto 3px; }
    </style>
</head>
<body>
    <div class="firma">
        <div class="linea"></div>
        Firma del instructor: {{ $curso->maestro?->usuario?->nombre }} {{ $curso->maestro?->usuario?->apellido }}
    </div>

    <div class="encabezado">
        <img src="{{ public_path('images/logo-coneculta.png') }}" alt="CONECULTA">
        <h1>CONECULTA — Lista de asistencia</h1>
        <p>{{ $curso->casaCultura->nombre }}</p>
        <p><strong>{{ $curso->nombre_curso }}</strong> — {{ $curso->disciplina_artistica }}</p>
        <p>Instructor: {{ $curso->maestro?->usuario?->nombre }} {{ $curso->maestro?->usuario?->apellido }} &nbsp;|&nbsp; Fecha de impresión: {{ $fechaImpresion }}</p>
    </div>

    <table class="lista">
        <thead>
            <tr>
                <th class="num" rowspan="2">#</th>
                <th rowspan="2">Nombre del alumno</th>
                @for ($clase = 1; $clase <= 10; $clase++)
                    <th class="clase">{{ $clase }}</th>
                @endfor
            </tr>
            <tr>
                {{-- Espacio en blanco para escribir la fecha de cada clase. --}}
                @for ($clase = 1; $clase <= 10; $clase++)
                    <th class="clase fecha"></th>
                @endfor
            </tr>
        </thead>
        <tbody>
            @forelse ($alumnos as $i => $alumno)
                <tr>
                    <td class="num">{{ $i + 1 }}</td>
                    <td class="nombre">{{ $alumno['nombre'] }}@if ($alumno['alergia']) &nbsp;<span class="alergia">⚠ Alergia: ver ficha</span>@endif</td>
                    @for ($clase = 1; $clase <= 10; $clase++)
                        <td class="clase"><div class="casilla"></div></td>
                    @endfor
                </tr>
            @empty
                <tr><td colspan="12">Este curso no tiene alumnos con inscripción activa.</td></tr>
            @endforelse
        </tbody>
    </table>

    <p class="total">Total de alumnos inscritos: {{ $alumnos->count() }}</p>
</body>
</html>
