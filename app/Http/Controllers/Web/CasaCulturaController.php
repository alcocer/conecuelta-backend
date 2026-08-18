<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\CasaCultura;
use App\Services\AccesoService;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;

class CasaCulturaController extends Controller
{
    public function __construct(private AccesoService $acceso) {}

    public function index()
    {
        $casas = CasaCultura::with('director.usuario')->orderBy('nombre')->get();

        return view('casas.index', compact('casas'));
    }

    public function show(CasaCultura $casaCultura)
    {
        $casaCultura->load('director.usuario');
        $cursos = \App\Models\Curso::where('id_casa_cultura', $casaCultura->id_casa_cultura)->get();

        return view('casas.show', compact('casaCultura', 'cursos'));
    }

    public function create()
    {
        return view('casas.form', ['casaCultura' => new CasaCultura]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'nombre' => 'required|string|max:150',
            'municipio' => 'nullable|string|max:100',
            'direccion' => 'nullable|string|max:255',
            'telefono' => 'nullable|string|max:20',
            'fecha_fundacion' => 'nullable|date',
        ]);

        CasaCultura::create($data);

        return redirect()->route('casas.index')->with('exito', 'Casa de cultura creada correctamente.');
    }

    public function edit(Request $request, CasaCultura $casaCultura)
    {
        if (! $this->acceso->puedeAccederCasa($request->user(), $casaCultura->id_casa_cultura)) {
            abort(403, 'No tiene permisos sobre esta casa de cultura.');
        }

        return view('casas.form', compact('casaCultura'));
    }

    public function update(Request $request, CasaCultura $casaCultura)
    {
        if (! $this->acceso->puedeAccederCasa($request->user(), $casaCultura->id_casa_cultura)) {
            abort(403, 'No tiene permisos sobre esta casa de cultura.');
        }

        $data = $request->validate([
            'nombre' => 'required|string|max:150',
            'municipio' => 'nullable|string|max:100',
            'direccion' => 'nullable|string|max:255',
            'telefono' => 'nullable|string|max:20',
            'fecha_fundacion' => 'nullable|date',
        ]);

        $casaCultura->update($data);

        return redirect()->route('casas.index')->with('exito', 'Casa de cultura actualizada.');
    }

    public function destroy(CasaCultura $casaCultura)
    {
        try {
            $casaCultura->delete();
        } catch (QueryException $e) {
            return back()->with('error', 'No se puede eliminar: tiene cursos o maestros asociados.');
        }

        return redirect()->route('casas.index')->with('exito', 'Casa de cultura eliminada.');
    }
}
