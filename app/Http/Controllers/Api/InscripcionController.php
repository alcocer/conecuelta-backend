<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Alumno;
use App\Models\Curso;
use App\Models\Inscripcion;
use App\Models\Usuario;
use App\Services\AccesoService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * API JSON de inscripciones de alumnos a cursos. Genera el folio y permite
 * descargar el comprobante en PDF.
 */
class InscripcionController extends Controller
{
    /**
     * Recibe el servicio que decide qué registros puede ver cada rol.
     */
    public function __construct(private AccesoService $acceso) {}

    /**
     * El comprobante de inscripción es más restringido que el resto del
     * recurso: solo ADMINISTRADOR y el DIRECTOR de la casa donde se
     * inscribió (ni el MAESTRO del curso ni el propio alumno).
     */
    private function puedeVerComprobante(Usuario $usuario, Inscripcion $inscripcion): bool
    {
        if ($usuario->rol === 'ADMINISTRADOR') {
            return true;
        }

        if ($usuario->rol === 'DIRECTOR') {
            return $this->acceso->casaDelDirector($usuario) === $inscripcion->curso->id_casa_cultura;
        }

        return false;
    }

    /**
     * Lista las inscripciones visibles para el rol; filtros opcionales por id_alumno, id_curso y estado.
     */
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

    /**
     * Devuelve una inscripción con alumno, curso, pagos, asistencias y constancia.
     */
    public function show(Request $request, Inscripcion $inscripcion)
    {
        if (! $this->acceso->puedeAccederInscripcion($request->user(), $inscripcion)) {
            return response()->json(['message' => 'No tiene permisos sobre esta inscripción.'], 403);
        }

        return $inscripcion->load(['alumno.usuario', 'curso.casaCultura', 'pagos', 'asistencias', 'constancia']);
    }

    /**
     * Inscribe a un alumno en un curso: calcula su edad al inscribirse, pone
     * valores por defecto y, en una transacción, crea la inscripción con un folio
     * temporal y lo reemplaza por FOLIO-<año>-<id>. Responde 409 si el alumno ya
     * estaba inscrito en ese curso.
     */
    public function store(Request $request)
    {
        // Valida los datos recibidos; si algo falla, Laravel responde con los errores.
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

        // Solo puede inscribir quien administra el curso (nunca un alumno).
        if (! $this->acceso->puedeAccederCurso($request->user(), $curso) || $request->user()->rol === 'ALUMNO') {
            return response()->json(['message' => 'No puede inscribir alumnos en un curso que no administra.'], 403);
        }

        // Se guarda la edad que tenía el alumno al momento de inscribirse.
        if ($alumno->usuario && $alumno->usuario->fecha_nacimiento) {
            $data['edad_al_inscribirse'] = $alumno->usuario->fecha_nacimiento->age;
        }

        // Valores por defecto si no se enviaron.
        $data['monto_pagado'] = $data['monto_pagado'] ?? 0;
        $data['estado'] = $data['estado'] ?? 'ACTIVA';
        $data['situacion_pago'] = $data['situacion_pago'] ?? 'PAGO_COMPLETO';

        // El folio definitivo usa el id de la inscripción, así que primero se guarda
        // con un folio temporal y luego se reemplaza. El error 1062 (duplicado)
        // indica que el alumno ya estaba inscrito en ese curso.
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

    /**
     * Actualiza el estado, la situación de pago u otros datos de una inscripción.
     */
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

    /**
     * Elimina una inscripción (sus asistencias se borran en cascada); responde 409\nsi tiene pagos o constancia.
     */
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

    /**
     * Genera y muestra en el navegador el comprobante de inscripción en PDF (tamaño carta).
     */
    public function comprobante(Request $request, Inscripcion $inscripcion)
    {
        $inscripcion->load(['alumno.usuario', 'curso.casaCultura', 'curso.maestro.usuario']);

        if (! $this->puedeVerComprobante($request->user(), $inscripcion)) {
            return response()->json([
                'message' => 'El comprobante de inscripción solo está disponible para administradores y el director de esa casa de cultura.',
            ], 403);
        }

        $pdf = Pdf::loadView('inscripciones.comprobante', compact('inscripcion'))->setPaper('letter', 'portrait');

        return $pdf->stream('comprobante-inscripcion-'.$inscripcion->numero_folio.'.pdf');
    }
}
