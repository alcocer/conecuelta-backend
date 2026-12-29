<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Asistencia;
use App\Models\Curso;
use App\Models\Inscripcion;
use App\Models\Maestro;
use App\Services\AccesoService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;

/**
 * Panel web de asistencia: consultar, pasar lista por fecha e imprimir la lista en PDF.
 */
class AsistenciaController extends Controller
{
    /**
     * Recibe el servicio que decide qué registros puede ver cada rol.
     */
    public function __construct(private AccesoService $acceso) {}

    /**
     * Muestra los cursos que el rol puede ver (filtro opcional por maestro) y,
     * si se elige un curso, su historial de asistencia de la fecha más reciente
     * a la más antigua.
     */
    public function index(Request $request)
    {
        $usuario = $request->user();
        // Cursos que el usuario puede ver, para el selector.
        $cursosQuery = Curso::with(['maestro.usuario', 'casaCultura']);
        $cursos = $this->acceso->filtrarCursosPorRol($cursosQuery, $usuario)->get();

        $maestroFiltro = null;

        // Filtro opcional por maestro.
        if ($request->filled('id_maestro')) {
            // Solo se puede filtrar por un maestro que el usuario puede ver (404 si no).
            $maestroFiltro = $this->acceso->filtrarMaestrosPorRol(Maestro::with('usuario'), $usuario)
                ->findOrFail($request->integer('id_maestro'));
            $cursos = $cursos->where('id_maestro', $maestroFiltro->id_maestro)->values();
        }

        $registros = collect();
        $cursoSeleccionado = null;

        // Historial de asistencia del curso elegido, si el usuario tiene acceso a él.
        if ($request->filled('id_curso')) {
            $cursoSeleccionado = Curso::findOrFail($request->integer('id_curso'));

            if (! $this->acceso->puedeAccederCurso($usuario, $cursoSeleccionado)) {
                abort(403, 'No tiene permisos sobre este curso.');
            }

            $registros = Asistencia::with('inscripcion.alumno.usuario')
                ->whereHas('inscripcion', fn ($q) => $q->where('id_curso', $cursoSeleccionado->id_curso))
                ->orderByDesc('fecha_clase')
                ->get();
        }

        return view('asistencia.index', compact('cursos', 'registros', 'cursoSeleccionado', 'maestroFiltro'));
    }

    /**
     * Pantalla para pasar lista: con el curso y la fecha elegidos muestra los
     * alumnos con inscripción activa y marca los que ya tenían asistencia
     * guardada ese día.
     */
    public function tomar(Request $request)
    {
        $usuario = $request->user();
        // Solo los cursos activos que el usuario puede ver.
        $cursosQuery = Curso::where('estado', 'ACTIVO');
        $cursos = $this->acceso->filtrarCursosPorRol($cursosQuery, $usuario)->get();

        $curso = null;
        $inscripciones = collect();
        // Si no se elige fecha, se usa la de hoy.
        $fecha = $request->input('fecha', now()->toDateString());
        $asistenciasPrevias = collect();

        // Con un curso elegido se cargan sus alumnos activos.
        if ($request->filled('id_curso')) {
            $curso = Curso::findOrFail($request->integer('id_curso'));

            if (! $this->acceso->puedeAccederCurso($usuario, $curso)) {
                abort(403, 'No tiene permisos sobre este curso.');
            }

            $inscripciones = Inscripcion::with('alumno.usuario')
                ->where('id_curso', $curso->id_curso)
                ->where('estado', 'ACTIVA')
                ->get();

            // Asistencia ya guardada ese día, para mostrar las casillas marcadas.
            $asistenciasPrevias = Asistencia::whereIn('id_inscripcion', $inscripciones->pluck('id_inscripcion'))
                ->where('fecha_clase', $fecha)
                ->get()
                ->keyBy('id_inscripcion');
        }

        return view('asistencia.tomar', compact('cursos', 'curso', 'inscripciones', 'fecha', 'asistenciasPrevias'));
    }

