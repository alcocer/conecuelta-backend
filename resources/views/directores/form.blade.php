@extends('layouts.app')

@section('titulo', $director->exists ? 'Editar director' : 'Nuevo director')

@section('contenido')
    <div class="card">
        <form class="form" method="POST" action="{{ $director->exists ? route('directores.update', $director) : route('directores.store') }}">
            @csrf
            @if ($director->exists) @method('PUT') @endif

            <div class="form-fila">
                <div class="form-grupo">
                    <label for="nombre">Nombre</label>
                    <input type="text" id="nombre" name="nombre" value="{{ old('nombre', $director->usuario->nombre ?? '') }}" required>
                </div>
                <div class="form-grupo">
                    <label for="apellido_paterno">Apellido paterno</label>
                    <input type="text" id="apellido_paterno" name="apellido_paterno" value="{{ old('apellido_paterno', $director->usuario->apellido_paterno ?? '') }}" required>
                </div>
                <div class="form-grupo">
                    <label for="apellido_materno">Apellido materno</label>
                    <input type="text" id="apellido_materno" name="apellido_materno" value="{{ old('apellido_materno', $director->usuario->apellido_materno ?? '') }}">
                </div>
            </div>

            <div class="form-grupo">
                <label for="curp">CURP</label>
                <input type="text" id="curp" name="curp" value="{{ old('curp', $director->usuario->documento_identidad ?? '') }}" maxlength="18" minlength="18" pattern="[A-Za-z0-9]{18}" title="La CURP debe tener exactamente 18 caracteres" style="text-transform:uppercase;" oninput="this.value = this.value.toUpperCase()">
            </div>

            @include('partials.datos-laborales', ['registro' => $director])

            <div class="form-fila">
                <div class="form-grupo">
                    <label for="correo_electronico">Correo electrónico</label>
                    <input type="email" id="correo_electronico" name="correo_electronico" value="{{ old('correo_electronico', $director->usuario->correo_electronico ?? '') }}" required>
                </div>
                <div class="form-grupo">
                    <label for="telefono">Teléfono *</label>
                    <input type="text" id="telefono" name="telefono" value="{{ old('telefono', $director->usuario->telefono ?? '') }}" maxlength="10" inputmode="numeric" pattern="[0-9]{10}" title="Debe contener exactamente 10 números" oninput="this.value = this.value.replace(/[^0-9]/g, '').slice(0, 10)" required>
                </div>
            </div>

            @include('partials.direccion', ['origen' => $director->usuario])

            @unless ($director->exists)
                <div class="form-fila">
                    <div class="form-grupo">
                        <label for="usuario_login">Usuario de acceso</label>
                        <input type="text" id="usuario_login" name="usuario_login" value="{{ old('usuario_login') }}" required>
                    </div>
                    <div class="form-grupo">
                        <label for="contrasena">Contraseña</label>
                        <input type="password" id="contrasena" name="contrasena" required>
                    </div>
                </div>
            @else
                <div class="form-fila">
                    <div class="form-grupo">
                        <label for="usuario_login">Usuario de acceso</label>
                        <input type="text" id="usuario_login" name="usuario_login" value="{{ old('usuario_login', $director->usuario->usuario_login) }}" required>
                    </div>
                    <div class="form-grupo">
                        <label for="estado">Estado</label>
                        <select id="estado" name="estado">
                            <option value="ACTIVO" @selected(old('estado', $director->usuario->estado) === 'ACTIVO')>Activo</option>
                            <option value="INACTIVO" @selected(old('estado', $director->usuario->estado) === 'INACTIVO')>Inactivo</option>
                        </select>
                        <x-motivo-baja :estado-actual="$director->usuario->estado" />
                    </div>
                </div>
            @endunless

            <div class="form-fila">
                <div class="form-grupo">
                    <label for="id_casa_cultura">Casa de cultura que dirige</label>
                    <select id="id_casa_cultura" name="id_casa_cultura" required>
                        @foreach ($casas as $casa)
                            <option value="{{ $casa->id_casa_cultura }}" @selected(old('id_casa_cultura', $director->id_casa_cultura ?? null) == $casa->id_casa_cultura)>{{ $casa->nombre }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="form-grupo">
                    <label for="numero_nombramiento">Número de nombramiento</label>
                    <input type="text" id="numero_nombramiento" name="numero_nombramiento" value="{{ old('numero_nombramiento', $director->numero_nombramiento) }}">
                </div>
            </div>

            @unless ($director->exists)
                <div class="form-grupo">
                    <label for="fecha_inicio_cargo">Fecha de inicio de cargo</label>
                    <input type="date" id="fecha_inicio_cargo" name="fecha_inicio_cargo" value="{{ old('fecha_inicio_cargo') }}">
                </div>
            @endunless

            <button type="submit" class="btn">Guardar</button>
            <a href="{{ route('directores.index') }}" class="btn btn--secundario">Cancelar</a>
        </form>
    </div>

    @if ($director->exists && auth()->user()->rol === 'ADMINISTRADOR')
        <div class="card">
            <h2 class="card__titulo">Restablecer contraseña</h2>
            <p class="texto-suave">Define una contraseña nueva para este usuario. No podrá ver la contraseña actual, solo reemplazarla.</p>
            <form class="form" method="POST" action="{{ route('directores.restablecer', $director) }}"
                  onsubmit="return confirm('¿Restablecer la contraseña de {{ $director->usuario->nombre }}?');">
                @csrf
                <div class="form-fila">
                    <div class="form-grupo">
                        <label for="contrasena">Nueva contraseña</label>
                        <input type="password" id="contrasena" name="contrasena" minlength="6" required>
                    </div>
                    <div class="form-grupo">
                        <label for="contrasena_confirmation">Confirmar contraseña</label>
                        <input type="password" id="contrasena_confirmation" name="contrasena_confirmation" minlength="6" required>
                    </div>
                </div>
                <button type="submit" class="btn btn--secundario">Restablecer contraseña</button>
            </form>
        </div>
    @endif
@endsection
