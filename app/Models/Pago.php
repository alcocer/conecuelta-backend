<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Pago extends Model
{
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
    ];

    public function inscripcion()
    {
        return $this->belongsTo(Inscripcion::class, 'id_inscripcion', 'id_inscripcion');
    }

    public function usuarioRecibio()
    {
        return $this->belongsTo(Usuario::class, 'id_usuario_recibio', 'id_usuario');
    }
}
