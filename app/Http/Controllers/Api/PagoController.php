<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Inscripcion;
use App\Models\Pago;
use App\Services\AccesoService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PagoController extends Controller
{
    public function __construct(private AccesoService $acceso) {}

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

    public function show(Request $request, Pago $pago)
    {
        if (! $this->acceso->puedeAccederInscripcion($request->user(), $pago->inscripcion)) {
            return response()->json(['message' => 'No tiene permisos sobre este pago.'], 403);
        }

        return $pago->load(['inscripcion.alumno.usuario', 'usuarioRecibio']);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'id_inscripcion' => 'required|exists:inscripcion,id_inscripcion',
            'fecha_pago' => 'required|date',
            'monto' => 'required|numeric|min:0.01',
            'metodo_pago' => 'required|in:EFECTIVO,TRANSFERENCIA,DEPOSITO',
            'numero_recibo' => 'nullable|string|max:30|unique:pago,numero_recibo',
        ]);

        $inscripcion = Inscripcion::with('curso')->findOrFail($data['id_inscripcion']);

        if (! $this->acceso->puedeAccederInscripcion($request->user(), $inscripcion)) {
            return response()->json(['message' => 'No tiene permisos sobre esta inscripción.'], 403);
        }

        $data['numero_recibo'] = $data['numero_recibo'] ?? ('REC-'.date('Ymd').'-'.Str::upper(Str::random(6)));
        $data['id_usuario_recibio'] = $request->user()->id_usuario;

        $pago = DB::transaction(function () use ($data) {
            $pago = Pago::create($data);

            Inscripcion::where('id_inscripcion', $data['id_inscripcion'])
                ->increment('monto_pagado', $data['monto']);

            return $pago;
        });

        return response()->json($pago->load(['inscripcion', 'usuarioRecibio']), 201);
    }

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
