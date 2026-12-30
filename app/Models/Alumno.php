<?php

namespace App\Models;

use App\Models\Concerns\SincronizaNombreConUsuario;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Perfil de rol ALUMNO (tabla alumno): datos escolares, de salud, de
 * emergencia y su tutor. Su PK es el mismo id_usuario de la tabla usuario.
 */
class Alumno extends Model
{
    use SincronizaNombreConUsuario;

    /**
     * Grupos indígenas que se pueden elegir en el formulario: valor guardado
     * (en mayúsculas, como los datos existentes) => nombre que se muestra.
     */
    public const GRUPOS_INDIGENAS = [
        'NINGUNO' => 'Ninguno',
        'TSELTAL' => 'Tseltal',
        'TSOTSIL' => 'Tsotsil',
        'CHOL' => 'Chol',
        'ZOQUE' => 'Zoque',
        'TOJOLABAL' => 'Tojolabal',
        'MAME' => 'Mame',
        'KAKCHIQUEL' => 'Kakchiquel',
        'LACANDÓN' => 'Lacandón',
        'MOCHO' => 'Mocho',
        'JACALTECO' => 'Jacalteco',
        'CHUJ' => 'Chuj',
        'KANJOBAL' => 'Kanjobal',
        'OTRO' => 'Otro',
    ];

    /** Mensajes del campo "Especificar" del grupo indígena "Otro". */
    public const MENSAJES_GRUPO_OTRO = [
        'grupo_indigena_otro.required_if' => 'Especifica el grupo indígena.',
        'grupo_indigena_otro.max' => 'El grupo indígena especificado no puede tener más de 100 caracteres.',
    ];

    /**
     * Pasa a mayúsculas el grupo indígena recibido (la API puede mandar
     * "Tsotsil" o "tsotsil") para compararlo con la lista.
     */
    public static function normalizarGrupoIndigena(Request $request): void
    {
        if (is_string($request->input('grupo_indigena'))) {
            $valor = mb_strtoupper(trim($request->input('grupo_indigena')));
            $request->merge(['grupo_indigena' => $valor === '' ? null : $valor]);
        }
    }

    /**
     * Regla de validación: solo un grupo de la lista. Al editar se acepta
     * también el valor que el alumno ya tenía (registros viejos capturados
     * como texto libre), para no obligar a cambiarlo.
     */
    public static function reglaGrupoIndigena(?string $actual = null): array
    {
        $permitidos = array_keys(self::GRUPOS_INDIGENAS);
        if ($actual !== null && $actual !== '') {
            $permitidos[] = $actual;
        }

        return ['nullable', 'string', Rule::in($permitidos)];
    }

    /**
     * Regla del campo "Especificar": obligatorio cuando el grupo es OTRO, hasta 100 caracteres.
     */
    public static function reglaGrupoIndigenaOtro(): array
    {
        return ['nullable', 'string', 'max:100', 'required_if:grupo_indigena,OTRO'];
    }

    /**
     * Ajusta grupo_indigena_otro según el grupo que quedará guardado: con
     * OTRO se guarda con la primera letra en mayúscula; con cualquier otra
     * opción se guarda vacío. $grupoActual es el que ya tenía el alumno (para
     * cuando la petición no manda grupo_indigena).
     */
    public static function conGrupoIndigenaOtro(array $data, ?string $grupoActual = null): array
    {
        $grupo = array_key_exists('grupo_indigena', $data) ? ($data['grupo_indigena'] ?? 'NINGUNO') : $grupoActual;

        if ($grupo !== 'OTRO') {
            $data['grupo_indigena_otro'] = null;
        } elseif (array_key_exists('grupo_indigena_otro', $data)) {
            $texto = trim((string) $data['grupo_indigena_otro']);
            $data['grupo_indigena_otro'] = $texto === '' ? null : mb_strtoupper(mb_substr($texto, 0, 1)).mb_substr($texto, 1);
        }

        return $data;
    }

