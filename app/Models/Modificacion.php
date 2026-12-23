<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Registro de la bitácora (tabla modificacion): quién hizo qué acción
 * (CREAR, ACTUALIZAR o ELIMINAR), sobre qué entidad y cuándo.
 */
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

    /**
     * Conversión de tipos: fecha_hora se maneja como fecha y hora.
     */
    protected function casts(): array
    {
        return [
            'fecha_hora' => 'datetime',
        ];
    }

    /**
     * Usuario que realizó el cambio.
     */
    public function usuario()
    {
        return $this->belongsTo(Usuario::class, 'id_usuario', 'id_usuario');
    }
}
