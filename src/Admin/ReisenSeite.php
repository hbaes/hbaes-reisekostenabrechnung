<?php
/**
 * Seiten „Meine Reisen“, „Neue Reise“, Detail, Positionen, „Zu genehmigen“ und „Zu erstatten“ (Formular-Handler: ReisenAktionen).
 *
 * @package HbaesReisekosten
 */

namespace Hbaes\Reisekosten\Admin;

use Hbaes\Reisekosten\Belege\BelegRepository;
use Hbaes\Reisekosten\Mandanten\Anzeige;
use Hbaes\Reisekosten\Mandanten\Kontext;
use Hbaes\Reisekosten\Rechte\Berechtigungen;
use Hbaes\Reisekosten\Rechte\Rollen;
use Hbaes\Reisekosten\Reisen\Berechnung;
use Hbaes\Reisekosten\Reisen\Fehler;
use Hbaes\Reisekosten\Reisen\Kennzahlen;
use Hbaes\Reisekosten\Rest\RestApi;
use Hbaes\Reisekosten\Reisen\ReiseRepository;
use Hbaes\Reisekosten\Reisen\Saetze;
use Hbaes\Reisekosten\Reisen\Spesenarten;
use Hbaes\Reisekosten\Reisen\Status;

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Seiten „Meine Reisen“, „Neue Reise“, Detail, Positionen, „Zu genehmigen“ und „Zu erstatten“ (Formular-Handler: ReisenAktionen).
 */
final class ReisenSeite {

	use SeitenHilfen;
	use TabellenFilter;
	use Vorlagen;

	/**
	 * Slug der Hauptseite: ohne Parameter das Dashboard, mit aktion=… Detail, Bearbeiten und Positionen.
	 */
	public const SLUG = 'hbaes-reisekosten';

	/**
	 * Slug der Seite „Meine Reisen“ (bis 2.6.0 die Hauptseite ohne Parameter).
	 */
	public const SLUG_MEINE = 'hbaes-reisekosten-meine';

	/**
	 * Startansicht des Blocks „Dashboard“.
	 */
	public const START_DASHBOARD = 'dashboard';

	/**
	 * Slug der Seite „Neue Reise“.
	 */
	public const SLUG_NEU = 'hbaes-reisekosten-neu';

	/**
	 * Slug der Seite „Zu genehmigen“ (Genehmiger).
	 */
	public const SLUG_GENEHMIGEN = 'hbaes-reisekosten-genehmigen';

	/**
	 * Slug der Seite „Zu erstatten“ (Abrechnung).
	 */
	public const SLUG_ERSTATTEN = 'hbaes-reisekosten-erstatten';

	/**
	 * Query-Parameter im Frontend (Präfix gegen Kollisionen mit WordPress-Query-Variablen): Backend-Name => Frontend-Name.
	 */
	public const FRONTEND_PARAMETER = array(
		'aktion' => 'rk_aktion',
		'reise'  => 'rk_reise',
		'typ'    => 'rk_typ',
		'pos'    => 'rk_pos',
		'reiter'        => 'rk_reiter',
		'status'        => 'rk_status',
		'jahr'          => 'rk_jahr',
		'antragsteller' => 'rk_antragsteller',
		'paged'         => 'rk_seite',
	);

	/**
	 * Startansicht des Blocks „Genehmigung“ (Liste „Reisen genehmigen“ statt eigener Reisen).
	 */
	public const START_GENEHMIGEN = 'genehmigen';

	/**
	 * Startansicht des Blocks „Abrechnung“ (Liste „Reisen erstatten“ statt eigener Reisen).
	 */
	public const START_ERSTATTEN = 'erstatten';

	/**
	 * Startansicht des Blocks „Übersicht“ (Übersicht aller sichtbaren Reisen mit Filtern, Ausgabe über Uebersicht).
	 */
	public const START_UEBERSICHT = 'uebersicht';

	/**
	 * Startansicht des Blocks „Archiv“ (Jahresabschluss, Archivjahre, archivierte Reisen, Ausgabe über Uebersicht).
	 */
	public const START_ARCHIV = 'archiv';

	/**
	 * Blöcke mit der Ausgabe über Uebersicht (gleiches Recht wie die Backend-Seiten: darf_uebersicht()).
	 */
	private const UEBERSICHT_BLOECKE = array( self::START_UEBERSICHT, self::START_ARCHIV );

	/**
	 * Listen-Blöcke mit genau einem Recht: Startansicht => Recht, das der Benutzer im Mandanten des Blocks braucht.
	 * Die Blöcke „Übersicht“ und „Archiv“ brauchen eines von mehreren Rechten (darf_uebersicht()), siehe darf_block().
	 */
	public const LISTEN_BLOECKE = array(
		self::START_GENEHMIGEN => Rollen::CAP_GENEHMIGEN,
		self::START_ERSTATTEN  => Rollen::CAP_ERSTATTEN,
	);

	/**
	 * Status, die in den Listen-Blöcken (und deren Detailansichten) erscheinen können.
	 */
	private const LISTEN_STATUS = array(
		self::START_GENEHMIGEN => array( Status::EINGEREICHT, Status::GENEHMIGT, Status::ABGELEHNT, Status::ERSTATTET ),
		self::START_ERSTATTEN  => array( Status::GENEHMIGT, Status::ERSTATTET ),
	);

	/**
	 * Verstecktes Formularfeld mit der Frontend-Seite, auf die ReisenAktionen nach dem POST zurückleitet.
	 */
	public const ZIEL_FELD = 'rk_ziel';

	/**
	 * Adresse der Frontend-Seite, solange ein Block ausgegeben wird (null = Backend).
	 */
	private ?string $frontend = null;

	/**
	 * In einem Listen-Block („Genehmigung“, „Abrechnung“, „Übersicht“, „Archiv“) dessen Startansicht, sonst ''.
	 */
	private string $frontend_liste = '';

	/**
	 * Abhängigkeiten kommen über den Container.
	 *
	 * @param Berechtigungen  $rechte      Rechteprüfung.
	 * @param Saetze          $saetze      Pauschalen und km-Sätze.
	 * @param Berechnung      $berechnung  Pauschalen, Kürzungen, km-Geld, Dauer.
	 * @param ReiseRepository $reisen      Lesezugriff auf Reisen und Positionen.
	 * @param Fehler          $fehler      Fehlermeldungen der Fachlogik.
	 * @param BelegRepository $belege      Lesezugriff auf Belege.
	 * @param Spesenarten     $spesenarten Vordefinierte Spesenarten.
	 * @param Kontext         $kontext     Aktiver Mandant (im Block: der Mandant des Blocks).
	 * @param Anzeige         $anzeige     Mandantenname in Überschriften.
	 * @param Uebersicht      $uebersicht  Übersicht (Liste im Block „Übersicht“).
	 * @param Kennzahlen      $kennzahlen  Zahlen für das Dashboard.
	 * @param App             $app         Neue Oberfläche (React-App).
	 */
	public function __construct(
		private readonly Berechtigungen $rechte,
		private readonly Saetze $saetze,
		private readonly Berechnung $berechnung,
		private readonly ReiseRepository $reisen,
		private readonly Fehler $fehler,
		private readonly BelegRepository $belege,
		private readonly Spesenarten $spesenarten,
		private readonly Kontext $kontext,
		private readonly Anzeige $anzeige,
		private readonly Uebersicht $uebersicht,
		private readonly Kennzahlen $kennzahlen,
		private readonly App $app,
	) {}

