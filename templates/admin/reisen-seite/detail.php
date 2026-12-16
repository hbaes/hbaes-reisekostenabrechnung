<?php
/**
 * Vorlage: ReisenSeite::detail()
 *
 * Wird über vorlage() im Kontext der Seite eingebunden: $this ist die Seite,
 * die lokalen Variablen der Methode stehen zur Verfügung.
 *
 * @package HbaesReisekosten
 */

namespace Hbaes\Reisekosten\Admin;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Vorlage wird in einer Methode eingebunden, die Variablen sind lokal.

use Hbaes\Reisekosten\Rechte\Rollen;
use Hbaes\Reisekosten\Reisen\Status;

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="hbaes-rk-seitenkopf">
	<h1><?php echo esc_html( $titel ); ?></h1>
	<?php $this->status_marke( $reise ); ?>
</div>
<hr class="wp-header-end">
<?php $this->zurueck_link( $this->zurueck_url() ); ?>

<div class="hbaes-rk-raster">
<section class="hbaes-rk-karte" aria-labelledby="rk-reisedaten">
<div class="hbaes-rk-karte-kopf"><h2 id="rk-reisedaten"><?php esc_html_e( 'Reisedaten', 'hbaes-reisekostenabrechnung' ); ?></h2></div>
<table class="form-table" role="presentation">
	<tr><th scope="row"><?php esc_html_e( 'Mandant', 'hbaes-reisekostenabrechnung' ); ?></th><td><?php echo esc_html( $mandant_txt ); ?></td></tr>
	<tr><th scope="row"><?php esc_html_e( 'Reiseziel', 'hbaes-reisekostenabrechnung' ); ?></th><td><?php echo esc_html( $reise->reiseziel ); ?></td></tr>
	<?php if ( '' !== (string) ( $reise->mitreisende ?? '' ) ) : ?>
		<tr><th scope="row"><?php esc_html_e( 'Mitreisende', 'hbaes-reisekostenabrechnung' ); ?></th><td><?php echo esc_html( $reise->mitreisende ); ?></td></tr>
	<?php endif; ?>
	<tr><th scope="row"><?php esc_html_e( 'Zeitraum', 'hbaes-reisekostenabrechnung' ); ?></th><td><?php echo esc_html( $this->zeitraum( $reise ) ); ?></td></tr>
	<tr><th scope="row"><?php esc_html_e( 'Dauer', 'hbaes-reisekostenabrechnung' ); ?></th><td><?php echo esc_html( $this->berechnung->dauer_text( $this->reisen->dauer( $reise ) ) ); ?></td></tr>
	<?php if ( (int) $reise->benutzer_id !== $uid ) : ?>
		<tr><th scope="row"><?php esc_html_e( 'Erfasst von', 'hbaes-reisekostenabrechnung' ); ?></th><td><?php echo esc_html( $this->benutzername( (int) $reise->benutzer_id ) ); ?></td></tr>
	<?php endif; ?>
	<?php if ( ! empty( $reise->eingereicht_am ) ) : ?>
		<tr><th scope="row"><?php esc_html_e( 'Eingereicht am', 'hbaes-reisekostenabrechnung' ); ?></th><td><?php echo esc_html( mysql2date( 'd.m.Y H:i', $reise->eingereicht_am ) ); ?></td></tr>
	<?php endif; ?>
	<?php if ( ! empty( $reise->entschieden_am ) ) : ?>
		<tr><th scope="row"><?php esc_html_e( 'Entschieden', 'hbaes-reisekostenabrechnung' ); ?></th><td><?php echo esc_html( sprintf( '%s, %s', mysql2date( 'd.m.Y H:i', $reise->entschieden_am ), $this->benutzername( (int) $reise->entschieden_von ) ) ); ?><?php $this->ohne_vier_augen_hinweis( Status::selbst_entschieden( $reise ) ); ?></td></tr>
	<?php endif; ?>
	<?php if ( ! empty( $reise->ablehnungsgrund ) ) : ?>
		<tr><th scope="row"><?php esc_html_e( 'Ablehnungsgrund', 'hbaes-reisekostenabrechnung' ); ?></th><td><?php echo nl2br( esc_html( $reise->ablehnungsgrund ) ); ?></td></tr>
	<?php endif; ?>
	<?php if ( ! empty( $reise->erstattet_am ) ) : ?>
		<tr><th scope="row"><?php esc_html_e( 'Erstattet', 'hbaes-reisekostenabrechnung' ); ?></th><td><?php echo esc_html( sprintf( '%s, %s', mysql2date( 'd.m.Y H:i', $reise->erstattet_am ), $this->benutzername( (int) $reise->erstattet_von ) ) ); ?><?php $this->ohne_vier_augen_hinweis( Status::selbst_erstattet( $reise ) ); ?></td></tr>
		<tr><th scope="row"><?php esc_html_e( 'Erstattet auf', 'hbaes-reisekostenabrechnung' ); ?></th><td><?php echo esc_html( '' !== Status::erstattung_text( $reise ) ? Status::erstattung_text( $reise ) : '–' ); ?></td></tr>
	<?php endif; ?>
	<?php if ( Status::ist_archiviert( $reise ) ) : ?>
		<tr><th scope="row"><?php esc_html_e( 'Archiviert', 'hbaes-reisekostenabrechnung' ); ?></th><td><?php echo esc_html( sprintf( '%s, %s', mysql2date( 'd.m.Y H:i', $reise->archiviert_am ), $this->benutzername( (int) $reise->archiviert_von ) ) ); ?></td></tr>
	<?php endif; ?>
	<?php if ( '' !== (string) $reise->bemerkung ) : ?>
		<tr><th scope="row"><?php esc_html_e( 'Bemerkung', 'hbaes-reisekostenabrechnung' ); ?></th><td><?php echo nl2br( esc_html( $reise->bemerkung ) ); ?></td></tr>
	<?php endif; ?>
