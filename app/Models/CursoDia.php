<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Día de la semana en que se imparte un curso (tabla curso_dia: un renglón
 * por día, con clave id_curso + dia).
 */
class CursoDia extends Model
{
    protected $table = 'curso_dia';

    protected $primaryKey = 'id_curso';

    public $incrementing = false;

    public $timestamps = false;

    protected $fillable = ['id_curso', 'dia'];
}
