<?php

namespace Tests\Feature;

use App\Actions\Publicaciones\SavePublicationAction;
use App\Exceptions\PublicationDataLossException;
use App\Exports\PublicationsExport;
use App\Exports\Report\PublicationReport;
use App\Livewire\Fichas\FichaInvestigador;
use App\Livewire\Fichas\FichaPublicacion;
use App\Livewire\Publicaciones\ConfigurarCamposTipo;
use App\Livewire\Publicaciones\FormularioPublicacion;
use App\Livewire\Publicaciones\IndexPublicaciones;
use App\Livewire\Publicaciones\TiposPublicacion;
use App\Livewire\ResearcherSelector;
use App\Models\Institution;
use App\Models\Publication;
use App\Models\PublicationType;
use App\Models\Researcher;
use App\Models\SupervisedWork;
use App\Models\User;
use App\Queries\Auditoria\AuditLogQuery;
use App\Queries\Publicaciones\PublicationIndexQuery;
use App\Support\TypeTemplate;
use App\Support\Typology;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Js;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Livewire\Volt\Volt;
use Maatwebsite\Excel\Excel as Format;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

/**
 * Formación de recurso humano: tesis y trabajos de grado dirigidos, y las plantillas con los campos
 * que pide Minciencias para los demás productos de esa tipología.
 */
class SupervisedWorkTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Institution $ufpso;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->withRole('Administrador')->create();
        $this->actingAs($this->admin);
        $this->ufpso = Institution::factory()->create(['institution_name' => 'UFPSO']);
    }

    private function type(string $name = 'Trabajo de grado de pregrado'): PublicationType
    {
        return PublicationType::where('type_name', $name)->sole();
    }

    private function researcher(string $name, string $lastName): Researcher
    {
        return Researcher::factory()->create([
            'name_1' => $name, 'name_2' => null, 'last_name_1' => $lastName, 'last_name_2' => null, 'institution_id' => $this->ufpso->institution_id,
        ]);
    }

    /** Lo que entrega el formulario con todo lo obligatorio. */
    private function input(array $changes = []): array
    {
        return [
            'title' => 'Riego automático',
            'type_id' => $this->type()->type_id,
            'students' => ['José Peña'],
            'institution_id' => $this->ufpso->institution_id,
            'program' => 'Ingeniería Ambiental',
            'start_date' => '2023-02-01',
            'graduation_date' => '2024-11-30',
            'distinction' => 'Meritoria',
            ...$changes,
            'selectedAuthors' => $changes['selectedAuthors'] ?? [$this->director($this->researcher('Ana', 'Díaz'))],
        ];
    }

    private function director(Researcher $researcher, string $role = 'Director'): array
    {
        return ['researcher_id' => $researcher->researcher_id, 'role' => $role];
    }

    private function saveWork(array $changes = []): Publication
    {
        app(SavePublicationAction::class)->execute($this->input($changes));

        return Publication::latest('publication_id')->first();
    }

    /** @return array<string, list<string>> */
    private function errors(array $changes): array
    {
        try {
            app(SavePublicationAction::class)->execute($this->input($changes));
        } catch (ValidationException $exception) {
            return $exception->errors();
        }

        return [];
    }

    // ─── Tipos ───────────────────────────────────────────────────────────────

    public function test_the_three_types_belong_to_the_system_and_the_project_type_does_not(): void
    {
        foreach (['Tesis de doctorado', 'Trabajo de grado de maestría', 'Trabajo de grado de pregrado'] as $name) {
            $type = $this->type($name);
            $this->assertTrue($type->is_system);
            $this->assertTrue($type->isSupervisedWork());
            $this->assertSame(Typology::Formacion, $type->typology);
            $this->assertFalse($this->admin->can('update', $type));
            $this->assertFalse($this->admin->can('delete', $type));
            $this->assertTrue($this->admin->can('configureFields', $type));
        }

        $project = $this->type('Proyecto de investigación');
        $this->assertFalse($project->is_system);
        $this->assertSame(
            ['institucion', 'entidad_financiadora', 'acto_administrativo', 'tipo_de_financiacion'],
            $project->fields->pluck('key')->all(),
        );

        Livewire::test(ConfigurarCamposTipo::class, ['type' => $this->type()])->assertSee('estudiantes, programa, fecha de grado');
    }

    // ─── Reglas ──────────────────────────────────────────────────────────────

    public function test_saves_the_work_with_the_year_of_the_degree_and_the_role_of_each_director(): void
    {
        [$ana, $luis] = [$this->researcher('Ana', 'Díaz'), $this->researcher('Luis', 'Peña')];

        $publication = $this->saveWork([
            'students' => ['  José   Peña ', '', 'Marta Ruiz'],
            'selectedAuthors' => [$this->director($ana), $this->director($luis, 'Codirector')],
            // No se piden en un trabajo dirigido: no cuentan.
            'publication_year' => '1990', 'scope' => 'Nacional', 'country_publication' => 'Colombia',
        ]);

        $this->assertSame(2024, (int) $publication->publication_year);
        $this->assertNull($publication->scope);
        $this->assertNull($publication->country_publication);
        $this->assertSame(['José Peña', 'Marta Ruiz'], $publication->supervisedWork->students);
        $this->assertSame('Ana Díaz (Director), Luis Peña (Codirector)', $publication->direction);
        $this->assertSame(['José Peña', 'Marta Ruiz'], $publication->author_names->all());
    }

    public function test_the_required_data_of_a_work(): void
    {
        $empty = $this->errors([
            'students' => ['', ' '], 'institution_id' => null, 'program' => '', 'start_date' => '', 'graduation_date' => '', 'distinction' => '', 'selectedAuthors' => [],
        ]);
        $this->assertEqualsCanonicalizing(
            ['students', 'institution_id', 'program', 'start_date', 'graduation_date', 'distinction', 'selectedAuthors'],
            array_keys($empty),
        );

        $ana = $this->researcher('Ana', 'Díaz');
        $this->assertArrayHasKey('selectedAuthors.0.role', $this->errors(['selectedAuthors' => [['researcher_id' => $ana->researcher_id]]]));
        $this->assertArrayHasKey('selectedAuthors.0.role', $this->errors(['selectedAuthors' => [$this->director($ana, 'Jurado')]]));
        $this->assertArrayHasKey('graduation_date', $this->errors(['graduation_date' => '2022-01-01']));
        $this->assertArrayHasKey('graduation_date', $this->errors(['graduation_date' => now()->addDay()->toDateString()]));
        $this->assertArrayHasKey('students.0', $this->errors(['students' => ['Ana Ruiz', 'ana ruiz']]));
        $this->assertSame(0, Publication::count());
    }

    public function test_latin_honors_are_only_for_doctoral_theses(): void
    {
        $this->assertArrayHasKey('distinction', $this->errors(['distinction' => 'Summa cum laude']));

        $thesis = $this->saveWork(['type_id' => $this->type('Tesis de doctorado')->type_id, 'distinction' => 'Summa cum laude']);
        $this->assertSame('A', $thesis->supervisedWork->quality);

        $this->assertSame('B', $this->saveWork(['distinction' => 'Sin distinción'])->supervisedWork->quality);
        $this->assertSame('A', $this->saveWork(['distinction' => 'Laureada'])->supervisedWork->quality);
    }

    public function test_leaving_the_type_warns_about_the_data_it_loses(): void
    {
        $publication = $this->saveWork();
        $software = PublicationType::create(['type_name' => 'Software', 'typology' => 'desarrollo']);
        $save = fn (bool $accept) => app(SavePublicationAction::class)->execute([
            'title' => 'Riego automático', 'type_id' => $software->type_id, 'publication_year' => '2024',
            'selectedAuthors' => [['researcher_id' => $publication->authors->first()->researcher_id]],
        ], $publication->publication_id, $accept);

        try {
            $save(false);
            $this->fail('Debió avisar de los datos que se pierden.');
        } catch (PublicationDataLossException $exception) {
            $this->assertSame(
                ['Estudiantes', 'Programa académico', 'Institución', 'Inicio de la dirección', 'Fecha de grado', 'Distinción', 'Papel de quienes dirigen'],
                array_column($exception->losses, 'label'),
            );
        }
        $this->assertSame(1, SupervisedWork::count());

        $save(true);
        $publication = $publication->fresh();
        $this->assertNull($publication->supervisedWork);
        $this->assertNull($publication->direction);
        $this->assertNull($publication->authors->first()->pivot->role);
    }

    // ─── Formulario ──────────────────────────────────────────────────────────

    public function test_the_form_registers_and_edits_a_work(): void
    {
        $ana = $this->researcher('Ana', 'Díaz');

        $form = Livewire::test(FormularioPublicacion::class, ['typeId' => $this->type()->type_id])
            ->assertSet('institution_id', $this->ufpso->institution_id)
            ->assertSee('Datos del trabajo')
            ->assertDontSee('Ámbito')
            ->assertDontSee('Summa cum laude')
            ->set('title', 'Riego automático')
            ->set('students.0', 'José Peña')
            ->call('addStudent')
            ->set('students.1', 'Marta Ruiz')
            ->set('program', 'Ingeniería Ambiental')
            ->set('start_date', '2023-02-01')
            ->set('graduation_date', '2024-11-30')
            ->set('distinction', 'Meritoria')
            ->call('guardar')
            ->assertHasErrors('selectedAuthors')
            ->assertSee('Agrega al menos a una persona que haya dirigido el trabajo.')
            ->set('selectedAuthors', [$this->director($ana) + $ana->toOption()])
            ->call('guardar')
            ->assertHasNoErrors()
            ->assertDispatched('publicacionGuardada')
            ->assertSet('students', ['']);

        $publication = Publication::sole();

        $form->call('cargarPublicacion', $publication->publication_id)
            ->assertSet('students', ['José Peña', 'Marta Ruiz'])
            ->assertSet('start_date', '2023-02-01')
            ->assertSet('selectedAuthors.0.role', 'Director')
            ->call('removeStudent', 0)
            ->assertSet('students', ['Marta Ruiz'])
            ->set('selectedAuthors.0.role', 'Tutor')
            ->call('guardar')
            ->assertHasNoErrors();

        $publication = $publication->fresh();
        $this->assertSame(['Marta Ruiz'], $publication->supervisedWork->students);
        $this->assertSame('Ana Díaz (Tutor)', $publication->direction);
    }

    public function test_changing_between_works_keeps_what_was_written(): void
    {
        $thesis = $this->type('Tesis de doctorado')->type_id;

        Livewire::test(FormularioPublicacion::class, ['typeId' => $thesis])
            ->set('students.0', 'José Peña')
            ->set('program', 'Ingeniería')
            ->set('distinction', 'Laureada')
            ->set('type_id', $this->type('Trabajo de grado de maestría')->type_id)
            ->assertSet('students', ['José Peña'])
            ->assertSet('program', 'Ingeniería')
            ->assertSet('distinction', 'Laureada')
            ->set('type_id', $thesis)
            ->set('distinction', 'Summa cum laude')
            ->set('type_id', $this->type()->type_id)
            ->assertSet('program', 'Ingeniería')
            ->assertSet('distinction', null) // solo existe en las tesis de doctorado
            ->set('type_id', PublicationType::create(['type_name' => 'Software'])->type_id)
            ->assertSet('students', [''])
            ->assertSet('program', null);
    }

    public function test_the_selector_proposes_one_director_and_then_codirectors(): void
    {
        [$ana, $luis] = [$this->researcher('Ana', 'Díaz'), $this->researcher('Luis', 'Peña')];

        Livewire::test(ResearcherSelector::class, ['directing' => true])
            ->assertSee('Dirección del trabajo')
            ->call('add', $ana->researcher_id)
            ->call('add', $luis->researcher_id)
            ->assertSet('selected.0.role', 'Director')
            ->assertSet('selected.1.role', 'Codirector')
            ->assertSeeHtml('aria-label="Papel de Luis Peña"');
    }

    public function test_a_student_can_register_a_work(): void
    {
        $this->actingAs(User::factory()->withRole('Estudiante')->create());
        $ana = $this->researcher('Ana', 'Díaz');

        Livewire::test(FormularioPublicacion::class, ['typeId' => $this->type()->type_id])
            ->fill($this->input(['selectedAuthors' => [$this->director($ana)]]))
            ->call('guardar')
            ->assertHasNoErrors()
            ->assertDispatched('publicacionGuardada');

        $this->assertSame(1, SupervisedWork::count());
    }

    // ─── Consultas ───────────────────────────────────────────────────────────

    public function test_a_work_is_found_by_student_and_by_director(): void
    {
        $work = $this->saveWork();
        Publication::factory()->create(['title' => 'Otra']);
        $titles = fn (array $filters) => app(PublicationIndexQuery::class)->build($filters)->pluck('title')->all();

        foreach (['jose pena', 'diaz ana'] as $person) {
            $this->assertSame([$work->title], $titles(['search' => $person]), $person);
            $this->assertSame([$work->title], $titles(['author' => $person]), $person);
        }

        Livewire::test(IndexPublicaciones::class)
            ->assertSee('José Peña')
            ->assertSee('Ana Díaz (Director)')
            ->assertSee('Calidad según Minciencias');
    }

    public function test_the_pages_of_the_work_and_of_its_director(): void
    {
        $work = $this->saveWork();

        Livewire::test(FichaPublicacion::class, ['publication' => $work])
            ->assertSee('Trabajo dirigido')
            ->assertSee('José Peña')
            ->assertSeeInOrder(['Inicio de la dirección', '01/02/2023', 'Fecha de grado', '30/11/2024', 'Distinción', 'Meritoria', 'Calidad según Minciencias', 'A'])
            ->assertDontSee('Ámbito')
            ->assertSee('Director · ');

        Livewire::test(FichaInvestigador::class, ['researcher' => $work->authors->first()])->assertSee('Director de José Peña');
    }

    public function test_reports_have_a_section_for_the_works(): void
    {
        $this->saveWork([
            'students' => ['José Peña', 'Marta Ruiz'],
            'selectedAuthors' => [$this->director($this->researcher('Ana', 'Díaz')), $this->director($this->researcher('Luis', 'Peña'), 'Codirector')],
        ]);
        $this->saveWork(['title' => 'Cacao', 'type_id' => $this->type('Tesis de doctorado')->type_id, 'distinction' => 'Sin distinción']);
        $publications = app(PublicationIndexQuery::class)->build([])->get();

        $path = tempnam(sys_get_temp_dir(), 'siproc');
        file_put_contents($path, Excel::raw(new PublicationsExport($publications), Format::XLSX));
        $excel = IOFactory::load($path);
        unlink($path);

        $this->assertSame(['Trabajos Dirigidos'], $excel->getSheetNames());
        $rows = $excel->getActiveSheet()->toArray();
        $this->assertSame([
            'N°', 'TÍTULO', 'TIPO', 'ESTUDIANTES', 'PROGRAMA ACADÉMICO', 'INSTITUCIÓN', 'INICIO DE LA DIRECCIÓN', 'FECHA DE GRADO',
            'DISTINCIÓN', 'CALIDAD', 'DIRECTORES', 'GRUPO DE INVESTIGACIÓN', 'FILIACIÓN INSTITUCIONAL', 'ENLACE',
        ], $rows[0]);
        $this->assertCount(4, $rows);
        $row = collect($rows)->firstWhere(1, 'Riego automático');
        $this->assertSame(
            ['José Peña, Marta Ruiz', 'Ingeniería Ambiental', 'UFPSO', '01/02/2023', '30/11/2024', 'Meritoria', 'A', 'Ana Díaz (Director)'],
            array_slice($row, 3, 8),
        );

        $html = view('exports.publications-pdf', ['report' => PublicationReport::from($publications)])->render();
        $this->assertStringContainsString('Directores (filiación)', $html);
        $this->assertStringContainsString('• Ana Díaz (Director, UFPSO)<br>• Luis Peña (Codirector, UFPSO)', $html);
        $this->assertStringContainsString('Total: 2 trabajos', $html);
    }

    // ─── Auditoría e instituciones ───────────────────────────────────────────

    public function test_the_audit_log_shows_the_work_in_one_movement(): void
    {
        $ana = $this->researcher('Ana', 'Díaz');
        $work = $this->saveWork(['selectedAuthors' => [$this->director($ana)]]);
        $save = fn (array $changes) => app(SavePublicationAction::class)->execute($this->input($changes), $work->publication_id);

        $save(['selectedAuthors' => [$this->director($ana)]]); // sin cambios: no deja movimiento
        $save(['distinction' => 'Laureada', 'selectedAuthors' => [$this->director($ana, 'Tutor')]]);
        $work->fresh()->delete();

        [$deleted, $updated, $created] = app(AuditLogQuery::class)->paginate('publicaciones', [])->items();

        $this->assertSame([
            ['label' => 'Título', 'before' => null, 'after' => 'Riego automático'],
            ['label' => 'Tipo', 'before' => null, 'after' => 'Trabajo de grado de pregrado'],
            ['label' => 'Año', 'before' => null, 'after' => '2024'],
            ['label' => 'Estudiantes', 'before' => null, 'after' => 'José Peña'],
            ['label' => 'Programa académico', 'before' => null, 'after' => 'Ingeniería Ambiental'],
            ['label' => 'Institución', 'before' => null, 'after' => 'UFPSO'],
            ['label' => 'Inicio de la dirección', 'before' => null, 'after' => '01/02/2023'],
            ['label' => 'Fecha de grado', 'before' => null, 'after' => '30/11/2024'],
            ['label' => 'Distinción', 'before' => null, 'after' => 'Meritoria'],
            ['label' => 'Dirección', 'before' => null, 'after' => 'Ana Díaz (Director)'],
        ], $created->changes);
        $this->assertSame([
            ['label' => 'Distinción', 'before' => 'Meritoria', 'after' => 'Laureada'],
            ['label' => 'Dirección', 'before' => 'Ana Díaz (Director)', 'after' => 'Ana Díaz (Tutor)'],
        ], $updated->changes);
        $this->assertSame('D', $deleted->action);
        $this->assertContains(['label' => 'Estudiantes', 'before' => 'José Peña', 'after' => null], $deleted->changes);
        $this->assertCount(3, app(AuditLogQuery::class)->paginate('publicaciones', ['search' => 'José Peña'])->items());
    }

    public function test_an_institution_with_works_is_not_deleted(): void
    {
        $this->saveWork();
        $message = 'No se puede eliminar: hay tesis o trabajos de grado de esta institución.';

        Volt::test('estructura.instituciones')
            ->call('delete', $this->ufpso->institution_id)
            ->assertSeeHtml("type: 'error', message: ".Js::from($message));

        $this->assertModelExists($this->ufpso);
    }

    // ─── Plantillas ──────────────────────────────────────────────────────────

    public function test_a_template_creates_the_type_with_its_fields(): void
    {
        Livewire::test(TiposPublicacion::class)
            ->assertDontSee('Plantilla de Minciencias')
            ->set('typology', 'formacion')
            ->assertSee('Plantilla de Minciencias')
            ->set('template', 'proyecto_extension')
            ->assertSet('type_name', 'Proyecto de extensión')
            ->assertSee('Comunidades participantes')
            ->set('template', 'ondas')
            ->assertSet('type_name', 'Proyecto del programa Ondas')
            ->set('type_name', 'Ondas')
            ->set('template', 'proyecto_extension')
            ->assertSet('type_name', 'Ondas')
            ->call('save')
            ->assertHasNoErrors();

        $type = $this->type('Ondas');
        $this->assertSame(array_column(TypeTemplate::ProyectoExtension->fields(), 'label'), $type->fields->pluck('label')->all());
        $this->assertFalse($type->fields->firstWhere('key', 'fecha_de_finalizacion')->required);
    }

    public function test_a_template_does_not_apply_to_another_typology(): void
    {
        Livewire::test(TiposPublicacion::class)
            ->set('typology', 'formacion')
            ->set('template', 'ondas')
            ->set('typology', 'desarrollo')
            ->assertSet('template', '')
            ->set('type_name', 'Software')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertCount(0, $this->type('Software')->fields);
    }

    /** Una plantilla mal escrita no se notaría hasta que alguien la use. */
    public function test_every_template_has_valid_fields(): void
    {
        foreach (TypeTemplate::cases() as $template) {
            $type = PublicationType::create(['type_name' => "Prueba {$template->value}", 'typology' => TypeTemplate::TYPOLOGY]);
            $type->fields()->createMany($template->fields());

            $this->assertSame(array_unique($type->fields->pluck('key')->all()), $type->fields->pluck('key')->all());
            Livewire::test(FormularioPublicacion::class, ['typeId' => $type->type_id])
                ->assertSeeInOrder($type->fields()->orderBy('sort_order')->pluck('label')->all());
        }

        $this->assertSame(
            TypeTemplate::ProyectoInvestigacion->fields(),
            $this->type('Proyecto de investigación')->fields
                ->map->only(['key', 'label', 'field_type', 'required', 'help_text', 'options', 'sort_order'])->all(),
        );
    }
}