	/**
	 * Hooks registrieren.
	 */
	public function registrieren(): void {
		add_action( 'admin_enqueue_scripts', array( $this, 'skripte_laden' ) );
		add_filter( 'submenu_file', array( $this, 'menue_markieren' ), 10, 2 );
	}

	/**
	 * Markiert im Menü bei Detail-, Bearbeiten- und Positionsseiten (Hauptseite mit aktion=…) den passenden Punkt statt
	 * „Dashboard“: „Zu genehmigen“ bzw. „Zu erstatten“ bei von=…, sonst „Meine Reisen“.
	 *
	 * @param string|null $submenu_file Markierter Untermenüpunkt.
	 * @param string      $parent_file  Hauptmenü.
	 * @return string|null
	 */
	public function menue_markieren( $submenu_file, $parent_file ) {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Nur Anzeige.
		$seite  = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		$aktion = isset( $_GET['aktion'] ) ? sanitize_key( wp_unslash( $_GET['aktion'] ) ) : '';
		$von    = isset( $_GET['von'] ) ? sanitize_key( wp_unslash( $_GET['von'] ) ) : '';
		// phpcs:enable
		if ( self::SLUG !== $parent_file || self::SLUG !== $seite || '' === $aktion ) {
			return $submenu_file;
		}

		return array(
			'genehmigen' => self::SLUG_GENEHMIGEN,
			'erstatten'  => self::SLUG_ERSTATTEN,
		)[ $von ] ?? self::SLUG_MEINE;
	}

	/**
	 * Lädt das Skript (Betragsberechnung, Dauer-Vorschau) nur auf der Hauptseite und auf „Neue Reise“.
	 *
	 * @param string $hook_suffix Kennung der Admin-Seite.
	 */
	public function skripte_laden( string $hook_suffix ): void {
		if ( 'toplevel_page_' . self::SLUG !== $hook_suffix && ! str_ends_with( $hook_suffix, '_page_' . self::SLUG_NEU ) ) {
			return;
		}
		// Die neue Oberfläche bringt eigene Formulare mit.
		if ( $this->app->aktiv() ) {
			return;
		}

		wp_enqueue_script(
			'hbaes-rk-reisen',
			HBAES_REISEKOSTEN_URL . 'admin/js/reisen.js',
			array(),
			HBAES_REISEKOSTEN_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);

		// Detailseite ohne Neuladen (nur die Hauptseite: Detail-, Bearbeiten- und Positionsansicht).
		if ( 'toplevel_page_' . self::SLUG === $hook_suffix ) {
			RestApi::skript_einbinden();
		}
	}

	/**
	 * Hauptseite: Dashboard, Detail, Bearbeiten oder Position bearbeiten.
	 */
	public function seite_ausgeben(): void {
		$this->darf_erfassen_oder_sterben();

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Nur Anzeige, keine Änderung.
		$aktion   = isset( $_GET['aktion'] ) ? sanitize_key( wp_unslash( $_GET['aktion'] ) ) : '';
		$reise_id = isset( $_GET['reise'] ) ? absint( $_GET['reise'] ) : 0;
		$typ      = isset( $_GET['typ'] ) ? sanitize_key( wp_unslash( $_GET['typ'] ) ) : '';
		$pos_id   = isset( $_GET['pos'] ) ? absint( $_GET['pos'] ) : 0;
		// phpcs:enable

		// Neue Oberfläche: die App liest Ansicht (aktion) und Reise selbst aus der URL.
		if ( $this->app->ausgeben( 'dashboard' ) ) {
			return;
		}

		echo '<div class="wrap">';
		$this->meldungen_ausgeben();

		if ( '' === $aktion ) {
			$this->dashboard();
			echo '</div>';
			return;
		}
		// Alte Links auf die Liste (bis 2.6.0 die Hauptseite).
		if ( 'liste' === $aktion ) {
			$this->liste();
			echo '</div>';
			return;
		}

		$this->ansicht( $aktion, $reise_id, $typ, $pos_id );

		echo '</div>';
	}

	/**
	 * Seite „Meine Reisen“.
	 */
	public function seite_meine(): void {
		$this->darf_erfassen_oder_sterben();
		if ( $this->app->ausgeben( 'meine' ) ) {
			return;
		}

		echo '<div class="wrap">';
		$this->meldungen_ausgeben();
		$this->liste();
		echo '</div>';
	}

	/**
	 * Ausgabe in einem Block (Frontend): dieselben Ansichten wie im Backend, mit Links auf die Seite des Blocks. Die Blöcke
	 * „Erfassung“ und „Meine Reisen“ zeigen nur eigene Reisen, die Blöcke „Genehmigung“ und „Abrechnung“ nur die Liste
	 * „Reisen genehmigen“ bzw. „Reisen erstatten“ und deren Detailseiten. Rechte (angemeldet, hbaes_rk_erfassen bzw. das
	 * Recht aus LISTEN_BLOECKE) prüft der Aufrufer.
	 *
	 * @param string $start   Ansicht ohne Parameter: liste (Block „Meine Reisen“), neu (Block „Erfassung“),
	 *                        genehmigen (Block „Genehmigung“) oder erstatten (Block „Abrechnung“).
	 * @param string $basis   Adresse der Seite mit dem Block (ohne rk_-Parameter).
	 * @param int    $mandant Mandant des Blocks (0 = aktiver Mandant des Benutzers).
	 */
	public function frontend_ausgeben( string $start, string $basis, int $mandant = 0 ): void {
		$this->frontend            = $basis;
		$this->frontend_liste      = isset( self::LISTEN_BLOECKE[ $start ] ) || in_array( $start, self::UEBERSICHT_BLOECKE, true ) ? $start : '';
		$this->kontext->vorgabe_setzen( $mandant > 0 ? $mandant : null );

		try {
			$aktion   = sanitize_key( $this->anfrage( 'aktion' ) );
			$reise_id = absint( $this->anfrage( 'reise' ) );
			$typ      = sanitize_key( $this->anfrage( 'typ' ) );
			$pos_id   = absint( $this->anfrage( 'pos' ) );

			$this->meldungen_ausgeben();

			// Block „Dashboard“: nur die Übersicht, keine weiteren Ansichten.
			if ( self::START_DASHBOARD === $start ) {
				$this->dashboard();
				return;
			}

			// Blöcke „Genehmigung“ und „Abrechnung“: nur Liste und Detailseite (Entscheiden bzw. Erstatten), kein Erfassen
			// oder Bearbeiten.
			if ( '' !== $this->frontend_liste ) {
				if ( 'ansehen' === $aktion ) {
					$this->ansicht( $aktion, $reise_id, $typ, $pos_id );
				} elseif ( in_array( $this->frontend_liste, self::UEBERSICHT_BLOECKE, true ) ) {
					$this->uebersicht->frontend_ausgeben( $basis, self::START_ARCHIV === $this->frontend_liste );
				} elseif ( self::START_ERSTATTEN === $this->frontend_liste ) {
					$this->erstatten_liste();
				} else {
					$this->genehmigen_liste();
				}
				return;
			}

			if ( '' === $aktion ) {
				$aktion = $start;
			}

			if ( 'liste' === $aktion ) {
				$this->liste();
				return;
			}
			if ( 'neu' === $aktion ) {
				$this->formular( null );
				return;
			}

			$this->ansicht( $aktion, $reise_id, $typ, $pos_id );
		} finally {
			$this->frontend            = null;
			$this->frontend_liste      = '';
			$this->kontext->vorgabe_setzen( null );
		}
	}

