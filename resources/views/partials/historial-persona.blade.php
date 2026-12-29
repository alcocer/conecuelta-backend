{{--
    Historial de una persona en su ficha. Recibe $persona (App\Support\Persona).
    Solo se muestra a quien puede verlo (HistorialPersonaService::puedeVer).
    Es igual si la persona está activa o dada de baja.
--}}
@php
    $servicioHistorial = app(\App\Services\HistorialPersonaService::class);
@endphp
@if ($servicioHistorial->puedeVer(auth()->user(), $persona))
    @php
        $desde = \App\Services\HistorialPersonaService::fecha(request('desde'));
        $hasta = \App\Services\HistorialPersonaService::fecha(request('hasta'));
        $secciones = $servicioHistorial->secciones($persona, $desde, $hasta);
    @endphp
    <div class="card" id="historial">
        <div class="barra-acciones">
            <h2 class="card__titulo" style="margin:0;">Historial</h2>
            <a href="{{ route('historial.pdf', array_filter(['tipo' => $persona->tipo, 'id' => $persona->id(), 'desde' => $desde, 'hasta' => $hasta])) }}" target="_blank" class="btn btn--secundario btn--pequeno">Exportar PDF</a>
        </div>

        <form method="GET" action="{{ url()->current() }}#historial" class="filtros" style="margin-bottom:16px;">
            <div>
                <label for="historial-desde" style="display:block;font-size:13px;font-weight:600;margin-bottom:4px;">Desde</label>
                <input type="date" id="historial-desde" name="desde" value="{{ $desde }}">
            </div>
            <div>
                <label for="historial-hasta" style="display:block;font-size:13px;font-weight:600;margin-bottom:4px;">Hasta</label>
                <input type="date" id="historial-hasta" name="hasta" value="{{ $hasta }}">
            </div>
            <button type="submit" class="btn btn--secundario btn--pequeno">Filtrar</button>
            @if ($desde || $hasta)
                <a href="{{ url()->current() }}#historial" class="btn btn--secundario btn--pequeno">Quitar filtro</a>
            @endif
        </form>

        @foreach ($secciones as $clave => $seccion)
            @include('partials.historial-lista', ['seccion' => $seccion, 'pdf' => false])
        @endforeach
    </div>
@endif
