<?php

namespace App\Models;

use App\Models\Concerns\SincronizaNombreConUsuario;
use Illuminate\Database\Eloquent\Model;

class Director extends Model
{
    use SincronizaNombreConUsuario;

    protected $table = 'director';
    protected $primaryKey = 'id_director';
    public $incrementing = false;
    public $timestamps = false;

    protected $fillable = [
        'id_director',
        'nombre',
        'apellido_paterno',
        'apellido_materno',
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

    /**
     * Historial de modificaciones que este director ha realizado en el
     * sistema (altas, ediciones y bajas de otros registros).
     */
    public function modificaciones()
    {
        return $this->hasMany(Modificacion::class, 'id_usuario', 'id_director');
    }
}
