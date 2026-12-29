@extends('layouts.app')

@section('titulo', 'Tutores')

@section('contenido')
    <div class="barra-acciones">
        <div style="display:flex;gap:14px;align-items:center;flex-wrap:wrap;">
            <span class="texto-suave">{{ $tutores->count() }} tutor(es)</span>
            <x-filtro-estado :estado="$estado" />
        </div>
        <div style="display:flex;gap:10px;">
            <a href="{{ route('tutores.buscarAlumno') }}" class="btn btn--secundario">Buscar alumno</a>
            @if (auth()->user()->rol === 'DIRECTOR')
                <a href="{{ route('tutores.create') }}" class="btn">+ Nuevo tutor</a>
            @endif
        </div>
    </div>

    <div class="tabla-wrap">
        <table>
            <thead><tr><th>Nombre</th><th>CURP</th><th>Teléfono</th><th>Correo electrónico</th><th>Alumnos</th><th>Estado</th><th>Acciones</th></tr></thead>
            <tbody>
                @forelse ($tutores as $t)
                    <tr>
                        <td><a href="{{ route('tutores.show', $t) }}">{{ $t->nombreCompleto() }}</a></td>
                        <td>{{ $t->curp ?: '—' }}</td>
                        <td>{{ $t->telefono1 ?: '—' }}</td>
                        <td>{{ $t->email ?: '—' }}</td>
                        <td>{{ $t->alumnos_count }}</td>
                        <td><x-estado-persona :estado="$t->estado" /></td>
                        <td class="acciones">
                            <a href="{{ route('tutores.show', $t) }}" class="btn btn--secundario btn--pequeno">Ver</a>
                            @if (auth()->user()->rol === 'DIRECTOR')
                                <a href="{{ route('tutores.edit', $t) }}" class="btn btn--secundario btn--pequeno">Editar</a>
                            @endif
                            <x-acciones-persona :modelo="$t" />
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="vacio">No hay tutores para mostrar.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
@endsection
