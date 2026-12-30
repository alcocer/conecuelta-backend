<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Alumno;
use App\Models\Usuario;
use App\Services\AccesoService;
use App\Services\BajaPersonaService;
use App\Services\CredencialesService;
use App\Services\DatosPersonalesService;
use App\Services\DireccionService;
use App\Support\FiltroEstado;
use App\Support\Persona;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * API JSON de alumnos. Cada alumno pertenece a una casa de cultura: el
 * DIRECTOR ve solo los de su casa y el MAESTRO los de sus cursos.
 * Los alumnos no inician sesión: su login y contraseña se generan al azar.
 */
class AlumnoController extends Controller
{
    /**
     * Recibe por inyección de dependencias los servicios que usa el controlador.
     */
    public function __construct(
        private AccesoService $acceso,
        private CredencialesService $credenciales,
        private DatosPersonalesService $datosPersonales,
        private DireccionService $direccion,
        private BajaPersonaService $bajas,
    ) {}

    /**
     * Lista los alumnos con su usuario y tutor, acotados según el rol de quien
     * consulta.
     */
    public function index(Request $request)
    {
        // ?estado=activos (por defecto), inactivos o todos.
        $query = $this->acceso->filtrarAlumnosPorRol(Alumno::with(['usuario', 'tutor']), $request->user());

        return FiltroEstado::aplicar($query, FiltroEstado::valor($request->query('estado')))->get();
    }

    /**
     * Devuelve un alumno con sus datos de usuario y su tutor, si quien consulta tiene acceso.
     */
    public function show(Request $request, Alumno $alumno)
    {
        if (! $this->puedeVerAlumno($request->user(), $alumno)) {
            return response()->json(['message' => 'No tiene permisos sobre este alumno.'], 403);
        }

        // La ficha incluye los datos de salud (en los listados no se devuelven).
        return $alumno->load(['usuario', 'tutor'])->makeVisible(Alumno::CAMPOS_SALUD);
    }

    /**
     * Indica si el usuario puede ver al alumno (regla de AccesoService).
     */
    private function puedeVerAlumno(Usuario $usuario, Alumno $alumno): bool
    {
        return $this->acceso->puedeVerAlumno($usuario, $alumno);
    }

    /**
     * Indica si el usuario puede editar o eliminar al alumno (regla de AccesoService).
     */
    private function puedeGestionarAlumno(Usuario $usuario, Alumno $alumno): bool
    {
        return $this->acceso->puedeGestionarAlumno($usuario, $alumno);
    }

