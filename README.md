![PHP Composer](https://github.com/mbuechner/ddbgo/workflows/PHP%20Composer/badge.svg) ![Docker](https://github.com/mbuechner/ddbgo/workflows/Docker/badge.svg)

# DDBgo
DDBgo ist eine Datenbank der [Deutsche Digitalen Bibliothek](https://www.deutsche-digitale-bibliothek.de/) auf Basis des Content Management Systems [Drupal](https://www.drupal.org/), die Informationen zu Kultur- und Wissenseinrichtungen, Beständen, Aggregatoren und AnsprechpartnerInnen bereithält. Es können alle relevanten Informationen, die die Entitäten betreffen, eingetragen und nachgesehen werden. Zusätzlich werden die Beziehungen der Entitäten zueinander dargestellt. DDBgo ist ein internes Verwaltungs- und Arbeitsinstrument der [Servicestelle und der Fachstellen der Deutschen Digitalen Bibliothek](https://pro.deutsche-digitale-bibliothek.de/).

<p align="center">
  <a href="images/DDBgo_Screenshot.png"><img src="https://raw.githubusercontent.com/mbuechner/ddbgo/master/images/DDBgo_Screenshot.png" width="512" title="DDBgo Screenshot"></a>
</p>

## Drupal modules

- **DDBgo Gin:** navigation, layout, and shared form behavior for Gin-based themes
  ([source](web/modules/custom/ddbgo_gin/)).
- **DDBgo Cron Job:** synchronization of cultural and knowledge institutions
  with the DDB API ([source](web/modules/custom/ddbgo_cj/)).
- **DDBgo Search:** DDBgo-specific Search API processors
  ([source](web/modules/custom/ddbgo_search/)).

## Drupal patches

See folder [patches/](patches/).

1. [Changed_tokenSeparator_in_Select2_module.patch](patches/Changed_tokenSeparator_in_Select2_module.patch)
2. [toolbar_menu-gin-compatibility.patch](patches/toolbar_menu-gin-compatibility.patch)
3. [Bugfix_for_Warning_Message_in_unique_field_ajax_module.patch](patches/Bugfix_for_Warning_Message_in_unique_field_ajax_module.patch)
   
   Discussion at: https://www.drupal.org/project/unique_field_ajax/issues/2932042#comment-12950248

4. [toastify-init-constructor.patch](patches/toastify-init-constructor.patch)

   Applies the upstream fix from [Toastify MR !28](https://git.drupalcode.org/project/toastify/-/merge_requests/28)
   ([commit 1462614b](https://git.drupalcode.org/project/toastify/-/commit/1462614bd1a08cc0a5e02960ca082757a615e928))
   to prevent `Toastify.lib.init is not a constructor` when displaying Drupal
   messages. Remove this patch once the fix is included in an installed release.

## Composer
DDBgo is developed using the package manager [Composer](https://getcomposer.org/). Please make sure you have installed it correctly. All Composer commands should be executed within the folder with the file [composer.json](composer.json).

### Run DDBgo locally
1. Run `composer install` to install the project in your local directory
2. Add file `.env` with the following configuration for Drupal's MySQL database connection (example file [.env.example](.env.example)).
   ```
   MYSQL_DATABASE=ddbgodb
   MYSQL_HOSTNAME=localhost
   MYSQL_PASSWORD=ddbgopw
   MYSQL_PORT=3306
   MYSQL_USER=ddbgouser
   HASH_SALT=MY_SECRET_SALT
   UPDATE_FREE_ACCESS=FALSE
   FILE_PUBLIC_PATH=sites/default/files
   TRUSTED_HOST_PATTERNS="^localhost\$, ^127.0.0.1\$"
   USE_REDIS=no
   REDIS_HOST=127.0.0.1
   REDIS_PORT=6379
   TMP=/tmp
   UPDATEDB_ON_STARTUP=no
   CONFIG_IMPORT_ON_STARTUP=no
   CACHEREBUILD_ON_STARTUP=no
   ```
3. Start the development server with `php vendor/bin/dr server -v --port=8888 --suppress-login`.
4. Open http://127.0.0.1:8888.

After installing Drupal, import the project configuration from [config/sync](config/sync)
with `php vendor/bin/dr config:import`.

### Environment variables
The following environment variables are used by DDBgo and can be set via `.env`.

| Variable | Required | Default | Description |
|---|---|---|---|
| `MYSQL_DATABASE` | Yes | `drupal` | MySQL database name. |
| `MYSQL_USER` | Yes | `drupal` | MySQL username. |
| `MYSQL_PASSWORD` | Yes | `drupal` | MySQL password. |
| `MYSQL_HOSTNAME` | No | `localhost` | MySQL host name or IP address. |
| `MYSQL_PORT` | No | `3306` | MySQL TCP port. |
| `HASH_SALT` | Yes | `''` (empty) | Drupal hash salt for tokens and one-time links. |
| `UPDATE_FREE_ACCESS` | No | `false` | Enables access to `update.php` without login when set to `true` (not recommended in production). |
| `FILE_PUBLIC_PATH` | No | `sites/default/files` | Public files directory relative to Drupal web root. |
| `FILE_PRIVATE_PATH` | No | `$app_root . '/../private'` | Absolute private-files path outside the Drupal web root. |
| `TMP` | No | `sys_get_temp_dir()` | Temporary directory path used by Drupal. |
| `TRUSTED_HOST_PATTERNS` | No | `^localhost$, ^127\.0\.0\.1$` | Comma-separated regex list for trusted host validation. |
| `USE_REDIS` | No | `false` | Enables Redis cache backend integration when set to `true`. |
| `REDIS_HOST` | No | `127.0.0.1` | Redis host name or IP address (used when `USE_REDIS=true`). |
| `REDIS_PORT` | No | `6379` | Redis TCP port (used when `USE_REDIS=true`). |
| `REDIS_PASSWORD` | No | not set | Redis password (used when `USE_REDIS=true` and authentication is enabled). |
| `DRUPAL_URI` | No | `http://localhost:8888` on Windows, `http://localhost` elsewhere | Drupal CLI base URL. `--url` takes precedence. Existing `DRUSH_OPTIONS_URI` settings work as a fallback. |
| `UPDATEDB_ON_STARTUP` | No | `no` | Runs Drupal database updates when the container starts if set to `yes`. |
| `CONFIG_IMPORT_ON_STARTUP` | No | `no` | Imports the Drupal configuration from [config/sync](config/sync) when the container starts if set to `yes`. |
| `CACHEREBUILD_ON_STARTUP` | No | `no` | Rebuilds Drupal caches when the container starts if set to `yes`. |
| `HTPASSWD_GREETING` | No | not set | Optional Nginx HTTP Basic Auth prompt. The container uses its built-in prompt if authentication is enabled and this variable is unset. |
| `HTPASSWD_USER` | No | not set | Enables Nginx HTTP Basic Auth when set together with `HTPASSWD_PWD`. |
| `HTPASSWD_PWD` | No | not set | Password for Nginx HTTP Basic Auth; has no effect without `HTPASSWD_USER`. |

### Composer project maintenance

Font Awesome is supplied exclusively by `npm-asset/fortawesome--fontawesome-free`
at `web/libraries/fontawesome`. The legacy `fontawesome/fontawesome` package is
explicitly conflicting because it uses the same directory: removing it during
a Composer merge update also deletes the current package's icons. Do not add it
back to `composer.lock` or a module's `composer.libraries.json`.

Generated Composer assets are excluded from the Docker context so local files
cannot mask a broken clean installation.

If an existing local installation has already lost its icons, run
`composer reinstall npm-asset/fortawesome--fontawesome-free` after installing
the corrected lockfile. Deploy a newly built image to repair a running cluster.

1. Find updateable packages:
   `composer outdated --direct`
2. Show available package versions for a package: 
   `composer show --all drupal/facets`
3. Install new packages: 
   `composer require drupal/facets` or `composer require 'drupal/facets:^1.4'`
4. Update specific package: 
   `composer update drupal/facets` or `composer update 'drupal/facets:^1.4'`
5. Update all packages to newest version: 
   `composer update`
6. Update Drupal core and its locked dependencies:
   `composer update drupal/core-* --with-all-dependencies`

### Drupal CLI and Drush 15

Drush 15 adds commands to Drupal's CLI. Run these from the project directory.
On Windows, `.\drush.cmd` can replace `php vendor/bin/dr`. See the
[CLI guide](drush/README.md) for site URLs, script paths and upgrade checks.

| Task | Command |
|---|---|
| Show site status | `php vendor/bin/dr system:status` |
| List pending updates | `php vendor/bin/dr updatedb:status --format=json` |
| Apply database updates | `php vendor/bin/dr updatedb` |
| Rebuild caches | `php vendor/bin/dr cache:rebuild` |
| Export configuration to [config/sync](config/sync) | `php vendor/bin/dr config:export` |
| Import configuration from [config/sync](config/sync) | `php vendor/bin/dr config:import` |

The container runs the selected [startup tasks](scripts/drupal-maintenance.sh)
in order (database updates, configuration import, cache rebuild) and stops
the maintenance script on the first failure. All three are opt-in.

Before upgrading to Drupal 12, run the [body field migration](web/modules/custom/ddbgo_gin/BODY-MIGRATION.md)
on Drupal 11.5 in a single maintenance job with writes and cron paused.
Apply database updates before importing configuration.

## Docker
Yes, there's a docker container for DDBgo available at GitHub: https://github.com/mbuechner/ddbgo/pkgs/container/ddbgo%2Fddbgo
```
docker pull ghcr.io/mbuechner/ddbgo:tagged
```

## Helm / Kubernetes und OpenShift

Das Helm-Chart für Kubernetes und OpenShift einschließlich Redis und MariaDB
liegt als vollständig eigenständiges, auslagerbares Repository unter
[`helm/`](helm/README.md). Es enthält Profile für DDBgo und DDBpro, die
chartbezogenen GitHub Actions sowie die Release-Dokumentation. Der
Drupal-Container und seine Version werden ausschließlich über Values gewählt
und unabhängig vom Chart veröffentlicht.

## Container build
1. Checkout GitHub repository:
   `git clone https://github.com/mbuechner/ddbgo`
2. Go into folder:
  `cd ddbgo`
3. Run
   `docker build -t ddbgo .`
4. Start container with:
   `docker run -d -p 8080 -P ddbgo`
5. Open browser:
   http://localhost:8080/
   
## Cron job

The container runs [Drupal cron](config/cron/ddbgo) every minute via Supercronic.
Avoid scheduling a second job for the same site. To run it manually in the container, use

```sh
/var/www/html/vendor/bin/dr system:cron --quiet --no-interaction
```

See the [Drupal cron documentation](https://www.drupal.org/docs/administering-a-drupal-site/cron-automated-tasks/cron-automated-tasks-overview).
