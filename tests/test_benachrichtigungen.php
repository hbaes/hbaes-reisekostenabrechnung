<?php
/**
 * E-Mail-Benachrichtigungen bei Statuswechseln: Empfänger je Stufe, Deep Link, Inhalt, Schalter, Protokoll.
 *
 * Es wird keine Mail versendet: bootstrap.php blockiert wp_mail() im Skript, dieser Test fängt die Mails ab
 * (pre_wp_mail) und wertet nur die an die eigenen Testadressen aus. Die Schalter werden nur per Filter im Skript
 * eingeschaltet, die gespeicherten Einstellungen bleiben unverändert.
 *
 * @package HbaesReisekosten
 */

require __DIR__ . '/bootstrap.php';

use Hbaes\Reisekosten\Reisen\Saetze;
use Hbaes\Reisekosten\Reisen\ReiseService;

global $wpdb;
$fehler = 0;
$t      = function ( string $text, bool $ok, string $info = '' ) use ( &$fehler ) {
	if ( ! $ok ) {
		++$fehler;
	}
	echo ( $ok ? 'OK     ' : 'FEHLER ' ) . $text . ( '' !== $info ? "  [$info]" : '' ) . PHP_EOL;
};

// Schalter per Filter.
$schalter = array();
add_filter(
	'option_' . Saetze::OPTION,
	static function ( $wert ) use ( &$schalter ) {
		return array_merge( is_array( $wert ) ? $wert : array(), $schalter );
	}
);
$mail_an = function ( array $werte = array() ) use ( &$schalter ) {
	$schalter = array_merge(
		array(
			'mail_aktiv'       => 1.0,
			'mail_eingereicht' => 1.0,
			'mail_genehmigt'   => 1.0,
			'mail_entschieden' => 1.0,
			'mail_erstattet'   => 1.0,
		),
		$werte
	);
};
$mail_an();

// Mails abfangen.
$mails = array();
add_filter(
	'pre_wp_mail',
	static function ( $ergebnis, array $atts ) use ( &$mails ) {
		// Anhänge werden nach dem Versand gelöscht: Name und PDF-Kennung hier festhalten.
		$atts['pdf'] = array();
		foreach ( (array) ( $atts['attachments'] ?? array() ) as $datei ) {
			$atts['pdf'][ basename( $datei ) ] = is_file( $datei ) && '%PDF' === file_get_contents( $datei, false, null, 0, 4 );
		}
		$mails[] = $atts;
		return true;
	},
	10,
	2
);

// Testbenutzer.
$benutzer = array();
foreach ( array(
	'antrag' => 'hbaes_rk_nutzer',
	'gen'    => 'hbaes_rk_genehmiger',
	'gen2'   => 'hbaes_rk_genehmiger', // ohne E-Mail-Adresse
	'abr'    => 'hbaes_rk_abrechnung',
	'super'  => 'hbaes_rk_supervisor',
	'wpadm'  => 'administrator',       // hat alle Rechte nur über die Admin-Rolle
	'rkadm'  => 'hbaes_rk_admin',      // darf weder genehmigen noch erstatten
) as $k => $rolle ) {
	$alt = get_user_by( 'login', 'rktest_mail_' . $k );
	if ( $alt ) {
		wp_delete_user( $alt->ID );
	}
	$benutzer[ $k ] = wp_insert_user(
		array(
			'user_login'   => 'rktest_mail_' . $k,
			'user_email'   => 'gen2' === $k ? '' : 'rktest_mail_' . $k . '@example.invalid',
			'display_name' => 'RKTEST ' . ucfirst( $k ),
			'user_pass'    => wp_generate_password(),
			'role'         => $rolle,
		)
	);
}
$adresse = array_flip( array_map( fn( $k ) => 'rktest_mail_' . $k . '@example.invalid', array_keys( $benutzer ) ) );
$wer     = fn( string $mail ) => isset( $adresse[ $mail ] ) ? substr( strstr( $mail, '@', true ), strlen( 'rktest_mail_' ) ) : null;

// Nur Mails an Testadressen, als „wer => Mail“.
$abholen = function () use ( &$mails, $wer ): array {
	$ergebnis = array();
	foreach ( $mails as $m ) {
		foreach ( (array) $m['to'] as $an ) {
			$k = $wer( $an );
			if ( null !== $k ) {
				$ergebnis[ $k ] = $m;
			}
		}
	}
	$mails = array();
	ksort( $ergebnis );
	return $ergebnis;
};

