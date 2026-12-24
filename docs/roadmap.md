# Roadmap

Alle Aufgaben des Plugins „Reisekostenabrechnung“: erledigte nach Version, danach die offenen.
Stand: Version 3.0.2.

## Erledigt

### 0.1.0 – Grundgerüst und Datenmodell

- [x] Eigenes Git-Repository mit Remote auf GitHub
- [x] Plugin-Grundgerüst (Header, Konstanten, Aktivierung/Deaktivierung, Singleton)
- [x] `.gitattributes` für einheitliche LF-Zeilenenden
- [x] Datenmodell: Reisen, Fahrtkosten, Verpflegung, Übernachtungen, Belege (Schema per `dbDelta()`)
- [x] Workflow `entwurf → eingereicht → genehmigt | abgelehnt → erstattet`
- [x] „Eingereicht“ sperrt die Reise, „Zurückziehen“ führt zurück zum Entwurf
- [x] Rollen Nutzer, Genehmiger, Abrechnung und Reisekosten-Admin mit eigenen Capabilities
- [x] Einstellungsseite für Pauschalen und km-Sätze
- [x] Backup der Daten und Belege vor dem Uninstall, Wiederherstellung bei der Aktivierung
- [x] Täglicher Cron: Backups älter als einen Monat löschen (das neueste bleibt)
- [x] Beim Restore Benutzer-IDs gegen Benutzernamen prüfen, Warnungen ins interne Protokoll

### 0.2.0 – Erfassung von Reisen

- [x] Liste „Meine Reisen“, Formular „Neue Reise“, Detailseite mit allen Positionen
- [x] Verpflegungstage automatisch aus dem Reisezeitraum, Kürzung bei gestellten Mahlzeiten
- [x] Fahrten mit Button „Betrag berechnen“ für Privat-Pkw und -Motorrad
- [x] Übernachtungen
- [x] Belege (PDF, JPG, PNG bis 10 MB), Download nur über das Plugin
- [x] Belegordner außerhalb des Webroots über die Konstante `HBAES_REISEKOSTEN_BELEGE_DIR`, automatischer Umzug
- [x] Alle Aktivitäten im Protokoll, Einträge älter als 90 Tage werden gelöscht
- [x] `readme.txt` durch `README.md` ersetzt

### 0.3.0 – Genehmigen und Erstatten

- [x] Ansicht „Zu genehmigen“ mit Reitern Offen/Erledigt, Ablehnen nur mit Begründung
- [x] Ansicht „Zu erstatten“ mit Reitern Offen/Erstattet und Gesamtsumme
- [x] Zähler offener Vorgänge im Menü
- [x] Vier-Augen-Prinzip beim Genehmigen und Erstatten

### 0.4.0 – PDF-Ausgabe

- [x] PDF der Reisekostenabrechnung (FPDF/FPDI) mit Belegen als Anlage
- [x] Nicht übernehmbare PDF-Belege als Dateianhang mit Hinweisseite
- [x] Wasserzeichen „ENTWURF“ bzw. „ABGELEHNT“

### 0.5.0 – Übersicht und Archiv

- [x] Übersicht aller Reisen mit Filtern nach Status, Jahr und Antragsteller
- [x] Gesamtsumme der Treffer und Seitennavigation
- [x] Archiv mit Jahresabschluss durch Abrechnung oder Reisekosten-Admin
- [x] Archivierte Reisen sind schreibgeschützt
- [x] Archivjahr wieder öffnen (nur Reisekosten-Admin)
- [x] Leserecht des Reisekosten-Admins auf alle Reisen außer Entwürfen

### 0.6.0 – CSV-Export

- [x] CSV-Export für Übersicht und Archiv (alle Treffer der aktuellen Filter)
- [x] Format für deutsches Excel (UTF-8 mit BOM, Semikolon, Dezimalkomma)
- [x] Schutz vor CSV-Injection, jeder Export im Protokoll

### 0.7.0 – Kopfdaten

- [x] Feld „Mitreisende“
- [x] Beispiele beim Reisezweck (Wettkampf, Lehrgang, Tagung)
- [x] Berechnete Dauer (Beginn bis Ende) auf Detailseite, im PDF, im CSV und als Vorschau im Formular

### 0.8.0 – Dauer in der Datenbank

- [x] Spalte `rk_reisen.dauer_minuten`, Nachtragen für bestehende Reisen

### 0.9.0 – Spesen

