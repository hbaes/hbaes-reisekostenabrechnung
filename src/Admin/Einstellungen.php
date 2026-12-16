<?php
/**
 * Settings-API-Seite für die Grundeinstellungen der Reisekostenabrechnung.
 *
 * @package HbaesReisekosten
 */

namespace Hbaes\Reisekosten\Admin;

use Hbaes\Reisekosten\Mandanten\Anzeige;
use Hbaes\Reisekosten\Infrastruktur\Pfade;
use Hbaes\Reisekosten\Installation\Speicherort;
use Hbaes\Reisekosten\Mandanten\MandantRepository;
use Hbaes\Reisekosten\Rechte\Rollen;
use Hbaes\Reisekosten\Reisen\Saetze;
use Hbaes\Reisekosten\Reisen\Spesenarten;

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
	 * @param Spesenarten $spesenarten Vordefinierte Spesenarten.
	 * @param Anzeige     $anzeige     Aktiver Mandant (dessen Einstellungen bearbeitet werden).
	 * @param MandantRepository $mandanten Name des Mandanten (Speicherorte).
	 */
	public function __construct(
		private readonly Pfade $pfade,
		private readonly Saetze $saetze,
		private readonly Speicherort $speicherort,
		private readonly Spesenarten $spesenarten,
		private readonly Anzeige $anzeige,
		private readonly MandantRepository $mandanten,
	) {}

	/**
	 * Mandant, dessen Einstellungen die Seite bearbeitet: der aktive Mandant des Benutzers.
	 *
	 * @return int
	 */
	public function mandant(): int {
		return $this->anzeige->aktiv();
	}

	/**
	 * Name der Sätze-Option des Mandanten.
	 *
	 * @return string
	 */
	private function saetze_option(): string {
		return Saetze::option( $this->mandant() );
	}

	/**
	 * Name der Spesenarten-Option des Mandanten.
	 *
	 * @return string
	 */
	private function spesen_option(): string {
		return Spesenarten::option( $this->mandant() );
	}

	/**
	 * Leere Zeilen für neue Spesenarten unter der Liste.
	 */
	private const LEERE_ZEILEN = 3;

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
			'mandant'            => __( 'Anzeige', 'hbaes-reisekostenabrechnung' ),
			'kostenarten'        => __( 'Abgerechnete Kostenarten', 'hbaes-reisekostenabrechnung' ),
			'verpflegung'        => __( 'Verpflegungspauschalen (Inland)', 'hbaes-reisekostenabrechnung' ),
			'kuerzung'           => __( 'Kürzung bei gestellten Mahlzeiten', 'hbaes-reisekostenabrechnung' ),
			'kilometer'          => __( 'Kilometersätze (Privatfahrzeug)', 'hbaes-reisekostenabrechnung' ),
			'spesen'             => __( 'Spesen', 'hbaes-reisekostenabrechnung' ),
			'benachrichtigungen' => __( 'E-Mail-Benachrichtigungen', 'hbaes-reisekostenabrechnung' ),
		);
	}

	/**
	 * Themen (Reiter) der Seite mit Beschreibung und ihren Abschnitten. Der Reiter „System“ steht außerhalb des
	 * Formulars (nur Anzeige).
	 *
	 * @return array<string, array{titel: string, text: string, abschnitte: string[]}>
	 */
	private function themen(): array {
		return array(
			'allgemein'          => array(
				'titel'      => __( 'Allgemein', 'hbaes-reisekostenabrechnung' ),
				'text'       => __( 'Welche Kostenarten im Mandanten abgerechnet werden und wie die Seiten beschriftet sind.', 'hbaes-reisekostenabrechnung' ),
				'abschnitte' => array( 'kostenarten', 'mandant' ),
			),
			'saetze'             => array(
				'titel'      => __( 'Pauschalen & Sätze', 'hbaes-reisekostenabrechnung' ),
				'text'       => __( 'Die Sätze gelten für neu erfasste Positionen. Bereits gespeicherte Positionen behalten ihre Werte.', 'hbaes-reisekostenabrechnung' ),
				'abschnitte' => array( 'verpflegung', 'kuerzung', 'kilometer' ),
			),
			'spesen'             => array(
				'titel'      => __( 'Spesen', 'hbaes-reisekostenabrechnung' ),
				'text'       => __( 'Datumsregel und vordefinierte Spesenarten mit Einzelpreis.', 'hbaes-reisekostenabrechnung' ),
				'abschnitte' => array( 'spesen' ),
			),
			'benachrichtigungen' => array(
				'titel'      => __( 'E-Mail', 'hbaes-reisekostenabrechnung' ),
				'text'       => __( 'Wer bei einem Statuswechsel per E-Mail informiert wird.', 'hbaes-reisekostenabrechnung' ),
				'abschnitte' => array( 'benachrichtigungen' ),
			),
		);
	}

	/**
	 * Felddefinitionen. Schlüssel entsprechen denen aus Saetze::standard(). Ohne „typ“ ist es ein Zahlenfeld,
	 * „schalter“ ist eine Checkbox (gespeichert als 1 bzw. 0). „kuerzung“ (Schlüssel kuerzung_<mahlzeit>_pct) zeigt die
	 * Wahl zwischen Prozent (…_pct) und festem Betrag (…_eur) samt Umschaltung (…_in_euro).
	 *
	 * @return array<string, array{label: string, abschnitt: string, einheit: string, max: float|null, hinweis: string, typ?: string}>
	 */
	private function felder(): array {
		return array(
			'verpflegung_abrechnen'       => array(
				'label'     => __( 'Verpflegungsmehraufwand', 'hbaes-reisekostenabrechnung' ),
				'abschnitt' => 'kostenarten',
				'einheit'   => __( 'Verpflegungsmehraufwand abrechnen', 'hbaes-reisekostenabrechnung' ),
				'max'       => null,
				'hinweis'   => __( 'Ausgeschaltet werden keine Verpflegungstage mehr erzeugt, und Entwürfe verlieren ihre Verpflegungstage. Eingereichte und abgeschlossene Reisen bleiben unverändert.', 'hbaes-reisekostenabrechnung' ),
				'typ'       => 'schalter',
			),
			'uebernachtungen_abrechnen'   => array(
				'label'     => __( 'Übernachtungskosten', 'hbaes-reisekostenabrechnung' ),
				'abschnitt' => 'kostenarten',
				'einheit'   => __( 'Übernachtungskosten abrechnen', 'hbaes-reisekostenabrechnung' ),
				'max'       => null,
				'hinweis'   => __( 'Ausgeschaltet lassen sich keine Übernachtungen mehr erfassen, und die Übernachtungen in Entwürfen werden gelöscht (Papierkorb). Eingereichte und abgeschlossene Reisen bleiben unverändert.', 'hbaes-reisekostenabrechnung' ),
				'typ'       => 'schalter',
			),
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
				'hinweis'   => '',
				'typ'       => 'kuerzung',
			),
			'kuerzung_mittagessen_pct'    => array(
				'label'     => __( 'Mittagessen', 'hbaes-reisekostenabrechnung' ),
				'abschnitt' => 'kuerzung',
				'einheit'   => '%',
				'max'       => 100.0,
				'hinweis'   => '',
				'typ'       => 'kuerzung',
			),
			'kuerzung_abendessen_pct'     => array(
				'label'     => __( 'Abendessen', 'hbaes-reisekostenabrechnung' ),
				'abschnitt' => 'kuerzung',
				'einheit'   => '%',
				'max'       => 100.0,
				'hinweis'   => '',
				'typ'       => 'kuerzung',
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
			'mandant_in_ueberschrift'     => array(
				'label'     => __( 'Name in Überschriften', 'hbaes-reisekostenabrechnung' ),
				'abschnitt' => 'mandant',
				'einheit'   => __( 'Mandantenname in den Überschriften anzeigen', 'hbaes-reisekostenabrechnung' ),
				'max'       => null,
				'hinweis'   => __( 'Z. B. „Meine Reisen – Musterverein“. Den Namen ändert der Admin aller Mandanten unter Reisekosten → Mandanten.', 'hbaes-reisekostenabrechnung' ),
				'typ'       => 'schalter',
			),
			'neue_oberflaeche'            => array(
				'label'     => __( 'Neue Oberfläche', 'hbaes-reisekostenabrechnung' ),
				'abschnitt' => 'mandant',
				'einheit'   => __( 'Arbeitsbereich im Backend als neue Oberfläche ohne Neuladen anzeigen', 'hbaes-reisekostenabrechnung' ),
				'max'       => null,
				'hinweis'   => __( 'Dashboard, Meine Reisen, Neue Reise, Detailseite, Arbeitslisten, Übersicht und Archiv. Aus: klassische Seiten. Jeder Benutzer kann über „Klassische Ansicht“ selbst zurückschalten.', 'hbaes-reisekostenabrechnung' ),
				'typ'       => 'schalter',
			),
			'spesen_nur_im_reisezeitraum' => array(
				'label'     => __( 'Datum im Reisezeitraum', 'hbaes-reisekostenabrechnung' ),
				'abschnitt' => 'spesen',
				'einheit'   => __( 'Spesen nur innerhalb des Reisezeitraums akzeptieren', 'hbaes-reisekostenabrechnung' ),
				'max'       => null,
				'hinweis'   => __( 'Ausgeschaltet darf das Spesendatum auch vor Reisebeginn oder nach Reiseende liegen (z. B. vorab bezahltes Startgeld). Bereits erfasste Spesen bleiben unverändert.', 'hbaes-reisekostenabrechnung' ),
				'typ'       => 'schalter',
			),
			'mail_aktiv'                  => array(
				'label'     => __( 'Benachrichtigungen', 'hbaes-reisekostenabrechnung' ),
				'abschnitt' => 'benachrichtigungen',
				'einheit'   => __( 'E-Mail-Benachrichtigungen versenden', 'hbaes-reisekostenabrechnung' ),
				'max'       => null,
				'hinweis'   => __( 'Hauptschalter. Die E-Mails enthalten einen Link direkt zur Reise. Empfänger ohne E-Mail-Adresse werden übersprungen.', 'hbaes-reisekostenabrechnung' ),
				'typ'       => 'schalter',
			),
			'mail_eingereicht'            => array(
				'label'     => __( 'Reise eingereicht', 'hbaes-reisekostenabrechnung' ),
				'abschnitt' => 'benachrichtigungen',
				'einheit'   => __( 'Genehmiger informieren', 'hbaes-reisekostenabrechnung' ),
				'max'       => null,
				'hinweis'   => __( 'An alle Benutzer mit dem Recht „Reisen genehmigen“ (WordPress-Administratoren nur, wenn sie zusätzlich eine Reisekosten-Rolle mit diesem Recht haben).', 'hbaes-reisekostenabrechnung' ),
				'typ'       => 'schalter',
			),
			'mail_genehmigt'              => array(
				'label'     => __( 'Reise genehmigt', 'hbaes-reisekostenabrechnung' ),
				'abschnitt' => 'benachrichtigungen',
				'einheit'   => __( 'Abrechnung informieren', 'hbaes-reisekostenabrechnung' ),
				'max'       => null,
				'hinweis'   => __( 'An alle Benutzer mit dem Recht „Reisen erstatten“.', 'hbaes-reisekostenabrechnung' ),
				'typ'       => 'schalter',
			),
			'mail_entschieden'            => array(
				'label'     => __( 'Reise genehmigt oder abgelehnt', 'hbaes-reisekostenabrechnung' ),
				'abschnitt' => 'benachrichtigungen',
				'einheit'   => __( 'Antragsteller informieren', 'hbaes-reisekostenabrechnung' ),
				'max'       => null,
				'hinweis'   => __( 'Bei einer Ablehnung mit Begründung.', 'hbaes-reisekostenabrechnung' ),
				'typ'       => 'schalter',
			),
			'mail_erstattet'              => array(
				'label'     => __( 'Reise erstattet', 'hbaes-reisekostenabrechnung' ),
				'abschnitt' => 'benachrichtigungen',
				'einheit'   => __( 'Antragsteller informieren', 'hbaes-reisekostenabrechnung' ),
				'max'       => null,
				'hinweis'   => __( 'Mit dem Zahlungsweg.', 'hbaes-reisekostenabrechnung' ),
				'typ'       => 'schalter',
			),
			'mail_pdf_antragsteller'      => array(
				'label'     => __( 'PDF nach der Erstattung', 'hbaes-reisekostenabrechnung' ),
				'abschnitt' => 'benachrichtigungen',
				'einheit'   => __( 'PDF der Abrechnung an den Antragsteller senden', 'hbaes-reisekostenabrechnung' ),
				'max'       => null,
				'hinweis'   => __( 'Hängt das PDF (mit Belegen) an die E-Mail „Reise erstattet“ an. Ist diese ausgeschaltet, geht trotzdem eine E-Mail mit dem PDF raus.', 'hbaes-reisekostenabrechnung' ),
				'typ'       => 'schalter',
			),
			'mail_pdf_abrechner'          => array(
				'label'     => '',
				'abschnitt' => 'benachrichtigungen',
				'einheit'   => __( 'PDF der Abrechnung an den Abrechner senden', 'hbaes-reisekostenabrechnung' ),
				'max'       => null,
				'hinweis'   => __( 'Wer die Reise als erstattet markiert, bekommt das PDF für die Buchhaltung.', 'hbaes-reisekostenabrechnung' ),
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
			$this->saetze_option(),
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'bereinigen' ),
				'default'           => $this->saetze->standard(),
				'show_in_rest'      => false,
			)
		);

		// Zweite Option derselben Gruppe: Liste der vordefinierten Spesenarten.
		register_setting(
			self::GRUPPE,
			$this->spesen_option(),
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'spesenarten_bereinigen' ),
				'default'           => array(),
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

		add_settings_field(
			'spesenarten',
			__( 'Vordefinierte Spesenarten', 'hbaes-reisekostenabrechnung' ),
			array( $this, 'spesenarten_ausgeben' ),
			self::SEITEN_SLUG,
			'hbaes_rk_spesen'
		);
	}

	/**
	 * Tabelle der vordefinierten Spesenarten: bestehende Einträge und einige leere Zeilen für neue. Eine Zeile mit
	 * leerem Namen wird beim Speichern entfernt. „Sonstige“ ist fest eingebaut und steht nur als Hinweis darüber.
	 */
	public function spesenarten_ausgeben(): void {
		$option = $this->spesen_option();
		$arten  = $this->spesenarten->alle( $this->mandant() );
		for ( $i = 0; $i < self::LEERE_ZEILEN; $i++ ) {
			$arten[] = array(
				'name'  => '',
				'preis' => null,
			);
		}

		$this->vorlage( 'einstellungen/spesenarten', get_defined_vars() );
	}

	/**
	 * Bereinigt die Liste der Spesenarten: Name Pflicht (höchstens 100 Zeichen, eindeutig, nicht „Sonstige“), Einzelpreis
	 * größer als 0. Zeilen ohne Namen werden entfernt, fehlerhafte nicht übernommen (mit Meldung). Fehlt die Liste in der
	 * Eingabe (anderes Formular der Gruppe, update_option() ohne Liste), bleibt die bisherige.
	 *
	 * @param mixed $eingabe Rohdaten aus dem Formular: array( 'zeilen' => array( array( 'name' => …, 'preis' => … ) ) )
	 *                       oder eine fertige Liste (z. B. aus einem Backup).
	 * @return array<int, array{name: string, preis: float}>
	 */
	public function spesenarten_bereinigen( $eingabe ): array {
		if ( ! is_array( $eingabe ) ) {
			return $this->spesenarten->alle( $this->mandant() );
		}

		$zeilen = isset( $eingabe['zeilen'] ) && is_array( $eingabe['zeilen'] ) ? $eingabe['zeilen'] : $eingabe;
		$sauber = array();
		$namen  = array( mb_strtolower( Spesenarten::SONSTIGE ) );
		$fehler = array();

		foreach ( $zeilen as $zeile ) {
			if ( ! is_array( $zeile ) ) {
				continue;
			}
			$name  = trim( sanitize_text_field( (string) ( $zeile['name'] ?? '' ) ) );
			$preis = str_replace( ',', '.', trim( sanitize_text_field( (string) ( $zeile['preis'] ?? '' ) ) ) );

			if ( '' === $name ) {
				continue;
			}
			if ( mb_strlen( $name ) > Spesenarten::NAME_LAENGE || in_array( mb_strtolower( $name ), $namen, true ) ) {
				/* translators: %s: Name der Spesenart. */
				$fehler[] = sprintf( __( '„%s“ (Name doppelt, reserviert oder zu lang)', 'hbaes-reisekostenabrechnung' ), $name );
				continue;
			}
			if ( ! is_numeric( $preis ) || round( (float) $preis, 2 ) <= 0 || (float) $preis > 100000 ) {
				/* translators: %s: Name der Spesenart. */
				$fehler[] = sprintf( __( '„%s“ (Einzelpreis muss größer als 0 sein)', 'hbaes-reisekostenabrechnung' ), $name );
				continue;
			}

			$namen[]  = mb_strtolower( $name );
			$sauber[] = array(
				'name'  => $name,
				'preis' => round( (float) $preis, 2 ),
			);
		}

		if ( ! empty( $fehler ) ) {
			add_settings_error(
				$this->spesen_option(),
				'hbaes_rk_spesenarten',
				sprintf(
					/* translators: %s: Liste der Spesenarten. */
					__( 'Diese Spesenarten wurden nicht übernommen: %s', 'hbaes-reisekostenabrechnung' ),
					implode( ', ', $fehler )
				)
			);
		}

		return $sauber;
	}

	/**
	 * Aktuelle Sätze, ergänzt um fehlende Standardwerte.
	 *
	 * @return array<string, float>
	 */
	private function saetze(): array {
		$gespeichert = get_option( $this->saetze_option(), array() );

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
				esc_attr( $this->saetze_option() ),
				esc_attr( $schluessel ),
				checked( (float) $wert > 0, true, false ),
				esc_html( $feld['einheit'] )
			);
		} elseif ( 'kuerzung' === ( $feld['typ'] ?? '' ) ) {
			$this->kuerzung_ausgeben( $args );
		} else {
			$this->zahlenfeld_ausgeben( $args, $feld, (float) $wert );
		}

		if ( '' !== $feld['hinweis'] ) {
			printf( '<p class="description">%s</p>', esc_html( $feld['hinweis'] ) );
		}
	}

	/**
	 * Kürzung einer Mahlzeit: Auswahl zwischen Prozent der 24-Std.-Pauschale und festem Betrag.
	 *
	 * @param array{schluessel: string, label_for: string} $args Feldargumente (Schlüssel kuerzung_<mahlzeit>_pct).
	 */
	private function kuerzung_ausgeben( array $args ): void {
		$basis    = substr( $args['schluessel'], 0, -strlen( '_pct' ) );
		$saetze   = $this->saetze();
		$in_euro  = (float) $saetze[ $basis . '_in_euro' ] > 0;
		$optionen = array(
			'0' => array(
				'feld'    => $basis . '_pct',
				'id'      => $args['label_for'],
				'max'     => ' max="100"',
				'einheit' => __( '% der Pauschale für 24 Stunden', 'hbaes-reisekostenabrechnung' ),
				'aktiv'   => ! $in_euro,
			),
			'1' => array(
				'feld'    => $basis . '_eur',
				'id'      => 'hbaes-rk-' . $basis . '_eur',
				'max'     => '',
				'einheit' => __( '€ (fester Betrag)', 'hbaes-reisekostenabrechnung' ),
				'aktiv'   => $in_euro,
			),
		);

		echo '<fieldset>';
		foreach ( $optionen as $wert => $option ) {
			// Alle Teile werden hier escaped, $option['max'] ist fester Text.
			$zahlenfeld = sprintf(
				'<input type="number" id="%1$s" name="%2$s[%3$s]" value="%4$s" min="0"%5$s step="0.01" class="small-text" aria-label="%6$s"> %7$s',
				esc_attr( $option['id'] ),
				esc_attr( $this->saetze_option() ),
				esc_attr( $option['feld'] ),
				esc_attr( number_format( (float) $saetze[ $option['feld'] ], 2, '.', '' ) ),
				$option['max'],
				esc_attr( $option['einheit'] ),
				esc_html( $option['einheit'] )
			);
			printf(
				'<label style="display:block;margin-bottom:.4em"><input type="radio" name="%1$s[%2$s]" value="%3$s"%4$s> %5$s</label>',
				esc_attr( $this->saetze_option() ),
				esc_attr( $basis . '_in_euro' ),
				esc_attr( (string) $wert ),
				checked( $option['aktiv'], true, false ),
				$zahlenfeld // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Teile oben escaped.
			);
		}
		echo '</fieldset>';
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
			esc_attr( $this->saetze_option() ),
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

			if ( 'kuerzung' === ( $feld['typ'] ?? '' ) ) {
				// Prozent, fester Betrag und die Wahl dazwischen (Optionsfeld, fehlt es, bleibt die bisherige Wahl).
				$basis                         = substr( $schluessel, 0, -strlen( '_pct' ) );
				$sauber[ $basis . '_pct' ]     = $this->zahl_bereinigen( $eingabe, $basis . '_pct', 100.0, $bisher, $fehler, $feld['label'] . ' (%)' );
				$sauber[ $basis . '_eur' ]     = $this->zahl_bereinigen( $eingabe, $basis . '_eur', null, $bisher, $fehler, $feld['label'] . ' (€)' );
				$sauber[ $basis . '_in_euro' ] = isset( $eingabe[ $basis . '_in_euro' ] )
					? ( empty( $eingabe[ $basis . '_in_euro' ] ) ? 0.0 : 1.0 )
					: (float) $bisher[ $basis . '_in_euro' ];
				continue;
			}

			$sauber[ $schluessel ] = $this->zahl_bereinigen( $eingabe, $schluessel, $feld['max'], $bisher, $fehler, $feld['label'] );
		}

		if ( ! empty( $fehler ) ) {
			add_settings_error(
				$this->saetze_option(),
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
	 * Prüft einen Zahlenwert (Komma oder Punkt, mindestens 0, optional Höchstwert). Ungültig: bisheriger Wert und
	 * Feldname in $fehler. Fehlt der Schlüssel (update_option() mit Sätzen einer älteren Version), bleibt der bisherige
	 * Wert ohne Meldung; das Formular sendet immer alle Felder.
	 *
	 * @param array<string, mixed> $eingabe    Rohdaten aus dem Formular.
	 * @param string               $schluessel Schlüssel in der Option.
	 * @param float|null           $max        Höchstwert oder null.
	 * @param array<string, float> $bisher     Bisherige Sätze.
	 * @param string[]             $fehler     Liste der ungültigen Felder (wird ergänzt).
	 * @param string               $label      Feldname für die Meldung.
	 * @return float
	 */
	private function zahl_bereinigen( array $eingabe, string $schluessel, ?float $max, array $bisher, array &$fehler, string $label ): float {
		if ( ! isset( $eingabe[ $schluessel ] ) ) {
			return (float) $bisher[ $schluessel ];
		}

		$roh = str_replace( ',', '.', trim( sanitize_text_field( wp_unslash( (string) $eingabe[ $schluessel ] ) ) ) );

		if ( is_numeric( $roh ) && (float) $roh >= 0 && ( null === $max || (float) $roh <= $max ) ) {
			return round( (float) $roh, 2 );
		}

		$fehler[] = $label;

		return (float) $bisher[ $schluessel ];
	}

	/**
	 * Rendert die Einstellungsseite.
	 */
	public function seite_ausgeben(): void {
		if ( ! current_user_can( Rollen::CAP_VERWALTEN ) ) {
			wp_die( esc_html__( 'Keine Berechtigung.', 'hbaes-reisekostenabrechnung' ) );
		}

		$titel     = $this->anzeige->ueberschrift( get_admin_page_title(), $this->mandant() );
		$name      = $this->anzeige->name( $this->mandant() );
		$themen    = $this->themen();
		$abschnitt = $this->abschnitte();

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

		// Ordner des aktiven Mandanten unterhalb der Grundordner.
		$mandant      = $this->mandant();
		$mandant_name = $this->mandanten->name( $mandant );
		$unterordner  = Pfade::mandanten_ordner( $mandant );
		$im_mandanten = array(
			'belege' => array(
				'titel' => __( 'Belege', 'hbaes-reisekostenabrechnung' ),
				'pfad'  => $pfade['belege'] . $unterordner,
				'text'  => __( 'Belegdateien der Reisen, darunter je Jahr ein Ordner.', 'hbaes-reisekostenabrechnung' ),
			),
			'backup' => array(
				'titel' => __( 'Backups', 'hbaes-reisekostenabrechnung' ),
				'pfad'  => $pfade['backup'] . $unterordner,
				'text'  => __( 'Backups dieses Mandanten (Seite „Mandanten“ und vor dem Deinstallieren), je Backup ein Ordner mit Zeitstempel.', 'hbaes-reisekostenabrechnung' ),
			),
		);

		$this->vorlage( 'einstellungen/speicherorte-ausgeben', get_defined_vars() );
	}
}
