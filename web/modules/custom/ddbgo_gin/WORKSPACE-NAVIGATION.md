# DDBgo-Arbeitsnavigation

Der Block `ddbgo_workspace_navigation` bleibt in der Region `primary_menu` von
Gin Frontend. Die sechs Drupal-Menüs und ihre Links bleiben bestehen.
**Vor der Freigabe die aktualisierten Rollen aus `config/sync` importieren.**
Ohne diese Zuordnung sehen angemeldete Benutzer ohne Administratorrechte
nur das Kontomenü. Ein Cache-Neuaufbau allein vergibt keine Berechtigungen.

## Menürechte und Deployment

`ddbgo_gin.permissions.yml` definiert für jedes Menü ein eigenes Recht.
Die Tabelle zeigt die Zuweisungen in `config/sync`. Die Reihenfolge
entspricht der Ausgabe im Seitenkopf.

| Menü | Beschriftung | Neues Recht | `authenticated` | `ddb_team` |
|---|---|---|---|---|
| `start` | DDBgo | `view ddbgo workspace start` | ja | ja |
| `kwe` | KWE | `view ddbgo workspace kwe` | ja | ja |
| `aggregator` | Aggregator | `view ddbgo workspace aggregator` | ja | ja |
| `person` | Person | `view ddbgo workspace person` | ja | ja |
| `bestand` | Bestand | `view ddbgo workspace bestand` | ja | ja |
| `einstellungen` | Einstellungen | `view ddbgo workspace einstellungen` | nein | ja |

Alle angemeldeten Konten erben die Rechte von `authenticated`.
Die ersten fünf Rechte sind im Export auch `ddb_team` ausdrücklich
zugewiesen. Für Einstellungen prüft der Block zusätzlich die Mitgliedschaft
in `ddb_team` oder volle Administratorrechte nach Drupals Zugriffsrichtlinien.
Die Rolle `ddb_team_login_admin` allein genügt auch bei einer versehentlichen
Zuweisung des Menürechts nicht. Administratoren erhalten alle Rechte über
Drupal. Gäste sehen nur den Login-Link.

1. `user.role.authenticated.yml` und `user.role.ddb_team.yml` enthalten die
   neuen Rechte und die Modulabhängigkeit `ddbgo_gin`. Die bisherigen
   Toolbar-Rechte bleiben für den Übergang erhalten. Der Block wertet nur
   die neuen Menürechte aus. Abweichende lokale Rollenzuweisungen vor dem
   Import einzeln abgleichen.
2. Modulcode und Rollen im selben Deployment ausliefern. Vor dem Import
   den Drupal-Cache neu aufbauen, damit die neuen Rechte bekannt sind.
   Nach dem Import die Caches einschließlich Twig und Assets neu aufbauen.
   Vor der Freigabe mit einem normalen Konto und einem Editor die Menüleiste
   auf mehreren Seiten prüfen. Blockplatzierung und Menüinhalte bleiben erhalten.
3. Solange `toolbar_menu` aktiv ist, entfernt `PageHooks::toolbarAlter()`
   ausschließlich die sechs gleichnamigen Einträge `toolbar_menu_<ID>`.
   Andere Toolbar-Einträge bleiben bestehen. Der Hook greift auf keine Dienste
   oder Konfiguration des Altmoduls zu. Die Verwaltungsnavigation und ihre
   eigene Gin-Bedienung bleiben unabhängig vom Seitenkopf.

### Spätere Projektbereinigung

`config/sync/core.extension.yml` führt weiterhin `toolbar_menu` und das davon
abhängige `toolbar_menu_clean`. Letzteres verändert die Verwaltungstoolbar.
Vor einer separaten Ablösung dessen Wirkung auf Verwaltung, Shortcuts und
Kontextlinks prüfen. Im Projekt die alten Rechte `view <ID> in toolbar` und
die zugehörigen Rollenabhängigkeiten, die sechs
`toolbar_menu.toolbar_menu_element.*` sowie den Eintrag `toolbar_menu_element`
in `entity_reference_integrity_enforce.settings.yml` bereinigen. Die sechs
`system.menu.*` bleiben erhalten.

