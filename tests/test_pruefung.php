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
$log_tab  = rk( \Hbaes\Reisekosten\Infrastruktur\Datenbank::class )->tabelle( 'log' );
$log_max  = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COALESCE(MAX(id), 0) FROM %i', $log_tab ) );
$basis    = get_option( 'siteurl' );
$ablauf   = time() + HOUR_IN_SECONDS;
$benutzer = array();
foreach ( array(
	'nutzer' => 'hbaes_rk_nutzer',
	'gen'    => 'hbaes_rk_genehmiger',
	'abr'    => 'hbaes_rk_abrechnung',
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
		'timeout'     => 30,
	)
);
$html  = fn( $wer, $pfad ) => wp_remote_retrieve_body( $get( $wer, $pfad ) );
$post  = fn( $wer, $felder ) => wp_remote_post(
	$basis . '/wp-admin/admin-post.php',
	array(
		'cookies'     => $benutzer[ $wer ]['cookies'],
		'redirection' => 0,
		'timeout'     => 30,
		'body'        => $felder,
	)
);
$nonce = function ( string $h, string $neu ) {
	foreach ( preg_split( '/<form\b/i', $h ) as $form ) {
		if ( str_contains( $form, 'value="hbaes_rk_status"' ) && str_contains( $form, 'name="neu" value="' . $neu . '"' ) && preg_match( '/name="_wpnonce" value="([a-f0-9]+)"/', $form, $m ) ) {
			return $m[1];
		}
	}
	return '';
};

// Testdaten: zwei eingereichte Reisen des Nutzers, eine eigene des Genehmigers, eine eigene genehmigte der Abrechnung.
$n  = $benutzer['nutzer']['id'];
$r1 = rk( \Hbaes\Reisekosten\Reisen\ReiseService::class )->anlegen(
	array(
		'zweck'     => 'RKTEST Messe',
		'reiseziel' => 'München',
		'beginn'    => '2026-11-16 07:00',
		'ende'      => '2026-11-17 19:00',
	),
	$n
);
rk( \Hbaes\Reisekosten\Reisen\PositionService::class )->position_speichern(
	'fahrtkosten',
	$r1,
	array(
		'datum'          => '2026-11-16',
		'verkehrsmittel' => 'pkw_privat',
		'strecke'        => 'Linz – München',
		'kilometer'      => '270',
	),
	$n
);
rk( \Hbaes\Reisekosten\Reisen\ReiseService::class )->status_wechseln( $r1, 'eingereicht', $n );
$r2 = rk( \Hbaes\Reisekosten\Reisen\ReiseService::class )->anlegen(
	array(
		'zweck'     => 'RKTEST Kunde',
		'reiseziel' => 'Graz',
		'beginn'    => '2026-11-20 08:00',
		'ende'      => '2026-11-20 18:00',
	),
	$n
);
rk( \Hbaes\Reisekosten\Reisen\ReiseService::class )->status_wechseln( $r2, 'eingereicht', $n );
$g  = $benutzer['gen']['id'];
$r3 = rk( \Hbaes\Reisekosten\Reisen\ReiseService::class )->anlegen(
	array(
		'zweck'     => 'RKTEST Eigene Gen',
		'reiseziel' => 'Wien',
		'beginn'    => '2026-11-21 08:00',
		'ende'      => '2026-11-21 18:00',
	),
	$g
);
rk( \Hbaes\Reisekosten\Reisen\ReiseService::class )->status_wechseln( $r3, 'eingereicht', $g );
$a  = $benutzer['abr']['id'];
$r4 = rk( \Hbaes\Reisekosten\Reisen\ReiseService::class )->anlegen(
	array(
		'zweck'     => 'RKTEST Eigene Abr',
		'reiseziel' => 'Salzburg',
		'beginn'    => '2026-11-22 08:00',
		'ende'      => '2026-11-22 18:00',
	),
	$a
);
rk( \Hbaes\Reisekosten\Reisen\ReiseService::class )->status_wechseln( $r4, 'eingereicht', $a );
rk( \Hbaes\Reisekosten\Reisen\ReiseService::class )->status_wechseln( $r4, 'genehmigt', $g );

