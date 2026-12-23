<?php

use App\Services\DatosPersonalesService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 2 (CURP): deja los CURP ya capturados en mayúsculas y sin espacios, y
 * unifica el CURP del maestro en maestro.curp.
 *
 * No cambia la estructura ni borra datos:
 * - alumno.curp, tutor.curp, maestro.curp y usuario.documento_identidad de
 *   administradores y directores pasan a mayúsculas y sin espacios.
 * - Si un maestro no tiene maestro.curp pero su usuario.documento_identidad es
 *   un CURP con formato oficial, se copia a maestro.curp (el documento se
 *   conserva tal cual).
 * - Si el cambio chocara con otro registro (mismo CURP ya en mayúsculas en la
 *   misma tabla), ese registro se deja como estaba para revisarlo a mano.
 *
 * Se puede correr varias veces sin efecto adicional.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->normalizar('alumno', 'id_alumno', 'curp');
        $this->normalizar('tutor', 'id_tutor', 'curp');
        $this->normalizar('maestro', 'id_maestro', 'curp');
        $this->normalizar('usuario', 'id_usuario', 'documento_identidad', fn ($q) => $q->whereIn('rol', ['ADMINISTRADOR', 'DIRECTOR']));
        $this->copiarDocumentoDeMaestros();
    }

    /**
     * Solo cambia datos (mayúsculas); no hay forma de recuperar el valor
     * original, así que no se revierte.
     */
    public function down(): void {}

    /**
     * Pasa a mayúsculas y sin espacios la columna indicada, saltando los
     * registros cuyo valor nuevo ya exista en otro registro de la misma tabla.
     */
    private function normalizar(string $tabla, string $llave, string $columna, ?Closure $filtro = null): void
    {
        if (! Schema::hasTable($tabla) || ! Schema::hasColumn($tabla, $columna)) {
            return;
        }

        $consulta = DB::table($tabla)->whereNotNull($columna);
        if ($filtro) {
            $filtro($consulta);
        }

        foreach ($consulta->get([$llave, $columna]) as $fila) {
            $original = $fila->{$columna};
            $nuevo = mb_strtoupper(trim($original));

            if ($nuevo === $original) {
                continue;
            }

            if ($nuevo === '') {
                DB::table($tabla)->where($llave, $fila->{$llave})->update([$columna => null]);

                continue;
            }

            $choca = DB::table($tabla)
                ->where($llave, '!=', $fila->{$llave})
                ->where($columna, $nuevo)
                ->exists();

            if (! $choca) {
                DB::table($tabla)->where($llave, $fila->{$llave})->update([$columna => $nuevo]);
            }
        }
    }

    /**
     * Maestros sin maestro.curp cuyo usuario.documento_identidad sea un CURP
     * válido: lo copia a maestro.curp si ningún otro maestro lo tiene.
     */
    private function copiarDocumentoDeMaestros(): void
    {
        if (! Schema::hasTable('maestro') || ! Schema::hasColumn('maestro', 'curp')) {
            return;
        }

        $maestros = DB::table('maestro')
            ->join('usuario', 'usuario.id_usuario', '=', 'maestro.id_maestro')
            ->where(fn ($q) => $q->whereNull('maestro.curp')->orWhere('maestro.curp', ''))
            ->whereNotNull('usuario.documento_identidad')
            ->get(['maestro.id_maestro', 'usuario.documento_identidad']);

        foreach ($maestros as $maestro) {
            $curp = mb_strtoupper(trim($maestro->documento_identidad));

            if (! preg_match(DatosPersonalesService::REGEX_CURP, $curp)) {
                continue;
            }

            if (DB::table('maestro')->where('curp', $curp)->exists()) {
                continue;
            }

            DB::table('maestro')->where('id_maestro', $maestro->id_maestro)->update(['curp' => $curp]);
        }
    }
};
