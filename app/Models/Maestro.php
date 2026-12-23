<?php

namespace App\Models;

use App\Models\Concerns\SincronizaNombreConUsuario;
use Illuminate\Database\Eloquent\Model;

/**
 * Perfil de rol MAESTRO (tabla maestro): contrato, especialidad y rutas de
 * sus documentos en el disco privado. Su PK es el mismo id_usuario.
 */
class Maestro extends Model
{
    use SincronizaNombreConUsuario;

    protected $table = 'maestro';
    protected $primaryKey = 'id_maestro';
    public $incrementing = false;
    public $timestamps = false;

    protected $fillable = [
        'id_maestro',
        'nombre',
        'apellido_paterno',
        'apellido_materno',
        'id_casa_cultura',
        'numero_empleado',
        'numero_contrato',
        'especialidad_artistica',
        'formacion_academica',
        'tipo_contrato',
        'fecha_contratacion',
        'horas_asignadas',
        'curp',
        'foto',
        'ine_numero',
        'ine_documento',
        'comprobante_domicilio',
        'hoja_trayectoria',
        'semblanza',
        'carta_compromiso_1',
        'carta_compromiso_2',
    ];

    /**
     * Usuario al que pertenece este perfil (mismo id).
     */
    public function usuario()
    {
        return $this->belongsTo(Usuario::class, 'id_maestro', 'id_usuario');
    }

    /**
     * Casa de cultura donde trabaja el maestro.
     */
    public function casaCultura()
    {
        return $this->belongsTo(CasaCultura::class, 'id_casa_cultura', 'id_casa_cultura');
    }
}
