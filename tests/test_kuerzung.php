<?php
/**
 * Kürzung bei gestellten Mahlzeiten: je Mahlzeit Prozent der 24-Std.-Pauschale oder fester Betrag (Einstellung).
 * Berechnung, Mahlzeiten einer Reise und die Einstellungsseite (HTTP). Die Sätze werden am Ende zurückgesetzt.
 *
 * @package HbaesReisekosten
 */

require __DIR__ . '/bootstrap.php';

use Hbaes\Reisekosten\Reisen\Saetze;

global $wpdb;
$fehler = 0;
$t      = function ( string $text, bool $ok, string $info = '' ) use ( &$fehler ) {
	if ( ! $ok ) {
		++$fehler;
	}
	echo ( $ok ? 'OK     ' : 'FEHLER ' ) . $text . ( '' !== $info ? "  [$info]" : '' ) . PHP_EOL;
};

// Sätze sichern und immer zurücksetzen (vor dem Protokoll-Aufräumen des Sicherheitsnetzes, siehe unten).
$saetze_vorher = get_option( Saetze::OPTION );
$zuruecksetzen = function () use ( $saetze_vorher ) {
	static $erledigt = false;
	if ( ! $erledigt ) {
		$erledigt = true;
		update_option( Saetze::OPTION, $saetze_vorher );
	}
};
register_shutdown_function( $zuruecksetzen );
$setzen = function ( array $werte ) {
	update_option( Saetze::OPTION, array_merge( rk( Saetze::class )->alle(), $werte ) );
};

// Standard: Prozent wie bisher, Euro-Beträge mit den gesetzlichen Werten vorbelegt.
$std = rk( Saetze::class )->standard();
$t( 'Standard: Prozent aktiv, Euro-Werte 5,60/11,20/11,20', 0.0 === $std['kuerzung_fruehstueck_in_euro'] && 0.0 === $std['kuerzung_mittagessen_in_euro'] && 0.0 === $std['kuerzung_abendessen_in_euro'] && 5.6 === $std['kuerzung_fruehstueck_eur'] && 11.2 === $std['kuerzung_mittagessen_eur'] && 11.2 === $std['kuerzung_abendessen_eur'] );

$setzen(
	array(
		'verpflegung_24h'              => 28.0,
		'kuerzung_fruehstueck_pct'     => 20.0,
		'kuerzung_fruehstueck_in_euro' => 0.0,
		'kuerzung_mittagessen_pct'     => 40.0,
		'kuerzung_mittagessen_in_euro' => 0.0,
		'kuerzung_abendessen_pct'      => 40.0,
		'kuerzung_abendessen_in_euro'  => 0.0,
	)
);
$b = rk( \Hbaes\Reisekosten\Reisen\Berechnung::class );
$t( 'Prozent: Frühstück 5,60, F+M+A gedeckelt auf 28', 5.6 === $b->kuerzung( true, false, false, 28.0 ) && 28.0 === $b->kuerzung( true, true, true, 28.0 ) );

$setzen(
	array(
		'kuerzung_fruehstueck_eur'     => 4.0,
		'kuerzung_fruehstueck_in_euro' => 1.0,
		'kuerzung_abendessen_eur'      => 30.0,
		'kuerzung_abendessen_in_euro'  => 1.0,
	)
);
$t( 'Euro: Frühstück 4,00 statt 5,60', 4.0 === rk( Saetze::class )->kuerzung( 'fruehstueck' ) && 4.0 === $b->kuerzung( true, false, false, 28.0 ) );
$t( 'Gemischt: Frühstück 4,00 € + Mittagessen 40 % = 15,20', 15.2 === $b->kuerzung( true, true, false, 28.0 ) );
$t( 'Euro: Abendessen 30 € höchstens bis zur Tagespauschale 14', 14.0 === $b->kuerzung( false, false, true, 14.0 ) );

