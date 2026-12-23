<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Registro de asistencia de una inscripción en una fecha de clase (tabla asistencia).
 */
class Asistencia extends Model
{
    protected $table = 'asistencia';
    protected $primaryKey = 'id_asistencia';
    public $timestamps = false;

    protected $fillable = [
        'id_inscripcion',
        'fecha_clase',
        'presente',
    ];

    /**
     * Conversión de tipos: presente se maneja como booleano.
     */
    protected function casts(): array
    {
        return [
            'presente' => 'boolean',
        ];
    }

    /**
     * Inscripción (alumno en un curso) a la que corresponde la asistencia.
     */
    public function inscripcion()
    {
        return $this->belongsTo(Inscripcion::class, 'id_inscripcion', 'id_inscripcion');
    }
}
