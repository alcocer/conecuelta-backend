<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\CasaCultura;
use App\Services\AccesoService;
use App\Services\DireccionService;
use App\Services\RegistroModificacionService;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/**
 * Panel web de casas de cultura. El ADMINISTRADOR las crea y elimina; el
 * DIRECTOR solo puede editar la suya. El logotipo se guarda en el disco privado.
 */
class CasaCulturaController extends Controller
{
    /**
     * Recibe el servicio de alcance por rol y el que registra los cambios
     * en la bitácora (historial de modificaciones).
     */
    public function __construct(
        private AccesoService $acceso,
        private RegistroModificacionService $modificaciones,
        private DireccionService $direccion,
    ) {}

    /**
     * Muestra la lista de casas de cultura con su director: el administrador ve
     * todas; los demás roles solo la casa a la que pertenecen.
     */
    public function index(Request $request)
    {
        $casas = $this->acceso->filtrarCasasPorRol(CasaCultura::with('director.usuario'), $request->user())->orderBy('nombre')->get();

        return view('casas.index', compact('casas'));
    }

    /**
     * Muestra la ficha de una casa de cultura con su director y sus cursos, solo
     * si el usuario pertenece a esa casa (o es administrador).
     */
    public function show(Request $request, CasaCultura $casaCultura)
    {
        $this->autorizarConsulta($request, $casaCultura);

        $casaCultura->load('director.usuario');
        $cursos = \App\Models\Curso::where('id_casa_cultura', $casaCultura->id_casa_cultura)->get();

        return view('casas.show', compact('casaCultura', 'cursos'));
    }

    /**
     * Muestra el formulario vacío de casa de cultura.
     */
    public function create()
    {
        return view('casas.form', ['casaCultura' => new CasaCultura]);
    }

    /**
     * Valida y crea la casa, guarda su logotipo si se subió y lo anota en la bitácora.
     */
    public function store(Request $request)
    {
        // Valida los datos recibidos; si algo falla, Laravel responde con los errores.
        $data = $request->validate([
            'nombre' => 'required|string|max:150',
            'localidad' => 'nullable|string|max:100',
            ...$this->direccion->reglas('codigo_postal'),
            'telefono' => 'nullable|digits:10',
            'redes_sociales' => 'nullable|string|max:255',
            'correo' => 'nullable|email|max:150',
            'fecha_alta' => 'nullable|date',
            'logotipo' => 'nullable|image|max:5120',
        ]);

        // El logotipo se separa de los datos porque se guarda como archivo.
        $logotipo = $data['logotipo'] ?? null;
        unset($data['logotipo']);

        $casaCultura = CasaCultura::create($data);

        // Se guarda en el disco privado, en una carpeta con el id de la casa.
        if ($logotipo) {
            $casaCultura->update(['logotipo' => $logotipo->store('casas/'.$casaCultura->id_casa_cultura, 'local')]);
        }

        $this->modificaciones->registrar($request->user(), 'CREAR', 'CasaCultura', "Registró la casa de cultura {$casaCultura->nombre}.");

        return redirect()->route('casas.index')->with('exito', 'Casa de cultura creada correctamente.');
    }

    /**
     * Muestra el formulario de edición, solo si el usuario puede acceder a esa casa.
     */
    public function edit(Request $request, CasaCultura $casaCultura)
    {
        if (! $this->acceso->puedeAccederCasa($request->user(), $casaCultura->id_casa_cultura)) {
            abort(403, 'No tiene permisos sobre esta casa de cultura.');
        }

        return view('casas.form', compact('casaCultura'));
    }

    /**
     * Guarda los cambios de la casa, reemplaza el logotipo si se subió otro y lo anota en la bitácora.
     */
    public function update(Request $request, CasaCultura $casaCultura)
    {
        // Un director solo puede editar su propia casa.
        if (! $this->acceso->puedeAccederCasa($request->user(), $casaCultura->id_casa_cultura)) {
            abort(403, 'No tiene permisos sobre esta casa de cultura.');
        }

        // Valida los datos recibidos; si algo falla, Laravel responde con los errores.
        $data = $request->validate([
            'nombre' => 'required|string|max:150',
            'localidad' => 'nullable|string|max:100',
            ...$this->direccion->reglas('codigo_postal'),
            'telefono' => 'nullable|digits:10',
            'redes_sociales' => 'nullable|string|max:255',
            'correo' => 'nullable|email|max:150',
            'fecha_alta' => 'nullable|date',
            'logotipo' => 'nullable|image|max:5120',
        ]);

        // El logotipo se separa de los datos porque se guarda como archivo.
        $logotipo = $data['logotipo'] ?? null;
        unset($data['logotipo']);

        $casaCultura->update($data);

        // Si se subió un logotipo nuevo, se borra el anterior y se guarda el nuevo.
        if ($logotipo) {
            if ($casaCultura->logotipo) {
                Storage::disk('local')->delete($casaCultura->logotipo);
            }

            $casaCultura->update(['logotipo' => $logotipo->store('casas/'.$casaCultura->id_casa_cultura, 'local')]);
        }

        $this->modificaciones->registrar($request->user(), 'ACTUALIZAR', 'CasaCultura', "Actualizó la casa de cultura {$casaCultura->nombre}.");

        return redirect()->route('casas.index')->with('exito', 'Casa de cultura actualizada.');
    }

