<?php
/**
 * Vordefinierte Spesenarten mit Einzelpreis: Einstellung (Bereinigen, Seite, Speichern per HTTP, Protokoll),
 * Auswahl im Spesen-Formular, Berechnung Menge × Einzelpreis, „Sonstige“ wie bisher, Anzeige auf Detailseite und im PDF.
 * Die Liste wird am Ende zurückgesetzt.
 *
 * @package HbaesReisekosten
 */

require __DIR__ . '/bootstrap.php';

use Hbaes\Reisekosten\Reisen\Spesenarten;

global $wpdb;
$fehler = 0;
$t      = function ( string $text, bool $ok, string $info = '' ) use ( &$fehler ) {
	if ( ! $ok ) {
		++$fehler;
	}
	echo ( $ok ? 'OK     ' : 'FEHLER ' ) . $text . ( '' !== $info ? "  [$info]" : '' ) . PHP_EOL;
};

// Liste sichern und immer zurücksetzen.
$vorher        = get_option( Spesenarten::OPTION, null );
$zuruecksetzen = function () use ( $vorher ) {
	static $erledigt = false;
	if ( ! $erledigt ) {
		$erledigt = true;
		if ( null === $vorher ) {
			delete_option( Spesenarten::OPTION );
		} else {
			update_option( Spesenarten::OPTION, $vorher );
		}
	}
};
register_shutdown_function( $zuruecksetzen );
$neu_lesen = function (): array {
	wp_cache_delete( 'alloptions', 'options' );
	wp_cache_delete( Spesenarten::OPTION, 'options' );
	return (array) get_option( Spesenarten::OPTION, array() );
};

// Schema.
$spalten = $wpdb->get_col( $wpdb->prepare( 'SHOW COLUMNS FROM %i', rk( \Hbaes\Reisekosten\Infrastruktur\Datenbank::class )->tabelle( 'spesen' ) ) );
$t( 'Schema 13+: Spalten menge und einzelpreis', (int) get_option( 'hbaes_reisekosten_schema_version' ) >= 13 && in_array( 'menge', $spalten, true ) && in_array( 'einzelpreis', $spalten, true ) );

// Bereinigen.
$sauber = rk( \Hbaes\Reisekosten\Admin\Einstellungen::class )->spesenarten_bereinigen(
	array(
		'gesendet' => '1',
		'zeilen'   => array(
			array(
				'name'  => ' Druckkosten ',
				'preis' => '0,10',
			),
			array(
				'name'  => 'druckkosten',
				'preis' => '0.20',
			),
			array(
				'name'  => 'Sonstige',
				'preis' => '1',
			),
			array(
				'name'  => 'Porto',
				'preis' => '0',
			),
			array(
				'name'  => '',
				'preis' => '5',
			),
			array(
				'name'  => 'Portokosten',
				'preis' => '0.85',
			),
		),
	)
);
$t(
	'Bereinigen: getrimmt, Komma, doppelt/„Sonstige“/Preis 0/leer verworfen',
	array(
		array(
			'name'  => 'Druckkosten',
			'preis' => 0.1,
		),
		array(
			'name'  => 'Portokosten',
			'preis' => 0.85,
		),
	) === $sauber,
	wp_json_encode( $sauber )
);
$meldungen = implode( ' ', wp_list_pluck( get_settings_errors( Spesenarten::OPTION ), 'message' ) );
$t( 'Bereinigen: Meldung nennt die verworfenen Einträge', str_contains( $meldungen, '„druckkosten“' ) && str_contains( $meldungen, '„Sonstige“' ) && str_contains( $meldungen, '„Porto“' ) );
$t( 'Bereinigen: keine Liste in der Eingabe → bisherige bleibt', rk( Spesenarten::class )->alle() === rk( \Hbaes\Reisekosten\Admin\Einstellungen::class )->spesenarten_bereinigen( null ) );

