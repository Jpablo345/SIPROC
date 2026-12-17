<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tipología del producto (Minciencias) de cada tipo de publicación.
 * Artículo y Libro son de Generación de nuevo conocimiento. Los tipos que crearon los usuarios quedan
 * sin tipología hasta que alguien los clasifique en la pantalla de tipos.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('publication_type', function (Blueprint $table) {
            $table->string('typology', 20)->nullable();
        });

        DB::table('publication_type')
            ->whereRaw('lower(type_name) in (?, ?, ?)', ['articulo', 'artículo', 'libro'])
            ->update(['typology' => 'generacion']);

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE publication_type ADD CONSTRAINT ck_publication_type_typology CHECK (typology IN ('generacion', 'desarrollo', 'apropiacion', 'divulgacion', 'formacion'))");
        }
    }

    public function down(): void
    {
        // PostgreSQL borra el CHECK junto con la columna.
        Schema::table('publication_type', function (Blueprint $table) {
            $table->dropColumn('typology');
        });
    }
};
