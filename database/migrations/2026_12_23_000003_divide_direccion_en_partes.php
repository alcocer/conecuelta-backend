<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 3: divide la dirección en Calle, Número, Colonia, Municipio, CP y
 * Referencias.
 *
 * - usuario (administrador, director, maestro y alumno): agrega calle, numero,
 *   colonia, municipio y cp (referencia ya existía).
 * - casa_cultura: agrega calle, numero, colonia y referencia (municipio y
 *   codigo_postal ya existían y se reutilizan).
 *
 * La columna "direccion" anterior se conserva y su valor se copia a "calle",
 * para no perder nada; el sistema deja de usarla. Se puede correr varias
 * veces: solo agrega lo que falta y solo copia a una calle vacía.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('usuario')) {
            $this->agregarColumnas('usuario', [
                'calle' => fn (Blueprint $t) => $t->string('calle', 255)->nullable()->after('direccion'),
                'numero' => fn (Blueprint $t) => $t->string('numero', 20)->nullable()->after('calle'),
                'colonia' => fn (Blueprint $t) => $t->string('colonia', 100)->nullable()->after('numero'),
                'municipio' => fn (Blueprint $t) => $t->string('municipio', 100)->nullable()->after('colonia'),
                'cp' => fn (Blueprint $t) => $t->string('cp', 5)->nullable()->after('municipio'),
            ]);
            $this->copiarDireccionACalle('usuario');
        }

        if (Schema::hasTable('casa_cultura')) {
            $this->agregarColumnas('casa_cultura', [
                'calle' => fn (Blueprint $t) => $t->string('calle', 255)->nullable()->after('direccion'),
                'numero' => fn (Blueprint $t) => $t->string('numero', 20)->nullable()->after('calle'),
                'colonia' => fn (Blueprint $t) => $t->string('colonia', 100)->nullable()->after('numero'),
                'referencia' => fn (Blueprint $t) => $t->string('referencia', 255)->nullable()->after('codigo_postal'),
            ]);
            $this->copiarDireccionACalle('casa_cultura');
        }
    }

    /**
     * Quita las columnas nuevas. La dirección anterior sigue en "direccion".
     */
    public function down(): void
    {
        foreach (['usuario' => ['calle', 'numero', 'colonia', 'municipio', 'cp'], 'casa_cultura' => ['calle', 'numero', 'colonia', 'referencia']] as $tabla => $columnas) {
            if (! Schema::hasTable($tabla)) {
                continue;
            }
            foreach ($columnas as $columna) {
                if (Schema::hasColumn($tabla, $columna)) {
                    Schema::table($tabla, fn (Blueprint $t) => $t->dropColumn($columna));
                }
            }
        }
    }

    /**
     * Agrega cada columna solo si todavía no existe.
     *
     * @param  array<string, Closure>  $columnas
     */
    private function agregarColumnas(string $tabla, array $columnas): void
    {
        foreach ($columnas as $nombre => $definir) {
            if (! Schema::hasColumn($tabla, $nombre)) {
                Schema::table($tabla, fn (Blueprint $t) => $definir($t));
            }
        }
    }

    /**
     * Copia la dirección anterior a "calle" donde la calle esté vacía.
     */
    private function copiarDireccionACalle(string $tabla): void
    {
        if (! Schema::hasColumn($tabla, 'direccion')) {
            return;
        }

        DB::table($tabla)
            ->whereNotNull('direccion')
            ->where('direccion', '!=', '')
            ->where(fn ($q) => $q->whereNull('calle')->orWhere('calle', ''))
            ->update(['calle' => DB::raw('direccion')]);
    }
};
