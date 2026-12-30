<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Inscripcion;
use App\Models\Pago;
use App\Services\AccesoService;
use App\Services\RegistroModificacionService;
use App\Services\RegistroPagoService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Panel web de pagos de inscripciones. Cada inscripción se paga en una sola
 * exhibición, por su costo acordado (ver CobroInscripcionService y
 * RegistroPagoService, que también usa "Nueva inscripción"). Cada alta o baja
 * actualiza inscripcion.monto_pagado en la misma transacción.
 */
class PagoController extends Controller
{
    /**
     * Recibe el servicio de alcance por rol y el que registra los cambios
     * en la bitácora (historial de modificaciones).
     */
    public function __construct(
        private AccesoService $acceso,
        private RegistroModificacionService $modificaciones,
        private RegistroPagoService $pagos,
    ) {}

    /**
     * Muestra los pagos de las inscripciones que el rol puede ver.
     */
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

    /**
     * Muestra el formulario con las inscripciones visibles, no retiradas, que
     * todavía no están pagadas (sin pago y con costo acordado mayor que 0).
     */
    public function create(Request $request)
    {
        $usuario = $request->user();
        $inscripcionesQuery = Inscripcion::with(['alumno.usuario', 'curso']);
        $inscripciones = $this->acceso->filtrarInscripcionesPorRol($inscripcionesQuery, $usuario)
            ->where('estado', '!=', 'RETIRADA')
            ->where('costo_acordado', '>', 0)
            ->whereDoesntHave('pagos')
            ->get();

        $seleccionada = $request->integer('id_inscripcion');

        return view('pagos.form', compact('inscripciones', 'seleccionada'));
    }

    /**
     * Registra el pago único de la inscripción (con número de recibo y quién lo
     * recibe): el monto debe ser exactamente el costo acordado y no puede
     * haber otro pago. Lo suma a la inscripción y lo anota en la bitácora.
     */
    public function store(Request $request)
    {
        // Valida los datos recibidos; si algo falla, Laravel responde con los errores.
        $data = $request->validate([
            'id_inscripcion' => 'required|exists:inscripcion,id_inscripcion',
            ...$this->pagos->reglas(),
        ], $this->pagos->mensajes());

        $inscripcion = Inscripcion::with('curso')->findOrFail($data['id_inscripcion']);

        // Solo se registran pagos de inscripciones a las que se tiene acceso.
        if (! $this->acceso->puedeAccederInscripcion($request->user(), $inscripcion)) {
            abort(403, 'No tiene permisos sobre esta inscripción.');
        }

        // La revisión (inscripción bloqueada para que no entren dos pagos a la
        // vez), el pago con su número de recibo REC-<fecha>-<6 caracteres>, la
        // suma al total pagado y la bitácora van juntos.
        DB::transaction(function () use ($data, $request, $inscripcion) {
            $pago = $this->pagos->registrar($inscripcion, $data, $request->user());
            $this->pagos->anotarEnBitacora($request->user(), $pago, $inscripcion->numero_folio);
        });

        return redirect()->route('inscripciones.show', $inscripcion)->with('exito', 'Pago registrado correctamente.');
    }

    /**
     * Elimina el pago, resta su monto de la inscripción y lo anota en la bitácora.
     */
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
