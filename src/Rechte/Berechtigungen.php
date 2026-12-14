<?php
/**
 * Wer darf was? Lese-, Schreib- und Workflow-Rechte inklusive Vier-Augen-Prinzip.
 *
 * @package HbaesReisekosten
 */

namespace Hbaes\Reisekosten\Rechte;

use Hbaes\Reisekosten\Mandanten\Kontext;
use Hbaes\Reisekosten\Mandanten\MandantRepository;
use Hbaes\Reisekosten\Reisen\Status;

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Wer darf was? Lese-, Schreib- und Workflow-Rechte inklusive Vier-Augen-Prinzip.
 *
 * Die Leseregel gibt es zweimal: darf_ansehen() für eine Reise und sichtbarkeit_sql() für Listen. Beide gemeinsam ändern.
 *
 * Mandanten: Rechte an einer Reise gelten im Mandanten der Reise (kann()). Seitenrechte ohne Angabe eines Mandanten
 * beziehen sich auf den aktiven Mandanten des Benutzers (Kontext::aktiv()).
 */
final class Berechtigungen {

	/**
	 * Abhängigkeiten kommen über den Container.
	 *
	 * @param Kontext $kontext Aktiver Mandant.
	 */
	public function __construct(
		private readonly Kontext $kontext,
	) {}

	/**
	 * Hat der Benutzer das Recht im Mandanten? Recht ohne Kennung (alle Mandanten) oder hbaes_rk_m<id>_….
	 *
	 * Liest die gespeicherten Rechte (Rollen und direkte Rechte), nicht den Filter user_has_cap: Der gibt die Rechte des
	 * aktiven Mandanten weiter, hier zählt aber der angegebene Mandant.
	 *
	 * @param int    $benutzer_id Benutzer.
	 * @param string $cap         Recht ohne Kennung (Rollen::CAP_*).
	 * @param int    $mandant     Mandanten-ID.
	 * @return bool
	 */
	public function kann( int $benutzer_id, string $cap, int $mandant ): bool {
		$benutzer = $benutzer_id > 0 ? get_userdata( $benutzer_id ) : false;
		if ( ! $benutzer ) {
			return false;
		}

		$rechte = (array) $benutzer->allcaps;

		return ! empty( $rechte[ $cap ] ) || ( $mandant > 0 && ! empty( $rechte[ Rollen::cap( $cap, $mandant ) ] ) );
	}

