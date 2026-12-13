<?php
/**
 * Aktivierung und Deaktivierung des Plugins.
 *
 * @package HbaesReisekosten
 */

namespace Hbaes\Reisekosten\Installation;

use Hbaes\Reisekosten\Infrastruktur\Log;
use Hbaes\Reisekosten\Infrastruktur\Pfade;

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Aktivierung und Deaktivierung des Plugins.
 */
final class Installer {

	/**
	 * Abhängigkeiten kommen über den Container.
	 *
	 * @param Log         $log         Protokoll.
	 * @param Pfade       $pfade       Beleg- und Backup-Ordner.
	 * @param Schema      $schema      Datenbankschema.
	 * @param Backup      $backup      Backup und Wiederherstellung.
	 * @param Speicherort $speicherort Umzug der Ordner.
	 * @param Wartung     $wartung     Täglicher Cron.
	 */
	public function __construct(
		private readonly Log $log,
		private readonly Pfade $pfade,
		private readonly Schema $schema,
		private readonly Backup $backup,
		private readonly Speicherort $speicherort,
		private readonly Wartung $wartung,
	) {}

	/**
	 * Aktivierungs-Hook.
	 */
	public function aktivieren(): void {
		$this->schema->schema_installieren();

		// Belege/Backups an einen geänderten Speicherort umziehen, bevor ein Backup gesucht wird.
		$this->speicherort->pruefen();

		// Backup aus einer früheren Deinstallation einspielen (nur bei leerer Installation).
		if ( $this->backup->wiederherstellen() ) {
			$this->pfade->verzeichnis_schuetzen( $this->pfade->belege_verzeichnis() );
		}

		$this->log->info( 'plugin', sprintf( 'Plugin aktiviert (Version %s).', HBAES_REISEKOSTEN_VERSION ) );
	}

	/**
	 * Deaktivierungs-Hook. Daten bleiben erhalten (Löschen erst in uninstall.php).
	 */
	public function deaktivieren(): void {
		$this->wartung->planung_entfernen();
		$this->log->info( 'plugin', 'Plugin deaktiviert.' );
	}
}
