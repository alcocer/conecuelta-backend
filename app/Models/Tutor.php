<?php

namespace App\Models;

use App\Models\Concerns\TieneMunicipio;
use App\Services\DireccionService;
use Illuminate\Database\Eloquent\Model;

/**
 * Tutor (padre, madre o responsable) de uno o varios alumnos (tabla tutor).
 */
class Tutor extends Model
{
    use TieneMunicipio;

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
        'cve_mun',
        'referencia',
        'telefono1',
        'email',
        'curp',
        'foto',
        'id_casa_cultura',
        'estado',
    ];

    /** Un tutor nuevo está activo (igual que el valor por defecto de la tabla). */
    protected $attributes = [
        'estado' => 'ACTIVO',
    ];

    /**
     * Conversión de tipos: fecha_baja se maneja como fecha y hora.
     */
    protected function casts(): array
    {
        return [
            'fecha_baja' => 'datetime',
        ];
    }

    /**
     * Nombre completo para mostrar ("Ana López Ruiz"); omite el apellido
     * materno cuando se guardó como 'SIN APELLIDO'.
     */
    public function nombreCompleto(): string
    {
        $materno = $this->apellido_materno === 'SIN APELLIDO' ? '' : $this->apellido_materno;

        return trim(preg_replace('/\s+/', ' ', "{$this->nombre} {$this->apellido_paterno} {$materno}"));
    }

    /**
     * Solo los registros activos (para listas donde se elige a alguien en un
     * registro nuevo).
     */
    public function scopeActivos($query)
    {
        return $query->where($this->getTable().'.estado', 'ACTIVO');
    }

    /**
     * Alumnos a cargo de este tutor.
     */
    public function alumnos()
    {
        return $this->hasMany(Alumno::class, 'id_tutor', 'id_tutor');
    }

    /**
     * Casa de cultura a la que pertenece el tutor.
     */
    public function casaCultura()
    {
        return $this->belongsTo(CasaCultura::class, 'id_casa_cultura', 'id_casa_cultura');
    }

    /**
     * Dirección completa armada con sus partes (calle y número, colonia,
     * municipio y código postal), o "" si no tiene ninguna.
     */
    public function direccionCompleta(): string
    {
        return DireccionService::armar($this->calle, $this->numero, $this->colonia, $this->nombre_municipio, $this->cp);
    }
}