</table>
</section>

<section class="hbaes-rk-karte hbaes-rk-summen" aria-labelledby="rk-summe">
	<div class="hbaes-rk-karte-kopf"><h2 id="rk-summe"><?php esc_html_e( 'Summe', 'hbaes-reisekostenabrechnung' ); ?></h2></div>
	<table>
		<tbody>
			<tr><td><?php esc_html_e( 'Fahrtkosten', 'hbaes-reisekostenabrechnung' ); ?></td><td class="num"><?php echo esc_html( $this->geld( $summen['fahrtkosten'] ) ); ?></td></tr>
			<?php if ( $zeige_verpflegung ) : ?>
				<tr><td><?php esc_html_e( 'Verpflegungsmehraufwand', 'hbaes-reisekostenabrechnung' ); ?></td><td class="num"><?php echo esc_html( $this->geld( $summen['verpflegung'] ) ); ?></td></tr>
			<?php endif; ?>
			<?php if ( $zeige_uebernachtungen ) : ?>
				<tr><td><?php esc_html_e( 'Übernachtungen', 'hbaes-reisekostenabrechnung' ); ?></td><td class="num"><?php echo esc_html( $this->geld( $summen['uebernachtungen'] ) ); ?></td></tr>
			<?php endif; ?>
			<tr><td><?php esc_html_e( 'Spesen', 'hbaes-reisekostenabrechnung' ); ?></td><td class="num"><?php echo esc_html( $this->geld( $summen['spesen'] ) ); ?></td></tr>
			<tr><th><?php esc_html_e( 'Gesamt', 'hbaes-reisekostenabrechnung' ); ?></th><th class="num"><?php echo esc_html( $this->geld( $summen['gesamt'] ) ); ?></th></tr>
		</tbody>
	</table>
</section>
</div>

