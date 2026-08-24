<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Alumno;
use App\Models\Curso;
use App\Models\Inscripcion;
use App\Models\Usuario;
use App\Services\AccesoService;
use App\Services\RegistroModificacionService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class InscripcionController extends Controller
{
    public function __construct(
        private AccesoService $acceso,
        private RegistroModificacionService $modificaciones,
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

    public function index(Request $request)
    {
        $usuario = $request->user();
        $query = Inscripcion::with(['alumno.usuario', 'curso.casaCultura']);
        $query = $this->acceso->filtrarInscripcionesPorRol($query, $usuario);

        if ($request->filled('estado')) {
            $query->where('estado', $request->estado);
        }

        $inscripciones = $query->orderByDesc('fecha_inscripcion')->get();

        return view('inscripciones.index', compact('inscripciones'));
    }

    public function show(Request $request, Inscripcion $inscripcion)
    {
        if (! $this->acceso->puedeAccederInscripcion($request->user(), $inscripcion)) {
            abort(403, 'No tiene permisos sobre esta inscripción.');
        }

        $inscripcion->load(['alumno.usuario', 'curso.casaCultura', 'pagos', 'asistencias', 'constancia']);
        $puedeVerComprobante = $this->puedeVerComprobante($request->user(), $inscripcion);

        return view('inscripciones.show', compact('inscripcion', 'puedeVerComprobante'));
    }

    public function comprobante(Request $request, Inscripcion $inscripcion)
    {
        $inscripcion->load(['alumno.usuario', 'curso.casaCultura', 'curso.maestro.usuario']);

        if (! $this->puedeVerComprobante($request->user(), $inscripcion)) {
            abort(403, 'El comprobante de inscripción solo está disponible para administradores y el director de esa casa de cultura.');
        }

        $pdf = Pdf::loadView('inscripciones.comprobante', compact('inscripcion'))->setPaper('letter', 'portrait');

        $nombreArchivo = 'comprobante-inscripcion-'.$inscripcion->numero_folio.'.pdf';

        return $pdf->stream($nombreArchivo);
    }

    public function create(Request $request)
    {
        $usuario = $request->user();
        $cursosQuery = Curso::with('casaCultura')->where('estado', 'ACTIVO');
        $cursos = $this->acceso->filtrarCursosPorRol($cursosQuery, $usuario)->get();
        $alumnos = Alumno::with('usuario')->get();

        return view('inscripciones.form', compact('cursos', 'alumnos'));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'id_alumno' => 'required|exists:alumno,id_alumno',
            'id_curso' => 'required|exists:curso,id_curso',
            'fecha_inscripcion' => 'required|date',
            'direccion_actual' => 'nullable|string|max:255',
            'situacion_pago' => 'required|in:PAGO_COMPLETO,BECADO,DESCUENTO',
        ]);

        $alumno = Alumno::with('usuario')->findOrFail($data['id_alumno']);
        $curso = Curso::findOrFail($data['id_curso']);

        if (! $this->acceso->puedeAccederCurso($request->user(), $curso) || $request->user()->rol === 'ALUMNO') {
            abort(403, 'No puede inscribir alumnos en un curso que no administra.');
        }

        if ($alumno->usuario && $alumno->usuario->fecha_nacimiento) {
            $data['edad_al_inscribirse'] = $alumno->usuario->fecha_nacimiento->age;
        }

        $data['monto_pagado'] = 0;
        $data['estado'] = 'ACTIVA';

        try {
            $inscripcion = DB::transaction(function () use ($data) {
                $inscripcion = Inscripcion::create($data + ['numero_folio' => 'TEMP-'.Str::random(12)]);
                $inscripcion->numero_folio = sprintf('FOLIO-%s-%04d', date('Y'), $inscripcion->id_inscripcion);
                $inscripcion->save();

                return $inscripcion;
            });
        } catch (QueryException $e) {
            if ($e->errorInfo[1] == 1062) {
                return back()->with('error', 'Este alumno ya está inscrito en este curso.')->withInput();
            }
            throw $e;
        }

        $this->modificaciones->registrar($request->user(), 'CREAR', 'Inscripcion', "Inscribió al alumno {$alumno->usuario->nombre} {$alumno->usuario->apellido} en el curso {$curso->nombre_curso} (folio {$inscripcion->numero_folio}).");

        return redirect()->route('inscripciones.show', $inscripcion)->with('exito', 'Inscripción registrada. Folio: '.$inscripcion->numero_folio);
    }

    public function update(Request $request, Inscripcion $inscripcion)
    {
        if (! $this->acceso->puedeAccederInscripcion($request->user(), $inscripcion)) {
            abort(403, 'No tiene permisos sobre esta inscripción.');
        }

        $data = $request->validate([
            'estado' => 'sometimes|required|in:ACTIVA,RETIRADA,COMPLETADA',
            'situacion_pago' => 'sometimes|required|in:PAGO_COMPLETO,BECADO,DESCUENTO',
        ]);

        $inscripcion->update($data);

        $this->modificaciones->registrar($request->user(), 'ACTUALIZAR', 'Inscripcion', "Actualizó la inscripción folio {$inscripcion->numero_folio}.");

        return back()->with('exito', 'Estado de la inscripción actualizado.');
    }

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
