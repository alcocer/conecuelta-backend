<?php

namespace App\Models;

use App\Models\Concerns\GuardaNombreDeUsuario;
use Illuminate\Database\Eloquent\Model;

/**
 * Registro de la bitácora (tabla modificacion): quién hizo qué acción
 * (CREAR, ACTUALIZAR, BAJA o ELIMINAR), sobre qué entidad y registro
 * (id_registro) y cuándo. nombre_usuario guarda el nombre de quien lo hizo,
 * por si esa persona se elimina después.
 */
class Modificacion extends Model
{
    use GuardaNombreDeUsuario;

    public const COLUMNA_USUARIO = 'id_usuario';

    public const COLUMNA_NOMBRE = 'nombre_usuario';

    public const RELACION_USUARIO = 'usuario';

    /** Acciones de la bitácora, para los filtros. */
    public const ACCIONES = ['CREAR', 'ACTUALIZAR', 'BAJA', 'ELIMINAR'];

    protected $table = 'modificacion';
    protected $primaryKey = 'id_modificacion';
    public $timestamps = false;

    protected $fillable = [
        'id_usuario',
        'nombre_usuario',
        'accion',
        'entidad',
        'id_registro',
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