    /**
     * Valida los datos y crea en una transacción el Usuario (rol ALUMNO, con login
     * y contraseña aleatorios) y la fila de alumno con el mismo id. Responde 201.
     */
    public function store(Request $request)
    {
        // El director registra siempre en su propia casa; el administrador elige.
        $esAdmin = $this->acceso->esAdministrador($request->user());
        $idCasa = $this->acceso->casaParaNuevoRegistro($request->user(), $request->input('id_casa_cultura'));

        // El CURP se recibe sin espacios y en mayúsculas.
        $this->datosPersonales->normalizarCurp($request);
        Alumno::normalizarGrupoIndigena($request);

        $data = $request->validate([
            'id_casa_cultura' => $esAdmin ? 'required|integer|exists:casa_cultura,id_casa_cultura' : 'exclude',
            // datos de usuario
            'nombre' => 'required|string|max:100',
            'apellido_paterno' => 'required|string|max:100',
            'apellido_materno' => 'nullable|string|max:100',
            // Único en todo el sistema (también contra alumnos de otras casas).
            'curp' => $this->datosPersonales->reglasCurp(true, null, [$this->acceso->reglaCurpUnico('alumno', 'id_alumno', $idCasa)]),
            'fecha_nacimiento' => Alumno::reglaFechaNacimiento(),
            'genero' => 'nullable|in:MASCULINO,FEMENINO,OTRO,PREFIERO NO DECIRLO',
            ...$this->direccion->reglas(),
            'telefono' => 'nullable|digits:10',
            'correo_electronico' => 'nullable|email|max:150|unique:usuario,correo_electronico',
            // datos específicos de alumno
            'escolaridad' => 'nullable|string|max:100',
            'ocupacion' => 'nullable|string|max:100',
            'telefono_1' => 'nullable|digits:10',
            'telefono_2' => 'nullable|digits:10',
            ...Alumno::reglasSalud(),
            'grupo_indigena' => Alumno::reglaGrupoIndigena(),
            'grupo_indigena_otro' => Alumno::reglaGrupoIndigenaOtro(),
            'parentesco_tutor' => 'nullable|string|max:50',
            'telefono_emergencia' => 'nullable|digits:10',
            // El tutor tiene que ser de la misma casa que el alumno.
            'id_tutor' => ['required', 'integer', $this->acceso->reglaTutorDeLaCasa($idCasa)],
        ], Alumno::MENSAJES_GRUPO_OTRO + Alumno::MENSAJES_SALUD + Alumno::MENSAJES_NACIMIENTO);

        // "Especificar" solo se guarda con el grupo OTRO (primera letra en mayúscula),
        // y enfermedades y alergias solo con la respuesta Sí.
        $data = Alumno::conSalud(Alumno::conGrupoIndigenaOtro($data));

        $alumno = DB::transaction(function () use ($data, $idCasa) {
            $usuario = Usuario::create([
                'nombre' => $data['nombre'],
                'apellido_paterno' => $data['apellido_paterno'],
                'apellido_materno' => ($data['apellido_materno'] ?? null) ?: 'SIN APELLIDO',
                'fecha_nacimiento' => $data['fecha_nacimiento'] ?? null,
                'genero' => $data['genero'] ?? null,
                ...$this->direccion->datosPersona($data),
                'telefono' => $data['telefono'] ?? null,
                'correo_electronico' => $data['correo_electronico'] ?? null,
                'usuario_login' => $this->credenciales->generarLoginUnico($data['nombre'], trim($data['apellido_paterno'].' '.($data['apellido_materno'] ?? ''))),
                'contrasena' => $this->credenciales->generarContrasenaAleatoria(),
                'rol' => 'ALUMNO',
                'estado' => 'ACTIVO',
            ]);

            return Alumno::create([
                'id_alumno' => $usuario->id_usuario,
                'curp' => $data['curp'],
                'escolaridad' => $data['escolaridad'] ?? null,
                'ocupacion' => $data['ocupacion'] ?? null,
                'telefono_1' => $data['telefono_1'] ?? null,
                'telefono_2' => $data['telefono_2'] ?? null,
                'tiene_enfermedad' => $data['tiene_enfermedad'],
                'enfermedades' => $data['enfermedades'],
                'tiene_alergia' => $data['tiene_alergia'],
                'alergias' => $data['alergias'],
                'grupo_indigena' => $data['grupo_indigena'] ?? 'NINGUNO',
                'grupo_indigena_otro' => $data['grupo_indigena_otro'] ?? null,
                'parentesco_tutor' => $data['parentesco_tutor'] ?? null,
                'telefono_emergencia' => $data['telefono_emergencia'] ?? null,
                'id_tutor' => $data['id_tutor'],
                'id_casa_cultura' => $idCasa,
            ]);
        });

        return response()->json($alumno->load(['usuario', 'tutor'])->makeVisible(Alumno::CAMPOS_SALUD), 201);
    }

