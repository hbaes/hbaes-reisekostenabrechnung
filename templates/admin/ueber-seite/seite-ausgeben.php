<?php
/**
 * Vorlage: UeberSeite::seite_ausgeben()
 *
 * Wird über vorlage() im Kontext der Seite eingebunden: $this ist die Seite,
 * die lokalen Variablen der Methode stehen zur Verfügung.
 *
 * @package HbaesReisekosten
 */

namespace Hbaes\Reisekosten\Admin;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Vorlage wird in einer Methode eingebunden, die Variablen sind lokal.

use Hbaes\Reisekosten\Reisen\Status;

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$status = Status::bezeichnungen();
$marke  = static function ( string $wert ) use ( $status ): void {
	printf( '<span class="hbaes-rk-status hbaes-rk-status--%s">%s</span>', esc_attr( $wert ), esc_html( $status[ $wert ] ?? $wert ) );
};
?>
<div class="wrap hbaes-rk-ueber">
	<h1><?php echo esc_html( $titel ); ?></h1>
	<p class="hbaes-rk-ueber-einleitung">
		<?php esc_html_e( 'Erfassung und Abrechnung von Reisekosten nach deutschem Reisekostenrecht: vom Antrag über Genehmigung und Erstattung bis zum Jahresabschluss, für mehrere Mandanten in einer Installation.', 'hbaes-reisekostenabrechnung' ); ?>
	</p>

	<div class="hbaes-rk-raster">
		<div>
			<section class="hbaes-rk-karte" aria-labelledby="rk-ablauf">
				<div class="hbaes-rk-karte-kopf"><h2 id="rk-ablauf"><?php esc_html_e( 'So läuft eine Reise', 'hbaes-reisekostenabrechnung' ); ?></h2></div>
				<ol class="hbaes-rk-ablauf">
					<li><?php $marke( Status::ENTWURF ); ?><span><?php esc_html_e( 'Reise anlegen, Fahrten, Übernachtungen, Spesen und Belege erfassen', 'hbaes-reisekostenabrechnung' ); ?></span></li>
					<li><?php $marke( Status::EINGEREICHT ); ?><span><?php esc_html_e( 'gesperrt, bis sie genehmigt oder zurückgezogen wird', 'hbaes-reisekostenabrechnung' ); ?></span></li>
					<li><?php $marke( Status::GENEHMIGT ); ?><span>
						<?php
						printf(
							/* translators: %s: Status „Abgelehnt“. */
							esc_html__( 'von einer anderen Person geprüft, sonst %s (endgültig, mit Begründung)', 'hbaes-reisekostenabrechnung' ),
							'<span class="hbaes-rk-status hbaes-rk-status--abgelehnt">' . esc_html( $status[ Status::ABGELEHNT ] ) . '</span>' // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Teile escaped.
						);
						?>
					</span></li>
					<li><?php $marke( Status::ERSTATTET ); ?><span><?php esc_html_e( 'ausgezahlt, mit Zahlungsweg', 'hbaes-reisekostenabrechnung' ); ?></span></li>
					<li><span class="hbaes-rk-status hbaes-rk-status--archiviert"><?php esc_html_e( 'archiviert', 'hbaes-reisekostenabrechnung' ); ?></span><span><?php esc_html_e( 'nach dem Jahresabschluss schreibgeschützt', 'hbaes-reisekostenabrechnung' ); ?></span></li>
				</ol>
			</section>
		</div>

		<section class="hbaes-rk-karte" aria-labelledby="rk-eckdaten">
			<div class="hbaes-rk-karte-kopf"><h2 id="rk-eckdaten"><?php esc_html_e( 'Eckdaten', 'hbaes-reisekostenabrechnung' ); ?></h2></div>
			<table class="hbaes-rk-eckdaten">
				<?php foreach ( $eckdaten as $name => $wert ) : ?>
					<tr><th scope="row"><?php echo esc_html( $name ); ?></th><td><?php echo esc_html( (string) $wert ); ?></td></tr>
				<?php endforeach; ?>
			</table>
			<ul class="hbaes-rk-ueber-links">
				<?php foreach ( $links as $text => $url ) : ?>
					<li><a href="<?php echo esc_url( $url ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $text ); ?><span class="screen-reader-text"> <?php esc_html_e( '(öffnet in neuem Tab)', 'hbaes-reisekostenabrechnung' ); ?></span></a></li>
				<?php endforeach; ?>
			</ul>
		</section>
	</div>

	<h2 class="hbaes-rk-ueber-zwischentitel"><?php esc_html_e( 'Leistungen', 'hbaes-reisekostenabrechnung' ); ?></h2>
	<div class="hbaes-rk-leistungen">
		<?php foreach ( $leistungen as $leistung ) : ?>
			<section class="hbaes-rk-karte hbaes-rk-leistung">
				<h3><span class="dashicons dashicons-<?php echo esc_attr( $leistung['icon'] ); ?>" aria-hidden="true"></span><?php echo esc_html( $leistung['titel'] ); ?></h3>
				<ul>
					<?php foreach ( $leistung['punkte'] as $punkt ) : ?>
						<li><?php echo esc_html( $punkt ); ?></li>
					<?php endforeach; ?>
				</ul>
			</section>
		<?php endforeach; ?>
	</div>

	<div class="hbaes-rk-raster">
		<section class="hbaes-rk-karte" aria-labelledby="rk-rollen">
			<div class="hbaes-rk-karte-kopf"><h2 id="rk-rollen"><?php esc_html_e( 'Rollen je Mandant', 'hbaes-reisekostenabrechnung' ); ?></h2></div>
			<table class="hbaes-rk-eckdaten">
				<?php foreach ( $rollen as $rolle => $text ) : ?>
					<tr><th scope="row"><?php echo esc_html( $rolle ); ?></th><td><?php echo esc_html( $text ); ?></td></tr>
				<?php endforeach; ?>
			</table>
			<p class="description"><?php esc_html_e( 'Niemand genehmigt oder erstattet die eigene Reise (Vier-Augen-Prinzip), außer dem Supervisor. Das wird protokolliert und im PDF vermerkt.', 'hbaes-reisekostenabrechnung' ); ?></p>
		</section>

		<section class="hbaes-rk-karte" aria-labelledby="rk-eigene">
			<div class="hbaes-rk-karte-kopf">
				<h2 id="rk-eigene">
					<?php
					/* translators: %s: Name des Mandanten. */
					echo esc_html( sprintf( __( 'Deine Rechte in „%s“', 'hbaes-reisekostenabrechnung' ), $mandant_name ) );
					?>
				</h2>
			</div>
			<ul class="hbaes-rk-rechte">
				<?php foreach ( $eigene as $recht ) : ?>
					<li class="<?php echo $recht['hat'] ? 'ist-erlaubt' : 'ist-verboten'; ?>">
						<span class="dashicons dashicons-<?php echo $recht['hat'] ? 'yes' : 'minus'; ?>" aria-hidden="true"></span>
						<?php echo esc_html( $recht['text'] ); ?>
						<span class="screen-reader-text"><?php echo $recht['hat'] ? esc_html__( '(ja)', 'hbaes-reisekostenabrechnung' ) : esc_html__( '(nein)', 'hbaes-reisekostenabrechnung' ); ?></span>
					</li>
				<?php endforeach; ?>
			</ul>
		</section>
	</div>

	<?php if ( $neu ) : ?>
		<section class="hbaes-rk-karte" aria-labelledby="rk-neu">
			<div class="hbaes-rk-karte-kopf">
				<h2 id="rk-neu">
					<?php
					/* translators: %s: Versionsnummer. */
					echo esc_html( sprintf( __( 'Neu in Version %s', 'hbaes-reisekostenabrechnung' ), $neu['version'] ) );
					?>
				</h2>
			</div>
			<ul class="hbaes-rk-neu">
				<?php foreach ( $neu['punkte'] as $punkt ) : ?>
					<li>
						<?php
						echo wp_kses(
							$punkt,
							array(
								'code'   => array(),
								'strong' => array(),
								'a'      => array( 'href' => array() ),
							)
						);
						?>
					</li>
				<?php endforeach; ?>
			</ul>
		</section>
	<?php endif; ?>
</div>
