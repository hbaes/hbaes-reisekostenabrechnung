<?php
/**
 * Rolle Supervisor: Vier-Augen-Prinzip aufheben (eigene Reisen genehmigen, ablehnen, erstatten),
 * Protokoll als Warnung, Hinweis auf Detailseite und im PDF, eigene Reisen in den Arbeitslisten.
 *
 * @package HbaesReisekosten
 */

global $wpdb;
require __DIR__ . '/bootstrap.php';
require_once ABSPATH . 'wp-admin/includes/user.php';

use Hbaes\Reisekosten\Rechte\Berechtigungen;
use Hbaes\Reisekosten\Rechte\Rollen;
use Hbaes\Reisekosten\Reisen\ReiseRepository;
use Hbaes\Reisekosten\Reisen\ReiseService;
use Hbaes\Reisekosten\Reisen\Status;

$fehler = 0;
$t      = function ( string $text, bool $ok, string $info = '' ) use ( &$fehler ) {
	if ( ! $ok ) {
		++$fehler;
	}
	echo ( $ok ? 'OK     ' : 'FEHLER ' ) . $text . ( '' !== $info ? "  [$info]" : '' ) . PHP_EOL;
};

$log_tab = rk( \Hbaes\Reisekosten\Infrastruktur\Datenbank::class )->tabelle( 'log' );
$log_max = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COALESCE(MAX(id), 0) FROM %i', $log_tab ) );
$dienst  = rk( ReiseService::class );
$repo    = rk( ReiseRepository::class );
$rechte  = rk( Berechtigungen::class );

// --- Rollen ---
$t( 'Schema-Version aktuell', \Hbaes\Reisekosten\Installation\Schema::SCHEMA_VERSION === (string) get_option( \Hbaes\Reisekosten\Installation\Schema::OPTION_SCHEMA ) );
$rolle = get_role( Rollen::ROLLE_SUPERVISOR );
$t( 'Rolle Supervisor angelegt', null !== $rolle );
foreach ( array( Rollen::CAP_ERFASSEN, Rollen::CAP_GENEHMIGEN, Rollen::CAP_ERSTATTEN, Rollen::CAP_VIER_AUGEN_AUFHEBEN ) as $cap ) {
	// Ab 2.0.0 haben Rollen eines Mandanten die Rechte mit Kennung (hbaes_rk_m1_…), nicht die ohne.
	$t( "Supervisor hat $cap im Standard-Mandanten", null !== $rolle && $rolle->has_cap( Rollen::cap( $cap, 1 ) ) && ! $rolle->has_cap( $cap ) );
}
$t( 'Supervisor hat kein verwalten', null !== $rolle && ! $rolle->has_cap( Rollen::cap( Rollen::CAP_VERWALTEN, 1 ) ) && ! $rolle->has_cap( Rollen::CAP_VERWALTEN ) );
$admin_rolle = get_role( 'administrator' );
$t( 'WP-Administrator hat das Vier-Augen-Recht nicht', null !== $admin_rolle && ! $admin_rolle->has_cap( Rollen::CAP_VIER_AUGEN_AUFHEBEN ) );

