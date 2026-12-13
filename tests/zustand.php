<?php
/**
 * Nur lesender Bericht über den Datenstand (Protokoll, Reisen, Testbenutzer, Tabellen, Belege, Backups).
 * Vor und nach Testläufen nützlich: studio wp eval-file tests/zustand.php
 *
 * @package HbaesReisekosten
 */

if ( ! defined( 'WP_CLI' ) ) {
	exit;
}
// Nur lesend: Zustand von Protokoll und Testdaten nach dem Testlauf.
global $wpdb;
$log = \Hbaes\Reisekosten\Plugin::instanz()->holen( \Hbaes\Reisekosten\Infrastruktur\Datenbank::class )->tabelle( 'log' );
echo 'Protokoll: ' . $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $log ) ) . ' Einträge, ältester ' . $wpdb->get_var( $wpdb->prepare( 'SELECT MIN(zeitpunkt) FROM %i', $log ) ) . ', MIN(id) ' . $wpdb->get_var( $wpdb->prepare( 'SELECT MIN(id) FROM %i', $log ) ) . PHP_EOL;
foreach ( $wpdb->get_results( $wpdb->prepare( 'SELECT id, zeitpunkt, bereich, nachricht FROM %i ORDER BY id LIMIT 5', $log ) ) as $z ) {
	echo "  #$z->id $z->zeitpunkt $z->bereich $z->nachricht" . PHP_EOL;
}
echo PHP_EOL . 'Reisen (alle, auch Papierkorb):' . PHP_EOL;
foreach ( $wpdb->get_results( $wpdb->prepare( 'SELECT id, benutzer_id, zweck, status, geloescht_am FROM %i ORDER BY id', \Hbaes\Reisekosten\Plugin::instanz()->holen( \Hbaes\Reisekosten\Infrastruktur\Datenbank::class )->tabelle( 'reisen' ) ) ) as $z ) {
	$u = get_userdata( (int) $z->benutzer_id );
	echo "  #$z->id " . ( $u ? $u->user_login : 'gelöschter Benutzer ' . $z->benutzer_id ) . " | $z->zweck | $z->status | gelöscht: " . ( $z->geloescht_am ?? '-' ) . PHP_EOL;
}
echo PHP_EOL . 'Benutzer rktest_*: ' . implode(
	', ',
	wp_list_pluck(
		get_users(
			array(
				'search'         => 'rktest_*',
				'search_columns' => array( 'user_login' ),
			)
		),
		'user_login'
	)
) . PHP_EOL;
foreach ( \Hbaes\Reisekosten\Infrastruktur\Datenbank::TABELLEN as $k ) {
	echo str_pad( $k, 16 ) . $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', \Hbaes\Reisekosten\Plugin::instanz()->holen( \Hbaes\Reisekosten\Infrastruktur\Datenbank::class )->tabelle( $k ) ) ) . PHP_EOL;
}
$belege = \Hbaes\Reisekosten\Plugin::instanz()->holen( \Hbaes\Reisekosten\Infrastruktur\Pfade::class )->belege_verzeichnis();
echo 'Dateien im Belegordner: ' . implode( ', ', array_map( fn( $p ) => substr( $p, strlen( $belege ) ), array_filter( (array) glob( $belege . '*/*' ) ) ) ) . PHP_EOL;
echo 'Backups: ' . implode( ', ', array_map( 'basename', array_filter( (array) glob( \Hbaes\Reisekosten\Plugin::instanz()->holen( \Hbaes\Reisekosten\Infrastruktur\Pfade::class )->backup_verzeichnis() . '*', GLOB_ONLYDIR ) ) ) ) . PHP_EOL;
