<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\CasaCultura;
use App\Models\Director;
use App\Models\Usuario;
use App\Services\AsignacionDirectorService;
use App\Services\BajaPersonaService;
use App\Services\DatosLaboralesService;
use App\Services\DatosPersonalesService;
use App\Services\DireccionService;
use App\Services\RegistroModificacionService;
use App\Support\FiltroEstado;
use App\Support\Persona;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Panel web de directores (solo ADMINISTRADOR). Garantiza que cada casa de
 * cultura tenga como máximo un director activo y anota los cambios en la bitácora.
 */
class DirectorController extends Controller
{
    /**
     * Recibe el servicio de bitácora y el que valida y asigna la casa de
     * cultura del director.
     */
    public function __construct(
        private RegistroModificacionService $modificaciones,
        private BajaPersonaService $bajas,
        private AsignacionDirectorService $asignacion,
        private DatosPersonalesService $datosPersonales,
        private DireccionService $direccion,
        private DatosLaboralesService $datosLaborales,
    ) {}

    /**
     * Muestra la lista de directores con su casa de cultura.
     */
    public function index(Request $request)
    {
        $estado = FiltroEstado::valor($request->query('estado'));
        $directores = FiltroEstado::aplicar(Director::with(['usuario', 'casaCultura']), $estado)->get();

        return view('directores.index', compact('directores', 'estado'));
    }

    /**
     * Ficha del director: sus datos, su casa, su estado y su historial.
     */
    public function show(Director $director)
    {
        $director->load(['usuario', 'casaCultura']);

        return view('directores.show', compact('director'));
    }

    /**
     * Muestra el formulario vacío de director con las casas de cultura.
     */
    public function create()
    {
        $casas = CasaCultura::orderBy('nombre')->get();

        return view('directores.form', ['director' => new Director, 'casas' => $casas]);
    }

    /**
     * Comprueba que la casa no tenga otro director activo y crea en una
     * transacción el Usuario (rol DIRECTOR) y su fila de director; lo deja como
     * director de la casa y lo anota en la bitácora.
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
            'id_casa_cultura' => 'required|exists:casa_cultura,id_casa_cultura',
            'fecha_inicio_cargo' => 'nullable|date',
            'numero_nombramiento' => 'nullable|string|max:50',
            ...$this->datosLaborales->reglas('director', 'id_director'),
        ], $this->datosPersonales->mensajes() + $this->datosLaborales->mensajes());

        // El CURP de administradores y directores se guarda en usuario.documento_identidad.
        $data = $this->datosPersonales->curpComoDocumento($data);

        DB::transaction(function () use ($data, $request) {
            // Bloquea la casa y rechaza el alta si ya tiene otro director activo.
            $this->asignacion->exigirCasaSinOtroDirectorActivo((int) $data['id_casa_cultura']);

            // Primero se crea el usuario y luego su perfil de director con el mismo id.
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
                'rol' => 'DIRECTOR',
                'estado' => 'ACTIVO',
            ]);

            Director::create([
                'id_director' => $usuario->id_usuario,
                'id_casa_cultura' => $data['id_casa_cultura'],
                'fecha_inicio_cargo' => $data['fecha_inicio_cargo'] ?? now()->toDateString(),
                'numero_nombramiento' => $data['numero_nombramiento'] ?? null,
                'numero_empleado' => $data['numero_empleado'],
                'area' => $data['area'],
            ]);

            // La casa queda apuntando a su nuevo director.
            $casa = CasaCultura::where('id_casa_cultura', $data['id_casa_cultura'])->first();
            $casa?->update(['id_director' => $usuario->id_usuario]);

            $this->modificaciones->registrar($request->user(), 'CREAR', 'Director', "Registró al director {$usuario->nombre} {$usuario->apellido}".($casa ? " en la casa de cultura {$casa->nombre}" : '').'.', $usuario->id_usuario);
        });

        return redirect()->route('directores.index')->with('exito', 'Director registrado correctamente.');
    }

    /**
     * Muestra el formulario de edición del director.
     */
    public function edit(Director $director)
    {
        $casas = CasaCultura::orderBy('nombre')->get();
        $director->load('usuario');

        return view('directores.form', compact('director', 'casas'));
    }

