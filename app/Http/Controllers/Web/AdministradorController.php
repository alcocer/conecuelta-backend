<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Administrador;
use App\Models\Usuario;
use App\Services\AdministradorActivoService;
use App\Services\RegistroModificacionService;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AdministradorController extends Controller
{
    public function __construct(
        private RegistroModificacionService $modificaciones,
        private AdministradorActivoService $administradoresActivos,
    ) {}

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
            'apellido_paterno' => 'required|string|max:100',
            'apellido_materno' => 'nullable|string|max:100',
            'documento_identidad' => 'nullable|string|max:20|unique:usuario,documento_identidad',
            'correo_electronico' => 'nullable|email|max:150|unique:usuario,correo_electronico',
            'telefono' => 'nullable|digits:10',
            'usuario_login' => 'required|string|max:50|unique:usuario,usuario_login',
            'contrasena' => 'required|string|min:6',
            'nivel_acceso' => 'nullable|string|max:50',
        ]);

        DB::transaction(function () use ($data, $request) {
            $usuario = Usuario::create([
                'nombre' => $data['nombre'],
                'apellido_paterno' => $data['apellido_paterno'],
                'apellido_materno' => ($data['apellido_materno'] ?? null) ?: 'SIN APELLIDO',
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

            $this->modificaciones->registrar($request->user(), 'CREAR', 'Administrador', "Registró al administrador {$usuario->nombre} {$usuario->apellido}.");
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
            'apellido_paterno' => 'sometimes|string|max:100',
            'apellido_materno' => 'nullable|string|max:100',
            'correo_electronico' => 'nullable|email|max:150|unique:usuario,correo_electronico,'.$administrador->id_administrador.',id_usuario',
            'telefono' => 'nullable|digits:10',
            'usuario_login' => 'required|string|max:50|unique:usuario,usuario_login,'.$administrador->id_administrador.',id_usuario',
            'estado' => 'nullable|in:ACTIVO,INACTIVO',
            'nivel_acceso' => 'nullable|string|max:50',
        ]);

        if (array_key_exists('apellido_materno', $data)) {
            $data['apellido_materno'] = $data['apellido_materno'] ?: 'SIN APELLIDO';
        }

        $motivo = DB::transaction(function () use ($data, $administrador, $request) {
            if (($data['estado'] ?? null) === 'INACTIVO') {
                $motivo = $this->administradoresActivos->motivoParaNoDesactivar($administrador, $request->user());
                if ($motivo !== null) {
                    return $motivo;
                }
            }

            $administrador->usuario->update(array_intersect_key($data, array_flip(['nombre', 'apellido_paterno', 'apellido_materno', 'correo_electronico', 'telefono', 'usuario_login', 'estado'])));
            $administrador->update(array_intersect_key($data, array_flip(['nivel_acceso'])));

            $this->modificaciones->registrar($request->user(), 'ACTUALIZAR', 'Administrador', "Actualizó los datos del administrador {$administrador->usuario->nombre} {$administrador->usuario->apellido}.");

            return null;
        });

        if ($motivo !== null) {
            return back()->with('error', $motivo)->withInput();
        }

        return redirect()->route('administradores.index')->with('exito', 'Administrador actualizado.');
    }

    public function destroy(Request $request, Administrador $administrador)
    {
        if ($administrador->id_administrador === $request->user()->id_usuario) {
            return back()->with('error', 'No puede eliminar su propio usuario.');
        }

        $nombreCompleto = trim($administrador->usuario->nombre.' '.$administrador->usuario->apellido);

        try {
            $motivo = DB::transaction(function () use ($administrador) {
                $motivo = $this->administradoresActivos->motivoParaNoEliminar($administrador);
                if ($motivo === null) {
                    $administrador->usuario()->delete();
                }

                return $motivo;
            });
        } catch (QueryException $e) {
            return back()->with('error', 'No se puede eliminar: el administrador tiene registros asociados.');
        }

        if ($motivo !== null) {
            return back()->with('error', $motivo);
        }

        $this->modificaciones->registrar($request->user(), 'ELIMINAR', 'Administrador', "Eliminó al administrador {$nombreCompleto}.");

        return redirect()->route('administradores.index')->with('exito', 'Administrador eliminado.');
    }

    public function restablecerContrasena(Request $request, Administrador $administrador)
    {
        $data = $request->validate([
            'contrasena' => 'required|string|min:6|confirmed',
        ]);

        $administrador->usuario->update(['contrasena' => $data['contrasena']]);

        $this->modificaciones->registrar($request->user(), 'ACTUALIZAR', 'Administrador', "Restableció la contraseña del administrador {$administrador->usuario->nombre} {$administrador->usuario->apellido}.");

        return back()->with('exito', 'Contraseña de '.$administrador->usuario->nombre.' restablecida correctamente.');
    }
}
