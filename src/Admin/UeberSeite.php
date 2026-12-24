<?php
/**
 * Seite „Über“: Version, Leistungsübersicht, Workflow, Rollen und Neuigkeiten.
 *
 * @package HbaesReisekosten
 */

namespace Hbaes\Reisekosten\Admin;

use Hbaes\Reisekosten\Installation\Schema;
use Hbaes\Reisekosten\Mandanten\Anzeige;
use Hbaes\Reisekosten\Mandanten\MandantRepository;
use Hbaes\Reisekosten\Rechte\Berechtigungen;
use Hbaes\Reisekosten\Rechte\Rollen;

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Seite *Reisekosten → Über*. Die Leistungsübersicht ist eine Zusammenfassung der README (neue Funktionen hier in
 * leistungen() eintragen), „Neu in dieser Version“ liest den obersten Eintrag des Changelogs direkt aus der README.
 */
final class UeberSeite {

	use SeitenHilfen;
	use Vorlagen;

	/**
	 * Slug der Seite.
	 */
	public const SEITEN_SLUG = 'hbaes-reisekosten-ueber';

	/**
	 * Quellcode und Dokumentation.
	 */
	public const QUELLCODE = 'https://github.com/hbaes/hbaes-reisekostenabrechnung';

	/**
	 * Abhängigkeiten kommen über den Container.
	 *
	 * @param Berechtigungen    $rechte    Rechte des Benutzers im Mandanten.
	 * @param Anzeige           $anzeige   Aktiver Mandant, Überschrift.
	 * @param MandantRepository $mandanten Name des Mandanten.
	 */
	public function __construct(
		private readonly Berechtigungen $rechte,
		private readonly Anzeige $anzeige,
		private readonly MandantRepository $mandanten,
	) {}

	/**
	 * Gibt die Seite aus.
	 */
	public function seite_ausgeben(): void {
		$this->darf_oder_sterben( Rollen::CAP_ERFASSEN );

		$mandant      = $this->anzeige->aktiv();
		$mandant_name = $this->mandanten->name( $mandant );
		$titel        = __( 'Über hbaes Reisekostenabrechnung', 'hbaes-reisekostenabrechnung' );
		$eckdaten     = array(
			__( 'Version', 'hbaes-reisekostenabrechnung' )        => HBAES_REISEKOSTEN_VERSION,
			__( 'Schema-Version', 'hbaes-reisekostenabrechnung' ) => Schema::SCHEMA_VERSION,
			__( 'WordPress', 'hbaes-reisekostenabrechnung' )      => get_bloginfo( 'version' ),
			__( 'PHP', 'hbaes-reisekostenabrechnung' )            => PHP_VERSION,
		);
		$leistungen   = $this->leistungen();
		$rollen       = $this->rollen();
		$eigene       = $this->eigene_rechte( get_current_user_id(), $mandant );
		$neu          = $this->neuigkeiten();
		$links        = $this->links();

		$this->vorlage( 'ueber-seite/seite-ausgeben', get_defined_vars() );
	}

