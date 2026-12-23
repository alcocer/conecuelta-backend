<?php

namespace App\Services;

use App\Models\Maestro;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/**
 * Maneja el almacenamiento de los documentos del maestro (INE, comprobante de
 * domicilio, hoja de trayectoria, cartas compromiso) en el disco privado
 * "local" (storage/app/private), fuera del webroot público, ya que son
 * documentos de identidad sensibles.
 */
class DocumentoMaestroService
{
    public const CAMPOS = [
        'ine_documento',
        'comprobante_domicilio',
        'hoja_trayectoria',
        'carta_compromiso_1',
        'carta_compromiso_2',
    ];

    /**
     * Reglas de validación de cada documento del maestro: opcional, PDF, JPG o PNG, máximo 5 MB.
     */
    public function reglasValidacion(): array
    {
        $reglas = [];

        foreach (self::CAMPOS as $campo) {
            $reglas[$campo] = 'nullable|file|mimes:pdf,jpg,jpeg,png|max:5120';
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
     * Borra del disco privado todos los documentos del maestro (los campos de CAMPOS).
     */
    public function eliminarTodos(Maestro $maestro): void
    {
        foreach (self::CAMPOS as $campo) {
            if ($maestro->{$campo}) {
                Storage::disk('local')->delete($maestro->{$campo});
            }
        }
    }
}
