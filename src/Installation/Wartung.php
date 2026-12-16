<?php
/**
 * Täglicher Cron: alte Backups, alte Protokolleinträge und abgelaufene Einträge im Papierkorb löschen.
 *
 * @package HbaesReisekosten
 */

namespace Hbaes\Reisekosten\Installation;

use Hbaes\Reisekosten\Infrastruktur\Log;
use Hbaes\Reisekosten\Mandanten\Zuordnungen;
use Hbaes\Reisekosten\Reisen\Papierkorb;

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Täglicher Cron: alte Backups, alte Protokolleinträge und abgelaufene Einträge im Papierkorb löschen.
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
	 * Abhängigkeiten kommen über den Container.
	 *
	 * @param Log        $log        Protokoll.
	 * @param Papierkorb $papierkorb Gelöschte Reisen.
	 * @param Backup      $backup      Backup und Wiederherstellung.
	 * @param Zuordnungen $zuordnungen Rollen-Mapping der Mandanten.
	 */
	public function __construct(
		private readonly Log $log,
		private readonly Papierkorb $papierkorb,
		private readonly Backup $backup,
		private readonly Zuordnungen $zuordnungen,
	) {}

	/**
	 * Plant die tägliche Wartung ein, falls noch nicht geschehen.
	 */
	public function planen(): void {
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
	public function planung_entfernen(): void {
		wp_clear_scheduled_hook( self::CRON_HOOK );
		wp_clear_scheduled_hook( self::ALTER_HOOK );
	}

	/**
	 * Führt die Wartung aus.
	 */
	public function ausfuehren(): void {
		$this->backup->aufraeumen();
		$this->log->aufraeumen();
		$this->papierkorb->papierkorb_leeren();
		$this->zuordnungen->abgleichen( null, 'cron' );
	}
}