	/**
	 * Gemeinsamer Teil von Backend und Frontend: Detail, Bearbeiten oder Position einer Reise.
	 *
	 * @param string $aktion   ansehen, bearbeiten oder position.
	 * @param int    $reise_id Reise-ID.
	 * @param string $typ      Positionstyp (bei position).
	 * @param int    $pos_id   Positions-ID (bei position).
	 */
	private function ansicht( string $aktion, int $reise_id, string $typ, int $pos_id ): void {
		$reise = $this->reise_fuer_anzeige( $reise_id );
		if ( null === $reise ) {
			return;
		}

		$uid = get_current_user_id();
		if ( 'ansehen' === $aktion ) {
			$this->detail( $reise );
		} elseif ( 'bearbeiten' === $aktion && $this->rechte->darf_bearbeiten( $reise, $uid ) ) {
			$this->formular( $reise );
		} elseif ( 'position' === $aktion && in_array( $typ, ReiseRepository::POSITIONEN, true ) && $this->rechte->darf_bearbeiten( $reise, $uid ) ) {
			$this->position_seite( $typ, $reise, $pos_id );
		} else {
			$this->hinweis( 'error', __( 'Diese Reise kann nicht mehr bearbeitet werden.', 'hbaes-reisekostenabrechnung' ) );
			$this->zurueck_link(
				$this->seiten_url(
					array(
						'aktion' => 'ansehen',
						'reise'  => $reise->id,
					)
				)
			);
		}
	}

	/**
	 * Seite „Neue Reise“.
	 */
	public function seite_neu(): void {
		$this->darf_erfassen_oder_sterben();
		if ( $this->app->ausgeben( 'neu' ) ) {
			return;
		}

		echo '<div class="wrap">';
		$this->meldungen_ausgeben();
		$this->formular( null );
		echo '</div>';
	}

	/**
	 * Seite „Zu genehmigen“: eingereichte Reisen anderer (Reiter „Offen“) und entschiedene (Reiter „Erledigt“).
	 */
	public function seite_genehmigen(): void {
		$this->darf_oder_sterben( Rollen::CAP_GENEHMIGEN );
		if ( $this->app->ausgeben( 'genehmigen' ) ) {
			return;
		}

		echo '<div class="wrap">';
		$this->meldungen_ausgeben();
		$this->genehmigen_liste();
		echo '</div>';
	}

	/**
	 * Liste „Reisen genehmigen“ mit Reitern (Backend-Seite und Block „Genehmigung“), im aktiven bzw. Block-Mandanten.
	 */
	private function genehmigen_liste(): void {
		$erledigt = 'erledigt' === $this->reiter();
		$uid      = get_current_user_id();
		$mandant  = $this->mandant();
		$ausser   = $this->rechte->listen_ausschluss( $uid, $mandant );
		$reisen   = $erledigt
			? $this->reisen->nach_status( array( Status::GENEHMIGT, Status::ABGELEHNT, Status::ERSTATTET ), $ausser, 'entschieden_am', true, 200, $mandant )
			: $this->reisen->nach_status( array( Status::EINGEREICHT ), $ausser, 'eingereicht_am', false, 200, $mandant );

		printf( '<h1>%s</h1>', esc_html( $this->anzeige->ueberschrift( __( 'Reisen genehmigen', 'hbaes-reisekostenabrechnung' ), $mandant ) ) );
		$this->reiter_ausgeben(
			self::SLUG_GENEHMIGEN,
			array(
				''         => __( 'Offen', 'hbaes-reisekostenabrechnung' ) . ' (' . number_format_i18n( $this->reisen->anzahl_nach_status( Status::EINGEREICHT, $ausser, $mandant ) ) . ')',
				'erledigt' => __( 'Erledigt', 'hbaes-reisekostenabrechnung' ),
			)
		);
		if ( 0 !== $ausser ) {
			echo '<p class="description">' . esc_html__( 'Eigene Reisen erscheinen hier nicht – sie muss jemand anderes genehmigen.', 'hbaes-reisekostenabrechnung' ) . '</p>';
		}

		$this->pruef_tabelle(
			$reisen,
			'genehmigen',
			$erledigt
				? array(
					'datum_titel' => __( 'Entschieden am', 'hbaes-reisekostenabrechnung' ),
					'datum_feld'  => 'entschieden_am',
					'leer'        => __( 'Noch keine entschiedenen Reisen.', 'hbaes-reisekostenabrechnung' ),
					'status'      => true,
					'erstattung'  => false,
				)
				: array(
					'datum_titel' => __( 'Eingereicht am', 'hbaes-reisekostenabrechnung' ),
					'datum_feld'  => 'eingereicht_am',
					'leer'        => __( 'Keine Reisen zu genehmigen.', 'hbaes-reisekostenabrechnung' ),
					'status'      => false,
					'erstattung'  => false,
				)
		);
	}

	/**
	 * Seite „Zu erstatten“: genehmigte Reisen anderer (Reiter „Offen“) und erstattete (Reiter „Erstattet“).
	 */
	public function seite_erstatten(): void {
		$this->darf_oder_sterben( Rollen::CAP_ERSTATTEN );
		if ( $this->app->ausgeben( 'erstatten' ) ) {
			return;
		}

		echo '<div class="wrap">';
		$this->meldungen_ausgeben();
		$this->erstatten_liste();
		echo '</div>';
	}

	/**
	 * Liste „Reisen erstatten“ mit Reitern (Backend-Seite und Block „Abrechnung“), im aktiven bzw. Block-Mandanten.
	 */
	private function erstatten_liste(): void {
		$erstattet = 'erstattet' === $this->reiter();
		$uid       = get_current_user_id();
		$mandant   = $this->mandant();
		$ausser    = $this->rechte->listen_ausschluss( $uid, $mandant );
		$reisen    = $erstattet
			? $this->reisen->nach_status( array( Status::ERSTATTET ), $ausser, 'erstattet_am', true, 200, $mandant )
			: $this->reisen->nach_status( array( Status::GENEHMIGT ), $ausser, 'entschieden_am', false, 200, $mandant );

		printf( '<h1>%s</h1>', esc_html( $this->anzeige->ueberschrift( __( 'Reisen erstatten', 'hbaes-reisekostenabrechnung' ), $mandant ) ) );
		$this->reiter_ausgeben(
			self::SLUG_ERSTATTEN,
			array(
				''          => __( 'Offen', 'hbaes-reisekostenabrechnung' ) . ' (' . number_format_i18n( $this->reisen->anzahl_nach_status( Status::GENEHMIGT, $ausser, $mandant ) ) . ')',
				'erstattet' => __( 'Erstattet', 'hbaes-reisekostenabrechnung' ),
			)
		);
		if ( 0 !== $ausser ) {
			echo '<p class="description">' . esc_html__( 'Eigene Reisen erscheinen hier nicht – sie muss jemand anderes erstatten.', 'hbaes-reisekostenabrechnung' ) . '</p>';
		}

		$this->pruef_tabelle(
			$reisen,
			'erstatten',
			$erstattet
				? array(
					'datum_titel' => __( 'Erstattet am', 'hbaes-reisekostenabrechnung' ),
					'datum_feld'  => 'erstattet_am',
					'leer'        => __( 'Noch keine erstatteten Reisen.', 'hbaes-reisekostenabrechnung' ),
					'status'      => false,
					'erstattung'  => true,
				)
				: array(
					'datum_titel' => __( 'Genehmigt am', 'hbaes-reisekostenabrechnung' ),
					'datum_feld'  => 'entschieden_am',
					'leer'        => __( 'Keine Reisen zu erstatten.', 'hbaes-reisekostenabrechnung' ),
					'status'      => false,
					'erstattung'  => false,
				)
		);
	}