$reise = function ( string $zweck, int $wer ) {
	return (int) rk( ReiseService::class )->anlegen(
		array(
			'zweck'     => 'RKTEST ' . $zweck,
			'reiseziel' => 'Graz',
			'beginn'    => '2026-07-06T07:00',
			'ende'      => '2026-07-06T19:00',
		),
		$wer
	);
};
$wechsel = fn( int $id, string $neu, string $k, string $grund = '', array $erstattung = array() ) => rk( ReiseService::class )->status_wechseln( $id, $neu, $benutzer[ $k ], $grund, $erstattung );

// 1. Einreichen → Genehmiger.
$r1 = $reise( 'Mail eins', $benutzer['antrag'] );
$abholen();
$wechsel( $r1, 'eingereicht', 'antrag' );
$m = $abholen();
$t( 'Eingereicht: Genehmiger und Supervisor, nicht Admin-Rolle allein, nicht ohne Adresse, nicht Abrechnung', array( 'gen', 'super' ) === array_keys( $m ), implode( ',', array_keys( $m ) ) );
$link = admin_url( 'admin.php?page=hbaes-reisekosten&aktion=ansehen&reise=' . $r1 . '&von=genehmigen' );
$t( 'Eingereicht: Betreff, Anrede, Text, Deep Link mit von=genehmigen', isset( $m['gen'] ) && str_contains( $m['gen']['subject'], 'Reise #' . $r1 . ' wartet auf Genehmigung' ) && str_contains( $m['gen']['message'], 'Hallo RKTEST Gen,' ) && str_contains( $m['gen']['message'], 'RKTEST Antrag hat eine Reisekostenabrechnung eingereicht' ) && str_contains( $m['gen']['message'], 'href="' . esc_url( $link ) . '"' ), $m['gen']['subject'] ?? '' );
$t( 'Eingereicht: HTML-Mail mit Button „Reise prüfen“ und Summe', isset( $m['gen'] ) && in_array( 'Content-Type: text/html; charset=UTF-8', (array) $m['gen']['headers'], true ) && str_contains( $m['gen']['message'], '>Reise prüfen</a>' ) && str_contains( $m['gen']['message'], ' €' ) );

// 2. Genehmigen → Abrechnung und Antragsteller.
$wechsel( $r1, 'genehmigt', 'gen' );
$m = $abholen();
$t( 'Genehmigt: Abrechnung, Supervisor und Antragsteller, nicht der Genehmiger', array( 'abr', 'antrag', 'super' ) === array_keys( $m ), implode( ',', array_keys( $m ) ) );
$t( 'Genehmigt: Abrechnung mit von=erstatten, Antragsteller ohne', isset( $m['abr'], $m['antrag'] ) && str_contains( $m['abr']['subject'], 'wartet auf Erstattung' ) && str_contains( $m['abr']['message'], 'von=erstatten' ) && str_contains( $m['abr']['message'], 'von RKTEST Gen genehmigt' ) && str_contains( $m['antrag']['subject'], 'wurde genehmigt' ) && ! str_contains( $m['antrag']['message'], 'von=' ) );

// 3. Erstatten → Antragsteller mit Zahlungsweg.
$wechsel(
	$r1,
	'erstattet',
	'abr',
	'',
	array(
		'erstattet_auf'        => 'ueberweisung',
		'erstattung_bemerkung' => 'Buchung 4711',
	)
);
$m = $abholen();
$t( 'Erstattet: nur der Antragsteller, mit Zahlungsweg', array( 'antrag' ) === array_keys( $m ) && str_contains( $m['antrag']['subject'], 'wurde erstattet' ) && str_contains( $m['antrag']['message'], 'Erstattet auf: Überweisung (Konto) – Buchung 4711' ), $m['antrag']['message'] ?? '' );

$t( 'Erstattet ohne PDF-Schalter: kein Anhang', isset( $m['antrag'] ) && array() === $m['antrag']['pdf'] );

