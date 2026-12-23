<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Tutor (padre, madre o responsable) de uno o varios alumnos (tabla tutor).
 */
class Tutor extends Model
{
    protected $table = 'tutor';
    protected $primaryKey = 'id_tutor';
    public $timestamps = false;

    protected $fillable = [
        'nombre',
        'apellido_paterno',
        'apellido_materno',
        'sexo',
        'calle',
        'colonia',
        'numero',
        'cp',
        'municipio',
        'referencia',
        'telefono1',
        'email',
        'curp',
        'foto',
    ];

    /**
     * Alumnos a cargo de este tutor.
     */
    public function alumnos()
    {
        return $this->hasMany(Alumno::class, 'id_tutor', 'id_tutor');
    }
}
