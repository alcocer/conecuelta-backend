<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Alumno;
use App\Models\CasaCultura;
use App\Models\Tutor;
use App\Models\Usuario;
use App\Services\AccesoService;
use App\Services\BajaPersonaService;
use App\Services\CredencialesService;
use App\Services\DatosPersonalesService;
use App\Services\DireccionService;
use App\Services\RegistroModificacionService;
use App\Support\FiltroEstado;
use App\Support\Persona;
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
    ];

    /**
     * Recibe por inyección de dependencias los servicios que usa el controlador.
     */
    public function __construct(
        private AccesoService $acceso,
        private CredencialesService $credenciales,
        private RegistroModificacionService $modificaciones,
        private BajaPersonaService $bajas,
        private DatosPersonalesService $datosPersonales,
        private DireccionService $direccion,
    ) {}

    /**
     * Muestra la lista de alumnos acotada según el rol: el DIRECTOR ve los
     * registrados en su casa (tengan o no inscripciones) y el MAESTRO los de
     * sus cursos.
     */
    public function index(Request $request)
    {
        $estado = FiltroEstado::valor($request->query('estado'));
        $alumnos = FiltroEstado::aplicar($this->acceso->filtrarAlumnosPorRol(Alumno::with(['usuario', 'tutor']), $request->user()), $estado)->get();

        return view('alumnos.index', compact('alumnos', 'estado'));
    }

    /**
     * Muestra la ficha de un alumno con su tutor e inscripciones, si es de la casa
     * del usuario (o, para un maestro, si está en alguno de sus cursos).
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
     * Muestra el formulario vacío de alumno con los tutores de la casa del
     * usuario (el administrador elige además la casa).
     */
    public function create(Request $request)
    {
        return view('alumnos.form', [
            'alumno' => new Alumno,
            'tutores' => $this->tutoresParaElegir($request),
            'casas' => $this->casasParaElegir($request),
        ]);
    }

    /**
     * Valida y crea en una transacción el Usuario (rol ALUMNO, con credenciales
     * aleatorias), la fila de alumno y, si se subió, su fotografía. Lo anota en la
     * bitácora.
     */
    public function store(Request $request)
    {
        // El director registra siempre en su propia casa; el administrador elige.
        $esAdmin = $this->acceso->esAdministrador($request->user());
        $idCasa = $this->acceso->casaParaNuevoRegistro($request->user(), $request->input('id_casa_cultura'));

        // El CURP se recibe sin espacios y en mayúsculas.
        $this->datosPersonales->normalizarCurp($request);
        Alumno::normalizarGrupoIndigena($request);

        // Valida los datos recibidos; si algo falla, Laravel responde con los errores.
        $data = $request->validate([
            'id_casa_cultura' => $esAdmin ? 'required|integer|exists:casa_cultura,id_casa_cultura' : 'exclude',
            'nombre' => ['required', 'string', 'max:100', self::REGEX_SOLO_LETRAS],
            'apellido_paterno' => ['required', 'string', 'max:100', self::REGEX_SOLO_LETRAS],
            'apellido_materno' => ['nullable', 'string', 'max:100', self::REGEX_SOLO_LETRAS],
            // Único en todo el sistema (también contra alumnos de otras casas).
            'curp' => $this->datosPersonales->reglasCurp(true, null, [$this->acceso->reglaCurpUnico('alumno', 'id_alumno', $idCasa)]),
            'fecha_nacimiento' => Alumno::reglaFechaNacimiento(),
            'genero' => 'nullable|in:MASCULINO,FEMENINO,OTRO,PREFIERO NO DECIRLO',
            ...$this->direccion->reglas(),
            'telefono' => 'nullable|digits:10',
            'correo_electronico' => 'nullable|email|max:150|unique:usuario,correo_electronico',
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
            'tipo_tutor' => 'nullable|in:FAMILIAR,CONOCIDO',
            'foto' => 'nullable|image|max:5120',
        ], self::MENSAJES_SOLO_LETRAS + Alumno::MENSAJES_GRUPO_OTRO + Alumno::MENSAJES_SALUD + Alumno::MENSAJES_NACIMIENTO);

        // "Especificar" solo se guarda con el grupo OTRO (primera letra en mayúscula),
        // y enfermedades y alergias solo con la respuesta Sí.
        $data = Alumno::conSalud(Alumno::conGrupoIndigenaOtro($data));

        // Se crean juntos el usuario (con login y contraseña aleatorios, porque el
        // alumno no inicia sesión), el perfil de alumno y su foto.
        DB::transaction(function () use ($data, $request, $idCasa) {
            $nombreCompleto = trim($data['nombre'].' '.$data['apellido_paterno'].' '.($data['apellido_materno'] ?? ''));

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

            $alumno = Alumno::create([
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
                'tipo_tutor' => $data['tipo_tutor'] ?? null,
                'id_casa_cultura' => $idCasa,
            ]);

            if ($request->hasFile('foto')) {
                $alumno->update(['foto' => $request->file('foto')->store('alumnos/'.$alumno->id_alumno, 'local')]);
            }

            $this->modificaciones->registrar($request->user(), 'CREAR', 'Alumno', "Registró al alumno {$nombreCompleto}.", $alumno->id_alumno);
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
        $tutores = $this->tutoresParaElegir($request, $alumno->id_tutor);
        $casas = $this->casasParaElegir($request);

        return view('alumnos.form', compact('alumno', 'tutores', 'casas'));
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

        // El director no puede cambiar la casa del alumno; el administrador sí.
        $esAdmin = $this->acceso->esAdministrador($request->user());
        $idCasa = $this->acceso->casaAlEditar($request->user(), $alumno->id_casa_cultura, $request->input('id_casa_cultura'));

        // El CURP se recibe sin espacios y en mayúsculas.
        $this->datosPersonales->normalizarCurp($request);
        Alumno::normalizarGrupoIndigena($request);

        // Estado antes del cambio: pasar de ACTIVO a INACTIVO pide el motivo.
        $estadoAnterior = $alumno->usuario->estado;

        // Valida los datos recibidos; si algo falla, Laravel responde con los errores.
        $data = $request->validate([
            'id_casa_cultura' => $esAdmin ? 'sometimes|integer|exists:casa_cultura,id_casa_cultura' : 'exclude',
            'nombre' => ['sometimes', 'string', 'max:100', self::REGEX_SOLO_LETRAS],
            'apellido_paterno' => ['sometimes', 'string', 'max:100', self::REGEX_SOLO_LETRAS],
            'apellido_materno' => ['nullable', 'string', 'max:100', self::REGEX_SOLO_LETRAS],
            ...$this->direccion->reglas(),
            'telefono' => 'nullable|digits:10',
            'correo_electronico' => 'nullable|email|max:150|unique:usuario,correo_electronico,'.$alumno->id_alumno.',id_usuario',
            'curp' => $this->datosPersonales->reglasCurp(true, $alumno->id_alumno, [$this->acceso->reglaCurpUnico('alumno', 'id_alumno', $idCasa, $alumno->id_alumno)]),
            'fecha_nacimiento' => Alumno::reglaFechaNacimiento($alumno),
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
            'id_tutor' => ['required', 'integer', $this->acceso->reglaTutorDeLaCasa($idCasa, $alumno->id_tutor)],
            'tipo_tutor' => 'nullable|in:FAMILIAR,CONOCIDO',
            ...$this->bajas->reglasMotivo($estadoAnterior, $request->input('estado')),
        ], self::MENSAJES_SOLO_LETRAS + $this->bajas->mensajes() + Alumno::MENSAJES_GRUPO_OTRO + Alumno::MENSAJES_SALUD + Alumno::MENSAJES_NACIMIENTO);

        // "Especificar" solo se guarda con el grupo OTRO (primera letra en mayúscula),
        // y enfermedades y alergias solo con la respuesta Sí.
        $data = Alumno::conSalud(Alumno::conGrupoIndigenaOtro($data, $alumno->grupo_indigena));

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
                'grupo_indigena', 'grupo_indigena_otro', 'parentesco_tutor', 'telefono_emergencia', 'id_tutor', 'tipo_tutor', 'id_casa_cultura',
            ])));

            $this->modificaciones->registrar($request->user(), 'ACTUALIZAR', 'Alumno', "Actualizó los datos del alumno {$alumno->usuario->nombre} {$alumno->usuario->apellido}.", $alumno->id_alumno);
            $this->bajas->despuesDeCambiarEstado(Persona::desde($alumno), $estadoAnterior, $data['motivo_baja'] ?? null, $request->user());
        });

        return redirect()->route('alumnos.index')->with('exito', 'Alumno actualizado.');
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
     * Indica si el usuario puede ver al alumno (regla de AccesoService).
     */
    private function puedeVer(Usuario $usuario, Alumno $alumno): bool
    {
        return $this->acceso->puedeVerAlumno($usuario, $alumno);
    }

    /**
     * Indica si el usuario puede editar o eliminar al alumno (regla de AccesoService).
     */
    private function puedeGestionar(Usuario $usuario, Alumno $alumno): bool
    {
        return $this->acceso->puedeGestionarAlumno($usuario, $alumno);
    }

    /**
     * Tutores para el selector: solo los de la casa del usuario (todos si es
     * administrador, que elige la casa en el mismo formulario) y solo los
     * activos; al editar se incluye el tutor actual aunque esté dado de baja.
     */
    private function tutoresParaElegir(Request $request, ?int $idTutorActual = null)
    {
        return $this->acceso->filtrarTutoresPorRol(Tutor::query(), $request->user())
            ->where(fn ($q) => $q->where('estado', 'ACTIVO')->when($idTutorActual, fn ($q) => $q->orWhere('id_tutor', $idTutorActual)))
            ->orderBy('nombre')->get();
    }

    /**
     * Casas para el selector: solo el administrador elige casa; al director se
     * le asigna la suya sin preguntar.
     */
    private function casasParaElegir(Request $request)
    {
        return $this->acceso->esAdministrador($request->user())
            ? CasaCultura::orderBy('nombre')->get(['id_casa_cultura', 'nombre'])
            : collect();
    }
}
