@extends('layouts.app')

@section('titulo', $alumno->usuario->nombre.' '.$alumno->usuario->apellido)

@section('contenido')
    <div class="card">
        <h2 class="card__titulo">Fotografía</h2>
        @if ($alumno->foto)
            <img src="{{ route('alumnos.foto', $alumno) }}" alt="Fotografía de {{ $alumno->usuario->nombre }}" style="max-width:160px;border-radius:8px;display:block;margin-bottom:12px;">
        @else
            <p class="texto-suave">Sin fotografía cargada.</p>
        @endif
        @if (auth()->user()->rol === 'DIRECTOR')
            <form method="POST" action="{{ route('alumnos.foto.subir', $alumno) }}" enctype="multipart/form-data" style="display:flex;gap:10px;align-items:center;flex-wrap:wrap;">
                @csrf
                <input type="file" name="foto" accept="image/*" required>
                <button type="submit" class="btn btn--secundario btn--pequeno">Subir archivo</button>
            </form>
        @endif
    </div>

    <div class="card">
        <h2 class="card__titulo">Datos del alumno</h2>
        <p><strong>CURP:</strong> {{ $alumno->curp ?: '—' }}</p>
        <p><strong>Escolaridad:</strong> {{ $alumno->escolaridad ?: '—' }}</p>
        <p><strong>Dirección:</strong> {{ $alumno->usuario->direccion ?: '—' }}</p>
        <p><strong>Referencia:</strong> {{ $alumno->usuario->referencia ?: '—' }}</p>
        <p><strong>Teléfonos:</strong> {{ $alumno->telefono_1 ?: '—' }} {{ $alumno->telefono_2 ? ' / '.$alumno->telefono_2 : '' }}</p>
        <p><strong>En caso de emergencia llamar a:</strong> {{ $alumno->telefono_emergencia ?: '—' }}</p>
        <p><strong>Grupo indígena:</strong> {{ $alumno->grupo_indigena }}</p>
        <p><strong>Enfermedad / alergia:</strong>
            @if ($alumno->padece_enfermedad)
                <span class="badge badge--advertencia">Sí — {{ $alumno->descripcion_enfermedad_alergia }}</span>
            @else
                <span class="badge badge--activo">Ninguna reportada</span>
            @endif
        </p>
        <p><strong>Padre/madre/tutor:</strong> {{ $alumno->nombre_padre_madre_tutor ?: '—' }} ({{ $alumno->parentesco_tutor ?: '—' }})</p>
    </div>

    @if ($alumno->tutor)
        <div class="card">
            <h2 class="card__titulo">Datos formales del tutor</h2>
            <p><strong>Nombre:</strong> {{ $alumno->tutor->nombre }} {{ $alumno->tutor->apellido_paterno }} {{ $alumno->tutor->apellido_materno }}</p>
            <p><strong>Tipo de tutor:</strong> {{ $alumno->tipo_tutor ? ucfirst(strtolower($alumno->tipo_tutor)) : '—' }}</p>
            <p><strong>Sexo:</strong> {{ $alumno->tutor->sexo ?: '—' }}</p>
            <p><strong>CURP:</strong> {{ $alumno->tutor->curp ?: '—' }}</p>
            <p><strong>Teléfono:</strong> {{ $alumno->tutor->telefono1 ?: '—' }}</p>
            <p><strong>Correo electrónico:</strong> {{ $alumno->tutor->email ?: '—' }}</p>
            <p><strong>Dirección:</strong> {{ trim(collect([$alumno->tutor->calle, $alumno->tutor->numero, $alumno->tutor->colonia, $alumno->tutor->municipio, $alumno->tutor->cp])->filter()->implode(', ')) ?: '—' }}</p>
            <p><strong>Referencia:</strong> {{ $alumno->tutor->referencia ?: '—' }}</p>
        </div>
    @endif

    <div class="card">
        <h2 class="card__titulo">Inscripciones</h2>
        <div class="tabla-wrap">
            <table>
                <thead><tr><th>Curso</th><th>Folio</th><th>Fecha</th><th>Estado</th></tr></thead>
                <tbody>
                    @forelse ($alumno->inscripciones as $i)
                        <tr>
                            <td><a href="{{ route('inscripciones.show', $i) }}">{{ $i->curso->nombre_curso }}</a></td>
                            <td>{{ $i->numero_folio }}</td>
                            <td>{{ $i->fecha_inscripcion }}</td>
                            <td><span class="badge badge--{{ $i->estado === 'COMPLETADA' ? 'activo' : ($i->estado === 'RETIRADA' ? 'error' : 'advertencia') }}">{{ $i->estado }}</span></td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="vacio">Sin inscripciones.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <a href="{{ route('alumnos.index') }}" class="btn btn--secundario">&larr; Volver</a>
@endsection
