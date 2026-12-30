@extends('layouts.app')

@section('titulo', 'Registrar pago')

@section('contenido')
    <div class="card">
        <form class="form" method="POST" action="{{ route('pagos.store') }}">
            @csrf

            <p class="ayuda texto-suave">Cada inscripción se paga en una sola exhibición, por su costo acordado completo. Solo aparecen las inscripciones que todavía no están pagadas.</p>

            <div class="form-grupo">
                <label for="id_inscripcion">Inscripción</label>
                <select id="id_inscripcion" name="id_inscripcion" required>
                    <option value="">Seleccione...</option>
                    @foreach ($inscripciones as $i)
                        <option value="{{ $i->id_inscripcion }}" @selected(old('id_inscripcion', $seleccionada) == $i->id_inscripcion)
                                data-costo="{{ number_format($i->costo_acordado, 2, '.', '') }}">
                            {{ $i->numero_folio }} — {{ $i->alumno->usuario->nombre }} {{ $i->alumno->usuario->apellido }} ({{ $i->curso->nombre_curso }}) — ${{ number_format($i->costo_acordado, 2) }}
                        </option>
                    @endforeach
                </select>
                @if ($inscripciones->isEmpty())
                    <p class="ayuda">No hay inscripciones pendientes de pago.</p>
                @endif
            </div>

            <div class="form-fila">
                <div class="form-grupo">
                    <label for="fecha_pago">Fecha de pago</label>
                    <input type="date" id="fecha_pago" name="fecha_pago" value="{{ old('fecha_pago', now()->toDateString()) }}" required>
                    @error('fecha_pago') <div class="error">{{ $message }}</div> @enderror
                </div>
                <div class="form-grupo">
                    <label for="monto">Monto (MXN)</label>
                    <input type="number" step="0.01" id="monto" name="monto" value="{{ old('monto') }}" readonly required>
                    <p class="ayuda">Es el costo acordado de la inscripción; no se puede modificar.</p>
                </div>
                <div class="form-grupo">
                    <label for="metodo_pago">Método de pago</label>
                    <select id="metodo_pago" name="metodo_pago">
                        @foreach (['EFECTIVO', 'TRANSFERENCIA', 'DEPOSITO'] as $m)
                            <option value="{{ $m }}" @selected(old('metodo_pago') === $m)>{{ $m }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <button type="submit" class="btn">Registrar pago</button>
            <a href="{{ route('pagos.index') }}" class="btn btn--secundario">Cancelar</a>
        </form>
    </div>

    <script>
        // El monto es siempre el costo acordado de la inscripción elegida (el
        // servidor también lo exige).
        (function () {
            const inscripcion = document.getElementById('id_inscripcion');
            const monto = document.getElementById('monto');
            function aplicar() {
                const o = inscripcion.options[inscripcion.selectedIndex];
                monto.value = o && o.value ? o.dataset.costo : '';
            }
            inscripcion.addEventListener('change', aplicar);
            aplicar();
        })();
    </script>
@endsection
