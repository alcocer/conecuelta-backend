<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Inscripción de un alumno a un curso (tabla inscripcion): folio, estado,
 * monto pagado y situación de pago.
 */
class Inscripcion extends Model
{
    protected $table = 'inscripcion';
    protected $primaryKey = 'id_inscripcion';
    public $timestamps = false;

    protected $fillable = [
        'id_alumno',
        'id_curso',
        'numero_folio',
        'fecha_inscripcion',
        'edad_al_inscribirse',
        'direccion_actual',
        'monto_pagado',
        'costo_acordado',
        'estado',
        'situacion_pago',
    ];

    /**
     * Alumno inscrito.
     */
    public function alumno()
    {
        return $this->belongsTo(Alumno::class, 'id_alumno', 'id_alumno');
    }

    /**
     * Curso al que se inscribió.
     */
    public function curso()
    {
        return $this->belongsTo(Curso::class, 'id_curso', 'id_curso');
    }

    /**
     * Pagos registrados para esta inscripción.
     */
    public function pagos()
    {
        return $this->hasMany(Pago::class, 'id_inscripcion', 'id_inscripcion');
    }

    /**
     * Registros de asistencia de esta inscripción.
     */
    public function asistencias()
    {
        return $this->hasMany(Asistencia::class, 'id_inscripcion', 'id_inscripcion');
    }

    /**
     * Constancia emitida para esta inscripción, si existe (máximo una).
     */
    public function constancia()
    {
        return $this->hasOne(Constancia::class, 'id_inscripcion', 'id_inscripcion');
    }

    /**
     * Indica si la inscripción ya está pagada: tiene su pago (en una sola
     * exhibición) o su costo acordado es 0 (beca completa).
     */
    public function estaPagada(): bool
    {
        if ((int) round(((float) $this->costo_acordado) * 100) === 0) {
            return true;
        }

        return $this->relationLoaded('pagos') ? $this->pagos->isNotEmpty() : $this->pagos()->exists();
    }
}
