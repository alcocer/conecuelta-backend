<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Sanctum\HasApiTokens;

class Usuario extends Authenticatable
{
    use HasApiTokens;

    protected $table = 'usuario';
    protected $primaryKey = 'id_usuario';
    public $timestamps = false;

    protected $fillable = [
        'nombre',
        'apellido',
        'documento_identidad',
        'fecha_nacimiento',
        'genero',
        'direccion',
        'telefono',
        'correo_electronico',
        'usuario_login',
        'contrasena',
        'rol',
        'foto',
        'estado',
    ];

    protected $hidden = [
        'contrasena',
    ];

    protected function casts(): array
    {
        return [
            'fecha_nacimiento' => 'date',
            'fecha_registro' => 'datetime',
            'contrasena' => 'hashed',
        ];
    }

    public function getAuthPassword(): string
    {
        return $this->contrasena;
    }

    public function administrador()
    {
        return $this->hasOne(Administrador::class, 'id_administrador', 'id_usuario');
    }

    public function director()
    {
        return $this->hasOne(Director::class, 'id_director', 'id_usuario');
    }

    public function maestro()
    {
        return $this->hasOne(Maestro::class, 'id_maestro', 'id_usuario');
    }

    public function alumno()
    {
        return $this->hasOne(Alumno::class, 'id_alumno', 'id_usuario');
    }

    public function perfilRol()
    {
        return match ($this->rol) {
            'ADMINISTRADOR' => $this->administrador,
            'DIRECTOR' => $this->director,
            'MAESTRO' => $this->maestro,
            'ALUMNO' => $this->alumno,
            default => null,
        };
    }
}
