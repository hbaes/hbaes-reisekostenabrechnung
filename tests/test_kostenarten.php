<?php
/**
 * Einstellungen „Verpflegungsmehraufwand abrechnen“ und „Übernachtungskosten abrechnen“: Entwürfe angleichen, Erfassung
 * sperren, eingereichte Reisen unverändert, Anzeige auf Detailseite und Einstellungsseite.
 *
 * Fremde Entwürfe dürfen sich nicht ändern: Die Schalter werden im Skript nur per Filter umgelegt und
 * entwuerfe_angleichen() nur für die eigenen Reisen aufgerufen. Für die HTTP-Prüfungen wird die Option kurz direkt in
 * der Datenbank gesetzt (ohne Hooks, damit das automatische Angleichen aller Entwürfe nicht läuft) und danach
 * wiederhergestellt.
 *
 * @package HbaesReisekosten
 */

require __DIR__ . '/bootstrap.php';

use Hbaes\Reisekosten\Reisen\Saetze;

global $wpdb;
$fehler = 0;
$t      = function ( string $text, bool $ok, string $info = '' ) use ( &$fehler ) {
	if ( ! $ok ) {
		++$fehler;
	}
	echo ( $ok ? 'OK     ' : 'FEHLER ' ) . $text . ( '' !== $info ? "  [$info]" : '' ) . PHP_EOL;
};

// Schalter im Skript per Filter umlegen.
$schalter = array();
add_filter(
	'option_' . Saetze::OPTION,
	static function ( $wert ) use ( &$schalter ) {
		return array_merge( is_array( $wert ) ? $wert : array(), $schalter );
	}
);
$setzen = function ( bool $verpflegung, bool $uebernachtungen ) use ( &$schalter ) {
	$schalter = array(
		'verpflegung_abrechnen'     => $verpflegung ? 1.0 : 0.0,
		'uebernachtungen_abrechnen' => $uebernachtungen ? 1.0 : 0.0,
	);
};

// Option direkt setzen (ohne Hooks) und wiederherstellen.
$roh_vorher = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", Saetze::OPTION ) );
$roh_setzen = function ( ?string $roh ) use ( $wpdb ) {
	if ( null === $roh ) {
		$wpdb->delete( $wpdb->options, array( 'option_name' => Saetze::OPTION ) );
	} else {
		$wpdb->update( $wpdb->options, array( 'option_value' => $roh ), array( 'option_name' => Saetze::OPTION ) );
	}
	wp_cache_delete( 'alloptions', 'options' );
	wp_cache_delete( Saetze::OPTION, 'options' );
};
$zurueck    = function () use ( &$roh_vorher, $roh_setzen ) {
	static $erledigt = false;
	if ( ! $erledigt && null !== $roh_vorher ) {
		$erledigt = true;
		$roh_setzen( $roh_vorher );
	}
};
register_shutdown_function( $zurueck );

$std = rk( Saetze::class )->standard();
$t( 'Standard: beide Kostenarten werden abgerechnet', 1.0 === $std['verpflegung_abrechnen'] && 1.0 === $std['uebernachtungen_abrechnen'] );
$setzen( true, true );

// Testbenutzer und Reisen.
$alt = get_user_by( 'login', 'rktest_kostenarten' );
if ( $alt ) {
	wp_delete_user( $alt->ID );
}
$nutzer = wp_insert_user(
	array(
		'user_login' => 'rktest_kostenarten',
		'user_pass'  => wp_generate_password(),
		'role'       => 'hbaes_rk_nutzer',
	)
);
$reise_neu = fn( string $zweck ) => (int) rk( \Hbaes\Reisekosten\Reisen\ReiseService::class )->anlegen(
	array(
		'zweck'     => 'RKTEST ' . $zweck,
		'reiseziel' => 'Linz',
		'beginn'    => '2026-08-03T08:00',
		'ende'      => '2026-08-05T18:00',
	),
	$nutzer
);
$nacht     = fn( int $reise ) => rk( \Hbaes\Reisekosten\Reisen\PositionService::class )->position_speichern(
	'uebernachtungen',
	$reise,
	array(
		'datum'      => '2026-08-03',
		'naechte'    => '2',
		'unterkunft' => 'Hotel RKTEST',
		'betrag'     => '180',
	),
	$nutzer
);
$anzahl    = fn( string $typ, int $reise ) => count( rk( \Hbaes\Reisekosten\Reisen\ReiseRepository::class )->positionen( $typ, $reise ) );

