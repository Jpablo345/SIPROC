{{--
    Al volver con las flechas del navegador, Chrome y Edge pueden mostrar una página guardada en memoria
    (bfcache) sin preguntarle al servidor: tras cerrar sesión se verían páginas internas, y tras iniciarla,
    el login. Si la página llega de esa memoria, se recarga para que el servidor decida qué mostrar.
--}}
<script>
    window.addEventListener('pageshow', (evento) => {
        if (evento.persisted) {
            window.location.reload();
        }
    });
</script>
