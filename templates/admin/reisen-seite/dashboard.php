<?php
/**
 * Vorlage: ReisenSeite::dashboard()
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

$bezeichnungen = Status::bezeichnungen();
$kachel_texte  = array(
	'entwurf'     => array( __( 'Meine Entwürfe', 'hbaes-reisekostenabrechnung' ), __( 'noch nicht eingereicht', 'hbaes-reisekostenabrechnung' ) ),
	'eingereicht' => array( __( 'Meine eingereichten Reisen', 'hbaes-reisekostenabrechnung' ), __( 'warten auf Genehmigung', 'hbaes-reisekostenabrechnung' ) ),
	'genehmigen'  => array( __( 'Zu genehmigen', 'hbaes-reisekostenabrechnung' ), __( 'offene Anträge', 'hbaes-reisekostenabrechnung' ) ),
	'erstatten'   => array( __( 'Zu erstatten', 'hbaes-reisekostenabrechnung' ), __( 'genehmigt, noch nicht ausgezahlt', 'hbaes-reisekostenabrechnung' ) ),
	/* translators: %d: Jahr. */
	'erstattet'   => array( sprintf( __( 'Erstattet %d', 'hbaes-reisekostenabrechnung' ), $jahr ), $alle ? __( 'alle sichtbaren Reisen', 'hbaes-reisekostenabrechnung' ) : __( 'deine Reisen', 'hbaes-reisekostenabrechnung' ) ),
);

// Diagramm: 12 Monate, Skala mit runden Schritten.
$hoechster = max( $daten['monate'] );
$schritt   = 25.0;
if ( $hoechster > 0 ) {
	$basis = 10 ** floor( log10( $hoechster / 4 ) );
	foreach ( array( 1, 2, 2.5, 5, 10 ) as $faktor ) {
		$schritt = $faktor * $basis;
		if ( 4 * $schritt >= $hoechster ) {
			break;
		}
	}
}
$skala_max = 4 * $schritt;
$breite    = 520;
$hoehe     = 210;
$links_r   = 64;
$oben      = 16;
$unten     = 28;
$plot_b    = $breite - $links_r - 8;
$plot_h    = $hoehe - $oben - $unten;
$spalte    = $plot_b / 12;
$balken_b  = min( 28, $spalte - 8 );
$max_monat = $hoechster > 0 ? (int) array_search( $hoechster, $daten['monate'], true ) : 0;
?>
<div class="hbaes-rk-dashboard">
<div class="hbaes-rk-seitenkopf">
	<h1><?php echo esc_html( $titel ); ?></h1>
	<form method="get" action="<?php echo esc_url( $jahr_ziel ); ?>" class="hbaes-rk-jahrwahl">
		<?php foreach ( $versteckt as $name => $wert ) : ?>
			<?php if ( is_scalar( $wert ) ) : ?>
				<input type="hidden" name="<?php echo esc_attr( (string) $name ); ?>" value="<?php echo esc_attr( (string) $wert ); ?>">
			<?php endif; ?>
		<?php endforeach; ?>
		<label for="hbaes-rk-dashboard-jahr"><?php esc_html_e( 'Jahr', 'hbaes-reisekostenabrechnung' ); ?></label>
		<select id="hbaes-rk-dashboard-jahr" name="<?php echo esc_attr( $jahr_feld ); ?>">
			<?php foreach ( $jahre as $j ) : ?>
				<option value="<?php echo esc_attr( (string) $j ); ?>" <?php selected( $jahr, $j ); ?>><?php echo esc_html( (string) $j ); ?></option>
			<?php endforeach; ?>
		</select>
		<button type="submit" class="button"><?php esc_html_e( 'Anzeigen', 'hbaes-reisekostenabrechnung' ); ?></button>
	</form>
</div>
<?php if ( ! $frontend ) : ?>
	<hr class="wp-header-end">
<?php endif; ?>

