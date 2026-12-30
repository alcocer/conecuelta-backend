<?php

namespace App\Models;

use App\Models\Concerns\TieneMunicipio;
use App\Services\DireccionService;
use App\Services\PermisoAreaService;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Sanctum\HasApiTokens;

/**
 * Usuario del sistema y modelo de autenticación (tabla usuario). Guarda los
 * datos comunes y el rol; los datos propios de cada rol están en su tabla
 * (administrador, director, maestro o alumno) con el mismo id.
 */
class Usuario extends Authenticatable
{
    use HasApiTokens;
    use TieneMunicipio;

    /**
     * Roles que inician sesión. Maestros y alumnos son solo registros: se
     * capturan en el sistema, pero no tienen usuario ni contraseña y nunca
     * entran (ni al panel web ni a la API).
     */
    public const ROLES_CON_ACCESO = ['ADMINISTRADOR', 'DIRECTOR'];

    protected $table = 'usuario';
    protected $primaryKey = 'id_usuario';
    public $timestamps = false;

    protected $fillable = [
        'nombre',
        'apellido_paterno',
        'apellido_materno',
        'documento_identidad',
        'fecha_nacimiento',
        'genero',
        'direccion',
        'calle',
        'numero',
        'colonia',
        'cve_mun',
        'cp',
        'referencia',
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

    /**
     * Conversión de tipos: fechas y contraseña cifrada automáticamente al asignarla (hashed).
     */
    protected function casts(): array
    {
        return [
            'fecha_nacimiento' => 'date',
            'fecha_registro' => 'datetime',
            'fecha_baja' => 'datetime',
            'contrasena' => 'hashed',
        ];
    }

    /**
     * Indica a Laravel que la contraseña está en la columna 'contrasena'
     * (y no en 'password').
     */
    public function getAuthPassword(): string
    {
        return $this->contrasena;
    }

    /**
     * Nombre completo para mostrar ("Ana López Ruiz"); omite el apellido
     * materno cuando se guardó como 'SIN APELLIDO'.
     */
    public function nombreCompleto(): string
    {
        $materno = $this->apellido_materno === 'SIN APELLIDO' ? '' : $this->apellido_materno;

        return trim(preg_replace('/\s+/', ' ', "{$this->nombre} {$this->apellido_paterno} {$materno}"));
    }

    /**
     * Solo los registros activos (para listas donde se elige a alguien en un
     * registro nuevo).
     */
    public function scopeActivos($query)
    {
        return $query->where($this->getTable().'.estado', 'ACTIVO');
    }

    /**
     * Apellido completo (paterno + materno) para no tener que tocar todo el
     * código/vistas que ya muestran el nombre completo como "nombre apellido".
     */
    public function getApellidoAttribute(): string
    {
        return trim(($this->apellido_paterno ?? '').' '.($this->apellido_materno ?? ''));
    }

    /**
     * Perfil de administrador, si el usuario tiene ese rol.
     */
    public function administrador()
    {
        return $this->hasOne(Administrador::class, 'id_administrador', 'id_usuario');
    }

    /**
     * Perfil de director, si el usuario tiene ese rol.
     */
    public function director()
    {
        return $this->hasOne(Director::class, 'id_director', 'id_usuario');
    }

    /**
     * Perfil de maestro, si el usuario tiene ese rol.
     */
    public function maestro()
    {
        return $this->hasOne(Maestro::class, 'id_maestro', 'id_usuario');
    }

    /**
     * Perfil de alumno, si el usuario tiene ese rol.
     */
    public function alumno()
    {
        return $this->hasOne(Alumno::class, 'id_alumno', 'id_usuario');
    }

    /**
     * Devuelve el perfil que corresponde al rol del usuario, o null si no tiene uno válido.
     */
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

    /**
     * Indica si el rol del usuario puede iniciar sesión.
     */
    public function puedeIniciarSesion(): bool
    {
        return in_array($this->rol, self::ROLES_CON_ACCESO, true);
    }

    /**
     * Dirección completa armada con sus partes (calle y número, colonia,
     * municipio y código postal), o "" si no tiene ninguna.
     */
    public function direccionCompleta(): string
    {
        return DireccionService::armar($this->calle, $this->numero, $this->colonia, $this->nombre_municipio, $this->cp);
    }

    /**
     * Indica si puede usar un área del sistema (permisos por área de los
     * administradores; a los demás roles no los restringe). Ver PermisoAreaService.
     */
    public function tieneArea(string $area): bool
    {
        return app(PermisoAreaService::class)->tieneArea($this, $area);
    }

    /**
     * Indica si es el administrador general.
     */
    public function esAdministradorGeneral(): bool
    {
        return app(PermisoAreaService::class)->esGeneral($this);
    }
}
