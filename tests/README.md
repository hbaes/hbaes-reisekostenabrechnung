# Tests

Integrationstests gegen die laufende lokale WordPress-Studio-Seite: Sie rufen die Dienste über den Container auf
und testen die Oberfläche per HTTP (Login-Cookies, Nonces aus dem HTML, Uploads).

## Ausführen

In **PowerShell** (`studio` gibt es nur dort), aus dem Plugin-Ordner:

```powershell
.\tests\alle-tests.ps1                      # alle test_*.php, Exit-Code 1 bei Fehlern
.\tests\alle-tests.ps1 -Muster 'test_pdf*'  # einzelne Tests
studio wp eval-file wp-content\plugins\hbaes-reisekostenabrechnung\tests\test_reisen.php   # aus dem Site-Ordner
studio wp eval-file wp-content\plugins\hbaes-reisekostenabrechnung\tests\zustand.php       # Datenstand (nur lesend)
```

Jede Prüfung gibt eine Zeile `OK …` oder `FEHLER …` aus.

## Regeln

- Jedes Testskript beginnt mit `require __DIR__ . '/bootstrap.php';`. Das Skript läuft nur über WP-CLI und nur bei
  `wp_get_environment_type()` = `local` oder `development`; direkt im Browser aufgerufen beendet es sich sofort.
- Testdaten: Reisen mit Zweck `RKTEST …`, Benutzer `rktest_…`. Das Sicherheitsnetz in `bootstrap.php` entfernt am
  Ende (auch nach einem Abbruch) nur, was während des Laufs entstanden ist: diese Reisen samt Positionen und Dateien,
  die Testbenutzer und die Protokolleinträge des Tests. **Nie das ganze Protokoll leeren.**
- Protokoll aufräumen nur mit `rk_protokoll_aufraeumen()`, nie pauschal `DELETE … WHERE id > <Start>`: Wer parallel im
  Backend arbeitet, schreibt in dieselbe Tabelle. Gelöscht werden nur Einträge nach dem Start, die das Testskript selbst
  geschrieben hat (Action `hbaes_reisekosten_protokolliert`), die von Testbenutzern stammen (HTTP-Anfragen), die zu einer
  Testreise gehören (`reise_id` im Kontext) oder „RKTEST“/„rktest_“ enthalten (direkt eingefügte Einträge). Direkt per
  `$wpdb->insert()` geschriebene Testeinträge deshalb immer mit „RKTEST“ kennzeichnen.
- Keine E-Mails: `bootstrap.php` blockiert `wp_mail()` im Skript und schaltet den Hauptschalter `mail_aktiv` für die
  Laufzeit aus (HTTP-Anfragen). Wiederhergestellt wird er als letzte Shutdown-Funktion. Tests, die Mails prüfen, fangen sie
  mit einem eigenen `pre_wp_mail`-Filter (Priorität ab 10) ab und schalten die Benachrichtigungen nur per
  `option_hbaes_reisekosten_saetze`-Filter ein (siehe `test_benachrichtigungen.php`).
- Schalter für Kostenarten (`verpflegung_abrechnen`, `uebernachtungen_abrechnen`) nie speichern: Das gleicht alle Entwürfe an,
  auch die echter Benutzer. Per Filter umlegen und `entwuerfe_angleichen()` mit den eigenen Reise-IDs aufrufen.
- Aktionen, die **alle** Reisen eines Mandanten erfassen (Jahresabschluss, Archivjahr öffnen, Angleichen nach
  Einstellungsänderungen), nur in einem eigenen Test-Mandanten „RKTEST…“ ausführen, nie im Standard-Mandanten oder einem
  echten (siehe `test_uebersicht.php`, `test_bloecke.php`). Aufgeräumt wird der Mandant nur, wenn seine ID über dem
  Höchstwert vom Teststart liegt **und** sein Name mit „RKTEST“ beginnt, als Shutdown-Funktion nach dem Löschen der Reisen.
- Dienste über `rk( Klasse::class )` holen (Container des Plugins).
- Dateien nur in `rk_testordner()` schreiben (temporär, wird gelöscht). Testbelege liefert `rk_testdateien()`
  (JPG, PNG, mehrseitiges PDF, PDF mit Querverweis-Stream, verschlüsseltes PDF), sie werden bei jedem Lauf erzeugt.
- Nonces für HTTP-Tests hängen am Session-Token: vor `wp_create_nonce()` das `LOGGED_IN_COOKIE` in `$_COOKIE` setzen.
- Nonces aus dem HTML immer aus **dem** Formular lesen, das man abschickt, nie das erste `_wpnonce` der Seite: Auf allen
  Reisekosten-Seiten steht davor der Mandanten-Umschalter mit eigener Nonce. Für die Einstellungen gibt es
  `rk_einstellungen_nonce( $html )`.
- `test_aufraeumen.php` arbeitet im echten Backup-Ordner und wird übersprungen, wenn dort schon Backups liegen.
- Den Uninstall nur mit `studio wp plugin uninstall hbaes-reisekostenabrechnung --skip-delete` testen und vorher
  `wp-content/database/.ht.sqlite` sichern (die Wiederherstellung nummeriert das Protokoll neu).
