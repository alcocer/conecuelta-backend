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

            <div class="form-grupo">
                <label for="curp">CURP</label>
                <input type="text" id="curp" name="curp" value="{{ old('curp', $administrador->usuario->documento_identidad ?? '') }}" maxlength="18" minlength="18" pattern="[A-Za-z0-9]{18}" title="La CURP debe tener exactamente 18 caracteres" style="text-transform:uppercase;" oninput="this.value = this.value.toUpperCase()">
            </div>

            @include('partials.datos-laborales', ['registro' => $administrador])

            <div class="form-fila">
                <div class="form-grupo">
                    <label for="correo_electronico">Correo electrónico</label>
                    <input type="email" id="correo_electronico" name="correo_electronico" value="{{ old('correo_electronico', $administrador->usuario->correo_electronico ?? '') }}" required>
                </div>
                <div class="form-grupo">
                    <label for="telefono">Teléfono *</label>
                    <input type="text" id="telefono" name="telefono" value="{{ old('telefono', $administrador->usuario->telefono ?? '') }}" maxlength="10" inputmode="numeric" pattern="[0-9]{10}" title="Debe contener exactamente 10 números" oninput="this.value = this.value.replace(/[^0-9]/g, '').slice(0, 10)" required>
                </div>
            </div>

            @include('partials.direccion', ['origen' => $administrador->usuario])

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
                    @if ($administrador->es_general)
                        <div class="form-grupo">
                            <label>Estado</label>
                            <p class="ayuda">Es el administrador general: siempre está activo y tiene todas las áreas.</p>
                        </div>
                    @else
                        <div class="form-grupo">
                            <label for="estado">Estado</label>
                            <select id="estado" name="estado">
                                <option value="ACTIVO" @selected(old('estado', $administrador->usuario->estado) === 'ACTIVO')>Activo</option>
                                <option value="INACTIVO" @selected(old('estado', $administrador->usuario->estado) === 'INACTIVO')>Inactivo</option>
                            </select>
                            <x-motivo-baja :estado-actual="$administrador->usuario->estado" />
                        </div>
                    @endif
                </div>
            @endunless

            @unless ($administrador->es_general)
                {{-- Permisos por área: solo verá y usará las áreas marcadas. --}}
                <h3>Áreas a las que tiene acceso</h3>
                <p class="ayuda texto-suave">En Maestros, Cursos, Tutores, Alumnos, Inscripciones, Pagos, Asistencia y Reconocimientos el administrador solo consulta; las altas y los cambios los hace el director de cada casa.</p>
                <input type="hidden" name="areas_enviadas" value="1">
                @php $marcadas = old('areas_enviadas') ? old('areas', []) : $areasMarcadas; @endphp
                {{-- Rejilla propia: 1 columna en celular, 2 en tableta y 3 en pantalla ancha.
                     El checkbox anula el ancho y el relleno que el layout da a todos los input. --}}
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-x-6 gap-y-2.5 mb-5">
                    @foreach ($areas as $clave => $nombre)
                        <label class="flex items-center gap-2 text-sm text-gray-800 cursor-pointer">
                            <input type="checkbox" name="areas[]" value="{{ $clave }}" class="!w-4 !h-4 !p-0 !m-0 shrink-0 accent-primario cursor-pointer" @checked(in_array($clave, $marcadas, true))>
                            <span>{{ $nombre }}</span>
                        </label>
                    @endforeach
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
