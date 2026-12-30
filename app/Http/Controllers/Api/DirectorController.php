<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CasaCultura;
use App\Models\Director;
use App\Models\Usuario;
use App\Services\AsignacionDirectorService;
use App\Services\BajaPersonaService;
use App\Services\DatosLaboralesService;
use App\Services\DatosPersonalesService;
use App\Services\DireccionService;
use App\Support\FiltroEstado;
use App\Support\Persona;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * API JSON de directores (solo ADMINISTRADOR). Garantiza que cada casa de
 * cultura tenga como máximo un director activo y mantiene casa_cultura.id_director
 * sincronizado al asignar o cambiar de casa.
 */
class DirectorController extends Controller
{
    /**
     * Recibe el servicio que valida y asigna la casa de cultura del director.
     */
    public function __construct(
        private AsignacionDirectorService $asignacion,
        private DatosPersonalesService $datosPersonales,
        private DireccionService $direccion,
        private DatosLaboralesService $datosLaborales,
        private BajaPersonaService $bajas,
    ) {}

    /**
     * Lista los directores con su usuario y su casa de cultura.
     */
    public function index(Request $request)
    {
        // ?estado=activos (por defecto), inactivos o todos.
        return FiltroEstado::aplicar(Director::with(['usuario', 'casaCultura']), FiltroEstado::valor($request->query('estado')))->get();
    }

    /**
     * Devuelve un director con su usuario y su casa de cultura.
     */
    public function show(Director $director)
    {
        return $director->load(['usuario', 'casaCultura']);
    }

