# Architektur

Technische Übersicht über das Plugin „Reisekostenabrechnung“ mit dem vollständigen Datenbankschema.
Stand: Version 0.9.0, Schema-Version 8.

## Inhalt

1. [Überblick](#überblick)
2. [Schichten und Klassen](#schichten-und-klassen)
3. [Datenbank](#datenbank)
   - [Grundsätze](#grundsätze)
   - [Beziehungen (ER-Diagramm)](#beziehungen-er-diagramm)
   - [rk_reisen](#rk_reisen)
   - [rk_fahrtkosten](#rk_fahrtkosten)
   - [rk_verpflegung](#rk_verpflegung)
   - [rk_uebernachtungen](#rk_uebernachtungen)
   - [rk_spesen](#rk_spesen)
   - [rk_belege](#rk_belege)
   - [rk_log](#rk_log)
   - [Wertelisten](#wertelisten)
   - [Optionen und Transients](#optionen-und-transients)
   - [Schema-Versionen](#schema-versionen)
4. [Workflow und Rechte](#workflow-und-rechte)
5. [Dateien außerhalb der Datenbank](#dateien-außerhalb-der-datenbank)
6. [Typische Abfragen](#typische-abfragen)

## Überblick

Das Plugin läuft komplett im WordPress-Backend. Reisen werden von Nutzern erfasst, von Genehmigern genehmigt oder
abgelehnt, von der Abrechnung als erstattet markiert und am Jahresende archiviert. Alle Daten liegen in eigenen Tabellen
mit dem Präfix `{wp_prefix}rk_`, die Belegdateien in einem Ordner, der möglichst außerhalb des Webroots liegt.

```
Browser ──► admin.php / admin-post.php
              │
              ▼
        Admin-Seiten (admin/)          nur Anzeige, Formulare, Redirects
              │
              ▼
        Fachlogik (includes/)          Rechte, Validierung, Berechnung, Protokoll
              │
              ▼
        $wpdb ──► MariaDB (live) / SQLite (lokal, WordPress Studio)
```

## Schichten und Klassen

| Schicht | Klasse | Aufgabe |
|---|---|---|
| Einstieg | `hbaes-reisekostenabrechnung.php` | Konstanten, Aktivierung/Deaktivierung, Start des Plugins |
| | `Hbaes_Reisekosten_Plugin` | Singleton, registriert alle Hooks, lädt Admin-Code nur bei `is_admin()` |
| Installation | `Hbaes_Reisekosten_Installer` | Schema per `dbDelta()`, Schema-Versionierung, Standard-Sätze, Belegordner |
| Datenzugriff | `Hbaes_Reisekosten_Db` | Tabellennamen (`tabelle()`), Liste der Fach- und Benutzer-ID-Spalten |
| Fachlogik | `Hbaes_Reisekosten_Reisen` | **einzige Schreibstelle** für Reisen und Positionen; Suche, Summen, Archiv |
| | `Hbaes_Reisekosten_Status` | Workflow, Übergänge, Lese-/Schreibrechte, Vier-Augen-Prinzip |
| | `Hbaes_Reisekosten_Berechnung` | Verpflegungspauschalen, Kürzungen, km-Geld, Reisedauer |
| | `Hbaes_Reisekosten_Belege` | Upload, Ablage, Auslieferung und Löschen von Belegdateien |
| | `Hbaes_Reisekosten_Pdf` (+ `_Pdf_Dokument`) | PDF-Ausgabe mit FPDF/FPDI, Belege als Anlage |
| Querschnitt | `Hbaes_Reisekosten_Rollen` | Rollen und Capabilities |
| | `Hbaes_Reisekosten_Log` | internes Protokoll (`rk_log`) |
| | `Hbaes_Reisekosten_Ereignisse` | protokolliert WordPress-Ereignisse (Rollen, Benutzer löschen, Sätze) |
| | `Hbaes_Reisekosten_Backup` | Backup vor dem Uninstall, Wiederherstellung bei der Aktivierung |
| | `Hbaes_Reisekosten_Speicherort` | verschiebt Beleg-/Backup-Ordner bei geänderten Pfaden |
| | `Hbaes_Reisekosten_Wartung` | täglicher Cron: alte Backups und Protokolleinträge löschen |
| Oberfläche | `Hbaes_Reisekosten_Admin` | Menü „Reisekosten“ |
| | `Hbaes_Reisekosten_Reisen_Seite` | Meine Reisen, Neue Reise, Detail, Positionen, Zu genehmigen, Zu erstatten |
| | `Hbaes_Reisekosten_Uebersicht` | Übersicht, Archiv, Jahresabschluss, CSV-Export |
| | `Hbaes_Reisekosten_Einstellungen` | Pauschalen und km-Sätze |
| | `Hbaes_Reisekosten_Protokoll` | Anzeige des Protokolls |
| | Trait `Hbaes_Reisekosten_Seiten_Hilfen` | Meldungen, Weiterleitung, Geld-/Datumsformat |

Regeln:

- Jede Änderung an Reisen und Positionen läuft über `Hbaes_Reisekosten_Reisen`. Dort werden die Rechte über
  `Hbaes_Reisekosten_Status` geprüft, die Eingaben validiert und die Änderung protokolliert.
- Admin-Handler (`admin-post.php`) enthalten keine Fachlogik: Nonce prüfen → Fachlogik aufrufen → Meldung merken → Redirect.

## Datenbank

### Grundsätze

- **Engines:** live MariaDB, lokal SQLite (über die MySQL-Emulation von WordPress Studio). Deshalb nur portables SQL:
  keine `FULLTEXT`-Indizes, keine Benutzervariablen, kein `FIND_IN_SET`, keine Stored Procedures, Jahresfilter als
  Datumsbereich statt `YEAR()`.
- **Anlegen/Ändern:** ausschließlich per `dbDelta()` in `Installer::tabellen_sql()`. Bei jeder Schemaänderung wird
  `Installer::SCHEMA_VERSION` erhöht; `schema_pruefen()` zieht das Schema bei `plugins_loaded` nach.
- **Tabellennamen:** immer über `Hbaes_Reisekosten_Db::tabelle( 'reisen' )` → `{prefix}rk_reisen`.
- **Beträge:** `DECIMAL(10,2)`, nie `FLOAT`.
- **Zeichensatz:** `$wpdb->get_charset_collate()` (in der Regel `utf8mb4`).
- **Fremdschlüssel:** Es gibt **keine** physischen Foreign Keys (dbDelta und SQLite unterstützen sie nicht zuverlässig).
  Die Beziehungen sind logisch und werden im Code durchgesetzt, z. B. löscht `Reisen::loeschen()` alle Positionen und
  Belege der Reise, und `Belege::entfernen()` setzt `beleg_id` in allen Positionen auf `NULL`.
- **Zeitstempel:** Fachdaten in **lokaler Zeit** der WordPress-Zeitzone (`current_time( 'mysql' )`), das Protokoll in
  **UTC** (`current_time( 'mysql', true )`).
- **Abfragen:** immer mit `$wpdb->prepare()`, Tabellennamen über den Platzhalter `%i`.

### Beziehungen (ER-Diagramm)

```mermaid
erDiagram
    wp_users ||--o{ rk_reisen : "benutzer_id (Antragsteller)"
    wp_users ||--o{ rk_reisen : "entschieden_von / erstattet_von / archiviert_von"
    rk_reisen ||--o{ rk_fahrtkosten : reise_id
    rk_reisen ||--o{ rk_verpflegung : reise_id
    rk_reisen ||--o{ rk_uebernachtungen : reise_id
    rk_reisen ||--o{ rk_spesen : reise_id
    rk_reisen ||--o{ rk_belege : reise_id
    wp_users ||--o{ rk_belege : "benutzer_id (hochgeladen von)"
    rk_belege |o--o{ rk_fahrtkosten : beleg_id
    rk_belege |o--o{ rk_uebernachtungen : beleg_id
    rk_belege |o--o{ rk_spesen : beleg_id
    wp_users ||--o{ rk_log : "benutzer_id (0 = System)"
```

Die Kostenarten `fahrtkosten`, `verpflegung`, `uebernachtungen` und `spesen` haben alle eine Spalte `betrag`.
Die Summe einer Reise ist die Summe dieser vier Tabellen (`Reisen::KOSTENARTEN`).

### rk_reisen

Kopfdaten einer Reise und ihr Workflow-Zustand.

| Spalte | Typ | Null | Standard | Bedeutung |
|---|---|---|---|---|
| `id` | `bigint(20) unsigned` | nein | AUTO_INCREMENT | Reise-Nr. (Primärschlüssel) |
| `benutzer_id` | `bigint(20) unsigned` | nein | – | Antragsteller → `wp_users.ID` |
| `zweck` | `varchar(255)` | nein | `''` | Reisezweck, z. B. Wettkampf, Lehrgang, Tagung (Pflicht) |
| `reiseziel` | `varchar(255)` | nein | `''` | Reiseziel (Pflicht) |
| `mitreisende` | `varchar(255)` | nein | `''` | Mitreisende als Freitext, mehrere durch Komma (optional) |
| `beginn` | `datetime` | nein | – | Abfahrt (lokale Zeit) |
| `ende` | `datetime` | nein | – | Rückkehr (lokale Zeit), muss nach `beginn` liegen, höchstens 90 Tage |
| `dauer_minuten` | `int(10) unsigned` | nein | `0` | Dauer `beginn`→`ende` in Minuten (echte Zeitspanne, Sommerzeit beachtet) |
| `status` | `varchar(20)` | nein | `'entwurf'` | Workflow-Status, siehe [Wertelisten](#wertelisten) |
| `bemerkung` | `text` | ja | NULL | Freitext |
| `eingereicht_am` | `datetime` | ja | NULL | Zeitpunkt des Einreichens (beim Zurückziehen wieder `NULL`) |
| `entschieden_von` | `bigint(20) unsigned` | ja | NULL | Genehmiger → `wp_users.ID` |
| `entschieden_am` | `datetime` | ja | NULL | Zeitpunkt von Genehmigung/Ablehnung |
| `ablehnungsgrund` | `text` | ja | NULL | Pflicht bei Ablehnung |
| `erstattet_von` | `bigint(20) unsigned` | ja | NULL | Abrechnung → `wp_users.ID` |
| `erstattet_am` | `datetime` | ja | NULL | Zeitpunkt der Erstattung |
| `archiviert_von` | `bigint(20) unsigned` | ja | NULL | Auslöser des Jahresabschlusses → `wp_users.ID` |
| `archiviert_am` | `datetime` | ja | NULL | Gesetzt = archiviert (schreibgeschützt) |
| `erstellt_am` | `datetime` | nein | – | Anlage |
| `geaendert_am` | `datetime` | nein | – | letzte Änderung an Reise oder Position |

Indizes:

| Name | Spalten | Zweck |
|---|---|---|
| `PRIMARY` | `id` | |
| `benutzer_id` | `benutzer_id` | „Meine Reisen“, Filter Antragsteller |
| `status` | `status` | Arbeitslisten, Sichtbarkeit |
| `beginn` | `beginn` | Jahresfilter, Sortierung, Jahresabschluss |
| `archiviert_am` | `archiviert_am` | Trennung Übersicht/Archiv |

Hinweise:

- `dauer_minuten` wird in `kopf_validieren()` berechnet und beim Anlegen sowie bei jeder Änderung von Beginn/Ende
  gespeichert. `Reisen::dauer_nachtragen()` füllt fehlende Werte (Schema-Update, Wiederherstellung älterer Backups).
- Statuswechsel laufen mit `WHERE status = <alter Status>` (Schutz vor parallelen Änderungen).
- Bearbeiten ist nur im Status `entwurf` und ohne `archiviert_am` möglich.

### rk_fahrtkosten

Fahrten einer Reise.

| Spalte | Typ | Null | Standard | Bedeutung |
|---|---|---|---|---|
| `id` | `bigint(20) unsigned` | nein | AUTO_INCREMENT | Primärschlüssel |
| `reise_id` | `bigint(20) unsigned` | nein | – | → `rk_reisen.id` |
| `datum` | `date` | nein | – | Tag der Fahrt, innerhalb des Reisezeitraums |
| `verkehrsmittel` | `varchar(20)` | nein | `'pkw_privat'` | siehe [Wertelisten](#wertelisten) |
| `strecke` | `varchar(255)` | nein | `''` | z. B. „Linz – München“ (Pflicht) |
| `kilometer` | `decimal(8,1)` | ja | NULL | nur bei Privatfahrzeug |
| `km_satz` | `decimal(5,2)` | ja | NULL | €/km zum Zeitpunkt des Speicherns (nur Privatfahrzeug) |
| `betrag` | `decimal(10,2)` | nein | `0.00` | Privatfahrzeug: `kilometer × km_satz` (serverseitig berechnet), sonst laut Beleg |
| `beleg_id` | `bigint(20) unsigned` | ja | NULL | → `rk_belege.id` (optional) |

Indizes: `PRIMARY (id)`, `reise_id (reise_id)`.

### rk_verpflegung

Verpflegungsmehraufwand je Kalendertag. Wird **nicht frei erfasst**, sondern von `verpflegung_synchronisieren()` aus
Beginn und Ende erzeugt. Erfasst werden nur die gestellten Mahlzeiten.

| Spalte | Typ | Null | Standard | Bedeutung |
|---|---|---|---|---|
| `id` | `bigint(20) unsigned` | nein | AUTO_INCREMENT | Primärschlüssel |
| `reise_id` | `bigint(20) unsigned` | nein | – | → `rk_reisen.id` |
| `datum` | `date` | nein | – | Kalendertag |
| `tagesart` | `varchar(20)` | nein | `'voller_tag'` | siehe [Wertelisten](#wertelisten) |
| `fruehstueck` | `tinyint(1)` | nein | `0` | Frühstück gestellt |
| `mittagessen` | `tinyint(1)` | nein | `0` | Mittagessen gestellt |
| `abendessen` | `tinyint(1)` | nein | `0` | Abendessen gestellt |
| `pauschale` | `decimal(10,2)` | nein | `0.00` | Pauschale des Tages (Satz zum Zeitpunkt der Erzeugung) |
| `kuerzung` | `decimal(10,2)` | nein | `0.00` | Kürzung für gestellte Mahlzeiten (Prozent der 24-Std.-Pauschale) |
| `betrag` | `decimal(10,2)` | nein | `0.00` | `max(0, pauschale − kuerzung)` |

Indizes: `PRIMARY (id)`, `UNIQUE reise_datum (reise_id, datum)`.

Regeln: eintägig über 8 Std. kleine Pauschale (sonst 0), An- und Abreisetag kleine Pauschale, Zwischentage volle Pauschale.
Bei Zeitraumänderungen bleiben die markierten Mahlzeiten weiterhin enthaltener Tage erhalten.

### rk_uebernachtungen

| Spalte | Typ | Null | Standard | Bedeutung |
|---|---|---|---|---|
| `id` | `bigint(20) unsigned` | nein | AUTO_INCREMENT | Primärschlüssel |
| `reise_id` | `bigint(20) unsigned` | nein | – | → `rk_reisen.id` |
| `datum` | `date` | nein | – | Anreisedatum, innerhalb des Reisezeitraums |
| `naechte` | `smallint(5) unsigned` | nein | `1` | Anzahl Nächte; Abreise darf nicht nach Reiseende liegen |
| `unterkunft` | `varchar(255)` | nein | `''` | Name der Unterkunft (Pflicht) |
| `betrag` | `decimal(10,2)` | nein | `0.00` | Betrag laut Rechnung |
| `fruehstueck_inklusive` | `tinyint(1)` | nein | `0` | Frühstück im Preis (Hinweis, Kürzung erfolgt in `rk_verpflegung`) |
| `beleg_id` | `bigint(20) unsigned` | ja | NULL | → `rk_belege.id` (optional) |

Indizes: `PRIMARY (id)`, `reise_id (reise_id)`.

### rk_spesen

Sonstige Kosten, z. B. Startgeld. Ohne Datum, Beleg optional.

| Spalte | Typ | Null | Standard | Bedeutung |
|---|---|---|---|---|
| `id` | `bigint(20) unsigned` | nein | AUTO_INCREMENT | Primärschlüssel (bestimmt die Reihenfolge) |
| `reise_id` | `bigint(20) unsigned` | nein | – | → `rk_reisen.id` |
| `spesenart` | `varchar(255)` | nein | `''` | Freitext, z. B. „Startgeld“ (Pflicht) |
| `betrag` | `decimal(10,2)` | nein | `0.00` | größer als 0 |
| `beleg_id` | `bigint(20) unsigned` | ja | NULL | → `rk_belege.id` (optional) |

Indizes: `PRIMARY (id)`, `reise_id (reise_id)`.

### rk_belege

Metadaten der hochgeladenen Belegdateien. Die Dateien selbst liegen im Belegordner (siehe
[Dateien außerhalb der Datenbank](#dateien-außerhalb-der-datenbank)).

| Spalte | Typ | Null | Standard | Bedeutung |
|---|---|---|---|---|
| `id` | `bigint(20) unsigned` | nein | AUTO_INCREMENT | Primärschlüssel (Belegnummer im PDF: B1, B2 … in Reihenfolge) |
| `reise_id` | `bigint(20) unsigned` | nein | – | → `rk_reisen.id` |
| `benutzer_id` | `bigint(20) unsigned` | nein | – | hochgeladen von → `wp_users.ID` |
| `dateiname_original` | `varchar(255)` | nein | `''` | ursprünglicher Dateiname (nur Anzeige) |
| `dateipfad` | `varchar(255)` | nein | `''` | Pfad **relativ** zum Belegordner: `<Jahr>/<32 Zufallszeichen>.<ext>` |
| `mime_typ` | `varchar(100)` | nein | `''` | geprüfter Typ: `application/pdf`, `image/jpeg`, `image/png` |
| `groesse` | `bigint(20) unsigned` | nein | `0` | Bytes, höchstens 10 MB |
| `beschreibung` | `varchar(255)` | nein | `''` | z. B. „Hotelrechnung“ |
| `hochgeladen_am` | `datetime` | nein | – | Zeitpunkt des Uploads |

Indizes: `PRIMARY (id)`, `reise_id (reise_id)`.

### rk_log

Internes Protokoll aller Aktivitäten. Zählt nicht zu den Fachtabellen (`Db::TABELLE_LOG`), wird aber mitgesichert.
Einträge älter als 90 Tage löscht der tägliche Cron.

| Spalte | Typ | Null | Standard | Bedeutung |
|---|---|---|---|---|
| `id` | `bigint(20) unsigned` | nein | AUTO_INCREMENT | Primärschlüssel |
| `zeitpunkt` | `datetime` | nein | – | **UTC** |
| `stufe` | `varchar(10)` | nein | `'info'` | `info`, `warnung`, `fehler` |
| `bereich` | `varchar(50)` | nein | `''` | siehe [Wertelisten](#wertelisten) |
| `nachricht` | `text` | nein | – | lesbare Meldung |
| `kontext` | `longtext` | ja | NULL | JSON, z. B. `reise_id`, `aenderungen` mit `alt`/`neu` |
| `benutzer_id` | `bigint(20) unsigned` | nein | `0` | handelnder Benutzer, `0` = System/Cron |

Indizes: `PRIMARY (id)`, `zeitpunkt (zeitpunkt)`, `stufe (stufe)`.

### Wertelisten

**`rk_reisen.status`**

| Wert | Anzeige | Bedeutung |
|---|---|---|
| `entwurf` | Entwurf | in Bearbeitung, nur für den Ersteller sichtbar |
| `eingereicht` | Eingereicht | gesperrt, wartet auf Genehmigung |
| `genehmigt` | Genehmigt | wartet auf Erstattung |
| `abgelehnt` | Abgelehnt | endgültig, mit `ablehnungsgrund` |
| `erstattet` | Erstattet | ausgezahlt |

**`rk_fahrtkosten.verkehrsmittel`**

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

**`rk_verpflegung.tagesart`**

| Wert | Bedeutung | Pauschale |
|---|---|---|
| `eintaegig` | Beginn und Ende am selben Tag | `verpflegung_ab_8h`, wenn länger als 8 Std., sonst 0 |
| `anreise` | erster Tag einer mehrtägigen Reise | `verpflegung_ab_8h` |
| `abreise` | letzter Tag einer mehrtägigen Reise | `verpflegung_ab_8h` |
| `voller_tag` | Zwischentag | `verpflegung_24h` |

**`rk_log.bereich`** (Auswahl): `plugin`, `datenbank`, `reise`, `position`, `status`, `beleg`, `pdf`, `export`,
`archiv`, `zugriff` (verweigerte Zugriffe), `einstellungen`, `rollen`, `benutzer`, `backup`, `wiederherstellung`,
`speicherort`, `wartung`.

### Optionen und Transients

| Name | Inhalt |
|---|---|
| `hbaes_reisekosten_schema_version` | installierte Schema-Version (aktuell `8`) |
| `hbaes_reisekosten_saetze` | Pauschalen und km-Sätze (Array, siehe unten) |
| `hbaes_reisekosten_speicherorte` | zuletzt genutzte Beleg-/Backup-Ordner (für das automatische Verschieben) |
| `hbaes_reisekosten_restore_warnungen` | Warnungen der letzten Wiederherstellung (blendet einen Admin-Hinweis ein) |
| Transient `hbaes_rk_meldung_<Benutzer-ID>` | Meldung und Formulareingaben für die Seite nach einem Redirect |

Standardwerte von `hbaes_reisekosten_saetze` (`Installer::standard_saetze()`):

| Schlüssel | Wert | Bedeutung |
|---|---|---|
| `verpflegung_ab_8h` | 14,00 € | eintägig > 8 Std., An- und Abreisetag |
| `verpflegung_24h` | 28,00 € | volle Kalendertage |
| `kuerzung_fruehstueck_pct` | 20 % | Kürzung in Prozent der 24-Std.-Pauschale |
| `kuerzung_mittagessen_pct` | 40 % | |
| `kuerzung_abendessen_pct` | 40 % | |
| `km_pkw` | 0,30 €/km | |
| `km_motorrad` | 0,20 €/km | |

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

Checkliste für eine Schemaänderung:

1. `CREATE TABLE` in `Installer::tabellen_sql()` anpassen (dbDelta-Regeln: jedes Feld in eigener Zeile, zwei Leerzeichen
   nach `PRIMARY KEY`, `KEY` statt `INDEX`).
2. `Installer::SCHEMA_VERSION` erhöhen.
3. Neue Tabelle in `Db::TABELLEN` (Backup, Restore, Uninstall), Spalten mit Benutzer-IDs in `Db::BENUTZER_SPALTEN`.
4. Neue Kostenart zusätzlich in `Reisen::KOSTENARTEN` (und `POSITIONEN`, wenn frei erfassbar) sowie in den
   Unterabfragen von `suchen()` und `export_zeilen()`.

## Workflow und Rechte

```mermaid
stateDiagram-v2
    [*] --> entwurf : anlegen (erfassen)
    entwurf --> eingereicht : einreichen (erfassen, Ersteller)
    eingereicht --> entwurf : zurückziehen (erfassen, Ersteller)
    eingereicht --> genehmigt : genehmigen (genehmigen, nicht eigene)
    eingereicht --> abgelehnt : ablehnen mit Grund (genehmigen, nicht eigene)
    genehmigt --> erstattet : erstatten (erstatten, nicht eigene)
    abgelehnt --> archiviert : Jahresabschluss
    erstattet --> archiviert : Jahresabschluss
    archiviert --> abgelehnt : Archivjahr öffnen (verwalten)
    archiviert --> erstattet : Archivjahr öffnen (verwalten)
```

„archiviert“ ist kein eigener Status, sondern `archiviert_am IS NOT NULL` bei unverändertem `status`.

| Rolle | Capabilities | Sieht (Übersicht/Archiv) |
|---|---|---|
| Reisekosten: Nutzer (`hbaes_rk_nutzer`) | `hbaes_rk_erfassen` | nur eigene Reisen |
| Reisekosten: Genehmiger (`hbaes_rk_genehmiger`) | + `hbaes_rk_genehmigen` | alle außer fremden Entwürfen |
| Reisekosten: Abrechnung (`hbaes_rk_abrechnung`) | + `hbaes_rk_erstatten` | genehmigte und erstattete |
| Reisekosten: Admin (`hbaes_rk_admin`) | `hbaes_rk_erfassen` + `hbaes_rk_verwalten` | alle außer fremden Entwürfen |
| WordPress-Administrator | alle | alle außer fremden Entwürfen |

Die Leseregel steht zweimal im Code und muss gemeinsam geändert werden: `Status::darf_ansehen()` (einzelne Reise) und
`Reisen::sichtbarkeit_sql()` (Listen, Übersicht, Archiv, CSV).

## Dateien außerhalb der Datenbank

| Was | Ort | Hinweis |
|---|---|---|
| Belege | Konstante `HBAES_REISEKOSTEN_BELEGE_DIR` (wp-config.php), sonst `uploads/hbaes-reisekosten-belege/` | `rk_belege.dateipfad` ist relativ, ein Umzug braucht keine DB-Änderung |
| Backups | Konstante `HBAES_REISEKOSTEN_BACKUP_DIR`, sonst neben dem Belegordner `…/hbaes-reisekosten-backup/` | je Backup ein Ordner `JJJJMMTT-HHMMSS` mit `daten.json` (alle `rk_`-Tabellen, Sätze, Zuordnung Benutzer-ID → Login) und `belege/` |
| Bibliotheken | `lib/fpdf`, `lib/fpdi` | unverändert mitgeliefert, nur zur PDF-Erzeugung geladen |

## Typische Abfragen

Summe je Reise über alle Kostenarten (portabel für MariaDB und SQLite):

```sql
SELECT r.id, r.zweck, r.status,
       (SELECT COALESCE(SUM(betrag), 0) FROM wp_rk_fahrtkosten     WHERE reise_id = r.id)
     + (SELECT COALESCE(SUM(betrag), 0) FROM wp_rk_verpflegung     WHERE reise_id = r.id)
     + (SELECT COALESCE(SUM(betrag), 0) FROM wp_rk_uebernachtungen WHERE reise_id = r.id)
     + (SELECT COALESCE(SUM(betrag), 0) FROM wp_rk_spesen          WHERE reise_id = r.id) AS summe
FROM wp_rk_reisen r
WHERE r.beginn >= '2025-01-01 00:00:00' AND r.beginn < '2026-01-01 00:00:00'
ORDER BY r.beginn;
```

Reisestunden je Antragsteller und Jahr:

```sql
SELECT benutzer_id, SUM(dauer_minuten) / 60 AS stunden
FROM wp_rk_reisen
WHERE status = 'erstattet'
  AND beginn >= '2025-01-01 00:00:00' AND beginn < '2026-01-01 00:00:00'
GROUP BY benutzer_id;
```

Spesen nach Spesenart:

```sql
SELECT s.spesenart, COUNT(*) AS anzahl, SUM(s.betrag) AS summe
FROM wp_rk_spesen s
JOIN wp_rk_reisen r ON r.id = s.reise_id
WHERE r.status IN ('genehmigt', 'erstattet')
GROUP BY s.spesenart
ORDER BY summe DESC;
```

Der Präfix `wp_` steht für `$wpdb->prefix`; im Code immer `Hbaes_Reisekosten_Db::tabelle()` verwenden.
