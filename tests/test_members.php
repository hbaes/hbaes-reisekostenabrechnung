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
$t( 'Bezeichnungen für alle Rechte (inkl. Vier-Augen-Ausnahme)', array_values( array_unique( array_merge( Rollen::alle_caps(), array( Rollen::CAP_VIER_AUGEN_AUFHEBEN ) ) ) ) === array_keys( $bezeichnungen ) );

$gruppe = members_get_cap_group( Members::GRUPPE );
$t( 'Rechtegruppe „Reisekosten“ registriert', $gruppe instanceof \Members\Cap_Group && 'Reisekosten' === $gruppe->label );
$t( 'Rechtegruppe enthält genau die Plugin-Rechte', $gruppe && array_keys( $bezeichnungen ) === array_values( $gruppe->caps ), $gruppe ? implode( ', ', $gruppe->caps ) : '' );

foreach ( $bezeichnungen as $cap => $text ) {
	$c = members_get_cap( $cap );
	$t( "Recht $cap mit Bezeichnung in der Gruppe", $c && $text === $c->label && Members::GRUPPE === $c->group );
}

$rollen = members_get_role_group( Members::GRUPPE );
$t( 'Rollengruppe „Reisekosten“ mit allen Plugin-Rollen', $rollen && array_keys( Rollen::rollen() ) === array_values( $rollen->roles ) );

echo PHP_EOL . ( $fehler ? "$fehler FEHLER" : 'Alle Prüfungen bestanden' ) . PHP_EOL;
