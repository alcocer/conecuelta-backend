@extends('layouts.app')

@section('titulo', $administrador->exists ? 'Editar administrador' : 'Nuevo administrador')

@section('contenido')
    <div class="card">
        <form class="form" method="POST" action="{{ $administrador->exists ? route('administradores.update', $administrador) : route('administradores.store') }}">
            @csrf
            @if ($administrador->exists) @method('PUT') @endif

            <div class="form-fila">
                <div class="form-grupo">
                    <label for="nombre">Nombre</label>
                    <input type="text" id="nombre" name="nombre" value="{{ old('nombre', $administrador->usuario->nombre ?? '') }}" required>
                </div>
                <div class="form-grupo">
                    <label for="apellido_paterno">Apellido paterno</label>
                    <input type="text" id="apellido_paterno" name="apellido_paterno" value="{{ old('apellido_paterno', $administrador->usuario->apellido_paterno ?? '') }}" required>
                </div>
                <div class="form-grupo">
                    <label for="apellido_materno">Apellido materno</label>
                    <input type="text" id="apellido_materno" name="apellido_materno" value="{{ old('apellido_materno', $administrador->usuario->apellido_materno ?? '') }}">
                </div>
            </div>

            @unless ($administrador->exists)
                <div class="form-grupo">
                    <label for="documento_identidad">Documento de identidad</label>
                    <input type="text" id="documento_identidad" name="documento_identidad" value="{{ old('documento_identidad') }}">
                </div>
            @endunless

            <div class="form-fila">
                <div class="form-grupo">
                    <label for="correo_electronico">Correo electrónico</label>
                    <input type="email" id="correo_electronico" name="correo_electronico" value="{{ old('correo_electronico', $administrador->usuario->correo_electronico ?? '') }}">
                </div>
                <div class="form-grupo">
                    <label for="telefono">Teléfono</label>
                    <input type="text" id="telefono" name="telefono" value="{{ old('telefono', $administrador->usuario->telefono ?? '') }}" maxlength="10" inputmode="numeric" pattern="[0-9]{10}" title="Debe contener exactamente 10 números" oninput="this.value = this.value.replace(/[^0-9]/g, '').slice(0, 10)">
                </div>
            </div>

            @unless ($administrador->exists)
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
                        <input type="text" id="usuario_login" name="usuario_login" value="{{ old('usuario_login', $administrador->usuario->usuario_login) }}" required>
                    </div>
                    <div class="form-grupo">
                        <label for="estado">Estado</label>
                        <select id="estado" name="estado">
                            <option value="ACTIVO" @selected(old('estado', $administrador->usuario->estado) === 'ACTIVO')>Activo</option>
                            <option value="INACTIVO" @selected(old('estado', $administrador->usuario->estado) === 'INACTIVO')>Inactivo</option>
                        </select>
                    </div>
                </div>
            @endunless

            <button type="submit" class="btn">Guardar</button>
            <a href="{{ route('administradores.index') }}" class="btn btn--secundario">Cancelar</a>
        </form>
    </div>

    @if ($administrador->exists)
        <div class="card">
            <h2 class="card__titulo">Restablecer contraseña</h2>
            <p class="texto-suave">Define una contraseña nueva para este usuario. No podrá ver la contraseña actual, solo reemplazarla.</p>
            <form class="form" method="POST" action="{{ route('administradores.restablecer', $administrador) }}"
                  onsubmit="return confirm('¿Restablecer la contraseña de {{ $administrador->usuario->nombre }}?');">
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
