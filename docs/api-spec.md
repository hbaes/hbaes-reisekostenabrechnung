# Schnittstellen (API-Spezifikation)

Alle Schnittstellen des Plugins „Reisekostenabrechnung“ nach außen und zwischen den Schichten.
Stand: Version 3.0.2, Schema-Version 14. Das Datenbankschema steht in [architecture.md](architecture.md).

## Inhalt

1. [Überblick](#überblick)
2. [Seiten im Backend (GET)](#seiten-im-backend-get)
3. [Blöcke im Frontend](#blöcke-im-frontend)
4. [Aktionen über admin-post.php](#aktionen-über-admin-postphp)
5. [REST-API](#rest-api)
6. [Downloads](#downloads)
7. [Fehlercodes](#fehlercodes)
8. [WordPress-Hooks](#wordpress-hooks)
9. [Optionen](#optionen)
10. [PHP-Dienste](#php-dienste)
11. [Rechte (Capabilities)](#rechte-capabilities)

## Überblick

Das Plugin hat **keine AJAX-Endpunkte (`admin-ajax.php`) und keine Shortcodes**. Es gibt sieben dynamische Blöcke fürs
Frontend, die Formulare laufen wie im Backend über `admin-post.php`. Ab 2.8.0 schickt `admin/js/ohne-neuladen.js` die
Formulare der Detailseite stattdessen an die [REST-API](#rest-api) (ohne JavaScript bleibt es bei `admin-post.php`):

| Art | Einstieg | Antwort |
|---|---|---|
| Seiten | `wp-admin/admin.php?page=hbaes-reisekosten…` (GET) | HTML |
| Blöcke | Seite mit `hbaes-reisekosten/erfassung`, `…/meine-reisen`, `…/genehmigung`, `…/abrechnung`, `…/uebersicht`, `…/archiv` bzw. `…/dashboard`, Parameter `rk_…` (GET) | HTML |
| Schreibende Aktionen | `wp-admin/admin-post.php` (POST, `action=hbaes_rk_…`) | Redirect (302) zurück auf eine Seite |
| REST-API | `wp-json/hbaes-reisekosten/v1/…` (Cookie-Anmeldung, Header `X-WP-Nonce`) | JSON |
| Downloads | `wp-admin/admin-post.php` (GET mit Nonce) | Datei (PDF, Beleg, CSV) |
| Erweiterung | Actions `hbaes_reisekosten_…` | – |
| PHP | `Plugin::instanz()->holen( Klasse::class )` | Rückgabewert oder `WP_Error` |

Gemeinsame Regeln aller Aktionen:

- **Anmeldung** ist Pflicht (`admin-post.php` ohne Login ruft nur `admin_post_nopriv_…`, das das Plugin nicht registriert).
- **Nonce:** Jede Aktion prüft eine Nonce mit `check_admin_referer()` (Feld `_wpnonce`). Die Nonces sind **pro Objekt**,
  z. B. `hbaes_rk_status_<reise_id>`. Ungültige Nonce → WordPress-Fehlerseite „Der Link ist abgelaufen“ (HTTP 403).
- **Mandant:** Seiten und Listen arbeiten im **aktiven Mandanten** des Benutzers (User-Meta `hbaes_reisekosten_mandant`,
  Umschalter `hbaes_rk_mandant_wechseln`). Aktionen auf eine Reise prüfen die Rechte im Mandanten der Reise.
- **Grundrecht:** Danach `hbaes_rk_erfassen` (Reisen, Positionen, Belege) bzw. das jeweilige Recht (Archiv, CSV, Papierkorb).
  Fehlt es → `wp_die()` mit HTTP 403.
- **Fachliche Rechte** prüfen die Dienste (`Berechtigungen::darf_bearbeiten()`, `darf_wechseln()`, `darf_ansehen()`). Ein
  Verstoß ist kein 403, sondern ein `WP_Error` (`rk_zugriff`), der als Meldung angezeigt und als Warnung protokolliert wird.
- **Antwort:** Nach jedem POST folgt ein Redirect (aus einem Block zurück auf dessen Seite, siehe
  [Blöcke im Frontend](#blöcke-im-frontend)). Meldung (`success`/`error`) und bei Fehlern die Formulareingaben liegen
  im Transient `hbaes_rk_meldung_<benutzer_id>` und werden auf der Zielseite einmal ausgegeben.
- **Eingaben** werden im Handler nur bereinigt (`sanitize_text_field`, `absint` …), geprüft werden sie in
  `Reisen\Validierung`. Zahlen dürfen ein Dezimalkomma haben.

## Seiten im Backend (GET)

Basis-URL: `admin_url( 'admin.php' )`. Seiten ohne passende Capability sind nicht registriert, WordPress antwortet dann mit
**404** (nicht 403).

| `page` | Weitere Parameter | Inhalt | Recht |
|---|---|---|---|
| `hbaes-reisekosten` | `[jahr]` | Dashboard (ab 2.7.0): Kacheln, Erstattungen je Monat und Kostenart, letzte Statuswechsel | `hbaes_rk_erfassen` |
| `hbaes-reisekosten-meine` | – | Meine Reisen (bis 2.6.0 `hbaes-reisekosten` ohne Parameter; `aktion=liste` gilt weiter) | `hbaes_rk_erfassen` |
| `hbaes-reisekosten` | `aktion=ansehen&reise=<id>[&von=genehmigen\|erstatten]` | Detailseite (`von` steuert nur den Zurück-Link) | `darf_ansehen()` |
| `hbaes-reisekosten` | `aktion=bearbeiten&reise=<id>` | Kopfdaten bearbeiten | `darf_bearbeiten()` |
| `hbaes-reisekosten` | `aktion=position&reise=<id>&typ=<typ>[&pos=<id>]` | Position anlegen/bearbeiten, `typ` = `fahrtkosten`, `uebernachtungen`, `spesen` | `darf_bearbeiten()` |
| `hbaes-reisekosten-neu` | – | Neue Reise | `hbaes_rk_erfassen` |
| `hbaes-reisekosten-genehmigen` | `[reiter=erledigt]` | Zu genehmigen (offen/erledigt) | `hbaes_rk_genehmigen` |
| `hbaes-reisekosten-erstatten` | `[reiter=erstattet]` | Zu erstatten (offen/erstattet) | `hbaes_rk_erstatten` |
| `hbaes-reisekosten-uebersicht` | `[status][&jahr][&antragsteller][&paged]` | Übersicht | genehmigen, erstatten oder verwalten |
| `hbaes-reisekosten-archiv` | wie Übersicht | Archiv, Jahresabschluss | wie Übersicht |
| `hbaes-reisekosten-papierkorb` | – | Papierkorb | `hbaes_rk_verwalten` |
| `hbaes-reisekosten-protokoll` | `[s][&stufe][&bereich][&paged]` | Protokoll, seitenweise, Suche in der Meldung, Filter nach Stufe/Bereich (aktiver Mandant, übergreifende Einträge nur mit `hbaes_rk_mandanten_verwalten`) | `hbaes_rk_verwalten` |
| `hbaes-reisekosten-ueber` | – | Über: Version, Leistungen, Ablauf, Rollen, eigene Rechte im aktiven Mandanten, Neuerungen (ab 2.9.0) | `hbaes_rk_erfassen` |
| `hbaes-reisekosten-mandanten` | `[mandant=<id>]` | Mandanten: Liste bzw. Bearbeiten (Name, Rollen der Benutzer, Backups, Löschen) | `hbaes_rk_mandanten_verwalten` |
| `hbaes-reisekosten-einstellungen` | – | Einstellungen des aktiven Mandanten (Settings API, speichert über `options.php`) | `hbaes_rk_verwalten` |

Filter der Übersicht/des Archivs: `status` (Wert aus [Wertelisten](architecture.md#wertelisten), sonst ignoriert),
`jahr` (Jahr des Reisebeginns), `antragsteller` (Benutzer-ID), `paged` (ab 1). Einträge je Seite: Einstellung des
Benutzers unter *Ansicht anpassen* (User-Meta `hbaes_reisekosten_pro_seite`, Standard 20, 5 bis 500), gilt auch für das
Protokoll und das Blättern im Browser.

Der **Deep Link** in den E-Mails ist die Detailseite:
`admin.php?page=hbaes-reisekosten&aktion=ansehen&reise=<id>&von=genehmigen|erstatten`.

URLs im Code immer über `ReisenSeite::url( array( 'aktion' => 'ansehen', 'reise' => $id ) )` bauen.

## Blöcke im Frontend

| Block | Startansicht | Recht |
|---|---|---|
| `hbaes-reisekosten/erfassung` („Reisekosten: Erfassung“) | Formular „Neue Reise“ | angemeldet und `hbaes_rk_erfassen` |
| `hbaes-reisekosten/meine-reisen` („Reisekosten: Meine Reisen“) | Liste der eigenen Reisen | angemeldet und `hbaes_rk_erfassen` |
| `hbaes-reisekosten/genehmigung` („Reisekosten: Genehmigung“, ab 2.1.0) | Liste „Reisen genehmigen“ (Reiter Offen/Erledigt) | angemeldet und `hbaes_rk_genehmigen` |
| `hbaes-reisekosten/abrechnung` („Reisekosten: Abrechnung“, ab 2.2.0) | Liste „Reisen erstatten“ (Reiter Offen/Erstattet) | angemeldet und `hbaes_rk_erstatten` |
| `hbaes-reisekosten/uebersicht` („Reisekosten: Übersicht“, ab 2.3.0) | Übersicht aller sichtbaren Reisen mit Filtern | angemeldet und `hbaes_rk_genehmigen`, `hbaes_rk_erstatten` oder `hbaes_rk_verwalten` |
| `hbaes-reisekosten/dashboard` („Reisekosten: Dashboard“, ab 2.7.0) | Dashboard wie im Backend, ohne Links ins Backend; Jahr über `rk_jahr` | angemeldet und `hbaes_rk_erfassen` |
| `hbaes-reisekosten/archiv` („Reisekosten: Archiv“, ab 2.4.0) | Jahresabschluss, archivierte Jahre, archivierte Reisen mit Filtern | wie „Übersicht“ (Jahresabschluss: `darf_archivieren()`, Wieder öffnen: `darf_archiv_oeffnen()`) |

Alle stehen im Inserter in der Kategorie „Reisekosten“ (`hbaes-reisekosten`, ab 2.4.1) und sind dynamisch (`supports.multiple = false`) mit dem Attribut `mandant` (Zahl, `0` = aktiver Mandant des Besuchers;
Auswahl im Editor in der Seitenleiste). Das Recht wird in diesem Mandanten geprüft, neue Reisen landen dort. Nicht angemeldet: Hinweis mit Link auf
`wp_login_url()` (zurück auf dieselbe Ansicht); ohne Recht: Hinweis „Keine Berechtigung“. In „Erfassung“ und „Meine Reisen“ sind
nur **eigene** Reisen sichtbar, auch für Genehmiger und Admins. „Genehmigung“ und „Abrechnung“ zeigen nur ihre Liste und
die Detailansicht (andere Ansichten führen zur Liste) für Reisen des Block-Mandanten, nicht archiviert, eigene nur mit
`hbaes_rk_vier_augen_aufheben`: „Genehmigung“ ab „eingereicht“ (Genehmigen, Ablehnen), „Abrechnung“ nur genehmigte und
erstattete (Erstatten mit Zahlungsweg). „Übersicht“ zeigt dieselbe Liste wie die Backend-Seite (Sichtbarkeit nach
`sichtbarkeit_sql()`, eigene Reisen eingeschlossen, ohne archivierte) mit Filtern, Seitennavigation und CSV-Export, die
Detailansicht ohne Bearbeiten. „Archiv“ zeigt dasselbe wie die Archivseite, die Detailansicht nur für archivierte Reisen.
Welche Buttons erscheinen, entscheidet wie im Backend `darf_wechseln()`. Seiten mit einem der Blöcke senden `nocache_headers()` und setzen
`DONOTCACHEPAGE`.

Ansichten über GET-Parameter auf der Seite des Blocks (Präfix `rk_` gegen Kollisionen mit WordPress-Query-Variablen):

| Parameter | Werte | Backend-Entsprechung |
|---|---|---|
| `rk_aktion` | `liste`, `neu`, `ansehen`, `bearbeiten`, `position` (leer = Startansicht) | `aktion` bzw. Seite „Neue Reise“ |
| `rk_reise` | Reise-ID | `reise` |
| `rk_typ` | `fahrtkosten`, `uebernachtungen`, `spesen` | `typ` |
| `rk_pos` | Positions-ID | `pos` |
| `rk_reiter` | `erledigt` (Block „Genehmigung“) bzw. `erstattet` (Block „Abrechnung“), leer = Offen | `reiter` |
| `rk_status`, `rk_jahr`, `rk_antragsteller`, `rk_seite` | Filter und Seite (Blöcke „Übersicht“ und „Archiv“) | `status`, `jahr`, `antragsteller`, `paged` |

Beispiel: `https://example.org/reisekosten/?rk_aktion=ansehen&rk_reise=12`.

**Rücksprung nach dem POST:** Jedes Formular im Block enthält das versteckte Feld `rk_ziel` mit der Adresse der Seite.
`ReisenAktionen` leitet nach der Aktion dorthin zurück (`ReisenSeite::frontend_ziel()`): Detail-, Bearbeiten- und
Positionsansicht samt Anker bleiben erhalten, „Neue Reise“ wird `rk_aktion=neu`, alles andere die Startansicht.
`rk_ziel` wird nur angenommen, wenn es auf denselben Host wie `home_url()` und nicht in `wp-admin` zeigt; sonst gilt das
Backend-Ziel. Download-Links (PDF, Belege) sind dieselben wie im Backend.

## Aktionen über admin-post.php

Alle als `POST` an `admin_url( 'admin-post.php' )` mit `action` und `_wpnonce`.

### Reisen

| `action` | Nonce | Felder | Dienst | Redirect bei Erfolg |
|---|---|---|---|---|
| `hbaes_rk_reise_speichern` | `hbaes_rk_reise_speichern` | `reise_id` (0 = neu), `mandant_id` (nur bei neu, sonst aktiver Mandant), `zweck`*, `reiseziel`*, `mitreisende`, `beginn`*, `ende`* (`YYYY-MM-DDTHH:MM`, lokale Zeit), `bemerkung` | `ReiseService::anlegen()` / `aktualisieren()` | Detailseite |
| `hbaes_rk_reise_loeschen` | `hbaes_rk_reise_loeschen_<reise_id>` | `reise_id` | `ReiseService::loeschen()` | Meine Reisen |
| `hbaes_rk_status` | `hbaes_rk_status_<reise_id>` | `reise_id`, `neu`, `grund` (Pflicht bei `abgelehnt`), `erstattet_auf` (Pflicht bei `erstattet`), `erstattung_bemerkung` (Pflicht bei `sonstiges`) | `ReiseService::status_wechseln()` | Detailseite bzw. nach Genehmigen/Ablehnen die Liste „Zu genehmigen“, nach Erstatten „Zu erstatten“ |

`*` = Pflichtfeld. Statuswerte für `neu`:

| von → `neu` | Wer | Hinweis |
|---|---|---|
| `entwurf` → `eingereicht` | Ersteller | |
| `eingereicht` → `entwurf` | Ersteller | Zurückziehen |
| `eingereicht` → `genehmigt` / `abgelehnt` | `hbaes_rk_genehmigen`, nicht eigene Reise (außer `hbaes_rk_vier_augen_aufheben`) | `abgelehnt` ist endgültig |
| `genehmigt` → `erstattet` | `hbaes_rk_erstatten`, nicht eigene Reise (außer `hbaes_rk_vier_augen_aufheben`) | `erstattet_auf` = `ueberweisung`, `bar`, `verrechnung`, `sonstiges` |

Der Wechsel läuft mit `WHERE status = <alt>`; hat jemand anderes die Reise inzwischen geändert, kommt `rk_konflikt`.

### Positionen

| `action` | Nonce | Felder | Dienst |
|---|---|---|---|
| `hbaes_rk_position_speichern` | `hbaes_rk_position_speichern_<reise_id>` | `reise_id`, `typ`, `pos_id` (0 = neu), Felder je Typ (siehe unten), `beleg_id` (optional, Beleg derselben Reise) | `PositionService::position_speichern()` |
| `hbaes_rk_position_loeschen` | `hbaes_rk_position_loeschen_<typ>_<pos_id>` | `reise_id`, `typ`, `pos_id` | `PositionService::position_loeschen()` |
| `hbaes_rk_mahlzeiten_speichern` | `hbaes_rk_mahlzeiten_<reise_id>` | `reise_id`, `mahlzeiten[<YYYY-MM-DD>][fruehstueck\|mittagessen\|abendessen]=1` (fehlend = nicht gestellt) | `PositionService::mahlzeiten_speichern()` |

Felder je `typ`:

| `typ` | Felder |
|---|---|
| `fahrtkosten` | `datum`*, `verkehrsmittel`* (siehe [Wertelisten](architecture.md#wertelisten)), `strecke`*, `kilometer` (Pflicht bei `pkw_privat`/`motorrad_privat`, der Betrag wird dann serverseitig berechnet), `betrag` (sonst Pflicht) |
| `uebernachtungen` | `datum`*, `naechte`* (≥ 1), `unterkunft`*, `betrag`*, `fruehstueck_inklusive` (1/leer). Abgelehnt mit `rk_kostenart`, wenn `uebernachtungen_abrechnen` aus ist |
| `spesen` | `datum`*, `spesenart_wahl` (Name einer vordefinierten Spesenart, Groß-/Kleinschreibung egal, oder `sonstige`/leer). Bei einer Art: `menge`* (> 0), Betrag = Menge × Einzelpreis. Bei „Sonstige“: `spesenart`* (Freitext), `betrag`* (> 0) |

Verpflegungstage sind kein `typ` dieser Aktionen: Sie entstehen aus Beginn und Ende der Reise, erfasst werden nur die
gestellten Mahlzeiten. Ist `verpflegung_abrechnen` aus, lehnt `mahlzeiten_speichern` mit `rk_kostenart` ab.

### Belege

| `action` | Nonce | Felder | Dienst |
|---|---|---|---|
| `hbaes_rk_beleg_hochladen` | `hbaes_rk_beleg_hochladen_<reise_id>` | `reise_id`, Datei `beleg` (`multipart/form-data`; PDF, JPG, PNG, höchstens 10 MB), `beschreibung` | `BelegService::hochladen()` |
| `hbaes_rk_beleg_loeschen` | `hbaes_rk_beleg_loeschen_<beleg_id>` | `reise_id`, `beleg_id` | `BelegService::loeschen()` |

### Übersicht, Archiv, Papierkorb

| `action` | Methode | Nonce | Felder | Recht |
|---|---|---|---|---|
| `hbaes_rk_archivieren` | POST | `hbaes_rk_archivieren_<jahr>` | `jahr`, `mandant` (ab 2.4.0, sonst aktiver), `rk_ziel` (aus dem Block) | `darf_archivieren()` (erstatten oder verwalten) im Mandanten |
| `hbaes_rk_archiv_oeffnen` | POST | `hbaes_rk_archiv_oeffnen_<jahr>` | `jahr`, `mandant`, `rk_ziel` | `darf_archiv_oeffnen()` (verwalten) im Mandanten |
| `hbaes_rk_wiederherstellen` | POST | `hbaes_rk_wiederherstellen_<reise_id>` | `reise_id` | `darf_papierkorb()` (verwalten) |
| `hbaes_rk_csv` | GET | `hbaes_rk_csv` | siehe [Downloads](#downloads) | `darf_uebersicht()` |

Alle im aktiven Mandanten; Jahresabschluss und Wieder öffnen im Mandanten aus dem Feld `mandant`, CSV aus dem Parameter `mandant`.

### Mandanten

Alle POST, Recht `hbaes_rk_mandanten_verwalten`, Redirect auf *Mandanten*.

| `action` | Nonce | Felder | Dienst |
|---|---|---|---|
| `hbaes_rk_mandant_wechseln` | `hbaes_rk_mandant_wechseln` | `mandant` (nur Mandanten mit Rechten; jeder angemeldete Benutzer) | `Kontext::setzen()` |
| `hbaes_rk_mandant_speichern` | `hbaes_rk_mandant_speichern_<id>` | `mandant_id` (0 = neu), `name`* (höchstens 100 Zeichen, eindeutig) | `MandantService::anlegen()` / `umbenennen()` |
| `hbaes_rk_mandant_loeschen` | `hbaes_rk_mandant_loeschen_<id>` | `mandant_id` (nicht 1, ohne Reisen) | `MandantService::loeschen()` |
| `hbaes_rk_mandant_rollen` | `hbaes_rk_mandant_rollen_<id>` | `mandant_id`, `benutzer[]`, `rollen[<benutzer_id>][nutzer\|genehmiger\|abrechnung\|admin\|supervisor]=1` | `MandantService::rollen_setzen()` |
| `hbaes_rk_mandant_backup` | `hbaes_rk_mandant_backup_<id>` | `mandant_id` | `MandantService::backup_erstellen()` |
| `hbaes_rk_mandant_restore` | `hbaes_rk_mandant_restore_<quelle>_<backup>` | `quelle` (Mandant im Backup-Ordner), `backup` (Ordnername) | `MandantService::backup_wiederherstellen()` |
| `hbaes_rk_mandanten_uebernehmen` | `hbaes_rk_mandanten_uebernehmen` | `quelle` (Kennung), `liste` (nur Textliste), `eintrag[<i>][schluessel\|aktion\|name\|nutzer]` (`aktion` = `neu`, `ignorieren` oder Mandanten-ID) | `MandantService::uebernehmen()` |
| `hbaes_rk_mandant_zuordnung` | `hbaes_rk_mandant_zuordnung_<id>` | `mandant_id`, `regeln[<i>][eintrag]` (`<Quelle>\|<Schlüssel>`), `regeln[<i>][art]`, `regeln[<i>][entfernen]` | `MandantService::zuordnung_speichern()` (danach Abgleich) |
| `hbaes_rk_mandant_abgleichen` | `hbaes_rk_mandant_abgleichen_<id>` | `mandant_id` | `MandantService::abgleichen()` |

Die Ansicht „Mandanten übernehmen“ ist `admin.php?page=hbaes-reisekosten-mandanten&uebernehmen=1&quelle=<Kennung>[&vorauswahl=neu]`
(GET); die Textliste kommt per POST mit Feld `liste` und Nonce `hbaes_rk_mandanten_liste`, weil sie für eine URL zu lang sein kann.
Kennungen der Quellen: `azure` (Rollen `azure_…`), `rollen` (übrige Rollen ohne Administrator und Reisekosten-Rollen),
`taxonomie:<Name>` (Taxonomien mit `show_ui`), `liste` sowie eigene Quellen.

## REST-API

Namespace `hbaes-reisekosten/v1` (ab 2.8.0, `Rest\RestApi`). Gedacht für die Detailseite ohne Neuladen, nicht als
allgemeine Schnittstelle: Es gibt nur die Aktionen dieser Seite und das Lesen ihres Stands.

- **Anmeldung:** Cookie der WordPress-Anmeldung plus REST-Nonce im Header `X-WP-Nonce` (`wp_create_nonce( 'wp_rest' )`,
  das Skript bekommt sie in `window.hbaesRkRest`). **Kein** Feld `_wpnonce` mitschicken: WordPress zieht es dem Header vor.
- **Grundrecht** (`permission_callback`): angemeldet und in irgendeinem Mandanten `hbaes_rk_erfassen`, sonst 401/403.
- **Fachliche Rechte, Prüfung und Protokoll** wie bei den Formularen: die Endpunkte rufen dieselben Dienste auf.
- **Eingaben** wie die Formularfelder (siehe [Aktionen über admin-post.php](#aktionen-über-admin-postphp)), als
  Formulardaten (`multipart/form-data` oder `application/x-www-form-urlencoded`) oder JSON.

| Methode | Route | Felder | Dienst |
|---|---|---|---|
| GET | `/reisen/<id>` | – | Stand der Reise (nur mit `darf_ansehen()`, sonst 404) |
| POST | `/reisen/<id>/status` | `neu`, `grund`, `erstattet_auf`, `erstattung_bemerkung` | `ReiseService::status_wechseln()` |
| POST | `/reisen/<id>/positionen/<typ>` | Felder je Typ | `PositionService::position_speichern()` (neu) |
| POST, PUT, PATCH | `/reisen/<id>/positionen/<typ>/<pos>` | Felder je Typ | `PositionService::position_speichern()` (ändern) |
| DELETE | `/reisen/<id>/positionen/<typ>/<pos>` | – | `PositionService::position_loeschen()` |
| POST, PUT, PATCH | `/reisen/<id>/mahlzeiten` | `mahlzeiten[<YYYY-MM-DD>][fruehstueck\|mittagessen\|abendessen]=1` | `PositionService::mahlzeiten_speichern()` |
| POST | `/reisen/<id>/belege` | Datei `beleg` (`multipart/form-data`), `beschreibung` | `BelegService::hochladen()` |
| DELETE | `/reisen/<id>/belege/<beleg>` | – | `BelegService::loeschen()` |

Antwort bei Erfolg (HTTP 200):

```json
{
  "meldung": "Position gespeichert.",
  "reise": {
    "id": 12, "mandant": 1, "zweck": "Lehrgang", "status": "entwurf", "status_text": "Entwurf",
    "archiviert": false, "bearbeitbar": true, "belege": 2,
    "summen": { "fahrtkosten": 30, "verpflegung": 28, "uebernachtungen": 0, "spesen": 20, "gesamt": 78 }
  }
}
```

`reise` ist `null`, wenn der Benutzer die Reise nach der Aktion nicht mehr sehen darf. Fehler kommen im üblichen
WordPress-Format (`code`, `message`, `data.status`) mit den [Fehlercodes](#fehlercodes): `rk_zugriff` → 403,
`rk_nicht_gefunden` → 404, `rk_konflikt` → 409, `rk_datenbank` → 500, alle anderen → 400.

### Endpunkte der neuen Oberfläche (ab 3.0.0)

`Rest\AppApi`, gleiche Anmeldung und dasselbe Grundrecht. Gelesen wird immer im **aktiven Mandanten** des Benutzers
(wie die klassischen Seiten); eine einzelne Reise im Mandanten der Reise. Lesemethoden prüfen das Recht der Ansicht selbst.

| Methode | Route | Parameter / Felder | Antwort |
|---|---|---|---|
| GET | `/kontext` | – | aktiver Mandant, Rechte (`erfassen`, `genehmigen`, `erstatten`, `uebersicht`, `archivieren`, `archiv_oeffnen`), Überschriften je Ansicht, Wertelisten (Status, Erstattungswege, Verkehrsmittel), Einträge je Seite |
| GET | `/reisen` | `ansicht` = `meine` \| `genehmigen` \| `erstatten` \| `uebersicht` \| `archiv`; `reiter` (`erledigt` bzw. `erstattet`); bei Übersicht/Archiv `status`, `jahr`, `antragsteller`, `seite` | `reisen[]`, `anzahl`, `summe`; Arbeitslisten zusätzlich `offen`, Übersicht/Archiv `seite`, `seiten`, `filter`, `optionen`, `csv`; Archiv `abschluss` (Kandidaten, Archivjahre, Rechte). Ohne Recht der Ansicht 403 |
| POST | `/reisen` | Kopffelder wie `hbaes_rk_reise_speichern` (`zweck`, `reiseziel`, `mitreisende`, `beginn`, `ende`, `bemerkung`) | 201, `{ meldung, id, reise }` (`ReiseService::anlegen()` im aktiven Mandanten) |
| PUT, PATCH | `/reisen/<id>` | Kopffelder | `ReiseService::aktualisieren()` |
| DELETE | `/reisen/<id>` | – | `ReiseService::loeschen()` (Papierkorb), `reise` = `null` |
| GET | `/reisen/<id>/detail` | – | alles für die Detailseite: Kopfdaten, Summen, erlaubte Aktionen (`darf_wechseln()`), Hinweise, Positionen je Kostenart, Belege mit Download-Link, PDF-Link, Formularwerte (Zeitraum, km-Sätze, Spesenarten, Schalter). Ohne `darf_ansehen()` 404 |
| GET | `/dashboard` | `jahr` | Kacheln, Erstattungen je Monat, Kostenarten, letzte Statuswechsel (`Kennzahlen`) |
| POST | `/archiv/<jahr>` | – | `Archiv::archivieren()`, `{ meldung, anzahl }` |
| DELETE | `/archiv/<jahr>` | – | `Archiv::archiv_oeffnen()` |

Links mit Nonce (PDF, Belege, CSV) kommen nicht HTML-kodiert (`&` statt `&amp;`).

## Downloads

GET-Links, die Nonce steckt in `_wpnonce` (über `wp_nonce_url()` erzeugt).

| `action` | Parameter | Nonce | Antwort |
|---|---|---|---|
| `hbaes_rk_pdf` | `reise=<id>` | `hbaes_rk_pdf_<id>` | `application/pdf`, Abrechnung mit Belegen als Anlage, nur mit `darf_ansehen()` |
| `hbaes_rk_beleg_herunterladen` | `beleg=<id>` | `hbaes_rk_beleg_<id>` | Belegdatei mit gespeichertem MIME-Typ, nur mit `darf_ansehen()` der Reise |
| `hbaes_rk_csv` | `bereich=uebersicht\|archiv`, `mandant` (ab 2.3.0; fehlt er, gilt der aktive Mandant), Filter wie die Seite (`status`, `jahr`, `antragsteller`) | `hbaes_rk_csv` | `text/csv`, UTF-8 mit BOM, Semikolon, Dezimalkomma, alle Treffer des Mandanten ohne Seitenbegrenzung, Spalte „Mandant“; Recht `darf_uebersicht()` in diesem Mandanten |

CSV: Freitext läuft durch `csv_text()` (Schutz vor CSV-Injection), jeder Export wird protokolliert (Bereich `export`).

## Fehlercodes

Schreibende Dienste geben bei Fehlern ein `WP_Error` zurück (`Reisen\Fehler` erzeugt die gemeinsamen):

| Code | Bedeutung |
|---|---|
| `rk_zugriff` | Aktion nicht erlaubt (Rechte, Status, Archiv). Wird als Warnung im Bereich `zugriff` protokolliert |
| `rk_nicht_gefunden` | Reise, Position oder Beleg existiert nicht (oder ist gelöscht) |
| `rk_konflikt` | Reise wurde parallel geändert (Statuswechsel mit `WHERE status = <alt>` ohne Treffer) |
| `rk_eingabe` | Eingabe ungültig (Pflichtfeld, Datum, Zeitraum, Betrag …), Meldung im Klartext |
| `rk_grund` | Ablehnung ohne Begründung |
| `rk_typ` | unbekannter Positionstyp |
| `rk_kostenart` | Kostenart per Einstellung abgeschaltet (Übernachtungen, Mahlzeiten) |
| `rk_beleg` | gewählter Beleg gehört nicht zur Reise |
| `rk_upload` | Upload fehlgeschlagen (Typ, Größe, Datei, Ordner) |
| `rk_jahr` | Archivjahr ungültig (z. B. Zukunft) |
| `rk_archiv_leer` | nichts zu archivieren bzw. zu öffnen |
| `rk_datenbank` | Datenbankfehler (wird als Fehler protokolliert) |

## WordPress-Hooks

### Vom Plugin ausgelöst

| Hook | Parameter | Wann |
|---|---|---|
| `hbaes_reisekosten_status_geaendert` (Action) | `int $reise_id`, `string $alt`, `string $neu`, `int $benutzer_id` | nach jedem erfolgreichen Statuswechsel in `ReiseService::status_wechseln()`. Nutzt `Benachrichtigungen` für die E-Mails |
| `hbaes_reisekosten_protokolliert` (Action) | `int $log_id`, `string $stufe`, `string $bereich` | nach jedem Eintrag in `hbaes_rk_log` (`info`, `warnung`, `fehler`) |
| `hbaes_reisekosten_wartung` (Cron, täglich) | – | alte Backups, Protokolleinträge > 90 Tage, Papierkorb > 30 Tage, Rollen-Abgleich aller Mandanten |
| `hbaes_reisekosten_mandanten_quellen` (Filter) | `array<string, Quelle> $quellen` (Kennung → Objekt mit `Mandanten\Quellen\Quelle`) | beim Zusammenstellen der Quellen für „Mandanten übernehmen“ und das Rollen-Mapping. Ungültige Einträge werden ignoriert, Kennung `[a-z0-9_:-]{1,64}` |

Beispiel: eigene Reaktion auf eine Genehmigung

```php
add_action(
	'hbaes_reisekosten_status_geaendert',
	function ( int $reise_id, string $alt, string $neu, int $benutzer_id ): void {
		if ( 'genehmigt' === $neu ) {
			// z. B. an ein Buchhaltungssystem melden.
		}
	},
	10,
	4
);
```

### Vom Plugin genutzt

| Hook | Zweck |
|---|---|
| `plugins_loaded` | `Schema::schema_pruefen()` (Schema-Update nach Plugin-Update) |
| `init` | Textdomain laden, Cron einplanen |
| `admin_menu`, `admin_init`, `admin_enqueue_scripts`, `admin_notices` | Menü, Settings API, `reisen.js`, Hinweise |
| `admin_post_hbaes_rk_*` | Aktionen (siehe oben) |
| `option_page_capability_hbaes_reisekosten_einstellungen` | Einstellungen mit `hbaes_rk_verwalten` statt `manage_options` speichern |
| `updated_option`, `added_option` | Sätze und Spesenarten aller Mandanten: Protokoll, Entwürfe des Mandanten an die Kostenarten-Schalter angleichen (beide Hooks nötig, siehe CLAUDE.md) |
| `user_has_cap` | Rechte des aktiven Mandanten als Rechte ohne Kennung (`Kontext::rechte_im_mandanten()`) |
| `all_admin_notices` | Umschalter des aktiven Mandanten auf den Reisekosten-Seiten |
| `enqueue_block_editor_assets` | Mandantenliste für die Auswahl in den Blöcken |
| `hbaes_azuresync_abgeschlossen` | nach jedem Abgleich von Azure-Sync die Rollen aller Mandanten an die Gruppen angleichen (`Zuordnungen::abgleichen()`) |
| `add_user_role`, `remove_user_role`, `delete_user` | Protokoll von Rollenänderungen und gelöschten Benutzern mit Reisen |
| `members_register_cap_groups`, `members_register_caps`, `members_register_role_groups` | Gruppe „Reisekosten“ im Rollen-Editor von Members |

## Optionen

| Option | Format | Lesen über |
|---|---|---|
| `hbaes_reisekosten_saetze` (Standard-Mandant), `…_saetze_m<id>` | Array Schlüssel → Zahl (Schalter als 1/0), Standardwerte in `Saetze::standard()` | `Saetze::alle()`, `kuerzung()`, `verpflegung_abrechnen()`, `uebernachtungen_abrechnen()`, `spesen_nur_im_reisezeitraum()`, `benachrichtigung( $ereignis )` |
| `hbaes_reisekosten_spesenarten` (Standard-Mandant), `…_spesenarten_m<id>` | Liste von `array( 'name' => string, 'preis' => float )` | `Spesenarten::alle()`, `finden()` |
| `hbaes_reisekosten_zuordnung_m<id>` (alle Mandanten, auch 1) | `array( 'quelle', 'schluessel', 'regeln' => array( array( 'quelle', 'schluessel', 'art' ) ), 'abgleich' )` | `Zuordnungen::daten()` |
| `hbaes_reisekosten_schema_version` | String | `Schema` |

Alle Schlüssel mit Bedeutung: [architecture.md → Optionen und Transients](architecture.md#optionen-und-transients).
Werte lassen sich wie bei jeder WordPress-Option per `option_<name>`-Filter überschreiben (so arbeiten auch die Tests).

## PHP-Dienste

Zugriff: `$dienst = \Hbaes\Reisekosten\Plugin::instanz()->holen( Klasse::class );`. Die Klassen haben
Konstruktor-Injektion, der Container erzeugt eine geteilte Instanz je Klasse. Schreibende Methoden prüfen die Rechte des
übergebenen Benutzers selbst, protokollieren und liefern bei Fehlern `WP_Error`.

### Lesen

| Methode | Rückgabe |
|---|---|
| `ReiseRepository::holen( int $id, bool $auch_geloescht = false )` | `?object` (Zeile aus `hbaes_rk_reisen`) |
| `ReiseRepository::fuer_benutzer( int $benutzer_id )` | `object[]` eigene Reisen |
| `ReiseRepository::nach_status( array $status, int $ausser_benutzer, … )` | `object[]` für Arbeitslisten (ohne archivierte) |
| `ReiseRepository::suchen( array $filter, int $benutzer_id, bool $archiv, int $seite, int $pro_seite )` | `array{reisen: object[], anzahl: int, summe: float}`, gefiltert nach Sichtbarkeit |
| `ReiseRepository::export_zeilen( … )` | `Generator` der CSV-Zeilen, blockweise |
| `ReiseRepository::positionen( string $typ, int $reise_id )` | `object[]`, sortiert nach `datum, id` |
| `ReiseRepository::position_holen( string $typ, int $id )` | `?object` |
| `ReiseRepository::summen( int $reise_id )` | `array` mit `fahrtkosten`, `verpflegung`, `uebernachtungen`, `spesen`, `gesamt` (float) |
| `ReiseRepository::dauer( object $reise )` | Minuten |
| `BelegRepository::fuer_reise( int $reise_id )`, `holen( int $id )` | Belege |
| `Papierkorb::papierkorb( int $mandant )` | gelöschte Reisen des Mandanten |
| `MandantRepository::alle()`, `holen( int $id )`, `name( int $id )` | Mandanten |
| `Kontext::aktiv( int $benutzer_id )`, `mandanten_fuer( int $benutzer_id )` | aktiver Mandant, Mandanten mit Rechten |
| `Archiv::archiv_kandidaten()`, `archivjahre()` | Jahre für den Jahresabschluss |
| `Kennzahlen::kacheln()`, `jahr()`, `jahre()`, `aktivitaeten()` (Benutzer, Mandant) | Zahlen des Dashboards, bereits nach Sichtbarkeit gefiltert |

Lesemethoden prüfen **keine** Rechte. Vor der Ausgabe an einen Benutzer `Berechtigungen::darf_ansehen()` aufrufen bzw. in
Listen `sichtbarkeit_sql()` verwenden (das macht `suchen()` selbst).

### Schreiben

| Methode | Erfolg |
|---|---|
| `ReiseService::anlegen( array $eingabe, int $benutzer_id )` | `int` neue Reise-ID |
| `ReiseService::aktualisieren( int $id, array $eingabe, int $benutzer_id )` | `true` |
| `ReiseService::loeschen( int $id, int $benutzer_id )` | `true` (Papierkorb) |
| `ReiseService::status_wechseln( int $id, string $neu, int $benutzer_id, string $grund = '', array $erstattung = array() )` | `true`, danach Action `hbaes_reisekosten_status_geaendert` |
| `ReiseService::entwuerfe_angleichen( ?array $nur = null )` | `int` Anzahl geänderter Entwürfe |
| `PositionService::position_speichern( string $typ, int $reise_id, array $eingabe, int $benutzer_id, int $position_id = 0 )` | `int` Positions-ID |
| `PositionService::position_loeschen( string $typ, int $reise_id, int $position_id, int $benutzer_id )` | `true` |
| `PositionService::mahlzeiten_speichern( int $reise_id, array $auswahl, int $benutzer_id )` | `true`, `$auswahl[<datum>][<mahlzeit>] = bool` |
| `BelegService::hochladen( int $reise_id, array $datei, string $beschreibung, int $benutzer_id )` | `int` Beleg-ID (`$datei` wie ein Eintrag aus `$_FILES`) |
| `BelegService::ablegen( int $reise_id, string $quelle, string $originalname, string $beschreibung, int $benutzer_id )` | `int` Beleg-ID (Datei vom Server, z. B. Import) |
| `BelegService::loeschen( int $reise_id, int $id, int $benutzer_id )` | `true` |
| `Archiv::archivieren( int $jahr, int $benutzer_id )`, `archiv_oeffnen( int $jahr, int $benutzer_id )` | `int` Anzahl Reisen |
| `Papierkorb::wiederherstellen( int $id, int $benutzer_id )` | `true` |
| `MandantService::anlegen( string $name, int $benutzer_id )` | `int` Mandanten-ID (legt die Rollen an) |
| `MandantService::umbenennen( int $id, string $name, int $benutzer_id )`, `loeschen( int $id, int $benutzer_id )` | `true` |
| `MandantService::rollen_setzen( int $id, int $benutzer, array $arten, int $benutzer_id )` | `true` |
| `MandantService::backup_erstellen( int $id, int $benutzer_id )` | `string` Name des Backups |
| `MandantService::backup_wiederherstellen( int $quelle, string $name, int $benutzer_id )` | `int` Mandanten-ID |
| `MandantService::uebernehmen( string $kennung, array $auswahl, int $benutzer_id, string $text = '' )` | `array{angelegt, verknuepft, fehler}` |
| `MandantService::zuordnung_speichern( int $id, array $regeln, int $benutzer_id )` | `array{verworfen, vergeben, entzogen, unvollstaendig}` |
| `MandantService::abgleichen( int $id, int $benutzer_id )`, `Zuordnungen::abgleichen( ?int $nur, string $ausloeser )` (ohne Rechteprüfung, Cron/Azure-Sync) | `array{vergeben, entzogen, unvollstaendig}` |

Beispiel: Reise per Code anlegen und einreichen

```php
use Hbaes\Reisekosten\Plugin;
use Hbaes\Reisekosten\Reisen\ReiseService;

$dienst = Plugin::instanz()->holen( ReiseService::class );
$id     = $dienst->anlegen(
	array(
		'zweck'     => 'Lehrgang',
		'reiseziel' => 'München',
		'beginn'    => '2026-03-02T08:00',
		'ende'      => '2026-03-03T18:00',
	),
	$benutzer_id
);
if ( ! is_wp_error( $id ) ) {
	$ergebnis = $dienst->status_wechseln( $id, 'eingereicht', $benutzer_id );
}
```

### Rechte

| Methode | Bedeutung |
|---|---|
| `Berechtigungen::kann( int $benutzer_id, string $cap, int $mandant )` | Recht im Mandanten (mit Kennung oder ohne Kennung = alle Mandanten) |
| `Berechtigungen::darf_ansehen( object $reise, int $benutzer_id )` | Leserecht (gleiche Regel als SQL: `sichtbarkeit_sql()`) |
| `Berechtigungen::darf_bearbeiten( object $reise, int $benutzer_id )` | nur Ersteller, nur Entwurf, nicht archiviert |
| `Berechtigungen::darf_wechseln( object $reise, string $neu, int $benutzer_id )` | Statusübergang inkl. Vier-Augen-Prinzip |
| `Berechtigungen::darf_uebersicht()`, `darf_archivieren()`, `darf_archiv_oeffnen()`, `darf_papierkorb()` | Zugriff auf die jeweiligen Seiten |

## Rechte (Capabilities)

Die Rechte gibt es je Mandant mit Kennung (`Rollen::cap( $cap, $mandant )` → `hbaes_rk_m<id>_erfassen` …) und ohne Kennung
(gelten in allen Mandanten, nur WordPress-Administratoren und „Reisekosten: Admin (alle Mandanten)“).

| Capability | Konstante | Erlaubt |
|---|---|---|
| `hbaes_rk_mandanten_verwalten` | `Rollen::CAP_MANDANTEN` | Mandanten anlegen, umbenennen, löschen, Benutzer zuordnen, Backups je Mandant (nur ohne Kennung) |
| `hbaes_rk_erfassen` | `Rollen::CAP_ERFASSEN` | eigene Reisen erfassen, einreichen, zurückziehen |
| `hbaes_rk_genehmigen` | `Rollen::CAP_GENEHMIGEN` | fremde Reisen genehmigen oder ablehnen |
| `hbaes_rk_erstatten` | `Rollen::CAP_ERSTATTEN` | genehmigte Reisen erstatten, Jahresabschluss |
| `hbaes_rk_verwalten` | `Rollen::CAP_VERWALTEN` | Einstellungen, Protokoll, Papierkorb, Archivjahr öffnen, alle Reisen außer Entwürfen lesen |
| `hbaes_rk_vier_augen_aufheben` | `Rollen::CAP_VIER_AUGEN_AUFHEBEN` | eigene Reisen genehmigen, ablehnen, erstatten (nur Rolle Supervisor) |

Rollen und Sichtbarkeit: [architecture.md → Workflow und Rechte](architecture.md#workflow-und-rechte).
