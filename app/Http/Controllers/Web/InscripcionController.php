<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Alumno;
use App\Models\Curso;
use App\Models\Inscripcion;
use App\Models\Usuario;
use App\Services\AccesoService;
use App\Services\CobroInscripcionService;
use App\Services\CupoCursoService;
use App\Services\HorarioAlumnoService;
use App\Services\ReactivacionInscripcionService;
use App\Services\RegistroModificacionService;
use App\Services\RegistroPagoService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Panel web de inscripciones de alumnos a cursos, con folio y comprobante
 * en PDF.
 */
class InscripcionController extends Controller
{
    /**
     * Recibe el servicio de alcance por rol y el que registra los cambios
     * en la bitácora (historial de modificaciones).
     */
    public function __construct(
        private AccesoService $acceso,
        private RegistroModificacionService $modificaciones,
        private CobroInscripcionService $cobro,
        private CupoCursoService $cupo,
        private RegistroPagoService $pagos,
        private HorarioAlumnoService $horario,
        private ReactivacionInscripcionService $reactivacion,
    ) {}

    /**
     * El comprobante de inscripción es más restringido que el resto de la
     * pantalla: solo ADMINISTRADOR y el DIRECTOR de la casa donde se inscribió
     * (ni el MAESTRO del curso ni el propio alumno pueden verlo).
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
     * Muestra las inscripciones que el rol puede ver, con filtro opcional por estado.
     */
    public function index(Request $request)
    {
        $usuario = $request->user();
        $query = Inscripcion::with(['alumno.usuario', 'curso.casaCultura', 'pagos']);
        $query = $this->acceso->filtrarInscripcionesPorRol($query, $usuario);

        if ($request->filled('estado')) {
            $query->where('estado', $request->estado);
        }

        $inscripciones = $query->orderByDesc('fecha_inscripcion')->get();

        return view('inscripciones.index', compact('inscripciones'));
    }

    /**
     * Muestra una inscripción con sus pagos y asistencia, e indica si se puede ver el comprobante.
     */
    public function show(Request $request, Inscripcion $inscripcion)
    {
        if (! $this->acceso->puedeAccederInscripcion($request->user(), $inscripcion)) {
            abort(403, 'No tiene permisos sobre esta inscripción.');
        }

        $inscripcion->load(['alumno.usuario', 'curso.casaCultura', 'pagos', 'asistencias', 'constancia']);
        $puedeVerComprobante = $this->puedeVerComprobante($request->user(), $inscripcion);

        return view('inscripciones.show', compact('inscripcion', 'puedeVerComprobante'));
    }

    /**
     * Genera y muestra el comprobante de inscripción en PDF (solo ADMINISTRADOR y el director de la casa).
     */
    public function comprobante(Request $request, Inscripcion $inscripcion)
    {
        $inscripcion->load(['alumno.usuario', 'alumno.tutor', 'curso.casaCultura', 'curso.maestro.usuario', 'pagos']);

        if (! $this->puedeVerComprobante($request->user(), $inscripcion)) {
            abort(403, 'El comprobante de inscripción solo está disponible para administradores y el director de esa casa de cultura.');
        }

        $pdf = Pdf::loadView('inscripciones.comprobante', compact('inscripcion'))->setPaper('letter', 'portrait');

        $nombreArchivo = 'comprobante-inscripcion-'.$inscripcion->numero_folio.'.pdf';

        return $pdf->stream($nombreArchivo);
    }

