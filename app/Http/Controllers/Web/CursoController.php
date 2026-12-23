<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\CasaCultura;
use App\Models\Curso;
use App\Models\Maestro;
use App\Services\AccesoService;
use App\Services\RegistroModificacionService;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;

/**
 * Panel web de cursos (talleres). El DIRECTOR gestiona los de su casa y el
 * MAESTRO consulta los que imparte.
 */
class CursoController extends Controller
{
    private const REGEX_SOLO_LETRAS = 'regex:/^[A-Za-zÁÉÍÓÚÜÑáéíóúüñ\s]+$/u';

    private const MENSAJES_SOLO_LETRAS = [
        'nombre_curso.regex' => 'El nombre del curso solo debe contener letras.',
    ];

    /**
     * Recibe el servicio de alcance por rol y el que registra los cambios
     * en la bitácora (historial de modificaciones).
     */
    public function __construct(
        private AccesoService $acceso,
        private RegistroModificacionService $modificaciones,
    ) {}

    /**
     * Muestra los cursos que el rol puede ver, con filtro opcional por estado.
     */
    public function index(Request $request)
    {
        $usuario = $request->user();
        $query = Curso::with(['casaCultura', 'maestro.usuario']);
        $query = $this->acceso->filtrarCursosPorRol($query, $usuario);

        if ($request->filled('estado')) {
            $query->where('estado', $request->estado);
        }

        $cursos = $query->orderBy('nombre_curso')->get();

        return view('cursos.index', compact('cursos'));
    }

    /**
     * Muestra un curso con su casa, maestro y alumnos inscritos.
     */
    public function show(Request $request, Curso $curso)
    {
        if (! $this->acceso->puedeAccederCurso($request->user(), $curso)) {
            abort(403, 'No tiene permisos sobre este curso.');
        }

        $curso->load(['casaCultura', 'maestro.usuario', 'inscripciones.alumno.usuario']);

        return view('cursos.show', compact('curso'));
    }

    /**
     * Muestra el formulario vacío con las casas y maestros que el usuario puede elegir.
     */
    public function create(Request $request)
    {
        [$casas, $maestros] = $this->opcionesFormulario($request->user());

        return view('cursos.form', ['curso' => new Curso, 'casas' => $casas, 'maestros' => $maestros]);
    }

    /**
     * Crea el curso si la casa es del usuario y el maestro pertenece a esa casa,
     * y lo anota en la bitácora.
     */
    public function store(Request $request)
    {
        $data = $this->validarDatos($request);

        if (! $this->acceso->puedeAccederCasa($request->user(), $data['id_casa_cultura'])) {
            abort(403, 'No puede crear cursos para una casa de cultura que no dirige.');
        }

        if (Maestro::where('id_maestro', $data['id_maestro'])->where('id_casa_cultura', $data['id_casa_cultura'])->doesntExist()) {
            return back()->withErrors(['id_maestro' => 'Ese maestro no pertenece a la casa de cultura seleccionada.'])->withInput();
        }

        $curso = Curso::create($data);

        $this->modificaciones->registrar($request->user(), 'CREAR', 'Curso', "Creó el curso {$curso->nombre_curso}.");

        return redirect()->route('cursos.index')->with('exito', 'Curso creado correctamente.');
    }

    /**
     * Muestra el formulario de edición del curso.
     */
    public function edit(Request $request, Curso $curso)
    {
        if (! $this->acceso->puedeAccederCurso($request->user(), $curso)) {
            abort(403, 'No tiene permisos sobre este curso.');
        }

        [$casas, $maestros] = $this->opcionesFormulario($request->user());

        return view('cursos.form', ['curso' => $curso, 'casas' => $casas, 'maestros' => $maestros]);
    }

    /**
     * Guarda los cambios del curso (sin moverlo a una casa ajena) y los anota en la bitácora.
     */
    public function update(Request $request, Curso $curso)
    {
        if (! $this->acceso->puedeAccederCurso($request->user(), $curso)) {
            abort(403, 'No tiene permisos sobre este curso.');
        }

        $data = $this->validarDatos($request);

        if (! $this->acceso->puedeAccederCasa($request->user(), $data['id_casa_cultura'])) {
            abort(403, 'No puede mover el curso a una casa de cultura que no dirige.');
        }

        // El maestro tiene que trabajar en la misma casa del curso.
        if (Maestro::where('id_maestro', $data['id_maestro'])->where('id_casa_cultura', $data['id_casa_cultura'])->doesntExist()) {
            return back()->withErrors(['id_maestro' => 'Ese maestro no pertenece a la casa de cultura seleccionada.'])->withInput();
        }

        $curso->update($data);

        $this->modificaciones->registrar($request->user(), 'ACTUALIZAR', 'Curso', "Actualizó el curso {$curso->nombre_curso}.");

        return redirect()->route('cursos.index')->with('exito', 'Curso actualizado.');
    }

    /**
     * Elimina el curso; si tiene inscripciones muestra el error. Lo anota en la bitácora.
     */
    public function destroy(Request $request, Curso $curso)
    {
        if (! $this->acceso->puedeAccederCurso($request->user(), $curso)) {
            abort(403, 'No tiene permisos sobre este curso.');
        }

        $nombre = $curso->nombre_curso;

        try {
            $curso->delete();
        } catch (QueryException $e) {
            return back()->with('error', 'No se puede eliminar: el curso tiene inscripciones asociadas.');
        }

        $this->modificaciones->registrar($request->user(), 'ELIMINAR', 'Curso', "Eliminó el curso {$nombre}.");

        return redirect()->route('cursos.index')->with('exito', 'Curso eliminado.');
    }

    /**
     * Reglas de validación comunes a alta y edición (el nombre del curso solo admite letras).
     */
    private function validarDatos(Request $request): array
    {
        return $request->validate([
            'nombre_curso' => ['required', 'string', 'max:150', self::REGEX_SOLO_LETRAS],
            'disciplina_artistica' => 'nullable|string|max:100',
            'id_casa_cultura' => 'required|exists:casa_cultura,id_casa_cultura',
            'id_maestro' => 'required|exists:maestro,id_maestro',
            'fecha_inicio' => 'nullable|date',
            'fecha_fin' => 'nullable|date|after_or_equal:fecha_inicio',
            'dias_clase' => 'nullable|string|max:100',
            'hora_inicio' => 'nullable',
            'hora_fin' => 'nullable',
            'periodo' => 'required|in:ENERO-JULIO,JULIO-AGOSTO,AGOSTO-DICIEMBRE',
            'cupo_maximo' => 'nullable|integer|min:1',
            'costo_inscripcion' => 'nullable|numeric|min:0',
            'estado' => 'nullable|in:ACTIVO,FINALIZADO,CANCELADO',
        ], self::MENSAJES_SOLO_LETRAS);
    }

    /**
     * Casas y maestros para los selectores del formulario: el DIRECTOR solo ve
     * los de su casa; el resto ve todos.
     */
    private function opcionesFormulario($usuario): array
    {
        if ($usuario->rol === 'DIRECTOR') {
            $idCasa = $this->acceso->casaDelDirector($usuario);
            $casas = CasaCultura::where('id_casa_cultura', $idCasa)->get();
            $maestros = Maestro::with('usuario')->where('id_casa_cultura', $idCasa)->get();
        } else {
            $casas = CasaCultura::orderBy('nombre')->get();
            $maestros = Maestro::with('usuario')->get();
        }

        return [$casas, $maestros];
    }
}