// 3b. PDF nach der Erstattung an Antragsteller und Abrechner.
$mail_an(
	array(
		'mail_erstattet'         => 0.0,
		'mail_pdf_antragsteller' => 1.0,
		'mail_pdf_abrechner'     => 1.0,
	)
);
$r3 = $reise( 'Mail PDF', $benutzer['antrag'] );
$wechsel( $r3, 'eingereicht', 'antrag' );
$wechsel( $r3, 'genehmigt', 'gen' );
$abholen();
$wechsel( $r3, 'erstattet', 'abr', '', array( 'erstattet_auf' => 'bar' ) );
$m         = $abholen();
$pdf_name  = rk( \Hbaes\Reisekosten\Pdf\PdfExport::class )->dateiname( rk( \Hbaes\Reisekosten\Reisen\ReiseRepository::class )->holen( $r3 ) );
$t( 'PDF-Schalter: Antragsteller (auch ohne „Reise erstattet“) und Abrechner', array( 'abr', 'antrag' ) === array_keys( $m ), implode( ',', array_keys( $m ) ) );
$t( 'PDF-Schalter: beide mit gültigem PDF-Anhang unter dem Dateinamen des Downloads', isset( $m['abr'], $m['antrag'] ) && array( $pdf_name => true ) === $m['antrag']['pdf'] && array( $pdf_name => true ) === $m['abr']['pdf'], wp_json_encode( array( $m['antrag']['pdf'] ?? null, $m['abr']['pdf'] ?? null ) ) );
$t( 'PDF-Schalter: Abrechner-Mail mit eigenem Text, Hinweis auf den Anhang', isset( $m['abr'] ) && str_contains( $m['abr']['subject'], 'Abrechnung der Reise #' . $r3 ) && str_contains( $m['abr']['message'], 'Du hast die Reisekostenabrechnung von RKTEST Antrag erstattet' ) && str_contains( $m['abr']['message'], 'Die Abrechnung liegt als PDF bei.' ) );
$t( 'PDF-Schalter: temporäre Datei nach dem Versand gelöscht', array() === glob( trailingslashit( get_temp_dir() ) . 'hbaes-rk-*/' . $pdf_name ) );
$mail_an();

// 4. Ablehnen → Antragsteller mit Begründung.
$r2 = $reise( 'Mail zwei', $benutzer['antrag'] );
$wechsel( $r2, 'eingereicht', 'antrag' );
$abholen();
$wechsel( $r2, 'abgelehnt', 'gen', "Beleg fehlt <b>bitte</b>\nnachreichen" );
$m = $abholen();
// Der Grund wird beim Speichern bereinigt (sanitize_textarea_field entfernt Tags), Zeilenumbrüche bleiben.
$t( 'Abgelehnt: nur der Antragsteller, mit Begründung', array( 'antrag' ) === array_keys( $m ) && str_contains( $m['antrag']['subject'], 'wurde abgelehnt' ) && str_contains( $m['antrag']['message'], "Begründung: Beleg fehlt bitte<br />\nnachreichen" ), $m['antrag']['message'] ?? '' );

// 5. Zurückziehen: keine Mail.
$r3 = $reise( 'Mail drei', $benutzer['antrag'] );
$wechsel( $r3, 'eingereicht', 'antrag' );
$abholen();
$wechsel( $r3, 'entwurf', 'antrag' );
$t( 'Zurückgezogen: keine Mail', array() === $abholen() );

// 6. Eigene Reise des Supervisors.
$r4 = $reise( 'Mail Supervisor', $benutzer['super'] );
$wechsel( $r4, 'eingereicht', 'super' );
$m = $abholen();
$t( 'Supervisor reicht ein: Genehmiger, nicht er selbst', array( 'gen' ) === array_keys( $m ), implode( ',', array_keys( $m ) ) );
$wechsel( $r4, 'genehmigt', 'super' );
$m = $abholen();
$t( 'Supervisor genehmigt eigene Reise: Abrechnung, keine Mail an sich selbst', array( 'abr' ) === array_keys( $m ), implode( ',', array_keys( $m ) ) );

// 7. Schalter.
$mail_an( array( 'mail_eingereicht' => 0.0 ) );
$wechsel( $r3, 'eingereicht', 'antrag' );
$t( 'Einzelschalter „eingereicht“ aus: keine Mail', array() === $abholen() );
$mail_an( array( 'mail_genehmigt' => 0.0 ) );
$wechsel( $r3, 'genehmigt', 'gen' );
$m = $abholen();
$t( 'Einzelschalter „genehmigt“ aus: nur der Antragsteller', array( 'antrag' ) === array_keys( $m ), implode( ',', array_keys( $m ) ) );
$mail_an( array( 'mail_aktiv' => 0.0 ) );
$wechsel(
	$r3,
	'erstattet',
	'abr',
	'',
	array(
		'erstattet_auf'        => 'bar',
		'erstattung_bemerkung' => '',
	)
);
$t( 'Hauptschalter aus: keine Mail', array() === $abholen() );
$mail_an();

