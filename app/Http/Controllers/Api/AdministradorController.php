<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Administrador;
use App\Models\Usuario;
use App\Services\AdministradorActivoService;
use App\Services\DatosLaboralesService;
use App\Services\DatosPersonalesService;
use App\Services\DireccionService;
use App\Services\PermisoAreaService;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * API JSON de administradores (solo el administrador general, middleware
 * 'admin.general'). CRUD de administradores, sus áreas (campo "areas", lista
 * de claves de PermisoAreaService::AREAS) y restablecimiento de contraseñas,
 * con las reglas de que el general no se desactiva ni se elimina, nadie se
 * desactiva a sí mismo ni deja al sistema sin administrador activo.
 */
class AdministradorController extends Controller
{
    /**
     * Recibe el servicio que protege al último administrador activo.
     */
    public function __construct(
        private AdministradorActivoService $administradoresActivos,
        private DatosPersonalesService $datosPersonales,
        private DireccionService $direccion,
        private DatosLaboralesService $datosLaborales,
        private PermisoAreaService $permisos,
    ) {}

    /**
     * Lista todos los administradores con sus datos de usuario.
     */
    public function index()
    {
        return Administrador::with('usuario')->get()->map(fn ($administrador) => $this->conAreas($administrador));
    }

    /**
     * Devuelve un administrador con sus datos de usuario y sus áreas.
     */
    public function show(Administrador $administrador)
    {
        return $this->conAreas($administrador->load('usuario'));
    }

    /**
     * Agrega al administrador la lista de sus áreas (todas si es el general).
     */
    private function conAreas(Administrador $administrador): Administrador
    {
        return $administrador->setAttribute('areas', $administrador->es_general
            ? array_keys(PermisoAreaService::AREAS)
            : $this->permisos->areasDe($administrador->id_administrador));
    }

    /**
     * Valida los datos y crea, dentro de una transacción, primero el Usuario
     * (rol ADMINISTRADOR) y luego su fila en la tabla administrador con el mismo id.
     * Responde 201 con el registro creado.
     */
    public function store(Request $request)
    {
        // El CURP se recibe sin espacios y en mayúsculas.
        $this->datosPersonales->normalizarCurp($request);

        // Valida los datos recibidos; si algo falla, Laravel responde con los errores.
        $data = $request->validate([
            'nombre' => 'required|string|max:100',
            'apellido_paterno' => 'required|string|max:100',
            'apellido_materno' => 'nullable|string|max:100',
            'curp' => $this->datosPersonales->reglasCurp(false),
            'fecha_nacimiento' => 'nullable|date',
            'genero' => 'nullable|in:MASCULINO,FEMENINO,OTRO,PREFIERO NO DECIRLO',
            ...$this->direccion->reglas(),
            'telefono' => 'nullable|digits:10',
            'correo_electronico' => $this->datosPersonales->reglasCorreoUsuario(),
            'usuario_login' => 'required|string|max:50|unique:usuario,usuario_login',
            'contrasena' => 'required|string|min:6',
            'nivel_acceso' => 'nullable|string|max:50',
            ...$this->datosLaborales->reglas('administrador', 'id_administrador'),
            ...$this->permisos->reglas(),
        ], $this->datosPersonales->mensajes() + $this->datosLaborales->mensajes());

        // El CURP de administradores y directores se guarda en usuario.documento_identidad.
        $data = $this->datosPersonales->curpComoDocumento($data);

        // Primero se crea el usuario, luego su perfil de administrador con el
        // mismo id (nunca como general) y por último sus áreas.
        $administrador = DB::transaction(function () use ($data) {
            $usuario = Usuario::create([
                'nombre' => $data['nombre'],
                'apellido_paterno' => $data['apellido_paterno'],
                'apellido_materno' => ($data['apellido_materno'] ?? null) ?: 'SIN APELLIDO',
                'documento_identidad' => $data['documento_identidad'] ?? null,
                'fecha_nacimiento' => $data['fecha_nacimiento'] ?? null,
                'genero' => $data['genero'] ?? null,
                ...$this->direccion->datosPersona($data),
                'telefono' => $data['telefono'] ?? null,
                'correo_electronico' => $data['correo_electronico'] ?? null,
                'usuario_login' => $data['usuario_login'],
                'contrasena' => $data['contrasena'],
                'rol' => 'ADMINISTRADOR',
                'estado' => 'ACTIVO',
            ]);

            $administrador = Administrador::create([
                'id_administrador' => $usuario->id_usuario,
                'nivel_acceso' => $data['nivel_acceso'] ?? 'TOTAL',
                'fecha_asignacion' => now()->toDateString(),
                'numero_empleado' => $data['numero_empleado'],
                'area' => $data['area'],
            ]);

            $this->permisos->guardarAreas($usuario->id_usuario, $data['areas'] ?? []);

            return $administrador;
        });

        return response()->json($this->conAreas($administrador->fresh()->load('usuario')), 201);
    }

