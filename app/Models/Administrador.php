<?php

namespace App\Models;

use App\Models\Concerns\SincronizaNombreConUsuario;
use Illuminate\Database\Eloquent\Model;

/**
 * Perfil de rol ADMINISTRADOR (tabla administrador). Su PK es el mismo
 * id_usuario de la tabla usuario.
 */
class Administrador extends Model
{
    use SincronizaNombreConUsuario;

    protected $table = 'administrador';
    protected $primaryKey = 'id_administrador';
    public $incrementing = false;
    public $timestamps = false;

    protected $fillable = [
        'id_administrador',
        'nombre',
        'apellido_paterno',
        'apellido_materno',
        'nivel_acceso',
        'fecha_asignacion',
        'numero_empleado',
        'area',
    ];

    /**
     * es_general no se asigna desde formularios: solo la migración (o la base)
     * marca al administrador general.
     */
    protected function casts(): array
    {
        return [
            'es_general' => 'boolean',
        ];
    }

    /**
     * Usuario al que pertenece este perfil (mismo id).
     */
    public function usuario()
    {
        return $this->belongsTo(Usuario::class, 'id_administrador', 'id_usuario');
    }

    /**
     * Historial de modificaciones que este administrador ha realizado en el
     * sistema (altas, ediciones y bajas de otros registros).
     */
    public function modificaciones()
    {
        return $this->hasMany(Modificacion::class, 'id_usuario', 'id_administrador');
    }
}
