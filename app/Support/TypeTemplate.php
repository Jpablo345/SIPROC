<?php

namespace App\Support;

/**
 * Plantillas para crear un tipo con los campos que pide Minciencias (Anexo 1 de 2024, productos de
 * formación de recurso humano). Solo se usan al crear el tipo: después sus campos se ajustan como los
 * de cualquier otro. El título, el año, el enlace y los autores ya están en todos los formularios.
 */
enum TypeTemplate: string
{
    case ProyectoInvestigacion = 'proyecto_investigacion';
    case ProyectoExtension = 'proyecto_extension';
    case ProgramaCurso = 'programa_curso';
    case Ondas = 'ondas';

    public const TYPOLOGY = Typology::Formacion;

    /** Nombre que se propone para el tipo. */
    public function label(): string
    {
        return match ($this) {
            self::ProyectoInvestigacion => 'Proyecto de investigación',
            self::ProyectoExtension => 'Proyecto de extensión',
            self::ProgramaCurso => 'Apoyo a programas y cursos',
            self::Ondas => 'Proyecto del programa Ondas',
        };
    }

    /**
     * Atributos de cada PublicationTypeField, en orden.
     *
     * @return list<array<string, mixed>>
     */
    public function fields(): array
    {
        $fields = match ($this) {
            self::ProyectoInvestigacion => [
                self::field('institucion', 'Institución'),
                self::field('entidad_financiadora', 'Entidad financiadora'),
                self::field('acto_administrativo', 'Acto administrativo', help: 'El que demuestra la asignación del recurso.'),
                self::field('tipo_de_financiacion', 'Tipo de financiación', 'lista', options: ['Externa internacional', 'Externa nacional', 'Interna']),
            ],
            self::ProyectoExtension => [
                self::field('fecha_de_inicio', 'Fecha de inicio', 'fecha'),
                self::field('fecha_de_finalizacion', 'Fecha de finalización', 'fecha', required: false, help: 'Solo si el proyecto ya terminó.'),
                self::field('entidades_vinculadas', 'Instituciones o entidades vinculadas', 'texto_largo'),
                self::field('comunidades_participantes', 'Comunidades participantes', 'texto_largo'),
                self::field('resumen', 'Resumen', 'texto_largo'),
            ],
            self::ProgramaCurso => [
                self::field('clase_de_apoyo', 'Clase de apoyo', 'lista', options: [
                    'Creación de programa de doctorado', 'Creación de programa de maestría', 'Curso de doctorado', 'Curso de maestría',
                ]),
                self::field('programa_donde_se_imparte', 'Programa donde se imparte', required: false, help: 'Solo si es un curso.'),
                self::field('institucion', 'Institución universitaria'),
                self::field('facultad', 'Facultad'),
                self::field('departamento', 'Departamento'),
                self::field('acto_administrativo', 'Acto administrativo', help: 'Identificación y número.'),
                self::field('fecha_del_acto', 'Fecha del acto administrativo', 'fecha'),
            ],
            self::Ondas => [
                self::field('registro_en_ondas', 'Registro en la base de proyectos de Ondas'),
                self::field('institucion', 'Institución donde se realiza'),
                self::field('municipio_o_departamento', 'Municipio o departamento'),
                self::field('socializacion', 'Socialización de resultados', 'texto_largo', help: 'Ferias o comunidad virtual donde se presentaron.'),
            ],
        };

        return array_map(
            fn (array $field, int $index) => $field + ['sort_order' => $index + 1],
            $fields,
            array_keys($fields),
        );
    }

    /** @param  list<string>|null  $options */
    private static function field(string $key, string $label, string $type = 'texto', bool $required = true, ?string $help = null, ?array $options = null): array
    {
        return [
            'key' => $key,
            'label' => $label,
            'field_type' => $type,
            'required' => $required,
            'help_text' => $help,
            'options' => $options,
        ];
    }
}
