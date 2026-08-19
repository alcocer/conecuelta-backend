<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Alumno extends Model
{
    protected $table = 'alumno';
    protected $primaryKey = 'id_alumno';
    public $incrementing = false;
    public $timestamps = false;

    protected $fillable = [
        'id_alumno',
        'curp',
        'escolaridad',
        'ocupacion',
        'telefono_1',
        'telefono_2',
        'padece_enfermedad',
        'descripcion_enfermedad_alergia',
        'grupo_indigena',
        'nombre_padre_madre_tutor',
        'parentesco_tutor',
        'telefono_emergencia',
    ];

    protected function casts(): array
    {
        return [
            'padece_enfermedad' => 'boolean',
        ];
    }

    public function usuario()
    {
        return $this->belongsTo(Usuario::class, 'id_alumno', 'id_usuario');
    }

    public function inscripciones()
    {
        return $this->hasMany(Inscripcion::class, 'id_alumno', 'id_alumno');
    }
}
