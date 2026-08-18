@extends('layouts.app')

@section('titulo', 'Cursos')

@section('contenido')
    <div class="barra-acciones">
        <form method="GET" class="filtros">
            <div class="form-grupo" style="margin-bottom:0;">
                <label for="estado">Estado</label>
                <select name="estado" id="estado" onchange="this.form.submit()">
                    <option value="">Todos</option>
                    @foreach (['ACTIVO', 'FINALIZADO', 'CANCELADO'] as $e)
                        <option value="{{ $e }}" @selected(request('estado') === $e)>{{ $e }}</option>
                    @endforeach
                </select>
            </div>
        </form>

        @if (in_array(auth()->user()->rol, ['ADMINISTRADOR', 'DIRECTOR']))
            <a href="{{ route('cursos.create') }}" class="btn">+ Nuevo curso</a>
        @endif
    </div>

    <div class="tabla-wrap">
        <table>
            <thead>
                <tr>
                    <th>Curso</th>
                    <th>Casa de cultura</th>
                    <th>Instructor</th>
                    <th>Período</th>
                    <th>Costo</th>
                    <th>Estado</th>
                    <th>Acciones</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($cursos as $curso)
                    <tr>
                        <td><a href="{{ route('cursos.show', $curso) }}">{{ $curso->nombre_curso }}</a></td>
                        <td>{{ $curso->casaCultura->nombre }}</td>
                        <td>{{ $curso->maestro?->usuario ? $curso->maestro->usuario->nombre.' '.$curso->maestro->usuario->apellido : '—' }}</td>
                        <td>{{ $curso->periodo }}</td>
                        <td>${{ number_format($curso->costo_inscripcion, 2) }}</td>
                        <td><span class="badge badge--{{ $curso->estado === 'ACTIVO' ? 'activo' : ($curso->estado === 'CANCELADO' ? 'error' : 'inactivo') }}">{{ $curso->estado }}</span></td>
                        <td class="acciones">
                            <a href="{{ route('cursos.show', $curso) }}" class="btn btn--secundario btn--pequeno">Ver</a>
                            @if (in_array(auth()->user()->rol, ['ADMINISTRADOR', 'DIRECTOR']))
                                <a href="{{ route('cursos.edit', $curso) }}" class="btn btn--secundario btn--pequeno">Editar</a>
                                <form method="POST" action="{{ route('cursos.destroy', $curso) }}" onsubmit="return confirm('¿Eliminar este curso?');">
                                    @csrf @method('DELETE')
                                    <button type="submit" class="btn btn--peligro btn--pequeno">Eliminar</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="vacio">No hay cursos para mostrar.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
@endsection
