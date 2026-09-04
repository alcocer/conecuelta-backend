@extends('layouts.app')

@section('titulo', 'Tutores')

@section('contenido')
    <div class="barra-acciones">
        <span class="texto-suave">{{ $tutores->count() }} tutor(es)</span>
        <div style="display:flex;gap:10px;">
            <a href="{{ route('tutores.buscarAlumno') }}" class="btn btn--secundario">Buscar alumno</a>
            @if (auth()->user()->rol === 'DIRECTOR')
                <a href="{{ route('tutores.create') }}" class="btn">+ Nuevo tutor</a>
            @endif
        </div>
    </div>

    <div class="tabla-wrap">
        <table>
            <thead><tr><th>Nombre</th><th>CURP</th><th>Teléfono</th><th>Correo electrónico</th><th>Alumnos</th><th>Acciones</th></tr></thead>
            <tbody>
                @forelse ($tutores as $t)
                    <tr>
                        <td>{{ $t->nombre }} {{ $t->apellido_paterno }} {{ $t->apellido_materno }}</td>
                        <td>{{ $t->curp ?: '—' }}</td>
                        <td>{{ $t->telefono1 ?: '—' }}</td>
                        <td>{{ $t->email ?: '—' }}</td>
                        <td>{{ $t->alumnos_count }}</td>
                        <td class="acciones">
                            <a href="{{ route('tutores.show', $t) }}" class="btn btn--secundario btn--pequeno">Ver</a>
                            @if (auth()->user()->rol === 'DIRECTOR')
                                <a href="{{ route('tutores.edit', $t) }}" class="btn btn--secundario btn--pequeno">Editar</a>
                                <form method="POST" action="{{ route('tutores.destroy', $t) }}" onsubmit="return confirm('¿Eliminar este tutor?');">
                                    @csrf @method('DELETE')
                                    <button type="submit" class="btn btn--peligro btn--pequeno">Eliminar</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="vacio">No hay tutores registrados.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
@endsection