- [x] Neue Kostenart „Spesen“ mit Spesenart (Freitext), Betrag und optionalem Beleg
- [x] Spesen in allen Summen, im PDF und im CSV

### 0.10.0 – Konventionen für Datenbank und Access

- [x] Tabellenpräfix `{prefix}hbaes_rk_` mit Migration der bestehenden Daten
- [x] `INT` statt `BIGINT` für alle IDs, ohne `UNSIGNED` (Access über ODBC)
- [x] Soft-Delete über `geloescht_am` in allen Fachtabellen
- [x] Papierkorb mit Wiederherstellen (Reisekosten-Admin), endgültiges Löschen nach 30 Tagen
- [x] Veralteten Hinweis in `CLAUDE.md` korrigiert: Das Menü nutzt `hbaes_rk_erfassen` statt `manage_options`

### Modernisierung der Code-Struktur (nach 0.10.0, ohne fachliche Änderung)

- [x] Composer mit PSR-4-Autoloader, Namespace `Hbaes\Reisekosten\`, Klassen unter `src/`
- [x] FPDF/FPDI per Composer, mit eigenem Skript nach `vendor-prefixed/` präfixiert (Konflikte mit anderen Plugins ausgeschlossen)
- [x] Große Klassen aufgeteilt (Reisen → Repository, Services, Validierung, Archiv, Papierkorb; Installer → Schema, Migration, Deinstallation; Belege und PDF je nach Aufgabe)
- [x] Instanzen mit Konstruktor-Injektion und kleinem Container statt statischer Klassen
- [x] Admin: Seiten und Formular-Handler getrennt, HTML in Vorlagen unter `templates/admin/`
- [x] Uninstall-Logik als Klasse `Installation\Deinstallation`

### 0.11.0 – Rolle Supervisor

- [x] Rolle „Reisekosten: Supervisor“ hebt das Vier-Augen-Prinzip auf (eigene Reisen genehmigen, ablehnen, erstatten)
- [x] WordPress-Administratoren bleiben an das Vier-Augen-Prinzip gebunden
- [x] Nachweis: Warnung im Protokoll, Hinweis auf Detailseite und im PDF
- [x] Eigene Reisen in den Arbeitslisten und Menüzählern des Supervisors
- [x] Test `tests/test_supervisor.php`

### 0.12.0 – Erstattet auf

- [x] Pflichtangabe „Erstattet auf“ beim Erstatten (Überweisung, Bar, Verrechnung, Sonstiges) mit optionaler Bemerkung
- [x] Anzeige auf Detailseite, im PDF, CSV, Reiter „Erstattet“ und im Protokoll

### 1.1.0 – Abhängigkeit Members

- [x] Plugin Members ist Pflicht (`Requires Plugins: members`)
- [x] Rechte- und Rollengruppe „Reisekosten“ mit deutschen Bezeichnungen im Rollen-Editor von Members
- [x] Test `tests/test_members.php`

### 1.2.0 – Datum bei Spesen

- [x] Spalte `hbaes_rk_spesen.datum` (Schema 12), Pflicht und im Reisezeitraum, bestehende Spesen bleiben ohne Datum
- [x] Datum in Formular, Detailseite und PDF, Sortierung nach Datum, Prüfung bei Zeitraumänderungen

### 1.3.0 – Einstellung „Spesen nur innerhalb des Reisezeitraums“

- [x] Schalter unter *Einstellungen → Spesen* (Standard an); ausgeschaltet darf das Spesendatum außerhalb der Reise liegen
- [x] Zeitraumänderungen prüfen Spesen nur bei aktiver Einstellung, Änderung wird protokolliert

### 1.4.0 – Kürzung in Prozent oder Euro

- [x] Kürzung bei gestellten Mahlzeiten je Mahlzeit wahlweise in Prozent der 24-Std.-Pauschale oder als fester Betrag
- [x] Test `tests/test_kuerzung.php`
- [x] Tests räumen im Protokoll nur noch ihre eigenen Einträge auf (`rk_protokoll_aufraeumen()`)

### 1.5.0 – Vordefinierte Spesenarten

- [x] Liste von Spesenarten mit Einzelpreis unter *Einstellungen → Spesen* (z. B. Druckkosten, Portokosten)
- [x] Auswahl bei den Spesen, Betrag = Menge × Einzelpreis; „Sonstige“ fest eingebaut (Bezeichnung und Betrag frei, Faktor 1)
- [x] Schema 13: `menge` und `einzelpreis` in `hbaes_rk_spesen`, Anzeige auf Detailseite und im PDF
- [x] Test `tests/test_spesenarten.php`

### 1.6.0 – Kostenarten-Schalter und E-Mail-Benachrichtigungen

- [x] Einstellungen „Verpflegungsmehraufwand abrechnen“ und „Übernachtungskosten abrechnen“, Entwürfe werden angeglichen
- [x] E-Mail an die nächste Stufe bei jedem Statuswechsel, mit Deep Link zur Reise; Hauptschalter und je Ereignis ein Schalter
- [x] Protokoll bei Satzänderungen auch über den `add_option`-Weg
- [x] Tests `tests/test_kostenarten.php` und `tests/test_benachrichtigungen.php`, keine E-Mails aus Testläufen

### 1.7.0 – Blöcke für das Frontend

- [x] Gutenberg-Block „Reisekosten: Erfassung“ mit Rechteprüfung: Neue Reise, Positionen, Mahlzeiten, Belege, Einreichen im Frontend
- [x] Gutenberg-Block „Reisekosten: Meine Reisen“ mit Rechteprüfung: Liste der eigenen Reisen und Detailansicht im Frontend
- [x] Gemeinsame Vorlagen für Backend und Frontend, Rücksprung nach dem POST über `rk_ziel`
- [x] Test `tests/test_bloecke.php`

### 2.0.0 – Mandanten

- [x] Mandanten mit eigenen Reisen, Einstellungen (Pauschalen, km-Sätze, Kürzungen, Spesenarten, Schalter, E-Mails), Rollen, Rechten, Belegen, Backups und Protokoll
- [x] Standard-Mandant „Standard“ (umbenennbar), bestehende Daten und Rollen gehören dazu; bisheriger Reisekosten-Admin wird Admin aller Mandanten
- [x] Seite *Mandanten*: anlegen, umbenennen, leere löschen, Benutzer den Rollen zuordnen (Gruppenpflege), Backup und Wiederherstellung je Mandant
- [x] Rechtekennung mit Mandanten-ID, Mandantenname in Rollen, Rechtegruppen (Members), Überschriften (abschaltbar), PDF, CSV und E-Mails
- [x] Admin-Rolle je Mandant und globale Admin-Rolle über alle Mandanten
- [x] Aktiver Mandant je Benutzer mit Umschalter; Mandantenauswahl in den Blöcken „Erfassung“ und „Meine Reisen“
- [x] Test `tests/test_mandanten.php`

### 2.1.0 – Block „Genehmigung“

- [x] Gutenberg-Block „Reisekosten: Genehmigung“ mit Rechteprüfung (`hbaes_rk_genehmigen` im Mandanten des Blocks) und Mandantenauswahl
- [x] Liste „Reisen genehmigen“ mit Reitern Offen/Erledigt, Detailansicht mit Genehmigen und Ablehnen im Frontend
- [x] Nur Reisen des Block-Mandanten ab „eingereicht“, nicht archiviert; eigene nur für Supervisoren
- [x] Test `tests/test_bloecke.php` erweitert

### 2.2.0 – Block „Abrechnung“

- [x] Gutenberg-Block „Reisekosten: Abrechnung“ mit Rechteprüfung (`hbaes_rk_erstatten` im Mandanten des Blocks) und Mandantenauswahl
- [x] Liste „Reisen erstatten“ mit Reitern Offen/Erstattet, Detailansicht mit Erstatten (Zahlungsweg, Bemerkung) im Frontend
- [x] Nur genehmigte und erstattete Reisen des Block-Mandanten, nicht archiviert; eigene nur für Supervisoren
- [x] Test `tests/test_bloecke.php` erweitert

### 2.3.0 – Block „Übersicht“

- [x] Gutenberg-Block „Reisekosten: Übersicht“ mit Rechteprüfung (genehmigen, erstatten oder verwalten im Mandanten des Blocks) und Mandantenauswahl
- [x] Filter nach Status, Jahr und Antragsteller, Gesamtsumme, Seitennavigation, CSV-Export und Detailansicht im Frontend
- [x] CSV-Export mit Mandant im Link
- [x] Test `tests/test_bloecke.php` erweitert

### 2.4.0 – Block „Archiv“

- [x] Gutenberg-Block „Reisekosten: Archiv“ mit Rechteprüfung (wie die Archivseite) und Mandantenauswahl
- [x] Jahresabschluss und „Wieder öffnen“ aus dem Block, im Mandanten des Formulars, Rücksprung auf die Seite
- [x] Archivierte Reisen mit Filtern, CSV-Export und Detailansicht
- [x] Test `tests/test_bloecke.php` erweitert (eigener Test-Mandant)

### 2.4.1 – Block-Kategorie

- [x] Alle Blöcke in der eigenen Kategorie „Reisekosten“ im Block-Inserter

### 2.5.0 – Mandanten aus Quellen

- [x] Mandanten aus Azure-Gruppen, WordPress-Rollen, Taxonomien oder einer Textliste (CSV) übernehmen, mit Vorschlag je Eintrag; manuelles Anlegen bleibt
- [x] Eigene Quellen per Filter `hbaes_reisekosten_mandanten_quellen`
- [x] Rollen-Mapping je Mandant (Mitglieder einer Gruppe/Rolle → Rolle im Mandanten), Abgleich nach Azure-Sync, täglich und per Button; nur vom Mapping vergebene Rollen werden entzogen
- [x] Test `tests/test_quellen.php`

### 2.6.0 – Modernes Backend, Etappe 1: Optik und Layout

- [x] Status-Badges, Detailseite in Karten mit Summenkarte und Zwischensummen, Aktionsleiste
- [x] Tabellen auf schmalen Bildschirmen als Karten (`data-label`), in Blöcken nach Breite des Blocks (Container-Queries)
- [x] Gemeinsames Stylesheet für Backend und Blöcke
- [x] Einstellungen und Mandanten in Reitern nach Themen gruppiert
- [x] Filter in „Benutzer und Rollen“, absoluter Backup-Pfad je Mandant
- [x] Filter über Meine Reisen, Zu genehmigen, Zu erstatten, Papierkorb und Protokoll; „Zurück“ als Button
- [x] E-Mail mit dem PDF der Abrechnung nach der Erstattung an Antragsteller und/oder Abrechner (Schalter)

### 3.0.2 – Review von wordpress.org

- [x] Anzeigename „hbaes Reisekostenabrechnung“ (Slug bleibt)
- [x] Backup-Ordner mit zufälligem Namensteil
- [x] `load_plugin_textdomain()` entfernt, Restore-Hinweis nur auf den Reisekosten-Seiten
- [x] Zusätzliche Rechteprüfung direkt nach der Nonce (Papierkorb, Archiv, Ansicht-Umschalter)

### 3.0.1 – Plugin Check und wordpress.org

- [x] Englische `readme.txt` mit den Pflichtfeldern von wordpress.org
- [x] Belege über `wp_handle_upload()` statt `move_uploaded_file()`
- [x] `composer.json` im Paket, Hinweise an den Fehlalarmen von Plugin Check

### 3.0.0 – Modernes Backend, Etappe 4: neue Oberfläche

- [x] Arbeitsbereich als React-App ohne Build-Schritt (`wp.element`, `wp.components`): Dashboard, Meine Reisen, Neue Reise, Detail, Zu genehmigen, Zu erstatten, Übersicht, Archiv
- [x] REST-API um Listen, Detail, Kopfdaten, Dashboard und Jahresabschluss erweitert (`Rest\AppApi`)
- [x] Gleiche Adressen wie die klassischen Seiten, Wechsel ohne Neuladen, Menü und Zurück-Taste
- [x] Klassische Seiten als Rückfall: ohne JavaScript, je Benutzer per Link, je Mandant per Schalter
- [x] Test `tests/test_app.php`, Browsertest in Edge (ganzer Ablauf mit drei Rollen)

### 2.9.0 – Seite „Über“ und Blättern

- [x] Seite *Reisekosten → Über*: Leistungsübersicht aus der README zusammengefasst, Ablauf, Rollen, eigene Rechte, Neuerungen aus dem Changelog
- [x] Blättern in allen Tabellen mit einstellbarer Anzahl je Seite (*Ansicht anpassen*), Protokoll seitenweise über alle Einträge mit Filtern
- [x] Test `tests/test_blaettern.php`, Browsertest in Edge (Detailseite, Meine Reisen, Benutzer & Rollen, Block)

### 2.8.0 – Modernes Backend, Etappe 3: Bedienung ohne Neuladen

- [x] REST-API `hbaes-reisekosten/v1` für Positionen, Mahlzeiten, Belege und Statuswechsel (dieselben Dienste, Rechte und Protokolleinträge)
- [x] Detailseite ohne Neuladen in Backend und Blöcken, Positionen in der Karte bearbeiten, Belege per Drag & Drop mit Fortschritt
- [x] Rückfall auf die Formulare ohne JavaScript oder bei abgelaufener Nonce
- [x] Test `tests/test_rest.php`, Browsertest in Edge (Backend und Block)

### 2.7.0 – Modernes Backend, Etappe 2: Dashboard

- [x] Dashboard als Startseite: Kacheln, Erstattungen je Monat (SVG), Kostenarten, letzte Aktivitäten, Jahr wählbar
- [x] Nur Daten, die der Benutzer im aktiven Mandanten sehen darf (`sichtbarkeit_sql()`, Arbeitslisten wie die Menüzähler, `darf_ansehen()`)
- [x] „Meine Reisen“ als eigener Menüpunkt, alte Links bleiben gültig
- [x] Block „Reisekosten: Dashboard“ mit Mandantenauswahl
- [x] Test `tests/test_dashboard.php`

### 2.5.1 – Rollen-Mapping in der Benutzertabelle

- [x] Je Rolle die Gruppen anzeigen, aus denen das Mapping sie vergibt, Spalte „Gruppen im Mapping“

### Dokumentation

- [x] `docs/Reisekostenabrechnung-Ablauf.docx`: eine Reise vom Anlegen bis zum Archiv mit Screenshots (Beispiel-Mandant „Musterverein“, Stand 2.9.0)
- [x] `CLAUDE.md` mit Architektur- und Arbeitsregeln
- [x] `PROMPTS.md` mit allen Prompts der Entwicklung
- [x] `docs/architecture.md` mit detailliertem DB-Schema
- [x] `docs/api-spec.md` mit allen Schnittstellen (Seiten, admin-post-Aktionen, Downloads, Fehlercodes, Hooks, PHP-Dienste)
- [x] `.gitignore` für lokale Claude-Code-Einstellungen

## Offen

### Vor dem Livegang

- [ ] Auf einer Testumgebung mit **MariaDB** testen (lokal läuft alles nur auf SQLite), vor allem die Migrationen auf Schema 9 und 14 (Mandanten)
- [ ] Pauschalen und km-Sätze fachlich prüfen und ggf. unter *Einstellungen* anpassen
- [ ] `HBAES_REISEKOSTEN_BELEGE_DIR` (und optional `HBAES_REISEKOSTEN_BACKUP_DIR`) in der `wp-config.php` des Live-Servers auf einen Ordner außerhalb des Webroots setzen
- [ ] Rollen an die echten Benutzer vergeben (Nutzer, Genehmiger, Abrechnung, Reisekosten-Admin)
- [x] Eigene Testreise #10004 gelöscht (am 13.12.2026 in den Papierkorb verschoben)
- [x] Version 1.0.0 festlegen und den Hinweis „In Entwicklung“ in der README entfernen

### Qualität

- [x] Automatisierte Tests ins Repository übernommen (`tests/`, Ausführen mit `tests/alle-tests.ps1`)
- [x] Testerwartung für Seiten ohne Berechtigung korrigiert (WordPress liefert 404 statt 403, weil der Menüpunkt fehlt)
- [x] PHPCS mit den WordPress Coding Standards eingerichtet (`composer lint`), Code ohne Befunde
- [x] Übersetzungsvorlage `languages/hbaes-reisekostenabrechnung.pot` (WP-CLI `i18n make-pot`, ohne Warnungen)
- [x] `tests/test_uebersicht.php` auf einen eigenen Test-Mandanten umgestellt (Jahresabschluss und Wieder öffnen erfassten den Standard-Mandanten und damit echte Reisen)
- [x] 12 fehlschlagende Prüfungen in `test_kuerzung`, `test_spesen` und `test_spesenarten` behoben: Die Tests lasen das erste `_wpnonce` der Einstellungsseite, seit 2.0.0 ist das die Nonce des Mandanten-Umschalters (`options.php` → 403). Jetzt über `rk_einstellungen_nonce()` aus dem Einstellungsformular

### Ideen (noch nicht entschieden)

- [ ] PDF-Belege mit komprimierter Querverweistabelle direkt einbinden statt als Dateianhang (bräuchte den kostenpflichtigen FPDI-PDF-Parser)
- [ ] Neue Oberfläche auch für Einstellungen, Mandanten, Protokoll und Papierkorb sowie in den Blöcken
  

  