<div class="hbaes-rk-aktionen">
	<a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=hbaes_rk_pdf&reise=' . $id ), 'hbaes_rk_pdf_' . $id ) ); ?>"><?php esc_html_e( 'PDF herunterladen', 'hbaes-reisekostenabrechnung' ); ?></a>
	<?php if ( $bearbeitbar ) : ?>
		<a class="button" href="<?php echo esc_url( $this->seiten_url( array( 'aktion' => 'bearbeiten', 'reise' => $id ) ) ); ?>"><?php esc_html_e( 'Kopfdaten bearbeiten', 'hbaes-reisekostenabrechnung' ); ?></a>
	<?php endif; ?>
	<?php
	if ( $this->rechte->darf_wechseln( $reise, Status::EINGEREICHT, $uid ) ) {
		$this->status_button( $id, Status::EINGEREICHT, __( 'Einreichen', 'hbaes-reisekostenabrechnung' ), true, __( 'Reise jetzt einreichen? Danach ist keine Bearbeitung mehr möglich, bis du sie zurückziehst.', 'hbaes-reisekostenabrechnung' ) );
	}
	if ( $this->rechte->darf_wechseln( $reise, Status::ENTWURF, $uid ) ) {
		$this->status_button( $id, Status::ENTWURF, __( 'Zurückziehen', 'hbaes-reisekostenabrechnung' ), false, __( 'Reise zurückziehen und wieder als Entwurf bearbeiten?', 'hbaes-reisekostenabrechnung' ) );
	}
	if ( $bearbeitbar ) {
		$this->loesch_button( 'hbaes_rk_reise_loeschen', 'hbaes_rk_reise_loeschen_' . $id, array( 'reise_id' => $id ), __( 'Reise löschen', 'hbaes-reisekostenabrechnung' ), __( 'Reise samt allen Positionen und Belegen löschen? Ein Reisekosten-Admin kann sie 30 Tage lang aus dem Papierkorb wiederherstellen.', 'hbaes-reisekostenabrechnung' ) );
	}
	if ( $this->rechte->darf_wechseln( $reise, Status::GENEHMIGT, $uid ) ) {
		$this->status_button(
			$id,
			Status::GENEHMIGT,
			/* translators: %s: Gesamtbetrag. */
			sprintf( __( 'Genehmigen (%s)', 'hbaes-reisekostenabrechnung' ), $this->geld( $summen['gesamt'] ) ),
			true,
			__( 'Reise genehmigen? Danach kann sie nicht mehr geändert werden.', 'hbaes-reisekostenabrechnung' )
		);
	}
	?>
</div>

<?php if ( $this->rechte->darf_wechseln( $reise, Status::ERSTATTET, $uid ) ) : ?>
	<?php $eingabe = Status::ERSTATTET === ( $this->alte_eingabe['_neu'] ?? '' ) ? $this->alte_eingabe : array(); ?>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="hbaes-rk-erstatten hbaes-rk-karte hbaes-rk-entscheidung"
		onsubmit="return confirm(<?php /* translators: %s: Gesamtbetrag. */ echo esc_attr( (string) wp_json_encode( sprintf( __( 'Wurden %s an den Antragsteller ausgezahlt? Die Reise wird damit abgeschlossen.', 'hbaes-reisekostenabrechnung' ), $this->geld( $summen['gesamt'] ) ) ) ); ?>);">
		<input type="hidden" name="action" value="hbaes_rk_status">
		<input type="hidden" name="reise_id" value="<?php echo esc_attr( (string) $id ); ?>">
		<input type="hidden" name="neu" value="<?php echo esc_attr( Status::ERSTATTET ); ?>">
		<?php wp_nonce_field( 'hbaes_rk_status_' . $id ); ?>
		<?php $this->ziel_feld(); ?>
		<div class="hbaes-rk-karte-kopf"><h2><?php esc_html_e( 'Erstatten', 'hbaes-reisekostenabrechnung' ); ?></h2></div>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="rk-erstattet-auf"><?php esc_html_e( 'Erstattet auf', 'hbaes-reisekostenabrechnung' ); ?></label></th>
				<td>
					<select id="rk-erstattet-auf" name="erstattet_auf" required>
						<option value=""><?php esc_html_e( '– bitte wählen –', 'hbaes-reisekostenabrechnung' ); ?></option>
						<?php foreach ( Status::erstattungswege() as $weg => $weg_name ) : ?>
							<option value="<?php echo esc_attr( $weg ); ?>"<?php selected( $eingabe['erstattet_auf'] ?? '', $weg ); ?>><?php echo esc_html( $weg_name ); ?></option>
						<?php endforeach; ?>
					</select>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="rk-erstattung-bemerkung"><?php esc_html_e( 'Bemerkung', 'hbaes-reisekostenabrechnung' ); ?></label></th>
				<td>
					<input type="text" id="rk-erstattung-bemerkung" name="erstattung_bemerkung" maxlength="255" class="regular-text" value="<?php echo esc_attr( (string) ( $eingabe['erstattung_bemerkung'] ?? '' ) ); ?>">
					<p class="description"><?php esc_html_e( 'Optional, z. B. Buchungsreferenz oder Quittungsnummer. Bei „Sonstiges“ Pflicht.', 'hbaes-reisekostenabrechnung' ); ?></p>
				</td>
			</tr>
		</table>
		<button type="submit" class="button button-primary">
			<?php
			/* translators: %s: Gesamtbetrag. */
			echo esc_html( sprintf( __( 'Als erstattet markieren (%s)', 'hbaes-reisekostenabrechnung' ), $this->geld( $summen['gesamt'] ) ) );
			?>
		</button>
	</form>
