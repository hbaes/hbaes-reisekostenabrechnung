<?php
/**
 * Einstellungsseite (Pauschalen und Kilometersätze).
 *
 * @package HbaesReisekosten
 */

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Settings-API-Seite für die Grundeinstellungen der Reisekostenabrechnung.
 */
final class Hbaes_Reisekosten_Einstellungen {

	/**
	 * Slug der Einstellungsseite.
	 */
	public const SEITEN_SLUG = 'hbaes-reisekosten-einstellungen';

	/**
	 * Settings-API-Gruppe (option_page).
	 */
	public const GRUPPE = 'hbaes_reisekosten_einstellungen';

	/**
	 * Hooks registrieren.
	 */
	public function registrieren(): void {
		add_action( 'admin_init', array( $this, 'einstellungen_registrieren' ) );

		// options.php verlangt sonst manage_options – die Rolle „Reisekosten: Admin“ hat das nicht.
		add_filter(
			'option_page_capability_' . self::GRUPPE,
			static fn(): string => Hbaes_Reisekosten_Rollen::CAP_VERWALTEN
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
		);
	}

	/**
	 * Felddefinitionen. Schlüssel entsprechen denen aus Installer::standard_saetze().
	 *
	 * @return array<string, array{label: string, abschnitt: string, einheit: string, max: float|null, hinweis: string}>
	 */
	private function felder(): array {
		$prozent_hinweis = __( 'Prozent der Pauschale für 24 Stunden.', 'hbaes-reisekostenabrechnung' );

		return array(
			'verpflegung_ab_8h'        => array(
				'label'     => __( 'Mehr als 8 Stunden / An- und Abreisetag', 'hbaes-reisekostenabrechnung' ),
				'abschnitt' => 'verpflegung',
				'einheit'   => '€',
				'max'       => null,
				'hinweis'   => '',
			),
			'verpflegung_24h'          => array(
				'label'     => __( 'Volle 24 Stunden', 'hbaes-reisekostenabrechnung' ),
				'abschnitt' => 'verpflegung',
				'einheit'   => '€',
				'max'       => null,
				'hinweis'   => '',
			),
			'kuerzung_fruehstueck_pct' => array(
				'label'     => __( 'Frühstück', 'hbaes-reisekostenabrechnung' ),
				'abschnitt' => 'kuerzung',
				'einheit'   => '%',
				'max'       => 100.0,
				'hinweis'   => $prozent_hinweis,
			),
			'kuerzung_mittagessen_pct' => array(
				'label'     => __( 'Mittagessen', 'hbaes-reisekostenabrechnung' ),
				'abschnitt' => 'kuerzung',
				'einheit'   => '%',
				'max'       => 100.0,
				'hinweis'   => $prozent_hinweis,
			),
			'kuerzung_abendessen_pct'  => array(
				'label'     => __( 'Abendessen', 'hbaes-reisekostenabrechnung' ),
				'abschnitt' => 'kuerzung',
				'einheit'   => '%',
				'max'       => 100.0,
				'hinweis'   => $prozent_hinweis,
			),
			'km_pkw'                   => array(
				'label'     => __( 'Pkw', 'hbaes-reisekostenabrechnung' ),
				'abschnitt' => 'kilometer',
				'einheit'   => '€/km',
				'max'       => null,
				'hinweis'   => '',
			),
			'km_motorrad'              => array(
				'label'     => __( 'Motorrad / Motorroller', 'hbaes-reisekostenabrechnung' ),
				'abschnitt' => 'kilometer',
				'einheit'   => '€/km',
				'max'       => null,
				'hinweis'   => '',
			),
		);
	}

	/**
	 * Option, Abschnitte und Felder bei der Settings API anmelden.
	 */
	public function einstellungen_registrieren(): void {
		register_setting(
			self::GRUPPE,
			Hbaes_Reisekosten_Installer::OPTION_SAETZE,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'bereinigen' ),
				'default'           => Hbaes_Reisekosten_Installer::standard_saetze(),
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
		$gespeichert = get_option( Hbaes_Reisekosten_Installer::OPTION_SAETZE, array() );

		return array_merge(
			Hbaes_Reisekosten_Installer::standard_saetze(),
			is_array( $gespeichert ) ? $gespeichert : array()
		);
	}

