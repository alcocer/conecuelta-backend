<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Usuario;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;

class AuthController extends Controller
{
    public function login(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'login' => 'required|string',
            'contrasena' => 'required|string',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Datos inválidos',
                'errors' => $validator->errors(),
            ], 422);
        }

        $usuario = Usuario::where('usuario_login', $request->login)
            ->orWhere('correo_electronico', $request->login)
            ->first();

        if (! $usuario || ! Hash::check($request->contrasena, $usuario->contrasena)) {
            return response()->json([
                'message' => 'Credenciales incorrectas',
            ], 401);
        }

        if ($usuario->estado !== 'ACTIVO') {
            return response()->json([
                'message' => 'El usuario se encuentra inactivo',
            ], 403);
        }

        $token = $usuario->createToken('token-'.$usuario->usuario_login)->plainTextToken;

        return response()->json([
            'usuario' => $usuario,
            'perfil' => $usuario->perfilRol(),
            'token' => $token,
        ]);
    }

    public function me(Request $request)
    {
        $usuario = $request->user();

        return response()->json([
            'usuario' => $usuario,
            'perfil' => $usuario->perfilRol(),
        ]);
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json([
            'message' => 'Sesión cerrada correctamente',
        ]);
    }
}