<div class="hbaes-rk-kacheln">
	<?php foreach ( $kacheln as $art => $kachel ) : ?>
		<?php $link = $links[ $art ] ?? ''; ?>
		<section class="hbaes-rk-karte hbaes-rk-kachel hbaes-rk-kachel--<?php echo esc_attr( $art ); ?>">
			<h2 class="hbaes-rk-kachel-titel"><?php echo esc_html( $kachel_texte[ $art ][0] ); ?></h2>
			<p class="hbaes-rk-kachel-zahl"><?php echo esc_html( 'erstattet' === $art ? $this->geld( $kachel['summe'] ) : number_format_i18n( $kachel['anzahl'] ) ); ?></p>
			<p class="hbaes-rk-kachel-text">
				<?php
				if ( 'erstattet' === $art ) {
					/* translators: 1: Anzahl Reisen, 2: Kreis der Reisen. */
					echo esc_html( sprintf( _n( '%1$s Reise, %2$s', '%1$s Reisen, %2$s', $kachel['anzahl'], 'hbaes-reisekostenabrechnung' ), number_format_i18n( $kachel['anzahl'] ), $kachel_texte[ $art ][1] ) );
				} else {
					echo esc_html( $kachel_texte[ $art ][1] . ( $kachel['anzahl'] > 0 ? ' · ' . $this->geld( $kachel['summe'] ) : '' ) );
				}
				?>
			</p>
			<?php if ( '' !== $link ) : ?>
				<p class="hbaes-rk-kachel-link"><a href="<?php echo esc_url( $link ); ?>"><?php esc_html_e( 'Zur Liste', 'hbaes-reisekostenabrechnung' ); ?> <span aria-hidden="true">&rarr;</span></a></p>
			<?php endif; ?>
		</section>
	<?php endforeach; ?>
</div>

