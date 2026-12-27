<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Alumno;
use App\Models\Usuario;
use App\Services\AccesoService;
use App\Services\CredencialesService;
use App\Services\DatosPersonalesService;
use App\Services\DireccionService;
use Illuminate\Database\QueryException;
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
    ) {}

    /**
     * Lista los alumnos con su usuario y tutor, acotados según el rol de quien
     * consulta.
     */
    public function index(Request $request)
    {
        return $this->acceso->filtrarAlumnosPorRol(Alumno::with(['usuario', 'tutor']), $request->user())->get();
    }

    /**
     * Devuelve un alumno con sus datos de usuario y su tutor, si quien consulta tiene acceso.
     */
    public function show(Request $request, Alumno $alumno)
    {
        if (! $this->puedeVerAlumno($request->user(), $alumno)) {
            return response()->json(['message' => 'No tiene permisos sobre este alumno.'], 403);
        }

        return $alumno->load(['usuario', 'tutor']);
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
            'fecha_nacimiento' => 'nullable|date',
            'genero' => 'nullable|in:MASCULINO,FEMENINO,OTRO,PREFIERO NO DECIRLO',
            ...$this->direccion->reglas(),
            'telefono' => 'nullable|digits:10',
            'correo_electronico' => 'nullable|email|max:150|unique:usuario,correo_electronico',
            // datos específicos de alumno
            'escolaridad' => 'nullable|string|max:100',
            'ocupacion' => 'nullable|string|max:100',
            'telefono_1' => 'nullable|digits:10',
            'telefono_2' => 'nullable|digits:10',
            'padece_enfermedad' => 'nullable|boolean',
            'descripcion_enfermedad_alergia' => 'nullable|string|max:255',
            'grupo_indigena' => Alumno::reglaGrupoIndigena(),
            'nombre_padre_madre_tutor' => 'nullable|string|max:150',
            'parentesco_tutor' => 'nullable|string|max:50',
            'telefono_emergencia' => 'nullable|digits:10',
            // El tutor tiene que ser de la misma casa que el alumno.
            'id_tutor' => ['required', 'integer', $this->acceso->reglaTutorDeLaCasa($idCasa)],
        ]);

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
                'padece_enfermedad' => $data['padece_enfermedad'] ?? false,
                'descripcion_enfermedad_alergia' => $data['descripcion_enfermedad_alergia'] ?? null,
                'grupo_indigena' => $data['grupo_indigena'] ?? 'NINGUNO',
                'nombre_padre_madre_tutor' => $data['nombre_padre_madre_tutor'] ?? null,
                'parentesco_tutor' => $data['parentesco_tutor'] ?? null,
                'telefono_emergencia' => $data['telefono_emergencia'] ?? null,
                'id_tutor' => $data['id_tutor'],
                'id_casa_cultura' => $idCasa,
            ]);
        });

        return response()->json($alumno->load(['usuario', 'tutor']), 201);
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
            'estado' => 'nullable|in:ACTIVO,INACTIVO',
            'escolaridad' => 'nullable|string|max:100',
            'ocupacion' => 'nullable|string|max:100',
            'telefono_1' => 'nullable|digits:10',
            'telefono_2' => 'nullable|digits:10',
            'padece_enfermedad' => 'nullable|boolean',
            'descripcion_enfermedad_alergia' => 'nullable|string|max:255',
            'grupo_indigena' => Alumno::reglaGrupoIndigena($alumno->grupo_indigena),
            'nombre_padre_madre_tutor' => 'nullable|string|max:150',
            'parentesco_tutor' => 'nullable|string|max:50',
            'telefono_emergencia' => 'nullable|digits:10',
            'id_tutor' => ['sometimes', 'integer', $this->acceso->reglaTutorDeLaCasa($idCasa)],
        ]);

        $data['id_casa_cultura'] = $idCasa;

        // Si el apellido materno llega vacío se guarda 'SIN APELLIDO' (la columna es NOT NULL).
        if (array_key_exists('apellido_materno', $data)) {
            $data['apellido_materno'] = $data['apellido_materno'] ?: 'SIN APELLIDO';
        }

        // Se actualizan en una transacción la tabla usuario y la tabla alumno.
        DB::transaction(function () use ($data, $alumno) {
            $alumno->usuario->update(array_intersect_key($data, array_flip([
                'nombre', 'apellido_paterno', 'apellido_materno', 'calle', 'numero', 'colonia', 'municipio', 'cp', 'referencia', 'telefono', 'correo_electronico', 'estado',
            ])));

            $alumno->update(array_intersect_key($data, array_flip([
                'curp', 'escolaridad', 'ocupacion', 'telefono_1', 'telefono_2', 'padece_enfermedad',
                'descripcion_enfermedad_alergia', 'grupo_indigena', 'nombre_padre_madre_tutor',
                'parentesco_tutor', 'telefono_emergencia', 'id_tutor', 'id_casa_cultura',
            ])));
        });

        return $alumno->load(['usuario', 'tutor']);
    }

    /**
     * Elimina al alumno borrando su usuario (cascada a la fila de alumno).
     * Responde 409 si tiene registros asociados que lo impiden.
     */
    public function destroy(Request $request, Alumno $alumno)
    {
        if (! $this->puedeGestionarAlumno($request->user(), $alumno)) {
            return response()->json(['message' => 'No tiene permisos sobre este alumno.'], 403);
        }

        try {
            $alumno->usuario()->delete();
        } catch (QueryException $e) {
            return response()->json([
                'message' => 'No se puede eliminar: el alumno tiene inscripciones asociadas.',
            ], 409);
        }

        return response()->json(['message' => 'Alumno eliminado']);
    }
}
