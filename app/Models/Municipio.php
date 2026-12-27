<?php

namespace App\Models;

use App\Services\CatalogoMunicipiosService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * Municipio de Chiapas del catálogo INEGI (tabla municipio). Solo se consulta:
 * la tabla se llena con la migración 2026_12_26_000006 o con MunicipioSeeder.
 */
class Municipio extends Model
{
    protected $table = 'municipio';
    protected $primaryKey = 'cve_mun';
    protected $keyType = 'string';
    public $incrementing = false;
    public $timestamps = false;

    protected $fillable = ['cve_mun', 'nombre'];

    /** Catálogo clave => nombre, leído una sola vez por proceso. */
    private static ?array $nombres = null;

    /**
     * Catálogo clave => nombre en orden alfabético (sin importar acentos).
     *
     * @return array<string, string>
     */
    public static function nombres(): array
    {
        if (self::$nombres === null) {
            $nombres = static::query()->pluck('nombre', 'cve_mun')->all();
            uasort($nombres, fn ($a, $b) => strcmp(CatalogoMunicipiosService::normalizar($a), CatalogoMunicipiosService::normalizar($b)));
            self::$nombres = $nombres;
        }

        return self::$nombres;
    }

    /**
     * Municipios en orden alfabético, para las listas y la API.
     *
     * @return Collection<int, array{cve_mun: string, nombre: string}>
     */
    public static function ordenados(): Collection
    {
        return collect(self::nombres())->map(fn ($nombre, $clave) => ['cve_mun' => (string) $clave, 'nombre' => $nombre])->values();
    }

    /**
     * Nombre del municipio con esa clave, o null si no existe.
     */
    public static function nombre(?string $clave): ?string
    {
        return $clave === null || $clave === '' ? null : (self::nombres()[$clave] ?? null);
    }
}
