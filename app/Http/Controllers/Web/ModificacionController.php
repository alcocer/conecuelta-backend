<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Modificacion;
use App\Models\Usuario;
use Illuminate\Http\Request;

class ModificacionController extends Controller
{
    public function index(Request $request)
    {
        $query = Modificacion::with('usuario')->orderByDesc('fecha_hora');

        if ($request->filled('id_usuario')) {
            $query->where('id_usuario', $request->integer('id_usuario'));
        }

        if ($request->filled('entidad')) {
            $query->where('entidad', $request->string('entidad'));
        }

        $modificaciones = $query->paginate(50)->withQueryString();

        $usuarios = Usuario::whereIn('rol', ['ADMINISTRADOR', 'DIRECTOR'])
            ->orderBy('nombre')
            ->get();

        $entidades = Modificacion::select('entidad')->distinct()->orderBy('entidad')->pluck('entidad');

        return view('modificaciones.index', compact('modificaciones', 'usuarios', 'entidades'));
    }
}
