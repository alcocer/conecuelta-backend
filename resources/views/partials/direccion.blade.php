{{--
    Campos de la dirección por partes (Fase 3): Calle, Número de casa, Colonia,
    Municipio, Código postal (5 dígitos) y Referencias.
    Parámetros: $origen (el usuario o la casa con los valores actuales, o null)
    y $campoCp ('cp' para personas, 'codigo_postal' para casas de cultura).
--}}
@php
    $campoCp = $campoCp ?? 'cp';
    $valor = fn (string $campo) => old($campo, $origen?->{$campo} ?? '');
@endphp
<h3>Dirección</h3>
<div class="form-fila">
    <div class="form-grupo">
        <label for="calle">Calle</label>
        <input type="text" id="calle" name="calle" value="{{ $valor('calle') }}" maxlength="255">
    </div>
    <div class="form-grupo">
        <label for="numero">Número de casa</label>
        <input type="text" id="numero" name="numero" value="{{ $valor('numero') }}" maxlength="20">
    </div>
    <div class="form-grupo">
        <label for="colonia">Colonia</label>
        <input type="text" id="colonia" name="colonia" value="{{ $valor('colonia') }}" maxlength="100">
    </div>
</div>
<div class="form-fila">
    <div class="form-grupo">
        <label for="municipio">Municipio</label>
        <input type="text" id="municipio" name="municipio" value="{{ $valor('municipio') }}" maxlength="100">
    </div>
    <div class="form-grupo">
        <label for="{{ $campoCp }}">Código postal</label>
        <input type="text" id="{{ $campoCp }}" name="{{ $campoCp }}" value="{{ $valor($campoCp) }}" maxlength="5" inputmode="numeric" pattern="[0-9]{5}" title="Debe contener exactamente 5 números" oninput="this.value = this.value.replace(/[^0-9]/g, '').slice(0, 5)">
    </div>
</div>
<div class="form-fila">
    <div class="form-grupo">
        <label for="referencia">Referencias</label>
        <input type="text" id="referencia" name="referencia" value="{{ $valor('referencia') }}" maxlength="255" placeholder="Ej. frente a la escuela, casa color azul">
    </div>
</div>