// Mahlzeiten einer Reise.
$alt = get_user_by( 'login', 'rktest_kuerzung' );
if ( $alt ) {
	wp_delete_user( $alt->ID );
}
$nutzer = wp_insert_user(
	array(
		'user_login' => 'rktest_kuerzung',
		'user_pass'  => wp_generate_password(),
		'role'       => 'hbaes_rk_nutzer',
	)
);
$reise  = rk( \Hbaes\Reisekosten\Reisen\ReiseService::class )->anlegen(
	array(
		'zweck'     => 'RKTEST Kürzung',
		'reiseziel' => 'Linz',
		'beginn'    => '2026-10-05T08:00',
		'ende'      => '2026-10-07T18:00',
	),
	$nutzer
);
$t( 'Reise angelegt', is_int( $reise ), is_wp_error( $reise ) ? $reise->get_error_message() : '' );
rk( \Hbaes\Reisekosten\Reisen\PositionService::class )->mahlzeiten_speichern(
	(int) $reise,
	array(
		'2026-10-06' => array(
			'fruehstueck' => true,
			'mittagessen' => true,
		),
	),
	$nutzer
);
$tage = rk( \Hbaes\Reisekosten\Reisen\ReiseRepository::class )->positionen( 'verpflegung', (int) $reise );
$t( 'Zwischentag F (4,00 €) + M (40 % = 11,20 €): Kürzung 15,20, Betrag 12,80', isset( $tage[1] ) && 15.2 === (float) $tage[1]->kuerzung && 12.8 === (float) $tage[1]->betrag, isset( $tage[1] ) ? $tage[1]->kuerzung . ' / ' . $tage[1]->betrag : '' );

// Einstellungsseite per HTTP (Reisekosten-Admin).
$admin = wp_insert_user(
	array(
		'user_login' => 'rktest_kuerzung_admin',
		'user_pass'  => wp_generate_password(),
		'role'       => 'hbaes_rk_admin',
	)
);
$ablauf  = time() + HOUR_IN_SECONDS;
$token   = WP_Session_Tokens::get_instance( $admin )->create( $ablauf );
$cookies = array(
	new WP_Http_Cookie(
		array(
			'name'  => AUTH_COOKIE,
			'value' => wp_generate_auth_cookie( $admin, $ablauf, 'auth', $token ),
		)
	),
	new WP_Http_Cookie(
		array(
			'name'  => LOGGED_IN_COOKIE,
			'value' => wp_generate_auth_cookie( $admin, $ablauf, 'logged_in', $token ),
		)
	),
);
$basis   = get_option( 'siteurl' );
$seite   = fn() => wp_remote_retrieve_body(
	wp_remote_get(
		$basis . '/wp-admin/admin.php?page=hbaes-reisekosten-einstellungen',
		array(
			'cookies' => $cookies,
			'timeout' => 60,
		)
	)
);
$neu_lesen = function (): array {
	wp_cache_delete( 'alloptions', 'options' );
	wp_cache_delete( Saetze::OPTION, 'options' );
	return (array) get_option( Saetze::OPTION );
};

$h = $seite();
$t(
	'Seite: je Mahlzeit Wahl Prozent/Euro, aktuelle Wahl markiert',
	(bool) preg_match( '#name="hbaes_reisekosten_saetze\[kuerzung_fruehstueck_in_euro\]" value="1"\s+checked#', $h )
		&& (bool) preg_match( '#name="hbaes_reisekosten_saetze\[kuerzung_mittagessen_in_euro\]" value="0"\s+checked#', $h )
		&& str_contains( $h, 'name="hbaes_reisekosten_saetze[kuerzung_mittagessen_eur]" value="11.20"' )
		&& str_contains( $h, 'id="hbaes-rk-kuerzung_fruehstueck_pct" name="hbaes_reisekosten_saetze[kuerzung_fruehstueck_pct]" value="20.00" min="0" max="100"' )
		&& str_contains( $h, '% der Pauschale für 24 Stunden' )
);

