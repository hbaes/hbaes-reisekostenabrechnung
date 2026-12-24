<?php
/**
 * Gutenberg-Blöcke „Reisekosten: Erfassung“, „Meine Reisen“, „Genehmigung“, „Abrechnung“, „Übersicht“ und „Archiv“
 * (dynamisch, Ausgabe über ReisenSeite).
 *
 * @package HbaesReisekosten
 */

namespace Hbaes\Reisekosten\Frontend;

use Hbaes\Reisekosten\Admin\Admin;
use Hbaes\Reisekosten\Admin\ReisenSeite;
use Hbaes\Reisekosten\Admin\Seitenweise;
use Hbaes\Reisekosten\Mandanten\Kontext;
use Hbaes\Reisekosten\Mandanten\MandantRepository;
use Hbaes\Reisekosten\Rest\RestApi;
use WP_Post;

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registriert die Blöcke und gibt sie mit Rechteprüfung aus.
 *
 * „Erfassung“ und „Meine Reisen“ zeigen dieselbe Frontend-Ansicht der eigenen Reisen (Liste, Neue Reise, Detail,
 * Bearbeiten, Positionen) und unterscheiden sich nur in der Startansicht. „Genehmigung“ bzw. „Abrechnung“ zeigen die
 * Liste „Reisen genehmigen“ bzw. „Reisen erstatten“ und deren Detailseiten, „Übersicht“ die gefilterte Übersicht aller
 * sichtbaren Reisen (Uebersicht) und deren Detailseiten, „Archiv“ Jahresabschluss, Archivjahre und archivierte Reisen. Formulare gehen wie im Backend an admin-post.php (gleiche Nonces, Rechte und
 * Dienste), das Feld rk_ziel führt danach zurück auf die Seite des Blocks.
 */
final class Bloecke {

	/**
	 * Blockname => Startansicht.
	 */
	public const BLOECKE = array(
		'hbaes-reisekosten/erfassung'    => 'neu',
		'hbaes-reisekosten/meine-reisen' => 'liste',
		'hbaes-reisekosten/genehmigung'  => ReisenSeite::START_GENEHMIGEN,
		'hbaes-reisekosten/abrechnung'   => ReisenSeite::START_ERSTATTEN,
		'hbaes-reisekosten/uebersicht'   => ReisenSeite::START_UEBERSICHT,
		'hbaes-reisekosten/archiv'       => ReisenSeite::START_ARCHIV,
		'hbaes-reisekosten/dashboard'    => ReisenSeite::START_DASHBOARD,
	);

	/**
	 * Slug der Block-Kategorie „Reisekosten“ (in jeder block.json als "category").
	 */
	public const KATEGORIE = 'hbaes-reisekosten';

	/**
	 * Abhängigkeiten kommen über den Container.
	 *
	 * @param ReisenSeite       $seite     Ansichten der Reisen (Vorlagen wie im Backend) und Rechte je Block.
	 * @param Kontext           $kontext   Aktiver Mandant (wenn der Block keinen festlegt).
	 * @param MandantRepository $mandanten Mandanten (Auswahl im Editor).
	 */
	public function __construct(
		private readonly ReisenSeite $seite,
		private readonly Kontext $kontext,
		private readonly MandantRepository $mandanten,
	) {}

	/**
	 * Hooks registrieren.
	 */
	public function registrieren(): void {
		add_action( 'init', array( $this, 'bloecke_registrieren' ) );
		add_action( 'template_redirect', array( $this, 'nicht_cachen' ) );
		add_filter( 'block_categories_all', array( $this, 'kategorie_registrieren' ) );
	}

	/**
	 * Eigene Kategorie „Reisekosten“ im Block-Inserter (einmalig, hinten angehängt).
	 *
	 * @param array<int, array<string, mixed>> $kategorien Registrierte Kategorien.
	 * @return array<int, array<string, mixed>>
	 */
	public function kategorie_registrieren( array $kategorien ): array {
		if ( in_array( self::KATEGORIE, array_column( $kategorien, 'slug' ), true ) ) {
			return $kategorien;
		}

		$kategorien[] = array(
			'slug'  => self::KATEGORIE,
			'title' => __( 'Reisekosten', 'hbaes-reisekostenabrechnung' ),
			'icon'  => null,
		);

		return $kategorien;
	}

