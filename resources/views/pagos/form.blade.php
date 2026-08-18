@extends('layouts.app')

@section('titulo', 'Registrar pago')

@section('contenido')
    <div class="card">
        <form class="form" method="POST" action="{{ route('pagos.store') }}">
            @csrf

            <div class="form-grupo">
                <label for="id_inscripcion">Inscripción</label>
                <select id="id_inscripcion" name="id_inscripcion" required>
                    <option value="">Seleccione...</option>
                    @foreach ($inscripciones as $i)
                        <option value="{{ $i->id_inscripcion }}" @selected($seleccionada == $i->id_inscripcion)>
                            {{ $i->numero_folio }} — {{ $i->alumno->usuario->nombre }} {{ $i->alumno->usuario->apellido }} ({{ $i->curso->nombre_curso }})
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="form-fila">
                <div class="form-grupo">
                    <label for="fecha_pago">Fecha de pago</label>
                    <input type="date" id="fecha_pago" name="fecha_pago" value="{{ old('fecha_pago', now()->toDateString()) }}" required>
                </div>
                <div class="form-grupo">
                    <label for="monto">Monto (MXN)</label>
                    <input type="number" step="0.01" id="monto" name="monto" value="{{ old('monto') }}" required>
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
@endsection
