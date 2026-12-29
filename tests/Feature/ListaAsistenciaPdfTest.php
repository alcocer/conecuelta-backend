<?php

namespace Tests\Feature;

use App\Models\Curso;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\CreaEsquemaDeUsuarios;
use Tests\TestCase;

/**
 * Lista de asistencia en PDF para tomarla en papel: hoja carta horizontal,
 * 10 casillas por alumno (con espacio para la fecha de cada clase), sin la
 * columna "Presente / Firma" y con la firma del instructor al pie.
 */
class ListaAsistenciaPdfTest extends TestCase
{
    use CreaEsquemaDeUsuarios;
    use RefreshDatabase;

    private Usuario $director;

    private Curso $curso;

    protected function setUp(): void
    {
        parent::setUp();
        $this->crearEsquemaDeUsuarios();
        $this->crearEsquemaDeCasasYDirectores();
        $this->crearEsquemaAcademico();

        $casa = $this->crearCasa('Casa A');
        $this->director = $this->crearDirector('directora', $casa)->usuario;
        $maestro = $this->crearMaestro('maestroa', $casa);
        $tutor = $this->crearTutor('Tutor', $casa);
        $this->curso = $this->crearCurso('Taller de pintura', $casa, $maestro);

        $this->crearInscripcion($this->crearAlumno('Beatriz', $casa, $tutor, 'GOMC800101HCSRRR09'), $this->curso, 'F-1');
        $this->crearInscripcion($this->crearAlumno('Andres', $casa, $tutor, 'LOPM900215MCSPRR01'), $this->curso, 'F-2');
        $retirado = $this->crearInscripcion($this->crearAlumno('Retirado', $casa, $tutor, 'RACS120310MCSMRF01'), $this->curso, 'F-3');
        $retirado->update(['estado' => 'RETIRADA']);
    }

    public function test_el_pdf_se_genera_horizontal_con_10_columnas_y_sin_firma_por_alumno(): void
    {
        $r = $this->actingAs($this->director)->get('/asistencia/pdf?id_curso='.$this->curso->id_curso.'&fecha=2027-01-05')->assertOk();
        $this->assertStringContainsString('application/pdf', $r->headers->get('Content-Type'));
        $pdf = $r->getContent();
        $this->assertStringStartsWith('%PDF', $pdf);

        // Carta horizontal: 792 x 612 puntos.
        $this->assertMatchesRegularExpression('/\/MediaBox \[0\.0+ 0\.0+ 792\.0+ 612\.0+\]/', $pdf);

        $texto = $this->textoDelPdf($pdf);
        $this->assertStringContainsString('Taller de pintura', $texto);
        $this->assertStringContainsString('Beatriz', $texto);
        $this->assertStringContainsString('Andres', $texto);
        $this->assertStringNotContainsString('Retirado', $texto);
        $this->assertStringContainsString('Fecha de impresión: '.now()->format('d/m/Y'), $texto);
        // Ya no lleva la fecha de una sola clase ni la columna "Presente / Firma".
        $this->assertStringNotContainsString('05/01/2027', $texto);
        $this->assertStringNotContainsString('2027-01-05', $texto);
        $this->assertStringNotContainsString('Presente', $texto);
        // "Firma" solo aparece una vez: la del instructor, al pie de la hoja.
        $this->assertSame(1, substr_count($texto, 'Firma'));
        $this->assertStringContainsString('Firma del instructor', $texto);
    }

    public function test_la_tabla_tiene_10_casillas_por_alumno_y_espacio_para_la_fecha(): void
    {
        $this->curso->load(['casaCultura', 'maestro.usuario']);
        $html = view('asistencia.pdf', [
            'curso' => $this->curso,
            'alumnos' => collect([['nombre' => 'Andres Prueba', 'alergia' => false], ['nombre' => 'Beatriz Prueba', 'alergia' => false]]),
            'fechaImpresion' => '29/12/2026',
        ])->render();

        // Encabezado: columnas numeradas del 1 al 10 y, debajo, un espacio en
        // blanco para la fecha de cada clase. Se repite en cada página.
        for ($clase = 1; $clase <= 10; $clase++) {
            $this->assertStringContainsString('<th class="clase">'.$clase.'</th>', $html);
        }
        $this->assertSame(10, substr_count($html, '<th class="clase fecha"></th>'));
        $this->assertStringContainsString('thead { display: table-header-group; }', $html);

        // 10 casillas cuadradas de 8 mm por alumno, con el número y el nombre.
        $this->assertSame(20, substr_count($html, '<div class="casilla"></div>'));
        $this->assertStringContainsString('.casilla { width: 8mm; height: 8mm; border: 1px solid #333;', $html);
        $this->assertStringContainsString('<td class="num">1</td>', $html);
        $this->assertStringContainsString('<td class="nombre">Beatriz Prueba</td>', $html);

        // Sin columna de firma por alumno; una sola línea de firma (fija al pie de cada hoja).
        $this->assertStringNotContainsString('Presente / Firma', $html);
        $this->assertSame(1, substr_count($html, '<div class="firma">'));
        $this->assertSame(1, substr_count($html, 'Firma del instructor:'));
        $this->assertStringContainsString('.firma { position: fixed;', $html);
    }

    /** Texto legible de un PDF de dompdf (mismo método que el recorrido). */
    private function textoDelPdf(string $pdf): string
    {
        $texto = '';
        preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', $pdf, $flujos);
        foreach ($flujos[1] as $flujo) {
            $plano = @gzuncompress($flujo);
            preg_match_all('/\((?:\\\\.|[^\\\\)])*\)/s', $plano === false ? $flujo : $plano, $cadenas);
            foreach ($cadenas[0] as $cadena) {
                $valor = stripcslashes(substr($cadena, 1, -1));
                if (str_contains($valor, "\0") && strlen($valor) % 2 === 0) {
                    $valor = mb_convert_encoding($valor, 'UTF-8', 'UTF-16BE');
                }
                $texto .= $valor;
            }
            $texto .= ' ';
        }

        return $texto;
    }
}
