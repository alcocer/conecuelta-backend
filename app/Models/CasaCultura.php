<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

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

    protected function casts(): array
    {
        return [
            'fecha_alta' => 'date',
        ];
    }

    public function director()
    {
        return $this->belongsTo(Director::class, 'id_director', 'id_director');
    }
}
