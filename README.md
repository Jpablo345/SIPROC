# SIPROC

Sistema de registro de la producción científica de la UFPSO: publicaciones (artículos, libros y tipos configurables), investigadores, grupos de investigación, instituciones y eventos.

Está hecho con Laravel 12, Livewire 3 (con Volt), Tailwind CSS 3 y PostgreSQL. Los permisos usan `spatie/laravel-permission` y las exportaciones, Laravel Excel y DomPDF.

## Requisitos

- PHP 8.2 o superior con las extensiones `pdo_pgsql`, `gd`, `zip`, `mbstring` y `fileinfo`. Activa también OPcache: sin él cada petición tarda alrededor de un segundo.
- Composer 2
- Node.js 22 o superior
- PostgreSQL 15 o superior (o Docker, ver más abajo)

## Puesta en marcha sin Docker

```bash
composer install
npm install
cp .env.example .env
php artisan key:generate
```

Completa `DB_PASSWORD` y los datos de Google en el `.env`, crea la base `SIPROC` en PostgreSQL y luego:

```bash
php artisan migrate --seed
composer dev
```

`composer dev` levanta a la vez el servidor (http://localhost:8000), la cola, los logs y Vite.

## Con Docker

`compose.yaml` arma la app completa: web (FrankenPHP), worker de colas, scheduler, PostgreSQL 17, Redis y Mailpit. Usa el mismo `.env` del proyecto; dentro de los contenedores la caché, las sesiones y las colas pasan a Redis, y los correos van a Mailpit.

```bash
cp .env.example .env
php artisan key:generate   # o pega una APP_KEY existente
docker compose up -d --build
```

| Servicio | Dirección |
|---|---|
| SIPROC | http://localhost:8000 |
| Mailpit (correos de prueba) | http://localhost:8025 |
| PostgreSQL | `127.0.0.1:5433` |
| Redis | `127.0.0.1:6379` |

Las migraciones corren solas al iniciar el contenedor `app`. Para cargar los roles y datos iniciales:

```bash
docker compose exec app php artisan db:seed --force
```

Si prefieres seguir corriendo PHP en tu equipo y usar Docker solo para los servicios:

```bash
docker compose up -d postgres redis mailpit
```

En ese caso apunta el `.env` a `DB_PORT=5433` y, para el correo, a `MAIL_HOST=127.0.0.1` y `MAIL_PORT=1025`.

Los puertos del equipo se cambian en el `.env` con `APP_PORT`, `FORWARD_DB_PORT`, `FORWARD_REDIS_PORT`, `FORWARD_MAILPIT_PORT` y `FORWARD_MAILPIT_DASHBOARD_PORT`.

### Paquete para instalar en otro equipo

Para entregar SIPROC en un computador que no tiene el código (por ejemplo, el de la administradora), con Docker Desktop abierto:

```bash
powershell -ExecutionPolicy Bypass -File docker\armar-paquete.ps1
```

Genera `dist\SIPROC` con la imagen (`siproc-app.tar`), un `compose.yaml` de producción, un `.env` con claves nuevas, los scripts `Iniciar SIPROC.bat`, `Detener SIPROC.bat` y `Respaldar datos.bat`, y un `LEEME.txt` para quien la usa. Antes de entregarla completa el correo en ese `.env`. Las plantillas están en `docker/entrega/`.

La primera vez, `Iniciar SIPROC.bat` pide crear la cuenta de administración con `php artisan siproc:crear-admin`, que también sirve fuera de Docker. Para actualizar, vuelve a correr el script y entrega solo el nuevo `siproc-app.tar`; el `.env` de esa instalación no se reemplaza.

## Tests (SIPROC)

Los tests corren sobre una base de datos PostgreSQL aparte, `siproc_test`, porque las migraciones usan SQL propio de PostgreSQL (CHECK y triggers). Host, usuario y contraseña se toman del `.env`.

1. Crea la base de datos una sola vez: `createdb -h 127.0.0.1 -U postgres siproc_test`
2. Ejecuta los tests: `composer test` (o `php artisan test`).

`RefreshDatabase` borra y recrea `siproc_test` en cada test. `tests/TestCase.php` se niega a correr si la base de datos no termina en `_test`, para no tocar nunca la base de desarrollo.

Con Docker, el contenedor de PostgreSQL crea `siproc_test` la primera vez que arranca.

GitHub Actions corre los tests en cada pull request y en cada push a `main` (`.github/workflows/tests.yml`).

## Estructura de la interfaz

La interfaz sigue el Manual de Identidad Visual UFPSO (M-GC-DMT-002): rojo institucional `#D21116` y su escala secundaria, colores de facultad en las gráficas, Open Sans como fuente y el logo siempre sobre fondo blanco.

- La paleta institucional y la fuente están en `tailwind.config.js`; las piezas que se repiten (`card`, `btn`, `field`, `data-table`…) en `resources/css/app.css`.
- `config/siproc.php`: estilo del menú lateral (`SIPROC_MENU=rojo`, por defecto, o `claro`) y foto del login (`SIPROC_FOTO_LOGIN`, por defecto `public/img/login-campus.jpg`; si no existe, no se muestra).
- Modo oscuro: botón de luna en el menú lateral; sin elección guardada sigue la preferencia del sistema. Las vistas nuevas usan variantes `dark:`; el bloque final de `app.css` adapta las vistas antiguas.
- Gráficas: componente `<x-chart :config="[...]" />` (Chart.js, `resources/js/charts.js`).
- Búsqueda global: Ctrl+K o el botón "Buscar" del menú (`app/Livewire/BusquedaGlobal.php`).
- Fichas de solo lectura: `/investigadores/{id}`, `/estructura/grupos-investigacion/{código}` y `/publicaciones/{id}`.
- El menú lateral se define una sola vez en `resources/views/components/sidebar-menu.blade.php`.
- Avisos flotantes: `$this->dispatch('notify', type: 'success', message: '...')` desde Livewire, o `session()->flash('status', '...')` con `<x-flash-status />` en la vista.
- Confirmaciones: `$dispatch('confirmar', { message: '...', action: () => $wire.delete(id) })` desde un botón.

## Usuarios, roles y auditoría

Solo el rol Administrador ve la sección "Administración" del menú.

- `/administracion/usuarios`: cambia el rol de una cuenta (una cuenta tiene un solo rol), la desactiva o la vuelve a activar. Una cuenta desactivada no entra ni con contraseña ni con Google, y si tenía la sesión abierta la pierde. Nadie cambia su propia cuenta, así siempre queda un administrador activo.
- `/administracion/auditoria`: consulta de `audi_publication`, `audi_researcher`, `audi_publication_type_field` y `audi_users`. Las llenan triggers de PostgreSQL; la aplicación solo las lee. La contraseña nunca se guarda, solo que cambió.
- Una publicación se audita completa: sus datos, la revista y el DOI, los datos del libro, los campos de su tipo y los autores, con el valor de antes y el de después. `SavePublicationAction` (ver "Registro de publicaciones") toca varias tablas al guardar, así que publica un identificador en `app.audit_operation` y los triggers lo juntan todo en un solo movimiento. Guardar sin cambios no deja rastro.
- Los movimientos anteriores al 15 de diciembre de 2026 tienen menos detalle: entonces solo se guardaban el título, el año y los campos del tipo.
- Para dar el rol Administrador a una cuenta que ya existe: `php artisan siproc:crear-admin --existente`.

### Cambiar la auditoría

Las funciones y los triggers que llenan las tablas `audi_*` están en `database/sql/auditoria`, un archivo por pestaña de la pantalla de Auditoría. Esa es la única versión vigente. Las migraciones crearon versiones anteriores, pero `php artisan migrate` aplica los cuatro archivos al terminar, aunque no haya migraciones pendientes. Lo hace `App\Listeners\ApplyAuditSql`.

- Para cambiar lo que se audita se edita el archivo de la pestaña y se corre `php artisan migrate`. No hace falta una migración nueva.
- Las tablas `audi_*` sí cambian con migraciones, como cualquier tabla.
- Un dato nuevo en el SQL necesita su etiqueta en la clase de la pestaña, en `app/Support/Audit`. Si falta, `AuditLabelsTest` falla y dice cuál es.
- `php artisan migrate:rollback` no devuelve las funciones a una versión anterior. Para volver atrás se recupera el archivo con git y se corre `migrate`.

## Registro de publicaciones

Una publicación se registra desde tres formularios: Registro general, Artículos científicos y Libros de investigación. Los tres usan las mismas reglas, que están en `App\Actions\Publicaciones\SavePublicationAction`: recibe lo que escribió la persona, lo limpia, lo valida según el tipo y lo guarda. Para agregar o cambiar una regla se toca solo esa clase. Los datos del formulario y su carga están en el trait `App\Livewire\Concerns\EditsPublication`.

- El artículo exige la revista y el libro exige el ISBN y el tipo de libro. Los autores y el DOI pueden quedar pendientes.
- Si una publicación cambia de tipo, los datos que el tipo nuevo no usa se borran. Antes de guardar, un aviso dice cuáles son y hay que aceptarlo.

La lista de publicaciones se filtra por tipología, tipo, año, grupo, ámbito (Nacional o Internacional), institución y autor, además del buscador. El filtro de institución deja las publicaciones con al menos un autor de esa filiación: su institución propia o, si no tiene, la de su grupo (`Researcher::scopeAffiliatedWith`, la misma regla de `Researcher::$affiliation`). La institución que otorga el título de un trabajo dirigido no cuenta. Los filtros están en `App\Queries\Publicaciones\PublicationIndexQuery`, y el Excel y el PDF exportan lo que dejan.

## Investigadores

No se puede eliminar a una persona que aparece en publicaciones o eventos; el aviso dice en cuántos. Si quedó registrada dos veces, primero se cambia por el registro correcto en cada publicación y evento, y después se elimina el repetido. La regla está en la pantalla de Investigadores. En PostgreSQL las llaves borran en cascada, así que un `DELETE` directo sobre `researcher` sí quita a la persona de todos sus registros.

## Eventos

Los eventos se registran en "Divulgación pública de la ciencia". Cada persona tiene su tipo de participación (Ponente, Asistente u Organizador) y, si es ponente, puede llevar el título de su ponencia. Editar un evento conserva las participaciones que no se tocan. El título se ve en la ficha del investigador.

## Tipologías

Cada tipo de publicación pertenece a una de las cinco tipologías del producto de Minciencias, que se elige al crearlo en `/publicaciones/tipos`. La lista es fija y está en `App\Support\Typology`; la base de datos la comprueba con un CHECK. Artículo y Libro siempre son de Generación de nuevo conocimiento, y las tesis y trabajos de grado, de Formación de recurso humano.

- El menú muestra cada tipo dentro de su tipología. Su página, `/tipologia/tipos/{id}`, es el registro general con un solo tipo: tiene los mismos filtros, formulario y reportes.
- El registro general se puede filtrar por tipología y el panel muestra cuántos productos hay en cada una.
- Los tipos que ya existían antes de este cambio quedan "Sin tipología" y no salen en el menú hasta que alguien los edite y elija una.

## Trabajos dirigidos

"Tesis de doctorado", "Trabajo de grado de maestría" y "Trabajo de grado de pregrado" son tipos del sistema con los datos que Minciencias verifica: estudiantes, programa, institución, inicio de la dirección, fecha de grado y distinción. Solo se registran trabajos ya aprobados.

- Los estudiantes se guardan por nombre y no son investigadores. Los investigadores de la publicación son quienes dirigen el trabajo, cada uno como Director, Codirector o Tutor (`researcher_publication.role`), y la producción cuenta para sus grupos.
- El año de la publicación es el de la fecha de grado. La calidad es A con distinción y B sin ella (`SupervisedWork::$quality`).
- La institución que viene elegida es la de `SIPROC_INSTITUCION` (por defecto, UFPSO). Debe llamarse igual en el catálogo.
- Una institución con trabajos dirigidos no se puede eliminar.

Para los demás productos de Formación de recurso humano hay plantillas con los campos que pide Minciencias (`App\Support\TypeTemplate`). Se eligen al crear el tipo y después los campos se ajustan como los de cualquier otro. "Proyecto de investigación" ya viene creado.

## Campos de los tipos de publicación

Cada tipo define los campos de su formulario en `/publicaciones/tipos`. Docentes y administradores crean tipos; un docente solo configura los suyos. Artículo, Libro y los trabajos dirigidos son tipos del sistema: su nombre y sus campos de base (revista, DOI, ISBN, estudiantes...) no cambian, y solo el Administrador les agrega o quita campos adicionales. Vienen con "Indexación" en Artículo y "E-ISBN" en Libro.

## Exportaciones

El Excel no tiene límite de filas. El PDF admite hasta 300 publicaciones por exportación (`IndexPublicaciones::PDF_MAX_ROWS`), porque DomPDF consume mucha memoria con tablas grandes. Durante el PDF el límite de memoria sube a 256 MB si el de PHP es menor.

Los dos separan las publicaciones por tipo: el Excel crea una hoja por tipo con una columna por cada campo, y el PDF una sección por tipo. Las tesis y los trabajos de grado van juntos en "Trabajos dirigidos". Los tipos sin publicaciones no aparecen. El reparto está en `App\Exports\Report\PublicationReport`, y las columnas de cada tipo, con su valor y su ancho en los dos formatos, en `App\Exports\Report\ReportSection`: un dato nuevo se agrega ahí.

En el Excel cada autor ocupa una fila. Los datos de la publicación se combinan sobre las filas de sus autores, y el grupo y la institución sobre los autores seguidos que los comparten. La hoja es `App\Exports\PublicationSheet`. En el PDF los autores van en una sola celda, uno por línea, con su filiación entre paréntesis.

La filiación institucional de un autor es la institución de su grupo. Si trabaja en otra, se elige en el campo "Filiación institucional" del investigador, y esa es la que sale en el Excel, el PDF, las fichas y los listados (`Researcher::$affiliation`).

## Caché y búsqueda

Los conteos del dashboard y de la ficha de grupo salen de `App\Queries\Produccion\ProductionIndicators`, que recibe el año y el grupo y decide qué cuenta cada número. Un producto con autores de varios grupos cuenta en cada uno. Los cuartiles válidos (Q1 a Q4) están en `App\Support\Quartile`; cualquier otro valor guardado en una revista cuenta como "Sin categoría".

Los datos del dashboard se guardan en caché (`App\Support\DashboardCache`) y se recalculan cuando la aplicación escribe en alguna de sus tablas. Si cambias datos directamente en PostgreSQL, el dashboard puede tardar hasta 5 minutos en mostrarlos; `php artisan cache:clear` lo actualiza enseguida.

Las personas se buscan con `Researcher::named()`: cada palabra debe estar en algún nombre o apellido, en cualquier orden y sin importar las tildes. `Researcher::search()` mira además el documento y el id, y es la que usan los selectores. Los autores de una publicación y los conferencistas de un evento se eligen con el mismo componente, `App\Livewire\ResearcherSelector`.

La búsqueda de publicaciones usa índices de la extensión `pg_trgm`, que viene con PostgreSQL y la activa la migración.
