<?php
global $wpdb;
require __DIR__ . '/bootstrap.php';
$fehler = 0;
$t      = function ( string $text, bool $ok, string $info = '' ) use ( &$fehler ) {
	if ( ! $ok ) {
		++$fehler;
	}
	echo ( $ok ? 'OK     ' : 'FEHLER ' ) . $text . ( '' !== $info ? "  [$info]" : '' ) . PHP_EOL;
};

// Wartung/Cron.
$t( 'Wartungs-Cron geplant', (bool) wp_next_scheduled( \Hbaes\Reisekosten\Installation\Wartung::CRON_HOOK ) );
$t( 'Alter Backup-Cron entfernt', ! wp_next_scheduled( 'hbaes_reisekosten_backups_aufraeumen' ) );

// Testbenutzer.
$nutzer = wp_insert_user(
	array(
		'user_login'   => 'rktest_nutzer',
		'user_pass'    => wp_generate_password(),
		'role'         => 'hbaes_rk_nutzer',
		'display_name' => 'Test Nutzer',
	)
);
$genehm = wp_insert_user(
	array(
		'user_login' => 'rktest_genehmiger',
		'user_pass'  => wp_generate_password(),
		'role'       => 'hbaes_rk_genehmiger',
	)
);
wp_set_current_user( $nutzer );

echo PHP_EOL . '--- Reise anlegen (3 Tage)' . PHP_EOL;
$id = rk( \Hbaes\Reisekosten\Reisen\ReiseService::class )->anlegen(
	array(
		'zweck'     => 'RKTEST Messe',
		'reiseziel' => 'München',
		'beginn'    => '2026-11-10T07:00',
		'ende'      => '2026-11-12T18:30',
		'bemerkung' => '',
	),
	$nutzer
);
$t( 'Reise angelegt', is_int( $id ), is_wp_error( $id ) ? $id->get_error_message() : "ID $id" );
$tage = rk( \Hbaes\Reisekosten\Reisen\ReiseRepository::class )->positionen( 'verpflegung', $id );
$t( '3 Verpflegungstage 14/28/14', array_map( fn( $x ) => (float) $x->pauschale, $tage ) === array( 14.0, 28.0, 14.0 ), implode( '/', array_column( $tage, 'tagesart' ) ) );

$f = rk( \Hbaes\Reisekosten\Reisen\ReiseService::class )->anlegen(
	array(
		'zweck'     => '',
		'reiseziel' => 'X',
		'beginn'    => '2026-11-10T07:00',
		'ende'      => '2026-11-10T06:00',
	),
	$nutzer
);
$t( 'Ungültige Reise abgelehnt', is_wp_error( $f ), is_wp_error( $f ) ? $f->get_error_message() : '' );

echo PHP_EOL . '--- Eintägig' . PHP_EOL;
$e1 = rk( \Hbaes\Reisekosten\Reisen\ReiseService::class )->anlegen(
	array(
		'zweck'     => 'RKTEST kurz',
		'reiseziel' => 'Wels',
		'beginn'    => '2026-11-20T08:00',
		'ende'      => '2026-11-20T17:30',
	),
	$nutzer
);
$e2 = rk( \Hbaes\Reisekosten\Reisen\ReiseService::class )->anlegen(
	array(
		'zweck'     => 'RKTEST sehr kurz',
		'reiseziel' => 'Wels',
		'beginn'    => '2026-11-21T08:00',
		'ende'      => '2026-11-21T15:00',
	),
	$nutzer
);
$t( '9,5 Std. → 14 €', 14.0 === (float) rk( \Hbaes\Reisekosten\Reisen\ReiseRepository::class )->positionen( 'verpflegung', $e1 )[0]->pauschale );
$t( '7 Std. → 0 €', 0.0 === (float) rk( \Hbaes\Reisekosten\Reisen\ReiseRepository::class )->positionen( 'verpflegung', $e2 )[0]->pauschale );

