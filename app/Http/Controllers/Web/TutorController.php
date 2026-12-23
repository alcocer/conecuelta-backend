<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Alumno;
use App\Models\Tutor;
use App\Services\RegistroModificacionService;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/**
 * Panel web de tutores (padre, madre o responsable) de los alumnos.
 */
class TutorController extends Controller
{
    private const REGEX_SOLO_LETRAS = 'regex:/^[A-Za-zÁÉÍÓÚÜÑáéíóúüñ\s]+$/u';

    private const MENSAJES_SOLO_LETRAS = [
        'nombre.regex' => 'El nombre solo debe contener letras.',
        'apellido_paterno.regex' => 'El apellido paterno solo debe contener letras.',
        'apellido_materno.regex' => 'El apellido materno solo debe contener letras.',
    ];

    /**
     * Recibe el servicio de bitácora.
     */
    public function __construct(private RegistroModificacionService $modificaciones) {}

    /**
     * Muestra la lista de tutores.
     */
    public function index()
    {
        $tutores = Tutor::withCount('alumnos')->orderBy('nombre')->get();

        return view('tutores.index', compact('tutores'));
    }

    /**
     * Muestra la ficha de un tutor con sus alumnos.
     */
    public function show(Tutor $tutor)
    {
        $tutor->load(['alumnos.usuario']);

        return view('tutores.show', compact('tutor'));
    }

    /**
     * Busca alumnos por nombre, apellidos o CURP para ver quién es su tutor.
     */
    public function buscarAlumno(Request $request)
    {
        $termino = $request->query('q');
        $alumnos = collect();

        if ($termino) {
            $alumnos = Alumno::with(['usuario', 'tutor'])
                ->whereHas('usuario', function ($q) use ($termino) {
                    $q->where('nombre', 'like', "%{$termino}%")
                        ->orWhere('apellido_paterno', 'like', "%{$termino}%")
                        ->orWhere('apellido_materno', 'like', "%{$termino}%");
                })
                ->orWhere('curp', 'like', "%{$termino}%")
                ->get();
        }

        return view('tutores.buscar-alumno', compact('alumnos', 'termino'));
    }

    /**
     * Muestra el formulario vacío de tutor.
     */
    public function create()
    {
        return view('tutores.form', ['tutor' => new Tutor]);
    }

    /**
     * Valida y crea el tutor, guarda su foto si se subió y lo anota en la bitácora.
     */
    public function store(Request $request)
    {
        $data = $this->validarDatos($request);

        $tutor = Tutor::create($data);

        if ($request->hasFile('foto')) {
            $tutor->update(['foto' => $request->file('foto')->store('tutores/'.$tutor->id_tutor, 'local')]);
        }

        $this->modificaciones->registrar($request->user(), 'CREAR', 'Tutor', "Registró al tutor {$tutor->nombre} {$tutor->apellido_paterno} {$tutor->apellido_materno}.");

        return redirect()->route('tutores.index')->with('exito', 'Tutor registrado correctamente.');
    }

    /**
     * Muestra el formulario de edición del tutor.
     */
    public function edit(Tutor $tutor)
    {
        return view('tutores.form', compact('tutor'));
    }

    /**
     * Guarda los cambios del tutor y los anota en la bitácora.
     */
    public function update(Request $request, Tutor $tutor)
    {
        $data = $this->validarDatos($request, $tutor);

        $tutor->update($data);

        $this->modificaciones->registrar($request->user(), 'ACTUALIZAR', 'Tutor', "Actualizó los datos del tutor {$tutor->nombre} {$tutor->apellido_paterno} {$tutor->apellido_materno}.");

        return redirect()->route('tutores.index')->with('exito', 'Tutor actualizado.');
    }

    /**
     * Elimina al tutor; si todavía tiene alumnos muestra el error. Lo anota en la bitácora.
     */
    public function destroy(Request $request, Tutor $tutor)
    {
        $nombreCompleto = trim("{$tutor->nombre} {$tutor->apellido_paterno} {$tutor->apellido_materno}");

        try {
            $tutor->delete();
        } catch (QueryException $e) {
            return back()->with('error', 'No se puede eliminar: el tutor tiene alumnos asociados. Reasigne esos alumnos a otro tutor primero.');
        }

        $this->modificaciones->registrar($request->user(), 'ELIMINAR', 'Tutor', "Eliminó al tutor {$nombreCompleto}.");

        return redirect()->route('tutores.index')->with('exito', 'Tutor eliminado.');
    }

    /**
     * Reemplaza la fotografía del tutor en el disco privado (borra la anterior).
     */
    public function subirFoto(Request $request, Tutor $tutor)
    {
        $request->validate([
            'foto' => 'required|image|max:5120',
        ]);

        if ($tutor->foto) {
            Storage::disk('local')->delete($tutor->foto);
        }

        $tutor->update(['foto' => $request->file('foto')->store('tutores/'.$tutor->id_tutor, 'local')]);

        return back()->with('exito', 'Fotografía actualizada correctamente.');
    }

    /**
     * Sirve la fotografía del tutor desde el disco privado, o 404 si no tiene.
     */
    public function foto(Tutor $tutor)
    {
        if (! $tutor->foto || ! Storage::disk('local')->exists($tutor->foto)) {
            abort(404, 'El tutor no tiene fotografía cargada.');
        }

        return Storage::disk('local')->response($tutor->foto);
    }

    /**
     * Reglas de validación comunes a alta y edición. La CURP debe ser única
     * (ignorando al propio tutor al editar) y el apellido materno vacío se guarda
     * como 'SIN APELLIDO'.
     */
    private function validarDatos(Request $request, ?Tutor $tutor = null): array
    {
        $data = $request->validate([
            'nombre' => ['required', 'string', 'max:100', self::REGEX_SOLO_LETRAS],
            'apellido_paterno' => ['required', 'string', 'max:100', self::REGEX_SOLO_LETRAS],
            'apellido_materno' => ['nullable', 'string', 'max:100', self::REGEX_SOLO_LETRAS],
            'sexo' => 'nullable|in:MASCULINO,FEMENINO,OTRO,PREFIERO NO DECIRLO',
            'calle' => 'nullable|string|max:150',
            'colonia' => 'nullable|string|max:100',
            'numero' => 'nullable|string|max:20',
            'cp' => 'nullable|string|max:10',
            'municipio' => 'nullable|string|max:100',
            'referencia' => 'nullable|string|max:255',
            'telefono1' => 'nullable|digits:10',
            'email' => 'nullable|email|max:150',
            'curp' => 'nullable|string|size:18|unique:tutor,curp'.($tutor ? ','.$tutor->id_tutor.',id_tutor' : ''),
            'foto' => 'nullable|image|max:5120',
        ], self::MENSAJES_SOLO_LETRAS);

        $data['apellido_materno'] = ($data['apellido_materno'] ?? null) ?: 'SIN APELLIDO';
        unset($data['foto']);

        return $data;
    }
}
