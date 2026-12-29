<?php

namespace App\Models;

use App\Models\Concerns\GuardaNombreDeUsuario;
use Illuminate\Database\Eloquent\Model;

/**
 * Pago hecho para una inscripción (tabla pago).
 */
class Pago extends Model
{
    use GuardaNombreDeUsuario;

    public const COLUMNA_USUARIO = 'id_usuario_recibio';

    public const COLUMNA_NOMBRE = 'nombre_recibio';

    public const RELACION_USUARIO = 'usuarioRecibio';

    protected $table = 'pago';
    protected $primaryKey = 'id_pago';
    public $timestamps = false;

    protected $fillable = [
        'id_inscripcion',
        'fecha_pago',
        'monto',
        'metodo_pago',
        'numero_recibo',
        'id_usuario_recibio',
        'nombre_recibio',
    ];

    /**
     * Inscripción a la que se aplica el pago.
     */
    public function inscripcion()
    {
        return $this->belongsTo(Inscripcion::class, 'id_inscripcion', 'id_inscripcion');
    }

    /**
     * Usuario que recibió y registró el pago.
     */
    public function usuarioRecibio()
    {
        return $this->belongsTo(Usuario::class, 'id_usuario_recibio', 'id_usuario');
    }
}
