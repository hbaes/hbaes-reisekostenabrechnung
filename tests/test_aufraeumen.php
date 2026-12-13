<?php
/**
 * Wartung: Schema, Cron und Aufräumen alter Backups (Backup::aufraeumen()).
 *
 * Arbeitet im echten Backup-Ordner und läuft deshalb nur, wenn dort keine echten Backups liegen
 * (sonst würde aufraeumen() sie mit dem festen Testdatum löschen).
 *
 * @package HbaesReisekosten
 */

global $wpdb;
require __DIR__ . '/bootstrap.php';
$fehler = 0;
$t      = function ( string $text, bool $ok, string $info = '' ) use ( &$fehler ) {
	if ( ! $ok ) {
		++$fehler;
	}
	echo ( $ok ? 'OK     ' : 'FEHLER ' ) . $text . ( '' !== $info ? "  [$info]" : '' ) . PHP_EOL;
};

$t( 'Schema-Version aktuell', \Hbaes\Reisekosten\Installation\Schema::SCHEMA_VERSION === (string) get_option( \Hbaes\Reisekosten\Installation\Schema::OPTION_SCHEMA ) );
$t( 'Protokolltabelle vorhanden', rk( \Hbaes\Reisekosten\Infrastruktur\Datenbank::class )->existiert( rk( \Hbaes\Reisekosten\Infrastruktur\Datenbank::class )->tabelle( 'log' ) ) );
$t( 'Wartungs-Cron täglich geplant', wp_next_scheduled( \Hbaes\Reisekosten\Installation\Wartung::CRON_HOOK ) && 'daily' === wp_get_schedule( \Hbaes\Reisekosten\Installation\Wartung::CRON_HOOK ) );

$basis     = rk( \Hbaes\Reisekosten\Infrastruktur\Pfade::class )->backup_verzeichnis();
$backup    = rk( \Hbaes\Reisekosten\Installation\Backup::class );
$ordner    = fn() => array_map( 'basename', array_filter( (array) glob( $basis . '*', GLOB_ONLYDIR ) ) );
$vorhanden = $ordner();
if ( array() !== $vorhanden ) {
	echo 'ÜBERSPRUNGEN Aufräumen der Backups: Im Backup-Ordner liegen bereits Ordner (' . implode( ', ', $vorhanden ) . ').' . PHP_EOL;
	exit( $fehler ? 1 : 0 );
}

$angelegt  = array();
$anlegen   = function ( array $namen ) use ( $basis, &$angelegt ) {
	foreach ( $namen as $n ) {
		$angelegt[] = $n;
		wp_mkdir_p( $basis . $n );
		file_put_contents( $basis . $n . '/daten.json', '{"test":true}' );
	}
};
$entfernen = function () use ( $basis, &$angelegt ) {
	foreach ( array_unique( $angelegt ) as $n ) {
		if ( is_dir( $basis . $n ) ) {
			array_map( 'unlink', glob( $basis . $n . '/*' ) );
			rmdir( $basis . $n );
		}
	}
};
register_shutdown_function( $entfernen );
$jetzt = strtotime( '2026-12-11 12:00:00 UTC' );

// 1. Zwei alte, ein neues Backup und ein fremder Ordner.
$anlegen( array( '20261001-120000', '20261020-120000-wiederhergestellt', '20261205-120000', 'manuell' ) );
$geloescht = $backup->aufraeumen( $jetzt );
$rest      = $ordner();
sort( $rest );
$t( 'Alte Backups gelöscht, neues und fremder Ordner bleiben', 2 === $geloescht && array( '20261205-120000', 'manuell' ) === $rest, "$geloescht gelöscht, übrig: " . implode( ', ', $rest ) );

// 2. Nur alte Backups: das neueste bleibt.
$entfernen();
$angelegt = array();
$anlegen( array( '20260901-080000', '20261010-080000-wiederhergestellt' ) );
$geloescht = $backup->aufraeumen( $jetzt );
$t( 'Neuestes Backup bleibt, auch wenn es alt ist', 1 === $geloescht && array( '20261010-080000-wiederhergestellt' ) === $ordner(), "$geloescht gelöscht, übrig: " . implode( ', ', $ordner() ) );

// 3. Grenzfall: genau 30 Tage alt bleibt.
$anlegen( array( '20261111-120000', '20261211-110000' ) );
$geloescht = $backup->aufraeumen( $jetzt );
$rest      = $ordner();
sort( $rest );
$t( 'Backup genau 30 Tage alt bleibt', 1 === $geloescht && array( '20261111-120000', '20261211-110000' ) === $rest, "$geloescht gelöscht, übrig: " . implode( ', ', $rest ) );

$t( 'Löschen protokolliert', 4 === (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE id > %d AND bereich = %s', rk( \Hbaes\Reisekosten\Infrastruktur\Datenbank::class )->tabelle( 'log' ), $GLOBALS['rk_sicherung']['log'], 'backup' ) ) );

$entfernen();
$t( 'Testordner entfernt', array() === $ordner() );
