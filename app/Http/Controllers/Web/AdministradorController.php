<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Administrador;
use App\Models\Usuario;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AdministradorController extends Controller
{
    public function index()
    {
        $administradores = Administrador::with('usuario')->get();

        return view('administradores.index', compact('administradores'));
    }

    public function create()
    {
        return view('administradores.form', ['administrador' => new Administrador]);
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
            'nivel_acceso' => 'nullable|string|max:50',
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
                'rol' => 'ADMINISTRADOR',
                'estado' => 'ACTIVO',
            ]);

            Administrador::create([
                'id_administrador' => $usuario->id_usuario,
                'nivel_acceso' => $data['nivel_acceso'] ?? 'TOTAL',
                'fecha_asignacion' => now()->toDateString(),
            ]);
        });

        return redirect()->route('administradores.index')->with('exito', 'Administrador registrado correctamente.');
    }

    public function edit(Administrador $administrador)
    {
        $administrador->load('usuario');

        return view('administradores.form', compact('administrador'));
    }

    public function update(Request $request, Administrador $administrador)
    {
        $data = $request->validate([
            'nombre' => 'sometimes|string|max:100',
            'apellido' => 'sometimes|string|max:100',
            'correo_electronico' => 'nullable|email|max:150|unique:usuario,correo_electronico,'.$administrador->id_administrador.',id_usuario',
            'telefono' => 'nullable|string|max:20',
            'usuario_login' => 'required|string|max:50|unique:usuario,usuario_login,'.$administrador->id_administrador.',id_usuario',
            'estado' => 'nullable|in:ACTIVO,INACTIVO',
            'nivel_acceso' => 'nullable|string|max:50',
        ]);

        DB::transaction(function () use ($data, $administrador) {
            $administrador->usuario->update(array_intersect_key($data, array_flip(['nombre', 'apellido', 'correo_electronico', 'telefono', 'usuario_login', 'estado'])));
            $administrador->update(array_intersect_key($data, array_flip(['nivel_acceso'])));
        });

        return redirect()->route('administradores.index')->with('exito', 'Administrador actualizado.');
    }

    public function destroy(Request $request, Administrador $administrador)
    {
        if ($administrador->id_administrador === $request->user()->id_usuario) {
            return back()->with('error', 'No puede eliminar su propio usuario.');
        }

        try {
            $administrador->usuario()->delete();
        } catch (QueryException $e) {
            return back()->with('error', 'No se puede eliminar: el administrador tiene registros asociados.');
        }

        return redirect()->route('administradores.index')->with('exito', 'Administrador eliminado.');
    }

    public function restablecerContrasena(Request $request, Administrador $administrador)
    {
        $data = $request->validate([
            'contrasena' => 'required|string|min:6|confirmed',
        ]);

        $administrador->usuario->update(['contrasena' => $data['contrasena']]);

        return back()->with('exito', 'Contraseña de '.$administrador->usuario->nombre.' restablecida correctamente.');
    }
}
