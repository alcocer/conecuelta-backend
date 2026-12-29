@extends('layouts.app')

@section('titulo', $tutor->nombreCompleto())

@section('contenido')
    <div class="card">
        <h2 class="card__titulo">Fotografía</h2>
        @if ($tutor->foto)
            <img src="{{ route('tutores.foto', $tutor) }}" alt="Fotografía de {{ $tutor->nombre }}" style="max-width:160px;border-radius:8px;display:block;margin-bottom:12px;">
        @else
            <p class="texto-suave">Sin fotografía cargada.</p>
        @endif
    </div>

    <div class="card">
        <h2 class="card__titulo">Datos del tutor</h2>
        <p><strong>Nombre completo:</strong> {{ $tutor->nombreCompleto() }}</p>
        <p><strong>Sexo:</strong> {{ $tutor->sexo ?: '—' }}</p>
        <p><strong>CURP:</strong> {{ $tutor->curp ?: '—' }}</p>
        <p><strong>Teléfono:</strong> {{ $tutor->telefono1 ?: '—' }}</p>
        <p><strong>Correo electrónico:</strong> {{ $tutor->email ?: '—' }}</p>
        <p><strong>Dirección:</strong> {{ $tutor->direccionCompleta() ?: '—' }}</p>
        <p><strong>Referencia:</strong> {{ $tutor->referencia ?: '—' }}</p>
    </div>

    @php $persona = \App\Support\Persona::desde($tutor); @endphp
    @include('partials.estado-persona-card', ['persona' => $persona])

    <div class="card">
        <h2 class="card__titulo">Alumnos a su cargo</h2>
        <div class="tabla-wrap">
            <table>
                <thead><tr><th>Alumno</th><th>CURP</th><th>Estado</th><th>Acciones</th></tr></thead>
                <tbody>
                    @forelse ($tutor->alumnos as $a)
                        <tr>
                            <td>{{ $a->usuario->nombre }} {{ $a->usuario->apellido }}</td>
                            <td>{{ $a->curp }}</td>
                            <td><x-estado-persona :estado="$a->usuario->estado" /></td>
                            <td class="acciones">
                                <a href="{{ route('alumnos.show', $a) }}" class="btn btn--secundario btn--pequeno">Ver alumno</a>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="vacio">Este tutor no tiene alumnos dados de alta todavía.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    @include('partials.historial-persona', ['persona' => $persona])

    @if (auth()->user()->rol === 'DIRECTOR')
        <a href="{{ route('tutores.edit', $tutor) }}" class="btn">Editar</a>
    @endif
    <a href="{{ route('tutores.index') }}" class="btn btn--secundario">&larr; Volver</a>
@endsection