	/**
	 * Leistungsübersicht, nach Themen gruppiert (Zusammenfassung der README).
	 *
	 * @return array<int, array{icon: string, titel: string, punkte: string[]}>
	 */
	public function leistungen(): array {
		return array(
			array(
				'icon'   => 'edit',
				'titel'  => __( 'Reisen erfassen', 'hbaes-reisekostenabrechnung' ),
				'punkte' => array(
					__( 'Zweck, Ziel, Mitreisende, Beginn und Ende; die Dauer wird berechnet', 'hbaes-reisekostenabrechnung' ),
					__( 'Fahrten mit km-Geld für Privat-Pkw und -Motorrad', 'hbaes-reisekostenabrechnung' ),
					__( 'Übernachtungen und Spesen, auch vordefinierte Spesenarten mit Einzelpreis', 'hbaes-reisekostenabrechnung' ),
					__( 'Belege als PDF, JPG oder PNG bis 10 MB', 'hbaes-reisekostenabrechnung' ),
				),
			),
			array(
				'icon'   => 'carrot',
				'titel'  => __( 'Verpflegung nach deutschem Recht', 'hbaes-reisekostenabrechnung' ),
				'punkte' => array(
					__( 'Verpflegungstage entstehen automatisch aus dem Reisezeitraum', 'hbaes-reisekostenabrechnung' ),
					__( 'Kleine und große Pauschale je nach Tag', 'hbaes-reisekostenabrechnung' ),
					__( 'Kürzung für gestellte Mahlzeiten in Prozent oder als fester Betrag', 'hbaes-reisekostenabrechnung' ),
				),
			),
			array(
				'icon'   => 'yes-alt',
				'titel'  => __( 'Genehmigen und Erstatten', 'hbaes-reisekostenabrechnung' ),
				'punkte' => array(
					__( 'Arbeitslisten mit Zähler im Menü', 'hbaes-reisekostenabrechnung' ),
					__( 'Vier-Augen-Prinzip, Ablehnen nur mit Begründung', 'hbaes-reisekostenabrechnung' ),
					__( 'Erstatten mit Zahlungsweg', 'hbaes-reisekostenabrechnung' ),
					__( 'E-Mail an die nächste Stufe, auf Wunsch mit dem PDF der Abrechnung', 'hbaes-reisekostenabrechnung' ),
				),
			),
			array(
				'icon'   => 'chart-bar',
				'titel'  => __( 'Auswerten', 'hbaes-reisekostenabrechnung' ),
				'punkte' => array(
					__( 'Dashboard mit Kennzahlen, Erstattungen je Monat und Kostenarten', 'hbaes-reisekostenabrechnung' ),
					__( 'Übersicht mit Filtern nach Status, Jahr und Antragsteller', 'hbaes-reisekostenabrechnung' ),
					__( 'CSV-Export für Excel', 'hbaes-reisekostenabrechnung' ),
					__( 'PDF der Abrechnung mit allen Belegen als Anlage', 'hbaes-reisekostenabrechnung' ),
				),
			),
			array(
				'icon'   => 'archive',
				'titel'  => __( 'Archiv und Papierkorb', 'hbaes-reisekostenabrechnung' ),
				'punkte' => array(
					__( 'Jahresabschluss, archivierte Reisen sind schreibgeschützt', 'hbaes-reisekostenabrechnung' ),
					__( 'Gelöschte Reisen bleiben 30 Tage im Papierkorb und lassen sich wiederherstellen', 'hbaes-reisekostenabrechnung' ),
				),
			),
			array(
				'icon'   => 'groups',
				'titel'  => __( 'Mandanten', 'hbaes-reisekostenabrechnung' ),
				'punkte' => array(
					__( 'Mehrere Vereine, Abteilungen oder Firmen sauber getrennt', 'hbaes-reisekostenabrechnung' ),
					__( 'Eigene Einstellungen, Rollen, Belege, Backups und Protokoll je Mandant', 'hbaes-reisekostenabrechnung' ),
					__( 'Übernahme aus Azure-Gruppen, WordPress-Rollen, Taxonomien oder einer Liste', 'hbaes-reisekostenabrechnung' ),
					__( 'Rollen-Mapping: Gruppenmitglieder bekommen ihre Rolle automatisch', 'hbaes-reisekostenabrechnung' ),
				),
			),
			array(
				'icon'   => 'layout',
				'titel'  => __( 'Im Frontend', 'hbaes-reisekostenabrechnung' ),
				'punkte' => array(
					__( 'Sieben Blöcke: Erfassung, Meine Reisen, Genehmigung, Abrechnung, Übersicht, Archiv und Dashboard', 'hbaes-reisekostenabrechnung' ),
					__( 'Dieselben Rechte und Ansichten wie im Backend', 'hbaes-reisekostenabrechnung' ),
				),
			),
			array(
				'icon'   => 'update',
				'titel'  => __( 'Bedienung', 'hbaes-reisekostenabrechnung' ),
				'punkte' => array(
					__( 'Neue Oberfläche: Arbeitsbereich als App, Ansichten wechseln ohne Neuladen', 'hbaes-reisekostenabrechnung' ),
					__( 'Detailseite ohne Neuladen: Positionen in der Karte bearbeiten, Belege per Drag & Drop', 'hbaes-reisekostenabrechnung' ),
					__( 'Klassische Ansicht jederzeit per Link oder je Mandant in den Einstellungen', 'hbaes-reisekostenabrechnung' ),
					__( 'Filter über allen Listen, Tabellen auf dem Handy als Karten', 'hbaes-reisekostenabrechnung' ),
				),
			),
			array(
				'icon'   => 'shield',
				'titel'  => __( 'Sicherheit und Nachvollziehbarkeit', 'hbaes-reisekostenabrechnung' ),
				'punkte' => array(
					__( 'Belege außerhalb des Webroots, Download nur mit Rechteprüfung', 'hbaes-reisekostenabrechnung' ),
					__( 'Protokoll aller Aktivitäten mit alten und neuen Werten', 'hbaes-reisekostenabrechnung' ),
					__( 'Backup vor der Deinstallation, Wiederherstellung bei der Aktivierung', 'hbaes-reisekostenabrechnung' ),
				),
			),
		);
	}

	/**
	 * Rollen eines Mandanten mit Kurzbeschreibung.
	 *
	 * @return array<string, string> Rolle => Beschreibung.
	 */
	private function rollen(): array {
		return array(
			__( 'Nutzer', 'hbaes-reisekostenabrechnung' )                   => __( 'eigene Reisen erfassen, einreichen und zurückziehen', 'hbaes-reisekostenabrechnung' ),
			__( 'Genehmiger', 'hbaes-reisekostenabrechnung' )               => __( 'zusätzlich fremde Reisen genehmigen oder ablehnen', 'hbaes-reisekostenabrechnung' ),
			__( 'Abrechnung', 'hbaes-reisekostenabrechnung' )               => __( 'zusätzlich genehmigte Reisen erstatten, Jahresabschluss', 'hbaes-reisekostenabrechnung' ),
			__( 'Admin', 'hbaes-reisekostenabrechnung' )                    => __( 'erfassen sowie Einstellungen, Papierkorb und Protokoll des Mandanten', 'hbaes-reisekostenabrechnung' ),
			__( 'Supervisor', 'hbaes-reisekostenabrechnung' )               => __( 'erfassen, genehmigen und erstatten, auch die eigenen Reisen', 'hbaes-reisekostenabrechnung' ),
			__( 'Admin (alle Mandanten)', 'hbaes-reisekostenabrechnung' ) => __( 'Admin-Rechte in allen Mandanten, Mandanten anlegen und Benutzer zuordnen', 'hbaes-reisekostenabrechnung' ),
		);
	}

