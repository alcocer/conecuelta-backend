@extends('layouts.app')

@section('titulo', $curso->exists ? 'Editar curso' : 'Nuevo curso')

@section('contenido')
    <div class="card">
        <form class="form" method="POST" action="{{ $curso->exists ? route('cursos.update', $curso) : route('cursos.store') }}">
            @csrf
            @if ($curso->exists) @method('PUT') @endif

            <div class="form-grupo">
                <label for="nombre_curso">Nombre del curso / taller</label>
                <input type="text" id="nombre_curso" name="nombre_curso" value="{{ old('nombre_curso', $curso->nombre_curso) }}" pattern="[A-Za-zÁÉÍÓÚÜÑáéíóúüñ\s]+" title="Solo se permiten letras" oninput="this.value = this.value.replace(/[^A-Za-zÁÉÍÓÚÜÑáéíóúüñ\s]/g, '')" required>
            </div>

            <div class="form-grupo">
                <label for="disciplina_artistica">Disciplina artística</label>
                <input type="text" id="disciplina_artistica" name="disciplina_artistica" value="{{ old('disciplina_artistica', $curso->disciplina_artistica) }}">
            </div>

            <div class="form-fila">
                <div class="form-grupo">
                    <label for="id_casa_cultura">Casa de cultura</label>
                    <select id="id_casa_cultura" name="id_casa_cultura" required>
                        @foreach ($casas as $casa)
                            <option value="{{ $casa->id_casa_cultura }}" @selected(old('id_casa_cultura', $curso->id_casa_cultura) == $casa->id_casa_cultura)>{{ $casa->nombre }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="form-grupo">
                    <label for="id_maestro">Instructor</label>
                    <select id="id_maestro" name="id_maestro" required>
                        @foreach ($maestros as $maestro)
                            <option value="{{ $maestro->id_maestro }}" @selected(old('id_maestro', $curso->id_maestro) == $maestro->id_maestro)>{{ $maestro->usuario->nombre }} {{ $maestro->usuario->apellido }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div class="form-fila">
                <div class="form-grupo">
                    <label for="fecha_inicio">Fecha de inicio</label>
                    <input type="date" id="fecha_inicio" name="fecha_inicio" value="{{ old('fecha_inicio', optional($curso->fecha_inicio)->format('Y-m-d')) }}">
                </div>
                <div class="form-grupo">
                    <label for="fecha_fin">Fecha de fin</label>
                    <input type="date" id="fecha_fin" name="fecha_fin" value="{{ old('fecha_fin', optional($curso->fecha_fin)->format('Y-m-d')) }}">
                </div>
                <div class="form-grupo">
                    <label for="periodo">Período</label>
                    <select id="periodo" name="periodo" required>
                        @foreach (['ENERO-JULIO', 'JULIO-AGOSTO', 'AGOSTO-DICIEMBRE'] as $p)
                            <option value="{{ $p }}" @selected(old('periodo', $curso->periodo) === $p)>{{ $p }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div class="form-fila">
                <div class="form-grupo">
                    <label for="dias_clase">Días de clase</label>
                    <input type="text" id="dias_clase" name="dias_clase" placeholder="Lunes, Miércoles, Viernes" value="{{ old('dias_clase', $curso->dias_clase) }}">
                </div>
                <div class="form-grupo">
                    <label for="hora_inicio">Hora inicio</label>
                    <input type="time" id="hora_inicio" name="hora_inicio" value="{{ old('hora_inicio', $curso->hora_inicio) }}">
                </div>
                <div class="form-grupo">
                    <label for="hora_fin">Hora fin</label>
                    <input type="time" id="hora_fin" name="hora_fin" value="{{ old('hora_fin', $curso->hora_fin) }}">
                </div>
            </div>

            <div class="form-fila">
                <div class="form-grupo">
                    <label for="cupo_maximo">Cupo máximo</label>
                    <input type="number" id="cupo_maximo" name="cupo_maximo" min="1" value="{{ old('cupo_maximo', $curso->cupo_maximo) }}">
                </div>
                <div class="form-grupo">
                    <label for="costo_inscripcion">Costo de inscripción (MXN)</label>
                    <input type="number" step="0.01" id="costo_inscripcion" name="costo_inscripcion" value="{{ old('costo_inscripcion', $curso->costo_inscripcion) }}">
                </div>
                <div class="form-grupo">
                    <label for="estado">Estado</label>
                    <select id="estado" name="estado">
                        @foreach (['ACTIVO', 'FINALIZADO', 'CANCELADO'] as $e)
                            <option value="{{ $e }}" @selected(old('estado', $curso->estado ?? 'ACTIVO') === $e)>{{ $e }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <button type="submit" class="btn">Guardar</button>
            <a href="{{ route('cursos.index') }}" class="btn btn--secundario">Cancelar</a>
        </form>
    </div>
@endsection
