# odenis/app-kit

Base común de las aplicaciones Laravel de Odenis (MasterLaravelVue y las creadas desde ella) y de sus
paquetes (`odenis/identity-laravel`, `odenis/chat-laravel`…). Define el contrato entre la aplicación y
los paquetes:

- **Textos en capas**: los de cada paquete debajo de los de la aplicación, y lo editado desde el
  panel encima, en la base de datos (`lang_overrides`), nunca en los archivos del repo.
- **Conflictos**: un texto editado que después cambió debajo (en el paquete o en git) espera a que
  alguien decida (`php artisan lang:conflicts`).
- **Tablas comunes**: las del menú, los roles y permisos, las notificaciones y las preferencias de
  vista, iguales en todas las apps.
- **Permisos**: `UserPermissions` y el middleware `permitted`, la comprobación RBAC que usan las
  rutas de la app y de los paquetes.
- **Menú**: `MenuRegistrar` crea pantallas, layouts, permisos por rol y plantillas de notificación.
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

## Tablas comunes

`colors`, `icons`, `modules`, `components`, `views`, `roles`, `actions`, `role_modules`, `role_views`,
`role_view_actions`, `notifications`, `notification_versions`, `notification_sent` y `config_views`.
Las migraciones están en app-kit con los mismos nombres de archivo que tenían en las apps:

- En una base donde ya corrieron, `migrate` no hace nada.
- Si la app todavía tiene su propia copia de una, Laravel usa la de la app (mismo nombre, una sola).
- `notification_sent` y `config_views` apuntan a `users`, que es de la app (`0004_00_00_000000`).

Los modelos (`Role`, `View`…), las pantallas de administración, los seeders y los datos siguen en la
app. Una columna nueva en una de estas tablas va en una migración de app-kit, no de la app.

## Permisos

```php
UserPermissions::can($user, 'admin_users_users', 'edit');   // bool
UserPermissions::for($user);                                 // ['admin_users_users' => ['visualize' => true, …]]
UserPermissions::rolesWith('admin_users_users', 'edit');     // nombres de los roles activos
```

```php
Route::get('users', …)->middleware('permitted:admin_users_users,visualize');
Route::post('list', …)->middleware('permitted:null,visualize');   // la pantalla viene en params.component
```

Un permiso cuenta si están activos el rol, el módulo, la pantalla, el permiso de la pantalla y la
acción, y no están borrados. El rol 1 (superadministrador) puede todo. Los permisos de cada usuario se
guardan en caché 5 minutos; `PermissionCache::forgetRole()` (o `forgetRoleAfterCommit()`) los
invalida para todo un rol, y es lo que tienen que llamar los modelos de la app al cambiar.

El alias `permitted` lo registra app-kit solo si la app no tiene el suyo: mientras lo tenga, manda el
de la app.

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

Tests: `Odenis\AppKit\Testing\AppSchema::createAppSchema()` carga las tablas comunes con dos módulos,
las pantallas pedidas, los roles `Super Admin` (id 1), `Admin` y `User`, las acciones y tres colores;
`menu()` / `orders()` comprueban el menú. Las tablas son las reales: el paquete tiene que tener una
tabla `users` antes (una migración `0004_00_00_000000_create_users_table` en sus fixtures) y llenar
`created_by` donde la app lo exige.

## Adoptar app-kit (apps existentes)

El modelo es la migración de GetAService (commits `a6fb869`…`10d96cf`): backend, textos,
frontend y docs, un commit cada uno.

**En una rama de la app**

1. `composer require odenis/app-kit` (con el repositorio de arriba) y, si la app usa los paquetes,
   las versiones que dependen de app-kit (`odenis/identity-laravel ^0.3`, `odenis/chat-laravel ^0.4`).
2. Controllers de idioma: leer con `LangFiles::read()`, guardar con `LangFiles::save($component,
   $locale, $content, $request->user()?->id)` y sumar `AppKit::layouts()` a la lista de layouts. El
   modelo es MasterLaravelVue (`_Config/LangFileController`, `Admin/Settings/JsonController`,
   `tests/Feature/_Config/LangFileTest` y `PackageLangTest`).
3. `config/odenis.php` con `'contract' => 1`, y en el frontend `layouts/packagePage.vue`.
4. Paquetes: sus páginas finas y rutas se cambian por `identityRoutes()` / `chatRoutes()`; los
   seeders que declaraban sus pantallas, por el seeder del paquete (ver `Doc/packages.md` de
   MasterLaravelVue).
5. Textos que la app tenía copiados de los paquetes: una clave **igual** a la del paquete se borra
   (la sigue dando el paquete y le llegan sus correcciones); una **distinta** se deja, es una
   personalización. Las claves de pantallas que ya no existen se borran.
6. Paquetes Vue por git: `npm install` con `allow-git=root` falla con `EALLOWGIT` al actualizar una
   dependencia git (npm 11.21 y 12.2). Generar el lock una vez con `npm install --allow-git=all` y
   comprobar que `npm ci` (lo que corre el despliegue, con el `.npmrc` de siempre) lo instala.

**En el servidor, antes de desplegar**

7. **Textos editados en producción.** Antes de `app-kit`, el panel escribía los JSON del repo:
   ```bash
   sudo -u <usuario> git -C ../<Repo> status --short -- Backend/public/lang
   ```
   - Vacío: no hay nada que hacer.
   - Con archivos modificados: `git pull` chocaría con los textos que la rama borra. Desplegar en
     dos pasos: primero hasta el commit del backend (app-kit instalado), pasar las ediciones a
     overrides y recién después el resto.
     ```bash
     sudo -u <usuario> git -C ../<Repo> fetch && sudo -u <usuario> git -C ../<Repo> merge --ff-only <commit del backend>
     # composer install, migrate (crea lang_overrides)
     git -C ../<Repo> archive HEAD Backend/public/lang | tar -x -C ../<Repo>/Backend/storage/app
     docker compose run --rm -T backend php artisan lang:import-overrides --base=storage/app/Backend/public/lang          # muestra
     docker compose run --rm -T backend php artisan lang:import-overrides --base=storage/app/Backend/public/lang --force  # importa y deja los archivos como en git
     ```
     Una edición sobre un texto que la rama borra (porque ahora lo trae el paquete) no tiene
     archivo con el que compararse: se vuelve a cargar desde el panel.
8. **Migraciones de los paquetes sin registrar.** Si la app tuvo sus propias migraciones para tablas
   que hoy crea un paquete, `migrate` falla con "table already exists":
   ```bash
   docker compose run --rm -T backend php artisan migrate:status | grep -i pending
   ```
   Si aparecen pendientes migraciones de un paquete cuyas tablas ya existen, comparar las columnas
   con las de la migración del paquete y, si coinciden, registrarlas (con el `batch` siguiente al
   último):
   ```sql
   INSERT INTO migrations (migration, batch) VALUES ('2026_01_01_000000_create_chat_tables', <batch>);
   ```
   Después, `migrate` crea lo que falta (`lang_overrides`, por ejemplo).
9. El despliegue de siempre: `composer install`, `migrate`, cachés, recompilar el frontend y
   reiniciar. Después, `php artisan lang:conflicts --list` tiene que decir que no hay conflictos.

## Desarrollo

```bash
composer install
vendor/bin/phpunit
```
