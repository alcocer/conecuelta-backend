<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Curso o taller que imparte un maestro en una casa de cultura (tabla curso).
 */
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

    /**
     * Casa de cultura donde se imparte el curso.
     */
    public function casaCultura()
    {
        return $this->belongsTo(CasaCultura::class, 'id_casa_cultura', 'id_casa_cultura');
    }

    /**
     * Maestro que imparte el curso.
     */
    public function maestro()
    {
        return $this->belongsTo(Maestro::class, 'id_maestro', 'id_maestro');
    }

    /**
     * Inscripciones de alumnos al curso.
     */
    public function inscripciones()
    {
        return $this->hasMany(Inscripcion::class, 'id_curso', 'id_curso');
    }
}