// 8. Protokoll und fehlgeschlagener Versand.
$log = (string) $wpdb->get_var( $wpdb->prepare( "SELECT kontext FROM %i WHERE id > %d AND bereich = 'benachrichtigung' AND kontext LIKE %s ORDER BY id LIMIT 1", $wpdb->prefix . 'hbaes_rk_log', $GLOBALS['rk_sicherung']['log'], '%"reise_id":' . $r1 . ',%' ) );
$t( 'Versand protokolliert (Reise, Art, Empfänger-IDs)', str_contains( $log, '"art":"eingereicht"' ) && str_contains( $log, (string) $benutzer['gen'] ), $log );

$r5 = $reise( 'Mail Fehler', $benutzer['antrag'] );
add_filter( 'pre_wp_mail', '__return_false', 20 );
$wechsel( $r5, 'eingereicht', 'antrag' );
remove_filter( 'pre_wp_mail', '__return_false', 20 );
$abholen();
$warnung = (string) $wpdb->get_var( $wpdb->prepare( "SELECT nachricht FROM %i WHERE id > %d AND bereich = 'benachrichtigung' AND stufe = 'warnung' AND kontext LIKE %s", $wpdb->prefix . 'hbaes_rk_log', $GLOBALS['rk_sicherung']['log'], '%"reise_id":' . $r5 . ',%' ) );
$t( 'Fehlgeschlagener Versand als Warnung protokolliert', str_contains( $warnung, 'konnte nicht versendet werden' ), $warnung );

// 9. Einstellungsseite.
$ablauf  = time() + HOUR_IN_SECONDS;
$token   = WP_Session_Tokens::get_instance( $benutzer['rkadm'] )->create( $ablauf );
$cookies = array(
	new WP_Http_Cookie(
		array(
			'name'  => AUTH_COOKIE,
			'value' => wp_generate_auth_cookie( $benutzer['rkadm'], $ablauf, 'auth', $token ),
		)
	),
	new WP_Http_Cookie(
		array(
			'name'  => LOGGED_IN_COOKIE,
			'value' => wp_generate_auth_cookie( $benutzer['rkadm'], $ablauf, 'logged_in', $token ),
		)
	),
);
$e       = wp_remote_retrieve_body(
	wp_remote_get(
		get_option( 'siteurl' ) . '/wp-admin/admin.php?page=hbaes-reisekosten-einstellungen',
		array(
			'cookies' => $cookies,
			'timeout' => 60,
		)
	)
);
$felder  = array( 'verpflegung_abrechnen', 'uebernachtungen_abrechnen', 'mail_aktiv', 'mail_eingereicht', 'mail_genehmigt', 'mail_entschieden', 'mail_erstattet', 'mail_pdf_antragsteller', 'mail_pdf_abrechner' );
$t(
	'Einstellungsseite: Abschnitte „Abgerechnete Kostenarten“ und „E-Mail-Benachrichtigungen“ mit allen Schaltern',
	(bool) preg_match( '#<h2[^>]*>Abgerechnete Kostenarten</h2>#', $e ) && (bool) preg_match( '#<h2[^>]*>E-Mail-Benachrichtigungen</h2>#', $e )
		&& array() === array_filter( $felder, fn( $f ) => ! str_contains( $e, 'name="hbaes_reisekosten_saetze[' . $f . ']" value="1"' ) )
);
WP_Session_Tokens::get_instance( $benutzer['rkadm'] )->destroy_all();

$dbg = WP_CONTENT_DIR . '/debug.log';
$t( 'Keine PHP-Warnungen im debug.log', ! file_exists( $dbg ) || ! preg_match( '/reisekosten/i', (string) file_get_contents( $dbg, false, null, max( 0, filesize( $dbg ) - 20000 ) ) ) );

echo PHP_EOL . ( $fehler ? "$fehler FEHLER" : 'Alle Prüfungen bestanden' ) . PHP_EOL;
