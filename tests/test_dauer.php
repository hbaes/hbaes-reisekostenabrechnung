<?php
global $wpdb;
require __DIR__ . '/bootstrap.php';
require_once ABSPATH . 'wp-admin/includes/user.php';
$fehler    = 0;
$t         = function ( string $text, bool $ok, string $info = '' ) use ( &$fehler ) {
	if ( ! $ok ) {
		++$fehler;
	}
	echo ( $ok ? 'OK     ' : 'FEHLER ' ) . $text . ( '' !== $info ? "  [$info]" : '' ) . PHP_EOL;
};
$tab       = rk( \Hbaes\Reisekosten\Infrastruktur\Datenbank::class )->tabelle( 'reisen' );
$log_tab   = rk( \Hbaes\Reisekosten\Infrastruktur\Datenbank::class )->tabelle( 'log' );
$log_max   = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COALESCE(MAX(id), 0) FROM %i', $log_tab ) );
$basis     = get_option( 'siteurl' );
$ablauf    = time() + HOUR_IN_SECONDS;
$benutzer  = array();
$reisen    = array();
$pdf_datei = rk_testordner() . 'kopf_test.pdf';

register_shutdown_function(
	function () use ( &$reisen, &$benutzer, $log_tab, $log_max, $tab, $pdf_datei ) {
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

// Schema.

foreach ( array( 'anna' => 'hbaes_rk_nutzer' ) as $k => $rolle ) {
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
$html = fn( $pfad ) => wp_remote_retrieve_body(
	wp_remote_get(
		$basis . $pfad,
		array(
			'cookies'     => $benutzer['anna']['cookies'],
			'redirection' => 0,
			'timeout'     => 60,
		)
	)
);
$post = fn( $felder ) => wp_remote_post(
	$basis . '/wp-admin/admin-post.php',
	array(
		'cookies'     => $benutzer['anna']['cookies'],
		'redirection' => 0,
		'timeout'     => 60,
		'body'        => $felder,
	)
);

// Schema 7 und Nachtragen beim Update.
$spalten = $wpdb->get_col( $wpdb->prepare( 'SHOW COLUMNS FROM %i', $tab ) );
$t( 'Schema ab 7 mit Spalte dauer_minuten', (int) get_option( 'hbaes_reisekosten_schema_version' ) >= 7 && in_array( 'dauer_minuten', $spalten, true ) );


// Anlegen und Ändern speichern die Dauer.
$an       = $benutzer['anna']['id'];
$id       = rk( \Hbaes\Reisekosten\Reisen\ReiseService::class )->anlegen(
	array(
		'zweck'     => 'RKTEST Dauer',
		'reiseziel' => 'Linz',
		'beginn'    => '2025-03-10T08:00',
		'ende'      => '2025-03-10T18:30',
	),
	$an
);
$reisen[] = $id;

// Nachtragen fehlender Werte (Schema-Update, Wiederherstellung älterer Backups).
$wpdb->update( $tab, array( 'dauer_minuten' => 0 ), array( 'id' => $id ) );
$anzahl = rk( \Hbaes\Reisekosten\Reisen\ReiseRepository::class )->dauer_nachtragen();
$t( 'Fehlende Dauer nachgetragen', $anzahl >= 1 && 630 === (int) rk( \Hbaes\Reisekosten\Reisen\ReiseRepository::class )->holen( $id )->dauer_minuten, "$anzahl Reise(n)" );
$t( 'Nachtragen protokolliert', (bool) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE id > %d AND nachricht LIKE %s', $log_tab, $log_max, 'Dauer bei % Reise(n) nachgetragen.' ) ) );
$t( 'Anlegen: 630 Minuten gespeichert', 630 === (int) rk( \Hbaes\Reisekosten\Reisen\ReiseRepository::class )->holen( $id )->dauer_minuten );
rk( \Hbaes\Reisekosten\Reisen\ReiseService::class )->aktualisieren(
	$id,
	array(
		'zweck'     => 'RKTEST Dauer',
		'reiseziel' => 'Linz',
		'beginn'    => '2025-03-10T08:00',
		'ende'      => '2025-03-11T20:00',
	),
	$an
);
$t( 'Ändern des Endes: 2160 Minuten gespeichert', 2160 === (int) rk( \Hbaes\Reisekosten\Reisen\ReiseRepository::class )->holen( $id )->dauer_minuten );
$fehl = rk( \Hbaes\Reisekosten\Reisen\ReiseService::class )->aktualisieren(
	$id,
	array(
		'zweck'     => 'RKTEST Dauer',
		'reiseziel' => 'Linz',
		'beginn'    => '2025-03-10T08:00',
		'ende'      => '2025-03-09T20:00',
	),
	$an
);
$t( 'Ungültiger Zeitraum: Fehler, Dauer bleibt', is_wp_error( $fehl ) && 2160 === (int) rk( \Hbaes\Reisekosten\Reisen\ReiseRepository::class )->holen( $id )->dauer_minuten );

// Nachtragen für Altbestand (direkt eingefügt, ohne Dauer), inkl. Sommerzeit.
$wpdb->insert(
	$tab,
	array(
		'benutzer_id'  => $an,
		'zweck'        => 'RKTEST Alt',
		'reiseziel'    => 'Steyr',
		'beginn'       => '2025-03-30 00:00:00',
		'ende'         => '2025-03-30 12:00:00',
		'status'       => 'entwurf',
		'erstellt_am'  => '2025-03-01 10:00:00',
		'geaendert_am' => '2025-03-01 10:00:00',
	)
);
$alt      = (int) $wpdb->insert_id;
$reisen[] = $alt;
$t( 'Direkt eingefügt: Dauer 0, Anzeige rechnet trotzdem', 0 === (int) rk( \Hbaes\Reisekosten\Reisen\ReiseRepository::class )->holen( $alt )->dauer_minuten && 660 === rk( \Hbaes\Reisekosten\Reisen\ReiseRepository::class )->dauer( rk( \Hbaes\Reisekosten\Reisen\ReiseRepository::class )->holen( $alt ) ) );
$n = rk( \Hbaes\Reisekosten\Reisen\ReiseRepository::class )->dauer_nachtragen();
$t( 'dauer_nachtragen(): 660 Minuten (Sommerzeit) gespeichert', $n >= 1 && 660 === (int) rk( \Hbaes\Reisekosten\Reisen\ReiseRepository::class )->holen( $alt )->dauer_minuten, "$n nachgetragen" );
$t( 'Zweiter Lauf trägt nichts mehr nach', 0 === rk( \Hbaes\Reisekosten\Reisen\ReiseRepository::class )->dauer_nachtragen() );

// Anzeige nutzt den gespeicherten Wert.
$wpdb->update( $tab, array( 'dauer_minuten' => 61 ), array( 'id' => $id ) );
$d = $html( '/wp-admin/admin.php?page=hbaes-reisekosten&aktion=ansehen&reise=' . $id );
$t( 'Detailseite zeigt gespeicherten Wert (1 Std. 1 Min.)', (bool) preg_match( '#Dauer</th><td>1 Std\. 1 Min\.</td>#', $d ) );
$z = null;
foreach ( rk( \Hbaes\Reisekosten\Reisen\ReiseRepository::class )->export_zeilen( array(), $an, false ) as $reise ) {
	if ( (int) $reise->id === $id ) {
		$z = $reise;
	}
}
$t( 'Export-Daten enthalten dauer_minuten', $z && 61 === (int) $z->dauer_minuten );

$dbg = WP_CONTENT_DIR . '/debug.log';
$t( 'Keine PHP-Warnungen im debug.log', ! file_exists( $dbg ) || ! preg_match( '/reisekosten/i', (string) file_get_contents( $dbg, false, null, max( 0, filesize( $dbg ) - 20000 ) ) ) );

echo PHP_EOL . ( $fehler ? "$fehler FEHLER" : 'Alle Prüfungen bestanden' ) . PHP_EOL;
