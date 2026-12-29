<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <style>
        body { font-family: DejaVu Sans, sans-serif; color: #2a2a2a; font-size: 12px; }
        .encabezado { text-align: center; margin-bottom: 10px; border-bottom: 2px solid #6b1f2a; padding-bottom: 6px; }
        .encabezado img { max-width: 200px; width: 100%; height: auto; margin: 0 auto 4px; }
        .encabezado h1 { font-size: 16px; margin: 4px 0 2px; color: #6b1f2a; letter-spacing: 1px; }
        .encabezado p { margin: 2px 0; font-size: 11px; color: #555; }
        .folio { text-align: right; font-size: 11px; color: #555; margin-bottom: 6px; }
        h2 { font-size: 13px; color: #4d1620; border-bottom: 1px solid #e2e0dc; padding-bottom: 3px; margin: 10px 0 6px; }
        table.datos { width: 100%; border-collapse: collapse; margin-bottom: 4px; }
        table.datos td { padding: 3px 6px; vertical-align: top; font-size: 11.5px; }
        table.datos td.etiqueta { width: 38%; color: #6b6b6b; font-weight: bold; }
        .firmas { margin-top: 10px; width: 100%; }
        .firmas td { width: 50%; text-align: center; padding-top: 10px; border-top: 1px solid #999; font-size: 11px; }
        .leyenda { margin-top: 10px; font-size: 8.5px; color: #666; text-align: justify; line-height: 1.3; border-top: 1px solid #e2e0dc; padding-top: 5px; }
        .pie { margin-top: 6px; font-size: 10px; color: #777; text-align: center; }
    </style>
</head>
<body>
    <div class="encabezado">
        <img src="{{ public_path('images/logo-coneculta.png') }}" alt="CONECULTA">
        <p>CONECULTA — Consejo Estatal para las Culturas y las Artes de Chiapas</p>
        <h1>COMPROBANTE DE INSCRIPCIÓN</h1>
        <p>{{ $inscripcion->curso->casaCultura->nombre }}</p>
    </div>

    <div class="folio">
        Folio: <strong>{{ $inscripcion->numero_folio }}</strong> &nbsp;|&nbsp;
        Fecha de inscripción: {{ $inscripcion->fecha_inscripcion }}
    </div>

    <h2>Datos del alumno</h2>
    <table class="datos">
        <tr>
            <td class="etiqueta">Nombre completo</td>
            <td>{{ $inscripcion->alumno->usuario->nombre }} {{ $inscripcion->alumno->usuario->apellido }}</td>
            <td class="etiqueta">Edad al inscribirse</td>
            <td>{{ $inscripcion->edad_al_inscribirse ?? '—' }}</td>
        </tr>
        <tr>
            <td class="etiqueta">CURP</td>
            <td>{{ $inscripcion->alumno->curp ?: '—' }}</td>
            <td class="etiqueta">Fecha de nacimiento</td>
            <td>{{ optional($inscripcion->alumno->usuario->fecha_nacimiento)->format('d/m/Y') ?: '—' }}</td>
        </tr>
        <tr>
            <td class="etiqueta">Género</td>
            <td>{{ $inscripcion->alumno->usuario->genero ?: '—' }}</td>
            <td class="etiqueta">Escolaridad</td>
            <td>{{ $inscripcion->alumno->escolaridad ?: '—' }}</td>
        </tr>
        <tr>
            <td class="etiqueta">Dirección actual</td>
            <td colspan="3">{{ $inscripcion->direccion_actual ?: $inscripcion->alumno->usuario->direccionCompleta() ?: '—' }}</td>
        </tr>
        <tr>
            <td class="etiqueta">Teléfono 1</td>
            <td>{{ $inscripcion->alumno->telefono_1 ?: '—' }}</td>
            <td class="etiqueta">Teléfono 2</td>
            <td>{{ $inscripcion->alumno->telefono_2 ?: '—' }}</td>
        </tr>
        <tr>
            <td class="etiqueta">Correo electrónico</td>
            <td colspan="3">{{ $inscripcion->alumno->usuario->correo_electronico ?: '—' }}</td>
        </tr>
        <tr>
            <td class="etiqueta">Ocupación</td>
            <td>{{ $inscripcion->alumno->ocupacion ?: '—' }}</td>
            <td class="etiqueta">Grupo indígena</td>
            <td>{{ $inscripcion->alumno->grupoIndigenaTexto() }}</td>
        </tr>
        <tr>
            <td class="etiqueta">Enfermedades</td>
            <td>{{ $inscripcion->alumno->textoEnfermedades() }}</td>
            <td class="etiqueta">Alergias</td>
            <td>{{ $inscripcion->alumno->textoAlergias() }}</td>
        </tr>
    </table>

    <h2>Padre, madre o tutor</h2>
    <table class="datos">
        <tr>
            <td class="etiqueta">Nombre</td>
            <td>{{ $inscripcion->alumno->tutor?->nombreCompleto() ?: '—' }}</td>
            <td class="etiqueta">Parentesco</td>
            <td>{{ $inscripcion->alumno->parentescoTexto() ?: '—' }}</td>
        </tr>
        <tr>
            <td class="etiqueta">En caso de emergencia llamar a</td>
            <td colspan="3">{{ $inscripcion->alumno->telefono_emergencia ?: '—' }}</td>
        </tr>
    </table>

    <h2>Datos del curso / taller</h2>
    <table class="datos">
        <tr>
            <td class="etiqueta">Nombre del taller</td>
            <td colspan="3">{{ $inscripcion->curso->nombre_curso }}</td>
        </tr>
        <tr>
            <td class="etiqueta">Disciplina</td>
            <td>{{ $inscripcion->curso->disciplina_artistica ?: '—' }}</td>
            <td class="etiqueta">Instructor</td>
            <td>{{ $inscripcion->curso->maestro?->usuario?->nombre }} {{ $inscripcion->curso->maestro?->usuario?->apellido }}</td>
        </tr>
        <tr>
            <td class="etiqueta">Días / horario</td>
            <td>{{ $inscripcion->curso->dias_texto ?: '—' }} {{ $inscripcion->curso->hora_inicio ? '· '.$inscripcion->curso->hora_inicio.' a '.$inscripcion->curso->hora_fin : '' }}</td>
            <td class="etiqueta">Período</td>
            <td>{{ $inscripcion->curso->periodo }}</td>
        </tr>
        <tr>
            <td class="etiqueta">Costo de inscripción</td>
            <td>${{ number_format($inscripcion->curso->costo_inscripcion, 2) }} MXN</td>
            <td class="etiqueta">Situación de pago</td>
            <td>{{ str_replace('_', ' ', $inscripcion->situacion_pago) }}</td>
        </tr>
        <tr>
            <td class="etiqueta">Costo acordado</td>
            <td>${{ number_format($inscripcion->costo_acordado, 2) }} MXN</td>
            <td class="etiqueta">Pago</td>
            <td>
                {{ $inscripcion->estaPagada() ? 'Pagada' : 'Sin pagar' }}
                @if ($pago = $inscripcion->pagos->first())
                    <br>${{ number_format($pago->monto, 2) }} MXN el {{ \Illuminate\Support\Carbon::parse($pago->fecha_pago)->format('d/m/Y') }} ({{ $pago->metodo_pago }}) · Recibo {{ $pago->numero_recibo }}
                @endif
            </td>
        </tr>
    </table>

    <table class="firmas">
        <tr>
            <td>Firma del padre, madre o tutor</td>
            <td>Firma / sello de la casa de cultura</td>
        </tr>
    </table>

    <p class="leyenda">
        <strong>LEYENDA INFORMATIVA:</strong> Los datos personales recabados en este formato serán protegidos, incorporados
        y tratados en los términos establecidos en la Ley General de Protección de Datos Personales en Posesión de
        Sujetos Obligados (LGPDPPSO) y en la Ley de Protección de Datos Personales e Información Reservada y
        Confidencial en Posesión de los Sujetos Obligados del Estado de Chiapas y demás normatividad aplicable. El área
        responsable de custodiarlos es la Unidad de Transparencia del Consejo Estatal para las Culturas y las Artes de
        Chiapas, y su aviso de privacidad se encuentra publicado en
        "https://www.conecultachiapas.gob.mx/privacidad".
    </p>

    <p class="leyenda">
        Me hago responsable de respetar el reglamento interno de la casa de la cultura durante el tiempo que me
        encuentro dentro de las instalaciones.
    </p>

    <p class="pie">Este comprobante avala la inscripción del alumno al taller indicado. Folio {{ $inscripcion->numero_folio }} — generado el {{ now()->format('d/m/Y H:i') }}.</p>
</body>
</html>
