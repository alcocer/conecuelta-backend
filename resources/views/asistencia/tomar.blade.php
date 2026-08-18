@extends('layouts.app')

@section('titulo', 'Tomar asistencia')

@section('contenido')
    <div class="card">
        <form method="GET" action="{{ route('asistencia.tomar') }}" class="filtros">
            <div class="form-grupo" style="margin-bottom:0;min-width:260px;">
                <label for="id_curso">Curso</label>
                <select name="id_curso" id="id_curso" onchange="this.form.submit()">
                    <option value="">Seleccione un curso...</option>
                    @foreach ($cursos as $c)
                        <option value="{{ $c->id_curso }}" @selected($curso && $curso->id_curso === $c->id_curso)>{{ $c->nombre_curso }}</option>
                    @endforeach
                </select>
            </div>
            <div class="form-grupo" style="margin-bottom:0;">
                <label for="fecha">Fecha</label>
                <input type="date" name="fecha" id="fecha" value="{{ $fecha }}" onchange="this.form.submit()">
            </div>
        </form>
    </div>

    @if ($curso)
        <div class="card">
            <div class="barra-acciones">
                <h2 class="card__titulo" style="margin:0;">{{ $curso->nombre_curso }} — {{ $fecha }}</h2>
                <a href="{{ route('asistencia.pdf', ['id_curso' => $curso->id_curso, 'fecha' => $fecha]) }}" target="_blank" class="btn btn--secundario">Descargar lista de asistencia (PDF)</a>
            </div>

            @if ($inscripciones->isEmpty())
                <p class="vacio">Este curso no tiene alumnos con inscripción activa.</p>
            @else
                <form method="POST" action="{{ route('asistencia.guardar') }}">
                    @csrf
                    <input type="hidden" name="id_curso" value="{{ $curso->id_curso }}">
                    <input type="hidden" name="fecha_clase" value="{{ $fecha }}">

                    <div class="tabla-wrap">
                        <table>
                            <thead><tr><th>Alumno</th><th>Presente</th></tr></thead>
                            <tbody>
                                @foreach ($inscripciones as $i)
                                    <tr>
                                        <td>
                                            {{ $i->alumno->usuario->nombre }} {{ $i->alumno->usuario->apellido }}
                                            <input type="hidden" name="inscripciones[]" value="{{ $i->id_inscripcion }}">
                                        </td>
                                        <td>
                                            <input type="checkbox" name="presentes[]" value="{{ $i->id_inscripcion }}"
                                                style="width:auto;"
                                                @checked(optional($asistenciasPrevias->get($i->id_inscripcion))->presente)>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>

                    <button type="submit" class="btn" style="margin-top:16px;">Guardar asistencia</button>
                </form>
            @endif
        </div>
    @endif
@endsection
