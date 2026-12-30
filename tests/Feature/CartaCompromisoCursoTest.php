<?php

namespace Tests\Feature;

use App\Models\CasaCultura;
use App\Models\Curso;
use App\Models\Maestro;
use App\Models\Modificacion;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\Concerns\CreaEsquemaDeUsuarios;
use Tests\TestCase;

/**
 * La carta compromiso pasa del maestro al curso: el formulario del maestro
 * ya no la pide (las anteriores se siguen viendo y descargando) y cada curso
 * guarda una sola carta, que se reemplaza y solo descarga quien ve el curso.
 */
class CartaCompromisoCursoTest extends TestCase
{
    use CreaEsquemaDeUsuarios;
    use RefreshDatabase;

    private CasaCultura $casa;

    private Usuario $director;

    private Usuario $directorOtraCasa;

    private Maestro $maestro;

    protected function setUp(): void
    {
        parent::setUp();
        $this->crearEsquemaDeUsuarios();
        $this->crearEsquemaDeCasasYDirectores();
        $this->crearEsquemaAcademico();
        Storage::fake('local');

        $this->casa = $this->crearCasa('Casa A');
        $this->director = $this->crearDirector('directora', $this->casa)->usuario;
        $this->directorOtraCasa = $this->crearDirector('directorb', $this->crearCasa('Casa B'))->usuario;
        $this->maestro = $this->crearMaestro('maestroa', $this->casa);
    }

    private function datosCurso(array $cambios = []): array
    {
        return array_merge([
            'nombre_curso' => 'Pintura', 'id_casa_cultura' => $this->casa->id_casa_cultura,
            'id_maestro' => $this->maestro->id_maestro, 'periodo' => 'ENERO-JULIO', 'estado' => 'ACTIVO',
            'fecha_inicio' => '2027-01-11', 'fecha_fin' => '2027-06-30', 'dias' => ['LUNES'], 'hora_inicio' => '16:00', 'hora_fin' => '18:00',
        ], $cambios);
    }

    private function pdf(string $nombre = 'carta.pdf'): UploadedFile
    {
        return UploadedFile::fake()->create($nombre, 200, 'application/pdf');
    }

    // ------------------------------------------- Maestro

    public function test_el_formulario_de_maestro_ya_no_pide_cartas_y_las_anteriores_se_siguen_viendo(): void
    {
        $this->actingAs($this->director)->get('/maestros-nuevo')->assertOk()
            ->assertDontSee('name="carta_compromiso_1"', false)->assertDontSee('name="carta_compromiso_2"', false)
            ->assertSee('name="ine_documento"', false);
        $this->actingAs($this->director)->get("/maestros/{$this->maestro->id_maestro}/editar")->assertOk()
            ->assertDontSee('Carta compromiso 1');

        // Un maestro sin cartas no muestra el apartado.
        $this->actingAs($this->director)->get("/maestros/{$this->maestro->id_maestro}")->assertOk()
            ->assertDontSee('Cartas compromiso anteriores');

        // Con una carta anterior: se ve y se descarga con el control de acceso de sus documentos.
        Storage::disk('local')->put('maestros/carta-vieja.pdf', 'carta');
        $this->maestro->forceFill(['carta_compromiso_1' => 'maestros/carta-vieja.pdf'])->save();

        $this->actingAs($this->director)->get("/maestros/{$this->maestro->id_maestro}")->assertOk()
            ->assertSee('Cartas compromiso anteriores')->assertSee(route('maestros.documento', [$this->maestro, 'carta_compromiso_1']), false)
            ->assertDontSee('Carta compromiso 2');
        $this->actingAs($this->director)->get(route('maestros.documento', [$this->maestro, 'carta_compromiso_1']))->assertOk();
        $this->actingAs($this->directorOtraCasa)->get(route('maestros.documento', [$this->maestro, 'carta_compromiso_1']))->assertForbidden();
        Sanctum::actingAs($this->director);
        $this->get("/api/maestros/{$this->maestro->id_maestro}/documentos/carta_compromiso_1")->assertOk();

        // Ya no se pueden subir: se ignoran y la anterior no cambia.
        $this->putJson("/api/maestros/{$this->maestro->id_maestro}", ['carta_compromiso_1' => $this->pdf('nueva.pdf')])->assertOk();
        $this->assertSame('maestros/carta-vieja.pdf', $this->maestro->fresh()->carta_compromiso_1);
        Storage::disk('local')->assertExists('maestros/carta-vieja.pdf');
    }

    // ------------------------------------------- Curso

