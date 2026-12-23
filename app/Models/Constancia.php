<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Constancia (reconocimiento) emitida para una inscripción (tabla constancia),
 * con código de verificación y porcentaje de asistencia.
 */
class Constancia extends Model
{
    protected $table = 'constancia';
    protected $primaryKey = 'id_constancia';
    public $timestamps = false;

    protected $fillable = [
        'id_inscripcion',
        'fecha_emision',
        'codigo_verificacion',
        'porcentaje_asistencia',
        'firmado_por',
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
