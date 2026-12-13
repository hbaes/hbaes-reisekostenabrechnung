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
$spalten = $wpdb->get_col( $wpdb->prepare( 'SHOW COLUMNS FROM %i', $tab ) );
$t( 'Schema ab 6 mit Spalte mitreisende', (int) get_option( 'hbaes_reisekosten_schema_version' ) >= 6 && in_array( 'mitreisende', $spalten, true ), get_option( 'hbaes_reisekosten_schema_version' ) );
$bestand = rk_bestehende_reise();
if ( $bestand ) {
	$t( "Bestehende Reise #{$bestand->id} weiter lesbar, Mitreisende gesetzt (Text, ggf. leer)", is_string( rk( \Hbaes\Reisekosten\Reisen\ReiseRepository::class )->holen( (int) $bestand->id )->mitreisende ?? null ) );
}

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
$html      = fn( $pfad ) => wp_remote_retrieve_body(
	wp_remote_get(
		$basis . $pfad,
		array(
			'cookies'     => $benutzer['anna']['cookies'],
			'redirection' => 0,
			'timeout'     => 60,
		)
	)
);
$post      = fn( $felder ) => wp_remote_post(
	$basis . '/wp-admin/admin-post.php',
	array(
		'cookies'     => $benutzer['anna']['cookies'],
		'redirection' => 0,
		'timeout'     => 60,
		'body'        => $felder,
	)
);
$formnonce = function ( string $h ) {
	preg_match( '#name="_wpnonce" value="([a-f0-9]+)"#', $h, $m );
	return $m[1] ?? '';
};

// Formular „Neue Reise“.
$h = $html( '/wp-admin/admin.php?page=hbaes-reisekosten-neu' );
$t( 'Neu: Platzhalter beim Reisezweck', str_contains( $h, 'placeholder="z. B. Wettkampf, Lehrgang, Tagung"' ) );
$t( 'Neu: Feld Mitreisende mit Hinweis', str_contains( $h, 'name="mitreisende"' ) && str_contains( $h, 'Mehrere Namen durch Komma trennen.' ) );
$t( 'Neu: Dauer-Vorschau und Skript geladen', str_contains( $h, 'hbaes-rk-dauer' ) && str_contains( $h, 'admin/js/reisen.js' ) );

$r  = $post(
	array(
		'action'      => 'hbaes_rk_reise_speichern',
		'reise_id'    => 0,
		'_wpnonce'    => $formnonce( $h ),
		'zweck'       => 'RKTEST Lehrgang',
		'reiseziel'   => 'Linz',
		'mitreisende' => 'Max Muster, <b>Eva</b> Beispiel',
		'beginn'      => '2025-03-10T08:00',
		'ende'        => '2025-03-10T18:30',
		'bemerkung'   => '',
	)
);
$id = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE zweck = %s AND benutzer_id = %d', $tab, 'RKTEST Lehrgang', $benutzer['anna']['id'] ) );
if ( $id ) {
	$reisen[] = $id;
}
$reise = rk( \Hbaes\Reisekosten\Reisen\ReiseRepository::class )->holen( $id );
$t( 'Anlegen speichert Mitreisende (HTML entfernt)', $reise && 'Max Muster, Eva Beispiel' === $reise->mitreisende, $reise->mitreisende ?? '-' );

$d = $html( '/wp-admin/admin.php?page=hbaes-reisekosten&aktion=ansehen&reise=' . $id );
$t( 'Detail: Mitreisende', (bool) preg_match( '#Mitreisende</th><td>Max Muster, Eva Beispiel</td>#', $d ) );
$t( 'Detail: Dauer 10 Std. 30 Min.', (bool) preg_match( '#Dauer</th><td>10 Std\. 30 Min\.</td>#', $d ) );