// Menü und Rechte.
$h = $html( 'nutzer', '/wp-admin/admin.php?page=hbaes-reisekosten' );
$t( 'Nutzer: keine Menüpunkte Genehmigen/Erstatten', ! str_contains( $h, 'hbaes-reisekosten-genehmigen' ) && ! str_contains( $h, 'hbaes-reisekosten-erstatten' ) );
$v  = $get( 'nutzer', '/wp-admin/admin.php?page=hbaes-reisekosten-genehmigen' );
$vb = wp_remote_retrieve_body( $v );
$t( 'Nutzer: Seite „Zu genehmigen“ verweigert', ! str_contains( $vb, 'RKTEST Messe' ) && in_array( (string) wp_remote_retrieve_response_code( $v ), array( '403', '404', '500' ), true ), 'HTTP ' . wp_remote_retrieve_response_code( $v ) . ': ' . substr( trim( wp_strip_all_tags( $vb ) ), 0, 90 ) );

// Fremde offene Reisen außerhalb des Tests (z. B. eigene Testreisen auf der Seite) zählen mit.
$fremd_offen = rk( \Hbaes\Reisekosten\Reisen\ReiseRepository::class )->anzahl_nach_status( 'eingereicht', $g ) - 2;
$h           = $html( 'gen', '/wp-admin/admin.php?page=hbaes-reisekosten-genehmigen' );
$t( 'Genehmiger: Menüpunkt mit Zähler 2 (+ fremde offene)', (bool) preg_match( '/Zu genehmigen <span class="awaiting-mod count-' . ( 2 + $fremd_offen ) . '">/', $h ), "fremde offene: $fremd_offen" );
$t( 'Genehmiger: Liste zeigt beide fremden Reisen mit Antragsteller und Summe', str_contains( $h, 'RKTEST Messe' ) && str_contains( $h, 'RKTEST Kunde' ) && str_contains( $h, 'RKTEST Nutzer' ) && str_contains( $h, '109,00 €' ) );
$t( 'Genehmiger: eigene Reise nicht in der Liste', ! str_contains( $h, 'RKTEST Eigene Gen' ) );
$t( 'Genehmiger: kein Erstatten-Menü', ! str_contains( $h, 'page=hbaes-reisekosten-erstatten' ) );

// Detail mit Buttons.
$d = $html( 'gen', '/wp-admin/admin.php?page=hbaes-reisekosten&aktion=ansehen&reise=' . $r1 . '&von=genehmigen' );
$t( 'Detail: Genehmigen-Button mit Betrag, Ablehnen-Formular, Zurück zur Liste', str_contains( $d, 'Genehmigen (' ) && str_contains( $d, 'name="grund"' ) && str_contains( $d, 'page=hbaes-reisekosten-genehmigen' ) && ! str_contains( $d, 'value="erstattet"' ) );
$d3 = $html( 'gen', '/wp-admin/admin.php?page=hbaes-reisekosten&aktion=ansehen&reise=' . $r3 );
$t( 'Eigene Reise: keine Entscheidungs-Buttons, Vier-Augen-Hinweis', '' === $nonce( $d3, 'genehmigt' ) && ! str_contains( $d3, 'name="grund"' ) && str_contains( $d3, 'Vier-Augen-Prinzip' ) );

// Ablehnen ohne Grund → Fehler, Formular bleibt offen.
$post(
	'gen',
	array(
		'action'   => 'hbaes_rk_status',
		'_wpnonce' => $nonce( $d, 'abgelehnt' ),
		'reise_id' => $r2,
		'neu'      => 'abgelehnt',
		'grund'    => '',
	)
);
$d2 = $html( 'gen', '/wp-admin/admin.php?page=hbaes-reisekosten&aktion=ansehen&reise=' . $r2 . '&von=genehmigen' );
$t( 'Ablehnen ohne Grund (falscher Nonce für r2) abgewiesen, Status unverändert', 'eingereicht' === rk( \Hbaes\Reisekosten\Reisen\ReiseRepository::class )->holen( $r2 )->status );
$post(
	'gen',
	array(
		'action'   => 'hbaes_rk_status',
		'_wpnonce' => $nonce( $d2, 'abgelehnt' ),
		'reise_id' => $r2,
		'neu'      => 'abgelehnt',
		'grund'    => '   ',
	)
);
$d2 = $html( 'gen', '/wp-admin/admin.php?page=hbaes-reisekosten&aktion=ansehen&reise=' . $r2 . '&von=genehmigen' );
$t( 'Ablehnen ohne Grund → Fehlermeldung, Formular geöffnet', str_contains( $d2, 'Bitte einen Ablehnungsgrund angeben' ) && str_contains( $d2, 'hbaes-rk-ablehnen" style="margin:0 0 1em" open' ) && 'eingereicht' === rk( \Hbaes\Reisekosten\Reisen\ReiseRepository::class )->holen( $r2 )->status );

