{{-- Tarjeta "Estado" de la ficha: estado, fecha y motivo de baja y los botones permitidos. Recibe $persona. --}}
<div class="card">
    <h2 class="card__titulo">Estado</h2>
    @include('partials.datos-baja', ['persona' => $persona])
    <div class="acciones" style="align-items:center;margin-top:10px;">
        <x-acciones-persona :modelo="$persona->modelo" :ficha="true" />
    </div>
</div>
