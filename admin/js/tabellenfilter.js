/**
 * Listen-Tabellen: Blättern und Filter im Browser (Backend und Blöcke).
 *
 * Blättern: Jede Tabelle mit data-pro-seite (Einträge je Seite aus „Ansicht anpassen“) zeigt nur eine Seite ihrer
 * Zeilen und darunter eine Seitennavigation, sobald es mehr Treffer als Einträge je Seite gibt. Zeilen mit
 * .hbaes-rk-leer zählen nicht. Ausgeblendete Zeilen bleiben im DOM, Formulare senden also weiterhin alle Felder.
 *
 * Filter: Leiste .hbaes-rk-tabellenfilter mit data-tabelle (ID der Tabelle), Suchfeld data-filter="text" (Text der
 * Zeile) und Auswahlfeldern data-filter="<schlüssel>" (vergleicht mit data-<schlüssel> der Zeile). Eine Zelle mit
 * data-summe zeigt die Summe aller Treffer (data-betrag), nicht nur der aktuellen Seite. Andere Skripte setzen eine
 * eigene Bedingung über window.hbaesRkTabelle( tabelle ).filtern( name, passt ) (rollenfilter.js).
 *
 * Nach dem Austausch eines Bereichs (ohne-neuladen.js) richtet window.hbaesRkTabellen( wurzel ) die neuen Tabellen
 * ein, die Seite jeder Tabelle bleibt dabei erhalten. Ohne JavaScript bleibt alles sichtbar.
 *
 * @package Hbaes\Reisekosten
 */
