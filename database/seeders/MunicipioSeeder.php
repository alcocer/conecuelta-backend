<?php

namespace Database\Seeders;

use App\Services\CatalogoMunicipiosService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Llena la tabla municipio con los 124 municipios de Chiapas de
 * database/data/municipios-chiapas.txt. Los que ya existen no se duplican y
 * su nombre se actualiza. Uso: php artisan db:seed --class=MunicipioSeeder
 */
class MunicipioSeeder extends Seeder
{
    public function run(): void
    {
        DB::table('municipio')->upsert(CatalogoMunicipiosService::filas(), ['cve_mun'], ['nombre']);
    }
}