// Ablehnen mit mehrzeiligem Grund.
$r = $post(
	'gen',
	array(
		'action'   => 'hbaes_rk_status',
		'_wpnonce' => $nonce( $d2, 'abgelehnt' ),
		'reise_id' => $r2,
		'neu'      => 'abgelehnt',
		'grund'    => "Kein Kundentermin belegt.\nBitte neu erfassen.",
	)
);
$t( 'Ablehnen → Weiterleitung zur Genehmiger-Liste', str_contains( (string) wp_remote_retrieve_header( $r, 'location' ), 'page=hbaes-reisekosten-genehmigen' ) );
$t( 'Ablehnungsgrund mehrzeilig gespeichert', "Kein Kundentermin belegt.\nBitte neu erfassen." === rk( \Hbaes\Reisekosten\Reisen\ReiseRepository::class )->holen( $r2 )->ablehnungsgrund );

// Genehmigen.
$r = $post(
	'gen',
	array(
		'action'   => 'hbaes_rk_status',
		'_wpnonce' => $nonce( $d, 'genehmigt' ),
		'reise_id' => $r1,
		'neu'      => 'genehmigt',
	)
);
$h = $html( 'gen', '/wp-admin/admin.php?page=hbaes-reisekosten-genehmigen' );
$t(
	'Genehmigen → Liste mit Meldung, Reise weg, Zähler weg',
	str_contains( $h, 'Reise „RKTEST Messe“ genehmigt.' ) && ! str_contains( $h, 'RKTEST Messe</a>' )
		&& ( 0 === $fremd_offen ? ! str_contains( $h, 'awaiting-mod' ) && str_contains( $h, 'Keine Reisen zu genehmigen' ) : str_contains( $h, 'awaiting-mod count-' . $fremd_offen . '"' ) )
);
$h = $html( 'gen', '/wp-admin/admin.php?page=hbaes-reisekosten-genehmigen&reiter=erledigt' );
$t( 'Reiter „Erledigt“: beide mit Status', str_contains( $h, 'RKTEST Messe' ) && str_contains( $h, 'RKTEST Kunde' ) && str_contains( $h, 'Abgelehnt' ) && str_contains( $h, 'Genehmigt' ) && str_contains( $h, 'class="current"' ) );

// Nutzer sieht Ablehnung.
$h = $html( 'nutzer', '/wp-admin/admin.php?page=hbaes-reisekosten&aktion=ansehen&reise=' . $r2 );
$t( 'Nutzer sieht Ablehnungsgrund und Entscheider', str_contains( $h, 'Kein Kundentermin belegt.<br />' ) && str_contains( $h, 'RKTEST Gen' ) );

