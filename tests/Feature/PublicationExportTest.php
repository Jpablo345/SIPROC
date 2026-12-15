<?php

namespace Tests\Feature;

use App\Exports\PublicationsExport;
use App\Exports\Report\PublicationReport;
use App\Livewire\Publicaciones\IndexPublicaciones;
use App\Models\Article;
use App\Models\Book;
use App\Models\Institution;
use App\Models\Publication;
use App\Models\PublicationType;
use App\Models\Researcher;
use App\Models\ResearchGroup;
use App\Models\User;
use App\Queries\Publicaciones\PublicationIndexQuery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Livewire\Livewire;
use Livewire\Volt\Volt;
use Maatwebsite\Excel\Excel as Format;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use Tests\TestCase;

class PublicationExportTest extends TestCase
{
    use RefreshDatabase;

    public function test_excel_has_one_sheet_per_type_with_its_own_columns(): void
    {
        $thesis = $this->typeWithField('Tesis', 'director', 'Director');
        $patent = $this->typeWithField('Patente', 'registro', 'Número de registro');
        Article::factory()->create();
        Publication::factory()->count(2)->create(['type_id' => $thesis->type_id, 'extra_attributes' => ['director' => 'Marta Ruiz']]);
        Publication::factory()->create(['type_id' => $patent->type_id, 'extra_attributes' => ['registro' => 'NC-100']]);

        $excel = $this->excel();

        $this->assertSame(['Artículos Científicos', 'Patente', 'Tesis'], $excel->getSheetNames());

        $rows = $excel->getSheetByName('Tesis')->toArray();
        $this->assertCount(3, $rows);
        $this->assertSame('DIRECTOR', last($rows[0]));
        $this->assertSame('Marta Ruiz', last($rows[1]));
        $this->assertNotContains('NÚMERO DE REGISTRO', $rows[0]);
    }

    public function test_types_without_publications_have_no_sheet(): void
    {
        $this->typeWithField('Tesis', 'director', 'Director');
        Book::factory()->create();

        $this->assertSame(['Libros de Investigación'], $this->excel()->getSheetNames());
    }

    public function test_excel_without_results_still_opens(): void
    {
        $this->assertSame(['Artículos Científicos'], $this->excel()->getSheetNames());
    }

    public function test_sheet_names_are_valid_and_unique(): void
    {
        $long = 'Proyectos de investigación aplicada';
        foreach (['Software / App [2026]', "$long en salud", "$long en educación"] as $name) {
            Publication::factory()->create(['type_id' => PublicationType::create(['type_name' => $name])->type_id]);
        }

        $names = $this->excel()->getSheetNames();

        $this->assertContains('Software App 2026', $names);
        $this->assertCount(3, array_unique($names));
        foreach ($names as $name) {
            $this->assertLessThanOrEqual(31, mb_strlen($name));
        }
    }

    public function test_inactive_fields_only_have_a_column_when_they_keep_values(): void
    {
        $type = $this->typeWithField('Tesis', 'director', 'Director');
        $type->fields()->create(['key' => 'viejo', 'label' => 'Campo viejo', 'field_type' => 'texto', 'sort_order' => 2, 'active' => false]);
        $publication = Publication::factory()->create(['type_id' => $type->type_id, 'extra_attributes' => ['director' => 'Marta Ruiz']]);

        $this->assertNotContains('CAMPO VIEJO', $this->excel()->getSheetByName('Tesis')->toArray()[0]);

        $publication->update(['extra_attributes' => ['director' => 'Marta Ruiz', 'viejo' => 'dato']]);

        $this->assertContains('CAMPO VIEJO', $this->excel()->getSheetByName('Tesis')->toArray()[0]);
    }

