# odenis/app-kit

Base común de las aplicaciones Laravel de Odenis (MasterLaravelVue y las creadas desde ella) y de sus
paquetes (`odenis/identity-laravel`, `odenis/chat-laravel`…). Define el contrato entre la aplicación y
los paquetes:

- **Textos en capas**: los de cada paquete debajo de los de la aplicación, y lo editado desde el
  panel encima, en la base de datos (`lang_overrides`), nunca en los archivos del repo.
- **Conflictos**: un texto editado que después cambió debajo (en el paquete o en git) espera a que
  alguien decida (`php artisan lang:conflicts`).
- **Menú y permisos**: `MenuRegistrar` crea pantallas, layouts, permisos por rol y plantillas de
  notificación en el esquema común de las apps.
- **Desinstalación**: `PackageUninstaller`, la base de `identity:uninstall`, `chat:uninstall`…
- **Contrato**: la aplicación declara qué versión implementa; un paquete en una app que no la
  implementa no arranca.

## Instalar

El repositorio es público: no necesita token.

```json
"repositories": [{ "type": "vcs", "url": "https://github.com/whitefox-hub/app-kit" }],
"require": { "odenis/app-kit": "^1.0" }
```

```bash
php artisan migrate   # tabla lang_overrides
```

## Contrato (versión 1)

La aplicación lo declara en `config/odenis.php`:

```php
return ['contract' => 1];
```

y lo implementa así:

| Parte | Qué hace la aplicación |
|---|---|
| Textos | Sus controllers de idioma leen con `LangFiles::read()` y guardan con `LangFiles::save()` (ver MasterLaravelVue: `_Config/LangFileController`, `Admin/Settings/JsonController`). La lista de layouts incluye `AppKit::layouts()`. |
| Pantallas de los paquetes (frontend) | Una página que monta las pantallas de los paquetes y declara `odenisContract: 1` (MasterLaravelVue: `layouts/packagePage.vue`). `identityRoutes()` y `chatRoutes()` la exigen. |

Con algún paquete registrado y `contract` menor que `AppKit::CONTRACT`, la aplicación tira un error
al arrancar, con el nombre de los paquetes: la suite de la CI lo muestra antes de llegar a producción.

## Textos

Lo que la aplicación sirve para un componente (`LangFiles::read()`), de abajo arriba:

1. Los JSON de los paquetes registrados (`{lang_dir}/{idioma}/{clave del componente}.json`).
2. El JSON de la aplicación (`{public_folder}/lang/{idioma}/{location}/{name}.json`), en git. Gana
   sobre los paquetes y sus claves van primero.
3. Los overrides de `lang_overrides`: solo las claves editadas desde el panel, con `value`, `base`
   (el texto que reemplazaron) y `updated_by`. Uno cuya clave ya no existe debajo no se muestra.

`LangFiles::save()` compara lo guardado con las capas 1 y 2: crea o actualiza los overrides de lo que
cambió y borra los que volvieron al texto de debajo. Guardar de nuevo un texto en conflicto no lo
resuelve: la `base` se mantiene.

```bash
php artisan lang:conflicts            # cada conflicto: mantener el editado, tomar el nuevo o decidir después
php artisan lang:conflicts --list     # solo los lista; termina con error si hay alguno (deploy, CI)
php artisan lang:import-overrides     # ver "Adoptar app-kit"
```

Sin terminal interactiva, `lang:conflicts` se comporta como `--list`: nadie decide por defecto.

## Para los paquetes

Registrarse en el `register()` del service provider:

```php
AppKit::registerPackage('odenis/chat-laravel', dirname(__DIR__) . '/app-lang', ['chat_widget']);
```

El tercer argumento son los layouts propios (se cargan con los de la aplicación y se editan en
Configuración → JSON).

Seeder:

```php
MenuRegistrar::register(config('chat.menu', []), config('chat.layouts', []), self::NOTIFICATIONS);
```

Cada pantalla: `key`, `location`, `module`, `after` (la pantalla va detrás de esa; null: al final del
módulo), `name`, `description`, `icon`, `in_sidebar` y `roles` (rol => acciones, `'*'` todas). Se
puede repetir sin duplicar nada; los roles o módulos que la aplicación no tiene se saltan.

Desinstalación:

```php
class UninstallCommand extends PackageUninstaller
{
    protected $signature = 'chat:uninstall' . PackageUninstaller::OPTIONS;
    // packageName(), viewKeys(), notificationCodes(), tables(), migrationsPath();
    // opcionales: layoutKeys(), files(), warnings()
}
```

Sin `--force` muestra qué borraría. Con `--force` borra las pantallas (cerrando el hueco en el menú),
permisos, preferencias de vista, notificaciones con sus versiones y envíos, los textos editados de
las claves del paquete y sus tablas (con sus filas en `migrations`). Si `files()` encuentra archivos,
exige `--delete-files` o `--keep-files`.

Tests: `Odenis\AppKit\Testing\AppSchema` crea el esquema común de las apps (módulos, pantallas, roles,
acciones, notificaciones…) con `createAppSchema()`, y `menu()` / `orders()` para comprobar el menú.

## Adoptar app-kit (apps existentes)

1. `composer require odenis/app-kit` (con el repositorio de arriba) y `php artisan migrate`.
2. Antes de cambiar los controllers, pasar a overrides lo que el admin editó en el servidor:
   `php artisan lang:import-overrides` muestra las diferencias entre los JSON del servidor y git HEAD;
   con `--force` las guarda como overrides y deja los archivos como en git. Correrlo en el servidor,
   después del deploy de los pasos 1 y 3 y antes de cualquier `git pull` que choque con esos archivos.
   Si el contenedor no ve el repositorio (el `docker-compose` de las apps monta solo `Backend/`),
   extraer en el host la carpeta como está en git y pasarla con `--base`:
   ```bash
   git archive HEAD Backend/public/lang | tar -x -C Backend/storage/app
   docker compose exec backend php artisan lang:import-overrides --base=storage/app/Backend/public/lang
   ```
3. Controllers de idioma: leer con `LangFiles::read()`, guardar con `LangFiles::save($component,
   $locale, $content, $request->user()?->id)` y sumar `AppKit::layouts()` a la lista de layouts.
   El modelo es MasterLaravelVue (`_Config/LangFileController`, `Admin/Settings/JsonController`,
   `tests/Feature/_Config/PackageLangTest`).
4. `config/odenis.php` con `'contract' => 1`, y en el frontend `layouts/packagePage.vue`.
5. Al actualizar sus paquetes a las versiones que dependen de app-kit, cambiar sus páginas finas por
   `identityRoutes()` / `chatRoutes()` y borrar los textos que ahora traen los paquetes (ver
   `Doc/packages.md` de MasterLaravelVue).

## Desarrollo

```bash
composer install
vendor/bin/phpunit
```
