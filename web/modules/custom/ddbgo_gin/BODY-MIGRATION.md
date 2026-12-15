# Textkörper von Seiten und einfachen Blöcken migrieren

Die Umstellung muss unter **Drupal 11.5 vor dem Wechsel auf Drupal 12** laufen.
Das Post-Update `ddbgo_gin_post_update_body_text_long` konvertiert
`node.page.body` und `block_content.basic.body` von `text_with_summary`
auf `text_long`. Bei einem Upgrade von Drupal 11.4 installiert zuerst
`text_update_11001` den bisherigen Feldtyp. Der anschließende
Konfigurationsimport deinstalliert **Text With Summary Field**.

Texte, Textformate, Sprachen, Revisionen und Feld-UUIDs bleiben erhalten.
Das Update entfernt die leeren Zusammenfassungsspalten und vergleicht
Zeilenzahl und SHA-256-Prüfsumme der übrigen Daten je Tabelle. Die Formulare
enthalten danach ein Textfeld ohne Zusammenfassung. Die Suchanzeige kürzt
weiterhin auf 300 Zeichen.

## Produktionsablauf

1. Den Ablauf mit einer aktuellen Kopie der Produktionsdatenbank testen.
   `dr updatedb:status --format=json` und `dr config:status` prüfen. Der
   Import verarbeitet **alle** Unterschiede zu `config/sync`. Bei älteren
   Sicherungen zuerst den Stand der [Statusmigration](STATUS-MIGRATION.md) prüfen.
2. Die Site in Wartung nehmen, Webzugriffe unterbrechen und alle schreibenden
   Prozesse einschließlich Cron und Workern auf allen Instanzen stoppen.
   Datenbank sichern und die Wiederherstellung mit dem bisherigen Release
   sicherstellen. Während des gesamten Ablaufs Schreibzugriffe unterbinden.
3. Das neue DDBgo-Image mit der regulären Site-Konfiguration in **einem**
   separaten Job starten. Als Kommando direkt `drupal-maintenance` verwenden.
   Der normale Containerstart startet auch Webserver und Cron. Diese Variablen
   nur für den Job setzen.

   ```sh
   UPDATEDB_ON_STARTUP=yes CONFIG_IMPORT_ON_STARTUP=yes CACHEREBUILD_ON_STARTUP=yes drupal-maintenance
   ```

   Das Skript stoppt beim ersten Fehler. Außerhalb des Containers dieselben
   Schritte im Projektverzeichnis mit den Abhängigkeiten aus `composer.lock`
   ausführen.

   ```sh
   php vendor/bin/dr updatedb --no-interaction &&
   php vendor/bin/dr config:import --yes --no-interaction &&
   php vendor/bin/dr cache:rebuild --no-interaction
   ```

4. Nur nach Exit-Code 0 fortfahren. `updatedb:status` darf kein offenes
   Body-Update melden. In `config:status` die beiden Feldspeicher, Feldinstanzen
   und Formulare sowie `core.entity_view_display.node.page.search_result`
   prüfen. Im Container muss der letzte Befehl zweimal `text_long` und
   für das alte Modul `false` ausgeben.

   ```sh
   dr updatedb:status --format=json
   dr config:status
   dr php:eval 'var_export([\Drupal::config("field.storage.node.body")->get("type"), \Drupal::config("field.storage.block_content.body")->get("type"), \Drupal::moduleHandler()->moduleExists("text_with_summary")]);'
   ```

5. Eine Seite und einen einfachen Block samt älterer Revision prüfen.
   Erst dann die neuen Instanzen und Cron freigeben und die Wartung beenden.

## Abbruch und Wiederanlauf

Bereits ein einzelner Wert in einer alten Revision oder Übersetzung stoppt die
Umstellung vor der ersten Änderung an den Body-Feldern. Das Protokoll nennt
Tabelle, Entität, Revision, Sprache und Position. Auch befüllte Standardwerte
und unerwartete Abhängigkeiten stoppen das Update. In diesem Fall die Werte
sichern und ihre Übernahme fachlich klären. Keine Spalten manuell löschen
und keinen Konfigurationsimport erzwingen.

Bei einem unterbrochenen Lauf die Schreibsperre aufrechterhalten und den
Datenbankstand prüfen. Bei intakten Daten kann der Job erneut starten.
MariaDB kann Schemaänderungen einzeln festschreiben. Bei abweichenden
Prüfsummen oder unklarem Zustand die Sicherung zusammen mit dem bisherigen
Release wiederherstellen und die Caches neu aufbauen.
