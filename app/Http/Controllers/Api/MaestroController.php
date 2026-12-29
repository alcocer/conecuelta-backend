<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Maestro;
use App\Models\Usuario;
use App\Services\AccesoService;
use App\Services\BajaPersonaService;
use App\Services\DatosPersonalesService;
use App\Services\DireccionService;
use App\Services\DocumentoMaestroService;
use App\Support\FiltroEstado;
use App\Support\Persona;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * API JSON de maestros, incluidos sus documentos (INE, comprobantes, etc.),
 * que se guardan en el disco privado. El DIRECTOR gestiona los de su casa.
 */
class MaestroController extends Controller
{
    /**
     * Recibe por inyección de dependencias los servicios que usa el controlador.
     */
    public function __construct(
        private AccesoService $acceso,
        private DocumentoMaestroService $documentos,
        private DatosPersonalesService $datosPersonales,
        private DireccionService $direccion,
        private BajaPersonaService $bajas,
    ) {}

    /**
     * Lista los maestros que el rol puede ver (el DIRECTOR y el ALUMNO los de su
     * casa, el MAESTRO solo a sí mismo); filtro opcional por id_casa_cultura.
     */
    public function index(Request $request)
    {
        $query = $this->acceso->filtrarMaestrosPorRol(Maestro::with(['usuario', 'casaCultura']), $request->user());

        if ($request->filled('id_casa_cultura')) {
            $query->where('id_casa_cultura', $request->id_casa_cultura);
        }

        // ?estado=activos (por defecto), inactivos o todos.
        return FiltroEstado::aplicar($query, FiltroEstado::valor($request->query('estado')))->get();
    }

    /**
     * Devuelve un maestro con su usuario y su casa de cultura, si el rol puede verlo.
     */
    public function show(Request $request, Maestro $maestro)
    {
        if (! $this->acceso->puedeVerMaestro($request->user(), $maestro)) {
            return response()->json(['message' => 'No tiene permisos sobre este maestro.'], 403);
        }

        return $maestro->load(['usuario', 'casaCultura']);
    }

    /**
     * Crea en una transacción el Usuario (rol MAESTRO) y su fila de maestro, y
     * después guarda los documentos subidos y sus rutas. Responde 201.
     */
    public function store(Request $request)
    {
        // El CURP se recibe sin espacios y en mayúsculas.
        $this->datosPersonales->normalizarCurp($request);

        $data = $request->validate(array_merge([
            // datos de usuario
            'nombre' => 'required|string|max:100',
            'apellido_paterno' => 'required|string|max:100',
            'apellido_materno' => 'nullable|string|max:100',
            'fecha_nacimiento' => 'nullable|date',
            'genero' => 'nullable|in:MASCULINO,FEMENINO,OTRO,PREFIERO NO DECIRLO',
            ...$this->direccion->reglas(),
            'telefono' => $this->datosPersonales->reglaTelefonoObligatorio(),
            'correo_electronico' => $this->datosPersonales->reglasCorreoUsuario(),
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
            'curp' => $this->datosPersonales->reglasCurp(false),
            'ine_numero' => 'nullable|string|max:20',
            'semblanza' => 'nullable|string',
        ], $this->documentos->reglasValidacion()), $this->datosPersonales->mensajes());

        // Un director solo puede registrar maestros en su casa.
        if (! $this->acceso->puedeAccederCasa($request->user(), $data['id_casa_cultura'])) {
            return response()->json(['message' => 'No puede registrar maestros para una casa de cultura que no dirige.'], 403);
        }

        // Primero se crea el usuario y luego su perfil de maestro con el mismo id.
        $maestro = DB::transaction(function () use ($data) {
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

            return Maestro::create(array_merge(
                array_intersect_key($data, array_flip([
                    'id_casa_cultura', 'numero_empleado', 'numero_contrato', 'especialidad_artistica', 'formacion_academica', 'tipo_contrato',
                    'fecha_contratacion', 'horas_asignadas', 'curp', 'ine_numero', 'semblanza',
                ])),
                ['id_maestro' => $usuario->id_usuario]
            ));
        });

        // Los documentos se guardan cuando ya existe el id del maestro (se usa como carpeta).
        $rutas = $this->documentos->guardar($request, $maestro->id_maestro);

        if ($rutas) {
            $maestro->update($rutas);
        }

        return response()->json($maestro->load(['usuario', 'casaCultura']), 201);
    }

