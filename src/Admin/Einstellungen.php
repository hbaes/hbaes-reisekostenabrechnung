<?php
/**
 * Settings-API-Seite für die Grundeinstellungen der Reisekostenabrechnung.
 *
 * @package HbaesReisekosten
 */

namespace Hbaes\Reisekosten\Admin;

use Hbaes\Reisekosten\Infrastruktur\Pfade;
use Hbaes\Reisekosten\Installation\Speicherort;
use Hbaes\Reisekosten\Rechte\Rollen;
use Hbaes\Reisekosten\Reisen\Saetze;

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Settings-API-Seite für die Grundeinstellungen der Reisekostenabrechnung.
 */
final class Einstellungen {

	use Vorlagen;

	/**
	 * Slug der Einstellungsseite.
	 */
	public const SEITEN_SLUG = 'hbaes-reisekosten-einstellungen';

	/**
	 * Settings-API-Gruppe (option_page).
	 */
	public const GRUPPE = 'hbaes_reisekosten_einstellungen';

	/**
	 * Abhängigkeiten kommen über den Container.
	 *
	 * @param Pfade       $pfade       Beleg- und Backup-Ordner.
	 * @param Saetze      $saetze      Pauschalen und km-Sätze.
	 * @param Speicherort $speicherort Umzug der Ordner.
	 */
	public function __construct(
		private readonly Pfade $pfade,
		private readonly Saetze $saetze,
		private readonly Speicherort $speicherort,
	) {}

	/**
	 * Hooks registrieren.
	 */
	public function registrieren(): void {
		add_action( 'admin_init', array( $this, 'einstellungen_registrieren' ) );

		// options.php verlangt sonst manage_options – die Rolle „Reisekosten: Admin“ hat das nicht.
		add_filter(
			'option_page_capability_' . self::GRUPPE,
			static fn(): string => Rollen::CAP_VERWALTEN
		);
	}

	/**
	 * Abschnitte der Seite: Schlüssel => Überschrift.
	 *
	 * @return array<string, string>
	 */
	private function abschnitte(): array {
		return array(
			'verpflegung' => __( 'Verpflegungspauschalen (Inland)', 'hbaes-reisekostenabrechnung' ),
			'kuerzung'    => __( 'Kürzung bei gestellten Mahlzeiten', 'hbaes-reisekostenabrechnung' ),
			'kilometer'   => __( 'Kilometersätze (Privatfahrzeug)', 'hbaes-reisekostenabrechnung' ),
			'spesen'      => __( 'Spesen', 'hbaes-reisekostenabrechnung' ),
		);
	}

