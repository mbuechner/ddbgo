# Statusfeld und ältere Datenbanken

Für bereits vollständig migrierte Datenbanken und Neuinstallationen ist kein
Migrationsschritt nötig. Der fachliche Status von Aggregator, Bestand und KWE
steht in `field_record_status`. Das alte Farbfeld `field_status` bleibt zur
Wiederherstellung erhalten. Seit der Umstellung wird es nicht mehr aktualisiert.

## Alte Backups und unterbrochene Migrationen

Vor einem automatisierten Deployment den Stand der Datenbank prüfen.
Unter Windows kann im Projektverzeichnis `.\drush.cmd` anstelle von
`php vendor/bin/dr` verwendet werden.

```sh
php vendor/bin/dr php:eval "var_export(['schema' => \Drupal::service('update.update_hook_registry')->getInstalledVersion('ddbgo_gin'), 'status_migrating' => (bool) \Drupal::state()->get('ddbgo_gin.status_migrating')]);"
```

Bei `schema` ab `11002` und `status_migrating` gleich `false` ist kein
Zwischenschritt nötig. Andernfalls zuerst die Migration mit **DDBgo v11.1.0**
abschließen. Bis dahin meldet die Update-Prüfung einen Fehler und der
Konfigurationsimport bricht ab.

1. Datenbank sichern. Backups in eine leere Datenbank mit passendem Code und
   passender Konfiguration einspielen. Schreibende Prozesse gestoppt lassen.
2. [DDBgo v11.1.0](https://github.com/mbuechner/ddbgo/tree/v11.1.0) samt
   zugehörigen Abhängigkeiten verwenden. Die
   [Migrationsanleitung dieses Releases](https://github.com/mbuechner/ddbgo/blob/v11.1.0/web/modules/custom/ddbgo_gin/STATUS-MIGRATION.md)
   beschreibt die Übernahme der Werte, den Konfigurationsimport, die
   Neuindexierung und die abschließende Freigabe. Die drei Migrationsbefehle
   sind nur im alten Stand verfügbar.
3. Erst nach erfolgreicher Freigabe auf den aktuellen Stand wechseln und die
   Caches neu aufbauen. **Keine Sperren oder Migrationsmarker manuell löschen.**

## Entwicklung

Der folgende Test prüft die Upgrade- und Importsperren, die Konfiguration und
die Twig-Ausgabe. Für die Migrationszustände verwendet er nur Daten im Speicher.

```sh
php vendor/bin/dr php:script modules/custom/ddbgo_gin/tests/php/status-migration.test.php
```
