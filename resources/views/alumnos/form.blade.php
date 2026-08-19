@extends('layouts.app')

@section('titulo', $alumno->exists ? 'Editar alumno' : 'Nuevo alumno')

@section('contenido')
    <div class="card">
        <form class="form form--ancho" method="POST" action="{{ $alumno->exists ? route('alumnos.update', $alumno) : route('alumnos.store') }}">
            @csrf
            @if ($alumno->exists) @method('PUT') @endif

            <h3 class="mt-0">Datos del alumno</h3>
            <div class="form-fila">
                <div class="form-grupo">
                    <label for="nombre">Nombre</label>
                    <input type="text" id="nombre" name="nombre" value="{{ old('nombre', $alumno->usuario->nombre ?? '') }}" required>
                </div>
                <div class="form-grupo">
                    <label for="apellido">Apellido</label>
                    <input type="text" id="apellido" name="apellido" value="{{ old('apellido', $alumno->usuario->apellido ?? '') }}" required>
                </div>
            </div>

            <div class="form-fila">
                <div class="form-grupo">
                    <label for="curp">CURP</label>
                    <input type="text" id="curp" name="curp" value="{{ old('curp', $alumno->curp ?? '') }}" maxlength="18" minlength="18" pattern="[A-Za-z0-9]{18}" title="La CURP debe tener exactamente 18 caracteres" style="text-transform:uppercase;" required>
                </div>
            </div>

            @unless ($alumno->exists)
                <div class="form-fila">
                    <div class="form-grupo">
                        <label for="fecha_nacimiento">Fecha de nacimiento</label>
                        <input type="date" id="fecha_nacimiento" name="fecha_nacimiento" value="{{ old('fecha_nacimiento') }}">
                    </div>
                    <div class="form-grupo">
                        <label for="genero">Género</label>
                        <select id="genero" name="genero">
                            <option value="">—</option>
                            <option value="MASCULINO" @selected(old('genero') === 'MASCULINO')>Masculino</option>
                            <option value="FEMENINO" @selected(old('genero') === 'FEMENINO')>Femenino</option>
                            <option value="OTRO" @selected(old('genero') === 'OTRO')>Otro</option>
                        </select>
                    </div>
                </div>
            @endunless

            <div class="form-fila">
                <div class="form-grupo">
                    <label for="direccion">Dirección actual</label>
                    <input type="text" id="direccion" name="direccion" value="{{ old('direccion', $alumno->usuario->direccion ?? '') }}">
                </div>
                <div class="form-grupo">
                    <label for="escolaridad">Escolaridad</label>
                    <input type="text" id="escolaridad" name="escolaridad" value="{{ old('escolaridad', $alumno->escolaridad) }}">
                </div>
                <div class="form-grupo">
                    <label for="ocupacion">Ocupación</label>
                    <input type="text" id="ocupacion" name="ocupacion" value="{{ old('ocupacion', $alumno->ocupacion) }}">
                </div>
            </div>

            <div class="form-fila">
                <div class="form-grupo">
                    <label for="telefono_1">Teléfono 1</label>
                    <input type="text" id="telefono_1" name="telefono_1" value="{{ old('telefono_1', $alumno->telefono_1) }}">
                </div>
                <div class="form-grupo">
                    <label for="telefono_2">Teléfono 2</label>
                    <input type="text" id="telefono_2" name="telefono_2" value="{{ old('telefono_2', $alumno->telefono_2) }}">
                </div>
                <div class="form-grupo">
                    <label for="telefono_emergencia">En caso de emergencia llamar al</label>
                    <input type="text" id="telefono_emergencia" name="telefono_emergencia" value="{{ old('telefono_emergencia', $alumno->telefono_emergencia) }}">
                </div>
            </div>

            <div class="form-fila">
                <div class="form-grupo">
                    <label for="grupo_indigena">Grupo indígena al que pertenece</label>
                    <input type="text" id="grupo_indigena" name="grupo_indigena" value="{{ old('grupo_indigena', $alumno->grupo_indigena ?? 'NINGUNO') }}">
                </div>
                <div class="form-grupo">
                    <label><input type="checkbox" name="padece_enfermedad" value="1" style="width:auto;display:inline-block;margin-right:6px;" @checked(old('padece_enfermedad', $alumno->padece_enfermedad))> Padece alguna enfermedad o alergia</label>
                    <input type="text" name="descripcion_enfermedad_alergia" placeholder="Describir enfermedad o alergia" value="{{ old('descripcion_enfermedad_alergia', $alumno->descripcion_enfermedad_alergia) }}" style="margin-top:8px;">
                </div>
            </div>

            <h3>Padre, madre o tutor</h3>
            <div class="form-fila">
                <div class="form-grupo">
                    <label for="nombre_padre_madre_tutor">Nombre del padre, madre o tutor</label>
                    <input type="text" id="nombre_padre_madre_tutor" name="nombre_padre_madre_tutor" value="{{ old('nombre_padre_madre_tutor', $alumno->nombre_padre_madre_tutor) }}">
                </div>
                <div class="form-grupo">
                    <label for="parentesco_tutor">Parentesco</label>
                    <select id="parentesco_tutor" name="parentesco_tutor">
                        <option value="">—</option>
                        <option value="PADRE" @selected(old('parentesco_tutor', $alumno->parentesco_tutor) === 'PADRE')>Padre</option>
                        <option value="MADRE" @selected(old('parentesco_tutor', $alumno->parentesco_tutor) === 'MADRE')>Madre</option>
                        <option value="TUTOR" @selected(old('parentesco_tutor', $alumno->parentesco_tutor) === 'TUTOR')>Tutor(a)</option>
                    </select>
                </div>
            </div>

            @if ($alumno->exists)
                <div class="form-grupo">
                    <label for="estado">Estado</label>
                    <select id="estado" name="estado">
                        <option value="ACTIVO" @selected(old('estado', $alumno->usuario->estado) === 'ACTIVO')>Activo</option>
                        <option value="INACTIVO" @selected(old('estado', $alumno->usuario->estado) === 'INACTIVO')>Inactivo</option>
                    </select>
                </div>
            @endif

            <button type="submit" class="btn">Guardar</button>
            <a href="{{ route('alumnos.index') }}" class="btn btn--secundario">Cancelar</a>
        </form>
    </div>
@endsection
