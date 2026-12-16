/**
 * Mandanten: Filter für die Tabelle „Benutzer und Rollen“.
 *
 * Filtert nur die Anzeige (Suche nach Name/Login, Rolle, Gruppe aus dem Mapping). Ausgeblendete Zeilen bleiben im
 * Formular, „Rollen speichern“ sichert also weiterhin alle Benutzer. Ohne JavaScript bleibt die Filterleiste verborgen.
 *
 * @package Hbaes\Reisekosten
 */
( function () {
	'use strict';

	var leiste = document.querySelector( '.hbaes-rk-rollenfilter' );
	var tabelle = document.querySelector( '.hbaes-rk-rollentabelle' );
	if ( ! leiste || ! tabelle ) {
		return;
	}

	var text = leiste.querySelector( '[data-filter="text"]' );
	var rolle = leiste.querySelector( '[data-filter="rolle"]' );
	var gruppe = leiste.querySelector( '[data-filter="gruppe"]' );
	var treffer = leiste.querySelector( '.hbaes-rk-treffer' );
	var zeilen = Array.prototype.slice.call( tabelle.querySelectorAll( 'tbody > tr' ) );

	function passt( zeile ) {
		var suche = text.value.trim().toLowerCase();
		if ( suche && -1 === ( zeile.getAttribute( 'data-suche' ) || '' ).indexOf( suche ) ) {
			return false;
		}

		var rollen = ( zeile.getAttribute( 'data-rollen' ) || '' ).split( ' ' ).filter( Boolean );
		switch ( rolle.value ) {
			case '':
				break;
			case '_mit':
				if ( ! rollen.length ) {
					return false;
				}
				break;
			case '_ohne':
				if ( rollen.length ) {
					return false;
				}
				break;
			case '_mapping':
				if ( '1' !== zeile.getAttribute( 'data-mapping' ) ) {
					return false;
				}
				break;
			default:
				if ( -1 === rollen.indexOf( rolle.value ) ) {
					return false;
				}
		}

		if ( gruppe && gruppe.value ) {
			var gruppen = ( zeile.getAttribute( 'data-gruppen' ) || '' ).split( '|' );
			if ( -1 === gruppen.indexOf( gruppe.value ) ) {
				return false;
			}
		}
		return true;
	}

	function filtern() {
		var sichtbar = 0;
		if ( window.hbaesRkTabelle ) {
			// Blättern (tabellenfilter.js): Bedingung setzen, die Tabelle zeigt die erste Seite der Treffer.
			sichtbar = window.hbaesRkTabelle( tabelle ).filtern( 'rollen', passt ).length;
		} else {
			zeilen.forEach( function ( zeile ) {
				var zeigen = passt( zeile );
				zeile.hidden = ! zeigen;
				if ( zeigen ) {
					sichtbar++;
				}
			} );
		}
		if ( treffer ) {
			treffer.textContent = ( treffer.getAttribute( 'data-vorlage' ) || '{sichtbar} / {gesamt}' )
				.replace( '{sichtbar}', String( sichtbar ) )
				.replace( '{gesamt}', String( zeilen.length ) );
		}
	}

	[ text, rolle, gruppe ].forEach( function ( feld ) {
		if ( feld ) {
			feld.addEventListener( 'input', filtern );
			feld.addEventListener( 'change', filtern );
		}
	} );
	// Enter im Suchfeld darf das Rollen-Formular nicht abschicken.
	text.addEventListener( 'keydown', function ( ereignis ) {
		if ( 'Enter' === ereignis.key ) {
			ereignis.preventDefault();
		}
	} );

	leiste.hidden = false;
	filtern();
}() );
