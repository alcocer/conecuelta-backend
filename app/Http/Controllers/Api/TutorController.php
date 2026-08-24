<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Tutor;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;

class TutorController extends Controller
{
    public function index()
    {
        return Tutor::withCount('alumnos')->orderBy('nombre')->get();
    }

    public function show(Tutor $tutor)
    {
        return $tutor->loadCount('alumnos');
    }

    public function store(Request $request)
    {
        $data = $this->validarDatos($request);

        $tutor = Tutor::create($data);

        return response()->json($tutor, 201);
    }

    public function update(Request $request, Tutor $tutor)
    {
        $data = $this->validarDatos($request, $tutor);

        $tutor->update($data);

        return $tutor;
    }

    public function destroy(Tutor $tutor)
    {
        try {
            $tutor->delete();
        } catch (QueryException $e) {
            return response()->json([
                'message' => 'No se puede eliminar: el tutor tiene alumnos asociados.',
            ], 409);
        }

        return response()->json(['message' => 'Tutor eliminado']);
    }

    private function validarDatos(Request $request, ?Tutor $tutor = null): array
    {
        $data = $request->validate([
            'nombre' => 'required|string|max:100',
            'apellido_paterno' => 'required|string|max:100',
            'apellido_materno' => 'nullable|string|max:100',
            'sexo' => 'nullable|in:MASCULINO,FEMENINO,OTRO,PREFIERO NO DECIRLO',
            'calle' => 'nullable|string|max:150',
            'colonia' => 'nullable|string|max:100',
            'numero' => 'nullable|string|max:20',
            'cp' => 'nullable|string|max:10',
            'municipio' => 'nullable|string|max:100',
            'telefono1' => 'nullable|string|max:20',
            'email' => 'nullable|email|max:150',
            'curp' => 'nullable|string|size:18|unique:tutor,curp'.($tutor ? ','.$tutor->id_tutor.',id_tutor' : ''),
        ]);

        $data['apellido_materno'] = ($data['apellido_materno'] ?? null) ?: 'SIN APELLIDO';

        return $data;
    }
}
