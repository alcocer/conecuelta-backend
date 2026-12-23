@extends('layouts.app')

@section('titulo', $tutor->exists ? 'Editar tutor' : 'Nuevo tutor')

@section('contenido')
    <div class="card">
        <form class="form form--ancho" method="POST" action="{{ $tutor->exists ? route('tutores.update', $tutor) : route('tutores.store') }}" enctype="multipart/form-data">
            @csrf
            @if ($tutor->exists) @method('PUT') @endif

            <h3 class="mt-0">Datos personales</h3>

            {{-- Solo el administrador elige la casa; el director registra en la suya. --}}
            @if (auth()->user()->rol === 'ADMINISTRADOR')
                <div class="form-fila">
                    <div class="form-grupo">
                        <label for="id_casa_cultura">Casa de cultura</label>
                        <select id="id_casa_cultura" name="id_casa_cultura" required>
                            <option value="">Seleccione una casa</option>
                            @foreach ($casas ?? [] as $c)
                                <option value="{{ $c->id_casa_cultura }}" @selected(old('id_casa_cultura', $tutor->id_casa_cultura) == $c->id_casa_cultura)>{{ $c->nombre }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
            @endif

            @unless ($tutor->exists)
                <div class="form-fila">
                    <div class="form-grupo">
                        <label for="foto">Fotografía</label>
                        <input type="file" id="foto" name="foto" accept="image/*">
                        <p class="ayuda">Se guarda al presionar "Guardar". También se puede subir o cambiar más tarde desde esta pantalla.</p>
                    </div>
                </div>
            @endunless
            <div class="form-fila">
                <div class="form-grupo">
                    <label for="nombre">Nombre</label>
                    <input type="text" id="nombre" name="nombre" value="{{ old('nombre', $tutor->nombre) }}" pattern="[A-Za-zÁÉÍÓÚÜÑáéíóúüñ\s]+" title="Solo se permiten letras" oninput="this.value = this.value.replace(/[^A-Za-zÁÉÍÓÚÜÑáéíóúüñ\s]/g, '')" required>
                </div>
                <div class="form-grupo">
                    <label for="apellido_paterno">Apellido paterno</label>
                    <input type="text" id="apellido_paterno" name="apellido_paterno" value="{{ old('apellido_paterno', $tutor->apellido_paterno) }}" pattern="[A-Za-zÁÉÍÓÚÜÑáéíóúüñ\s]+" title="Solo se permiten letras" oninput="this.value = this.value.replace(/[^A-Za-zÁÉÍÓÚÜÑáéíóúüñ\s]/g, '')" required>
                </div>
                <div class="form-grupo">
                    <label for="apellido_materno">Apellido materno</label>
                    <input type="text" id="apellido_materno" name="apellido_materno" value="{{ old('apellido_materno', $tutor->apellido_materno) }}" pattern="[A-Za-zÁÉÍÓÚÜÑáéíóúüñ\s]+" title="Solo se permiten letras" oninput="this.value = this.value.replace(/[^A-Za-zÁÉÍÓÚÜÑáéíóúüñ\s]/g, '')">
                </div>
            </div>

            <div class="form-fila">
                <div class="form-grupo">
                    <label for="sexo">Sexo</label>
                    <select id="sexo" name="sexo">
                        <option value="">—</option>
                        <option value="MASCULINO" @selected(old('sexo', $tutor->sexo) === 'MASCULINO')>Masculino</option>
                        <option value="FEMENINO" @selected(old('sexo', $tutor->sexo) === 'FEMENINO')>Femenino</option>
                        <option value="OTRO" @selected(old('sexo', $tutor->sexo) === 'OTRO')>Otro</option>
                        <option value="PREFIERO NO DECIRLO" @selected(old('sexo', $tutor->sexo) === 'PREFIERO NO DECIRLO')>Prefiero no decirlo</option>
                    </select>
                </div>
                <div class="form-grupo">
                    <label for="curp">CURP</label>
                    <input type="text" id="curp" name="curp" value="{{ old('curp', $tutor->curp) }}" maxlength="18" minlength="18" pattern="[A-Za-z0-9]{18}" title="La CURP debe tener exactamente 18 caracteres" style="text-transform:uppercase;" oninput="this.value = this.value.toUpperCase()">
                </div>
                <div class="form-grupo">
                    <label for="telefono1">Teléfono</label>
                    <input type="text" id="telefono1" name="telefono1" value="{{ old('telefono1', $tutor->telefono1) }}" maxlength="10" inputmode="numeric" pattern="[0-9]{10}" title="Debe contener exactamente 10 números" oninput="this.value = this.value.replace(/[^0-9]/g, '').slice(0, 10)">
                </div>
            </div>

            <div class="form-fila">
                <div class="form-grupo">
                    <label for="email">Correo electrónico</label>
                    <input type="email" id="email" name="email" value="{{ old('email', $tutor->email) }}" required>
                </div>
            </div>

            <h3>Dirección</h3>
            <div class="form-fila">
                <div class="form-grupo">
                    <label for="calle">Calle</label>
                    <input type="text" id="calle" name="calle" value="{{ old('calle', $tutor->calle) }}">
                </div>
                <div class="form-grupo">
                    <label for="numero">Número</label>
                    <input type="text" id="numero" name="numero" value="{{ old('numero', $tutor->numero) }}">
                </div>
                <div class="form-grupo">
                    <label for="colonia">Colonia</label>
                    <input type="text" id="colonia" name="colonia" value="{{ old('colonia', $tutor->colonia) }}">
                </div>
            </div>
            <div class="form-fila">
                <div class="form-grupo">
                    <label for="municipio">Municipio</label>
                    <input type="text" id="municipio" name="municipio" value="{{ old('municipio', $tutor->municipio) }}">
                </div>
                <div class="form-grupo">
                    <label for="cp">C.P.</label>
                    <input type="text" id="cp" name="cp" value="{{ old('cp', $tutor->cp) }}">
                </div>
            </div>
            <div class="form-fila">
                <div class="form-grupo">
                    <label for="referencia">Referencia</label>
                    <input type="text" id="referencia" name="referencia" value="{{ old('referencia', $tutor->referencia) }}" placeholder="Ej. frente a la escuela, casa color azul">
                </div>
            </div>

            <button type="submit" class="btn">Guardar</button>
            <a href="{{ route('tutores.index') }}" class="btn btn--secundario">Cancelar</a>
        </form>
    </div>

    @if ($tutor->exists)
        <div class="card">
            <h2 class="card__titulo">Fotografía</h2>
            @if ($tutor->foto)
                <img src="{{ route('tutores.foto', $tutor) }}" alt="Fotografía de {{ $tutor->nombre }}" style="max-width:160px;border-radius:8px;display:block;margin-bottom:12px;">
            @else
                <p class="texto-suave">Sin fotografía cargada.</p>
            @endif
            <form method="POST" action="{{ route('tutores.foto.subir', $tutor) }}" enctype="multipart/form-data" style="display:flex;gap:10px;align-items:center;flex-wrap:wrap;">
                @csrf
                <input type="file" name="foto" accept="image/*" required>
                <button type="submit" class="btn btn--secundario btn--pequeno">Subir archivo</button>
            </form>
        </div>
    @endif
@endsection
