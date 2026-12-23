<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Alumno;
use App\Models\Usuario;
use App\Services\AccesoService;
use App\Services\CredencialesService;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * API JSON de alumnos. El DIRECTOR ve los alumnos de su casa (y los recién
 * registrados sin inscripción), el MAESTRO los de sus cursos.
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
    ) {}

    /**
     * Lista los alumnos con su usuario y tutor, acotados según el rol de quien
     * consulta.
     */
    public function index(Request $request)
    {
        $usuario = $request->user();
        $query = Alumno::with(['usuario', 'tutor']);

        if ($usuario->rol === 'DIRECTOR') {
            $idCasa = $this->acceso->casaDelDirector($usuario);
            // Incluye también a los alumnos recién registrados que aún no
            // tienen ninguna inscripción (si no, desaparecen de la lista
            // justo después de crearlos, antes de poder inscribirlos).
            $query->where(function ($q) use ($idCasa) {
                $q->whereHas('inscripciones.curso', fn ($qq) => $qq->where('id_casa_cultura', $idCasa))
                    ->orWhereDoesntHave('inscripciones');
            });
        } elseif ($usuario->rol === 'MAESTRO') {
            $query->whereHas('inscripciones.curso', fn ($q) => $q->where('id_maestro', $usuario->id_usuario));
        }

        return $query->get();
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
     * Indica si el usuario puede ver al alumno: ADMINISTRADOR siempre; DIRECTOR si
     * el alumno tiene alguna inscripción en su casa; MAESTRO si está en alguno de
     * sus cursos.
     */
    private function puedeVerAlumno(Usuario $usuario, Alumno $alumno): bool
    {
        if (in_array($usuario->rol, ['ADMINISTRADOR'], true)) {
            return true;
        }

        if ($usuario->rol === 'DIRECTOR') {
            $idCasa = $this->acceso->casaDelDirector($usuario);

            return $alumno->inscripciones()->whereHas('curso', fn ($q) => $q->where('id_casa_cultura', $idCasa))->exists();
        }

        if ($usuario->rol === 'MAESTRO') {
            return $alumno->inscripciones()->whereHas('curso', fn ($q) => $q->where('id_maestro', $usuario->id_usuario))->exists();
        }

        return false;
    }

    /**
     * Para editar/eliminar, un DIRECTOR puede además gestionar alumnos que
     * todavía no tienen ninguna inscripción (recién registrados en su casa).
     */
    private function puedeGestionarAlumno(Usuario $usuario, Alumno $alumno): bool
    {
        if ($usuario->rol === 'ADMINISTRADOR') {
            return true;
        }

        if ($usuario->rol === 'DIRECTOR') {
            return ! $alumno->inscripciones()->exists() || $this->puedeVerAlumno($usuario, $alumno);
        }

        return false;
    }

    /**
     * Valida los datos y crea en una transacción el Usuario (rol ALUMNO, con login
     * y contraseña aleatorios) y la fila de alumno con el mismo id. Responde 201.
     */
    public function store(Request $request)
    {
        $data = $request->validate([
            // datos de usuario
            'nombre' => 'required|string|max:100',
            'apellido_paterno' => 'required|string|max:100',
            'apellido_materno' => 'nullable|string|max:100',
            'curp' => 'required|string|size:18|unique:alumno,curp',
            'fecha_nacimiento' => 'nullable|date',
            'genero' => 'nullable|in:MASCULINO,FEMENINO,OTRO,PREFIERO NO DECIRLO',
            'direccion' => 'nullable|string|max:255',
            'telefono' => 'nullable|digits:10',
            'correo_electronico' => 'nullable|email|max:150|unique:usuario,correo_electronico',
            // datos específicos de alumno
            'escolaridad' => 'nullable|string|max:100',
            'ocupacion' => 'nullable|string|max:100',
            'telefono_1' => 'nullable|digits:10',
            'telefono_2' => 'nullable|digits:10',
            'padece_enfermedad' => 'nullable|boolean',
            'descripcion_enfermedad_alergia' => 'nullable|string|max:255',
            'grupo_indigena' => 'nullable|string|max:100',
            'nombre_padre_madre_tutor' => 'nullable|string|max:150',
            'parentesco_tutor' => 'nullable|string|max:50',
            'telefono_emergencia' => 'nullable|digits:10',
            'id_tutor' => 'required|exists:tutor,id_tutor',
        ]);

        $alumno = DB::transaction(function () use ($data) {
            $usuario = Usuario::create([
                'nombre' => $data['nombre'],
                'apellido_paterno' => $data['apellido_paterno'],
                'apellido_materno' => ($data['apellido_materno'] ?? null) ?: 'SIN APELLIDO',
                'fecha_nacimiento' => $data['fecha_nacimiento'] ?? null,
                'genero' => $data['genero'] ?? null,
                'direccion' => $data['direccion'] ?? null,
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

        // Valida los datos recibidos; si algo falla, Laravel responde con los errores.
        $data = $request->validate([
            'nombre' => 'sometimes|string|max:100',
            'apellido_paterno' => 'sometimes|string|max:100',
            'apellido_materno' => 'nullable|string|max:100',
            'direccion' => 'nullable|string|max:255',
            'telefono' => 'nullable|digits:10',
            'correo_electronico' => 'nullable|email|max:150|unique:usuario,correo_electronico,'.$alumno->id_alumno.',id_usuario',
            'curp' => 'required|string|size:18|unique:alumno,curp,'.$alumno->id_alumno.',id_alumno',
            'estado' => 'nullable|in:ACTIVO,INACTIVO',
            'escolaridad' => 'nullable|string|max:100',
            'ocupacion' => 'nullable|string|max:100',
            'telefono_1' => 'nullable|digits:10',
            'telefono_2' => 'nullable|digits:10',
            'padece_enfermedad' => 'nullable|boolean',
            'descripcion_enfermedad_alergia' => 'nullable|string|max:255',
            'grupo_indigena' => 'nullable|string|max:100',
            'nombre_padre_madre_tutor' => 'nullable|string|max:150',
            'parentesco_tutor' => 'nullable|string|max:50',
            'telefono_emergencia' => 'nullable|digits:10',
            'id_tutor' => 'sometimes|exists:tutor,id_tutor',
        ]);

        // Si el apellido materno llega vacío se guarda 'SIN APELLIDO' (la columna es NOT NULL).
        if (array_key_exists('apellido_materno', $data)) {
            $data['apellido_materno'] = $data['apellido_materno'] ?: 'SIN APELLIDO';
        }

        // Se actualizan en una transacción la tabla usuario y la tabla alumno.
        DB::transaction(function () use ($data, $alumno) {
            $alumno->usuario->update(array_intersect_key($data, array_flip([
                'nombre', 'apellido_paterno', 'apellido_materno', 'direccion', 'telefono', 'correo_electronico', 'estado',
            ])));

            $alumno->update(array_intersect_key($data, array_flip([
                'curp', 'escolaridad', 'ocupacion', 'telefono_1', 'telefono_2', 'padece_enfermedad',
                'descripcion_enfermedad_alergia', 'grupo_indigena', 'nombre_padre_madre_tutor',
                'parentesco_tutor', 'telefono_emergencia', 'id_tutor',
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
