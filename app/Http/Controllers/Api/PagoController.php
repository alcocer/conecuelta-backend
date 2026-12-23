<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Inscripcion;
use App\Models\Pago;
use App\Services\AccesoService;
use App\Services\CobroInscripcionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * API JSON de pagos de inscripciones. Cada alta, cambio o baja mantiene al
 * día inscripcion.monto_pagado dentro de la misma transacción.
 */
class PagoController extends Controller
{
    /**
     * Recibe el servicio que decide qué registros puede ver cada rol.
     */
    public function __construct(
        private AccesoService $acceso,
        private CobroInscripcionService $cobro,
    ) {}

    /**
     * Lista los pagos de las inscripciones que el rol puede ver; filtro opcional por id_inscripcion.
     */
    public function index(Request $request)
    {
        $usuario = $request->user();
        $query = Pago::with(['inscripcion.alumno.usuario', 'usuarioRecibio']);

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

    /**
     * Devuelve un pago con su inscripción y el usuario que lo recibió.
     */
    public function show(Request $request, Pago $pago)
    {
        if (! $this->acceso->puedeAccederInscripcion($request->user(), $pago->inscripcion)) {
            return response()->json(['message' => 'No tiene permisos sobre este pago.'], 403);
        }

        return $pago->load(['inscripcion.alumno.usuario', 'usuarioRecibio']);
    }

    /**
     * Registra el pago único de una inscripción: el monto debe ser exactamente
     * su costo acordado y no puede haber otro pago (422 "Esta inscripción ya
     * está pagada."). Genera número de recibo si no viene, guarda quién lo
     * recibe y suma el monto a inscripcion.monto_pagado. Responde 201.
     */
    public function store(Request $request)
    {
        // Valida los datos recibidos; si algo falla, Laravel responde con los errores.
        $data = $request->validate([
            'id_inscripcion' => 'required|exists:inscripcion,id_inscripcion',
            'fecha_pago' => 'required|date',
            'monto' => 'required|numeric|min:0.01',
            'metodo_pago' => 'required|in:EFECTIVO,TRANSFERENCIA,DEPOSITO',
            'numero_recibo' => 'nullable|string|max:30|unique:pago,numero_recibo',
        ]);

        $inscripcion = Inscripcion::with('curso')->findOrFail($data['id_inscripcion']);

        // Solo se registran pagos de inscripciones a las que se tiene acceso.
        if (! $this->acceso->puedeAccederInscripcion($request->user(), $inscripcion)) {
            return response()->json(['message' => 'No tiene permisos sobre esta inscripción.'], 403);
        }

        // Si no se envía número de recibo, se genera REC-<fecha>-<6 caracteres>.
        $data['numero_recibo'] = $data['numero_recibo'] ?? ('REC-'.date('Ymd').'-'.Str::upper(Str::random(6)));
        $data['id_usuario_recibio'] = $request->user()->id_usuario;

        // La revisión (inscripción bloqueada para que no entren dos pagos a la
        // vez), el pago y la suma al total pagado van juntos en una transacción.
        $pago = DB::transaction(function () use ($data) {
            $bloqueada = Inscripcion::whereKey($data['id_inscripcion'])->lockForUpdate()->first();
            $this->cobro->validarPagoNuevo($bloqueada, $data['monto']);

            $pago = Pago::create($data);

            Inscripcion::where('id_inscripcion', $data['id_inscripcion'])
                ->increment('monto_pagado', $data['monto']);

            return $pago;
        });

        return response()->json($pago->load(['inscripcion', 'usuarioRecibio']), 201);
    }

    /**
     * Actualiza la fecha o el método de un pago. El monto solo se acepta si es
     * exactamente el costo acordado (el pago es en una sola exhibición); si
     * cambia, ajusta monto_pagado con la diferencia.
     */
    public function update(Request $request, Pago $pago)
    {
        if (! $this->acceso->puedeAccederInscripcion($request->user(), $pago->inscripcion)) {
            return response()->json(['message' => 'No tiene permisos sobre este pago.'], 403);
        }

        $data = $request->validate([
            'fecha_pago' => 'nullable|date',
            'monto' => 'nullable|numeric|min:0.01',
            'metodo_pago' => 'nullable|in:EFECTIVO,TRANSFERENCIA,DEPOSITO',
        ]);

        if (isset($data['monto'])) {
            $this->cobro->validarMonto($pago->inscripcion, $data['monto']);
        }

        DB::transaction(function () use ($data, $pago) {
            if (isset($data['monto'])) {
                $diferencia = $data['monto'] - $pago->monto;
                Inscripcion::where('id_inscripcion', $pago->id_inscripcion)
                    ->increment('monto_pagado', $diferencia);
            }

            $pago->update($data);
        });

        return $pago->load(['inscripcion', 'usuarioRecibio']);
    }

    /**
     * Elimina un pago y resta su monto de inscripcion.monto_pagado.
     */
    public function destroy(Request $request, Pago $pago)
    {
        if (! $this->acceso->puedeAccederInscripcion($request->user(), $pago->inscripcion)) {
            return response()->json(['message' => 'No tiene permisos sobre este pago.'], 403);
        }

        DB::transaction(function () use ($pago) {
            Inscripcion::where('id_inscripcion', $pago->id_inscripcion)
                ->decrement('monto_pagado', $pago->monto);

            $pago->delete();
        });

        return response()->json(['message' => 'Pago eliminado']);
    }
}