    /**
     * Guarda la lista: por cada inscripción crea o actualiza el registro de esa
     * fecha como presente o ausente, y regresa a la misma pantalla.
     */
    public function guardar(Request $request)
    {
        // Valida los datos recibidos; si algo falla, Laravel responde con los errores.
        $data = $request->validate([
            'id_curso' => 'required|exists:curso,id_curso',
            'fecha_clase' => 'required|date',
            'presentes' => 'nullable|array',
            'presentes.*' => 'integer',
            'inscripciones' => 'required|array|min:1',
            'inscripciones.*' => 'integer|exists:inscripcion,id_inscripcion',
        ]);

        $curso = Curso::findOrFail($data['id_curso']);

        // Solo se guarda la lista de un curso al que se tiene acceso.
        if (! $this->acceso->puedeAccederCurso($request->user(), $curso)) {
            abort(403, 'No tiene permisos sobre este curso.');
        }

        // Ids de las inscripciones marcadas como presentes.
        $presentes = collect($data['presentes'] ?? [])->map(fn ($v) => (int) $v)->all();

        // Todas las inscripciones enviadas tienen que ser de este curso: no se puede
        // marcar asistencia en inscripciones de otro curso u otra casa.
        $idsEnviados = collect($data['inscripciones'])->map(fn ($v) => (int) $v)->unique();
        $idsDelCurso = Inscripcion::where('id_curso', $curso->id_curso)->whereIn('id_inscripcion', $idsEnviados)->count();
        if ($idsDelCurso !== $idsEnviados->count()) {
            abort(403, 'No tiene permisos sobre esas inscripciones.');
        }

        // Cada alumno de la lista queda como presente o ausente en esa fecha (crea o actualiza).
        foreach ($data['inscripciones'] as $idInscripcion) {
            $idInscripcion = (int) $idInscripcion;

            Asistencia::updateOrCreate(
                ['id_inscripcion' => $idInscripcion, 'fecha_clase' => $data['fecha_clase']],
                ['presente' => in_array($idInscripcion, $presentes, true)]
            );
        }

        return redirect()->route('asistencia.tomar', ['id_curso' => $curso->id_curso, 'fecha' => $data['fecha_clase']])
            ->with('exito', 'Asistencia guardada para el '.$data['fecha_clase'].'.');
    }

    /**
     * Lista de asistencia en PDF: nombre del curso y los alumnos inscritos
     * (activos o que ya completaron el curso; se excluyen los retirados),
     * para imprimir y pasar lista a mano.
     */
    public function pdf(Request $request)
    {
        $usuario = $request->user();
        $curso = Curso::with(['casaCultura', 'maestro.usuario'])->findOrFail($request->integer('id_curso'));

        if (! $this->acceso->puedeAccederCurso($usuario, $curso)) {
            abort(403, 'No tiene permisos sobre este curso.');
        }

        // Nombre de cada alumno y si tiene alergias: la lista solo lo marca
        // ("ver ficha"), sin el detalle, que es un dato de salud.
        $alumnos = Inscripcion::with('alumno.usuario')
            ->where('id_curso', $curso->id_curso)
            ->where('estado', '!=', 'RETIRADA')
            ->get()
            ->map(fn ($i) => [
                'nombre' => trim($i->alumno->usuario->nombre.' '.$i->alumno->usuario->apellido),
                'alergia' => $i->alumno->tiene_alergia === true,
            ])
            ->sortBy('nombre')
            ->values();

        // La hoja sirve para 10 clases: solo lleva la fecha en que se imprime.
        $fechaImpresion = now()->format('d/m/Y');

        // Carta horizontal, para que quepan las 10 columnas sin cortar los nombres.
        $pdf = Pdf::loadView('asistencia.pdf', compact('curso', 'alumnos', 'fechaImpresion'))
            ->setPaper('letter', 'landscape');

        $nombreArchivo = 'lista-asistencia-'.\Illuminate\Support\Str::slug($curso->nombre_curso).'-'.now()->toDateString().'.pdf';

        return $pdf->stream($nombreArchivo);
    }
}
