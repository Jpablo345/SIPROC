<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Filiación propia del investigador, para quien pertenece a un grupo de otra institución.
 * Si queda vacía vale la institución del grupo (Researcher::affiliation).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('researcher', function (Blueprint $table) {
            $table->unsignedBigInteger('institution_id')->nullable()->index();
            $table->foreign('institution_id')
                ->references('institution_id')
                ->on('institution')
                ->onUpdate('cascade')
                ->onDelete('set null');
        });

        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        // Al borrar una institución su nombre ya no se puede leer: queda el número.
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION public.audi_researcher_datos(r public.researcher) RETURNS jsonb AS $DATOS$
                SELECT jsonb_build_object(
                    'name_1', r.name_1,
                    'name_2', r.name_2,
                    'last_name_1', r.last_name_1,
                    'last_name_2', r.last_name_2,
                    'document', r.document,
                    'email', r.email,
                    'phone', r.phone,
                    'group', COALESCE((SELECT g.group_name FROM public.research_group g WHERE g.cod_minciencias = r.cod_minciencias), r.cod_minciencias),
                    'institution', COALESCE((SELECT i.institution_name FROM public.institution i WHERE i.institution_id = r.institution_id), 'Institución eliminada n.º ' || r.institution_id)
                );
            $DATOS$ LANGUAGE SQL STABLE;
        SQL);
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared(<<<'SQL'
                CREATE OR REPLACE FUNCTION public.audi_researcher_datos(r public.researcher) RETURNS jsonb AS $DATOS$
                    SELECT jsonb_build_object(
                        'name_1', r.name_1,
                        'name_2', r.name_2,
                        'last_name_1', r.last_name_1,
                        'last_name_2', r.last_name_2,
                        'document', r.document,
                        'email', r.email,
                        'phone', r.phone,
                        'group', COALESCE((SELECT g.group_name FROM public.research_group g WHERE g.cod_minciencias = r.cod_minciencias), r.cod_minciencias)
                    );
                $DATOS$ LANGUAGE SQL STABLE;
            SQL);
        }

        Schema::table('researcher', function (Blueprint $table) {
            $table->dropForeign(['institution_id']);
            $table->dropColumn('institution_id');
        });
    }
};
