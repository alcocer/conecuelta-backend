@extends('layouts.app')

@section('titulo', $maestro->exists ? 'Editar maestro' : 'Nuevo maestro')

@section('contenido')
    <div class="card">
        <form class="form form--ancho" method="POST" enctype="multipart/form-data"
              action="{{ $maestro->exists ? route('maestros.update', $maestro) : route('maestros.store') }}">
            @csrf

            <h3 class="mt-0">Datos personales</h3>
            <div class="form-fila">
                <div class="form-grupo">
                    <label for="nombre">Nombre</label>
                    <input type="text" id="nombre" name="nombre" value="{{ old('nombre', $maestro->usuario->nombre ?? '') }}" pattern="[A-Za-zÁÉÍÓÚÜÑáéíóúüñ\s]+" title="Solo se permiten letras" oninput="this.value = this.value.replace(/[^A-Za-zÁÉÍÓÚÜÑáéíóúüñ\s]/g, '')" required>
                </div>
                <div class="form-grupo">
                    <label for="apellido_paterno">Apellido paterno</label>
                    <input type="text" id="apellido_paterno" name="apellido_paterno" value="{{ old('apellido_paterno', $maestro->usuario->apellido_paterno ?? '') }}" pattern="[A-Za-zÁÉÍÓÚÜÑáéíóúüñ\s]+" title="Solo se permiten letras" oninput="this.value = this.value.replace(/[^A-Za-zÁÉÍÓÚÜÑáéíóúüñ\s]/g, '')" required>
                </div>
                <div class="form-grupo">
                    <label for="apellido_materno">Apellido materno</label>
                    <input type="text" id="apellido_materno" name="apellido_materno" value="{{ old('apellido_materno', $maestro->usuario->apellido_materno ?? '') }}" pattern="[A-Za-zÁÉÍÓÚÜÑáéíóúüñ\s]+" title="Solo se permiten letras" oninput="this.value = this.value.replace(/[^A-Za-zÁÉÍÓÚÜÑáéíóúüñ\s]/g, '')">
                </div>
            </div>

            @unless ($maestro->exists)
                <div class="form-fila">
                    <div class="form-grupo">
                        <label for="documento_identidad">Documento de identidad</label>
                        <input type="text" id="documento_identidad" name="documento_identidad" value="{{ old('documento_identidad') }}">
                    </div>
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
                            <option value="PREFIERO NO DECIRLO" @selected(old('genero') === 'PREFIERO NO DECIRLO')>Prefiero no decirlo</option>
                        </select>
                    </div>
                </div>
                <div class="form-fila">
                    <div class="form-grupo">
                        <label for="foto">Fotografía</label>
                        <input type="file" id="foto" name="foto" accept="image/*">
                        <p class="ayuda">Se guarda al presionar "Guardar". También se puede subir o cambiar más tarde desde la ficha del maestro.</p>
                    </div>
                </div>
            @endunless

            <div class="form-fila">
                <div class="form-grupo">
                    <label for="direccion">Dirección</label>
                    <input type="text" id="direccion" name="direccion" value="{{ old('direccion', $maestro->usuario->direccion ?? '') }}">
                </div>
                <div class="form-grupo">
                    <label for="telefono">Teléfono</label>
                    <input type="text" id="telefono" name="telefono" value="{{ old('telefono', $maestro->usuario->telefono ?? '') }}" maxlength="10" inputmode="numeric" pattern="[0-9]{10}" title="Debe contener exactamente 10 números" oninput="this.value = this.value.replace(/[^0-9]/g, '').slice(0, 10)">
                </div>
                <div class="form-grupo">
                    <label for="correo_electronico">Correo electrónico</label>
                    <input type="email" id="correo_electronico" name="correo_electronico" value="{{ old('correo_electronico', $maestro->usuario->correo_electronico ?? '') }}">
                </div>
            </div>

            @unless ($maestro->exists)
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
                        <input type="text" id="usuario_login" name="usuario_login" value="{{ old('usuario_login', $maestro->usuario->usuario_login) }}" required>
                    </div>
                    <div class="form-grupo">
                        <label for="estado">Estado</label>
                        <select id="estado" name="estado">
                            <option value="ACTIVO" @selected(old('estado', $maestro->usuario->estado) === 'ACTIVO')>Activo</option>
                            <option value="INACTIVO" @selected(old('estado', $maestro->usuario->estado) === 'INACTIVO')>Inactivo</option>
                        </select>
                    </div>
                </div>
            @endunless

            <h3>Datos profesionales</h3>
            <div class="form-fila">
                <div class="form-grupo">
                    <label for="id_casa_cultura">Casa de cultura</label>
                    <select id="id_casa_cultura" name="id_casa_cultura" required>
                        @foreach ($casas as $casa)
                            <option value="{{ $casa->id_casa_cultura }}" @selected(old('id_casa_cultura', $maestro->id_casa_cultura ?? null) == $casa->id_casa_cultura)>{{ $casa->nombre }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="form-grupo">
                    <label for="numero_empleado">Número de empleado</label>
                    <input type="text" id="numero_empleado" name="numero_empleado" value="{{ old('numero_empleado', $maestro->numero_empleado) }}">
                </div>
                <div class="form-grupo">
                    <label for="numero_contrato">Número de contrato</label>
                    <input type="text" id="numero_contrato" name="numero_contrato" value="{{ old('numero_contrato', $maestro->numero_contrato) }}">
                </div>
            </div>

            <div class="form-fila">
                <div class="form-grupo">
                    <label for="especialidad_artistica">Especialidad artística</label>
                    <input type="text" id="especialidad_artistica" name="especialidad_artistica" value="{{ old('especialidad_artistica', $maestro->especialidad_artistica) }}">
                </div>
                <div class="form-grupo">
                    <label for="tipo_contrato">Tipo de contrato</label>
                    <select id="tipo_contrato" name="tipo_contrato">
                        @foreach (['INDEPENDIENTE', 'DE_CONTRATO', 'INBAL'] as $t)
                            <option value="{{ $t }}" @selected(old('tipo_contrato', $maestro->tipo_contrato) === $t)>{{ str_replace('_', ' ', $t) }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div class="form-fila">
                <div class="form-grupo">
                    <label for="formacion_academica">Formación académica</label>
                    <input type="text" id="formacion_academica" name="formacion_academica" value="{{ old('formacion_academica', $maestro->formacion_academica) }}">
                </div>
                <div class="form-grupo">
                    <label for="fecha_contratacion">Fecha de contratación</label>
                    <input type="date" id="fecha_contratacion" name="fecha_contratacion" value="{{ old('fecha_contratacion', optional($maestro->fecha_contratacion)->format('Y-m-d')) }}">
                </div>
                <div class="form-grupo">
                    <label for="horas_asignadas">Horas asignadas</label>
                    <input type="number" id="horas_asignadas" name="horas_asignadas" min="0" value="{{ old('horas_asignadas', $maestro->horas_asignadas) }}">
                </div>
            </div>

            <div class="form-fila">
                <div class="form-grupo">
                    <label for="curp">CURP</label>
                    <input type="text" id="curp" name="curp" maxlength="18" value="{{ old('curp', $maestro->curp) }}">
                </div>
                <div class="form-grupo">
                    <label for="ine_numero">Clave de elector (INE)</label>
                    <input type="text" id="ine_numero" name="ine_numero" value="{{ old('ine_numero', $maestro->ine_numero) }}">
                </div>
            </div>

            <div class="form-grupo">
                <label for="semblanza">Semblanza</label>
                <textarea id="semblanza" name="semblanza" rows="3">{{ old('semblanza', $maestro->semblanza) }}</textarea>
            </div>

            <h3>Documentos</h3>
            <p class="ayuda texto-suave">Archivos PDF, JPG o PNG, máximo 5 MB cada uno. Al subir un documento nuevo se reemplaza el anterior.</p>
            <div class="form-fila">
                <div class="form-grupo">
                    <label for="ine_documento">INE (escaneo)</label>
                    <input type="file" id="ine_documento" name="ine_documento" accept=".pdf,.jpg,.jpeg,.png">
                    @if ($maestro->exists && $maestro->ine_documento)
                        <div class="ayuda"><a href="{{ route('maestros.documento', [$maestro, 'ine_documento']) }}" target="_blank">Ver documento actual</a></div>
                    @endif
                </div>
                <div class="form-grupo">
                    <label for="comprobante_domicilio">Comprobante de domicilio</label>
                    <input type="file" id="comprobante_domicilio" name="comprobante_domicilio" accept=".pdf,.jpg,.jpeg,.png">
                    @if ($maestro->exists && $maestro->comprobante_domicilio)
                        <div class="ayuda"><a href="{{ route('maestros.documento', [$maestro, 'comprobante_domicilio']) }}" target="_blank">Ver documento actual</a></div>
                    @endif
                </div>
                <div class="form-grupo">
                    <label for="hoja_trayectoria">Hoja de trayectoria</label>
                    <input type="file" id="hoja_trayectoria" name="hoja_trayectoria" accept=".pdf,.jpg,.jpeg,.png">
                    @if ($maestro->exists && $maestro->hoja_trayectoria)
                        <div class="ayuda"><a href="{{ route('maestros.documento', [$maestro, 'hoja_trayectoria']) }}" target="_blank">Ver documento actual</a></div>
                    @endif
                </div>
            </div>
            <div class="form-fila">
                <div class="form-grupo">
                    <label for="carta_compromiso_1">Carta compromiso 1</label>
                    <input type="file" id="carta_compromiso_1" name="carta_compromiso_1" accept=".pdf,.jpg,.jpeg,.png">
                    @if ($maestro->exists && $maestro->carta_compromiso_1)
                        <div class="ayuda"><a href="{{ route('maestros.documento', [$maestro, 'carta_compromiso_1']) }}" target="_blank">Ver documento actual</a></div>
                    @endif
                </div>
                <div class="form-grupo">
                    <label for="carta_compromiso_2">Carta compromiso 2</label>
                    <input type="file" id="carta_compromiso_2" name="carta_compromiso_2" accept=".pdf,.jpg,.jpeg,.png">
                    @if ($maestro->exists && $maestro->carta_compromiso_2)
                        <div class="ayuda"><a href="{{ route('maestros.documento', [$maestro, 'carta_compromiso_2']) }}" target="_blank">Ver documento actual</a></div>
                    @endif
                </div>
            </div>

            <button type="submit" class="btn">Guardar</button>
            <a href="{{ route('maestros.index') }}" class="btn btn--secundario">Cancelar</a>
        </form>
    </div>

    @if ($maestro->exists && auth()->user()->rol === 'DIRECTOR')
        <div class="card">
            <h2 class="card__titulo">Restablecer contraseña</h2>
            <p class="texto-suave">Define una contraseña nueva para este usuario. No podrá ver la contraseña actual, solo reemplazarla.</p>
            <form class="form" method="POST" action="{{ route('maestros.restablecer', $maestro) }}"
                  onsubmit="return confirm('¿Restablecer la contraseña de {{ $maestro->usuario->nombre }}?');">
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
