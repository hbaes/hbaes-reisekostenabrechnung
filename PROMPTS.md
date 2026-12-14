# Prompts

Alle Prompts, mit denen dieses Plugin mit Claude Code entwickelt wurde, im Wortlaut
und in zeitlicher Reihenfolge (Daten in UTC). Grundlage sind die Gesprächsprotokolle unter `~/.claude/projects/`.

Nicht enthalten sind die Antworten auf Rückfragen per Auswahldialog (z. B. „Bisherige Leserechte“, „FPDF mitliefern“),
weil sie als Tool-Ergebnis gespeichert sind, sowie Systemmeldungen wie Task-Benachrichtigungen und automatische
Zusammenfassungen nach einem Kontextüberlauf. Ebenfalls weggelassen sind `/clear` und die Ausgabe von Shell-Befehlen, die
mit `!` direkt im Gespräch ausgeführt wurden (nur der Befehl selbst steht in der Liste).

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
36. ja
37. erstelle in docs ein architecture.md mit dem detailierten DB-Schema
38. ja bitte committen und pushen
39. .claude/ in die .gitignore aufnehmen
40. PROMPTS.md committen
41. bitte grammatik in PROMPTS anpassen
42. ja bitte committen und pushen
43. erstelle in docs ein roadmap.md mit allen Aufgaben mit Checkboxen
44. ja bitte committen und pushen
45. 1
46. ja bitte umsetzen
47. ja bitte committen und pushen

### 13.12.2026

48. deutsch
49. modernize the code, use psr4, composer setup, use classes, isolate code as much as possible
50. ja bitte
51. ja
52. git commit und push
53. PHPCS mit WordPress Coding Standards einrichten
54. git commit und push
55. Neue Rolle : Supervisor - für Rolle 4-Augen Prinzip ausser Kraft setzen
56. git commit und push
57. wieso sehe ich als benutze admin nicht meine Reise zu genehmigen
58. beim erstatten der Reise Erstattet auf: erfassen. zum Beispiel Konto, Bar, usw.
59. git commit und push
60. erzeuge version 1.0 comitte und pushe
61. erzeuge das Paket mit git archive v1.0.0
62. ja, ausschließen, committen, pushen und ZIP neu erstellen
63. erstelle ein GitHub-Release v1.0.0 mit dem ZIP
64. `! gh auth login`
65. gib admin die Rolle Supervisor
66. ja, das ist gewollt
67. lösche die Testreise #10004
68. ja, abhaken, committen und pushen
69. ja
70. füge abhängigkeit zu Wordpress plugin members hinzu
71. ja
72. `/init`

### 14.12.2026

73. implementiere ein Datumsfeld bei den Spesenbelegen
74. ja
75. aktualisiere die PROMPTS.md
76. ja
77. implementiere die Einstellung Spesen nur innerhalb Reisezeitraum
78. ja
79. ja
80. füge in den einstellungen bei den kürzungen bei gestellten mahlzeiten jeweils die option hinzu entweder eine Kürzung um x % (wie jetzt) oder um x € anzugeben.
81. Neue Einstellung: Definiere zusätzliche Liste an vordefinierten Spesenarten zB.:
    Druckkosten, Portokosten, usw. mit Einzelpreis. Diese sollen bei den Spesen auswählbar sein. "Sonstige" als Default Eintrag ohne Einzelkosten (Faktor =1). Dies soll als Liste in den Einstellungen definiert werden können.
82. neue einstellung verpflegungsmehraufwand abrechnen ja/nein, neue einstellung Übernachtungskosten abrechnen ja/nein. füge benachrichtigungen (email) hinzu. jedesmal wen nsich der status einer Spesenabrechnung ändert soll die nächste Stufe infomriert werden. die e-mail soll einen deep link zur jeweiligen spesenabrechnung enthalten (click to action): genehmiger wird informiert wenn ersteller reise einreicht, Abrechner wird informiert wenn genehmiger reise freigibt, Ersteller wird benachrichtigt: wenn abrechner reise abgerechnet hat und wenn genehmiger reise abgeleht oder genehmigt hat. diese benachrichtigungen sollen via neuer einstellung ein/ausgeschaltet werden können.
83. ja bitte comitten und push
84. aktualisiere die PROMPTS.md
85. ja bitte comitten und push
86. erzeuge version 1.6.0 als GitHub-Release mit ZIP
87. Übersetzungsvorlage (`.pot`) im Ordner `languages/`
88. ja bitte comitten und push
89. aktualisiere die PROMPTS.md
90. ja bitte comitten und push
91. docs/api-spec.md erstellen
92. ja bitte comitten und push
93. ich habe die datei nicht editiert
94. in der readme.md steht noch die version 1.1.0 bitte korrigieren, auch der Header der readme.md müsste aktualisiert werden
95. entferne in der readme.md den hinweis "eigenes Plugin für ..."
96. ja bitte comitten und push
97. ja
98. erstelle Gutenberg Block für Reisekostenerfassung mit Rechte Überprüfung, erstelle Gutenberg Block mit Meine Reisen Übersicht mit Rechte Überprüfung
99. ja bitte comitten und push
100. ja
101. aktualisiere die PROMPTS.md
102. Multi-Mandantenfähigkeit. Alle Aktionen Daten und Rechte auf Basis von einzelnen Mandanten. Default Mandant "Standard" (soll umbenannt werden können). Mandantenname in Rechtegruppen und allen Anzeigen vorhanden. Auch die Settings (Pauschalen) sollen je nach Mandant eingestellt werden können. Belege und Backups in einem Unterverzeichnis je Mandant. In den Einstellungen soll der Mandant konfiguriert werden können. Auch die neue Option ob der Mandantenname in den Überschriften angezeigt wird (default: ja) Rolle Admin sowohl pro Mandant als auch eine globale rolle über alle Mandanten. Die Jeweiligen Gruppen sollen beim editieren des Mandanten gepflegt werden. Mandantenname im Rechtenamen.
     (Antworten auf die Rückfragen: feste ID im Rechtenamen und Name in der Anzeige; ein Benutzer in mehreren Mandanten, aktiver Mandant im Backend gewählt und je Benutzer gespeichert, Mandantenauswahl in den Blöcken; alle fachlichen Einstellungen je Mandant, Beleg- und Backup-Ordner global; Migration: alles wird Mandant „Standard“, bisherige Admins werden globale Admins; Gruppen pflegt nur der globale Admin; Backups getrennt je Mandant; alles am Stück)
103. vergiss die beiden belegdateien und setze fort
104. ja bitte comitten und push
105. ja, PROMPTS.md aktualisieren und Release 2.0.0 mit ZIP
