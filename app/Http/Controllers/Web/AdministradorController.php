<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Administrador;
use App\Models\Usuario;
use App\Services\AdministradorActivoService;
use App\Services\BajaPersonaService;
use App\Services\DatosLaboralesService;
use App\Services\DatosPersonalesService;
use App\Services\DireccionService;
use App\Services\PermisoAreaService;
use App\Services\RegistroModificacionService;
use App\Support\FiltroEstado;
use App\Support\Persona;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Panel web de administradores (solo el administrador general, middleware
 * 'admin.general'). Al dar de alta o editar a un administrador que no es el
 * general se eligen sus áreas (permisos). Cada cambio se registra en la
 * bitácora.
 */
class AdministradorController extends Controller
{
    /**
     * Recibe el servicio de bitácora y el que protege al último administrador
     * activo.
     */
    public function __construct(
        private RegistroModificacionService $modificaciones,
        private BajaPersonaService $bajas,
        private AdministradorActivoService $administradoresActivos,
        private DatosPersonalesService $datosPersonales,
        private DireccionService $direccion,
        private DatosLaboralesService $datosLaborales,
        private PermisoAreaService $permisos,
    ) {}

    /**
     * Muestra la lista de administradores.
     */
    public function index(Request $request)
    {
        $estado = FiltroEstado::valor($request->query('estado'));
        $administradores = FiltroEstado::aplicar(Administrador::with('usuario'), $estado)->get();

        return view('administradores.index', compact('administradores', 'estado'));
    }

    /**
     * Ficha del administrador: sus datos, su estado y su historial.
     */
    public function show(Administrador $administrador)
    {
        $administrador->load('usuario');

        return view('administradores.show', compact('administrador'));
    }

    /**
     * Muestra el formulario vacío para registrar un administrador.
     */
    public function create()
    {
        return view('administradores.form', [
            'administrador' => new Administrador,
            'areas' => PermisoAreaService::AREAS,
            // Al crear se proponen todas las áreas marcadas.
            'areasMarcadas' => array_keys(PermisoAreaService::AREAS),
        ]);
    }

    /**
     * Valida y crea en una transacción el Usuario (rol ADMINISTRADOR) y su fila
     * de administrador, y lo anota en la bitácora.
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
            'correo_electronico' => $this->datosPersonales->reglasCorreoUsuario(),
            ...$this->direccion->reglas(),
            'telefono' => $this->datosPersonales->reglaTelefonoObligatorio(),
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
        DB::transaction(function () use ($data, $request) {
            $usuario = Usuario::create([
                'nombre' => $data['nombre'],
                'apellido_paterno' => $data['apellido_paterno'],
                'apellido_materno' => ($data['apellido_materno'] ?? null) ?: 'SIN APELLIDO',
                'documento_identidad' => $data['documento_identidad'] ?? null,
                'correo_electronico' => $data['correo_electronico'] ?? null,
                ...$this->direccion->datosPersona($data),
                'telefono' => $data['telefono'] ?? null,
                'usuario_login' => $data['usuario_login'],
                'contrasena' => $data['contrasena'],
                'rol' => 'ADMINISTRADOR',
                'estado' => 'ACTIVO',
            ]);

            Administrador::create([
                'id_administrador' => $usuario->id_usuario,
                'nivel_acceso' => $data['nivel_acceso'] ?? 'TOTAL',
                'fecha_asignacion' => now()->toDateString(),
                'numero_empleado' => $data['numero_empleado'],
                'area' => $data['area'],
            ]);

            $this->permisos->guardarAreas($usuario->id_usuario, $data['areas'] ?? []);

            $this->modificaciones->registrar($request->user(), 'CREAR', 'Administrador', "Registró al administrador {$usuario->nombre} {$usuario->apellido}.", $usuario->id_usuario);
        });

        return redirect()->route('administradores.index')->with('exito', 'Administrador registrado correctamente.');
    }

    /**
     * Muestra el formulario de edición de un administrador.
     */
    public function edit(Administrador $administrador)
    {
        $administrador->load('usuario');

        return view('administradores.form', [
            'administrador' => $administrador,
            'areas' => PermisoAreaService::AREAS,
            'areasMarcadas' => $this->permisos->areasDe($administrador->id_administrador),
        ]);
    }