// --- Testbenutzer mit Login-Cookies ---
$basis    = untrailingslashit( get_option( 'siteurl' ) );
$ablauf   = time() + HOUR_IN_SECONDS;
$benutzer = array();
foreach ( array(
	'sup'  => Rollen::ROLLE_SUPERVISOR,
	'gen'  => Rollen::ROLLE_GENEHMIGER,
	'wadm' => 'administrator',
) as $k => $rollen_slug ) {
	$alt = get_user_by( 'login', 'rktest_' . $k );
	if ( $alt ) {
		wp_delete_user( $alt->ID );
	}
	$uid            = wp_insert_user(
		array(
			'user_login'   => 'rktest_' . $k,
			'display_name' => 'RKTEST ' . ucfirst( $k ),
			'user_pass'    => wp_generate_password(),
			'role'         => $rollen_slug,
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
$sup  = $benutzer['sup']['id'];
$gen  = $benutzer['gen']['id'];
$wadm = $benutzer['wadm']['id'];
$html = fn( $wer, $pfad ) => wp_remote_retrieve_body(
	wp_remote_get(
		$basis . $pfad,
		array(
			'cookies'     => $benutzer[ $wer ]['cookies'],
			'redirection' => 0,
			'timeout'     => 30,
		)
	)
);

$t( 'Vier-Augen-Ausnahme: Supervisor ja', $rechte->darf_vier_augen_aufheben( $sup ) );
$t( 'Vier-Augen-Ausnahme: Genehmiger nein', ! $rechte->darf_vier_augen_aufheben( $gen ) );
$t( 'Vier-Augen-Ausnahme: WP-Administrator nein', ! $rechte->darf_vier_augen_aufheben( $wadm ) );
$t( 'Listen-Ausschluss Supervisor = 0', 0 === $rechte->listen_ausschluss( $sup ) );
$t( 'Listen-Ausschluss Genehmiger = eigene ID', $gen === $rechte->listen_ausschluss( $gen ) );

$anlegen   = function ( string $zweck, int $wer ) use ( $dienst ) {
	return $dienst->anlegen(
		array(
			'zweck'     => $zweck,
			'reiseziel' => 'Linz',
			'beginn'    => '2026-11-10 08:00',
			'ende'      => '2026-11-10 18:00',
		),
		$wer
	);
};
$warnungen = fn( int $reise_id ) => (int) $wpdb->get_var(
	$wpdb->prepare(
		"SELECT COUNT(*) FROM %i WHERE id > %d AND stufe = 'warnung' AND bereich = 'status' AND kontext LIKE %s AND nachricht LIKE %s",
		$log_tab,
		$log_max,
		'%"reise_id":' . $reise_id . ',%',
		'%ohne Vier-Augen-Prinzip%'
	)
);

// --- Supervisor: eigene Reise genehmigen und erstatten ---
$r_eigen = $anlegen( 'RKTEST Supervisor eigen', $sup );
$t( 'Eigene Reise angelegt', is_int( $r_eigen ) );
$t( 'Entwurf: Genehmigen nicht möglich (erst einreichen)', ! $rechte->darf_wechseln( $repo->holen( $r_eigen ), Status::GENEHMIGT, $sup ) );
$dienst->status_wechseln( $r_eigen, Status::EINGEREICHT, $sup );

$liste = $repo->nach_status( array( Status::EINGEREICHT ), $rechte->listen_ausschluss( $sup ) );
$t( 'Arbeitsliste des Supervisors enthält die eigene Reise', in_array( $r_eigen, array_map( fn( $r ) => (int) $r->id, $liste ), true ) );
$liste = $repo->nach_status( array( Status::EINGEREICHT ), $rechte->listen_ausschluss( $gen ) );
$t( 'Arbeitsliste des Genehmigers enthält die Reise des Supervisors', in_array( $r_eigen, array_map( fn( $r ) => (int) $r->id, $liste ), true ) );

$h = $html( 'sup', '/wp-admin/admin.php?page=hbaes-reisekosten-genehmigen' );
$t( 'Seite „Zu genehmigen“ (Supervisor) zeigt die eigene Reise', str_contains( $h, 'RKTEST Supervisor eigen' ) );

$erg = $dienst->status_wechseln( $r_eigen, Status::GENEHMIGT, $sup );
$t( 'Supervisor genehmigt die eigene Reise', true === $erg, is_wp_error( $erg ) ? $erg->get_error_message() : '' );
$reise = $repo->holen( $r_eigen );
$t( 'Status genehmigt, entschieden_von = Antragsteller', Status::GENEHMIGT === $reise->status && $sup === (int) $reise->entschieden_von );
$t( 'Status::selbst_entschieden()', Status::selbst_entschieden( $reise ) && ! Status::selbst_erstattet( $reise ) );
$t( 'Genehmigung als Warnung protokolliert', 1 === $warnungen( $r_eigen ) );

$erg = $dienst->status_wechseln(
	$r_eigen,
	Status::ERSTATTET,
	$sup,
	'',
	array(
		'erstattet_auf'        => 'sonstiges',
		'erstattung_bemerkung' => 'RKTEST Gutschrift',
	)
);
$t( 'Supervisor erstattet die eigene Reise', true === $erg, is_wp_error( $erg ) ? $erg->get_error_message() : '' );
$reise = $repo->holen( $r_eigen );
$t( 'Status::selbst_erstattet()', Status::ERSTATTET === $reise->status && Status::selbst_erstattet( $reise ) );
$t( 'Erstattung als Warnung protokolliert', 2 === $warnungen( $r_eigen ) );

$h = $html( 'sup', '/wp-admin/admin.php?page=hbaes-reisekosten&aktion=ansehen&reise=' . $r_eigen );
$t( 'Detailseite: Hinweis bei Entscheidung und Erstattung', 2 === substr_count( $h, 'eigene Reise, ohne Vier-Augen-Prinzip' ), (string) substr_count( $h, 'eigene Reise, ohne Vier-Augen-Prinzip' ) );

// PDF: Seiteninhalte entpacken und nach dem Hinweis suchen.
$pdf_text  = function ( int $reise_id ) use ( $repo ): string {
	$pdf  = rk( \Hbaes\Reisekosten\Pdf\PdfErzeuger::class )->erzeugen( $repo->holen( $reise_id ) )['pdf'];
	$text = $pdf;
	preg_match_all( '/stream\r?\n(.*?)\r?\nendstream/s', $pdf, $treffer );
	foreach ( $treffer[1] as $daten ) {
		$entpackt = @gzuncompress( $daten ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Nicht jeder Stream ist komprimiert.
		$text    .= false !== $entpackt ? $entpackt : '';
	}
	return $text;
};
$pdf_eigen = $pdf_text( $r_eigen );
$t( 'PDF: Hinweis bei Entscheidung und Erstattung', 2 === substr_count( $pdf_eigen, 'ohne Vier-Augen-Prinzip' ) );
$t( 'PDF: Erstattet auf', str_contains( $pdf_eigen, 'Erstattet auf' ) && str_contains( $pdf_eigen, 'RKTEST Gutschrift' ) );

// --- Supervisor: eigene Reise ablehnen ---
$r_abl = $anlegen( 'RKTEST Supervisor ablehnen', $sup );
$dienst->status_wechseln( $r_abl, Status::EINGEREICHT, $sup );
$erg = $dienst->status_wechseln( $r_abl, Status::ABGELEHNT, $sup, 'RKTEST Grund' );
$t( 'Supervisor lehnt die eigene Reise ab', true === $erg && Status::ABGELEHNT === $repo->holen( $r_abl )->status );
$t( 'Ablehnung als Warnung protokolliert', 1 === $warnungen( $r_abl ) );

// --- Supervisor: fremde Reise wie bisher, ohne Hinweis ---
$r_fremd = $anlegen( 'RKTEST Genehmiger fremd', $gen );
$dienst->status_wechseln( $r_fremd, Status::EINGEREICHT, $gen );
$erg = $dienst->status_wechseln( $r_fremd, Status::GENEHMIGT, $sup );
$t( 'Supervisor genehmigt eine fremde Reise', true === $erg );
$t( 'Fremde Reise: keine Warnung, kein Hinweis', 0 === $warnungen( $r_fremd ) && ! Status::selbst_entschieden( $repo->holen( $r_fremd ) ) );
$t( 'PDF der fremden Reise ohne Hinweis', ! str_contains( $pdf_text( $r_fremd ), 'ohne Vier-Augen-Prinzip' ) );

// --- Vier-Augen-Prinzip gilt weiter für alle anderen ---
$r_gen = $anlegen( 'RKTEST Genehmiger eigen', $gen );
$dienst->status_wechseln( $r_gen, Status::EINGEREICHT, $gen );
$erg = $dienst->status_wechseln( $r_gen, Status::GENEHMIGT, $gen );
$t( 'Genehmiger darf die eigene Reise nicht genehmigen', is_wp_error( $erg ) && Status::EINGEREICHT === $repo->holen( $r_gen )->status );
$h = $html( 'gen', '/wp-admin/admin.php?page=hbaes-reisekosten-genehmigen' );
$t( 'Seite „Zu genehmigen“ (Genehmiger) ohne die eigene Reise', ! str_contains( $h, 'RKTEST Genehmiger eigen' ) && str_contains( $h, 'Zu genehmigen' ) );

$r_wadm = $anlegen( 'RKTEST WP-Admin eigen', $wadm );
$dienst->status_wechseln( $r_wadm, Status::EINGEREICHT, $wadm );
$erg = $dienst->status_wechseln( $r_wadm, Status::GENEHMIGT, $wadm );
$t( 'WP-Administrator darf die eigene Reise nicht genehmigen', is_wp_error( $erg ) && Status::EINGEREICHT === $repo->holen( $r_wadm )->status );

echo PHP_EOL . ( $fehler ? "$fehler FEHLER" : 'Alle Prüfungen bestanden' ) . PHP_EOL;
