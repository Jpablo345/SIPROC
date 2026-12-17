<?php

/*
 * Ajustes propios de SIPROC.
 */

return [

    /*
     * Estilo del menú lateral, siguiendo el manual de identidad UFPSO:
     *   "rojo"  fondo rojo oscuro institucional (#801418) con el logo blanco a una tinta (por defecto).
     *           Hace contraste con el contenido, que va sobre fondo claro.
     *   "claro" fondo blanco con acentos rojos y el logo a color.
     * ("oscuro" se acepta como sinónimo de "rojo" por compatibilidad.)
     */
    'menu' => env('SIPROC_MENU', 'rojo'),

    /*
     * Nombre de la institución propia, como está en el catálogo de instituciones. Es la que viene
     * elegida al registrar un trabajo dirigido. Si no existe, no viene ninguna.
     */
    'institucion' => env('SIPROC_INSTITUCION', 'UFPSO'),

    /*
     * Foto del panel izquierdo del login. Si el archivo existe en public/, se muestra;
     * si no, el panel queda solo con el texto institucional.
     * El manual pide fotos luminosas, de buena calidad y con emoción positiva.
     */
    'foto_login' => env('SIPROC_FOTO_LOGIN', 'img/login-campus.jpg'),

    /*
     * Correo de soporte que se muestra en las pantallas de acceso ("¿Problemas para entrar? Escribe a…").
     * Vacío: la línea no aparece.
     */
    'correo_soporte' => env('SIPROC_CORREO_SOPORTE'),

];