<?php endif; ?>

<?php if ( $this->rechte->darf_wechseln( $reise, Status::ABGELEHNT, $uid ) ) : ?>
	<details class="hbaes-rk-ablehnen"<?php echo Status::ABGELEHNT === ( $this->alte_eingabe['_neu'] ?? '' ) ? ' open' : ''; ?>>
		<summary class="button"><?php esc_html_e( 'Ablehnen …', 'hbaes-reisekostenabrechnung' ); ?></summary>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="hbaes_rk_status">
			<input type="hidden" name="reise_id" value="<?php echo esc_attr( (string) $id ); ?>">
			<input type="hidden" name="neu" value="<?php echo esc_attr( Status::ABGELEHNT ); ?>">
			<?php wp_nonce_field( 'hbaes_rk_status_' . $id ); ?>
			<?php $this->ziel_feld(); ?>
			<label for="rk-grund"><strong><?php esc_html_e( 'Begründung (wird dem Antragsteller angezeigt)', 'hbaes-reisekostenabrechnung' ); ?></strong></label>
			<textarea id="rk-grund" name="grund" rows="4" class="large-text" required></textarea>
			<p class="description"><?php esc_html_e( 'Eine Ablehnung ist endgültig. Soll nur etwas korrigiert werden, besser mit dem Antragsteller sprechen – er kann die Reise zurückziehen und neu einreichen.', 'hbaes-reisekostenabrechnung' ); ?></p>
			<button type="submit" class="button button-link-delete" onclick="return confirm(<?php echo esc_attr( (string) wp_json_encode( __( 'Reise endgültig ablehnen?', 'hbaes-reisekostenabrechnung' ) ) ); ?>);"><?php esc_html_e( 'Endgültig ablehnen', 'hbaes-reisekostenabrechnung' ); ?></button>
		</form>
	</details>
<?php endif; ?>

<?php if ( (int) $reise->benutzer_id === $uid && in_array( $reise->status, array( Status::EINGEREICHT, Status::GENEHMIGT ), true ) && ( $this->rechte->kann( $uid, Rollen::CAP_GENEHMIGEN, $mandant ) || $this->rechte->kann( $uid, Rollen::CAP_ERSTATTEN, $mandant ) ) && ! $this->rechte->darf_vier_augen_aufheben( $uid, $mandant ) ) : ?>
	<?php $this->hinweis( 'info', __( 'Das ist deine eigene Reise. Genehmigen bzw. Erstatten muss jemand anderes (Vier-Augen-Prinzip).', 'hbaes-reisekostenabrechnung' ) ); ?>
<?php endif; ?>

<?php if ( Status::ist_archiviert( $reise ) ) : ?>
	<?php $this->hinweis( 'info', __( 'Diese Reise ist archiviert (Jahresabschluss) und kann nicht mehr geändert werden.', 'hbaes-reisekostenabrechnung' ) ); ?>
<?php endif; ?>

<?php if ( ! $bearbeitbar && (int) $reise->benutzer_id === $uid && Status::EINGEREICHT === $reise->status ) : ?>
	<?php $this->hinweis( 'info', __( 'Die Reise ist eingereicht und gesperrt. Zum Ändern zuerst zurückziehen.', 'hbaes-reisekostenabrechnung' ) ); ?>
<?php endif; ?>

<?php
$this->abschnitt_fahrtkosten( $reise, $bearbeitbar, $belege );
$this->abschnitt_verpflegung( $reise, $bearbeitbar );
$this->abschnitt_uebernachtungen( $reise, $bearbeitbar, $belege );
$this->abschnitt_spesen( $reise, $bearbeitbar, $belege );
$this->abschnitt_belege( $reise, $bearbeitbar, $belege );
?>

<?php
$this->zurueck_link( $this->zurueck_url() );
