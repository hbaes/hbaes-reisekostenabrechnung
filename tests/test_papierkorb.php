<?php
/**
 * Test Schema 9: Soft-Delete, Papierkorb, Wiederherstellen, endgültiges Löschen, Migration und Sperre.
 *
 * @package HbaesReisekosten
 */

global $wpdb;
require __DIR__ . '/bootstrap.php';
require_once ABSPATH . 'wp-admin/includes/user.php';
$fehler   = 0;
$t        = function ( string $text, bool $ok, string $info = '' ) use ( &$fehler ) {
	if ( ! $ok ) {
		++$fehler;
	}
	echo ( $ok ? 'OK     ' : 'FEHLER ' ) . $text . ( '' !== $info ? "  [$info]" : '' ) . PHP_EOL;
};
$tab      = rk( \Hbaes\Reisekosten\Infrastruktur\Datenbank::class )->tabelle( 'reisen' );
$log_tab  = rk( \Hbaes\Reisekosten\Infrastruktur\Datenbank::class )->tabelle( 'log' );
$log_max  = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COALESCE(MAX(id), 0) FROM %i', $log_tab ) );
$basis    = get_option( 'siteurl' );
$ablauf   = time() + HOUR_IN_SECONDS;
$benutzer = array();
$reisen   = array();
$alte_tab = array();

register_shutdown_function(
	function () use ( &$reisen, &$benutzer, &$alte_tab, $log_tab, $log_max, $tab ) {
		global $wpdb;
		foreach ( $reisen as $id ) {
			rk( \Hbaes\Reisekosten\Belege\BelegService::class )->endgueltig_loeschen( 'reise_id = %d', array( (int) $id ) );
			foreach ( \Hbaes\Reisekosten\Reisen\ReiseRepository::KOSTENARTEN as $k ) {
				$wpdb->delete( rk( \Hbaes\Reisekosten\Infrastruktur\Datenbank::class )->tabelle( $k ), array( 'reise_id' => (int) $id ) );
			}
			$wpdb->delete( $tab, array( 'id' => (int) $id ) );
		}
		foreach ( $alte_tab as $a ) {
			$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $a ) );
		}
		foreach ( $benutzer as $bb ) {
			WP_Session_Tokens::get_instance( $bb['id'] )->destroy_all();
			wp_delete_user( $bb['id'] );
		}
		delete_option( \Hbaes\Reisekosten\Installation\Schema::OPTION_SPERRE );
		$geloescht = (int) $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE id > %d', $log_tab, $log_max ) );
		echo 'Aufgeräumt: ' . count( $reisen ) . ' Reisen, ' . count( $benutzer ) . " Benutzer, $geloescht Protokolleinträge. Übrige Reisen: " . $wpdb->get_var( $wpdb->prepare( 'SELECT GROUP_CONCAT(id) FROM %i', $tab ) ) . PHP_EOL;
	}
);

foreach ( array(
	'anna' => 'hbaes_rk_nutzer',
	'gen'  => 'hbaes_rk_genehmiger',
	'adm'  => 'hbaes_rk_admin',
) as $k => $rolle ) {
	$alt = get_user_by( 'login', 'rktest_' . $k );
	if ( $alt ) {
		wp_delete_user( $alt->ID );
	}
	$uid            = wp_insert_user(
		array(
			'user_login'   => 'rktest_' . $k,
			'display_name' => 'RKTEST ' . ucfirst( $k ),
			'user_pass'    => wp_generate_password(),
			'role'         => $rolle,
		)
	);
	$token          = WP_Session_Tokens::get_instance( $uid )->create( $ablauf );
	$benutzer[ $k ] = array(
		'id'      => $uid,
		'cookies' => array(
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
		),
	);
}
$get   = fn( $wer, $pfad ) => wp_remote_get(
	$basis . $pfad,
	array(
		'cookies'     => $benutzer[ $wer ]['cookies'],
		'redirection' => 0,
		'timeout'     => 60,
	)
);
$post  = fn( $wer, $felder ) => wp_remote_post(
	$basis . '/wp-admin/admin-post.php',
	array(
		'cookies'     => $benutzer[ $wer ]['cookies'],
		'redirection' => 0,
		'timeout'     => 60,
		'body'        => $felder,
	)
);
$nonce = function ( string $wer, string $aktion ) use ( &$benutzer ) {
	$_COOKIE[ LOGGED_IN_COOKIE ] = $benutzer[ $wer ]['cookies'][1]->value;
	wp_set_current_user( $benutzer[ $wer ]['id'] );
	$n = wp_create_nonce( $aktion );
	wp_set_current_user( 0 );
	unset( $_COOKIE[ LOGGED_IN_COOKIE ] );
	return $n;
};
$roh   = fn( string $typ, int $id ) => $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', rk( \Hbaes\Reisekosten\Infrastruktur\Datenbank::class )->tabelle( $typ ), $id ) );
$an    = $benutzer['anna']['id'];
$P     = '/wp-admin/admin.php?page=hbaes-reisekosten-papierkorb';

