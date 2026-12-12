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
  Capability `hbaes_rk_erfassen`)
- `includes/class-hbaes-reisekosten-db.php`: Tabellennamen immer über `Hbaes_Reisekosten_Db::tabelle( 'reisen' )`
  (→ `{prefix}hbaes_rk_reisen`, bis Schema 8 `{prefix}rk_…`, `Installer::tabellen_migrieren()` kopiert die alten Tabellen samt IDs
  und löscht sie erst nach dem Zeilenvergleich). Kopf-Tabelle `hbaes_rk_reisen`, Positionen `hbaes_rk_fahrtkosten`, `hbaes_rk_verpflegung`,
  `hbaes_rk_uebernachtungen`, `hbaes_rk_spesen` und `hbaes_rk_belege` hängen über `reise_id` daran. Alle Summen laufen über `Reisen::KOSTENARTEN`
  (fahrtkosten, verpflegung, uebernachtungen, spesen). Eine neue Kostenart braucht dort einen Eintrag, in `POSITIONEN` (wenn frei erfassbar),
  in `Db::TABELLEN`, eine weitere Unterabfrage in `suchen()`/`export_zeilen()` sowie Abschnitte in Detailseite, PDF und CSV.
  Spesen haben kein Datum (`positionen()` sortiert sie nach `id`), der Beleg ist optional
- `includes/class-hbaes-reisekosten-rollen.php`: Rechtegruppen Nutzer (`hbaes_rk_erfassen`),
  Genehmiger (+`hbaes_rk_genehmigen`), Abrechnung (+`hbaes_rk_erstatten`) und Reisekosten-Admin
  (+`hbaes_rk_verwalten`, bewusst ohne Genehmigen/Erstatten, darf aber alle Reisen außer Entwürfen lesen). WP-Administratoren haben alle Rechte.
  Rechte nur über die `CAP_*`-Konstanten prüfen. Neue Rollen/Caps brauchen eine höhere `SCHEMA_VERSION`,
  sonst werden sie auf bestehenden Installationen nicht angelegt
- `admin/class-hbaes-reisekosten-einstellungen.php`: Settings-API-Seite *Reisekosten → Einstellungen*
  für die Option `hbaes_reisekosten_saetze`. Der Filter `option_page_capability_hbaes_reisekosten_einstellungen`
  ist nötig, weil `options.php` sonst `manage_options` verlangt
- `includes/class-hbaes-reisekosten-status.php`: Workflow `entwurf → eingereicht → genehmigt|abgelehnt`,
  danach `genehmigt → erstattet`. Zurückziehen ist `eingereicht → entwurf` (nur der Ersteller).
  **Jede Statusänderung und jede Bearbeitung muss über `darf_wechseln()` bzw. `darf_bearbeiten()` laufen.**
  Bearbeiten geht nur im Entwurf. Niemand genehmigt, lehnt ab oder erstattet die eigene Reise (Vier-Augen-Prinzip).
  `abgelehnt` ist endgültig. Archivierte Reisen (`archiviert_am` gesetzt) sind komplett schreibgeschützt (`ist_archiviert()`).
  Die Leseregel `darf_ansehen()` gibt es zusätzlich als SQL in `Reisen::sichtbarkeit_sql()` (für Übersicht/Archiv): **beide gemeinsam ändern**
- Pauschalen und km-Sätze (DE) liegen in der Option `hbaes_reisekosten_saetze` (Standardwerte in
  `Installer::standard_saetze()`). Mahlzeitenkürzung in Prozent der 24-Std.-Pauschale
- Belege: Ordner aus der Konstante `HBAES_REISEKOSTEN_BELEGE_DIR` (wp-config.php, gedacht für **außerhalb des Webroots**),
  sonst Fallback `uploads/hbaes-reisekosten-belege/` (dort schützt nur die .htaccess, die unter nginx und auf dem Studio-Server
  nicht wirkt). Backups liegen in `HBAES_REISEKOSTEN_BACKUP_DIR`, sonst **neben** dem Belegordner (`…/hbaes-reisekosten-backup/`).
  Pfade immer über `Installer::belege_verzeichnis()` bzw. `Backup::basis_verzeichnis()` holen. `hbaes_rk_belege.dateipfad` speichert den
  Pfad **relativ** zum Belegordner, deshalb ist ein Umzug ohne DB-Änderung möglich. Lokal zeigt die Konstante auf
  `../haralds-blog-2-private/reisekosten-belege`
