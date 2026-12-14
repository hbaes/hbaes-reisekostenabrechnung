<?php
/**
 * Abhängigkeit vom Plugin Members: Header „Requires Plugins“, Rechtegruppe und Rollengruppe „Reisekosten“
 * im Rollen-Editor. Nur lesend, legt keine Testdaten an.
 *
 * @package HbaesReisekosten
 */

require __DIR__ . '/bootstrap.php';

use Hbaes\Reisekosten\Integration\Members;
use Hbaes\Reisekosten\Rechte\Rollen;

$fehler = 0;
$t      = function ( string $text, bool $ok, string $info = '' ) use ( &$fehler ) {
	if ( ! $ok ) {
		++$fehler;
	}
	echo ( $ok ? 'OK     ' : 'FEHLER ' ) . $text . ( '' !== $info ? "  [$info]" : '' ) . PHP_EOL;
};

if ( ! function_exists( 'get_plugin_data' ) ) {
	require_once ABSPATH . 'wp-admin/includes/plugin.php';
}
$daten = get_plugin_data( HBAES_REISEKOSTEN_FILE, false, false );
$t( 'Plugin-Header „Requires Plugins: members“', 'members' === ( $daten['RequiresPlugins'] ?? '' ), (string) ( $daten['RequiresPlugins'] ?? '' ) );
$t( 'Members ist aktiv', is_plugin_active( 'members/members.php' ) && function_exists( 'members_get_cap_group' ) );

if ( ! function_exists( 'members_get_cap_group' ) ) {
	echo PHP_EOL . ( $fehler ? "$fehler FEHLER" : 'Alle Prüfungen bestanden' ) . PHP_EOL;
	return;
}

$bezeichnungen = Rollen::rechte_bezeichnungen();
$soll = array_unique( array_merge( Rollen::alle_caps(), array( Rollen::CAP_VIER_AUGEN_AUFHEBEN ) ) );
$ist  = array_keys( $bezeichnungen );
sort( $soll );
sort( $ist );
$t( 'Bezeichnungen für alle Rechte (inkl. Vier-Augen-Ausnahme und Mandanten verwalten)', $soll === $ist );

$gruppe = members_get_cap_group( Members::GRUPPE );
$t( 'Rechtegruppe „Reisekosten (alle Mandanten)“ registriert', $gruppe instanceof \Members\Cap_Group && 'Reisekosten (alle Mandanten)' === $gruppe->label );
$t( 'Rechtegruppe enthält genau die Plugin-Rechte', $gruppe && array_keys( $bezeichnungen ) === array_values( $gruppe->caps ), $gruppe ? implode( ', ', $gruppe->caps ) : '' );

foreach ( $bezeichnungen as $cap => $text ) {
	$c = members_get_cap( $cap );
	$t( "Recht $cap mit Bezeichnung in der Gruppe", $c && $text === $c->label && Members::GRUPPE === $c->group );
}

// Je Mandant eine Rechtegruppe mit dem Mandantennamen.
$mandanten = rk( \Hbaes\Reisekosten\Mandanten\MandantRepository::class );
foreach ( $mandanten->alle() as $mid => $mandant ) {
	$mgruppe = members_get_cap_group( Members::gruppe( (int) $mid ) );
	$mrechte = Rollen::mandanten_rechte( (int) $mid, (string) $mandant->name );
	$t( "Rechtegruppe von Mandant #$mid mit Namen", $mgruppe && str_contains( $mgruppe->label, (string) $mandant->name ) && array_keys( $mrechte ) === array_values( $mgruppe->caps ), $mgruppe ? $mgruppe->label : '' );
	$c = members_get_cap( Rollen::cap( Rollen::CAP_ERFASSEN, (int) $mid ) );
	$t( "Recht erfassen von Mandant #$mid mit Mandantennamen", $c && str_contains( $c->label, (string) $mandant->name ) );
}

$rollen = members_get_role_group( Members::GRUPPE );
$t( 'Rollengruppe „Reisekosten“ mit globaler Rolle und allen Mandanten-Rollen', $rollen && in_array( Rollen::ROLLE_ADMIN, $rollen->roles, true ) && in_array( Rollen::ROLLE_NUTZER, $rollen->roles, true ) && in_array( Rollen::rolle( 'admin', 1 ), $rollen->roles, true ) );

echo PHP_EOL . ( $fehler ? "$fehler FEHLER" : 'Alle Prüfungen bestanden' ) . PHP_EOL;
