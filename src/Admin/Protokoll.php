<?php
/**
 * Zeigt die neuesten Einträge aus hbaes_rk_log und den Hinweis nach einer Wiederherstellung.
 *
 * @package HbaesReisekosten
 */

namespace Hbaes\Reisekosten\Admin;

use Hbaes\Reisekosten\Mandanten\Anzeige;
use Hbaes\Reisekosten\Infrastruktur\Log;
use Hbaes\Reisekosten\Installation\Backup;
use Hbaes\Reisekosten\Rechte\Rollen;

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Zeigt die neuesten Einträge aus hbaes_rk_log und den Hinweis nach einer Wiederherstellung.
 */
final class Protokoll {

	use Vorlagen;

	/**
	 * Slug der Protokollseite.
	 */
	public const SEITEN_SLUG = 'hbaes-reisekosten-protokoll';

	/**
	 * Abhängigkeiten kommen über den Container.
	 *
	 * @param Log     $log     Protokoll.
	 * @param Anzeige $anzeige Aktiver Mandant und Überschriften.
	 */
	public function __construct(
		private readonly Log $log,
		private readonly Anzeige $anzeige,
	) {}

	/**
	 * Hooks registrieren.
	 */
	public function registrieren(): void {
		add_action( 'admin_notices', array( $this, 'hinweis_warnungen' ) );
	}

	/**
	 * Admin-Hinweis, wenn die letzte Wiederherstellung Warnungen erzeugt hat. Nur auf den Reisekosten-Seiten (nicht im
	 * übrigen Backend) und nicht auf dem Protokoll selbst.
	 */
	public function hinweis_warnungen(): void {
		$anzahl = (int) get_option( Backup::OPTION_WARNUNGEN, 0 );

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nur Seitenerkennung.
		$seite = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';

		if ( $anzahl < 1 || ! str_starts_with( $seite, 'hbaes-reisekosten' ) || self::SEITEN_SLUG === $seite || ! current_user_can( Rollen::CAP_VERWALTEN ) ) {
			return;
		}

		printf(
			'<div class="notice notice-warning"><p>%s <a href="%s">%s</a></p></div>',
			esc_html(
				sprintf(
					/* translators: %d: Anzahl Warnungen. */
					_n(
						'hbaes Reisekostenabrechnung: Bei der Wiederherstellung des Backups gab es %d Warnung zu Benutzerzuordnungen.',
						'hbaes Reisekostenabrechnung: Bei der Wiederherstellung des Backups gab es %d Warnungen zu Benutzerzuordnungen.',
						$anzahl,
						'hbaes-reisekostenabrechnung'
					),
					$anzahl
				)
			),
			esc_url( admin_url( 'admin.php?page=' . self::SEITEN_SLUG ) ),
			esc_html__( 'Protokoll ansehen', 'hbaes-reisekostenabrechnung' )
		);
	}

	/**
	 * Rendert die Protokollseite. Der Aufruf gilt als „Warnungen gesehen“.
	 */
	public function seite_ausgeben(): void {
		if ( ! current_user_can( Rollen::CAP_VERWALTEN ) ) {
			wp_die( esc_html__( 'Keine Berechtigung.', 'hbaes-reisekostenabrechnung' ) );
		}

		delete_option( Backup::OPTION_WARNUNGEN );

		// Einträge des aktiven Mandanten; übergreifende (Plugin, Backup, Rollen …) nur für den globalen Admin.
		$mandanten = array( $this->anzeige->aktiv() );
		if ( current_user_can( Rollen::CAP_MANDANTEN ) ) {
			$mandanten[] = 0;
		}
		$titel  = $this->anzeige->ueberschrift( get_admin_page_title() );
		$stufen = array(
			Log::INFO    => __( 'Info', 'hbaes-reisekostenabrechnung' ),
			Log::WARNUNG => __( 'Warnung', 'hbaes-reisekostenabrechnung' ),
			Log::FEHLER  => __( 'Fehler', 'hbaes-reisekostenabrechnung' ),
		);
		$bereiche = $this->log->bereiche( $mandanten );

		// Filter und Seite aus der Adresse (GET, nur Anzeige, deshalb ohne Nonce).
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$filter = array(
			'stufe'   => sanitize_key( wp_unslash( $_GET['stufe'] ?? '' ) ),
			'bereich' => sanitize_text_field( wp_unslash( $_GET['bereich'] ?? '' ) ),
			'text'    => sanitize_text_field( wp_unslash( $_GET['s'] ?? '' ) ),
		);
		$seite  = max( 1, absint( $_GET['paged'] ?? 1 ) );
		// phpcs:enable
		if ( ! isset( $stufen[ $filter['stufe'] ] ) ) {
			$filter['stufe'] = '';
		}
		if ( ! in_array( $filter['bereich'], $bereiche, true ) ) {
			$filter['bereich'] = '';
		}

		$pro_seite = Seitenweise::pro_seite();
		$ergebnis  = $this->log->suchen( $mandanten, $filter, $seite, $pro_seite );
		$seiten    = max( 1, (int) ceil( $ergebnis['anzahl'] / $pro_seite ) );
		if ( $seite > $seiten ) {
			$seite    = $seiten;
			$ergebnis = $this->log->suchen( $mandanten, $filter, $seite, $pro_seite );
		}
		$eintraege = $ergebnis['eintraege'];
		$gefiltert = '' !== implode( '', $filter );

		$this->vorlage( 'protokoll/seite-ausgeben', get_defined_vars() );
	}
}
