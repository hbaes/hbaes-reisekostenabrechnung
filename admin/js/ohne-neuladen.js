/**
 * Reisekostenabrechnung – Detailseite ohne Neuladen (Backend und Blöcke).
 *
 * Fängt die vorhandenen Formulare der Detailseite ab (Positionen, Mahlzeiten, Belege, Statuswechsel) und schickt sie an
 * die REST-API „hbaes-reisekosten/v1“. Danach wird dieselbe Seite im Hintergrund geladen und nur der Bereich
 * .hbaes-rk-detail ausgetauscht: Links, Buttons und Rechte stimmen so im Backend und im Block ohne doppelte Vorlagen.
 * Positionen werden in der Karte bearbeitet (das Formular der Bearbeiten-Seite klappt unter der Zeile auf), Belege
 * lassen sich per Drag & Drop mit Fortschritt hochladen.
 *
 * Ohne JavaScript, bei abgelaufener Nonce oder Netzwerkfehlern laufen die Formulare wie bisher über admin-post.php.
 * Ohne Build-Schritt geschrieben.
 */
( function () {
	'use strict';

	var cfg = window.hbaesRkRest;

	if ( ! cfg || ! document.querySelector( '.hbaes-rk-detail' ) ) {
		return;
	}

	/**
	 * Wert eines Formularfelds.
	 *
	 * @param {HTMLFormElement} form Formular.
	 * @param {string}          name Feldname.
	 * @return {string} Wert oder ''.
	 */
	function feld( form, name ) {
		var el = form.elements.namedItem( name );

		return el && 'value' in el ? String( el.value ) : '';
	}

	/**
	 * REST-Route zu einem Formular (über das versteckte Feld „action“) oder null (Formular normal absenden).
	 *
	 * @param {HTMLFormElement} form Formular.
	 * @return {{methode: string, pfad: string}|null} Route.
	 */
	function route( form ) {
		var reise = feld( form, 'reise_id' );
		var basis = 'reisen/' + reise;
		var pos = parseInt( feld( form, 'pos_id' ), 10 ) || 0;

		switch ( feld( form, 'action' ) ) {
			case 'hbaes_rk_status':
				return { methode: 'POST', pfad: basis + '/status' };
			case 'hbaes_rk_position_speichern':
				return { methode: 'POST', pfad: basis + '/positionen/' + feld( form, 'typ' ) + ( pos > 0 ? '/' + pos : '' ) };
			case 'hbaes_rk_position_loeschen':
				return { methode: 'DELETE', pfad: basis + '/positionen/' + feld( form, 'typ' ) + '/' + pos };
			case 'hbaes_rk_mahlzeiten_speichern':
				return { methode: 'POST', pfad: basis + '/mahlzeiten' };
			case 'hbaes_rk_beleg_hochladen':
				return { methode: 'POST', pfad: basis + '/belege', hochladen: true };
			case 'hbaes_rk_beleg_loeschen':
				return { methode: 'DELETE', pfad: basis + '/belege/' + feld( form, 'beleg_id' ) };
		}

		return null;
	}

	/**
	 * Aktueller Bereich der Detailseite.
	 *
	 * @return {HTMLElement|null} Bereich.
	 */
	function bereich() {
		return document.querySelector( '.hbaes-rk-detail' );
	}

	/**
	 * Meldung oben im Bereich (ersetzt die vorige).
	 *
	 * @param {string} typ  success, error oder info.
	 * @param {string} text Text.
	 */
	function meldung( typ, text ) {
		var ziel = bereich();
		var alt = document.querySelector( '.hbaes-rk-live' );
		var box;
		var knopf;

		if ( alt ) {
			alt.remove();
		}
		if ( ! ziel || ! text ) {
			return;
		}

		box = document.createElement( 'div' );
		box.className = 'notice notice-' + typ + ' hbaes-rk-live';
		box.setAttribute( 'role', 'error' === typ ? 'alert' : 'status' );
		box.appendChild( document.createElement( 'p' ) ).textContent = text;

		if ( 'info' !== typ ) {
			knopf = document.createElement( 'button' );
			knopf.type = 'button';
			knopf.className = 'hbaes-rk-live-zu';
			knopf.setAttribute( 'aria-label', cfg.texte.schliessen );
			knopf.textContent = '×';
			knopf.addEventListener( 'click', function () {
				box.remove();
			} );
			box.appendChild( knopf );
		}

		ziel.insertBefore( box, ziel.firstChild );
	}

	/**
	 * Formular wie ohne JavaScript absenden (Rückfall).
	 *
	 * @param {HTMLFormElement} form Formular.
	 */
	function normal_absenden( form ) {
		form.dataset.rkNormal = '1';
		HTMLFormElement.prototype.submit.call( form );
	}

	/**
	 * Lädt dieselbe Seite und tauscht den Bereich der Detailseite aus.
	 *
	 * @param {string} typ  Art der Meldung danach.
	 * @param {string} text Meldung danach.
	 * @return {Promise} Fertig.
	 */
	function auffrischen( typ, text ) {
		var alt = bereich();
		var reise = alt ? alt.dataset.reise : '';

		// Anker (#rk-…) weglassen, sonst springt nichts, aber die Adresse bleibt sauber.
		return fetch( window.location.href.split( '#' )[ 0 ], { credentials: 'same-origin', cache: 'no-store' } )
			.then( function ( antwort ) {
				return antwort.text();
			} )
			.then( function ( html ) {
				var doc = new DOMParser().parseFromString( html, 'text/html' );
				var neu = doc.querySelector( '.hbaes-rk-detail[data-reise="' + reise + '"]' );
				var y = window.scrollY;

				if ( ! neu || ! alt ) {
					window.location.reload();
					return;
				}

				neu = document.importNode( neu, true );
				alt.replaceWith( neu );
				window.scrollTo( 0, y );
				einrichten( neu );
				meldung( typ, text );
			} )
			.catch( function () {
				window.location.reload();
			} );
	}

	/**
	 * Knöpfe eines Formulars sperren bzw. freigeben.
	 *
	 * @param {HTMLFormElement} form   Formular.
	 * @param {boolean}         sperre Sperren.
	 */
	function sperren( form, sperre ) {
		form.querySelectorAll( 'button, input[type="submit"]' ).forEach( function ( knopf ) {
			knopf.disabled = sperre;
		} );
		form.setAttribute( 'aria-busy', sperre ? 'true' : 'false' );
	}

	/**
	 * Fehler anzeigen und Formular wieder freigeben (Eingaben bleiben erhalten).
	 *
	 * @param {HTMLFormElement} form   Formular.
	 * @param {Object}          daten  Antwort der API.
	 */
	function fehler( form, daten ) {
		sperren( form, false );
		meldung( 'error', daten && daten.message ? daten.message : cfg.texte.fehler );
	}

	/**
	 * Antwort der API auswerten.
	 *
	 * @param {HTMLFormElement} form   Formular.
	 * @param {number}          status HTTP-Status.
	 * @param {Object|null}     daten  JSON.
	 */
	function auswerten( form, status, daten ) {
		// Abgelaufene REST-Nonce oder keine JSON-Antwort: wie ohne JavaScript absenden.
		if ( null === daten || ( daten && 'rest_cookie_invalid_nonce' === daten.code ) ) {
			normal_absenden( form );
			return;
		}
		if ( status < 200 || status >= 300 ) {
			fehler( form, daten );
			return;
		}

		auffrischen( 'success', daten.meldung || '' );
	}

	/**
	 * Formular an die API senden.
	 *
	 * @param {HTMLFormElement} form Formular.
	 * @param {Object}          r    Route.
	 */
	function senden( form, r ) {
		var daten = new FormData( form );
		var xhr;

		// Die Nonce des Formulars gilt nur für admin-post.php. WordPress zieht ein Feld „_wpnonce“ dem Header
		// X-WP-Nonce vor, deshalb muss es weg (sonst 403 rest_cookie_invalid_nonce).
		daten.delete( '_wpnonce' );
		daten.delete( '_wp_http_referer' );

		sperren( form, true );

		// Belege: XMLHttpRequest wegen der Fortschrittsanzeige.
		if ( r.hochladen ) {
			xhr = new XMLHttpRequest();
			xhr.open( 'POST', cfg.root + r.pfad );
			xhr.setRequestHeader( 'X-WP-Nonce', cfg.nonce );
			xhr.upload.addEventListener( 'progress', function ( e ) {
				if ( e.lengthComputable ) {
					meldung( 'info', cfg.texte.hochladen.replace( '{prozent}', String( Math.round( e.loaded / e.total * 100 ) ) ) );
				}
			} );
			xhr.addEventListener( 'load', function () {
				var json = null;

				try {
					json = JSON.parse( xhr.responseText );
				} catch ( ex ) {
					json = null;
				}
				auswerten( form, xhr.status, json );
			} );
			xhr.addEventListener( 'error', function () {
				normal_absenden( form );
			} );
			meldung( 'info', cfg.texte.hochladen.replace( '{prozent}', '0' ) );
			xhr.send( daten );
			return;
		}

		meldung( 'info', cfg.texte.laden );
		fetch( cfg.root + r.pfad, {
			method: r.methode,
			credentials: 'same-origin',
			headers: { 'X-WP-Nonce': cfg.nonce },
			body: 'DELETE' === r.methode ? undefined : daten,
		} )
			.then( function ( antwort ) {
				return antwort.json().then(
					function ( json ) {
						auswerten( form, antwort.status, json );
					},
					function () {
						auswerten( form, antwort.status, null );
					}
				);
			} )
			.catch( function () {
				normal_absenden( form );
			} );
	}

	/**
	 * Position in der Karte bearbeiten: Formular der Bearbeiten-Seite unter der Zeile einblenden.
	 *
	 * @param {HTMLAnchorElement} link Link „Bearbeiten“.
	 */
	function inline_bearbeiten( link ) {
		var zeile = link.closest( 'tr' );

		document.querySelectorAll( '.hbaes-rk-inline-bearbeiten' ).forEach( function ( alt ) {
			alt.remove();
		} );

		fetch( link.href, { credentials: 'same-origin', cache: 'no-store' } )
			.then( function ( antwort ) {
				return antwort.text();
			} )
			.then( function ( html ) {
				var doc = new DOMParser().parseFromString( html, 'text/html' );
				var quelle = doc.querySelector( 'form input[name="action"][value="hbaes_rk_position_speichern"]' );
				var form = quelle ? quelle.form : null;
				var neu;
				var zelle;
				var abbrechen;

				if ( ! form || ! zeile ) {
					window.location.href = link.href;
					return;
				}

				form = document.importNode( form, true );
				neu = document.createElement( 'tr' );
				neu.className = 'hbaes-rk-inline-bearbeiten';
				zelle = neu.appendChild( document.createElement( 'td' ) );
				zelle.colSpan = zeile.children.length;
				zelle.appendChild( form );

				abbrechen = document.createElement( 'button' );
				abbrechen.type = 'button';
				abbrechen.className = 'button';
				abbrechen.textContent = cfg.texte.abbrechen;
				abbrechen.addEventListener( 'click', function () {
					neu.remove();
					link.focus();
				} );
				( form.querySelector( 'button[type="submit"], input[type="submit"]' ) || form.lastElementChild ).after( abbrechen );

				zeile.after( neu );
				if ( window.hbaesRkFormulare ) {
					window.hbaesRkFormulare( neu );
				}
				( form.querySelector( 'input:not([type="hidden"]), select' ) || form ).focus();
			} )
			.catch( function () {
				window.location.href = link.href;
			} );
	}

	/**
	 * Ablage für Belege: Datei per Drag & Drop in das Upload-Formular ziehen.
	 *
	 * @param {ParentNode} wurzel Bereich.
	 */
	function einrichten( wurzel ) {
		wurzel.querySelectorAll( 'input[type="file"][name="beleg"]:not([data-rk-ablage])' ).forEach( function ( eingabe ) {
			var ablage = document.createElement( 'div' );
			var hinweis = document.createElement( 'p' );

			eingabe.dataset.rkAblage = '1';
			ablage.className = 'hbaes-rk-ablage';
			hinweis.className = 'hbaes-rk-ablage-text';
			hinweis.textContent = cfg.texte.ziehen;
			eingabe.before( ablage );
			ablage.appendChild( hinweis );
			ablage.appendChild( eingabe );

			[ 'dragenter', 'dragover' ].forEach( function ( art ) {
				ablage.addEventListener( art, function ( e ) {
					e.preventDefault();
					ablage.classList.add( 'ist-ueber' );
				} );
			} );
			[ 'dragleave', 'drop' ].forEach( function ( art ) {
				ablage.addEventListener( art, function () {
					ablage.classList.remove( 'ist-ueber' );
				} );
			} );
			ablage.addEventListener( 'drop', function ( e ) {
				e.preventDefault();
				if ( e.dataTransfer && e.dataTransfer.files.length ) {
					eingabe.files = e.dataTransfer.files;
					eingabe.dispatchEvent( new Event( 'change', { bubbles: true } ) );
				}
			} );
			eingabe.addEventListener( 'change', function () {
				hinweis.textContent = eingabe.files && eingabe.files.length ? eingabe.files[ 0 ].name : cfg.texte.ziehen;
			} );
		} );

		if ( window.hbaesRkTabellen ) {
			window.hbaesRkTabellen( wurzel );
		}
		if ( window.hbaesRkFormulare ) {
			window.hbaesRkFormulare( wurzel );
		}
	}

	// Formulare abfangen (Rückfragen per onsubmit/onclick laufen vorher; abgebrochen = defaultPrevented).
	document.addEventListener( 'submit', function ( e ) {
		var form = e.target;
		var ziel = bereich();
		var r;

		if ( e.defaultPrevented || ! ( form instanceof HTMLFormElement ) || form.dataset.rkNormal || ! ziel || ! ziel.contains( form ) ) {
			return;
		}
		r = route( form );
		if ( ! r ) {
			return;
		}
		e.preventDefault();
		senden( form, r );
	} );

	// „Bearbeiten“ einer Position in der Karte statt auf eigener Seite.
	document.addEventListener( 'click', function ( e ) {
		var link = e.target instanceof Element ? e.target.closest( '.hbaes-rk-zeilenaktionen a[href]' ) : null;

		if ( ! link || e.ctrlKey || e.metaKey || e.shiftKey || ! bereich() || ! bereich().contains( link ) || ! /[?&](rk_)?aktion=position(&|$)/.test( link.href ) ) {
			return;
		}
		e.preventDefault();
		inline_bearbeiten( link );
	} );

	einrichten( bereich() );
}() );
