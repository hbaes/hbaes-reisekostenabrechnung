<?php
/**
 * Rauchtest: alle Admin-Seiten als Administrator (Testbenutzer) abrufen.
 *
 * @package HbaesReisekosten
 */

global $wpdb;
require __DIR__ . '/bootstrap.php';
$fehler  = 0;
$t       = function ( string $text, bool $ok, string $info = '' ) use ( &$fehler ) {
	if ( ! $ok ) {
		++$fehler;
	}
	echo ( $ok ? 'OK     ' : 'FEHLER ' ) . $text . ( '' !== $info ? "  [$info]" : '' ) . PHP_EOL;
};
$basis   = untrailingslashit( get_option( 'siteurl' ) );
$uid     = wp_insert_user(
	array(
		'user_login' => 'rktest_seiten',
		'user_pass'  => wp_generate_password(),
		'role'       => 'administrator',
	)
);
$ablauf  = time() + HOUR_IN_SECONDS;
$token   = WP_Session_Tokens::get_instance( $uid )->create( $ablauf );
$cookies = array(
	new WP_Http_Cookie(
		array(
			'name'  => AUTH_COOKIE,
			'value' => wp_generate_auth_cookie( $uid, $ablauf, 'auth', $token ),
		)
	),
	new WP_Http_Cookie(
		array(
			'name'  => LOGGED_IN_COOKIE,
			'value' => wp_generate_auth_cookie( $uid, $ablauf, 'logged_in', $token ),
		)
	),
);
// Eigene Testreise für die Detailseite.
$reise = rk( \Hbaes\Reisekosten\Reisen\ReiseService::class )->anlegen(
	array(
		'zweck'     => 'RKTEST Seitenaufruf',
		'reiseziel' => 'Linz',
		'beginn'    => '2026-11-10T07:00',
		'ende'      => '2026-11-11T18:00',
	),
	$uid
);
$t( 'Testreise angelegt', is_int( $reise ), is_wp_error( $reise ) ? $reise->get_error_message() : '' );
$seiten = array(
	'hbaes-reisekosten'                                   => 'Meine Reisen',
	'hbaes-reisekosten&aktion=ansehen&reise=' . $reise    => 'RKTEST Seitenaufruf',
	'hbaes-reisekosten&aktion=bearbeiten&reise=' . $reise => 'RKTEST Seitenaufruf',
	'hbaes-reisekosten-neu'                               => 'Neue Reise',
	'hbaes-reisekosten-genehmigen'                        => 'genehmigen',
	'hbaes-reisekosten-genehmigen&reiter=erledigt'        => 'genehmigen',
	'hbaes-reisekosten-erstatten'                         => 'erstatten',
	'hbaes-reisekosten-erstatten&reiter=erstattet'        => 'erstatten',
	'hbaes-reisekosten-uebersicht'                        => 'Übersicht',
	'hbaes-reisekosten-archiv'                            => 'Archiv',
	'hbaes-reisekosten-einstellungen'                     => 'Einstellungen',
	'hbaes-reisekosten-papierkorb'                        => 'Papierkorb',
	'hbaes-reisekosten-protokoll'                         => 'Protokoll',
	'hbaes-reisekosten-ueber'                             => 'Neu in Version ' . HBAES_REISEKOSTEN_VERSION,
);
foreach ( $seiten as $slug => $erwartet ) {
	$a      = wp_remote_get(
		$basis . '/wp-admin/admin.php?page=' . $slug,
		array(
			'cookies'     => $cookies,
			'redirection' => 0,
			'timeout'     => 60,
		)
	);
	$code   = wp_remote_retrieve_response_code( $a );
	$html   = wp_remote_retrieve_body( $a );
	$kaputt = str_contains( $html, 'kritischer Fehler' ) || str_contains( $html, 'critical error' ) || str_contains( $html, 'Fatal error' ) || str_contains( $html, 'Warning:' ) || str_contains( $html, 'Deprecated:' );
	$t( "Seite $slug", 200 === $code && ! $kaputt && str_contains( $html, $erwartet ) && str_contains( $html, '</html>' ), "HTTP $code" . ( $kaputt ? ' FEHLERTEXT' : '' ) );
}
echo PHP_EOL . ( $fehler ? "$fehler Fehler" : 'Alles OK' ) . PHP_EOL;
