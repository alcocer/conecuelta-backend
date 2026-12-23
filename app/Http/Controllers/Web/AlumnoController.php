<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Alumno;
use App\Models\Tutor;
use App\Models\Usuario;
use App\Services\AccesoService;
use App\Services\CredencialesService;
use App\Services\RegistroModificacionService;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Panel web de alumnos: alta, edición, baja y fotografía. El DIRECTOR ve
 * los de su casa y el MAESTRO los de sus cursos. Los alumnos no inician
 * sesión: su login y contraseña se generan al azar.
 */
class AlumnoController extends Controller
{
    private const REGEX_SOLO_LETRAS = 'regex:/^[A-Za-zÁÉÍÓÚÜÑáéíóúüñ\s]+$/u';

    private const MENSAJES_SOLO_LETRAS = [
        'nombre.regex' => 'El nombre solo debe contener letras.',
        'apellido_paterno.regex' => 'El apellido paterno solo debe contener letras.',
        'apellido_materno.regex' => 'El apellido materno solo debe contener letras.',
        'nombre_padre_madre_tutor.regex' => 'El nombre del padre, madre o tutor solo debe contener letras.',
    ];

    /**
     * Recibe por inyección de dependencias los servicios que usa el controlador.
     */
    public function __construct(
        private AccesoService $acceso,
        private CredencialesService $credenciales,
        private RegistroModificacionService $modificaciones,
    ) {}

    /**
     * Muestra la lista de alumnos acotada según el rol.
     */
    public function index(Request $request)
    {
        $usuario = $request->user();
        $query = Alumno::with('usuario');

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

        $alumnos = $query->get();

        return view('alumnos.index', compact('alumnos'));
    }

    /**
     * Muestra la ficha de un alumno con su tutor e inscripciones.
     */
    public function show(Request $request, Alumno $alumno)
    {
        if (! $this->puedeVer($request->user(), $alumno)) {
            abort(403, 'No tiene permisos sobre este alumno.');
        }

        $alumno->load(['usuario', 'inscripciones.curso', 'tutor']);

        return view('alumnos.show', compact('alumno'));
    }

    /**
     * Muestra el formulario vacío de alumno con la lista de tutores para elegir.
     */
    public function create()
    {
        $tutores = Tutor::orderBy('nombre')->get();

        return view('alumnos.form', ['alumno' => new Alumno, 'tutores' => $tutores]);
    }

