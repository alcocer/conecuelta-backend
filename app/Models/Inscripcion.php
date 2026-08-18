<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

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
        'estado',
        'situacion_pago',
    ];

    public function alumno()
    {
        return $this->belongsTo(Alumno::class, 'id_alumno', 'id_alumno');
    }

    public function curso()
    {
        return $this->belongsTo(Curso::class, 'id_curso', 'id_curso');
    }

    public function pagos()
    {
        return $this->hasMany(Pago::class, 'id_inscripcion', 'id_inscripcion');
    }

    public function asistencias()
    {
        return $this->hasMany(Asistencia::class, 'id_inscripcion', 'id_inscripcion');
    }

    public function constancia()
    {
        return $this->hasOne(Constancia::class, 'id_inscripcion', 'id_inscripcion');
    }
}
