<?php
global $wpdb;
require __DIR__ . '/bootstrap.php';
require_once ABSPATH . 'wp-admin/includes/user.php';
$fehler = 0;
$t      = function ( string $text, bool $ok, string $info = '' ) use ( &$fehler ) {
	if ( ! $ok ) {
		++$fehler;
	}
	echo ( $ok ? 'OK     ' : 'FEHLER ' ) . $text . ( '' !== $info ? "  [$info]" : '' ) . PHP_EOL;
};

$belege = rk( \Hbaes\Reisekosten\Infrastruktur\Pfade::class )->belege_verzeichnis();
$backup = rk( \Hbaes\Reisekosten\Infrastruktur\Pfade::class )->backup_verzeichnis();
echo "Belege: $belege\nBackup: $backup\n";
$pfade = rk( \Hbaes\Reisekosten\Infrastruktur\Pfade::class );
if ( defined( 'HBAES_REISEKOSTEN_BELEGE_DIR' ) ) {
	$t( 'Konstante wird genutzt', $pfade->pfad_aus_konstante( 'HBAES_REISEKOSTEN_BELEGE_DIR' ) === $belege );
} else {
	$t( 'Ohne Konstante Ordner in uploads', str_ends_with( $belege, '/uploads/' . \Hbaes\Reisekosten\Infrastruktur\Pfade::BELEGE_ORDNER . '/' ) );
}
if ( ! defined( 'HBAES_REISEKOSTEN_BACKUP_DIR' ) ) {
	$t( 'Backup-Ordner liegt neben dem Belegordner', trailingslashit( dirname( untrailingslashit( $belege ) ) ) . \Hbaes\Reisekosten\Infrastruktur\Pfade::BACKUP_ORDNER . '/' === $backup );
}
if ( defined( 'HBAES_REISEKOSTEN_BELEGE_DIR' ) && ! $pfade->im_webroot( $belege ) ) {
	$t( 'Belegordner außerhalb des Webroots', true );
} else {
	echo 'HINWEIS Belegordner liegt im Webroot (Konstante HBAES_REISEKOSTEN_BELEGE_DIR setzen)' . PHP_EOL;
}
$t( 'Uploads-Ordner gilt als Webroot', rk( \Hbaes\Reisekosten\Infrastruktur\Pfade::class )->im_webroot( wp_upload_dir( null, false )['basedir'] . '/x' ) );

// 1. Umzug: alter Ordner (simuliert) mit Datei, Unterordner und Schutzdateien.
$alt = WP_CONTENT_DIR . '/uploads/rktest-alt-belege/';
wp_mkdir_p( $alt . '2025' );
file_put_contents( $alt . '2025/rktestumzug.pdf', '%PDF-umzug' );
file_put_contents( $alt . '.htaccess', 'Require all denied' );
file_put_contents( $alt . 'index.php', '<?php // Silence' );
$vorher = get_option( \Hbaes\Reisekosten\Installation\Speicherort::OPTION );
update_option(
	\Hbaes\Reisekosten\Installation\Speicherort::OPTION,
	array(
		'belege' => $alt,
		'backup' => $backup,
	),
	false
);
rk( \Hbaes\Reisekosten\Installation\Speicherort::class )->pruefen();
$t( 'Datei an neuen Ort verschoben', is_file( $belege . '2025/rktestumzug.pdf' ) && '%PDF-umzug' === file_get_contents( $belege . '2025/rktestumzug.pdf' ) );
$t( 'Alter Ordner entfernt', ! is_dir( $alt ) );
$t( 'Schutzdateien am Ziel vorhanden', is_file( $belege . '.htaccess' ) && is_file( $belege . 'index.php' ) );
$t( 'Option aktualisiert', get_option( \Hbaes\Reisekosten\Installation\Speicherort::OPTION )['belege'] === $belege );
$log = rk( \Hbaes\Reisekosten\Infrastruktur\Log::class )->eintraege( 5 );
$t( 'Umzug protokolliert', isset( $log[0] ) && str_contains( $log[0]->nachricht, 'Beleg-Ordner verlegt, 1 Dateien' ), $log[0]->nachricht ?? '' );
wp_delete_file( $belege . '2025/rktestumzug.pdf' );
if ( is_dir( $belege . '2025' ) ) {
	rmdir( $belege . '2025' );
}