	/**
	 * Felddefinitionen. Schlüssel entsprechen denen aus Saetze::standard(). Ohne „typ“ ist es ein Zahlenfeld,
	 * „schalter“ ist eine Checkbox (gespeichert als 1 bzw. 0).
	 *
	 * @return array<string, array{label: string, abschnitt: string, einheit: string, max: float|null, hinweis: string, typ?: string}>
	 */
	private function felder(): array {
		$prozent_hinweis = __( 'Prozent der Pauschale für 24 Stunden.', 'hbaes-reisekostenabrechnung' );

		return array(
			'verpflegung_ab_8h'           => array(
				'label'     => __( 'Mehr als 8 Stunden / An- und Abreisetag', 'hbaes-reisekostenabrechnung' ),
				'abschnitt' => 'verpflegung',
				'einheit'   => '€',
				'max'       => null,
				'hinweis'   => '',
			),
			'verpflegung_24h'             => array(
				'label'     => __( 'Volle 24 Stunden', 'hbaes-reisekostenabrechnung' ),
				'abschnitt' => 'verpflegung',
				'einheit'   => '€',
				'max'       => null,
				'hinweis'   => '',
			),
			'kuerzung_fruehstueck_pct'    => array(
				'label'     => __( 'Frühstück', 'hbaes-reisekostenabrechnung' ),
				'abschnitt' => 'kuerzung',
				'einheit'   => '%',
				'max'       => 100.0,
				'hinweis'   => $prozent_hinweis,
			),
			'kuerzung_mittagessen_pct'    => array(
				'label'     => __( 'Mittagessen', 'hbaes-reisekostenabrechnung' ),
				'abschnitt' => 'kuerzung',
				'einheit'   => '%',
				'max'       => 100.0,
				'hinweis'   => $prozent_hinweis,
			),
			'kuerzung_abendessen_pct'     => array(
				'label'     => __( 'Abendessen', 'hbaes-reisekostenabrechnung' ),
				'abschnitt' => 'kuerzung',
				'einheit'   => '%',
				'max'       => 100.0,
				'hinweis'   => $prozent_hinweis,
			),
			'km_pkw'                      => array(
				'label'     => __( 'Pkw', 'hbaes-reisekostenabrechnung' ),
				'abschnitt' => 'kilometer',
				'einheit'   => '€/km',
				'max'       => null,
				'hinweis'   => '',
			),
			'km_motorrad'                 => array(
				'label'     => __( 'Motorrad / Motorroller', 'hbaes-reisekostenabrechnung' ),
				'abschnitt' => 'kilometer',
				'einheit'   => '€/km',
				'max'       => null,
				'hinweis'   => '',
			),
			'spesen_nur_im_reisezeitraum' => array(
				'label'     => __( 'Datum im Reisezeitraum', 'hbaes-reisekostenabrechnung' ),
				'abschnitt' => 'spesen',
				'einheit'   => __( 'Spesen nur innerhalb des Reisezeitraums akzeptieren', 'hbaes-reisekostenabrechnung' ),
				'max'       => null,
				'hinweis'   => __( 'Ausgeschaltet darf das Spesendatum auch vor Reisebeginn oder nach Reiseende liegen (z. B. vorab bezahltes Startgeld). Bereits erfasste Spesen bleiben unverändert.', 'hbaes-reisekostenabrechnung' ),
				'typ'       => 'schalter',
			),
		);
	}

