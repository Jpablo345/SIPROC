<?php

namespace Tests\Feature;

use App\Models\Article;
use App\Models\Book;
use App\Models\Institution;
use App\Models\Publication;
use App\Models\PublicationType;
use App\Models\PublicationTypeField;
use App\Models\Researcher;
use App\Models\ResearcherPublication;
use App\Models\SupervisedWork;
use App\Models\User;
use App\Queries\Auditoria\AuditLogQuery;
use App\Support\Audit\AuditSource;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Tests\TestCase;

/**
 * Lo que graba database/sql/auditoria y lo que traduce cada pestaña de Auditoría viven en archivos
 * distintos. Esta prueba avisa si la base empieza a grabar un dato que la pantalla no muestra.
 */
class AuditLabelsTest extends TestCase
{
    use RefreshDatabase;

    /** Datos que la base graba y que, a propósito, no están en la lista de etiquetas de la pestaña. */
    private const NOT_IN_LABELS = [
        // Los campos propios de cada tipo usan el nombre del campo; los prueba DynamicPublicationTypesTest.
        'publicaciones' => ['extra'],
        // Se graba la fila completa del campo, y estas columnas son técnicas.
        'campos' => ['field_id', 'type_id', 'created_at', 'updated_at'],
    ];

    /** Para los datos que nunca tuvieron valor en el ejemplo: sirve como texto y como fecha. */
    private const ANY_VALUE = '2026-01-01';

    /** Un movimiento de cada cosa que se audita. */
    private function recordEverything(): void
    {
        $user = User::factory()->withRole('Docente')->create();
        $user->update(['password' => 'otra-clave-segura']);
        $user->deactivate();

        $institution = Institution::factory()->create();
        Researcher::factory()->create(['institution_id' => $institution->institution_id]);

        PublicationTypeField::create([
            'type_id' => PublicationType::factory()->create()->type_id, 'key' => 'licencia', 'label' => 'Licencia', 'field_type' => 'texto',
        ]);

        $article = Article::factory()->create(['doi' => '10.1000/siproc']);
        ResearcherPublication::factory()->create(['publication_id' => $article->publication_id]);
        Book::factory()->create();

        $work = Publication::factory()->create(['type_id' => PublicationType::where('type_name', 'Trabajo de grado de pregrado')->sole()->type_id]);
        SupervisedWork::create([
            'publication_id' => $work->publication_id,
            'students' => ['José Peña'],
            'institution_id' => $institution->institution_id,
            'program' => 'Ingeniería de Sistemas',
            'start_date' => '2023-02-01',
            'graduation_date' => '2024-11-30',
            'distinction' => 'Meritoria',
        ]);
        ResearcherPublication::factory()->create(['publication_id' => $work->publication_id, 'role' => 'Director']);
    }

    /**
     * Cada dato que aparece en los movimientos, con un valor que tuvo.
     *
     * @return array<string, mixed>
     */
    private function recordedValues(Collection $rows): array
    {
        $values = [];

        foreach ($rows as $row) {
            foreach ([...($row->datos_antes ?? []), ...($row->datos_despues ?? [])] as $key => $value) {
                if (AuditSource::text($value) !== null) {
                    $values[$key] = $value;
                } else {
                    $values[$key] ??= self::ANY_VALUE;
                }
            }
        }

        return $values;
    }

    public function test_every_recorded_value_has_a_label_in_its_tab(): void
    {
        $this->recordEverything();

        foreach (app(AuditLogQuery::class)->sources() as $tab => $source) {
            $values = $this->recordedValues($source->query()->get());
            $this->assertNotEmpty($values, "La pestaña {$tab} no tiene movimientos para revisar.");

            foreach (array_diff_key($values, array_flip(self::NOT_IN_LABELS[$tab] ?? [])) as $key => $value) {
                // Un movimiento con ese único dato debe mostrar un cambio. Sin etiqueta no muestra ninguno.
                $row = $source->query()->getModel()->newInstance()->forceFill([
                    'consecutivo' => 1, 'accion' => 'U', 'fecha_registro' => now(), 'datos_antes' => [], 'datos_despues' => [$key => $value],
                ]);

                $this->assertCount(
                    1,
                    $source->entries(collect([$row]), fn () => null)->sole()->changes,
                    "La base graba «{$key}» en la pestaña {$tab}, pero ".$source::class.' no tiene etiqueta para ese dato.',
                );
            }
        }
    }
}
