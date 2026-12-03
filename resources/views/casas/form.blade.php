@extends('layouts.app')

@section('titulo', $casaCultura->exists ? 'Editar casa de cultura' : 'Nueva casa de cultura')

@section('contenido')
    <div class="card">
        <form class="form" method="POST" action="{{ $casaCultura->exists ? route('casas.update', $casaCultura) : route('casas.store') }}" enctype="multipart/form-data">
            @csrf
            @if ($casaCultura->exists) @method('PUT') @endif

            <div class="form-grupo">
                <label for="nombre">Nombre</label>
                <input type="text" id="nombre" name="nombre" value="{{ old('nombre', $casaCultura->nombre) }}" required>
            </div>

            <div class="form-fila">
                <div class="form-grupo">
                    <label for="municipio">Municipio</label>
                    <input type="text" id="municipio" name="municipio" value="{{ old('municipio', $casaCultura->municipio) }}">
                </div>
                <div class="form-grupo">
                    <label for="localidad">Localidad</label>
                    <input type="text" id="localidad" name="localidad" value="{{ old('localidad', $casaCultura->localidad) }}">
                </div>
            </div>

            <div class="form-fila">
                <div class="form-grupo">
                    <label for="direccion">Dirección</label>
                    <input type="text" id="direccion" name="direccion" value="{{ old('direccion', $casaCultura->direccion) }}">
                </div>
                <div class="form-grupo">
                    <label for="codigo_postal">Código postal</label>
                    <input type="text" id="codigo_postal" name="codigo_postal" value="{{ old('codigo_postal', $casaCultura->codigo_postal) }}">
                </div>
            </div>

            <div class="form-fila">
                <div class="form-grupo">
                    <label for="telefono">Teléfono</label>
                    <input type="text" id="telefono" name="telefono" value="{{ old('telefono', $casaCultura->telefono) }}" maxlength="10" inputmode="numeric" pattern="[0-9]{10}" title="Debe contener exactamente 10 números" oninput="this.value = this.value.replace(/[^0-9]/g, '').slice(0, 10)">
                </div>
                <div class="form-grupo">
                    <label for="correo">Correo electrónico</label>
                    <input type="email" id="correo" name="correo" value="{{ old('correo', $casaCultura->correo) }}">
                </div>
                <div class="form-grupo">
                    <label for="redes_sociales">Redes sociales</label>
                    <input type="text" id="redes_sociales" name="redes_sociales" value="{{ old('redes_sociales', $casaCultura->redes_sociales) }}" placeholder="Ej. Facebook: /casadelacultura">
                </div>
            </div>

            <div class="form-fila">
                <div class="form-grupo">
                    <label for="fecha_alta">Fecha de alta</label>
                    <input type="date" id="fecha_alta" name="fecha_alta" value="{{ old('fecha_alta', optional($casaCultura->fecha_alta)->format('Y-m-d')) }}">
                </div>
            </div>

            @unless ($casaCultura->exists)
                <div class="form-grupo">
                    <label for="logotipo">Logotipo</label>
                    <input type="file" id="logotipo" name="logotipo" accept="image/*">
                    <p class="ayuda">Se guarda al presionar "Guardar". También se puede subir o cambiar más tarde desde esta pantalla.</p>
                </div>
            @endunless

            <button type="submit" class="btn">Guardar</button>
            <a href="{{ route('casas.index') }}" class="btn btn--secundario">Cancelar</a>
        </form>
    </div>

    @if ($casaCultura->exists)
        <div class="card">
            <h2 class="card__titulo">Logotipo</h2>
            @if ($casaCultura->logotipo)
                <img src="{{ route('casas.logotipo', $casaCultura) }}" alt="Logotipo de {{ $casaCultura->nombre }}" style="max-width:160px;border-radius:8px;display:block;margin-bottom:12px;">
            @else
                <p class="texto-suave">Sin logotipo cargado.</p>
            @endif
            <form method="POST" action="{{ route('casas.logotipo.subir', $casaCultura) }}" enctype="multipart/form-data" style="display:flex;gap:10px;align-items:center;flex-wrap:wrap;">
                @csrf
                <input type="file" name="logotipo" accept="image/*" required>
                <button type="submit" class="btn btn--secundario btn--pequeno">Subir logotipo</button>
            </form>
        </div>
    @endif
@endsection