echo PHP_EOL . '--- Mahlzeiten' . PHP_EOL;
$r    = rk( \Hbaes\Reisekosten\Reisen\PositionService::class )->mahlzeiten_speichern(
	$id,
	array(
		'2026-11-10' => array(
			'fruehstueck' => true,
			'mittagessen' => true,
			'abendessen'  => true,
		),
		'2026-11-11' => array(
			'fruehstueck' => true,
			'abendessen'  => true,
		),
	),
	$nutzer
);
$tage = rk( \Hbaes\Reisekosten\Reisen\ReiseRepository::class )->positionen( 'verpflegung', $id );
$t( 'Tag 1: alle Mahlzeiten → Kürzung max. 14, Betrag 0', 14.0 === (float) $tage[0]->kuerzung && 0.0 === (float) $tage[0]->betrag );
$t( 'Tag 2: F+A → Kürzung 16,80, Betrag 11,20', 16.8 === (float) $tage[1]->kuerzung && 11.2 === (float) $tage[1]->betrag );

echo PHP_EOL . '--- Fahrtkosten' . PHP_EOL;
$p1 = rk( \Hbaes\Reisekosten\Reisen\PositionService::class )->position_speichern(
	'fahrtkosten',
	$id,
	array(
		'datum'          => '2026-11-10',
		'verkehrsmittel' => 'pkw_privat',
		'strecke'        => 'Linz – München',
		'kilometer'      => '260,0',
		'betrag'         => '999',
	),
	$nutzer
);
$fa = rk( \Hbaes\Reisekosten\Reisen\ReiseRepository::class )->position_holen( 'fahrtkosten', (int) $p1 );
$t( 'Pkw 260 km → 78,00 € (Betrag-Eingabe ignoriert)', 78.0 === (float) $fa->betrag && 0.3 === (float) $fa->km_satz );
$p2 = rk( \Hbaes\Reisekosten\Reisen\PositionService::class )->position_speichern(
	'fahrtkosten',
	$id,
	array(
		'datum'          => '2026-11-11',
		'verkehrsmittel' => 'oepnv',
		'strecke'        => 'Messe',
		'betrag'         => '9,90',
		'kilometer'      => '50',
	),
	$nutzer
);
$fb = rk( \Hbaes\Reisekosten\Reisen\ReiseRepository::class )->position_holen( 'fahrtkosten', (int) $p2 );
$t( 'ÖPNV 9,90 € (km ignoriert)', 9.9 === (float) $fb->betrag && null === $fb->kilometer );
$x = rk( \Hbaes\Reisekosten\Reisen\PositionService::class )->position_speichern(
	'fahrtkosten',
	$id,
	array(
		'datum'          => '2026-11-15',
		'verkehrsmittel' => 'bahn',
		'strecke'        => 'X',
		'betrag'         => '10',
	),
	$nutzer
);
$t( 'Datum außerhalb abgelehnt', is_wp_error( $x ), is_wp_error( $x ) ? $x->get_error_message() : '' );
$u = rk( \Hbaes\Reisekosten\Reisen\PositionService::class )->position_speichern(
	'fahrtkosten',
	$id,
	array(
		'datum'          => '2026-11-10',
		'verkehrsmittel' => 'pkw_privat',
		'strecke'        => 'Linz – München',
		'kilometer'      => '270',
	),
	$nutzer,
	(int) $p1
);
$t( 'Fahrt geändert → 81,00 €', 81.0 === (float) rk( \Hbaes\Reisekosten\Reisen\ReiseRepository::class )->position_holen( 'fahrtkosten', (int) $p1 )->betrag );

echo PHP_EOL . '--- Übernachtungen' . PHP_EOL;
$n1 = rk( \Hbaes\Reisekosten\Reisen\PositionService::class )->position_speichern(
	'uebernachtungen',
	$id,
	array(
		'datum'                 => '2026-11-10',
		'naechte'               => '2',
		'unterkunft'            => 'Hotel Test',
		'betrag'                => '240',
		'fruehstueck_inklusive' => '1',
	),
	$nutzer
);
$t( '2 Nächte ab 10.11. ok', is_int( $n1 ), is_wp_error( $n1 ) ? $n1->get_error_message() : '' );
$n2 = rk( \Hbaes\Reisekosten\Reisen\PositionService::class )->position_speichern(
	'uebernachtungen',
	$id,
	array(
		'datum'      => '2026-11-11',
		'naechte'    => '2',
		'unterkunft' => 'X',
		'betrag'     => '1',
	),
	$nutzer
);
$t( 'Über Reiseende hinaus abgelehnt', is_wp_error( $n2 ) );

