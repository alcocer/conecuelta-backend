<?php

namespace App\Models;

use App\Models\Concerns\SincronizaNombreConUsuario;
use Illuminate\Database\Eloquent\Model;

/**
 * Perfil de rol ALUMNO (tabla alumno): datos escolares, de salud, de
 * emergencia y su tutor. Su PK es el mismo id_usuario de la tabla usuario.
 */
class Alumno extends Model
{
    use SincronizaNombreConUsuario;

    protected $table = 'alumno';
    protected $primaryKey = 'id_alumno';
    public $incrementing = false;
    public $timestamps = false;

    protected $fillable = [
        'id_alumno',
        'nombre',
        'apellido_paterno',
        'apellido_materno',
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
        'foto',
        'id_tutor',
        'tipo_tutor',
        'id_casa_cultura',
    ];

    /**
     * Conversión de tipos: padece_enfermedad se maneja como booleano.
     */
    protected function casts(): array
    {
        return [
            'padece_enfermedad' => 'boolean',
        ];
    }

    /**
     * Usuario al que pertenece este perfil (mismo id).
     */
    public function usuario()
    {
        return $this->belongsTo(Usuario::class, 'id_alumno', 'id_usuario');
    }

    /**
     * Inscripciones del alumno a cursos.
     */
    public function inscripciones()
    {
        return $this->hasMany(Inscripcion::class, 'id_alumno', 'id_alumno');
    }

    /**
     * Tutor (padre, madre o responsable) del alumno.
     */
    public function tutor()
    {
        return $this->belongsTo(Tutor::class, 'id_tutor', 'id_tutor');
    }

    /**
     * Casa de cultura a la que pertenece el alumno.
     */
    public function casaCultura()
    {
        return $this->belongsTo(CasaCultura::class, 'id_casa_cultura', 'id_casa_cultura');
    }
}
