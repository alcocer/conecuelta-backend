{{--
    Lista de municipios de Chiapas (tabla municipio) con cuadro de búsqueda.
    Uso: <x-select-municipio name="cve_mun" :value="$usuario?->cve_mun" :anterior="$usuario?->municipio" />

    - value: clave guardada (se usa si no hay old()).
    - anterior: texto escrito antes del catálogo; si el registro no tiene clave,
      se muestra como aviso para que elijan el municipio correcto.
    El buscador lo activa resources/js/municipios.js (Tom Select): no importa
    acentos ni mayúsculas y no deja escribir municipios fuera del catálogo.
    Sin JavaScript queda como una lista normal.
--}}
@props(['name' => 'cve_mun', 'value' => null, 'anterior' => null, 'id' => null, 'label' => 'Municipio'])
@php
    $id = $id ?? $name;
    $seleccionado = (string) old($name, $value ?? '');
    $anterior = trim((string) $anterior);
@endphp
<label for="{{ $id }}">{{ $label }}</label>
<select id="{{ $id }}" name="{{ $name }}" data-select-municipio autocomplete="off"
        data-placeholder="Escribe para buscar el municipio…" data-sin-resultados="No se encontró ningún municipio"
        {{ $attributes }}>
    <option value="">Escribe para buscar el municipio…</option>
    @foreach (\App\Models\Municipio::nombres() as $clave => $nombre)
        <option value="{{ $clave }}" @selected($seleccionado === (string) $clave)>{{ $nombre }}</option>
    @endforeach
</select>
@if ($seleccionado === '' && $anterior !== '')
    <p class="ayuda">Municipio capturado antes: «{{ $anterior }}». Elige de la lista el que corresponde.</p>
@endif
@error($name)
    <p class="error">{{ $message }}</p>
@enderror
