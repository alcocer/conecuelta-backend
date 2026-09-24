<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\CasaCultura;
use App\Models\Maestro;
use App\Models\Usuario;
use App\Services\AccesoService;
use App\Services\DocumentoMaestroService;
use App\Services\RegistroModificacionService;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class MaestroController extends Controller
{
    private const REGEX_SOLO_LETRAS = 'regex:/^[A-Za-zÁÉÍÓÚÜÑáéíóúüñ\s]+$/u';

    private const MENSAJES_SOLO_LETRAS = [
        'nombre.regex' => 'El nombre solo debe contener letras.',
        'apellido_paterno.regex' => 'El apellido paterno solo debe contener letras.',
        'apellido_materno.regex' => 'El apellido materno solo debe contener letras.',
    ];

    public function __construct(
        private AccesoService $acceso,
        private DocumentoMaestroService $documentos,
        private RegistroModificacionService $modificaciones,
    ) {}

    public function index(Request $request)
    {
        $usuario = $request->user();
        $query = Maestro::with(['usuario', 'casaCultura']);

        if ($usuario->rol === 'DIRECTOR') {
            $query->where('id_casa_cultura', $this->acceso->casaDelDirector($usuario));
        } elseif ($usuario->rol === 'MAESTRO') {
            $query->where('id_maestro', $usuario->id_usuario);
        }

        $maestros = $query->get();

        return view('maestros.index', compact('maestros'));
    }

    public function show(Maestro $maestro)
    {
        $maestro->load(['usuario', 'casaCultura']);

        return view('maestros.show', compact('maestro'));
    }

    public function create()
    {
        $casas = auth()->user()->rol === 'DIRECTOR'
            ? CasaCultura::where('id_casa_cultura', $this->acceso->casaDelDirector(auth()->user()))->get()
            : CasaCultura::orderBy('nombre')->get();

        return view('maestros.form', ['maestro' => new Maestro, 'casas' => $casas]);
    }

    public function store(Request $request)
    {
        $data = $request->validate(array_merge([
            'nombre' => ['required', 'string', 'max:100', self::REGEX_SOLO_LETRAS],
            'apellido_paterno' => ['required', 'string', 'max:100', self::REGEX_SOLO_LETRAS],
            'apellido_materno' => ['nullable', 'string', 'max:100', self::REGEX_SOLO_LETRAS],
            'documento_identidad' => 'nullable|string|max:20|unique:usuario,documento_identidad',
            'fecha_nacimiento' => 'nullable|date',
            'genero' => 'nullable|in:MASCULINO,FEMENINO,OTRO,PREFIERO NO DECIRLO',
            'direccion' => 'nullable|string|max:255',
            'telefono' => 'nullable|string|max:20',
            'correo_electronico' => 'nullable|email|max:150|unique:usuario,correo_electronico',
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
            'curp' => 'nullable|string|size:18',
            'foto' => 'nullable|image|max:5120',
            'ine_numero' => 'nullable|string|max:20',
            'semblanza' => 'nullable|string',
        ], $this->documentos->reglasValidacion()), self::MENSAJES_SOLO_LETRAS);

        if (! $this->acceso->puedeAccederCasa($request->user(), $data['id_casa_cultura'])) {
            abort(403, 'No puede registrar maestros para una casa de cultura que no dirige.');
        }

        $maestro = DB::transaction(function () use ($data, $request) {
            $usuario = Usuario::create([
                'nombre' => $data['nombre'],
                'apellido_paterno' => $data['apellido_paterno'],
                'apellido_materno' => ($data['apellido_materno'] ?? null) ?: 'SIN APELLIDO',
                'documento_identidad' => $data['documento_identidad'] ?? null,
                'fecha_nacimiento' => $data['fecha_nacimiento'] ?? null,
                'genero' => $data['genero'] ?? null,
                'direccion' => $data['direccion'] ?? null,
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

        $rutas = $this->documentos->guardar($request, $maestro->id_maestro);
        if ($rutas) {
            $maestro->update($rutas);
        }

        return redirect()->route('maestros.index')->with('exito', 'Maestro registrado correctamente.');
    }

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

    public function update(Request $request, Maestro $maestro)
    {
        if (! $this->acceso->puedeAccederCasa($request->user(), $maestro->id_casa_cultura)) {
            abort(403, 'No tiene permisos sobre este maestro.');
        }

        $data = $request->validate(array_merge([
            'nombre' => ['sometimes', 'string', 'max:100', self::REGEX_SOLO_LETRAS],
            'apellido_paterno' => ['sometimes', 'string', 'max:100', self::REGEX_SOLO_LETRAS],
            'apellido_materno' => ['nullable', 'string', 'max:100', self::REGEX_SOLO_LETRAS],
            'direccion' => 'nullable|string|max:255',
            'telefono' => 'nullable|string|max:20',
            'correo_electronico' => 'nullable|email|max:150|unique:usuario,correo_electronico,'.$maestro->id_maestro.',id_usuario',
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
            'curp' => 'nullable|string|size:18',
            'ine_numero' => 'nullable|string|max:20',
            'semblanza' => 'nullable|string',
        ], $this->documentos->reglasValidacion()), self::MENSAJES_SOLO_LETRAS);

        if (array_key_exists('apellido_materno', $data)) {
            $data['apellido_materno'] = $data['apellido_materno'] ?: 'SIN APELLIDO';
        }

        if (isset($data['id_casa_cultura']) && ! $this->acceso->puedeAccederCasa($request->user(), $data['id_casa_cultura'])) {
            abort(403, 'No puede mover al maestro a una casa de cultura que no dirige.');
        }

        $rutas = $this->documentos->reemplazar($request, $maestro);
        $data = array_diff_key($data, array_flip(DocumentoMaestroService::CAMPOS));

        DB::transaction(function () use ($data, $rutas, $maestro, $request) {
            $maestro->usuario->update(array_intersect_key($data, array_flip([
                'nombre', 'apellido_paterno', 'apellido_materno', 'direccion', 'telefono', 'correo_electronico', 'usuario_login', 'estado',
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

    public function restablecerContrasena(Request $request, Maestro $maestro)
    {
        $data = $request->validate([
            'contrasena' => 'required|string|min:6|confirmed',
        ]);

        $maestro->usuario->update(['contrasena' => $data['contrasena']]);

        $this->modificaciones->registrar($request->user(), 'ACTUALIZAR', 'Maestro', "Restableció la contraseña del maestro {$maestro->usuario->nombre} {$maestro->usuario->apellido}.");

        return back()->with('exito', 'Contraseña de '.$maestro->usuario->nombre.' restablecida correctamente.');
    }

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

    public function foto(Maestro $maestro)
    {
        if (! $maestro->foto || ! Storage::disk('local')->exists($maestro->foto)) {
            abort(404, 'El maestro no tiene fotografía cargada.');
        }

        return Storage::disk('local')->response($maestro->foto);
    }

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
