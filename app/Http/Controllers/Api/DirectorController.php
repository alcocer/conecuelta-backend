<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CasaCultura;
use App\Models\Director;
use App\Models\Usuario;
use App\Services\AsignacionDirectorService;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DirectorController extends Controller
{
    public function __construct(private AsignacionDirectorService $asignacion) {}

    public function index()
    {
        return Director::with(['usuario', 'casaCultura'])->get();
    }

    public function show(Director $director)
    {
        return $director->load(['usuario', 'casaCultura']);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'nombre' => 'required|string|max:100',
            'apellido_paterno' => 'required|string|max:100',
            'apellido_materno' => 'nullable|string|max:100',
            'documento_identidad' => 'nullable|string|max:20|unique:usuario,documento_identidad',
            'fecha_nacimiento' => 'nullable|date',
            'genero' => 'nullable|in:MASCULINO,FEMENINO,OTRO,PREFIERO NO DECIRLO',
            'direccion' => 'nullable|string|max:255',
            'telefono' => 'nullable|digits:10',
            'correo_electronico' => 'nullable|email|max:150|unique:usuario,correo_electronico',
            'usuario_login' => 'required|string|max:50|unique:usuario,usuario_login',
            'contrasena' => 'required|string|min:6',
            'id_casa_cultura' => 'required|exists:casa_cultura,id_casa_cultura',
            'fecha_inicio_cargo' => 'nullable|date',
            'numero_nombramiento' => 'nullable|string|max:50',
        ]);

        $director = DB::transaction(function () use ($data) {
            $this->asignacion->exigirCasaSinOtroDirectorActivo((int) $data['id_casa_cultura']);

            $usuario = Usuario::create([
                'nombre' => $data['nombre'],
                'apellido_paterno' => $data['apellido_paterno'],
                'apellido_materno' => ($data['apellido_materno'] ?? null) ?: 'SIN APELLIDO',
                'documento_identidad' => $data['documento_identidad'] ?? null,
                'fecha_nacimiento' => $data['fecha_nacimiento'] ?? null,
                'genero' => $data['genero'] ?? null,
                'direccion' => $data['direccion'] ?? null,
                'telefono' => $data['telefono'] ?? null,
                'correo_electronico' => $data['correo_electronico'] ?? null,
                'usuario_login' => $data['usuario_login'],
                'contrasena' => $data['contrasena'],
                'rol' => 'DIRECTOR',
                'estado' => 'ACTIVO',
            ]);

            $director = Director::create([
                'id_director' => $usuario->id_usuario,
                'id_casa_cultura' => $data['id_casa_cultura'],
                'fecha_inicio_cargo' => $data['fecha_inicio_cargo'] ?? now()->toDateString(),
                'numero_nombramiento' => $data['numero_nombramiento'] ?? null,
            ]);

            CasaCultura::where('id_casa_cultura', $data['id_casa_cultura'])
                ->update(['id_director' => $usuario->id_usuario]);

            return $director;
        });

        return response()->json($director->load(['usuario', 'casaCultura']), 201);
    }

    public function update(Request $request, Director $director)
    {
        $data = $request->validate([
            'nombre' => 'sometimes|string|max:100',
            'apellido_paterno' => 'sometimes|string|max:100',
            'apellido_materno' => 'nullable|string|max:100',
            'direccion' => 'nullable|string|max:255',
            'telefono' => 'nullable|digits:10',
            'correo_electronico' => 'nullable|email|max:150|unique:usuario,correo_electronico,'.$director->id_director.',id_usuario',
            'usuario_login' => 'sometimes|required|string|max:50|unique:usuario,usuario_login,'.$director->id_director.',id_usuario',
            'estado' => 'nullable|in:ACTIVO,INACTIVO',
            'id_casa_cultura' => 'sometimes|exists:casa_cultura,id_casa_cultura',
            'fecha_fin_cargo' => 'nullable|date',
            'numero_nombramiento' => 'nullable|string|max:50',
        ]);

        if (array_key_exists('apellido_materno', $data)) {
            $data['apellido_materno'] = $data['apellido_materno'] ?: 'SIN APELLIDO';
        }

        DB::transaction(function () use ($data, $director) {
            $idCasaAnterior = (int) $director->id_casa_cultura;
            $idCasaNueva = (int) ($data['id_casa_cultura'] ?? $idCasaAnterior);
            $estado = ($data['estado'] ?? null) ?: $director->usuario->estado;
            $fechaFinCargo = array_key_exists('fecha_fin_cargo', $data) ? $data['fecha_fin_cargo'] : $director->fecha_fin_cargo;

            if ($this->asignacion->quedaraActivo($estado, $fechaFinCargo)) {
                $this->asignacion->exigirCasaSinOtroDirectorActivo($idCasaNueva, $director->id_director);
            }

            $director->usuario->update(array_intersect_key($data, array_flip([
                'nombre', 'apellido_paterno', 'apellido_materno', 'direccion', 'telefono', 'correo_electronico', 'usuario_login', 'estado',
            ])));

            $director->update(array_intersect_key($data, array_flip([
                'id_casa_cultura', 'fecha_fin_cargo', 'numero_nombramiento',
            ])));

            if (isset($data['id_casa_cultura'])) {
                $this->asignacion->asignarCasa($director, $idCasaAnterior);
            }
        });

        return $director->load(['usuario', 'casaCultura']);
    }

    public function destroy(Director $director)
    {
        try {
            $director->usuario()->delete();
        } catch (QueryException $e) {
            return response()->json([
                'message' => 'No se puede eliminar: el director tiene registros asociados.',
            ], 409);
        }

        return response()->json(['message' => 'Director eliminado']);
    }

    public function restablecerContrasena(Request $request, Director $director)
    {
        $data = $request->validate([
            'contrasena' => 'required|string|min:6|confirmed',
        ]);

        $director->usuario->update(['contrasena' => $data['contrasena']]);

        return response()->json(['message' => 'Contraseña restablecida correctamente.']);
    }
}
