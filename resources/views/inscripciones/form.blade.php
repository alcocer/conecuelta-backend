@extends('layouts.app')

@section('titulo', 'Nueva inscripción')

@section('contenido')
    {{-- El alumno ya se había retirado de ese curso: en lugar de inscribirlo otra vez se reactiva su inscripción. --}}
    @if (session('inscripcion_retirada'))
        <div class="alerta alerta--error" role="alert">
            <p>{{ session('inscripcion_retirada')['mensaje'] }}</p>
            @error('estado') <p><strong>{{ $message }}</strong></p> @enderror
            <form method="POST" action="{{ route('inscripciones.reactivar', session('inscripcion_retirada')['id']) }}" style="margin-top:0.5rem;">
                @csrf
                <button type="submit" class="btn">Reactivar inscripción</button>
            </form>
        </div>
    @endif

    <div class="card">
        <form class="form" method="POST" action="{{ route('inscripciones.store') }}">
            @csrf

            <div class="form-grupo">
                <label for="id_alumno">Alumno</label>
                <select id="id_alumno" name="id_alumno" required>
                    <option value="">Seleccione...</option>
                    @foreach ($alumnos as $alumno)
                        <option value="{{ $alumno->id_alumno }}" @selected(old('id_alumno') == $alumno->id_alumno)>{{ $alumno->usuario->nombre }} {{ $alumno->usuario->apellido }}</option>
                    @endforeach
                </select>
            </div>

            <div class="form-grupo">
                <label for="id_curso">Curso / taller</label>
                <select id="id_curso" name="id_curso" required>
                    <option value="">Seleccione...</option>
                    @foreach ($cursos as $curso)
                        {{-- Fecha de inicio y costo del curso para llenar el formulario al elegirlo. --}}
                        <option value="{{ $curso->id_curso }}" @selected(old('id_curso') == $curso->id_curso)
                                data-fecha-inicio="{{ $curso->fecha_inicio ? \Illuminate\Support\Carbon::parse($curso->fecha_inicio)->toDateString() : '' }}"
                                data-costo="{{ number_format($curso->costo_inscripcion, 2, '.', '') }}">
                            {{ $curso->nombre_curso }} — {{ $curso->lugares_disponibles === null ? 'sin límite de cupo' : $curso->lugares_disponibles.' '.($curso->lugares_disponibles === 1 ? 'lugar disponible' : 'lugares disponibles') }} · {{ $curso->casaCultura->nombre }} (${{ number_format($curso->costo_inscripcion, 2) }} MXN)
                        </option>
                    @endforeach
                </select>
                <p class="ayuda" id="ayuda_choques" hidden>Los cursos que chocan con el horario del alumno aparecen como no disponibles.</p>
            </div>

            <div class="form-grupo">
                <label for="fecha_inscripcion">Fecha de inscripción</label>
                <input type="date" id="fecha_inscripcion" name="fecha_inscripcion" value="{{ old('fecha_inscripcion', now()->toDateString()) }}" required>
                <p class="ayuda">Se llena con la fecha de inicio del curso (hoy si no tiene); no puede ser anterior.</p>
            </div>

            <div class="form-fila">
                <div class="form-grupo">
                    <label for="situacion_pago">Situación de pago</label>
                    <select id="situacion_pago" name="situacion_pago" required>
                        <option value="PAGO_COMPLETO" @selected(old('situacion_pago') === 'PAGO_COMPLETO')>Pago completo</option>
                        <option value="BECADO" @selected(old('situacion_pago') === 'BECADO')>Becado</option>
                        <option value="DESCUENTO" @selected(old('situacion_pago') === 'DESCUENTO')>Con descuento</option>
                    </select>
                </div>
                <div class="form-grupo">
                    <label for="costo_acordado">Costo acordado (MXN)</label>
                    <input type="number" step="0.01" min="0" id="costo_acordado" name="costo_acordado" value="{{ old('costo_acordado') }}">
                    <p class="ayuda">Con pago completo es el costo del curso. Con beca o descuento se puede bajar, nunca subir.</p>
                </div>
            </div>

            {{-- Inscribir y cobrar en un solo paso: solo para quien puede registrar
                 pagos. El apartado usa las mismas reglas del módulo de Pagos; si
                 está cerrado, la inscripción se guarda sin pago. --}}
            @if ($puedeRegistrarPago)
                @php($pagoAbierto = old('registrar_pago') === '1')
                <input type="hidden" id="registrar_pago" name="registrar_pago" value="{{ $pagoAbierto ? 1 : 0 }}">
                <div id="pago_boton_caja" style="margin-bottom:16px;">
                    <button type="button" id="boton_pago" class="btn btn--secundario" aria-controls="apartado_pago" aria-expanded="{{ $pagoAbierto ? 'true' : 'false' }}">Registrar pago</button>
                </div>

                <div id="apartado_pago" @unless ($pagoAbierto) hidden @endunless>
                    <h3>Pago</h3>
                    <p class="ayuda texto-suave">Se registra junto con la inscripción, en una sola exhibición por el costo acordado completo.</p>
                    <div class="form-fila">
                        <div class="form-grupo">
                            <label for="pago_fecha_pago">Fecha de pago</label>
                            <input type="date" id="pago_fecha_pago" name="pago[fecha_pago]" value="{{ old('pago.fecha_pago', now()->toDateString()) }}" required>
                            @error('pago.fecha_pago') <div class="error">{{ $message }}</div> @enderror
                        </div>
                        <div class="form-grupo">
                            <label for="pago_monto">Monto (MXN)</label>
                            <input type="number" step="0.01" id="pago_monto" name="pago[monto]" value="{{ old('pago.monto') }}" readonly required>
                            <p class="ayuda">Es el costo acordado de la inscripción; no se puede modificar.</p>
                        </div>
                        <div class="form-grupo">
                            <label for="pago_metodo_pago">Método de pago</label>
                            <select id="pago_metodo_pago" name="pago[metodo_pago]" required>
                                @foreach (\App\Services\RegistroPagoService::METODOS as $m)
                                    <option value="{{ $m }}" @selected(old('pago.metodo_pago') === $m)>{{ $m }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                </div>
            @endif

            <button type="submit" class="btn">Registrar inscripción</button>
            <a href="{{ route('inscripciones.index') }}" class="btn btn--secundario">Cancelar</a>
        </form>
    </div>

    <script>
        // Al elegir el curso: fecha = inicio del curso (hoy si no tiene) y no
        // antes; costo acordado = costo del curso, fijo con pago completo y con
        // ese tope con beca o descuento. El servidor vuelve a validar todo.
        (function () {
            const curso = document.getElementById('id_curso');
            const fecha = document.getElementById('fecha_inscripcion');
            const situacion = document.getElementById('situacion_pago');
            const costo = document.getElementById('costo_acordado');
            const hoy = @json(now()->toDateString());

            function opcion() {
                return curso.options[curso.selectedIndex];
            }

            function aplicarCurso(cambioDeCurso) {
                const o = opcion();
                if (!o || !o.value) return;
                const inicio = o.dataset.fechaInicio;
                fecha.min = inicio || '';
                if (cambioDeCurso || !fecha.value || (inicio && fecha.value < inicio)) {
                    fecha.value = inicio || hoy;
                }
                costo.max = o.dataset.costo;
                if (cambioDeCurso || costo.value === '') {
                    costo.value = o.dataset.costo;
                }
                aplicarSituacion();
            }

            function aplicarSituacion() {
                const o = opcion();
                const completo = situacion.value === 'PAGO_COMPLETO';
                costo.readOnly = completo;
                if (completo && o && o.value) {
                    costo.value = o.dataset.costo;
                }
            }

            curso.addEventListener('change', () => aplicarCurso(true));
            situacion.addEventListener('change', aplicarSituacion);

            // Al elegir al alumno, los cursos que chocan con el horario de sus
            // otras inscripciones activas quedan como no disponibles (y si el
            // elegido choca, se quita). El servidor vuelve a revisarlo.
            const alumno = document.getElementById('id_alumno');
            const ayudaChoques = document.getElementById('ayuda_choques');
            const choques = @json((object) ($choques ?? []));
            Array.from(curso.options).forEach(o => { o.dataset.texto = o.textContent.trim(); });

            function aplicarAlumno() {
                const delAlumno = choques[alumno.value] || {};
                let alguno = false;
                Array.from(curso.options).forEach(o => {
                    if (!o.value) return;
                    const choque = delAlumno[o.value];
                    o.disabled = Boolean(choque);
                    o.textContent = choque ? o.dataset.texto + ' — No disponible: choca con ' + choque : o.dataset.texto;
                    alguno = alguno || Boolean(choque);
                });
                ayudaChoques.hidden = !alguno;
                if (opcion() && opcion().disabled) {
                    curso.value = '';
                }
            }

            alumno.addEventListener('change', aplicarAlumno);
            aplicarAlumno();
            aplicarCurso(false);

            // Apartado "Registrar pago": el monto es siempre el costo acordado
            // y con beca completa ($0) el botón no aparece. Cerrado, sus campos
            // se desactivan y no se envían.
            const boton = document.getElementById('boton_pago');
            if (!boton) return;
            const cajaBoton = document.getElementById('pago_boton_caja');
            const apartado = document.getElementById('apartado_pago');
            const registrar = document.getElementById('registrar_pago');
            const monto = document.getElementById('pago_monto');

            function costoCero() {
                return costo.value !== '' && Math.round(parseFloat(costo.value) * 100) === 0;
            }

            function abrir(abierto) {
                apartado.hidden = !abierto;
                registrar.value = abierto ? '1' : '0';
                boton.setAttribute('aria-expanded', abierto ? 'true' : 'false');
                apartado.querySelectorAll('input, select').forEach(c => c.disabled = !abierto);
            }

            function aplicarPago() {
                monto.value = costo.value;
                const cero = costoCero();
                cajaBoton.hidden = cero;
                if (cero) abrir(false);
            }

            boton.addEventListener('click', () => abrir(apartado.hidden));
            curso.addEventListener('change', aplicarPago);
            situacion.addEventListener('change', aplicarPago);
            costo.addEventListener('input', aplicarPago);
            abrir(!apartado.hidden);
            aplicarPago();
        })();
    </script>
@endsection
