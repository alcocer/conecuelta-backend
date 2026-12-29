<?php

namespace App\Models;

use App\Models\Concerns\GuardaNombreDeUsuario;
use Illuminate\Database\Eloquent\Model;

/**
 * Constancia (reconocimiento) emitida para una inscripción (tabla constancia),
 * con código de verificación y porcentaje de asistencia.
 */
class Constancia extends Model
{
    use GuardaNombreDeUsuario;

    public const COLUMNA_USUARIO = 'firmado_por';

    public const COLUMNA_NOMBRE = 'nombre_firmante';

    public const RELACION_USUARIO = 'firmante';

    protected $table = 'constancia';
    protected $primaryKey = 'id_constancia';
    public $timestamps = false;

    protected $fillable = [
        'id_inscripcion',
        'fecha_emision',
        'codigo_verificacion',
        'porcentaje_asistencia',
        'firmado_por',
        'nombre_firmante',
    ];

    /**
     * Inscripción a la que corresponde la constancia.
     */
    public function inscripcion()
    {
        return $this->belongsTo(Inscripcion::class, 'id_inscripcion', 'id_inscripcion');
    }

    /**
     * Usuario que emitió y firmó la constancia.
     */
    public function firmante()
    {
        return $this->belongsTo(Usuario::class, 'firmado_por', 'id_usuario');
    }
}
