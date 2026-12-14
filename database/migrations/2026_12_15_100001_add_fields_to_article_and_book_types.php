<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Articulo y Libro pasan a tener campos configurables, que solo cambia el Administrador.
 * Arrancan con los dos que pidió el proyecto: si el artículo está indexado y el E-ISBN del libro.
 */
return new class extends Migration
{
    private const FIELDS = [
        'articulo' => [
            'key' => 'indexacion',
            'label' => 'Indexación',
            'field_type' => 'lista',
            'options' => ['Indexado', 'No indexado'],
            'rules' => null,
        ],
        'libro' => [
            'key' => 'e_isbn',
            'label' => 'E-ISBN',
            'field_type' => 'texto',
            'options' => null,
            'rules' => ['format' => 'isbn', 'unique' => true],
        ],
    ];

    public function up(): void
    {
        foreach (self::FIELDS as $typeName => $field) {
            $typeId = $this->typeId($typeName);

            if (! $typeId) {
                continue;
            }

            DB::table('publication_type_field')->insertOrIgnore([
                ...$field,
                'type_id' => $typeId,
                'options' => $field['options'] ? json_encode($field['options'], JSON_UNESCAPED_UNICODE) : null,
                'rules' => $field['rules'] ? json_encode($field['rules']) : null,
                'sort_order' => 1 + (int) DB::table('publication_type_field')->where('type_id', $typeId)->max('sort_order'),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    /** Solo quita los campos que ninguna publicación usa, para no perder datos. */
    public function down(): void
    {
        foreach (self::FIELDS as $typeName => $field) {
            $typeId = $this->typeId($typeName);

            if ($typeId && ! DB::table('publication')->where('type_id', $typeId)->whereNotNull("extra_attributes->{$field['key']}")->exists()) {
                DB::table('publication_type_field')->where('type_id', $typeId)->where('key', $field['key'])->delete();
            }
        }
    }

    private function typeId(string $name): ?int
    {
        return DB::table('publication_type')->where('is_system', true)->whereRaw('lower(type_name) = ?', [$name])->value('type_id');
    }
};
