<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Modificacion extends Model
{
    protected $table = 'modificacion';
    protected $primaryKey = 'id_modificacion';
    public $timestamps = false;

    protected $fillable = [
        'id_usuario',
        'accion',
        'entidad',
        'descripcion',
    ];

    protected function casts(): array
    {
        return [
            'fecha_hora' => 'datetime',
        ];
    }

    public function usuario()
    {
        return $this->belongsTo(Usuario::class, 'id_usuario', 'id_usuario');
    }
}
