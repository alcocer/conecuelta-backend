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
     * persona que hizo el cambio (activa, dada de baja o ya eliminada), acción
     * y entidad. Pagina de 50 en 50, salvo en modo impresión.
     */
    public function index(Request $request)
    {
        $query = Modificacion::with('usuario')->orderByDesc('fecha_hora');

        if ($request->filled('id_usuario')) {
            $query->where('id_usuario', $request->integer('id_usuario'));
        } elseif ($request->filled('eliminado')) {
            // Persona ya eliminada: solo queda su nombre guardado.
            $query->whereDoesntHave('usuario')->where('nombre_usuario', $request->string('eliminado'));
        }

        if (in_array($request->query('accion'), Modificacion::ACCIONES, true)) {
            $query->where('accion', $request->query('accion'));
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

        // Administradores y directores (activos o dados de baja) y cualquier
        // otra persona que aparezca en la bitácora.
        $usuarios = Usuario::where(fn ($q) => $q->whereIn('rol', ['ADMINISTRADOR', 'DIRECTOR'])
            ->orWhereIn('id_usuario', Modificacion::select('id_usuario')->whereNotNull('id_usuario')))
            ->orderBy('nombre')->orderBy('apellido_paterno')
            ->get();

        // Personas eliminadas definitivamente que hicieron cambios.
        $eliminados = Modificacion::whereDoesntHave('usuario')->whereNotNull('nombre_usuario')
            ->distinct()->orderBy('nombre_usuario')->pluck('nombre_usuario');

        $acciones = Modificacion::ACCIONES;

        $entidades = Modificacion::select('entidad')->distinct()->orderBy('entidad')->pluck('entidad');

        return view('modificaciones.index', compact('modificaciones', 'usuarios', 'eliminados', 'acciones', 'entidades', 'imprimiendo'));
    }
}