    /**
     * Muestra el formulario con los cursos activos que el usuario puede usar y los alumnos.
     */
    public function create(Request $request)
    {
        $usuario = $request->user();
        $cursosQuery = CupoCursoService::conInscritosActivos(Curso::with('casaCultura')->where('estado', 'ACTIVO'));
        // No se ofrecen los cursos que ya llenaron su cupo; a cada uno se le
        // anotan los lugares disponibles (null = sin límite).
        $cursos = $this->acceso->filtrarCursosPorRol($cursosQuery, $usuario)->get()
            ->each(fn ($curso) => $curso->lugares_disponibles = $this->cupo->lugaresDisponibles($curso))
            ->reject(fn ($curso) => $curso->lugares_disponibles === 0)
            ->values();
        // Solo los alumnos activos de la casa del usuario.
        $alumnos = $this->acceso->filtrarAlumnosPorRol(Alumno::with('usuario'), $usuario)
            ->whereHas('usuario', fn ($q) => $q->where('estado', 'ACTIVO'))->get();
        // Cursos que chocan con el horario de cada alumno: se marcan como no
        // disponibles al elegir al alumno.
        $choques = $this->horario->cursosQueChocan($cursos, $alumnos);
        // El botón "Registrar pago" solo lo ve quien puede registrar pagos.
        $puedeRegistrarPago = $this->pagos->puedeRegistrar($usuario);

        return view('inscripciones.form', compact('cursos', 'alumnos', 'choques', 'puedeRegistrarPago'));
    }

    /**
     * Inscribe al alumno: calcula su edad, crea la inscripción y su folio
     * FOLIO-<año>-<id> en una transacción, y lo anota en la bitácora. Si ya estaba
     * inscrito en ese curso muestra el error. Con el apartado "Registrar pago"
     * abierto (registrar_pago=1) registra también el pago, con las reglas del
     * módulo de Pagos y en la misma transacción: si el pago no es válido no se
     * guarda ninguno de los dos.
     */
    public function store(Request $request)
    {
        $conPago = $request->boolean('registrar_pago');

        // Solo quien puede registrar pagos puede cobrar desde aquí.
        if ($conPago && ! $this->pagos->puedeRegistrar($request->user())) {
            abort(403, RegistroPagoService::MENSAJE_SIN_PERMISO);
        }

        // Valida los datos recibidos; si algo falla, Laravel responde con los errores.
        $data = $request->validate([
            'id_alumno' => ['required', 'exists:alumno,id_alumno', $this->acceso->reglaAlumnoActivo()],
            'id_curso' => 'required|exists:curso,id_curso',
            'fecha_inscripcion' => 'nullable|date',
            'situacion_pago' => 'required|in:PAGO_COMPLETO,BECADO,DESCUENTO',
            'costo_acordado' => 'nullable|numeric|min:0',
            ...($conPago ? $this->pagos->reglas('pago.') : []),
        ], $this->pagos->mensajes('pago.'));
        $datosPago = $conPago ? $data['pago'] : null;
        unset($data['pago']);

        $alumno = Alumno::with('usuario')->findOrFail($data['id_alumno']);
        $curso = Curso::findOrFail($data['id_curso']);

        // Solo puede inscribir quien administra el curso (nunca un alumno).
        if (! $this->acceso->puedeAccederCurso($request->user(), $curso) || $request->user()->rol === 'ALUMNO') {
            abort(403, 'No puede inscribir alumnos en un curso que no administra.');
        }

        // El alumno tiene que ser de la misma casa que el curso (y de la casa del director).
        if (! $this->acceso->puedeInscribir($request->user(), $alumno, $curso)) {
            abort(403, 'No puede inscribir a un alumno de otra casa de cultura.');
        }

        // Si ya se había retirado de este curso, en lugar de "ya está inscrito"
        // se ofrece reactivar su inscripción (botón "Reactivar inscripción").
        // Activa o completada, sigue el aviso de siempre.
        if ($existente = $this->reactivacion->existenteDe($alumno->id_alumno, $curso->id_curso)) {
            if ($existente->estado !== 'RETIRADA') {
                return back()->with('error', ReactivacionInscripcionService::MENSAJE_YA_INSCRITO)->withInput();
            }

            return back()->withInput()->with('inscripcion_retirada', [
                'id' => $existente->id_inscripcion,
                'mensaje' => ReactivacionInscripcionService::mensajeRetirada($existente),
            ]);
        }

        // Fecha (por defecto el inicio del curso, nunca antes) y costo acordado
        // según la situación de pago (ver CobroInscripcionService).
        $data['fecha_inscripcion'] = $this->cobro->fechaInscripcion($curso, $data['fecha_inscripcion'] ?? null);
        $data['costo_acordado'] = $this->cobro->costoAcordado($curso, $data['situacion_pago'], $data['costo_acordado'] ?? null);

        // Con beca completa no hay pago que registrar.
        if ($conPago) {
            $this->pagos->exigirCosto($data['costo_acordado']);
        }

        // Se guarda la edad que tenía el alumno en la fecha de inscripción.
        $data['edad_al_inscribirse'] = Inscripcion::edadAl($alumno->usuario?->fecha_nacimiento, $data['fecha_inscripcion']);

        // Una inscripción nueva empieza activa y sin pagos (el pago, si viene, lo suma).
        $data['monto_pagado'] = 0;
        $data['estado'] = 'ACTIVA';

        // El folio definitivo usa el id de la inscripción, así que primero se guarda
        // con un folio temporal y luego se reemplaza. El error 1062 (duplicado)
        // indica que el alumno ya estaba inscrito en ese curso.
        $pago = null;
        try {
            $inscripcion = DB::transaction(function () use ($data, $curso, $datosPago, $request, &$pago) {
                // Cupo máximo, con la fila del curso bloqueada.
                $this->cupo->exigirLugar((int) $data['id_curso']);
                // Sin choques con el horario de sus otras inscripciones activas.
                $this->horario->exigirSinChoque($curso, (int) $data['id_alumno']);

                $inscripcion = Inscripcion::create($data + ['numero_folio' => 'TEMP-'.Str::random(12)]);
                $inscripcion->numero_folio = sprintf('FOLIO-%s-%04d', date('Y'), $inscripcion->id_inscripcion);
                $inscripcion->save();

                // El pago, con las mismas reglas que en el módulo de Pagos. Si
                // falla, se deshace también la inscripción.
                if ($datosPago !== null) {
                    $pago = $this->pagos->registrar($inscripcion, $datosPago, $request->user(), 'pago.');
                }

                return $inscripcion;
            });
        } catch (QueryException $e) {
            if ($e->errorInfo[1] == 1062) {
                return back()->with('error', ReactivacionInscripcionService::MENSAJE_YA_INSCRITO)->withInput();
            }
            throw $e;
        }

        $this->modificaciones->registrar($request->user(), 'CREAR', 'Inscripcion', "Inscribió al alumno {$alumno->usuario->nombre} {$alumno->usuario->apellido} en el curso {$curso->nombre_curso} (folio {$inscripcion->numero_folio}).");

        if ($pago) {
            $this->pagos->anotarEnBitacora($request->user(), $pago, $inscripcion->numero_folio);

            return redirect()->route('inscripciones.show', $inscripcion)
                ->with('exito', 'Inscripción y pago registrados. Folio: '.$inscripcion->numero_folio)
                ->with('ofrecer_comprobante', true);
        }

        return redirect()->route('inscripciones.show', $inscripcion)->with('exito', 'Inscripción registrada. Folio: '.$inscripcion->numero_folio);
    }