- `includes/class-hbaes-reisekosten-speicherort.php`: merkt sich die zuletzt genutzten Ordner in der Option
  `hbaes_reisekosten_speicherorte` und verschiebt bei `admin_init`, bei der Aktivierung und vor dem Uninstall-Backup die Dateien,
  wenn sich ein Ordner geändert hat. Vorhandene Dateien am Ziel werden nie überschrieben: Bei einem Konflikt bleibt der alte
  Ordner bestehen und es gibt einen Fehler im Log. Admin-Hinweis, wenn die Belege im Webroot liegen
- Fahrtkosten-Formular: `admin/js/reisen.js` (ohne Abhängigkeiten, nur auf `toplevel_page_hbaes-reisekosten` geladen). Der Button
  „Betrag berechnen“ nutzt `data-km-satz` an den `<option>`s. Das ist nur eine Vorschau, der Server rechnet beim Speichern selbst
- **Soft-Delete:** Alle Fachtabellen haben `geloescht_am` (das Protokoll nicht). **Jede Leseabfrage braucht `geloescht_am IS NULL`**
  (auch in Unterabfragen für Summen). Löschen setzt nur `geloescht_am`: `Reisen::loeschen()` markiert Reise, Positionen und Belege mit
  **demselben** Zeitpunkt (immer nach jedem früheren Einzel-Löschen), `wiederherstellen()` holt genau diese Zeilen zurück. Ein einzeln
  gelöschter Beleg verliert zusätzlich die Verweise (`beleg_id = NULL`), seine Datei bleibt bis zum endgültigen Löschen liegen.
  `verpflegung_synchronisieren()` belebt einen gelöschten Tag wieder (eindeutiger Schlüssel `reise_id, datum`). Papierkorb unter
  *Reisekosten → Papierkorb* (`admin/class-hbaes-reisekosten-papierkorb.php`, nur `verwalten`). Nach `Reisen::PAPIERKORB_TAGE` (30)
  löscht `Reisen::papierkorb_leeren()` im täglichen Cron endgültig, samt Dateien (`Belege::endgueltig_loeschen()`)
- `includes/class-hbaes-reisekosten-backup.php`: `uninstall.php` sichert zuerst alle `hbaes_rk_`-Tabellen und die
  Sätze nach `uploads/hbaes-reisekosten-backup/<Zeitstempel>/daten.json` und verschiebt den Belegordner nach
  `…/belege/`. **Schlägt das Backup fehl, wird nichts gelöscht.** `aktivieren()` spielt das neueste Backup ein,
  aber nur bei leeren Fachtabellen und leerem Belegordner. Danach heißt das Backup `…-wiederhergestellt`.
  Neue Fachtabellen gehören in `Hbaes_Reisekosten_Db::TABELLEN`, neue Spalten mit Benutzer-IDs in
  `Hbaes_Reisekosten_Db::BENUTZER_SPALTEN`. Beides wird gesichert bzw. beim Restore gegen die Benutzernamen geprüft
  (die Zuordnung ID → Login steht in `daten.json` unter `benutzer`). Abweichungen werden nur als Warnung
  protokolliert, die IDs werden **nicht** umgeschrieben
- `includes/class-hbaes-reisekosten-wartung.php`: WP-Cron `hbaes_reisekosten_wartung` (täglich, wird bei `init`
  eingeplant und beim Deaktivieren entfernt). Ruft `Backup::aufraeumen()` auf (älter als 30 Tage, das neueste
  bleibt, nur Ordner `JJJJMMTT-HHMMSS[-wiederhergestellt]`), `Log::aufraeumen()` (älter als 90 Tage) und
  `Reisen::papierkorb_leeren()`. Alle nehmen zum Testen ein `$jetzt` entgegen
- `includes/class-hbaes-reisekosten-reisen.php`: **einzige Schreibstelle** für Reisen und Positionen (`anlegen`,
  `aktualisieren`, `loeschen`, `wiederherstellen`, `papierkorb_leeren`, `status_wechseln`, `position_speichern`, `position_loeschen`,
  `mahlzeiten_speichern`).
  Jede Methode prüft die Rechte über `Hbaes_Reisekosten_Status`, protokolliert die Änderung (bei Änderungen mit Alt/Neu)
  und liefert bei Fehlern ein `WP_Error`. Verweigerte Zugriffe laufen über `zugriff_verweigert()` (schreibt eine Warnung ins Log).
  Statuswechsel arbeiten mit `WHERE status = <alt>` gegen parallele Änderungen
