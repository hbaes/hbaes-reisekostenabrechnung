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
  die Testbenutzer und Protokolleinträge mit höherer ID als beim Start. **Nie das ganze Protokoll leeren.**
- Dienste über `rk( Klasse::class )` holen (Container des Plugins).
- Dateien nur in `rk_testordner()` schreiben (temporär, wird gelöscht). Testbelege liefert `rk_testdateien()`
  (JPG, PNG, mehrseitiges PDF, PDF mit Querverweis-Stream, verschlüsseltes PDF), sie werden bei jedem Lauf erzeugt.
- Nonces für HTTP-Tests hängen am Session-Token: vor `wp_create_nonce()` das `LOGGED_IN_COOKIE` in `$_COOKIE` setzen.
- `test_aufraeumen.php` arbeitet im echten Backup-Ordner und wird übersprungen, wenn dort schon Backups liegen.
- Den Uninstall nur mit `studio wp plugin uninstall hbaes-reisekostenabrechnung --skip-delete` testen und vorher
  `wp-content/database/.ht.sqlite` sichern (die Wiederherstellung nummeriert das Protokoll neu).