    public function test_each_author_has_a_row_and_shared_data_is_merged(): void
    {
        $ufpso = Institution::factory()->create(['institution_name' => 'UFPSO']);
        $uptc = Institution::factory()->create(['institution_name' => 'UPTC']);
        $gityd = ResearchGroup::factory()->create(['group_name' => 'GITYD', 'institution_id' => $ufpso->institution_id]);
        $gruti = ResearchGroup::factory()->create(['group_name' => 'GRUTI', 'institution_id' => $ufpso->institution_id]);
        $type = $this->typeWithField('Articulo', 'indexacion', 'Indexación');

        $article = Article::factory()->create();
        $article->publication->update(['title' => '=1+1', 'type_id' => $type->type_id, 'extra_attributes' => ['indexacion' => 'Indexado']]);
        // El último es de GRUTI pero trabaja en la UPTC.
        foreach ([[$gityd, null], [$gityd, null], [$gruti, null], [$gruti, $uptc]] as $i => [$group, $own]) {
            $author = Researcher::factory()->create(['name_1' => "Autor{$i}", 'name_2' => null, 'last_name_1' => 'Uno', 'last_name_2' => null, 'cod_minciencias' => $group->cod_minciencias, 'institution_id' => $own?->institution_id]);
            $article->publication->researchers()->attach($author->researcher_id, ['author_order' => $i + 1]);
        }
        Article::factory()->create(); // sin autores: una sola fila

        $sheet = $this->excel()->getSheetByName('Artículos Científicos');
        $headings = $sheet->rangeToArray('A1:N1')[0];
        $this->assertSame(['AUTORES', 'GRUPO DE INVESTIGACIÓN', 'FILIACIÓN INSTITUCIONAL'], array_slice($headings, 9, 3));
        $this->assertSame('INDEXACIÓN', $headings[6]);
        $this->assertSame(6, $sheet->getHighestRow());

        $first = $sheet->getCell('B2')->getValue() === '=1+1' ? 2 : 3;
        $last = $first + 3;
        $this->assertSame('Autor0 Uno', $sheet->getCell("J{$first}")->getValue());
        $this->assertSame('Autor3 Uno', $sheet->getCell("J{$last}")->getValue());
        $this->assertSame('Indexado', $sheet->getCell("G{$first}")->getValue());

        $merged = array_keys($sheet->getMergeCells());
        $this->assertContains("B{$first}:B{$last}", $merged);
        $this->assertContains("K{$first}:K".($first + 1), $merged);
        $this->assertContains('K'.($first + 2).":K{$last}", $merged);
        $this->assertContains("L{$first}:L".($first + 2), $merged);
        $this->assertSame('UPTC', $sheet->getCell("L{$last}")->getValue());
        $this->assertNotContains("J{$first}:J{$last}", $merged);
        $this->assertSame('A1:N6', $sheet->getAutoFilter()->getRange());
    }

    public function test_numbers_written_as_text_stay_as_text(): void
    {
        Book::factory()->create(['book_isbn' => '9789587654321']);

        $cell = $this->excel()->getSheetByName('Libros de Investigación')->getCell('C2');

        $this->assertSame(DataType::TYPE_STRING, $cell->getDataType());
        $this->assertSame('9789587654321', $cell->getValue());
    }

    public function test_pdf_has_one_section_per_type(): void
    {
        $thesis = $this->typeWithField('Tesis', 'director', 'Director');
        Publication::factory()->count(2)->create(['type_id' => $thesis->type_id, 'extra_attributes' => ['director' => 'Marta Ruiz']]);
        Publication::factory()->create(['type_id' => PublicationType::create(['type_name' => 'patente'])->type_id]);
        Article::factory()->create();
        Book::factory()->create();

        $html = $this->pdfHtml();

        $this->assertStringContainsString('<div class="section-title">TESIS</div>', $html);
        $this->assertStringContainsString('<div class="section-title">PATENTE</div>', $html);
        $this->assertStringContainsString('| Tesis: 2', $html);
        $this->assertStringContainsString('Marta Ruiz', $html);
        $this->assertStringNotContainsStringIgnoringCase('configurables', $html);
        $this->assertStringContainsString('| Artículos: 1', $html);
    }

    public function test_pdf_shows_every_author_with_affiliation_and_the_full_texts(): void
    {
        $ufpso = Institution::factory()->create(['institution_name' => 'UFPSO']);
        $uptc = Institution::factory()->create(['institution_name' => 'UPTC']);
        $group = ResearchGroup::factory()->create(['group_name' => 'Ingeniería de Software y Sistemas de Información', 'institution_id' => $ufpso->institution_id]);
        $title = 'Accesibilidad web en <portales> institucionales de educación superior en Colombia entre 2016 y 2026';
        $url = 'https://revistas.ufpso.edu.co/index.php/ingenio/article/view/1200';
        $publication = Article::factory()->create()->publication;
        $publication->update(['title' => $title, 'url' => $url]);

        // Se guardan en otro orden: el que manda es author_order. Nora no tiene grupo ni institución.
        $this->author($publication, 4, 'Nora', null, null);
        $this->author($publication, 1, 'Ana', $group, null);
        $this->author($publication, 3, 'Hugo', $group, $uptc);
        $this->author($publication, 2, 'Luis', $group, null);

        $html = $this->pdfHtml();

        $this->assertStringContainsString('• Ana Cárdenas Villamizar (UFPSO)<br>• Luis Cárdenas Villamizar (UFPSO)<br>• Hugo Cárdenas Villamizar (UPTC)<br>• Nora Cárdenas Villamizar', $html);
        $this->assertStringNotContainsString('Nora Cárdenas Villamizar (', $html);
        $this->assertStringContainsString(e($title), $html);
        $this->assertStringContainsString($group->group_name, $html);
        $this->assertStringNotContainsString('• '.$group->group_name, $html); // es un solo grupo
        $this->assertStringContainsString('href="'.$url.'"', $html);
    }