	/**
	 * Option, Abschnitte und Felder bei der Settings API anmelden.
	 */
	public function einstellungen_registrieren(): void {
		register_setting(
			self::GRUPPE,
			Saetze::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'bereinigen' ),
				'default'           => $this->saetze->standard(),
				'show_in_rest'      => false,
			)
		);

		foreach ( $this->abschnitte() as $schluessel => $titel ) {
			add_settings_section( 'hbaes_rk_' . $schluessel, $titel, '__return_null', self::SEITEN_SLUG );
		}

		foreach ( $this->felder() as $schluessel => $feld ) {
			add_settings_field(
				$schluessel,
				$feld['label'],
				array( $this, 'feld_ausgeben' ),
				self::SEITEN_SLUG,
				'hbaes_rk_' . $feld['abschnitt'],
				array(
					'schluessel' => $schluessel,
					'label_for'  => 'hbaes-rk-' . $schluessel,
				)
			);
		}
	}

	/**
	 * Aktuelle Sätze, ergänzt um fehlende Standardwerte.
	 *
	 * @return array<string, float>
	 */
	private function saetze(): array {
		$gespeichert = get_option( Saetze::OPTION, array() );

		return array_merge(
			$this->saetze->standard(),
			is_array( $gespeichert ) ? $gespeichert : array()
		);
	}

	/**
	 * Gibt ein Zahlenfeld oder einen Schalter aus.
	 *
	 * @param array{schluessel: string, label_for: string} $args Feldargumente.
	 */
	public function feld_ausgeben( array $args ): void {
		$schluessel = $args['schluessel'];
		$feld       = $this->felder()[ $schluessel ];
		$wert       = $this->saetze()[ $schluessel ];

		if ( 'schalter' === ( $feld['typ'] ?? '' ) ) {
			printf(
				'<input type="hidden" name="%2$s[%3$s]" value="0"><label><input type="checkbox" id="%1$s" name="%2$s[%3$s]" value="1"%4$s> %5$s</label>',
				esc_attr( $args['label_for'] ),
				esc_attr( Saetze::OPTION ),
				esc_attr( $schluessel ),
				checked( (float) $wert > 0, true, false ),
				esc_html( $feld['einheit'] )
			);
		} else {
			$this->zahlenfeld_ausgeben( $args, $feld, (float) $wert );
		}

		if ( '' !== $feld['hinweis'] ) {
			printf( '<p class="description">%s</p>', esc_html( $feld['hinweis'] ) );
		}
	}

	/**
	 * Gibt ein Zahlenfeld aus.
	 *
	 * @param array{schluessel: string, label_for: string} $args Feldargumente.
	 * @param array<string, mixed>                         $feld Felddefinition.
	 * @param float                                        $wert Aktueller Wert.
	 */
	private function zahlenfeld_ausgeben( array $args, array $feld, float $wert ): void {
		$schluessel = $args['schluessel'];

		printf(
			'<input type="number" id="%1$s" name="%2$s[%3$s]" value="%4$s" min="0"%5$s step="0.01" class="small-text"> %6$s',
			esc_attr( $args['label_for'] ),
			esc_attr( Saetze::OPTION ),
			esc_attr( $schluessel ),
			esc_attr( number_format( (float) $wert, 2, '.', '' ) ),
			null !== $feld['max'] ? ' max="' . esc_attr( (string) $feld['max'] ) . '"' : '',
			esc_html( $feld['einheit'] )
		);
	}

	/**
	 * Bereinigt die Eingaben. Ungültige oder fehlende Werte behalten den bisherigen Wert.
	 *
	 * @param mixed $eingabe Rohdaten aus dem Formular.
	 * @return array<string, float>
	 */
	public function bereinigen( $eingabe ): array {
		$bisher  = $this->saetze();
		$eingabe = is_array( $eingabe ) ? $eingabe : array();
		$sauber  = array();
		$fehler  = array();

		foreach ( $this->felder() as $schluessel => $feld ) {
			if ( 'schalter' === ( $feld['typ'] ?? '' ) ) {
				// Das Formular sendet per verstecktem Feld immer 0 oder 1. Fehlt der Schlüssel (z. B. update_option() mit
				// Sätzen aus einer älteren Version oder einem Backup), bleibt der bisherige Wert.
				$sauber[ $schluessel ] = isset( $eingabe[ $schluessel ] )
					? ( empty( $eingabe[ $schluessel ] ) ? 0.0 : 1.0 )
					: (float) $bisher[ $schluessel ];
				continue;
			}

			$roh = isset( $eingabe[ $schluessel ] )
				? str_replace( ',', '.', trim( sanitize_text_field( wp_unslash( (string) $eingabe[ $schluessel ] ) ) ) )
				: '';

			$gueltig = is_numeric( $roh )
				&& (float) $roh >= 0
				&& ( null === $feld['max'] || (float) $roh <= $feld['max'] );

			if ( $gueltig ) {
				$sauber[ $schluessel ] = round( (float) $roh, 2 );
			} else {
				$sauber[ $schluessel ] = (float) $bisher[ $schluessel ];
				$fehler[]              = $feld['label'];
			}
		}

		if ( ! empty( $fehler ) ) {
			add_settings_error(
				Saetze::OPTION,
				'hbaes_rk_ungueltig',
				sprintf(
					/* translators: %s: Liste der Feldnamen. */
					__( 'Ungültige Werte wurden nicht übernommen: %s', 'hbaes-reisekostenabrechnung' ),
					implode( ', ', $fehler )
				)
			);
		}

		return $sauber;
	}

	/**
	 * Rendert die Einstellungsseite.
	 */
	public function seite_ausgeben(): void {
		if ( ! current_user_can( Rollen::CAP_VERWALTEN ) ) {
			wp_die( esc_html__( 'Keine Berechtigung.', 'hbaes-reisekostenabrechnung' ) );
		}

		$this->vorlage( 'einstellungen/seite-ausgeben', get_defined_vars() );
	}

	/**
	 * Zeigt die Speicherorte für Belege und Backups mit Status (nur lesend, Festlegung über wp-config.php).
	 */
	private function speicherorte_ausgeben(): void {
		$orte  = array(
			'belege' => array(
				'titel'     => __( 'Belegordner', 'hbaes-reisekostenabrechnung' ),
				'konstante' => 'HBAES_REISEKOSTEN_BELEGE_DIR',
			),
			'backup' => array(
				'titel'     => __( 'Backup-Ordner', 'hbaes-reisekostenabrechnung' ),
				'konstante' => 'HBAES_REISEKOSTEN_BACKUP_DIR',
			),
		);
		$pfade = $this->speicherort->aktuelle_pfade();

		$this->vorlage( 'einstellungen/speicherorte-ausgeben', get_defined_vars() );
	}
}
