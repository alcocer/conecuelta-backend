<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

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

    public function inscripcion()
    {
        return $this->belongsTo(Inscripcion::class, 'id_inscripcion', 'id_inscripcion');
    }

    public function firmante()
    {
        return $this->belongsTo(Usuario::class, 'firmado_por', 'id_usuario');
    }
}
