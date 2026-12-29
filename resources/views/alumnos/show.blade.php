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
        <p><strong>Dirección:</strong> {{ $alumno->usuario->direccionCompleta() ?: '—' }}</p>
        <p><strong>Referencias:</strong> {{ $alumno->usuario->referencia ?: '—' }}</p>
        <p><strong>Teléfonos:</strong> {{ $alumno->telefono_1 ?: '—' }} {{ $alumno->telefono_2 ? ' / '.$alumno->telefono_2 : '' }}</p>
        <p><strong>En caso de emergencia llamar a:</strong> {{ $alumno->telefono_emergencia ?: '—' }}</p>
        <p><strong>Grupo indígena:</strong> {{ $alumno->grupoIndigenaTexto() }}</p>
        {{-- Datos de salud: solo en la ficha (quien puede verla). --}}
        @foreach (['Enfermedades' => [$alumno->tiene_enfermedad, $alumno->textoEnfermedades()], 'Alergias' => [$alumno->tiene_alergia, $alumno->textoAlergias()]] as $etiqueta => [$tiene, $texto])
            <p><strong>{{ $etiqueta }}:</strong>
                <span class="badge badge--{{ $tiene === null ? 'inactivo' : ($tiene ? 'advertencia' : 'activo') }}">{{ $texto }}</span>
            </p>
        @endforeach
        <p><strong>Tutor:</strong> {{ $alumno->tutorConParentesco() }}</p>
    </div>

    @php $persona = \App\Support\Persona::desde($alumno); @endphp
    @include('partials.estado-persona-card', ['persona' => $persona])

    @if ($alumno->tutor)
        <div class="card">
            <h2 class="card__titulo">Datos formales del tutor</h2>
            <p><strong>Nombre:</strong> {{ $alumno->tutor->nombre }} {{ $alumno->tutor->apellido_paterno }} {{ $alumno->tutor->apellido_materno }}</p>
            <p><strong>Tipo de tutor:</strong> {{ $alumno->tipo_tutor ? ucfirst(strtolower($alumno->tipo_tutor)) : '—' }}</p>
            <p><strong>Sexo:</strong> {{ $alumno->tutor->sexo ?: '—' }}</p>
            <p><strong>CURP:</strong> {{ $alumno->tutor->curp ?: '—' }}</p>
            <p><strong>Teléfono:</strong> {{ $alumno->tutor->telefono1 ?: '—' }}</p>
            <p><strong>Correo electrónico:</strong> {{ $alumno->tutor->email ?: '—' }}</p>
            <p><strong>Dirección:</strong> {{ $alumno->tutor->direccionCompleta() ?: '—' }}</p>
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

    @include('partials.historial-persona', ['persona' => $persona])

    <a href="{{ route('alumnos.index') }}" class="btn btn--secundario">&larr; Volver</a>
@endsection