    /**
     * Reemplaza solo el logotipo de la casa (borra el anterior del disco).
     */
    public function subirLogotipo(Request $request, CasaCultura $casaCultura)
    {
        if (! $this->acceso->puedeAccederCasa($request->user(), $casaCultura->id_casa_cultura)) {
            abort(403, 'No tiene permisos sobre esta casa de cultura.');
        }

        $request->validate([
            'logotipo' => 'required|image|max:5120',
        ]);

        if ($casaCultura->logotipo) {
            Storage::disk('local')->delete($casaCultura->logotipo);
        }

        $casaCultura->update(['logotipo' => $request->file('logotipo')->store('casas/'.$casaCultura->id_casa_cultura, 'local')]);

        return back()->with('exito', 'Logotipo actualizado correctamente.');
    }

    /**
     * Sirve el logotipo de la casa desde el disco privado, o 404 si no tiene.
     */
    public function logotipo(Request $request, CasaCultura $casaCultura)
    {
        $this->autorizarConsulta($request, $casaCultura);

        if (! $casaCultura->logotipo || ! Storage::disk('local')->exists($casaCultura->logotipo)) {
            abort(404, 'Esta casa de cultura no tiene logotipo cargado.');
        }

        return Storage::disk('local')->response($casaCultura->logotipo);
    }

    /**
     * Elimina la casa de cultura. Si tiene cursos, maestros o director asignado
     * explica cuál lo impide; si no, la borra y lo anota en la bitácora.
     */
    public function destroy(Request $request, CasaCultura $casaCultura)
    {
        if ($motivo = $this->motivoNoEliminable($casaCultura)) {
            return back()->with('error', 'No se puede eliminar: '.$motivo);
        }

        $nombre = $casaCultura->nombre;

        try {
            $casaCultura->delete();
        } catch (QueryException $e) {
            return back()->with('error', 'No se puede eliminar: tiene registros asociados.');
        }

        $this->modificaciones->registrar($request->user(), 'ELIMINAR', 'CasaCultura', "Eliminó la casa de cultura {$nombre}.");

        return redirect()->route('casas.index')->with('exito', 'Casa de cultura eliminada.');
    }

    /**
     * Responde 403 si la casa no es la del usuario (el administrador ve todas).
     */
    private function autorizarConsulta(Request $request, CasaCultura $casaCultura): void
    {
        if (! $this->acceso->puedeVerCasa($request->user(), $casaCultura->id_casa_cultura)) {
            abort(403, 'No tiene permisos sobre esta casa de cultura.');
        }
    }

    /**
     * Revisa las 3 tablas que pueden bloquear el borrado (RESTRICT en la BD)
     * y arma un mensaje preciso, en vez de adivinar cuál fue.
     */
    private function motivoNoEliminable(CasaCultura $casaCultura): ?string
    {
        $bloqueos = [];

        // Cursos de la casa.
        $cursos = \App\Models\Curso::where('id_casa_cultura', $casaCultura->id_casa_cultura)->count();
        if ($cursos > 0) {
            $bloqueos[] = "tiene {$cursos} curso(s) asociado(s)";
        }

        // Maestros asignados a la casa.
        $maestros = \App\Models\Maestro::where('id_casa_cultura', $casaCultura->id_casa_cultura)->count();
        if ($maestros > 0) {
            $bloqueos[] = "tiene {$maestros} maestro(s) asociado(s)";
        }

        // Director asignado a la casa.
        $director = \App\Models\Director::where('id_casa_cultura', $casaCultura->id_casa_cultura)->first();
        if ($director) {
            $director->loadMissing('usuario');
            $nombreDirector = $director->usuario ? $director->usuario->nombre.' '.$director->usuario->apellido : "id {$director->id_director}";
            $bloqueos[] = "tiene al director {$nombreDirector} asignado";
        }

        // Sin bloqueos, la casa se puede eliminar.
        if (empty($bloqueos)) {
            return null;
        }

        return ucfirst(implode('; ', $bloqueos)).'. Reasigne o elimine esos registros primero.';
    }
}
