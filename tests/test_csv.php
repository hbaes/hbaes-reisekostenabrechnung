<?php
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

// Aufräumen auch nach einem Abbruch.
register_shutdown_function(
	function () use ( &$reisen, &$benutzer, $log_tab, $log_max, $tab ) {
		global $wpdb;
		foreach ( $reisen as $id ) {
			rk( \Hbaes\Reisekosten\Belege\BelegService::class )->endgueltig_loeschen( 'reise_id = %d', array( (int) $id ) );
			foreach ( array( 'fahrtkosten', 'verpflegung', 'uebernachtungen', 'spesen' ) as $k ) {
				$wpdb->delete( rk( \Hbaes\Reisekosten\Infrastruktur\Datenbank::class )->tabelle( $k ), array( 'reise_id' => (int) $id ) );
			}
			$wpdb->delete( $tab, array( 'id' => (int) $id ) );
		}
		foreach ( $benutzer as $bb ) {
			WP_Session_Tokens::get_instance( $bb['id'] )->destroy_all();
			wp_delete_user( $bb['id'] );
		}
		$geloescht = (int) $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE id > %d', $log_tab, $log_max ) );
		echo 'Aufgeräumt: ' . count( $reisen ) . ' Reisen, ' . count( $benutzer ) . " Benutzer, $geloescht Protokolleinträge aus dem Test. Übrige Reisen: " . $wpdb->get_var( $wpdb->prepare( 'SELECT GROUP_CONCAT(id) FROM %i', $tab ) ) . PHP_EOL;
	}
);

