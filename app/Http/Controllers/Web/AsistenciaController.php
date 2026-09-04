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

class AsistenciaController extends Controller
{
    public function __construct(private AccesoService $acceso) {}

    public function index(Request $request)
    {
        $usuario = $request->user();
        $cursosQuery = Curso::with(['maestro.usuario', 'casaCultura']);
        $cursos = $this->acceso->filtrarCursosPorRol($cursosQuery, $usuario)->get();

        $maestroFiltro = null;

        if ($request->filled('id_maestro')) {
            $maestroFiltro = Maestro::with('usuario')->findOrFail($request->integer('id_maestro'));
            $cursos = $cursos->where('id_maestro', $maestroFiltro->id_maestro)->values();
        }

        $registros = collect();
        $cursoSeleccionado = null;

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

    public function tomar(Request $request)
    {
        $usuario = $request->user();
        $cursosQuery = Curso::where('estado', 'ACTIVO');
        $cursos = $this->acceso->filtrarCursosPorRol($cursosQuery, $usuario)->get();

        $curso = null;
        $inscripciones = collect();
        $fecha = $request->input('fecha', now()->toDateString());
        $asistenciasPrevias = collect();

        if ($request->filled('id_curso')) {
            $curso = Curso::findOrFail($request->integer('id_curso'));

            if (! $this->acceso->puedeAccederCurso($usuario, $curso)) {
                abort(403, 'No tiene permisos sobre este curso.');
            }

            $inscripciones = Inscripcion::with('alumno.usuario')
                ->where('id_curso', $curso->id_curso)
                ->where('estado', 'ACTIVA')
                ->get();

            $asistenciasPrevias = Asistencia::whereIn('id_inscripcion', $inscripciones->pluck('id_inscripcion'))
                ->where('fecha_clase', $fecha)
                ->get()
                ->keyBy('id_inscripcion');
        }

        return view('asistencia.tomar', compact('cursos', 'curso', 'inscripciones', 'fecha', 'asistenciasPrevias'));
    }

    public function guardar(Request $request)
    {
        $data = $request->validate([
            'id_curso' => 'required|exists:curso,id_curso',
            'fecha_clase' => 'required|date',
            'presentes' => 'nullable|array',
            'presentes.*' => 'integer',
            'inscripciones' => 'required|array|min:1',
            'inscripciones.*' => 'integer|exists:inscripcion,id_inscripcion',
        ]);

        $curso = Curso::findOrFail($data['id_curso']);

        if (! $this->acceso->puedeAccederCurso($request->user(), $curso)) {
            abort(403, 'No tiene permisos sobre este curso.');
        }

        $presentes = collect($data['presentes'] ?? [])->map(fn ($v) => (int) $v)->all();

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

        $alumnos = Inscripcion::with('alumno.usuario')
            ->where('id_curso', $curso->id_curso)
            ->where('estado', '!=', 'RETIRADA')
            ->get()
            ->map(fn ($i) => trim($i->alumno->usuario->nombre.' '.$i->alumno->usuario->apellido))
            ->sort()
            ->values();

        $fecha = $request->input('fecha', now()->toDateString());

        $pdf = Pdf::loadView('asistencia.pdf', compact('curso', 'alumnos', 'fecha'))
            ->setPaper('letter', 'portrait');

        $nombreArchivo = 'lista-asistencia-'.\Illuminate\Support\Str::slug($curso->nombre_curso).'-'.$fecha.'.pdf';

        return $pdf->stream($nombreArchivo);
    }
}
