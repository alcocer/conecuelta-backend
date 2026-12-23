<?php

namespace App\Services;

use App\Models\CasaCultura;
use App\Models\Director;
use Illuminate\Validation\ValidationException;

/**
 * Regla: una casa de cultura solo puede tener un director ACTIVO (usuario
 * ACTIVO y cargo no vencido). Se usa desde los controladores Web y Api de
 * directores, siempre dentro de DB::transaction.
 */
class AsignacionDirectorService
{
    public const MENSAJE_CASA_OCUPADA = 'Esta casa de cultura ya tiene un director activo. Desactívalo o cámbialo de casa primero.';

    /**
     * Rechaza (422 / error de validación en id_casa_cultura) si la casa ya
     * tiene otro director activo distinto de $idDirectorExcluido.
     *
     * @throws ValidationException
     */
    public function exigirCasaSinOtroDirectorActivo(int $idCasa, ?int $idDirectorExcluido = null): void
    {
        // Bloquea la fila de la casa para que dos altas simultáneas no
        // dejen dos directores activos en la misma casa.
        CasaCultura::whereKey($idCasa)->lockForUpdate()->first();

        $ocupada = Director::activos()
            ->where('id_casa_cultura', $idCasa)
            ->when($idDirectorExcluido, fn ($q) => $q->where('id_director', '!=', $idDirectorExcluido))
            ->exists();

        if ($ocupada) {
            throw ValidationException::withMessages(['id_casa_cultura' => self::MENSAJE_CASA_OCUPADA]);
        }
    }

    /**
     * Deja al director como el de su nueva casa y, si cambió de casa, quita
     * su id_director de la casa anterior.
     */
    public function asignarCasa(Director $director, ?int $idCasaAnterior): void
    {
        CasaCultura::whereKey($director->id_casa_cultura)->update(['id_director' => $director->id_director]);

        if ($idCasaAnterior !== null && $idCasaAnterior !== (int) $director->id_casa_cultura) {
            CasaCultura::whereKey($idCasaAnterior)
                ->where('id_director', $director->id_director)
                ->update(['id_director' => null]);
        }
    }

    /**
     * ¿El director quedará activo con los datos que se van a guardar?
     */
    public function quedaraActivo(string $estado, ?string $fechaFinCargo): bool
    {
        if ($estado !== 'ACTIVO') {
            return false;
        }

        return $fechaFinCargo === null || ! (new Director(['fecha_fin_cargo' => $fechaFinCargo]))->cargoVencido();
    }
}