foreach ( array(
	'anna' => 'hbaes_rk_nutzer',
	'bert' => 'hbaes_rk_nutzer',
	'gen'  => 'hbaes_rk_genehmiger',
	'abr'  => 'hbaes_rk_abrechnung',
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
$html  = fn( $wer, $pfad ) => wp_remote_retrieve_body( $get( $wer, $pfad ) );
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
$hat   = fn( string $h, int $id ) => str_contains( $h, '>#' . $id . '<' );
$U     = '/wp-admin/admin.php?page=hbaes-reisekosten-uebersicht';
$A     = '/wp-admin/admin.php?page=hbaes-reisekosten-archiv';

// Testreisen anlegen.
$an  = $benutzer['anna']['id'];
$be  = $benutzer['bert']['id'];
$ge  = $benutzer['gen']['id'];
$ab  = $benutzer['abr']['id'];
$neu = function ( string $zweck, int $wer, string $beginn, string $ende ) use ( &$reisen, $t ) {
	$id = rk( \Hbaes\Reisekosten\Reisen\ReiseService::class )->anlegen(
		array(
			'zweck'     => 'RKTEST ' . $zweck,
			'reiseziel' => 'Linz',
			'beginn'    => $beginn,
			'ende'      => $ende,
		),
		$wer
	);
	if ( is_wp_error( $id ) ) {
		$t( "Reise $zweck anlegen", false, $id->get_error_message() );
		return 0;
	}
	$reisen[] = $id;
	return $id;
};
$r1  = $neu( 'Anna 2025 erstattet', $an, '2025-03-10 08:00', '2025-03-10 18:00' );
rk( \Hbaes\Reisekosten\Reisen\PositionService::class )->position_speichern(
	'fahrtkosten',
	$r1,
	array(
		'datum'          => '2025-03-10',
		'verkehrsmittel' => 'bahn',
		'strecke'        => 'Linz – Wels',
		'betrag'         => '40,00',
	),
	$an
);
rk( \Hbaes\Reisekosten\Reisen\ReiseService::class )->status_wechseln( $r1, 'eingereicht', $an );
rk( \Hbaes\Reisekosten\Reisen\ReiseService::class )->status_wechseln( $r1, 'genehmigt', $ge );
rk( \Hbaes\Reisekosten\Reisen\ReiseService::class )->status_wechseln( $r1, 'erstattet', $ab, '', array( 'erstattet_auf' => 'ueberweisung' ) );
$r2 = $neu( 'Bert 2025 abgelehnt', $be, '2025-06-02 08:00', '2025-06-02 17:00' );
rk( \Hbaes\Reisekosten\Reisen\ReiseService::class )->status_wechseln( $r2, 'eingereicht', $be );
rk( \Hbaes\Reisekosten\Reisen\ReiseService::class )->status_wechseln( $r2, 'abgelehnt', $ge, 'Nicht dienstlich.' );
$r3 = $neu( 'Anna 2025 genehmigt', $an, '2025-11-20 08:00', '2025-11-20 18:00' );
rk( \Hbaes\Reisekosten\Reisen\PositionService::class )->position_speichern(
	'fahrtkosten',
	$r3,
	array(
		'datum'          => '2025-11-20',
		'verkehrsmittel' => 'bahn',
		'strecke'        => 'Linz – Graz',
		'betrag'         => '60,50',
	),
	$an
);
rk( \Hbaes\Reisekosten\Reisen\ReiseService::class )->status_wechseln( $r3, 'eingereicht', $an );
rk( \Hbaes\Reisekosten\Reisen\ReiseService::class )->status_wechseln( $r3, 'genehmigt', $ge );
$r4 = $neu( 'Bert 2026 eingereicht', $be, '2026-02-05 08:00', '2026-02-05 18:00' );
rk( \Hbaes\Reisekosten\Reisen\ReiseService::class )->status_wechseln( $r4, 'eingereicht', $be );
$r5 = $neu( 'Anna 2026 Entwurf', $an, '2026-04-01 08:00', '2026-04-01 18:00' );
$r6 = $neu( 'Bert 2024 erstattet', $be, '2024-09-09 08:00', '2024-09-09 18:00' );
rk( \Hbaes\Reisekosten\Reisen\ReiseService::class )->status_wechseln( $r6, 'eingereicht', $be );
rk( \Hbaes\Reisekosten\Reisen\ReiseService::class )->status_wechseln( $r6, 'genehmigt', $ge );
rk( \Hbaes\Reisekosten\Reisen\ReiseService::class )->status_wechseln( $r6, 'erstattet', $ab, '', array( 'erstattet_auf' => 'bar' ) );
$t( 'Testreisen im richtigen Status', 'erstattet' === rk( \Hbaes\Reisekosten\Reisen\ReiseRepository::class )->holen( $r1 )->status && 'abgelehnt' === rk( \Hbaes\Reisekosten\Reisen\ReiseRepository::class )->holen( $r2 )->status && 'genehmigt' === rk( \Hbaes\Reisekosten\Reisen\ReiseRepository::class )->holen( $r3 )->status && 'eingereicht' === rk( \Hbaes\Reisekosten\Reisen\ReiseRepository::class )->holen( $r4 )->status && 'erstattet' === rk( \Hbaes\Reisekosten\Reisen\ReiseRepository::class )->holen( $r6 )->status );

// 52 eingereichte Reisen 2023 für die Seitennavigation (direkt, ohne Positionen).
for ( $i = 1; $i <= 52; $i++ ) {
	$wpdb->insert(
		$tab,
		array(
			'benutzer_id'    => $be,
			'zweck'          => 'RKTEST Masse ' . $i,
			'reiseziel'      => 'Steyr',
			'beginn'         => sprintf( '2023-05-%02d 08:00:00', 1 + $i % 28 ),
			'ende'           => sprintf( '2023-05-%02d 18:00:00', 1 + $i % 28 ),
			'status'         => 'eingereicht',
			'eingereicht_am' => '2023-06-01 10:00:00',
			'erstellt_am'    => '2023-05-01 10:00:00',
			'geaendert_am'   => '2023-05-01 10:00:00',
		)
	);
	$reisen[] = (int) $wpdb->insert_id;
}

$sum = fn( array $ids ) => array_sum( array_map( fn( $id ) => rk( \Hbaes\Reisekosten\Reisen\ReiseRepository::class )->summen( $id )['gesamt'], $ids ) );

// Sonderzeichen und Formel-Versuch im Freitext.
$r7 = $neu( 'X', $an, '2025-08-01 08:00', '2025-08-01 18:00' );
$wpdb->update(
	$tab,
	array(
		'zweck'     => '=HYPERLINK("http://x";"klick")',
		'reiseziel' => 'Wien; "Zentrum"',
	),
	array( 'id' => $r7 )
);
rk( \Hbaes\Reisekosten\Reisen\ReiseService::class )->status_wechseln( $r7, 'eingereicht', $an );

// CSV holen: Link aus der Seite lesen.
$csv_link = function ( string $wer, string $pfad ) use ( $html ) {
	preg_match( '#href="([^"]*action=hbaes_rk_csv[^"]*)"#', $html( $wer, $pfad ), $m );
	return isset( $m[1] ) ? html_entity_decode( $m[1] ) : '';
};
$laden    = fn( string $wer, string $url ) => wp_remote_get(
	$url,
	array(
		'cookies'     => $benutzer[ $wer ]['cookies'],
		'redirection' => 0,
		'timeout'     => 60,
	)
);
$zeilen   = function ( string $body ) {
	$body = preg_replace( '/^\xEF\xBB\xBF/', '', $body );
	$h    = fopen( 'php://temp', 'r+' );
	fwrite( $h, $body );
	rewind( $h );
	$z = array();
	$r = fgetcsv( $h, null, ';', '"', '' );
	while ( false !== $r ) {
		$z[] = $r;
		$r   = fgetcsv( $h, null, ';', '"', '' );
	}
	return $z;
};
$hat_id   = fn( array $z, int $id ) => in_array( (string) $id, array_column( $z, 0 ), true );

$link = $csv_link( 'gen', $U . '&jahr=2025' );
$t( 'Übersicht: Button „CSV exportieren“ mit Filtern', str_contains( $link, 'bereich=uebersicht' ) && str_contains( $link, 'jahr=2025' ) && str_contains( $link, '_wpnonce=' ), $link );
$r = $laden( 'gen', $link );
$b = wp_remote_retrieve_body( $r );
$t( 'HTTP 200, text/csv, Download mit Dateiname', 200 === wp_remote_retrieve_response_code( $r ) && str_starts_with( (string) wp_remote_retrieve_header( $r, 'content-type' ), 'text/csv' ) && str_contains( (string) wp_remote_retrieve_header( $r, 'content-disposition' ), 'reisekosten-uebersicht-2025-' ), wp_remote_retrieve_header( $r, 'content-disposition' ) );
$t( 'UTF-8-BOM vorhanden', str_starts_with( $b, "\xEF\xBB\xBF" ) );
$z = $zeilen( $b );
$t( 'Kopfzeile mit 22 Spalten, Semikolon', 22 === count( $z[0] ?? array() ) && 'Nr.' === $z[0][0] && 'Mitreisende' === $z[0][4] && 'Dauer (Std.)' === $z[0][7] && 'Erstattet auf' === $z[0][14] && 'Erstattung Bemerkung' === $z[0][15] && 'Spesen (EUR)' === $z[0][20] && 'Summe (EUR)' === $z[0][21], implode( '|', $z[0] ?? array() ) );
$t( 'Genehmiger 2025: r1, r2, r3, r7 (4 Zeilen)', 5 === count( $z ) && $hat_id( $z, $r1 ) && $hat_id( $z, $r2 ) && $hat_id( $z, $r3 ) && $hat_id( $z, $r7 ), ( count( $z ) - 1 ) . ' Zeilen' );
$z1 = current( array_filter( $z, fn( $r ) => (string) $r1 === $r[0] ) );
$s1 = rk( \Hbaes\Reisekosten\Reisen\ReiseRepository::class )->summen( $r1 );
$t( 'r1: Status, Datum, Personen, Erstattet auf, Beträge je Kostenart', $z1 && 'Erstattet' === $z1[8] && '10.03.2025 08:00' === $z1[5] && '10,00' === $z1[7] && 'RKTEST Gen' === $z1[11] && 'RKTEST Abr' === $z1[13] && 'Überweisung (Konto)' === $z1[14] && '' === $z1[15] && '40,00' === $z1[17] && '0,00' === $z1[20] && number_format( $s1['gesamt'], 2, ',', '' ) === $z1[21], implode( '|', (array) $z1 ) );
$z7 = current( array_filter( $z, fn( $r ) => (string) $r7 === $r[0] ) );
$t( 'Formel-Schutz und Sonderzeichen (; und ")', $z7 && "'=HYPERLINK(\"http://x\";\"klick\")" === $z7[2] && 'Wien; "Zentrum"' === $z7[3], implode( '|', (array) $z7 ) );

$link = $csv_link( 'gen', $U . '&jahr=2023' );
$z    = $zeilen( wp_remote_retrieve_body( $laden( 'gen', $link ) ) );
$t( 'Export ohne Seitenbegrenzung: alle 52 Reisen 2023', 53 === count( $z ), ( count( $z ) - 1 ) . ' Zeilen' );

$z = $zeilen( wp_remote_retrieve_body( $laden( 'abr', $csv_link( 'abr', $U ) ) ) );
$t( 'Abrechnung: nur genehmigte/erstattete', $hat_id( $z, $r1 ) && $hat_id( $z, $r3 ) && $hat_id( $z, $r6 ) && ! $hat_id( $z, $r2 ) && ! $hat_id( $z, $r4 ) && ! $hat_id( $z, $r7 ) );

// Manipulation: Antragsteller-Filter auf fremde Daten erweitert die Sicht nicht.
$z = $zeilen( wp_remote_retrieve_body( $laden( 'abr', $basis . '/wp-admin/admin-post.php?action=hbaes_rk_csv&bereich=uebersicht&status=abgelehnt&_wpnonce=' . $nonce( 'abr', 'hbaes_rk_csv' ) ) ) );
$t( 'Abrechnung mit Filter abgelehnt: nur Kopfzeile', 1 === count( $z ), ( count( $z ) - 1 ) . ' Zeilen' );

// Ohne Recht / ohne Nonce.
$r = $laden( 'anna', $basis . '/wp-admin/admin-post.php?action=hbaes_rk_csv&bereich=uebersicht&_wpnonce=' . $nonce( 'anna', 'hbaes_rk_csv' ) );
$t( 'Nutzer: 403, keine Daten', 403 === wp_remote_retrieve_response_code( $r ) && ! str_contains( wp_remote_retrieve_body( $r ), 'RKTEST' ), 'HTTP ' . wp_remote_retrieve_response_code( $r ) );
$r = $laden( 'gen', $basis . '/wp-admin/admin-post.php?action=hbaes_rk_csv&bereich=uebersicht&_wpnonce=falsch' );
$t( 'Falsche Nonce: abgewiesen, keine Daten', 200 !== wp_remote_retrieve_response_code( $r ) || ! str_contains( wp_remote_retrieve_body( $r ), 'RKTEST' ), 'HTTP ' . wp_remote_retrieve_response_code( $r ) );

// Archiv-Export.
rk( \Hbaes\Reisekosten\Reisen\Archiv::class )->archivieren( 2024, $ab );
$link = $csv_link( 'gen', $A );
$r    = $laden( 'gen', $link );
$z    = $zeilen( wp_remote_retrieve_body( $r ) );
$z6   = current( array_filter( $z, fn( $x ) => (string) $r6 === $x[0] ) );
$t( 'Archiv: Button und Export nur archivierter Reisen mit Archivdatum', str_contains( $link, 'bereich=archiv' ) && 2 === count( $z ) && $z6 && '' !== $z6[16] && str_contains( (string) wp_remote_retrieve_header( $r, 'content-disposition' ), 'reisekosten-archiv-' ) );
$t( 'Leeres Ergebnis: kein Button', '' === $csv_link( 'gen', $U . '&jahr=2019' ) );

// Protokoll.
$log = $wpdb->get_col( $wpdb->prepare( "SELECT nachricht FROM %i WHERE id > %d AND bereich = 'export'", $log_tab, $log_max ) );
$t( 'Exporte protokolliert', 5 === count( $log ) && in_array( 'CSV-Export Übersicht: 52 Reise(n), Summe 0,00 €.', $log, true ), count( $log ) . ' Einträge' );
$dbg = WP_CONTENT_DIR . '/debug.log';
$t( 'Keine PHP-Warnungen im debug.log', ! file_exists( $dbg ) || ! preg_match( '/reisekosten/i', (string) file_get_contents( $dbg, false, null, max( 0, filesize( $dbg ) - 20000 ) ) ) );

echo PHP_EOL . ( $fehler ? "$fehler FEHLER" : 'Alle Prüfungen bestanden' ) . PHP_EOL;
