/**
 * Filter über Listen-Tabellen (Meine Reisen, Zu genehmigen, Zu erstatten, Papierkorb, Protokoll).
 *
 * Leiste .hbaes-rk-tabellenfilter mit data-tabelle (ID der Tabelle), Suchfeld data-filter="text" (Text der Zeile) und
 * Auswahlfeldern data-filter="<schlüssel>" (vergleicht mit data-<schlüssel> der Zeile). Eine Zelle mit data-summe
 * zeigt die Summe der sichtbaren Zeilen (data-betrag). Nur Anzeige, ohne Neuladen; ohne JavaScript bleibt alles sichtbar.
 *
 * @package Hbaes\Reisekosten
 */
( function () {
	'use strict';

	var geld = window.Intl ? new Intl.NumberFormat( document.documentElement.lang || 'de-DE', { minimumFractionDigits: 2, maximumFractionDigits: 2 } ) : null;

	Array.prototype.forEach.call( document.querySelectorAll( '.hbaes-rk-tabellenfilter' ), function ( leiste ) {
		var tabelle = document.getElementById( leiste.getAttribute( 'data-tabelle' ) );
		if ( ! tabelle || ! tabelle.tBodies.length ) {
			return;
		}

		var felder = Array.prototype.slice.call( leiste.querySelectorAll( '[data-filter]' ) );
		var treffer = leiste.querySelector( '.hbaes-rk-treffer' );
		var summe = tabelle.querySelector( '[data-summe]' );
		var zeilen = Array.prototype.filter.call( tabelle.tBodies[ 0 ].rows, function ( zeile ) {
			return ! zeile.querySelector( '.hbaes-rk-leer' );
		} );
		zeilen.forEach( function ( zeile ) {
			zeile.setAttribute( 'data-text', zeile.textContent.replace( /\s+/g, ' ' ).toLowerCase() );
		} );

		function passt( zeile ) {
			return felder.every( function ( feld ) {
				var wert = feld.value.trim();
				var art = feld.getAttribute( 'data-filter' );
				if ( ! wert ) {
					return true;
				}
				if ( 'text' === art ) {
					return -1 !== zeile.getAttribute( 'data-text' ).indexOf( wert.toLowerCase() );
				}
				return zeile.getAttribute( 'data-' + art ) === wert;
			} );
		}

		function filtern() {
			var sichtbar = 0;
			var betrag = 0;
			zeilen.forEach( function ( zeile ) {
				var zeigen = passt( zeile );
				zeile.hidden = ! zeigen;
				if ( zeigen ) {
					sichtbar++;
					betrag += parseFloat( zeile.getAttribute( 'data-betrag' ) || '0' );
				}
			} );
			if ( treffer ) {
				treffer.textContent = ( treffer.getAttribute( 'data-vorlage' ) || '{sichtbar} / {gesamt}' )
					.replace( '{sichtbar}', String( sichtbar ) )
					.replace( '{gesamt}', String( zeilen.length ) );
			}
			if ( summe ) {
				summe.textContent = ( geld ? geld.format( betrag ) : betrag.toFixed( 2 ) ) + ' €';
			}
		}

		felder.forEach( function ( feld ) {
			feld.addEventListener( 'input', filtern );
			feld.addEventListener( 'change', filtern );
			feld.addEventListener( 'keydown', function ( ereignis ) {
				if ( 'Enter' === ereignis.key ) {
					ereignis.preventDefault();
				}
			} );
		} );

		leiste.hidden = false;
		filtern();
	} );
}() );