    /**
     * Actualiza los datos del usuario y del alumno si quien edita puede gestionarlo.
     */
    public function update(Request $request, Alumno $alumno)
    {
        // Solo quien puede gestionar al alumno lo puede editar.
        if (! $this->puedeGestionarAlumno($request->user(), $alumno)) {
            return response()->json(['message' => 'No tiene permisos sobre este alumno.'], 403);
        }

        // El director no puede cambiar la casa del alumno; el administrador sí.
        $esAdmin = $this->acceso->esAdministrador($request->user());
        $idCasa = $this->acceso->casaAlEditar($request->user(), $alumno->id_casa_cultura, $request->input('id_casa_cultura'));

        // El CURP se recibe sin espacios y en mayúsculas.
        $this->datosPersonales->normalizarCurp($request);
        Alumno::normalizarGrupoIndigena($request);
        // Lo especificado sin la respuesta se valida con la respuesta que ya tiene.
        Alumno::completarPreguntasSalud($request, $alumno);

        // Valida los datos recibidos; si algo falla, Laravel responde con los errores.
        $data = $request->validate([
            'id_casa_cultura' => $esAdmin ? 'sometimes|integer|exists:casa_cultura,id_casa_cultura' : 'exclude',
            'nombre' => 'sometimes|string|max:100',
            'apellido_paterno' => 'sometimes|string|max:100',
            'apellido_materno' => 'nullable|string|max:100',
            ...$this->direccion->reglas(),
            'telefono' => 'nullable|digits:10',
            'correo_electronico' => 'nullable|email|max:150|unique:usuario,correo_electronico,'.$alumno->id_alumno.',id_usuario',
            'curp' => $this->datosPersonales->reglasCurp(true, $alumno->id_alumno, [$this->acceso->reglaCurpUnico('alumno', 'id_alumno', $idCasa, $alumno->id_alumno)]),
            'fecha_nacimiento' => Alumno::reglaFechaNacimiento($alumno, parcial: true),
            'estado' => 'nullable|in:ACTIVO,INACTIVO',
            'escolaridad' => 'nullable|string|max:100',
            'ocupacion' => 'nullable|string|max:100',
            'telefono_1' => 'nullable|digits:10',
            'telefono_2' => 'nullable|digits:10',
            ...Alumno::reglasSalud($alumno),
            'grupo_indigena' => Alumno::reglaGrupoIndigena($alumno->grupo_indigena),
            'grupo_indigena_otro' => Alumno::reglaGrupoIndigenaOtro(),
            'parentesco_tutor' => 'nullable|string|max:50',
            'telefono_emergencia' => 'nullable|digits:10',
            'id_tutor' => ['sometimes', 'integer', $this->acceso->reglaTutorDeLaCasa($idCasa, $alumno->id_tutor)],
            // Al pasar de ACTIVO a INACTIVO el motivo es obligatorio.
            ...$this->bajas->reglasMotivo($alumno->usuario->estado, $request->input('estado')),
        ], $this->bajas->mensajes() + Alumno::MENSAJES_GRUPO_OTRO + Alumno::MENSAJES_SALUD + Alumno::MENSAJES_NACIMIENTO);

        // "Especificar" solo se guarda con el grupo OTRO (primera letra en mayúscula),
        // y enfermedades y alergias solo con la respuesta Sí.
        $data = Alumno::conSalud(Alumno::conGrupoIndigenaOtro($data, $alumno->grupo_indigena));
        $estadoAnterior = $alumno->usuario->estado;

        $data['id_casa_cultura'] = $idCasa;

        // Si el apellido materno llega vacío se guarda 'SIN APELLIDO' (la columna es NOT NULL).
        if (array_key_exists('apellido_materno', $data)) {
            $data['apellido_materno'] = $data['apellido_materno'] ?: 'SIN APELLIDO';
        }

        // Se actualizan en una transacción la tabla usuario y la tabla alumno.
        DB::transaction(function () use ($data, $alumno, $request, $estadoAnterior) {
            $alumno->usuario->update(array_intersect_key($data, array_flip([
                'nombre', 'apellido_paterno', 'apellido_materno', 'fecha_nacimiento', 'calle', 'numero', 'colonia', 'cve_mun', 'cp', 'referencia', 'telefono', 'correo_electronico', 'estado',
            ])));

            $alumno->update(array_intersect_key($data, array_flip([
                'curp', 'escolaridad', 'ocupacion', 'telefono_1', 'telefono_2', ...Alumno::CAMPOS_SALUD,
                'grupo_indigena', 'grupo_indigena_otro', 'parentesco_tutor', 'telefono_emergencia', 'id_tutor', 'id_casa_cultura',
            ])));

            // Una baja guarda fecha y motivo, cierra el acceso y se anota; una reactivación se anota.
            $this->bajas->despuesDeCambiarEstado(Persona::desde($alumno), $estadoAnterior, $data['motivo_baja'] ?? null, $request->user());
        });

        return $alumno->load(['usuario', 'tutor'])->makeVisible(Alumno::CAMPOS_SALUD);
    }
}