// Liste setzen (mit Protokoll).
$log_tab = $wpdb->prefix . 'hbaes_rk_log';
update_option( Spesenarten::OPTION, array() );
update_option( Spesenarten::OPTION, $sauber );
$log = (string) $wpdb->get_var( $wpdb->prepare( "SELECT kontext FROM %i WHERE id > %d AND bereich = 'einstellungen' AND nachricht LIKE %s ORDER BY id DESC LIMIT 1", $log_tab, $GLOBALS['rk_sicherung']['log'], 'Spesenarten%' ) );
$t( 'Änderung der Liste protokolliert', str_contains( $log, '"Druckkosten":{"alt":null,"neu":0.1}' ), $log );
$t( 'finden(): Groß-/Kleinschreibung egal', 0.85 === ( rk( Spesenarten::class )->finden( 'PORTOKOSTEN' )['preis'] ?? null ) && null === rk( Spesenarten::class )->finden( 'Taxi' ) );

// Spesen speichern.
$alt = get_user_by( 'login', 'rktest_spesenarten' );
if ( $alt ) {
	wp_delete_user( $alt->ID );
}
$nutzer = wp_insert_user(
	array(
		'user_login' => 'rktest_spesenarten',
		'user_pass'  => wp_generate_password(),
		'role'       => 'hbaes_rk_nutzer',
	)
);
$reise  = (int) rk( \Hbaes\Reisekosten\Reisen\ReiseService::class )->anlegen(
	array(
		'zweck'     => 'RKTEST Spesenarten',
		'reiseziel' => 'Linz',
		'beginn'    => '2026-09-14T08:00',
		'ende'      => '2026-09-14T12:00',
	),
	$nutzer
);
$speichern = fn( array $eingabe, int $pos = 0 ) => rk( \Hbaes\Reisekosten\Reisen\PositionService::class )->position_speichern( 'spesen', $reise, $eingabe + array( 'datum' => '2026-09-14' ), $nutzer, $pos );

$p1 = $speichern(
	array(
		'spesenart_wahl' => 'Druckkosten',
		'menge'          => '120',
		'spesenart'      => 'wird ignoriert',
		'betrag'         => '999',
	)
);
$s1 = rk( \Hbaes\Reisekosten\Reisen\ReiseRepository::class )->position_holen( 'spesen', (int) $p1 );
$t( 'Vordefiniert: 120 × 0,10 € = 12,00 €, Name und Preis übernommen', $s1 && 'Druckkosten' === $s1->spesenart && 120.0 === (float) $s1->menge && 0.1 === (float) $s1->einzelpreis && 12.0 === (float) $s1->betrag, is_wp_error( $p1 ) ? $p1->get_error_message() : wp_json_encode( $s1 ) );
$t( 'Anzeigetext „Druckkosten (120 × 0,10 €)“', $s1 && 'Druckkosten (120 × 0,10 €)' === Spesenarten::text( $s1 ) );

$p2 = $speichern(
	array(
		'spesenart_wahl' => 'sonstige',
		'spesenart'      => 'Startgeld',
		'betrag'         => '25,50',
		'menge'          => '3',
	)
);
$s2 = rk( \Hbaes\Reisekosten\Reisen\ReiseRepository::class )->position_holen( 'spesen', (int) $p2 );
$t( 'Sonstige: Bezeichnung und Betrag frei, ohne Menge/Einzelpreis', $s2 && 'Startgeld' === $s2->spesenart && 25.5 === (float) $s2->betrag && null === $s2->menge && null === $s2->einzelpreis && 'Startgeld' === Spesenarten::text( $s2 ) );

$p3 = $speichern(
	array(
		'spesenart' => 'Parkgebühr',
		'betrag'    => '4',
	)
);
$t( 'Ohne Auswahlfeld (ältere Aufrufe) wie Sonstige', is_int( $p3 ) );

