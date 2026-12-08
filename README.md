# Galería (POC)

Catálogo con admin. PHP 8.4 (Slim 4 + Twig), MariaDB, Tailwind v4 y Alpine.js. Se publica por FTP con GitHub Actions en cada push a `main`.

## Desarrollo local

```sh
cp app/config.example.php app/config.php
docker compose up -d
docker compose exec php composer install
docker compose exec php php app/bin/migrate.php
```

- Catálogo: http://localhost:8080/catalogo (`/` queda libre para la landing)
- Admin: http://localhost:8080/admin (clave `admin`)
- MariaDB desde tu máquina: `localhost:3307`, usuario/clave `galeria`/`galeria`
- El CSS se regenera solo al editar templates (contenedor `tailwind`).
- Si el contenedor `php` es anterior a la extensión `zip` (la usa el lector de `catalogo.ods`), reconstruirlo una vez: `docker compose up -d --build php`.

## Tests

```sh
docker compose exec php composer test
```

Usan la base `galeria_test`, que cada test vacía y vuelve a migrar. Se crea sola con un volumen nuevo de MariaDB. Con un volumen anterior, crearla una vez:

```sh
docker compose exec -T db mariadb -uroot -proot < docker/db/test.sql
```

Cambios de base de datos: agregar `app/migrations/NNN_descripcion.sql` y correr `migrate.php`. En producción se aplican solos al final del deploy.

### Contenido de la landing

Se guarda en la tabla `landing_contenido` y se publica en `app/var/landing.php` (snapshot que lee la landing; si falta, se regenera solo). La primera vez se carga desde el `contenido.php` de `dicas-landing`, que además baja las imágenes de dicas.uy a `public/uploads/landing/`:

```sh
gh api 'repos/agch-dev/dicas-landing/contents/contenido.php' --jq .content | base64 -d > contenido.php
docker compose exec php php app/bin/cargar-contenido-landing.php contenido.php
```

## Estructura

```
public/            → raíz web: index.php, .htaccess, logo, favicon, assets/ (fuentes, arpillera), uploads/ (fotos, no van a git)
app/               → todo lo del servidor; en el hosting se sube dentro de la carpeta pública
  routes.php       → todas las URLs de la app
  sitio.php        → identidad y contacto de DICAS (menú y pie del sitio público)
  src/             → controllers, middleware, Catalogo (Creaciones y Categorías), Cambios (historial), Importacion (motor de la Importación y lector de la planilla), procesado de fotos
  templates/       → Twig (layouts/sitio.twig + sitio/ = menú, arpillera y pie del sitio público;
                     components/ = piezas reutilizables; iconos/ = SVG de Tabler para icono())
  migrations/      → SQL versionado
  var/             → archivos que genera la app (snapshot de la landing; no van a git)
resources/css/     → entrada de Tailwind (tokens de colores y tipografía en @theme)
tests/             → PHPUnit, contra MariaDB
```

## Deploy

En GitHub → Settings → Secrets and variables → Actions:

| Secret | Ejemplo |
|---|---|
| `FTP_SERVER` | `ftp.midominio.com` |
| `FTP_USERNAME` / `FTP_PASSWORD` | |
| `FTP_SERVER_DIR` | `/public_html/galeria/` (con `/` final) |
| `DB_HOST` / `DB_PORT` / `DB_NAME` / `DB_USER` / `DB_PASSWORD` | datos de MariaDB del hosting (`DB_PORT` opcional) |
| `ADMIN_PASSWORD_HASH` | correr `php -r 'echo password_hash(rtrim(fgets(STDIN)), PASSWORD_DEFAULT), PHP_EOL;'`, escribir la clave + Enter y copiar la línea que empieza con `$2y$` |
| `MIGRATE_TOKEN` | cualquier texto largo al azar, p.ej. `openssl rand -hex 32` |

| Variable | Ejemplo |
|---|---|
| `SITE_URL` | `https://midominio.com/galeria` (sin `/` final) |
| `FTP_PROTOCOL` | opcional: `ftp`, `ftps` (default) o `ftps-legacy` |
