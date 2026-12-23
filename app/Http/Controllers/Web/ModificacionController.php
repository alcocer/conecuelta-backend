<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Modificacion;
use App\Models\Usuario;
use Illuminate\Http\Request;

/**
 * Historial de cambios (bitácora) del sistema; solo lo consulta el ADMINISTRADOR.
 */
class ModificacionController extends Controller
{
    /**
     * Muestra la bitácora de la más reciente a la más antigua, con filtros por
     * usuario y entidad. Pagina de 50 en 50, salvo en modo impresión.
     */
    public function index(Request $request)
    {
        $query = Modificacion::with('usuario')->orderByDesc('fecha_hora');

        if ($request->filled('id_usuario')) {
            $query->where('id_usuario', $request->integer('id_usuario'));
        }

        if ($request->filled('entidad')) {
            $query->where('entidad', $request->string('entidad'));
        }

        // Para imprimir se trae el historial completo (respetando los
        // filtros activos) en vez de solo la página actual de 50.
        $imprimiendo = $request->boolean('imprimir');
        $modificaciones = $imprimiendo
            ? $query->get()
            : $query->paginate(50)->withQueryString();

        $usuarios = Usuario::whereIn('rol', ['ADMINISTRADOR', 'DIRECTOR'])
            ->orderBy('nombre')
            ->get();

        $entidades = Modificacion::select('entidad')->distinct()->orderBy('entidad')->pluck('entidad');

        return view('modificaciones.index', compact('modificaciones', 'usuarios', 'entidades', 'imprimiendo'));
    }
}