$f1 = $speichern(
	array(
		'spesenart_wahl' => 'Taxi',
		'menge'          => '1',
	)
);
$f2 = $speichern(
	array(
		'spesenart_wahl' => 'Portokosten',
		'menge'          => '0',
	)
);
$t( 'Fehler: unbekannte Spesenart, Menge 0', is_wp_error( $f1 ) && str_contains( $f1->get_error_message(), 'gibt es nicht' ) && is_wp_error( $f2 ) && str_contains( $f2->get_error_message(), 'Menge' ) );

// Preisänderung wirkt nicht auf gespeicherte Spesen, erst beim nächsten Speichern der Position.
update_option(
	Spesenarten::OPTION,
	array(
		array(
			'name'  => 'Druckkosten',
			'preis' => 0.12,
		),
		array(
			'name'  => 'Portokosten',
			'preis' => 0.85,
		),
	)
);
$s1 = rk( \Hbaes\Reisekosten\Reisen\ReiseRepository::class )->position_holen( 'spesen', (int) $p1 );
$t( 'Preisänderung: gespeicherte Spese unverändert', 12.0 === (float) $s1->betrag && 0.1 === (float) $s1->einzelpreis );
$speichern(
	array(
		'spesenart_wahl' => 'Druckkosten',
		'menge'          => '100',
	),
	(int) $p1
);
$s1 = rk( \Hbaes\Reisekosten\Reisen\ReiseRepository::class )->position_holen( 'spesen', (int) $p1 );
$t( 'Bearbeiten: neue Menge, aktueller Preis 0,12 € = 12,00 €', 100.0 === (float) $s1->menge && 0.12 === (float) $s1->einzelpreis && 12.0 === (float) $s1->betrag );
$t( 'Summe der Reise', 41.5 === rk( \Hbaes\Reisekosten\Reisen\ReiseRepository::class )->summen( $reise )['spesen'] );

