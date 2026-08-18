<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\CasaCultura;
use App\Models\Director;
use App\Models\Usuario;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DirectorController extends Controller
{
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
            'apellido' => 'required|string|max:100',
            'documento_identidad' => 'nullable|string|max:20|unique:usuario,documento_identidad',
            'correo_electronico' => 'nullable|email|max:150|unique:usuario,correo_electronico',
            'telefono' => 'nullable|string|max:20',
            'usuario_login' => 'required|string|max:50|unique:usuario,usuario_login',
            'contrasena' => 'required|string|min:6',
            'id_casa_cultura' => 'required|exists:casa_cultura,id_casa_cultura',
            'fecha_inicio_cargo' => 'nullable|date',
            'numero_nombramiento' => 'nullable|string|max:50',
        ]);

        DB::transaction(function () use ($data) {
            $usuario = Usuario::create([
                'nombre' => $data['nombre'],
                'apellido' => $data['apellido'],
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

            CasaCultura::where('id_casa_cultura', $data['id_casa_cultura'])->update(['id_director' => $usuario->id_usuario]);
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
            'apellido' => 'sometimes|string|max:100',
            'correo_electronico' => 'nullable|email|max:150|unique:usuario,correo_electronico,'.$director->id_director.',id_usuario',
            'telefono' => 'nullable|string|max:20',
            'usuario_login' => 'required|string|max:50|unique:usuario,usuario_login,'.$director->id_director.',id_usuario',
            'estado' => 'nullable|in:ACTIVO,INACTIVO',
            'id_casa_cultura' => 'sometimes|exists:casa_cultura,id_casa_cultura',
            'fecha_fin_cargo' => 'nullable|date',
            'numero_nombramiento' => 'nullable|string|max:50',
        ]);

        DB::transaction(function () use ($data, $director) {
            $director->usuario->update(array_intersect_key($data, array_flip(['nombre', 'apellido', 'correo_electronico', 'telefono', 'usuario_login', 'estado'])));
            $director->update(array_intersect_key($data, array_flip(['id_casa_cultura', 'fecha_fin_cargo', 'numero_nombramiento'])));

            if (isset($data['id_casa_cultura'])) {
                CasaCultura::where('id_casa_cultura', $data['id_casa_cultura'])->update(['id_director' => $director->id_director]);
            }
        });

        return redirect()->route('directores.index')->with('exito', 'Director actualizado.');
    }

    public function destroy(Director $director)
    {
        try {
            $director->usuario()->delete();
        } catch (QueryException $e) {
            return back()->with('error', 'No se puede eliminar: el director tiene registros asociados.');
        }

        return redirect()->route('directores.index')->with('exito', 'Director eliminado.');
    }

    public function restablecerContrasena(Request $request, Director $director)
    {
        $data = $request->validate([
            'contrasena' => 'required|string|min:6|confirmed',
        ]);

        $director->usuario->update(['contrasena' => $data['contrasena']]);

        return back()->with('exito', 'Contraseña de '.$director->usuario->nombre.' restablecida correctamente.');
    }
}
