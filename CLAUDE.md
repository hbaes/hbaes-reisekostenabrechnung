# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Kontext

Eigenes Plugin „Reisekostenabrechnung“ innerhalb der WordPress-Studio-Seite „Blog Harald“.
Allgemeine Studio-/WP-CLI-Regeln stehen in der Root-`CLAUDE.md` → `AGENTS.md` → `STUDIO.md`.

> Stand bei Erstellung: Das Plugin-Verzeichnis war noch leer. Architektur-Abschnitt ergänzen,
> sobald Code existiert (oder `/init` erneut ausführen).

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
php -l hbaes-reisekostenabrechnung.php                                                       # Syntax-Check
```

Es gibt (noch) keine Build-, Lint- oder Test-Konfiguration.
