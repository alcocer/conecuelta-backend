<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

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
     * Mensajes de las reglas de calendario: un curso ACTIVO necesita fechas,
     * días y horario (así siempre se pueden revisar los choques de horario),
     * y la hora de fin va después de la de inicio, en formato de 24 horas.
     */
    public const MENSAJES_CALENDARIO = [
        'fecha_inicio.required_if' => 'Un curso activo necesita su fecha de inicio.',
        'fecha_fin.required_if' => 'Un curso activo necesita su fecha de fin.',
        'dias.required_if' => 'Elige al menos un día de clase.',
        'hora_inicio.required_if' => 'Un curso activo necesita su hora de inicio.',
        'hora_fin.required_if' => 'Un curso activo necesita su hora de fin.',
        'hora_inicio.date_format' => 'Escribe la hora de inicio en formato de 24 horas (HH:MM).',
        'hora_fin.date_format' => 'Escribe la hora de fin en formato de 24 horas (HH:MM).',
        'hora_fin.after' => 'La hora de fin debe ser posterior a la hora de inicio.',
    ];

    /**
     * Reglas de estado, fechas, días y horario, iguales en web y API, en alta
     * y en edición. Los cursos FINALIZADOS o CANCELADOS pueden quedar sin
     * esos datos. Antes de validar, completarCalendario() pone el estado (y,
     * en una edición parcial, los datos guardados que no se enviaron).
     */
    public static function reglasCalendario(): array
    {
        $siActivo = 'required_if:estado,ACTIVO';

        return [
            'estado' => 'required|in:ACTIVO,FINALIZADO,CANCELADO',
            'fecha_inicio' => ['nullable', $siActivo, 'date'],
            'fecha_fin' => ['nullable', $siActivo, 'date', 'after_or_equal:fecha_inicio'],
            'dias' => ['nullable', $siActivo, 'array'],
            'dias.*' => 'distinct|in:'.implode(',', array_keys(self::DIAS)),
            'hora_inicio' => ['nullable', $siActivo, 'date_format:H:i'],
            'hora_fin' => ['nullable', $siActivo, 'date_format:H:i', 'after:hora_inicio'],
        ];
    }

    /**
     * Prepara la petición para reglasCalendario(): sin estado, un curso nuevo
     * queda ACTIVO y uno guardado conserva el suyo. Con $parcial (edición en
     * la API, que solo manda lo que cambia) se completan con lo guardado las
     * fechas, los días y las horas que no se enviaron, para revisar el curso
     * como quedará.
     */
    public static function completarCalendario(Request $request, ?self $actual = null, bool $parcial = false): void
    {
        if (! $request->filled('estado')) {
            $request->merge(['estado' => $actual?->estado ?? 'ACTIVO']);
        }

        if (! $parcial || $actual === null) {
            return;
        }

        $guardados = [
            'fecha_inicio' => $actual->fecha_inicio ? Carbon::parse($actual->fecha_inicio)->toDateString() : null,
            'fecha_fin' => $actual->fecha_fin ? Carbon::parse($actual->fecha_fin)->toDateString() : null,
            'dias' => $actual->dias,
            'hora_inicio' => self::horaCorta($actual->hora_inicio),
            'hora_fin' => self::horaCorta($actual->hora_fin),
        ];

        foreach ($guardados as $campo => $valor) {
            if (! $request->exists($campo)) {
                $request->merge([$campo => $valor]);
            }
        }
    }

    /** Hora guardada (16:00:00) como HH:MM, la forma en que se recibe y se muestra. */
    public static function horaCorta(mixed $hora): ?string
    {
        return ($hora === null || $hora === '') ? null : substr((string) $hora, 0, 5);
    }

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
