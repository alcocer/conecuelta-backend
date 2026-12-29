@extends('layouts.app')

@section('titulo', $director->usuario->nombreCompleto())

@section('contenido')
    <div class="card">
        <h2 class="card__titulo">Datos del director</h2>
        <p><strong>Usuario de acceso:</strong> {{ $director->usuario->usuario_login }}</p>
        <p><strong>Casa de cultura:</strong> {{ $director->casaCultura?->nombre ?? '—' }}</p>
        <p><strong>Número de empleado:</strong> {{ $director->numero_empleado ?: '—' }}</p>
        <p><strong>Número de nombramiento:</strong> {{ $director->numero_nombramiento ?: '—' }}</p>
        <p><strong>Área:</strong> {{ $director->area ?: '—' }}</p>
        <p><strong>Fin del cargo:</strong> {{ $director->fecha_fin_cargo ? \Illuminate\Support\Carbon::parse($director->fecha_fin_cargo)->format('d/m/Y') : '—' }}</p>
        <p><strong>Correo:</strong> {{ $director->usuario->correo_electronico ?: '—' }}</p>
        <p><strong>Teléfono:</strong> {{ $director->usuario->telefono ?: '—' }}</p>
    </div>

    @php $persona = \App\Support\Persona::desde($director); @endphp
    @include('partials.estado-persona-card', ['persona' => $persona])

    @include('partials.historial-persona', ['persona' => $persona])

    <a href="{{ route('directores.edit', $director) }}" class="btn">Editar</a>
    <a href="{{ route('directores.index') }}" class="btn btn--secundario">&larr; Volver</a>
@endsection