	/**
	 * Tabelle für Genehmiger/Abrechnung mit Antragsteller und Gesamtsumme.
	 *
	 * @param object[]             $reisen  Reisen.
	 * @param string               $von     Herkunft für den Zurück-Link (genehmigen|erstatten).
	 * @param array<string, mixed> $spalten datum_titel, datum_feld, leer, status, erstattung.
	 */
	private function pruef_tabelle( array $reisen, string $von, array $spalten ): void {
		$gesamt         = 0.0;
		$anzahl_spalten = 6 + ( $spalten['status'] ? 1 : 0 ) + ( $spalten['erstattung'] ? 1 : 0 );

		$this->vorlage( 'reisen-seite/pruef-tabelle', get_defined_vars() );
	}

	/**
	 * Reiter (Unter-Navigation) einer Listenseite.
	 *
	 * @param string                $slug   Seiten-Slug.
	 * @param array<string, string> $reiter Wert des Parameters „reiter“ => Beschriftung ('' = Standard).
	 */
	private function reiter_ausgeben( string $slug, array $reiter ): void {
		$aktuell = $this->reiter();

		echo '<ul class="subsubsub">';
		$teile = array();
		foreach ( $reiter as $wert => $text ) {
			$url     = null !== $this->frontend
				? $this->seiten_url( array( 'reiter' => $wert ) )
				: add_query_arg(
					array_filter(
						array(
							'page'   => $slug,
							'reiter' => $wert,
						)
					),
					admin_url( 'admin.php' )
				);
			$teile[] = sprintf(
				'<li><a href="%s"%s>%s</a>',
				esc_url( $url ),
				$aktuell === $wert ? ' class="current" aria-current="page"' : '',
				esc_html( $text )
			);
		}
		echo implode( ' | </li>', $teile ) . '</li>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Teile oben escaped.
		echo '</ul><br class="clear">';
	}

	/**
	 * Aktueller Reiter aus der URL.
	 *
	 * @return string
	 */
	private function reiter(): string {
		return sanitize_key( $this->anfrage( 'reiter' ) );
	}

	/**
	 * Dashboard des aktiven Mandanten: Kacheln, Erstattungen je Monat und Kostenart, letzte Statuswechsel. Im Block ohne
	 * Links auf andere Seiten (dort gibt es nur die Ansicht des Blocks).
	 */
	private function dashboard(): void {
		$uid      = get_current_user_id();
		$mandant  = $this->mandant();
		$jahre    = $this->kennzahlen->jahre( $uid, $mandant );
		$jahr     = (int) $this->anfrage( 'jahr' );
		$jahr     = in_array( $jahr, $jahre, true ) ? $jahr : $jahre[0];
		$kacheln  = $this->kennzahlen->kacheln( $uid, $mandant, $jahr );
		$daten    = $this->kennzahlen->jahr( $uid, $mandant, $jahr );
		$verlauf  = $this->kennzahlen->aktivitaeten( $uid, $mandant );
		$alle     = $this->rechte->darf_uebersicht( $uid, $mandant );
		$frontend = null !== $this->frontend;
		$titel    = $this->anzeige->ueberschrift( __( 'Reisekosten – Dashboard', 'hbaes-reisekostenabrechnung' ), $mandant );

		// Links der Kacheln (nur im Backend).
		$links = array();
		if ( ! $frontend ) {
			$links = array(
				'entwurf'     => self::url(),
				'eingereicht' => self::url(),
				'genehmigen'  => admin_url( 'admin.php?page=' . self::SLUG_GENEHMIGEN ),
				'erstatten'   => admin_url( 'admin.php?page=' . self::SLUG_ERSTATTEN ),
				'erstattet'   => $alle ? add_query_arg( 'status', Status::ERSTATTET, admin_url( 'admin.php?page=' . Uebersicht::SLUG ) ) : self::url(),
			);
		}

		$monate = array();
		foreach ( $daten['monate'] as $nr => $betrag ) {
			$monate[ $nr ] = array(
				'kurz'   => date_i18n( 'M', mktime( 0, 0, 0, $nr, 1, $jahr ) ),
				'lang'   => date_i18n( 'F Y', mktime( 0, 0, 0, $nr, 1, $jahr ) ),
				'betrag' => $betrag,
			);
		}
		$kostenarten = array();
		foreach ( $daten['kostenarten'] as $art => $betrag ) {
			$kostenarten[ $art ] = array(
				'name'   => $this->reisen->positionsname( $art ),
				'betrag' => $betrag,
				'anteil' => $daten['summe'] > 0 ? $betrag / $daten['summe'] * 100 : 0.0,
			);
		}

		// Jahresauswahl (GET): Parameter der Seite als versteckte Felder, damit sie erhalten bleiben.
		$jahr_feld = $frontend ? self::FRONTEND_PARAMETER['jahr'] : 'jahr';
		$jahr_ziel = $frontend ? (string) strtok( (string) $this->frontend, '?' ) : admin_url( 'admin.php' );
		$versteckt = array( 'page' => self::SLUG );
		if ( $frontend ) {
			$versteckt = array();
			wp_parse_str( (string) wp_parse_url( (string) $this->frontend, PHP_URL_QUERY ), $versteckt );
			$versteckt = array_diff_key( $versteckt, array_flip( self::FRONTEND_PARAMETER ) );
		}

		$this->vorlage( 'reisen-seite/dashboard', get_defined_vars() );
	}

	/**
	 * Liste der eigenen Reisen.
	 */
	private function liste(): void {
		$mandant = $this->mandant();
		$reisen  = $this->reisen->fuer_benutzer( get_current_user_id(), $mandant );
		$titel   = $this->anzeige->ueberschrift( __( 'Meine Reisen', 'hbaes-reisekostenabrechnung' ), $mandant );

		$this->vorlage( 'reisen-seite/liste', get_defined_vars() );
	}

