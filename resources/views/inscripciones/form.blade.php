@extends('layouts.app')

@section('titulo', 'Nueva inscripción')

@section('contenido')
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
                            {{ $curso->nombre_curso }} — {{ $curso->casaCultura->nombre }} (${{ number_format($curso->costo_inscripcion, 2) }} MXN)
                        </option>
                    @endforeach
                </select>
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
            aplicarCurso(false);
        })();
    </script>
@endsection
