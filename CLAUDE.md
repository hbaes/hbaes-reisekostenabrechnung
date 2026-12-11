# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Kontext

Eigenes Plugin „Reisekostenabrechnung“ innerhalb der WordPress-Studio-Seite „Blog Harald“.
Allgemeine Studio-/WP-CLI-Regeln stehen in der Root-`CLAUDE.md` → `AGENTS.md` → `STUDIO.md`.

## Architektur

- `hbaes-reisekostenabrechnung.php`: Header, Konstanten `HBAES_REISEKOSTEN_*` (VERSION, FILE, DIR, URL),
  Aktivierungs-/Deaktivierungs-Hooks, startet `Hbaes_Reisekosten_Plugin::instanz()->starten()`
- `includes/class-hbaes-reisekosten-plugin.php`: Singleton, registriert alle Hooks. Admin-Code wird
  nur bei `is_admin()` geladen
- `includes/class-hbaes-reisekosten-installer.php`: Schema über `dbDelta()`. `SCHEMA_VERSION` wird mit
  der Option `hbaes_reisekosten_schema_version` verglichen und bei `plugins_loaded` nachgezogen,
  weil der Aktivierungs-Hook bei Updates nicht läuft. **Bei jeder Schemaänderung `SCHEMA_VERSION` erhöhen**,
  neue Tabellen in `tabellen_sql()` eintragen und in `uninstall.php` wieder entfernen
- `admin/class-hbaes-reisekosten-admin.php`: Menü „Reisekosten“ (Slug `hbaes-reisekosten`,
  Capability derzeit `manage_options`)
- Methodennamen auf Deutsch (`aktivieren`, `schema_pruefen`, `menue_anlegen` …)

## Versionierung

Dieses Plugin hat ein **eigenes Git-Repository** (dieses Verzeichnis, Branch `main`).
Es liegt in einem Ordner, den das übergeordnete Site-Repo (`../../..`) über
`/wp-content/plugins/*` ignoriert. Deshalb **keine** `.gitignore`-Ausnahme im Site-Repo
anlegen, sonst entsteht ein verschachteltes Repo bzw. ein Submodul-Konflikt.
Git-Befehle immer in diesem Verzeichnis ausführen.

## Konventionen (wie bei den anderen eigenen Plugins, z. B. `nextgen-sqlite-compat`)

- Hauptdatei `hbaes-reisekostenabrechnung.php` mit deutschem Plugin-Header,
  `Requires PHP: 8.2`, `License: GPL-2.0-or-later`, `Text Domain: hbaes-reisekostenabrechnung`
- `ABSPATH`-Guard am Dateianfang, deutsche Kommentare/DocBlocks
- Funktionen/Klassen mit Plugin-Präfix (`hbaes_reisekosten_…` bzw. `Hbaes_Reisekosten_…`)

## Datenbank: lokal SQLite, live MariaDB

Eigene Tabellen (deutsche Spaltennamen) müssen auf **beiden** Engines laufen:

- Tabellen per `dbDelta()` im Aktivierungs-Hook anlegen; Präfix über `$wpdb->prefix`
- Nur portables SQL: kein `FULLTEXT`, keine Benutzervariablen (`@x := …`), kein `FIND_IN_SET`,
  keine Stored Procedures – diese Probleme mussten bereits für NextGEN/EasyFonts per
  Compat-Plugin umgangen werden
- Beträge als `DECIMAL`, nicht `FLOAT`

## Befehle

```bash
studio wp plugin activate hbaes-reisekostenabrechnung
studio wp plugin deactivate hbaes-reisekostenabrechnung && studio wp plugin activate hbaes-reisekostenabrechnung  # Aktivierungs-Hook / dbDelta erneut ausführen
studio wp db query "SHOW TABLES LIKE '%reisekosten%';"                                        # Eigene Tabellen prüfen (läuft über die MySQL-Emulation)
studio wp eval-file <pfad\zu\skript.php>                                                    # PHP im WP-Kontext testen
```

- `studio` ist nur in **PowerShell** verfügbar, nicht in Git Bash. Ein eigenständiges `php` gibt es nicht im PATH.
- `studio wp eval '…'` scheitert in PowerShell an der Weitergabe der Anführungszeichen, deshalb für
  Tests lieber ein Skript schreiben und `studio wp eval-file` nutzen. Die Ausgabe
  „Parameterformat falsch - 65001“ kommt vom `chcp` im Studio-Wrapper und ist harmlos.
- Es gibt (noch) keine Build-, Lint- oder Test-Konfiguration.