	/**
	 * Gibt ein Zahlenfeld aus.
	 *
	 * @param array{schluessel: string, label_for: string} $args Feldargumente.
	 */
	public function feld_ausgeben( array $args ): void {
		$schluessel = $args['schluessel'];
		$feld       = $this->felder()[ $schluessel ];
		$wert       = $this->saetze()[ $schluessel ];

		printf(
			'<input type="number" id="%1$s" name="%2$s[%3$s]" value="%4$s" min="0"%5$s step="0.01" class="small-text"> %6$s',
			esc_attr( $args['label_for'] ),
			esc_attr( Hbaes_Reisekosten_Installer::OPTION_SAETZE ),
			esc_attr( $schluessel ),
			esc_attr( number_format( (float) $wert, 2, '.', '' ) ),
			null !== $feld['max'] ? ' max="' . esc_attr( (string) $feld['max'] ) . '"' : '',
			esc_html( $feld['einheit'] )
		);

		if ( '' !== $feld['hinweis'] ) {
			printf( '<p class="description">%s</p>', esc_html( $feld['hinweis'] ) );
		}
	}

	/**
	 * Bereinigt die Eingaben. Ungültige Werte behalten den bisherigen Wert.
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
				Hbaes_Reisekosten_Installer::OPTION_SAETZE,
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
		if ( ! current_user_can( Hbaes_Reisekosten_Rollen::CAP_VERWALTEN ) ) {
			wp_die( esc_html__( 'Keine Berechtigung.', 'hbaes-reisekostenabrechnung' ) );
		}
		?>
		<div class="wrap">
			<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>
			<?php settings_errors(); ?>
			<p><?php esc_html_e( 'Die Sätze gelten für neu erfasste Positionen. Bereits gespeicherte Positionen behalten ihre Werte.', 'hbaes-reisekostenabrechnung' ); ?></p>
			<form action="options.php" method="post">
				<?php
				settings_fields( self::GRUPPE );
				do_settings_sections( self::SEITEN_SLUG );
				submit_button();
				?>
			</form>
			<?php $this->speicherorte_ausgeben(); ?>
		</div>
		<?php
	}

	/**
	 * Zeigt die Speicherorte für Belege und Backups mit Status (nur lesend, Festlegung über wp-config.php).
	 */
	private function speicherorte_ausgeben(): void {
		$orte = array(
			'belege' => array(
				'titel'     => __( 'Belegordner', 'hbaes-reisekostenabrechnung' ),
				'konstante' => 'HBAES_REISEKOSTEN_BELEGE_DIR',
			),
			'backup' => array(
				'titel'     => __( 'Backup-Ordner', 'hbaes-reisekostenabrechnung' ),
				'konstante' => 'HBAES_REISEKOSTEN_BACKUP_DIR',
			),
		);
		$pfade = Hbaes_Reisekosten_Speicherort::aktuelle_pfade();
		?>
		<h2><?php esc_html_e( 'Speicherorte', 'hbaes-reisekostenabrechnung' ); ?></h2>
		<p><?php esc_html_e( 'Festgelegt in wp-config.php. Bei einer Änderung werden vorhandene Dateien beim nächsten Aufruf des Backends automatisch verschoben.', 'hbaes-reisekostenabrechnung' ); ?></p>
		<table class="widefat striped" style="max-width:900px">
			<tbody>
			<?php foreach ( $orte as $art => $ort ) : ?>
				<?php
				$pfad        = $pfade[ $art ];
				$im_webroot  = Hbaes_Reisekosten_Speicherort::im_webroot( $pfad );
				$schreibbar  = Hbaes_Reisekosten_Speicherort::beschreibbar( $pfad );
				$aus_konst   = null !== Hbaes_Reisekosten_Installer::pfad_aus_konstante( $ort['konstante'] );
				?>
				<tr>
					<th scope="row" style="width:160px"><?php echo esc_html( $ort['titel'] ); ?></th>
					<td>
						<code><?php echo esc_html( $pfad ); ?></code><br>
						<span style="color:<?php echo $im_webroot ? '#d63638' : '#00a32a'; ?>">
							<?php echo esc_html( $im_webroot ? __( '✗ innerhalb des Webroots', 'hbaes-reisekostenabrechnung' ) : __( '✓ außerhalb des Webroots', 'hbaes-reisekostenabrechnung' ) ); ?>
						</span>
						&middot;
						<span style="color:<?php echo $schreibbar ? '#00a32a' : '#d63638'; ?>">
							<?php echo esc_html( $schreibbar ? __( '✓ beschreibbar', 'hbaes-reisekostenabrechnung' ) : __( '✗ nicht beschreibbar', 'hbaes-reisekostenabrechnung' ) ); ?>
						</span>
						&middot;
						<span class="description">
							<?php
							echo esc_html(
								$aus_konst
									/* translators: %s: Name der Konstante. */
									? sprintf( __( 'aus %s', 'hbaes-reisekostenabrechnung' ), $ort['konstante'] )
									: ( 'belege' === $art ? __( 'Standard (uploads)', 'hbaes-reisekostenabrechnung' ) : __( 'neben dem Belegordner', 'hbaes-reisekostenabrechnung' ) )
							);
							?>
						</span>
					</td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<?php
	}
}
