<?php

namespace Tests\Feature;

use App\Exports\PublicationsExport;
use App\Livewire\Publicaciones\IndexPublicaciones;
use App\Models\Institution;
use App\Models\Publication;
use App\Models\PublicationType;
use App\Models\ResearchGroup;
use App\Models\Researcher;
use App\Models\ResearcherPublication;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Maatwebsite\Excel\Facades\Excel;
use Tests\TestCase;

class PublicationFiltersTest extends TestCase
{
    use RefreshDatabase;

    private PublicationType $articleType;
    private PublicationType $bookType;
    private ResearchGroup $groupA;
    private ResearchGroup $groupB;
    private Publication $articlePublication;
    private Publication $bookPublication;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->teacher()->withRole('Docente')->create());

        $this->articleType = PublicationType::factory()->create(['type_name' => 'Tipo filtro artículo']);
        $this->bookType = PublicationType::factory()->create(['type_name' => 'Tipo filtro libro']);
        $this->groupA = ResearchGroup::factory()->create();
        $this->groupB = ResearchGroup::factory()->create();

        $this->articlePublication = $this->publicationFor($this->articleType, $this->groupA, 'Publicación del grupo A');
        $this->bookPublication = $this->publicationFor($this->bookType, $this->groupB, 'Publicación del grupo B');
    }

    private function publicationFor(PublicationType $type, ResearchGroup $group, string $title): Publication
    {
        $publication = Publication::factory()->create(['type_id' => $type->type_id, 'title' => $title]);
        $researcher = Researcher::factory()->create(['cod_minciencias' => $group->cod_minciencias]);

        ResearcherPublication::factory()->create([
            'publication_id' => $publication->publication_id,
            'researcher_id' => $researcher->researcher_id,
            'author_order' => 1,
        ]);

        return $publication;
    }

    public function test_filter_options_use_the_real_keys(): void
    {
        Livewire::test(IndexPublicaciones::class)
            ->assertSeeHtml('<option value="' . $this->articleType->type_id . '">')
            ->assertSeeHtml('<option value="' . $this->groupA->cod_minciencias . '">');
    }

    public function test_filter_by_type(): void
    {
        Livewire::test(IndexPublicaciones::class)
            ->set('filterType', (string) $this->articleType->type_id)
            ->assertSee($this->articlePublication->title)
            ->assertDontSee($this->bookPublication->title)
            ->assertSee('Tipo: ' . $this->articleType->type_name);
    }

    public function test_pdf_export_downloads_within_the_limit(): void
    {
        Livewire::test(IndexPublicaciones::class)
            ->call('exportPdf')
            ->assertFileDownloaded('publicaciones_filtradas.pdf');
    }

    public function test_pdf_export_refuses_more_rows_than_the_limit(): void
    {
        Publication::factory()->count(IndexPublicaciones::PDF_MAX_ROWS - 1)->create();

        Livewire::test(IndexPublicaciones::class)
            ->call('exportPdf')
            ->assertDispatched('notify', type: 'error')
            ->assertNoFileDownloaded();
    }

    public function test_filter_by_group(): void
    {
        Livewire::test(IndexPublicaciones::class)
            ->set('filterGroup', $this->groupB->cod_minciencias)
            ->assertSee($this->bookPublication->title)
            ->assertDontSee($this->articlePublication->title)
            ->assertSee('Grupo: ' . $this->groupB->group_name);
    }

    public function test_filter_by_scope(): void
    {
        $this->articlePublication->update(['scope' => 'Internacional']);
        $this->bookPublication->update(['scope' => 'Nacional']);

        Livewire::test(IndexPublicaciones::class)
            ->assertSeeHtml('<option value="Internacional">')
            ->set('filterScope', 'Internacional')
            ->assertSee($this->articlePublication->title)
            ->assertDontSee($this->bookPublication->title)
            ->assertSee('Ámbito: Internacional');
    }

    public function test_filter_by_institution_uses_the_affiliation_of_each_author(): void
    {
        $ufpso = Institution::factory()->create(['institution_name' => 'UFPSO']);
        $uis = Institution::factory()->create(['institution_name' => 'UIS']);
        // Los dos grupos son de la UFPSO, pero el autor del libro tiene filiación propia en la UIS.
        $this->groupA->update(['institution_id' => $ufpso->institution_id]);
        $this->groupB->update(['institution_id' => $ufpso->institution_id]);
        $this->bookPublication->researchers()->first()->update(['institution_id' => $uis->institution_id]);

        Livewire::test(IndexPublicaciones::class)
            ->set('filterInstitution', (string) $ufpso->institution_id)
            ->assertSee($this->articlePublication->title)
            ->assertDontSee($this->bookPublication->title)
            ->assertSee('Institución: UFPSO')
            ->set('filterInstitution', (string) $uis->institution_id)
            ->assertSee($this->bookPublication->title)
            ->assertDontSee($this->articlePublication->title);
    }

    public function test_a_publication_counts_for_the_institution_of_any_of_its_authors(): void
    {
        $uis = Institution::factory()->create(['institution_name' => 'UIS']);
        $guest = Researcher::factory()->create(['institution_id' => $uis->institution_id]);
        ResearcherPublication::factory()->create([
            'publication_id' => $this->articlePublication->publication_id,
            'researcher_id' => $guest->researcher_id,
            'author_order' => 2,
        ]);

        Livewire::test(IndexPublicaciones::class)
            ->set('filterInstitution', (string) $uis->institution_id)
            ->assertSee($this->articlePublication->title)
            ->assertDontSee($this->bookPublication->title);
    }

    public function test_clearing_filters_removes_scope_and_institution(): void
    {
        Livewire::test(IndexPublicaciones::class)
            ->set('filterScope', 'Nacional')
            ->set('filterInstitution', '999')
            ->call('clearFilters')
            ->assertSet('filterScope', '')
            ->assertSet('filterInstitution', '')
            ->assertSee($this->articlePublication->title)
            ->assertSee($this->bookPublication->title);
    }

    public function test_excel_exports_only_what_the_new_filters_leave(): void
    {
        Excel::fake();
        $this->articlePublication->update(['scope' => 'Internacional']);
        $this->bookPublication->update(['scope' => 'Nacional']);

        Livewire::test(IndexPublicaciones::class)
            ->set('filterScope', 'Internacional')
            ->call('exportExcel');

        Excel::assertDownloaded('publicaciones_filtradas.xlsx', function (PublicationsExport $export): bool {
            $rows = json_encode(collect($export->sheets())->map->array()->all(), JSON_UNESCAPED_UNICODE);

            return str_contains($rows, $this->articlePublication->title) && ! str_contains($rows, $this->bookPublication->title);
        });
    }

    public function test_changing_any_filter_goes_back_to_the_first_page(): void
    {
        Publication::factory()->count(12)->create(['scope' => 'Nacional']);

        foreach (['search' => 'a', 'filterScope' => 'Nacional', 'filterInstitution' => '1', 'filterYear' => '2020'] as $filter => $value) {
            Livewire::test(IndexPublicaciones::class)
                ->call('gotoPage', 2)
                ->assertSet('paginators.page', 2)
                ->set($filter, $value)
                ->assertSet('paginators.page', 1);
        }
    }
}
