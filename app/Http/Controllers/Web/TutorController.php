<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Alumno;
use App\Models\CasaCultura;
use App\Models\Tutor;
use App\Services\AccesoService;
use App\Services\BajaPersonaService;
use App\Services\DatosPersonalesService;
use App\Services\DireccionService;
use App\Services\RegistroModificacionService;
use App\Support\FiltroEstado;
use App\Support\Persona;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Panel web de tutores (padre, madre o responsable) de los alumnos. Cada
 * tutor pertenece a una casa de cultura y solo lo ve el director de esa casa.
 */
class TutorController extends Controller
{
    private const REGEX_SOLO_LETRAS = 'regex:/^[A-Za-zÁÉÍÓÚÜÑáéíóúüñ\s]+$/u';

    private const MENSAJES_SOLO_LETRAS = [
        'nombre.regex' => 'El nombre solo debe contener letras.',
        'apellido_paterno.regex' => 'El apellido paterno solo debe contener letras.',
        'apellido_materno.regex' => 'El apellido materno solo debe contener letras.',
    ];

    /**
     * Recibe el servicio de alcance por rol y el de bitácora.
     */
    public function __construct(
        private AccesoService $acceso,
        private RegistroModificacionService $modificaciones,
        private BajaPersonaService $bajas,
        private DatosPersonalesService $datosPersonales,
    ) {}

    /**
     * Muestra la lista de tutores de la casa del usuario (todas si es administrador).
     */
    public function index(Request $request)
    {
        $estado = FiltroEstado::valor($request->query('estado'));
        $tutores = FiltroEstado::aplicar($this->acceso->filtrarTutoresPorRol(Tutor::query(), $request->user()), $estado, null)
            ->withCount('alumnos')->orderBy('nombre')->get();

        return view('tutores.index', compact('tutores', 'estado'));
    }

    /**
     * Muestra la ficha de un tutor con sus alumnos.
     */
    public function show(Request $request, Tutor $tutor)
    {
        $this->autorizar($request, $tutor);

        // Solo los alumnos que el usuario puede ver (los de su casa). El filtro
        // recibe la consulta de la relación (getQuery), no la relación misma.
        $tutor->load(['alumnos' => fn ($q) => $this->acceso->filtrarAlumnosPorRol($q->getQuery(), $request->user()), 'alumnos.usuario']);

        return view('tutores.show', compact('tutor'));
    }

    /**
     * Busca, entre los alumnos de la casa del usuario, por nombre, apellidos o
     * CURP para ver quién es su tutor.
     */
    public function buscarAlumno(Request $request)
    {
        $termino = $request->query('q');
        $alumnos = collect();

        if ($termino) {
            $alumnos = $this->acceso->filtrarAlumnosPorRol(Alumno::query(), $request->user())
                ->with(['usuario', 'tutor'])
                // Las condiciones de búsqueda van agrupadas para que el "o" no
                // se salte el filtro por casa.
                ->where(function ($q) use ($termino) {
                    $q->whereHas('usuario', function ($qq) use ($termino) {
                        $qq->where('nombre', 'like', "%{$termino}%")
                            ->orWhere('apellido_paterno', 'like', "%{$termino}%")
                            ->orWhere('apellido_materno', 'like', "%{$termino}%");
                    })->orWhere('curp', 'like', "%{$termino}%");
                })
                ->get();
        }

        return view('tutores.buscar-alumno', compact('alumnos', 'termino'));
    }

    /**
     * Muestra el formulario vacío de tutor (el administrador elige la casa).
     */
    public function create(Request $request)
    {
        return view('tutores.form', ['tutor' => new Tutor, 'casas' => $this->casasParaElegir($request)]);
    }

    /**
     * Valida y crea el tutor en la casa que le corresponde, guarda su foto si se
     * subió y lo anota en la bitácora.
     */
    public function store(Request $request)
    {
        $data = $this->validarDatos($request);
        unset($data['motivo_baja']);

        $tutor = Tutor::create($data);

        if ($request->hasFile('foto')) {
            $tutor->update(['foto' => $request->file('foto')->store('tutores/'.$tutor->id_tutor, 'local')]);
        }

        $this->modificaciones->registrar($request->user(), 'CREAR', 'Tutor', "Registró al tutor {$tutor->nombreCompleto()}.", $tutor->id_tutor);

        return redirect()->route('tutores.index')->with('exito', 'Tutor registrado correctamente.');
    }

    /**
     * Muestra el formulario de edición del tutor.
     */
    public function edit(Request $request, Tutor $tutor)
    {
        $this->autorizar($request, $tutor);

        return view('tutores.form', ['tutor' => $tutor, 'casas' => $this->casasParaElegir($request)]);
    }

