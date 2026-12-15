# Drupal-CLI und Drush 15

[Drush 15](https://www.drush.org/15.x/install/) ergänzt die Drupal-CLI
`vendor/bin/dr` ab Drupal 11.5. Das Projekt verwendet zurzeit den Release
Candidate aus `composer.lock`. Nach dem Wechsel im Projektverzeichnis
`composer install` ausführen und die Caches neu aufbauen.

Mit `composer check-platform-reqs --no-dev` lässt sich prüfen, ob das
lokale PHP die Projektanforderungen erfüllt. DDBgo verlangt PHP 8.5
oder neuer mit GD und Imagick. `php --ini` zeigt die von der CLI
verwendete Konfiguration.

```powershell
.\drush.cmd cache:rebuild
.\drush.cmd system:status
.\drush.cmd updatedb:status --format=json
```

Unter Windows startet `drush.cmd` den Composer-Einstiegspunkt mit dem `php`
aus dem Suchpfad. Der Wrapper funktioniert aus jedem Verzeichnis und gibt
den Exit-Code weiter. Unter Linux und Windows funktioniert auch der direkte
Aufruf im Projektverzeichnis, etwa `php vendor/bin/dr system:status`.

## Site und Skriptpfade

Mit `--url` lässt sich die Site pro Aufruf wählen. Für eine dauerhafte
Einstellung dient `DRUPAL_URI` in der Umgebung oder der `.env`. Ist diese
Variable leer, gilt weiterhin `DRUSH_OPTIONS_URI`. Ohne Vorgabe verwendet
DDBgo unter Windows `http://localhost:8888`, sonst `http://localhost`.

```powershell
.\drush.cmd --url=http://localhost:8888 system:status
.\drush.cmd server -v --port=8888 --suppress-login
```

Mit `-v` liest Drupal die Protokollausgabe des PHP-Servers. Ohne diese
Option kann der Server beim Laden der Seitendateien blockieren
([Drupal-Issue 3645908](https://www.drupal.org/project/drupal/issues/3645908)).

Die CLI wechselt nach `web/`. Relative Pfade für `php:script` beginnen dort.
Das erste Beispiel prüft die registrierten Hooks. Das zweite prüft den
Update-Status, Argumente und JSON, verschachtelte Prozesse, Fehlercodes und
die Site-URL. Es gibt fünf `PASS`-Meldungen aus und führt keine Updates aus.

```powershell
.\drush.cmd php:script modules/custom/ddbgo_gin/tests/php/hooks.test.php
.\drush.cmd php:script ../drush/tests/subprocess.php
```

## Upgrade und Wartung

Upgrade Status liefert mit `codeclimate` einen JSON-Bericht. Der Befehl für
die Eigenentwicklungen lautet

```powershell
.\drush.cmd upgrade-status:analyze --all --ignore-contrib --format=codeclimate
```

Für ältere Datenbanken mit offener [Statusmigration](../web/modules/custom/ddbgo_gin/STATUS-MIGRATION.md)
zuerst **DDBgo v11.1.0** verwenden. Der Wrapper selbst startet keine Updates.

Die [Migration der Body-Felder](../web/modules/custom/ddbgo_gin/BODY-MIGRATION.md)
einmal unter Drupal 11.5 vor dem Wechsel auf Drupal 12 ausführen. Dabei
muss `updatedb` vor `config:import` erfolgreich abgeschlossen sein.

Im Container führt [drupal-maintenance](../scripts/drupal-maintenance.sh)
nur die mit `yes` aktivierten Schritte aus. Bei einem Fehler endet das
Skript mit dem jeweiligen Exit-Code.

| Variable | Befehl |
|---|---|
| `UPDATEDB_ON_STARTUP` | `dr updatedb --no-interaction` |
| `CONFIG_IMPORT_ON_STARTUP` | `dr config:import --yes --no-interaction` |
| `CACHEREBUILD_ON_STARTUP` | `dr cache:rebuild --no-interaction` |

[Cron](../config/cron/ddbgo) läuft unabhängig davon jede Minute mit
`dr system:cron --quiet --no-interaction`. Die einmalige
[Neuindexierung](../web/modules/custom/ddbgo_search/README.md) wird bei
Bedarf separat gestartet.

## Migration im Container testen

Im Projektverzeichnis ein DDBgo-Image aus diesem Stand bauen. Der Test
verwendet ein leeres, temporäres Site-Verzeichnis und eine eigene
SQLite-Datenbank. Er prüft den Abbruch bei einer befüllten historischen
Zusammenfassung, die Importsperre, beide Sprachen, Revisionen, die sieben
Konfigurationsdateien und einen zweiten Durchlauf.

```sh
podman build -t localhost/ddbgo:body-test .
podman run --rm --network=none --tmpfs /var/www/html/web/sites/default:mode=0777,notmpcopyup --env DDBGO_BODY_TEST=1 --entrypoint /bin/sh localhost/ddbgo:body-test drush/tests/body-migration.sh
```