	/**
	 * Formular für neue bzw. bestehende Reise.
	 *
	 * @param object|null $reise Reise oder null für neu.
	 */
	private function formular( ?object $reise ): void {
		$werte = ! empty( $this->alte_eingabe ) ? $this->alte_eingabe : array(
			'zweck'       => $reise->zweck ?? '',
			'reiseziel'   => $reise->reiseziel ?? '',
			'mitreisende' => $reise->mitreisende ?? '',
			'beginn'      => $reise ? mysql2date( 'Y-m-d\TH:i', $reise->beginn ) : '',
			'ende'        => $reise ? mysql2date( 'Y-m-d\TH:i', $reise->ende ) : '',
			'bemerkung'   => $reise->bemerkung ?? '',
		);

		// Mandant: der der Reise, für neue Reisen der aktive (im Block der des Blocks).
		$mandant = $reise ? Berechtigungen::mandant_von( $reise ) : $this->mandant();
		$titel   = $this->anzeige->ueberschrift( $reise ? __( 'Reise bearbeiten', 'hbaes-reisekostenabrechnung' ) : __( 'Neue Reise', 'hbaes-reisekostenabrechnung' ), $mandant );

		// Hinweis passend zu den abgerechneten Kostenarten.
		$hinweis = $this->saetze->verpflegung_abrechnen( $mandant )
			? __( 'Die Verpflegungstage werden aus Beginn und Ende automatisch erzeugt.', 'hbaes-reisekostenabrechnung' ) . ' '
			: '';
		$hinweis .= $this->saetze->uebernachtungen_abrechnen( $mandant )
			? __( 'Fahrten, Übernachtungen, Spesen und Belege erfasst du nach dem Speichern.', 'hbaes-reisekostenabrechnung' )
			: __( 'Fahrten, Spesen und Belege erfasst du nach dem Speichern.', 'hbaes-reisekostenabrechnung' );

		$this->vorlage( 'reisen-seite/formular', get_defined_vars() );
	}

	/**
	 * Detailseite einer Reise mit allen Positionen.
	 *
	 * @param object $reise Reise.
	 */
	private function detail( object $reise ): void {
		$uid         = get_current_user_id();
		$id          = (int) $reise->id;
		$bearbeitbar = '' === $this->frontend_liste && $this->rechte->darf_bearbeiten( $reise, $uid ); // Listen-Blöcke: nur ansehen.
		$belege      = $this->belege->fuer_reise( $id );
		$summen      = $this->reisen->summen( $id );
		$mandant     = Berechtigungen::mandant_von( $reise );
		$titel       = $this->anzeige->ueberschrift( (string) $reise->zweck, $mandant );
		$mandant_txt = $this->anzeige->name( $mandant );

		// Summenzeilen nicht abgerechneter Kostenarten nur, wenn die Reise noch Beträge dazu hat.
		$zeige_verpflegung     = $this->saetze->verpflegung_abrechnen( $mandant ) || $summen['verpflegung'] > 0;
		$zeige_uebernachtungen = $this->saetze->uebernachtungen_abrechnen( $mandant ) || $summen['uebernachtungen'] > 0;

		// Bereich, den ohne-neuladen.js nach einer Aktion durch den neuen Stand derselben Seite ersetzt.
		printf( '<div class="hbaes-rk-detail" data-reise="%d">', (int) $id );
		$this->vorlage( 'reisen-seite/detail', get_defined_vars() );
		echo '</div>';
	}

