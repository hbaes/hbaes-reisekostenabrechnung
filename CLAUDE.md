# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Kontext

Eigenes WordPress Plugin „Reisekostenabrechnung“.

Allgemeine Studio-/WP-CLI-Regeln stehen in der Root-`CLAUDE.md` → `AGENTS.md` → `STUDIO.md`.

## Architektur

PSR-4 unter `src/` (Namespace `Hbaes\Reisekosten\`), Autoloader von Composer (`vendor/autoload.php`). Alle Dienste sind
Instanzen mit **Konstruktor-Injektion**; `Container` (Autowiring per Reflection, eine geteilte Instanz je Klasse, Fabrik
für `wpdb`) erzeugt sie. Zugriff von außen nur über `Plugin::instanz()->holen( Klasse::class )`.

- `hbaes-reisekostenabrechnung.php`: Header, Konstanten `HBAES_REISEKOSTEN_*` (VERSION, FILE, DIR, URL), lädt den Autoloader,
  Aktivierungs-/Deaktivierungs-Hooks über `Plugin::aktivieren()`/`deaktivieren()`, startet `Plugin::instanz()->starten()`.
  `uninstall.php` ruft nur `Plugin::instanz()->deinstallieren()` auf
- `src/Plugin.php`: Singleton, baut den Container und registriert alle Hooks (Closures, die den Dienst erst beim Auslösen
  holen). Admin-Code wird nur bei `is_admin()` registriert
- **Neue Klassen** brauchen nur einen Konstruktor mit typisierten Parametern (`private readonly Dienst $dienst`), der Container
  löst sie auf. Zyklen wirft er als `LogicException`. Kein `global $wpdb` in Klassen: `$wpdb = $this->db->wpdb;`
  (`Infrastruktur\Datenbank`). Nach neuen Klassen `composer dump-autoload --no-dev` (optimierte Classmap)
- `Installation\Schema`: Schema über `dbDelta()`. `SCHEMA_VERSION` wird mit der Option `hbaes_reisekosten_schema_version`
  verglichen und bei `plugins_loaded` nachgezogen, weil der Aktivierungs-Hook bei Updates nicht läuft. **Bei jeder
  Schemaänderung `SCHEMA_VERSION` erhöhen**, neue Tabellen in `tabellen_sql()` eintragen. `Installation\Installer` enthält nur
  Aktivierung/Deaktivierung, `Installation\Migration` die Übernahme der alten `rk_`-Tabellen, `Installation\Deinstallation`
  den Uninstall
- `Admin\Admin`: Menü „Reisekosten“ (Slug `hbaes-reisekosten`, Capability `hbaes_rk_erfassen`)
- `Infrastruktur\Datenbank`: Tabellennamen immer über `$this->db->tabelle( 'reisen' )` (→ `{prefix}hbaes_rk_reisen`, bis
  Schema 8 `{prefix}rk_…`, `Migration::tabellen_migrieren()` kopiert die alten Tabellen samt IDs und löscht sie erst nach dem
  Zeilenvergleich). Kopf-Tabelle `hbaes_rk_reisen`, Positionen `hbaes_rk_fahrtkosten`, `hbaes_rk_verpflegung`,
  `hbaes_rk_uebernachtungen`, `hbaes_rk_spesen` und `hbaes_rk_belege` hängen über `reise_id` daran. Alle Summen laufen über
  `ReiseRepository::KOSTENARTEN` (fahrtkosten, verpflegung, uebernachtungen, spesen). Eine neue Kostenart braucht dort einen
  Eintrag, in `ReiseRepository::POSITIONEN` (wenn frei erfassbar), in `Datenbank::TABELLEN`, eine weitere Unterabfrage in
  `ReiseRepository::suchen()`/`export_zeilen()` sowie Abschnitte in Detailseite (Vorlage), PDF und CSV.
  Spesen haben ab Schema 12 ein Pflicht-Datum (Spalte nullable: Spesen von vorher bleiben ohne Datum und zeigen „–“), der
  Beleg ist optional. Ob das Datum im Reisezeitraum liegen muss, steuert die Einstellung `spesen_nur_im_reisezeitraum`
  (`Saetze::spesen_nur_im_reisezeitraum()`, Standard an), ausgewertet in `Validierung::spesen_validieren()`,
  `ReiseService::positionen_ausserhalb()` und `ReisenSeite::positions_formular()` (min/max). `positionen()` sortiert alle
  Typen nach `datum, id`.
  Vordefinierte Spesenarten mit Einzelpreis liegen in der eigenen Option `hbaes_reisekosten_spesenarten` (Liste aus `name`/`preis`,
  `Reisen\Spesenarten`, zweite Option der Settings-Gruppe, bereinigt in `Einstellungen::spesenarten_bereinigen()`, fehlt die
  Liste im POST, bleibt sie). Im Formular wählt `spesenart_wahl` eine Art oder `Spesenarten::SONSTIGE` (fest eingebaut:
  Freitext und Betrag, auch wenn das Feld fehlt). Bei einer Art rechnet `Validierung::spesen_validieren()` Betrag = Menge ×
  Einzelpreis und übernimmt Name, `menge` und `einzelpreis` in die Spese (ab Schema 13, bei „Sonstige“ NULL). Anzeige über
  `Spesenarten::text()`. Die Option ist im Backup (`daten.json` → `spesenarten`) und wird beim Uninstall gelöscht
- **Mandanten** (ab 2.0.0, Schema 14, `src/Mandanten/`): Tabelle `hbaes_rk_mandanten` (`MandantRepository`, Standard-Mandant
  ID 1, Name änderbar), `hbaes_rk_reisen.mandant_id`, `hbaes_rk_log.mandant_id` (0 = übergreifend, `Log` liest sie aus
  `kontext['mandant_id']`, sonst aus der Reise). Positionen und Belege hängen über die Reise am Mandanten:
  `Berechtigungen::mandant_von( $reise )`. Rechte je Mandant als `Rollen::cap( $cap, $m )` = `hbaes_rk_m<id>_<recht>`; die Rechte
  **ohne** Kennung gelten in allen Mandanten (nur WP-Admins und die globale Rolle `hbaes_rk_admin`). Fachliche Prüfungen
  immer über `Berechtigungen::kann( $uid, $cap, $mandant )` (liest die gespeicherten Rechte). Für Menüs/`current_user_can()`
  gibt `Kontext::rechte_im_mandanten()` (Filter `user_has_cap`) die Rechte des **aktiven** Mandanten als Rechte ohne Kennung.
  Aktiver Mandant: User-Meta `hbaes_reisekosten_mandant` (`Kontext::aktiv()`, Umschalter `Anzeige::umschalter_ausgeben()`),
  im Block per `Kontext::vorgabe_setzen()`. Listen, Archiv, Papierkorb, Protokoll und Einstellungen zeigen den aktiven
  Mandanten; Reise-bezogene Prüfungen den Mandanten der Reise. Einstellungen je Mandant: Optionsname über `Saetze::option( $m )`
  bzw. `Spesenarten::option( $m )` (Mandant 1 behält die alten Namen, sonst `…_m<id>`); Hooks auf Änderungen deshalb über
  `updated_option`/`added_option` mit `mandant_aus_option()`. Überschriften über `Anzeige::ueberschrift()` (Schalter
  `mandant_in_ueberschrift`). Schreiben: `MandantService` (anlegen, umbenennen, nur leere löschen, `rollen_setzen()`,
  Backup/Restore), Seite `Admin\MandantenSeite` (`CAP_MANDANTEN`, Reiter über `admin/js/reiter.js`: Container
  `hbaes-rk-reiterseite` mit `data-speicher`, Bereiche `hbaes-rk-thema`; Anker wie `#zuordnung` öffnen den passenden Reiter). Belege unter `m<id>/<Jahr>/…` (`Pfade::mandanten_ordner()`).
  Test: `tests/test_mandanten.php` (räumt nur Mandanten mit ID über dem Start-Höchstwert und Namen „RKTEST…“ auf).
  **Quellen und Rollen-Mapping** (ab 2.5.0, `src/Mandanten/Quellen/`, `Mandanten\Zuordnungen`): Schnittstelle `Quelle`
  (Einträge, optional Mitglieder), `Quellen::alle()` mit `azure` (Rollen `azure_…` aus Azure-Sync, Plugin wird nicht
  aufgerufen), `rollen`, `taxonomie:<name>`, `liste` und Filter `hbaes_reisekosten_mandanten_quellen`. Herkunft, Regeln und
  letzter Abgleich in der Option `Zuordnungen::option( $m )` (`…_zuordnung_m<id>`, auch für Mandant 1, keine Schemaänderung).
  `Zuordnungen::abgleichen()` vergibt fehlende Rollen und merkt sie im User-Meta `hbaes_reisekosten_zugeordnet`; entzogen
  werden **nur** markierte Rollen, und nur wenn alle Quellen des Mandanten lesbar waren (`mitglieder()` = null heißt
  unbekannt). `rollen_setzen()` entfernt beim Entziehen die Markierung. Abgleich nach `hbaes_azuresync_abgeschlossen`, im
  Cron und per Button. Schreiben aus der Oberfläche über `MandantService::uebernehmen()`, `zuordnung_speichern()`,
  `abgleichen()`. Test: `tests/test_quellen.php` (Abgleich aller Mandanten nur, wenn echte Mandanten keine Regeln haben)
- `Rechte\Rollen`: Rechtegruppen Nutzer (`hbaes_rk_erfassen`), Genehmiger (+`hbaes_rk_genehmigen`), Abrechnung
  (+`hbaes_rk_erstatten`) und Reisekosten-Admin (+`hbaes_rk_verwalten`, bewusst ohne Genehmigen/Erstatten, darf aber alle Reisen
  außer Entwürfen lesen) sowie Supervisor (erfassen, genehmigen, erstatten + `hbaes_rk_vier_augen_aufheben`). Ab 2.0.0 sind das Rollen **je Mandant**
  (`Rollen::rolle( $art, $m )`, Mandant 1 behält die alten Kennungen, seine Admin-Rolle heißt `hbaes_rk_m1_admin`);
  `hbaes_rk_admin` ist der Admin aller Mandanten (+`hbaes_rk_mandanten_verwalten`). WP-Administratoren
  haben alle Rechte aus `Rollen::alle_caps()`, **bewusst nicht** `CAP_VIER_AUGEN_AUFHEBEN`. Rechte nur über die `Rollen::CAP_*`-Konstanten prüfen. Neue
  Rollen/Caps brauchen eine höhere `SCHEMA_VERSION`, sonst werden sie auf bestehenden Installationen nicht angelegt
- **Pflicht-Plugin Members** (`Requires Plugins: members` im Header, WordPress verhindert die Aktivierung ohne Members).
  `Integration\Members` registriert bei den Members-Hooks (`members_register_cap_groups`, `members_register_caps`,
  `members_register_role_groups`, alle bei `init` Priorität 95) die Gruppe `hbaes-reisekosten`. Bezeichnungen der Rechte in
  `Rollen::rechte_bezeichnungen()`, **neue Caps dort eintragen**. Test: `tests/test_members.php`
- `Admin\Einstellungen`: Settings-API-Seite *Reisekosten → Einstellungen* für die Option `hbaes_reisekosten_saetze`
  (`Reisen\Saetze::OPTION`). Der Filter `option_page_capability_hbaes_reisekosten_einstellungen` ist nötig, weil `options.php`
  sonst `manage_options` verlangt. Neben Zahlenfeldern gibt es Schalter (`'typ' => 'schalter'` in `felder()`, gespeichert als
  1/0 in derselben Option, verstecktes Feld mit 0 vor der Checkbox). Fehlt ein Schalter in der Eingabe (`update_option()` mit
  alten Sätzen, Backup), behält `bereinigen()` den bisherigen Wert. **Achtung:** Entspricht der alte Wert dem registrierten
  Standard (`register_setting 'default'`), speichert `update_option()` über `add_option()` und feuert nur `add_option_<name>`,
  nicht `update_option_<name>`. Hooks auf Änderungen der Sätze deshalb immer auf beide hängen (siehe `Ereignisse`, `Plugin`)
- Schalter `verpflegung_abrechnen` / `uebernachtungen_abrechnen` (`Saetze::verpflegung_abrechnen()` usw.): Aus heißt, keine
  Verpflegungstage in `verpflegung_synchronisieren()`, `PositionService` lehnt Übernachtungen und Mahlzeiten ab
  (`rk_kostenart`), und `ReiseService::entwuerfe_angleichen()` (von `Plugin` bei Änderung der Schalter aufgerufen) entfernt
  sie aus **Entwürfen** (Papierkorb). Eingereichte und spätere Reisen bleiben unverändert; Detailseite und PDF zeigen die
  Abschnitte dann nur, wenn die Reise Positionen dazu hat
- `Reisen\Benachrichtigungen`: E-Mails bei Statuswechseln. `ReiseService::status_wechseln()` feuert danach
  `hbaes_reisekosten_status_geaendert` (ID, alt, neu, Benutzer). Eingereicht → alle mit `CAP_GENEHMIGEN`, genehmigt → alle mit
  `CAP_ERSTATTEN` und der Antragsteller, abgelehnt/erstattet → Antragsteller. Empfänger: dürfen die Reise ansehen, haben eine
  E-Mail-Adresse, sind nicht der Handelnde; das Recht darf nicht nur aus der Rolle `administrator` stammen; der Antragsteller
  bekommt die Mail der nächsten Stufe nur mit `CAP_VIER_AUGEN_AUFHEBEN`. Schalter `mail_aktiv` (Hauptschalter) und
  `mail_eingereicht|genehmigt|entschieden|erstattet` (`Saetze::benachrichtigung()`). Nach dem Erstatten optional das PDF
  (`mail_pdf_antragsteller`, `mail_pdf_abrechner`, Standard aus): `PdfErzeuger` schreibt es in einen temporären Ordner,
  nach dem Versand wird es gelöscht. HTML in `templates/mail/status.php`
  (Inline-Styles), Link mit `&von=genehmigen|erstatten`. Versand protokolliert im Bereich `benachrichtigung`
- `Reisen\Status` (Konstanten und reine Regeln) und `Rechte\Berechtigungen` (wer darf was): Workflow
  `entwurf → eingereicht → genehmigt|abgelehnt`, danach `genehmigt → erstattet`. Zurückziehen ist `eingereicht → entwurf`
  (nur der Ersteller). **Jede Statusänderung und jede Bearbeitung muss über `Berechtigungen::darf_wechseln()` bzw.
  `darf_bearbeiten()` laufen.** Bearbeiten geht nur im Entwurf. Niemand genehmigt, lehnt ab oder erstattet die eigene Reise
  (Vier-Augen-Prinzip), außer mit `CAP_VIER_AUGEN_AUFHEBEN` (Supervisor, `Berechtigungen::darf_vier_augen_aufheben()`). Dann
  protokolliert `ReiseService::status_wechseln()` als **Warnung** (`ohne_vier_augen` im Kontext), Detailseite und PDF zeigen einen
  Hinweis (`Status::selbst_entschieden()`/`selbst_erstattet()`, abgeleitet aus `entschieden_von`/`erstattet_von` = `benutzer_id`),
  und die Arbeitslisten/Menüzähler enthalten die eigenen Reisen (`Berechtigungen::listen_ausschluss()`). `abgelehnt` ist endgültig.
  Erstatten braucht `erstattet_auf` (`Status::erstattungswege()`, bei `sonstiges` zusätzlich `erstattung_bemerkung`), geprüft in
  `Validierung::erstattung_validieren()` und übergeben als 5. Parameter von `status_wechseln()`. Anzeige über `Status::erstattung_text()` Archivierte Reisen (`archiviert_am` gesetzt) sind komplett schreibgeschützt
  (`Status::ist_archiviert()`). Die Leseregel `darf_ansehen()` gibt es zusätzlich als SQL in `Berechtigungen::sichtbarkeit_sql()`
  (für Übersicht/Archiv): **beide gemeinsam ändern**, sie stehen in derselben Klasse
- Pauschalen und km-Sätze (DE) liegen in der Option `hbaes_reisekosten_saetze` (Standardwerte in `Saetze::standard()`,
  gelesen über `Saetze::alle()`). Mahlzeitenkürzung je Mahlzeit wahlweise in Prozent der 24-Std.-Pauschale
  (`kuerzung_<mahlzeit>_pct`) oder als fester Betrag (`kuerzung_<mahlzeit>_eur`), umgeschaltet über
  `kuerzung_<mahlzeit>_in_euro` (1 = Betrag), berechnet in `Saetze::kuerzung()`. In `Admin\Einstellungen` ist das der
  Feldtyp `kuerzung` (Optionsfelder mit je einem Zahlenfeld, beide Werte bleiben gespeichert). Die Einstellungsseite gliedert die Abschnitte
  in Reiter (`Einstellungen::themen()`, Vorlage gibt sie über `do_settings_fields()` als Karten aus, `admin/js/reiter.js`
  schaltet um). Alles bleibt **ein** Formular; ein neuer Abschnitt braucht einen Eintrag in `abschnitte()` und `themen()`
- Belege: Ordner aus der Konstante `HBAES_REISEKOSTEN_BELEGE_DIR` (wp-config.php, gedacht für **außerhalb des Webroots**),
  sonst Fallback `uploads/hbaes-reisekosten-belege/` (dort schützt nur die .htaccess, die unter nginx und auf dem Studio-Server
  nicht wirkt). Backups liegen in `HBAES_REISEKOSTEN_BACKUP_DIR`, sonst **neben** dem Belegordner (`…/hbaes-reisekosten-backup/`).
  Pfade immer über `Infrastruktur\Pfade::belege_verzeichnis()` bzw. `backup_verzeichnis()` holen. `hbaes_rk_belege.dateipfad`
  speichert den Pfad **relativ** zum Belegordner, deshalb ist ein Umzug ohne DB-Änderung möglich. Lokal zeigt die Konstante auf
  `../haralds-blog-2-private/reisekosten-belege`
- `Installation\Speicherort`: merkt sich die zuletzt genutzten Ordner in der Option `hbaes_reisekosten_speicherorte` und
  verschiebt bei `admin_init`, bei der Aktivierung und vor dem Uninstall-Backup die Dateien, wenn sich ein Ordner geändert hat.
  Vorhandene Dateien am Ziel werden nie überschrieben: Bei einem Konflikt bleibt der alte Ordner bestehen und es gibt einen
  Fehler im Log. Admin-Hinweis, wenn die Belege im Webroot liegen
- Fahrtkosten-Formular: `admin/js/reisen.js` (ohne Abhängigkeiten, nur auf `toplevel_page_hbaes-reisekosten` geladen). Der Button
  „Betrag berechnen“ nutzt `data-km-satz` an den `<option>`s. Das ist nur eine Vorschau, der Server rechnet beim Speichern selbst
- **Soft-Delete:** Alle Fachtabellen haben `geloescht_am` (das Protokoll nicht). **Jede Leseabfrage braucht
  `geloescht_am IS NULL`** (auch in Unterabfragen für Summen). Löschen setzt nur `geloescht_am`: `ReiseService::loeschen()`
  markiert Reise, Positionen und Belege mit **demselben** Zeitpunkt (immer nach jedem früheren Einzel-Löschen),
  `Reisen\Papierkorb::wiederherstellen()` holt genau diese Zeilen zurück. Ein einzeln gelöschter Beleg verliert zusätzlich die
  Verweise (`beleg_id = NULL`), seine Datei bleibt bis zum endgültigen Löschen liegen. `ReiseService::verpflegung_synchronisieren()`
  belebt einen gelöschten Tag wieder (eindeutiger Schlüssel `reise_id, datum`). Papierkorb unter *Reisekosten → Papierkorb*
  (`Admin\PapierkorbSeite`, nur `verwalten`). Nach `Papierkorb::PAPIERKORB_TAGE` (30) löscht `Papierkorb::papierkorb_leeren()`
  im täglichen Cron endgültig, samt Dateien (`BelegService::endgueltig_loeschen()`)
- `Installation\Backup`: Backups **je Mandant** unter `<Backup-Ordner>/m<id>/<Zeitstempel>/` (`daten.json` mit Mandant, Sätzen,
  Spesenarten, Reisen samt Positionen/Belegen, Protokoll des Mandanten, Benutzerzuordnung und Rollen; `belege/`). Backups vor
  2.0.0 direkt unter `<Backup-Ordner>/<Zeitstempel>/` zählen zum Standard. `Deinstallation` sichert alle Mandanten (Belege erst
  kopiert, nach Erfolg gelöscht). **Schlägt das Backup fehl, wird nichts gelöscht.** `Installer::aktivieren()` spielt je Mandant
  das neueste Backup ein, nur in Mandanten ohne Reisen (fehlende Mandanten werden angelegt, belegte IDs neu vergeben). Danach
  heißt das Backup `…-wiederhergestellt`. Neue Fachtabellen gehören in `Datenbank::TABELLEN`, neue Spalten
  mit Benutzer-IDs in `Datenbank::BENUTZER_SPALTEN`. Beides wird gesichert bzw. beim Restore gegen die Benutzernamen geprüft (die
  Zuordnung ID → Login steht in `daten.json` unter `benutzer`). Abweichungen werden nur als Warnung protokolliert, die IDs werden
  **nicht** umgeschrieben. Protokolleinträge werden beim Restore neu nummeriert
- `Installation\Wartung`: WP-Cron `hbaes_reisekosten_wartung` (täglich, wird bei `init` eingeplant und beim Deaktivieren
  entfernt). Ruft `Backup::aufraeumen()` auf (älter als 30 Tage, das neueste bleibt, nur Ordner
  `JJJJMMTT-HHMMSS[-<Zufall>][-wiederhergestellt]`, ab 3.0.2 mit 24 Zufallszeichen, damit der Ordner nicht erratbar ist), `Log::aufraeumen()` (älter als 90 Tage) und `Papierkorb::papierkorb_leeren()`. Alle
  nehmen zum Testen ein `$jetzt` entgegen
- **Schreibstellen** für Reisen und Positionen (`Reisen\…`): `ReiseService` (`anlegen`, `aktualisieren`, `loeschen`,
  `status_wechseln`), `PositionService` (`position_speichern`, `position_loeschen`, `mahlzeiten_speichern`), `Papierkorb`
  (`wiederherstellen`, `papierkorb_leeren`) und `Archiv` (`archivieren`, `archiv_oeffnen`). Lesen nur über `ReiseRepository`,
  Eingaben prüft `Validierung`. Jede schreibende Methode prüft die Rechte über `Berechtigungen`, protokolliert die Änderung (bei
  Änderungen mit Alt/Neu) und liefert bei Fehlern ein `WP_Error` aus `Reisen\Fehler`. Verweigerte Zugriffe laufen über
  `Fehler::zugriff_verweigert()` (schreibt eine Warnung ins Log). Statuswechsel arbeiten mit `WHERE status = <alt>` gegen
  parallele Änderungen
- Verpflegungstage werden **nicht** frei erfasst: `ReiseService::verpflegung_synchronisieren()` erzeugt sie aus Beginn und Ende
  (`Berechnung::verpflegungstage()`). Gestellte Mahlzeiten bleiben bei Zeitraumänderungen erhalten. Eine Zeitraumänderung wird
  abgelehnt, wenn Fahrten, Übernachtungen oder (bei aktiver Einstellung) Spesen danach außerhalb lägen
- `Reisen\Berechnung`: DE-Regeln (eintägig über 8 Std., An- und Abreisetag kleine, Zwischentage große Pauschale; Kürzung in
  Prozent der 24-Std.-Pauschale oder fester Betrag je Mahlzeit, höchstens bis 0; km-Geld nur für `pkw_privat` und `motorrad_privat`). Sätze werden beim
  Speichern in die Position übernommen. Die Reisedauer wird über `dauer_minuten()` (echte Zeitspanne in `wp_timezone()`,
  Sommerzeit beachtet) berechnet, in `Validierung::kopf_validieren()` als `hbaes_rk_reisen.dauer_minuten` mitgespeichert und über
  `ReiseRepository::dauer()` gelesen (Fallback: berechnen, wenn 0). `ReiseRepository::dauer_nachtragen()` füllt fehlende Werte
  beim Schema-Update und nach dem Restore. Anzeige über `dauer_text()`. Neue Kopffelder (z. B. `mitreisende`) gehören in
  `ReiseService::KOPF_FELDER` und `kopf_validieren()`, damit sie gespeichert und mit Alt/Neu protokolliert werden
- `Belege\BelegService`: Upload über `hochladen()` (prüft `is_uploaded_file`), Ablage über `ablegen()`. Geprüft wird der echte
  Dateityp per `wp_check_filetype_and_ext` (PDF, JPG, PNG, max. 10 MB). Auf der Platte liegt die Datei als
  `<Jahr>/<32 Zufallszeichen>.<ext>`. `pfad()` verhindert Path-Traversal per `realpath`. Ausgeliefert wird nur über
  `BelegDownload::ausliefern()` mit `darf_ansehen()`. Lesen über `BelegRepository`
- PDF (`src/Pdf/`): `PdfExport::ausliefern()` mit `darf_ansehen()`, `PdfErzeuger::erzeugen()` ohne Rechteprüfung, Belege als
  Anlage in `PdfAnlagen`. Layout, Tabellen, Kopf-/Fußzeile, Wasserzeichen und Dateianhänge stehen in `PdfDokument` (erweitert das
  präfixierte `Hbaes\Reisekosten\Vendor\setasign\Fpdi\Fpdi`, wird vom Autoloader erst beim Erzeugen geladen). **Texte immer über
  `PdfDokument::kodieren()`** (UTF-8 → Windows-1252 für die Standardschriften). Eigene Methoden dort nicht wie FPDF-Methoden
  nennen: PHP unterscheidet bei Methodennamen nicht zwischen Groß- und Kleinschreibung (`text()` kollidiert mit `FPDF::Text()`).
  Für Seiten ohne Kopf-/Fußzeile `naechste_ohne_rahmen` **vor** `AddPage()` setzen, weil FPDF die Fußzeile erst beim nächsten
  `AddPage()` zeichnet. Das freie FPDI liest keine PDFs mit komprimierter Querverweistabelle (PDF 1.5+) und keine verschlüsselten.
  Solche Belege werden als Dateianhang (`EmbeddedFiles`) eingebettet, und eine Hinweisseite verweist darauf.
  Gerenderte Seiten lassen sich lokal mit Ghostscript prüfen (`C:\Program Files\gs\gs10.03.0\bin\gswin64c.exe -sDEVICE=png16m`)
- FPDF/FPDI kommen per Composer (require-dev) und werden von `tools/vendor-praefixieren.php` nach `vendor-prefixed/` kopiert und
  präfixiert (`FPDF` → `Hbaes_Reisekosten_Vendor_FPDF`, `setasign\` → `Hbaes\Reisekosten\Vendor\setasign\`). `vendor-prefixed/`
  nie von Hand ändern (Versionen in der README dort). Strauss/Mozart laufen unter Windows nicht zuverlässig
- `Infrastruktur\Ereignisse`: protokolliert Satzänderungen, Rollenvergabe und -entzug (`add_user_role`/`remove_user_role`,
  **nicht** `set_user_role`, sonst doppelt) und das Löschen von Benutzern mit Reisen
- Admin-Oberfläche (`src/Admin/`): `ReisenSeite` gibt die Seiten aus (`?page=hbaes-reisekosten&aktion=ansehen|bearbeiten|position`,
  `?page=hbaes-reisekosten-neu`, `-genehmigen` und `-erstatten` mit `&reiter=erledigt|erstattet`), `ReisenAktionen` enthält alle
  `admin-post.php`-Handler (`hbaes_rk_*`). Die Nonces sind pro Objekt (z. B. `hbaes_rk_status_<id>`). Nach dem POST folgt immer
  ein Redirect, Meldung und Eingaben kommen über das Transient `hbaes_rk_meldung_<uid>`. Die Handler enthalten keine Fachlogik,
  sie rufen nur die Dienste auf. Genehmiger und Abrechnung öffnen eine Reise über dieselbe Detailseite (`&von=genehmigen|erstatten`
  steuert nur den Zurück-Link). Welche Buttons erscheinen, entscheidet allein `darf_wechseln()`. Die Listen holen die Daten über
  `ReiseRepository::nach_status()`, eigene Reisen sind dort ausgeschlossen. Die Menüpunkte werden nur bei passender Capability
  registriert, ohne das Recht gibt WordPress deshalb 404 statt 403 zurück
- **Blöcke** (`Frontend\Bloecke`, `blocks/`): `hbaes-reisekosten/erfassung` (Startansicht `neu`),
  `hbaes-reisekosten/meine-reisen` (Startansicht `liste`) sowie die Listen-Blöcke `hbaes-reisekosten/genehmigung`
  (`ReisenSeite::START_GENEHMIGEN`), `hbaes-reisekosten/abrechnung` (`START_ERSTATTEN`), `hbaes-reisekosten/uebersicht`
  (`START_UEBERSICHT`), `hbaes-reisekosten/archiv` (`START_ARCHIV`) und `hbaes-reisekosten/dashboard` (`START_DASHBOARD`, nur die
  Übersicht, ohne Links ins Backend). Das Recht je Block prüft `ReisenSeite::darf_block()`
  (Genehmigung/Abrechnung: `CAP_GENEHMIGEN` bzw. `CAP_ERSTATTEN` aus `LISTEN_BLOECKE`, Übersicht/Archiv: `darf_uebersicht()`,
  sonst `CAP_ERFASSEN`), Kategorie `Bloecke::KATEGORIE` (`hbaes-reisekosten`, Filter `block_categories_all`, in jeder
  `block.json` als `category`), dynamisch (`render_callback`), ohne Build-Schritt (`blocks/editor.js`
  mit `wp.element.createElement`, im Editor nur ein Platzhalter; Stil `blocks/frontend.css`, Frontend-Skript ist `admin/js/reisen.js`).
  Ausgabe über `ReisenSeite::frontend_ausgeben( $start, $basis )`: **dieselben Vorlagen** wie im Backend. Deshalb in Vorlagen
  Links nur über `$this->seiten_url()` bzw. `neu_url()` (nicht `url()`/`admin_url()`), in jedes Formular `$this->ziel_feld()`
  nach dem Nonce-Feld und `$this->knopf_absenden()` statt `submit_button()` (gibt es im Frontend nicht). Im Frontend heißen die
  Parameter `rk_aktion`, `rk_reise`, `rk_typ`, `rk_pos`, `rk_reiter` und die Filter `rk_status`, `rk_jahr`,
  `rk_antragsteller`, `rk_seite` (`ReisenSeite::FRONTEND_PARAMETER`, nicht `paged`: WordPress-Query-Variable). Die zusätzliche
  Leseregel steht in `ReisenSeite::im_block_sichtbar()`: Erfassung/Meine Reisen nur **eigene** Reisen; Listen-Blöcke nur
  ihre Liste (`genehmigen_liste()`, `erstatten_liste()` bzw. `Uebersicht::frontend_ausgeben( $basis, $archiv )`) und
  `ansehen` (andere Aktionen zeigen die Liste, die Detailseite ohne Bearbeiten) mit Reisen des Block-Mandanten, nicht
  archiviert (Archiv: nur archivierte);
  Genehmigung/Abrechnung zusätzlich nur Status aus `LISTEN_STATUS` und eigene nur mit `CAP_VIER_AUGEN_AUFHEBEN`
  (`listen_ausschluss()`), Übersicht wie `sichtbarkeit_sql()` (eigene eingeschlossen), also jeweils dasselbe wie die Liste.
  In den Übersicht-Vorlagen Links nur über `liste_url()`/`detail_url()`, Feldnamen über `feldname()`. `ReisenAktionen::weiter()` leitet bei gültigem `rk_ziel` (nur diese Website, nicht
  wp-admin, geprüft in `ReisenSeite::ziel_aus_anfrage()`) über `ReisenSeite::frontend_ziel()` zurück ins Frontend,
  `Uebersicht::weiter()` (Jahresabschluss, Wieder öffnen) auf die Seite des Blocks. Die Archiv-Formulare tragen den
  Mandanten der Anzeige (`formular_mandant_ziel()`), die Handler arbeiten in diesem Mandanten (`post_mandant()`, Rechte prüft
  `Archiv`). Rechte: nicht angemeldet → Anmelde-Link, ohne
  `CAP_ERFASSEN` → Hinweis. Seiten mit den Blöcken senden `nocache_headers()` und `DONOTCACHEPAGE`. Test: `tests/test_bloecke.php`
  (Testseiten mit Titel „RKTEST…“ räumt `bootstrap.php` weg)
- **HTML steht in Vorlagen** unter `templates/admin/<seite>/<methode>.php` (Namespace `Hbaes\Reisekosten\Admin`). Die
  Controller-Methode bereitet die Daten auf und ruft `$this->vorlage( 'reisen-seite/detail', get_defined_vars() )` (Trait
  `Vorlagen`). Die Vorlage läuft im Kontext der Seite: `$this` ist der Controller, seine Hilfsmethoden (`seiten_url()`, `geld()`,
  `status_button()` …) sind nutzbar. In Vorlagen keine Fachlogik und keine Datenbankzugriffe, nur Ausgabe (immer escapen).
  Klassen in Vorlagen brauchen ein `use` im Dateikopf. **Aussehen** (ab 2.6.0): gemeinsames Stylesheet
  `admin/css/reisekosten.css` (Handle `Admin::STIL`, im Backend auf allen Reisekosten-Seiten, im Frontend Abhängigkeit von
  `blocks/frontend.css`), nur Klassen `hbaes-rk-…`, keine Inline-Styles. Status immer über `$this->status_marke( $reise )`,
  Abschnitte als `<section class="hbaes-rk-karte">` mit `hbaes-rk-karte-kopf`, Beträge mit `class="num"`. Listen- und
  Positionstabellen tragen `hbaes-rk-tabelle` und an jeder Zelle `data-label` (Beschriftung in der mobilen Kartenansicht)
- **Dashboard** (ab 2.7.0): `page=hbaes-reisekosten` **ohne** `aktion` ist das Dashboard (`ReisenSeite::dashboard()`, Vorlage
  `reisen-seite/dashboard.php`), „Meine Reisen“ hat den eigenen Slug `ReisenSeite::SLUG_MEINE`; `ReisenSeite::url()` ohne
  `aktion` zeigt deshalb auf „Meine Reisen“, `aktion=liste` bleibt gültig, `menue_markieren()` (Filter `submenu_file`) markiert
  bei Detailseiten den passenden Menüpunkt. Zahlen nur über `Reisen\Kennzahlen` (fremde Reisen über `sichtbarkeit_sql()`,
  Arbeitslisten wie die Menüzähler mit `listen_ausschluss()`, Aktivitäten aus dem Protokoll Bereich `status` mit
  `darf_ansehen()` je Reise). Diagramme als SVG in der Vorlage, Farben der Kostenarten über `hbaes-rk-serie--<art>`
  (Palette in `reisekosten.css`). Test: `tests/test_dashboard.php`
- **Ohne Neuladen** (ab 2.8.0): REST-API `Rest\RestApi` (`hbaes-reisekosten/v1`, Routen unter `/reisen/<id>/…` für Status,
  Positionen, Mahlzeiten, Belege) ruft wie `ReisenAktionen` nur die Dienste auf, keine Fachlogik; Fehlercodes → HTTP-Status
  in `RestApi::HTTP_STATUS`. `admin/js/ohne-neuladen.js` fängt Formulare innerhalb von `.hbaes-rk-detail` ab (Route über das
  versteckte Feld `action`), schickt sie ohne `_wpnonce` (WordPress zieht das Feld dem Header `X-WP-Nonce` vor) und lädt danach
  dieselbe Seite im Hintergrund, um nur `.hbaes-rk-detail` zu ersetzen. Neue Formulare der Detailseite brauchen deshalb einen
  Eintrag in `route()` im Skript und eine Route in `RestApi`, sonst laufen sie normal über `admin-post.php`. Skripte, die
  Formulare einrichten, müssen über `window.hbaesRkFormulare( wurzel )` erneut aufrufbar sein (`reisen.js`). Eingebunden über
  `RestApi::skript_einbinden()` (Hauptseite im Backend, Blöcke). Erfolgsmeldungen von Statuswechseln in `Status::wechsel_meldung()`.
  Test: `tests/test_rest.php`
- **Neue Oberfläche** (ab 3.0.0): React-App `admin/js/app/app.js` **ohne Build** (`wp.element.createElement`,
  `wp.components`, `wp.apiFetch`, `wp.i18n`; kein JSX, kein npm) für den Arbeitsbereich: Dashboard, Meine Reisen, Neue Reise,
  Detail, Zu genehmigen, Zu erstatten, Übersicht, Archiv. `Admin\App::aktiv()` entscheidet: Schalter `neue_oberflaeche` des
  aktiven Mandanten (`Saetze::neue_oberflaeche()`, Standard an) und User-Meta `hbaes_reisekosten_klassisch` ≠ 1 (Umschalten per
  GET `hbaes_rk_ansicht=klassisch|neu` mit Nonce `hbaes_rk_ansicht`, `App::umschalt_url()`). Die Seiten-Methoden in
  `ReisenSeite`/`Uebersicht` geben dann nur die Hülle aus (`App::ausgeben( $ansicht )` → `#hbaes-rk-app` mit `data-ansicht`,
  noscript-Link auf die klassische Ansicht) und laden `reisen.js`/`ohne-neuladen.js` nicht. Die Ansicht steht in der URL wie
  bei den klassischen Seiten (`page`, `aktion`, `reise`, `von`, `reiter`, Filter), gewechselt wird per `history.pushState`.
  Lesen und Kopfdaten über `Rest\AppApi` (`/kontext`, `/reisen?ansicht=…`, `/reisen/<id>/detail`, `POST|PUT|DELETE /reisen`,
  `/dashboard`, `/archiv/<jahr>`), Positionen/Mahlzeiten/Belege/Status über `Rest\RestApi`. Wie dort **keine Fachlogik**:
  Rechte über `Berechtigungen`, Listen wie die klassischen Seiten (`nach_status()` + `listen_ausschluss()`, `suchen()`). Links
  mit Nonce für JSON über `AppApi::nonce_url()` (nicht `wp_nonce_url()`, das `&amp;` liefert). Neue Funktionen des
  Arbeitsbereichs brauchen beides: klassische Vorlage **und** App. Blöcke bleiben klassisch. `tests/bootstrap.php` markiert
  neue Testbenutzer als klassisch (Tests prüfen das HTML der klassischen Seiten); `tests/test_app.php` testet die App-API
- **Blättern** (ab 2.9.0): Einträge je Seite über `Admin\Seitenweise::pro_seite()` (User-Meta `hbaes_reisekosten_pro_seite`,
  Feld unter „Ansicht anpassen“ auf allen Reisekosten-Seiten außer Einstellungen/Über, gespeichert über den Filter
  `set_screen_option_…`). Protokoll (`Log::suchen()`, `bereiche()`), Übersicht und Archiv blättern serverseitig, alle
  anderen Tabellen im Browser: **jede neue Tabelle mit mehr als 10 möglichen Zeilen** bekommt
  `data-pro-seite="<?php echo (int) $this->pro_seite(); ?>"` (`admin/js/tabellenfilter.js`; Zeilen mit `.hbaes-rk-leer`
  zählen nicht, ausgeblendete Zeilen bleiben im Formular). Eigene Filter setzen ihre Bedingung über
  `window.hbaesRkTabelle( tabelle ).filtern( name, passt )` (wie `rollenfilter.js`), nach einem Austausch per
  `ohne-neuladen.js` richtet `window.hbaesRkTabellen( wurzel )` neu ein (Seite bleibt). Bewusst ohne Blättern: Mapping-Regeln
  (leere Zeilen zum Hinzufügen am Ende) und Spesenarten in den Einstellungen (bearbeitbare Liste)
- **Seite „Über“** (ab 2.9.0, `Admin\UeberSeite`, Slug `hbaes-reisekosten-ueber`, Recht `CAP_ERFASSEN`): Leistungsübersicht
  von Hand in `UeberSeite::leistungen()` (Zusammenfassung der README, **neue Funktionen dort ergänzen**), „Neu in Version …“
  liest `neuigkeiten()` aus dem obersten `###`-Eintrag unter `## Changelog` der README (nur `code`, **fett** und https-Links)
- `Admin\Uebersicht`: Seiten *Übersicht* (`hbaes-reisekosten-uebersicht`) und *Archiv* (`hbaes-reisekosten-archiv`) mit den
  GET-Filtern `status`, `jahr` (Reisebeginn), `antragsteller` und `paged` (im Block mit Präfix, siehe Blöcke). Der CSV-Link
  trägt den Mandanten (`mandant`), `csv_export()` prüft das Recht in diesem Mandanten. Daten über `ReiseRepository::suchen()` und
  `filter_werte()`. Der Menüeintrag braucht genau eine Capability, deshalb `menue_capability()` (erste von
  genehmigen/erstatten/verwalten). Jahresabschluss über `Archiv::archivieren()` (Abrechnung oder Admin, nur
  `Archiv::ARCHIV_STATUS` = erstattet/abgelehnt mit Reisebeginn im Jahr, kein zukünftiges Jahr), Wieder-Öffnen über
  `archiv_oeffnen()` (nur verwalten). CSV-Export über `admin-post.php?action=hbaes_rk_csv&bereich=uebersicht|archiv` (GET mit
  Nonce `hbaes_rk_csv`, dieselben Filter, Daten blockweise über `ReiseRepository::export_zeilen()`, Freitext immer über
  `csv_text()` gegen CSV-Injection, jeder Export ins Log). Archivierte Reisen fehlen in `nach_status()` (Arbeitslisten).
  Gemeinsame Seiten-Hilfen (Meldungen, `geld()`, `zeitraum()` …) stehen im Trait `Admin\SeitenHilfen`. Filter über Listen
  (ohne Neuladen): Trait `Admin\TabellenFilter` (`tabellen_filter( $id, $auswahl )`, Zeilen mit `data-<schlüssel>`,
  `data-betrag`, Summenzelle `data-summe`) und `admin/js/tabellenfilter.js` (Backend und Blöcke)
- Uninstall bricht ab, wenn noch alte `rk_`-Tabellen mit Daten existieren (fehlgeschlagene Migration, nicht im Backup)
- Tests unter `tests/` (Regeln in `tests/README.md`): jedes Skript beginnt mit `require __DIR__ . '/bootstrap.php';`
  (läuft nur unter WP-CLI in `local`/`development`, Sicherheitsnetz, `rk()`, `rk_testordner()`, `rk_testdateien()`).
  Testskripte löschen nur die eigenen Testdaten (auch die im Papierkorb, also physisch per `DELETE`) und nur die eigenen
  Protokolleinträge über `rk_protokoll_aufraeumen()` (nach dem Teststart, vom Skript selbst geschrieben, per Action
  `hbaes_reisekosten_protokolliert` erfasst, von Testbenutzern, zu Testreisen oder mit „RKTEST“), nie pauschal
  `id > MAX(id)`, weil sonst parallele Aktionen echter Benutzer mitgelöscht werden, und nie das ganze Protokoll. Das Aufräumen per
  `register_shutdown_function()` **und** `set_exception_handler()` registrieren (nach einem Fatal Error beendet `wp_die()` das
  Skript, ohne die Shutdown-Funktionen auszuführen). Dateien nur in `rk_testordner()` schreiben, nie in den Plugin-Ordner.
  E-Mails: `bootstrap.php` blockiert `wp_mail()` im Skript (`pre_wp_mail`, Priorität 5) und schaltet `mail_aktiv` für die
  Laufzeit aus (HTTP-Anfragen laufen in einem eigenen Prozess); `rk_einstellungen_zuruecksetzen()` stellt ihn als letzte
  Shutdown-Funktion wieder her. Schalter in Tests nur per `option_…`-Filter umlegen, nicht speichern, sonst gleicht
  `entwuerfe_angleichen()` echte Entwürfe an
  Nonces für HTTP-Tests hängen am Session-Token: vor `wp_create_nonce()` das `LOGGED_IN_COOKIE` in `$_COOKIE` setzen.
  Nonces aus dem HTML nur aus dem abgeschickten Formular lesen (davor steht der Mandanten-Umschalter mit eigener Nonce),
  für die Einstellungen `rk_einstellungen_nonce()`
- `Infrastruktur\Log`: internes Log in `hbaes_rk_log`, Zeitpunkt in UTC. Schreiben mit `info()`, `warnung()` und `fehler()`,
  danach feuert die Action `hbaes_reisekosten_protokolliert` (ID, Stufe, Bereich).
  Das Log zählt nicht als Fachtabelle (`Datenbank::TABELLE_LOG`), wird aber gesichert. Anzeige unter *Reisekosten → Protokoll*
  (`Admin\Protokoll`). Gab es beim Restore Warnungen, setzt das die Option `hbaes_reisekosten_restore_warnungen` und blendet einen
  Admin-Hinweis ein
- Uninstall lokal testen **nur mit** `studio wp plugin uninstall hbaes-reisekostenabrechnung --skip-delete`,
  sonst löscht WP-CLI den Plugin-Ordner samt `.git`
- Methoden- und Klassennamen auf Deutsch (`aktivieren`, `schema_pruefen`, `menue_anlegen`, `ReiseRepository` …)

## Release und wordpress.org

- Zwei Readmes: `README.md` (deutsch, Entwicklung, Changelog für die Seite „Über“) und `readme.txt` (englisch, Format von
  wordpress.org). Bei jeder Version **beide** anpassen: `Stable tag` in `readme.txt` = `Version` im Plugin-Kopf, Changelog in
  beiden. `Tested up to` auf die aktuelle WordPress-Version halten
- Paket = `git archive --prefix=hbaes-reisekostenabrechnung/` (Ausschlüsse über `export-ignore` in `.gitattributes`: Tests,
  Tools, Doku, CLAUDE.md …). Vor jedem Release Plugin Check auf das entpackte Paket: `studio wp plugin check <Ordner>`. Echte
  Fehlalarme mit `phpcs:ignore … -- Grund` und dem Code von Plugin Check markieren (z. B.
  `PluginCheck.Security.DirectDB.UnescapedDBParameter`), Vorlagen tragen oben ein `phpcs:disable` für
  `PrefixAllGlobals.NonPrefixedVariableFound`
- Hochgeladene Dateien nur über `wp_handle_upload()` (`BelegService::upload_ablegen()` mit Filter auf `upload_dir`), nie
  `move_uploaded_file()`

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
- Klassen im Namespace `Hbaes\Reisekosten\` (PSR-4 unter `src/`), globale Namen (Optionen, Hooks, Konstanten) mit Präfix `hbaes_reisekosten_…` bzw. `HBAES_REISEKOSTEN_…`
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
- Composer (README → Entwicklung): `composer install` holt FPDF/FPDI und präfixiert sie (`pre-autoload-dump`),
  danach `composer install --no-dev`, damit `vendor/` nur den Autoloader enthält. `vendor/`, `vendor-prefixed/` und
  `composer.lock` sind eingecheckt, das Plugin läuft ohne Composer auf dem Server. Neue Klassen unter `src/` brauchen
  `composer dump-autoload --no-dev` (optimierte Classmap). Ein Composer im PATH gibt es lokal nicht.
- Tests: `.\tests\alle-tests.ps1` (PowerShell, aus dem Plugin-Ordner; Exit-Code 1 bei Fehlern), Datenstand vorher/nachher mit
  `studio wp eval-file wp-content\plugins\hbaes-reisekostenabrechnung\tests\zustand.php`.
- Übersetzungsvorlage `languages/hbaes-reisekostenabrechnung.pot` nach Textänderungen neu erzeugen (Befehl in der README,
  `studio wp i18n make-pot … --exclude=tests,tools,vendor,vendor-prefixed,docs,node_modules`). Die Ausgabe soll ohne Warnungen
  sein: jeder Text mit Platzhaltern braucht einen `/* translators: */`-Kommentar direkt vor `__()`, mehrere Platzhalter
  nummeriert (`%1$s`). Marker, die JavaScript ersetzt, als `{name}` schreiben, nicht mit `%`
- Lint: `composer lint` (PHPCS mit WordPress Coding Standards, Regeln in `phpcs.xml.dist`) bzw. `composer lint:fix` (PHPCBF).
  PHPCS liegt in require-dev, also vorher `composer install` und vor dem Commit wieder `composer install --no-dev`. Der Code soll
  ohne Befunde durchlaufen. Ausnahmen nur mit Begründung: `phpcs:ignore` bzw. `phpcs:disable … -- Grund` direkt an der Stelle,
  grundsätzliche Ausnahmen in `phpcs.xml.dist`. **Nach `lint:fix` die Vorlagen prüfen:** PHPCBF bricht Arrays in HTML-Attributen
  um (deshalb ist die Array-Regel für `templates/` aus) und machte aus den früheren Text-Markern `%satz` nummerierte Platzhalter (deshalb heißen sie jetzt `{satz}`)
- Oberfläche per HTTP testen: Auf der Site-URL (`studio wp option get siteurl`) mit `wp_remote_get`/`wp_remote_post`
  aus einem `eval-file`-Skript. Die Auth-Cookies dafür erzeugt man mit `WP_Session_Tokens::create()` und
  `wp_generate_auth_cookie()`, die Nonces liest man aus dem HTML der Formulare. Testdaten mit Präfix (`RKTEST`) anlegen
  und danach wieder entfernen

## Dokumentation
- DB-Schema: @docs/architecture.md
- Schnittstellen (Seiten, admin-post-Aktionen, Hooks, PHP-Dienste): @docs/api-spec.md
- Roadmap: @docs/roadmap.md
