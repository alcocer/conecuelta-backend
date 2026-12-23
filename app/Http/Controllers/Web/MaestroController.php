<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\CasaCultura;
use App\Models\Maestro;
use App\Models\Usuario;
use App\Services\AccesoService;
use App\Services\DatosPersonalesService;
use App\Services\DireccionService;
use App\Services\DocumentoMaestroService;
use App\Services\RegistroModificacionService;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Panel web de maestros: datos, fotografía y documentos (INE, comprobantes,
 * etc.) en el disco privado. El DIRECTOR gestiona los de su casa.
 */
class MaestroController extends Controller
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
        private DocumentoMaestroService $documentos,
        private RegistroModificacionService $modificaciones,
        private DatosPersonalesService $datosPersonales,
        private DireccionService $direccion,
    ) {}

    /**
     * Muestra los maestros: el DIRECTOR y el ALUMNO ven los de su casa y el MAESTRO
     * solo su propio registro.
     */
    public function index(Request $request)
    {
        $maestros = $this->acceso->filtrarMaestrosPorRol(Maestro::with(['usuario', 'casaCultura']), $request->user())->get();

        return view('maestros.index', compact('maestros'));
    }

    /**
     * Muestra la ficha de un maestro con su casa de cultura, si el rol puede verlo.
     */
    public function show(Request $request, Maestro $maestro)
    {
        if (! $this->acceso->puedeVerMaestro($request->user(), $maestro)) {
            abort(403, 'No tiene permisos sobre este maestro.');
        }

        $maestro->load(['usuario', 'casaCultura']);

        return view('maestros.show', compact('maestro'));
    }

    /**
     * Muestra el formulario vacío; el DIRECTOR solo puede elegir su casa.
     */
    public function create()
    {
        $casas = auth()->user()->rol === 'DIRECTOR'
            ? CasaCultura::where('id_casa_cultura', $this->acceso->casaDelDirector(auth()->user()))->get()
            : CasaCultura::orderBy('nombre')->get();

        return view('maestros.form', ['maestro' => new Maestro, 'casas' => $casas]);
    }

    /**
     * Crea en una transacción el Usuario (rol MAESTRO) y su fila de maestro,
     * guarda sus documentos y foto, y lo anota en la bitácora.
     */
    public function store(Request $request)
    {
        // El CURP se recibe sin espacios y en mayúsculas.
        $this->datosPersonales->normalizarCurp($request);

        // Valida los datos recibidos; si algo falla, Laravel responde con los errores.
        $data = $request->validate(array_merge([
            'nombre' => ['required', 'string', 'max:100', self::REGEX_SOLO_LETRAS],
            'apellido_paterno' => ['required', 'string', 'max:100', self::REGEX_SOLO_LETRAS],
            'apellido_materno' => ['nullable', 'string', 'max:100', self::REGEX_SOLO_LETRAS],
            'fecha_nacimiento' => 'nullable|date',
            'genero' => 'nullable|in:MASCULINO,FEMENINO,OTRO,PREFIERO NO DECIRLO',
            ...$this->direccion->reglas(),
            'telefono' => 'nullable|digits:10',
            'correo_electronico' => $this->datosPersonales->reglasCorreoUsuario(),
            'usuario_login' => 'required|string|max:50|unique:usuario,usuario_login',
            'contrasena' => 'required|string|min:6',
            'id_casa_cultura' => 'required|exists:casa_cultura,id_casa_cultura',
            'numero_empleado' => 'nullable|string|max:50',
            'numero_contrato' => 'nullable|string|max:50',
            'especialidad_artistica' => 'nullable|string|max:100',
            'formacion_academica' => 'nullable|string|max:255',
            'tipo_contrato' => 'nullable|in:INDEPENDIENTE,DE_CONTRATO,INBAL',
            'fecha_contratacion' => 'nullable|date',
            'horas_asignadas' => 'nullable|integer|min:0',
            'curp' => $this->datosPersonales->reglasCurp(false),
            'foto' => 'nullable|image|max:5120',
            'ine_numero' => 'nullable|string|max:20',
            'semblanza' => 'nullable|string',
        ], $this->documentos->reglasValidacion()), self::MENSAJES_SOLO_LETRAS + $this->datosPersonales->mensajes());

        // Un director solo puede registrar maestros en su casa.
        if (! $this->acceso->puedeAccederCasa($request->user(), $data['id_casa_cultura'])) {
            abort(403, 'No puede registrar maestros para una casa de cultura que no dirige.');
        }

        // Se crean juntos el usuario, el perfil de maestro (mismo id) y su foto.
        $maestro = DB::transaction(function () use ($data, $request) {
            $usuario = Usuario::create([
                'nombre' => $data['nombre'],
                'apellido_paterno' => $data['apellido_paterno'],
                'apellido_materno' => ($data['apellido_materno'] ?? null) ?: 'SIN APELLIDO',
                'fecha_nacimiento' => $data['fecha_nacimiento'] ?? null,
                'genero' => $data['genero'] ?? null,
                ...$this->direccion->datosPersona($data),
                'telefono' => $data['telefono'] ?? null,
                'correo_electronico' => $data['correo_electronico'] ?? null,
                'usuario_login' => $data['usuario_login'],
                'contrasena' => $data['contrasena'],
                'rol' => 'MAESTRO',
                'estado' => 'ACTIVO',
            ]);

            $maestro = Maestro::create(array_merge(
                array_intersect_key($data, array_flip([
                    'id_casa_cultura', 'numero_empleado', 'numero_contrato', 'especialidad_artistica', 'formacion_academica', 'tipo_contrato',
                    'fecha_contratacion', 'horas_asignadas', 'curp', 'ine_numero', 'semblanza',
                ])),
                ['id_maestro' => $usuario->id_usuario]
            ));

            if ($request->hasFile('foto')) {
                $maestro->update(['foto' => $request->file('foto')->store('maestros/'.$maestro->id_maestro, 'local')]);
            }

            $this->modificaciones->registrar($request->user(), 'CREAR', 'Maestro', "Registró al maestro {$usuario->nombre} {$usuario->apellido}.");

            return $maestro;
        });

        // Los documentos se guardan cuando ya existe el id del maestro (se usa como carpeta).
        $rutas = $this->documentos->guardar($request, $maestro->id_maestro);
        if ($rutas) {
            $maestro->update($rutas);
        }

        return redirect()->route('maestros.index')->with('exito', 'Maestro registrado correctamente.');
    }

    /**
     * Muestra el formulario de edición del maestro.
     */
    public function edit(Request $request, Maestro $maestro)
    {
        if (! $this->acceso->puedeAccederCasa($request->user(), $maestro->id_casa_cultura)) {
            abort(403, 'No tiene permisos sobre este maestro.');
        }

        $casas = $request->user()->rol === 'DIRECTOR'
            ? CasaCultura::where('id_casa_cultura', $this->acceso->casaDelDirector($request->user()))->get()
            : CasaCultura::orderBy('nombre')->get();

        $maestro->load('usuario');

        return view('maestros.form', compact('maestro', 'casas'));
    }

    /**
     * Guarda los cambios del usuario y del maestro, reemplaza los documentos que
     * se suban y lo anota en la bitácora. No permite moverlo a una casa ajena.
     */
    public function update(Request $request, Maestro $maestro)
    {
        // Solo se puede editar a un maestro de una casa a la que se tiene acceso.
        if (! $this->acceso->puedeAccederCasa($request->user(), $maestro->id_casa_cultura)) {
            abort(403, 'No tiene permisos sobre este maestro.');
        }

        // El CURP se recibe sin espacios y en mayúsculas.
        $this->datosPersonales->normalizarCurp($request);

        // Valida los datos recibidos; si algo falla, Laravel responde con los errores.
        $data = $request->validate(array_merge([
            'nombre' => ['sometimes', 'string', 'max:100', self::REGEX_SOLO_LETRAS],
            'apellido_paterno' => ['sometimes', 'string', 'max:100', self::REGEX_SOLO_LETRAS],
            'apellido_materno' => ['nullable', 'string', 'max:100', self::REGEX_SOLO_LETRAS],
            ...$this->direccion->reglas(),
            'telefono' => 'nullable|digits:10',
            'correo_electronico' => $this->datosPersonales->reglasCorreoUsuario($maestro->usuario),
            'usuario_login' => 'required|string|max:50|unique:usuario,usuario_login,'.$maestro->id_maestro.',id_usuario',
            'estado' => 'nullable|in:ACTIVO,INACTIVO',
            'id_casa_cultura' => 'sometimes|exists:casa_cultura,id_casa_cultura',
            'numero_empleado' => 'nullable|string|max:50',
            'numero_contrato' => 'nullable|string|max:50',
            'especialidad_artistica' => 'nullable|string|max:100',
            'formacion_academica' => 'nullable|string|max:255',
            'tipo_contrato' => 'nullable|in:INDEPENDIENTE,DE_CONTRATO,INBAL',
            'fecha_contratacion' => 'nullable|date',
            'horas_asignadas' => 'nullable|integer|min:0',
            'curp' => $this->datosPersonales->reglasCurp(false, $maestro->id_maestro),
            'ine_numero' => 'nullable|string|max:20',
            'semblanza' => 'nullable|string',
        ], $this->documentos->reglasValidacion()), self::MENSAJES_SOLO_LETRAS + $this->datosPersonales->mensajes());

        // Si el apellido materno llega vacío se guarda 'SIN APELLIDO' (la columna es NOT NULL).
        if (array_key_exists('apellido_materno', $data)) {
            $data['apellido_materno'] = $data['apellido_materno'] ?: 'SIN APELLIDO';
        }

        // Si se cambia de casa, la nueva también tiene que ser del usuario.
        if (isset($data['id_casa_cultura']) && ! $this->acceso->puedeAccederCasa($request->user(), $data['id_casa_cultura'])) {
            abort(403, 'No puede mover al maestro a una casa de cultura que no dirige.');
        }

        // Guarda los documentos nuevos (borrando los anteriores) y los quita de $data
        // para no guardar el archivo subido como si fuera texto.
        $rutas = $this->documentos->reemplazar($request, $maestro);
        $data = array_diff_key($data, array_flip(DocumentoMaestroService::CAMPOS));

        // Se actualizan en una transacción la tabla usuario y la tabla maestro.
        DB::transaction(function () use ($data, $rutas, $maestro, $request) {
            $maestro->usuario->update(array_intersect_key($data, array_flip([
                'nombre', 'apellido_paterno', 'apellido_materno', 'calle', 'numero', 'colonia', 'municipio', 'cp', 'referencia', 'telefono', 'correo_electronico', 'usuario_login', 'estado',
            ])));

            $maestro->update(array_merge(
                array_intersect_key($data, array_flip([
                    'id_casa_cultura', 'numero_empleado', 'numero_contrato', 'especialidad_artistica', 'formacion_academica', 'tipo_contrato',
                    'fecha_contratacion', 'horas_asignadas', 'curp', 'ine_numero', 'semblanza',
                ])),
                $rutas
            ));

            $this->modificaciones->registrar($request->user(), 'ACTUALIZAR', 'Maestro', "Actualizó los datos del maestro {$maestro->usuario->nombre} {$maestro->usuario->apellido}.");
        });

        return redirect()->route('maestros.index')->with('exito', 'Maestro actualizado.');
    }

    /**
     * Elimina al maestro (borrando su usuario) y sus documentos; si tiene cursos
     * asignados muestra el error. Lo anota en la bitácora.
     */
    public function destroy(Request $request, Maestro $maestro)
    {
        if (! $this->acceso->puedeAccederCasa($request->user(), $maestro->id_casa_cultura)) {
            abort(403, 'No tiene permisos sobre este maestro.');
        }

        $nombreCompleto = trim($maestro->usuario->nombre.' '.$maestro->usuario->apellido);

        try {
            $maestro->usuario()->delete();
        } catch (QueryException $e) {
            return back()->with('error', 'No se puede eliminar: el maestro tiene cursos asignados. Reasigne o elimine esos cursos primero.');
        }

        $this->documentos->eliminarTodos($maestro);

        $this->modificaciones->registrar($request->user(), 'ELIMINAR', 'Maestro', "Eliminó al maestro {$nombreCompleto}.");

        return redirect()->route('maestros.index')->with('exito', 'Maestro eliminado.');
    }

    /**
     * Asigna una nueva contraseña al maestro y lo anota en la bitácora.
     */
    public function restablecerContrasena(Request $request, Maestro $maestro)
    {
        // Un director solo puede restablecer la contraseña de maestros de su casa.
        if (! $this->acceso->puedeAccederCasa($request->user(), $maestro->id_casa_cultura)) {
            abort(403, 'No tiene permisos sobre este maestro.');
        }

        $data = $request->validate([
            'contrasena' => 'required|string|min:6|confirmed',
        ]);

        $maestro->usuario->update(['contrasena' => $data['contrasena']]);

        $this->modificaciones->registrar($request->user(), 'ACTUALIZAR', 'Maestro', "Restableció la contraseña del maestro {$maestro->usuario->nombre} {$maestro->usuario->apellido}.");

        return back()->with('exito', 'Contraseña de '.$maestro->usuario->nombre.' restablecida correctamente.');
    }

    /**
     * Reemplaza la fotografía del maestro en el disco privado (borra la anterior).
     */
    public function subirFoto(Request $request, Maestro $maestro)
    {
        if (! $this->acceso->puedeAccederCasa($request->user(), $maestro->id_casa_cultura)) {
            abort(403, 'No tiene permisos sobre este maestro.');
        }

        $request->validate([
            'foto' => 'required|image|max:5120',
        ]);

        if ($maestro->foto) {
            Storage::disk('local')->delete($maestro->foto);
        }

        $maestro->update(['foto' => $request->file('foto')->store('maestros/'.$maestro->id_maestro, 'local')]);

        return back()->with('exito', 'Fotografía actualizada correctamente.');
    }

    /**
     * Sirve la fotografía del maestro desde el disco privado, o 404 si no tiene.
     */
    public function foto(Request $request, Maestro $maestro)
    {
        if (! $this->acceso->puedeVerMaestro($request->user(), $maestro)) {
            abort(403, 'No tiene permisos sobre este maestro.');
        }

        if (! $maestro->foto || ! Storage::disk('local')->exists($maestro->foto)) {
            abort(404, 'El maestro no tiene fotografía cargada.');
        }

        return Storage::disk('local')->response($maestro->foto);
    }

    /**
     * Sirve uno de los documentos del maestro (campo de DocumentoMaestroService::CAMPOS).
     * Solo para ADMINISTRADOR, el DIRECTOR de su casa o el propio maestro.
     */
    public function documento(Request $request, Maestro $maestro, string $campo)
    {
        if (! in_array($campo, DocumentoMaestroService::CAMPOS, true)) {
            abort(404);
        }

        $usuario = $request->user();
        $esElMismoMaestro = $usuario->rol === 'MAESTRO' && $usuario->id_usuario === $maestro->id_maestro;

        if (! $esElMismoMaestro && ! $this->acceso->puedeAccederCasa($usuario, $maestro->id_casa_cultura)) {
            abort(403, 'No tiene permisos sobre este documento.');
        }

        $ruta = $maestro->{$campo};

        if (! $ruta || ! Storage::disk('local')->exists($ruta)) {
            abort(404, 'El maestro no tiene ese documento cargado.');
        }

        return Storage::disk('local')->response($ruta);
    }
}
