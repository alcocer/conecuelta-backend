<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Constancia;
use App\Models\Inscripcion;
use App\Services\AccesoService;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class ConstanciaController extends Controller
{
    public function __construct(private AccesoService $acceso) {}

    public function index(Request $request)
    {
        $usuario = $request->user();
        $query = Constancia::with(['inscripcion.alumno.usuario', 'inscripcion.curso', 'firmante']);

        if ($usuario->rol !== 'ADMINISTRADOR') {
            $query->whereHas('inscripcion', function ($q) use ($usuario) {
                $this->acceso->filtrarInscripcionesPorRol($q, $usuario);
            });
        }

        if ($request->filled('id_inscripcion')) {
            $query->where('id_inscripcion', $request->id_inscripcion);
        }

        return $query->get();
    }

    public function show(Request $request, Constancia $constancia)
    {
        if (! $this->acceso->puedeAccederInscripcion($request->user(), $constancia->inscripcion)) {
            return response()->json(['message' => 'No tiene permisos sobre este reconocimiento.'], 403);
        }

        return $constancia->load(['inscripcion.alumno.usuario', 'inscripcion.curso', 'firmante']);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'id_inscripcion' => 'required|exists:inscripcion,id_inscripcion',
            'fecha_emision' => 'required|date',
            'porcentaje_asistencia' => 'nullable|numeric|min:0|max:100',
        ]);

        $inscripcion = Inscripcion::with('curso')->findOrFail($data['id_inscripcion']);

        if (! $this->acceso->puedeAccederInscripcion($request->user(), $inscripcion)) {
            return response()->json(['message' => 'No tiene permisos sobre esta inscripción.'], 403);
        }

        $data['codigo_verificacion'] = 'CONST-'.date('Y').'-'.Str::upper(Str::random(8));
        $data['firmado_por'] = $request->user()->id_usuario;

        if (! isset($data['porcentaje_asistencia'])) {
            $total = \App\Models\Asistencia::where('id_inscripcion', $data['id_inscripcion'])->count();
            $presentes = \App\Models\Asistencia::where('id_inscripcion', $data['id_inscripcion'])
                ->where('presente', true)->count();
            $data['porcentaje_asistencia'] = $total > 0 ? round($presentes * 100 / $total, 2) : null;
        }

        try {
            $constancia = Constancia::create($data);
        } catch (QueryException $e) {
            if ($e->errorInfo[1] == 1062) {
                return response()->json([
                    'message' => 'Esta inscripción ya tiene un reconocimiento emitido.',
                ], 409);
            }
            throw $e;
        }

        return response()->json($constancia->load(['inscripcion.alumno.usuario', 'inscripcion.curso']), 201);
    }

    public function destroy(Request $request, Constancia $constancia)
    {
        if (! $this->acceso->puedeAccederInscripcion($request->user(), $constancia->inscripcion)) {
            return response()->json(['message' => 'No tiene permisos sobre este reconocimiento.'], 403);
        }

        $constancia->delete();

        return response()->json(['message' => 'Reconocimiento eliminado']);
    }

    /**
     * Endpoint público (sin autenticación) para validar la autenticidad de una constancia
     * a partir de su código de verificación impreso en el documento.
     */
    public function verificar(string $codigo)
    {
        $constancia = Constancia::with(['inscripcion.alumno.usuario', 'inscripcion.curso.casaCultura'])
            ->where('codigo_verificacion', $codigo)
            ->first();

        if (! $constancia) {
            return response()->json(['valida' => false, 'message' => 'Código no encontrado'], 404);
        }

        return response()->json([
            'valida' => true,
            'alumno' => $constancia->inscripcion->alumno->usuario->nombre.' '.$constancia->inscripcion->alumno->usuario->apellido,
            'curso' => $constancia->inscripcion->curso->nombre_curso,
            'casa_cultura' => $constancia->inscripcion->curso->casaCultura->nombre,
            'fecha_emision' => $constancia->fecha_emision,
        ]);
    }
}
