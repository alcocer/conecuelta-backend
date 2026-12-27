@extends('layouts.app')

@section('titulo', 'Casas de cultura')

@section('contenido')
    <div class="barra-acciones">
        <span class="texto-suave">{{ $casas->count() }} casa(s) de cultura registradas</span>
        @if (auth()->user()->rol === 'ADMINISTRADOR')
            <a href="{{ route('casas.create') }}" class="btn">+ Nueva casa de cultura</a>
        @endif
    </div>

    <div class="tabla-wrap">
        <table>
            <thead>
                <tr>
                    <th>Nombre</th>
                    <th>Municipio</th>
                    <th>Director</th>
                    <th>Acciones</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($casas as $casa)
                    <tr>
                        <td><a href="{{ route('casas.show', $casa) }}">{{ $casa->nombre }}</a></td>
                        <td>{{ $casa->nombre_municipio }}</td>
                        <td>{{ $casa->director?->usuario ? $casa->director->usuario->nombre.' '.$casa->director->usuario->apellido : '—' }}</td>
                        <td class="acciones">
                            <a href="{{ route('casas.show', $casa) }}" class="btn btn--secundario btn--pequeno">Ver</a>
                            @if (in_array(auth()->user()->rol, ['ADMINISTRADOR', 'DIRECTOR']))
                                <a href="{{ route('casas.edit', $casa) }}" class="btn btn--secundario btn--pequeno">Editar</a>
                            @endif
                            @if (auth()->user()->rol === 'ADMINISTRADOR')
                                <form method="POST" action="{{ route('casas.destroy', $casa) }}" onsubmit="return confirm('¿Eliminar esta casa de cultura?');">
                                    @csrf @method('DELETE')
                                    <button type="submit" class="btn btn--peligro btn--pequeno">Eliminar</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="vacio">No hay casas de cultura registradas.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
@endsection