    /**
     * Valida y crea en una transacción el Usuario (rol ALUMNO, con credenciales
     * aleatorias), la fila de alumno y, si se subió, su fotografía. Lo anota en la
     * bitácora.
     */
    public function store(Request $request)
    {
        // Valida los datos recibidos; si algo falla, Laravel responde con los errores.
        $data = $request->validate([
            'nombre' => ['required', 'string', 'max:100', self::REGEX_SOLO_LETRAS],
            'apellido_paterno' => ['required', 'string', 'max:100', self::REGEX_SOLO_LETRAS],
            'apellido_materno' => ['nullable', 'string', 'max:100', self::REGEX_SOLO_LETRAS],
            'curp' => 'required|string|size:18|unique:alumno,curp',
            'fecha_nacimiento' => 'nullable|date',
            'genero' => 'nullable|in:MASCULINO,FEMENINO,OTRO,PREFIERO NO DECIRLO',
            'direccion' => 'nullable|string|max:255',
            'referencia' => 'nullable|string|max:255',
            'telefono' => 'nullable|digits:10',
            'correo_electronico' => 'nullable|email|max:150|unique:usuario,correo_electronico',
            'escolaridad' => 'nullable|string|max:100',
            'ocupacion' => 'nullable|string|max:100',
            'telefono_1' => 'nullable|digits:10',
            'telefono_2' => 'nullable|digits:10',
            'padece_enfermedad' => 'nullable|boolean',
            'descripcion_enfermedad_alergia' => 'nullable|string|max:255',
            'grupo_indigena' => 'nullable|string|max:100',
            'nombre_padre_madre_tutor' => ['nullable', 'string', 'max:150', self::REGEX_SOLO_LETRAS],
            'parentesco_tutor' => 'nullable|string|max:50',
            'telefono_emergencia' => 'nullable|digits:10',
            'id_tutor' => 'required|exists:tutor,id_tutor',
            'tipo_tutor' => 'nullable|in:FAMILIAR,CONOCIDO',
            'foto' => 'nullable|image|max:5120',
        ], self::MENSAJES_SOLO_LETRAS);

        // Se crean juntos el usuario (con login y contraseña aleatorios, porque el
        // alumno no inicia sesión), el perfil de alumno y su foto.
        DB::transaction(function () use ($data, $request) {
            $nombreCompleto = trim($data['nombre'].' '.$data['apellido_paterno'].' '.($data['apellido_materno'] ?? ''));

            $usuario = Usuario::create([
                'nombre' => $data['nombre'],
                'apellido_paterno' => $data['apellido_paterno'],
                'apellido_materno' => ($data['apellido_materno'] ?? null) ?: 'SIN APELLIDO',
                'fecha_nacimiento' => $data['fecha_nacimiento'] ?? null,
                'genero' => $data['genero'] ?? null,
                'direccion' => $data['direccion'] ?? null,
                'referencia' => $data['referencia'] ?? null,
                'telefono' => $data['telefono'] ?? null,
                'correo_electronico' => $data['correo_electronico'] ?? null,
                'usuario_login' => $this->credenciales->generarLoginUnico($data['nombre'], trim($data['apellido_paterno'].' '.($data['apellido_materno'] ?? ''))),
                'contrasena' => $this->credenciales->generarContrasenaAleatoria(),
                'rol' => 'ALUMNO',
                'estado' => 'ACTIVO',
            ]);

            $alumno = Alumno::create([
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
                'tipo_tutor' => $data['tipo_tutor'] ?? null,
            ]);

            if ($request->hasFile('foto')) {
                $alumno->update(['foto' => $request->file('foto')->store('alumnos/'.$alumno->id_alumno, 'local')]);
            }

            $this->modificaciones->registrar($request->user(), 'CREAR', 'Alumno', "Registró al alumno {$nombreCompleto}.");
        });

        return redirect()->route('alumnos.index')->with('exito', 'Alumno registrado correctamente.');
    }

    /**
     * Muestra el formulario de edición del alumno.
     */
    public function edit(Request $request, Alumno $alumno)
    {
        if (! $this->puedeGestionar($request->user(), $alumno)) {
            abort(403, 'No tiene permisos sobre este alumno.');
        }

        $alumno->load(['usuario', 'tutor']);
        $tutores = Tutor::orderBy('nombre')->get();

        return view('alumnos.form', compact('alumno', 'tutores'));
    }

    /**
     * Guarda los cambios del usuario y del alumno y los anota en la bitácora.
     */
    public function update(Request $request, Alumno $alumno)
    {
        // Solo quien puede gestionar al alumno lo puede editar.
        if (! $this->puedeGestionar($request->user(), $alumno)) {
            abort(403, 'No tiene permisos sobre este alumno.');
        }

        // Valida los datos recibidos; si algo falla, Laravel responde con los errores.
        $data = $request->validate([
            'nombre' => ['sometimes', 'string', 'max:100', self::REGEX_SOLO_LETRAS],
            'apellido_paterno' => ['sometimes', 'string', 'max:100', self::REGEX_SOLO_LETRAS],
            'apellido_materno' => ['nullable', 'string', 'max:100', self::REGEX_SOLO_LETRAS],
            'direccion' => 'nullable|string|max:255',
            'referencia' => 'nullable|string|max:255',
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
            'nombre_padre_madre_tutor' => ['nullable', 'string', 'max:150', self::REGEX_SOLO_LETRAS],
            'parentesco_tutor' => 'nullable|string|max:50',
            'telefono_emergencia' => 'nullable|digits:10',
            'id_tutor' => 'required|exists:tutor,id_tutor',
            'tipo_tutor' => 'nullable|in:FAMILIAR,CONOCIDO',
        ], self::MENSAJES_SOLO_LETRAS);

        // Si el apellido materno llega vacío se guarda 'SIN APELLIDO' (la columna es NOT NULL).
        if (array_key_exists('apellido_materno', $data)) {
            $data['apellido_materno'] = $data['apellido_materno'] ?: 'SIN APELLIDO';
        }

        // Se actualizan en una transacción la tabla usuario y la tabla alumno.
        DB::transaction(function () use ($data, $alumno, $request) {
            $alumno->usuario->update(array_intersect_key($data, array_flip([
                'nombre', 'apellido_paterno', 'apellido_materno', 'direccion', 'referencia', 'telefono', 'correo_electronico', 'estado',
            ])));

            $alumno->update(array_intersect_key($data, array_flip([
                'curp', 'escolaridad', 'ocupacion', 'telefono_1', 'telefono_2', 'padece_enfermedad',
                'descripcion_enfermedad_alergia', 'grupo_indigena', 'nombre_padre_madre_tutor',
                'parentesco_tutor', 'telefono_emergencia', 'id_tutor', 'tipo_tutor',
            ])));

            $this->modificaciones->registrar($request->user(), 'ACTUALIZAR', 'Alumno', "Actualizó los datos del alumno {$alumno->usuario->nombre} {$alumno->usuario->apellido}.");
        });

        return redirect()->route('alumnos.index')->with('exito', 'Alumno actualizado.');
    }

