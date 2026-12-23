<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Asistencia;
use App\Models\Constancia;
use App\Models\Inscripcion;
use App\Services\AccesoService;
use App\Services\RegistroModificacionService;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Panel web de constancias (reconocimientos) emitidas al terminar un curso.
 */
class ConstanciaController extends Controller
{
    /**
     * Recibe el servicio de alcance por rol y el que registra los cambios
     * en la bitácora (historial de modificaciones).
     */
    public function __construct(
        private AccesoService $acceso,
        private RegistroModificacionService $modificaciones,
    ) {}

    /**
     * Muestra las constancias que el rol puede ver, de la más reciente a la más antigua.
     */
    public function index(Request $request)
    {
        $usuario = $request->user();
        $query = Constancia::with(['inscripcion.alumno.usuario', 'inscripcion.curso.casaCultura']);

        if ($usuario->rol !== 'ADMINISTRADOR') {
            $query->whereHas('inscripcion', function ($q) use ($usuario) {
                $this->acceso->filtrarInscripcionesPorRol($q, $usuario);
            });
        }

        $constancias = $query->orderByDesc('fecha_emision')->get();

        return view('constancias.index', compact('constancias'));
    }

    /**
     * Muestra una constancia, solo a quien tiene acceso a su inscripción.
     */
    public function show(Request $request, Constancia $constancia)
    {
        if (! $this->acceso->puedeAccederInscripcion($request->user(), $constancia->inscripcion)) {
            abort(403, 'No tiene permisos sobre este reconocimiento.');
        }

        $constancia->load(['inscripcion.alumno.usuario', 'inscripcion.curso.casaCultura']);

        return view('constancias.show', compact('constancia'));
    }

    /**
     * Muestra el formulario con las inscripciones visibles que todavía no tienen constancia.
     */
    public function create(Request $request)
    {
        $usuario = $request->user();
        $inscripcionesQuery = Inscripcion::with(['alumno.usuario', 'curso'])->whereDoesntHave('constancia');
        $inscripciones = $this->acceso->filtrarInscripcionesPorRol($inscripcionesQuery, $usuario)->get();
        $seleccionada = $request->integer('id_inscripcion');

        return view('constancias.form', compact('inscripciones', 'seleccionada'));
    }

    /**
     * Emite la constancia: genera el código de verificación, guarda quién la firma,
     * calcula el porcentaje de asistencia y lo anota en la bitácora. Si la
     * inscripción ya tenía constancia muestra el error.
     */
    public function store(Request $request)
    {
        // Valida los datos recibidos; si algo falla, Laravel responde con los errores.
        $data = $request->validate([
            'id_inscripcion' => 'required|exists:inscripcion,id_inscripcion',
            'fecha_emision' => 'required|date',
        ]);

        $inscripcion = Inscripcion::with('curso')->findOrFail($data['id_inscripcion']);

        // Solo se emiten constancias de inscripciones a las que se tiene acceso.
        if (! $this->acceso->puedeAccederInscripcion($request->user(), $inscripcion)) {
            abort(403, 'No tiene permisos sobre esta inscripción.');
        }

        // Código único con el que cualquiera puede verificar la constancia.
        $data['codigo_verificacion'] = 'CONST-'.date('Y').'-'.Str::upper(Str::random(8));
        $data['firmado_por'] = $request->user()->id_usuario;

        // Porcentaje de asistencia: clases con presente entre el total de clases registradas.
        $total = Asistencia::where('id_inscripcion', $data['id_inscripcion'])->count();
        $presentes = Asistencia::where('id_inscripcion', $data['id_inscripcion'])->where('presente', true)->count();
        $data['porcentaje_asistencia'] = $total > 0 ? round($presentes * 100 / $total, 2) : null;

        // El error 1062 (clave duplicada) indica que la inscripción ya tenía constancia.
        try {
            $constancia = Constancia::create($data);
        } catch (QueryException $e) {
            if ($e->errorInfo[1] == 1062) {
                return back()->with('error', 'Esta inscripción ya tiene un reconocimiento emitido.')->withInput();
            }
            throw $e;
        }

        $inscripcion->loadMissing('alumno.usuario');
        $nombreAlumno = $inscripcion->alumno?->usuario ? "{$inscripcion->alumno->usuario->nombre} {$inscripcion->alumno->usuario->apellido}" : 'desconocido';
        $this->modificaciones->registrar($request->user(), 'CREAR', 'Constancia', "Emitió un reconocimiento para el alumno {$nombreAlumno} (folio {$inscripcion->numero_folio}).");

        return redirect()->route('constancias.show', $constancia)->with('exito', 'Reconocimiento emitido correctamente.');
    }

    /**
     * Elimina una constancia y lo anota en la bitácora.
     */
    public function destroy(Request $request, Constancia $constancia)
    {
        if (! $this->acceso->puedeAccederInscripcion($request->user(), $constancia->inscripcion)) {
            abort(403, 'No tiene permisos sobre este reconocimiento.');
        }

        $constancia->loadMissing('inscripcion.alumno.usuario');
        $nombreAlumno = $constancia->inscripcion?->alumno?->usuario ? "{$constancia->inscripcion->alumno->usuario->nombre} {$constancia->inscripcion->alumno->usuario->apellido}" : 'desconocido';

        $constancia->delete();

        $this->modificaciones->registrar($request->user(), 'ELIMINAR', 'Constancia', "Eliminó el reconocimiento del alumno {$nombreAlumno}.");

        return redirect()->route('constancias.index')->with('exito', 'Reconocimiento eliminado.');
    }
}