    /**
     * Botón "Reactivar inscripción" de Nueva inscripción: vuelve a poner
     * ACTIVA una inscripción RETIRADA, con las reglas de una inscripción
     * nueva (curso activo, cupo y choque de horario). Conserva su pago, si lo
     * tenía, y lo anota en la bitácora. Si no se puede, vuelve a mostrar el
     * aviso con el motivo.
     */
    public function reactivar(Request $request, Inscripcion $inscripcion)
    {
        if (! $this->acceso->puedeAccederInscripcion($request->user(), $inscripcion)) {
            abort(403, 'No tiene permisos sobre esta inscripción.');
        }

        try {
            $inscripcion = $this->reactivacion->reactivar($inscripcion);
        } catch (ValidationException $e) {
            return redirect()->route('inscripciones.create')
                ->withErrors($e->errors())
                ->withInput(['id_alumno' => $inscripcion->id_alumno, 'id_curso' => $inscripcion->id_curso])
                ->with('inscripcion_retirada', [
                    'id' => $inscripcion->id_inscripcion,
                    'mensaje' => ReactivacionInscripcionService::mensajeRetirada($inscripcion),
                ]);
        }

        $inscripcion->load(['alumno.usuario', 'curso']);
        $this->modificaciones->registrar($request->user(), 'ACTUALIZAR', 'Inscripcion', "Reactivó la inscripción del alumno {$inscripcion->alumno->usuario->nombre} {$inscripcion->alumno->usuario->apellido} en el curso {$inscripcion->curso->nombre_curso} (folio {$inscripcion->numero_folio}).");

        return redirect()->route('inscripciones.show', $inscripcion)->with('exito', 'Inscripción reactivada. Folio: '.$inscripcion->numero_folio);
    }