    /** El Excel y el PDF leen la misma sección: un dato no puede estar en uno y faltar en el otro. */
    public function test_excel_and_pdf_report_the_same_data(): void
    {
        $type = $this->typeWithField('Tesis', 'director', 'Director');
        $thesis = Publication::factory()->create(['type_id' => $type->type_id, 'country_publication' => 'Uruguay', 'extra_attributes' => ['director' => 'Marta Ruiz']]);
        $this->author($thesis, 1, 'Ana', ResearchGroup::factory()->create(['group_name' => 'GITYD']), Institution::factory()->create(['institution_name' => 'UPTC']));
        Article::factory()->create(['doi' => '10.22484/siproc.2023.026']);
        Book::factory()->create(['editorial' => 'Editorial Universidad de Pamplona y Ediciones UFPSO']);

        $html = $this->pdfHtml();
        $values = collect($this->excel()->getAllSheets())
            ->flatMap(fn ($sheet) => collect($sheet->toArray())->skip(1)->flatMap(fn ($row) => array_slice($row, 1)))
            ->filter()->unique()->reject(fn ($value) => $value === '—');

        $this->assertGreaterThan(20, $values->count());
        $this->assertContains('Uruguay', $values);
        $this->assertContains('UPTC', $values);
        foreach ($values as $value) {
            $this->assertStringContainsStringIgnoringCase(e($value), $html);
        }
    }

    public function test_lists_show_authors_in_signing_order(): void
    {
        $this->actingAs(User::factory()->withRole('Administrador')->create());
        $article = Article::factory()->create()->publication;
        $book = Book::factory()->create()->publication;

        foreach ([$article, $book] as $publication) {
            $this->author($publication, 2, 'Luis', null, null);
            $this->author($publication, 1, 'Ana', null, null);
        }

        foreach (['articulos-cientificos', 'libros-investigacion'] as $screen) {
            Volt::test("tipologia.generacion.{$screen}")->assertSee('Ana Cárdenas Villamizar, Luis Cárdenas Villamizar');
        }
    }

    public function test_pdf_raises_the_memory_limit_but_never_lowers_it(): void
    {
        $this->actingAs(User::factory()->withRole('Administrador')->create());
        $original = ini_get('memory_limit');

        try {
            foreach (['255M' => '256M', '512M' => '512M', '-1' => '-1'] as $before => $after) {
                ini_set('memory_limit', (string) $before);
                Livewire::test(IndexPublicaciones::class)->call('exportPdf');
                $this->assertSame($after, ini_get('memory_limit'));
            }
        } finally {
            ini_set('memory_limit', $original);
        }
    }

    private function author(Publication $publication, int $order, string $name, ?ResearchGroup $group, ?Institution $institution): void
    {
        $publication->researchers()->attach(Researcher::factory()->create([
            'name_1' => $name, 'name_2' => null, 'last_name_1' => 'Cárdenas', 'last_name_2' => 'Villamizar',
            'cod_minciencias' => $group?->cod_minciencias, 'institution_id' => $institution?->institution_id,
        ]), ['author_order' => $order]);
    }

    private function pdfHtml(): string
    {
        return view('exports.publications-pdf', ['report' => PublicationReport::from($this->publications())])->render();
    }

    private function publications(): Collection
    {
        return app(PublicationIndexQuery::class)->build([])->get();
    }

    /** Genera el archivo real y lo vuelve a abrir, como haría quien lo descarga. */
    private function excel(): Spreadsheet
    {
        $path = tempnam(sys_get_temp_dir(), 'siproc');
        file_put_contents($path, Excel::raw(new PublicationsExport($this->publications()), Format::XLSX));

        try {
            return IOFactory::load($path);
        } finally {
            unlink($path);
        }
    }

    private function typeWithField(string $name, string $key, string $label): PublicationType
    {
        $type = PublicationType::create(['type_name' => $name]);
        $type->fields()->create(['key' => $key, 'label' => $label, 'field_type' => 'texto', 'sort_order' => 1]);

        return $type;
    }
}
