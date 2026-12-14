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
		$geloescht = rk_protokoll_aufraeumen();
		echo 'Aufgeräumt: ' . count( $reisen ) . ' Reisen, ' . count( $benutzer ) . " Benutzer, $geloescht Protokolleinträge aus dem Test. Übrige Reisen: " . $wpdb->get_var( $wpdb->prepare( 'SELECT GROUP_CONCAT(id) FROM %i', $tab ) ) . PHP_EOL;

		// Läuft nach dem Sicherheitsnetz aus bootstrap.php: Der Eintrag eines parallel arbeitenden Benutzers muss bleiben.
		if ( ! empty( $GLOBALS['rk_fremder_eintrag'] ) ) {
			$da = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE id = %d', $log_tab, $GLOBALS['rk_fremder_eintrag'] ) );
			echo ( 1 === $da ? 'OK     ' : 'FEHLER ' ) . 'Aufräumen lässt Protokolleinträge anderer Benutzer stehen' . PHP_EOL;
			$wpdb->delete( $log_tab, array( 'id' => (int) $GLOBALS['rk_fremder_eintrag'] ) );
		}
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
$an        = $benutzer['anna']['id'];
$be        = $benutzer['bert']['id'];
$ge        = $benutzer['gen']['id'];
$ab        = $benutzer['abr']['id'];
$neu       = function ( string $zweck, int $wer, string $beginn, string $ende ) use ( &$reisen, $t ) {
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
$pdf_datei = rk_testordner() . 'spesen_test.pdf';
$U2        = '/wp-admin/admin.php?page=hbaes-reisekosten';

// Schema.
$spalten = $wpdb->get_col( $wpdb->prepare( 'SHOW COLUMNS FROM %i', rk( \Hbaes\Reisekosten\Infrastruktur\Datenbank::class )->tabelle( 'spesen' ) ) );
// Reihenfolge nicht prüfen: dbDelta hängt neue Spalten (datum ab Schema 12, menge/einzelpreis ab 13) hinten an.
$soll = array( 'id', 'reise_id', 'datum', 'spesenart', 'menge', 'einzelpreis', 'betrag', 'beleg_id', 'geloescht_am' );
$t( 'Tabelle hbaes_rk_spesen (datum, spesenart, menge, einzelpreis, betrag, beleg_id, geloescht_am)', \Hbaes\Reisekosten\Installation\Schema::SCHEMA_VERSION === get_option( 'hbaes_reisekosten_schema_version' ) && array() === array_diff( $soll, $spalten ) && count( $soll ) === count( $spalten ), implode( ',', $spalten ) );
$t( 'spesen in Backup-Tabellen und Kostenarten', in_array( 'spesen', \Hbaes\Reisekosten\Infrastruktur\Datenbank::TABELLEN, true ) && in_array( 'spesen', \Hbaes\Reisekosten\Reisen\ReiseRepository::KOSTENARTEN, true ) );

// Reise mit Beleg.
$r     = $neu( 'Wettkampf Spesen', $an, '2025-05-10 08:00', '2025-05-10 12:00' ); // 4 Std. → keine Verpflegung
$beleg = rk( \Hbaes\Reisekosten\Belege\BelegService::class )->ablegen( $r, rk_testdateien() . 'ticket.jpg', 'quittung.jpg', 'Quittung Startgeld', $an );
$t( 'Beleg abgelegt', is_int( $beleg ), is_wp_error( $beleg ) ? $beleg->get_error_message() : '' );

// Oberfläche: Abschnitt und Formular.
$d = $html( 'anna', $U2 . '&aktion=ansehen&reise=' . $r );
$t( 'Detail: Abschnitt Spesen mit Formular', str_contains( $d, 'id="rk-spesen"' ) && str_contains( $d, 'Spesen hinzufügen' ) && str_contains( $d, 'name="spesenart"' ) && str_contains( $d, 'id="rk-spesen-datum" name="datum" required min="2025-05-10" max="2025-05-10" value="2025-05-10"' ) && str_contains( $d, 'placeholder="z. B. Startgeld"' ) && str_contains( $d, 'Spesen brauchen keinen Beleg' ) );
preg_match( '#value="spesen">\s*<input type="hidden" name="reise_id" value="' . $r . '">\s*<input type="hidden" name="pos_id" value="0">\s*<input type="hidden" id="_wpnonce" name="_wpnonce" value="([a-f0-9]+)"#', $d, $m );
$pn = $m[1] ?? '';
$t( 'Formular-Nonce gefunden', '' !== $pn );

// Speichern ohne Beleg.
$post(
	'anna',
	array(
		'action'    => 'hbaes_rk_position_speichern',
		'typ'       => 'spesen',
		'reise_id'  => $r,
		'pos_id'    => 0,
		'_wpnonce'  => $pn,
		'datum'     => '2025-05-10',
		'spesenart' => 'Startgeld',
		'betrag'    => '25,50',
		'beleg_id'  => 0,
	)
);
$sp = rk( \Hbaes\Reisekosten\Reisen\ReiseRepository::class )->positionen( 'spesen', $r );
$t( 'Spesen ohne Beleg gespeichert', 1 === count( $sp ) && 'Startgeld' === $sp[0]->spesenart && '2025-05-10' === $sp[0]->datum && 25.5 === (float) $sp[0]->betrag && null === $sp[0]->beleg_id );

// Mit Beleg.
$post(
	'anna',
	array(
		'action'    => 'hbaes_rk_position_speichern',
		'typ'       => 'spesen',
		'reise_id'  => $r,
		'pos_id'    => 0,
		'_wpnonce'  => $pn,
		'datum'     => '2025-05-10',
		'spesenart' => 'Parkgebühr',
		'betrag'    => '4.50',
		'beleg_id'  => $beleg,
	)
);
$sp = rk( \Hbaes\Reisekosten\Reisen\ReiseRepository::class )->positionen( 'spesen', $r );
$t( 'Spesen mit Beleg gespeichert', 2 === count( $sp ) && (int) $sp[1]->beleg_id === $beleg );

// Validierung.
$f1 = rk( \Hbaes\Reisekosten\Reisen\PositionService::class )->position_speichern(
	'spesen',
	$r,
	array(
		'datum'     => '2025-05-10',
		'spesenart' => '',
		'betrag'    => '10',
	),
	$an
);
$f2 = rk( \Hbaes\Reisekosten\Reisen\PositionService::class )->position_speichern(
	'spesen',
	$r,
	array(
		'datum'     => '2025-05-10',
		'spesenart' => 'Startgeld',
		'betrag'    => '0',
	),
	$an
);
$f3 = rk( \Hbaes\Reisekosten\Reisen\PositionService::class )->position_speichern(
	'spesen',
	$r,
	array(
		'datum'     => '2025-05-10',
		'spesenart' => 'Startgeld',
		'betrag'    => '5',
		'beleg_id'  => 999999,
	),
	$an
);
$f4 = rk( \Hbaes\Reisekosten\Reisen\PositionService::class )->position_speichern(
	'spesen',
	$r,
	array(
		'datum'     => '2025-05-10',
		'spesenart' => 'Startgeld',
		'betrag'    => '5',
	),
	$be
);
$t( 'Validierung: Spesenart, Betrag, fremder Beleg, fremde Reise', is_wp_error( $f1 ) && str_contains( $f1->get_error_message(), 'Spesenart' ) && is_wp_error( $f2 ) && is_wp_error( $f3 ) && is_wp_error( $f4 ) && 2 === count( rk( \Hbaes\Reisekosten\Reisen\ReiseRepository::class )->positionen( 'spesen', $r ) ) );
$post(
	'anna',
	array(
		'action'    => 'hbaes_rk_position_speichern',
		'typ'       => 'spesen',
		'reise_id'  => $r,
		'pos_id'    => 0,
		'_wpnonce'  => $pn,
		'datum'     => '2025-05-10',
		'spesenart' => 'Ohne Betrag',
		'betrag'    => '',
		'beleg_id'  => 0,
	)
);
$d = $html( 'anna', $U2 . '&aktion=ansehen&reise=' . $r );
$t( 'Fehlermeldung, Eingabe bleibt im Spesen-Formular', str_contains( $d, 'Bitte den Betrag der Spesen angeben.' ) && str_contains( $d, 'value="Ohne Betrag"' ) );

// Bearbeiten-Seite.
$h = $html( 'anna', $U2 . '&aktion=position&reise=' . $r . '&typ=spesen&pos=' . $sp[0]->id );
$t( 'Seite „Spesen bearbeiten“ vorbelegt, mit Datumsfeld', str_contains( $h, 'Spesen bearbeiten' ) && str_contains( $h, 'value="Startgeld"' ) && str_contains( $h, 'name="datum" required min="2025-05-10" max="2025-05-10" value="2025-05-10"' ) );
$ok  = rk( \Hbaes\Reisekosten\Reisen\PositionService::class )->position_speichern(
	'spesen',
	$r,
	array(
		'datum'     => '2025-05-10',
		'spesenart' => 'Startgeld Halbmarathon',
		'betrag'    => '30',
	),
	$an,
	(int) $sp[0]->id
);
$log = (string) $wpdb->get_var( $wpdb->prepare( "SELECT kontext FROM %i WHERE id > %d AND bereich = 'position' AND nachricht LIKE %s ORDER BY id DESC LIMIT 1", $log_tab, $log_max, 'Spesen #%geändert%' ) );
$t( 'Ändern protokolliert (Alt/Neu)', ! is_wp_error( $ok ) && str_contains( $log, 'Startgeld Halbmarathon' ) && str_contains( $log, '"alt":"Startgeld"' ), substr( $log, 0, 160 ) );

// Summen überall.
$s = rk( \Hbaes\Reisekosten\Reisen\ReiseRepository::class )->summen( $r );
$t( 'summen(): Spesen 34,50 und im Gesamtbetrag', 34.5 === $s['spesen'] && 34.5 === $s['gesamt'], wp_json_encode( $s ) );
$d = $html( 'anna', $U2 . '&aktion=ansehen&reise=' . $r );
$t( 'Detail: Tabelle und Summenzeile Spesen', str_contains( $d, 'Startgeld Halbmarathon' ) && (bool) preg_match( '#<td>Spesen</td><td[^>]*>34,50 €</td>#', $d ) && (bool) preg_match( '#<th>Gesamt</th><th[^>]*>34,50 €</th>#', $d ) && str_contains( $d, 'quittung.jpg' ) );

rk( \Hbaes\Reisekosten\Reisen\ReiseService::class )->status_wechseln( $r, 'eingereicht', $an );
$h = $html( 'gen', '/wp-admin/admin.php?page=hbaes-reisekosten-genehmigen' );
$t( 'Liste „Zu genehmigen“: Summe mit Spesen', str_contains( $h, 'RKTEST Wettkampf Spesen' ) && str_contains( $h, '34,50 €' ) );
rk( \Hbaes\Reisekosten\Reisen\ReiseService::class )->status_wechseln( $r, 'genehmigt', $ge );
$h = $html( 'abr', '/wp-admin/admin.php?page=hbaes-reisekosten-erstatten' );
$t( 'Liste „Zu erstatten“: Summe mit Spesen', str_contains( $h, '34,50 €' ) );
$h = $html( 'gen', $U . '&jahr=2025' );
$t( 'Übersicht: Zeilen- und Gesamtsumme mit Spesen', str_contains( $h, '1 Reise, Summe 34,50 €' ) );
preg_match( '#href="([^"]*action=hbaes_rk_csv[^"]*)"#', $h, $m );
$csv    = wp_remote_retrieve_body(
	wp_remote_get(
		html_entity_decode( $m[1] ?? '' ),
		array(
			'cookies' => $benutzer['gen']['cookies'],
			'timeout' => 60,
		)
	)
);
$zeilen = array_map( fn( $l ) => str_getcsv( $l, ';', '"', '' ), array_filter( explode( "\n", preg_replace( '/^\xEF\xBB\xBF/', '', str_replace( "\r", '', $csv ) ) ) ) );
$t( 'CSV: Spalte Spesen 34,50, Summe 34,50', isset( $zeilen[1] ) && 'Spesen (EUR)' === $zeilen[0][20] && '34,50' === $zeilen[1][20] && '34,50' === $zeilen[1][21], implode( '|', $zeilen[1] ?? array() ) );

rk( \Hbaes\Reisekosten\Reisen\ReiseService::class )->status_wechseln( $r, 'erstattet', $ab, '', array( 'erstattet_auf' => 'ueberweisung' ) );
$k = rk( \Hbaes\Reisekosten\Reisen\Archiv::class )->archiv_kandidaten();
$t( 'Jahresabschluss-Vorschau 2025: Summe mit Spesen', isset( $k[2025] ) && 34.5 === (float) $k[2025]['summe'], wp_json_encode( $k[2025] ?? null ) );
rk( \Hbaes\Reisekosten\Reisen\Archiv::class )->archivieren( 2025, $ab );
$j = rk( \Hbaes\Reisekosten\Reisen\Archiv::class )->archivjahre();
$t( 'Archivjahr 2025: Summe mit Spesen', isset( $j[2025] ) && 34.5 === (float) $j[2025]['summe'] );
$archiv = rk( \Hbaes\Reisekosten\Reisen\ReiseRepository::class )->holen( $r );
$t(
	'Archiviert: Spesen nicht mehr änderbar',
	is_wp_error(
		rk( \Hbaes\Reisekosten\Reisen\PositionService::class )->position_speichern(
			'spesen',
			$r,
			array(
				'datum'     => '2025-05-10',
				'spesenart' => 'X',
				'betrag'    => '1',
			),
			$an
		)
	)
);

// PDF.
$erg = rk( \Hbaes\Reisekosten\Pdf\PdfErzeuger::class )->erzeugen( $archiv );
file_put_contents( $pdf_datei, $erg['pdf'] );
$t( 'PDF erzeugt', str_starts_with( $erg['pdf'], '%PDF' ) );
rk( \Hbaes\Reisekosten\Reisen\Archiv::class )->archiv_oeffnen( 2025, $benutzer['adm']['id'] );

// Zweite Reise: Beleg löschen und Position löschen.
$r2 = $neu( 'Spesen löschen', $an, '2025-06-10 08:00', '2025-06-10 12:00' );
$b2 = rk( \Hbaes\Reisekosten\Belege\BelegService::class )->ablegen( $r2, rk_testdateien() . 'ticket.jpg', 'beleg2.jpg', '', $an );
$p2 = rk( \Hbaes\Reisekosten\Reisen\PositionService::class )->position_speichern(
	'spesen',
	$r2,
	array(
		'datum'     => '2025-06-10',
		'spesenart' => 'Startgeld',
		'betrag'    => '12',
		'beleg_id'  => $b2,
	),
	$an
);
rk( \Hbaes\Reisekosten\Belege\BelegService::class )->loeschen( $r2, $b2, $an );
$t( 'Beleg gelöscht → Verweis in Spesen entfernt, Position bleibt', null === rk( \Hbaes\Reisekosten\Reisen\ReiseRepository::class )->position_holen( 'spesen', $p2 )->beleg_id );
$t( 'Position löschen', true === rk( \Hbaes\Reisekosten\Reisen\PositionService::class )->position_loeschen( 'spesen', $r2, $p2, $an ) && null === rk( \Hbaes\Reisekosten\Reisen\ReiseRepository::class )->position_holen( 'spesen', $p2 ) );
$p3 = rk( \Hbaes\Reisekosten\Reisen\PositionService::class )->position_speichern(
	'spesen',
	$r2,
	array(
		'datum'     => '2025-06-10',
		'spesenart' => 'Startgeld',
		'betrag'    => '7',
	),
	$an
);
rk( \Hbaes\Reisekosten\Reisen\ReiseService::class )->loeschen( $r2, $an );
// Ab Schema 9 liegt die Reise im Papierkorb und wird beim Aufräumen endgültig entfernt.
$t( 'Reise löschen entfernt auch Spesen', null === rk( \Hbaes\Reisekosten\Reisen\ReiseRepository::class )->position_holen( 'spesen', $p3 ) );

// Paralleler Benutzer: schreibt während des Tests ins Protokoll (direkt eingefügt, wie aus einer anderen Anfrage).
$fremd = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT MIN(ID) FROM %i', $wpdb->users ) );
$wpdb->insert(
	$log_tab,
	array(
		'zeitpunkt'   => current_time( 'mysql', true ),
		'stufe'       => 'info',
		'bereich'     => 'reise',
		'nachricht'   => 'Eintrag eines anderen Benutzers während des Tests',
		'kontext'     => wp_json_encode( array( 'reise_id' => 1 ) ),
		'benutzer_id' => $fremd,
	)
);
$GLOBALS['rk_fremder_eintrag'] = (int) $wpdb->insert_id;

// Datum (ab Schema 12): Pflicht, im Reisezeitraum, Sortierung, Zeitraumänderung, Altdaten ohne Datum.
$r3    = $neu( 'Spesen Datum', $an, '2025-07-01 08:00', '2025-07-03 18:00' );
$spese = fn( string $datum, string $art ) => rk( \Hbaes\Reisekosten\Reisen\PositionService::class )->position_speichern(
	'spesen',
	$r3,
	array(
		'datum'     => $datum,
		'spesenart' => $art,
		'betrag'    => '5',
	),
	$an
);
$f5    = $spese( '', 'Ohne Datum' );
$f6    = $spese( '2025-07-04', 'Nach Reiseende' );
$f7    = $spese( '03.07.2025', 'Falsches Format' );
$t( 'Validierung: Datum fehlt, außerhalb, falsches Format', is_wp_error( $f5 ) && str_contains( $f5->get_error_message(), 'Datum' ) && is_wp_error( $f6 ) && is_wp_error( $f7 ) && 0 === count( rk( \Hbaes\Reisekosten\Reisen\ReiseRepository::class )->positionen( 'spesen', $r3 ) ) );
$p_spaet = $spese( '2025-07-03', 'Abschlussessen' );
$p_frueh = $spese( '2025-07-02', 'Startgeld' );
$sp      = rk( \Hbaes\Reisekosten\Reisen\ReiseRepository::class )->positionen( 'spesen', $r3 );
$t( 'Spesen nach Datum sortiert', 2 === count( $sp ) && (int) $sp[0]->id === $p_frueh && (int) $sp[1]->id === $p_spaet );
$z = rk( \Hbaes\Reisekosten\Reisen\ReiseService::class )->aktualisieren(
	$r3,
	array(
		'zweck'     => 'RKTEST Spesen Datum',
		'reiseziel' => 'Linz',
		'beginn'    => '2025-07-01 08:00',
		'ende'      => '2025-07-02 18:00',
	),
	$an
);
$t( 'Zeitraum verkürzen abgelehnt, wenn Spesen danach außerhalb', is_wp_error( $z ) && str_contains( $z->get_error_message(), 'Spesen am 03.07.2025' ), is_wp_error( $z ) ? $z->get_error_message() : 'kein Fehler' );

// Altdaten: Spesen ohne Datum (vor Schema 12) werden angezeigt, das Bearbeiten verlangt ein Datum.
$wpdb->insert(
	rk( \Hbaes\Reisekosten\Infrastruktur\Datenbank::class )->tabelle( 'spesen' ),
	array(
		'reise_id'  => $r3,
		'spesenart' => 'Altspese',
		'betrag'    => 1,
	)
);
$alt_id = (int) $wpdb->insert_id;
$sp     = rk( \Hbaes\Reisekosten\Reisen\ReiseRepository::class )->positionen( 'spesen', $r3 );
$t( 'Spesen ohne Datum stehen vorne', 3 === count( $sp ) && (int) $sp[0]->id === $alt_id && null === $sp[0]->datum );
$d = $html( 'anna', $U2 . '&aktion=ansehen&reise=' . $r3 );
$t( 'Detail: Datumsspalte, Altdaten mit „–“', (bool) preg_match( '#<td>–</td>\s*<td>Altspese</td>#u', $d ) && (bool) preg_match( '#<td>02\.07\.2025</td>\s*<td>Startgeld</td>#', $d ) );
$h = $html( 'anna', $U2 . '&aktion=position&reise=' . $r3 . '&typ=spesen&pos=' . $alt_id );
$t( 'Bearbeiten von Altdaten: Datumsfeld leer', str_contains( $h, 'name="datum" required min="2025-07-01" max="2025-07-03" value=""' ) );
// Einstellung „Spesen nur innerhalb des Reisezeitraums“ (Standard: an).
$saetze_vorher = get_option( \Hbaes\Reisekosten\Reisen\Saetze::OPTION );
register_shutdown_function( fn() => update_option( \Hbaes\Reisekosten\Reisen\Saetze::OPTION, $saetze_vorher ) );
$schalter = fn() => rk( \Hbaes\Reisekosten\Reisen\Saetze::class )->spesen_nur_im_reisezeitraum();
$t( 'Einstellung standardmäßig an', 1.0 === rk( \Hbaes\Reisekosten\Reisen\Saetze::class )->standard()['spesen_nur_im_reisezeitraum'] && $schalter() );

$e = $html( 'adm', '/wp-admin/admin.php?page=hbaes-reisekosten-einstellungen' );
$t( 'Einstellungsseite: Abschnitt Spesen mit Schalter', (bool) preg_match( '#<h2[^>]*>Spesen</h2>#', $e ) && str_contains( $e, 'name="hbaes_reisekosten_saetze[spesen_nur_im_reisezeitraum]" value="0"' ) && (bool) preg_match( '#id="hbaes-rk-spesen_nur_im_reisezeitraum" name="hbaes_reisekosten_saetze\[spesen_nur_im_reisezeitraum\]" value="1"\s+checked#', $e ) );
preg_match( '#name="_wpnonce" value="([a-f0-9]+)"#', $e, $m );
$formular = array(
	'option_page'      => 'hbaes_reisekosten_einstellungen',
	'action'           => 'update',
	'_wpnonce'         => $m[1] ?? '',
	'_wp_http_referer' => '/wp-admin/admin.php?page=hbaes-reisekosten-einstellungen',
);
foreach ( rk( \Hbaes\Reisekosten\Reisen\Saetze::class )->alle() as $k => $v ) {
	$formular[ 'hbaes_reisekosten_saetze[' . $k . ']' ] = 'spesen_nur_im_reisezeitraum' === $k ? '0' : (string) $v; // Checkbox aus: nur das versteckte Feld.
}
wp_remote_post(
	$basis . '/wp-admin/options.php',
	array(
		'cookies'     => $benutzer['adm']['cookies'],
		'redirection' => 0,
		'timeout'     => 60,
		'body'        => $formular,
	)
);
wp_cache_delete( 'alloptions', 'options' );
wp_cache_delete( \Hbaes\Reisekosten\Reisen\Saetze::OPTION, 'options' );
$gespeichert = get_option( \Hbaes\Reisekosten\Reisen\Saetze::OPTION );
$t( 'Einstellungsseite: Schalter aus gespeichert, Sätze unverändert', 0.0 === (float) ( $gespeichert['spesen_nur_im_reisezeitraum'] ?? 1 ) && 0.30 === (float) $gespeichert['km_pkw'], wp_json_encode( $gespeichert ) );
$log = (string) $wpdb->get_var( $wpdb->prepare( "SELECT kontext FROM %i WHERE id > %d AND bereich = 'einstellungen' ORDER BY id DESC LIMIT 1", $log_tab, $log_max ) );
$t( 'Änderung der Einstellung protokolliert', str_contains( $log, 'spesen_nur_im_reisezeitraum' ), $log );

$vorab = $spese( '2025-06-15', 'Startgeld vorab' );
$t( 'Ausgeschaltet: Spesen vor Reisebeginn erlaubt', is_int( $vorab ), is_wp_error( $vorab ) ? $vorab->get_error_message() : '' );
$f8 = $spese( '2025-02-30', 'Ungültig' );
$t( 'Ausgeschaltet: ungültiges Datum weiter abgelehnt', is_wp_error( $f8 ) && str_contains( $f8->get_error_message(), 'gültiges Datum' ) );
$h = $html( 'anna', $U2 . '&aktion=ansehen&reise=' . $r3 );
$t( 'Ausgeschaltet: Formular ohne min/max, mit Hinweis; Fahrten weiter begrenzt', str_contains( $h, 'id="rk-spesen-datum" name="datum" required value="2025-07-01"' ) && str_contains( $h, 'Darf auch vor Reisebeginn' ) && str_contains( $h, 'id="rk-fahrtkosten-datum" name="datum" required min="2025-07-01"' ) );
$z = rk( \Hbaes\Reisekosten\Reisen\ReiseService::class )->aktualisieren(
	$r3,
	array(
		'zweck'     => 'RKTEST Spesen Datum',
		'reiseziel' => 'Linz',
		'beginn'    => '2025-07-01 08:00',
		'ende'      => '2025-07-02 18:00',
	),
	$an
);
$t( 'Ausgeschaltet: Zeitraum verkürzen trotz Spesen danach erlaubt', true === $z, is_wp_error( $z ) ? $z->get_error_message() : '' );

// Wieder an: Spesen außerhalb werden abgelehnt; update_option() ohne den Schlüssel ändert den Schalter nicht.
$s = get_option( \Hbaes\Reisekosten\Reisen\Saetze::OPTION );
$s['spesen_nur_im_reisezeitraum'] = 1.0;
update_option( \Hbaes\Reisekosten\Reisen\Saetze::OPTION, $s );
$t( 'Eingeschaltet: Spesen außerhalb wieder abgelehnt', $schalter() && is_wp_error( $spese( '2025-06-15', 'Startgeld vorab' ) ) );
$bereinigt = rk( \Hbaes\Reisekosten\Admin\Einstellungen::class )->bereinigen( array_diff_key( $s, array( 'spesen_nur_im_reisezeitraum' => 0 ) ) );
$t( 'bereinigen(): fehlender Schalter behält den bisherigen Wert', 1.0 === $bereinigt['spesen_nur_im_reisezeitraum'] );
// Vor dem Aufräumen zurücksetzen, damit der Protokolleintrag dazu mit entfernt wird.
update_option( \Hbaes\Reisekosten\Reisen\Saetze::OPTION, $saetze_vorher );

$erg = rk( \Hbaes\Reisekosten\Pdf\PdfErzeuger::class )->erzeugen( rk( \Hbaes\Reisekosten\Reisen\ReiseRepository::class )->holen( $r3 ) );
$t( 'PDF mit Spesen-Datum erzeugt', str_starts_with( $erg['pdf'], '%PDF' ) );

$dbg = WP_CONTENT_DIR . '/debug.log';
$t( 'Keine PHP-Warnungen im debug.log', ! file_exists( $dbg ) || ! preg_match( '/reisekosten/i', (string) file_get_contents( $dbg, false, null, max( 0, filesize( $dbg ) - 20000 ) ) ) );

echo PHP_EOL . ( $fehler ? "$fehler FEHLER" : 'Alle Prüfungen bestanden' ) . PHP_EOL;
