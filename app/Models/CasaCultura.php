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
        'direccion',
        'telefono',
        'fecha_fundacion',
        'id_director',
    ];

    public function director()
    {
        return $this->belongsTo(Director::class, 'id_director', 'id_director');
    }
}
