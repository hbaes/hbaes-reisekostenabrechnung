=== Reisekostenabrechnung ===
Contributors: hbaes
Tags: reisekosten, abrechnung, spesen
Requires at least: 6.7
Tested up to: 7.0
Requires PHP: 8.2
Stable tag: 0.2.0
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Erfassung und Abrechnung von Reisekosten im WordPress-Backend.

== Description ==

Eigenes Plugin für „Blog Harald“ (cdata.de). In Entwicklung.

== Installation ==

Belege sollten außerhalb des Webroots liegen. Dazu in der wp-config.php einen Ordner festlegen:

`define( 'HBAES_REISEKOSTEN_BELEGE_DIR', '/pfad/ausserhalb/des/webroots/reisekosten-belege' );`

Backups landen daneben (oder in HBAES_REISEKOSTEN_BACKUP_DIR). Vorhandene Belege werden beim nächsten Aufruf des Backends verschoben.

== Changelog ==

= 0.2.0 =
* Erfassung von Reisen: Liste „Meine Reisen“, Formular, Detailseite mit Fahrtkosten, Verpflegung, Übernachtungen und Belegen.
* Verpflegungstage werden aus dem Reisezeitraum erzeugt, Kürzung bei gestellten Mahlzeiten.
* Belege (PDF/JPG/PNG, max. 10 MB) mit Download über das Plugin.
* Belegordner außerhalb des Webroots über die Konstante HBAES_REISEKOSTEN_BELEGE_DIR (optional HBAES_REISEKOSTEN_BACKUP_DIR), automatischer Umzug vorhandener Dateien.
* Button „Betrag berechnen“ für Fahrten mit Privat-Pkw/-Motorrad.
* Einreichen und Zurückziehen.
* Alle Aktivitäten im Protokoll, Protokolleinträge werden nach 90 Tagen gelöscht.

= 0.1.0 =
* Grundgerüst: Plugin-Header, Installer mit Schema-Version, Admin-Menü „Reisekosten“.
