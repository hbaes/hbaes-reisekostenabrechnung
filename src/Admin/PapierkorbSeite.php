<?php
/**
 * Papierkorb für den Reisekosten-Admin. Endgültig gelöscht wird nach der Frist vom täglichen Cron.
 *
 * @package HbaesReisekosten
 */

namespace Hbaes\Reisekosten\Admin;

use Hbaes\Reisekosten\Mandanten\Anzeige;
use Hbaes\Reisekosten\Rechte\Rollen;
use Hbaes\Reisekosten\Reisen\Papierkorb;

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Papierkorb für den Reisekosten-Admin. Endgültig gelöscht wird nach der Frist vom täglichen Cron.
 */
final class PapierkorbSeite {

	use SeitenHilfen;
	use TabellenFilter;
	use Vorlagen;

	/**
	 * Slug der Seite.
	 */
	public const SEITEN_SLUG = 'hbaes-reisekosten-papierkorb';

	/**
	 * Abhängigkeiten kommen über den Container.
	 *
	 * @param Papierkorb $papierkorb Gelöschte Reisen.
	 * @param Anzeige    $anzeige    Aktiver Mandant und Überschriften.
	 */
	public function __construct(
		private readonly Papierkorb $papierkorb,
		private readonly Anzeige $anzeige,
	) {}

	/**
	 * Hooks registrieren.
	 */
	public function registrieren(): void {
		add_action( 'admin_post_hbaes_rk_wiederherstellen', array( $this, 'wiederherstellen' ) );
	}

	/**
	 * Gibt die Seite aus.
	 */
	public function seite_ausgeben(): void {
		$this->darf_oder_sterben( Rollen::CAP_VERWALTEN );

		$reisen = $this->papierkorb->papierkorb( $this->anzeige->aktiv() );
		$titel  = $this->anzeige->ueberschrift( __( 'Papierkorb', 'hbaes-reisekostenabrechnung' ) );

		$this->vorlage( 'papierkorb-seite/seite-ausgeben', get_defined_vars() );
	}

	/**
	 * Handler: Reise aus dem Papierkorb wiederherstellen.
	 */
	public function wiederherstellen(): void {
		$id = isset( $_POST['reise_id'] ) ? absint( $_POST['reise_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce folgt.
		check_admin_referer( 'hbaes_rk_wiederherstellen_' . $id );
		// Recht im aktiven Mandanten (die Seite zeigt nur dessen Papierkorb); den Mandanten der Reise prüft der Dienst.
		$this->darf_oder_sterben( Rollen::CAP_VERWALTEN );

		$ergebnis = $this->papierkorb->wiederherstellen( $id, get_current_user_id() );
		$this->merken(
			is_wp_error( $ergebnis ) ? 'error' : 'success',
			/* translators: %d: Reise-Nr. */
			is_wp_error( $ergebnis ) ? $ergebnis->get_error_message() : sprintf( __( 'Reise #%d wurde wiederhergestellt. Sie ist wieder ein Entwurf des Antragstellers.', 'hbaes-reisekostenabrechnung' ), $id )
		);
		$this->weiter( add_query_arg( 'page', self::SEITEN_SLUG, admin_url( 'admin.php' ) ) );
	}
}
