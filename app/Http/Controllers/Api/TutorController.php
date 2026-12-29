<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Tutor;
use App\Services\AccesoService;
use App\Services\BajaPersonaService;
use App\Services\DatosPersonalesService;
use App\Services\DireccionService;
use App\Support\FiltroEstado;
use App\Support\Persona;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * API JSON de tutores (padre, madre o responsable) de los alumnos. Cada
 * tutor pertenece a una casa de cultura y solo lo ve el director de esa casa.
 */
class TutorController extends Controller
{
    /**
     * Recibe el servicio que decide qué registros puede ver cada rol.
     */
    public function __construct(
        private AccesoService $acceso,
        private DatosPersonalesService $datosPersonales,
        private BajaPersonaService $bajas,
    ) {}

    /**
     * Lista los tutores de la casa del usuario, ordenados por nombre, con el
     * número de alumnos a su cargo.
     */
    public function index(Request $request)
    {
        // ?estado=activos (por defecto), inactivos o todos.
        $query = $this->acceso->filtrarTutoresPorRol(Tutor::query(), $request->user());

        return FiltroEstado::aplicar($query, FiltroEstado::valor($request->query('estado')), null)
            ->withCount('alumnos')->orderBy('nombre')->get();
    }

    /**
     * Devuelve un tutor con el número de alumnos a su cargo, si es de la casa
     * del usuario.
     */
    public function show(Request $request, Tutor $tutor)
    {
        if (! $this->acceso->puedeAccederTutor($request->user(), $tutor)) {
            return response()->json(['message' => 'No tiene permisos sobre este tutor.'], 403);
        }

        return $tutor->loadCount('alumnos');
    }

    /**
     * Valida y crea un tutor en la casa que le corresponde. Responde 201.
     */
    public function store(Request $request)
    {
        $data = $this->validarDatos($request);

        $tutor = Tutor::create($data);

        return response()->json($tutor, 201);
    }

    /**
     * Valida y actualiza un tutor de la casa del usuario.
     */
    public function update(Request $request, Tutor $tutor)
    {
        if (! $this->acceso->puedeAccederTutor($request->user(), $tutor)) {
            return response()->json(['message' => 'No tiene permisos sobre este tutor.'], 403);
        }

        $estadoAnterior = $tutor->estado ?: 'ACTIVO';
        $data = $this->validarDatos($request, $tutor);
        $motivo = $data['motivo_baja'] ?? null;
        unset($data['motivo_baja']);

        DB::transaction(function () use ($data, $tutor, $request, $estadoAnterior, $motivo) {
            $tutor->update($data);

            // Una baja guarda fecha y motivo y se anota; una reactivación se anota.
            $this->bajas->despuesDeCambiarEstado(Persona::desde($tutor), $estadoAnterior, $motivo, $request->user());
        });

        return $tutor->fresh();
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
            'nombre' => 'required|string|max:100',
            'apellido_paterno' => 'required|string|max:100',
            'apellido_materno' => 'nullable|string|max:100',
            'sexo' => 'nullable|in:MASCULINO,FEMENINO,OTRO,PREFIERO NO DECIRLO',
            'calle' => 'nullable|string|max:150',
            'colonia' => 'nullable|string|max:100',
            'numero' => 'nullable|string|max:20',
            'cp' => 'nullable|string|max:10',
            'cve_mun' => DireccionService::reglaMunicipio(),
            'telefono1' => 'nullable|digits:10',
            'email' => $this->datosPersonales->reglasCorreoTutor($tutor),
            'curp' => $this->datosPersonales->reglasCurpTutor($this->acceso->reglaCurpUnico('tutor', 'id_tutor', $idCasa === null ? null : (int) $idCasa, $tutor?->id_tutor)),
            // El estado solo se cambia al editar; al pasar a INACTIVO el motivo es obligatorio.
            'estado' => $tutor ? 'sometimes|in:ACTIVO,INACTIVO' : 'exclude',
            ...($tutor ? $this->bajas->reglasMotivo($tutor->estado, $request->input('estado')) : ['motivo_baja' => 'exclude']),
        ], $this->datosPersonales->mensajes('email') + $this->bajas->mensajes());

        $data['id_casa_cultura'] = $idCasa;
        $data['apellido_materno'] = ($data['apellido_materno'] ?? null) ?: 'SIN APELLIDO';

        return $data;
    }
}