    /**
     * Actualiza los datos del usuario y del administrador. Si se pide pasar a
     * INACTIVO, antes revisa (con la fila bloqueada) que no sea él mismo ni el
     * último administrador activo; en ese caso responde 422 con el motivo.
     */
    public function update(Request $request, Administrador $administrador)
    {
        // El CURP se recibe sin espacios y en mayúsculas.
        $this->datosPersonales->normalizarCurp($request);

        // Valida los datos recibidos; si algo falla, Laravel responde con los errores.
        $data = $request->validate([
            'nombre' => 'sometimes|string|max:100',
            'apellido_paterno' => 'sometimes|string|max:100',
            'apellido_materno' => 'nullable|string|max:100',
            ...$this->direccion->reglas(),
            'telefono' => 'nullable|digits:10',
            'correo_electronico' => $this->datosPersonales->reglasCorreoUsuario($administrador->usuario),
            'curp' => $this->datosPersonales->reglasCurp(false, $administrador->id_administrador),
            'usuario_login' => 'sometimes|required|string|max:50|unique:usuario,usuario_login,'.$administrador->id_administrador.',id_usuario',
            'estado' => 'nullable|in:ACTIVO,INACTIVO',
            'nivel_acceso' => 'nullable|string|max:50',
            ...$this->datosLaborales->reglas('administrador', 'id_administrador', $administrador),
            ...$this->permisos->reglas(),
        ], $this->datosPersonales->mensajes() + $this->datosLaborales->mensajes());

        // El CURP de administradores y directores se guarda en usuario.documento_identidad.
        $data = $this->datosPersonales->curpComoDocumento($data);

        // Si el apellido materno llega vacío se guarda 'SIN APELLIDO' (la columna es NOT NULL).
        if (array_key_exists('apellido_materno', $data)) {
            $data['apellido_materno'] = $data['apellido_materno'] ?: 'SIN APELLIDO';
        }

        // Las áreas solo cambian si se manda "areas" y no es el general (que
        // siempre tiene todas).
        if (! $administrador->es_general && $request->has('areas') && ! $request->filled('areas')) {
            $data['areas'] = [];
        }
        $cambiarAreas = ! $administrador->es_general && array_key_exists('areas', $data);

        // Todo va en una transacción para que la revisión del "último administrador
        // activo" y el cambio sean atómicos.
        $motivo = DB::transaction(function () use ($data, $administrador, $request, $cambiarAreas) {
            if (($data['estado'] ?? null) === 'INACTIVO') {
                $motivo = $this->administradoresActivos->motivoParaNoDesactivar($administrador, $request->user());
                if ($motivo !== null) {
                    return $motivo;
                }
            }

            // Se separan los campos que van a la tabla usuario y los de la tabla administrador.
            $administrador->usuario->update(array_intersect_key($data, array_flip([
                'nombre', 'apellido_paterno', 'apellido_materno', 'calle', 'numero', 'colonia', 'municipio', 'cp', 'referencia', 'telefono', 'correo_electronico', 'usuario_login', 'documento_identidad', 'estado',
            ])));

            $administrador->update(array_intersect_key($data, array_flip([
                'nivel_acceso', 'numero_empleado', 'area',
            ])));

            if ($cambiarAreas) {
                $this->permisos->guardarAreas($administrador->id_administrador, $data['areas'] ?? []);
            }

            return null;
        });

        // Si había un motivo para no desactivarlo, no se guardó nada: se devuelve el motivo.
        if ($motivo !== null) {
            return response()->json(['message' => $motivo], 422);
        }

        return $this->conAreas($administrador->fresh()->load('usuario'));
    }

    /**
     * Elimina al administrador (al borrar el usuario, ON DELETE CASCADE borra su
     * fila de rol). Rechaza con 422 eliminarse a sí mismo o al último administrador
     * activo, y con 409 si tiene registros asociados (FK RESTRICT).
     */
    public function destroy(Request $request, Administrador $administrador)
    {
        // Nadie puede eliminar su propia cuenta.
        if ($administrador->id_administrador === $request->user()->id_usuario) {
            return response()->json(['message' => 'No puede eliminar su propio usuario.'], 422);
        }

        // Se revisa y se borra dentro de la misma transacción. Al borrar el usuario,
        // ON DELETE CASCADE borra también su fila de administrador.
        try {
            $motivo = DB::transaction(function () use ($administrador) {
                $motivo = $this->administradoresActivos->motivoParaNoEliminar($administrador);
                if ($motivo === null) {
                    $administrador->usuario()->delete();
                }

                return $motivo;
            });
        } catch (QueryException $e) {
            return response()->json([
                'message' => 'No se puede eliminar: el administrador tiene registros asociados.',
            ], 409);
        }

        if ($motivo !== null) {
            return response()->json(['message' => $motivo], 422);
        }

        return response()->json(['message' => 'Administrador eliminado']);
    }

    /**
     * Asigna una nueva contraseña al usuario (se guarda cifrada por el cast
     * 'hashed' del modelo Usuario) y responde con un mensaje de confirmación.
     */
    public function restablecerContrasena(Request $request, Administrador $administrador)
    {
        $data = $request->validate([
            'contrasena' => 'required|string|min:6|confirmed',
        ]);

        $administrador->usuario->update(['contrasena' => $data['contrasena']]);

        return response()->json(['message' => 'Contraseña restablecida correctamente.']);
    }
}
