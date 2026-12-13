<?php
/**
 * Wer darf was? Lese-, Schreib- und Workflow-Rechte inklusive Vier-Augen-Prinzip.
 *
 * @package HbaesReisekosten
 */

namespace Hbaes\Reisekosten\Rechte;

use Hbaes\Reisekosten\Reisen\Status;

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Wer darf was? Lese-, Schreib- und Workflow-Rechte inklusive Vier-Augen-Prinzip.
 *
 * Die Leseregel gibt es zweimal: darf_ansehen() für eine Reise und sichtbarkeit_sql() für Listen. Beide gemeinsam ändern.
 */
final class Berechtigungen {

	/**
	 * Darf der Benutzer die Reise bearbeiten? Nur der Ersteller und nur vor der Entscheidung.
	 *
	 * @param object $reise       Datensatz mit benutzer_id und status.
	 * @param int    $benutzer_id Handelnder Benutzer.
	 * @return bool
	 */
	public function darf_bearbeiten( object $reise, int $benutzer_id ): bool {
		return ! Status::ist_archiviert( $reise )
			&& (int) $reise->benutzer_id === $benutzer_id
			&& Status::ist_bearbeitbar( (string) $reise->status )
			&& user_can( $benutzer_id, Rollen::CAP_ERFASSEN );
	}

	/**
	 * Darf der Benutzer die Reise (inkl. Belege) ansehen?
	 *
	 * Ersteller: immer. Genehmiger und Reisekosten-Admin: alles außer Entwürfen. Abrechnung: genehmigt und erstattet.
	 * sichtbarkeit_sql() bildet dieselbe Regel in SQL ab – bei Änderungen beide anpassen.
	 *
	 * @param object $reise       Datensatz mit benutzer_id und status.
	 * @param int    $benutzer_id Handelnder Benutzer.
	 * @return bool
	 */
	public function darf_ansehen( object $reise, int $benutzer_id ): bool {
		$status = (string) $reise->status;

		if ( (int) $reise->benutzer_id === $benutzer_id ) {
			return user_can( $benutzer_id, Rollen::CAP_ERFASSEN );
		}

		if ( Status::ENTWURF !== $status && ( user_can( $benutzer_id, Rollen::CAP_GENEHMIGEN ) || user_can( $benutzer_id, Rollen::CAP_VERWALTEN ) ) ) {
			return true;
		}

		return in_array( $status, array( Status::GENEHMIGT, Status::ERSTATTET ), true )
			&& user_can( $benutzer_id, Rollen::CAP_ERSTATTEN );
	}

	/**
	 * Darf der Benutzer die Reise in den neuen Status versetzen?
	 *
	 * @param object $reise       Datensatz mit benutzer_id und status.
	 * @param string $neu         Ziel-Status.
	 * @param int    $benutzer_id Handelnder Benutzer.
	 * @return bool
	 */
	public function darf_wechseln( object $reise, string $neu, int $benutzer_id ): bool {
		$alt = (string) $reise->status;

		if ( Status::ist_archiviert( $reise ) || ! isset( Status::UEBERGAENGE[ $alt ][ $neu ] ) ) {
			return false;
		}

		if ( ! user_can( $benutzer_id, Status::UEBERGAENGE[ $alt ][ $neu ] ) ) {
			return false;
		}

		$ist_ersteller = (int) $reise->benutzer_id === $benutzer_id;

		// Einreichen und Zurückziehen darf nur der Ersteller.
		if ( in_array( $neu, array( Status::EINGEREICHT, Status::ENTWURF ), true ) ) {
			return $ist_ersteller;
		}

		// Vier-Augen-Prinzip: eigene Reisen nicht selbst genehmigen, ablehnen oder erstatten (außer Supervisor).
		return ! $ist_ersteller || $this->darf_vier_augen_aufheben( $benutzer_id );
	}

