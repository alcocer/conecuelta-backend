<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\CasaCultura;
use App\Models\Maestro;
use App\Models\Usuario;
use App\Services\AccesoService;
use App\Services\DocumentoMaestroService;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class MaestroController extends Controller
{
    public function __construct(
        private AccesoService $acceso,
        private DocumentoMaestroService $documentos,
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
            'nombre' => 'required|string|max:100',
            'apellido' => 'required|string|max:100',
            'documento_identidad' => 'nullable|string|max:20|unique:usuario,documento_identidad',
            'fecha_nacimiento' => 'nullable|date',
            'genero' => 'nullable|in:MASCULINO,FEMENINO,OTRO',
            'direccion' => 'nullable|string|max:255',
            'telefono' => 'nullable|string|max:20',
            'correo_electronico' => 'nullable|email|max:150|unique:usuario,correo_electronico',
            'usuario_login' => 'required|string|max:50|unique:usuario,usuario_login',
            'contrasena' => 'required|string|min:6',
            'id_casa_cultura' => 'required|exists:casa_cultura,id_casa_cultura',
            'especialidad_artistica' => 'nullable|string|max:100',
            'formacion_academica' => 'nullable|string|max:255',
            'tipo_contrato' => 'nullable|in:CONTRATADO,POR_HORA',
            'fecha_contratacion' => 'nullable|date',
            'horas_asignadas' => 'nullable|integer|min:0',
            'curp' => 'nullable|string|size:18',
            'ine_numero' => 'nullable|string|max:20',
            'semblanza' => 'nullable|string',
        ], $this->documentos->reglasValidacion()));

        if (! $this->acceso->puedeAccederCasa($request->user(), $data['id_casa_cultura'])) {
            abort(403, 'No puede registrar maestros para una casa de cultura que no dirige.');
        }

        $maestro = DB::transaction(function () use ($data) {
            $usuario = Usuario::create([
                'nombre' => $data['nombre'],
                'apellido' => $data['apellido'],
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

            return Maestro::create(array_merge(
                array_intersect_key($data, array_flip([
                    'id_casa_cultura', 'especialidad_artistica', 'formacion_academica', 'tipo_contrato',
                    'fecha_contratacion', 'horas_asignadas', 'curp', 'ine_numero', 'semblanza',
                ])),
                ['id_maestro' => $usuario->id_usuario]
            ));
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
            'nombre' => 'sometimes|string|max:100',
            'apellido' => 'sometimes|string|max:100',
            'direccion' => 'nullable|string|max:255',
            'telefono' => 'nullable|string|max:20',
            'correo_electronico' => 'nullable|email|max:150|unique:usuario,correo_electronico,'.$maestro->id_maestro.',id_usuario',
            'usuario_login' => 'required|string|max:50|unique:usuario,usuario_login,'.$maestro->id_maestro.',id_usuario',
            'estado' => 'nullable|in:ACTIVO,INACTIVO',
            'id_casa_cultura' => 'sometimes|exists:casa_cultura,id_casa_cultura',
            'especialidad_artistica' => 'nullable|string|max:100',
            'formacion_academica' => 'nullable|string|max:255',
            'tipo_contrato' => 'nullable|in:CONTRATADO,POR_HORA',
            'fecha_contratacion' => 'nullable|date',
            'horas_asignadas' => 'nullable|integer|min:0',
            'curp' => 'nullable|string|size:18',
            'ine_numero' => 'nullable|string|max:20',
            'semblanza' => 'nullable|string',
        ], $this->documentos->reglasValidacion()));

        if (isset($data['id_casa_cultura']) && ! $this->acceso->puedeAccederCasa($request->user(), $data['id_casa_cultura'])) {
            abort(403, 'No puede mover al maestro a una casa de cultura que no dirige.');
        }

        $rutas = $this->documentos->reemplazar($request, $maestro);
        $data = array_diff_key($data, array_flip(DocumentoMaestroService::CAMPOS));

        DB::transaction(function () use ($data, $rutas, $maestro) {
            $maestro->usuario->update(array_intersect_key($data, array_flip([
                'nombre', 'apellido', 'direccion', 'telefono', 'correo_electronico', 'usuario_login', 'estado',
            ])));

            $maestro->update(array_merge(
                array_intersect_key($data, array_flip([
                    'id_casa_cultura', 'especialidad_artistica', 'formacion_academica', 'tipo_contrato',
                    'fecha_contratacion', 'horas_asignadas', 'curp', 'ine_numero', 'semblanza',
                ])),
                $rutas
            ));
        });

        return redirect()->route('maestros.index')->with('exito', 'Maestro actualizado.');
    }

    public function destroy(Request $request, Maestro $maestro)
    {
        if (! $this->acceso->puedeAccederCasa($request->user(), $maestro->id_casa_cultura)) {
            abort(403, 'No tiene permisos sobre este maestro.');
        }

        try {
            $maestro->usuario()->delete();
        } catch (QueryException $e) {
            return back()->with('error', 'No se puede eliminar: el maestro tiene cursos asignados. Reasigne o elimine esos cursos primero.');
        }

        $this->documentos->eliminarTodos($maestro);

        return redirect()->route('maestros.index')->with('exito', 'Maestro eliminado.');
    }

    public function restablecerContrasena(Request $request, Maestro $maestro)
    {
        $data = $request->validate([
            'contrasena' => 'required|string|min:6|confirmed',
        ]);

        $maestro->usuario->update(['contrasena' => $data['contrasena']]);

        return back()->with('exito', 'Contraseña de '.$maestro->usuario->nombre.' restablecida correctamente.');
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
