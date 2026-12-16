<?php
/**
 * Mandanten aus Quellen (2.5.0): Quellen (Azure-Gruppen, WordPress-Rollen, Taxonomie, Textliste, Filter),
 * Übernehmen mit Vorschlag, Rollen-Mapping, Abgleich (vergeben, nur Mapping-Rollen entziehen, unlesbare Quelle),
 * Backup-Inhalt, Löschen, Oberfläche.
 *
 * Arbeitet nur mit eigenen Testdaten: Rollen `azure_rktest…` und `rktest_rolle`, die Laufzeit-Taxonomie `rktest_tax`
 * mit Begriffen „RKTEST …“, Mandanten „RKTEST …“ (ID über dem Start-Höchstwert) und Benutzern „rktest_…“. Alles davon
 * wird am Ende entfernt. Den Abgleich aller Mandanten testet er nur, wenn kein echter Mandant Regeln hat (sonst
 * würde er echte Rollen ändern); alle anderen Abgleiche laufen nur im Test-Mandanten.
 *
 * @package HbaesReisekosten
 */

global $wpdb;
require __DIR__ . '/bootstrap.php';
require_once ABSPATH . 'wp-admin/includes/user.php';

use Hbaes\Reisekosten\Infrastruktur\Datenbank;
use Hbaes\Reisekosten\Installation\Backup;
use Hbaes\Reisekosten\Mandanten\MandantRepository;
use Hbaes\Reisekosten\Mandanten\MandantService;
use Hbaes\Reisekosten\Mandanten\Quellen\ListenQuelle;
use Hbaes\Reisekosten\Mandanten\Quellen\Quelle;
use Hbaes\Reisekosten\Mandanten\Quellen\Quellen;
use Hbaes\Reisekosten\Mandanten\Zuordnungen;
use Hbaes\Reisekosten\Rechte\Rollen;
use Hbaes\Reisekosten\Reisen\Saetze;
use Hbaes\Reisekosten\Reisen\Spesenarten;

$fehler = 0;
$t      = function ( string $text, bool $ok, string $info = '' ) use ( &$fehler ) {
	if ( ! $ok ) {
		++$fehler;
	}
	echo ( $ok ? 'OK     ' : 'FEHLER ' ) . $text . ( '' !== $info ? "  [$info]" : '' ) . PHP_EOL;
};

$db        = rk( Datenbank::class );
$mandanten = rk( MandantRepository::class );
$service   = rk( MandantService::class );
$quellen   = rk( Quellen::class );
$zuordnung = rk( Zuordnungen::class );
$tab_m     = $db->tabelle( Datenbank::TABELLE_MANDANTEN );

// Haben echte Mandanten Regeln, entfällt der Abgleich aller Mandanten (er würde echte Rollen ändern). Alle anderen
// Abgleiche laufen nur im Test-Mandanten.
$echte_regeln = false;
foreach ( $mandanten->ids() as $mid ) {
	$echte_regeln = $echte_regeln || ! empty( $zuordnung->daten( (int) $mid )['regeln'] );
}

