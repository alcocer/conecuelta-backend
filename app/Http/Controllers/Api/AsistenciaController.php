<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Asistencia;
use App\Models\Inscripcion;
use App\Services\AccesoService;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;

/**
 * API JSON de asistencia: un registro por inscripción y fecha de clase,
 * marcado como presente o ausente. El acceso se decide por la inscripción.
 */
class AsistenciaController extends Controller
{
    /**
     * Recibe el servicio que decide qué registros puede ver cada rol.
     */
    public function __construct(private AccesoService $acceso) {}

    /**
     * Lista los registros de asistencia que el rol permite ver; se puede filtrar por id_inscripcion.
     */
    public function index(Request $request)
    {
        $usuario = $request->user();
        $query = Asistencia::with('inscripcion.alumno.usuario');

        if ($usuario->rol !== 'ADMINISTRADOR') {
            $query->whereHas('inscripcion', function ($q) use ($usuario) {
                $this->acceso->filtrarInscripcionesPorRol($q, $usuario);
            });
        }

        if ($request->filled('id_inscripcion')) {
            $query->where('id_inscripcion', $request->id_inscripcion);
        }

        return $query->orderBy('fecha_clase')->get();
    }

    /**
     * Registra la asistencia de una inscripción en una fecha. Responde 409 si ya
     * existe un registro para esa inscripción y fecha.
     */
    public function store(Request $request)
    {
        // Valida los datos recibidos; si algo falla, Laravel responde con los errores.
        $data = $request->validate([
            'id_inscripcion' => 'required|exists:inscripcion,id_inscripcion',
            'fecha_clase' => 'required|date',
            'presente' => 'required|boolean',
        ]);

        $inscripcion = Inscripcion::with('curso')->findOrFail($data['id_inscripcion']);

        // Solo se puede registrar asistencia de inscripciones a las que se tiene acceso.
        if (! $this->acceso->puedeAccederInscripcion($request->user(), $inscripcion)) {
            return response()->json(['message' => 'No tiene permisos sobre esta inscripción.'], 403);
        }

        // El error 1062 (clave duplicada) indica que ya hay asistencia para esa inscripción y fecha.
        try {
            $asistencia = Asistencia::create($data);
        } catch (QueryException $e) {
            if ($e->errorInfo[1] == 1062) {
                return response()->json([
                    'message' => 'Ya existe un registro de asistencia para esta inscripción en esta fecha.',
                ], 409);
            }
            throw $e;
        }

        return response()->json($asistencia, 201);
    }

    /**
     * Registra la asistencia de todo un curso en una fecha, en un solo request.
     * Body esperado: { fecha_clase, asistencias: [{ id_inscripcion, presente }, ...] }
     */
    public function storeMasiva(Request $request)
    {
        // Valida los datos recibidos; si algo falla, Laravel responde con los errores.
        $data = $request->validate([
            'fecha_clase' => 'required|date',
            'asistencias' => 'required|array|min:1',
            'asistencias.*.id_inscripcion' => 'required|exists:inscripcion,id_inscripcion',
            'asistencias.*.presente' => 'required|boolean',
        ]);

        $usuario = $request->user();
        $idsInscripcion = collect($data['asistencias'])->pluck('id_inscripcion')->unique();
        $inscripciones = Inscripcion::with('curso')->whereIn('id_inscripcion', $idsInscripcion)->get();

        // Antes de guardar nada, se comprueba el acceso a cada una de las inscripciones.
        foreach ($inscripciones as $inscripcion) {
            if (! $this->acceso->puedeAccederInscripcion($usuario, $inscripcion)) {
                return response()->json([
                    'message' => "No tiene permisos sobre la inscripción #{$inscripcion->id_inscripcion}.",
                ], 403);
            }
        }

        $resultados = [];

        // Crea el registro de cada inscripción y fecha, o lo actualiza si ya existía.
        foreach ($data['asistencias'] as $item) {
            $resultados[] = Asistencia::updateOrCreate(
                [
                    'id_inscripcion' => $item['id_inscripcion'],
                    'fecha_clase' => $data['fecha_clase'],
                ],
                [
                    'presente' => $item['presente'],
                ]
            );
        }

        return response()->json($resultados, 201);
    }

    /**
     * Cambia un registro de asistencia a presente o ausente.
     */
    public function update(Request $request, Asistencia $asistencia)
    {
        if (! $this->acceso->puedeAccederInscripcion($request->user(), $asistencia->inscripcion)) {
            return response()->json(['message' => 'No tiene permisos sobre este registro.'], 403);
        }

        $data = $request->validate([
            'presente' => 'required|boolean',
        ]);

        $asistencia->update($data);

        return $asistencia;
    }

    /**
     * Elimina un registro de asistencia.
     */
    public function destroy(Request $request, Asistencia $asistencia)
    {
        if (! $this->acceso->puedeAccederInscripcion($request->user(), $asistencia->inscripcion)) {
            return response()->json(['message' => 'No tiene permisos sobre este registro.'], 403);
        }

        $asistencia->delete();

        return response()->json(['message' => 'Registro de asistencia eliminado']);
    }
}
