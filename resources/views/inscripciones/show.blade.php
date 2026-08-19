@extends('layouts.app')

@section('titulo', 'Inscripción '.$inscripcion->numero_folio)

@section('contenido')
    <div class="card">
        <h2 class="card__titulo">Datos de la inscripción</h2>
        <p><strong>Folio:</strong> {{ $inscripcion->numero_folio }}</p>
        <p><strong>Alumno:</strong> {{ $inscripcion->alumno->usuario->nombre }} {{ $inscripcion->alumno->usuario->apellido }}</p>
        <p><strong>Curso:</strong> {{ $inscripcion->curso->nombre_curso }} ({{ $inscripcion->curso->casaCultura->nombre }})</p>
        <p><strong>Fecha de inscripción:</strong> {{ $inscripcion->fecha_inscripcion }}</p>
        <p><strong>Edad al inscribirse:</strong> {{ $inscripcion->edad_al_inscribirse ?: '—' }}</p>
        <p><strong>Costo del curso:</strong> ${{ number_format($inscripcion->curso->costo_inscripcion, 2) }} MXN</p>
        <p><strong>Total pagado:</strong> ${{ number_format($inscripcion->monto_pagado, 2) }} MXN</p>
        <p><strong>Situación de pago:</strong> <span class="badge badge--{{ $inscripcion->situacion_pago === 'BECADO' ? 'advertencia' : ($inscripcion->situacion_pago === 'DESCUENTO' ? 'inactivo' : 'activo') }}">{{ str_replace('_', ' ', $inscripcion->situacion_pago) }}</span></p>
        <p><strong>Estado:</strong> <span class="badge badge--{{ $inscripcion->estado === 'COMPLETADA' ? 'activo' : ($inscripcion->estado === 'RETIRADA' ? 'error' : 'advertencia') }}">{{ $inscripcion->estado }}</span></p>

        @if ($puedeVerComprobante)
            <a href="{{ route('inscripciones.comprobante', $inscripcion) }}" target="_blank" class="btn btn--secundario" style="margin-top:8px;display:inline-block;">
                Descargar comprobante de inscripción (PDF)
            </a>
        @endif

        @if (in_array(auth()->user()->rol, ['ADMINISTRADOR', 'DIRECTOR']))
            <form method="POST" action="{{ route('inscripciones.update', $inscripcion) }}" style="margin-top:12px;">
                @csrf @method('PUT')
                <div class="form-fila" style="align-items:end;">
                    <div class="form-grupo" style="margin-bottom:0;">
                        <label for="estado">Cambiar estado</label>
                        <select id="estado" name="estado">
                            @foreach (['ACTIVA', 'RETIRADA', 'COMPLETADA'] as $e)
                                <option value="{{ $e }}" @selected($inscripcion->estado === $e)>{{ $e }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="form-grupo" style="margin-bottom:0;">
                        <label for="situacion_pago">Situación de pago</label>
                        <select id="situacion_pago" name="situacion_pago">
                            <option value="PAGO_COMPLETO" @selected($inscripcion->situacion_pago === 'PAGO_COMPLETO')>Pago completo</option>
                            <option value="BECADO" @selected($inscripcion->situacion_pago === 'BECADO')>Becado</option>
                            <option value="DESCUENTO" @selected($inscripcion->situacion_pago === 'DESCUENTO')>Con descuento</option>
                        </select>
                    </div>
                    <button type="submit" class="btn btn--secundario">Actualizar</button>
                </div>
            </form>
        @endif
    </div>

    @if (in_array(auth()->user()->rol, ['ADMINISTRADOR', 'DIRECTOR']) || auth()->user()->rol === 'ALUMNO')
        <div class="card">
            <h2 class="card__titulo">Pagos</h2>
            <div class="tabla-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>Fecha</th><th>Monto</th><th>Método</th><th>Recibo</th>
                            @if (in_array(auth()->user()->rol, ['ADMINISTRADOR', 'DIRECTOR']))
                                <th>Acciones</th>
                            @endif
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($inscripcion->pagos as $p)
                            <tr>
                                <td>{{ $p->fecha_pago }}</td>
                                <td>${{ number_format($p->monto, 2) }}</td>
                                <td>{{ $p->metodo_pago }}</td>
                                <td>{{ $p->numero_recibo }}</td>
                                @if (in_array(auth()->user()->rol, ['ADMINISTRADOR', 'DIRECTOR']))
                                    <td>
                                        <form method="POST" action="{{ route('pagos.destroy', $p) }}" onsubmit="return confirm('¿Eliminar este pago?');">
                                            @csrf @method('DELETE')
                                            <button type="submit" class="btn btn--peligro btn--pequeno">Eliminar</button>
                                        </form>
                                    </td>
                                @endif
                            </tr>
                        @empty
                            <tr><td colspan="5" class="vacio">Sin pagos registrados.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if (in_array(auth()->user()->rol, ['ADMINISTRADOR', 'DIRECTOR']))
                <a href="{{ route('pagos.create', ['id_inscripcion' => $inscripcion->id_inscripcion]) }}" class="btn btn--secundario btn--pequeno" style="margin-top:10px;display:inline-block;">+ Registrar pago</a>
            @endif
        </div>
    @endif

    <div class="card">
        <h2 class="card__titulo">Asistencia</h2>
        <div class="tabla-wrap">
            <table>
                <thead><tr><th>Fecha</th><th>Presente</th></tr></thead>
                <tbody>
                    @forelse ($inscripcion->asistencias as $a)
                        <tr><td>{{ $a->fecha_clase }}</td><td>{{ $a->presente ? 'Sí' : 'No' }}</td></tr>
                    @empty
                        <tr><td colspan="2" class="vacio">Sin registros de asistencia.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="card">
        <h2 class="card__titulo">Reconocimiento</h2>
        @if ($inscripcion->constancia)
            <p><strong>Código de verificación:</strong> {{ $inscripcion->constancia->codigo_verificacion }}</p>
            <p><strong>Fecha de emisión:</strong> {{ $inscripcion->constancia->fecha_emision }}</p>
            <p><strong>% de asistencia:</strong> {{ $inscripcion->constancia->porcentaje_asistencia }}%</p>
            @if (in_array(auth()->user()->rol, ['ADMINISTRADOR', 'DIRECTOR']))
                <a href="{{ route('constancias.show', $inscripcion->constancia) }}" class="btn btn--secundario btn--pequeno">Ver / imprimir</a>
                <form method="POST" action="{{ route('constancias.destroy', $inscripcion->constancia) }}" style="display:inline;" onsubmit="return confirm('¿Eliminar este reconocimiento?');">
                    @csrf @method('DELETE')
                    <button type="submit" class="btn btn--peligro btn--pequeno">Eliminar</button>
                </form>
            @endif
        @else
            <p class="texto-suave">Aún no se ha emitido un reconocimiento para esta inscripción.</p>
            @if (in_array(auth()->user()->rol, ['ADMINISTRADOR', 'DIRECTOR']))
                <a href="{{ route('constancias.create', ['id_inscripcion' => $inscripcion->id_inscripcion]) }}" class="btn btn--secundario btn--pequeno">Emitir reconocimiento</a>
            @endif
        @endif
    </div>

    <a href="{{ route('inscripciones.index') }}" class="btn btn--secundario">&larr; Volver</a>

    @if (in_array(auth()->user()->rol, ['ADMINISTRADOR', 'DIRECTOR']))
        <form method="POST" action="{{ route('inscripciones.destroy', $inscripcion) }}" style="display:inline;"
              onsubmit="return confirm('¿Eliminar esta inscripción? Esta acción no se puede deshacer.');">
            @csrf @method('DELETE')
            <button type="submit" class="btn btn--peligro">Eliminar inscripción</button>
        </form>
    @endif
@endsection