	/**
	 * Ist der Benutzer vom Vier-Augen-Prinzip ausgenommen (Supervisor)?
	 *
	 * @param int $benutzer_id Benutzer.
	 * @return bool
	 */
	public function darf_vier_augen_aufheben( int $benutzer_id ): bool {
		return user_can( $benutzer_id, Rollen::CAP_VIER_AUGEN_AUFHEBEN );
	}

	/**
	 * Wessen Reisen fehlen in den Arbeitslisten "Zu genehmigen"/"Zu erstatten"? Die eigenen, außer beim Supervisor.
	 *
	 * @param int $benutzer_id Benutzer.
	 * @return int Benutzer-ID für ReiseRepository::nach_status(), 0 = niemand ausgeschlossen.
	 */
	public function listen_ausschluss( int $benutzer_id ): int {
		return $this->darf_vier_augen_aufheben( $benutzer_id ) ? 0 : $benutzer_id;
	}

	/**
	 * Darf der Benutzer die Übersicht aller Reisen und das Archiv sehen?
	 *
	 * @param int $benutzer_id Benutzer.
	 * @return bool
	 */
	public function darf_uebersicht( int $benutzer_id ): bool {
		return user_can( $benutzer_id, Rollen::CAP_GENEHMIGEN )
			|| user_can( $benutzer_id, Rollen::CAP_ERSTATTEN )
			|| user_can( $benutzer_id, Rollen::CAP_VERWALTEN );
	}

	/**
	 * Darf der Benutzer einen Jahresabschluss (Archivierung) auslösen? Abrechnung und Reisekosten-Admin.
	 *
	 * @param int $benutzer_id Benutzer.
	 * @return bool
	 */
	public function darf_archivieren( int $benutzer_id ): bool {
		return user_can( $benutzer_id, Rollen::CAP_ERSTATTEN )
			|| user_can( $benutzer_id, Rollen::CAP_VERWALTEN );
	}

	/**
	 * Darf der Benutzer ein Archivjahr wieder öffnen? Nur der Reisekosten-Admin (und WP-Administratoren).
	 *
	 * @param int $benutzer_id Benutzer.
	 * @return bool
	 */
	public function darf_archiv_oeffnen( int $benutzer_id ): bool {
		return user_can( $benutzer_id, Rollen::CAP_VERWALTEN );
	}

	/**
	 * Darf der Benutzer den Papierkorb sehen und gelöschte Reisen wiederherstellen? (nur Reisekosten-Admin)
	 *
	 * @param int $benutzer_id Benutzer.
	 * @return bool
	 */
	public function darf_papierkorb( int $benutzer_id ): bool {
		return user_can( $benutzer_id, Rollen::CAP_VERWALTEN );
	}

	/**
	 * Sichtbarkeit als SQL (Alias r) – dieselbe Regel wie darf_ansehen().
	 *
	 * @param int $benutzer_id Handelnder Benutzer.
	 * @return array{0: string, 1: array<int, mixed>}
	 */
	public function sichtbarkeit_sql( int $benutzer_id ): array {
		$teile = array();
		$werte = array();

		if ( user_can( $benutzer_id, Rollen::CAP_ERFASSEN ) ) {
			$teile[] = 'r.benutzer_id = %d';
			$werte[] = $benutzer_id;
		}
		if ( user_can( $benutzer_id, Rollen::CAP_GENEHMIGEN ) || user_can( $benutzer_id, Rollen::CAP_VERWALTEN ) ) {
			$teile[] = 'r.status <> %s';
			$werte[] = Status::ENTWURF;
		}
		if ( user_can( $benutzer_id, Rollen::CAP_ERSTATTEN ) ) {
			$teile[] = 'r.status IN (%s, %s)';
			$werte[] = Status::GENEHMIGT;
			$werte[] = Status::ERSTATTET;
		}

		return array( empty( $teile ) ? '1 = 0' : '(' . implode( ' OR ', $teile ) . ')', $werte );
	}
}
