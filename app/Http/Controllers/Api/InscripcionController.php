<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Alumno;
use App\Models\Curso;
use App\Models\Inscripcion;
use App\Services\AccesoService;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class InscripcionController extends Controller
{
    public function __construct(private AccesoService $acceso) {}

    public function index(Request $request)
    {
        $query = Inscripcion::with(['alumno.usuario', 'curso.casaCultura']);
        $query = $this->acceso->filtrarInscripcionesPorRol($query, $request->user());

        if ($request->filled('id_alumno')) {
            $query->where('id_alumno', $request->id_alumno);
        }

        if ($request->filled('id_curso')) {
            $query->where('id_curso', $request->id_curso);
        }

        if ($request->filled('estado')) {
            $query->where('estado', $request->estado);
        }

        return $query->get();
    }

    public function show(Request $request, Inscripcion $inscripcion)
    {
        if (! $this->acceso->puedeAccederInscripcion($request->user(), $inscripcion)) {
            return response()->json(['message' => 'No tiene permisos sobre esta inscripción.'], 403);
        }

        return $inscripcion->load(['alumno.usuario', 'curso.casaCultura', 'pagos', 'asistencias', 'constancia']);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'id_alumno' => 'required|exists:alumno,id_alumno',
            'id_curso' => 'required|exists:curso,id_curso',
            'fecha_inscripcion' => 'required|date',
            'direccion_actual' => 'nullable|string|max:255',
            'monto_pagado' => 'nullable|numeric|min:0',
            'estado' => 'nullable|in:ACTIVA,RETIRADA,COMPLETADA',
            'situacion_pago' => 'nullable|in:PAGO_COMPLETO,BECADO,DESCUENTO',
        ]);

        $alumno = Alumno::with('usuario')->findOrFail($data['id_alumno']);
        $curso = Curso::findOrFail($data['id_curso']);

        if (! $this->acceso->puedeAccederCurso($request->user(), $curso) || $request->user()->rol === 'ALUMNO') {
            return response()->json(['message' => 'No puede inscribir alumnos en un curso que no administra.'], 403);
        }

        if ($alumno->usuario && $alumno->usuario->fecha_nacimiento) {
            $data['edad_al_inscribirse'] = $alumno->usuario->fecha_nacimiento->age;
        }

        $data['monto_pagado'] = $data['monto_pagado'] ?? 0;
        $data['estado'] = $data['estado'] ?? 'ACTIVA';
        $data['situacion_pago'] = $data['situacion_pago'] ?? 'PAGO_COMPLETO';

        try {
            $inscripcion = DB::transaction(function () use ($data, $curso) {
                $inscripcion = Inscripcion::create($data + ['numero_folio' => 'TEMP-'.Str::random(12)]);
                $inscripcion->numero_folio = sprintf('FOLIO-%s-%04d', date('Y'), $inscripcion->id_inscripcion);
                $inscripcion->save();

                return $inscripcion;
            });
        } catch (QueryException $e) {
            if ($e->errorInfo[1] == 1062) {
                return response()->json([
                    'message' => 'Este alumno ya está inscrito en este curso.',
                ], 409);
            }
            throw $e;
        }

        return response()->json($inscripcion->load(['alumno.usuario', 'curso']), 201);
    }

    public function update(Request $request, Inscripcion $inscripcion)
    {
        if (! $this->acceso->puedeAccederInscripcion($request->user(), $inscripcion)) {
            return response()->json(['message' => 'No tiene permisos sobre esta inscripción.'], 403);
        }

        $data = $request->validate([
            'direccion_actual' => 'nullable|string|max:255',
            'estado' => 'sometimes|required|in:ACTIVA,RETIRADA,COMPLETADA',
            'situacion_pago' => 'sometimes|required|in:PAGO_COMPLETO,BECADO,DESCUENTO',
        ]);

        $inscripcion->update($data);

        return $inscripcion->load(['alumno.usuario', 'curso']);
    }

    public function destroy(Request $request, Inscripcion $inscripcion)
    {
        if (! $this->acceso->puedeAccederInscripcion($request->user(), $inscripcion)) {
            return response()->json(['message' => 'No tiene permisos sobre esta inscripción.'], 403);
        }

        try {
            $inscripcion->delete();
        } catch (QueryException $e) {
            return response()->json([
                'message' => 'No se puede eliminar: la inscripción tiene pagos o un reconocimiento asociados.',
            ], 409);
        }

        return response()->json(['message' => 'Inscripción eliminada']);
    }
}