    public function test_un_curso_guarda_una_sola_carta_y_al_reemplazarla_borra_la_anterior(): void
    {
        $this->actingAs($this->director)->get(route('cursos.create'))->assertOk()
            ->assertSee('name="carta_compromiso"', false)->assertSee('enctype="multipart/form-data"', false);

        // Alta con carta (web).
        $this->actingAs($this->director)->post('/cursos', $this->datosCurso(['carta_compromiso' => $this->pdf()]))
            ->assertSessionHasNoErrors();
        $curso = Curso::sole();
        $primera = $curso->carta_compromiso;
        $this->assertNotNull($primera);
        $this->assertStringStartsWith("cursos/{$curso->id_curso}/", $primera);
        Storage::disk('local')->assertExists($primera);

        // Reemplazo (web): una sola carta, la vieja se borra del disco.
        $this->actingAs($this->director)->put("/cursos/{$curso->id_curso}", $this->datosCurso(['carta_compromiso' => $this->pdf('otra.pdf')]))
            ->assertSessionHasNoErrors();
        $segunda = $curso->fresh()->carta_compromiso;
        $this->assertNotSame($primera, $segunda);
        Storage::disk('local')->assertMissing($primera);
        Storage::disk('local')->assertExists($segunda);
        $this->assertCount(1, Storage::disk('local')->files("cursos/{$curso->id_curso}"));

        // Editar sin mandar archivo conserva la carta (es opcional).
        $this->actingAs($this->director)->put("/cursos/{$curso->id_curso}", $this->datosCurso(['cupo_maximo' => 15]))->assertSessionHasNoErrors();
        $this->assertSame($segunda, $curso->fresh()->carta_compromiso);

        // API: reemplaza también, y nunca devuelve la ruta interna.
        Sanctum::actingAs($this->director);
        $respuesta = $this->post("/api/cursos/{$curso->id_curso}", ['_method' => 'PUT', 'carta_compromiso' => $this->pdf('api.pdf')],
            ['Accept' => 'application/json'])->assertOk()->assertJsonPath('tiene_carta_compromiso', true);
        $this->assertArrayNotHasKey('carta_compromiso', $respuesta->json());
        Storage::disk('local')->assertMissing($segunda);
        $this->getJson("/api/cursos/{$curso->id_curso}")->assertOk()->assertJsonMissingPath('carta_compromiso');

        // Bitácora: se subió una vez y se reemplazó dos.
        $this->assertSame(1, Modificacion::where('descripcion', 'like', 'Subió la carta compromiso%')->count());
        $this->assertSame(2, Modificacion::where('descripcion', 'like', 'Reemplazó la carta compromiso%')->count());

        // La ficha la ofrece para descargar.
        $this->actingAs($this->director)->get("/cursos/{$curso->id_curso}")->assertOk()->assertSee(route('cursos.carta', $curso), false);
    }

    public function test_la_carta_debe_ser_pdf_jpg_o_png_de_hasta_5_mb(): void
    {
        $this->actingAs($this->director)->post('/cursos', $this->datosCurso(['carta_compromiso' => UploadedFile::fake()->create('carta.docx', 10, 'application/vnd.openxmlformats-officedocument.wordprocessingml.document')]))
            ->assertSessionHasErrors('carta_compromiso');
        $this->actingAs($this->director)->post('/cursos', $this->datosCurso(['carta_compromiso' => UploadedFile::fake()->create('carta.pdf', 6000, 'application/pdf')]))
            ->assertSessionHasErrors('carta_compromiso');
        // Un archivo que dice ser PDF pero es texto se rechaza: se revisa el
        // contenido real (archivo de verdad, no uno falso de Laravel, que
        // reporta el tipo según el nombre).
        $ruta = tempnam(sys_get_temp_dir(), 'carta');
        file_put_contents($ruta, 'esto no es un pdf');
        $falso = new UploadedFile($ruta, 'carta.pdf', 'application/pdf', null, true);
        Sanctum::actingAs($this->director);
        $this->post('/api/cursos', $this->datosCurso(['carta_compromiso' => $falso]), ['Accept' => 'application/json'])
            ->assertStatus(422)->assertJsonValidationErrors('carta_compromiso');

        $this->assertSame(0, Curso::count());
        $this->post('/api/cursos', $this->datosCurso(['carta_compromiso' => UploadedFile::fake()->image('carta.png')]), ['Accept' => 'application/json'])
            ->assertCreated();
    }

    public function test_un_director_de_otra_casa_no_puede_descargar_la_carta(): void
    {
        $curso = $this->crearCurso('Pintura', $this->casa, $this->maestro);
        Storage::disk('local')->put("cursos/{$curso->id_curso}/carta.pdf", 'carta');
        $curso->forceFill(['carta_compromiso' => "cursos/{$curso->id_curso}/carta.pdf"])->save();

        $this->actingAs($this->director)->get(route('cursos.carta', $curso))->assertOk();
        $this->actingAs($this->directorOtraCasa)->get(route('cursos.carta', $curso))->assertForbidden();

        Sanctum::actingAs($this->directorOtraCasa);
        $this->getJson("/api/cursos/{$curso->id_curso}/carta-compromiso")->assertForbidden();
        Sanctum::actingAs($this->director);
        $this->get("/api/cursos/{$curso->id_curso}/carta-compromiso")->assertOk();

        // Sin carta cargada: 404.
        $sinCarta = $this->crearCurso('Teatro', $this->casa, $this->maestro);
        $this->getJson("/api/cursos/{$sinCarta->id_curso}/carta-compromiso")->assertNotFound();
    }
}
