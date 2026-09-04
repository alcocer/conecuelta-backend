<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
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
        }

        if ($request->filled('id_casa_cultura')) {
            $query->where('id_casa_cultura', $request->id_casa_cultura);
        }

        return $query->get();
    }

    public function show(Maestro $maestro)
    {
        return $maestro->load(['usuario', 'casaCultura']);
    }

    public function store(Request $request)
    {
        $data = $request->validate(array_merge([
            // datos de usuario
            'nombre' => 'required|string|max:100',
            'apellido_paterno' => 'required|string|max:100',
            'apellido_materno' => 'nullable|string|max:100',
            'documento_identidad' => 'nullable|string|max:20|unique:usuario,documento_identidad',
            'fecha_nacimiento' => 'nullable|date',
            'genero' => 'nullable|in:MASCULINO,FEMENINO,OTRO,PREFIERO NO DECIRLO',
            'direccion' => 'nullable|string|max:255',
            'telefono' => 'nullable|string|max:20',
            'correo_electronico' => 'nullable|email|max:150|unique:usuario,correo_electronico',
            'usuario_login' => 'required|string|max:50|unique:usuario,usuario_login',
            'contrasena' => 'required|string|min:6',
            // datos específicos de maestro
            'id_casa_cultura' => 'required|exists:casa_cultura,id_casa_cultura',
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
        ], $this->documentos->reglasValidacion()));

        if (! $this->acceso->puedeAccederCasa($request->user(), $data['id_casa_cultura'])) {
            return response()->json(['message' => 'No puede registrar maestros para una casa de cultura que no dirige.'], 403);
        }

        $maestro = DB::transaction(function () use ($data) {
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

            return Maestro::create(array_merge(
                array_intersect_key($data, array_flip([
                    'id_casa_cultura', 'numero_empleado', 'numero_contrato', 'especialidad_artistica', 'formacion_academica', 'tipo_contrato',
                    'fecha_contratacion', 'horas_asignadas', 'curp', 'ine_numero', 'semblanza',
                ])),
                ['id_maestro' => $usuario->id_usuario]
            ));
        });

        $rutas = $this->documentos->guardar($request, $maestro->id_maestro);

        if ($rutas) {
            $maestro->update($rutas);
        }

        return response()->json($maestro->load(['usuario', 'casaCultura']), 201);
    }

    public function update(Request $request, Maestro $maestro)
    {
        if (! $this->acceso->puedeAccederCasa($request->user(), $maestro->id_casa_cultura)) {
            return response()->json(['message' => 'No tiene permisos sobre este maestro.'], 403);
        }

        $data = $request->validate(array_merge([
            'nombre' => 'sometimes|string|max:100',
            'apellido_paterno' => 'sometimes|string|max:100',
            'apellido_materno' => 'nullable|string|max:100',
            'direccion' => 'nullable|string|max:255',
            'telefono' => 'nullable|string|max:20',
            'correo_electronico' => 'nullable|email|max:150|unique:usuario,correo_electronico,'.$maestro->id_maestro.',id_usuario',
            'usuario_login' => 'sometimes|required|string|max:50|unique:usuario,usuario_login,'.$maestro->id_maestro.',id_usuario',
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
        ], $this->documentos->reglasValidacion()));

        if (array_key_exists('apellido_materno', $data)) {
            $data['apellido_materno'] = $data['apellido_materno'] ?: 'SIN APELLIDO';
        }

        if (isset($data['id_casa_cultura']) && ! $this->acceso->puedeAccederCasa($request->user(), $data['id_casa_cultura'])) {
            return response()->json(['message' => 'No puede mover al maestro a una casa de cultura que no dirige.'], 403);
        }

        $rutas = $this->documentos->reemplazar($request, $maestro);
        $data = array_diff_key($data, array_flip(DocumentoMaestroService::CAMPOS));

        DB::transaction(function () use ($data, $rutas, $maestro) {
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
        });

        return $maestro->load(['usuario', 'casaCultura']);
    }

    public function destroy(Request $request, Maestro $maestro)
    {
        if (! $this->acceso->puedeAccederCasa($request->user(), $maestro->id_casa_cultura)) {
            return response()->json(['message' => 'No tiene permisos sobre este maestro.'], 403);
        }

        try {
            $maestro->usuario()->delete();
        } catch (QueryException $e) {
            return response()->json([
                'message' => 'No se puede eliminar: el maestro tiene cursos asignados.',
            ], 409);
        }

        $this->documentos->eliminarTodos($maestro);

        return response()->json(['message' => 'Maestro eliminado']);
    }

    public function restablecerContrasena(Request $request, Maestro $maestro)
    {
        $data = $request->validate([
            'contrasena' => 'required|string|min:6|confirmed',
        ]);

        $maestro->usuario->update(['contrasena' => $data['contrasena']]);

        return response()->json(['message' => 'Contraseña restablecida correctamente.']);
    }

    /**
     * Descarga/visualiza uno de los documentos del maestro. Solo accesible
     * por ADMIN, el DIRECTOR de su casa, o el propio maestro.
     */
    public function documento(Request $request, Maestro $maestro, string $campo)
    {
        if (! in_array($campo, DocumentoMaestroService::CAMPOS, true)) {
            return response()->json(['message' => 'Documento no válido.'], 404);
        }

        $usuario = $request->user();
        $esElMismoMaestro = $usuario->rol === 'MAESTRO' && $usuario->id_usuario === $maestro->id_maestro;

        if (! $esElMismoMaestro && ! $this->acceso->puedeAccederCasa($usuario, $maestro->id_casa_cultura)) {
            return response()->json(['message' => 'No tiene permisos sobre este documento.'], 403);
        }

        $ruta = $maestro->{$campo};

        if (! $ruta || ! Storage::disk('local')->exists($ruta)) {
            return response()->json(['message' => 'El maestro no tiene ese documento cargado.'], 404);
        }

        return Storage::disk('local')->response($ruta);
    }
}
