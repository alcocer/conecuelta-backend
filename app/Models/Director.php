<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Director extends Model
{
    protected $table = 'director';
    protected $primaryKey = 'id_director';
    public $incrementing = false;
    public $timestamps = false;

    protected $fillable = [
        'id_director',
        'id_casa_cultura',
        'fecha_inicio_cargo',
        'fecha_fin_cargo',
        'numero_nombramiento',
    ];

    public function usuario()
    {
        return $this->belongsTo(Usuario::class, 'id_director', 'id_usuario');
    }

    public function casaCultura()
    {
        return $this->belongsTo(CasaCultura::class, 'id_casa_cultura', 'id_casa_cultura');
    }
}