    /**
     * Actualiza el estado o la situación de pago (con su costo acordado) de la
     * inscripción y lo anota en la bitácora. Si ya tiene su pago, el costo
     * acordado no puede cambiar.
     */
    public function update(Request $request, Inscripcion $inscripcion)
    {
        if (! $this->acceso->puedeAccederInscripcion($request->user(), $inscripcion)) {
            abort(403, 'No tiene permisos sobre esta inscripción.');
        }

        $data = $request->validate([
            'estado' => 'sometimes|required|in:ACTIVA,RETIRADA,COMPLETADA',
            'situacion_pago' => 'sometimes|required|in:PAGO_COMPLETO,BECADO,DESCUENTO',
            'costo_acordado' => 'nullable|numeric|min:0',
        ]);

        $data = $this->cobro->datosAlEditar($inscripcion, $data);

        // Al retirarla se guarda la fecha de retiro, y al reactivarla se vacía.
        $data = ReactivacionInscripcionService::conFechaDeRetiro($inscripcion, $data);

        // Reactivar una inscripción (pasarla a ACTIVA) ocupa un lugar: se
        // revisa el cupo con la fila del curso bloqueada, y que no choque con
        // el horario de las otras inscripciones activas del alumno. Una
        // RETIRADA, además, solo vuelve si el curso sigue activo.
        DB::transaction(function () use ($inscripcion, $data) {
            if (($data['estado'] ?? null) === 'ACTIVA' && $inscripcion->estado === 'RETIRADA') {
                $this->reactivacion->exigirReglas($inscripcion);
            } elseif (($data['estado'] ?? null) === 'ACTIVA' && $inscripcion->estado !== 'ACTIVA') {
                $this->cupo->exigirLugar((int) $inscripcion->id_curso, 'estado');
                $this->horario->exigirSinChoque($inscripcion->curso, (int) $inscripcion->id_alumno, 'estado', $inscripcion->id_inscripcion);
            }

            $inscripcion->update($data);
        });

        $this->modificaciones->registrar($request->user(), 'ACTUALIZAR', 'Inscripcion', "Actualizó la inscripción folio {$inscripcion->numero_folio}.");

        return back()->with('exito', 'Estado de la inscripción actualizado.');
    }

    /**
     * Elimina la inscripción; si tiene registros asociados muestra el error. Lo anota en la bitácora.
     */
    public function destroy(Request $request, Inscripcion $inscripcion)
    {
        if (! $this->acceso->puedeAccederInscripcion($request->user(), $inscripcion)) {
            abort(403, 'No tiene permisos sobre esta inscripción.');
        }

        $inscripcion->loadMissing('alumno.usuario');
        $folio = $inscripcion->numero_folio;
        $nombreAlumno = $inscripcion->alumno?->usuario ? "{$inscripcion->alumno->usuario->nombre} {$inscripcion->alumno->usuario->apellido}" : 'desconocido';

        try {
            $inscripcion->delete();
        } catch (QueryException $e) {
            return back()->with('error', 'No se puede eliminar: esta inscripción tiene pagos o un reconocimiento asociados. Elimínelos primero desde esta misma página.');
        }

        $this->modificaciones->registrar($request->user(), 'ELIMINAR', 'Inscripcion', "Eliminó la inscripción folio {$folio} del alumno {$nombreAlumno}.");

        return redirect()->route('inscripciones.index')->with('exito', 'Inscripción eliminada.');
    }
}
