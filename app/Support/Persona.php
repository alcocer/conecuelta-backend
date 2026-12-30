<?php

namespace App\Support;

use App\Models\Administrador;
use App\Models\Alumno;
use App\Models\Director;
use App\Models\Maestro;
use App\Models\Tutor;
use App\Models\Usuario;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * Una persona del sistema que se puede dar de baja, reactivar, eliminar
 * definitivamente y cuyo historial se consulta: administrador, director,
 * maestro, alumno o tutor. Reúne en un solo lugar lo que cambia entre ellos
 * (dónde está su estado, su casa, su ruta, el texto de confirmación...).
 *
 * Los cuatro primeros guardan estado, fecha_baja y motivo_baja en usuario;
 * el tutor no inicia sesión y los guarda en su propia tabla.
 */
class Persona
{
    /** tipo => [modelo, entidad de la bitácora, prefijo de rutas web, etiqueta]. */
    public const TIPOS = [
        'administrador' => [Administrador::class, 'Administrador', 'administradores', 'administrador'],
        'director' => [Director::class, 'Director', 'directores', 'director'],
        'maestro' => [Maestro::class, 'Maestro', 'maestros', 'maestro'],
        'alumno' => [Alumno::class, 'Alumno', 'alumnos', 'alumno'],
        'tutor' => [Tutor::class, 'Tutor', 'tutores', 'tutor'],
    ];

    private function __construct(public readonly string $tipo, public readonly Model $modelo) {}

    /**
     * Busca a la persona por tipo e id (404 si no existe).
     */
    public static function buscar(string $tipo, int|string $id): self
    {
        if (! isset(self::TIPOS[$tipo])) {
            throw new InvalidArgumentException("Tipo de persona desconocido: {$tipo}");
        }

        return new self($tipo, self::TIPOS[$tipo][0]::findOrFail($id));
    }

    /**
     * Envuelve un modelo ya cargado.
     */
    public static function desde(Model $modelo): self
    {
        foreach (self::TIPOS as $tipo => [$clase]) {
            if ($modelo instanceof $clase) {
                return new self($tipo, $modelo);
            }
        }

        throw new InvalidArgumentException('El modelo no es una persona: '.$modelo::class);
    }

    public function esTutor(): bool
    {
        return $this->tipo === 'tutor';
    }

    /**
     * Usuario de acceso (null para el tutor).
     */
    public function usuario(): ?Usuario
    {
        return $this->esTutor() ? null : $this->modelo->usuario;
    }

    /**
     * Registro que guarda estado, fecha_baja y motivo_baja: el usuario o el tutor.
     */
    public function registroEstado(): Model
    {
        return $this->esTutor() ? $this->modelo : $this->modelo->usuario;
    }

    public function id(): int
    {
        return (int) $this->modelo->getKey();
    }

    public function estado(): string
    {
        return (string) ($this->registroEstado()->estado ?: 'ACTIVO');
    }

    public function estaActiva(): bool
    {
        return $this->estado() === 'ACTIVO';
    }

    public function nombre(): string
    {
        return $this->registroEstado()->nombreCompleto();
    }

    /** Entidad con la que se anota en la bitácora ("Alumno", "Tutor"...). */
    public function entidad(): string
    {
        return self::TIPOS[$this->tipo][1];
    }

    /** "alumno", "tutor"... para los mensajes. */
    public function etiqueta(): string
    {
        return self::TIPOS[$this->tipo][3];
    }

    /** Prefijo de las rutas web ("alumnos", "tutores"...). */
    public function prefijoRutas(): string
    {
        return self::TIPOS[$this->tipo][2];
    }

    /**
     * Casa de cultura de la persona (null para administradores).
     */
    public function idCasa(): ?int
    {
        $casa = $this->tipo === 'administrador' ? null : $this->modelo->id_casa_cultura;

        return $casa === null ? null : (int) $casa;
    }

    public function nombreCasa(): ?string
    {
        return $this->tipo === 'administrador' ? null : $this->modelo->casaCultura?->nombre;
    }

    /** Ficha de la persona en el panel web. */
    public function urlFicha(): string
    {
        return route($this->prefijoRutas().'.show', $this->id());
    }

    /** Listado de su sección en el panel web. */
    public function urlListado(): string
    {
        return route($this->prefijoRutas().'.index');
    }

    /**
     * Texto que el administrador general debe escribir para confirmar la
     * eliminación definitiva: el usuario de acceso (administradores y
     * directores), o el nombre completo de quien no tiene usuario (tutores,
     * maestros y alumnos).
     */
    public function textoConfirmacion(): string
    {
        return $this->tieneUsuarioDeAcceso() ? (string) $this->usuario()->usuario_login : $this->nombre();
    }

    /** "el usuario de acceso" o "el nombre completo", para las instrucciones. */
    public function queEscribir(): string
    {
        return $this->tieneUsuarioDeAcceso() ? 'el usuario de acceso' : 'el nombre completo';
    }

    /** Si la persona tiene usuario de acceso (solo administradores y directores). */
    private function tieneUsuarioDeAcceso(): bool
    {
        return filled($this->usuario()?->usuario_login);
    }
}
