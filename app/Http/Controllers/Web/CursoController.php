<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\CasaCultura;
use App\Models\Curso;
use App\Models\Maestro;
use App\Services\AccesoService;
use App\Services\CartaCompromisoCursoService;
use App\Services\CupoCursoService;
use App\Services\HorarioMaestroService;
use App\Services\RegistroModificacionService;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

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
        private CupoCursoService $cupo,
        private CartaCompromisoCursoService $cartas,
        private HorarioMaestroService $horario,
    ) {}

    /**
     * Muestra los cursos que el rol puede ver, con filtro opcional por estado.
     */
    public function index(Request $request)
    {
        $usuario = $request->user();
        $query = CupoCursoService::conInscritosActivos(Curso::with(['casaCultura', 'maestro.usuario']));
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
        $curso->inscritos_activos = $curso->inscripciones->where('estado', 'ACTIVA')->count();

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

        // Un maestro dado de baja no se asigna a cursos nuevos.
        if (Maestro::whereKey($data['id_maestro'])->whereHas('usuario', fn ($q) => $q->where('estado', 'ACTIVO'))->doesntExist()) {
            return back()->withErrors(['id_maestro' => 'Ese maestro está dado de baja.'])->withInput();
        }

        // Días de clase (tabla curso_dia) y, si el curso queda ACTIVO, sin
        // choque de horario con otro curso del mismo maestro.
        $dias = $data['dias'] ?? [];
        unset($data['dias']);

        $curso = DB::transaction(function () use ($data, $dias) {
            $this->horario->exigirSinChoque(['estado' => $data['estado'] ?? 'ACTIVO'] + $data, $dias);

            $curso = Curso::create($data);
            $curso->guardarDias($dias);

            return $curso;
        });

        $this->modificaciones->registrar($request->user(), 'CREAR', 'Curso', "Creó el curso {$curso->nombre_curso}.");
        $this->cartas->guardar($request, $curso, $request->user());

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

        [$casas, $maestros] = $this->opcionesFormulario($request->user(), $curso->id_maestro);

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

        // Se puede conservar al maestro actual aunque esté dado de baja, pero no
        // cambiar a otro maestro dado de baja.
        if ((int) $data['id_maestro'] !== (int) $curso->id_maestro
            && Maestro::whereKey($data['id_maestro'])->whereHas('usuario', fn ($q) => $q->where('estado', 'ACTIVO'))->doesntExist()) {
            return back()->withErrors(['id_maestro' => 'Ese maestro está dado de baja.'])->withInput();
        }

        $dias = $data['dias'] ?? [];
        unset($data['dias']);

        // El cupo no puede quedar por debajo de los inscritos activos (con la
        // fila del curso bloqueada para que no se cuele una inscripción) y, si
        // queda ACTIVO, no puede chocar con otro curso del mismo maestro.
        DB::transaction(function () use ($curso, $data, $dias) {
            $this->cupo->exigirCupoSuficiente($curso->id_curso, $data['cupo_maximo'] ?? null);
            $this->horario->exigirSinChoque(['estado' => $data['estado'] ?? $curso->estado] + $data, $dias, $curso->id_curso);
            $curso->update($data);
            $curso->guardarDias($dias);
        });

        $this->modificaciones->registrar($request->user(), 'ACTUALIZAR', 'Curso', "Actualizó el curso {$curso->nombre_curso}.");
        $this->cartas->guardar($request, $curso, $request->user());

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
        // La carta compromiso se valida aquí y la guarda CartaCompromisoCursoService.
        return Arr::except($request->validate([
            'nombre_curso' => ['required', 'string', 'max:150', self::REGEX_SOLO_LETRAS],
            'disciplina_artistica' => 'nullable|string|max:100',
            'id_casa_cultura' => 'required|exists:casa_cultura,id_casa_cultura',
            'id_maestro' => 'required|exists:maestro,id_maestro',
            'fecha_inicio' => 'nullable|date',
            'fecha_fin' => 'nullable|date|after_or_equal:fecha_inicio',
            'dias' => 'nullable|array',
            'dias.*' => 'distinct|in:'.implode(',', array_keys(Curso::DIAS)),
            'hora_inicio' => 'nullable',
            'hora_fin' => 'nullable',
            'periodo' => 'required|in:ENERO-JULIO,JULIO-AGOSTO,AGOSTO-DICIEMBRE',
            'cupo_maximo' => 'nullable|integer|min:1',
            'costo_inscripcion' => 'nullable|numeric|min:0',
            'estado' => 'nullable|in:ACTIVO,FINALIZADO,CANCELADO',
            ...$this->cartas->reglas(),
        ], self::MENSAJES_SOLO_LETRAS), CartaCompromisoCursoService::CAMPO);
    }

    /**
     * Descarga la carta compromiso del curso: solo quien puede ver el curso
     * (cada casa ve solo los suyos).
     */
    public function cartaCompromiso(Request $request, Curso $curso)
    {
        if (! $this->acceso->puedeAccederCurso($request->user(), $curso)) {
            abort(403, 'No tiene permisos sobre este curso.');
        }

        $ruta = $this->cartas->rutaExistente($curso);
        if ($ruta === null) {
            abort(404, 'El curso no tiene carta compromiso cargada.');
        }

        return Storage::disk('local')->response($ruta);
    }

    /**
     * Casas y maestros para los selectores del formulario: el DIRECTOR solo ve
     * los de su casa; el resto ve todos. Los maestros dados de baja no aparecen.
     */
    private function opcionesFormulario($usuario, ?int $idMaestroActual = null): array
    {
        // Solo maestros activos (y el actual del curso, aunque esté dado de baja).
        $activos = fn ($q) => $q->where(fn ($q) => $q->whereHas('usuario', fn ($u) => $u->where('estado', 'ACTIVO'))
            ->when($idMaestroActual, fn ($q) => $q->orWhere('id_maestro', $idMaestroActual)));

        if ($usuario->rol === 'DIRECTOR') {
            $idCasa = $this->acceso->casaDelDirector($usuario);
            $casas = CasaCultura::where('id_casa_cultura', $idCasa)->get();
            $maestros = Maestro::with('usuario')->where('id_casa_cultura', $idCasa)->tap($activos)->get();
        } else {
            $casas = CasaCultura::orderBy('nombre')->get();
            $maestros = Maestro::with('usuario')->tap($activos)->get();
        }

        return [$casas, $maestros];
    }
}
