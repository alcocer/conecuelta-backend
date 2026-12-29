@extends('layouts.app')

@section('titulo', 'Eliminar definitivamente')

@section('contenido')
    <div class="card" style="max-width:720px;">
        <h2 class="card__titulo">Eliminar definitivamente a {{ $persona->nombre() }}</h2>
        <p>
            {{ ucfirst($persona->etiqueta()) }}
            @if ($persona->nombreCasa()) · {{ $persona->nombreCasa() }} @endif
            · <x-estado-persona :estado="$persona->estado()" />
        </p>

        @if ($impedimento)
            <div class="alerta alerta--error">{{ $impedimento }}</div>
        @endif

        <h3 style="font-size:14px;margin:16px 0 6px;color:#4d1620;">Se borrará</h3>
        <ul style="margin:0 0 10px;padding-left:20px;">
            @foreach ($resumen['borrar'] as $linea)
                <li>{{ $linea }}</li>
            @endforeach
        </ul>

        <h3 style="font-size:14px;margin:16px 0 6px;color:#4d1620;">Se conservará</h3>
        <ul style="margin:0 0 10px;padding-left:20px;">
            @foreach ($resumen['conservar'] as $linea)
                <li>{{ $linea }}</li>
            @endforeach
        </ul>
        <p class="texto-suave" style="font-size:13px;">Lo que se conserva seguirá mostrando su nombre con la marca "(eliminado)".</p>

        @unless ($impedimento)
            <form method="POST" action="{{ route('personas.eliminar', [$persona->tipo, $persona->id()]) }}" class="form" style="margin-top:16px;">
                @csrf @method('DELETE')
                <div class="form-grupo">
                    <label for="motivo_eliminacion">Motivo de la eliminación</label>
                    <textarea id="motivo_eliminacion" name="motivo_eliminacion" rows="3" maxlength="500" required>{{ old('motivo_eliminacion') }}</textarea>
                    @error('motivo_eliminacion') <div class="error">{{ $message }}</div> @enderror
                </div>
                <div class="form-grupo">
                    <label for="confirmacion">Para confirmar, escribe {{ $persona->queEscribir() }}: <code>{{ $persona->textoConfirmacion() }}</code></label>
                    <input type="text" id="confirmacion" name="confirmacion" autocomplete="off" required>
                    @error('confirmacion') <div class="error">{{ $message }}</div> @enderror
                </div>
                <p style="color:#b91c1c;font-weight:600;">Esta acción no se puede deshacer.</p>
                <button type="submit" class="btn btn--peligro">Eliminar definitivamente</button>
                <a href="{{ $persona->urlFicha() }}" class="btn btn--secundario">Cancelar</a>
            </form>
        @else
            <a href="{{ $persona->urlFicha() }}" class="btn btn--secundario">&larr; Volver a la ficha</a>
        @endunless
    </div>
@endsection
