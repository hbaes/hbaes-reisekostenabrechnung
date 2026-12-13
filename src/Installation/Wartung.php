<?php
/**
 * Tägliche Wartung per WP-Cron.
 *
 * @package HbaesReisekosten
 */

namespace Hbaes\Reisekosten\Installation;

use Hbaes\Reisekosten\Infrastruktur\Log;
use Hbaes\Reisekosten\Reisen\Reisen;

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Räumt täglich alte Backups und alte Protokolleinträge auf.
 */
final class Wartung {

	/**
	 * Cron-Hook der täglichen Wartung.
	 */
	public const CRON_HOOK = 'hbaes_reisekosten_wartung';

	/**
	 * Früherer Hook (nur Backups) – wird beim Einplanen entfernt.
	 */
	private const ALTER_HOOK = 'hbaes_reisekosten_backups_aufraeumen';

	/**
	 * Plant die tägliche Wartung ein, falls noch nicht geschehen.
	 */
	public static function planen(): void {
		if ( wp_next_scheduled( self::ALTER_HOOK ) ) {
			wp_clear_scheduled_hook( self::ALTER_HOOK );
		}

		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON_HOOK );
		}
	}

	/**
	 * Entfernt alle geplanten Termine (Deaktivierung/Deinstallation).
	 */
	public static function planung_entfernen(): void {
		wp_clear_scheduled_hook( self::CRON_HOOK );
		wp_clear_scheduled_hook( self::ALTER_HOOK );
	}

	/**
	 * Führt die Wartung aus.
	 */
	public static function ausfuehren(): void {
		Backup::aufraeumen();
		Log::aufraeumen();
		Reisen::papierkorb_leeren();
	}
}
