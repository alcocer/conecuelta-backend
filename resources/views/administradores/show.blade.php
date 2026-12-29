@extends('layouts.app')

@section('titulo', $administrador->usuario->nombreCompleto())

@section('contenido')
    <div class="card">
        <h2 class="card__titulo">Datos del administrador</h2>
        <p><strong>Usuario de acceso:</strong> {{ $administrador->usuario->usuario_login }}</p>
        <p><strong>Acceso:</strong> {{ $administrador->es_general ? 'Administrador general' : 'Por áreas' }}</p>
        <p><strong>Número de empleado:</strong> {{ $administrador->numero_empleado ?: '—' }}</p>
        <p><strong>Área:</strong> {{ $administrador->area ?: '—' }}</p>
        <p><strong>Correo:</strong> {{ $administrador->usuario->correo_electronico ?: '—' }}</p>
        <p><strong>Teléfono:</strong> {{ $administrador->usuario->telefono ?: '—' }}</p>
    </div>

    @php $persona = \App\Support\Persona::desde($administrador); @endphp
    @include('partials.estado-persona-card', ['persona' => $persona])

    @include('partials.historial-persona', ['persona' => $persona])

    <a href="{{ route('administradores.edit', $administrador) }}" class="btn">Editar</a>
    <a href="{{ route('administradores.index') }}" class="btn btn--secundario">&larr; Volver</a>
@endsection
