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

	use TabellenFilter;
	use Vorlagen;

	/**
	 * Slug der Protokollseite.
	 */
	public const SEITEN_SLUG = 'hbaes-reisekosten-protokoll';

	/**
	 * Anzahl angezeigter Einträge.
	 */
	private const ANZAHL = 200;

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
	 * Admin-Hinweis, wenn die letzte Wiederherstellung Warnungen erzeugt hat.
	 */
	public function hinweis_warnungen(): void {
		$anzahl = (int) get_option( Backup::OPTION_WARNUNGEN, 0 );

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nur Seitenerkennung.
		$seite = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';

		if ( $anzahl < 1 || self::SEITEN_SLUG === $seite || ! current_user_can( Rollen::CAP_VERWALTEN ) ) {
			return;
		}

		printf(
			'<div class="notice notice-warning"><p>%s <a href="%s">%s</a></p></div>',
			esc_html(
				sprintf(
					/* translators: %d: Anzahl Warnungen. */
					_n(
						'Reisekostenabrechnung: Bei der Wiederherstellung des Backups gab es %d Warnung zu Benutzerzuordnungen.',
						'Reisekostenabrechnung: Bei der Wiederherstellung des Backups gab es %d Warnungen zu Benutzerzuordnungen.',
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
		$eintraege = $this->log->eintraege( self::ANZAHL, $mandanten );
		$titel     = $this->anzeige->ueberschrift( get_admin_page_title() );
		$stufen    = array(
			Log::INFO    => __( 'Info', 'hbaes-reisekostenabrechnung' ),
			Log::WARNUNG => __( 'Warnung', 'hbaes-reisekostenabrechnung' ),
			Log::FEHLER  => __( 'Fehler', 'hbaes-reisekostenabrechnung' ),
		);

		$bereiche = array_unique( array_map( static fn( object $e ): string => (string) $e->bereich, $eintraege ) );
		sort( $bereiche );

		$this->vorlage( 'protokoll/seite-ausgeben', get_defined_vars() );
	}
}
