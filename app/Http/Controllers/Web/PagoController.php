<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Inscripcion;
use App\Models\Pago;
use App\Services\AccesoService;
use App\Services\RegistroModificacionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PagoController extends Controller
{
    public function __construct(
        private AccesoService $acceso,
        private RegistroModificacionService $modificaciones,
    ) {}

    public function index(Request $request)
    {
        $usuario = $request->user();
        $query = Pago::with(['inscripcion.alumno.usuario', 'inscripcion.curso', 'usuarioRecibio']);

        if ($usuario->rol !== 'ADMINISTRADOR') {
            $query->whereHas('inscripcion', function ($q) use ($usuario) {
                $this->acceso->filtrarInscripcionesPorRol($q, $usuario);
            });
        }

        $pagos = $query->orderByDesc('fecha_pago')->get();

        return view('pagos.index', compact('pagos'));
    }

    public function create(Request $request)
    {
        $usuario = $request->user();
        $inscripcionesQuery = Inscripcion::with(['alumno.usuario', 'curso']);
        $inscripciones = $this->acceso->filtrarInscripcionesPorRol($inscripcionesQuery, $usuario)
            ->where('estado', '!=', 'RETIRADA')->get();

        $seleccionada = $request->integer('id_inscripcion');

        return view('pagos.form', compact('inscripciones', 'seleccionada'));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'id_inscripcion' => 'required|exists:inscripcion,id_inscripcion',
            'fecha_pago' => 'required|date',
            'monto' => 'required|numeric|min:0.01',
            'metodo_pago' => 'required|in:EFECTIVO,TRANSFERENCIA,DEPOSITO',
        ]);

        $inscripcion = Inscripcion::with('curso')->findOrFail($data['id_inscripcion']);

        if (! $this->acceso->puedeAccederInscripcion($request->user(), $inscripcion)) {
            abort(403, 'No tiene permisos sobre esta inscripción.');
        }

        $data['numero_recibo'] = 'REC-'.date('Ymd').'-'.Str::upper(Str::random(6));
        $data['id_usuario_recibio'] = $request->user()->id_usuario;

        DB::transaction(function () use ($data, $request, $inscripcion) {
            Pago::create($data);
            Inscripcion::where('id_inscripcion', $data['id_inscripcion'])->increment('monto_pagado', $data['monto']);

            $this->modificaciones->registrar($request->user(), 'CREAR', 'Pago', "Registró un pago de \${$data['monto']} para la inscripción folio {$inscripcion->numero_folio}.");
        });

        return redirect()->route('inscripciones.show', $inscripcion)->with('exito', 'Pago registrado correctamente.');
    }

    public function destroy(Request $request, Pago $pago)
    {
        if (! $this->acceso->puedeAccederInscripcion($request->user(), $pago->inscripcion)) {
            abort(403, 'No tiene permisos sobre este pago.');
        }

        $monto = $pago->monto;
        $folio = $pago->inscripcion->numero_folio;

        DB::transaction(function () use ($pago, $request, $monto, $folio) {
            Inscripcion::where('id_inscripcion', $pago->id_inscripcion)->decrement('monto_pagado', $pago->monto);
            $pago->delete();

            $this->modificaciones->registrar($request->user(), 'ELIMINAR', 'Pago', "Eliminó un pago de \${$monto} de la inscripción folio {$folio}.");
        });

        return back()->with('exito', 'Pago eliminado.');
    }
}