    /**
     * Guarda los cambios del administrador y, si no es el general, sus áreas.
     * Si se intenta pasar a INACTIVO al general, a uno mismo o al último
     * administrador activo, regresa al formulario con el error.
     */
    public function update(Request $request, Administrador $administrador)
    {
        // El CURP se recibe sin espacios y en mayúsculas.
        $this->datosPersonales->normalizarCurp($request);

        // Estado antes del cambio: pasar de ACTIVO a INACTIVO pide el motivo.
        $estadoAnterior = $administrador->usuario->estado;

        // Valida los datos recibidos; si algo falla, Laravel responde con los errores.
        $data = $request->validate([
            'nombre' => 'sometimes|string|max:100',
            'apellido_paterno' => 'sometimes|string|max:100',
            'apellido_materno' => 'nullable|string|max:100',
            'correo_electronico' => $this->datosPersonales->reglasCorreoUsuario($administrador->usuario),
            'curp' => $this->datosPersonales->reglasCurp(false, $administrador->id_administrador),
            ...$this->direccion->reglas(),
            'telefono' => $this->datosPersonales->reglaTelefonoObligatorio(),
            'usuario_login' => 'required|string|max:50|unique:usuario,usuario_login,'.$administrador->id_administrador.',id_usuario',
            'estado' => 'nullable|in:ACTIVO,INACTIVO',
            'nivel_acceso' => 'nullable|string|max:50',
            ...$this->datosLaborales->reglas('administrador', 'id_administrador', $administrador),
            ...$this->permisos->reglas(),
            ...$this->bajas->reglasMotivo($estadoAnterior, $request->input('estado')),
        ], $this->datosPersonales->mensajes() + $this->datosLaborales->mensajes() + $this->bajas->mensajes());

        // El CURP de administradores y directores se guarda en usuario.documento_identidad.
        $data = $this->datosPersonales->curpComoDocumento($data);

        // Si el apellido materno llega vacío se guarda 'SIN APELLIDO' (la columna es NOT NULL).
        if (array_key_exists('apellido_materno', $data)) {
            $data['apellido_materno'] = $data['apellido_materno'] ?: 'SIN APELLIDO';
        }

        // El formulario manda "areas_enviadas" para saber que se mostró el
        // checklist (si no se marca ninguna casilla, "areas" no llega).
        $cambiarAreas = ! $administrador->es_general && $request->boolean('areas_enviadas');

        // Todo va en una transacción para que la revisión del "último administrador
        // activo" y el cambio sean atómicos.
        $motivo = DB::transaction(function () use ($data, $administrador, $request, $cambiarAreas, $estadoAnterior) {
            if (($data['estado'] ?? null) === 'INACTIVO') {
                $motivo = $this->administradoresActivos->motivoParaNoDesactivar($administrador, $request->user());
                if ($motivo !== null) {
                    return $motivo;
                }
            }

            // Se separan los campos que van a la tabla usuario y los de la tabla administrador.
            $administrador->usuario->update(array_intersect_key($data, array_flip(['nombre', 'apellido_paterno', 'apellido_materno', 'correo_electronico', 'telefono', 'calle', 'numero', 'colonia', 'cve_mun', 'cp', 'referencia', 'usuario_login', 'documento_identidad', 'estado'])));
            $administrador->update(array_intersect_key($data, array_flip(['nivel_acceso', 'numero_empleado', 'area'])));

            if ($cambiarAreas) {
                $this->permisos->guardarAreas($administrador->id_administrador, $data['areas'] ?? []);
            }

            $this->modificaciones->registrar($request->user(), 'ACTUALIZAR', 'Administrador', "Actualizó los datos del administrador {$administrador->usuario->nombre} {$administrador->usuario->apellido}.", $administrador->id_administrador);
            $this->bajas->despuesDeCambiarEstado(Persona::desde($administrador), $estadoAnterior, $data['motivo_baja'] ?? null, $request->user());

            return null;
        });

        // Si había un motivo para no desactivarlo, no se guardó nada: se regresa al formulario.
        if ($motivo !== null) {
            return back()->with('error', $motivo)->withInput();
        }

        return redirect()->route('administradores.index')->with('exito', 'Administrador actualizado.');
    }

    /**
     * Asigna una nueva contraseña al administrador y lo anota en la bitácora.
     */
    public function restablecerContrasena(Request $request, Administrador $administrador)
    {
        $data = $request->validate([
            'contrasena' => 'required|string|min:6|confirmed',
        ]);

        $administrador->usuario->update(['contrasena' => $data['contrasena']]);

        $this->modificaciones->registrar($request->user(), 'ACTUALIZAR', 'Administrador', "Restableció la contraseña del administrador {$administrador->usuario->nombre} {$administrador->usuario->apellido}.", $administrador->id_administrador);

        return back()->with('exito', 'Contraseña de '.$administrador->usuario->nombre.' restablecida correctamente.');
    }
}
