<?php

namespace App\Services;

use App\Models\Maestro;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/**
 * Maneja el almacenamiento de los documentos del maestro (INE, comprobante de
 * domicilio y hoja de trayectoria) en el disco privado "local"
 * (storage/app/private), fuera del webroot público, ya que son documentos de
 * identidad sensibles.
 *
 * La carta compromiso ahora es del curso (CartaCompromisoCursoService). Las
 * cartas que los maestros ya tenían (CAMPOS_ANTERIORES) se conservan solo
 * para consultarlas y descargarlas.
 */
class DocumentoMaestroService
{
    /** Documentos que se suben en el formulario del maestro. */
    public const CAMPOS = [
        'ine_documento',
        'comprobante_domicilio',
        'hoja_trayectoria',
    ];

    /** Cartas compromiso anteriores: solo consulta, ya no se suben. */
    public const CAMPOS_ANTERIORES = [
        'carta_compromiso_1',
        'carta_compromiso_2',
    ];

    /**
     * Regla de un documento: opcional, PDF, JPG o PNG, máximo 5 MB. "mimes"
     * revisa el contenido real del archivo, no solo su extensión.
     */
    public const REGLA_ARCHIVO = 'nullable|file|mimes:pdf,jpg,jpeg,png|max:5120';

    /**
     * Todos los documentos que se pueden descargar o que se borran con el
     * maestro: los actuales y las cartas anteriores.
     */
    public static function camposDescargables(): array
    {
        return [...self::CAMPOS, ...self::CAMPOS_ANTERIORES];
    }

    /**
     * Reglas de validación de cada documento del maestro: opcional, PDF, JPG o PNG, máximo 5 MB.
     */
    public function reglasValidacion(): array
    {
        $reglas = [];

        foreach (self::CAMPOS as $campo) {
            $reglas[$campo] = self::REGLA_ARCHIVO;
        }

        return $reglas;
    }

    /**
     * Guarda los archivos presentes en el request para un maestro y devuelve
     * un array [campo => ruta_relativa] listo para persistir en el modelo.
     */
    public function guardar(Request $request, int $idMaestro): array
    {
        $rutas = [];

        foreach (self::CAMPOS as $campo) {
            if ($request->hasFile($campo)) {
                $rutas[$campo] = $request->file($campo)->store("maestros/{$idMaestro}", 'local');
            }
        }

        return $rutas;
    }

    /**
     * Igual que guardar(), pero además borra el archivo anterior del campo
     * si ya existía (para reemplazos en update()).
     */
    public function reemplazar(Request $request, Maestro $maestro): array
    {
        $rutas = [];

        foreach (self::CAMPOS as $campo) {
            if ($request->hasFile($campo)) {
                if ($maestro->{$campo}) {
                    Storage::disk('local')->delete($maestro->{$campo});
                }

                $rutas[$campo] = $request->file($campo)->store("maestros/{$maestro->id_maestro}", 'local');
            }
        }

        return $rutas;
    }

    /**
     * Borra del disco privado todos los documentos del maestro, incluidas las
     * cartas compromiso anteriores.
     */
    public function eliminarTodos(Maestro $maestro): void
    {
        foreach (self::camposDescargables() as $campo) {
            if ($maestro->{$campo}) {
                Storage::disk('local')->delete($maestro->{$campo});
            }
        }
    }
}