Die Moduldateien müssen für eine spätere Deinstallation noch vorhanden sein.
Zuerst die Abhängigkeit von `toolbar_menu_clean` auflösen. Erst nach der
Bereinigung aller Instanzen können die beiden Composer-Pakete, die
Patch-Zuordnung für `toolbar_menu-gin-compatibility.patch`, die Lock-Einträge
und der Übergangshook mit seinen Tests entfallen. Diese Schritte gehören
zu einem eigenen Deployment.

Für einen vollständigen Wechsel auf Drupal 12 müssen weitere Projektpakete
kompatibel sein. Die hier installierten Versionen von `custom_breadcrumbs`,
`form_options_attributes` und `sitemap` begrenzen bereits die Installation des
Gesamtmoduls auf Drupal 11 oder älter. Auch Gin, Gin Frontend und Gin Toolbar
deklarieren hier keine Drupal-12-Unterstützung. `gin_toolbar_custom_menu`
nutzt separat `toolbar.menu_tree` und verlangt `drupal:toolbar`. Drupal 12.0.0
liefert dieses Modul nicht mehr im Core mit.

## Aufbau und Caching

`DdbgoWorkspaceNavigationBlock::MENUS` legt IDs, Beschriftungen und Reihenfolge
fest. Das Menürecht bestimmt, ob der Block einen Baum lädt. Der injizierte
Core-Dienst `menu.link_tree` lädt alle Ebenen mit aktivierten Links.
`checkAccess` prüft die Ziele und schließt gesperrte Zweige aus.
`generateIndexAndSort` sortiert die Links. `build()` liefert das Render-Array
für das eigene Menü-Template. Ein Menürecht gewährt keinen Zugriff auf Seiten.

Der Block übernimmt die Cache-Kontexte, Tags und die maximale Gültigkeitsdauer
jedes geprüften Baums, bevor er leere Menüs verwirft. Das zusätzliche Tag
`config:system.menu.<ID>` erfasst auch den ersten später angelegten Link.
Konto, Rechte, Teamzugehörigkeit, Sprache, Route und URL-Pfad bestimmen die
Ausgabe. Das Benutzer-Tag erfasst Namensänderungen. `route_match` invalidiert
auch nach einer Aliasänderung die gerenderten Ziele und Aktivmarkierungen.

`BundleResolver` ordnet Detail-, Bearbeitungs- und Suchseiten einem Bereich zu.
Fehlt diese Zuordnung, bestimmt der aktuelle interne Link den aktiven Bereich.
Dazu vergleicht der Block die generierten Pfade einschließlich Alias und
Sprachpräfix, ohne Query und abschließenden Schrägstrich. Twig rendert
Schaltflächen und Linklisten mit eigenen Klassen. Die Bibliothek
`ddbgo_gin/workspace_navigation` verwendet weiterhin die gemeinsamen Icons
und das bestehende JavaScript für Fokus, Escape und mobile Darstellung.

## Regressionstest

Nur in einer frischen, isolierten Projektkopie ohne `.env`, vorhandene
Site-Einstellungen oder Datenbank ausführen. Die CLI benötigt PDO SQLite.
Der Test erzeugt und verändert Rollen, Menüs, Links, einen Node und einen
Alias in einer Wegwerf-Site. Für jede Variante eine eigene Site anlegen.
Die Befehle gelten für Drupal 11.5 mit der Projekt-CLI und Drush.

```sh
php vendor/bin/dr install minimal --site-name=NavProbe --no-interaction
php vendor/bin/dr ex:install node,path,views,menu_link_content,menu_ui,ddbgo_gin --yes --no-interaction
# Nur in der zweiten Kopie vor dem Test ausführen
# php vendor/bin/dr ex:install toolbar_menu,toolbar_menu_clean,admin_toolbar --yes --no-interaction
DDBGO_WORKSPACE_TEST=1 php vendor/bin/dr php:script modules/custom/ddbgo_gin/tests/php/workspace-navigation.test.php
```

Unter PowerShell vor dem letzten Befehl `$env:DDBGO_WORKSPACE_TEST = '1'`
setzen und den Befehl mit `php` beginnen. Der Test prüft die Menürechte,
Zugriff auf Untermenüs, leere Bäume, Kontolinks, aktive Bereiche und
tatsächliche Render-Cache-Treffer. Er ändert bei gefülltem Cache Rechte,
Veröffentlichungsstatus, Menüinhalt und Alias. Der Test übergibt dem
Toolbar-Hook auch fremde Einträge, die erhalten bleiben müssen.

## Prüfergebnisse der Umstellung

