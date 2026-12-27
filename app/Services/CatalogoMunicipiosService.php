<?php

namespace App\Services;

use Illuminate\Support\Str;
use RuntimeException;

/**
 * Catálogo de los 124 municipios de Chiapas con su clave INEGI (CVE_MUN), que
 * se lee de database/data/municipios-chiapas.txt (formato "CVE_MUN|NOMBRE").
 *
 * Lo usan la migración y el seeder que llenan la tabla municipio, y la
 * migración que relaciona el municipio escrito a mano con su clave.
 */
class CatalogoMunicipiosService
{
    /** Archivo del catálogo, relativo a la carpeta database/. */
    public const ARCHIVO = 'data/municipios-chiapas.txt';

    /**
     * Nombres que se corrigen respecto al archivo (la clave no cambia).
     */
    public const CORRECCIONES = [
        '008' => 'Ángel Albino Corzo',
        '017' => 'Cintalapa de Figueroa',
    ];

    /**
     * Municipios del archivo, ya con las correcciones, como clave => nombre.
     *
     * @return array<string, string>
     */
    public static function municipios(): array
    {
        $ruta = database_path(self::ARCHIVO);
        if (! is_file($ruta)) {
            throw new RuntimeException("No se encontró el catálogo de municipios en {$ruta}.");
        }

        $municipios = [];
        foreach (preg_split('/\r\n|\r|\n/', (string) file_get_contents($ruta)) as $numero => $linea) {
            $linea = trim(preg_replace('/^\xEF\xBB\xBF/', '', $linea));
            if ($linea === '' || ($numero === 0 && str_starts_with(strtoupper($linea), 'CVE_MUN'))) {
                continue;
            }

            [$clave, $nombre] = array_map('trim', explode('|', $linea, 2) + [1 => '']);
            if (! preg_match('/^\d{3}$/', $clave) || $nombre === '') {
                throw new RuntimeException("Línea inválida en el catálogo de municipios: \"{$linea}\".");
            }
            $municipios[$clave] = self::CORRECCIONES[$clave] ?? $nombre;
        }

        return $municipios;
    }

    /**
     * Filas listas para insertar en la tabla municipio.
     *
     * @return list<array{cve_mun: string, nombre: string}>
     */
    public static function filas(): array
    {
        $filas = [];
        foreach (self::municipios() as $clave => $nombre) {
            $filas[] = ['cve_mun' => (string) $clave, 'nombre' => $nombre];
        }

        return $filas;
    }

    /**
     * Texto para comparar nombres: sin acentos, en minúsculas y con un solo
     * espacio entre palabras ("  Tuxtla   GUTIÉRREZ " → "tuxtla gutierrez").
     */
    public static function normalizar(?string $texto): string
    {
        $texto = Str::ascii(mb_strtolower(trim((string) $texto), 'UTF-8'));

        return trim(preg_replace('/\s+/', ' ', $texto));
    }

    /**
     * Índice nombre normalizado => clave. Incluye también los nombres del
     * archivo antes de corregirlos ("Cintalapa"), para reconocer los datos
     * capturados con el nombre anterior.
     *
     * @return array<string, string>
     */
    public static function indicePorNombre(): array
    {
        $indice = [];
        foreach (self::municipios() as $clave => $nombre) {
            $indice[self::normalizar($nombre)] = (string) $clave;
        }
        $indice[self::normalizar('Angel Albino Corzo')] = '008';
        $indice[self::normalizar('Cintalapa')] = '017';

        return $indice;
    }

    /**
     * Clave del municipio cuyo nombre coincide con el texto (sin importar
     * acentos, mayúsculas ni espacios de más), o null si no hay coincidencia.
     */
    public static function claveDe(?string $texto, ?array $indice = null): ?string
    {
        $buscado = self::normalizar($texto);
        if ($buscado === '') {
            return null;
        }

        return ($indice ?? self::indicePorNombre())[$buscado] ?? null;
    }
}
