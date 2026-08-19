<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <style>
        body { font-family: DejaVu Sans, sans-serif; color: #2a2a2a; font-size: 12px; }
        .encabezado { text-align: center; margin-bottom: 18px; }
        .encabezado img { max-width: 220px; width: 100%; height: auto; margin: 0 auto 6px; }
        .encabezado h1 { font-size: 15px; margin: 0 0 2px; color: #6b1f2a; }
        .encabezado p { margin: 2px 0; }
        table { width: 100%; border-collapse: collapse; margin-top: 14px; }
        th, td { border: 1px solid #999; padding: 6px 8px; text-align: left; }
        th { background: #f0ece9; font-size: 11px; text-transform: uppercase; }
        td.num { width: 30px; text-align: center; }
        td.firma { width: 160px; }
        .pie { margin-top: 24px; font-size: 11px; color: #555; }
    </style>
</head>
<body>
    <div class="encabezado">
        <img src="{{ public_path('images/logo-coneculta.png') }}" alt="CONECULTA">
        <h1>CONECULTA — Lista de asistencia</h1>
        <p>{{ $curso->casaCultura->nombre }}</p>
        <p><strong>{{ $curso->nombre_curso }}</strong> — {{ $curso->disciplina_artistica }}</p>
        <p>Instructor: {{ $curso->maestro?->usuario?->nombre }} {{ $curso->maestro?->usuario?->apellido }} &nbsp;|&nbsp; Fecha: {{ $fecha }}</p>
    </div>

    <table>
        <thead>
            <tr>
                <th class="num">#</th>
                <th>Nombre del alumno</th>
                <th class="firma">Presente / Firma</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($alumnos as $i => $nombre)
                <tr>
                    <td class="num">{{ $i + 1 }}</td>
                    <td>{{ $nombre }}</td>
                    <td></td>
                </tr>
            @empty
                <tr><td colspan="3">Este curso no tiene alumnos con inscripción activa.</td></tr>
            @endforelse
        </tbody>
    </table>

    <p class="pie">Total de alumnos inscritos: {{ $alumnos->count() }}</p>
</body>
</html>
