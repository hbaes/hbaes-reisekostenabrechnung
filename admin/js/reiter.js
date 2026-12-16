/**
 * Reiter auf Reisekosten-Seiten (Einstellungen, Mandanten).
 *
 * Container .hbaes-rk-reiterseite mit data-speicher (Schlüssel in der sessionStorage), Leiste .hbaes-rk-reiter mit
 * Links (data-thema) und Bereichen .hbaes-rk-thema (data-thema). Das Skript blendet nur die nicht gewählten Bereiche
 * aus. Der gewählte Reiter steht im Anker der Adresse und wird für die Rückkehr nach dem Speichern (Weiterleitung ohne
 * Anker) gemerkt. Ein anderer Anker (z. B. #zuordnung) öffnet den Reiter, der das Element enthält. Ohne JavaScript
 * bleiben alle Bereiche sichtbar.
 *
 * @package HbaesReisekosten
 */
( function () {
	'use strict';

	var seite = document.querySelector( '.hbaes-rk-reiterseite' );
	if ( ! seite ) {
		return;
	}
	var SPEICHER = 'hbaesRkReiter-' + ( seite.getAttribute( 'data-speicher' ) || 'seite' );

	var leiste = seite.querySelector( '.hbaes-rk-reiter' );
	var reiter = Array.prototype.slice.call( seite.querySelectorAll( '.hbaes-rk-reiter .nav-tab' ) );
	var themen = Array.prototype.slice.call( seite.querySelectorAll( '.hbaes-rk-thema' ) );
	var speichern = seite.querySelector( '.hbaes-rk-speichern' );
	if ( ! leiste || ! reiter.length || ! themen.length ) {
		return;
	}

	function vorhanden( name ) {
		return themen.some( function ( thema ) {
			return thema.getAttribute( 'data-thema' ) === name;
		} );
	}

	function zeigen( name, merken ) {
		if ( ! vorhanden( name ) ) {
			name = themen[ 0 ].getAttribute( 'data-thema' );
		}
		themen.forEach( function ( thema ) {
			thema.hidden = thema.getAttribute( 'data-thema' ) !== name;
		} );
		reiter.forEach( function ( link ) {
			var aktiv = link.getAttribute( 'data-thema' ) === name;
			link.classList.toggle( 'nav-tab-active', aktiv );
			if ( aktiv ) {
				link.setAttribute( 'aria-current', 'page' );
			} else {
				link.removeAttribute( 'aria-current' );
			}
		} );
		// „System“ ist nur Anzeige und gehört nicht zum Formular.
		if ( speichern ) {
			speichern.hidden = 'system' === name;
		}
		if ( merken ) {
			try {
				window.sessionStorage.setItem( SPEICHER, name );
			} catch ( e ) {
				// Ohne sessionStorage startet die Seite immer beim ersten Reiter.
			}
		}
	}

	reiter.forEach( function ( link ) {
		link.addEventListener( 'click', function ( ereignis ) {
			ereignis.preventDefault();
			var name = link.getAttribute( 'data-thema' );
			zeigen( name, true );
			if ( window.history && window.history.replaceState ) {
				window.history.replaceState( null, '', '#rk-thema-' + name );
			}
		} );
	} );

	// Ein ungültiges Feld in einem verborgenen Reiter würde das Absenden stumm blockieren: Reiter dann einblenden.
	seite.addEventListener(
		'invalid',
		function ( ereignis ) {
			var thema = ereignis.target.closest( '.hbaes-rk-thema' );
			if ( thema && thema.hidden ) {
				zeigen( thema.getAttribute( 'data-thema' ), true );
			}
		},
		true
	);

	var anker = window.location.hash.slice( 1 );
	var start = '';
	if ( 0 === anker.indexOf( 'rk-thema-' ) ) {
		start = anker.slice( 'rk-thema-'.length );
	} else if ( anker ) {
		var ziel = document.getElementById( anker );
		var bereich = ziel ? ziel.closest( '.hbaes-rk-thema' ) : null;
		start = bereich ? bereich.getAttribute( 'data-thema' ) : '';
	}
	if ( ! start ) {
		try {
			start = window.sessionStorage.getItem( SPEICHER ) || '';
		} catch ( e ) {
			start = '';
		}
	}

	leiste.hidden = false;
	zeigen( start, false );
	if ( anker && 0 !== anker.indexOf( 'rk-thema-' ) && document.getElementById( anker ) ) {
		document.getElementById( anker ).scrollIntoView();
	}
}() );
