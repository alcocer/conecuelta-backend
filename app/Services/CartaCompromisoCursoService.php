<?php

namespace App\Services;

use App\Models\Curso;
use App\Models\Usuario;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/**
 * Carta compromiso del curso: una sola por curso, en el disco privado
 * "local" (storage/app/private/cursos/<id>), fuera de public. Si se sube
 * otra, reemplaza a la anterior y el archivo viejo se borra. Se anota en la
 * bitácora cuando se sube o se reemplaza.
 */
class CartaCompromisoCursoService
{
    public const CAMPO = 'carta_compromiso';

    public function __construct(private RegistroModificacionService $bitacora) {}

    /**
     * Regla de validación: la misma de los documentos del maestro (opcional,
     * PDF, JPG o PNG de hasta 5 MB, revisando el contenido real).
     */
    public function reglas(): array
    {
        return [self::CAMPO => DocumentoMaestroService::REGLA_ARCHIVO];
    }

    /**
     * Guarda la carta que venga en la petición (si viene), reemplazando y
     * borrando la anterior, y lo anota en la bitácora.
     */
    public function guardar(Request $request, Curso $curso, Usuario $actor): void
    {
        if (! $request->hasFile(self::CAMPO)) {
            return;
        }

        $anterior = $curso->carta_compromiso;
        $ruta = $request->file(self::CAMPO)->store("cursos/{$curso->id_curso}", 'local');
        $curso->forceFill([self::CAMPO => $ruta])->save();

        if ($anterior && $anterior !== $ruta) {
            Storage::disk('local')->delete($anterior);
        }

        $accion = $anterior ? 'Reemplazó' : 'Subió';
        $this->bitacora->registrar($actor, 'ACTUALIZAR', 'Curso',
            "{$accion} la carta compromiso del curso {$curso->nombre_curso}.", $curso->id_curso);
    }

    /**
     * Ruta del archivo si existe en el disco, o null.
     */
    public function rutaExistente(Curso $curso): ?string
    {
        $ruta = $curso->carta_compromiso;

        return $ruta && Storage::disk('local')->exists($ruta) ? $ruta : null;
    }
}
