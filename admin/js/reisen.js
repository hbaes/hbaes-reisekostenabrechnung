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
			.replace( '%km', kmformat.format( km ) )
			.replace( '%satz', zahlformat.format( s ) )
			.replace( '%betrag', zahlformat.format( betrag ) );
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

	document.querySelectorAll( 'form.hbaes-rk-fahrt' ).forEach( function ( form ) {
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

		aktualisieren( form );
	} );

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