// Bearbeiten.
$h = $html( '/wp-admin/admin.php?page=hbaes-reisekosten&aktion=bearbeiten&reise=' . $id );
$t( 'Bearbeiten: Wert vorbelegt, Platzhalter, Skript', str_contains( $h, 'value="Max Muster, Eva Beispiel"' ) && str_contains( $h, 'Wettkampf, Lehrgang, Tagung' ) && str_contains( $h, 'admin/js/reisen.js' ) );
$post(
	array(
		'action'      => 'hbaes_rk_reise_speichern',
		'reise_id'    => $id,
		'_wpnonce'    => $formnonce( $h ),
		'zweck'       => 'RKTEST Lehrgang',
		'reiseziel'   => 'Linz',
		'mitreisende' => 'Max Muster',
		'beginn'      => '2025-03-10T08:00',
		'ende'        => '2025-03-11T20:00',
		'bemerkung'   => '',
	)
);
$reise = rk( \Hbaes\Reisekosten\Reisen\ReiseRepository::class )->holen( $id );
$t( 'Änderung gespeichert', 'Max Muster' === $reise->mitreisende && '2025-03-11 20:00:00' === $reise->ende );
$log = (string) $wpdb->get_var( $wpdb->prepare( "SELECT kontext FROM %i WHERE id > %d AND bereich = 'reise' AND nachricht LIKE %s ORDER BY id DESC LIMIT 1", $log_tab, $log_max, '%geändert%' ) );
$t( 'Protokoll enthält Alt/Neu der Mitreisenden', str_contains( $log, 'mitreisende' ) && str_contains( $log, 'Eva Beispiel' ), substr( $log, 0, 200 ) );
$d = $html( '/wp-admin/admin.php?page=hbaes-reisekosten&aktion=ansehen&reise=' . $id );
$t( 'Detail: mehrtägig 36 Std.', (bool) preg_match( '#Dauer</th><td>36 Std\.</td>#', $d ) );

// Leeres Feld: keine Zeile.
$post(
	array(
		'action'      => 'hbaes_rk_reise_speichern',
		'reise_id'    => $id,
		'_wpnonce'    => $formnonce( $h ),
		'zweck'       => 'RKTEST Lehrgang',
		'reiseziel'   => 'Linz',
		'mitreisende' => '',
		'beginn'      => '2025-03-10T08:00',
		'ende'        => '2025-03-11T20:00',
		'bemerkung'   => '',
	)
);
$d = $html( '/wp-admin/admin.php?page=hbaes-reisekosten&aktion=ansehen&reise=' . $id );
$t( 'Ohne Mitreisende: keine Zeile auf der Detailseite', '' === rk( \Hbaes\Reisekosten\Reisen\ReiseRepository::class )->holen( $id )->mitreisende && ! str_contains( $d, 'Mitreisende</th>' ) );
$post(
	array(
		'action'      => 'hbaes_rk_reise_speichern',
		'reise_id'    => $id,
		'_wpnonce'    => $formnonce( $h ),
		'zweck'       => 'RKTEST Lehrgang',
		'reiseziel'   => 'Linz',
		'mitreisende' => 'Max Muster',
		'beginn'      => '2025-03-10T08:00',
		'ende'        => '2025-03-11T20:00',
		'bemerkung'   => '',
	)
);

// Berechnung inkl. Sommerzeit.
$t( 'dauer_text: 0 Min. weggelassen', '8 Std.' === rk( \Hbaes\Reisekosten\Reisen\Berechnung::class )->dauer_text( 480 ) && '0 Std. 45 Min.' === rk( \Hbaes\Reisekosten\Reisen\Berechnung::class )->dauer_text( 45 ) );
$t( 'dauer_minuten: Ende vor Beginn → 0', 0 === rk( \Hbaes\Reisekosten\Reisen\Berechnung::class )->dauer_minuten( '2025-03-10 10:00:00', '2025-03-10 09:00:00' ) );
$tz  = wp_timezone_string();
$dst = rk( \Hbaes\Reisekosten\Reisen\Berechnung::class )->dauer_minuten( '2025-03-30 00:00:00', '2025-03-30 12:00:00' );
$t( 'Sommerzeit-Umstellung berücksichtigt (Zeitzone ' . $tz . ')', ( new DateTimeImmutable( '2025-03-30 12:00', wp_timezone() ) )->getOffset() !== ( new DateTimeImmutable( '2025-03-30 00:00', wp_timezone() ) )->getOffset() ? 660 === $dst : 720 === $dst, "$dst Min." );

// PDF.
$erg = rk( \Hbaes\Reisekosten\Pdf\PdfErzeuger::class )->erzeugen( rk( \Hbaes\Reisekosten\Reisen\ReiseRepository::class )->holen( $id ) );
file_put_contents( $pdf_datei, $erg['pdf'] );
$t( 'PDF erzeugt (Text wird danach mit Ghostscript geprüft)', str_starts_with( $erg['pdf'], '%PDF' ) );

$dbg = WP_CONTENT_DIR . '/debug.log';
$t( 'Keine PHP-Warnungen im debug.log', ! file_exists( $dbg ) || ! preg_match( '/reisekosten/i', (string) file_get_contents( $dbg, false, null, max( 0, filesize( $dbg ) - 20000 ) ) ) );

echo PHP_EOL . ( $fehler ? "$fehler FEHLER" : 'Alle Prüfungen bestanden' ) . PHP_EOL;