echo PHP_EOL . '--- Belege' . PHP_EOL;
$tmp_pdf = rk_testordner() . 'rk.pdf';
file_put_contents( $tmp_pdf, "%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF" );
$b1 = rk( \Hbaes\Reisekosten\Belege\BelegService::class )->ablegen( $id, $tmp_pdf, 'Hotel Rechnung (Nov).pdf', 'Hotelrechnung', $nutzer );
$t( 'PDF abgelegt', is_int( $b1 ), is_wp_error( $b1 ) ? $b1->get_error_message() : '' );
$beleg = rk( \Hbaes\Reisekosten\Belege\BelegRepository::class )->holen( (int) $b1 );
$t( 'Datei im Belegordner mit Zufallsnamen', null !== rk( \Hbaes\Reisekosten\Belege\BelegService::class )->pfad( $beleg ) && ! str_contains( $beleg->dateipfad, 'Hotel' ), $beleg->dateipfad );
$tmp_txt = rk_testordner() . 'rk.txt';
file_put_contents( $tmp_txt, '<?php echo 1;' );
$b2 = rk( \Hbaes\Reisekosten\Belege\BelegService::class )->ablegen( $id, $tmp_txt, 'boese.php.pdf', '', $nutzer );
$t( 'PHP als .pdf getarnt abgelehnt', is_wp_error( $b2 ), is_wp_error( $b2 ) ? $b2->get_error_message() : '' );
$v = rk( \Hbaes\Reisekosten\Reisen\PositionService::class )->position_speichern(
	'uebernachtungen',
	$id,
	array(
		'datum'                 => '2026-11-10',
		'naechte'               => '2',
		'unterkunft'            => 'Hotel Test',
		'betrag'                => '240',
		'fruehstueck_inklusive' => '1',
		'beleg_id'              => (string) $b1,
	),
	$nutzer,
	(int) $n1
);
$t( 'Beleg mit Übernachtung verknüpft', (int) rk( \Hbaes\Reisekosten\Reisen\ReiseRepository::class )->position_holen( 'uebernachtungen', (int) $n1 )->beleg_id === (int) $b1 );
$fremd = rk( \Hbaes\Reisekosten\Reisen\PositionService::class )->position_speichern(
	'fahrtkosten',
	$e1,
	array(
		'datum'          => '2026-11-20',
		'verkehrsmittel' => 'bahn',
		'strecke'        => 'X',
		'betrag'         => '5',
		'beleg_id'       => (string) $b1,
	),
	$nutzer
);
$t( 'Beleg einer anderen Reise abgelehnt', is_wp_error( $fremd ) );

echo PHP_EOL . '--- Zeitraum ändern' . PHP_EOL;
$z = rk( \Hbaes\Reisekosten\Reisen\ReiseService::class )->aktualisieren(
	$id,
	array(
		'zweck'     => 'RKTEST Messe',
		'reiseziel' => 'München',
		'beginn'    => '2026-11-11T07:00',
		'ende'      => '2026-11-12T18:30',
	),
	$nutzer
);
$t( 'Verkürzung trotz Positionen am 10.11. abgelehnt', is_wp_error( $z ), is_wp_error( $z ) ? $z->get_error_message() : '' );
$z    = rk( \Hbaes\Reisekosten\Reisen\ReiseService::class )->aktualisieren(
	$id,
	array(
		'zweck'     => 'RKTEST Messe 2026',
		'reiseziel' => 'München',
		'beginn'    => '2026-11-10T07:00',
		'ende'      => '2026-11-13T12:00',
	),
	$nutzer
);
$tage = rk( \Hbaes\Reisekosten\Reisen\ReiseRepository::class )->positionen( 'verpflegung', $id );
$t( 'Verlängerung: 4 Tage, Mahlzeiten Tag 2 erhalten', true === $z && 4 === count( $tage ) && 1 === (int) $tage[1]->fruehstueck && 28.0 === (float) $tage[2]->pauschale && 14.0 === (float) $tage[3]->pauschale );

