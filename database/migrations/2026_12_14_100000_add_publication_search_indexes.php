<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Índices de trigramas para buscar texto en cualquier parte del título, del ámbito o de los
 * campos dinámicos (ILIKE '%texto%'). Un índice normal no sirve para ese tipo de búsqueda.
 * pg_trgm viene con PostgreSQL; desde la versión 13 la puede activar el dueño de la base de datos.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('CREATE EXTENSION IF NOT EXISTS pg_trgm');
        DB::statement('CREATE INDEX publication_title_trgm_index ON publication USING gin (title gin_trgm_ops)');
        DB::statement('CREATE INDEX publication_scope_trgm_index ON publication USING gin (scope gin_trgm_ops)');
        DB::statement('CREATE INDEX publication_extra_trgm_index ON publication USING gin ((extra_attributes::text) gin_trgm_ops)');
    }

    public function down(): void
    {
        // La extensión se deja: puede estar en uso fuera de esta migración y no ocupa nada sin los índices.
        DB::statement('DROP INDEX IF EXISTS publication_extra_trgm_index');
        DB::statement('DROP INDEX IF EXISTS publication_scope_trgm_index');
        DB::statement('DROP INDEX IF EXISTS publication_title_trgm_index');
    }
};