    /**
     * Elimina al alumno (borrando su usuario); si tiene inscripciones muestra el error.\nLo anota en la bitácora.
     */
    public function destroy(Request $request, Alumno $alumno)
    {
        if (! $this->puedeGestionar($request->user(), $alumno)) {
            abort(403, 'No tiene permisos sobre este alumno.');
        }

        $nombreCompleto = trim($alumno->usuario->nombre.' '.$alumno->usuario->apellido);

        try {
            $alumno->usuario()->delete();
        } catch (QueryException $e) {
            return back()->with('error', 'No se puede eliminar: el alumno tiene inscripciones asociadas. Elimine o reasigne sus inscripciones primero.');
        }

        $this->modificaciones->registrar($request->user(), 'ELIMINAR', 'Alumno', "Eliminó al alumno {$nombreCompleto}.");

        return redirect()->route('alumnos.index')->with('exito', 'Alumno eliminado.');
    }

    /**
     * Reemplaza la fotografía del alumno en el disco privado (borra la anterior).
     */
    public function subirFoto(Request $request, Alumno $alumno)
    {
        if (! $this->puedeGestionar($request->user(), $alumno)) {
            abort(403, 'No tiene permisos sobre este alumno.');
        }

        $data = $request->validate([
            'foto' => 'required|image|max:5120',
        ]);

        if ($alumno->foto) {
            Storage::disk('local')->delete($alumno->foto);
        }

        $alumno->update(['foto' => $request->file('foto')->store('alumnos/'.$alumno->id_alumno, 'local')]);

        return back()->with('exito', 'Fotografía actualizada correctamente.');
    }

    /**
     * Sirve la fotografía del alumno desde el disco privado, solo a quien puede verlo.
     */
    public function foto(Request $request, Alumno $alumno)
    {
        if (! $this->puedeVer($request->user(), $alumno)) {
            abort(403, 'No tiene permisos sobre este alumno.');
        }

        if (! $alumno->foto || ! Storage::disk('local')->exists($alumno->foto)) {
            abort(404, 'El alumno no tiene fotografía cargada.');
        }

        return Storage::disk('local')->response($alumno->foto);
    }

    /**
     * Indica si el usuario puede ver al alumno: ADMINISTRADOR siempre; DIRECTOR
     * si el alumno tiene una inscripción en su casa; MAESTRO si está en uno de
     * sus cursos.
     */
    private function puedeVer(Usuario $usuario, Alumno $alumno): bool
    {
        if ($usuario->rol === 'ADMINISTRADOR') {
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
     * Indica si el usuario puede editar o eliminar al alumno: ADMINISTRADOR
     * siempre; DIRECTOR si el alumno aún no tiene inscripciones o si es de su casa.
     */
    private function puedeGestionar(Usuario $usuario, Alumno $alumno): bool
    {
        if ($usuario->rol === 'ADMINISTRADOR') {
            return true;
        }

        if ($usuario->rol === 'DIRECTOR') {
            return ! $alumno->inscripciones()->exists() || $this->puedeVer($usuario, $alumno);
        }

        return false;
    }
}