// Abrechnung.
// Fremde genehmigte Reisen außerhalb des Tests zählen mit.
$fremd_genehmigt = rk( \Hbaes\Reisekosten\Reisen\ReiseRepository::class )->anzahl_nach_status( 'genehmigt', $a ) - 1;
$h               = $html( 'abr', '/wp-admin/admin.php?page=hbaes-reisekosten-erstatten' );
$t( 'Abrechnung: Zähler 1 (+ fremde), nur fremde genehmigte Reise', (bool) preg_match( '/Zu erstatten <span class="awaiting-mod count-' . ( 1 + $fremd_genehmigt ) . '">/', $h ) && str_contains( $h, 'RKTEST Messe' ) && ! str_contains( $h, 'RKTEST Eigene Abr' ) && ! str_contains( $h, 'RKTEST Kunde' ) );
$t( 'Abrechnung: kein Genehmigen-Menü', ! str_contains( $h, 'page=hbaes-reisekosten-genehmigen' ) );
$d = $html( 'abr', '/wp-admin/admin.php?page=hbaes-reisekosten&aktion=ansehen&reise=' . $r1 . '&von=erstatten' );
$t( 'Detail: Erstatten-Button, kein Genehmigen', str_contains( $d, 'Als erstattet markieren (' ) && '' === $nonce( $d, 'genehmigt' ) );
$d4 = $html( 'abr', '/wp-admin/admin.php?page=hbaes-reisekosten&aktion=ansehen&reise=' . $r4 );
$t( 'Eigene genehmigte Reise: kein Erstatten-Button', '' === $nonce( $d4, 'erstattet' ) && str_contains( $d4, 'Vier-Augen-Prinzip' ) );
$t( 'Datenschicht: eigene Reise erstatten verweigert', is_wp_error( rk( \Hbaes\Reisekosten\Reisen\ReiseService::class )->status_wechseln( $r4, 'erstattet', $a ) ) );
$t( 'Abrechnung darf abgelehnte Reise nicht ansehen', str_contains( $html( 'abr', '/wp-admin/admin.php?page=hbaes-reisekosten&aktion=ansehen&reise=' . $r2 ), 'keine Berechtigung' ) );

$t( 'Erstatten-Formular mit Auswahl „Erstattet auf“', str_contains( $d, 'name="erstattet_auf"' ) && str_contains( $d, 'value="verrechnung"' ) && str_contains( $d, 'name="erstattung_bemerkung"' ) );

// Ohne Zahlungsweg bzw. bei „Sonstiges“ ohne Bemerkung abgewiesen, Eingabe bleibt erhalten.
$r = $post(
	'abr',
	array(
		'action'   => 'hbaes_rk_status',
		'_wpnonce' => $nonce( $d, 'erstattet' ),
		'reise_id' => $r1,
		'neu'      => 'erstattet',
	)
);
$t( 'Erstatten ohne „Erstattet auf“ abgewiesen', 'genehmigt' === rk( \Hbaes\Reisekosten\Reisen\ReiseRepository::class )->holen( $r1 )->status && str_contains( $html( 'abr', '/wp-admin/admin.php?page=hbaes-reisekosten&aktion=ansehen&reise=' . $r1 ), 'Bitte angeben, worauf erstattet wurde' ) );
$r = $post(
	'abr',
	array(
		'action'        => 'hbaes_rk_status',
		'_wpnonce'      => $nonce( $d, 'erstattet' ),
		'reise_id'      => $r1,
		'neu'           => 'erstattet',
		'erstattet_auf' => 'sonstiges',
	)
);
$h = $html( 'abr', '/wp-admin/admin.php?page=hbaes-reisekosten&aktion=ansehen&reise=' . $r1 );
$t( '„Sonstiges“ ohne Bemerkung abgewiesen, Auswahl bleibt', 'genehmigt' === rk( \Hbaes\Reisekosten\Reisen\ReiseRepository::class )->holen( $r1 )->status && str_contains( $h, 'Bei „Sonstiges“ bitte' ) && (bool) preg_match( '/value="sonstiges"\s+selected/', $h ) );
$t( 'Datenschicht: unbekannter Zahlungsweg abgewiesen', is_wp_error( rk( \Hbaes\Reisekosten\Reisen\ReiseService::class )->status_wechseln( $r1, 'erstattet', $a, '', array( 'erstattet_auf' => 'scheck' ) ) ) );

