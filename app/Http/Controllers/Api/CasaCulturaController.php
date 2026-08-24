<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CasaCultura;
use App\Services\AccesoService;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;

class CasaCulturaController extends Controller
{
    public function __construct(private AccesoService $acceso) {}

    public function index()
    {
        return CasaCultura::with('director.usuario')->get();
    }

    public function show(CasaCultura $casaCultura)
    {
        return $casaCultura->load('director.usuario');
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
        ]);

        $casaCultura = CasaCultura::create($data);

        return response()->json($casaCultura, 201);
    }

    public function update(Request $request, CasaCultura $casaCultura)
    {
        if (! $this->acceso->puedeAccederCasa($request->user(), $casaCultura->id_casa_cultura)) {
            return response()->json(['message' => 'No tiene permisos sobre esta casa de cultura.'], 403);
        }

        $data = $request->validate([
            'nombre' => 'sometimes|required|string|max:150',
            'municipio' => 'nullable|string|max:100',
            'localidad' => 'nullable|string|max:100',
            'direccion' => 'nullable|string|max:255',
            'codigo_postal' => 'nullable|string|max:10',
            'telefono' => 'nullable|string|max:20',
            'redes_sociales' => 'nullable|string|max:255',
            'correo' => 'nullable|email|max:150',
            'fecha_alta' => 'nullable|date',
        ]);

        $casaCultura->update($data);

        return $casaCultura;
    }

    public function destroy(CasaCultura $casaCultura)
    {
        if ($motivo = $this->motivoNoEliminable($casaCultura)) {
            return response()->json(['message' => 'No se puede eliminar: '.$motivo], 409);
        }

        try {
            $casaCultura->delete();
        } catch (QueryException $e) {
            return response()->json(['message' => 'No se puede eliminar: tiene registros asociados.'], 409);
        }

        return response()->json(['message' => 'Casa de cultura eliminada']);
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