echo PHP_EOL . '--- Summen' . PHP_EOL;
$s = rk( \Hbaes\Reisekosten\Reisen\ReiseRepository::class )->summen( $id );
$t( 'Summen stimmen', 90.9 === $s['fahrtkosten'] && 240.0 === $s['uebernachtungen'] && 53.2 === $s['verpflegung'] && 384.1 === $s['gesamt'], wp_json_encode( $s ) );

echo PHP_EOL . '--- Rechte und Status' . PHP_EOL;
$reise = rk( \Hbaes\Reisekosten\Reisen\ReiseRepository::class )->holen( $id );
$t( 'Genehmiger sieht Entwurf nicht', ! rk( \Hbaes\Reisekosten\Rechte\Berechtigungen::class )->darf_ansehen( $reise, $genehm ) );
$t( 'Genehmiger darf fremden Entwurf nicht bearbeiten', is_wp_error( rk( \Hbaes\Reisekosten\Reisen\PositionService::class )->position_loeschen( 'fahrtkosten', $id, (int) $p2, $genehm ) ) );
$t( 'Einreichen', true === rk( \Hbaes\Reisekosten\Reisen\ReiseService::class )->status_wechseln( $id, 'eingereicht', $nutzer ) );
$reise = rk( \Hbaes\Reisekosten\Reisen\ReiseRepository::class )->holen( $id );
$t( 'eingereicht_am gesetzt, Genehmiger sieht Reise', null !== $reise->eingereicht_am && rk( \Hbaes\Reisekosten\Rechte\Berechtigungen::class )->darf_ansehen( $reise, $genehm ) );
$g = rk( \Hbaes\Reisekosten\Reisen\PositionService::class )->position_speichern(
	'fahrtkosten',
	$id,
	array(
		'datum'          => '2026-11-11',
		'verkehrsmittel' => 'taxi',
		'strecke'        => 'X',
		'betrag'         => '20',
	),
	$nutzer
);
$t( 'Position nach Einreichen gesperrt', is_wp_error( $g ) );
$t( 'Beleg-Upload nach Einreichen gesperrt', is_wp_error( rk( \Hbaes\Reisekosten\Belege\BelegService::class )->ablegen( $id, $tmp_pdf, 'x.pdf', '', $nutzer ) ) );
$t( 'Löschen nach Einreichen gesperrt', is_wp_error( rk( \Hbaes\Reisekosten\Reisen\ReiseService::class )->loeschen( $id, $nutzer ) ) );
$t( 'Zurückziehen', true === rk( \Hbaes\Reisekosten\Reisen\ReiseService::class )->status_wechseln( $id, 'entwurf', $nutzer ) && null === rk( \Hbaes\Reisekosten\Reisen\ReiseRepository::class )->holen( $id )->eingereicht_am );
rk( \Hbaes\Reisekosten\Reisen\ReiseService::class )->status_wechseln( $id, 'eingereicht', $nutzer );
$t( 'Nutzer kann nicht genehmigen', is_wp_error( rk( \Hbaes\Reisekosten\Reisen\ReiseService::class )->status_wechseln( $id, 'genehmigt', $nutzer ) ) );
$t( 'Ablehnen ohne Grund abgelehnt', is_wp_error( rk( \Hbaes\Reisekosten\Reisen\ReiseService::class )->status_wechseln( $id, 'abgelehnt', $genehm ) ) );
$t( 'Genehmiger genehmigt', true === rk( \Hbaes\Reisekosten\Reisen\ReiseService::class )->status_wechseln( $id, 'genehmigt', $genehm ) && (int) rk( \Hbaes\Reisekosten\Reisen\ReiseRepository::class )->holen( $id )->entschieden_von === $genehm );
$t( 'Zurückziehen nach Genehmigung gesperrt', is_wp_error( rk( \Hbaes\Reisekosten\Reisen\ReiseService::class )->status_wechseln( $id, 'entwurf', $nutzer ) ) );