	/**
	 * Zurück zur Liste, von der aus die Reise geöffnet wurde (Parameter „von“).
	 *
	 * @return string
	 */
	private function zurueck_url(): string {
		if ( null !== $this->frontend ) {
			// Blöcke „Übersicht“ und „Archiv“: Filter und Seite der Liste wiederherstellen.
			$parameter = array();
			if ( in_array( $this->frontend_liste, self::UEBERSICHT_BLOECKE, true ) ) {
				foreach ( Uebersicht::FILTER as $name ) {
					$parameter[ $name ] = sanitize_key( $this->anfrage( $name ) );
				}
			}
			return $this->seiten_url( $parameter );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nur Navigation.
		$von = isset( $_GET['von'] ) ? sanitize_key( wp_unslash( $_GET['von'] ) ) : '';

		if ( 'genehmigen' === $von && current_user_can( Rollen::CAP_GENEHMIGEN ) ) {
			return admin_url( 'admin.php?page=' . self::SLUG_GENEHMIGEN );
		}
		if ( 'erstatten' === $von && current_user_can( Rollen::CAP_ERSTATTEN ) ) {
			return admin_url( 'admin.php?page=' . self::SLUG_ERSTATTEN );
		}
		if ( in_array( $von, array( 'uebersicht', 'archiv' ), true ) && $this->rechte->darf_uebersicht( get_current_user_id() ) ) {
			// Filter der Liste wiederherstellen.
			$parameter = array( 'page' => 'archiv' === $von ? Uebersicht::SLUG_ARCHIV : Uebersicht::SLUG );
			foreach ( Uebersicht::FILTER as $name ) {
				// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nur Navigation.
				$wert = isset( $_GET[ $name ] ) ? sanitize_key( wp_unslash( $_GET[ $name ] ) ) : '';
				if ( '' !== $wert ) {
					$parameter[ $name ] = $wert;
				}
			}
			return add_query_arg( $parameter, admin_url( 'admin.php' ) );
		}

		return $this->seiten_url();
	}

	/**
	 * Abschnitt Fahrtkosten.
	 *
	 * @param object   $reise       Reise.
	 * @param bool     $bearbeitbar Bearbeitung erlaubt.
	 * @param object[] $belege      Belege der Reise.
	 */
	private function abschnitt_fahrtkosten( object $reise, bool $bearbeitbar, array $belege ): void {
		$fahrten        = $this->reisen->positionen( 'fahrtkosten', (int) $reise->id );
		$verkehrsmittel = $this->berechnung->verkehrsmittel();
		$summe          = $this->betraege( $fahrten );

		$this->vorlage( 'reisen-seite/abschnitt-fahrtkosten', get_defined_vars() );
	}

	/**
	 * Abschnitt Verpflegungsmehraufwand.
	 *
	 * @param object $reise       Reise.
	 * @param bool   $bearbeitbar Bearbeitung erlaubt.
	 */
	private function abschnitt_verpflegung( object $reise, bool $bearbeitbar ): void {
		$tage = $this->reisen->positionen( 'verpflegung', (int) $reise->id );

		// Wird Verpflegung nicht abgerechnet, nur bei Reisen mit vorhandenen Tagen anzeigen (nicht mehr änderbar).
		if ( ! $this->saetze->verpflegung_abrechnen( Berechtigungen::mandant_von( $reise ) ) ) {
			if ( empty( $tage ) ) {
				return;
			}
			$bearbeitbar = false;
		}

		$summe      = $this->betraege( $tage );
		$tagesarten = $this->berechnung->tagesarten();
		$mahlzeiten = array(
			'fruehstueck' => __( 'Frühstück', 'hbaes-reisekostenabrechnung' ),
			'mittagessen' => __( 'Mittagessen', 'hbaes-reisekostenabrechnung' ),
			'abendessen'  => __( 'Abendessen', 'hbaes-reisekostenabrechnung' ),
		);

		$this->vorlage( 'reisen-seite/abschnitt-verpflegung', get_defined_vars() );
	}

	/**
	 * Abschnitt Übernachtungen.
	 *
	 * @param object   $reise       Reise.
	 * @param bool     $bearbeitbar Bearbeitung erlaubt.
	 * @param object[] $belege      Belege der Reise.
	 */
	private function abschnitt_uebernachtungen( object $reise, bool $bearbeitbar, array $belege ): void {
		$naechte = $this->reisen->positionen( 'uebernachtungen', (int) $reise->id );

		// Werden Übernachtungen nicht abgerechnet, nur bei Reisen mit vorhandenen Übernachtungen anzeigen.
		if ( ! $this->saetze->uebernachtungen_abrechnen( Berechtigungen::mandant_von( $reise ) ) ) {
			if ( empty( $naechte ) ) {
				return;
			}
			$bearbeitbar = false;
		}
		$summe = $this->betraege( $naechte );

		$this->vorlage( 'reisen-seite/abschnitt-uebernachtungen', get_defined_vars() );
	}

	/**
	 * Abschnitt Spesen (z. B. Startgeld), Beleg optional.
	 *
	 * @param object   $reise       Reise.
	 * @param bool     $bearbeitbar Bearbeitung erlaubt.
	 * @param object[] $belege      Belege der Reise.
	 */
	private function abschnitt_spesen( object $reise, bool $bearbeitbar, array $belege ): void {
		$spesen = $this->reisen->positionen( 'spesen', (int) $reise->id );
		$summe  = $this->betraege( $spesen );

		$this->vorlage( 'reisen-seite/abschnitt-spesen', get_defined_vars() );
	}

	/**
	 * Abschnitt Belege.
	 *
	 * @param object   $reise       Reise.
	 * @param bool     $bearbeitbar Bearbeitung erlaubt.
	 * @param object[] $belege      Belege der Reise.
	 */
	private function abschnitt_belege( object $reise, bool $bearbeitbar, array $belege ): void {
		$this->vorlage( 'reisen-seite/abschnitt-belege', get_defined_vars() );
	}

	/**
	 * Summe der Beträge einer Positionsliste (für den Kopf der Abschnitts-Karte).
	 *
	 * @param object[] $positionen Positionen mit Feld betrag.
	 * @return float
	 */
	private function betraege( array $positionen ): float {
		return (float) array_sum( array_map( static fn( object $position ): float => (float) $position->betrag, $positionen ) );
	}

	/**
	 * Eigene Seite zum Bearbeiten einer Position.
	 *
	 * @param string $typ    Positionstyp.
	 * @param object $reise  Reise.
	 * @param int    $pos_id Positions-ID.
	 */
	private function position_seite( string $typ, object $reise, int $pos_id ): void {
		$position = $this->reisen->position_holen( $typ, $pos_id );
		if ( null === $position || (int) $position->reise_id !== (int) $reise->id ) {
			$this->hinweis( 'error', __( 'Die Position wurde nicht gefunden.', 'hbaes-reisekostenabrechnung' ) );
			$this->zurueck_link(
				$this->seiten_url(
					array(
						'aktion' => 'ansehen',
						'reise'  => $reise->id,
					)
				)
			);
			return;
		}

		/* translators: %s: Positionstyp. */
		echo '<h1>' . esc_html( $this->anzeige->ueberschrift( sprintf( __( '%s bearbeiten', 'hbaes-reisekostenabrechnung' ), $this->reisen->positionsname( $typ ) ), Berechtigungen::mandant_von( $reise ) ) ) . '</h1>';
		echo '<p>' . esc_html( $reise->zweck . ' · ' . $this->zeitraum( $reise ) ) . '</p>';

		$this->positions_formular( $typ, $reise, $position, $this->belege->fuer_reise( (int) $reise->id ) );
		$this->zurueck_link(
			$this->seiten_url(
				array(
					'aktion' => 'ansehen',
					'reise'  => $reise->id,
				)
			) . '#rk-' . $typ
		);
	}

	/**
	 * Formular für eine Fahrt-, Übernachtungs- oder Spesenposition (neu oder bearbeiten).
	 *
	 * @param string      $typ      Positionstyp.
	 * @param object      $reise    Reise.
	 * @param object|null $position Bestehende Position oder null.
	 * @param object[]    $belege   Belege der Reise.
	 */
	private function positions_formular( string $typ, object $reise, ?object $position, array $belege ): void {
		$von   = substr( $reise->beginn, 0, 10 );
		$bis   = substr( $reise->ende, 0, 10 );
		$werte = (array) ( $position ?? array() );

		// Nach einem Fehler die eingegebenen Werte wieder anzeigen – nur im betroffenen Formular.
		if ( ! empty( $this->alte_eingabe ) && ( $this->alte_eingabe['_typ'] ?? '' ) === $typ && (int) ( $this->alte_eingabe['_pos'] ?? 0 ) === (int) ( $position->id ?? 0 ) ) {
			$werte = $this->alte_eingabe;
		}

		// Neue Position: Reisebeginn vorschlagen. Bestehende Spesen ohne Datum (vor Schema 12) bleiben leer,
		// damit das Datum bewusst gewählt wird.
		$datum = array_key_exists( 'datum', $werte ) ? (string) $werte['datum'] : $von;

		// Sätze und Spesenarten des Mandanten der Reise.
		$mandant = Berechtigungen::mandant_von( $reise );

		// Spesen dürfen je nach Einstellung auch außerhalb des Reisezeitraums liegen.
		$im_zeitraum = 'spesen' !== $typ || $this->saetze->spesen_nur_im_reisezeitraum( $mandant );

		// Spesenart: vordefinierte Art (Menge × Einzelpreis) oder „Sonstige“ (Freitext und Betrag).
		$spesenarten = $this->spesenarten->alle( $mandant );
		$wahl        = Spesenarten::SONSTIGE;
		if ( isset( $werte['spesenart_wahl'] ) && '' !== (string) $werte['spesenart_wahl'] ) {
			$wahl = (string) $werte['spesenart_wahl'];
		} elseif ( null !== ( $werte['einzelpreis'] ?? null ) && null !== $this->spesenarten->finden( (string) ( $werte['spesenart'] ?? '' ), $mandant ) ) {
			$wahl = $this->spesenarten->finden( (string) $werte['spesenart'], $mandant )['name'];
		}
		$freitext = Spesenarten::SONSTIGE === $wahl ? (string) ( $werte['spesenart'] ?? '' ) : '';

		$feld_id = static fn( string $name ): string => 'rk-' . $typ . '-' . $name . ( $position ? '-' . $position->id : '' );
		$saetze  = $this->saetze->alle( $mandant );

		if ( null === $position ) {
			$titel = array(
				'fahrtkosten'     => __( 'Fahrt hinzufügen', 'hbaes-reisekostenabrechnung' ),
				'uebernachtungen' => __( 'Übernachtung hinzufügen', 'hbaes-reisekostenabrechnung' ),
				'spesen'          => __( 'Spesen hinzufügen', 'hbaes-reisekostenabrechnung' ),
			);
			echo '<h3>' . esc_html( $titel[ $typ ] ?? '' ) . '</h3>';
		}

		$this->vorlage( 'reisen-seite/positions-formular', get_defined_vars() );
	}

	/**
	 * Lädt eine Reise für die Anzeige und prüft das Leserecht (mit Hinweis bei Fehler).
	 *
	 * @param int $reise_id Reise-ID.
	 * @return object|null
	 */
	private function reise_fuer_anzeige( int $reise_id ): ?object {
		$reise = $this->reisen->holen( $reise_id );
		$uid   = get_current_user_id();

		if ( null === $reise ) {
			$this->hinweis( 'error', __( 'Die Reise wurde nicht gefunden.', 'hbaes-reisekostenabrechnung' ) );
			$this->zurueck_link( $this->seiten_url() );
			return null;
		}

		if ( ! $this->rechte->darf_ansehen( $reise, $uid ) || ! $this->im_block_sichtbar( $reise, $uid ) ) {
			$this->fehler->zugriff_verweigert( 'Reise ansehen', $reise_id, $uid );
			$this->hinweis( 'error', __( 'Du hast keine Berechtigung, diese Reise anzusehen.', 'hbaes-reisekostenabrechnung' ) );
			$this->zurueck_link( $this->seiten_url() );
			return null;
		}

		return $reise;
	}

	/**
	 * Zusätzliche Leseregel im Frontend (im Backend immer true). Die Blöcke „Erfassung“ und „Meine Reisen“ zeigen nur
	 * eigene Reisen. Die Listen-Blöcke zeigen nur, was auch in ihrer Liste stehen kann: Reisen des Block-Mandanten, nicht
	 * archiviert, mit dem Recht des Blocks (darf_block()) im Mandanten. „Genehmigung“ und „Abrechnung“ zusätzlich nur mit
	 * einem Status aus LISTEN_STATUS und eigene nur mit CAP_VIER_AUGEN_AUFHEBEN; „Übersicht“ wie die Übersicht im Backend
	 * (darf_ansehen() bzw. sichtbarkeit_sql(), eigene Reisen eingeschlossen).
	 *
	 * @param object $reise Reise.
	 * @param int    $uid   Benutzer.
	 * @return bool
	 */
	private function im_block_sichtbar( object $reise, int $uid ): bool {
		if ( null === $this->frontend ) {
			return true;
		}
		if ( '' === $this->frontend_liste ) {
			return (int) $reise->benutzer_id === $uid;
		}

		// Das Archiv zeigt nur archivierte Reisen, alle anderen Listen-Blöcke nur nicht archivierte.
		$mandant = Berechtigungen::mandant_von( $reise );
		if ( $mandant !== $this->mandant() || ( self::START_ARCHIV === $this->frontend_liste ) !== Status::ist_archiviert( $reise ) || ! $this->darf_block( $this->frontend_liste, $uid, $mandant ) ) {
			return false;
		}
		if ( in_array( $this->frontend_liste, self::UEBERSICHT_BLOECKE, true ) ) {
			return true;
		}

		return in_array( $reise->status, self::LISTEN_STATUS[ $this->frontend_liste ], true )
			&& (int) $reise->benutzer_id !== $this->rechte->listen_ausschluss( $uid, $mandant );
	}

	/**
	 * Darf der Benutzer einen Block mit dieser Startansicht im Mandanten nutzen? Erfassung/Meine Reisen: erfassen,
	 * Genehmigung/Abrechnung: das Recht aus LISTEN_BLOECKE, Übersicht/Archiv: genehmigen, erstatten oder verwalten.
	 *
	 * @param string $start   Startansicht des Blocks.
	 * @param int    $uid     Benutzer.
	 * @param int    $mandant Mandant des Blocks.
	 * @return bool
	 */
	public function darf_block( string $start, int $uid, int $mandant ): bool {
		if ( in_array( $start, self::UEBERSICHT_BLOECKE, true ) ) {
			return $this->rechte->darf_uebersicht( $uid, $mandant );
		}

		return $this->rechte->kann( $uid, self::LISTEN_BLOECKE[ $start ] ?? Rollen::CAP_ERFASSEN, $mandant );
	}

	/**
	 * Button für einen Statuswechsel.
	 *
	 * @param int    $reise_id  Reise-ID.
	 * @param string $neu       Ziel-Status.
	 * @param string $text      Beschriftung.
	 * @param bool   $primaer   Primärer Button.
	 * @param string $rueckfrage Bestätigungstext.
	 */
	private function status_button( int $reise_id, string $neu, string $text, bool $primaer, string $rueckfrage ): void {
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="hbaes-rk-inline-form" onsubmit="return confirm(<?php echo esc_attr( (string) wp_json_encode( $rueckfrage ) ); ?>);">
			<input type="hidden" name="action" value="hbaes_rk_status">
			<input type="hidden" name="reise_id" value="<?php echo esc_attr( (string) $reise_id ); ?>">
			<input type="hidden" name="neu" value="<?php echo esc_attr( $neu ); ?>">
			<?php wp_nonce_field( 'hbaes_rk_status_' . $reise_id ); ?>
			<?php $this->ziel_feld(); ?>
			<button type="submit" class="button <?php echo $primaer ? 'button-primary' : ''; ?>"><?php echo esc_html( $text ); ?></button>
		</form>
		<?php
	}

	/**
	 * Lösch-Button mit Rückfrage.
	 *
	 * @param string               $aktion       admin-post-Aktion.
	 * @param string               $nonce_aktion Nonce-Aktion.
	 * @param array<string, mixed> $felder       Versteckte Felder.
	 * @param string               $text         Beschriftung.
	 * @param string               $rueckfrage   Bestätigungstext.
	 */
	private function loesch_button( string $aktion, string $nonce_aktion, array $felder, string $text, string $rueckfrage ): void {
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="hbaes-rk-inline-form" onsubmit="return confirm(<?php echo esc_attr( (string) wp_json_encode( $rueckfrage ) ); ?>);">
			<input type="hidden" name="action" value="<?php echo esc_attr( $aktion ); ?>">
			<?php foreach ( $felder as $name => $wert ) : ?>
				<input type="hidden" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( (string) $wert ); ?>">
			<?php endforeach; ?>
			<?php wp_nonce_field( $nonce_aktion ); ?>
			<?php $this->ziel_feld(); ?>
			<button type="submit" class="button-link button-link-delete"><?php echo esc_html( $text ); ?></button>
		</form>
		<?php
	}

	/**
	 * Bearbeiten/Löschen einer Position.
	 *
	 * @param string $typ      Positionstyp.
	 * @param object $reise    Reise.
	 * @param object $position Position.
	 */
	private function positions_aktionen( string $typ, object $reise, object $position ): void {
		printf(
			'<a href="%s">%s</a> | ',
			esc_url(
				$this->seiten_url(
					array(
						'aktion' => 'position',
						'reise'  => $reise->id,
						'typ'    => $typ,
						'pos'    => $position->id,
					)
				)
			),
			esc_html__( 'Bearbeiten', 'hbaes-reisekostenabrechnung' )
		);
		$this->loesch_button(
			'hbaes_rk_position_loeschen',
			'hbaes_rk_position_loeschen_' . $typ . '_' . $position->id,
			array(
				'reise_id' => $reise->id,
				'typ'      => $typ,
				'pos_id'   => $position->id,
			),
			__( 'Löschen', 'hbaes-reisekostenabrechnung' ),
			__( 'Position löschen?', 'hbaes-reisekostenabrechnung' )
		);
	}

	/**
	 * Verweis auf einen Beleg in einer Positionszeile.
	 *
	 * @param mixed    $beleg_id Beleg-ID oder null.
	 * @param object[] $belege   Belege der Reise.
	 */
	private function beleg_verweis( $beleg_id, array $belege ): void {
		foreach ( $belege as $beleg ) {
			if ( (int) $beleg->id === (int) $beleg_id ) {
				printf( '<a href="%s">%s</a>', esc_url( $this->download_url( (int) $beleg->id ) ), esc_html( $beleg->dateiname_original ) );
				return;
			}
		}
		echo '–';
	}

	/**
	 * Download-URL eines Belegs (mit Nonce).
	 *
	 * @param int $beleg_id Beleg-ID.
	 * @return string
	 */
	private function download_url( int $beleg_id ): string {
		return wp_nonce_url( admin_url( 'admin-post.php?action=hbaes_rk_beleg_herunterladen&beleg=' . $beleg_id ), 'hbaes_rk_beleg_' . $beleg_id );
	}

	/**
	 * Mandant der Ansicht: im Backend der aktive, im Block der des Blocks (Vorgabe im Kontext).
	 *
	 * @return int
	 */
	public function mandant(): int {
		return $this->kontext->aktiv( get_current_user_id() );
	}

	/**
	 * Bricht ab, wenn der Benutzer keine Reisekosten erfassen darf.
	 */
	private function darf_erfassen_oder_sterben(): void {
		$this->darf_oder_sterben( Rollen::CAP_ERFASSEN );
	}

	/**
	 * Wert eines Seitenparameters (im Frontend mit Präfix rk_, siehe FRONTEND_PARAMETER).
	 *
	 * @param string $name Backend-Name (Schlüssel aus FRONTEND_PARAMETER).
	 * @return string
	 */
	private function anfrage( string $name ): string {
		$schluessel = null !== $this->frontend ? ( self::FRONTEND_PARAMETER[ $name ] ?? $name ) : $name;

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nur Anzeige, keine Änderung.
		return isset( $_GET[ $schluessel ] ) && is_scalar( $_GET[ $schluessel ] ) ? sanitize_text_field( wp_unslash( (string) $_GET[ $schluessel ] ) ) : '';
	}

	/**
	 * URL einer Ansicht: im Backend die Hauptseite, im Frontend die Seite des Blocks.
	 *
	 * @param array<string, mixed> $parameter Backend-Parameter (Schlüssel aus FRONTEND_PARAMETER).
	 * @return string
	 */
	public function seiten_url( array $parameter = array() ): string {
		return null !== $this->frontend ? self::frontend_url( $this->frontend, $parameter ) : self::url( $parameter );
	}

	/**
	 * URL für „Neue Reise“.
	 *
	 * @return string
	 */
	public function neu_url(): string {
		return null !== $this->frontend
			? self::frontend_url( $this->frontend, array( 'aktion' => 'neu' ) )
			: admin_url( 'admin.php?page=' . self::SLUG_NEU );
	}

	/**
	 * Gibt im Frontend das versteckte Feld mit der Rücksprungadresse aus (im Backend nichts).
	 */
	public function ziel_feld(): void {
		if ( null !== $this->frontend ) {
			printf( '<input type="hidden" name="%s" value="%s">', esc_attr( self::ZIEL_FELD ), esc_url( $this->frontend ) );
		}
	}

	/**
	 * Absende-Button (wie submit_button(), das es im Frontend nicht gibt).
	 *
	 * @param string $text    Beschriftung.
	 * @param bool   $primaer Primärer Button.
	 */
	public function knopf_absenden( string $text, bool $primaer = true ): void {
		printf(
			'<p class="submit"><button type="submit" class="button%s">%s</button></p>',
			$primaer ? ' button-primary' : '',
			esc_html( $text )
		);
	}

	/**
	 * Frontend-URL aus Backend-Parametern (aktion, reise, typ, pos werden zu rk_aktion …).
	 *
	 * @param string               $basis     Adresse der Seite mit dem Block.
	 * @param array<string, mixed> $parameter Backend-Parameter.
	 * @return string
	 */
	public static function frontend_url( string $basis, array $parameter = array() ): string {
		$frontend = array();
		foreach ( self::FRONTEND_PARAMETER as $name => $schluessel ) {
			if ( isset( $parameter[ $name ] ) && '' !== (string) $parameter[ $name ] ) {
				$frontend[ $schluessel ] = $parameter[ $name ];
			}
		}

		return add_query_arg( $frontend, remove_query_arg( array_values( self::FRONTEND_PARAMETER ), $basis ) );
	}

	/**
	 * Rücksprungadresse aus dem POST-Feld rk_ziel (Formular aus einem Block): nur Seiten dieser Website außerhalb von
	 * wp-admin, ohne Anker, sonst leer. Die Nonce prüft der Aufrufer vor der Weiterleitung.
	 *
	 * @return string
	 */
	public static function ziel_aus_anfrage(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce prüft der Handler vor der Weiterleitung.
		$ziel = isset( $_POST[ self::ZIEL_FELD ] ) && is_scalar( $_POST[ self::ZIEL_FELD ] ) ? esc_url_raw( wp_unslash( (string) $_POST[ self::ZIEL_FELD ] ) ) : '';
		if ( '' === $ziel ) {
			return '';
		}

		$ziel = (string) wp_validate_redirect( $ziel, '' );
		$host = wp_parse_url( home_url(), PHP_URL_HOST );
		if ( '' === $ziel || wp_parse_url( $ziel, PHP_URL_HOST ) !== $host || str_starts_with( $ziel, admin_url() ) ) {
			return '';
		}

		return strtok( $ziel, '#' );
	}

	/**
	 * Übersetzt das Ziel einer Weiterleitung im Backend in die Frontend-Seite (für ReisenAktionen nach einem POST aus
	 * einem Block). Die Hauptseite mit Parametern wird zur entsprechenden Ansicht, „Neue Reise“ zum Formular, alle
	 * anderen Ziele zur Startansicht des Blocks. Der Anker bleibt erhalten.
	 *
	 * @param string $backend Ziel im Backend.
	 * @param string $basis   Adresse der Seite mit dem Block.
	 * @return string
	 */
	public static function frontend_ziel( string $backend, string $basis ): string {
		$anker = (string) wp_parse_url( $backend, PHP_URL_FRAGMENT );
		parse_str( (string) wp_parse_url( $backend, PHP_URL_QUERY ), $abfrage );

		$seite     = (string) ( $abfrage['page'] ?? '' );
		$parameter = array();
		if ( self::SLUG === $seite ) {
			$parameter = array_intersect_key( $abfrage, self::FRONTEND_PARAMETER );
		} elseif ( self::SLUG_NEU === $seite ) {
			$parameter = array( 'aktion' => 'neu' );
		}

		return self::frontend_url( $basis, $parameter ) . ( '' !== $anker ? '#' . $anker : '' );
	}

	/**
	 * URL zur Hauptseite mit Parametern.
	 *
	 * @param array<string, mixed> $parameter Query-Parameter.
	 * @return string
	 */
	public static function url( array $parameter = array() ): string {
		// Ohne Aktion: „Meine Reisen“ (die Hauptseite ohne Parameter ist das Dashboard).
		$seite = empty( $parameter['aktion'] ) ? self::SLUG_MEINE : self::SLUG;

		return add_query_arg( array_merge( array( 'page' => $seite ), $parameter ), admin_url( 'admin.php' ) );
	}
}
