<?php
/**
 * Vorlage: Uebersicht::filterformular()
 *
 * Wird über vorlage() im Kontext der Seite eingebunden: $this ist die Seite,
 * die lokalen Variablen der Methode stehen zur Verfügung.
 *
 * @package HbaesReisekosten
 */

namespace Hbaes\Reisekosten\Admin;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Vorlage wird in einer Methode eingebunden, die Variablen sind lokal.

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<form method="get" action="<?php echo esc_url( $this->formular_ziel() ); ?>" class="hbaes-rk-filter">
	<?php $this->formular_felder( $slug ); ?>

	<label for="rk-filter-status" class="screen-reader-text"><?php esc_html_e( 'Status', 'hbaes-reisekostenabrechnung' ); ?></label>
	<select id="rk-filter-status" name="<?php echo esc_attr( $this->feldname( 'status' ) ); ?>">
		<option value=""><?php esc_html_e( 'Status: alle', 'hbaes-reisekostenabrechnung' ); ?></option>
		<?php foreach ( $status as $wert ) : ?>
			<option value="<?php echo esc_attr( $wert ); ?>" <?php selected( $filter['status'], $wert ); ?>><?php echo esc_html( $bezeichnungen[ $wert ] ?? $wert ); ?></option>
		<?php endforeach; ?>
	</select>

	<label for="rk-filter-jahr" class="screen-reader-text"><?php esc_html_e( 'Jahr', 'hbaes-reisekostenabrechnung' ); ?></label>
	<select id="rk-filter-jahr" name="<?php echo esc_attr( $this->feldname( 'jahr' ) ); ?>">
		<option value=""><?php esc_html_e( 'Jahr: alle', 'hbaes-reisekostenabrechnung' ); ?></option>
		<?php foreach ( $optionen['jahre'] as $jahr ) : ?>
			<option value="<?php echo esc_attr( (string) $jahr ); ?>" <?php selected( (int) $filter['jahr'], $jahr ); ?>><?php echo esc_html( (string) $jahr ); ?></option>
		<?php endforeach; ?>
	</select>

	<label for="rk-filter-antragsteller" class="screen-reader-text"><?php esc_html_e( 'Antragsteller', 'hbaes-reisekostenabrechnung' ); ?></label>
	<select id="rk-filter-antragsteller" name="<?php echo esc_attr( $this->feldname( 'antragsteller' ) ); ?>">
		<option value=""><?php esc_html_e( 'Antragsteller: alle', 'hbaes-reisekostenabrechnung' ); ?></option>
		<?php foreach ( $personen as $id => $name ) : ?>
			<option value="<?php echo esc_attr( (string) $id ); ?>" <?php selected( (int) $filter['antragsteller'], $id ); ?>><?php echo esc_html( $name ); ?></option>
		<?php endforeach; ?>
	</select>

	<button type="submit" class="button"><?php esc_html_e( 'Filtern', 'hbaes-reisekostenabrechnung' ); ?></button>
	<?php if ( '' !== $filter['status'] || $filter['jahr'] > 0 || $filter['antragsteller'] > 0 ) : ?>
		<a class="button-link" href="<?php echo esc_url( $this->liste_url( $slug ) ); ?>"><?php esc_html_e( 'Filter zurücksetzen', 'hbaes-reisekostenabrechnung' ); ?></a>
	<?php endif; ?>
</form>
