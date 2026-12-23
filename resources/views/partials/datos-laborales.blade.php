{{--
    Número de empleado (obligatorio, único) y Área (obligatoria) de un
    administrador o director (Fase 4). Parámetro: $registro (el administrador
    o el director; vacío al crear).
--}}
<div class="form-fila">
    <div class="form-grupo">
        <label for="numero_empleado">Número de empleado</label>
        <input type="text" id="numero_empleado" name="numero_empleado" value="{{ old('numero_empleado', $registro->numero_empleado) }}" maxlength="30" required>
    </div>
    <div class="form-grupo">
        <label for="area">Área</label>
        <input type="text" id="area" name="area" value="{{ old('area', $registro->area) }}" maxlength="150" required placeholder="Ej. Dirección de Casas de Cultura">
    </div>
</div>
