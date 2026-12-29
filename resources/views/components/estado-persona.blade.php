@props(['estado' => 'ACTIVO'])

{{-- Etiqueta del estado de una persona. --}}
@if (($estado ?: 'ACTIVO') === 'ACTIVO')
    <span class="badge badge--activo">Activo</span>
@else
    <span class="badge badge--inactivo">Inactivo</span>
@endif