- Verpflegungstage werden **nicht** frei erfasst: `verpflegung_synchronisieren()` erzeugt sie aus Beginn und Ende
  (`Hbaes_Reisekosten_Berechnung::verpflegungstage()`). Gestellte Mahlzeiten bleiben bei Zeitraumänderungen erhalten.
  Eine Zeitraumänderung wird abgelehnt, wenn Fahrten oder Übernachtungen danach außerhalb lägen
- `includes/class-hbaes-reisekosten-berechnung.php`: DE-Regeln (eintägig über 8 Std., An- und Abreisetag kleine,
  Zwischentage große Pauschale; Kürzung in Prozent der 24-Std.-Pauschale, höchstens bis 0; km-Geld nur für
  `pkw_privat` und `motorrad_privat`). Sätze werden beim Speichern in die Position übernommen. Die Reisedauer wird über `dauer_minuten()`
  (echte Zeitspanne in `wp_timezone()`, Sommerzeit beachtet) berechnet, in `kopf_validieren()` als `hbaes_rk_reisen.dauer_minuten` mitgespeichert
  und über `Reisen::dauer()` gelesen (Fallback: berechnen, wenn 0). `Reisen::dauer_nachtragen()` füllt fehlende Werte beim Schema-Update und
  nach dem Restore. Anzeige über `dauer_text()`.
  Neue Kopffelder (z. B. `mitreisende`) gehören in `Reisen::KOPF_FELDER` und `kopf_validieren()`, damit sie gespeichert und mit Alt/Neu protokolliert werden
- `includes/class-hbaes-reisekosten-belege.php`: Upload über `hochladen()` (prüft `is_uploaded_file`), Ablage über
  `ablegen()`. Geprüft wird der echte Dateityp per `wp_check_filetype_and_ext` (PDF, JPG, PNG, max. 10 MB). Auf der Platte
  liegt die Datei als `<Jahr>/<32 Zufallszeichen>.<ext>`. Ausgeliefert wird nur über `ausliefern()` mit `darf_ansehen()`,
  `pfad()` verhindert Path-Traversal per `realpath`
- `includes/class-hbaes-reisekosten-pdf.php`: PDF-Ausgabe (`ausliefern()` mit `darf_ansehen()`, `erzeugen()` ohne Rechteprüfung).
  Lädt `lib/fpdf` und `lib/fpdi` erst beim Erzeugen (nicht bei jedem Seitenaufruf). Layout, Tabellen, Kopf-/Fußzeile, Wasserzeichen und
  Dateianhänge stehen in `class-hbaes-reisekosten-pdf-dokument.php` (erweitert `\setasign\Fpdi\Fpdi`). **Texte immer über
  `Hbaes_Reisekosten_Pdf_Dokument::kodieren()`** (UTF-8 → Windows-1252 für die Standardschriften). Eigene Methoden dort nicht wie FPDF-Methoden
  nennen: PHP unterscheidet bei Methodennamen nicht zwischen Groß- und Kleinschreibung (`text()` kollidiert mit `FPDF::Text()`).
  Für Seiten ohne Kopf-/Fußzeile `naechste_ohne_rahmen` **vor** `AddPage()` setzen, weil FPDF die Fußzeile erst beim nächsten `AddPage()` zeichnet.
  Das freie FPDI liest keine PDFs mit komprimierter Querverweistabelle (PDF 1.5+) und keine verschlüsselten. Solche Belege werden als Dateianhang
  (`EmbeddedFiles`) eingebettet, und eine Hinweisseite verweist darauf. `lib/` enthält die Bibliotheken unverändert (Versionen in der README), dort nichts anpassen.
  Gerenderte Seiten lassen sich lokal mit Ghostscript prüfen (`C:\Program Files\gs\gs10.03.0\bin\gswin64c.exe -sDEVICE=png16m`)
- `includes/class-hbaes-reisekosten-ereignisse.php`: protokolliert Satzänderungen, Rollenvergabe und -entzug
  (`add_user_role`/`remove_user_role`, **nicht** `set_user_role`, sonst doppelt) und das Löschen von Benutzern mit Reisen
