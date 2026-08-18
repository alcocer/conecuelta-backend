@extends('layouts.app')

@section('titulo', 'Asistencia')

@section('contenido')
    <div class="card">
        <form method="GET" class="filtros">
            <div class="form-grupo" style="margin-bottom:0;min-width:260px;">
                <label for="id_curso">Curso</label>
                <select name="id_curso" id="id_curso" onchange="this.form.submit()">
                    <option value="">Seleccione un curso...</option>
                    @foreach ($cursos as $c)
                        <option value="{{ $c->id_curso }}" @selected(request('id_curso') == $c->id_curso)>{{ $c->nombre_curso }}</option>
                    @endforeach
                </select>
            </div>
            <a href="{{ route('asistencia.tomar') }}" class="btn">Tomar asistencia</a>
        </form>
    </div>

    @if ($cursoSeleccionado)
        <div class="card">
            <div class="barra-acciones">
                <h2 class="card__titulo" style="margin:0;">Historial — {{ $cursoSeleccionado->nombre_curso }}</h2>
                <a href="{{ route('asistencia.pdf', ['id_curso' => $cursoSeleccionado->id_curso]) }}" target="_blank" class="btn btn--secundario">Descargar lista de asistencia (PDF)</a>
            </div>
            <div class="tabla-wrap">
                <table>
                    <thead><tr><th>Alumno</th><th>Fecha</th><th>Presente</th></tr></thead>
                    <tbody>
                        @forelse ($registros as $r)
                            <tr>
                                <td>{{ $r->inscripcion->alumno->usuario->nombre }} {{ $r->inscripcion->alumno->usuario->apellido }}</td>
                                <td>{{ $r->fecha_clase }}</td>
                                <td><span class="badge badge--{{ $r->presente ? 'activo' : 'error' }}">{{ $r->presente ? 'Presente' : 'Ausente' }}</span></td>
                            </tr>
                        @empty
                            <tr><td colspan="3" class="vacio">Sin registros de asistencia para este curso.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    @endif
@endsection