<div class="hbaes-rk-raster">
<section class="hbaes-rk-karte" aria-labelledby="rk-monate">
	<div class="hbaes-rk-karte-kopf">
		<h2 id="rk-monate">
			<?php
			/* translators: %d: Jahr. */
			echo esc_html( sprintf( __( 'Erstattet je Monat %d', 'hbaes-reisekostenabrechnung' ), $jahr ) );
			?>
		</h2>
		<span class="hbaes-rk-karte-betrag"><?php echo esc_html( $this->geld( $daten['summe'] ) ); ?></span>
	</div>
	<?php if ( 0 === $daten['anzahl'] ) : ?>
		<p class="hbaes-rk-leer">
			<?php
			/* translators: %d: Jahr. */
			echo esc_html( sprintf( __( 'Im Jahr %d wurde noch keine Reise erstattet.', 'hbaes-reisekostenabrechnung' ), $jahr ) );
			?>
		</p>
	<?php else : ?>
		<p class="description"><?php esc_html_e( 'Nach Datum der Erstattung, archivierte Reisen eingeschlossen.', 'hbaes-reisekostenabrechnung' ); ?></p>
		<svg class="hbaes-rk-diagramm" viewBox="0 0 <?php echo esc_attr( (string) $breite ); ?> <?php echo esc_attr( (string) $hoehe ); ?>" role="img" aria-labelledby="rk-monate">
			<?php for ( $i = 0; $i <= 4; $i++ ) : ?>
				<?php $y = $oben + $plot_h - $plot_h * $i / 4; ?>
				<line class="<?php echo 0 === $i ? 'achse' : 'raster'; ?>" x1="<?php echo esc_attr( (string) $links_r ); ?>" x2="<?php echo esc_attr( (string) ( $breite - 8 ) ); ?>" y1="<?php echo esc_attr( (string) $y ); ?>" y2="<?php echo esc_attr( (string) $y ); ?>" />
				<text class="skala" x="<?php echo esc_attr( (string) ( $links_r - 8 ) ); ?>" y="<?php echo esc_attr( (string) ( $y + 4 ) ); ?>" text-anchor="end"><?php echo esc_html( number_format_i18n( $schritt * $i, $schritt < 1 ? 2 : 0 ) . ' €' ); ?></text>
			<?php endfor; ?>
			<?php foreach ( $monate as $nr => $monat ) : ?>
				<?php
				$x  = $links_r + ( $nr - 1 ) * $spalte;
				$bx = $x + ( $spalte - $balken_b ) / 2;
				$h  = $skala_max > 0 ? $plot_h * $monat['betrag'] / $skala_max : 0;
				$y  = $oben + $plot_h - $h;
				$r  = min( 4, $h );
				?>
				<g class="hbaes-rk-balken" tabindex="0">
					<title><?php echo esc_html( $monat['lang'] . ': ' . $this->geld( $monat['betrag'] ) ); ?></title>
					<rect class="treffer" x="<?php echo esc_attr( (string) $x ); ?>" y="<?php echo esc_attr( (string) $oben ); ?>" width="<?php echo esc_attr( (string) $spalte ); ?>" height="<?php echo esc_attr( (string) $plot_h ); ?>" />
					<?php if ( $h > 0 ) : ?>
						<path class="wert" d="<?php echo esc_attr( sprintf( 'M%1$.1F,%2$.1F L%1$.1F,%3$.1F Q%1$.1F,%4$.1F %5$.1F,%4$.1F L%6$.1F,%4$.1F Q%7$.1F,%4$.1F %7$.1F,%3$.1F L%7$.1F,%2$.1F Z', $bx, $oben + $plot_h, $y + $r, $y, $bx + $r, $bx + $balken_b - $r, $bx + $balken_b ) ); ?>" />
					<?php endif; ?>
					<?php if ( $nr === $max_monat ) : ?>
						<text class="beschriftung" x="<?php echo esc_attr( (string) ( $bx + $balken_b / 2 ) ); ?>" y="<?php echo esc_attr( (string) max( 12, $y - 6 ) ); ?>" text-anchor="middle"><?php echo esc_html( $this->geld( $monat['betrag'] ) ); ?></text>
					<?php endif; ?>
					<text class="monat" x="<?php echo esc_attr( (string) ( $x + $spalte / 2 ) ); ?>" y="<?php echo esc_attr( (string) ( $hoehe - 8 ) ); ?>" text-anchor="middle"><?php echo esc_html( $monat['kurz'] ); ?></text>
				</g>
			<?php endforeach; ?>
		</svg>
		<details class="hbaes-rk-tabellenansicht">
			<summary><?php esc_html_e( 'Als Tabelle anzeigen', 'hbaes-reisekostenabrechnung' ); ?></summary>
			<table class="widefat striped">
				<thead><tr><th scope="col"><?php esc_html_e( 'Monat', 'hbaes-reisekostenabrechnung' ); ?></th><th scope="col" class="num"><?php esc_html_e( 'Erstattet', 'hbaes-reisekostenabrechnung' ); ?></th></tr></thead>
				<tbody>
					<?php foreach ( $monate as $monat ) : ?>
						<tr><td><?php echo esc_html( $monat['lang'] ); ?></td><td class="num"><?php echo esc_html( $this->geld( $monat['betrag'] ) ); ?></td></tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</details>
	<?php endif; ?>
</section>

