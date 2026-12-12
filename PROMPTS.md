# Prompts

Alle Prompts, mit denen dieses Plugin und die übergeordnete Website mit Claude Code entwickelt wurden, im Wortlaut
und in zeitlicher Reihenfolge (Daten in UTC). Grundlage sind die Gesprächsprotokolle unter `~/.claude/projects/`.

Nicht enthalten sind die Antworten auf Rückfragen per Auswahldialog (z. B. „Bisherige Leserechte“, „FPDF mitliefern“),
weil sie als Tool-Ergebnis gespeichert sind, sowie Systemmeldungen wie Task-Benachrichtigungen und automatische
Zusammenfassungen nach einem Kontextüberlauf.

## Plugin „Reisekostenabrechnung“

### 11.12.2026

1. `/init`
2. erstelle ein neues git repository
3. ja, committen
4. git remote https://github.com/hbaes/hbaes_reisekostenabrechnung.git
5. ja, pushen
6. erstelle das Plugin-Grundgerüst
7. ja, committen und pushen
8. ja, .gitattributes anlegen
9. ja, committen und pushen
10. Reise, Fahrtkosten, Verpflegung, Übernachtung, Belege und Status
11. zusätzliche Rolle: Admin dieser grundlegende OPtionen der Reisekostenabrechnung einstellen können. erstelle dazu eine Settings page
12. „eingereicht“ soll schon gesperrt werden, mit „Zurückziehen“ zurück zum Entwurf
13. beim uninstall Mche vor dem löschen ein backup der belege. beim install prüfe ob ein backup vorhanden ist und stelle es wieder her
14. erstelle einen scheduler der alte backups bis auf das letzte nach einem monat lsöcht. beim restore überprüfe die benutzer-id anhand der Benutzernamen und erzeuge warnungen in einem internen log wenn diese nicht matchen.
15. ja committen und push
16. Log: Einträge älter als 90 Tage löschen. Darüberhinaus sollen alle Aktivitäten der reisekostenabrechnung im log erfasst werden. Erfassung von Reisen mit Formularen und Positionen erstellen
17. füge einen button hinzu wenn Privat-PKW genutzt wird und die Kilometer angegeben sind kann der Betrag auf Knopfdruck errechnet werden. lege den Belgordner uasserhalb des Webroots ud führe die Konstante ein.
18. ja bitte committen und pushen
19. mache aus der readme.txt eine README.md
20. ja bitte
21. erstelle die Ansichten für Genehmiger und Abrechnung

### 12.12.2026

22. ja bitte committen und pushen
23. erstelle eine PDF-Ausgabe der Reisekostenabrechnung
24. ja bitte committen und pushen
25. erstelle eine Übersichtsseite über alle Reisenkostenabrechnungen inklusive status und filtermöglichkeiten nach status, jahr, und antragsteller. des weiteren ein Archiv welches am Jahresende gefüllt wird (durch auslösen desjenigen der die Abrechnung macht oder den Admin)
26. ja bitte committen und pushen
27. erstelle einen CSV-Export für die Übersicht
28. ja bitte committen und pushen
29. bitte in den Reisekopfdaten noch einen Mitreisenden erfassen.
    unter Reise bearbeiten bei Reisezweck als Beispiel Wettkampf/Lehrgang/Tagung einfügen
    in den Reisekopf noch die Anzahl der Stunden errechnen bitte (Beginn bis Ende)
30. ja bitte committen und pushen
31. bitte die Dauer in die datenbank speichern
32. bei den reisekosten noch neben Übernachtungen und Verpflegungsmehraufwand noch eine neue Kategorie Spesen mitaufnehmen. Die Spesen müssen durch eine Spesenart (Freitext) zB.: Startgeld definiert werden und müssen keinen Beleg haben, können aber. Felder Spesenart, Betrag, Beleg. Bitte in alle Berechnungen mitaufnehmen
33. ja bitte als zwei Commits committen und pushen
34. make a list of all prompts used for this project, based on the project files in: ~/.claude/
35. ja bitte als PROMPTS.md speichern

## Website „haralds-blog-2“ (übergeordnetes Projekt)

### 09.12.2026 (erste Sitzung)

1. `/login`

### 09./10.12.2026 (zweite Sitzung)

1. fix typecheck errors
2. erzeuge ein neues git repo für die seite
3. schließe die drittanbieter-plugins und standard themes aus und mache danach einen commit und einen push
4. füge https://github.com/hbaes/hbaes.cdata.de.git als origin ein und pushe
5. erstelle ein neus plugin welches im Admin "Hallo Harald" ausgiebt
6. ja, committe und pushe
7. git pull
8. befülle die README.md mit aktuellen standard inhalten
9. ja, committe und pushe
10. füge datenbank dump zu git hinzu
11. 2
12. ja, committe und pushe
13. überprüfe die wordpress site auf fehler
14. ka bitte entferne die nicht benötigten themes und plugins, sowie die zusätzlichen dateien in wp_includes
15. analysiere datenbank auf verweiste einträge
16. stelle die gelöschten plugins PhotoGallery, media library folders und realmedia library wieder her und aktiviere sie
17. Photo Gallery bitte deaktivieren und löschen, aufräumen
18. entferne die 10Web reste
19. ja schau dir den easyfonts fehler genauer an bitte
20. ja bitte lege das plugin an und aktiviere es
21. ja bitte
22. schau dir den NextGEN Fehler auch an
23. ja bitte
24. ja

### 11.12.2026 (dritte Sitzung)

1. `/login`
2. git commit and push
3. teste bitte das plugi wp Compress da es in der live umgebung zum absturz führt
4. danke