// 2. Konflikt: gleiche Datei existiert am Ziel → alter Ordner bleibt.
wp_mkdir_p( $alt );
wp_mkdir_p( $belege . 'k' );
file_put_contents( $alt . 'k.pdf', 'alt' );
wp_mkdir_p( $belege );
file_put_contents( $belege . 'k.pdf', 'neu' );
update_option(
	\Hbaes\Reisekosten\Installation\Speicherort::OPTION,
	array(
		'belege' => $alt,
		'backup' => $backup,
	),
	false
);
rk( \Hbaes\Reisekosten\Installation\Speicherort::class )->pruefen();
$t( 'Konflikt: nichts überschrieben, alter Ordner bleibt', 'neu' === file_get_contents( $belege . 'k.pdf' ) && is_file( $alt . 'k.pdf' ) && get_option( \Hbaes\Reisekosten\Installation\Speicherort::OPTION )['belege'] === $alt );
$log = rk( \Hbaes\Reisekosten\Infrastruktur\Log::class )->eintraege( 1 );
$t( 'Konflikt als Fehler protokolliert', 'fehler' === ( $log[0]->stufe ?? '' ) );
wp_delete_file( $alt . 'k.pdf' );
if ( is_dir( $alt ) ) {
	rmdir( $alt );
}
wp_delete_file( $belege . 'k.pdf' );
if ( is_dir( $belege . 'k' ) ) {
	rmdir( $belege . 'k' );
}
rk( \Hbaes\Reisekosten\Installation\Speicherort::class )->pruefen();
$t( 'Nach Behebung: Option zeigt auf neuen Ort', get_option( \Hbaes\Reisekosten\Installation\Speicherort::OPTION )['belege'] === $belege );

// 3. Verschachtelte Ordner werden abgelehnt.
update_option(
	\Hbaes\Reisekosten\Installation\Speicherort::OPTION,
	array(
		'belege' => $belege . 'unter/',
		'backup' => $backup,
	),
	false
);
wp_mkdir_p( $belege . 'unter' );
rk( \Hbaes\Reisekosten\Installation\Speicherort::class )->pruefen();
$t( 'Verschachtelt → abgelehnt', get_option( \Hbaes\Reisekosten\Installation\Speicherort::OPTION )['belege'] === $belege . 'unter/' );
if ( is_dir( $belege . 'unter' ) ) {
	rmdir( $belege . 'unter' );
}
rk( \Hbaes\Reisekosten\Installation\Speicherort::class )->pruefen();