    /**
     * Grupo indígena para mostrar: "Otro: [lo especificado]" o el grupo guardado.
     */
    public function grupoIndigenaTexto(): string
    {
        if ($this->grupo_indigena === 'OTRO') {
            return $this->grupo_indigena_otro ? "Otro: {$this->grupo_indigena_otro}" : 'Otro';
        }

        return $this->grupo_indigena ?: 'NINGUNO';
    }

    // ------------------------------------------------------------------
    // Salud: enfermedades y alergias por separado. En tiene_enfermedad y
    // tiene_alergia, null significa "no se ha preguntado" (distinto de No).
    // Son datos sensibles: no se devuelven en la API salvo en la ficha
    // (ver $hidden y CAMPOS_SALUD).
    // ------------------------------------------------------------------

    /** Todas las fallas de la fecha de nacimiento llevan el mismo mensaje. */
    public const MENSAJES_NACIMIENTO = [
        'fecha_nacimiento.required' => 'Escribe una fecha de nacimiento válida.',
        'fecha_nacimiento.date' => 'Escribe una fecha de nacimiento válida.',
        'fecha_nacimiento.before_or_equal' => 'Escribe una fecha de nacimiento válida.',
        'fecha_nacimiento.after_or_equal' => 'Escribe una fecha de nacimiento válida.',
    ];

    /**
     * Fecha de nacimiento obligatoria, al dar de alta y al editar: no futura
     * ni de hace más de 100 años. En la edición parcial de la API ($parcial)
     * puede no enviarse si el alumno ya la tiene; a los alumnos viejos sin
     * fecha se les pide al editarlos.
     */
    public static function reglaFechaNacimiento(?self $actual = null, bool $parcial = false): array
    {
        $reglas = ['required', 'date', 'before_or_equal:today', 'after_or_equal:'.today()->subYears(100)->toDateString()];

        return ($parcial && $actual?->usuario?->fecha_nacimiento !== null) ? ['sometimes', ...$reglas] : $reglas;
    }

    /** Campos de salud, ocultos por defecto en la API. */
    public const CAMPOS_SALUD = ['tiene_enfermedad', 'enfermedades', 'tiene_alergia', 'alergias'];

    /** Pregunta (sí/no) => campo con lo que se especifica. */
    public const PREGUNTAS_SALUD = ['tiene_enfermedad' => 'enfermedades', 'tiene_alergia' => 'alergias'];

    public const MENSAJES_SALUD = [
        'tiene_enfermedad.required' => 'Indique si el alumno tiene alguna enfermedad.',
        'tiene_alergia.required' => 'Indique si el alumno tiene alguna alergia.',
        'enfermedades.required_if_accepted' => 'Especifique las enfermedades.',
        'alergias.required_if_accepted' => 'Especifique las alergias.',
        'enfermedades.max' => 'Las enfermedades no pueden pasar de 255 caracteres.',
        'alergias.max' => 'Las alergias no pueden pasar de 255 caracteres.',
    ];

    /**
     * Reglas de las preguntas de salud. Al dar de alta ($actual null) las dos
     * son obligatorias; al editar, la que el alumno tenga sin responder (null)
     * también, y la que ya tiene respuesta se puede omitir pero no borrar. Lo
     * especificado es obligatorio si la respuesta es Sí.
     */
    public static function reglasSalud(?self $actual = null): array
    {
        $reglas = [];
        foreach (self::PREGUNTAS_SALUD as $pregunta => $detalle) {
            $sinResponder = $actual === null || $actual->{$pregunta} === null;
            $reglas[$pregunta] = $sinResponder ? ['required', 'boolean'] : ['sometimes', 'required', 'boolean'];
            $reglas[$detalle] = ['nullable', 'string', 'max:255', 'required_if_accepted:'.$pregunta];
        }

        return $reglas;
    }

    /**
     * Si en una edición llega lo especificado sin la respuesta, toma la
     * respuesta que ya tiene el alumno para validarlo con ella.
     */
    public static function completarPreguntasSalud(Request $request, self $actual): void
    {
        foreach (self::PREGUNTAS_SALUD as $pregunta => $detalle) {
            if ($request->has($detalle) && ! $request->has($pregunta) && $actual->{$pregunta} !== null) {
                $request->merge([$pregunta => $actual->{$pregunta}]);
            }
        }
    }

