<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Curso extends Model
{
    protected $table = 'curso';
    protected $primaryKey = 'id_curso';
    public $timestamps = false;

    protected $fillable = [
        'nombre_curso',
        'disciplina_artistica',
        'id_casa_cultura',
        'id_maestro',
        'fecha_inicio',
        'fecha_fin',
        'dias_clase',
        'hora_inicio',
        'hora_fin',
        'periodo',
        'cupo_maximo',
        'costo_inscripcion',
        'estado',
    ];

    public function casaCultura()
    {
        return $this->belongsTo(CasaCultura::class, 'id_casa_cultura', 'id_casa_cultura');
    }

    public function maestro()
    {
        return $this->belongsTo(Maestro::class, 'id_maestro', 'id_maestro');
    }

    public function inscripciones()
    {
        return $this->hasMany(Inscripcion::class, 'id_curso', 'id_curso');
    }
}
