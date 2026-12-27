<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Municipio;
use Illuminate\Http\JsonResponse;

/**
 * Catálogo de municipios de Chiapas (solo lectura), para llenar las listas de
 * municipio de las aplicaciones que usan la API. Al guardar se manda cve_mun.
 */
class MunicipioController extends Controller
{
    /**
     * Lista los 124 municipios en orden alfabético: [{cve_mun, nombre}, ...].
     */
    public function index(): JsonResponse
    {
        return response()->json(Municipio::ordenados());
    }
}