    /**
     * Guarda los cambios del tutor y los anota en la bitácora.
     */
    public function update(Request $request, Tutor $tutor)
    {
        $this->autorizar($request, $tutor);

        $estadoAnterior = $tutor->estado ?: 'ACTIVO';
        $data = $this->validarDatos($request, $tutor);
        $motivo = $data['motivo_baja'] ?? null;
        unset($data['motivo_baja']);

        DB::transaction(function () use ($data, $tutor, $request, $estadoAnterior, $motivo) {
            $tutor->update($data);

            $this->modificaciones->registrar($request->user(), 'ACTUALIZAR', 'Tutor', "Actualizó los datos del tutor {$tutor->nombreCompleto()}.", $tutor->id_tutor);
            $this->bajas->despuesDeCambiarEstado(Persona::desde($tutor), $estadoAnterior, $motivo, $request->user());
        });

        return redirect()->route('tutores.index')->with('exito', 'Tutor actualizado.');
    }

    /**
     * Reemplaza la fotografía del tutor en el disco privado (borra la anterior).
     */
    public function subirFoto(Request $request, Tutor $tutor)
    {
        $this->autorizar($request, $tutor);

        $request->validate([
            'foto' => 'required|image|max:5120',
        ]);

        if ($tutor->foto) {
            Storage::disk('local')->delete($tutor->foto);
        }

        $tutor->update(['foto' => $request->file('foto')->store('tutores/'.$tutor->id_tutor, 'local')]);

        return back()->with('exito', 'Fotografía actualizada correctamente.');
    }

    /**
     * Sirve la fotografía del tutor desde el disco privado, o 404 si no tiene.
     */
    public function foto(Request $request, Tutor $tutor)
    {
        $this->autorizar($request, $tutor);

        if (! $tutor->foto || ! Storage::disk('local')->exists($tutor->foto)) {
            abort(404, 'El tutor no tiene fotografía cargada.');
        }

        return Storage::disk('local')->response($tutor->foto);
    }

    /**
     * Responde 403 si el tutor es de otra casa de cultura.
     */
    private function autorizar(Request $request, Tutor $tutor): void
    {
        if (! $this->acceso->puedeAccederTutor($request->user(), $tutor)) {
            abort(403, 'No tiene permisos sobre este tutor.');
        }
    }

    /**
     * Casas para el selector del formulario: solo el administrador elige casa;
     * al director se le asigna la suya sin preguntar.
     */
    private function casasParaElegir(Request $request)
    {
        return $this->acceso->esAdministrador($request->user())
            ? CasaCultura::orderBy('nombre')->get(['id_casa_cultura', 'nombre'])
            : collect();
    }

    /**
     * Reglas de validación comunes a alta y edición. Determina la casa del tutor
     * (la del director, o la que elija el administrador), exige que el CURP no
     * exista en ningún otro tutor del sistema y guarda 'SIN APELLIDO' si el
     * apellido materno viene vacío.
     */
    private function validarDatos(Request $request, ?Tutor $tutor = null): array
    {
        $usuario = $request->user();
        $esAdmin = $this->acceso->esAdministrador($usuario);

        // El director no elige casa: al crear se usa la suya y al editar se
        // conserva la del tutor.
        $idCasa = $tutor && ! $esAdmin
            ? $tutor->id_casa_cultura
            : $this->acceso->casaParaNuevoRegistro($usuario, $request->input('id_casa_cultura'));

        // El CURP se recibe sin espacios y en mayúsculas.
        $this->datosPersonales->normalizarCurp($request);

        $data = $request->validate([
            'id_casa_cultura' => $esAdmin ? 'required|integer|exists:casa_cultura,id_casa_cultura' : 'exclude',
            'nombre' => ['required', 'string', 'max:100', self::REGEX_SOLO_LETRAS],
            'apellido_paterno' => ['required', 'string', 'max:100', self::REGEX_SOLO_LETRAS],
            'apellido_materno' => ['nullable', 'string', 'max:100', self::REGEX_SOLO_LETRAS],
            'sexo' => 'nullable|in:MASCULINO,FEMENINO,OTRO,PREFIERO NO DECIRLO',
            'calle' => 'nullable|string|max:150',
            'colonia' => 'nullable|string|max:100',
            'numero' => 'nullable|string|max:20',
            'cp' => 'nullable|string|max:10',
            'cve_mun' => DireccionService::reglaMunicipio(),
            'referencia' => 'nullable|string|max:255',
            'telefono1' => 'nullable|digits:10',
            'email' => $this->datosPersonales->reglasCorreoTutor($tutor),
            'curp' => $this->datosPersonales->reglasCurpTutor($this->acceso->reglaCurpUnico('tutor', 'id_tutor', $idCasa === null ? null : (int) $idCasa, $tutor?->id_tutor)),
            'foto' => 'nullable|image|max:5120',
            // El estado solo se cambia al editar; pasar a INACTIVO pide el motivo.
            'estado' => $tutor ? 'nullable|in:ACTIVO,INACTIVO' : 'exclude',
            ...($tutor ? $this->bajas->reglasMotivo($tutor->estado, $request->input('estado')) : ['motivo_baja' => 'exclude']),
        ], self::MENSAJES_SOLO_LETRAS + $this->datosPersonales->mensajes('email') + $this->bajas->mensajes());

        $data['id_casa_cultura'] = $idCasa;
        $data['apellido_materno'] = ($data['apellido_materno'] ?? null) ?: 'SIN APELLIDO';
        if (array_key_exists('estado', $data) && ! $data['estado']) {
            unset($data['estado']);
        }
        unset($data['foto']);

        return $data;
    }
}
