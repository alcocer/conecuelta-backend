<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Concursante extends Model
{
    protected $table = 'concursante';
    protected $primaryKey = 'id_concursante';
    public $timestamps = false;

    protected $fillable = [
        'nombre_completo',
        'direccion',
        'correo_electronico',
        'telefono',
        'seudonimo',
        'nombre_obra',
        'archivo_obra',
    ];
}