    /**
     * Crea el Usuario (rol DIRECTOR) y su fila de director en una transacción,
     * después de comprobar que la casa no tenga ya otro director activo, y lo deja
     * como director de esa casa. Responde 201.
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
            'telefono' => $this->datosPersonales->reglaTelefonoObligatorio(),
            'correo_electronico' => $this->datosPersonales->reglasCorreoUsuario(),
            'usuario_login' => 'required|string|max:50|unique:usuario,usuario_login',
            'contrasena' => 'required|string|min:6',
            'id_casa_cultura' => 'required|exists:casa_cultura,id_casa_cultura',
            'fecha_inicio_cargo' => 'nullable|date',
            'numero_nombramiento' => 'nullable|string|max:50',
            ...$this->datosLaborales->reglas('director', 'id_director'),
        ], $this->datosPersonales->mensajes() + $this->datosLaborales->mensajes());

        // El CURP de administradores y directores se guarda en usuario.documento_identidad.
        $data = $this->datosPersonales->curpComoDocumento($data);

        $director = DB::transaction(function () use ($data) {
            // Bloquea la casa y rechaza el alta si ya tiene otro director activo.
            $this->asignacion->exigirCasaSinOtroDirectorActivo((int) $data['id_casa_cultura']);

            // Primero se crea el usuario y luego su perfil de director con el mismo id.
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
                'rol' => 'DIRECTOR',
                'estado' => 'ACTIVO',
            ]);

            $director = Director::create([
                'id_director' => $usuario->id_usuario,
                'id_casa_cultura' => $data['id_casa_cultura'],
                'fecha_inicio_cargo' => $data['fecha_inicio_cargo'] ?? now()->toDateString(),
                'numero_nombramiento' => $data['numero_nombramiento'] ?? null,
                'numero_empleado' => $data['numero_empleado'],
                'area' => $data['area'],
            ]);

            // La casa queda apuntando a su nuevo director.
            CasaCultura::where('id_casa_cultura', $data['id_casa_cultura'])
                ->update(['id_director' => $usuario->id_usuario]);

            return $director;
        });

        return response()->json($director->load(['usuario', 'casaCultura']), 201);
    }

    /**
     * Actualiza los datos del director. Si va a quedar activo, verifica que la
     * casa destino no tenga otro director activo; al cambiarlo de casa, libera
     * la casa anterior (id_director = NULL).
     */
    public function update(Request $request, Director $director)
    {
        // El CURP se recibe sin espacios y en mayúsculas.
        $this->datosPersonales->normalizarCurp($request);

        // Valida los datos recibidos; si algo falla, Laravel responde con los errores.
        $data = $request->validate([
            'nombre' => 'sometimes|string|max:100',
            'apellido_paterno' => 'sometimes|string|max:100',
            'apellido_materno' => 'nullable|string|max:100',
            ...$this->direccion->reglas(),
            'telefono' => $this->datosPersonales->reglaTelefonoObligatorio($director->usuario, edicionParcial: true),
            'correo_electronico' => $this->datosPersonales->reglasCorreoUsuario($director->usuario),
            'curp' => $this->datosPersonales->reglasCurp(false, $director->id_director),
            'usuario_login' => 'sometimes|required|string|max:50|unique:usuario,usuario_login,'.$director->id_director.',id_usuario',
            'estado' => 'nullable|in:ACTIVO,INACTIVO',
            'id_casa_cultura' => 'sometimes|exists:casa_cultura,id_casa_cultura',
            'fecha_fin_cargo' => Director::reglaFinDeCargo($request, $director),
            'numero_nombramiento' => 'nullable|string|max:50',
            ...$this->datosLaborales->reglas('director', 'id_director', $director),
            // Al pasar de ACTIVO a INACTIVO el motivo es obligatorio.
            ...$this->bajas->reglasMotivo($director->usuario->estado, $request->input('estado')),
        ], $this->datosPersonales->mensajes() + $this->datosLaborales->mensajes() + $this->bajas->mensajes() + Director::MENSAJES_CARGO);
        $estadoAnterior = $director->usuario->estado;

        // El CURP de administradores y directores se guarda en usuario.documento_identidad.
        $data = $this->datosPersonales->curpComoDocumento($data);

        // Si el apellido materno llega vacío se guarda 'SIN APELLIDO' (la columna es NOT NULL).
        if (array_key_exists('apellido_materno', $data)) {
            $data['apellido_materno'] = $data['apellido_materno'] ?: 'SIN APELLIDO';
        }

        DB::transaction(function () use ($data, $director, $request, $estadoAnterior) {
            // Valores con los que quedará el director después del cambio.
            $idCasaAnterior = (int) $director->id_casa_cultura;
            $idCasaNueva = (int) ($data['id_casa_cultura'] ?? $idCasaAnterior);
            $estado = ($data['estado'] ?? null) ?: $director->usuario->estado;
            $fechaFinCargo = array_key_exists('fecha_fin_cargo', $data) ? $data['fecha_fin_cargo'] : $director->fecha_fin_cargo;

            // Si seguirá activo, la casa destino no puede tener otro director activo.
            if ($this->asignacion->quedaraActivo($estado, $fechaFinCargo)) {
                $this->asignacion->exigirCasaSinOtroDirectorActivo($idCasaNueva, $director->id_director);
            }

            // Se separan los campos que van a la tabla usuario y los de la tabla director.
            $director->usuario->update(array_intersect_key($data, array_flip([
                'nombre', 'apellido_paterno', 'apellido_materno', 'calle', 'numero', 'colonia', 'cve_mun', 'cp', 'referencia', 'telefono', 'correo_electronico', 'usuario_login', 'documento_identidad', 'estado',
            ])));

            $director->update(array_intersect_key($data, array_flip([
                'id_casa_cultura', 'fecha_fin_cargo', 'numero_nombramiento', 'numero_empleado', 'area',
            ])));

            // Actualiza casa_cultura.id_director y libera la casa anterior si cambió.
            if (isset($data['id_casa_cultura'])) {
                $this->asignacion->asignarCasa($director, $idCasaAnterior);
            }

            // Una baja guarda fecha y motivo, cierra el acceso y se anota; una reactivación se anota.
            $this->bajas->despuesDeCambiarEstado(Persona::desde($director), $estadoAnterior, $data['motivo_baja'] ?? null, $request->user());
        });

        return $director->load(['usuario', 'casaCultura']);
    }

    /**
     * Asigna una nueva contraseña al usuario (se guarda cifrada por el cast
     * 'hashed' del modelo Usuario) y responde con un mensaje de confirmación.
     */
    public function restablecerContrasena(Request $request, Director $director)
    {
        $data = $request->validate([
            'contrasena' => 'required|string|min:6|confirmed',
        ]);

        $director->usuario->update(['contrasena' => $data['contrasena']]);

        return response()->json(['message' => 'Contraseña restablecida correctamente.']);
    }
}
