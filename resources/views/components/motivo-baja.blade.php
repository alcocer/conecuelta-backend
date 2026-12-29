@props(['estadoActual' => 'ACTIVO'])

{{--
    Campo "Motivo" del formulario de edición. Aparece debajo del campo Estado
    cuando una persona activa se cambia a Inactivo y se oculta si se regresa a
    Activo. El servidor lo exige en ese caso (BajaPersonaService::reglasMotivo).
    Va justo después del <select name="estado"> dentro del mismo formulario.
--}}
@php
    $estadoActual = $estadoActual ?: 'ACTIVO';
    $id = 'motivo-baja-'.uniqid();
@endphp
@if ($estadoActual === 'ACTIVO')
    <div class="form-grupo" id="{{ $id }}" data-motivo-baja hidden>
        <label for="{{ $id }}-texto">Motivo de la baja</label>
        <textarea id="{{ $id }}-texto" name="motivo_baja" rows="3" maxlength="{{ \App\Services\BajaPersonaService::LARGO_MOTIVO }}">{{ old('motivo_baja') }}</textarea>
        <div class="ayuda">Obligatorio al cambiar a Inactivo. Ya no podrá entrar al sistema, pero se conservará todo su historial.</div>
        @error('motivo_baja') <div class="error">{{ $message }}</div> @enderror
    </div>
    <script>
        (function () {
            var caja = document.getElementById(@js($id));
            var select = caja.closest('form').querySelector('select[name="estado"]');
            var texto = caja.querySelector('textarea');
            function actualizar() {
                var inactivo = select && select.value === 'INACTIVO';
                caja.hidden = ! inactivo;
                texto.required = inactivo;
            }
            if (select) { select.addEventListener('change', actualizar); }
            actualizar();
        })();
    </script>
@endif