	/**
	 * Hat der Benutzer das Recht in irgendeinem Mandanten? (Grundrecht der Formular-Handler)
	 *
	 * @param int    $benutzer_id Benutzer.
	 * @param string $cap         Recht ohne Kennung.
	 * @return bool
	 */
	public function kann_irgendwo( int $benutzer_id, string $cap ): bool {
		foreach ( $this->kontext->mandanten_fuer( $benutzer_id ) as $mandant ) {
			if ( $this->kann( $benutzer_id, $cap, $mandant ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Mandant einer Reise (Reisen aus der Zeit vor 2.0.0 ohne Spalte: Standard).
	 *
	 * @param object $reise Reise.
	 * @return int
	 */
	public static function mandant_von( object $reise ): int {
		return isset( $reise->mandant_id ) ? (int) $reise->mandant_id : MandantRepository::STANDARD;
	}


	/**
	 * Darf der Benutzer die Reise bearbeiten? Nur der Ersteller und nur vor der Entscheidung.
	 *
	 * @param object $reise       Datensatz mit benutzer_id und status.
	 * @param int    $benutzer_id Handelnder Benutzer.
	 * @return bool
	 */
	public function darf_bearbeiten( object $reise, int $benutzer_id ): bool {
		$m = self::mandant_von( $reise );

		return ! Status::ist_archiviert( $reise )
			&& (int) $reise->benutzer_id === $benutzer_id
			&& Status::ist_bearbeitbar( (string) $reise->status )
			&& $this->kann( $benutzer_id, Rollen::CAP_ERFASSEN, $m );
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
		$m      = self::mandant_von( $reise );

		if ( (int) $reise->benutzer_id === $benutzer_id ) {
			return $this->kann( $benutzer_id, Rollen::CAP_ERFASSEN, $m );
		}

		if ( Status::ENTWURF !== $status && ( $this->kann( $benutzer_id, Rollen::CAP_GENEHMIGEN, $m ) || $this->kann( $benutzer_id, Rollen::CAP_VERWALTEN, $m ) ) ) {
			return true;
		}

		return in_array( $status, array( Status::GENEHMIGT, Status::ERSTATTET ), true )
			&& $this->kann( $benutzer_id, Rollen::CAP_ERSTATTEN, $m );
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

		$m = self::mandant_von( $reise );
		if ( ! $this->kann( $benutzer_id, Status::UEBERGAENGE[ $alt ][ $neu ], $m ) ) {
			return false;
		}

		$ist_ersteller = (int) $reise->benutzer_id === $benutzer_id;

		// Einreichen und Zurückziehen darf nur der Ersteller.
		if ( in_array( $neu, array( Status::EINGEREICHT, Status::ENTWURF ), true ) ) {
			return $ist_ersteller;
		}

		// Vier-Augen-Prinzip: eigene Reisen nicht selbst genehmigen, ablehnen oder erstatten (außer Supervisor).
		return ! $ist_ersteller || $this->darf_vier_augen_aufheben( $benutzer_id, $m );
	}

	/**
	 * Ist der Benutzer vom Vier-Augen-Prinzip ausgenommen (Supervisor)?
	 *
	 * @param int      $benutzer_id Benutzer.
	 * @param int|null $mandant     Mandant, Standard: der aktive.
	 * @return bool
	 */
	public function darf_vier_augen_aufheben( int $benutzer_id, ?int $mandant = null ): bool {
		return $this->kann( $benutzer_id, Rollen::CAP_VIER_AUGEN_AUFHEBEN, $mandant ?? $this->kontext->aktiv( $benutzer_id ) );
	}

	/**
	 * Wessen Reisen fehlen in den Arbeitslisten "Zu genehmigen"/"Zu erstatten"? Die eigenen, außer beim Supervisor.
	 *
	 * @param int      $benutzer_id Benutzer.
	 * @param int|null $mandant     Mandant, Standard: der aktive.
	 * @return int Benutzer-ID für ReiseRepository::nach_status(), 0 = niemand ausgeschlossen.
	 */
	public function listen_ausschluss( int $benutzer_id, ?int $mandant = null ): int {
		return $this->darf_vier_augen_aufheben( $benutzer_id, $mandant ) ? 0 : $benutzer_id;
	}

	/**
	 * Darf der Benutzer die Übersicht aller Reisen und das Archiv sehen?
	 *
	 * @param int      $benutzer_id Benutzer.
	 * @param int|null $mandant     Mandant, Standard: der aktive.
	 * @return bool
	 */
	public function darf_uebersicht( int $benutzer_id, ?int $mandant = null ): bool {
		$m = $mandant ?? $this->kontext->aktiv( $benutzer_id );

		return $this->kann( $benutzer_id, Rollen::CAP_GENEHMIGEN, $m )
			|| $this->kann( $benutzer_id, Rollen::CAP_ERSTATTEN, $m )
			|| $this->kann( $benutzer_id, Rollen::CAP_VERWALTEN, $m );
	}

	/**
	 * Darf der Benutzer einen Jahresabschluss (Archivierung) auslösen? Abrechnung und Reisekosten-Admin.
	 *
	 * @param int      $benutzer_id Benutzer.
	 * @param int|null $mandant     Mandant, Standard: der aktive.
	 * @return bool
	 */
	public function darf_archivieren( int $benutzer_id, ?int $mandant = null ): bool {
		$m = $mandant ?? $this->kontext->aktiv( $benutzer_id );

		return $this->kann( $benutzer_id, Rollen::CAP_ERSTATTEN, $m )
			|| $this->kann( $benutzer_id, Rollen::CAP_VERWALTEN, $m );
	}

	/**
	 * Darf der Benutzer ein Archivjahr wieder öffnen? Nur der Reisekosten-Admin (und WP-Administratoren).
	 *
	 * @param int      $benutzer_id Benutzer.
	 * @param int|null $mandant     Mandant, Standard: der aktive.
	 * @return bool
	 */
	public function darf_archiv_oeffnen( int $benutzer_id, ?int $mandant = null ): bool {
		$m = $mandant ?? $this->kontext->aktiv( $benutzer_id );

		return $this->kann( $benutzer_id, Rollen::CAP_VERWALTEN, $m );
	}

	/**
	 * Darf der Benutzer den Papierkorb sehen und gelöschte Reisen wiederherstellen? (nur Reisekosten-Admin)
	 *
	 * @param int      $benutzer_id Benutzer.
	 * @param int|null $mandant     Mandant, Standard: der aktive.
	 * @return bool
	 */
	public function darf_papierkorb( int $benutzer_id, ?int $mandant = null ): bool {
		$m = $mandant ?? $this->kontext->aktiv( $benutzer_id );

		return $this->kann( $benutzer_id, Rollen::CAP_VERWALTEN, $m );
	}

	/**
	 * Sichtbarkeit als SQL (Alias r) – dieselbe Regel wie darf_ansehen(), beschränkt auf einen Mandanten.
	 *
	 * @param int      $benutzer_id Handelnder Benutzer.
	 * @param int|null $mandant     Mandant, Standard: der aktive.
	 * @return array{0: string, 1: array<int, mixed>}
	 */
	public function sichtbarkeit_sql( int $benutzer_id, ?int $mandant = null ): array {
		$m     = $mandant ?? $this->kontext->aktiv( $benutzer_id );
		$teile = array();
		$werte = array();

		if ( $this->kann( $benutzer_id, Rollen::CAP_ERFASSEN, $m ) ) {
			$teile[] = 'r.benutzer_id = %d';
			$werte[] = $benutzer_id;
		}
		if ( $this->kann( $benutzer_id, Rollen::CAP_GENEHMIGEN, $m ) || $this->kann( $benutzer_id, Rollen::CAP_VERWALTEN, $m ) ) {
			$teile[] = 'r.status <> %s';
			$werte[] = Status::ENTWURF;
		}
		if ( $this->kann( $benutzer_id, Rollen::CAP_ERSTATTEN, $m ) ) {
			$teile[] = 'r.status IN (%s, %s)';
			$werte[] = Status::GENEHMIGT;
			$werte[] = Status::ERSTATTET;
		}

		if ( empty( $teile ) ) {
			return array( '1 = 0', array() );
		}

		return array( 'r.mandant_id = %d AND (' . implode( ' OR ', $teile ) . ')', array_merge( array( $m ), $werte ) );
	}
}
