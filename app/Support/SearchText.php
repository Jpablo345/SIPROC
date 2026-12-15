<?php

namespace App\Support;

/**
 * Búsqueda de texto por palabras, sin distinguir mayúsculas ni tildes: "garcia ana" encuentra "Ana García".
 * La misma tabla de letras se aplica a lo que escribe el usuario (words) y a la columna (sql).
 */
final class SearchText
{
    private const ACCENTED = 'ÁÀÄÂÃáàäâãÉÈËÊéèëêÍÌÏÎíìïîÓÒÖÔÕóòöôõÚÙÜÛúùüûÑñÇç';

    private const PLAIN = 'aaaaaaaaaaeeeeeeeeiiiiiiiioooooooooouuuuuuuunncc';

    /**
     * Las palabras del texto, listas para comparar con sql() mediante LIKE.
     *
     * @return list<string>
     */
    public static function words(string $text): array
    {
        $plain = mb_strtolower(strtr($text, array_combine(mb_str_split(self::ACCENTED), str_split(self::PLAIN))));

        return array_map(
            fn (string $word) => addcslashes($word, '%_\\'),
            preg_split('/\s+/u', $plain, -1, PREG_SPLIT_NO_EMPTY),
        );
    }

    /** La expresión SQL en minúsculas y sin tildes. */
    public static function sql(string $expression): string
    {
        return "lower(translate({$expression}, '".self::ACCENTED."', '".self::PLAIN."'))";
    }
}