    /**
     * Guarda los cambios. Si el director va a quedar activo, verifica que la casa
     * destino no tenga otro director activo; al cambiarlo de casa libera la
     * anterior. Lo anota en la bitácora.
     */
    public function update(Request $request, Director $director)
    {
        // El CURP se recibe sin espacios y en mayúsculas.
        $this->datosPersonales->normalizarCurp($request);

        // Estado antes del cambio: pasar de ACTIVO a INACTIVO pide el motivo.
        $estadoAnterior = $director->usuario->estado;

        // Valida los datos recibidos; si algo falla, Laravel responde con los errores.
        $data = $request->validate([
            'nombre' => 'sometimes|string|max:100',
            'apellido_paterno' => 'sometimes|string|max:100',
            'apellido_materno' => 'nullable|string|max:100',
            'correo_electronico' => $this->datosPersonales->reglasCorreoUsuario($director->usuario),
            'curp' => $this->datosPersonales->reglasCurp(false, $director->id_director),
            ...$this->direccion->reglas(),
            'telefono' => $this->datosPersonales->reglaTelefonoObligatorio(),
            'usuario_login' => 'required|string|max:50|unique:usuario,usuario_login,'.$director->id_director.',id_usuario',
            'estado' => 'nullable|in:ACTIVO,INACTIVO',
            'id_casa_cultura' => 'sometimes|exists:casa_cultura,id_casa_cultura',
            'fecha_fin_cargo' => Director::reglaFinDeCargo($request, $director),
            'numero_nombramiento' => 'nullable|string|max:50',
            ...$this->datosLaborales->reglas('director', 'id_director', $director),
            ...$this->bajas->reglasMotivo($estadoAnterior, $request->input('estado')),
        ], $this->datosPersonales->mensajes() + $this->datosLaborales->mensajes() + $this->bajas->mensajes() + Director::MENSAJES_CARGO);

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
            $director->usuario->update(array_intersect_key($data, array_flip(['nombre', 'apellido_paterno', 'apellido_materno', 'correo_electronico', 'telefono', 'calle', 'numero', 'colonia', 'cve_mun', 'cp', 'referencia', 'usuario_login', 'documento_identidad', 'estado'])));
            $director->update(array_intersect_key($data, array_flip(['id_casa_cultura', 'fecha_fin_cargo', 'numero_nombramiento', 'numero_empleado', 'area'])));

            // Actualiza casa_cultura.id_director y libera la casa anterior si cambió.
            if (isset($data['id_casa_cultura'])) {
                $this->asignacion->asignarCasa($director, $idCasaAnterior);
            }

            $this->modificaciones->registrar($request->user(), 'ACTUALIZAR', 'Director', "Actualizó los datos del director {$director->usuario->nombre} {$director->usuario->apellido}.", $director->id_director);
            $this->bajas->despuesDeCambiarEstado(Persona::desde($director), $estadoAnterior, $data['motivo_baja'] ?? null, $request->user());
        });

        return redirect()->route('directores.index')->with('exito', 'Director actualizado.');
    }

    /**
     * Asigna una nueva contraseña al director y lo anota en la bitácora.
     */
    public function restablecerContrasena(Request $request, Director $director)
    {
        $data = $request->validate([
            'contrasena' => 'required|string|min:6|confirmed',
        ]);

        $director->usuario->update(['contrasena' => $data['contrasena']]);

        $this->modificaciones->registrar($request->user(), 'ACTUALIZAR', 'Director', "Restableció la contraseña del director {$director->usuario->nombre} {$director->usuario->apellido}.", $director->id_director);

        return back()->with('exito', 'Contraseña de '.$director->usuario->nombre.' restablecida correctamente.');
    }
}
