<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\CasaCultura;
use App\Models\Director;
use App\Models\Usuario;
use App\Services\AsignacionDirectorService;
use App\Services\RegistroModificacionService;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DirectorController extends Controller
{
    public function __construct(
        private RegistroModificacionService $modificaciones,
        private AsignacionDirectorService $asignacion,
    ) {}

    public function index()
    {
        $directores = Director::with(['usuario', 'casaCultura'])->get();

        return view('directores.index', compact('directores'));
    }

    public function create()
    {
        $casas = CasaCultura::orderBy('nombre')->get();

        return view('directores.form', ['director' => new Director, 'casas' => $casas]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'nombre' => 'required|string|max:100',
            'apellido_paterno' => 'required|string|max:100',
            'apellido_materno' => 'nullable|string|max:100',
            'documento_identidad' => 'nullable|string|max:20|unique:usuario,documento_identidad',
            'correo_electronico' => 'nullable|email|max:150|unique:usuario,correo_electronico',
            'telefono' => 'nullable|digits:10',
            'usuario_login' => 'required|string|max:50|unique:usuario,usuario_login',
            'contrasena' => 'required|string|min:6',
            'id_casa_cultura' => 'required|exists:casa_cultura,id_casa_cultura',
            'fecha_inicio_cargo' => 'nullable|date',
            'numero_nombramiento' => 'nullable|string|max:50',
        ]);

        DB::transaction(function () use ($data, $request) {
            $this->asignacion->exigirCasaSinOtroDirectorActivo((int) $data['id_casa_cultura']);

            $usuario = Usuario::create([
                'nombre' => $data['nombre'],
                'apellido_paterno' => $data['apellido_paterno'],
                'apellido_materno' => ($data['apellido_materno'] ?? null) ?: 'SIN APELLIDO',
                'documento_identidad' => $data['documento_identidad'] ?? null,
                'correo_electronico' => $data['correo_electronico'] ?? null,
                'telefono' => $data['telefono'] ?? null,
                'usuario_login' => $data['usuario_login'],
                'contrasena' => $data['contrasena'],
                'rol' => 'DIRECTOR',
                'estado' => 'ACTIVO',
            ]);

            Director::create([
                'id_director' => $usuario->id_usuario,
                'id_casa_cultura' => $data['id_casa_cultura'],
                'fecha_inicio_cargo' => $data['fecha_inicio_cargo'] ?? now()->toDateString(),
                'numero_nombramiento' => $data['numero_nombramiento'] ?? null,
            ]);

            $casa = CasaCultura::where('id_casa_cultura', $data['id_casa_cultura'])->first();
            $casa?->update(['id_director' => $usuario->id_usuario]);

            $this->modificaciones->registrar($request->user(), 'CREAR', 'Director', "Registró al director {$usuario->nombre} {$usuario->apellido}".($casa ? " en la casa de cultura {$casa->nombre}" : '').'.');
        });

        return redirect()->route('directores.index')->with('exito', 'Director registrado correctamente.');
    }

    public function edit(Director $director)
    {
        $casas = CasaCultura::orderBy('nombre')->get();
        $director->load('usuario');

        return view('directores.form', compact('director', 'casas'));
    }

    public function update(Request $request, Director $director)
    {
        $data = $request->validate([
            'nombre' => 'sometimes|string|max:100',
            'apellido_paterno' => 'sometimes|string|max:100',
            'apellido_materno' => 'nullable|string|max:100',
            'correo_electronico' => 'nullable|email|max:150|unique:usuario,correo_electronico,'.$director->id_director.',id_usuario',
            'telefono' => 'nullable|digits:10',
            'usuario_login' => 'required|string|max:50|unique:usuario,usuario_login,'.$director->id_director.',id_usuario',
            'estado' => 'nullable|in:ACTIVO,INACTIVO',
            'id_casa_cultura' => 'sometimes|exists:casa_cultura,id_casa_cultura',
            'fecha_fin_cargo' => 'nullable|date',
            'numero_nombramiento' => 'nullable|string|max:50',
        ]);

        if (array_key_exists('apellido_materno', $data)) {
            $data['apellido_materno'] = $data['apellido_materno'] ?: 'SIN APELLIDO';
        }

        DB::transaction(function () use ($data, $director, $request) {
            $idCasaAnterior = (int) $director->id_casa_cultura;
            $idCasaNueva = (int) ($data['id_casa_cultura'] ?? $idCasaAnterior);
            $estado = ($data['estado'] ?? null) ?: $director->usuario->estado;
            $fechaFinCargo = array_key_exists('fecha_fin_cargo', $data) ? $data['fecha_fin_cargo'] : $director->fecha_fin_cargo;

            if ($this->asignacion->quedaraActivo($estado, $fechaFinCargo)) {
                $this->asignacion->exigirCasaSinOtroDirectorActivo($idCasaNueva, $director->id_director);
            }

            $director->usuario->update(array_intersect_key($data, array_flip(['nombre', 'apellido_paterno', 'apellido_materno', 'correo_electronico', 'telefono', 'usuario_login', 'estado'])));
            $director->update(array_intersect_key($data, array_flip(['id_casa_cultura', 'fecha_fin_cargo', 'numero_nombramiento'])));

            if (isset($data['id_casa_cultura'])) {
                $this->asignacion->asignarCasa($director, $idCasaAnterior);
            }

            $this->modificaciones->registrar($request->user(), 'ACTUALIZAR', 'Director', "Actualizó los datos del director {$director->usuario->nombre} {$director->usuario->apellido}.");
        });

        return redirect()->route('directores.index')->with('exito', 'Director actualizado.');
    }

    public function destroy(Request $request, Director $director)
    {
        $nombreCompleto = trim($director->usuario->nombre.' '.$director->usuario->apellido);

        try {
            $director->usuario()->delete();
        } catch (QueryException $e) {
            return back()->with('error', 'No se puede eliminar: el director tiene registros asociados.');
        }

        $this->modificaciones->registrar($request->user(), 'ELIMINAR', 'Director', "Eliminó al director {$nombreCompleto}.");

        return redirect()->route('directores.index')->with('exito', 'Director eliminado.');
    }

    public function restablecerContrasena(Request $request, Director $director)
    {
        $data = $request->validate([
            'contrasena' => 'required|string|min:6|confirmed',
        ]);

        $director->usuario->update(['contrasena' => $data['contrasena']]);

        $this->modificaciones->registrar($request->user(), 'ACTUALIZAR', 'Director', "Restableció la contraseña del director {$director->usuario->nombre} {$director->usuario->apellido}.");

        return back()->with('exito', 'Contraseña de '.$director->usuario->nombre.' restablecida correctamente.');
    }
}
