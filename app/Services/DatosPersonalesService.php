<?php

namespace App\Services;

use App\Models\Tutor;
use App\Models\Usuario;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Reglas comunes de los datos personales (Fase 2):
 *
 * - CURP: 18 caracteres con el formato oficial, siempre en mayúsculas y único
 *   entre todas las personas con usuario del sistema. Dónde se guarda:
 *     ADMINISTRADOR y DIRECTOR → usuario.documento_identidad
 *     MAESTRO → maestro.curp · ALUMNO → alumno.curp · tutor → tutor.curp
 *   (el CURP de los tutores es único entre tutores; ver AccesoService).
 * - Correo electrónico: obligatorio, válido y único para administrador,
 *   director, maestro y tutor (no para alumno). Un registro viejo sin correo
 *   no se rompe: el correo se le pide al editarlo.
 */
class DatosPersonalesService
{
    /** Formato oficial del CURP (RENAPO). */
    public const REGEX_CURP = '/^[A-Z][AEIOUX][A-Z]{2}\d{2}(0[1-9]|1[0-2])(0[1-9]|[12]\d|3[01])[HMX](AS|BC|BS|CC|CL|CM|CS|CH|DF|DG|GT|GR|HG|JC|MC|MN|MS|NT|NL|OC|PL|QT|QR|SP|SL|SR|TC|TS|TL|VZ|YN|ZS|NE)[B-DF-HJ-NP-TV-Z]{3}[A-Z\d]\d$/';

    public const MENSAJE_CURP_FORMATO = 'El CURP no tiene el formato oficial (18 caracteres, por ejemplo GOMC800101HCSRRR09).';

    public const MENSAJE_CORREO_REPETIDO = 'Este correo electrónico ya está registrado.';

    /**
     * Deja el CURP del request sin espacios y en mayúsculas (solo si viene, para
     * no convertir en "vacío" un campo que no se mandó en una edición parcial).
     */
    public function normalizarCurp(Request $request, string $campo = 'curp'): void
    {
        if ($request->has($campo) && is_string($request->input($campo))) {
            $valor = mb_strtoupper(trim($request->input($campo)));
            $request->merge([$campo => $valor === '' ? null : $valor]);
        }
    }

    /**
     * Reglas del campo CURP: requerido u opcional, 18 caracteres, formato
     * oficial y que no lo tenga otra persona del sistema.
     *
     * @param  int|null  $idUsuario  usuario de la persona que se edita (para no compararla consigo misma)
     * @param  array  $extra  reglas que van después (p. ej. la de "otra casa" de AccesoService)
     */
    public function reglasCurp(bool $requerido, ?int $idUsuario = null, array $extra = []): array
    {
        return array_merge(
            ['bail', $requerido ? 'required' : 'nullable', 'string', 'size:18', $this->reglaFormatoCurp()],
            $extra,
            [$this->reglaCurpNoUsadoPorOtraPersona($idUsuario)],
        );
    }

    /**
     * Administradores y directores guardan su CURP en usuario.documento_identidad:
     * pasa el campo "curp" validado a esa columna.
     */
    public function curpComoDocumento(array $data): array
    {
        if (array_key_exists('curp', $data)) {
            $data['documento_identidad'] = $data['curp'];
            unset($data['curp']);
        }

        return $data;
    }

    /**
     * Reglas del CURP de un tutor: opcional, formato oficial; la unicidad entre
     * tutores la agrega AccesoService::reglaCurpUnico().
     */
    public function reglasCurpTutor(Closure $reglaUnico): array
    {
        return ['bail', 'nullable', 'string', 'size:18', $this->reglaFormatoCurp(), $reglaUnico];
    }

    /**
     * Regla de formato oficial del CURP.
     */
    public function reglaFormatoCurp(): Closure
    {
        return function (string $atributo, mixed $valor, Closure $fallar) {
            if (! is_string($valor) || ! preg_match(self::REGEX_CURP, $valor)) {
                $fallar(self::MENSAJE_CURP_FORMATO);
            }
        };
    }

    /**
     * Regla: el CURP no está registrado para otra persona con usuario
     * (administrador o director en usuario.documento_identidad, maestro o alumno
     * en su columna curp). No dice de quién es.
     */
    public function reglaCurpNoUsadoPorOtraPersona(?int $idUsuario): Closure
    {
        return function (string $atributo, mixed $valor, Closure $fallar) use ($idUsuario) {
            $curp = mb_strtoupper(trim((string) $valor));
            $distinto = fn ($q, $columna) => $idUsuario === null ? $q : $q->where($columna, '!=', $idUsuario);

            $usado = $distinto(DB::table('usuario')->whereIn('rol', ['ADMINISTRADOR', 'DIRECTOR'])
                ->whereRaw('UPPER(documento_identidad) = ?', [$curp]), 'id_usuario')->exists()
                || $distinto(DB::table('maestro')->whereRaw('UPPER(curp) = ?', [$curp]), 'id_maestro')->exists()
                || $distinto(DB::table('alumno')->whereRaw('UPPER(curp) = ?', [$curp]), 'id_alumno')->exists();

            if ($usado) {
                $fallar(AccesoService::MENSAJE_CURP_REPETIDO);
            }
        };
    }

    /**
     * Reglas del correo de un usuario (administrador, director o maestro).
     * Al crear siempre es obligatorio. Al editar también, salvo en la API cuando
     * no se manda y el registro ya tiene correo (edición parcial).
     */
    public function reglasCorreoUsuario(?Usuario $usuario = null): array
    {
        return array_values(array_filter([
            $usuario?->correo_electronico ? 'sometimes' : null,
            'required', 'email', 'max:150',
            Rule::unique('usuario', 'correo_electronico')->ignore($usuario?->id_usuario, 'id_usuario'),
        ]));
    }

    /**
     * Reglas del correo de un tutor: obligatorio, válido y único entre tutores.
     */
    public function reglasCorreoTutor(?Tutor $tutor = null): array
    {
        return array_values(array_filter([
            $tutor?->email ? 'sometimes' : null,
            'required', 'email', 'max:150',
            Rule::unique('tutor', 'email')->ignore($tutor?->id_tutor, 'id_tutor'),
        ]));
    }

    /**
     * Teléfono de administradores, directores y maestros: obligatorio, 10
     * dígitos, al dar de alta y al editar. En la edición por API (que acepta
     * cambios parciales) puede omitirse si la persona ya tiene teléfono, pero
     * no borrarse; a quien no tiene se le pide.
     */
    public function reglaTelefonoObligatorio(?Usuario $actual = null, bool $edicionParcial = false): string
    {
        if ($edicionParcial && $actual !== null && filled($actual->telefono)) {
            return 'sometimes|required|digits:10';
        }

        return 'required|digits:10';
    }

    /**
     * Mensajes en español para las reglas de correo.
     */
    public function mensajes(string $campoCorreo = 'correo_electronico'): array
    {
        return [
            "{$campoCorreo}.required" => 'El correo electrónico es obligatorio.',
            "{$campoCorreo}.email" => 'El correo electrónico no es válido.',
            "{$campoCorreo}.unique" => self::MENSAJE_CORREO_REPETIDO,
        ];
    }
}
