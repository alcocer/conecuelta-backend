<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CasaCultura;
use App\Services\AccesoService;
use App\Services\DireccionService;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;

/**
 * API JSON de casas de cultura. El ADMINISTRADOR las gestiona todas; el
 * DIRECTOR solo puede consultar y editar la suya.
 */
class CasaCulturaController extends Controller
{
    /**
     * Recibe el servicio que decide qué registros puede ver cada rol.
     */
    public function __construct(
        private AccesoService $acceso,
        private DireccionService $direccion,
    ) {}

    /**
     * Lista las casas de cultura con su director: el administrador ve todas; los
     * demás roles solo la casa a la que pertenecen.
     */
    public function index(Request $request)
    {
        return $this->acceso->filtrarCasasPorRol(CasaCultura::with('director.usuario'), $request->user())->get();
    }

    /**
     * Devuelve una casa de cultura con su director, si el usuario pertenece a
     * esa casa (o es administrador).
     */
    public function show(Request $request, CasaCultura $casaCultura)
    {
        if (! $this->acceso->puedeVerCasa($request->user(), $casaCultura->id_casa_cultura)) {
            return response()->json(['message' => 'No tiene permisos sobre esta casa de cultura.'], 403);
        }

        return $casaCultura->load('director.usuario');
    }

    /**
     * Valida y crea una casa de cultura (con su logotipo opcional). Responde 201.
     */
    public function store(Request $request)
    {
        $data = $request->validate([
            'nombre' => 'required|string|max:150',
            'localidad' => 'nullable|string|max:100',
            ...$this->direccion->reglas('codigo_postal'),
            'telefono' => 'nullable|digits:10',
            'redes_sociales' => 'nullable|string|max:255',
            'correo' => 'nullable|email|max:150',
            'fecha_alta' => 'nullable|date',
        ]);

        $casaCultura = CasaCultura::create($data);

        return response()->json($casaCultura, 201);
    }

    /**
     * Actualiza los datos de la casa (y reemplaza el logotipo si se envía uno nuevo).
     */
    public function update(Request $request, CasaCultura $casaCultura)
    {
        if (! $this->acceso->puedeAccederCasa($request->user(), $casaCultura->id_casa_cultura)) {
            return response()->json(['message' => 'No tiene permisos sobre esta casa de cultura.'], 403);
        }

        $data = $request->validate([
            'nombre' => 'sometimes|required|string|max:150',
            'localidad' => 'nullable|string|max:100',
            ...$this->direccion->reglas('codigo_postal'),
            'telefono' => 'nullable|digits:10',
            'redes_sociales' => 'nullable|string|max:255',
            'correo' => 'nullable|email|max:150',
            'fecha_alta' => 'nullable|date',
        ]);

        $casaCultura->update($data);

        return $casaCultura;
    }

    /**
     * Elimina la casa de cultura. Si tiene cursos, maestros o director asignado
     * responde 409 explicando cuál de ellos lo impide.
     */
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
