<?php

namespace App\Models;

use App\Models\Concerns\SincronizaNombreConUsuario;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Perfil de rol DIRECTOR (tabla director): casa que dirige y fechas del
 * cargo. Su PK es el mismo id_usuario de la tabla usuario.
 */
class Director extends Model
{
    use SincronizaNombreConUsuario;

    protected $table = 'director';
    protected $primaryKey = 'id_director';
    public $incrementing = false;
    public $timestamps = false;

    protected $fillable = [
        'id_director',
        'nombre',
        'apellido_paterno',
        'apellido_materno',
        'id_casa_cultura',
        'fecha_inicio_cargo',
        'fecha_fin_cargo',
        'numero_nombramiento',
        'numero_empleado',
        'area',
    ];

    /**
     * Usuario al que pertenece este perfil (mismo id).
     */
    public function usuario()
    {
        return $this->belongsTo(Usuario::class, 'id_director', 'id_usuario');
    }

    /**
     * El cargo está vencido si fecha_fin_cargo ya pasó (el último día del
     * cargo todavía cuenta como vigente).
     */
    public function cargoVencido(): bool
    {
        return $this->fecha_fin_cargo !== null
            && Carbon::parse($this->fecha_fin_cargo)->startOfDay()->lt(today());
    }

    /**
     * Directores activos: su usuario está ACTIVO y su cargo no ha vencido.
     */
    public function scopeActivos(Builder $query): Builder
    {
        return $query
            ->whereHas('usuario', fn ($q) => $q->where('estado', 'ACTIVO'))
            ->where(fn ($q) => $q->whereNull('fecha_fin_cargo')->orWhereDate('fecha_fin_cargo', '>=', today()));
    }

    /**
     * Casa de cultura que dirige.
     */
    public function casaCultura()
    {
        return $this->belongsTo(CasaCultura::class, 'id_casa_cultura', 'id_casa_cultura');
    }

    /**
     * Historial de modificaciones que este director ha realizado en el
     * sistema (altas, ediciones y bajas de otros registros).
     */
    public function modificaciones()
    {
        return $this->hasMany(Modificacion::class, 'id_usuario', 'id_director');
    }
}