	/**
	 * Skripte, Stile und Blöcke registrieren.
	 */
	public function bloecke_registrieren(): void {
		wp_register_script(
			'hbaes-rk-bloecke',
			HBAES_REISEKOSTEN_URL . 'blocks/editor.js',
			array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-i18n' ),
			HBAES_REISEKOSTEN_VERSION,
			true
		);
		wp_set_script_translations( 'hbaes-rk-bloecke', 'hbaes-reisekostenabrechnung', HBAES_REISEKOSTEN_DIR . 'languages' );

		// Mandanten für die Auswahl im Editor (nur ID und Name, erst beim Laden des Editors abgefragt).
		add_action(
			'enqueue_block_editor_assets',
			function (): void {
				$liste = array();
				foreach ( $this->mandanten->alle() as $id => $mandant ) {
					$liste[] = array(
						'id'   => (int) $id,
						'name' => (string) $mandant->name,
					);
				}
				wp_add_inline_script( 'hbaes-rk-bloecke', 'window.hbaesRkMandanten = ' . wp_json_encode( $liste ) . ';', 'before' );
			}
		);

		// Dasselbe Skript wie im Backend (Betrag berechnen, Dauer-Vorschau, Spesenarten).
		wp_register_script(
			'hbaes-rk-reisen',
			HBAES_REISEKOSTEN_URL . 'admin/js/reisen.js',
			array(),
			HBAES_REISEKOSTEN_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);

		// Filter über die Listen (gleiche Vorlagen wie im Backend).
		wp_register_script(
			'hbaes-rk-tabellenfilter',
			HBAES_REISEKOSTEN_URL . 'admin/js/tabellenfilter.js',
			array(),
			HBAES_REISEKOSTEN_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
		Seitenweise::texte_einbinden( 'hbaes-rk-tabellenfilter' );

		// Gemeinsames Aussehen wie im Backend, darüber die Anpassung an das Theme.
		wp_register_style( Admin::STIL, HBAES_REISEKOSTEN_URL . 'admin/css/reisekosten.css', array(), HBAES_REISEKOSTEN_VERSION );
		wp_register_style( 'hbaes-rk-frontend', HBAES_REISEKOSTEN_URL . 'blocks/frontend.css', array( Admin::STIL ), HBAES_REISEKOSTEN_VERSION );

		foreach ( self::BLOECKE as $name => $start ) {
			register_block_type(
				HBAES_REISEKOSTEN_DIR . 'blocks/' . substr( $name, strlen( 'hbaes-reisekosten/' ) ),
				array(
					'render_callback' => fn( array $attribute = array() ): string => $this->ausgeben( $start, (int) ( $attribute['mandant'] ?? 0 ) ),
				)
			);
		}
	}

	/**
	 * Ausgabe eines Blocks mit Rechteprüfung.
	 *
	 * @param string $start   Startansicht (liste, neu, genehmigen, erstatten, uebersicht oder archiv).
	 * @param int    $mandant Mandant des Blocks, 0 = aktiver Mandant des Benutzers.
	 * @return string HTML.
	 */
	public function ausgeben( string $start, int $mandant = 0 ): string {
		ob_start();
		echo '<div ' . get_block_wrapper_attributes( array( 'class' => 'hbaes-rk-frontend' ) ) . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- get_block_wrapper_attributes() escaped selbst.

		$texte = match ( $start ) {
			ReisenSeite::START_GENEHMIGEN => array(
				__( 'Bitte melde dich an, um Reisen zu genehmigen.', 'hbaes-reisekostenabrechnung' ),
				__( 'Keine Berechtigung: Du darfst keine Reisen genehmigen.', 'hbaes-reisekostenabrechnung' ),
			),
			ReisenSeite::START_ERSTATTEN  => array(
				__( 'Bitte melde dich an, um Reisen zu erstatten.', 'hbaes-reisekostenabrechnung' ),
				__( 'Keine Berechtigung: Du darfst keine Reisen erstatten.', 'hbaes-reisekostenabrechnung' ),
			),
			ReisenSeite::START_UEBERSICHT => array(
				__( 'Bitte melde dich an, um die Übersicht der Reisen zu sehen.', 'hbaes-reisekostenabrechnung' ),
				__( 'Keine Berechtigung: Du darfst die Übersicht der Reisen nicht sehen.', 'hbaes-reisekostenabrechnung' ),
			),
			ReisenSeite::START_ARCHIV     => array(
				__( 'Bitte melde dich an, um das Archiv der Reisen zu sehen.', 'hbaes-reisekostenabrechnung' ),
				__( 'Keine Berechtigung: Du darfst das Archiv der Reisen nicht sehen.', 'hbaes-reisekostenabrechnung' ),
			),
			ReisenSeite::START_DASHBOARD  => array(
				__( 'Bitte melde dich an, um das Reisekosten-Dashboard zu sehen.', 'hbaes-reisekostenabrechnung' ),
				__( 'Keine Berechtigung: Du darfst keine Reisekosten erfassen.', 'hbaes-reisekostenabrechnung' ),
			),
			default                       => array(
				__( 'Bitte melde dich an, um deine Reisekosten zu erfassen.', 'hbaes-reisekostenabrechnung' ),
				__( 'Keine Berechtigung: Du darfst keine Reisekosten erfassen.', 'hbaes-reisekostenabrechnung' ),
			),
		};

		if ( ! is_user_logged_in() ) {
			printf(
				'<div class="notice notice-info"><p>%s <a href="%s">%s</a></p></div>',
				esc_html( $texte[0] ),
				esc_url( wp_login_url( $this->aktuelle_url() ) ),
				esc_html__( 'Anmelden', 'hbaes-reisekostenabrechnung' )
			);
		} else {
			$uid     = get_current_user_id();
			$mandant = $mandant > 0 ? $mandant : $this->kontext->aktiv( $uid );


			if ( ! $this->mandanten->existiert( $mandant ) || ! $this->seite->darf_block( $start, $uid, $mandant ) ) {
				printf(
					'<div class="notice notice-error"><p>%s</p></div>',
					esc_html( $texte[1] )
				);
			} else {
				wp_enqueue_script( 'hbaes-rk-reisen' );
				wp_enqueue_script( 'hbaes-rk-tabellenfilter' );
				RestApi::skript_einbinden();
				$this->seite->frontend_ausgeben( $start, $this->basis(), $mandant );
			}
		}

		echo '</div>';

		return (string) ob_get_clean();
	}

	/**
	 * Seiten mit den Blöcken nicht cachen (persönliche Daten, Nonces).
	 */
	public function nicht_cachen(): void {
		$post = get_queried_object();
		if ( ! is_singular() || ! $post instanceof WP_Post ) {
			return;
		}

		foreach ( array_keys( self::BLOECKE ) as $name ) {
			if ( has_block( $name, $post ) ) {
				nocache_headers();
				if ( ! defined( 'DONOTCACHEPAGE' ) ) {
					// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- Gemeinsame Konstante der Cache-Plugins (WP Super Cache, W3TC u. a.), Name ist vorgegeben.
					define( 'DONOTCACHEPAGE', true );
				}
				return;
			}
		}
	}

	/**
	 * Adresse der Seite mit dem Block, ohne rk_-Parameter.
	 *
	 * @return string
	 */
	private function basis(): string {
		$id  = get_queried_object_id();
		$url = $id > 0 ? get_permalink( $id ) : false;

		return remove_query_arg( array_values( ReisenSeite::FRONTEND_PARAMETER ), $url ? $url : home_url( '/' ) );
	}

	/**
	 * Aktuelle Adresse samt Parametern (Rücksprung nach der Anmeldung).
	 *
	 * @return string
	 */
	private function aktuelle_url(): string {
		$basis     = $this->basis();
		$parameter = array();
		foreach ( ReisenSeite::FRONTEND_PARAMETER as $schluessel ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nur Navigation.
			if ( isset( $_GET[ $schluessel ] ) && is_scalar( $_GET[ $schluessel ] ) ) {
				// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nur Navigation.
				$parameter[ $schluessel ] = sanitize_key( wp_unslash( (string) $_GET[ $schluessel ] ) );
			}
		}

		return add_query_arg( $parameter, $basis );
	}
}
