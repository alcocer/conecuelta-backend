@props(['estado' => \App\Support\FiltroEstado::POR_DEFECTO])

{{-- Filtro "Estado: Activos / Inactivos / Todos" de los listados de personas. --}}
<form method="GET" class="filtros">
    @foreach (request()->except(['estado', 'page']) as $nombre => $valor)
        @if (is_string($valor))
            <input type="hidden" name="{{ $nombre }}" value="{{ $valor }}">
        @endif
    @endforeach
    <label style="display:flex;align-items:center;gap:6px;font-size:13px;">
        <span>Estado:</span>
        <select name="estado" onchange="this.form.submit()" style="width:auto;">
            @foreach (\App\Support\FiltroEstado::OPCIONES as $valor => $texto)
                <option value="{{ $valor }}" @selected($estado === $valor)>{{ $texto }}</option>
            @endforeach
        </select>
    </label>
    <noscript><button type="submit" class="btn btn--secundario btn--pequeno">Filtrar</button></noscript>
</form>
