<?php
/**
 * Vorlage: ReisenSeite::positions_formular()
 *
 * Wird über vorlage() im Kontext der Seite eingebunden: $this ist die Seite,
 * die lokalen Variablen der Methode stehen zur Verfügung.
 *
 * @package HbaesReisekosten
 */

namespace Hbaes\Reisekosten\Admin;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Vorlage wird in einer Methode eingebunden, die Variablen sind lokal.

use Hbaes\Reisekosten\Rechte\Rollen;
use Hbaes\Reisekosten\Reisen\Spesenarten;

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"<?php echo 'fahrtkosten' === $typ ? ' class="hbaes-rk-fahrt"' : ( 'spesen' === $typ ? ' class="hbaes-rk-spesen"' : '' ); ?>>
	<input type="hidden" name="action" value="hbaes_rk_position_speichern">
	<input type="hidden" name="typ" value="<?php echo esc_attr( $typ ); ?>">
	<input type="hidden" name="reise_id" value="<?php echo esc_attr( (string) $reise->id ); ?>">
	<input type="hidden" name="pos_id" value="<?php echo esc_attr( (string) ( $position->id ?? 0 ) ); ?>">
	<?php wp_nonce_field( 'hbaes_rk_position_speichern_' . $reise->id ); ?>
	<?php $this->ziel_feld(); ?>
	<table class="form-table" role="presentation">
		<tr>
			<th scope="row"><label for="<?php echo esc_attr( $feld_id( 'datum' ) ); ?>"><?php echo esc_html( 'uebernachtungen' === $typ ? __( 'Anreisedatum', 'hbaes-reisekostenabrechnung' ) : __( 'Datum', 'hbaes-reisekostenabrechnung' ) ); ?></label></th>
			<td><input type="date" id="<?php echo esc_attr( $feld_id( 'datum' ) ); ?>" name="datum" required<?php if ( $im_zeitraum ) : ?> min="<?php echo esc_attr( $von ); ?>" max="<?php echo esc_attr( $bis ); ?>"<?php endif; ?> value="<?php echo esc_attr( $datum ); ?>">
				<?php if ( ! $im_zeitraum ) : ?>
					<p class="description"><?php esc_html_e( 'Darf auch vor Reisebeginn oder nach Reiseende liegen (z. B. vorab bezahltes Startgeld).', 'hbaes-reisekostenabrechnung' ); ?></p>
				<?php endif; ?></td>
		</tr>
		<?php if ( 'spesen' === $typ ) : ?>
			<?php $sonstige = Spesenarten::SONSTIGE === $wahl; ?>
			<tr>
				<th scope="row"><label for="<?php echo esc_attr( $feld_id( 'spesenart_wahl' ) ); ?>"><?php esc_html_e( 'Spesenart', 'hbaes-reisekostenabrechnung' ); ?></label></th>
				<td>
					<select id="<?php echo esc_attr( $feld_id( 'spesenart_wahl' ) ); ?>" name="spesenart_wahl">
						<option value="<?php echo esc_attr( Spesenarten::SONSTIGE ); ?>" <?php selected( $sonstige ); ?>><?php esc_html_e( 'Sonstige (Bezeichnung und Betrag frei)', 'hbaes-reisekostenabrechnung' ); ?></option>
						<?php foreach ( $spesenarten as $art ) : ?>
							<option value="<?php echo esc_attr( $art['name'] ); ?>" data-preis="<?php echo esc_attr( number_format( $art['preis'], 2, '.', '' ) ); ?>" <?php selected( 0 === strcasecmp( $art['name'], $wahl ) ); ?>>
								<?php
								/* translators: 1: Name der Spesenart, 2: Einzelpreis. */
								echo esc_html( sprintf( __( '%1$s (%2$s € je Einheit)', 'hbaes-reisekostenabrechnung' ), $art['name'], number_format_i18n( $art['preis'], 2 ) ) );
								?>
							</option>
						<?php endforeach; ?>
					</select>
					<?php if ( empty( $spesenarten ) && current_user_can( Rollen::CAP_VERWALTEN ) ) : ?>
						<p class="description"><?php esc_html_e( 'Vordefinierte Spesenarten mit Einzelpreis lassen sich unter Reisekosten → Einstellungen anlegen.', 'hbaes-reisekostenabrechnung' ); ?></p>
					<?php endif; ?>
				</td>
			</tr>
			<tr class="hbaes-rk-spesen-sonstige"<?php echo $sonstige ? '' : ' hidden'; ?>>
				<th scope="row"><label for="<?php echo esc_attr( $feld_id( 'spesenart' ) ); ?>"><?php esc_html_e( 'Bezeichnung', 'hbaes-reisekostenabrechnung' ); ?></label></th>
				<td><input type="text" id="<?php echo esc_attr( $feld_id( 'spesenart' ) ); ?>" name="spesenart" class="regular-text" maxlength="255"<?php echo $sonstige ? ' required' : ''; ?> placeholder="<?php esc_attr_e( 'z. B. Startgeld', 'hbaes-reisekostenabrechnung' ); ?>" value="<?php echo esc_attr( $freitext ); ?>"></td>
			</tr>
			<tr class="hbaes-rk-spesen-menge"<?php echo $sonstige ? ' hidden' : ''; ?>>
				<th scope="row"><label for="<?php echo esc_attr( $feld_id( 'menge' ) ); ?>"><?php esc_html_e( 'Menge', 'hbaes-reisekostenabrechnung' ); ?></label></th>
				<td><input type="number" id="<?php echo esc_attr( $feld_id( 'menge' ) ); ?>" name="menge" min="0.01" step="0.01" class="small-text"<?php echo $sonstige ? '' : ' required'; ?> value="<?php echo esc_attr( null !== ( $werte['menge'] ?? null ) ? (string) $werte['menge'] : '' ); ?>">
					<span class="hbaes-rk-spesen-berechnung" aria-live="polite" style="margin-left:.5em;font-weight:600"></span>
					<p class="description"><?php esc_html_e( 'Der Betrag ist Menge × Einzelpreis und wird beim Speichern berechnet.', 'hbaes-reisekostenabrechnung' ); ?></p></td>
			</tr>
			<tr class="hbaes-rk-spesen-sonstige"<?php echo $sonstige ? '' : ' hidden'; ?>>
				<th scope="row"><label for="<?php echo esc_attr( $feld_id( 'betrag' ) ); ?>"><?php esc_html_e( 'Betrag (€)', 'hbaes-reisekostenabrechnung' ); ?></label></th>
				<td><input type="number" id="<?php echo esc_attr( $feld_id( 'betrag' ) ); ?>" name="betrag" min="0.01" step="0.01" class="small-text"<?php echo $sonstige ? ' required' : ''; ?> value="<?php echo esc_attr( (string) ( $werte['betrag'] ?? '' ) ); ?>"></td>
			</tr>
		<?php else : ?>
			<?php if ( 'fahrtkosten' === $typ ) : ?>
			<tr>
				<th scope="row"><label for="<?php echo esc_attr( $feld_id( 'verkehrsmittel' ) ); ?>"><?php esc_html_e( 'Verkehrsmittel', 'hbaes-reisekostenabrechnung' ); ?></label></th>
				<td>
					<select id="<?php echo esc_attr( $feld_id( 'verkehrsmittel' ) ); ?>" name="verkehrsmittel">
						<?php foreach ( $this->berechnung->verkehrsmittel() as $schluessel => $name ) : ?>
							<?php $km_satz = $this->berechnung->ist_km_abrechnung( $schluessel ) ? $this->berechnung->kilometergeld( $schluessel, 1 )['km_satz'] : null; ?>
							<option value="<?php echo esc_attr( $schluessel ); ?>"<?php echo null !== $km_satz ? ' data-km-satz="' . esc_attr( number_format( $km_satz, 2, '.', '' ) ) . '"' : ''; ?> <?php selected( (string) ( $werte['verkehrsmittel'] ?? 'pkw_privat' ), $schluessel ); ?>><?php echo esc_html( $name ); ?></option>
						<?php endforeach; ?>
					</select>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="<?php echo esc_attr( $feld_id( 'strecke' ) ); ?>"><?php esc_html_e( 'Strecke', 'hbaes-reisekostenabrechnung' ); ?></label></th>
				<td><input type="text" id="<?php echo esc_attr( $feld_id( 'strecke' ) ); ?>" name="strecke" class="regular-text" maxlength="255" required placeholder="<?php esc_attr_e( 'z. B. Linz – München', 'hbaes-reisekostenabrechnung' ); ?>" value="<?php echo esc_attr( (string) ( $werte['strecke'] ?? '' ) ); ?>"></td>
			</tr>
			<tr class="hbaes-rk-km-zeile">
				<th scope="row"><label for="<?php echo esc_attr( $feld_id( 'kilometer' ) ); ?>"><?php esc_html_e( 'Kilometer', 'hbaes-reisekostenabrechnung' ); ?></label></th>
				<td><input type="number" id="<?php echo esc_attr( $feld_id( 'kilometer' ) ); ?>" name="kilometer" min="0" step="0.1" class="small-text" value="<?php echo esc_attr( (string) ( $werte['kilometer'] ?? '' ) ); ?>">
					<button type="button" class="button hbaes-rk-berechnen" hidden
						data-vorlage="<?php /* translators: Marker {km}, {satz}, {betrag} werden von reisen.js ersetzt – bitte unverändert lassen. */ esc_attr_e( '{km} km × {satz} €/km = {betrag} €', 'hbaes-reisekostenabrechnung' ); ?>"><?php esc_html_e( 'Betrag berechnen', 'hbaes-reisekostenabrechnung' ); ?></button>
					<span class="hbaes-rk-berechnung" aria-live="polite" style="margin-left:.5em;font-weight:600"></span>
					<p class="description">
						<?php
						echo esc_html(
							sprintf(
								/* translators: 1: Satz Pkw, 2: Satz Motorrad. */
								__( 'Nur bei Privatfahrzeug: Betrag = Kilometer × Satz (Pkw %1$s €/km, Motorrad %2$s €/km).', 'hbaes-reisekostenabrechnung' ),
								number_format_i18n( $saetze['km_pkw'], 2 ),
								number_format_i18n( $saetze['km_motorrad'], 2 )
							)
						);
						?>
					</p></td>
			</tr>
			<tr>
				<th scope="row"><label for="<?php echo esc_attr( $feld_id( 'betrag' ) ); ?>"><?php esc_html_e( 'Betrag (€)', 'hbaes-reisekostenabrechnung' ); ?></label></th>
				<td><input type="number" id="<?php echo esc_attr( $feld_id( 'betrag' ) ); ?>" name="betrag" min="0" step="0.01" class="small-text" value="<?php echo esc_attr( (string) ( $werte['betrag'] ?? '' ) ); ?>">
					<p class="description"><?php esc_html_e( 'Bei Bahn, Flug, Taxi usw.: Betrag laut Beleg. Bei Privatfahrzeug wird der Betrag beim Speichern immer aus Kilometern × Satz berechnet.', 'hbaes-reisekostenabrechnung' ); ?></p></td>
			</tr>
		<?php else : ?>
			<tr>
				<th scope="row"><label for="<?php echo esc_attr( $feld_id( 'naechte' ) ); ?>"><?php esc_html_e( 'Nächte', 'hbaes-reisekostenabrechnung' ); ?></label></th>
				<td><input type="number" id="<?php echo esc_attr( $feld_id( 'naechte' ) ); ?>" name="naechte" min="1" step="1" class="small-text" required value="<?php echo esc_attr( (string) ( $werte['naechte'] ?? 1 ) ); ?>"></td>
			</tr>
			<tr>
				<th scope="row"><label for="<?php echo esc_attr( $feld_id( 'unterkunft' ) ); ?>"><?php esc_html_e( 'Unterkunft', 'hbaes-reisekostenabrechnung' ); ?></label></th>
				<td><input type="text" id="<?php echo esc_attr( $feld_id( 'unterkunft' ) ); ?>" name="unterkunft" class="regular-text" maxlength="255" required value="<?php echo esc_attr( (string) ( $werte['unterkunft'] ?? '' ) ); ?>"></td>
			</tr>
			<tr>
				<th scope="row"><label for="<?php echo esc_attr( $feld_id( 'betrag' ) ); ?>"><?php esc_html_e( 'Betrag (€)', 'hbaes-reisekostenabrechnung' ); ?></label></th>
				<td><input type="number" id="<?php echo esc_attr( $feld_id( 'betrag' ) ); ?>" name="betrag" min="0" step="0.01" class="small-text" required value="<?php echo esc_attr( (string) ( $werte['betrag'] ?? '' ) ); ?>"></td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Frühstück', 'hbaes-reisekostenabrechnung' ); ?></th>
				<td><label><input type="checkbox" name="fruehstueck_inklusive" value="1" <?php checked( ! empty( $werte['fruehstueck_inklusive'] ) ); ?>> <?php esc_html_e( 'im Preis enthalten', 'hbaes-reisekostenabrechnung' ); ?></label>
					<p class="description"><?php esc_html_e( 'Dann bitte das Frühstück zusätzlich im Abschnitt Verpflegung als gestellt markieren.', 'hbaes-reisekostenabrechnung' ); ?></p></td>
			</tr>
		<?php endif; ?>
		<?php endif; ?>
		<tr>
			<th scope="row"><label for="<?php echo esc_attr( $feld_id( 'beleg' ) ); ?>"><?php esc_html_e( 'Beleg', 'hbaes-reisekostenabrechnung' ); ?></label></th>
			<td>
				<select id="<?php echo esc_attr( $feld_id( 'beleg' ) ); ?>" name="beleg_id">
					<option value="0"><?php esc_html_e( '– kein Beleg –', 'hbaes-reisekostenabrechnung' ); ?></option>
					<?php foreach ( $belege as $beleg ) : ?>
						<option value="<?php echo esc_attr( (string) $beleg->id ); ?>" <?php selected( (int) ( $werte['beleg_id'] ?? 0 ), (int) $beleg->id ); ?>>
							<?php echo esc_html( $beleg->dateiname_original . ( '' !== $beleg->beschreibung ? ' – ' . $beleg->beschreibung : '' ) ); ?>
						</option>
					<?php endforeach; ?>
				</select>
				<?php if ( 'spesen' === $typ ) : ?>
					<p class="description"><?php esc_html_e( 'Optional – Spesen brauchen keinen Beleg.', 'hbaes-reisekostenabrechnung' ); ?></p>
				<?php endif; ?>
				<?php if ( empty( $belege ) ) : ?>
					<p class="description"><?php esc_html_e( 'Belege zuerst unten im Abschnitt „Belege“ hochladen.', 'hbaes-reisekostenabrechnung' ); ?></p>
				<?php endif; ?>
			</td>
		</tr>
	</table>
	<?php $this->knopf_absenden( $position ? __( 'Position speichern', 'hbaes-reisekostenabrechnung' ) : __( 'Hinzufügen', 'hbaes-reisekostenabrechnung' ), null !== $position ); ?>
</form>