// HTTP: Formular und Detailseite als Nutzer, Einstellungen als Reisekosten-Admin.
$admin   = wp_insert_user(
	array(
		'user_login' => 'rktest_spesenarten_admin',
		'user_pass'  => wp_generate_password(),
		'role'       => 'hbaes_rk_admin',
	)
);
$ablauf  = time() + HOUR_IN_SECONDS;
$cookies = function ( int $uid ) use ( $ablauf ): array {
	$token = WP_Session_Tokens::get_instance( $uid )->create( $ablauf );
	return array(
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
};
$keks    = array(
	$nutzer => $cookies( $nutzer ),
	$admin  => $cookies( $admin ),
);
$basis   = get_option( 'siteurl' );
$html    = fn( int $wer, string $pfad ) => wp_remote_retrieve_body(
	wp_remote_get(
		$basis . $pfad,
		array(
			'cookies' => $keks[ $wer ],
			'timeout' => 60,
		)
	)
);

$d = $html( $nutzer, '/wp-admin/admin.php?page=hbaes-reisekosten&aktion=ansehen&reise=' . $reise );
$t(
	'Formular: Auswahl mit Sonstige und Spesenarten samt Preis, Mengenfeld',
	str_contains( $d, 'name="spesenart_wahl"' ) && str_contains( $d, 'Sonstige (Bezeichnung und Betrag frei)' )
		&& (bool) preg_match( '#<option value="Druckkosten" data-preis="0.12"\s*>\s*Druckkosten \(0,12 € je Einheit\)#', $d )
		&& str_contains( $d, 'name="menge"' ) && str_contains( $d, 'class="hbaes-rk-spesen"' )
);
$t( 'Detailseite: Anzeigetext mit Menge und Einzelpreis', str_contains( $d, 'Druckkosten (100 × 0,12 €)' ) );

$h = $html( $nutzer, '/wp-admin/admin.php?page=hbaes-reisekosten&aktion=position&reise=' . $reise . '&typ=spesen&pos=' . $p1 );
$t( 'Bearbeiten: Spesenart vorausgewählt, Menge gefüllt, Bezeichnung/Betrag ausgeblendet', (bool) preg_match( '#<option value="Druckkosten" data-preis="0.12"\s+selected#', $h ) && (bool) preg_match( '#name="menge" min="0.01" step="0.01" class="small-text" required value="100(\.00)?"#', $h ) && 2 === preg_match_all( '#<tr class="hbaes-rk-spesen-sonstige" hidden>#', $h ) );

$pdf = rk( \Hbaes\Reisekosten\Pdf\PdfErzeuger::class )->erzeugen( rk( \Hbaes\Reisekosten\Reisen\ReiseRepository::class )->holen( $reise ) );
$t( 'PDF erzeugt', str_starts_with( $pdf['pdf'], '%PDF' ) );

$e = $html( $admin, '/wp-admin/admin.php?page=hbaes-reisekosten-einstellungen' );
$t( 'Einstellungen: Tabelle mit Einträgen und leeren Zeilen', str_contains( $e, 'name="hbaes_reisekosten_spesenarten[zeilen][0][name]" value="Druckkosten"' ) && str_contains( $e, 'name="hbaes_reisekosten_spesenarten[zeilen][4][name]" value=""' ) && ! str_contains( $e, '[zeilen][5]' ) && str_contains( $e, 'Faktor 1' ) );

preg_match( '#name="_wpnonce" value="([a-f0-9]+)"#', $e, $m );
$formular = array(
	'option_page'                                    => 'hbaes_reisekosten_einstellungen',
	'action'                                         => 'update',
	'_wpnonce'                                       => $m[1] ?? '',
	'_wp_http_referer'                               => '/wp-admin/admin.php?page=hbaes-reisekosten-einstellungen',
	'hbaes_reisekosten_spesenarten[gesendet]'        => '1',
	'hbaes_reisekosten_spesenarten[zeilen][0][name]' => 'Druckkosten',
	'hbaes_reisekosten_spesenarten[zeilen][0][preis]' => '0.15',
	'hbaes_reisekosten_spesenarten[zeilen][1][name]' => '',
	'hbaes_reisekosten_spesenarten[zeilen][1][preis]' => '0.85',
	'hbaes_reisekosten_spesenarten[zeilen][2][name]' => 'Kopien farbig',
	'hbaes_reisekosten_spesenarten[zeilen][2][preis]' => '0,50',
);
foreach ( rk( \Hbaes\Reisekosten\Reisen\Saetze::class )->alle() as $k => $v ) {
	$formular[ 'hbaes_reisekosten_saetze[' . $k . ']' ] = (string) $v;
}
$senden = fn( array $felder ) => wp_remote_post(
	$basis . '/wp-admin/options.php',
	array(
		'cookies'     => $keks[ $admin ],
		'redirection' => 0,
		'timeout'     => 60,
		'body'        => $felder,
	)
);
$senden( $formular );
$liste = $neu_lesen();
$t(
	'Speichern: Preis geändert, Eintrag mit leerem Namen entfernt, neuer Eintrag',
	array(
		array(
			'name'  => 'Druckkosten',
			'preis' => 0.15,
		),
		array(
			'name'  => 'Kopien farbig',
			'preis' => 0.5,
		),
	) === $liste,
	wp_json_encode( $liste )
);

// Formular ohne Liste (z. B. älterer Stand): Liste bleibt.
$senden( array_filter( $formular, fn( $k ) => ! str_starts_with( $k, 'hbaes_reisekosten_spesenarten' ), ARRAY_FILTER_USE_KEY ) );
$t( 'Speichern ohne Liste: Liste bleibt', $liste === $neu_lesen() );

foreach ( $keks as $uid => $c ) {
	WP_Session_Tokens::get_instance( $uid )->destroy_all();
}
$zuruecksetzen();

$dbg = WP_CONTENT_DIR . '/debug.log';
$t( 'Keine PHP-Warnungen im debug.log', ! file_exists( $dbg ) || ! preg_match( '/reisekosten/i', (string) file_get_contents( $dbg, false, null, max( 0, filesize( $dbg ) - 20000 ) ) ) );

echo PHP_EOL . ( $fehler ? "$fehler FEHLER" : 'Alle Prüfungen bestanden' ) . PHP_EOL;
