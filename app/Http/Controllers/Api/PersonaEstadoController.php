<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Web\PersonaEstadoController as PersonaEstadoWeb;
use App\Services\BajaPersonaService;
use App\Services\EliminacionDefinitivaService;
use App\Services\HistorialPersonaService;
use App\Support\Persona;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * API: dar de baja (DELETE), reactivar, eliminar definitivamente
 * (DELETE ...?definitivo=1, solo el administrador general) e historial de
 * administradores, directores, maestros, alumnos y tutores. El tipo de
 * persona llega con ->defaults('tipo', ...) en la ruta.
 */
class PersonaEstadoController extends Controller
{
    public function __construct(
        private BajaPersonaService $bajas,
        private EliminacionDefinitivaService $eliminacion,
        private HistorialPersonaService $historial,
    ) {}

    /**
     * DELETE: da de baja (pide motivo_baja) y responde 200 con el registro.
     * Con definitivo=1 elimina definitivamente (solo el administrador general;
     * pide motivo_eliminacion y confirmacion).
     */
    public function baja(Request $request): JsonResponse
    {
        [$tipo, $id] = self::tipoEId($request);
        $persona = Persona::buscar($tipo, $id);

        if ($request->boolean('definitivo')) {
            return $this->eliminar($request, $persona);
        }

        if (! $this->bajas->puedeGestionar($request->user(), $persona)) {
            return response()->json(['message' => BajaPersonaService::MENSAJE_SIN_PERMISO], 403);
        }

        // Primero las reglas que impiden la baja (no tiene caso pedir el
        // motivo si no se puede); darDeBaja las vuelve a revisar.
        if (($impedimento = $this->bajas->motivoParaNoDarDeBaja($persona, $request->user())) !== null) {
            return response()->json(['message' => $impedimento], 422);
        }

        $data = $request->validate($this->bajas->reglasBaja(), $this->bajas->mensajes());

        $impedimento = $this->bajas->darDeBaja($persona, $data['motivo_baja'], $request->user());
        if ($impedimento !== null) {
            return response()->json(['message' => $impedimento], 422);
        }

        return response()->json($this->registro($persona));
    }

    /**
     * POST .../reactivar: vuelve a ACTIVO y responde con el registro.
     */
    public function reactivar(Request $request): JsonResponse
    {
        [$tipo, $id] = self::tipoEId($request);
        $persona = Persona::buscar($tipo, $id);
        if (! $this->bajas->puedeGestionar($request->user(), $persona)) {
            return response()->json(['message' => BajaPersonaService::MENSAJE_SIN_PERMISO], 403);
        }

        $impedimento = $this->bajas->reactivar($persona, $request->user());
        if ($impedimento !== null) {
            return response()->json(['message' => $impedimento], 422);
        }

        return response()->json($this->registro($persona));
    }

    /**
     * GET .../historial?desde=&hasta=: las listas del historial, paginadas
     * (parámetro pagina_<lista>).
     */
    public function historial(Request $request): JsonResponse
    {
        [$tipo, $id] = self::tipoEId($request);
        $persona = Persona::buscar($tipo, $id);
        if (! $this->historial->puedeVer($request->user(), $persona)) {
            return response()->json(['message' => 'No tiene permisos para ver el historial de esta persona.'], 403);
        }

        $request->validate(['desde' => 'nullable|date', 'hasta' => 'nullable|date']);
        $secciones = $this->historial->secciones($persona, $request->query('desde'), $request->query('hasta'));

        $registro = $persona->registroEstado();

        return response()->json([
            'persona' => [
                'tipo' => $persona->tipo,
                'id' => $persona->id(),
                'nombre' => $persona->nombre(),
                'estado' => $persona->estado(),
                'fecha_baja' => $registro->fecha_baja?->format('Y-m-d H:i:s'),
                'motivo_baja' => $registro->motivo_baja,
            ],
            'historial' => collect($secciones)->map(fn ($s) => [
                'titulo' => $s['titulo'],
                'total' => $s['total'],
                'registros' => $s['registros'],
            ]),
        ]);
    }

    private function eliminar(Request $request, Persona $persona): JsonResponse
    {
        if (! $this->eliminacion->puedeEliminar($request->user())) {
            return response()->json(['message' => EliminacionDefinitivaService::MENSAJE_SOLO_GENERAL], 403);
        }

        $data = $request->validate([
            'motivo_eliminacion' => 'required|string|max:'.BajaPersonaService::LARGO_MOTIVO,
            'confirmacion' => 'required|string',
        ], [
            'motivo_eliminacion.required' => 'Escribe el motivo de la eliminación.',
            'confirmacion.required' => "Escribe {$persona->queEscribir()} de la persona para confirmar.",
        ]);

        if (! PersonaEstadoWeb::confirmacionCorrecta($data['confirmacion'], $persona)) {
            return response()->json(['message' => EliminacionDefinitivaService::MENSAJE_CONFIRMACION, 'errors' => ['confirmacion' => [EliminacionDefinitivaService::MENSAJE_CONFIRMACION]]], 422);
        }

        $nombre = $persona->nombre();
        $impedimento = $this->eliminacion->eliminar($persona, $data['motivo_eliminacion'], $request->user());
        if ($impedimento !== null) {
            return response()->json(['message' => $impedimento], 422);
        }

        return response()->json(['message' => "Se eliminó definitivamente a {$nombre}."]);
    }

    /**
     * El registro actualizado (con su usuario, salvo el tutor).
     */
    private function registro(Persona $persona): mixed
    {
        $modelo = $persona->modelo->fresh();

        return $persona->esTutor() ? $modelo : $modelo->load('usuario');
    }

    /**
     * Tipo de persona e id de la ruta. Se leen por nombre porque en las rutas
     * con ->defaults('tipo', ...) el tipo llega después del id y Laravel pasa
     * los parámetros por posición.
     *
     * @return array{0: string, 1: int}
     */
    private static function tipoEId(Request $request): array
    {
        return [(string) $request->route('tipo'), (int) $request->route('id')];
    }
}
