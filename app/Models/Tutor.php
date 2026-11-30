<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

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

    public function alumnos()
    {
        return $this->hasMany(Alumno::class, 'id_tutor', 'id_tutor');
    }
}
