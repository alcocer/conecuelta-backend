@props(['modelo', 'ficha' => false])

{{--
    Botones "Dar de baja" / "Reactivar" de una persona, y en la ficha también
    "Eliminar definitivamente" (solo lo ve el administrador general).
    Cada botón aparece solo si quien consulta puede usarlo; el servidor vuelve
    a revisar todos los permisos.
--}}
@php
    $persona = \App\Support\Persona::desde($modelo);
    $actor = auth()->user();
    $bajas = app(\App\Services\BajaPersonaService::class);
    $puedeGestionar = $bajas->puedeGestionar($actor, $persona);
    $impedimentoBaja = $puedeGestionar && $persona->estaActiva() ? $bajas->motivoParaNoDarDeBaja($persona, $actor) : null;
    $esGeneral = app(\App\Services\EliminacionDefinitivaService::class)->puedeEliminar($actor);
    $nombre = $persona->nombre();
    $idDialogo = 'baja-'.$persona->tipo.'-'.$persona->id();
    $textoAcceso = $persona->esTutor()
        ? 'Ya no se podrá elegir para nuevos alumnos'
        : 'Ya no podrá entrar al sistema';
@endphp

@if ($puedeGestionar && $persona->estaActiva() && $impedimentoBaja === null)
    <button type="button" class="btn btn--peligro btn--pequeno" onclick="document.getElementById('{{ $idDialogo }}').showModal()">Dar de baja</button>

    <dialog id="{{ $idDialogo }}" style="white-space:normal;text-align:left;max-width:480px;width:92%;border:1px solid #e2e0dc;border-radius:10px;padding:20px;">
        <form method="POST" action="{{ route($persona->prefijoRutas().'.destroy', $persona->id()) }}">
            @csrf @method('DELETE')
            <h3 style="margin:0 0 10px;font-size:16px;color:#4d1620;">Dar de baja</h3>
            <p style="margin:0 0 12px;font-size:14px;">¿Dar de baja a {{ $nombre }}? {{ $textoAcceso }}, pero se conservará todo su historial.</p>
            <div class="form-grupo">
                <label for="{{ $idDialogo }}-motivo">Motivo</label>
                <textarea id="{{ $idDialogo }}-motivo" name="motivo_baja" rows="3" maxlength="{{ \App\Services\BajaPersonaService::LARGO_MOTIVO }}" required></textarea>
                <div class="ayuda">Obligatorio. Hasta {{ \App\Services\BajaPersonaService::LARGO_MOTIVO }} caracteres.</div>
            </div>
            <div style="display:flex;gap:8px;justify-content:flex-end;">
                <button type="button" class="btn btn--secundario btn--pequeno" onclick="this.closest('dialog').close()">Cancelar</button>
                <button type="submit" class="btn btn--peligro btn--pequeno">Dar de baja</button>
            </div>
        </form>
    </dialog>
@elseif ($ficha && $puedeGestionar && $impedimentoBaja !== null)
    <span class="texto-suave" style="font-size:13px;">{{ $impedimentoBaja }}</span>
@endif

@if ($puedeGestionar && ! $persona->estaActiva())
    <form method="POST" action="{{ route($persona->prefijoRutas().'.reactivar', $persona->id()) }}" onsubmit="return confirm(@js('¿Reactivar a '.$nombre.'?'));">
        @csrf
        <button type="submit" class="btn btn--secundario btn--pequeno">Reactivar</button>
    </form>
@endif

@if ($ficha && $esGeneral)
    @if ($persona->estaActiva())
        <button type="button" class="btn btn--peligro btn--pequeno" disabled style="opacity:.5;cursor:not-allowed;" title="Primero da de baja a esta persona">Eliminar definitivamente</button>
        <span class="texto-suave" style="font-size:13px;">Primero da de baja a esta persona</span>
    @else
        <a href="{{ route('personas.eliminar.confirmar', [$persona->tipo, $persona->id()]) }}" class="btn btn--peligro btn--pequeno">Eliminar definitivamente</a>
    @endif
@endif
