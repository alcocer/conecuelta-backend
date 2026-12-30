@extends('layouts.app')

@section('titulo', $curso->exists ? 'Editar curso' : 'Nuevo curso')

@section('contenido')
    <div class="card">
        <form class="form" method="POST" action="{{ $curso->exists ? route('cursos.update', $curso) : route('cursos.store') }}" enctype="multipart/form-data">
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
                    @error('fecha_inicio') <div class="error">{{ $message }}</div> @enderror
                </div>
                <div class="form-grupo">
                    <label for="fecha_fin">Fecha de fin</label>
                    <input type="date" id="fecha_fin" name="fecha_fin" value="{{ old('fecha_fin', optional($curso->fecha_fin)->format('Y-m-d')) }}">
                    @error('fecha_fin') <div class="error">{{ $message }}</div> @enderror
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

            {{-- Días de clase: se revisan junto con el horario para que el maestro no tenga dos cursos a la vez. --}}
            <div class="form-grupo">
                <label id="dias_titulo">Días de clase</label>
                @php $diasMarcados = session()->hasOldInput() ? old('dias', []) : $curso->dias; @endphp
                <div class="flex flex-wrap gap-x-6 gap-y-2.5" role="group" aria-labelledby="dias_titulo">
                    @foreach (\App\Models\Curso::DIAS as $clave => $nombre)
                        <label class="flex items-center gap-2 text-sm text-gray-800 cursor-pointer">
                            <input type="checkbox" name="dias[]" value="{{ $clave }}" class="!w-4 !h-4 !p-0 !m-0 shrink-0 accent-primario cursor-pointer" @checked(in_array($clave, $diasMarcados, true))>
                            <span>{{ $nombre }}</span>
                        </label>
                    @endforeach
                </div>
                @error('dias') <div class="error">{{ $message }}</div> @enderror
                @error('dias.*') <div class="error">{{ $message }}</div> @enderror
            </div>

            {{-- Horas en formato de 24 horas (HH:MM); un curso activo necesita fechas, días y horario. --}}
            <div class="form-fila">
                <div class="form-grupo">
                    <label for="hora_inicio">Hora inicio</label>
                    <input type="time" id="hora_inicio" name="hora_inicio" value="{{ old('hora_inicio', \App\Models\Curso::horaCorta($curso->hora_inicio)) }}">
                    @error('hora_inicio') <div class="error">{{ $message }}</div> @enderror
                </div>
                <div class="form-grupo">
                    <label for="hora_fin">Hora fin</label>
                    <input type="time" id="hora_fin" name="hora_fin" value="{{ old('hora_fin', \App\Models\Curso::horaCorta($curso->hora_fin)) }}">
                    @error('hora_fin') <div class="error">{{ $message }}</div> @enderror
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
                    @error('estado') <div class="error">{{ $message }}</div> @enderror
                </div>
            </div>

            <div class="form-grupo">
                <label for="carta_compromiso">Carta compromiso</label>
                <input type="file" id="carta_compromiso" name="carta_compromiso" accept=".pdf,.jpg,.jpeg,.png">
                <div class="ayuda">Opcional. PDF, JPG o PNG de hasta 5 MB.@if ($curso->exists && $curso->tiene_carta_compromiso) Si subes otra, reemplaza a la actual. <a href="{{ route('cursos.carta', $curso) }}" target="_blank">Ver carta actual</a>@endif</div>
                @error('carta_compromiso') <div class="error">{{ $message }}</div> @enderror
            </div>

            <button type="submit" class="btn">Guardar</button>
            <a href="{{ route('cursos.index') }}" class="btn btn--secundario">Cancelar</a>
        </form>
    </div>
@endsection