preg_match( '#name="_wpnonce" value="([a-f0-9]+)"#', $h, $m );
$formular = array(
	'option_page'      => 'hbaes_reisekosten_einstellungen',
	'action'           => 'update',
	'_wpnonce'         => $m[1] ?? '',
	'_wp_http_referer' => '/wp-admin/admin.php?page=hbaes-reisekosten-einstellungen',
);
foreach ( rk( Saetze::class )->alle() as $k => $v ) {
	$formular[ 'hbaes_reisekosten_saetze[' . $k . ']' ] = (string) $v;
}
$senden = function ( array $aenderungen ) use ( $formular, $basis, $cookies ) {
	$felder = $formular;
	foreach ( $aenderungen as $k => $v ) {
		$felder[ 'hbaes_reisekosten_saetze[' . $k . ']' ] = $v;
	}
	wp_remote_post(
		$basis . '/wp-admin/options.php',
		array(
			'cookies'     => $cookies,
			'redirection' => 0,
			'timeout'     => 60,
			'body'        => $felder,
		)
	);
};

$senden(
	array(
		'kuerzung_fruehstueck_in_euro' => '0',
		'kuerzung_abendessen_eur'      => '9,50',
		'kuerzung_abendessen_in_euro'  => '1',
	)
);
$s = $neu_lesen();
$t( 'Speichern: Frühstück zurück auf Prozent, Abendessen 9,50 €, Euro-Wert Frühstück bleibt', 0.0 === (float) $s['kuerzung_fruehstueck_in_euro'] && 4.0 === (float) $s['kuerzung_fruehstueck_eur'] && 9.5 === (float) $s['kuerzung_abendessen_eur'] && 1.0 === (float) $s['kuerzung_abendessen_in_euro'], wp_json_encode( $s ) );
$t( 'Berechnung folgt der Einstellung', 5.6 === rk( Saetze::class )->kuerzung( 'fruehstueck' ) && 9.5 === rk( Saetze::class )->kuerzung( 'abendessen' ) );

$senden(
	array(
		'kuerzung_abendessen_eur'  => '-1',
		'kuerzung_mittagessen_pct' => '150',
	)
);
$s = $neu_lesen();
$t( 'Ungültige Werte (negativer Betrag, über 100 %) werden nicht übernommen', 9.5 === (float) $s['kuerzung_abendessen_eur'] && 40.0 === (float) $s['kuerzung_mittagessen_pct'] );

$log = (string) $wpdb->get_var( $wpdb->prepare( "SELECT kontext FROM %i WHERE id > %d AND bereich = 'einstellungen' AND kontext LIKE %s ORDER BY id DESC LIMIT 1", $wpdb->prefix . 'hbaes_rk_log', $GLOBALS['rk_sicherung']['log'], '%kuerzung_abendessen_eur%' ) );
$t( 'Änderung protokolliert', str_contains( $log, '"neu":9.5' ), $log );

$bereinigt = rk( \Hbaes\Reisekosten\Admin\Einstellungen::class )->bereinigen( array( 'km_pkw' => '0.30' ) );
$t( 'bereinigen(): fehlende Kürzungswerte behalten den bisherigen Wert', 9.5 === $bereinigt['kuerzung_abendessen_eur'] && 1.0 === $bereinigt['kuerzung_abendessen_in_euro'] && 0.3 === $bereinigt['km_pkw'] );

WP_Session_Tokens::get_instance( $admin )->destroy_all();
$zuruecksetzen();

$dbg = WP_CONTENT_DIR . '/debug.log';
$t( 'Keine PHP-Warnungen im debug.log', ! file_exists( $dbg ) || ! preg_match( '/reisekosten/i', (string) file_get_contents( $dbg, false, null, max( 0, filesize( $dbg ) - 20000 ) ) ) );

echo PHP_EOL . ( $fehler ? "$fehler FEHLER" : 'Alle Prüfungen bestanden' ) . PHP_EOL;
