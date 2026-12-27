<?php

namespace App\Models\Concerns;

use App\Models\Municipio;

/**
 * Municipio del catálogo (columna cve_mun) en usuario, tutor y casa_cultura.
 *
 * - Al guardar, si cambió la clave, copia el nombre del catálogo a la columna
 *   de texto anterior "municipio" (la conservan los reportes de estadísticas
 *   y los registros viejos), o la deja vacía si se quitó el municipio.
 * - nombre_municipio da el nombre del catálogo; si el registro todavía no
 *   tiene clave (dato viejo que no coincidió con el catálogo), el texto anterior.
 */
trait TieneMunicipio
{
    public static function bootTieneMunicipio(): void
    {
        static::saving(function ($modelo) {
            if ($modelo->isDirty('cve_mun')) {
                $modelo->municipio = Municipio::nombre($modelo->cve_mun);
            }
        });
    }

    public function initializeTieneMunicipio(): void
    {
        $this->append('nombre_municipio');
    }

    /**
     * Municipio del registro (relación con el catálogo).
     */
    public function municipioCatalogo()
    {
        return $this->belongsTo(Municipio::class, 'cve_mun', 'cve_mun');
    }

    /**
     * Nombre del municipio para mostrar (fichas, listados, PDF y API).
     */
    public function getNombreMunicipioAttribute(): ?string
    {
        $clave = $this->attributes['cve_mun'] ?? null;
        if ($clave !== null && $clave !== '') {
            return Municipio::nombre($clave);
        }

        $texto = trim((string) ($this->attributes['municipio'] ?? ''));

        return $texto === '' ? null : $texto;
    }
}
