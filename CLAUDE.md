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
- `includes/class-hbaes-reisekosten-db.php`: Tabellennamen immer über `Hbaes_Reisekosten_Db::tabelle( 'reisen' )`
  (→ `{prefix}rk_reisen`). Kopf-Tabelle `rk_reisen`, Positionen `rk_fahrtkosten`, `rk_verpflegung`,
  `rk_uebernachtungen` und `rk_belege` hängen über `reise_id` daran
- `includes/class-hbaes-reisekosten-rollen.php`: Rechtegruppen Nutzer (`hbaes_rk_erfassen`),
  Genehmiger (+`hbaes_rk_genehmigen`), Abrechnung (+`hbaes_rk_erstatten`) und Reisekosten-Admin
  (+`hbaes_rk_verwalten`, bewusst ohne Genehmigen/Erstatten). WP-Administratoren haben alle Rechte.
  Rechte nur über die `CAP_*`-Konstanten prüfen. Neue Rollen/Caps brauchen eine höhere `SCHEMA_VERSION`,
  sonst werden sie auf bestehenden Installationen nicht angelegt
- `admin/class-hbaes-reisekosten-einstellungen.php`: Settings-API-Seite *Reisekosten → Einstellungen*
  für die Option `hbaes_reisekosten_saetze`. Der Filter `option_page_capability_hbaes_reisekosten_einstellungen`
  ist nötig, weil `options.php` sonst `manage_options` verlangt
- `includes/class-hbaes-reisekosten-status.php`: Workflow `entwurf → eingereicht → genehmigt|abgelehnt`,
  danach `genehmigt → erstattet`. Zurückziehen ist `eingereicht → entwurf` (nur der Ersteller).
  **Jede Statusänderung und jede Bearbeitung muss über `darf_wechseln()` bzw. `darf_bearbeiten()` laufen.**
  Bearbeiten geht nur im Entwurf. Niemand genehmigt die eigene Reise (Vier-Augen-Prinzip).
  `abgelehnt` ist endgültig
- Pauschalen und km-Sätze (DE) liegen in der Option `hbaes_reisekosten_saetze` (Standardwerte in
  `Installer::standard_saetze()`). Mahlzeitenkürzung in Prozent der 24-Std.-Pauschale
- Belege: geschützter Ordner `uploads/hbaes-reisekosten-belege/` (.htaccess-Sperre). `rk_belege.dateipfad`
  speichert den Pfad **relativ** zu diesem Ordner. Auslieferung nur über das Plugin mit Rechteprüfung
- `includes/class-hbaes-reisekosten-backup.php`: `uninstall.php` sichert zuerst alle `rk_`-Tabellen und die
  Sätze nach `uploads/hbaes-reisekosten-backup/<Zeitstempel>/daten.json` und verschiebt den Belegordner nach
  `…/belege/`. **Schlägt das Backup fehl, wird nichts gelöscht.** `aktivieren()` spielt das neueste Backup ein,
  aber nur bei leeren Fachtabellen und leerem Belegordner. Danach heißt das Backup `…-wiederhergestellt`.
  Neue Fachtabellen gehören in `Hbaes_Reisekosten_Db::TABELLEN`, neue Spalten mit Benutzer-IDs in
  `Hbaes_Reisekosten_Db::BENUTZER_SPALTEN`. Beides wird gesichert bzw. beim Restore gegen die Benutzernamen geprüft
  (die Zuordnung ID → Login steht in `daten.json` unter `benutzer`). Abweichungen werden nur als Warnung
  protokolliert, die IDs werden **nicht** umgeschrieben
- WP-Cron `hbaes_reisekosten_backups_aufraeumen` (täglich, wird bei `init` eingeplant und beim Deaktivieren
  entfernt) löscht Backups, die älter als 30 Tage sind. Das neueste bleibt immer erhalten. Nur Ordner nach dem
  Muster `JJJJMMTT-HHMMSS[-wiederhergestellt]` werden angefasst. Testen mit `Hbaes_Reisekosten_Backup::aufraeumen( $jetzt )`
- `includes/class-hbaes-reisekosten-log.php`: internes Log in `rk_log`, Zeitpunkt in UTC. Schreiben mit
  `Hbaes_Reisekosten_Log::info()`, `warnung()` und `fehler()`. Das Log zählt nicht als Fachtabelle (`TABELLE_LOG`), wird aber
  gesichert. Anzeige unter *Reisekosten → Protokoll* (`admin/class-hbaes-reisekosten-protokoll.php`). Gab es beim
  Restore Warnungen, setzt das die Option `hbaes_reisekosten_restore_warnungen` und blendet einen Admin-Hinweis ein
- Uninstall lokal testen **nur mit** `studio wp plugin uninstall hbaes-reisekostenabrechnung --skip-delete`,
  sonst löscht WP-CLI den Plugin-Ordner samt `.git`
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