$r = $post(
	'abr',
	array(
		'action'               => 'hbaes_rk_status',
		'_wpnonce'             => $nonce( $d, 'erstattet' ),
		'reise_id'             => $r1,
		'neu'                  => 'erstattet',
		'erstattet_auf'        => 'bar',
		'erstattung_bemerkung' => 'Quittung RKTEST-17',
	)
);
$h = $html( 'abr', '/wp-admin/admin.php?page=hbaes-reisekosten-erstatten' );
$t( 'Erstatten → Meldung, Reise aus der Liste', str_contains( $h, 'als erstattet markiert' ) && ! str_contains( $h, 'RKTEST Messe</a>' ) && ( 0 < $fremd_genehmigt || str_contains( $h, 'Keine Reisen zu erstatten' ) ) );
$h = $html( 'abr', '/wp-admin/admin.php?page=hbaes-reisekosten-erstatten&reiter=erstattet' );
$t( 'Reiter „Erstattet“ zeigt die Reise mit „Erstattet auf“', str_contains( $h, 'RKTEST Messe' ) && str_contains( $h, 'Bar – Quittung RKTEST-17' ) );
$reise = rk( \Hbaes\Reisekosten\Reisen\ReiseRepository::class )->holen( $r1 );
$t( 'Datensatz: erstattet von Abrechnung, entschieden von Genehmiger', 'erstattet' === $reise->status && (int) $reise->erstattet_von === $a && (int) $reise->entschieden_von === $g );
$t( 'Datensatz: erstattet_auf und Bemerkung gespeichert', 'bar' === $reise->erstattet_auf && 'Quittung RKTEST-17' === $reise->erstattung_bemerkung );
$t( 'Detailseite zeigt „Erstattet auf“', str_contains( $html( 'abr', '/wp-admin/admin.php?page=hbaes-reisekosten&aktion=ansehen&reise=' . $r1 ), 'Bar – Quittung RKTEST-17' ) );
$log_erst = $wpdb->get_var( $wpdb->prepare( "SELECT nachricht FROM %i WHERE id > %d AND bereich = 'status' AND nachricht LIKE %s ORDER BY id DESC LIMIT 1", $log_tab, $log_max, '%erstattet auf%' ) );
$t( 'Protokoll nennt den Zahlungsweg', is_string( $log_erst ) && str_contains( $log_erst, 'erstattet auf: Bar – Quittung RKTEST-17' ), (string) $log_erst );

// Protokoll.
$eintraege = $wpdb->get_col( $wpdb->prepare( 'SELECT nachricht FROM %i WHERE id > %d ORDER BY id', $log_tab, $log_max ) );
$text      = implode( "\n", $eintraege );
$t( 'Protokoll enthält Genehmigung, Ablehnung, Erstattung', (bool) preg_match( '/genehmigt/i', $text ) && (bool) preg_match( '/abgelehnt/i', $text ) && (bool) preg_match( '/erstattet/i', $text ) );

$debug = WP_CONTENT_DIR . '/debug.log';
$t( 'Keine PHP-Meldungen zum Plugin', ! file_exists( $debug ) || ! str_contains( (string) file_get_contents( $debug ), 'hbaes-reisekostenabrechnung' ) );

// Aufräumen: nur Testdaten und die während des Tests entstandenen Protokolleinträge.
foreach ( array( $r1, $r2, $r3, $r4 ) as $id ) {
	rk( \Hbaes\Reisekosten\Belege\BelegService::class )->endgueltig_loeschen( 'reise_id = %d', array( (int) $id ) );
	foreach ( array( 'fahrtkosten', 'verpflegung', 'uebernachtungen', 'spesen' ) as $k ) {
		$wpdb->delete( rk( \Hbaes\Reisekosten\Infrastruktur\Datenbank::class )->tabelle( $k ), array( 'reise_id' => (int) $id ) );
	}
	$wpdb->delete( rk( \Hbaes\Reisekosten\Infrastruktur\Datenbank::class )->tabelle( 'reisen' ), array( 'id' => (int) $id ) );
}
foreach ( $benutzer as $b ) {
	WP_Session_Tokens::get_instance( $b['id'] )->destroy_all();
	wp_delete_user( $b['id'] );
}
$geloescht = (int) $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE id > %d', $log_tab, $log_max ) );
echo "Aufgeräumt: 4 Reisen, 3 Benutzer, $geloescht Protokolleinträge aus dem Test. Übrige Reisen: " . $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', rk( \Hbaes\Reisekosten\Infrastruktur\Datenbank::class )->tabelle( 'reisen' ) ) ) . PHP_EOL;
echo PHP_EOL . ( $fehler ? "$fehler FEHLER" : 'Alle Prüfungen bestanden' ) . PHP_EOL;