    /**
     * Ajusta los datos validados: con respuesta No lo especificado se guarda
     * vacío aunque se haya enviado texto; con Sí se guarda sin espacios de más.
     */
    public static function conSalud(array $data): array
    {
        foreach (self::PREGUNTAS_SALUD as $pregunta => $detalle) {
            if (! array_key_exists($pregunta, $data)) {
                continue;
            }
            $data[$pregunta] = filter_var($data[$pregunta], FILTER_VALIDATE_BOOLEAN);
            $data[$detalle] = $data[$pregunta] ? trim((string) ($data[$detalle] ?? '')) : null;
        }

        return $data;
    }

    /** "Ninguna", lo especificado o "Sin registrar" (si no se ha preguntado). */
    public function textoEnfermedades(): string
    {
        return $this->textoSalud($this->tiene_enfermedad, $this->enfermedades);
    }

    /** "Ninguna", lo especificado o "Sin registrar" (si no se ha preguntado). */
    public function textoAlergias(): string
    {
        return $this->textoSalud($this->tiene_alergia, $this->alergias);
    }

    private function textoSalud(?bool $tiene, ?string $detalle): string
    {
        return match ($tiene) {
            null => 'Sin registrar',
            false => 'Ninguna',
            true => $detalle ?: 'Sí (sin especificar)',
        };
    }

    // ------------------------------------------------------------------
    // Tutor: el nombre sale de la tabla tutor; el parentesco es del alumno.
    // ------------------------------------------------------------------

    /** Parentesco con el tutor (valor guardado => texto). */
    public const PARENTESCOS = ['PADRE' => 'Padre', 'MADRE' => 'Madre', 'TUTOR' => 'Tutor(a)'];

    /** "Madre", "Tutor(a)"... o el valor guardado tal cual si no es de la lista. */
    public function parentescoTexto(): ?string
    {
        if (! $this->parentesco_tutor) {
            return null;
        }

        return self::PARENTESCOS[$this->parentesco_tutor] ?? mb_convert_case($this->parentesco_tutor, MB_CASE_TITLE, 'UTF-8');
    }

    /** "María López Pérez (Madre)", el nombre solo si no hay parentesco o "—" sin tutor. */
    public function tutorConParentesco(): string
    {
        if (! $this->tutor) {
            return '—';
        }

        $parentesco = $this->parentescoTexto();

        return $this->tutor->nombreCompleto().($parentesco ? " ({$parentesco})" : '');
    }

    /**
     * En la API, el tutor se devuelve con su nombre completo y el parentesco
     * con este alumno.
     */
    public function toArray()
    {
        $datos = parent::toArray();

        if ($this->relationLoaded('tutor') && is_array($datos['tutor'] ?? null)) {
            $datos['tutor']['nombre_completo'] = $this->tutor->nombreCompleto();
            $datos['tutor']['parentesco_tutor'] = $this->parentesco_tutor;
        }

        return $datos;
    }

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
        'tiene_enfermedad',
        'enfermedades',
        'tiene_alergia',
        'alergias',
        'grupo_indigena',
        'grupo_indigena_otro',
        'parentesco_tutor',
        'telefono_emergencia',
        'foto',
        'id_tutor',
        'tipo_tutor',
        'id_casa_cultura',
    ];

    /**
     * No se devuelven en la API: los campos viejos, sin uso (nombre del
     * tutor en texto y la enfermedad o alergia mezcladas), y los de salud,
     * que solo se muestran en la ficha (makeVisible(CAMPOS_SALUD)).
     */
    protected $hidden = [
        'nombre_padre_madre_tutor',
        'padece_enfermedad',
        'descripcion_enfermedad_alergia',
        'tiene_enfermedad',
        'enfermedades',
        'tiene_alergia',
        'alergias',
    ];

    /**
     * Conversión de tipos: las respuestas de salud son booleanas (o null si
     * no se han preguntado).
     */
    protected function casts(): array
    {
        return [
            'tiene_enfermedad' => 'boolean',
            'tiene_alergia' => 'boolean',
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
