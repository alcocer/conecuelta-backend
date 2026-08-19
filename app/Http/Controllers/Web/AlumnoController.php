<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Alumno;
use App\Models\Usuario;
use App\Services\AccesoService;
use App\Services\CredencialesService;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AlumnoController extends Controller
{
    public function __construct(
        private AccesoService $acceso,
        private CredencialesService $credenciales,
    ) {}

    public function index(Request $request)
    {
        $usuario = $request->user();
        $query = Alumno::with('usuario');

        if ($usuario->rol === 'DIRECTOR') {
            $idCasa = $this->acceso->casaDelDirector($usuario);
            // Incluye también a los alumnos recién registrados que aún no
            // tienen ninguna inscripción (si no, desaparecen de la lista
            // justo después de crearlos, antes de poder inscribirlos).
            $query->where(function ($q) use ($idCasa) {
                $q->whereHas('inscripciones.curso', fn ($qq) => $qq->where('id_casa_cultura', $idCasa))
                    ->orWhereDoesntHave('inscripciones');
            });
        } elseif ($usuario->rol === 'MAESTRO') {
            $query->whereHas('inscripciones.curso', fn ($q) => $q->where('id_maestro', $usuario->id_usuario));
        }

        $alumnos = $query->get();

        return view('alumnos.index', compact('alumnos'));
    }

    public function show(Request $request, Alumno $alumno)
    {
        if (! $this->puedeVer($request->user(), $alumno)) {
            abort(403, 'No tiene permisos sobre este alumno.');
        }

        $alumno->load(['usuario', 'inscripciones.curso']);

        return view('alumnos.show', compact('alumno'));
    }

    public function create()
    {
        return view('alumnos.form', ['alumno' => new Alumno]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'nombre' => 'required|string|max:100',
            'apellido' => 'required|string|max:100',
            'curp' => 'required|string|size:18|unique:alumno,curp',
            'fecha_nacimiento' => 'nullable|date',
            'genero' => 'nullable|in:MASCULINO,FEMENINO,OTRO',
            'direccion' => 'nullable|string|max:255',
            'telefono' => 'nullable|string|max:20',
            'correo_electronico' => 'nullable|email|max:150|unique:usuario,correo_electronico',
            'escolaridad' => 'nullable|string|max:100',
            'ocupacion' => 'nullable|string|max:100',
            'telefono_1' => 'nullable|string|max:20',
            'telefono_2' => 'nullable|string|max:20',
            'padece_enfermedad' => 'nullable|boolean',
            'descripcion_enfermedad_alergia' => 'nullable|string|max:255',
            'grupo_indigena' => 'nullable|string|max:100',
            'nombre_padre_madre_tutor' => 'nullable|string|max:150',
            'parentesco_tutor' => 'nullable|string|max:50',
            'telefono_emergencia' => 'nullable|string|max:20',
        ]);

        DB::transaction(function () use ($data) {
            $usuario = Usuario::create([
                'nombre' => $data['nombre'],
                'apellido' => $data['apellido'],
                'fecha_nacimiento' => $data['fecha_nacimiento'] ?? null,
                'genero' => $data['genero'] ?? null,
                'direccion' => $data['direccion'] ?? null,
                'telefono' => $data['telefono'] ?? null,
                'correo_electronico' => $data['correo_electronico'] ?? null,
                'usuario_login' => $this->credenciales->generarLoginUnico($data['nombre'], $data['apellido']),
                'contrasena' => $this->credenciales->generarContrasenaAleatoria(),
                'rol' => 'ALUMNO',
                'estado' => 'ACTIVO',
            ]);

            Alumno::create([
                'id_alumno' => $usuario->id_usuario,
                'curp' => $data['curp'],
                'escolaridad' => $data['escolaridad'] ?? null,
                'ocupacion' => $data['ocupacion'] ?? null,
                'telefono_1' => $data['telefono_1'] ?? null,
                'telefono_2' => $data['telefono_2'] ?? null,
                'padece_enfermedad' => $data['padece_enfermedad'] ?? false,
                'descripcion_enfermedad_alergia' => $data['descripcion_enfermedad_alergia'] ?? null,
                'grupo_indigena' => $data['grupo_indigena'] ?? 'NINGUNO',
                'nombre_padre_madre_tutor' => $data['nombre_padre_madre_tutor'] ?? null,
                'parentesco_tutor' => $data['parentesco_tutor'] ?? null,
                'telefono_emergencia' => $data['telefono_emergencia'] ?? null,
            ]);
        });

        return redirect()->route('alumnos.index')->with('exito', 'Alumno registrado correctamente.');
    }

    public function edit(Request $request, Alumno $alumno)
    {
        if (! $this->puedeGestionar($request->user(), $alumno)) {
            abort(403, 'No tiene permisos sobre este alumno.');
        }

        $alumno->load('usuario');

        return view('alumnos.form', compact('alumno'));
    }

    public function update(Request $request, Alumno $alumno)
    {
        if (! $this->puedeGestionar($request->user(), $alumno)) {
            abort(403, 'No tiene permisos sobre este alumno.');
        }

        $data = $request->validate([
            'nombre' => 'sometimes|string|max:100',
            'apellido' => 'sometimes|string|max:100',
            'direccion' => 'nullable|string|max:255',
            'telefono' => 'nullable|string|max:20',
            'correo_electronico' => 'nullable|email|max:150|unique:usuario,correo_electronico,'.$alumno->id_alumno.',id_usuario',
            'curp' => 'required|string|size:18|unique:alumno,curp,'.$alumno->id_alumno.',id_alumno',
            'estado' => 'nullable|in:ACTIVO,INACTIVO',
            'escolaridad' => 'nullable|string|max:100',
            'ocupacion' => 'nullable|string|max:100',
            'telefono_1' => 'nullable|string|max:20',
            'telefono_2' => 'nullable|string|max:20',
            'padece_enfermedad' => 'nullable|boolean',
            'descripcion_enfermedad_alergia' => 'nullable|string|max:255',
            'grupo_indigena' => 'nullable|string|max:100',
            'nombre_padre_madre_tutor' => 'nullable|string|max:150',
            'parentesco_tutor' => 'nullable|string|max:50',
            'telefono_emergencia' => 'nullable|string|max:20',
        ]);

        DB::transaction(function () use ($data, $alumno) {
            $alumno->usuario->update(array_intersect_key($data, array_flip([
                'nombre', 'apellido', 'direccion', 'telefono', 'correo_electronico', 'estado',
            ])));

            $alumno->update(array_intersect_key($data, array_flip([
                'curp', 'escolaridad', 'ocupacion', 'telefono_1', 'telefono_2', 'padece_enfermedad',
                'descripcion_enfermedad_alergia', 'grupo_indigena', 'nombre_padre_madre_tutor',
                'parentesco_tutor', 'telefono_emergencia',
            ])));
        });

        return redirect()->route('alumnos.index')->with('exito', 'Alumno actualizado.');
    }

    public function destroy(Request $request, Alumno $alumno)
    {
        if (! $this->puedeGestionar($request->user(), $alumno)) {
            abort(403, 'No tiene permisos sobre este alumno.');
        }

        try {
            $alumno->usuario()->delete();
        } catch (QueryException $e) {
            return back()->with('error', 'No se puede eliminar: el alumno tiene inscripciones asociadas. Elimine o reasigne sus inscripciones primero.');
        }

        return redirect()->route('alumnos.index')->with('exito', 'Alumno eliminado.');
    }

    private function puedeVer(Usuario $usuario, Alumno $alumno): bool
    {
        if ($usuario->rol === 'ADMINISTRADOR') {
            return true;
        }

        if ($usuario->rol === 'DIRECTOR') {
            $idCasa = $this->acceso->casaDelDirector($usuario);

            return $alumno->inscripciones()->whereHas('curso', fn ($q) => $q->where('id_casa_cultura', $idCasa))->exists();
        }

        if ($usuario->rol === 'MAESTRO') {
            return $alumno->inscripciones()->whereHas('curso', fn ($q) => $q->where('id_maestro', $usuario->id_usuario))->exists();
        }

        return false;
    }

    private function puedeGestionar(Usuario $usuario, Alumno $alumno): bool
    {
        if ($usuario->rol === 'ADMINISTRADOR') {
            return true;
        }

        if ($usuario->rol === 'DIRECTOR') {
            return ! $alumno->inscripciones()->exists() || $this->puedeVer($usuario, $alumno);
        }

        return false;
    }
}
