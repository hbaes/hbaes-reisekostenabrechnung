<?php
/**
 * Vorlage: E-Mail zu einem Statuswechsel (Benachrichtigungen::html()).
 *
 * Läuft im Kontext von Benachrichtigungen::html(): $inhalt (betreff, text, zusatz, knopf), $reise, $link, $benutzer
 * (Empfänger), $zeilen (Bezeichnung => Wert) und $website. Inline-Styles, weil viele E-Mail-Programme kein <style> kennen.
 *
 * @package HbaesReisekosten
 */

namespace Hbaes\Reisekosten\Reisen;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Vorlage wird in einer Methode eingebunden, die Variablen sind lokal.

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<!DOCTYPE html>
<html lang="de">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?php echo esc_html( $inhalt['betreff'] ); ?></title>
</head>
<body style="margin:0;padding:0;background:#f0f0f1;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Arial,sans-serif;color:#1d2327">
<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:#f0f0f1">
	<tr>
		<td align="center" style="padding:24px 12px">
			<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:560px;background:#ffffff;border:1px solid #dcdcde;border-radius:4px">
				<tr>
					<td style="padding:24px 28px 8px">
						<p style="margin:0 0 4px;font-size:13px;color:#646970"><?php echo esc_html( $website ); ?> · <?php esc_html_e( 'Reisekostenabrechnung', 'hbaes-reisekostenabrechnung' ); ?></p>
						<h1 style="margin:0 0 16px;font-size:20px;line-height:1.3"><?php echo esc_html( $inhalt['betreff'] ); ?></h1>
						<p style="margin:0 0 12px;font-size:15px;line-height:1.5">
							<?php
							/* translators: %s: Anzeigename des Empfängers. */
							echo esc_html( sprintf( __( 'Hallo %s,', 'hbaes-reisekostenabrechnung' ), $benutzer->display_name ) );
							?>
						</p>
						<p style="margin:0 0 12px;font-size:15px;line-height:1.5"><?php echo esc_html( $inhalt['text'] ); ?></p>
						<?php if ( '' !== $inhalt['zusatz'] ) : ?>
							<p style="margin:0 0 12px;font-size:15px;line-height:1.5;padding:10px 12px;background:#f6f7f7;border-left:4px solid #2271b1"><?php echo nl2br( esc_html( $inhalt['zusatz'] ) ); ?></p>
						<?php endif; ?>
						<table role="presentation" cellspacing="0" cellpadding="0" style="margin:8px 0 20px;font-size:14px;line-height:1.5">
							<?php foreach ( $zeilen as $bezeichnung => $wert ) : ?>
								<tr>
									<td style="padding:2px 16px 2px 0;color:#646970;vertical-align:top"><?php echo esc_html( $bezeichnung ); ?></td>
									<td style="padding:2px 0"><?php echo esc_html( $wert ); ?></td>
								</tr>
							<?php endforeach; ?>
						</table>
						<table role="presentation" cellspacing="0" cellpadding="0" style="margin:0 0 20px">
							<tr>
								<td style="background:#2271b1;border-radius:4px">
									<a href="<?php echo esc_url( $link ); ?>" style="display:inline-block;padding:12px 22px;font-size:15px;font-weight:600;color:#ffffff;text-decoration:none"><?php echo esc_html( $inhalt['knopf'] ); ?></a>
								</td>
							</tr>
						</table>
						<p style="margin:0 0 20px;font-size:12px;line-height:1.5;color:#646970">
							<?php esc_html_e( 'Funktioniert der Button nicht, kopiere diesen Link in den Browser:', 'hbaes-reisekostenabrechnung' ); ?><br>
							<a href="<?php echo esc_url( $link ); ?>" style="color:#2271b1;word-break:break-all"><?php echo esc_html( $link ); ?></a>
						</p>
					</td>
				</tr>
			</table>
			<p style="margin:12px 0 0;font-size:12px;color:#646970"><?php esc_html_e( 'Diese E-Mail wurde automatisch versendet.', 'hbaes-reisekostenabrechnung' ); ?></p>
		</td>
	</tr>
</table>
</body>
</html>
