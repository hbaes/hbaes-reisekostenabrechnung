/**
 * Reisekostenabrechnung – Fahrtkosten-Formular.
 *
 * Button „Betrag berechnen“: Kilometer × Satz des gewählten Privatfahrzeugs.
 * Der Satz steht als data-km-satz an der <option>. Der Server rechnet beim
 * Speichern selbst nach – das hier ist nur eine Vorschau für die Eingabe.
 * Außerdem: Dauer der Reise (Beginn bis Ende) unter dem Feld „Ende“.
 */
( function () {
	'use strict';

	var zahlformat = new Intl.NumberFormat( 'de-DE', { minimumFractionDigits: 2, maximumFractionDigits: 2 } );
	var kmformat = new Intl.NumberFormat( 'de-DE', { maximumFractionDigits: 1 } );

	/**
	 * Satz des gewählten Verkehrsmittels oder null (keine km-Abrechnung).
	 *
	 * @param {HTMLFormElement} form Formular.
	 * @return {number|null} Satz in €/km.
	 */
	function satz( form ) {
		var auswahl = form.querySelector( 'select[name="verkehrsmittel"]' );
		var option = auswahl ? auswahl.options[ auswahl.selectedIndex ] : null;

		return option && option.dataset.kmSatz ? parseFloat( option.dataset.kmSatz ) : null;
	}

	/**
	 * Eingegebene Kilometer oder NaN.
	 *
	 * @param {HTMLFormElement} form Formular.
	 * @return {number} Kilometer.
	 */
	function kilometer( form ) {
		var feld = form.querySelector( 'input[name="kilometer"]' );

		return feld ? parseFloat( String( feld.value ).replace( ',', '.' ) ) : NaN;
	}

	/**
	 * Felder je nach Verkehrsmittel ein-/ausblenden und Button freischalten.
	 *
	 * @param {HTMLFormElement} form Formular.
	 */
	function aktualisieren( form ) {
		var istKm = null !== satz( form );
		var knopf = form.querySelector( '.hbaes-rk-berechnen' );
		var zeile = form.querySelector( '.hbaes-rk-km-zeile' );
		var betrag = form.querySelector( 'input[name="betrag"]' );

		zeile.hidden = ! istKm;
		knopf.hidden = ! istKm;
		knopf.disabled = ! ( istKm && kilometer( form ) > 0 );
		betrag.readOnly = istKm;
		betrag.required = ! istKm;
	}

	/**
	 * Betrag berechnen und mit Rechenweg anzeigen.
	 *
	 * @param {HTMLFormElement} form Formular.
	 */
	function berechnen( form ) {
		var s = satz( form );
		var km = kilometer( form );
		var knopf = form.querySelector( '.hbaes-rk-berechnen' );
		var ausgabe = form.querySelector( '.hbaes-rk-berechnung' );
		var betrag;

		if ( null === s || ! ( km > 0 ) ) {
			return;
		}

		// Auf Cent runden wie der Server (round half up).
		betrag = Math.round( ( km * s + Number.EPSILON ) * 100 ) / 100;

		form.querySelector( 'input[name="betrag"]' ).value = betrag.toFixed( 2 );
		ausgabe.textContent = knopf.dataset.vorlage
			.replace( '{km}', kmformat.format( km ) )
			.replace( '{satz}', zahlformat.format( s ) )
			.replace( '{betrag}', zahlformat.format( betrag ) );
	}

	/**
	 * Veraltete Berechnung verwerfen (Kilometer oder Verkehrsmittel geändert).
	 *
	 * @param {HTMLFormElement} form Formular.
	 */
	function zuruecksetzen( form ) {
		if ( null !== satz( form ) ) {
			form.querySelector( 'input[name="betrag"]' ).value = '';
		}
		form.querySelector( '.hbaes-rk-berechnung' ).textContent = '';
	}

	/**
	 * Formulare in einem Bereich einrichten (beim Laden und nach dem Austausch ohne Neuladen, ohne-neuladen.js).
	 * Bereits eingerichtete Formulare (data-rk-bereit) werden übersprungen.
	 *
	 * @param {ParentNode} wurzel Bereich.
	 */
	function formulare( wurzel ) {
		wurzel.querySelectorAll( 'form.hbaes-rk-fahrt:not([data-rk-bereit])' ).forEach( function ( form ) {
			var auswahl = form.querySelector( 'select[name="verkehrsmittel"]' );
			var km = form.querySelector( 'input[name="kilometer"]' );
			var knopf = form.querySelector( '.hbaes-rk-berechnen' );

			if ( ! auswahl || ! km || ! knopf ) {
				return;
			}

			auswahl.addEventListener( 'change', function () {
				zuruecksetzen( form );
				aktualisieren( form );
			} );
			km.addEventListener( 'input', function () {
				zuruecksetzen( form );
				aktualisieren( form );
			} );
			knopf.addEventListener( 'click', function () {
				berechnen( form );
			} );

			form.dataset.rkBereit = '1';
			aktualisieren( form );
		} );

		/**
		 * Spesen: Bei einer vordefinierten Spesenart (data-preis an der <option>) Menge statt Bezeichnung und Betrag,
		 * mit Vorschau „Menge × Einzelpreis = Betrag“. Bei „Sonstige“ Bezeichnung und Betrag. Der Server rechnet selbst.
		 */
		wurzel.querySelectorAll( 'form.hbaes-rk-spesen:not([data-rk-bereit])' ).forEach( function ( form ) {
			var auswahl = form.querySelector( 'select[name="spesenart_wahl"]' );
			var menge = form.querySelector( 'input[name="menge"]' );
			var ausgabe = form.querySelector( '.hbaes-rk-spesen-berechnung' );

			if ( ! auswahl || ! menge ) {
				return;
			}

			function preis() {
				var option = auswahl.options[ auswahl.selectedIndex ];

				return option && option.dataset.preis ? parseFloat( option.dataset.preis ) : null;
			}

			function aktualisieren() {
				var p = preis();
				var vordefiniert = null !== p;
				var m = parseFloat( String( menge.value ).replace( ',', '.' ) );

				form.querySelectorAll( '.hbaes-rk-spesen-sonstige' ).forEach( function ( zeile ) {
					zeile.hidden = vordefiniert;
					zeile.querySelectorAll( 'input' ).forEach( function ( feld ) {
						feld.required = ! vordefiniert;
					} );
				} );
				form.querySelectorAll( '.hbaes-rk-spesen-menge' ).forEach( function ( zeile ) {
					zeile.hidden = ! vordefiniert;
				} );
				menge.required = vordefiniert;

				if ( ausgabe ) {
					ausgabe.textContent = vordefiniert && m > 0
						? kmformat.format( m ) + ' × ' + zahlformat.format( p ) + ' € = ' + zahlformat.format( Math.round( ( m * p + Number.EPSILON ) * 100 ) / 100 ) + ' €'
						: '';
				}
			}

			auswahl.addEventListener( 'change', aktualisieren );
			menge.addEventListener( 'input', aktualisieren );
			form.dataset.rkBereit = '1';
			aktualisieren();
		} );
	}

	window.hbaesRkFormulare = formulare;
	formulare( document );

	/**
	 * Kopfdaten: Dauer zwischen Beginn und Ende als Vorschau (der Server rechnet bei der Anzeige selbst).
	 */
	( function () {
		var beginn = document.getElementById( 'rk-beginn' );
		var ende = document.getElementById( 'rk-ende' );
		var ausgabe = document.querySelector( '.hbaes-rk-dauer' );

		if ( ! beginn || ! ende || ! ausgabe ) {
			return;
		}

		function dauer() {
			var minuten = ( new Date( ende.value ) - new Date( beginn.value ) ) / 60000;

			if ( ! beginn.value || ! ende.value || isNaN( minuten ) ) {
				ausgabe.textContent = '';
			} else if ( minuten <= 0 ) {
				ausgabe.textContent = 'Das Ende muss nach dem Beginn liegen.';
			} else {
				minuten = Math.floor( minuten );
				ausgabe.textContent = 'Dauer: ' + Math.floor( minuten / 60 ) + ' Std.' + ( minuten % 60 ? ' ' + ( minuten % 60 ) + ' Min.' : '' );
			}
		}

		beginn.addEventListener( 'input', dauer );
		ende.addEventListener( 'input', dauer );
		dauer();
	}() );
}() );
