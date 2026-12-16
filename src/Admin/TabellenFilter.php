<?php
/**
 * Filterleiste über Listen-Tabellen (Suche und Auswahlfelder, ohne Neuladen).
 *
 * @package HbaesReisekosten
 */

namespace Hbaes\Reisekosten\Admin;

use Hbaes\Reisekosten\Reisen\Status;

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Gibt die Filterleiste für eine Tabelle aus. admin/js/tabellenfilter.js blendet passende Zeilen ein und aus.
 *
 * Die Tabelle trägt die ID aus $tabelle. Die Suche läuft über den Text der Zeile, ein Auswahlfeld mit dem Schlüssel
 * „status“ vergleicht mit dem Attribut data-status der Zeile. Zeilen mit data-betrag gehen in die Summe einer Zelle mit
 * data-summe (Fußzeile). Ohne JavaScript bleibt die Leiste verborgen, die Tabelle zeigt alles.
 */
trait TabellenFilter {

	/**
	 * Filterleiste ausgeben.
	 *
	 * @param string                                                     $tabelle ID der Tabelle.
	 * @param array<string, array{alle: string, werte: array<string, string>}> $auswahl Auswahlfelder: Schlüssel (Attribut
	 *                                                                    data-<Schlüssel>) → „Alle …“-Text und Werte.
	 */
	protected function tabellen_filter( string $tabelle, array $auswahl = array() ): void {
		?>
		<div class="hbaes-rk-filter hbaes-rk-tabellenfilter" data-tabelle="<?php echo esc_attr( $tabelle ); ?>" hidden>
			<label class="screen-reader-text" for="<?php echo esc_attr( $tabelle . '-suche' ); ?>"><?php esc_html_e( 'Tabelle durchsuchen', 'hbaes-reisekostenabrechnung' ); ?></label>
			<input type="search" id="<?php echo esc_attr( $tabelle . '-suche' ); ?>" class="regular-text" data-filter="text" placeholder="<?php esc_attr_e( 'Suchen …', 'hbaes-reisekostenabrechnung' ); ?>">
			<?php foreach ( $auswahl as $schluessel => $feld ) : ?>
				<label class="screen-reader-text" for="<?php echo esc_attr( $tabelle . '-' . $schluessel ); ?>"><?php echo esc_html( $feld['alle'] ); ?></label>
				<select id="<?php echo esc_attr( $tabelle . '-' . $schluessel ); ?>" data-filter="<?php echo esc_attr( $schluessel ); ?>">
					<option value=""><?php echo esc_html( $feld['alle'] ); ?></option>
					<?php foreach ( $feld['werte'] as $wert => $text ) : ?>
						<option value="<?php echo esc_attr( (string) $wert ); ?>"><?php echo esc_html( $text ); ?></option>
					<?php endforeach; ?>
				</select>
			<?php endforeach; ?>
			<span class="description hbaes-rk-treffer" aria-live="polite" data-vorlage="<?php /* translators: Marker werden per JavaScript ersetzt. */ esc_attr_e( '{sichtbar} von {gesamt} Einträgen', 'hbaes-reisekostenabrechnung' ); ?>"></span>
		</div>
		<?php
	}

	/**
	 * Auswahlfeld „Status“ mit allen Status-Werten.
	 *
	 * @return array{alle: string, werte: array<string, string>}
	 */
	protected function status_auswahl(): array {
		return array(
			'alle'  => __( 'Status: alle', 'hbaes-reisekostenabrechnung' ),
			'werte' => Status::bezeichnungen(),
		);
	}
}
