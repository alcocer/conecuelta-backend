@extends('layouts.app')

@section('titulo', 'Inscripción '.$inscripcion->numero_folio)

@section('contenido')
    {{-- Recién inscrito y cobrado desde "Nueva inscripción": se ofrece el comprobante. --}}
    @if (session('ofrecer_comprobante') && $puedeVerComprobante)
        <div class="alerta alerta--exito">
            Ya puede entregar el comprobante:
            <a href="{{ route('inscripciones.comprobante', $inscripcion) }}" target="_blank"><strong>Descargar comprobante de inscripción (PDF)</strong></a>
        </div>
    @endif

    <div class="card">
        <h2 class="card__titulo">Datos de la inscripción</h2>
        <p><strong>Folio:</strong> {{ $inscripcion->numero_folio }}</p>
        <p><strong>Alumno:</strong> {{ $inscripcion->alumno->usuario->nombre }} {{ $inscripcion->alumno->usuario->apellido }}</p>
        <p><strong>Curso:</strong> {{ $inscripcion->curso->nombre_curso }} ({{ $inscripcion->curso->casaCultura->nombre }})</p>
        <p><strong>Fecha de inscripción:</strong> {{ $inscripcion->fecha_inscripcion }}</p>
        <p><strong>Edad al inscribirse:</strong> {{ $inscripcion->edad_al_inscribirse ?: '—' }}</p>
        <p><strong>Costo del curso:</strong> ${{ number_format($inscripcion->curso->costo_inscripcion, 2) }} MXN</p>
        <p><strong>Costo acordado:</strong> ${{ number_format($inscripcion->costo_acordado, 2) }} MXN</p>
        <p><strong>Pago:</strong>
            @if ($inscripcion->estaPagada())
                <span class="badge badge--activo">Pagada</span>
                @if ((float) $inscripcion->costo_acordado == 0)
                    <span class="texto-suave">(beca completa, sin pago que registrar)</span>
                @endif
            @else
                <span class="badge badge--advertencia">Sin pagar</span>
            @endif
        </p>
        <p><strong>Situación de pago:</strong> <span class="badge badge--{{ $inscripcion->situacion_pago === 'BECADO' ? 'advertencia' : ($inscripcion->situacion_pago === 'DESCUENTO' ? 'inactivo' : 'activo') }}">{{ str_replace('_', ' ', $inscripcion->situacion_pago) }}</span></p>
        <p><strong>Estado:</strong> <span class="badge badge--{{ $inscripcion->estado === 'COMPLETADA' ? 'activo' : ($inscripcion->estado === 'RETIRADA' ? 'error' : 'advertencia') }}">{{ $inscripcion->estado }}</span></p>

        @if ($puedeVerComprobante)
            <a href="{{ route('inscripciones.comprobante', $inscripcion) }}" target="_blank" class="btn btn--secundario" style="margin-top:8px;display:inline-block;">
                Descargar comprobante de inscripción (PDF)
            </a>
        @endif

        @if (auth()->user()->rol === 'DIRECTOR')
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
                            <option value="PAGO_COMPLETO" @selected(old('situacion_pago', $inscripcion->situacion_pago) === 'PAGO_COMPLETO')>Pago completo</option>
                            <option value="BECADO" @selected(old('situacion_pago', $inscripcion->situacion_pago) === 'BECADO')>Becado</option>
                            <option value="DESCUENTO" @selected(old('situacion_pago', $inscripcion->situacion_pago) === 'DESCUENTO')>Con descuento</option>
                        </select>
                    </div>
                    <div class="form-grupo" style="margin-bottom:0;">
                        <label for="costo_acordado">Costo acordado (MXN)</label>
                        <input type="number" step="0.01" min="0" max="{{ number_format($inscripcion->curso->costo_inscripcion, 2, '.', '') }}" id="costo_acordado" name="costo_acordado"
                               value="{{ old('costo_acordado', number_format($inscripcion->costo_acordado, 2, '.', '')) }}">
                    </div>
                    <button type="submit" class="btn btn--secundario">Actualizar</button>
                </div>
                @error('costo_acordado')
                    <p class="ayuda" style="color:#b91c1c;">{{ $message }}</p>
                @enderror
            </form>
            <script>
                // Con pago completo el costo acordado es el del curso y no se edita.
                (function () {
                    const situacion = document.getElementById('situacion_pago');
                    const costo = document.getElementById('costo_acordado');
                    function aplicar() {
                        const completo = situacion.value === 'PAGO_COMPLETO';
                        costo.readOnly = completo;
                        if (completo) costo.value = costo.max;
                    }
                    situacion.addEventListener('change', aplicar);
                    aplicar();
                })();
            </script>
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
                            @if (auth()->user()->rol === 'DIRECTOR')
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
                                @if (auth()->user()->rol === 'DIRECTOR')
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
            {{-- Un solo pago por la cuota completa: el botón solo aparece mientras no esté pagada. --}}
            @if (auth()->user()->rol === 'DIRECTOR' && ! $inscripcion->estaPagada() && $inscripcion->estado !== 'RETIRADA')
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
            @endif
            @if (auth()->user()->rol === 'DIRECTOR')
                <form method="POST" action="{{ route('constancias.destroy', $inscripcion->constancia) }}" style="display:inline;" onsubmit="return confirm('¿Eliminar este reconocimiento?');">
                    @csrf @method('DELETE')
                    <button type="submit" class="btn btn--peligro btn--pequeno">Eliminar</button>
                </form>
            @endif
        @else
            <p class="texto-suave">Aún no se ha emitido un reconocimiento para esta inscripción.</p>
            @if (auth()->user()->rol === 'DIRECTOR')
                <a href="{{ route('constancias.create', ['id_inscripcion' => $inscripcion->id_inscripcion]) }}" class="btn btn--secundario btn--pequeno">Emitir reconocimiento</a>
            @endif
        @endif
    </div>

    <a href="{{ route('inscripciones.index') }}" class="btn btn--secundario">&larr; Volver</a>

    @if (auth()->user()->rol === 'DIRECTOR')
        <form method="POST" action="{{ route('inscripciones.destroy', $inscripcion) }}" style="display:inline;"
              onsubmit="return confirm('¿Eliminar esta inscripción? Esta acción no se puede deshacer.');">
            @csrf @method('DELETE')
            <button type="submit" class="btn btn--peligro">Eliminar inscripción</button>
        </form>
    @endif
@endsection