Die Testinstallationen verwendeten SQLite und synthetische Daten. Es gab
keinen Import von `config/sync` und keinen Zugriff auf eine Arbeits- oder
Produktionsdatenbank. Nur der oben beschriebene Navigationstest ist neu
im Modul enthalten. Die übrigen Integrationsprüfungen liefen einmalig.

| Testumgebung | Ergebnis |
|---|---|
| Drupal 11.5.0 mit vollständigem `ddbgo_gin` ohne aktiviertes Toolbar Menu | 270 von 270 Prüfungen bestanden |
| Drupal 11.5.0 mit Toolbar Menu 3.1.0, Toolbar Menu Clean 2.0.0, Toolbar und Admin Toolbar | 270 von 270 bestanden |
| Frische Installation unter 11.5.0 ohne die Dateien von Toolbar Menu und Toolbar Menu Clean | 270 von 270 bestanden |
| Drupal 12.0.0 mit Stark und isolierter Arbeitsnavigation | 270 von 270 bestanden |

Der Drupal-12-Test verwendete den unveränderten Block, Page- und Theme-Hooks,
`BundleResolver`, `GinTheme`, Rechte, Templates und Assets in einem reduzierten
Testmodul. Er deckt die Core-API und das Rendering ab. Eine Installation
des vollständigen Moduls samt Gin und ein Betrieb mit der alten Toolbar
unter Drupal 12 bleiben wegen der oben genannten Pakete offen.

Unter 11.5 liefen mit und ohne Toolbar Menu jeweils 15 Blockausgaben mit
Gin Frontend für Gäste, angemeldete und eingeschränkte Konten, Editor und
Administrator. Bei aktivem Altmodul entfernte der Hook alle sechs tatsächlich
erzeugten Doppelungen. Die Reiter für Verwaltung und Benutzer blieben erhalten.
Abweichende Beschriftungen und Gewichte im Altmodul hatten keinen Einfluss.

Zusätzlich bestanden in beiden Drupal-11.5-Sites je vier Browserdurchläufe
über das echte Anmeldeformular, erneutes Laden, die Menüs im Seitenkopf,
„Mein Konto“ und Abmeldung bis zur erneuten Anzeige des Login-Links.
Die Reihenfolge war normales Konto, Editor, Administrator, normales Konto.

In Chrome 149 waren die Screenshots des geöffneten DDBgo-Menüs für den
Editor bei 1440, 1024 und 390 Pixeln Breite in beiden Varianten bytegleich
zum Ausgangsstand. Der Vergleich verwendete gerendertes Drupal-HTML mit
den Stylesheets und Skripten im Test-Seitenkopf. Tab, Eingabe, Leertaste,
Escape, Fokusrückgabe, ARIA-Zustände, Icons und der Wechsel zwischen mobiler
und großer Ansicht wurden geprüft. Ein manueller Screenreader-Test steht aus.

### Weitere Modultests

- PHP 8.5.12 prüfte die Syntax aller 52 PHP-, Modul- und Installationsdateien
  erfolgreich. Upgrade Status 5.1.0 meldete unter Drupal 11.5.0 für das
  vollständige `ddbgo_gin` mit `php vendor/bin/dr upgrade-status:analyze
  ddbgo_gin --format=codeclimate` keine Befunde (Exitcode 0, `[]`).
- Alle 95 JavaScript-Tests bestanden. Von acht separat in Chrome ausgeführten
  Browserfällen bestanden fünf. Die drei Abweichungen traten auch im
  unveränderten Ausgangsstand auf. Sie betreffen die Tagify-Höhe in
  `form-controls`, den Mauszeiger in `form-help` und die gespeicherte
  Ausgangseinstellung in `tabledrag-focus` mit Core.
- Von 19 bestehenden PHP-Tests bestanden elf. Dieselben acht scheiterten
  auch im Ausgangsstand. `bestand-facets` und `bestand-tags` benötigen einen
  Suchindex bzw. Test-Tags, `breadcrumbs` benötigt die Projektregeln.
  `date-filters`, `exposed-reset` und `views-empty-status` benötigen die
  DDBgo-Views. `paragraph-display` und `status-migration` lesen exportierte
  Anzeige- und Formularkonfiguration. Diese acht Tests auf einer separaten
  DDBgo-Testinstallation mit freigegebener Testkonfiguration und passenden
  Beispieldaten wiederholen.
