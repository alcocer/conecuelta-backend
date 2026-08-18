<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Curso;
use App\Models\Maestro;
use App\Services\AccesoService;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;

class CursoController extends Controller
{
    public function __construct(private AccesoService $acceso) {}

    public function index(Request $request)
    {
        $query = Curso::with(['casaCultura', 'maestro.usuario']);
        $query = $this->acceso->filtrarCursosPorRol($query, $request->user());

        if ($request->filled('id_casa_cultura')) {
            $query->where('id_casa_cultura', $request->id_casa_cultura);
        }

        if ($request->filled('estado')) {
            $query->where('estado', $request->estado);
        }

        if ($request->filled('periodo')) {
            $query->where('periodo', $request->periodo);
        }

        return $query->get();
    }

    public function show(Request $request, Curso $curso)
    {
        if (! $this->acceso->puedeAccederCurso($request->user(), $curso)) {
            return response()->json(['message' => 'No tiene permisos sobre este curso.'], 403);
        }

        return $curso->load(['casaCultura', 'maestro.usuario', 'inscripciones']);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'nombre_curso' => 'required|string|max:150',
            'disciplina_artistica' => 'nullable|string|max:100',
            'id_casa_cultura' => 'required|exists:casa_cultura,id_casa_cultura',
            'id_maestro' => 'required|exists:maestro,id_maestro',
            'fecha_inicio' => 'nullable|date',
            'fecha_fin' => 'nullable|date|after_or_equal:fecha_inicio',
            'dias_clase' => 'nullable|string|max:100',
            'hora_inicio' => 'nullable',
            'hora_fin' => 'nullable',
            'periodo' => 'required|in:ENERO-JULIO,JULIO-AGOSTO,AGOSTO-DICIEMBRE',
            'cupo_maximo' => 'nullable|integer|min:1',
            'costo_inscripcion' => 'nullable|numeric|min:0',
            'estado' => 'nullable|in:ACTIVO,FINALIZADO,CANCELADO',
        ]);

        if (! $this->acceso->puedeAccederCasa($request->user(), $data['id_casa_cultura'])) {
            return response()->json(['message' => 'No puede crear cursos para una casa de cultura que no dirige.'], 403);
        }

        if (Maestro::where('id_maestro', $data['id_maestro'])->where('id_casa_cultura', $data['id_casa_cultura'])->doesntExist()) {
            return response()->json(['message' => 'El maestro seleccionado no pertenece a esa casa de cultura.'], 422);
        }

        $curso = Curso::create($data);

        return response()->json($curso->load(['casaCultura', 'maestro.usuario']), 201);
    }

    public function update(Request $request, Curso $curso)
    {
        if (! $this->acceso->puedeAccederCurso($request->user(), $curso)) {
            return response()->json(['message' => 'No tiene permisos sobre este curso.'], 403);
        }

        $data = $request->validate([
            'nombre_curso' => 'sometimes|required|string|max:150',
            'disciplina_artistica' => 'nullable|string|max:100',
            'id_casa_cultura' => 'sometimes|required|exists:casa_cultura,id_casa_cultura',
            'id_maestro' => 'sometimes|required|exists:maestro,id_maestro',
            'fecha_inicio' => 'nullable|date',
            'fecha_fin' => 'nullable|date|after_or_equal:fecha_inicio',
            'dias_clase' => 'nullable|string|max:100',
            'hora_inicio' => 'nullable',
            'hora_fin' => 'nullable',
            'periodo' => 'sometimes|required|in:ENERO-JULIO,JULIO-AGOSTO,AGOSTO-DICIEMBRE',
            'cupo_maximo' => 'nullable|integer|min:1',
            'costo_inscripcion' => 'nullable|numeric|min:0',
            'estado' => 'nullable|in:ACTIVO,FINALIZADO,CANCELADO',
        ]);

        if (isset($data['id_casa_cultura']) && ! $this->acceso->puedeAccederCasa($request->user(), $data['id_casa_cultura'])) {
            return response()->json(['message' => 'No puede mover el curso a una casa de cultura que no dirige.'], 403);
        }

        $curso->update($data);

        return $curso->load(['casaCultura', 'maestro.usuario']);
    }

    public function destroy(Request $request, Curso $curso)
    {
        if (! $this->acceso->puedeAccederCurso($request->user(), $curso)) {
            return response()->json(['message' => 'No tiene permisos sobre este curso.'], 403);
        }

        try {
            $curso->delete();
        } catch (QueryException $e) {
            return response()->json([
                'message' => 'No se puede eliminar: el curso tiene inscripciones asociadas.',
            ], 409);
        }

        return response()->json(['message' => 'Curso eliminado']);
    }
}
