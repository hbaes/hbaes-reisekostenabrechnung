# Architektur

Technische Übersicht über das Plugin „Reisekostenabrechnung“ mit dem vollständigen Datenbankschema.
Stand: Version 3.0.2, Schema-Version 14.

## Inhalt

1. [Überblick](#überblick)
2. [Schichten und Klassen](#schichten-und-klassen)
3. [Datenbank](#datenbank)
   - [Grundsätze](#grundsätze)
   - [Beziehungen (ER-Diagramm)](#beziehungen-er-diagramm)
   - [hbaes_rk_mandanten](#hbaes_rk_mandanten)
   - [hbaes_rk_reisen](#hbaes_rk_reisen)
   - [hbaes_rk_fahrtkosten](#hbaes_rk_fahrtkosten)
   - [hbaes_rk_verpflegung](#hbaes_rk_verpflegung)
   - [hbaes_rk_uebernachtungen](#hbaes_rk_uebernachtungen)
   - [hbaes_rk_spesen](#hbaes_rk_spesen)
   - [hbaes_rk_belege](#hbaes_rk_belege)
   - [hbaes_rk_log](#hbaes_rk_log)
   - [Wertelisten](#wertelisten)
   - [Optionen und Transients](#optionen-und-transients)
   - [Schema-Versionen](#schema-versionen)
   - [Papierkorb](#papierkorb)
4. [Workflow und Rechte](#workflow-und-rechte)
5. [Dateien außerhalb der Datenbank](#dateien-außerhalb-der-datenbank)
6. [Typische Abfragen](#typische-abfragen)

## Überblick

Das Plugin läuft komplett im WordPress-Backend. Reisen werden von Nutzern erfasst, von Genehmigern genehmigt oder
abgelehnt, von der Abrechnung als erstattet markiert und am Jahresende archiviert. Alle Daten liegen in eigenen Tabellen
mit dem Präfix `{wp_prefix}hbaes_rk_`, die Belegdateien in einem Ordner, der möglichst außerhalb des Webroots liegt.

```
Browser ──► admin.php / admin-post.php
              │
              ▼
        Controller (src/Admin/)        Seiten aufbereiten, Formulare entgegennehmen, Redirects
        Vorlagen (templates/admin/)    nur HTML-Ausgabe
              │
              ▼
        Dienste (src/Reisen, Belege,   Rechte, Validierung, Berechnung, Protokoll
                 Pdf, Rechte)
              │
              ▼
        Infrastruktur (src/Infrastruktur)  $wpdb ──► MariaDB (live) / SQLite (lokal, WordPress Studio)
```

Alle Klassen liegen im Namespace `Hbaes\Reisekosten\` unter `src/` (PSR-4, Composer-Autoloader). Sie sind Instanzen mit
Konstruktor-Injektion; der `Container` erzeugt sie per Autowiring (eine geteilte Instanz je Klasse). `Plugin` ist der einzige
Singleton und der Einstieg: `Plugin::instanz()->holen( Klasse::class )`.

## Schichten und Klassen

| Bereich | Klasse | Aufgabe |
|---|---|---|
| Einstieg | `hbaes-reisekostenabrechnung.php` | Konstanten, Autoloader, Aktivierung/Deaktivierung, Start des Plugins |
| | `Plugin` | Singleton, baut den Container, registriert alle Hooks, Admin-Code nur bei `is_admin()` |
| | `Container` | Autowiring per Reflection, Fabrik für `wpdb`, erkennt zyklische Abhängigkeiten |
| Infrastruktur | `Infrastruktur\Datenbank` | `$wpdb`, Tabellennamen (`tabelle()`), Liste der Fach- und Benutzer-ID-Spalten |
| | `Infrastruktur\Log` | internes Protokoll (`hbaes_rk_log`) |
| | `Infrastruktur\Pfade` | Beleg- und Backup-Ordner, Schutzdateien, Prüfung auf Webroot |
| | `Infrastruktur\Ereignisse` | protokolliert WordPress-Ereignisse (Rollen, Benutzer löschen, Sätze) |
| Mandanten | `Mandanten\MandantRepository` | Mandanten lesen und speichern, Standard-Mandant |
| | `Mandanten\Kontext` | aktiver Mandant je Benutzer, Rechte des aktiven Mandanten (`user_has_cap`) |
| | `Mandanten\Anzeige` | Umschalter, Überschriften mit Mandantenname |
| | `Mandanten\MandantService` | Mandanten anlegen, umbenennen, löschen, Rollen zuordnen, aus Quellen übernehmen, Rollen-Mapping, Backup/Restore |
| | `Mandanten\Zuordnungen` | Herkunft und Rollen-Mapping je Mandant (Option), Rollen-Abgleich |
| | `Mandanten\Quellen\Quellen` | Verzeichnis der Quellen (`RollenQuelle` für Azure-Gruppen und WordPress-Rollen, `TaxonomieQuelle`, `ListenQuelle`, Filter) |
| Rechte | `Rechte\Rollen` | Rollen und Capabilities (global und je Mandant) |
| | `Integration\Members` | Rechte- und Rollengruppe „Reisekosten“ im Rollen-Editor des Pflicht-Plugins Members |
| | `Rechte\Berechtigungen` | Lese-/Schreib-/Workflow-Rechte, Vier-Augen-Prinzip, Sichtbarkeit als SQL |
| Reisen | `Reisen\Status` | Status-Konstanten, Übergänge, Bearbeitungssperre (reine Regeln) |
| | `Reisen\Saetze` | Pauschalen und km-Sätze (Option, Standardwerte) |
| | `Reisen\Benachrichtigungen` | E-Mails bei Statuswechseln an die nächste Stufe (Action `hbaes_reisekosten_status_geaendert`) |
| | `Reisen\Spesenarten` | vordefinierte Spesenarten mit Einzelpreis (Option), Anzeigetext einer Spese |
| | `Reisen\Berechnung` | Verpflegungspauschalen, Kürzungen, km-Geld, Reisedauer |
| | `Reisen\ReiseRepository` | Lesen: Reisen, Positionen, Suche, Summen, CSV-Zeilen |
| | `Reisen\Validierung` | Prüfung und Normalisierung der Eingaben |
| | `Reisen\ReiseService` | Schreiben: Reise anlegen, ändern, löschen, Statuswechsel, Verpflegungstage |
| | `Reisen\PositionService` | Schreiben: Fahrten, Übernachtungen, Spesen, gestellte Mahlzeiten |
| | `Reisen\Kennzahlen` | Lesen: Kacheln, Erstattungen je Monat und Kostenart, letzte Statuswechsel für das Dashboard (nach Sichtbarkeit) |
| | `Reisen\Archiv` | Jahresabschluss, Archivjahr öffnen |
| | `Reisen\Papierkorb` | gelöschte Reisen auflisten, wiederherstellen, nach der Frist endgültig löschen |
| | `Reisen\Fehler` | einheitliche `WP_Error`, verweigerte Zugriffe ins Protokoll |
| Belege | `Belege\BelegRepository` | Lesen der Belege |
| | `Belege\BelegService` | Upload, Ablage, Löschen von Belegdateien |
| | `Belege\BelegDownload` | Auslieferung mit Rechteprüfung |
| PDF | `Pdf\PdfExport` | Auslieferung mit Rechteprüfung, Dateiname |
| | `Pdf\PdfErzeuger` | Aufbau des Dokuments (Kopf, Positionen, Summen, Verlauf, Belegliste) |
| | `Pdf\PdfAnlagen` | Belege als Bild, als übernommene PDF-Seiten oder als Dateianhang |
| | `Pdf\PdfDokument` | Layout auf Basis des präfixierten FPDI (`vendor-prefixed/`) |
| Installation | `Installation\Installer` | Aktivierung/Deaktivierung |
| | `Installation\Schema` | Schema per `dbDelta()`, Schema-Versionierung, Sperre |
| | `Installation\Migration` | Übernahme der alten Tabellen `{prefix}rk_…` |
| | `Installation\Backup` | Backup vor dem Uninstall, Wiederherstellung bei der Aktivierung |
| | `Installation\Deinstallation` | Uninstall: Backup, danach Tabellen, Optionen, Rollen entfernen |
| | `Installation\Speicherort` | verschiebt Beleg-/Backup-Ordner bei geänderten Pfaden |
| | `Installation\Wartung` | täglicher Cron: alte Backups, Protokolleinträge, Papierkorb und Rollen-Abgleich |
| Oberfläche | `Admin\Admin` | Menü „Reisekosten“ |
| | `Admin\ReisenSeite` | Dashboard, Meine Reisen, Neue Reise, Detail, Positionen, Zu genehmigen, Zu erstatten |
| | `Admin\ReisenAktionen` | alle `admin-post.php`-Handler für Reisen, Positionen, Belege und PDF |
| | `Admin\Uebersicht` | Übersicht, Archiv, Jahresabschluss, CSV-Export |
| | `Admin\Einstellungen` | Pauschalen und km-Sätze |
| | `Admin\Protokoll` | Anzeige des Protokolls |
| | `Admin\MandantenSeite` | Mandanten verwalten, Benutzer zuordnen, Backups je Mandant |
| | `Admin\PapierkorbSeite` | gelöschte Reisen ansehen und wiederherstellen |
| | `Admin\UeberSeite` | Seite „Über“: Leistungsübersicht, Ablauf, Rollen, eigene Rechte, Neuerungen aus der README |
| | Trait `Admin\SeitenHilfen` | Meldungen, Weiterleitung, Geld-/Datumsformat, Einträge je Seite |
| | `Admin\Seitenweise` | Einträge je Seite (Ansicht anpassen, User-Meta), Texte der Seitennavigation |
| | Trait `Admin\Vorlagen` | bindet `templates/admin/<seite>/<methode>.php` im Kontext der Seite ein |
| Oberfläche | `Admin\App` | neue Oberfläche (ab 3.0.0): entscheidet, ob die React-App die Seiten des Arbeitsbereichs ersetzt, Umschalten auf die klassische Ansicht, bindet `admin/js/app/app.js` ein |
| REST | `Rest\AppApi` | Lesen und Kopfdaten für die neue Oberfläche: Kontext, Listen, Detail, Dashboard, Jahresabschluss (ruft nur Repository und Dienste auf) |
| REST | `Rest\RestApi` | REST-API `hbaes-reisekosten/v1` für die Detailseite ohne Neuladen (ruft nur die Dienste auf), bindet `admin/js/ohne-neuladen.js` ein |
| Frontend | `Frontend\Bloecke` | Blöcke „Erfassung“, „Meine Reisen“, „Genehmigung“, „Abrechnung“, „Übersicht“, „Archiv“ und „Dashboard“: Registrierung, Rechteprüfung, Ausgabe über `ReisenSeite::frontend_ausgeben()`, kein Cache |

Regeln:

- Reisen und Positionen werden nur über `ReiseService`, `PositionService`, `Archiv` und `Papierkorb` geändert. Dort werden die
  Rechte über `Berechtigungen` geprüft, die Eingaben über `Validierung` geprüft und die Änderung protokolliert.
- Admin-Handler (`admin-post.php`) enthalten keine Fachlogik: Nonce prüfen → Dienst aufrufen → Meldung merken → Redirect.
- Vorlagen enthalten nur Ausgabe. Daten bereitet die Controller-Methode auf und übergibt sie per `get_defined_vars()`.

## Datenbank

### Grundsätze

- **Engines:** live MariaDB, lokal SQLite (über die MySQL-Emulation von WordPress Studio). Deshalb nur portables SQL:
  keine `FULLTEXT`-Indizes, keine Benutzervariablen, kein `FIND_IN_SET`, keine Stored Procedures, Jahresfilter als
  Datumsbereich statt `YEAR()`.
- **Anlegen/Ändern:** ausschließlich per `dbDelta()` in `Schema::tabellen_sql()`. Bei jeder Schemaänderung wird
  `Schema::SCHEMA_VERSION` erhöht; `schema_pruefen()` zieht das Schema bei `plugins_loaded` nach.
- **Tabellennamen:** immer über `Datenbank::tabelle( 'reisen' )` → `{prefix}hbaes_rk_reisen`. Bis Schema 8 hießen
  die Tabellen `{prefix}rk_…`; `Migration::tabellen_migrieren()` kopiert sie beim Update samt IDs und löscht sie erst nach
  einem Zeilenvergleich. Eine Sperre (Option `hbaes_reisekosten_schema_sperre`) verhindert parallele Aktualisierungen.
- **IDs:** Primärschlüssel und alle ID-Spalten als vorzeichenbehaftetes `int(11)`, nirgends `UNSIGNED` (Access über ODBC
  sieht `INT UNSIGNED` als `BIGINT`). WordPress selbst speichert `wp_users.ID` als `bigint`, die Werte passen aber in `INT`.
- **Soft-Delete:** Alle Fachtabellen haben `geloescht_am datetime NULL` (das Protokoll nicht). Jede Leseabfrage filtert
  `geloescht_am IS NULL`. Siehe [Papierkorb](#papierkorb).
- **Beträge:** `DECIMAL(10,2)`, nie `FLOAT`.
- **Zeichensatz:** `$wpdb->get_charset_collate()` (in der Regel `utf8mb4`).
- **Fremdschlüssel:** Es gibt **keine** physischen Foreign Keys (dbDelta und SQLite unterstützen sie nicht zuverlässig).
  Die Beziehungen sind logisch und werden im Code durchgesetzt, z. B. markiert `ReiseService::loeschen()` auch alle Positionen und
  Belege der Reise als gelöscht, und ein einzeln gelöschter Beleg setzt `beleg_id` in allen Positionen auf `NULL`.
- **Zeitstempel:** Fachdaten in **lokaler Zeit** der WordPress-Zeitzone (`current_time( 'mysql' )`), das Protokoll in
  **UTC** (`current_time( 'mysql', true )`).
- **Abfragen:** immer mit `$wpdb->prepare()`, Tabellennamen über den Platzhalter `%i`.

### Beziehungen (ER-Diagramm)

```mermaid
erDiagram
    hbaes_rk_mandanten ||--o{ hbaes_rk_reisen : mandant_id
    hbaes_rk_mandanten |o--o{ hbaes_rk_log : "mandant_id (0 = übergreifend)"
    wp_users ||--o{ hbaes_rk_reisen : "benutzer_id (Antragsteller)"
    wp_users ||--o{ hbaes_rk_reisen : "entschieden_von / erstattet_von / archiviert_von / geloescht_von"
    hbaes_rk_reisen ||--o{ hbaes_rk_fahrtkosten : reise_id
    hbaes_rk_reisen ||--o{ hbaes_rk_verpflegung : reise_id
    hbaes_rk_reisen ||--o{ hbaes_rk_uebernachtungen : reise_id
    hbaes_rk_reisen ||--o{ hbaes_rk_spesen : reise_id
    hbaes_rk_reisen ||--o{ hbaes_rk_belege : reise_id
    wp_users ||--o{ hbaes_rk_belege : "benutzer_id (hochgeladen von)"
    hbaes_rk_belege |o--o{ hbaes_rk_fahrtkosten : beleg_id
    hbaes_rk_belege |o--o{ hbaes_rk_uebernachtungen : beleg_id
    hbaes_rk_belege |o--o{ hbaes_rk_spesen : beleg_id
    wp_users ||--o{ hbaes_rk_log : "benutzer_id (0 = System)"
```

Die Kostenarten `fahrtkosten`, `verpflegung`, `uebernachtungen` und `spesen` haben alle eine Spalte `betrag`.
Die Summe einer Reise ist die Summe dieser vier Tabellen (`ReiseRepository::KOSTENARTEN`).

### hbaes_rk_mandanten

Mandanten (ab Schema 14). Der Standard-Mandant hat die ID 1 und kann nur umbenannt, nicht gelöscht werden.

| Spalte | Typ | Null | Standard | Bedeutung |
|---|---|---|---|---|
| `id` | `int(11)` | nein | AUTO_INCREMENT | Mandanten-Nr., Teil der Rechte- und Rollenkennungen (`hbaes_rk_m<id>_…`) |
| `name` | `varchar(100)` | nein | `''` | Anzeigename, eindeutig unter den aktiven Mandanten |
| `erstellt_am` | `datetime` | nein | – | Anlage |
| `geaendert_am` | `datetime` | nein | – | letzte Änderung |
| `geloescht_am` | `datetime` | ja | NULL | Gesetzt = gelöscht (nur ohne Reisen möglich) |

Indizes: `PRIMARY (id)`, `geloescht_am (geloescht_am)`.

### hbaes_rk_reisen

Kopfdaten einer Reise und ihr Workflow-Zustand.

| Spalte | Typ | Null | Standard | Bedeutung |
|---|---|---|---|---|
| `id` | `int(11)` | nein | AUTO_INCREMENT | Reise-Nr. (Primärschlüssel) |
| `mandant_id` | `int(11)` | nein | `1` | → `hbaes_rk_mandanten.id` (ab Schema 14) |
| `benutzer_id` | `int(11)` | nein | – | Antragsteller → `wp_users.ID` |
| `zweck` | `varchar(255)` | nein | `''` | Reisezweck, z. B. Wettkampf, Lehrgang, Tagung (Pflicht) |
| `reiseziel` | `varchar(255)` | nein | `''` | Reiseziel (Pflicht) |
| `mitreisende` | `varchar(255)` | nein | `''` | Mitreisende als Freitext, mehrere durch Komma (optional) |
| `beginn` | `datetime` | nein | – | Abfahrt (lokale Zeit) |
| `ende` | `datetime` | nein | – | Rückkehr (lokale Zeit), muss nach `beginn` liegen, höchstens 90 Tage |
| `dauer_minuten` | `int(11)` | nein | `0` | Dauer `beginn`→`ende` in Minuten (echte Zeitspanne, Sommerzeit beachtet) |
| `status` | `varchar(20)` | nein | `'entwurf'` | Workflow-Status, siehe [Wertelisten](#wertelisten) |
| `bemerkung` | `text` | ja | NULL | Freitext |
| `eingereicht_am` | `datetime` | ja | NULL | Zeitpunkt des Einreichens (beim Zurückziehen wieder `NULL`) |
| `entschieden_von` | `int(11)` | ja | NULL | Genehmiger → `wp_users.ID` |
| `entschieden_am` | `datetime` | ja | NULL | Zeitpunkt von Genehmigung/Ablehnung |
| `ablehnungsgrund` | `text` | ja | NULL | Pflicht bei Ablehnung |
| `erstattet_von` | `int(11)` | ja | NULL | Abrechnung → `wp_users.ID` |
| `erstattet_am` | `datetime` | ja | NULL | Zeitpunkt der Erstattung |
| `erstattet_auf` | `varchar(20)` | ja | NULL | Zahlungsweg, Pflicht beim Erstatten, siehe [Wertelisten](#wertelisten) (NULL bei Erstattungen vor 0.12.0) |
| `erstattung_bemerkung` | `varchar(255)` | ja | NULL | z. B. Buchungsreferenz; Pflicht bei `sonstiges` |
| `archiviert_von` | `int(11)` | ja | NULL | Auslöser des Jahresabschlusses → `wp_users.ID` |
| `archiviert_am` | `datetime` | ja | NULL | Gesetzt = archiviert (schreibgeschützt) |
| `erstellt_am` | `datetime` | nein | – | Anlage |
| `geaendert_am` | `datetime` | nein | – | letzte Änderung an Reise oder Position |
| `geloescht_von` | `int(11)` | ja | NULL | wer die Reise gelöscht hat → `wp_users.ID` |
| `geloescht_am` | `datetime` | ja | NULL | Gesetzt = im Papierkorb |

Indizes:

| Name | Spalten | Zweck |
|---|---|---|
| `PRIMARY` | `id` | |
| `benutzer_id` | `benutzer_id` | „Meine Reisen“, Filter Antragsteller |
| `status` | `status` | Arbeitslisten, Sichtbarkeit |
| `mandant_id` | `mandant_id` | Trennung der Mandanten |
| `beginn` | `beginn` | Jahresfilter, Sortierung, Jahresabschluss |
| `archiviert_am` | `archiviert_am` | Trennung Übersicht/Archiv |
| `geloescht_am` | `geloescht_am` | Papierkorb |

Hinweise:

- `dauer_minuten` wird in `kopf_validieren()` berechnet und beim Anlegen sowie bei jeder Änderung von Beginn/Ende
  gespeichert. `ReiseRepository::dauer_nachtragen()` füllt fehlende Werte (Schema-Update, Wiederherstellung älterer Backups).
- Statuswechsel laufen mit `WHERE status = <alter Status>` (Schutz vor parallelen Änderungen).
- Bearbeiten ist nur im Status `entwurf` und ohne `archiviert_am` möglich.

### hbaes_rk_fahrtkosten

Fahrten einer Reise.

| Spalte | Typ | Null | Standard | Bedeutung |
|---|---|---|---|---|
| `id` | `int(11)` | nein | AUTO_INCREMENT | Primärschlüssel |
| `reise_id` | `int(11)` | nein | – | → `hbaes_rk_reisen.id` |
| `datum` | `date` | nein | – | Tag der Fahrt, innerhalb des Reisezeitraums |
| `verkehrsmittel` | `varchar(20)` | nein | `'pkw_privat'` | siehe [Wertelisten](#wertelisten) |
| `strecke` | `varchar(255)` | nein | `''` | z. B. „Linz – München“ (Pflicht) |
| `kilometer` | `decimal(8,1)` | ja | NULL | nur bei Privatfahrzeug |
| `km_satz` | `decimal(5,2)` | ja | NULL | €/km zum Zeitpunkt des Speicherns (nur Privatfahrzeug) |
| `betrag` | `decimal(10,2)` | nein | `0.00` | Privatfahrzeug: `kilometer × km_satz` (serverseitig berechnet), sonst laut Beleg |
| `beleg_id` | `int(11)` | ja | NULL | → `hbaes_rk_belege.id` (optional) |
| `geloescht_am` | `datetime` | ja | NULL | Gesetzt = gelöscht (Papierkorb) |

Indizes: `PRIMARY (id)`, `reise_id (reise_id)`, `geloescht_am (geloescht_am)`.

### hbaes_rk_verpflegung

Verpflegungsmehraufwand je Kalendertag. Wird **nicht frei erfasst**, sondern von `verpflegung_synchronisieren()` aus
Beginn und Ende erzeugt. Erfasst werden nur die gestellten Mahlzeiten.

| Spalte | Typ | Null | Standard | Bedeutung |
|---|---|---|---|---|
| `id` | `int(11)` | nein | AUTO_INCREMENT | Primärschlüssel |
| `reise_id` | `int(11)` | nein | – | → `hbaes_rk_reisen.id` |
| `datum` | `date` | nein | – | Kalendertag |
| `tagesart` | `varchar(20)` | nein | `'voller_tag'` | siehe [Wertelisten](#wertelisten) |
| `fruehstueck` | `tinyint(1)` | nein | `0` | Frühstück gestellt |
| `mittagessen` | `tinyint(1)` | nein | `0` | Mittagessen gestellt |
| `abendessen` | `tinyint(1)` | nein | `0` | Abendessen gestellt |
| `pauschale` | `decimal(10,2)` | nein | `0.00` | Pauschale des Tages (Satz zum Zeitpunkt der Erzeugung) |
| `kuerzung` | `decimal(10,2)` | nein | `0.00` | Kürzung für gestellte Mahlzeiten (je Mahlzeit Prozent der 24-Std.-Pauschale oder fester Betrag, siehe Einstellungen) |
| `betrag` | `decimal(10,2)` | nein | `0.00` | `max(0, pauschale − kuerzung)` |
| `geloescht_am` | `datetime` | ja | NULL | Gesetzt = gelöscht (Papierkorb) |

Indizes: `PRIMARY (id)`, `UNIQUE reise_datum (reise_id, datum)`, `geloescht_am (geloescht_am)`.

Regeln: eintägig über 8 Std. kleine Pauschale (sonst 0), An- und Abreisetag kleine Pauschale, Zwischentage volle Pauschale.
Bei Zeitraumänderungen bleiben die markierten Mahlzeiten weiterhin enthaltener Tage erhalten.

### hbaes_rk_uebernachtungen

| Spalte | Typ | Null | Standard | Bedeutung |
|---|---|---|---|---|
| `id` | `int(11)` | nein | AUTO_INCREMENT | Primärschlüssel |
| `reise_id` | `int(11)` | nein | – | → `hbaes_rk_reisen.id` |
| `datum` | `date` | nein | – | Anreisedatum, innerhalb des Reisezeitraums |
| `naechte` | `smallint(6)` | nein | `1` | Anzahl Nächte; Abreise darf nicht nach Reiseende liegen |
| `unterkunft` | `varchar(255)` | nein | `''` | Name der Unterkunft (Pflicht) |
| `betrag` | `decimal(10,2)` | nein | `0.00` | Betrag laut Rechnung |
| `fruehstueck_inklusive` | `tinyint(1)` | nein | `0` | Frühstück im Preis (Hinweis, Kürzung erfolgt in `hbaes_rk_verpflegung`) |
| `beleg_id` | `int(11)` | ja | NULL | → `hbaes_rk_belege.id` (optional) |
| `geloescht_am` | `datetime` | ja | NULL | Gesetzt = gelöscht (Papierkorb) |

Indizes: `PRIMARY (id)`, `reise_id (reise_id)`, `geloescht_am (geloescht_am)`.

### hbaes_rk_spesen

Sonstige Kosten, z. B. Startgeld oder Druckkosten. Datum Pflicht (ab Schema 12), Beleg optional. Eine vordefinierte
Spesenart (Option `hbaes_reisekosten_spesenarten`) füllt `menge` und `einzelpreis`, „Sonstige“ lässt beide NULL.

| Spalte | Typ | Null | Standard | Bedeutung |
|---|---|---|---|---|
| `id` | `int(11)` | nein | AUTO_INCREMENT | Primärschlüssel (Reihenfolge bei gleichem Datum) |
| `reise_id` | `int(11)` | nein | – | → `hbaes_rk_reisen.id` |
| `datum` | `date` | ja | NULL | Tag der Ausgabe, innerhalb des Reisezeitraums, wenn `spesen_nur_im_reisezeitraum` an ist (Pflicht bei neuen/geänderten Spesen; NULL nur bei Spesen vor Schema 12) |
| `spesenart` | `varchar(255)` | nein | `''` | Name der vordefinierten Art oder Freitext bei „Sonstige“, z. B. „Startgeld“ (Pflicht) |
| `menge` | `decimal(10,2)` | ja | NULL | Menge bei vordefinierter Spesenart (ab Schema 13), sonst NULL |
| `einzelpreis` | `decimal(10,2)` | ja | NULL | Einzelpreis zum Zeitpunkt des Speicherns (ab Schema 13), sonst NULL |
| `betrag` | `decimal(10,2)` | nein | `0.00` | größer als 0 |
| `beleg_id` | `int(11)` | ja | NULL | → `hbaes_rk_belege.id` (optional) |
| `geloescht_am` | `datetime` | ja | NULL | Gesetzt = gelöscht (Papierkorb) |

Indizes: `PRIMARY (id)`, `reise_id (reise_id)`, `geloescht_am (geloescht_am)`.

Sortierung nach `datum, id` (Spesen ohne Datum zuerst). Bei bestehenden Installationen hängt `dbDelta()` die Spalte `datum`
hinten an. Eine Zeitraumänderung der Reise wird abgelehnt, wenn Spesen danach außerhalb lägen (nur bei aktiver
Einstellung `spesen_nur_im_reisezeitraum`).

### hbaes_rk_belege

Metadaten der hochgeladenen Belegdateien. Die Dateien selbst liegen im Belegordner (siehe
[Dateien außerhalb der Datenbank](#dateien-außerhalb-der-datenbank)).

| Spalte | Typ | Null | Standard | Bedeutung |
|---|---|---|---|---|
| `id` | `int(11)` | nein | AUTO_INCREMENT | Primärschlüssel (Belegnummer im PDF: B1, B2 … in Reihenfolge) |
| `reise_id` | `int(11)` | nein | – | → `hbaes_rk_reisen.id` |
| `benutzer_id` | `int(11)` | nein | – | hochgeladen von → `wp_users.ID` |
| `dateiname_original` | `varchar(255)` | nein | `''` | ursprünglicher Dateiname (nur Anzeige) |
| `dateipfad` | `varchar(255)` | nein | `''` | Pfad **relativ** zum Belegordner: `<Jahr>/<32 Zufallszeichen>.<ext>` |
| `mime_typ` | `varchar(100)` | nein | `''` | geprüfter Typ: `application/pdf`, `image/jpeg`, `image/png` |
| `groesse` | `int(11)` | nein | `0` | Bytes, höchstens 10 MB |
| `beschreibung` | `varchar(255)` | nein | `''` | z. B. „Hotelrechnung“ |
| `hochgeladen_am` | `datetime` | nein | – | Zeitpunkt des Uploads |
| `geloescht_am` | `datetime` | ja | NULL | Gesetzt = gelöscht (Papierkorb) |

Indizes: `PRIMARY (id)`, `reise_id (reise_id)`, `geloescht_am (geloescht_am)`.

### hbaes_rk_log

Internes Protokoll aller Aktivitäten. Zählt nicht zu den Fachtabellen (`Datenbank::TABELLE_LOG`), wird aber mitgesichert.
Einträge älter als 90 Tage löscht der tägliche Cron.

| Spalte | Typ | Null | Standard | Bedeutung |
|---|---|---|---|---|
| `id` | `int(11)` | nein | AUTO_INCREMENT | Primärschlüssel |
| `zeitpunkt` | `datetime` | nein | – | **UTC** |
| `stufe` | `varchar(10)` | nein | `'info'` | `info`, `warnung`, `fehler` |
| `bereich` | `varchar(50)` | nein | `''` | siehe [Wertelisten](#wertelisten) |
| `nachricht` | `text` | nein | – | lesbare Meldung |
| `kontext` | `longtext` | ja | NULL | JSON, z. B. `reise_id`, `aenderungen` mit `alt`/`neu` |
| `benutzer_id` | `int(11)` | nein | `0` | handelnder Benutzer, `0` = System/Cron |
| `mandant_id` | `int(11)` | nein | `0` | Mandant (aus `kontext.mandant_id` oder der Reise), `0` = übergreifend (ab Schema 14) |

Indizes: `PRIMARY (id)`, `zeitpunkt (zeitpunkt)`, `stufe (stufe)`, `mandant_id (mandant_id)`.

### Wertelisten

**`hbaes_rk_reisen.status`**

| Wert | Anzeige | Bedeutung |
|---|---|---|
| `entwurf` | Entwurf | in Bearbeitung, nur für den Ersteller sichtbar |
| `eingereicht` | Eingereicht | gesperrt, wartet auf Genehmigung |
| `genehmigt` | Genehmigt | wartet auf Erstattung |
| `abgelehnt` | Abgelehnt | endgültig, mit `ablehnungsgrund` |
| `erstattet` | Erstattet | ausgezahlt |

**`hbaes_rk_reisen.erstattet_auf`** (`Status::erstattungswege()`, Prüfung in `Validierung::erstattung_validieren()`)

| Wert | Anzeige | Hinweis |
|---|---|---|
| `ueberweisung` | Überweisung (Konto) | |
| `bar` | Bar | |
| `verrechnung` | Verrechnung | |
| `sonstiges` | Sonstiges | Bemerkung ist Pflicht |

**`hbaes_rk_fahrtkosten.verkehrsmittel`**

| Wert | Anzeige | km-Geld |
|---|---|---|
| `pkw_privat` | Privat-Pkw | ja, Satz `km_pkw` |
| `motorrad_privat` | Privat-Motorrad/-Roller | ja, Satz `km_motorrad` |
| `bahn` | Bahn | nein |
| `flug` | Flug | nein |
| `oepnv` | ÖPNV | nein |
| `taxi` | Taxi | nein |
| `mietwagen` | Mietwagen | nein |
| `sonstige` | Sonstiges | nein |

**`hbaes_rk_verpflegung.tagesart`**

| Wert | Bedeutung | Pauschale |
|---|---|---|
| `eintaegig` | Beginn und Ende am selben Tag | `verpflegung_ab_8h`, wenn länger als 8 Std., sonst 0 |
| `anreise` | erster Tag einer mehrtägigen Reise | `verpflegung_ab_8h` |
| `abreise` | letzter Tag einer mehrtägigen Reise | `verpflegung_ab_8h` |
| `voller_tag` | Zwischentag | `verpflegung_24h` |

**`hbaes_rk_log.bereich`** (Auswahl): `plugin`, `datenbank`, `reise`, `position`, `status`, `beleg`, `pdf`, `export`,
`archiv`, `zugriff` (verweigerte Zugriffe), `einstellungen`, `rollen`, `benutzer`, `backup`, `wiederherstellung`,
`speicherort`, `wartung`, `papierkorb`, `benachrichtigung`.

### Optionen und Transients

| Name | Inhalt |
|---|---|
| `hbaes_reisekosten_schema_version` | installierte Schema-Version (aktuell `14`) |
| `hbaes_reisekosten_saetze` | Pauschalen und km-Sätze des Standard-Mandanten (Array, siehe unten); andere Mandanten: `hbaes_reisekosten_saetze_m<id>` |
| `hbaes_reisekosten_spesenarten` | vordefinierte Spesenarten des Standard-Mandanten: Liste aus `name` und `preis` (Einzelpreis in €), ohne das fest eingebaute „Sonstige“; andere Mandanten: `…_spesenarten_m<id>` |
| User-Meta `hbaes_reisekosten_mandant` | aktiver Mandant des Benutzers (fehlt: erster Mandant mit Rechten) |
| `hbaes_reisekosten_zuordnung_m<id>` | Herkunft (`quelle`, `schluessel`), Rollen-Mapping (`regeln`) und letzter Abgleich eines Mandanten (ab 2.5.0, auch für Mandant 1 mit `_m1`) |
| User-Meta `hbaes_reisekosten_klassisch` | `1` = Benutzer hat die klassische Ansicht gewählt (ab 3.0.0, fehlt: neue Oberfläche) |
| User-Meta `hbaes_reisekosten_pro_seite` | Einträge je Seite aller Reisekosten-Tabellen (Ansicht anpassen, 5–500, fehlt: 20) |
| User-Meta `hbaes_reisekosten_zugeordnet` | vom Rollen-Mapping vergebene Rollen des Benutzers (nur diese werden wieder entzogen) |
| `hbaes_reisekosten_speicherorte` | zuletzt genutzte Beleg-/Backup-Ordner (für das automatische Verschieben) |
| `hbaes_reisekosten_restore_warnungen` | Warnungen der letzten Wiederherstellung (blendet einen Admin-Hinweis ein) |
| `hbaes_reisekosten_schema_sperre` | Sperre während einer Schema-Aktualisierung (Zeitstempel, nach 5 Minuten verwaist) |
| Transient `hbaes_rk_meldung_<Benutzer-ID>` | Meldung und Formulareingaben für die Seite nach einem Redirect |

Standardwerte von `hbaes_reisekosten_saetze` (`Saetze::standard()`):

| Schlüssel | Wert | Bedeutung |
|---|---|---|
| `verpflegung_ab_8h` | 14,00 € | eintägig > 8 Std., An- und Abreisetag |
| `verpflegung_24h` | 28,00 € | volle Kalendertage |
| `kuerzung_fruehstueck_pct` | 20 % | Kürzung in Prozent der 24-Std.-Pauschale |
| `kuerzung_fruehstueck_eur` | 5,60 € | Kürzung als fester Betrag |
| `kuerzung_fruehstueck_in_euro` | 0 | 0 = Prozent gilt, 1 = fester Betrag gilt |
| `kuerzung_mittagessen_pct` / `_eur` / `_in_euro` | 40 % / 11,20 € / 0 | wie Frühstück |
| `kuerzung_abendessen_pct` / `_eur` / `_in_euro` | 40 % / 11,20 € / 0 | wie Frühstück |
| `km_pkw` | 0,30 €/km | |
| `km_motorrad` | 0,20 €/km | |
| `mandant_in_ueberschrift` | 1 (an) | Schalter: Mandantenname in den Überschriften |
| `spesen_nur_im_reisezeitraum` | 1 (an) | Schalter: Spesendatum muss im Reisezeitraum liegen (0 = beliebiges Datum) |
| `verpflegung_abrechnen` | 1 (an) | Schalter: Verpflegungstage erzeugen (aus: Entwürfe verlieren ihre Tage) |
| `uebernachtungen_abrechnen` | 1 (an) | Schalter: Übernachtungen erfassbar (aus: in Entwürfen gelöscht) |
| `mail_aktiv` | 1 (an) | Hauptschalter der E-Mail-Benachrichtigungen |
| `mail_eingereicht` | 1 (an) | eingereicht → Genehmiger |
| `mail_genehmigt` | 1 (an) | genehmigt → Abrechnung |
| `mail_entschieden` | 1 (an) | genehmigt/abgelehnt → Antragsteller |
| `mail_erstattet` | 1 (an) | erstattet → Antragsteller |
| `mail_pdf_antragsteller` | 0 (aus) | erstattet → Antragsteller mit dem PDF der Abrechnung (auch wenn `mail_erstattet` aus ist) |
| `mail_pdf_abrechner` | 0 (aus) | erstattet → der Abrechner selbst mit dem PDF der Abrechnung |
| `neue_oberflaeche` | 1 (an) | Schalter: Arbeitsbereich als React-App (ab 3.0.0); aus = klassische Seiten für den ganzen Mandanten |

Sätze werden beim Speichern in die Position übernommen (`km_satz`, `pauschale`), spätere Änderungen der Einstellungen
wirken deshalb nicht rückwirkend.

### Schema-Versionen

| Schema | Plugin | Änderung |
|---|---|---|
| 1 | 0.1.0 | Plugin-Grundgerüst |
| 2–4 | 0.1.0 | Fachtabellen (Reisen, Positionen, Belege), Rollen und Capabilities, Log |
| 5 | 0.5.0 | `rk_reisen.archiviert_von`, `archiviert_am`; Indizes `beginn`, `archiviert_am` |
| 6 | 0.7.0 | `rk_reisen.mitreisende` |
| 7 | 0.8.0 | `rk_reisen.dauer_minuten` (Nachtragen für bestehende Reisen) |
| 8 | 0.9.0 | neue Tabelle `rk_spesen` |
| 9 | 0.10.0 | Tabellen umbenannt in `hbaes_rk_…` (Migration mit Daten), alle IDs `int(11)` ohne `unsigned`, Soft-Delete `geloescht_am` in allen Fachtabellen, `hbaes_rk_reisen.geloescht_von` |
| 11 | 0.12.0 | `hbaes_rk_reisen.erstattet_auf`, `erstattung_bemerkung` |
| 10 | 0.11.0 | keine Tabellenänderung: neue Rolle Supervisor (`hbaes_rk_supervisor`) mit `hbaes_rk_vier_augen_aufheben` |
| 12 | 1.2.0 | `hbaes_rk_spesen.datum` (bestehende Spesen bleiben ohne Datum) |
| 13 | 1.5.0 | `hbaes_rk_spesen.menge`, `einzelpreis` (vordefinierte Spesenarten) |
| 14 | 2.0.0 | Tabelle `hbaes_rk_mandanten` (Standard-Mandant 1), `hbaes_rk_reisen.mandant_id`, `hbaes_rk_log.mandant_id`; Rollen je Mandant, Belege nach `m1/` |

Checkliste für eine Schemaänderung:

1. `CREATE TABLE` in `Schema::tabellen_sql()` anpassen (dbDelta-Regeln: jedes Feld in eigener Zeile, zwei Leerzeichen
   nach `PRIMARY KEY`, `KEY` statt `INDEX`).
2. `Schema::SCHEMA_VERSION` erhöhen.
3. Neue Tabelle in `Datenbank::TABELLEN` (Backup, Restore, Uninstall), Spalten mit Benutzer-IDs in `Datenbank::BENUTZER_SPALTEN`.
4. Neue Kostenart zusätzlich in `ReiseRepository::KOSTENARTEN` (und `POSITIONEN`, wenn frei erfassbar) sowie in den
   Unterabfragen von `suchen()` und `export_zeilen()`.
5. Neue Fachtabellen bekommen `geloescht_am` samt Index; alle Abfragen darauf filtern `geloescht_am IS NULL`.

### Papierkorb

Gelöscht wird nur logisch (`geloescht_am`), endgültig erst nach 30 Tagen (`Papierkorb::PAPIERKORB_TAGE`).

| Aktion | Wirkung |
|---|---|
| Reise löschen (Ersteller, nur Entwurf) | Reise, Positionen und Belege bekommen **denselben** `geloescht_am`, die Reise zusätzlich `geloescht_von`. Der Zeitpunkt liegt immer nach jedem früheren Einzel-Löschen derselben Reise. |
| Position löschen | nur diese Zeile bekommt `geloescht_am` |
| Beleg löschen | `geloescht_am` setzen, `beleg_id` in allen Positionen auf `NULL`; die Datei bleibt bis zum endgültigen Löschen liegen, ist aber nicht mehr abrufbar |
| Zeitraum verkürzen | wegfallende Verpflegungstage bekommen `geloescht_am`; wird der Zeitraum wieder verlängert, wird die Zeile ohne Mahlzeiten wiederbelebt (eindeutiger Schlüssel `reise_id, datum`) |
| Wiederherstellen (*Reisekosten → Papierkorb*, nur Reisekosten-Admin) | alle Zeilen der Reise mit genau ihrem `geloescht_am` zurück; vorher einzeln Gelöschtes bleibt gelöscht |
| Täglicher Cron (`Papierkorb::papierkorb_leeren()`) | löscht Reisen und einzelne Zeilen mit `geloescht_am` älter als 30 Tage physisch, samt Belegdateien |

## Workflow und Rechte

```mermaid
stateDiagram-v2
    [*] --> entwurf : anlegen (erfassen)
    entwurf --> eingereicht : einreichen (erfassen, Ersteller)
    eingereicht --> entwurf : zurückziehen (erfassen, Ersteller)
    eingereicht --> genehmigt : genehmigen (genehmigen, nicht eigene außer Supervisor)
    eingereicht --> abgelehnt : ablehnen mit Grund (genehmigen, nicht eigene)
    genehmigt --> erstattet : erstatten (erstatten, nicht eigene außer Supervisor)
    abgelehnt --> archiviert : Jahresabschluss
    erstattet --> archiviert : Jahresabschluss
    archiviert --> abgelehnt : Archivjahr öffnen (verwalten)
    archiviert --> erstattet : Archivjahr öffnen (verwalten)
```

„archiviert“ ist kein eigener Status, sondern `archiviert_am IS NOT NULL` bei unverändertem `status`.

Rollen gibt es je Mandant (`<id>` = Mandanten-Nr.; der Standard-Mandant 1 behält die Rollenkennungen von vor 2.0.0). Die
Rechte einer Mandanten-Rolle tragen die Kennung `hbaes_rk_m<id>_…` und gelten nur in diesem Mandanten; Rechte ohne Kennung
gelten in allen Mandanten.

| Rolle | Capabilities | Sieht (Übersicht/Archiv im Mandanten) |
|---|---|---|
| Reisekosten <Mandant>: Nutzer (`hbaes_rk_m<id>_nutzer`, Standard: `hbaes_rk_nutzer`) | `…_m<id>_erfassen` | nur eigene Reisen |
| Reisekosten <Mandant>: Genehmiger (`…_genehmiger`) | + `…_m<id>_genehmigen` | alle außer fremden Entwürfen |
| Reisekosten <Mandant>: Abrechnung (`…_abrechnung`) | + `…_m<id>_erstatten` | genehmigte und erstattete |
| Reisekosten <Mandant>: Admin (`hbaes_rk_m<id>_admin`) | `…_m<id>_erfassen` + `…_m<id>_verwalten` | alle außer fremden Entwürfen |
| Reisekosten <Mandant>: Supervisor (`…_supervisor`) | erfassen + genehmigen + erstatten + `…_m<id>_vier_augen_aufheben` | alle außer fremden Entwürfen |
| Reisekosten: Admin (alle Mandanten) (`hbaes_rk_admin`) | `hbaes_rk_erfassen` + `hbaes_rk_verwalten` + `hbaes_rk_mandanten_verwalten` | alle außer fremden Entwürfen, in allen Mandanten |
| WordPress-Administrator | alle Rechte ohne Kennung außer `hbaes_rk_vier_augen_aufheben` | alle außer fremden Entwürfen, in allen Mandanten |

Der **aktive Mandant** (User-Meta `hbaes_reisekosten_mandant`, Umschalter oben auf allen Reisekosten-Seiten) bestimmt, welche
Listen, Einstellungen, Papierkorb- und Protokolleinträge erscheinen. Für `current_user_can()` (Menüs) gelten die Rechte des
aktiven Mandanten zusätzlich als Rechte ohne Kennung (`Kontext::rechte_im_mandanten()`); fachliche Prüfungen nutzen
`Berechtigungen::kann( $uid, $cap, $mandant )` mit dem Mandanten der Reise.


Vier-Augen-Prinzip: Niemand genehmigt, lehnt ab oder erstattet die eigene Reise. Ausnahme ist `hbaes_rk_vier_augen_aufheben`
(Rolle Supervisor; WordPress-Administratoren bekommen das Recht nicht automatisch). Ein solcher Statuswechsel wird als Warnung
protokolliert, und Detailseite und PDF zeigen „eigene Reise, ohne Vier-Augen-Prinzip“. Erkennbar ist er an
`entschieden_von = benutzer_id` bzw. `erstattet_von = benutzer_id`.

Die Leseregel steht zweimal im Code und muss gemeinsam geändert werden: `Berechtigungen::darf_ansehen()` (einzelne Reise) und
`Berechtigungen::sichtbarkeit_sql()` (Listen, Übersicht, Archiv, CSV).

## Dateien außerhalb der Datenbank

| Was | Ort | Hinweis |
|---|---|---|
| Belege | Konstante `HBAES_REISEKOSTEN_BELEGE_DIR` (wp-config.php), sonst `uploads/hbaes-reisekosten-belege/`; je Mandant `m<id>/<Jahr>/` | `hbaes_rk_belege.dateipfad` ist relativ (mit `m<id>/`), ein Umzug braucht keine DB-Änderung |
| Backups | Konstante `HBAES_REISEKOSTEN_BACKUP_DIR`, sonst neben dem Belegordner `…/hbaes-reisekosten-backup/` | je Mandant `m<id>/JJJJMMTT-HHMMSS-<24 Zufallszeichen>/` (ab 3.0.2, nicht erratbar) mit `daten.json` (Mandant, Reisen samt Positionen und Belegen, Protokoll, Sätze, Spesenarten, Zuordnung Benutzer-ID → Login, Rollen) und `belege/`; Backups vor 2.0.0 direkt im Backup-Ordner gehören zum Standard |
| Bibliotheken | `vendor-prefixed/setasign/` | FPDF/FPDI per Composer, durch `tools/vendor-praefixieren.php` präfixiert, vom Autoloader erst bei der PDF-Erzeugung geladen |
| Vorlagen | `templates/admin/` | HTML der Admin-Seiten (auch für die Blöcke im Frontend) |
| Blöcke | `blocks/` | `block.json` je Block, Editor-Skript `editor.js` (ohne Build), Stil `frontend.css` (Anpassung ans Theme) |
| App | `admin/js/app/app.js` | neue Oberfläche (React aus WordPress, ohne Build), nur im Backend |
| Stylesheet | `admin/css/reisekosten.css` | gemeinsames Aussehen von Backend und Blöcken (Badges, Karten, mobile Tabellen), Handle `hbaes-rk-basis` |
| E-Mails | `templates/mail/` | HTML der Benachrichtigungen |

## Typische Abfragen

Summe je Reise über alle Kostenarten (portabel für MariaDB und SQLite):

```sql
SELECT r.id, r.zweck, r.status,
       (SELECT COALESCE(SUM(betrag), 0) FROM wp_hbaes_rk_fahrtkosten     WHERE reise_id = r.id AND geloescht_am IS NULL)
     + (SELECT COALESCE(SUM(betrag), 0) FROM wp_hbaes_rk_verpflegung     WHERE reise_id = r.id AND geloescht_am IS NULL)
     + (SELECT COALESCE(SUM(betrag), 0) FROM wp_hbaes_rk_uebernachtungen WHERE reise_id = r.id AND geloescht_am IS NULL)
     + (SELECT COALESCE(SUM(betrag), 0) FROM wp_hbaes_rk_spesen          WHERE reise_id = r.id AND geloescht_am IS NULL) AS summe
FROM wp_hbaes_rk_reisen r
WHERE r.geloescht_am IS NULL
  AND r.beginn >= '2025-01-01 00:00:00' AND r.beginn < '2026-01-01 00:00:00'
ORDER BY r.beginn;
```

Reisestunden je Antragsteller und Jahr:

```sql
SELECT benutzer_id, SUM(dauer_minuten) / 60 AS stunden
FROM wp_hbaes_rk_reisen
WHERE status = 'erstattet' AND geloescht_am IS NULL
  AND beginn >= '2025-01-01 00:00:00' AND beginn < '2026-01-01 00:00:00'
GROUP BY benutzer_id;
```

Spesen nach Spesenart:

```sql
SELECT s.spesenart, COUNT(*) AS anzahl, SUM(s.betrag) AS summe
FROM wp_hbaes_rk_spesen s
JOIN wp_hbaes_rk_reisen r ON r.id = s.reise_id
WHERE r.status IN ('genehmigt', 'erstattet') AND s.geloescht_am IS NULL AND r.geloescht_am IS NULL
GROUP BY s.spesenart
ORDER BY summe DESC;
```

Der Präfix `wp_` steht für `$wpdb->prefix`; im Code immer `Datenbank::tabelle()` verwenden.
Gelöschte Einträge (Papierkorb) fehlen nur wegen `geloescht_am IS NULL`, diese Bedingung gehört in jede Auswertung.