	/**
	 * Rechte des Benutzers im Mandanten.
	 *
	 * @param int $benutzer_id Benutzer.
	 * @param int $mandant     Mandant.
	 * @return array<int, array{text: string, hat: bool}>
	 */
	private function eigene_rechte( int $benutzer_id, int $mandant ): array {
		$texte = array(
			Rollen::CAP_ERFASSEN            => __( 'Reisen erfassen und einreichen', 'hbaes-reisekostenabrechnung' ),
			Rollen::CAP_GENEHMIGEN          => __( 'Reisen genehmigen oder ablehnen', 'hbaes-reisekostenabrechnung' ),
			Rollen::CAP_ERSTATTEN           => __( 'Reisen erstatten', 'hbaes-reisekostenabrechnung' ),
			Rollen::CAP_VERWALTEN           => __( 'Einstellungen, Papierkorb und Protokoll verwalten', 'hbaes-reisekostenabrechnung' ),
			Rollen::CAP_VIER_AUGEN_AUFHEBEN => __( 'Eigene Reisen genehmigen und erstatten (Supervisor)', 'hbaes-reisekostenabrechnung' ),
			Rollen::CAP_MANDANTEN           => __( 'Mandanten verwalten', 'hbaes-reisekostenabrechnung' ),
		);
		$liste = array();
		foreach ( $texte as $cap => $text ) {
			$liste[] = array(
				'text' => $text,
				'hat'  => $this->rechte->kann( $benutzer_id, $cap, $mandant ),
			);
		}

		return $liste;
	}

	/**
	 * Oberster Eintrag des Changelogs aus der README, Inline-Markdown als HTML (Code, Fett, Links).
	 *
	 * @param string $datei README (zum Testen austauschbar).
	 * @return array{version: string, punkte: string[]}|array{} Leer, wenn die README fehlt oder keinen Changelog hat.
	 */
	public function neuigkeiten( string $datei = '' ): array {
		$datei = '' !== $datei ? $datei : HBAES_REISEKOSTEN_DIR . 'README.md';
		if ( ! is_readable( $datei ) ) {
			return array();
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Lokale Datei des Plugins.
		$text = (string) file_get_contents( $datei );
		if ( ! preg_match( '/^## Changelog[ \t]*\R(.*?)(?=^## |\z)/msu', $text, $changelog )
			|| ! preg_match( '/^### (\S+)[ \t]*\R(.*?)(?=^### |\z)/msu', $changelog[1], $abschnitt ) ) {
			return array();
		}

		$punkte = array();
		foreach ( preg_split( '/\R/u', trim( $abschnitt[2] ) ) as $zeile ) {
			if ( str_starts_with( $zeile, '- ' ) ) {
				$punkte[] = substr( $zeile, 2 );
			} elseif ( '' !== trim( $zeile ) && $punkte ) {
				$punkte[ count( $punkte ) - 1 ] .= ' ' . trim( $zeile );
			}
		}

		return array(
			'version' => $abschnitt[1],
			'punkte'  => array_map( array( $this, 'markdown_zeile' ), $punkte ),
		);
	}

	/**
	 * Wandelt eine Zeile mit einfachem Inline-Markdown in HTML um. Erst escapen, dann nur `code`, **fett** und Links
	 * mit https.
	 *
	 * @param string $text Markdown.
	 * @return string HTML (nur code, strong, a).
	 */
	private function markdown_zeile( string $text ): string {
		$html = esc_html( $text );
		$html = (string) preg_replace( '/`([^`]+)`/u', '<code>$1</code>', $html );
		$html = (string) preg_replace( '/\*\*([^*]+)\*\*/u', '<strong>$1</strong>', $html );

		return (string) preg_replace( '/\[([^\]]+)\]\((https:\/\/[^)\s]+)\)/u', '<a href="$2">$1</a>', $html );
	}

	/**
	 * Links zur Dokumentation.
	 *
	 * @return array<string, string> Text => URL.
	 */
	private function links(): array {
		return array(
			__( 'README mit allen Funktionen', 'hbaes-reisekostenabrechnung' )      => self::QUELLCODE . '#readme',
			__( 'Architektur und Datenbank', 'hbaes-reisekostenabrechnung' )        => self::QUELLCODE . '/blob/main/docs/architecture.md',
			__( 'Schnittstellen', 'hbaes-reisekostenabrechnung' )                   => self::QUELLCODE . '/blob/main/docs/api-spec.md',
			__( 'Roadmap', 'hbaes-reisekostenabrechnung' )                          => self::QUELLCODE . '/blob/main/docs/roadmap.md',
		);
	}
}
