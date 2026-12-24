# hbaes Reisekostenabrechnung

Erfassung und Abrechnung von Reisekosten im WordPress-Backend, nach deutschem Reisekostenrecht.

| | |
|---|---|
| Version | 3.0.1 |
| Schema-Version | 14 |
| WordPress | ab 6.7, getestet bis 7.0 |
| PHP | ab 8.2 |
| Benötigt | Plugin [Members](https://wordpress.org/plugins/members/) (Rollen- und Rechteverwaltung) |
| Datenbank | MariaDB/MySQL (lokal SQLite über WordPress Studio) |
| E-Mail | funktionierender Mailversand von WordPress (z. B. SMTP-Plugin) für die Benachrichtigungen |
| Sprache | Deutsch, Übersetzungsvorlage `languages/hbaes-reisekostenabrechnung.pot` |
| Dokumentation | [Architektur und DB-Schema](docs/architecture.md), [Schnittstellen](docs/api-spec.md), [Roadmap](docs/roadmap.md), Ablauf einer Reise mit Screenshots ([Word](docs/Reisekostenabrechnung-Ablauf.docx), [PDF](docs/Reisekostenabrechnung-Ablauf.pdf)) |
| Quellcode | [github.com/hbaes/hbaes-reisekostenabrechnung](https://github.com/hbaes/hbaes-reisekostenabrechnung) |
| Lizenz | [GPL-2.0-or-later](https://www.gnu.org/licenses/gpl-2.0.html) |

## Funktionen

- **Neue Oberfläche (ab 3.0.0):** Der Arbeitsbereich unter *Reisekosten* (Dashboard, Meine Reisen, Neue Reise,
  Detailseite, Zu genehmigen, Zu erstatten, Übersicht und Archiv) ist eine App auf Basis von React aus WordPress
  (`wp.element`, `wp.components`, ohne Build-Schritt). Wechsel zwischen den Ansichten ohne Neuladen, Menü, Adressen,
  Zurück-Taste und Links aus E-Mails funktionieren wie gewohnt. Daten über die REST-API `hbaes-reisekosten/v1` mit
  denselben Rechten, Prüfungen und Protokolleinträgen. Die klassischen Seiten bleiben: ohne JavaScript, per Link
  „Klassische Ansicht“ (je Benutzer gemerkt) oder für den ganzen Mandanten über den Schalter *Einstellungen → Neue
  Oberfläche*. Einstellungen, Mandanten, Protokoll, Papierkorb, Über und die Blöcke im Frontend bleiben klassisch
- **Bedienung ohne Neuladen:** Auf der Detailseite einer Reise (Backend und Blöcke) werden Positionen in ihrer Karte
  angelegt, bearbeitet und gelöscht, gestellte Mahlzeiten gespeichert, Belege per Drag & Drop mit Fortschrittsanzeige
  hochgeladen und Statuswechsel (Einreichen, Zurückziehen, Genehmigen, Ablehnen, Erstatten) ausgeführt, ohne dass die
  Seite neu lädt; Summen, Status und Buttons werden sofort aktualisiert. Dahinter steht die REST-API
  `hbaes-reisekosten/v1` mit denselben Rechten, Prüfungen und Protokolleinträgen wie die Formulare. Ohne JavaScript
  funktioniert alles wie bisher
- **Dashboard:** Startseite unter *Reisekosten* (Menüpunkt „Dashboard“) und Block „Reisekosten: Dashboard“. Kacheln für
  eigene Entwürfe und eingereichte Reisen, je nach Recht „Zu genehmigen“ und „Zu erstatten“ sowie die Erstattungen des
  Jahres; Balkendiagramm der Erstattungen je Monat (mit Tabellenansicht), Aufteilung nach Kostenart und die letzten
  Statuswechsel. Alles im aktiven Mandanten und nur mit dem, was der Benutzer sehen darf (dieselbe Regel wie die Übersicht)
- **Mandanten:** Mehrere Vereine, Abteilungen oder Firmen in einer Installation, sauber getrennt: eigene Reisen,
  Einstellungen (Pauschalen, km-Sätze, Kürzungen, Spesenarten, Schalter, E-Mails), Rollen und Rechte, Belegordner und
  Backups je Mandant. Unter *Reisekosten → Mandanten* legt der Admin aller Mandanten Mandanten an, benennt sie um (der
  Standard-Mandant heißt anfangs „Standard“), löscht leere, ordnet Benutzer den Rollen zu und sichert bzw. stellt einzelne
  Mandanten wieder her. Ein Benutzer kann mehreren Mandanten angehören und wählt oben auf den Reisekosten-Seiten den
  aktiven Mandanten. Der Mandantenname steht in Rollen, Rechten, Überschriften (abschaltbar unter *Einstellungen*),
  E-Mails, PDF und CSV
- **Mandanten aus Quellen:** Unter *Mandanten → Mandanten übernehmen* werden Mandanten aus Azure-Gruppen (Rollen
  `azure_…` des Plugins Azure-Sync), WordPress-Rollen, einer Taxonomie oder einer eingefügten Liste (CSV, erste Spalte)
  angelegt oder bestehenden zugeordnet; je Eintrag mit Vorschlag (bereits übernommen, gleicher Name). Weitere Quellen per
  Filter `hbaes_reisekosten_mandanten_quellen`. Manuelles Anlegen bleibt möglich
- **Rollen-Mapping:** Je Mandant Regeln „Mitglieder von <Gruppe/Rolle> bekommen die Rolle Nutzer/Genehmiger/…“. Der
  Abgleich läuft nach jedem Azure-Sync, täglich und per „Jetzt abgleichen“. Fällt jemand aus der Gruppe, wird nur die vom
  Mapping vergebene Rolle entzogen, von Hand vergebene bleiben. Ist eine Quelle nicht lesbar, wird nichts entzogen
- **Reisen erfassen:** Zweck (z. B. Wettkampf, Lehrgang, Tagung), Ziel, Mitreisende (optional), Beginn und Ende. Die Dauer wird daraus
  berechnet und in Minuten gespeichert (`dauer_minuten`), angezeigt auf Detailseite, im PDF und im CSV; im Formular als Vorschau. Dazu Fahrtkosten, Verpflegung, Übernachtungen, Spesen und Belege
- **Spesen:** Sonstige Kosten mit Datum (im Reisezeitraum) und Betrag. Die Spesenart ist entweder eine vordefinierte Art mit
  Einzelpreis (Liste unter *Einstellungen → Spesen*, z. B. Druckkosten 0,10 €; Betrag = Menge × Einzelpreis) oder „Sonstige“
  mit frei wählbarer Bezeichnung (z. B. Startgeld) und Betrag. Ein Beleg ist möglich, aber nicht
  nötig. Spesen zählen in allen Summen mit (Detailseite, Listen, Übersicht, Archiv, PDF, CSV-Spalte *Spesen*)
- **Verpflegung:** Die Tage werden aus dem Reisezeitraum erzeugt (eintägig über 8 Std. sowie An- und Abreisetag 14 €,
  volle Tage 28 €). Gestellte Mahlzeiten werden gekürzt (Standard: Frühstück 20 %, Mittag- und Abendessen je 40 % der 24-Std.-Pauschale,
  in den Einstellungen je Mahlzeit wahlweise als fester Betrag in Euro, höchstens bis 0 €)
- **Fahrtkosten:** km-Geld für Privat-Pkw (0,30 €/km) und Privat-Motorrad (0,20 €/km) mit dem Button
  „Betrag berechnen“. Andere Verkehrsmittel werden nach Beleg abgerechnet
- **Belege:** PDF, JPG und PNG bis 10 MB. Der echte Dateityp wird geprüft, die Datei wird unter einem Zufallsnamen
  gespeichert und lässt sich nur über das Plugin mit Rechteprüfung herunterladen
- **Genehmigen:** *Reisekosten → Zu genehmigen* listet die eingereichten Reisen anderer Benutzer (mit Zähler im Menü).
  Auf der Detailseite wird genehmigt oder mit Pflicht-Begründung abgelehnt. Der Reiter *Erledigt* zeigt die entschiedenen Reisen
- **Erstatten:** *Reisekosten → Zu erstatten* listet die genehmigten Reisen mit Gesamtsumme. Nach der Auszahlung markiert
  man sie als erstattet. Der Reiter *Erstattet* zeigt die abgeschlossenen Reisen
- **Übersicht:** *Reisekosten → Übersicht* zeigt alle Reisen, die man einsehen darf, mit Status und Summe. Filter nach Status,
  Jahr (Reisebeginn) und Antragsteller, Gesamtsumme der Treffer, Einträge je Seite unter *Ansicht anpassen*
- **CSV-Export:** Der Button *CSV exportieren* in Übersicht und Archiv lädt alle Treffer der aktuellen Filter herunter
  (für deutsches Excel: UTF-8 mit BOM, Semikolon, Dezimalkomma; Beträge getrennt nach Fahrtkosten, Verpflegung, Übernachtung und Spesen).
  Freitext, der mit `= + - @` beginnt, bekommt ein `'` vorangestellt (Schutz vor CSV-Injection). Jeder Export wird protokolliert
- **Archiv:** *Reisekosten → Archiv*. Am Jahresende löst die Abrechnung oder der Reisekosten-Admin den Jahresabschluss aus: Alle
  erstatteten und abgelehnten Reisen mit Reisebeginn im Jahr werden archiviert. Sie sind danach schreibgeschützt und
  erscheinen nur noch im Archiv (mit denselben Filtern). Offene Reisen bleiben und können später nachgeholt werden. Ein Archivjahr
  kann nur der Reisekosten-Admin wieder öffnen
- **PDF-Ausgabe:** Button „PDF herunterladen“ auf der Detailseite (für alle, die die Reise sehen dürfen). Das PDF enthält
  Kopfdaten, alle Positionen mit Belegnummern, Summen und den Verlauf. Danach folgen die Belege als Anlage: Bilder und klassische
  PDFs als Seiten. PDFs, die sich nicht übernehmen lassen (z. B. mit komprimierter Querverweistabelle ab PDF 1.5 oder
  verschlüsselt), werden als Dateianhang eingebettet, und eine Hinweisseite verweist darauf. Entwürfe und abgelehnte Reisen tragen ein Wasserzeichen
- **Papierkorb:** Gelöschte Reisen, Positionen und Belege werden nur als gelöscht markiert (`geloescht_am`). Der Reisekosten-Admin
  sieht gelöschte Reisen unter *Reisekosten → Papierkorb* und kann sie samt Positionen und Belegen wiederherstellen. Nach 30 Tagen
  werden sie automatisch endgültig gelöscht, auch die Belegdateien
- **Einstellungen:** Pauschalen, km-Sätze, vordefinierte Spesenarten und Schalter unter *Reisekosten → Einstellungen*:
  „Spesen nur innerhalb des Reisezeitraums“, „Verpflegungsmehraufwand abrechnen“ und „Übernachtungskosten abrechnen“ (alle
  Standard an). Ausgeschaltet verlieren Entwürfe ihre Verpflegungstage bzw. Übernachtungen (Papierkorb), neue lassen sich
  nicht mehr erfassen; eingereichte und abgeschlossene Reisen bleiben unverändert
- **E-Mail-Benachrichtigungen:** Bei jedem Statuswechsel wird die nächste Stufe per HTML-Mail mit Link direkt zur Reise
  informiert: Genehmiger beim Einreichen, Abrechnung nach der Genehmigung, der Antragsteller nach Genehmigung, Ablehnung
  (mit Begründung) und Erstattung (mit Zahlungsweg). Empfänger sind alle Benutzer mit dem jeweiligen Recht
  (WordPress-Administratoren nur mit zusätzlicher Reisekosten-Rolle), nie der Handelnde selbst. Hauptschalter und je
  Ereignis ein Schalter in den Einstellungen; Versand und Fehler stehen im Protokoll
- **Über:** *Reisekosten → Über* fasst Version, Leistungen, Workflow und Rollen zusammen, zeigt die eigenen Rechte im
  aktiven Mandanten und die Neuerungen der aktuellen Version (oberster Eintrag dieses Changelogs) mit Links zur Doku
- **Protokoll:** Alle Aktivitäten werden unter *Reisekosten → Protokoll* erfasst, seitenweise mit Suche in der Meldung
  und Filtern nach Stufe und Bereich (über alle Einträge, nicht nur die neuesten). Einträge älter als 90 Tage werden
  automatisch gelöscht
- **Blättern:** Alle Tabellen mit mehr Einträgen als eingestellt blättern seitenweise (Protokoll, Listen, Positionen
  der Reise, Mandanten, Benutzer & Rollen, Backups, auch in den Blöcken). Die Anzahl je Seite (Standard 20, 5 bis 500)
  stellt jeder Benutzer unter *Ansicht anpassen* oben rechts ein, sie gilt für alle Reisekosten-Tabellen. Protokoll,
  Übersicht und Archiv laden nur die aktuelle Seite vom Server; die übrigen Listen blättern im Browser, Filter und
  Summen gelten dort für alle Treffer
- **Blöcke für das Frontend:** „Reisekosten: Erfassung“ (startet mit dem Formular „Neue Reise“) und „Reisekosten: Meine
  Reisen“ (startet mit der Liste der eigenen Reisen). Beide zeigen auf derselben Seite auch Detailansicht, Kopfdaten,
  Fahrten, Übernachtungen, Spesen, Mahlzeiten, Belege, PDF sowie Einreichen, Zurückziehen und Löschen – mit denselben
  Rechten und Prüfungen wie im Backend. In diesen beiden Blöcken erscheinen nur die eigenen Reisen. „Reisekosten:
  Genehmigung“ zeigt die Liste „Reisen genehmigen“ (Reiter Offen/Erledigt) mit Detailansicht, Genehmigen und Ablehnen,
  nur für Benutzer mit dem Recht „Reisen genehmigen“ im Mandanten des Blocks. „Reisekosten: Abrechnung“ zeigt die Liste
  „Reisen erstatten“ (Reiter Offen/Erstattet) mit Detailansicht und Erstatten samt Zahlungsweg, nur mit dem Recht „Reisen
  erstatten“. In diesen beiden Blöcken erscheinen eigene Reisen nur für Supervisoren. „Reisekosten: Übersicht“ zeigt die
  Übersicht aller sichtbaren, nicht archivierten Reisen mit Filtern, Gesamtsumme, Seitennavigation, CSV-Export und
  Detailansicht (für Genehmiger, Abrechnung und Reisekosten-Admins). „Reisekosten: Archiv“ zeigt mit denselben Rechten
  Jahresabschluss (Abrechnung und Reisekosten-Admin), archivierte Jahre mit „Wieder öffnen“ (Reisekosten-Admin) und die
  archivierten Reisen. Ohne Anmeldung zeigt der Block einen Anmelde-Link, ohne das nötige Recht einen
  Hinweis. Alle Blöcke stehen im Inserter unter „Reisekosten“, Mandant je Block wählbar. Seiten mit den Blöcken werden nicht gecacht. Je Seite ein Block
- **Backup:** Je Mandant unter `<Backup-Ordner>/m<ID>/<Zeitstempel>/`. Beim Deinstallieren werden alle Mandanten
  gesichert und bei einer Neuinstallation je Mandant wiederhergestellt (nur in Mandanten ohne Reisen). Unter *Mandanten*
  lassen sich Backups einzelner Mandanten auch von Hand erstellen und einspielen. Backups älter als 30 Tage werden
  gelöscht, das neueste je Mandant bleibt

## Rollen und Workflow

Die Rollen gibt es je Mandant („Reisekosten <Mandant>: …“) und gelten nur dort:

| Rolle | Darf (im Mandanten) |
|---|---|
| Nutzer | eigene Reisen erfassen, einreichen und zurückziehen |
| Genehmiger | zusätzlich fremde Reisen genehmigen oder ablehnen; Übersicht und Archiv (alle außer Entwürfen) |
| Abrechnung | zusätzlich genehmigte Reisen als erstattet markieren; Übersicht und Archiv (genehmigte und erstattete), Jahresabschluss |
| Admin | erfassen sowie Einstellungen, Papierkorb und Protokoll des Mandanten verwalten; Übersicht und Archiv (alle außer Entwürfen), Jahresabschluss, Archivjahr wieder öffnen |
| Supervisor | erfassen, genehmigen und erstatten, **auch die eigenen Reisen** (ohne Vier-Augen-Prinzip); Übersicht und Archiv (alle außer Entwürfen), Jahresabschluss |

Dazu kommt die globale Rolle **Reisekosten: Admin (alle Mandanten)**: Admin-Rechte in allen Mandanten, Mandanten
anlegen und verwalten, Benutzer den Rollen der Mandanten zuordnen. WordPress-Administratoren haben dieselben Rechte und
zusätzlich Genehmigen und Erstatten in allen Mandanten.

Die Rechte heißen `hbaes_rk_m<ID>_erfassen`, `…_genehmigen`, `…_erstatten`, `…_verwalten` und `…_vier_augen_aufheben`;
im Rollen-Editor von Members steht je Mandant eine Gruppe mit dem Mandantennamen. Die Rollen des Standard-Mandanten
behalten die Kennungen von vor 2.0.0 (`hbaes_rk_nutzer` …), seine Admin-Rolle heißt `hbaes_rk_m1_admin`.

```
entwurf → eingereicht → genehmigt → erstattet
              ↓    ↘
           entwurf   abgelehnt
       (zurückziehen)
```

Bearbeiten ist nur im Entwurf möglich. Eine eingereichte Reise ist gesperrt, bis sie zurückgezogen wird. Niemand
genehmigt oder erstattet die eigene Reise (Vier-Augen-Prinzip), außer dem Supervisor. Das wird als Warnung protokolliert und auf
der Detailseite sowie im PDF als „eigene Reise, ohne Vier-Augen-Prinzip“ vermerkt. WordPress-Administratoren sind an das
Vier-Augen-Prinzip gebunden, solange sie nicht zusätzlich die Rolle Supervisor haben. Eine Ablehnung ist endgültig.

## Installation

1. Den Plugin-Ordner nach `wp-content/plugins/hbaes-reisekostenabrechnung/` kopieren und das Plugin aktivieren
2. Unter *Reisekosten → Mandanten* den Standard-Mandanten umbenennen, bei Bedarf weitere anlegen und den Benutzern
   dort die Rollen zuweisen
3. **Empfohlen:** Den Belegordner außerhalb des Webroots festlegen, in der `wp-config.php`:

   ```php
   define( 'HBAES_REISEKOSTEN_BELEGE_DIR', '/pfad/ausserhalb/des/webroots/reisekosten-belege' );
   // Optional, sonst neben dem Belegordner:
   define( 'HBAES_REISEKOSTEN_BACKUP_DIR', '/pfad/ausserhalb/des/webroots/reisekosten-backup' );
   ```

   Ohne die Konstante liegen die Belege unter `wp-content/uploads/hbaes-reisekosten-belege/`. Dort schützt nur
   eine `.htaccess`, und die wirkt unter nginx nicht. Wird der Ordner geändert, verschiebt das Plugin vorhandene Belege
   und Backups beim nächsten Aufruf des Backends. Den Status zeigt *Reisekosten → Einstellungen*.

## Entwicklung

Der Code liegt unter `src/` im Namensraum `Hbaes\Reisekosten` (PSR-4) und wird über den Composer-Autoloader geladen.
`vendor/` und `vendor-prefixed/` sind eingecheckt, das Plugin läuft also ohne Build-Schritt.

Nach einer Änderung an `composer.json` oder einer neuen Klasse:

```bash
composer install            # holt FPDF/FPDI (require-dev) und präfixiert sie nach vendor-prefixed/
composer install --no-dev   # vendor/ ohne Entwicklungspakete, so wird es eingecheckt
```

`composer build` führt beide Schritte aus.

Codeprüfung mit PHPCS und den WordPress Coding Standards (Regeln in `phpcs.xml.dist`, braucht die Entwicklungspakete aus
`composer install`):

```bash
composer lint       # prüfen
composer lint:fix   # automatisch behebbare Befunde korrigieren (danach Diff ansehen)
```

Übersetzungen: Die Vorlage `languages/hbaes-reisekostenabrechnung.pot` enthält alle Texte der Textdomain
`hbaes-reisekostenabrechnung` (Quellsprache Deutsch). Nach Textänderungen neu erzeugen (aus dem Site-Ordner, in WordPress
Studio mit `studio wp`, sonst `wp`):

```bash
studio wp i18n make-pot wp-content/plugins/hbaes-reisekostenabrechnung wp-content/plugins/hbaes-reisekostenabrechnung/languages/hbaes-reisekostenabrechnung.pot --domain=hbaes-reisekostenabrechnung --exclude=tests,tools,vendor,vendor-prefixed,docs,node_modules
```

Übersetzungen als `hbaes-reisekostenabrechnung-<locale>.po`/`.mo` (z. B. `-en_US`) in `languages/` ablegen.

Tests (Integrationstests gegen die lokale Studio-Seite, Details in `tests/README.md`):

```powershell
.\tests\alle-tests.ps1
```

## Bibliotheken

Präfixiert in `vendor-prefixed/` (erzeugt von `tools/vendor-praefixieren.php`, nicht von Hand ändern), damit es keinen
Konflikt mit anderen Plugins gibt, die eigene Versionen laden:

- [FPDF](http://www.fpdf.org) 1.9.0 von Olivier Plathey (freie Lizenz, `vendor-prefixed/setasign/fpdf/license.txt`),
  hier als Klasse `Hbaes_Reisekosten_Vendor_FPDF`
- [FPDI](https://github.com/Setasign/FPDI) 2.6.11 von Setasign (MIT, `vendor-prefixed/setasign/fpdi/LICENSE.txt`), ohne die
  TCPDF-/tFPDF-Varianten, im Namensraum `Hbaes\Reisekosten\Vendor\setasign\Fpdi`

Strauss wird dafür nicht verwendet, weil es unter Windows an den Pfaden scheitert.

## Changelog

### 3.0.2
- Review von wordpress.org: Anzeigename **hbaes Reisekostenabrechnung** (Slug und Text-Domain unverändert)
- Backup-Ordner heißen `JJJJMMTT-HHMMSS-<24 Zufallszeichen>` und sind damit nicht erratbar (ältere Backups bleiben gültig)
- Übersetzungen lädt WordPress selbst, `load_plugin_textdomain()` entfällt
- Hinweis auf Warnungen der Wiederherstellung nur noch auf den Reisekosten-Seiten
- Papierkorb, Jahresabschluss, Wieder öffnen und Ansicht-Umschalter prüfen das Recht zusätzlich direkt nach der Nonce

### 3.0.1
- Vorbereitung für wordpress.org: englische `readme.txt` (Pflichtfelder, Stable tag = Version), Belege werden über
  `wp_handle_upload()` statt `move_uploaded_file()` abgelegt (Ordner und Zufallsname unverändert)
- `composer.json` ist wieder im Plugin-Paket (Plugin Check erwartet sie neben `vendor/`)
- Plugin Check: Hinweise an Fehlalarmen (SQL-Teile mit Platzhaltern, Variablen in Vorlagen, Hook-Name, Textdomain)

### 3.0.0
- **Neue Oberfläche** (Modernes Backend, Etappe 4): Dashboard, Meine Reisen, Neue Reise, Detailseite, Zu genehmigen, Zu
  erstatten, Übersicht und Archiv als React-App ohne Build-Schritt (Komponenten aus WordPress). Ansichten wechseln ohne
  Neuladen, Adressen bleiben dieselben (Lesezeichen, E-Mail-Links, Zurück-Taste), das Menü wird mitmarkiert
- Detailseite der App: Kopfdaten bearbeiten, Positionen in der Karte anlegen, ändern und löschen, Mahlzeiten, Belege per
  Drag & Drop, Statuswechsel mit Rückfrage; Meldungen erscheinen erst, wenn die neuen Beträge angezeigt werden
- Übersicht und Archiv mit Filtern, Blättern und CSV-Export, Jahresabschluss und Wieder öffnen aus der App
- REST-API erweitert (`Rest\AppApi`): Kontext, Listen, Detail, Reise anlegen/ändern/löschen, Dashboard, Jahresabschluss
- Klassische Seiten bleiben als Rückfall: ohne JavaScript, per Link „Klassische Ansicht“ (je Benutzer) oder je Mandant
  über *Einstellungen → Neue Oberfläche*
- Test `tests/test_app.php`; Testbenutzer der übrigen Tests sehen die klassischen Seiten

### 2.9.0
- Blättern in allen Tabellen: Anzahl je Seite pro Benutzer unter *Ansicht anpassen* (Standard 20). Protokoll seitenweise
  vom Server mit Suche und Filtern nach Stufe und Bereich über **alle** Einträge (bisher nur die neuesten 200),
  Übersicht und Archiv mit der eingestellten Anzahl (bisher fest 50); Listen, Positionen der Reise, Mandanten, Benutzer
  & Rollen und Backups blättern im Browser, Filter und Summen über alle Treffer, die Seite bleibt beim Speichern ohne
  Neuladen erhalten
- Neue Seite *Reisekosten → Über* für alle Benutzer mit Reisekosten-Zugang: Version und Eckdaten, Leistungsübersicht nach
  Themen, Ablauf einer Reise, Rollen je Mandant, eigene Rechte im aktiven Mandanten und **Neu in dieser Version** (liest
  den obersten Changelog-Eintrag dieser README)
- Links zu README, Architektur, Schnittstellen und Roadmap auf GitHub

### 2.8.0
- Modernes Backend, Etappe 3: Detailseite ohne Neuladen (Backend und Blöcke). Positionen anlegen, in der Karte bearbeiten
  und löschen, Mahlzeiten speichern, Belege per Drag & Drop mit Fortschritt hochladen und löschen, Statuswechsel
- REST-API `hbaes-reisekosten/v1` (Klasse `Rest\RestApi`): ruft dieselben Dienste auf wie die Formulare, Fehler mit
  passendem HTTP-Status; nach einer Aktion lädt `admin/js/ohne-neuladen.js` dieselbe Seite im Hintergrund und tauscht
  nur den Bereich der Detailseite aus
- Ohne JavaScript, bei abgelaufener Sitzung oder Netzwerkfehlern laufen die Formulare wie bisher über `admin-post.php`
- Test `tests/test_rest.php`

### 2.7.0
- Modernes Backend, Etappe 2: Dashboard als Startseite von *Reisekosten* mit Kacheln (eigene Entwürfe und eingereichte
  Reisen, Zu genehmigen, Zu erstatten, Erstattet im Jahr), Erstattungen je Monat als Balkendiagramm (SVG, ohne Bibliothek,
  mit Tabellenansicht), Aufteilung nach Kostenart und letzten Aktivitäten; Jahr wählbar
- „Meine Reisen“ ist ein eigener Menüpunkt (`page=hbaes-reisekosten-meine`); Links mit `aktion=…` (E-Mails, Detailseiten)
  bleiben gültig, `aktion=liste` zeigt weiterhin die Liste
- Neuer Block „Reisekosten: Dashboard“ mit Mandantenauswahl (Recht „Reisekosten erfassen“), ohne Links ins Backend
- Test `tests/test_dashboard.php`

### 2.6.0
- Modernes Aussehen (Etappe 1) im Backend und in den Blöcken: Status als farbige Badges, Detailseite in Karten
  (Reisedaten, Summe, je Kostenart eine Karte mit Zwischensumme), Aktionsleiste, Formular „Neue Reise“ als Karte
- Listen und Positionstabellen werden auf schmalen Bildschirmen (Blöcke: schmaler Inhaltsspalte) zu Karten mit Beschriftung
- Gemeinsames Stylesheet `admin/css/reisekosten.css` statt Inline-Styles
- Einstellungen in Reitern gruppiert: Allgemein, Pauschalen & Sätze, Spesen, E-Mail, Speicherorte (Ordner des Mandanten und Grundordner aller Mandanten getrennt); weiterhin ein
  Formular, nach dem Speichern öffnet der zuletzt gewählte Reiter
- Mandanten in Reitern: Liste (Mandanten, Übernehmen, Backups gelöschter Mandanten) und je Mandant (Allgemein mit
  Umbenennen und Löschen, Benutzer & Rollen, Rollen-Mapping, Backups)
- Benutzer und Rollen eines Mandanten filtern (Name/Login, Rolle, vom Mapping vergeben, Gruppe); Backups zeigen den
  absoluten Ordner des Mandanten und jedes Backups
- Filter (Suche, Status, Stufe, Bereich) über Meine Reisen, Zu genehmigen, Zu erstatten, Papierkorb und Protokoll, ohne
  Neuladen; die Gesamtsumme zählt nur die sichtbaren Reisen
- „Zurück“ als Button, auf der Detailseite zusätzlich oben
- Neue Einstellungen unter *E-Mail*: PDF der Abrechnung nach der Erstattung an den Antragsteller und/oder den Abrechner
  senden (Standard aus)

### 2.5.1
- Mandanten → Benutzer und Rollen: Unter jeder Rolle steht, aus welcher Gruppe des Rollen-Mappings sie folgt („über …“,
  „von Hand, auch über …“, „folgt aus … (beim nächsten Abgleich)“), dazu die Spalte „Gruppen im Mapping“
- `tests/test_quellen.php` läuft auch, wenn echte Mandanten Regeln haben (nur der Abgleich aller Mandanten entfällt)

### 2.5.0
- Mandanten aus Quellen übernehmen: Azure-Gruppen, WordPress-Rollen, Taxonomien, Textliste (CSV) und eigene Quellen per
  Filter, je Eintrag neuer Mandant, bestehender Mandant oder ignorieren; Herkunft wird gespeichert
- Rollen-Mapping je Mandant mit automatischem Abgleich (nach Azure-Sync, täglich, Button); entzogen werden nur Rollen,
  die das Mapping vergeben hat
- Herkunft und Mapping im Backup je Mandant, Uninstall entfernt sie
- Test `tests/test_quellen.php`

### 2.4.1
- Eigene Block-Kategorie „Reisekosten“: alle sechs Blöcke stehen im Block-Inserter gemeinsam in dieser Gruppe

### 2.4.0
- Gutenberg-Block „Reisekosten: Archiv“ mit Mandantenauswahl: Jahresabschluss, archivierte Jahre mit „Wieder öffnen“ und
  archivierte Reisen mit Filtern, CSV-Export und Detailansicht, dieselben Rechte und Aktionen wie im Backend
- Jahresabschluss und „Wieder öffnen“ arbeiten im Mandanten des Formulars (Feld `mandant`) und leiten aus dem Block auf
  dessen Seite zurück
- Test `tests/test_bloecke.php` erweitert (eigener Test-Mandant, damit kein Jahresabschluss echte Reisen erfasst)

### 2.3.0
- Gutenberg-Block „Reisekosten: Übersicht“ mit Mandantenauswahl: alle sichtbaren, nicht archivierten Reisen mit Filtern
  nach Status, Jahr und Antragsteller, Gesamtsumme, Seitennavigation, CSV-Export und Detailansicht (ohne Bearbeiten)
- Rechteprüfung wie die Übersicht im Backend (genehmigen, erstatten oder verwalten im Mandanten des Blocks)
- Filter im Frontend als `rk_status`, `rk_jahr`, `rk_antragsteller`, `rk_seite`; der Zurück-Link behält sie
- CSV-Export mit dem Mandanten im Link (Recht in diesem Mandanten), damit ein Block mit festem Mandanten dessen Daten
  exportiert
- Test `tests/test_bloecke.php` erweitert

### 2.2.0
- Gutenberg-Block „Reisekosten: Abrechnung“ mit Mandantenauswahl: genehmigte Reisen anderer im Frontend mit Zahlungsweg
  als erstattet markieren (Reiter Offen/Erstattet), dieselben Vorlagen, Rechte und Aktionen wie im Backend
- Rechteprüfung im Mandanten des Blocks (`hbaes_rk_erstatten`); sichtbar sind nur genehmigte und erstattete Reisen dieses
  Mandanten, nicht archiviert, eigene nur mit „Vier-Augen-Prinzip aufheben“
- Test `tests/test_bloecke.php` erweitert

### 2.1.0
- Gutenberg-Block „Reisekosten: Genehmigung“ mit Mandantenauswahl: eingereichte Reisen anderer im Frontend prüfen,
  genehmigen oder mit Begründung ablehnen (Reiter Offen/Erledigt, Parameter `rk_reiter`), dieselben Vorlagen, Rechte und
  Aktionen wie im Backend
- Rechteprüfung im Mandanten des Blocks (`hbaes_rk_genehmigen`); sichtbar sind nur Reisen dieses Mandanten ab
  „eingereicht“, nicht archiviert, eigene nur mit „Vier-Augen-Prinzip aufheben“
- Test `tests/test_bloecke.php` erweitert

### 2.0.0
- **Mandanten:** Reisen, Einstellungen, Rollen, Rechte, Belege, Backups und Protokoll je Mandant (Schema 14: Tabelle
  `hbaes_rk_mandanten`, Spalte `mandant_id` in `hbaes_rk_reisen` und `hbaes_rk_log`)
- Seite *Reisekosten → Mandanten*: anlegen, umbenennen, leere löschen, Benutzer den Rollen zuordnen, Backup und
  Wiederherstellung je Mandant
- Aktiver Mandant je Benutzer mit Umschalter auf allen Reisekosten-Seiten; neue Einstellung „Mandantenname in den
  Überschriften“ (Standard an)
- Blöcke mit Mandantenauswahl im Editor (Standard: aktiver Mandant des Besuchers)
- Mandant in Detailseite, PDF, CSV (neue Spalte „Mandant“) und E-Mails
- Update: Alle Daten gehören zum Mandanten „Standard“, die bisherigen Rollen werden Rollen des Standards, die Rolle
  „Reisekosten: Admin“ wird zum Admin aller Mandanten, Belege ziehen nach `m1/` um
- Test `tests/test_mandanten.php`

### 1.7.0
- Gutenberg-Blöcke „Reisekosten: Erfassung“ und „Reisekosten: Meine Reisen“: komplette Erfassung und eigene Reisen im
  Frontend, mit Rechteprüfung (Anmelde-Link bzw. Hinweis ohne Recht), nur eigene Reisen
- Formulare aus dem Frontend laufen über dieselben `admin-post.php`-Aktionen; das Feld `rk_ziel` führt danach zurück auf die
  Seite des Blocks (nur Adressen dieser Website außerhalb von wp-admin)
- Test `tests/test_bloecke.php`

### 1.6.0
- Neue Einstellungen „Verpflegungsmehraufwand abrechnen“ und „Übernachtungskosten abrechnen“ (Standard an). Beim
  Ausschalten werden die Entwürfe angeglichen, Abschnitte, Summenzeilen und PDF-Abschnitte erscheinen nur noch bei Reisen,
  die schon Beträge dazu haben
- E-Mail-Benachrichtigungen bei Statuswechseln mit Deep Link zur Reise (Hauptschalter und vier Einzelschalter)
- Behoben: Änderungen der Sätze wurden nicht protokolliert, wenn die bisherigen Werte genau den Standardwerten entsprachen
- Tests: E-Mails werden während der Testläufe nie versendet

### 1.5.0
- Vordefinierte Spesenarten mit Einzelpreis (z. B. Druckkosten, Portokosten) als Liste unter *Einstellungen → Spesen*.
  Bei den Spesen auswählbar, der Betrag ist Menge × Einzelpreis (Vorschau im Formular, berechnet beim Speichern).
  „Sonstige“ ist fest eingebaut und funktioniert wie bisher (Bezeichnung und Betrag frei)
- Schema 13: `hbaes_rk_spesen.menge` und `einzelpreis`. Name und Preis werden in die Spese übernommen, spätere
  Preisänderungen wirken nicht rückwirkend. Detailseite und PDF zeigen z. B. „Druckkosten (120 × 0,10 €)“
- Änderungen der Liste im Protokoll, Liste im Backup

### 1.4.0
- Kürzung bei gestellten Mahlzeiten je Mahlzeit wahlweise in Prozent der 24-Std.-Pauschale (wie bisher, Standard) oder als
  fester Betrag in Euro (vorbelegt mit 5,60 € / 11,20 € / 11,20 €). Die Kürzung ist weiterhin höchstens so hoch wie die
  Tagespauschale; bereits gespeicherte Verpflegungstage behalten ihre Werte
- Tests: Beim Aufräumen werden nur noch die eigenen Protokolleinträge gelöscht, nicht die anderer Benutzer

### 1.3.0
- Neue Einstellung „Spesen nur innerhalb des Reisezeitraums akzeptieren“ (Standard an). Ausgeschaltet darf das Spesendatum
  auch vor Reisebeginn oder nach Reiseende liegen (z. B. vorab bezahltes Startgeld), und Änderungen des Reisezeitraums
  prüfen die Spesen nicht mehr. Fahrten und Übernachtungen bleiben an den Reisezeitraum gebunden

### 1.2.0
- Spesen haben ein Datum (Pflicht, innerhalb des Reisezeitraums): Formular, Detailseite und PDF zeigen es, Spesen werden
  danach sortiert. Spesen aus älteren Versionen bleiben ohne Datum („–“), beim Bearbeiten muss eins gewählt werden
- Eine Änderung des Reisezeitraums wird abgelehnt, wenn Spesen danach außerhalb lägen
- Schema 12

### 1.1.0
- Plugin **Members** ist Pflicht (`Requires Plugins: members`). Im Rollen-Editor von Members erscheinen die Rechte und
  Rollen als eigene Gruppe „Reisekosten“ mit deutschen Bezeichnungen

### 1.0.0
- Erste stabile Version: Funktionsumfang wie 0.12.0 (Erfassung, Genehmigung, Erstattung mit „Erstattet auf“, Supervisor,
  PDF, Übersicht, Archiv, CSV, Papierkorb, Backup), Schema 11

### 0.12.0
- Beim Erstatten Pflichtangabe „Erstattet auf“: Überweisung (Konto), Bar, Verrechnung oder Sonstiges, dazu eine optionale
  Bemerkung (Pflicht bei „Sonstiges“)
- Anzeige auf der Detailseite, im PDF, im CSV-Export (zwei neue Spalten nach „Erstattet von“), im Reiter „Erstattet“ und im
  Protokoll
- Supervisor: Hinweise „muss jemand anderes genehmigen/erstatten“ erscheinen nicht mehr
- Schema 11

### 0.11.0
- Neue Rolle „Reisekosten: Supervisor“: erfassen, genehmigen und erstatten, auch bei eigenen Reisen (Vier-Augen-Prinzip
  aufgehoben, Capability `hbaes_rk_vier_augen_aufheben`). WordPress-Administratoren bekommen dieses Recht nicht automatisch
- Eigene Genehmigung, Ablehnung oder Erstattung wird als Warnung protokolliert und auf Detailseite und im PDF vermerkt
- Supervisor sehen ihre eigenen Reisen in „Zu genehmigen“/„Zu erstatten“ und in den Menüzählern
- Schema 10 (legt die Rolle auf bestehenden Installationen an)

### 0.10.0
- Tabellen heißen jetzt `{prefix}hbaes_rk_…` statt `{prefix}rk_…`. Beim Update werden die Daten samt IDs übernommen und die alten
  Tabellen erst nach einem Zeilenvergleich gelöscht (Schema 9). Eine Sperre verhindert parallele Aktualisierungen
- Alle IDs als `INT` ohne `UNSIGNED` (für den Zugriff aus Access über ODBC)
- Soft-Delete: Spalte `geloescht_am` in allen Fachtabellen, `geloescht_von` bei Reisen. Papierkorb mit Wiederherstellen für den
  Reisekosten-Admin, endgültiges Löschen nach 30 Tagen durch den täglichen Cron
- Uninstall bricht ab, wenn noch nicht migrierte Daten in alten Tabellen liegen

### 0.9.0
- Neue Kostenart „Spesen“ (Spesenart, Betrag, Beleg optional) in Tabelle `rk_spesen` (Schema 8), in allen Summen, im PDF und im CSV

### 0.8.0
- Reisedauer wird in der Datenbank gespeichert (`rk_reisen.dauer_minuten`, Schema 7) und für bestehende Reisen beim Update nachgetragen

### 0.7.0
- Kopfdaten: Feld „Mitreisende“ (Schema 6), Beispiele beim Reisezweck, berechnete Dauer (Beginn bis Ende) auf Detailseite, im PDF und im CSV

### 0.6.0
- CSV-Export für Übersicht und Archiv (alle Treffer der aktuellen Filter, mit Summen je Kostenart), Export im Protokoll

### 0.5.0
- Übersicht aller Reisen mit Filtern nach Status, Jahr und Antragsteller, Gesamtsumme und Seitennavigation
- Archiv mit Jahresabschluss (Abrechnung oder Reisekosten-Admin), archivierte Reisen sind schreibgeschützt
- Archivjahr wieder öffnen (nur Reisekosten-Admin), alles im Protokoll
- Reisekosten-Admin darf alle Reisen außer Entwürfen einsehen

### 0.4.0
- PDF-Ausgabe der Reisekostenabrechnung mit Belegen als Anlage (FPDF/FPDI)
- Nicht übernehmbare PDF-Belege werden als Dateianhang eingebettet, mit Hinweisseite
- Wasserzeichen „ENTWURF“ bzw. „ABGELEHNT“, Downloads und verweigerte Zugriffe im Protokoll

### 0.3.0
- Ansicht „Zu genehmigen“ für Genehmiger: Reiter Offen/Erledigt, Genehmigen und Ablehnen mit Begründung
- Ansicht „Zu erstatten“ für die Abrechnung: Reiter Offen/Erstattet, Gesamtsumme, als erstattet markieren
- Zähler offener Vorgänge im Menü
- Vier-Augen-Prinzip auch beim Erstatten

### 0.2.0
- Erfassung von Reisen: Liste „Meine Reisen“, Formular, Detailseite mit Fahrtkosten, Verpflegung, Übernachtungen und Belegen
- Verpflegungstage werden aus dem Reisezeitraum erzeugt, Kürzung bei gestellten Mahlzeiten
- Belege (PDF/JPG/PNG, max. 10 MB) mit Download über das Plugin
- Belegordner außerhalb des Webroots über die Konstante `HBAES_REISEKOSTEN_BELEGE_DIR` (optional `HBAES_REISEKOSTEN_BACKUP_DIR`),
  automatischer Umzug vorhandener Dateien
- Button „Betrag berechnen“ für Fahrten mit Privat-Pkw/-Motorrad
- Einreichen und Zurückziehen
- Alle Aktivitäten im Protokoll, Protokolleinträge werden nach 90 Tagen gelöscht

### 0.1.0
- Grundgerüst: Plugin-Header, Installer mit Schema-Version, Admin-Menü „Reisekosten“
