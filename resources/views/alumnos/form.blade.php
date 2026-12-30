@extends('layouts.app')

@section('titulo', $alumno->exists ? 'Editar alumno' : 'Nuevo alumno')

@section('contenido')
    <div class="card">
        <form class="form form--ancho" method="POST" action="{{ $alumno->exists ? route('alumnos.update', $alumno) : route('alumnos.store') }}" enctype="multipart/form-data">
            @csrf
            @if ($alumno->exists) @method('PUT') @endif

            <h3 class="mt-0">Datos del alumno</h3>

            {{-- Solo el administrador elige la casa; el director registra en la suya. --}}
            @if (auth()->user()->rol === 'ADMINISTRADOR')
                <div class="form-fila">
                    <div class="form-grupo">
                        <label for="id_casa_cultura">Casa de cultura</label>
                        <select id="id_casa_cultura" name="id_casa_cultura" required>
                            <option value="">Seleccione una casa</option>
                            @foreach ($casas ?? [] as $c)
                                <option value="{{ $c->id_casa_cultura }}" @selected(old('id_casa_cultura', $alumno->id_casa_cultura) == $c->id_casa_cultura)>{{ $c->nombre }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
            @endif

            @unless ($alumno->exists)
                <div class="form-fila">
                    <div class="form-grupo">
                        <label for="foto">Fotografía</label>
                        <input type="file" id="foto" name="foto" accept="image/*">
                        <p class="ayuda">Se guarda al presionar "Guardar". También se puede subir o cambiar más tarde desde la ficha del alumno.</p>
                    </div>
                </div>
            @endunless
            <div class="form-fila">
                <div class="form-grupo">
                    <label for="nombre">Nombre</label>
                    <input type="text" id="nombre" name="nombre" value="{{ old('nombre', $alumno->usuario->nombre ?? '') }}" pattern="[A-Za-zÁÉÍÓÚÜÑáéíóúüñ\s]+" title="Solo se permiten letras" oninput="this.value = this.value.replace(/[^A-Za-zÁÉÍÓÚÜÑáéíóúüñ\s]/g, '')" required>
                </div>
                <div class="form-grupo">
                    <label for="apellido_paterno">Apellido paterno</label>
                    <input type="text" id="apellido_paterno" name="apellido_paterno" value="{{ old('apellido_paterno', $alumno->usuario->apellido_paterno ?? '') }}" pattern="[A-Za-zÁÉÍÓÚÜÑáéíóúüñ\s]+" title="Solo se permiten letras" oninput="this.value = this.value.replace(/[^A-Za-zÁÉÍÓÚÜÑáéíóúüñ\s]/g, '')" required>
                </div>
                <div class="form-grupo">
                    <label for="apellido_materno">Apellido materno</label>
                    <input type="text" id="apellido_materno" name="apellido_materno" value="{{ old('apellido_materno', $alumno->usuario->apellido_materno ?? '') }}" pattern="[A-Za-zÁÉÍÓÚÜÑáéíóúüñ\s]+" title="Solo se permiten letras" oninput="this.value = this.value.replace(/[^A-Za-zÁÉÍÓÚÜÑáéíóúüñ\s]/g, '')">
                </div>
            </div>

            <div class="form-fila">
                <div class="form-grupo">
                    <label for="curp">CURP</label>
                    <input type="text" id="curp" name="curp" value="{{ old('curp', $alumno->curp ?? '') }}" maxlength="18" minlength="18" pattern="[A-Za-z0-9]{18}" title="La CURP debe tener exactamente 18 caracteres" style="text-transform:uppercase;" oninput="this.value = this.value.toUpperCase()" required>
                </div>
            </div>

            {{-- Obligatoria al dar de alta y al editar: no futura ni de hace más de 100 años. --}}
            <div class="form-fila">
                <div class="form-grupo">
                    <label for="fecha_nacimiento">Fecha de nacimiento</label>
                    <input type="date" id="fecha_nacimiento" name="fecha_nacimiento" value="{{ old('fecha_nacimiento', optional($alumno->usuario?->fecha_nacimiento)->format('Y-m-d')) }}" required>
                    @error('fecha_nacimiento')<div class="ayuda" style="color:#b91c1c;">{{ $message }}</div>@enderror
                </div>
                @unless ($alumno->exists)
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
                @endunless
            </div>

            @include('partials.direccion', ['origen' => $alumno->usuario])

            <div class="form-fila">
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
                    <input type="text" id="telefono_1" name="telefono_1" value="{{ old('telefono_1', $alumno->telefono_1) }}" maxlength="10" inputmode="numeric" pattern="[0-9]{10}" title="Debe contener exactamente 10 números" oninput="this.value = this.value.replace(/[^0-9]/g, '').slice(0, 10)">
                </div>
                <div class="form-grupo">
                    <label for="telefono_2">Teléfono 2</label>
                    <input type="text" id="telefono_2" name="telefono_2" value="{{ old('telefono_2', $alumno->telefono_2) }}" maxlength="10" inputmode="numeric" pattern="[0-9]{10}" title="Debe contener exactamente 10 números" oninput="this.value = this.value.replace(/[^0-9]/g, '').slice(0, 10)">
                </div>
                <div class="form-grupo">
                    <label for="telefono_emergencia">En caso de emergencia llamar al</label>
                    <input type="text" id="telefono_emergencia" name="telefono_emergencia" value="{{ old('telefono_emergencia', $alumno->telefono_emergencia) }}" maxlength="10" inputmode="numeric" pattern="[0-9]{10}" title="Debe contener exactamente 10 números" oninput="this.value = this.value.replace(/[^0-9]/g, '').slice(0, 10)">
                </div>
            </div>

            <div class="form-fila">
                <div class="form-grupo">
                    <label for="grupo_indigena">Grupo indígena al que pertenece</label>
                    @php
                        $grupoElegido = old('grupo_indigena', $alumno->grupo_indigena ?: 'NINGUNO');
                        $grupos = \App\Models\Alumno::GRUPOS_INDIGENAS;
                    @endphp
                    <select id="grupo_indigena" name="grupo_indigena">
                        @foreach ($grupos as $valor => $nombre)
                            <option value="{{ $valor }}" @selected($grupoElegido === $valor)>{{ $nombre }}</option>
                        @endforeach
                        {{-- Registro viejo capturado como texto libre: se conserva como opción. --}}
                        @if ($grupoElegido && ! array_key_exists($grupoElegido, $grupos))
                            <option value="{{ $grupoElegido }}" selected>{{ $grupoElegido }} (valor anterior)</option>
                        @endif
                    </select>
                    @error('grupo_indigena')<div class="ayuda" style="color:#b91c1c;">{{ $message }}</div>@enderror
                    {{-- "Especificar": aparece solo con la opción "Otro". --}}
                    <div id="grupo_indigena_otro_caja" style="margin-top:10px;" @if ($grupoElegido !== 'OTRO') hidden @endif>
                        <label for="grupo_indigena_otro">Especificar</label>
                        <input type="text" id="grupo_indigena_otro" name="grupo_indigena_otro" maxlength="100" value="{{ old('grupo_indigena_otro', $alumno->grupo_indigena_otro) }}" @required($grupoElegido === 'OTRO')>
                        @error('grupo_indigena_otro')<div class="ayuda" style="color:#b91c1c;">{{ $message }}</div>@enderror
                    </div>
                    <script>
                        (function () {
                            var grupo = document.getElementById('grupo_indigena');
                            var caja = document.getElementById('grupo_indigena_otro_caja');
                            var texto = document.getElementById('grupo_indigena_otro');
                            grupo.addEventListener('change', function () {
                                var esOtro = grupo.value === 'OTRO';
                                caja.hidden = ! esOtro;
                                texto.required = esOtro;
                                if (esOtro) { texto.focus(); }
                            });
                        })();
                    </script>
                </div>
            </div>

            {{-- Salud: dos preguntas obligatorias (Sí / No). Con Sí aparece el campo para
                 especificar, que es obligatorio; con No se oculta y se guarda vacío. Un alumno
                 viejo sin responder (sin registrar) aparece sin opción marcada. --}}
            <h3>Salud</h3>
            <p class="ayuda texto-suave">Datos sensibles: solo los ve quien puede consultar la ficha completa del alumno.</p>
            <div class="form-fila">
                @foreach ([
                    ['tiene_enfermedad', 'enfermedades', '¿Tiene alguna enfermedad?', 'Especificar enfermedades'],
                    ['tiene_alergia', 'alergias', '¿Tiene alguna alergia?', 'Especificar alergias'],
                ] as [$pregunta, $detalle, $textoPregunta, $textoDetalle])
                    @php
                        $guardada = $alumno->{$pregunta};
                        $respuesta = old($pregunta, $guardada === null ? null : ($guardada ? '1' : '0'));
                        $respuesta = $respuesta === null ? null : (string) $respuesta;
                    @endphp
                    <div class="form-grupo" data-pregunta-salud>
                        <label id="{{ $pregunta }}_titulo">{{ $textoPregunta }}</label>
                        <div class="flex flex-wrap gap-x-6 gap-y-2.5" role="radiogroup" aria-labelledby="{{ $pregunta }}_titulo">
                            @foreach (['1' => 'Sí', '0' => 'No'] as $valor => $texto)
                                <label class="flex items-center gap-2 text-sm text-gray-800 cursor-pointer">
                                    <input type="radio" name="{{ $pregunta }}" value="{{ $valor }}" class="!w-4 !h-4 !p-0 !m-0 shrink-0 accent-primario cursor-pointer" @checked($respuesta === (string) $valor) required>
                                    <span>{{ $texto }}</span>
                                </label>
                            @endforeach
                        </div>
                        @error($pregunta)<div class="ayuda" style="color:#b91c1c;">{{ $message }}</div>@enderror
                        <div data-detalle-salud style="margin-top:10px;" @if ($respuesta !== '1') hidden @endif>
                            <label for="{{ $detalle }}">{{ $textoDetalle }}</label>
                            <input type="text" id="{{ $detalle }}" name="{{ $detalle }}" maxlength="255" value="{{ old($detalle, $alumno->{$detalle}) }}" @required($respuesta === '1') @disabled($respuesta !== '1')>
                            @error($detalle)<div class="ayuda" style="color:#b91c1c;">{{ $message }}</div>@enderror
                        </div>
                    </div>
                @endforeach
            </div>
            <script>
                // Con "Sí" aparece el campo para especificar (obligatorio); con "No" se
                // oculta y no se envía. El servidor vuelve a revisar todo.
                document.querySelectorAll('[data-pregunta-salud]').forEach(function (bloque) {
                    var caja = bloque.querySelector('[data-detalle-salud]');
                    var texto = caja.querySelector('input');
                    bloque.querySelectorAll('input[type="radio"]').forEach(function (opcion) {
                        opcion.addEventListener('change', function () {
                            var si = opcion.value === '1';
                            caja.hidden = ! si;
                            texto.required = si;
                            texto.disabled = ! si;
                            if (si) { texto.focus(); }
                        });
                    });
                });
            </script>

            <h3>Tutor</h3>
            <div class="form-fila">
                <div class="form-grupo">
                    <label for="id_tutor">Tutor responsable</label>
                    <select id="id_tutor" name="id_tutor" required>
                        <option value="">Seleccione un tutor…</option>
                        @foreach ($tutores as $t)
                            <option value="{{ $t->id_tutor }}" @selected(old('id_tutor', $alumno->id_tutor ?? null) == $t->id_tutor)>{{ $t->nombre }} {{ $t->apellido_paterno }} {{ $t->apellido_materno }}</option>
                        @endforeach
                    </select>
                    @if ($tutores->isEmpty())
                        <p class="ayuda">No hay tutores registrados todavía. <a href="{{ route('tutores.create') }}">Dar de alta un tutor</a> primero.</p>
                    @else
                        <p class="ayuda">¿El tutor no aparece en la lista? <a href="{{ route('tutores.create') }}">Dar de alta un tutor nuevo</a>.</p>
                    @endif
                </div>
                <div class="form-grupo">
                    <label for="tipo_tutor">Tipo de tutor</label>
                    <select id="tipo_tutor" name="tipo_tutor">
                        <option value="">—</option>
                        <option value="FAMILIAR" @selected(old('tipo_tutor', $alumno->tipo_tutor ?? null) === 'FAMILIAR')>Familiar</option>
                        <option value="CONOCIDO" @selected(old('tipo_tutor', $alumno->tipo_tutor ?? null) === 'CONOCIDO')>Conocido</option>
                    </select>
                </div>
            </div>

            {{-- El nombre del tutor sale de la lista de tutores; aquí solo va su parentesco con este alumno. --}}
            <div class="form-fila">
                <div class="form-grupo">
                    <label for="parentesco_tutor">Parentesco del tutor con el alumno</label>
                    @php $parentesco = old('parentesco_tutor', $alumno->parentesco_tutor); @endphp
                    <select id="parentesco_tutor" name="parentesco_tutor">
                        <option value="">—</option>
                        @foreach (\App\Models\Alumno::PARENTESCOS as $valor => $texto)
                            <option value="{{ $valor }}" @selected($parentesco === $valor)>{{ $texto }}</option>
                        @endforeach
                        {{-- Un valor anterior que no está en la lista se conserva. --}}
                        @if ($parentesco && ! array_key_exists($parentesco, \App\Models\Alumno::PARENTESCOS))
                            <option value="{{ $parentesco }}" selected>{{ $parentesco }}</option>
                        @endif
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
                    <x-motivo-baja :estado-actual="$alumno->usuario->estado" />
                </div>
            @endif

            <button type="submit" class="btn">Guardar</button>
            <a href="{{ route('alumnos.index') }}" class="btn btn--secundario">Cancelar</a>
        </form>
    </div>
@endsection
