<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\CasaCultura;
use App\Services\AccesoService;
use App\Services\RegistroModificacionService;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class CasaCulturaController extends Controller
{
    public function __construct(
        private AccesoService $acceso,
        private RegistroModificacionService $modificaciones,
    ) {}

    public function index()
    {
        $casas = CasaCultura::with('director.usuario')->orderBy('nombre')->get();

        return view('casas.index', compact('casas'));
    }

    public function show(CasaCultura $casaCultura)
    {
        $casaCultura->load('director.usuario');
        $cursos = \App\Models\Curso::where('id_casa_cultura', $casaCultura->id_casa_cultura)->get();

        return view('casas.show', compact('casaCultura', 'cursos'));
    }

    public function create()
    {
        return view('casas.form', ['casaCultura' => new CasaCultura]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'nombre' => 'required|string|max:150',
            'municipio' => 'nullable|string|max:100',
            'localidad' => 'nullable|string|max:100',
            'direccion' => 'nullable|string|max:255',
            'codigo_postal' => 'nullable|string|max:10',
            'telefono' => 'nullable|string|max:20',
            'redes_sociales' => 'nullable|string|max:255',
            'correo' => 'nullable|email|max:150',
            'fecha_alta' => 'nullable|date',
            'logotipo' => 'nullable|image|max:5120',
        ]);

        $logotipo = $data['logotipo'] ?? null;
        unset($data['logotipo']);

        $casaCultura = CasaCultura::create($data);

        if ($logotipo) {
            $casaCultura->update(['logotipo' => $logotipo->store('casas/'.$casaCultura->id_casa_cultura, 'local')]);
        }

        $this->modificaciones->registrar($request->user(), 'CREAR', 'CasaCultura', "Registró la casa de cultura {$casaCultura->nombre}.");

        return redirect()->route('casas.index')->with('exito', 'Casa de cultura creada correctamente.');
    }

    public function edit(Request $request, CasaCultura $casaCultura)
    {
        if (! $this->acceso->puedeAccederCasa($request->user(), $casaCultura->id_casa_cultura)) {
            abort(403, 'No tiene permisos sobre esta casa de cultura.');
        }

        return view('casas.form', compact('casaCultura'));
    }

    public function update(Request $request, CasaCultura $casaCultura)
    {
        if (! $this->acceso->puedeAccederCasa($request->user(), $casaCultura->id_casa_cultura)) {
            abort(403, 'No tiene permisos sobre esta casa de cultura.');
        }

        $data = $request->validate([
            'nombre' => 'required|string|max:150',
            'municipio' => 'nullable|string|max:100',
            'localidad' => 'nullable|string|max:100',
            'direccion' => 'nullable|string|max:255',
            'codigo_postal' => 'nullable|string|max:10',
            'telefono' => 'nullable|string|max:20',
            'redes_sociales' => 'nullable|string|max:255',
            'correo' => 'nullable|email|max:150',
            'fecha_alta' => 'nullable|date',
            'logotipo' => 'nullable|image|max:5120',
        ]);

        $logotipo = $data['logotipo'] ?? null;
        unset($data['logotipo']);

        $casaCultura->update($data);

        if ($logotipo) {
            if ($casaCultura->logotipo) {
                Storage::disk('local')->delete($casaCultura->logotipo);
            }

            $casaCultura->update(['logotipo' => $logotipo->store('casas/'.$casaCultura->id_casa_cultura, 'local')]);
        }

        $this->modificaciones->registrar($request->user(), 'ACTUALIZAR', 'CasaCultura', "Actualizó la casa de cultura {$casaCultura->nombre}.");

        return redirect()->route('casas.index')->with('exito', 'Casa de cultura actualizada.');
    }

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

    public function logotipo(CasaCultura $casaCultura)
    {
        if (! $casaCultura->logotipo || ! Storage::disk('local')->exists($casaCultura->logotipo)) {
            abort(404, 'Esta casa de cultura no tiene logotipo cargado.');
        }

        return Storage::disk('local')->response($casaCultura->logotipo);
    }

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
     * Revisa las 3 tablas que pueden bloquear el borrado (RESTRICT en la BD)
     * y arma un mensaje preciso, en vez de adivinar cuál fue.
     */
    private function motivoNoEliminable(CasaCultura $casaCultura): ?string
    {
        $bloqueos = [];

        $cursos = \App\Models\Curso::where('id_casa_cultura', $casaCultura->id_casa_cultura)->count();
        if ($cursos > 0) {
            $bloqueos[] = "tiene {$cursos} curso(s) asociado(s)";
        }

        $maestros = \App\Models\Maestro::where('id_casa_cultura', $casaCultura->id_casa_cultura)->count();
        if ($maestros > 0) {
            $bloqueos[] = "tiene {$maestros} maestro(s) asociado(s)";
        }

        $director = \App\Models\Director::where('id_casa_cultura', $casaCultura->id_casa_cultura)->first();
        if ($director) {
            $director->loadMissing('usuario');
            $nombreDirector = $director->usuario ? $director->usuario->nombre.' '.$director->usuario->apellido : "id {$director->id_director}";
            $bloqueos[] = "tiene al director {$nombreDirector} asignado";
        }

        if (empty($bloqueos)) {
            return null;
        }

        return ucfirst(implode('; ', $bloqueos)).'. Reasigne o elimine esos registros primero.';
    }
}
