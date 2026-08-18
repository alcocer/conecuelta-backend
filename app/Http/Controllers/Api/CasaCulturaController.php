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
            'direccion' => 'nullable|string|max:255',
            'telefono' => 'nullable|string|max:20',
            'fecha_fundacion' => 'nullable|date',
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
            'direccion' => 'nullable|string|max:255',
            'telefono' => 'nullable|string|max:20',
            'fecha_fundacion' => 'nullable|date',
        ]);

        $casaCultura->update($data);

        return $casaCultura;
    }

    public function destroy(CasaCultura $casaCultura)
    {
        try {
            $casaCultura->delete();
        } catch (QueryException $e) {
            return response()->json([
                'message' => 'No se puede eliminar: la casa de cultura tiene cursos o maestros asociados.',
            ], 409);
        }

        return response()->json(['message' => 'Casa de cultura eliminada']);
    }
}
