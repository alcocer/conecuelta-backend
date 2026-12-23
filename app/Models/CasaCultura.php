<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Casa de cultura (tabla casa_cultura). id_director apunta al director
 * asignado actualmente.
 */
class CasaCultura extends Model
{
    protected $table = 'casa_cultura';
    protected $primaryKey = 'id_casa_cultura';
    public $timestamps = false;

    protected $fillable = [
        'nombre',
        'municipio',
        'localidad',
        'direccion',
        'codigo_postal',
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
}
