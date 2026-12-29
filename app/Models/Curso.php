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
        'hora_inicio',
        'hora_fin',
        'periodo',
        'cupo_maximo',
        'costo_inscripcion',
        'estado',
    ];

    /**
     * Días de la semana (clave => nombre), en orden. Se guardan en curso_dia.
     */
    public const DIAS = [
        'LUNES' => 'Lunes',
        'MARTES' => 'Martes',
        'MIERCOLES' => 'Miércoles',
        'JUEVES' => 'Jueves',
        'VIERNES' => 'Viernes',
        'SABADO' => 'Sábado',
        'DOMINGO' => 'Domingo',
    ];

    /**
     * La ruta interna de la carta compromiso no se devuelve en la API; solo
     * si el curso la tiene (se descarga por su ruta protegida). dias_clase es
     * el texto libre anterior, que solo se conserva como respaldo: los días
     * se devuelven en "dias".
     */
    protected $hidden = ['carta_compromiso', 'dias_clase', 'diasDeClase'];

    protected $appends = ['tiene_carta_compromiso', 'dias'];

    /** Los días se cargan siempre junto con el curso (se muestran y se devuelven en la API). */
    protected $with = ['diasDeClase'];

    public function getTieneCartaCompromisoAttribute(): bool
    {
        return filled($this->attributes['carta_compromiso'] ?? null);
    }

    /**
     * Días de la semana en que se imparte el curso (tabla curso_dia).
     */
    public function diasDeClase()
    {
        return $this->hasMany(CursoDia::class, 'id_curso', 'id_curso');
    }

    /**
     * Claves de los días de clase en orden (LUNES...DOMINGO).
     */
    public function getDiasAttribute(): array
    {
        if (! $this->exists) {
            return [];
        }

        $guardados = $this->diasDeClase->pluck('dia')->all();

        return array_values(array_filter(array_keys(self::DIAS), fn ($dia) => in_array($dia, $guardados, true)));
    }

    /**
     * Días de clase para mostrar: "Lunes, Miércoles, Viernes" (vacío si no tiene).
     */
    public function getDiasTextoAttribute(): string
    {
        return implode(', ', array_map(fn ($dia) => self::DIAS[$dia], $this->dias));
    }

    /**
     * Reemplaza los días de clase del curso por los indicados.
     */
    public function guardarDias(array $dias): void
    {
        $this->diasDeClase()->delete();
        $this->diasDeClase()->createMany(array_map(fn ($dia) => ['dia' => $dia], array_values(array_unique($dias))));
        $this->unsetRelation('diasDeClase');
    }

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