$entwurf     = $reise_neu( 'Kostenarten Entwurf' );
$eingereicht = $reise_neu( 'Kostenarten eingereicht' );
foreach ( array( $entwurf, $eingereicht ) as $r ) {
	$nacht( $r );
	rk( \Hbaes\Reisekosten\Reisen\PositionService::class )->mahlzeiten_speichern( $r, array( '2026-08-04' => array( 'mittagessen' => true ) ), $nutzer );
}
$ok = rk( \Hbaes\Reisekosten\Reisen\ReiseService::class )->status_wechseln( $eingereicht, 'eingereicht', $nutzer );
$t( 'Ausgangslage: je 3 Verpflegungstage und 1 Übernachtung, eine Reise eingereicht', true === $ok && 3 === $anzahl( 'verpflegung', $entwurf ) && 1 === $anzahl( 'uebernachtungen', $entwurf ) && 3 === $anzahl( 'verpflegung', $eingereicht ) );

// Ausschalten.
$setzen( false, false );
$geaendert = rk( \Hbaes\Reisekosten\Reisen\ReiseService::class )->entwuerfe_angleichen( array( $entwurf, $eingereicht ) );
$t( 'Angleichen: nur der Entwurf geändert', 1 === $geaendert );
$t( 'Entwurf: keine Verpflegungstage und keine Übernachtungen mehr', 0 === $anzahl( 'verpflegung', $entwurf ) && 0 === $anzahl( 'uebernachtungen', $entwurf ) && 0.0 === rk( \Hbaes\Reisekosten\Reisen\ReiseRepository::class )->summen( $entwurf )['gesamt'] );
$t( 'Entfernte Positionen liegen im Papierkorb (geloescht_am gesetzt)', 1 === (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE reise_id = %d AND geloescht_am IS NOT NULL', $wpdb->prefix . 'hbaes_rk_uebernachtungen', $entwurf ) ) );
$t( 'Eingereichte Reise unverändert', 3 === $anzahl( 'verpflegung', $eingereicht ) && 1 === $anzahl( 'uebernachtungen', $eingereicht ) );
$log = (string) $wpdb->get_var( $wpdb->prepare( "SELECT nachricht FROM %i WHERE id > %d AND nachricht LIKE %s ORDER BY id DESC LIMIT 1", $wpdb->prefix . 'hbaes_rk_log', $GLOBALS['rk_sicherung']['log'], 'Entwürfe an die Einstellungen%' ) );
$t( 'Angleichen protokolliert', str_contains( $log, '#' . $entwurf ) && ! str_contains( $log, '#' . $eingereicht ), $log );

$f1 = $nacht( $entwurf );
$f2 = rk( \Hbaes\Reisekosten\Reisen\PositionService::class )->mahlzeiten_speichern( $entwurf, array(), $nutzer );
$t( 'Gesperrt: Übernachtung erfassen, Mahlzeiten speichern', is_wp_error( $f1 ) && 'rk_kostenart' === $f1->get_error_code() && is_wp_error( $f2 ) && 'rk_kostenart' === $f2->get_error_code() );

$neu = $reise_neu( 'Kostenarten neu' );
$t( 'Neue Reise ohne Verpflegungstage', $neu > 0 && 0 === $anzahl( 'verpflegung', $neu ) );

// Anzeige per HTTP (Option kurz direkt gesetzt).
$ablauf  = time() + HOUR_IN_SECONDS;
$token   = WP_Session_Tokens::get_instance( $nutzer )->create( $ablauf );
$cookies = array(
	new WP_Http_Cookie(
		array(
			'name'  => AUTH_COOKIE,
			'value' => wp_generate_auth_cookie( $nutzer, $ablauf, 'auth', $token ),
		)
	),
	new WP_Http_Cookie(
		array(
			'name'  => LOGGED_IN_COOKIE,
			'value' => wp_generate_auth_cookie( $nutzer, $ablauf, 'logged_in', $token ),
		)
	),
);
$html    = fn( string $pfad ) => wp_remote_retrieve_body(
	wp_remote_get(
		get_option( 'siteurl' ) . $pfad,
		array(
			'cookies' => $cookies,
			'timeout' => 60,
		)
	)
);
$basis_saetze = is_string( $roh_vorher ) ? maybe_unserialize( $roh_vorher ) : array();
$roh_setzen(
	maybe_serialize(
		array_merge(
			is_array( $basis_saetze ) ? $basis_saetze : array(),
			array(
				'verpflegung_abrechnen'     => 0.0,
				'uebernachtungen_abrechnen' => 0.0,
			)
		)
	)
);
if ( null === $roh_vorher ) {
	echo 'ÜBERSPRUNGEN Anzeige: Die Option der Sätze existiert noch nicht.' . PHP_EOL;
} else {
	$d = $html( '/wp-admin/admin.php?page=hbaes-reisekosten&aktion=ansehen&reise=' . $entwurf );
	$t( 'Entwurf: Abschnitte Verpflegung und Übernachtungen ausgeblendet, Summenzeilen fehlen', str_contains( $d, 'id="rk-fahrtkosten"' ) && ! str_contains( $d, 'id="rk-verpflegung"' ) && ! str_contains( $d, 'id="rk-uebernachtungen"' ) && ! str_contains( $d, '<td>Übernachtungen</td>' ) );
	$d = $html( '/wp-admin/admin.php?page=hbaes-reisekosten&aktion=ansehen&reise=' . $eingereicht );
	$t( 'Eingereichte Reise: vorhandene Verpflegung und Übernachtungen weiter sichtbar', str_contains( $d, 'id="rk-verpflegung"' ) && str_contains( $d, 'id="rk-uebernachtungen"' ) && str_contains( $d, 'Hotel RKTEST' ) );
	$f = $html( '/wp-admin/admin.php?page=hbaes-reisekosten-neu' );
	$t( 'Formular „Neue Reise“: Hinweis ohne Verpflegungstage und Übernachtungen', str_contains( $f, 'Fahrten, Spesen und Belege erfasst du nach dem Speichern.' ) && ! str_contains( $f, 'Verpflegungstage werden' ) );
}
$zurueck();
WP_Session_Tokens::get_instance( $nutzer )->destroy_all();

// Wieder einschalten: Verpflegungstage kommen zurück (ohne Mahlzeiten), Übernachtungen bleiben gelöscht.
$setzen( true, true );
rk( \Hbaes\Reisekosten\Reisen\ReiseService::class )->entwuerfe_angleichen( array( $entwurf ) );
$tage = rk( \Hbaes\Reisekosten\Reisen\ReiseRepository::class )->positionen( 'verpflegung', $entwurf );
$t( 'Wieder an: 3 Verpflegungstage ohne Mahlzeiten, Übernachtung bleibt gelöscht', 3 === count( $tage ) && 0 === (int) $tage[1]->mittagessen && 0 === $anzahl( 'uebernachtungen', $entwurf ) );
$t( 'Übernachtung wieder erfassbar', is_int( $nacht( $entwurf ) ) );

// Automatisches Angleichen bei Änderung der Option ist registriert (update_option und add_option).
$t( 'Hooks für das Angleichen registriert', false !== has_action( 'update_option_' . Saetze::OPTION ) && false !== has_action( 'add_option_' . Saetze::OPTION ) );

$dbg = WP_CONTENT_DIR . '/debug.log';
$t( 'Keine PHP-Warnungen im debug.log', ! file_exists( $dbg ) || ! preg_match( '/reisekosten/i', (string) file_get_contents( $dbg, false, null, max( 0, filesize( $dbg ) - 20000 ) ) ) );

echo PHP_EOL . ( $fehler ? "$fehler FEHLER" : 'Alle Prüfungen bestanden' ) . PHP_EOL;
