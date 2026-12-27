<?php

namespace App\Services;

/**
 * Dirección dividida en partes (Fase 3): Calle, Número de casa, Colonia,
 * Municipio, CP (5 dígitos) y Referencias.
 *
 * Las personas (administrador, director, maestro y alumno) la guardan en la
 * tabla usuario con el CP en "cp"; la casa de cultura la guarda en su tabla
 * con el CP en "codigo_postal". Todas las partes son opcionales; el mensaje
 * del CP sale de lang/es/validation.php ("código postal").
 *
 * El municipio se elige del catálogo (tabla municipio) y se guarda su clave
 * INEGI en cve_mun; el modelo copia el nombre a la columna "municipio"
 * (ver Models/Concerns/TieneMunicipio).
 */
class DireccionService
{
    /** Columnas de la dirección de una persona (tabla usuario). */
    public const CAMPOS_PERSONA = ['calle', 'numero', 'colonia', 'cve_mun', 'cp', 'referencia'];

    /** Columnas de la dirección de una casa de cultura. */
    public const CAMPOS_CASA = ['calle', 'numero', 'colonia', 'cve_mun', 'codigo_postal', 'referencia'];

    /**
     * Reglas de validación de la dirección. $campoCp es "cp" para personas y
     * "codigo_postal" para casas de cultura.
     */
    public function reglas(string $campoCp = 'cp'): array
    {
        return [
            'calle' => 'nullable|string|max:255',
            'numero' => 'nullable|string|max:20',
            'colonia' => 'nullable|string|max:100',
            'cve_mun' => self::reglaMunicipio(),
            $campoCp => 'nullable|digits:5',
            'referencia' => 'nullable|string|max:255',
        ];
    }

    /**
     * Regla del municipio: opcional, pero si viene debe ser una clave del
     * catálogo (por ejemplo "101"; la 095 no existe). La usan también los tutores.
     */
    public static function reglaMunicipio(): string
    {
        return 'nullable|string|size:3|exists:municipio,cve_mun';
    }

    /**
     * Toma de los datos validados solo las partes de la dirección de una
     * persona, para guardarlas en usuario.
     */
    public function datosPersona(array $data): array
    {
        return array_intersect_key($data, array_flip(self::CAMPOS_PERSONA));
    }

    /**
     * Arma la dirección completa en una línea, por ejemplo
     * "Av. Central 12, Col. Centro, Tuxtla Gutiérrez, C.P. 29000".
     * Las partes vacías se omiten; sin ninguna parte devuelve "".
     */
    public static function armar(?string $calle, ?string $numero, ?string $colonia, ?string $municipio, ?string $cp): string
    {
        $limpio = fn (?string $valor) => trim((string) $valor);

        $partes = [
            trim($limpio($calle).' '.$limpio($numero)),
            $limpio($colonia) !== '' ? 'Col. '.$limpio($colonia) : '',
            $limpio($municipio),
            $limpio($cp) !== '' ? 'C.P. '.$limpio($cp) : '',
        ];

        return implode(', ', array_filter($partes, fn ($parte) => $parte !== ''));
    }
}