// --- Schema ---
$t( 'Schema-Version aktuell', \Hbaes\Reisekosten\Installation\Schema::SCHEMA_VERSION === get_option( \Hbaes\Reisekosten\Installation\Schema::OPTION_SCHEMA ) );
$typ_id   = $wpdb->get_row( $wpdb->prepare( 'SHOW COLUMNS FROM %i LIKE %s', rk( \Hbaes\Reisekosten\Infrastruktur\Datenbank::class )->tabelle( 'spesen' ), 'reise_id' ) );
$typ_text = (string) ( $typ_id->Type ?? '' ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Spalte aus SHOW COLUMNS.
$t( 'reise_id ist int(11) ohne unsigned', 'int(11)' === strtolower( $typ_text ), $typ_text );
foreach ( \Hbaes\Reisekosten\Infrastruktur\Datenbank::TABELLEN as $k ) {
	$t( "geloescht_am in $k", null !== $wpdb->get_row( $wpdb->prepare( 'SHOW COLUMNS FROM %i LIKE %s', rk( \Hbaes\Reisekosten\Infrastruktur\Datenbank::class )->tabelle( $k ), 'geloescht_am' ) ) );
}
$t( 'Protokoll ohne geloescht_am', null === $wpdb->get_row( $wpdb->prepare( 'SHOW COLUMNS FROM %i LIKE %s', $log_tab, 'geloescht_am' ) ) );

// --- Testreise mit Positionen und Belegen ---
$r        = rk( \Hbaes\Reisekosten\Reisen\ReiseService::class )->anlegen(
	array(
		'zweck'     => 'RKTEST Papierkorb',
		'reiseziel' => 'Wien',
		'beginn'    => '2026-11-02 08:00',
		'ende'      => '2026-11-04 18:00',
	),
	$an
);
$reisen[] = $r;
$t( 'Reise angelegt', is_int( $r ) && $r > 0 );
$b1 = rk( \Hbaes\Reisekosten\Belege\BelegService::class )->ablegen( $r, rk_testdateien() . 'ticket.jpg', 'ticket.jpg', 'Ticket', $an );
$b2 = rk( \Hbaes\Reisekosten\Belege\BelegService::class )->ablegen( $r, rk_testdateien() . 'hotel.png', 'hotel.png', 'Hotel', $an );
$f  = rk( \Hbaes\Reisekosten\Reisen\PositionService::class )->position_speichern(
	'fahrtkosten',
	$r,
	array(
		'datum'          => '2026-11-02',
		'verkehrsmittel' => 'bahn',
		'strecke'        => 'Linz – Wien',
		'betrag'         => '40',
		'beleg_id'       => $b1,
	),
	$an
);
$s1 = rk( \Hbaes\Reisekosten\Reisen\PositionService::class )->position_speichern(
	'spesen',
	$r,
	array(
		'datum'     => '2026-11-02',
		'spesenart' => 'Startgeld',
		'betrag'    => '25',
	),
	$an
);
$s2 = rk( \Hbaes\Reisekosten\Reisen\PositionService::class )->position_speichern(
	'spesen',
	$r,
	array(
		'datum'     => '2026-11-02',
		'spesenart' => 'Parken',
		'betrag'    => '5',
		'beleg_id'  => $b2,
	),
	$an
);
$t( 'Positionen und Belege angelegt', is_int( $b1 ) && is_int( $b2 ) && is_int( $f ) && is_int( $s1 ) && is_int( $s2 ) );
$summe_voll = rk( \Hbaes\Reisekosten\Reisen\ReiseRepository::class )->summen( $r )['gesamt'];

// --- Einzelne Position löschen ---
$t( 'Spesen löschen', true === rk( \Hbaes\Reisekosten\Reisen\PositionService::class )->position_loeschen( 'spesen', $r, $s1, $an ) );
$t( 'Gelöschte Position nicht mehr lesbar', null === rk( \Hbaes\Reisekosten\Reisen\ReiseRepository::class )->position_holen( 'spesen', $s1 ) );
$t( 'Gelöschte Position noch in der Tabelle', null !== $roh( 'spesen', $s1 ) && null !== $roh( 'spesen', $s1 )->geloescht_am );
$t( 'Summe ohne gelöschte Position', abs( $summe_voll - 25 - rk( \Hbaes\Reisekosten\Reisen\ReiseRepository::class )->summen( $r )['gesamt'] ) < 0.001 );
$t( 'Liste ohne gelöschte Position', 1 === count( rk( \Hbaes\Reisekosten\Reisen\ReiseRepository::class )->positionen( 'spesen', $r ) ) );

// --- Einzelnen Beleg löschen ---
$pfad_b1 = rk( \Hbaes\Reisekosten\Belege\BelegService::class )->pfad( rk( \Hbaes\Reisekosten\Belege\BelegRepository::class )->holen( $b1 ) );
$t( 'Beleg löschen', true === rk( \Hbaes\Reisekosten\Belege\BelegService::class )->loeschen( $r, $b1, $an ) );
$t( 'Gelöschter Beleg nicht mehr lesbar', null === rk( \Hbaes\Reisekosten\Belege\BelegRepository::class )->holen( $b1 ) && 1 === count( rk( \Hbaes\Reisekosten\Belege\BelegRepository::class )->fuer_reise( $r ) ) );
$t( 'Datei des gelöschten Belegs bleibt bis zur Frist', null !== $pfad_b1 && is_file( $pfad_b1 ) );
$t( 'Verweis in der Fahrt entfernt', null === $roh( 'fahrtkosten', $f )->beleg_id );
$t(
	'Gelöschter Beleg nicht mehr zuordenbar',
	is_wp_error(
		rk( \Hbaes\Reisekosten\Reisen\PositionService::class )->position_speichern(
			'spesen',
			$r,
			array(
				'datum'     => '2026-11-02',
				'spesenart' => 'X',
				'betrag'    => '1',
				'beleg_id'  => $b1,
			),
			$an
		)
	)
);

// --- Verpflegungstage: verkürzen und wieder verlängern ---
$tage   = fn() => wp_list_pluck( rk( \Hbaes\Reisekosten\Reisen\ReiseRepository::class )->positionen( 'verpflegung', $r ), 'id', 'datum' );
$vorher = $tage();
$t( 'Drei Verpflegungstage', 3 === count( $vorher ) );
$kopf = array(
	'zweck'     => 'RKTEST Papierkorb',
	'reiseziel' => 'Wien',
	'beginn'    => '2026-11-02 08:00',
	'ende'      => '2026-11-03 18:00',
);
$t( 'Zeitraum verkürzen', true === rk( \Hbaes\Reisekosten\Reisen\ReiseService::class )->aktualisieren( $r, $kopf, $an ) );
$t( 'Letzter Tag im Papierkorb', 2 === count( $tage() ) && null !== $roh( 'verpflegung', $vorher['2026-11-04'] )->geloescht_am );
$kopf['ende'] = '2026-11-04 18:00';
$erg          = rk( \Hbaes\Reisekosten\Reisen\ReiseService::class )->aktualisieren( $r, $kopf, $an );
$t( 'Zeitraum wieder verlängern (kein Konflikt mit dem eindeutigen Schlüssel)', true === $erg, is_wp_error( $erg ) ? $erg->get_error_message() : '' );
$t( 'Tag wiederbelebt statt neu angelegt', $tage() === $vorher );
$summe_vor_loeschen = rk( \Hbaes\Reisekosten\Reisen\ReiseRepository::class )->summen( $r )['gesamt'];

// --- Ganze Reise löschen ---
$t( 'Reise löschen', true === rk( \Hbaes\Reisekosten\Reisen\ReiseService::class )->loeschen( $r, $an ) );
$t( 'Gelöschte Reise nicht mehr lesbar', null === rk( \Hbaes\Reisekosten\Reisen\ReiseRepository::class )->holen( $r ) && null !== rk( \Hbaes\Reisekosten\Reisen\ReiseRepository::class )->holen( $r, true ) );
$t( 'Nicht mehr in „Meine Reisen“', ! in_array( $r, array_map( 'intval', wp_list_pluck( rk( \Hbaes\Reisekosten\Reisen\ReiseRepository::class )->fuer_benutzer( $an ), 'id' ) ), true ) );
$t( 'Gelöscht von Anna', (int) $an === (int) $roh( 'reisen', $r )->geloescht_von );
$korb = wp_list_pluck( rk( \Hbaes\Reisekosten\Reisen\Papierkorb::class )->papierkorb(), 'summe', 'id' );
$t( 'Im Papierkorb mit Summe', isset( $korb[ $r ] ) && abs( (float) $korb[ $r ] - $summe_vor_loeschen ) < 0.001, (string) ( $korb[ $r ] ?? '-' ) );
$t(
	'Bearbeiten der gelöschten Reise abgelehnt',
	is_wp_error(
		rk( \Hbaes\Reisekosten\Reisen\PositionService::class )->position_speichern(
			'spesen',
			$r,
			array(
				'datum'     => '2026-11-02',
				'spesenart' => 'X',
				'betrag'    => '1',
			),
			$an
		)
	)
);

// --- Papierkorb-Seite und Rechte ---
$res = $get( 'adm', $P );
$t( 'Admin sieht den Papierkorb', 200 === wp_remote_retrieve_response_code( $res ) && str_contains( wp_remote_retrieve_body( $res ), 'RKTEST Papierkorb' ) );
$code = wp_remote_retrieve_response_code( $get( 'anna', $P ) );
$t( 'Nutzerin hat keinen Zugriff auf den Papierkorb', in_array( $code, array( 403, 404 ), true ), (string) $code );
$t( 'Nutzerin darf nicht wiederherstellen', is_wp_error( rk( \Hbaes\Reisekosten\Reisen\Papierkorb::class )->wiederherstellen( $r, $an ) ) );
$t( 'Genehmiger darf nicht wiederherstellen', is_wp_error( rk( \Hbaes\Reisekosten\Reisen\Papierkorb::class )->wiederherstellen( $r, $benutzer['gen']['id'] ) ) );

// --- Wiederherstellen per HTTP ---
$res = $post(
	'adm',
	array(
		'action'   => 'hbaes_rk_wiederherstellen',
		'reise_id' => $r,
		'_wpnonce' => $nonce( 'adm', 'hbaes_rk_wiederherstellen_' . $r ),
	)
);
$t( 'Wiederherstellen leitet weiter', 302 === wp_remote_retrieve_response_code( $res ) );
$t( 'Reise wieder da', null !== rk( \Hbaes\Reisekosten\Reisen\ReiseRepository::class )->holen( $r ) && null === $roh( 'reisen', $r )->geloescht_von );
$t( 'Summe wie vor dem Löschen', abs( rk( \Hbaes\Reisekosten\Reisen\ReiseRepository::class )->summen( $r )['gesamt'] - $summe_vor_loeschen ) < 0.001 );
$t( 'Vorher einzeln gelöschte Spesen bleiben gelöscht', null === rk( \Hbaes\Reisekosten\Reisen\ReiseRepository::class )->position_holen( 'spesen', $s1 ) );
$t( 'Vorher einzeln gelöschter Beleg bleibt gelöscht, der andere ist zurück', null === rk( \Hbaes\Reisekosten\Belege\BelegRepository::class )->holen( $b1 ) && null !== rk( \Hbaes\Reisekosten\Belege\BelegRepository::class )->holen( $b2 ) );
$t( 'Wiederherstellen protokolliert', (bool) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE id > %d AND nachricht LIKE %s', $log_tab, $log_max, '%aus dem Papierkorb wiederhergestellt%' ) ) );
$t( 'Erneut wiederherstellen schlägt fehl', is_wp_error( rk( \Hbaes\Reisekosten\Reisen\Papierkorb::class )->wiederherstellen( $r, $benutzer['adm']['id'] ) ) );

// --- Endgültig löschen nach der Frist ---
$r2       = rk( \Hbaes\Reisekosten\Reisen\ReiseService::class )->anlegen(
	array(
		'zweck'     => 'RKTEST Bleibt',
		'reiseziel' => 'Graz',
		'beginn'    => '2026-11-10 08:00',
		'ende'      => '2026-11-10 18:00',
	),
	$an
);
$reisen[] = $r2;
$s3       = rk( \Hbaes\Reisekosten\Reisen\PositionService::class )->position_speichern(
	'spesen',
	$r2,
	array(
		'datum'     => '2026-11-10',
		'spesenart' => 'Weg',
		'betrag'    => '3',
	),
	$an
);
rk( \Hbaes\Reisekosten\Reisen\PositionService::class )->position_loeschen( 'spesen', $r2, $s3, $an );
rk( \Hbaes\Reisekosten\Reisen\ReiseService::class )->loeschen( $r, $an );
$pfad_b2 = rk( \Hbaes\Reisekosten\Belege\BelegService::class )->pfad( $roh( 'belege', $b2 ) );

// Fremde Einträge im Papierkorb würden mitgelöscht: dann diesen Teil auslassen.
$fremd = 0;
foreach ( \Hbaes\Reisekosten\Infrastruktur\Datenbank::TABELLEN as $k ) {
	$spalte = 'reisen' === $k ? 'id' : 'reise_id';
	$fremd += (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE geloescht_am IS NOT NULL AND %i NOT IN (%d, %d)', rk( \Hbaes\Reisekosten\Infrastruktur\Datenbank::class )->tabelle( $k ), $spalte, $r, $r2 ) );
}
if ( $fremd > 0 ) {
	$t( "Endgültiges Löschen übersprungen ($fremd fremde Einträge im Papierkorb)", true );
} else {
	$t( 'Innerhalb der Frist wird nichts gelöscht', 0 === rk( \Hbaes\Reisekosten\Reisen\Papierkorb::class )->papierkorb_leeren() );
	$anzahl = rk( \Hbaes\Reisekosten\Reisen\Papierkorb::class )->papierkorb_leeren( time() + 31 * DAY_IN_SECONDS );
	$t( 'Nach der Frist endgültig gelöscht', $anzahl > 0, (string) $anzahl );
	$rest = 0;
	foreach ( \Hbaes\Reisekosten\Reisen\ReiseRepository::KOSTENARTEN as $k ) {
		$rest += (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE reise_id = %d', rk( \Hbaes\Reisekosten\Infrastruktur\Datenbank::class )->tabelle( $k ), $r ) );
	}
	$rest += (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE reise_id = %d', rk( \Hbaes\Reisekosten\Infrastruktur\Datenbank::class )->tabelle( 'belege' ), $r ) );
	$t( 'Reise samt allen Zeilen weg', null === $roh( 'reisen', $r ) && 0 === $rest, (string) $rest );
	$t( 'Belegdateien gelöscht', null !== $pfad_b1 && ! is_file( $pfad_b1 ) && null !== $pfad_b2 && ! is_file( $pfad_b2 ) );
	$t( 'Einzeln gelöschte Spesen einer bestehenden Reise weg, Reise bleibt', null === $roh( 'spesen', $s3 ) && null !== rk( \Hbaes\Reisekosten\Reisen\ReiseRepository::class )->holen( $r2 ) );
	$t( 'Leeren protokolliert', (bool) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE id > %d AND bereich = %s', $log_tab, $log_max, 'papierkorb' ) ) );
	$bestand = rk_bestehende_reise();
	if ( $bestand ) {
		$t( "Bestehende Reise #{$bestand->id} unverändert", null !== rk( \Hbaes\Reisekosten\Reisen\ReiseRepository::class )->holen( (int) $bestand->id ) );
	}
}

// --- Migration: Protokoll mit vorhandenen Einträgen, Fachtabelle mit Daten ---
// Nur wenn es die alten Tabellen nicht schon gibt: Sie werden am Ende wieder gelöscht.
$alt_log    = rk( \Hbaes\Reisekosten\Infrastruktur\Datenbank::class )->alte_tabelle( 'log' );
$alt_spesen = rk( \Hbaes\Reisekosten\Infrastruktur\Datenbank::class )->alte_tabelle( 'spesen' );
if ( rk( \Hbaes\Reisekosten\Infrastruktur\Datenbank::class )->existiert( $alt_log ) || rk( \Hbaes\Reisekosten\Infrastruktur\Datenbank::class )->existiert( $alt_spesen ) ) {
	echo 'ÜBERSPRUNGEN Migrationstest: Alte Tabellen ({prefix}rk_…) sind vorhanden.' . PHP_EOL;
} else {
	$alte_tab = array( $alt_log, $alt_spesen );
	$wpdb->query( $wpdb->prepare( "CREATE TABLE %i ( id bigint(20) unsigned NOT NULL AUTO_INCREMENT, zeitpunkt datetime NOT NULL, stufe varchar(10) NOT NULL DEFAULT 'info', bereich varchar(50) NOT NULL DEFAULT '', nachricht text NOT NULL, kontext longtext, benutzer_id bigint(20) unsigned NOT NULL DEFAULT 0, PRIMARY KEY (id) )", $alt_log ) );
	$wpdb->insert(
		$alt_log,
		array(
			'id'        => 1,
			'zeitpunkt' => '2026-01-01 00:00:00',
			'nachricht' => 'RKTEST alt 1',
		)
	);
	$wpdb->insert(
		$alt_log,
		array(
			'id'        => 2,
			'zeitpunkt' => '2026-01-01 00:00:01',
			'nachricht' => 'RKTEST alt 2',
		)
	);
	$t( 'Migration Protokoll gelingt', true === rk( \Hbaes\Reisekosten\Installation\Migration::class )->tabellen_migrieren() );
	$t( 'Alte Protokolltabelle entfernt', ! rk( \Hbaes\Reisekosten\Infrastruktur\Datenbank::class )->existiert( $alt_log ) );
	$t( 'Alte Einträge mit neuen IDs übernommen', 2 === (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE id > %d AND nachricht LIKE %s', $log_tab, $log_max, 'RKTEST alt %' ) ) );

	$wpdb->query( $wpdb->prepare( "CREATE TABLE %i ( id bigint(20) unsigned NOT NULL AUTO_INCREMENT, reise_id bigint(20) unsigned NOT NULL, spesenart varchar(255) NOT NULL DEFAULT '', betrag decimal(10,2) NOT NULL DEFAULT 0.00, beleg_id bigint(20) unsigned DEFAULT NULL, PRIMARY KEY (id) )", $alt_spesen ) );
	$wpdb->insert(
		$alt_spesen,
		array(
			'reise_id'  => $r2,
			'spesenart' => 'RKTEST alt',
			'betrag'    => 1,
		)
	);
	rk( \Hbaes\Reisekosten\Reisen\PositionService::class )->position_speichern(
		'spesen',
		$r2,
		array(
			'datum'     => '2026-11-10',
			'spesenart' => 'Neu',
			'betrag'    => '2',
		),
		$an
	);
	$t( 'Migration bricht bei befüllter Zieltabelle ab', false === rk( \Hbaes\Reisekosten\Installation\Migration::class )->tabellen_migrieren() );
	$t( 'Alte Tabelle bleibt dann erhalten', rk( \Hbaes\Reisekosten\Infrastruktur\Datenbank::class )->existiert( $alt_spesen ) );
	$t( 'Abbruch protokolliert', (bool) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE id > %d AND stufe = 'fehler' AND nachricht LIKE %s", $log_tab, $log_max, '%enthält bereits Daten%' ) ) );
	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $alt_spesen ) );
}

// --- Sperre gegen parallele Schema-Aktualisierung ---
update_option( \Hbaes\Reisekosten\Installation\Schema::OPTION_SCHEMA, '8', false );
add_option( \Hbaes\Reisekosten\Installation\Schema::OPTION_SPERRE, time(), '', false );
rk( \Hbaes\Reisekosten\Installation\Schema::class )->schema_pruefen();
$t( 'Gesperrt: keine Aktualisierung', '8' === get_option( \Hbaes\Reisekosten\Installation\Schema::OPTION_SCHEMA ) );
update_option( \Hbaes\Reisekosten\Installation\Schema::OPTION_SPERRE, time() - 600, false );
rk( \Hbaes\Reisekosten\Installation\Schema::class )->schema_pruefen();
$t( 'Verwaiste Sperre wird übernommen', \Hbaes\Reisekosten\Installation\Schema::SCHEMA_VERSION === get_option( \Hbaes\Reisekosten\Installation\Schema::OPTION_SCHEMA ) && false === get_option( \Hbaes\Reisekosten\Installation\Schema::OPTION_SPERRE ) );

echo PHP_EOL . ( 0 === $fehler ? 'ALLE TESTS BESTANDEN' : "$fehler FEHLER" ) . PHP_EOL;