    /**
     * Actualiza los datos del usuario y del maestro; reemplaza los documentos que
     * se envíen (borrando los anteriores). No permite moverlo a otra casa que el
     * usuario no dirija.
     */
    public function update(Request $request, Maestro $maestro)
    {
        // Solo se puede editar a un maestro de una casa a la que se tiene acceso.
        if (! $this->acceso->puedeAccederCasa($request->user(), $maestro->id_casa_cultura)) {
            return response()->json(['message' => 'No tiene permisos sobre este maestro.'], 403);
        }

        // El CURP se recibe sin espacios y en mayúsculas.
        $this->datosPersonales->normalizarCurp($request);

        // Valida los datos recibidos; si algo falla, Laravel responde con los errores.
        $data = $request->validate(array_merge([
            'nombre' => 'sometimes|string|max:100',
            'apellido_paterno' => 'sometimes|string|max:100',
            'apellido_materno' => 'nullable|string|max:100',
            ...$this->direccion->reglas(),
            'telefono' => $this->datosPersonales->reglaTelefonoObligatorio($maestro->usuario, edicionParcial: true),
            'correo_electronico' => $this->datosPersonales->reglasCorreoUsuario($maestro->usuario),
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
            'curp' => $this->datosPersonales->reglasCurp(false, $maestro->id_maestro),
            'ine_numero' => 'nullable|string|max:20',
            'semblanza' => 'nullable|string',
        ], $this->documentos->reglasValidacion(),
            // Al pasar de ACTIVO a INACTIVO el motivo es obligatorio.
            $this->bajas->reglasMotivo($maestro->usuario->estado, $request->input('estado'))),
            $this->datosPersonales->mensajes() + $this->bajas->mensajes());
        $estadoAnterior = $maestro->usuario->estado;

        // Si el apellido materno llega vacío se guarda 'SIN APELLIDO' (la columna es NOT NULL).
        if (array_key_exists('apellido_materno', $data)) {
            $data['apellido_materno'] = $data['apellido_materno'] ?: 'SIN APELLIDO';
        }

        // Si se cambia de casa, la nueva también tiene que ser del usuario.
        if (isset($data['id_casa_cultura']) && ! $this->acceso->puedeAccederCasa($request->user(), $data['id_casa_cultura'])) {
            return response()->json(['message' => 'No puede mover al maestro a una casa de cultura que no dirige.'], 403);
        }

        // Guarda los documentos nuevos (borrando los anteriores) y los quita de $data
        // para no guardar el archivo subido como si fuera texto.
        $rutas = $this->documentos->reemplazar($request, $maestro);
        $data = array_diff_key($data, array_flip(DocumentoMaestroService::CAMPOS));

        // Se actualizan en una transacción la tabla usuario y la tabla maestro.
        DB::transaction(function () use ($data, $rutas, $maestro, $request, $estadoAnterior) {
            $maestro->usuario->update(array_intersect_key($data, array_flip([
                'nombre', 'apellido_paterno', 'apellido_materno', 'calle', 'numero', 'colonia', 'cve_mun', 'cp', 'referencia', 'telefono', 'correo_electronico', 'usuario_login', 'estado',
            ])));

            $maestro->update(array_merge(
                array_intersect_key($data, array_flip([
                    'id_casa_cultura', 'numero_empleado', 'numero_contrato', 'especialidad_artistica', 'formacion_academica', 'tipo_contrato',
                    'fecha_contratacion', 'horas_asignadas', 'curp', 'ine_numero', 'semblanza',
                ])),
                $rutas
            ));

            // Una baja guarda fecha y motivo, cierra el acceso y se anota; una reactivación se anota.
            $this->bajas->despuesDeCambiarEstado(Persona::desde($maestro), $estadoAnterior, $data['motivo_baja'] ?? null, $request->user());
        });

        return $maestro->load(['usuario', 'casaCultura']);
    }

    /**
     * Asigna una nueva contraseña al usuario (se guarda cifrada por el cast
     * 'hashed' del modelo Usuario) y responde con un mensaje de confirmación.
     */
    public function restablecerContrasena(Request $request, Maestro $maestro)
    {
        // Un director solo puede restablecer la contraseña de maestros de su casa.
        if (! $this->acceso->puedeAccederCasa($request->user(), $maestro->id_casa_cultura)) {
            return response()->json(['message' => 'No tiene permisos sobre este maestro.'], 403);
        }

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
        // También las cartas compromiso anteriores (solo consulta).
        if (! in_array($campo, DocumentoMaestroService::camposDescargables(), true)) {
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