// --- Aufräumen (auch nach einem Abbruch) ---
$GLOBALS['rk_mandanten'] = array();
$GLOBALS['rk_begriffe']  = array();
$mandant_max             = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COALESCE(MAX(id), 0) FROM %i', $tab_m ) );
$test_rollen             = array( 'azure_rktest1', 'azure_rktest2', 'rktest_rolle' );
register_shutdown_function(
	function () use ( $wpdb, $tab_m, $mandanten, $mandant_max, $test_rollen ) {
		$ids = array_merge(
			$GLOBALS['rk_mandanten'],
			array_map( 'intval', $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE id > %d AND name LIKE %s', $tab_m, $mandant_max, 'RKTEST%' ) ) )
		);
		foreach ( array_unique( $ids ) as $mid ) {
			$mid  = (int) $mid;
			$name = (string) $wpdb->get_var( $wpdb->prepare( 'SELECT name FROM %i WHERE id = %d', $tab_m, $mid ) );
			if ( $mid <= max( MandantRepository::STANDARD, $mandant_max ) || ( '' !== $name && ! str_starts_with( $name, 'RKTEST' ) ) ) {
				echo "[Sicherung] Mandant #$mid wird NICHT entfernt (kein Testmandant)." . PHP_EOL;
				continue;
			}
			foreach ( Rollen::ARTEN as $art ) {
				remove_role( Rollen::rolle( $art, $mid ) );
			}
			delete_option( Saetze::option( $mid ) );
			delete_option( Spesenarten::option( $mid ) );
			delete_option( Zuordnungen::option( $mid ) );
			$wpdb->delete( $tab_m, array( 'id' => $mid ) );
		}
		foreach ( $test_rollen as $rolle ) {
			remove_role( $rolle );
		}
		foreach ( $GLOBALS['rk_begriffe'] as $begriff ) {
			wp_delete_term( (int) $begriff, 'rktest_tax' );
		}
		$GLOBALS['rk_mandanten'] = array();
		$mandanten->cache_leeren();
	}
);

// --- Testdaten: Rollen, Taxonomie, Benutzer ---
add_role( 'azure_rktest1', 'Azure: RKTEST Gruppe 1', array() );
add_role( 'azure_rktest2', 'Azure: RKTEST Gruppe 2', array() );
add_role( 'rktest_rolle', 'RKTEST Rolle', array( 'read' => true ) );
register_taxonomy(
	'rktest_tax',
	'post',
	array(
		'label'   => 'RKTEST Taxonomie',
		'show_ui' => true,
		'public'  => false,
	)
);
$begriff_a                = wp_insert_term( 'RKTEST Begriff A', 'rktest_tax' );
$begriff_b                = wp_insert_term( 'RKTEST Begriff B', 'rktest_tax' );
$GLOBALS['rk_begriffe'][] = $begriff_a['term_id'];
$GLOBALS['rk_begriffe'][] = $begriff_b['term_id'];

$basis    = untrailingslashit( get_option( 'siteurl' ) );
$ablauf   = time() + HOUR_IN_SECONDS;
$benutzer = array();
foreach ( array(
	'gadm' => array( Rollen::ROLLE_ADMIN ),
	'n1'   => array( Rollen::ROLLE_NUTZER ),
	'm1'   => array( 'subscriber', 'azure_rktest1' ),
	'm2'   => array( 'subscriber', 'azure_rktest1' ),
	'm3'   => array( 'subscriber', 'azure_rktest2' ),
	'mh'   => array( 'subscriber' ),
) as $k => $rollen ) {
	$alt = get_user_by( 'login', 'rktest_' . $k );
	if ( $alt ) {
		wp_delete_user( $alt->ID );
	}
	$uid = wp_insert_user(
		array(
			'user_login'   => 'rktest_' . $k,
			'display_name' => 'RKTEST ' . strtoupper( $k ),
			'user_pass'    => wp_generate_password(),
			'role'         => $rollen[0],
		)
	);
	foreach ( array_slice( $rollen, 1 ) as $rolle ) {
		get_userdata( $uid )->add_role( $rolle );
	}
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
$id_von = fn( string $k ): int => (int) $benutzer[ $k ]['id'];
$rollen = function ( string $k ): array {
	clean_user_cache( get_user_by( 'login', 'rktest_' . $k )->ID );
	return get_user_by( 'login', 'rktest_' . $k )->roles;
};
$hat    = fn( string $k, string $art, int $m ): bool => in_array( Rollen::rolle( $art, $m ), $rollen( $k ), true );
$html   = function ( string $k, string $pfad ) use ( $basis, &$benutzer ): string {
	return (string) wp_remote_retrieve_body(
		wp_remote_get(
			$basis . $pfad,
			array(
				'cookies' => $benutzer[ $k ]['cookies'],
				'timeout' => 60,
			)
		)
	);
};

// --- Quellen ---
$alle  = $quellen->alle();
$azure = $alle['azure'] ?? null;
$t( 'Quelle Azure-Gruppen mit Testgruppe (Name ohne „Azure: “)', $azure && 'RKTEST Gruppe 1' === ( $azure->eintraege()['azure_rktest1'] ?? '' ) && $azure->hat_mitglieder() );
$t( 'Azure: Mitglieder der Testgruppe', $azure && array( $id_von( 'm1' ), $id_von( 'm2' ) ) === array_values( (array) $azure->mitglieder( 'azure_rktest1' ) ) );
$t( 'Azure: unbekannte Gruppe = Mitglieder unbekannt (null)', $azure && null === $azure->mitglieder( 'azure_gibtsnicht' ) );
$wp_rollen = isset( $alle['rollen'] ) ? $alle['rollen']->eintraege() : array();
$t(
	'Quelle WordPress-Rollen ohne Azure-, Administrator- und Reisekosten-Rollen',
	isset( $wp_rollen['rktest_rolle'] ) && ! isset( $wp_rollen['azure_rktest1'] ) && ! isset( $wp_rollen['administrator'] ) && ! isset( $wp_rollen[ Rollen::ROLLE_NUTZER ] )
);
$tax = $alle['taxonomie:rktest_tax'] ?? null;
$t( 'Quelle Taxonomie mit Begriffen, ohne Mitglieder', $tax && 'RKTEST Begriff A' === ( $tax->eintraege()[ (string) $begriff_a['term_id'] ] ?? '' ) && ! $tax->hat_mitglieder() && null === $tax->mitglieder( (string) $begriff_a['term_id'] ) );
$t( 'Menü-Taxonomie ist keine Quelle', ! isset( $alle['taxonomie:nav_menu'] ) );
$liste = new ListenQuelle( "RKTEST Liste 1\n\nrktest liste 1\n\"RKTEST Liste 2\";Spalte 2\n\tLeer\n" . str_repeat( 'x', 101 ) );
$t( 'Textliste: erste Spalte, ohne Duplikate, leere und zu lange Zeilen', array( 'RKTEST Liste 1', 'RKTEST Liste 2' ) === array_values( $liste->eintraege() ), wp_json_encode( $liste->eintraege() ) );

// Eigene Quelle über den Filter (mit Mitgliedern), ungültige Einträge werden ignoriert.
$eigene = new class( $id_von( 'mh' ) ) implements Quelle {
	/**
	 * Konstruktor.
	 *
	 * @param int $mitglied Benutzer.
	 */
	public function __construct( private int $mitglied ) {}
	public function kennung(): string {
		return 'rktest';
	}
	public function name(): string {
		return 'RKTEST Quelle';
	}
	public function eintraege(): array {
		return array( 'x' => 'RKTEST Eintrag X' );
	}
	public function hat_mitglieder(): bool {
		return true;
	}
	public function mitglieder( string $eintrag ): ?array {
		return 'x' === $eintrag ? array( $this->mitglied ) : null;
	}
};
add_filter(
	Quellen::FILTER,
	function ( array $liste ) use ( $eigene ): array {
		$liste['rktest']  = $eigene;
		$liste['kaputt']  = 'keine Quelle';
		return $liste;
	}
);
$alle = $quellen->alle();
$t( 'Filter: eigene Quelle angemeldet, ungültige ignoriert', isset( $alle['rktest'] ) && ! isset( $alle['kaputt'] ) && isset( $quellen->mit_mitgliedern()['rktest'] ) && ! isset( $quellen->mit_mitgliedern()['taxonomie:rktest_tax'] ) );

// --- Übernehmen ---
$ergebnis = $service->uebernehmen( 'azure', array( 'azure_rktest1' => array( 'aktion' => 'neu' ) ), $id_von( 'n1' ) );
$t( 'Übernehmen ohne Recht abgelehnt', is_wp_error( $ergebnis ) && 'rk_zugriff' === $ergebnis->get_error_code() );
$t( 'Unbekannte Quelle abgelehnt', is_wp_error( $service->uebernehmen( 'gibtsnicht', array(), $id_von( 'gadm' ) ) ) );

$ergebnis = $service->uebernehmen(
	'azure',
	array(
		'azure_rktest1' => array(
			'aktion' => 'neu',
			'name'   => 'RKTEST Judo',
			'nutzer' => true,
		),
		'azure_rktest2' => array( 'aktion' => 'ignorieren' ),
		'azure_unbekannt' => array( 'aktion' => 'neu' ),
	),
	$id_von( 'gadm' )
);
$judo                      = $zuordnung->mandant_aus( 'azure', 'azure_rktest1' );
$GLOBALS['rk_mandanten'][] = $judo;
$t( 'Azure-Gruppe als neuer Mandant übernommen', ! is_wp_error( $ergebnis ) && 1 === $ergebnis['angelegt'] && 0 === $ergebnis['verknuepft'] && $judo > $mandant_max && 'RKTEST Judo' === $mandanten->name( $judo ), wp_json_encode( $ergebnis ) );
$daten = $zuordnung->daten( $judo );
$t(
	'Herkunft und Regel „Mitglieder → Nutzer“ gespeichert',
	'azure' === $daten['quelle'] && 'azure_rktest1' === $daten['schluessel'] && array(
		array(
			'quelle'     => 'azure',
			'schluessel' => 'azure_rktest1',
			'art'        => 'nutzer',
		),
	) === $daten['regeln']
);
$t( 'Mitglieder haben die Nutzer-Rolle, andere nicht', $hat( 'm1', 'nutzer', $judo ) && $hat( 'm2', 'nutzer', $judo ) && ! $hat( 'm3', 'nutzer', $judo ) && ! $hat( 'mh', 'nutzer', $judo ) );
$t( 'Vergebene Rollen als „vom Mapping“ markiert', array( Rollen::rolle( 'nutzer', $judo ) ) === $zuordnung->markiert( $id_von( 'm1' ) ) );
$t( 'Letzter Abgleich gespeichert', 2 === (int) ( $zuordnung->daten( $judo )['abgleich']['vergeben'] ?? -1 ) );

$ergebnis = $service->uebernehmen(
	'azure',
	array(
		'azure_rktest2' => array(
			'aktion' => 'neu',
			'name'   => 'rktest judo',
		),
	),
	$id_von( 'gadm' )
);
$t( 'Doppelter Name: Fehler je Eintrag, nichts angelegt', ! is_wp_error( $ergebnis ) && 0 === $ergebnis['angelegt'] && 1 === count( $ergebnis['fehler'] ) );

// Taxonomie: Begriff A einem bestehenden Mandanten zuordnen (Herkunft bleibt), Begriff B als neuer Mandant.
$ergebnis = $service->uebernehmen(
	'taxonomie:rktest_tax',
	array(
		(string) $begriff_a['term_id'] => array( 'aktion' => (string) $judo ),
		(string) $begriff_b['term_id'] => array(
			'aktion' => 'neu',
			'nutzer' => true,
		),
	),
	$id_von( 'gadm' )
);
$kat                       = $zuordnung->mandant_aus( 'taxonomie:rktest_tax', (string) $begriff_b['term_id'] );
$GLOBALS['rk_mandanten'][] = $kat;
$t( 'Taxonomie: ein Mandant verknüpft, einer angelegt', ! is_wp_error( $ergebnis ) && 1 === $ergebnis['angelegt'] && 1 === $ergebnis['verknuepft'] && 'RKTEST Begriff B' === $mandanten->name( $kat ), wp_json_encode( $ergebnis ) );
$t( 'Herkunft eines verknüpften Mandanten bleibt', 'azure' === $zuordnung->daten( $judo )['quelle'] );
$t( 'Quelle ohne Mitglieder: keine Regel trotz „nutzer“', array() === $zuordnung->daten( $kat )['regeln'] );

// Textliste.
$ergebnis = $service->uebernehmen(
	ListenQuelle::KENNUNG,
	array(
		'RKTEST Liste 1' => array( 'aktion' => 'neu' ),
		'RKTEST Liste 2' => array( 'aktion' => 'neu' ),
		'RKTEST fehlt'   => array( 'aktion' => 'neu' ),
	),
	$id_von( 'gadm' ),
	"RKTEST Liste 1\nRKTEST Liste 2"
);
$mandanten->cache_leeren();
$liste_ids = array();
foreach ( $mandanten->alle() as $mid => $eintrag ) {
	if ( str_starts_with( (string) $eintrag->name, 'RKTEST Liste' ) ) {
		$liste_ids[]               = (int) $mid;
		$GLOBALS['rk_mandanten'][] = (int) $mid;
	}
}
$t( 'Textliste: zwei Mandanten angelegt, Eintrag außerhalb der Liste ignoriert', ! is_wp_error( $ergebnis ) && 2 === $ergebnis['angelegt'] && 2 === count( $liste_ids ) );
$t( 'Textliste: keine Herkunft gespeichert', '' === $zuordnung->daten( $liste_ids[0] ?? 0 )['quelle'] );

// --- Rollen-Mapping ---
$ergebnis = $service->zuordnung_speichern(
	$judo,
	array(
		array(
			'eintrag' => 'azure|azure_rktest1',
			'art'     => 'nutzer',
		),
		array(
			'eintrag' => 'azure|azure_rktest2',
			'art'     => 'genehmiger',
		),
		array(
			'eintrag' => 'azure|azure_rktest2',
			'art'     => 'genehmiger',
		),
		array(
			'eintrag' => 'rktest|x',
			'art'     => 'abrechnung',
		),
		array(
			'eintrag' => 'taxonomie:rktest_tax|' . $begriff_a['term_id'],
			'art'     => 'nutzer',
		),
		array(
			'eintrag' => 'azure|azure_rktest1',
			'art'     => 'chef',
		),
		array(
			'eintrag' => '',
			'art'     => 'nutzer',
		),
	),
	$id_von( 'gadm' )
);
$t( 'Mapping gespeichert: 3 Regeln, Duplikat zusammengefasst, 2 ungültige verworfen', ! is_wp_error( $ergebnis ) && 3 === count( $zuordnung->daten( $judo )['regeln'] ) && 2 === $ergebnis['verworfen'], wp_json_encode( $ergebnis ) );
$t( 'Genehmiger aus Gruppe 2, Abrechnung aus eigener Quelle', $hat( 'm3', 'genehmiger', $judo ) && $hat( 'mh', 'abrechnung', $judo ) && 2 === $ergebnis['vergeben'] );
$log = (string) $wpdb->get_var( $wpdb->prepare( "SELECT kontext FROM %i WHERE bereich = 'mandant' AND nachricht LIKE %s ORDER BY id DESC LIMIT 1", $db->tabelle( Datenbank::TABELLE_LOG ), 'Rollen-Mapping%' ) );
$t( 'Mapping-Änderung mit Alt/Neu protokolliert', str_contains( $log, '"aenderungen"' ) && str_contains( $log, 'RKTEST Gruppe 2' ), $log );
$t( 'Mapping ohne Recht abgelehnt', is_wp_error( $service->zuordnung_speichern( $judo, array(), $id_von( 'n1' ) ) ) );

// Von Hand vergebene Rolle: mh bekommt Nutzer von Hand (nicht markiert).
$service->rollen_setzen( $judo, $id_von( 'mh' ), array( 'nutzer', 'abrechnung' ), $id_von( 'gadm' ) );
$t( 'Von Hand vergeben: nicht markiert', ! in_array( Rollen::rolle( 'nutzer', $judo ), $zuordnung->markiert( $id_von( 'mh' ) ), true ) );

// m2 verlässt Gruppe 1 → Nutzer-Rolle wird entzogen; mh behält die Rolle von Hand.
get_userdata( $id_von( 'm2' ) )->remove_role( 'azure_rktest1' );
get_userdata( $id_von( 'mh' ) )->add_role( 'azure_rktest1' );
$ergebnis = $service->abgleichen( $judo, $id_von( 'gadm' ) );
$t( 'Abgleich: Mapping-Rolle entzogen', ! is_wp_error( $ergebnis ) && 1 === $ergebnis['entzogen'] && ! $hat( 'm2', 'nutzer', $judo ) && $hat( 'm1', 'nutzer', $judo ), wp_json_encode( $ergebnis ) );
$t( 'Mitglied mit Rolle von Hand: bleibt unmarkiert', $hat( 'mh', 'nutzer', $judo ) && ! in_array( Rollen::rolle( 'nutzer', $judo ), $zuordnung->markiert( $id_von( 'mh' ) ), true ) );
get_userdata( $id_von( 'mh' ) )->remove_role( 'azure_rktest1' );
$zuordnung->abgleichen( $judo, 'test' );
$t( 'Rolle von Hand bleibt nach Austritt aus der Gruppe', $hat( 'mh', 'nutzer', $judo ) );
$t( 'Abgleich ohne Recht abgelehnt', is_wp_error( $service->abgleichen( $judo, $id_von( 'n1' ) ) ) );

// Von Hand entzogene Mapping-Rolle: Markierung weg, der nächste Abgleich vergibt sie neu.
$service->rollen_setzen( $judo, $id_von( 'm1' ), array(), $id_von( 'gadm' ) );
$t( 'Von Hand entzogen: Markierung entfernt', ! $hat( 'm1', 'nutzer', $judo ) && array() === $zuordnung->markiert( $id_von( 'm1' ) ) );
$zuordnung->abgleichen( $judo, 'test' );
$t( 'Nächster Abgleich vergibt die Rolle wieder', $hat( 'm1', 'nutzer', $judo ) && in_array( Rollen::rolle( 'nutzer', $judo ), $zuordnung->markiert( $id_von( 'm1' ) ), true ) );

// Abgleich aller Mandanten (wie Cron und Azure-Sync): m2 wieder in Gruppe 1.
get_userdata( $id_von( 'm2' ) )->add_role( 'azure_rktest1' );
$t( 'Hook nach Azure-Sync registriert', false !== has_action( 'hbaes_azuresync_abgeschlossen' ) );
if ( $echte_regeln ) {
	echo 'HINWEIS: Echte Mandanten haben Mapping-Regeln, der Abgleich aller Mandanten wird nicht getestet.' . PHP_EOL;
	$zuordnung->abgleichen( $judo, 'test' );
} else {
	$zuordnung->abgleichen( null, 'test' );
	$t( 'Abgleich aller Mandanten vergibt die Rolle', $hat( 'm2', 'nutzer', $judo ) );
}

// Nicht lesbare Quelle: Gruppe 2 verschwindet → nichts entziehen, Warnung.
remove_role( 'azure_rktest2' );
$ergebnis = $zuordnung->abgleichen( $judo, 'test' );
$t( 'Unlesbare Quelle: nichts entzogen, als unvollständig gemeldet', $ergebnis['unvollstaendig'] && 0 === $ergebnis['entzogen'] && $hat( 'm3', 'genehmiger', $judo ), wp_json_encode( $ergebnis ) );
// Regel entfernen (Zeile fehlt) → Daten vollständig → Genehmiger entzogen.
$ergebnis = $service->zuordnung_speichern(
	$judo,
	array(
		array(
			'eintrag' => 'azure|azure_rktest1',
			'art'     => 'nutzer',
		),
	),
	$id_von( 'gadm' )
);
// mh hatte Abrechnung vom Mapping (beim Speichern der Rollen nur beibehalten, also weiter markiert), Nutzer von Hand.
$t( 'Regel entfernt: Mapping-Rollen entzogen, Rolle von Hand bleibt', ! is_wp_error( $ergebnis ) && 2 === $ergebnis['entzogen'] && ! $hat( 'm3', 'genehmiger', $judo ) && ! $hat( 'mh', 'abrechnung', $judo ) && $hat( 'mh', 'nutzer', $judo ), wp_json_encode( $ergebnis ) );
add_role( 'azure_rktest2', 'Azure: RKTEST Gruppe 2', array() );

// --- Backup-Inhalt ---
$methode = new ReflectionMethod( Backup::class, 'mandant_daten' );
$inhalt  = $methode->invoke( rk( Backup::class ), $judo );
$t( 'Backup enthält Herkunft und Mapping', is_array( $inhalt ) && 'azure' === ( $inhalt['zuordnung']['quelle'] ?? '' ) && 1 === count( $inhalt['zuordnung']['regeln'] ?? array() ) );

// --- Oberfläche ---
$b = $html( 'gadm', '/wp-admin/admin.php?page=hbaes-reisekosten-mandanten' );
$t( 'Liste: Abschnitt „Mandanten übernehmen“ und Herkunft', str_contains( $b, 'id="uebernehmen"' ) && str_contains( $b, 'value="azure"' ) && str_contains( $b, 'Azure-Gruppen: RKTEST Gruppe 1' ) );
$b = $html( 'gadm', '/wp-admin/admin.php?page=hbaes-reisekosten-mandanten&uebernehmen=1&quelle=azure' );
$t( 'Übernehmen-Ansicht: verknüpfter Eintrag vorausgewählt', str_contains( $b, 'RKTEST Gruppe 2' ) && (bool) preg_match( '#<option value="' . $judo . '"\s+selected#', $b ) && str_contains( $b, 'bereits übernommen' ) );
get_userdata( $id_von( 'mh' ) )->add_role( 'azure_rktest1' ); // Nutzer von Hand und zusätzlich über die Gruppe.
$b = $html( 'gadm', '/wp-admin/admin.php?page=hbaes-reisekosten-mandanten&mandant=' . $judo );
get_userdata( $id_von( 'mh' ) )->remove_role( 'azure_rktest1' );
$t( 'Bearbeiten: Mapping mit Regel, Herkunft der Rolle je Benutzer', str_contains( $b, 'id="zuordnung"' ) && (bool) preg_match( '#value="azure\|azure_rktest1"\s+selected#', $b ) && str_contains( $b, 'über RKTEST Gruppe 1' ) && str_contains( $b, 'Gruppen im Mapping' ) );
$t( 'Bearbeiten: Rolle von Hand und über die Gruppe', str_contains( $b, 'von Hand, auch über RKTEST Gruppe 1' ) );
$t( 'Übernehmen-Ansicht für Nutzer gesperrt', ! str_contains( $html( 'n1', '/wp-admin/admin.php?page=hbaes-reisekosten-mandanten&uebernehmen=1&quelle=azure' ), 'RKTEST Gruppe 1' ) );

// POST „Jetzt abgleichen“ (Nonce aus genau diesem Formular).
get_userdata( $id_von( 'm2' ) )->remove_role( 'azure_rktest1' );
preg_match( '#value="hbaes_rk_mandant_abgleichen">\s*<input type="hidden" name="mandant_id" value="' . $judo . '">\s*<input type="hidden" id="_wpnonce" name="_wpnonce" value="([a-f0-9]+)"#', $b, $m );
$antwort = wp_remote_post(
	$basis . '/wp-admin/admin-post.php',
	array(
		'cookies'     => $benutzer['gadm']['cookies'],
		'redirection' => 0,
		'timeout'     => 60,
		'body'        => array(
			'action'     => 'hbaes_rk_mandant_abgleichen',
			'mandant_id' => $judo,
			'_wpnonce'   => $m[1] ?? '',
		),
	)
);
$t( 'Button „Jetzt abgleichen“: Redirect und Rolle entzogen', 302 === wp_remote_retrieve_response_code( $antwort ) && ! $hat( 'm2', 'nutzer', $judo ), (string) wp_remote_retrieve_response_code( $antwort ) );

// --- Löschen ---
$geloescht = $service->loeschen( $kat, $id_von( 'gadm' ) );
$t( 'Mandant gelöscht: Zuordnung entfernt', true === $geloescht && false === get_option( Zuordnungen::option( $kat ) ) );

echo PHP_EOL . ( $fehler ? "$fehler FEHLER" : 'Alle Prüfungen bestanden' ) . PHP_EOL;
