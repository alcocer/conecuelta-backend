<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Administrador extends Model
{
    protected $table = 'administrador';
    protected $primaryKey = 'id_administrador';
    public $incrementing = false;
    public $timestamps = false;

    protected $fillable = [
        'id_administrador',
        'nivel_acceso',
        'fecha_asignacion',
    ];

    public function usuario()
    {
        return $this->belongsTo(Usuario::class, 'id_administrador', 'id_usuario');
    }
}