( function () {
	'use strict';

	var texte = window.hbaesRkTabellenTexte || {};
	var geld = window.Intl ? new Intl.NumberFormat( document.documentElement.lang || 'de-DE', { minimumFractionDigits: 2, maximumFractionDigits: 2 } ) : null;
	var gemerkt = {};

	function text( schluessel, ersatz, werte ) {
		var t = texte[ schluessel ] || ersatz;
		Object.keys( werte || {} ).forEach( function ( name ) {
			t = t.replace( '{' + name + '}', String( werte[ name ] ) );
		} );
		return t;
	}

	// Schlüssel zum Merken der Seite: ID der Tabelle, sonst ihre Position unter den blätternden Tabellen der Seite.
	function schluessel( tabelle ) {
		if ( tabelle.id ) {
			return tabelle.id;
		}
		return 'nr' + Array.prototype.indexOf.call( document.querySelectorAll( 'table[data-pro-seite]' ), tabelle );
	}

	function steuerung( tabelle ) {
		if ( tabelle.hbaesRk ) {
			return tabelle.hbaesRk;
		}

		var pro = parseInt( tabelle.getAttribute( 'data-pro-seite' ) || '0', 10 ) || 0;
		var key = schluessel( tabelle );
		var seite = gemerkt[ key ] || 1;
		var bedingungen = {};
		var nav = null;
		var zeilen = tabelle.tBodies.length ? Array.prototype.filter.call( tabelle.tBodies[ 0 ].rows, function ( zeile ) {
			return ! zeile.classList.contains( 'hbaes-rk-leer' ) && ! zeile.querySelector( '.hbaes-rk-leer' );
		} ) : [];

		function treffer() {
			var namen = Object.keys( bedingungen );
			return zeilen.filter( function ( zeile ) {
				return namen.every( function ( name ) {
					return bedingungen[ name ]( zeile );
				} );
			} );
		}

		function knopf( ziel, zeichen, beschriftung, aus ) {
			var b = document.createElement( 'button' );
			b.type = 'button';
			b.className = 'button';
			b.textContent = zeichen;
			b.title = beschriftung;
			b.setAttribute( 'aria-label', beschriftung );
			b.setAttribute( 'data-ziel', ziel );
			b.disabled = aus;
			return b;
		}

		function navigation( anzahl, seiten, fokus ) {
			if ( ! nav ) {
				nav = document.createElement( 'nav' );
				nav.className = 'hbaes-rk-blaettern';
				nav.setAttribute( 'aria-label', text( 'navigation', 'Seiten der Tabelle' ) );
				nav.addEventListener( 'click', function ( ereignis ) {
					var b = ereignis.target.closest( 'button[data-ziel]' );
					if ( ! b || b.disabled ) {
						return;
					}
					var ziel = b.getAttribute( 'data-ziel' );
					seite = 'erste' === ziel ? 1 : 'zurueck' === ziel ? seite - 1 : 'weiter' === ziel ? seite + 1 : Infinity;
					zeigen( ziel );
				} );
				tabelle.parentNode.insertBefore( nav, tabelle.nextSibling );
			}

			nav.textContent = '';
			nav.hidden = pro < 1 || anzahl <= pro;
			if ( nav.hidden ) {
				return;
			}

			var info = document.createElement( 'span' );
			info.className = 'displaying-num';
			info.textContent = text( 'eintraege', '{anzahl} Einträge', { anzahl: anzahl } );
			var stand = document.createElement( 'span' );
			stand.className = 'hbaes-rk-blaettern-stand';
			stand.setAttribute( 'aria-live', 'polite' );
			stand.textContent = text( 'seite', 'Seite {seite} von {seiten}', { seite: seite, seiten: seiten } );

			nav.appendChild( info );
			nav.appendChild( knopf( 'erste', '«', text( 'erste', 'Erste Seite' ), seite <= 1 ) );
			nav.appendChild( knopf( 'zurueck', '‹', text( 'zurueck', 'Vorherige Seite' ), seite <= 1 ) );
			nav.appendChild( stand );
			nav.appendChild( knopf( 'weiter', '›', text( 'weiter', 'Nächste Seite' ), seite >= seiten ) );
			nav.appendChild( knopf( 'letzte', '»', text( 'letzte', 'Letzte Seite' ), seite >= seiten ) );

			// Fokus bleibt auf dem gedrückten Knopf, sonst auf dem Seitenstand.
			if ( fokus ) {
				var b = nav.querySelector( 'button[data-ziel="' + fokus + '"]' );
				if ( b && ! b.disabled ) {
					b.focus();
				} else {
					stand.setAttribute( 'tabindex', '-1' );
					stand.focus();
				}
			}
		}

		function zeigen( fokus ) {
			var liste = treffer();
			var seiten = pro > 0 ? Math.max( 1, Math.ceil( liste.length / pro ) ) : 1;
			seite = Math.min( Math.max( 1, seite ), seiten );
			gemerkt[ key ] = seite;

			var von = pro > 0 ? ( seite - 1 ) * pro : 0;
			var bis = pro > 0 ? von + pro : liste.length;
			zeilen.forEach( function ( zeile ) {
				zeile.hidden = true;
			} );
			liste.slice( von, bis ).forEach( function ( zeile ) {
				zeile.hidden = false;
			} );
			// Eingefügte Bearbeiten-Zeilen (ohne-neuladen.js) folgen ihrer Zeile.
			Array.prototype.forEach.call( tabelle.querySelectorAll( 'tbody > tr.hbaes-rk-inline-bearbeiten' ), function ( zeile ) {
				zeile.hidden = !! ( zeile.previousElementSibling && zeile.previousElementSibling.hidden );
			} );

			navigation( liste.length, seiten, fokus );
			return liste;
		}

		tabelle.hbaesRk = {
			zeigen: zeigen,
			// Setzt eine Bedingung (Funktion Zeile → bool) und springt auf Seite 1; liefert alle Treffer.
			filtern: function ( name, passt ) {
				bedingungen[ name ] = passt;
				seite = 1;
				return zeigen();
			},
		};
		zeigen();

		return tabelle.hbaesRk;
	}

	function filterleiste( leiste ) {
		var tabelle = document.getElementById( leiste.getAttribute( 'data-tabelle' ) );
		if ( leiste.hbaesRk || ! tabelle || ! tabelle.tBodies.length ) {
			return;
		}
		leiste.hbaesRk = true;

		var st = steuerung( tabelle );
		var felder = Array.prototype.slice.call( leiste.querySelectorAll( '[data-filter]' ) );
		var anzeige = leiste.querySelector( '.hbaes-rk-treffer' );
		var summe = tabelle.querySelector( '[data-summe]' );
		var gesamt = 0;
		Array.prototype.forEach.call( tabelle.tBodies[ 0 ].rows, function ( zeile ) {
			if ( ! zeile.querySelector( '.hbaes-rk-leer' ) ) {
				gesamt++;
				zeile.setAttribute( 'data-text', zeile.textContent.replace( /\s+/g, ' ' ).toLowerCase() );
			}
		} );

		function passt( zeile ) {
			return felder.every( function ( feld ) {
				var wert = feld.value.trim();
				var art = feld.getAttribute( 'data-filter' );
				if ( ! wert ) {
					return true;
				}
				if ( 'text' === art ) {
					return -1 !== ( zeile.getAttribute( 'data-text' ) || '' ).indexOf( wert.toLowerCase() );
				}
				return zeile.getAttribute( 'data-' + art ) === wert;
			} );
		}

		function filtern() {
			var liste = st.filtern( 'leiste', passt );
			var betrag = liste.reduce( function ( s, zeile ) {
				return s + parseFloat( zeile.getAttribute( 'data-betrag' ) || '0' );
			}, 0 );
			if ( anzeige ) {
				anzeige.textContent = ( anzeige.getAttribute( 'data-vorlage' ) || '{sichtbar} / {gesamt}' )
					.replace( '{sichtbar}', String( liste.length ) )
					.replace( '{gesamt}', String( gesamt ) );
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
	}

	function einrichten( wurzel ) {
		wurzel = wurzel || document;
		Array.prototype.forEach.call( wurzel.querySelectorAll( 'table[data-pro-seite]' ), steuerung );
		Array.prototype.forEach.call( wurzel.querySelectorAll( '.hbaes-rk-tabellenfilter' ), filterleiste );
	}

	window.hbaesRkTabelle = steuerung;
	window.hbaesRkTabellen = einrichten;
	einrichten( document );
}() );