echo PHP_EOL . '--- Reise löschen (Entwurf mit Beleg)' . PHP_EOL;
$bx   = rk( \Hbaes\Reisekosten\Belege\BelegService::class )->ablegen( $e1, $tmp_pdf, 'quittung.pdf', '', $nutzer );
$pfad = rk( \Hbaes\Reisekosten\Belege\BelegService::class )->pfad( rk( \Hbaes\Reisekosten\Belege\BelegRepository::class )->holen( (int) $bx ) );
$t( 'Entwurf gelöscht', true === rk( \Hbaes\Reisekosten\Reisen\ReiseService::class )->loeschen( $e1, $nutzer ) );
$t( 'Reise und Positionen im Papierkorb, Datei bleibt bis zum endgültigen Löschen', null === rk( \Hbaes\Reisekosten\Reisen\ReiseRepository::class )->holen( $e1 ) && empty( rk( \Hbaes\Reisekosten\Reisen\ReiseRepository::class )->positionen( 'verpflegung', $e1 ) ) && file_exists( $pfad ) );

echo PHP_EOL . '--- Ereignisse' . PHP_EOL;
$s           = get_option( \Hbaes\Reisekosten\Reisen\Saetze::OPTION );
$s['km_pkw'] = 0.35;
update_option( \Hbaes\Reisekosten\Reisen\Saetze::OPTION, $s );
$s['km_pkw'] = 0.30;
update_option( \Hbaes\Reisekosten\Reisen\Saetze::OPTION, $s );
( new WP_User( $genehm ) )->set_role( 'hbaes_rk_abrechnung' );

echo PHP_EOL . '--- Log-Aufräumen' . PHP_EOL;
$wpdb->insert(
	rk( \Hbaes\Reisekosten\Infrastruktur\Datenbank::class )->tabelle( 'log' ),
	array(
		'zeitpunkt'   => gmdate( 'Y-m-d H:i:s', time() - 91 * DAY_IN_SECONDS ),
		'stufe'       => 'info',
		'bereich'     => 'test',
		'nachricht'   => 'RKTEST alt',
		'benutzer_id' => 0,
	)
);
$wpdb->insert(
	rk( \Hbaes\Reisekosten\Infrastruktur\Datenbank::class )->tabelle( 'log' ),
	array(
		'zeitpunkt'   => gmdate( 'Y-m-d H:i:s', time() - 89 * DAY_IN_SECONDS ),
		'stufe'       => 'info',
		'bereich'     => 'test',
		'nachricht'   => 'RKTEST jung',
		'benutzer_id' => 0,
	)
);
$geloescht = rk( \Hbaes\Reisekosten\Infrastruktur\Log::class )->aufraeumen();
$rest      = $wpdb->get_col( $wpdb->prepare( 'SELECT nachricht FROM %i WHERE bereich = %s', rk( \Hbaes\Reisekosten\Infrastruktur\Datenbank::class )->tabelle( 'log' ), 'test' ) );
$t( '91 Tage alt gelöscht, 89 Tage bleibt', 1 === $geloescht && array( 'RKTEST jung' ) === $rest );

// Benutzer löschen (mit Reisen) → Warnung.
require_once ABSPATH . 'wp-admin/includes/user.php';
wp_set_current_user( 1 );
wp_delete_user( $nutzer );
wp_delete_user( $genehm );

echo PHP_EOL . '--- Protokoll (chronologisch)' . PHP_EOL;
foreach ( array_reverse( rk( \Hbaes\Reisekosten\Infrastruktur\Log::class )->eintraege( 80 ) ) as $e ) {
	echo "[{$e->stufe}] {$e->bereich}: {$e->nachricht}" . PHP_EOL;
}

wp_delete_file( $tmp_pdf );
wp_delete_file( $tmp_txt );
echo PHP_EOL . ( $fehler ? "$fehler FEHLER" : 'Alle Prüfungen bestanden' ) . PHP_EOL;
