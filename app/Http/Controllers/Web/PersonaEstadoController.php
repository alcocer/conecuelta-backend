<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Services\BajaPersonaService;
use App\Services\EliminacionDefinitivaService;
use App\Services\HistorialPersonaService;
use App\Support\Persona;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;

/**
 * Panel web: dar de baja, reactivar y eliminar definitivamente a una
 * persona (administrador, director, maestro, alumno o tutor), y el PDF de
 * su historial. El tipo de persona llega en la ruta ({tipo} o ->defaults()).
 *
 * - Dar de baja y reactivar: quien antes eliminaba (ver BajaPersonaService).
 * - Eliminar definitivamente: solo el administrador general y solo a
 *   alguien ya dado de baja (ver EliminacionDefinitivaService).
 * - Historial: ver HistorialPersonaService.
 */
class PersonaEstadoController extends Controller
{
    public function __construct(
        private BajaPersonaService $bajas,
        private EliminacionDefinitivaService $eliminacion,
        private HistorialPersonaService $historial,
    ) {}

    /**
     * Da de baja a la persona con el motivo escrito (no borra nada).
     */
    public function baja(Request $request)
    {
        [$tipo, $id] = self::tipoEId($request);
        $persona = Persona::buscar($tipo, $id);
        abort_unless($this->bajas->puedeGestionar($request->user(), $persona), 403, BajaPersonaService::MENSAJE_SIN_PERMISO);

        // Primero las reglas que impiden la baja (no tiene caso pedir el
        // motivo si no se puede); darDeBaja las vuelve a revisar.
        if (($impedimento = $this->bajas->motivoParaNoDarDeBaja($persona, $request->user())) !== null) {
            return back()->with('error', $impedimento);
        }

        $data = $request->validate($this->bajas->reglasBaja(), $this->bajas->mensajes());

        $impedimento = $this->bajas->darDeBaja($persona, $data['motivo_baja'], $request->user());
        if ($impedimento !== null) {
            return back()->with('error', $impedimento);
        }

        return back()->with('exito', "Se dio de baja a {$persona->nombre()}. Su historial se conserva.");
    }

    /**
     * Vuelve a poner a la persona en ACTIVO, con las reglas de su perfil.
     */
    public function reactivar(Request $request)
    {
        [$tipo, $id] = self::tipoEId($request);
        $persona = Persona::buscar($tipo, $id);
        abort_unless($this->bajas->puedeGestionar($request->user(), $persona), 403, BajaPersonaService::MENSAJE_SIN_PERMISO);

        $impedimento = $this->bajas->reactivar($persona, $request->user());
        if ($impedimento !== null) {
            return back()->with('error', $impedimento);
        }

        return back()->with('exito', "{$persona->nombre()} está activo(a) de nuevo.");
    }

    /**
     * Pantalla de confirmación de la eliminación definitiva: qué se borra,
     * qué se conserva, el motivo y el texto de confirmación.
     */
    public function confirmarEliminacion(Request $request)
    {
        [$tipo, $id] = self::tipoEId($request);
        abort_unless($this->eliminacion->puedeEliminar($request->user()), 403, EliminacionDefinitivaService::MENSAJE_SOLO_GENERAL);
        $persona = Persona::buscar($tipo, $id);

        return view('personas.eliminar', [
            'persona' => $persona,
            'resumen' => $this->eliminacion->resumen($persona),
            'impedimento' => $this->eliminacion->motivoParaNoEliminar($persona, $request->user()),
        ]);
    }

    /**
     * Elimina definitivamente a la persona (solo el administrador general).
     */
    public function eliminar(Request $request)
    {
        [$tipo, $id] = self::tipoEId($request);
        abort_unless($this->eliminacion->puedeEliminar($request->user()), 403, EliminacionDefinitivaService::MENSAJE_SOLO_GENERAL);
        $persona = Persona::buscar($tipo, $id);

        $data = $request->validate([
            'motivo_eliminacion' => 'required|string|max:'.BajaPersonaService::LARGO_MOTIVO,
            'confirmacion' => 'required|string',
        ], [
            'motivo_eliminacion.required' => 'Escribe el motivo de la eliminación.',
            'motivo_eliminacion.max' => 'El motivo no puede tener más de '.BajaPersonaService::LARGO_MOTIVO.' caracteres.',
            'confirmacion.required' => "Escribe {$persona->queEscribir()} de la persona para confirmar.",
        ]);

        if (! self::confirmacionCorrecta($data['confirmacion'], $persona)) {
            return back()->withInput()->withErrors(['confirmacion' => EliminacionDefinitivaService::MENSAJE_CONFIRMACION]);
        }

        $nombre = $persona->nombre();
        $listado = $persona->urlListado();
        $impedimento = $this->eliminacion->eliminar($persona, $data['motivo_eliminacion'], $request->user());
        if ($impedimento !== null) {
            return back()->withInput()->with('error', $impedimento);
        }

        return redirect($listado)->with('exito', "Se eliminó definitivamente a {$nombre}. Su historial de cambios se conserva.");
    }

    /**
     * PDF del historial de la persona, con su estado y su última baja.
     */
    public function historialPdf(Request $request)
    {
        [$tipo, $id] = self::tipoEId($request);
        $persona = Persona::buscar($tipo, $id);
        abort_unless($this->historial->puedeVer($request->user(), $persona), 403, 'No tiene permisos para ver el historial de esta persona.');

        $desde = HistorialPersonaService::fecha($request->query('desde'));
        $hasta = HistorialPersonaService::fecha($request->query('hasta'));

        $pdf = Pdf::loadView('historial.pdf', [
            'persona' => $persona,
            'secciones' => $this->historial->secciones($persona, $desde, $hasta, paginar: false),
            'desde' => $desde,
            'hasta' => $hasta,
        ]);

        return $pdf->stream("historial-{$persona->tipo}-{$persona->id()}.pdf");
    }

    /**
     * El texto escrito coincide con el usuario de acceso (o el nombre del
     * tutor), sin importar mayúsculas ni espacios en los extremos.
     */
    public static function confirmacionCorrecta(string $escrito, Persona $persona): bool
    {
        return mb_strtolower(trim($escrito)) === mb_strtolower(trim($persona->textoConfirmacion()));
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
