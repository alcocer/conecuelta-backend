<?php

namespace App\Http\Controllers\Web;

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
        $usuario = $request->user();
        $query = Inscripcion::with(['alumno.usuario', 'curso.casaCultura']);
        $query = $this->acceso->filtrarInscripcionesPorRol($query, $usuario);

        if ($request->filled('estado')) {
            $query->where('estado', $request->estado);
        }

        $inscripciones = $query->orderByDesc('fecha_inscripcion')->get();

        return view('inscripciones.index', compact('inscripciones'));
    }

    public function show(Request $request, Inscripcion $inscripcion)
    {
        if (! $this->acceso->puedeAccederInscripcion($request->user(), $inscripcion)) {
            abort(403, 'No tiene permisos sobre esta inscripción.');
        }

        $inscripcion->load(['alumno.usuario', 'curso.casaCultura', 'pagos', 'asistencias', 'constancia']);

        return view('inscripciones.show', compact('inscripcion'));
    }

    public function create(Request $request)
    {
        $usuario = $request->user();
        $cursosQuery = Curso::with('casaCultura')->where('estado', 'ACTIVO');
        $cursos = $this->acceso->filtrarCursosPorRol($cursosQuery, $usuario)->get();
        $alumnos = Alumno::with('usuario')->get();

        return view('inscripciones.form', compact('cursos', 'alumnos'));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'id_alumno' => 'required|exists:alumno,id_alumno',
            'id_curso' => 'required|exists:curso,id_curso',
            'fecha_inscripcion' => 'required|date',
            'direccion_actual' => 'nullable|string|max:255',
            'situacion_pago' => 'required|in:PAGO_COMPLETO,BECADO,DESCUENTO',
        ]);

        $alumno = Alumno::with('usuario')->findOrFail($data['id_alumno']);
        $curso = Curso::findOrFail($data['id_curso']);

        if (! $this->acceso->puedeAccederCurso($request->user(), $curso) || $request->user()->rol === 'ALUMNO') {
            abort(403, 'No puede inscribir alumnos en un curso que no administra.');
        }

        if ($alumno->usuario && $alumno->usuario->fecha_nacimiento) {
            $data['edad_al_inscribirse'] = $alumno->usuario->fecha_nacimiento->age;
        }

        $data['monto_pagado'] = 0;
        $data['estado'] = 'ACTIVA';

        try {
            $inscripcion = DB::transaction(function () use ($data) {
                $inscripcion = Inscripcion::create($data + ['numero_folio' => 'TEMP-'.Str::random(12)]);
                $inscripcion->numero_folio = sprintf('FOLIO-%s-%04d', date('Y'), $inscripcion->id_inscripcion);
                $inscripcion->save();

                return $inscripcion;
            });
        } catch (QueryException $e) {
            if ($e->errorInfo[1] == 1062) {
                return back()->with('error', 'Este alumno ya está inscrito en este curso.')->withInput();
            }
            throw $e;
        }

        return redirect()->route('inscripciones.show', $inscripcion)->with('exito', 'Inscripción registrada. Folio: '.$inscripcion->numero_folio);
    }

    public function update(Request $request, Inscripcion $inscripcion)
    {
        if (! $this->acceso->puedeAccederInscripcion($request->user(), $inscripcion)) {
            abort(403, 'No tiene permisos sobre esta inscripción.');
        }

        $data = $request->validate([
            'estado' => 'sometimes|required|in:ACTIVA,RETIRADA,COMPLETADA',
            'situacion_pago' => 'sometimes|required|in:PAGO_COMPLETO,BECADO,DESCUENTO',
        ]);

        $inscripcion->update($data);

        return back()->with('exito', 'Estado de la inscripción actualizado.');
    }

    public function destroy(Request $request, Inscripcion $inscripcion)
    {
        if (! $this->acceso->puedeAccederInscripcion($request->user(), $inscripcion)) {
            abort(403, 'No tiene permisos sobre esta inscripción.');
        }

        try {
            $inscripcion->delete();
        } catch (QueryException $e) {
            return back()->with('error', 'No se puede eliminar: esta inscripción tiene pagos o un reconocimiento asociados. Elimínelos primero desde esta misma página.');
        }

        return redirect()->route('inscripciones.index')->with('exito', 'Inscripción eliminada.');
    }
}