// 4. Upload über HTTP landet außerhalb des Webroots, Download klappt, direkte URL gibt es nicht.
$basis = get_option( 'siteurl' );
$alt_u = get_user_by( 'login', 'rktest_ort' );
if ( $alt_u ) {
	wp_delete_user( $alt_u->ID );
}
$uid     = wp_insert_user(
	array(
		'user_login' => 'rktest_ort',
		'user_pass'  => wp_generate_password(),
		'role'       => 'hbaes_rk_nutzer',
	)
);
$ablauf  = time() + HOUR_IN_SECONDS;
$token   = WP_Session_Tokens::get_instance( $uid )->create( $ablauf );
$cookies = array(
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
wp_set_current_user( $uid );
$id    = rk( \Hbaes\Reisekosten\Reisen\ReiseService::class )->anlegen(
	array(
		'zweck'     => 'RKTEST Ort',
		'reiseziel' => 'Wien',
		'beginn'    => '2026-11-10 08:00',
		'ende'      => '2026-11-10 18:00',
	),
	$uid
);
$fahrt = rk( \Hbaes\Reisekosten\Reisen\PositionService::class )->position_speichern(
	'fahrtkosten',
	$id,
	array(
		'datum'          => '2026-11-10',
		'verkehrsmittel' => 'pkw_privat',
		'strecke'        => 'A',
		'kilometer'      => '135',
	),
	$uid
);
wp_set_current_user( 0 );

$html = wp_remote_retrieve_body(
	wp_remote_get(
		$basis . '/wp-admin/admin.php?page=hbaes-reisekosten&aktion=ansehen&reise=' . $id,
		array(
			'cookies' => $cookies,
			'timeout' => 30,
		)
	)
);
preg_match( '/<form\b[^>]*>(?:(?!<\/form>).)*value="hbaes_rk_beleg_hochladen".*?<\/form>/s', $html, $m );
preg_match( '/name="_wpnonce" value="([a-f0-9]+)"/', $m[0] ?? '', $n );
$t( 'Detailseite: Fahrtformular mit Klasse, Button, Sätzen', str_contains( $html, 'class="hbaes-rk-fahrt"' ) && str_contains( $html, 'hbaes-rk-berechnen' ) && str_contains( $html, 'data-km-satz="0.30"' ) && str_contains( $html, 'data-km-satz="0.20"' ) );
$t( 'Skript reisen.js eingebunden', (bool) preg_match( '#admin/js/reisen\.js\?ver=#', $html ) );
$js = wp_remote_get( $basis . '/wp-content/plugins/hbaes-reisekostenabrechnung/admin/js/reisen.js' );
$t( 'reisen.js abrufbar', '200' === (string) wp_remote_retrieve_response_code( $js ) && str_contains( wp_remote_retrieve_body( $js ), 'hbaes-rk-berechnen' ) );

$pos_html = wp_remote_retrieve_body(
	wp_remote_get(
		$basis . '/wp-admin/admin.php?page=hbaes-reisekosten&aktion=position&typ=fahrtkosten&reise=' . $id . '&pos=' . $fahrt,
		array(
			'cookies' => $cookies,
			'timeout' => 30,
		)
	)
);
$t( 'Bearbeiten-Seite: Button und gespeicherter Betrag 40.50', str_contains( $pos_html, 'hbaes-rk-berechnen' ) && (bool) preg_match( '/name="betrag"[^>]*value="40\.5/', $pos_html ) );

$grenze = 'rk' . wp_generate_password( 12, false );
$pdf    = "%PDF-1.4\n%%EOF";
$body   = '';
foreach ( array(
	'action'       => 'hbaes_rk_beleg_hochladen',
	'_wpnonce'     => $n[1] ?? '',
	'reise_id'     => $id,
	'beschreibung' => 'x',
) as $k => $v ) {
	$body .= "--$grenze\r\nContent-Disposition: form-data; name=\"$k\"\r\n\r\n$v\r\n";
}
$body .= "--$grenze\r\nContent-Disposition: form-data; name=\"beleg\"; filename=\"taxi.pdf\"\r\nContent-Type: application/pdf\r\n\r\n$pdf\r\n--$grenze--\r\n";
wp_remote_post(
	$basis . '/wp-admin/admin-post.php',
	array(
		'cookies'     => $cookies,
		'redirection' => 0,
		'timeout'     => 30,
		'body'        => $body,
		'headers'     => array( 'Content-Type' => 'multipart/form-data; boundary=' . $grenze ),
	)
);
$beleg = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE reise_id = %d', rk( \Hbaes\Reisekosten\Infrastruktur\Datenbank::class )->tabelle( 'belege' ), $id ) );
$t( 'Upload liegt im privaten Ordner', $beleg && is_file( $belege . $beleg->dateipfad ), $beleg ? $belege . $beleg->dateipfad : 'kein Beleg' );
$t( 'Nichts im alten uploads-Ordner', ! is_dir( wp_upload_dir( null, false )['basedir'] . '/' . \Hbaes\Reisekosten\Infrastruktur\Pfade::BELEGE_ORDNER ) || ! glob( wp_upload_dir( null, false )['basedir'] . '/' . \Hbaes\Reisekosten\Infrastruktur\Pfade::BELEGE_ORDNER . '/*/*' ) );
$direkt = wp_remote_get( $basis . '/wp-content/uploads/' . \Hbaes\Reisekosten\Infrastruktur\Pfade::BELEGE_ORDNER . '/' . ( $beleg->dateipfad ?? '' ) );
$t( 'Direkte URL liefert die Datei nicht', wp_remote_retrieve_body( $direkt ) !== $pdf, 'HTTP ' . wp_remote_retrieve_response_code( $direkt ) );
$dl = wp_remote_get(
	$basis . '/wp-admin/admin-post.php?action=hbaes_rk_beleg_herunterladen&beleg=' . ( $beleg->id ?? 0 ) . '&_wpnonce=' . ( preg_match( '/hbaes_rk_beleg_herunterladen[^"]*_wpnonce=([a-f0-9]+)/', html_entity_decode( wp_remote_retrieve_body( wp_remote_get( $basis . '/wp-admin/admin.php?page=hbaes-reisekosten&aktion=ansehen&reise=' . $id, array( 'cookies' => $cookies ) ) ) ), $d ) ? $d[1] : '' ),
	array(
		'cookies' => $cookies,
		'timeout' => 30,
	)
);
$t( 'Download über das Plugin funktioniert', wp_remote_retrieve_body( $dl ) === $pdf );

// 5. Einstellungsseite zeigt Speicherorte (als Admin).
$admin  = get_users(
	array(
		'role'   => 'administrator',
		'number' => 1,
	)
)[0];
$token2 = WP_Session_Tokens::get_instance( $admin->ID )->create( $ablauf );
$cook2  = array(
	new WP_Http_Cookie(
		array(
			'name'  => AUTH_COOKIE,
			'value' => wp_generate_auth_cookie( $admin->ID, $ablauf, 'auth', $token2 ),
		)
	),
	new WP_Http_Cookie(
		array(
			'name'  => LOGGED_IN_COOKIE,
			'value' => wp_generate_auth_cookie( $admin->ID, $ablauf, 'logged_in', $token2 ),
		)
	),
);
$einst  = wp_remote_retrieve_body(
	wp_remote_get(
		$basis . '/wp-admin/admin.php?page=hbaes-reisekosten-einstellungen',
		array(
			'cookies' => $cook2,
			'timeout' => 30,
		)
	)
);
$t( 'Einstellungen: Speicherorte, außerhalb, aus Konstante, keine Warnung', str_contains( $einst, 'Speicherorte' ) && str_contains( $einst, '✓ außerhalb des Webroots' ) && str_contains( $einst, 'Festgelegt über die Konstante HBAES_REISEKOSTEN_BELEGE_DIR.' ) && ! str_contains( $einst, 'liegen innerhalb des Webroots' ) );
$t( 'Einstellungen: Ordner des aktiven Mandanten (Belege und Backups mit m<id>/) getrennt von den Grundordnern', str_contains( $einst, 'Grundordner (alle Mandanten)' ) && str_contains( $einst, esc_html( wp_normalize_path( rk( \Hbaes\Reisekosten\Infrastruktur\Pfade::class )->belege_verzeichnis() . 'm' ) ) ) && str_contains( $einst, esc_html( wp_normalize_path( rk( \Hbaes\Reisekosten\Infrastruktur\Pfade::class )->backup_verzeichnis() . 'm' ) ) ) );
WP_Session_Tokens::get_instance( $admin->ID )->destroy( $token2 );

// Aufräumen.
wp_set_current_user( $uid );
rk( \Hbaes\Reisekosten\Reisen\ReiseService::class )->loeschen( $id, $uid );
wp_set_current_user( 0 );
WP_Session_Tokens::get_instance( $uid )->destroy_all();
wp_delete_user( $uid );
$t( 'Testreise im Papierkorb', null === rk( \Hbaes\Reisekosten\Reisen\ReiseRepository::class )->holen( $id ) );

echo PHP_EOL . ( $fehler ? "$fehler FEHLER" : 'Alle Prüfungen bestanden' ) . PHP_EOL;