- `admin/class-hbaes-reisekosten-reisen-seite.php`: Seiten (`?page=hbaes-reisekosten&aktion=ansehen|bearbeiten|position`,
  `?page=hbaes-reisekosten-neu`, `-genehmigen` und `-erstatten` mit `&reiter=erledigt|erstattet`) und alle `admin-post.php`-Handler (`hbaes_rk_*`). Die Nonces sind pro Objekt
  (z. B. `hbaes_rk_status_<id>`). Nach dem POST folgt immer ein Redirect, Meldung und Eingaben kommen über das Transient
  `hbaes_rk_meldung_<uid>`. Die Handler enthalten keine Fachlogik, sie rufen nur `Hbaes_Reisekosten_Reisen` bzw. `Hbaes_Reisekosten_Belege` auf.
  Genehmiger und Abrechnung öffnen eine Reise über dieselbe Detailseite (`&von=genehmigen|erstatten` steuert nur den Zurück-Link).
  Welche Buttons erscheinen, entscheidet allein `darf_wechseln()`. Die Listen holen die Daten über `Reisen::nach_status()`, eigene Reisen
  sind dort ausgeschlossen. Die Menüpunkte werden nur bei passender Capability registriert, ohne das Recht gibt WordPress deshalb 404 statt 403 zurück
- `admin/class-hbaes-reisekosten-uebersicht.php`: Seiten *Übersicht* (`hbaes-reisekosten-uebersicht`) und *Archiv* (`hbaes-reisekosten-archiv`) mit den
  GET-Filtern `status`, `jahr` (Reisebeginn), `antragsteller` und `paged`. Daten über `Reisen::suchen()` und `filter_werte()`. Der Menüeintrag
  braucht genau eine Capability, deshalb `menue_capability()` (erste von genehmigen/erstatten/verwalten). Jahresabschluss über `Reisen::archivieren()`
  (Abrechnung oder Admin, nur `ARCHIV_STATUS` = erstattet/abgelehnt mit Reisebeginn im Jahr, kein zukünftiges Jahr), Wieder-Öffnen über `archiv_oeffnen()`
  (nur verwalten). CSV-Export über `admin-post.php?action=hbaes_rk_csv&bereich=uebersicht|archiv` (GET mit Nonce `hbaes_rk_csv`, dieselben Filter,
  Daten blockweise über `Reisen::export_zeilen()`, Freitext immer über `csv_text()` gegen CSV-Injection, jeder Export ins Log). Archivierte Reisen fehlen in `nach_status()` (Arbeitslisten). Gemeinsame Seiten-Hilfen (Meldungen, `geld()`, `zeitraum()` …) stehen im
  Trait `admin/trait-hbaes-reisekosten-seiten-hilfen.php`
- Uninstall bricht ab, wenn noch alte `rk_`-Tabellen mit Daten existieren (fehlgeschlagene Migration, nicht im Backup)
- Testskripte löschen nur die eigenen Testdaten (auch die im Papierkorb, also physisch per `DELETE`) und die während des Tests entstandenen Protokolleinträge (`id > MAX(id)` vom Teststart),
  nie das ganze Protokoll. Das Aufräumen per `register_shutdown_function()` registrieren, damit es auch nach einem Abbruch läuft.
  Nonces für HTTP-Tests hängen am Session-Token: vor `wp_create_nonce()` das `LOGGED_IN_COOKIE` in `$_COOKIE` setzen
- `includes/class-hbaes-reisekosten-log.php`: internes Log in `hbaes_rk_log`, Zeitpunkt in UTC. Schreiben mit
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
- Deutsche Feldnamen (firma, strasse, telefon)
- Tabellenpräfix: `{$wpdb->prefix}hbaes_rk_`
- Soft-Delete über `geloescht_am` (deutscher Feldname statt `deleted_at`) in allen Fachtabellen, nicht im Protokoll
- `$wpdb->prepare()` für alle Queries
- `INT` statt `BIGINT` für Primärschlüssel und alle ID-Spalten, ohne `UNSIGNED` (Access über ODBC sieht `INT UNSIGNED` als `BIGINT`)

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
- Oberfläche per HTTP testen: Auf der Site-URL (`studio wp option get siteurl`) mit `wp_remote_get`/`wp_remote_post`
  aus einem `eval-file`-Skript. Die Auth-Cookies dafür erzeugt man mit `WP_Session_Tokens::create()` und
  `wp_generate_auth_cookie()`, die Nonces liest man aus dem HTML der Formulare. Testdaten mit Präfix (`RKTEST`) anlegen
  und danach wieder entfernen

## Dokumentation
- DB-Schema: @docs/architecture.md
- Roadmap: @docs/roadmap.md
