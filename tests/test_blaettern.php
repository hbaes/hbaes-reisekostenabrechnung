<?php
/**
 * Blättern: Einstellung „Einträge pro Seite“, Protokoll seitenweise mit Filtern (Log::suchen), Protokollseite per
 * HTTP, Tabellen mit data-pro-seite.
 *
 * Schreibt Protokolleinträge „RKTEST Blättern …“ in einen nicht vorhandenen Mandanten (keine echten Daten betroffen),
 * die rk_protokoll_aufraeumen() am Ende wieder entfernt.
 *
 * @package HbaesReisekosten
 */

use Hbaes\Reisekosten\Admin\Seitenweise;
use Hbaes\Reisekosten\Infrastruktur\Log;

require __DIR__ . '/bootstrap.php';
$fehler = 0;
$t      = function ( string $text, bool $ok, string $info = '' ) use ( &$fehler ) {
	if ( ! $ok ) {
		++$fehler;
	}
	echo ( $ok ? 'OK     ' : 'FEHLER ' ) . $text . ( '' !== $info ? "  [$info]" : '' ) . PHP_EOL;
};

// Einstellung.
$uid = wp_insert_user(
	array(
		'user_login' => 'rktest_blaettern',
		'user_pass'  => wp_generate_password(),
		'role'       => 'administrator',
	)
);
$t( 'Standard 20 Einträge je Seite', Seitenweise::STANDARD === Seitenweise::pro_seite( $uid ) );
update_user_meta( $uid, Seitenweise::OPTION, 2 );
$t( 'Zu kleiner Wert wird auf 5 angehoben', 5 === Seitenweise::pro_seite( $uid ) );
update_user_meta( $uid, Seitenweise::OPTION, 5000 );
$t( 'Zu großer Wert wird auf 500 begrenzt', 500 === Seitenweise::pro_seite( $uid ) );
$t( 'Ansicht anpassen: Filter gibt nur die eigene Option frei', 30 === Seitenweise::speichern( false, Seitenweise::OPTION, '30' ) && false === Seitenweise::speichern( false, 'andere_option', 30 ) );
$t( 'Ansicht anpassen: Filter begrenzt den Wert', 500 === Seitenweise::speichern( false, Seitenweise::OPTION, 9999 ) );

// Protokoll seitenweise in einem nicht vorhandenen Mandanten.
$mandant = 900000 + wp_rand( 1, 99999 );
$log     = rk( Log::class );
for ( $i = 1; $i <= 12; $i++ ) {
	if ( 0 === $i % 4 ) {
		$log->warnung( 'rktestb', sprintf( 'RKTEST Blättern Warnung %02d', $i ), array( 'mandant_id' => $mandant ) );
	} else {
		$log->info( 0 === $i % 3 ? 'rktesta' : 'rktestb', sprintf( 'RKTEST Blättern %02d', $i ), array( 'mandant_id' => $mandant ) );
	}
}
$seite1 = $log->suchen( array( $mandant ), array(), 1, 5 );
$seite3 = $log->suchen( array( $mandant ), array(), 3, 5 );
$t( 'Log::suchen: Anzahl aller Einträge', 12 === $seite1['anzahl'], (string) $seite1['anzahl'] );
$t( 'Log::suchen: Seite 1 mit 5, neueste zuerst', 5 === count( $seite1['eintraege'] ) && str_ends_with( $seite1['eintraege'][0]->nachricht, '12' ) );
$t( 'Log::suchen: Seite 3 mit 2, älteste zuletzt', 2 === count( $seite3['eintraege'] ) && str_ends_with( end( $seite3['eintraege'] )->nachricht, '01' ) );
$t( 'Log::suchen: Filter Stufe', 3 === $log->suchen( array( $mandant ), array( 'stufe' => Log::WARNUNG ), 1, 50 )['anzahl'] );
$t( 'Log::suchen: Filter Bereich', 3 === $log->suchen( array( $mandant ), array( 'bereich' => 'rktesta' ), 1, 50 )['anzahl'] );
$t( 'Log::suchen: Suche in der Meldung (auch mit %)', 1 === $log->suchen( array( $mandant ), array( 'text' => 'Blättern 07' ), 1, 50 )['anzahl'] && 0 === $log->suchen( array( $mandant ), array( 'text' => '%' ), 1, 50 )['anzahl'] );
$t( 'Log::suchen: anderer Mandant sieht nichts', 0 === $log->suchen( array( $mandant + 1 ), array(), 1, 50 )['anzahl'] );
$t( 'Log::bereiche', array( 'rktesta', 'rktestb' ) === $log->bereiche( array( $mandant ) ) );

// Protokollseite per HTTP (eigene Einstellung 5, Standard-Mandant mit echten Einträgen: nur Aufbau prüfen).
update_user_meta( $uid, Seitenweise::OPTION, 5 );
$basis   = untrailingslashit( get_option( 'siteurl' ) );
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
$holen   = function ( string $parameter ) use ( $basis, $cookies ): string {
	return wp_remote_retrieve_body(
		wp_remote_get(
			$basis . '/wp-admin/admin.php?page=hbaes-reisekosten-protokoll' . $parameter,
			array(
				'cookies' => $cookies,
				'timeout' => 60,
			)
		)
	);
};
$h      = $holen( '' );
$zeilen = substr_count( $h, '<tr data-stufe=' );
$t( 'Protokollseite: höchstens 5 Zeilen', $zeilen > 0 && $zeilen <= 5, "$zeilen Zeilen" );
$t( 'Protokollseite: Filterformular per GET mit Suche, Stufe, Bereich', str_contains( $h, 'name="s"' ) && str_contains( $h, 'name="stufe"' ) && str_contains( $h, 'name="bereich"' ) );
$t( 'Protokollseite: kein Hinweis „neueste 200“ mehr', ! str_contains( $h, 'neuesten 200' ) );
$h = $holen( '&stufe=quatsch&bereich=gibtsnicht&paged=99999' );
$t( 'Protokollseite: ungültige Filter und zu große Seite ohne Fehler', str_contains( $h, '</html>' ) && ! str_contains( $h, 'Fatal error' ) && ! str_contains( $h, 'Warning:' ) );

// Tabellen mit data-pro-seite (Meine Reisen).
$h = wp_remote_retrieve_body(
	wp_remote_get(
		$basis . '/wp-admin/admin.php?page=hbaes-reisekosten-meine',
		array(
			'cookies' => $cookies,
			'timeout' => 60,
		)
	)
);
$t( 'Meine Reisen: Tabelle blättert im Browser (data-pro-seite="5")', str_contains( $h, 'data-pro-seite="5"' ) );
$t( 'Texte der Seitennavigation eingebunden', str_contains( $h, 'hbaesRkTabellenTexte' ) );

echo PHP_EOL . ( $fehler ? $fehler . ' FEHLER' : 'Alles OK' ) . PHP_EOL;
exit( $fehler ? 1 : 0 );
