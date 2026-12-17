<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Trabajos dirigidos de Formación de recurso humano (Minciencias, Anexo 1 de 2024): tesis de doctorado y
 * trabajos de grado de maestría y de pregrado. Los datos propios van en supervised_work, como los de un
 * libro en book. Los estudiantes se guardan por nombre, y en researcher_publication van quienes dirigen.
 */
return new class extends Migration
{
    private const TYPES = ['Tesis de doctorado', 'Trabajo de grado de maestría', 'Trabajo de grado de pregrado'];

    private const PROJECT = 'Proyecto de investigación';

    /** Lo que pide Minciencias además del título, el año y el investigador principal, que va en los autores. */
    private const PROJECT_FIELDS = [
        ['key' => 'institucion', 'label' => 'Institución', 'field_type' => 'texto'],
        ['key' => 'entidad_financiadora', 'label' => 'Entidad financiadora', 'field_type' => 'texto'],
        ['key' => 'acto_administrativo', 'label' => 'Acto administrativo', 'field_type' => 'texto', 'help_text' => 'El que demuestra la asignación del recurso.'],
        ['key' => 'tipo_de_financiacion', 'label' => 'Tipo de financiación', 'field_type' => 'lista', 'options' => ['Externa internacional', 'Externa nacional', 'Interna']],
    ];

    public function up(): void
    {
        Schema::create('supervised_work', function (Blueprint $table) {
            $table->unsignedBigInteger('publication_id')->primary();
            $table->jsonb('students');
            $table->unsignedBigInteger('institution_id')->index();
            $table->string('program', 150);
            $table->date('start_date');
            $table->date('graduation_date');
            $table->string('distinction', 20);

            $table->foreign('publication_id')->references('publication_id')->on('publication')->cascadeOnUpdate()->cascadeOnDelete();
            $table->foreign('institution_id')->references('institution_id')->on('institution')->cascadeOnUpdate()->restrictOnDelete();
        });

        // Nulo en un autor; en un trabajo dirigido, el papel de quien lo dirige.
        Schema::table('researcher_publication', function (Blueprint $table) {
            $table->string('role', 15)->nullable();
        });

        $this->createTypes();

        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::unprepared(<<<'SQL'
            ALTER TABLE public.supervised_work
                ADD CONSTRAINT ck_supervised_work_students CHECK (jsonb_typeof(students) = 'array' AND jsonb_array_length(students) > 0),
                ADD CONSTRAINT ck_supervised_work_dates CHECK (graduation_date >= start_date),
                ADD CONSTRAINT ck_supervised_work_distinction CHECK (distinction IN ('Sin distinción', 'Meritoria', 'Laureada', 'Magna cum laude', 'Summa cum laude'));
            ALTER TABLE public.researcher_publication
                ADD CONSTRAINT ck_researcher_publication_role CHECK (role IN ('Director', 'Codirector', 'Tutor'));

            CREATE OR REPLACE FUNCTION public.audi_supervised_work_datos(w public.supervised_work) RETURNS jsonb AS $DATOS$
                SELECT jsonb_build_object(
                    'students', w.students,
                    'institution', (SELECT i.institution_name FROM public.institution i WHERE i.institution_id = w.institution_id),
                    'program', w.program,
                    'start_date', to_char(w.start_date, 'DD/MM/YYYY'),
                    'graduation_date', to_char(w.graduation_date, 'DD/MM/YYYY'),
                    'distinction', w.distinction
                );
            $DATOS$ LANGUAGE SQL STABLE;

            CREATE OR REPLACE FUNCTION public.audi_supervised_work_func() RETURNS TRIGGER AS $TRG_GRABAR_AUDI_TRABAJO$
            DECLARE
                p       public.publication;
                antes   jsonb := public.audi_supervised_work_datos(NULL);
                despues jsonb := public.audi_supervised_work_datos(NULL);
            BEGIN
                SELECT * INTO p FROM public.publication WHERE publication_id = COALESCE(NEW.publication_id, OLD.publication_id);
                -- Si se borró la publicación, su movimiento ya trae estos datos.
                IF (NOT FOUND) THEN
                    RETURN NULL;
                END IF;
                IF (TG_OP <> 'INSERT') THEN
                    antes := public.audi_supervised_work_datos(OLD);
                END IF;
                IF (TG_OP <> 'DELETE') THEN
                    despues := public.audi_supervised_work_datos(NEW);
                END IF;
                PERFORM public.audi_publication_registrar(p, 'U', antes, despues);
                RETURN NULL;
            END;
            $TRG_GRABAR_AUDI_TRABAJO$ LANGUAGE PLPGSQL;

            CREATE TRIGGER TRG_GRABAR_AUDI_TRABAJO
            AFTER INSERT OR UPDATE OR DELETE ON public.supervised_work
            FOR EACH ROW EXECUTE FUNCTION public.audi_supervised_work_func();
        SQL);

        $this->auditPublications(withWorks: true);
    }

    /** Los tipos con publicaciones se conservan como tipos comunes, para no perderlas. */
    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            $this->auditPublications(withWorks: false);
            DB::unprepared(<<<'SQL'
                DROP TRIGGER IF EXISTS TRG_GRABAR_AUDI_TRABAJO ON public.supervised_work;
                DROP FUNCTION IF EXISTS public.audi_supervised_work_func();
                DROP FUNCTION IF EXISTS public.audi_supervised_work_datos(public.supervised_work);
            SQL);
        }

        Schema::dropIfExists('supervised_work');

        Schema::table('researcher_publication', function (Blueprint $table) {
            $table->dropColumn('role');
        });

        DB::table('publication_type')
            ->whereIn('type_name', [...self::TYPES, self::PROJECT])
            ->whereNull('created_by')
            ->whereNotExists(fn ($query) => $query->from('publication')->whereColumn('publication.type_id', 'publication_type.type_id'))
            ->delete();
        DB::table('publication_type')->whereIn('type_name', self::TYPES)->update(['is_system' => false]);
    }

    private function createTypes(): void
    {
        foreach (self::TYPES as $name) {
            $type = ['type_name' => $name, 'typology' => 'formacion', 'is_system' => true, 'updated_at' => now()];

            // Si alguien ya había creado el tipo a mano, pasa a ser el del sistema.
            if ($typeId = $this->typeId($name)) {
                DB::table('publication_type')->where('type_id', $typeId)->update($type);
            } else {
                DB::table('publication_type')->insert($type + ['created_at' => now()]);
            }
        }

        if ($this->typeId(self::PROJECT)) {
            return;
        }

        $typeId = DB::table('publication_type')->insertGetId([
            'type_name' => self::PROJECT,
            'typology' => 'formacion',
            'created_at' => now(),
            'updated_at' => now(),
        ], 'type_id');

        foreach (self::PROJECT_FIELDS as $index => $field) {
            DB::table('publication_type_field')->insert([
                ...$field,
                'type_id' => $typeId,
                'required' => true,
                'options' => isset($field['options']) ? json_encode($field['options'], JSON_UNESCAPED_UNICODE) : null,
                'sort_order' => $index + 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    /** Id del tipo con ese nombre, sin distinguir mayúsculas ni tildes. */
    private function typeId(string $name): ?int
    {
        $plain = fn (string $text) => strtr(mb_strtolower($text), ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u']);

        return DB::table('publication_type')->get(['type_id', 'type_name'])
            ->first(fn ($type) => $plain($type->type_name) === $plain($name))?->type_id;
    }

    /**
     * Las tres funciones de la auditoría de publicaciones que cambian: el borrado copia los datos del trabajo
     * y la lista de personas lleva el papel de cada una. Sin $withWorks quedan como estaban.
     */
    private function auditPublications(bool $withWorks): void
    {
        $work = $withWorks
            ? "|| COALESCE((SELECT public.audi_supervised_work_datos(w) FROM public.supervised_work w WHERE w.publication_id = OLD.publication_id), '{}'::jsonb)"
            : '';
        $person = fn (string $row) => "public.audi_researcher_nombre({$row}researcher_id)"
            .($withWorks ? " || COALESCE(' (' || {$row}role || ')', '')" : '');
        $role = fn (string $row) => $withWorks ? ", {$row}role" : '';

        DB::unprepared(<<<SQL
            CREATE OR REPLACE FUNCTION public.audi_publication_autores(id bigint) RETURNS jsonb AS \$AUTORES\$
                SELECT jsonb_agg({$person('rp.')} ORDER BY rp.author_order NULLS LAST, rp.researcher_id)
                FROM public.researcher_publication rp
                WHERE rp.publication_id = id;
            \$AUTORES\$ LANGUAGE SQL STABLE;

            CREATE OR REPLACE FUNCTION public.audi_publication_func() RETURNS TRIGGER AS \$TRG_GRABAR_AUDI_PUBLICATION\$
            BEGIN
                IF (TG_OP = 'INSERT') THEN
                    PERFORM public.audi_publication_registrar(NEW, 'I', NULL, public.audi_publication_datos(NEW));
                ELSIF (TG_OP = 'UPDATE') THEN
                    PERFORM public.audi_publication_registrar(OLD, 'U', public.audi_publication_datos(OLD), public.audi_publication_datos(NEW));
                ELSE
                    -- Copia completa, antes de que la cascada borre los datos del tipo y los autores.
                    PERFORM public.audi_publication_registrar(OLD, 'D',
                        public.audi_publication_datos(OLD)
                        || COALESCE((SELECT public.audi_article_datos(a) FROM public.article a WHERE a.publication_id = OLD.publication_id), '{}'::jsonb)
                        || COALESCE((SELECT public.audi_book_datos(b) FROM public.book b WHERE b.publication_id = OLD.publication_id), '{}'::jsonb)
                        {$work}
                        || jsonb_build_object('authors', public.audi_publication_autores(OLD.publication_id)),
                        NULL);
                    RETURN OLD;
                END IF;
                RETURN NULL;
            END;
            \$TRG_GRABAR_AUDI_PUBLICATION\$ LANGUAGE PLPGSQL;

            CREATE OR REPLACE FUNCTION public.audi_researcher_publication_func() RETURNS TRIGGER AS \$TRG_GRABAR_AUDI_AUTORES\$
            DECLARE
                fila   record;
                viejas public.researcher_publication[];
                nuevas public.researcher_publication[];
            BEGIN
                -- viejas: filas como estaban antes de la sentencia; nuevas: como quedaron.
                IF (TG_OP <> 'INSERT') THEN
                    SELECT array_agg(v) INTO viejas FROM filas_viejas v;
                END IF;
                IF (TG_OP <> 'DELETE') THEN
                    SELECT array_agg(n) INTO nuevas FROM filas_nuevas n;
                END IF;

                FOR fila IN
                    WITH tocadas AS (
                        SELECT v.publication_id FROM unnest(viejas) v UNION SELECT n.publication_id FROM unnest(nuevas) n
                    ), anteriores AS (
                        SELECT rp.publication_id, rp.researcher_id, rp.author_order{$role('rp.')}
                        FROM public.researcher_publication rp
                        JOIN tocadas t ON t.publication_id = rp.publication_id
                        WHERE NOT EXISTS (SELECT 1 FROM unnest(nuevas) n WHERE n.publication_id = rp.publication_id AND n.researcher_id = rp.researcher_id)
                        UNION ALL
                        SELECT v.publication_id, v.researcher_id, v.author_order{$role('v.')} FROM unnest(viejas) v
                    ), listas AS (
                        SELECT publication_id, jsonb_agg({$person('')} ORDER BY author_order NULLS LAST, researcher_id) AS autores
                        FROM anteriores GROUP BY publication_id
                    )
                    -- Si se borró la publicación no hay fila: su movimiento ya trae los autores.
                    SELECT p AS publicacion, l.autores
                    FROM tocadas t
                    JOIN public.publication p ON p.publication_id = t.publication_id
                    LEFT JOIN listas l ON l.publication_id = t.publication_id
                LOOP
                    PERFORM public.audi_publication_registrar(fila.publicacion, 'U',
                        jsonb_build_object('authors', fila.autores),
                        jsonb_build_object('authors', public.audi_publication_autores((fila.publicacion).publication_id)));
                END LOOP;
                RETURN NULL;
            END;
            \$TRG_GRABAR_AUDI_AUTORES\$ LANGUAGE PLPGSQL;
        SQL);
    }
};