<section class="hbaes-rk-karte" aria-labelledby="rk-kostenarten">
	<div class="hbaes-rk-karte-kopf">
		<h2 id="rk-kostenarten">
			<?php
			/* translators: %d: Jahr. */
			echo esc_html( sprintf( __( 'Nach Kostenart %d', 'hbaes-reisekostenabrechnung' ), $jahr ) );
			?>
		</h2>
	</div>
	<?php if ( $daten['summe'] <= 0 ) : ?>
		<p class="hbaes-rk-leer"><?php esc_html_e( 'Keine Beträge.', 'hbaes-reisekostenabrechnung' ); ?></p>
	<?php else : ?>
		<svg class="hbaes-rk-anteile" width="100%" height="14" aria-hidden="true" focusable="false">
			<?php $start = 0.0; ?>
			<?php foreach ( $kostenarten as $art => $eintrag ) : ?>
				<?php if ( $eintrag['betrag'] > 0 ) : ?>
					<rect class="hbaes-rk-serie--<?php echo esc_attr( $art ); ?>" x="<?php echo esc_attr( number_format( $start, 3, '.', '' ) ); ?>%" y="0" width="<?php echo esc_attr( number_format( $eintrag['anteil'], 3, '.', '' ) ); ?>%" height="14" rx="4"><title><?php echo esc_html( $eintrag['name'] . ': ' . $this->geld( $eintrag['betrag'] ) ); ?></title></rect>
					<?php $start += $eintrag['anteil']; ?>
				<?php endif; ?>
			<?php endforeach; ?>
		</svg>
		<ul class="hbaes-rk-anteil-liste">
			<?php foreach ( $kostenarten as $art => $eintrag ) : ?>
				<li>
					<span class="hbaes-rk-farbfeld hbaes-rk-serie--<?php echo esc_attr( $art ); ?>" aria-hidden="true"></span>
					<span class="hbaes-rk-anteil-name"><?php echo esc_html( $eintrag['name'] ); ?></span>
					<span class="num"><?php echo esc_html( $this->geld( $eintrag['betrag'] ) ); ?></span>
					<span class="num hbaes-rk-anteil-prozent"><?php echo esc_html( number_format_i18n( $eintrag['anteil'], 0 ) . ' %' ); ?></span>
				</li>
			<?php endforeach; ?>
		</ul>
	<?php endif; ?>
</section>
</div>

<section class="hbaes-rk-karte" aria-labelledby="rk-verlauf">
	<div class="hbaes-rk-karte-kopf"><h2 id="rk-verlauf"><?php esc_html_e( 'Letzte Aktivitäten', 'hbaes-reisekostenabrechnung' ); ?></h2></div>
	<?php if ( empty( $verlauf ) ) : ?>
		<p class="hbaes-rk-leer"><?php esc_html_e( 'Noch keine Statuswechsel.', 'hbaes-reisekostenabrechnung' ); ?></p>
	<?php else : ?>
		<ul class="hbaes-rk-verlauf">
			<?php foreach ( $verlauf as $eintrag ) : ?>
				<?php
				$reise = $eintrag['reise'];
				$zeit  = strtotime( $eintrag['zeitpunkt'] . ' UTC' );
				$wer   = $eintrag['benutzer_id'] > 0 ? $this->benutzername( $eintrag['benutzer_id'] ) : __( 'System', 'hbaes-reisekostenabrechnung' );
				$name  = sprintf( '#%d %s', (int) $reise->id, (string) $reise->zweck );
				?>
				<li>
					<span class="hbaes-rk-status hbaes-rk-status--<?php echo esc_attr( $eintrag['neu'] ); ?>"><?php echo esc_html( $bezeichnungen[ $eintrag['neu'] ] ?? $eintrag['neu'] ); ?></span>
					<span class="hbaes-rk-verlauf-text">
						<?php if ( $frontend ) : ?>
							<strong><?php echo esc_html( $name ); ?></strong>
						<?php else : ?>
							<a href="<?php echo esc_url( self::url( array( 'aktion' => 'ansehen', 'reise' => (int) $reise->id ) ) ); ?>"><strong><?php echo esc_html( $name ); ?></strong></a>
						<?php endif; ?>
						<span class="description">
							<?php
							/* translators: 1: Benutzer, 2: Zeitspanne (z. B. „3 Stunden“). */
							echo esc_html( sprintf( __( '%1$s · vor %2$s', 'hbaes-reisekostenabrechnung' ), $wer, human_time_diff( (int) $zeit ) ) );
							?>
						</span>
					</span>
				</li>
			<?php endforeach; ?>
		</ul>
	<?php endif; ?>
</section>
</div>
