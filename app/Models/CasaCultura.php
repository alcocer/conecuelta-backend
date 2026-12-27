<?php

namespace App\Models;

use App\Models\Concerns\TieneMunicipio;
use App\Services\DireccionService;
use Illuminate\Database\Eloquent\Model;

/**
 * Casa de cultura (tabla casa_cultura). id_director apunta al director
 * asignado actualmente.
 */
class CasaCultura extends Model
{
    use TieneMunicipio;

    protected $table = 'casa_cultura';
    protected $primaryKey = 'id_casa_cultura';
    public $timestamps = false;

    protected $fillable = [
        'nombre',
        'cve_mun',
        'localidad',
        'direccion',
        'calle',
        'numero',
        'colonia',
        'codigo_postal',
        'referencia',
        'telefono',
        'redes_sociales',
        'correo',
        'fecha_alta',
        'logotipo',
        'id_director',
    ];

    /**
     * Conversión de tipos: fecha_alta se maneja como fecha.
     */
    protected function casts(): array
    {
        return [
            'fecha_alta' => 'date',
        ];
    }

    /**
     * Director asignado a la casa de cultura.
     */
    public function director()
    {
        return $this->belongsTo(Director::class, 'id_director', 'id_director');
    }

    /**
     * Dirección completa armada con sus partes (calle y número, colonia,
     * municipio y código postal), o "" si no tiene ninguna.
     */
    public function direccionCompleta(): string
    {
        return DireccionService::armar($this->calle, $this->numero, $this->colonia, $this->nombre_municipio, $this->codigo_postal);
    }
}
