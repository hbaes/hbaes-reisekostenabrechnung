/**
 * Reisekosten: neue Oberfläche des Arbeitsbereichs (ab 3.0.0).
 *
 * React über wp.element, ohne Build-Schritt (createElement statt JSX). Daten kommen aus der REST-API
 * hbaes-reisekosten/v1 (Rest\AppApi zum Lesen, Rest\RestApi für Positionen, Mahlzeiten, Belege und Status).
 * Die Ansicht steht in der URL wie bei den klassischen Seiten (page, aktion, reise, von, reiter, Filter), deshalb
 * funktionieren alte Links und E-Mail-Links; gewechselt wird per history.pushState ohne Neuladen.
 */
( function ( wp, konfig ) {
	'use strict';

	if ( ! wp || ! wp.element || ! konfig ) {
		return;
	}

	const { createElement: el, Fragment, useState, useEffect, useCallback, useRef } = wp.element;
	const { __, _n, sprintf } = wp.i18n;
	const apiFetch = wp.apiFetch;
	const { Spinner, Modal } = wp.components;
	const NS = '/' + konfig.namespace;
	const KOSTENARTEN = [ 'fahrtkosten', 'verpflegung', 'uebernachtungen', 'spesen' ];

	/* ------------------------------------------------------------------ Hilfen */

	const zahlFormat = new Intl.NumberFormat( konfig.sprache || 'de-DE', { minimumFractionDigits: 2, maximumFractionDigits: 2 } );
	const geld = ( betrag ) => zahlFormat.format( Number( betrag ) || 0 ) + ' €';
	const zahl = ( wert, stellen ) => new Intl.NumberFormat( konfig.sprache || 'de-DE', { minimumFractionDigits: stellen, maximumFractionDigits: stellen } ).format( Number( wert ) || 0 );
	const dezimal = ( text ) => parseFloat( String( text ).replace( ',', '.' ) ) || 0;

	/**
	 * Fehlermeldung aus einer REST-Antwort.
	 *
	 * @param {Object} fehler Fehlerobjekt von apiFetch.
	 * @return {string} Text.
	 */
	function fehlerText( fehler ) {
		if ( fehler && fehler.message ) {
			return fehler.message;
		}
		return __( 'Die Aktion ist fehlgeschlagen. Bitte die Seite neu laden.', 'hbaes-reisekostenabrechnung' );
	}

	/* ------------------------------------------------------------------ Routen */

	/**
	 * Liest die Ansicht aus der aktuellen URL.
	 *
	 * @return {Object} Route.
	 */
	function routeAusUrl() {
		const p = new URLSearchParams( window.location.search );
		const seite = p.get( 'page' ) || '';
		const aktion = p.get( 'aktion' ) || '';
		let ansicht = Object.keys( konfig.seiten ).find( ( a ) => konfig.seiten[ a ] === seite ) || 'dashboard';

		if ( 'dashboard' === ansicht && aktion ) {
			if ( 'liste' === aktion ) {
				ansicht = 'meine';
			} else if ( p.get( 'reise' ) ) {
				ansicht = 'bearbeiten' === aktion ? 'bearbeiten' : 'detail';
			}
		}

		return {
			ansicht,
			reise: parseInt( p.get( 'reise' ) || '0', 10 ),
			von: p.get( 'von' ) || '',
			typ: 'position' === aktion ? p.get( 'typ' ) || '' : '',
			pos: parseInt( p.get( 'pos' ) || '0', 10 ),
			reiter: p.get( 'reiter' ) || '',
			status: p.get( 'status' ) || '',
			jahr: p.get( 'jahr' ) || '',
			antragsteller: p.get( 'antragsteller' ) || '',
			seite: parseInt( p.get( 'paged' ) || '1', 10 ),
		};
	}

	/**
	 * Adresse einer Ansicht (dieselbe wie bei den klassischen Seiten).
	 *
	 * @param {Object} r Route (ansicht und Parameter).
	 * @return {string} URL.
	 */
	function url( r ) {
		const p = new URLSearchParams();
		if ( 'detail' === r.ansicht || 'bearbeiten' === r.ansicht ) {
			p.set( 'page', konfig.seiten.dashboard );
			p.set( 'aktion', 'detail' === r.ansicht ? 'ansehen' : 'bearbeiten' );
			p.set( 'reise', String( r.reise ) );
			if ( r.von ) {
				p.set( 'von', r.von );
			}
		} else {
			p.set( 'page', konfig.seiten[ r.ansicht ] || konfig.seiten.dashboard );
			[ 'reiter', 'status', 'jahr', 'antragsteller' ].forEach( ( k ) => {
				if ( r[ k ] ) {
					p.set( k, String( r[ k ] ) );
				}
			} );
			if ( r.seite && r.seite > 1 ) {
				p.set( 'paged', String( r.seite ) );
			}
		}
		return konfig.admin + '?' + p.toString();
	}

	/**
	 * Wechselt die Ansicht ohne Neuladen.
	 *
	 * @param {string}  ziel     URL.
	 * @param {boolean} ersetzen Eintrag im Verlauf ersetzen statt anhängen.
	 */
	function gehe( ziel, ersetzen ) {
		window.history[ ersetzen ? 'replaceState' : 'pushState' ]( {}, '', ziel );
		window.dispatchEvent( new Event( 'hbaes-rk-route' ) );
		if ( ! ersetzen ) {
			window.scrollTo( 0, 0 );
		}
	}

	/**
	 * Markiert im WordPress-Menü den Punkt der Ansicht.
	 *
	 * @param {Object} r Route.
	 */
	function menueMarkieren( r ) {
		let ansicht = r.ansicht;
		if ( 'detail' === ansicht || 'bearbeiten' === ansicht ) {
			ansicht = konfig.seiten[ r.von ] ? r.von : 'meine';
		}
		const slug = konfig.seiten[ ansicht ];
		const menue = document.getElementById( 'toplevel_page_' + konfig.seiten.dashboard );
		if ( ! menue || ! slug ) {
			return;
		}
		menue.querySelectorAll( '.wp-submenu li' ).forEach( ( li ) => {
			const a = li.querySelector( 'a' );
			const passt = !! a && new RegExp( '[?&]page=' + slug + '(&|$)' ).test( a.getAttribute( 'href' ) || '' );
			li.classList.toggle( 'current', passt );
			if ( a ) {
				a.classList.toggle( 'current', passt );
				if ( passt ) {
					a.setAttribute( 'aria-current', 'page' );
				} else {
					a.removeAttribute( 'aria-current' );
				}
			}
		} );
	}

	/**
	 * Link innerhalb der App (Klick ohne Neuladen, Mittelklick/Strg öffnet normal).
	 *
	 * @param {Object} props href, className, children.
	 * @return {Object} Element.
	 */
	function Verweis( props ) {
		return el(
			'a',
			{
				href: props.href,
				className: props.className,
				onClick( e ) {
					if ( e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey ) {
						return;
					}
					e.preventDefault();
					gehe( props.href );
				},
			},
			props.children
		);
	}

	/* ------------------------------------------------------------------ Daten */

	/**
	 * Lädt einen Pfad der REST-API und hält die letzten Daten während des Neuladens.
	 *
	 * @param {string|null} pfad Pfad (null = nichts laden).
	 * @return {Array} [ zustand, neuLaden ].
	 */
	function useDaten( pfad ) {
		const [ zustand, setZustand ] = useState( { laden: !! pfad, daten: null, fehler: null } );
		const zaehler = useRef( 0 );

		const neuLaden = useCallback( () => {
			if ( ! pfad ) {
				return Promise.resolve();
			}
			const nr = ++zaehler.current;
			setZustand( ( alt ) => ( { laden: true, daten: alt.daten, fehler: null } ) );
			return apiFetch( { path: pfad } ).then(
				( daten ) => {
					if ( nr === zaehler.current ) {
						setZustand( { laden: false, daten, fehler: null } );
					}
				},
				( fehler ) => {
					if ( nr === zaehler.current ) {
						setZustand( { laden: false, daten: null, fehler } );
					}
				}
			);
		}, [ pfad ] );

		useEffect( () => {
			neuLaden();
		}, [ neuLaden ] );

		return [ zustand, neuLaden ];
	}

	/* ------------------------------------------------------------------ Bausteine */

	function Laden() {
		return el( 'p', { className: 'hbaes-rk-app-laden' }, el( Spinner ), ' ', __( 'Wird geladen …', 'hbaes-reisekostenabrechnung' ) );
	}

	function Fehler( props ) {
		return el( 'div', { className: 'notice inline notice-error' }, el( 'p', null, fehlerText( props.fehler ) ) );
	}

	function StatusMarke( props ) {
		return el(
			Fragment,
			null,
			el( 'span', { className: 'hbaes-rk-status hbaes-rk-status--' + props.status }, props.text ),
			props.archiviert ? el( 'span', { className: 'hbaes-rk-status hbaes-rk-status--archiviert' }, __( 'archiviert', 'hbaes-reisekostenabrechnung' ) ) : null
		);
	}

	function Kopf( props ) {
		return el(
			Fragment,
			null,
			el( 'div', { className: 'hbaes-rk-seitenkopf' }, el( 'h1', null, props.titel ), props.children ),
			el( 'hr', { className: 'wp-header-end' } )
		);
	}

	function Zurueck( props ) {
		return el(
			'p',
			{ className: 'hbaes-rk-zurueck' },
			el( Verweis, { href: props.href, className: 'button hbaes-rk-zurueck-knopf' }, el( 'span', { 'aria-hidden': 'true' }, '← ' ), __( 'Zurück', 'hbaes-reisekostenabrechnung' ) )
		);
	}

	/**
	 * Rückfrage vor einer Aktion (Modal statt window.confirm).
	 *
	 * @param {Object} props titel, text, knopf, gefahr, onJa, onNein.
	 * @return {Object} Element.
	 */
	function Rueckfrage( props ) {
		return el(
			Modal,
			{ title: props.titel, onRequestClose: props.onNein, className: 'hbaes-rk-modal' },
			el( 'p', null, props.text ),
			el(
				'div',
				{ className: 'hbaes-rk-modal-knoepfe' },
				el( 'button', { type: 'button', className: 'button', onClick: props.onNein }, __( 'Abbrechen', 'hbaes-reisekostenabrechnung' ) ),
				' ',
				el( 'button', { type: 'button', className: 'button button-primary' + ( props.gefahr ? ' hbaes-rk-gefahr' : '' ), onClick: props.onJa }, props.knopf )
			)
		);
	}

	/**
	 * Seitennavigation (Server oder Browser).
	 *
	 * @param {Object} props seite, seiten, anzahl, onSeite.
	 * @return {Object|null} Element.
	 */
	function Blaettern( props ) {
		if ( props.seiten <= 1 ) {
			return null;
		}
		const knopf = ( ziel, text, label ) =>
			el(
				'button',
				{ type: 'button', className: 'button', disabled: ziel < 1 || ziel > props.seiten || ziel === props.seite, 'aria-label': label, onClick: () => props.onSeite( ziel ) },
				text
			);
		return el(
			'nav',
			{ className: 'hbaes-rk-blaettern', 'aria-label': __( 'Seiten', 'hbaes-reisekostenabrechnung' ) },
			/* translators: %s: Anzahl Einträge. */
			el( 'span', { className: 'displaying-num' }, sprintf( _n( '%s Eintrag', '%s Einträge', props.anzahl, 'hbaes-reisekostenabrechnung' ), props.anzahl ) ),
			knopf( 1, '«', __( 'Erste Seite', 'hbaes-reisekostenabrechnung' ) ),
			knopf( props.seite - 1, '‹', __( 'Vorherige Seite', 'hbaes-reisekostenabrechnung' ) ),
			/* translators: 1: aktuelle Seite, 2: Anzahl Seiten. */
			el( 'span', { className: 'hbaes-rk-blaettern-stand' }, sprintf( __( 'Seite %1$d von %2$d', 'hbaes-reisekostenabrechnung' ), props.seite, props.seiten ) ),
			knopf( props.seite + 1, '›', __( 'Nächste Seite', 'hbaes-reisekostenabrechnung' ) ),
			knopf( props.seiten, '»', __( 'Letzte Seite', 'hbaes-reisekostenabrechnung' ) )
		);
	}

	/**
	 * Tabelle der Reisen mit Sofortfilter (Suche, Status) und Blättern im Browser.
	 *
	 * @param {Object} props reisen, spalten, von, leer, proSeite, statusFilter, statusTexte.
	 * @return {Object} Element.
	 */
	function ReisenTabelle( props ) {
		const [ suche, setSuche ] = useState( '' );
		const [ status, setStatus ] = useState( '' );
		const [ seite, setSeite ] = useState( 1 );
		const s = suche.trim().toLowerCase();
		const treffer = props.reisen.filter(
			( r ) => ( ! status || r.status === status ) && ( ! s || [ r.zweck, r.reiseziel, r.antragsteller, '#' + r.id ].join( ' ' ).toLowerCase().includes( s ) )
		);
		const pro = props.proSeite || 20;
		const seiten = Math.max( 1, Math.ceil( treffer.length / pro ) );
		const aktuell = Math.min( seite, seiten );
		const sichtbar = props.serverSeitig ? treffer : treffer.slice( ( aktuell - 1 ) * pro, aktuell * pro );
		const summe = treffer.reduce( ( a, r ) => a + r.summe, 0 );
		const vorhandeneStatus = [ ...new Set( props.reisen.map( ( r ) => r.status ) ) ];

		const spalten = props.spalten;
		const kopf = {
			antragsteller: __( 'Antragsteller', 'hbaes-reisekostenabrechnung' ),
			zweck: __( 'Reisezweck', 'hbaes-reisekostenabrechnung' ),
			reiseziel: __( 'Reiseziel', 'hbaes-reisekostenabrechnung' ),
			zeitraum: __( 'Zeitraum', 'hbaes-reisekostenabrechnung' ),
			datum: props.datumTitel || '',
			status: __( 'Status', 'hbaes-reisekostenabrechnung' ),
			erstattet_auf: __( 'Erstattet auf', 'hbaes-reisekostenabrechnung' ),
			summe: __( 'Summe', 'hbaes-reisekostenabrechnung' ),
		};
		const zelle = ( r, sp ) => {
			switch ( sp ) {
				case 'zweck':
					return el( 'strong', null, el( Verweis, { href: url( { ansicht: 'detail', reise: r.id, von: props.von } ) }, r.zweck ) );
				case 'status':
					return el( StatusMarke, { status: r.status, text: r.status_text, archiviert: r.archiviert } );
				case 'summe':
					return geld( r.summe );
				case 'datum':
					return r.datum_text || '–';
				case 'erstattet_auf':
					return r.erstattet_auf || '–';
				default:
					return r[ sp ];
			}
		};

		return el(
			Fragment,
			null,
			props.reisen.length > 0 && ! props.serverSeitig
				? el(
						'div',
						{ className: 'hbaes-rk-filter' },
						el( 'label', { className: 'screen-reader-text', htmlFor: 'hbaes-rk-app-suche' }, __( 'Suchen', 'hbaes-reisekostenabrechnung' ) ),
						el( 'input', {
							id: 'hbaes-rk-app-suche',
							type: 'search',
							value: suche,
							placeholder: __( 'Suchen …', 'hbaes-reisekostenabrechnung' ),
							onChange: ( e ) => {
								setSuche( e.target.value );
								setSeite( 1 );
							},
						} ),
						spalten.includes( 'status' ) && vorhandeneStatus.length > 1
							? el(
									'select',
									{
										value: status,
										'aria-label': __( 'Status', 'hbaes-reisekostenabrechnung' ),
										onChange: ( e ) => {
											setStatus( e.target.value );
											setSeite( 1 );
										},
									},
									el( 'option', { value: '' }, __( 'Status: alle', 'hbaes-reisekostenabrechnung' ) ),
									vorhandeneStatus.map( ( st ) => el( 'option', { key: st, value: st }, props.statusTexte[ st ] || st ) )
							  )
							: null,
						s || status
							? el(
									'span',
									{ className: 'description', role: 'status' },
									/* translators: 1: Treffer, 2: Summe. */
									sprintf( _n( '%1$s Treffer, Summe %2$s', '%1$s Treffer, Summe %2$s', treffer.length, 'hbaes-reisekostenabrechnung' ), treffer.length, geld( summe ) )
							  )
							: null
				  )
				: null,
			el(
				'table',
				{ className: 'widefat striped hbaes-rk-tabelle' },
				el( 'thead', null, el( 'tr', null, spalten.map( ( sp ) => el( 'th', { key: sp, scope: 'col', className: 'summe' === sp ? 'num' : undefined }, kopf[ sp ] ) ) ) ),
				el(
					'tbody',
					null,
					sichtbar.length === 0
						? el( 'tr', null, el( 'td', { className: 'hbaes-rk-leer', colSpan: spalten.length }, props.reisen.length ? __( 'Keine Treffer.', 'hbaes-reisekostenabrechnung' ) : props.leer ) )
						: sichtbar.map( ( r ) =>
								el(
									'tr',
									{ key: r.id },
									spalten.map( ( sp ) => el( 'td', { key: sp, 'data-label': kopf[ sp ], className: 'summe' === sp ? 'num' : undefined }, zelle( r, sp ) ) )
								)
						  )
				),
				treffer.length > 0 && ! props.serverSeitig
					? el(
							'tfoot',
							null,
							el(
								'tr',
								null,
								el( 'th', { colSpan: spalten.length - 1, scope: 'row' }, __( 'Summe', 'hbaes-reisekostenabrechnung' ) ),
								el( 'th', { className: 'num' }, geld( summe ) )
							)
					  )
					: null
			),
			props.serverSeitig ? null : el( Blaettern, { seite: aktuell, seiten, anzahl: treffer.length, onSeite: setSeite } )
		);
	}

	/* ------------------------------------------------------------------ Dashboard */

	function MonatsDiagramm( props ) {
		const monate = props.monate;
		const hoechster = Math.max( 0, ...monate.map( ( m ) => m.betrag ) );
		let schritt = 25;
		if ( hoechster > 0 ) {
			const basis = Math.pow( 10, Math.floor( Math.log10( hoechster / 4 ) ) );
			for ( const f of [ 1, 2, 2.5, 5, 10 ] ) {
				schritt = f * basis;
				if ( 4 * schritt >= hoechster ) {
					break;
				}
			}
		}
		const skala = 4 * schritt;
		const B = 520;
		const H = 210;
		const L = 64;
		const O = 16;
		const U = 28;
		const pb = B - L - 8;
		const ph = H - O - U;
		const spalte = pb / 12;
		const bb = Math.min( 28, spalte - 8 );
		const maxNr = hoechster > 0 ? monate.find( ( m ) => m.betrag === hoechster ).nr : 0;
		const linien = [];
		for ( let i = 0; i <= 4; i++ ) {
			const y = O + ph - ( ph * i ) / 4;
			linien.push(
				el(
					'g',
					{ key: 'l' + i },
					el( 'line', { className: i === 0 ? 'achse' : 'raster', x1: L, x2: B - 8, y1: y, y2: y } ),
					el( 'text', { className: 'skala', x: L - 8, y: y + 4, textAnchor: 'end' }, zahl( schritt * i, schritt < 1 ? 2 : 0 ) + ' €' )
				)
			);
		}

		return el(
			'svg',
			{ className: 'hbaes-rk-diagramm', viewBox: '0 0 ' + B + ' ' + H, role: 'img', 'aria-label': props.titel },
			linien,
			monate.map( ( m ) => {
				const x = L + ( m.nr - 1 ) * spalte;
				const bx = x + ( spalte - bb ) / 2;
				const h = skala > 0 ? ( ph * m.betrag ) / skala : 0;
				const y = O + ph - h;
				const r = Math.min( 4, h );
				const d = 'M' + bx + ',' + ( O + ph ) + ' L' + bx + ',' + ( y + r ) + ' Q' + bx + ',' + y + ' ' + ( bx + r ) + ',' + y + ' L' + ( bx + bb - r ) + ',' + y + ' Q' + ( bx + bb ) + ',' + y + ' ' + ( bx + bb ) + ',' + ( y + r ) + ' L' + ( bx + bb ) + ',' + ( O + ph ) + ' Z';
				return el(
					'g',
					{ key: m.nr, className: 'hbaes-rk-balken', tabIndex: 0 },
					el( 'title', null, m.lang + ': ' + geld( m.betrag ) ),
					el( 'rect', { className: 'treffer', x, y: O, width: spalte, height: ph } ),
					h > 0 ? el( 'path', { className: 'wert', d } ) : null,
					m.nr === maxNr ? el( 'text', { className: 'beschriftung', x: bx + bb / 2, y: Math.max( 12, y - 6 ), textAnchor: 'middle' }, geld( m.betrag ) ) : null,
					el( 'text', { className: 'monat', x: x + spalte / 2, y: H - 8, textAnchor: 'middle' }, m.kurz )
				);
			} )
		);
	}

	function Dashboard( props ) {
		const { route, kontext } = props;
		const [ z ] = useDaten( NS + '/dashboard' + ( route.jahr ? '?jahr=' + encodeURIComponent( route.jahr ) : '' ) );
		if ( z.fehler ) {
			return el( Fragment, null, el( Kopf, { titel: kontext.titel.dashboard } ), el( Fehler, { fehler: z.fehler } ) );
		}
		if ( ! z.daten ) {
			return el( Fragment, null, el( Kopf, { titel: kontext.titel.dashboard } ), el( Laden ) );
		}
		const d = z.daten;
		const r = kontext.rechte;
		/* translators: %d: Jahr. */
		const erstattetTitel = sprintf( __( 'Erstattet %d', 'hbaes-reisekostenabrechnung' ), d.jahr );
		const kacheln = [
			[ 'entwurf', __( 'Meine Entwürfe', 'hbaes-reisekostenabrechnung' ), __( 'noch nicht eingereicht', 'hbaes-reisekostenabrechnung' ), url( { ansicht: 'meine' } ) ],
			[ 'eingereicht', __( 'Meine eingereichten Reisen', 'hbaes-reisekostenabrechnung' ), __( 'warten auf Genehmigung', 'hbaes-reisekostenabrechnung' ), url( { ansicht: 'meine' } ) ],
			[ 'genehmigen', __( 'Zu genehmigen', 'hbaes-reisekostenabrechnung' ), __( 'offene Anträge', 'hbaes-reisekostenabrechnung' ), r.genehmigen ? url( { ansicht: 'genehmigen' } ) : '' ],
			[ 'erstatten', __( 'Zu erstatten', 'hbaes-reisekostenabrechnung' ), __( 'genehmigt, noch nicht ausgezahlt', 'hbaes-reisekostenabrechnung' ), r.erstatten ? url( { ansicht: 'erstatten' } ) : '' ],
			[ 'erstattet', erstattetTitel, d.alle ? __( 'alle sichtbaren Reisen', 'hbaes-reisekostenabrechnung' ) : __( 'deine Reisen', 'hbaes-reisekostenabrechnung' ), d.alle ? url( { ansicht: 'uebersicht', status: 'erstattet', jahr: d.jahr } ) : url( { ansicht: 'meine' } ) ],
		].filter( ( k ) => d.kacheln[ k[ 0 ] ] );
		/* translators: %d: Jahr. */
		const monatTitel = sprintf( __( 'Erstattet je Monat %d', 'hbaes-reisekostenabrechnung' ), d.jahr );

		return el(
			'div',
			{ className: 'hbaes-rk-dashboard' },
			el(
				Kopf,
				{ titel: kontext.titel.dashboard },
				el(
					'div',
					{ className: 'hbaes-rk-jahrwahl' },
					el( 'label', { htmlFor: 'hbaes-rk-app-jahr' }, __( 'Jahr', 'hbaes-reisekostenabrechnung' ) ),
					el(
						'select',
						{ id: 'hbaes-rk-app-jahr', value: d.jahr, onChange: ( e ) => gehe( url( { ansicht: 'dashboard', jahr: e.target.value } ), true ) },
						d.jahre.map( ( j ) => el( 'option', { key: j, value: j }, j ) )
					),
					z.laden ? el( Spinner ) : null
				)
			),
			el(
				'div',
				{ className: 'hbaes-rk-kacheln' },
				kacheln.map( ( [ art, titel, text, ziel ] ) => {
					const k = d.kacheln[ art ];
					return el(
						'section',
						{ key: art, className: 'hbaes-rk-karte hbaes-rk-kachel hbaes-rk-kachel--' + art },
						el( 'h2', { className: 'hbaes-rk-kachel-titel' }, titel ),
						el( 'p', { className: 'hbaes-rk-kachel-zahl' }, 'erstattet' === art ? geld( k.summe ) : k.anzahl ),
						el(
							'p',
							{ className: 'hbaes-rk-kachel-text' },
							'erstattet' === art
								? /* translators: 1: Anzahl Reisen, 2: Kreis der Reisen. */
								  sprintf( _n( '%1$s Reise, %2$s', '%1$s Reisen, %2$s', k.anzahl, 'hbaes-reisekostenabrechnung' ), k.anzahl, text )
								: text + ( k.anzahl > 0 ? ' · ' + geld( k.summe ) : '' )
						),
						ziel ? el( 'p', { className: 'hbaes-rk-kachel-link' }, el( Verweis, { href: ziel }, __( 'Zur Liste', 'hbaes-reisekostenabrechnung' ), ' →' ) ) : null
					);
				} )
			),
			el(
				'div',
				{ className: 'hbaes-rk-raster' },
				el(
					'section',
					{ className: 'hbaes-rk-karte' },
					el( 'div', { className: 'hbaes-rk-karte-kopf' }, el( 'h2', null, monatTitel ), el( 'span', { className: 'hbaes-rk-karte-betrag' }, geld( d.summe ) ) ),
					d.anzahl === 0
						? /* translators: %d: Jahr. */
						  el( 'p', { className: 'hbaes-rk-leer' }, sprintf( __( 'Im Jahr %d wurde noch keine Reise erstattet.', 'hbaes-reisekostenabrechnung' ), d.jahr ) )
						: el(
								Fragment,
								null,
								el( 'p', { className: 'description' }, __( 'Nach Datum der Erstattung, archivierte Reisen eingeschlossen.', 'hbaes-reisekostenabrechnung' ) ),
								el( MonatsDiagramm, { monate: d.monate, titel: monatTitel } ),
								el(
									'details',
									{ className: 'hbaes-rk-tabellenansicht' },
									el( 'summary', null, __( 'Als Tabelle anzeigen', 'hbaes-reisekostenabrechnung' ) ),
									el(
										'table',
										{ className: 'widefat striped' },
										el( 'thead', null, el( 'tr', null, el( 'th', { scope: 'col' }, __( 'Monat', 'hbaes-reisekostenabrechnung' ) ), el( 'th', { scope: 'col', className: 'num' }, __( 'Erstattet', 'hbaes-reisekostenabrechnung' ) ) ) ),
										el( 'tbody', null, d.monate.map( ( m ) => el( 'tr', { key: m.nr }, el( 'td', null, m.lang ), el( 'td', { className: 'num' }, geld( m.betrag ) ) ) ) )
									)
								)
						  )
				),
				el(
					'section',
					{ className: 'hbaes-rk-karte' },
					/* translators: %d: Jahr. */
					el( 'div', { className: 'hbaes-rk-karte-kopf' }, el( 'h2', null, sprintf( __( 'Nach Kostenart %d', 'hbaes-reisekostenabrechnung' ), d.jahr ) ) ),
					d.summe <= 0
						? el( 'p', { className: 'hbaes-rk-leer' }, __( 'Keine Beträge.', 'hbaes-reisekostenabrechnung' ) )
						: el(
								Fragment,
								null,
								el(
									'svg',
									{ className: 'hbaes-rk-anteile', width: '100%', height: 14, 'aria-hidden': 'true', focusable: 'false' },
									( () => {
										let start = 0;
										return d.kostenarten
											.filter( ( k ) => k.betrag > 0 )
											.map( ( k ) => {
												const rect = el( 'rect', { key: k.art, className: 'hbaes-rk-serie--' + k.art, x: start + '%', y: 0, width: k.anteil + '%', height: 14, rx: 4 }, el( 'title', null, k.name + ': ' + geld( k.betrag ) ) );
												start += k.anteil;
												return rect;
											} );
									} )()
								),
								el(
									'ul',
									{ className: 'hbaes-rk-anteil-liste' },
									d.kostenarten.map( ( k ) =>
										el(
											'li',
											{ key: k.art },
											el( 'span', { className: 'hbaes-rk-farbfeld hbaes-rk-serie--' + k.art, 'aria-hidden': 'true' } ),
											el( 'span', { className: 'hbaes-rk-anteil-name' }, k.name ),
											el( 'span', { className: 'num' }, geld( k.betrag ) ),
											el( 'span', { className: 'num hbaes-rk-anteil-prozent' }, zahl( k.anteil, 0 ) + ' %' )
										)
									)
								)
						  )
				)
			),
			el(
				'section',
				{ className: 'hbaes-rk-karte' },
				el( 'div', { className: 'hbaes-rk-karte-kopf' }, el( 'h2', null, __( 'Letzte Aktivitäten', 'hbaes-reisekostenabrechnung' ) ) ),
				d.aktivitaeten.length === 0
					? el( 'p', { className: 'hbaes-rk-leer' }, __( 'Noch keine Statuswechsel.', 'hbaes-reisekostenabrechnung' ) )
					: el(
							'ul',
							{ className: 'hbaes-rk-verlauf' },
							d.aktivitaeten.map( ( a, i ) =>
								el(
									'li',
									{ key: i },
									el( 'span', { className: 'hbaes-rk-status hbaes-rk-status--' + a.neu }, a.neu_text ),
									el(
										'span',
										{ className: 'hbaes-rk-verlauf-text' },
										el( Verweis, { href: url( { ansicht: 'detail', reise: a.reise } ) }, el( 'strong', null, '#' + a.reise + ' ' + a.zweck ) ),
										' ',
										el( 'span', { className: 'description' }, a.wer + ' · ' + a.wann )
									)
								)
							)
					  )
			)
		);
	}

	/* ------------------------------------------------------------------ Listen */

	function MeineReisen( props ) {
		const { kontext } = props;
		const [ z ] = useDaten( NS + '/reisen?ansicht=meine' );
		return el(
			Fragment,
			null,
			el( Kopf, { titel: kontext.titel.meine }, el( Verweis, { href: url( { ansicht: 'neu' } ), className: 'page-title-action' }, __( 'Neue Reise', 'hbaes-reisekostenabrechnung' ) ) ),
			z.fehler ? el( Fehler, { fehler: z.fehler } ) : null,
			z.daten
				? el( ReisenTabelle, {
						reisen: z.daten.reisen,
						spalten: [ 'zweck', 'reiseziel', 'zeitraum', 'status', 'summe' ],
						von: '',
						leer: __( 'Noch keine Reisen erfasst.', 'hbaes-reisekostenabrechnung' ),
						proSeite: kontext.pro_seite,
						statusTexte: kontext.status,
				  } )
				: z.fehler
				? null
				: el( Laden )
		);
	}

	function Arbeitsliste( props ) {
		const { route, kontext, ansicht } = props;
		const genehmigen = 'genehmigen' === ansicht;
		const fertigReiter = genehmigen ? 'erledigt' : 'erstattet';
		const fertig = route.reiter === fertigReiter;
		const [ z ] = useDaten( NS + '/reisen?ansicht=' + ansicht + ( fertig ? '&reiter=' + fertigReiter : '' ) );
		const d = z.daten;

		let spalten = [ 'antragsteller', 'zweck', 'reiseziel', 'zeitraum', 'datum' ];
		if ( genehmigen && fertig ) {
			spalten.push( 'status' );
		}
		if ( ! genehmigen && fertig ) {
			spalten.push( 'erstattet_auf' );
		}
		spalten = spalten.concat( [ 'summe' ] );
		const datumTitel = genehmigen
			? fertig
				? __( 'Entschieden am', 'hbaes-reisekostenabrechnung' )
				: __( 'Eingereicht am', 'hbaes-reisekostenabrechnung' )
			: fertig
			? __( 'Erstattet am', 'hbaes-reisekostenabrechnung' )
			: __( 'Genehmigt am', 'hbaes-reisekostenabrechnung' );
		const leer = genehmigen
			? fertig
				? __( 'Noch nichts entschieden.', 'hbaes-reisekostenabrechnung' )
				: __( 'Keine Reisen zu genehmigen.', 'hbaes-reisekostenabrechnung' )
			: fertig
			? __( 'Noch nichts erstattet.', 'hbaes-reisekostenabrechnung' )
			: __( 'Keine Reisen zu erstatten.', 'hbaes-reisekostenabrechnung' );

		return el(
			Fragment,
			null,
			el( Kopf, { titel: kontext.titel[ ansicht ] } ),
			el(
				'nav',
				{ className: 'nav-tab-wrapper wp-clearfix', 'aria-label': __( 'Reiter', 'hbaes-reisekostenabrechnung' ) },
				el(
					Verweis,
					{ href: url( { ansicht } ), className: 'nav-tab' + ( fertig ? '' : ' nav-tab-active' ) },
					__( 'Offen', 'hbaes-reisekostenabrechnung' ),
					d ? ' (' + d.offen + ')' : ''
				),
				el(
					Verweis,
					{ href: url( { ansicht, reiter: fertigReiter } ), className: 'nav-tab' + ( fertig ? ' nav-tab-active' : '' ) },
					genehmigen ? __( 'Erledigt', 'hbaes-reisekostenabrechnung' ) : __( 'Erstattet', 'hbaes-reisekostenabrechnung' )
				)
			),
			d && d.eigene ? el( 'p', { className: 'description' }, __( 'Als Supervisor siehst du hier auch deine eigenen Reisen.', 'hbaes-reisekostenabrechnung' ) ) : null,
			z.fehler ? el( Fehler, { fehler: z.fehler } ) : null,
			d
				? el( ReisenTabelle, { key: ansicht + fertig, reisen: d.reisen, spalten, von: ansicht, leer, datumTitel, proSeite: kontext.pro_seite, statusTexte: kontext.status } )
				: z.fehler
				? null
				: el( Laden )
		);
	}

	function Suchliste( props ) {
		const { route, kontext, melden } = props;
		const archiv = 'archiv' === props.ansicht;
		const parameter = new URLSearchParams( { ansicht: props.ansicht } );
		[ 'status', 'jahr', 'antragsteller' ].forEach( ( k ) => route[ k ] && parameter.set( k, route[ k ] ) );
		if ( route.seite > 1 ) {
			parameter.set( 'seite', String( route.seite ) );
		}
		const [ z, neuLaden ] = useDaten( NS + '/reisen?' + parameter.toString() );
		const [ frage, setFrage ] = useState( null );
		const d = z.daten;
		const filtern = ( schluessel, wert ) => gehe( url( Object.assign( {}, route, { ansicht: props.ansicht, [ schluessel ]: wert, seite: 1 } ) ), true );

		const archivAktion = ( jahr, oeffnen ) => {
			setFrage( null );
			apiFetch( { path: NS + '/archiv/' + jahr, method: oeffnen ? 'DELETE' : 'POST' } ).then(
				( a ) => {
					melden( 'success', a.meldung );
					neuLaden();
				},
				( f ) => melden( 'error', fehlerText( f ) )
			);
		};

		return el(
			Fragment,
			null,
			el( Kopf, { titel: kontext.titel[ props.ansicht ] } ),
			archiv
				? null
				: el( 'p', { className: 'description' }, __( 'Alle Reisen, die du einsehen darfst. Archivierte Reisen findest du im Archiv.', 'hbaes-reisekostenabrechnung' ) ),
			z.fehler ? el( Fehler, { fehler: z.fehler } ) : null,
			! d && ! z.fehler ? el( Laden ) : null,
			d && archiv ? el( Jahresabschluss, { abschluss: d.abschluss, onFrage: setFrage } ) : null,
			d
				? el(
						Fragment,
						null,
						archiv ? el( 'h2', null, __( 'Archivierte Reisen', 'hbaes-reisekostenabrechnung' ) ) : null,
						el(
							'div',
							{ className: 'hbaes-rk-filter' },
							el(
								'select',
								{ value: d.filter.status, 'aria-label': __( 'Status', 'hbaes-reisekostenabrechnung' ), onChange: ( e ) => filtern( 'status', e.target.value ) },
								el( 'option', { value: '' }, __( 'Status: alle', 'hbaes-reisekostenabrechnung' ) ),
								d.optionen.status.map( ( s ) => el( 'option', { key: s, value: s }, kontext.status[ s ] || s ) )
							),
							el(
								'select',
								{ value: d.filter.jahr || '', 'aria-label': __( 'Jahr', 'hbaes-reisekostenabrechnung' ), onChange: ( e ) => filtern( 'jahr', e.target.value ) },
								el( 'option', { value: '' }, __( 'Jahr: alle', 'hbaes-reisekostenabrechnung' ) ),
								d.optionen.jahre.map( ( j ) => el( 'option', { key: j, value: j }, j ) )
							),
							el(
								'select',
								{ value: d.filter.antragsteller || '', 'aria-label': __( 'Antragsteller', 'hbaes-reisekostenabrechnung' ), onChange: ( e ) => filtern( 'antragsteller', e.target.value ) },
								el( 'option', { value: '' }, __( 'Antragsteller: alle', 'hbaes-reisekostenabrechnung' ) ),
								d.optionen.antragsteller.map( ( p ) => el( 'option', { key: p.id, value: p.id }, p.name ) )
							),
							z.laden ? el( Spinner ) : null
						),
						el(
							'p',
							{ className: 'hbaes-rk-ergebnis-kopf' },
							el(
								'strong',
								null,
								/* translators: 1: Anzahl Reisen, 2: Gesamtsumme. */
								sprintf( _n( '%1$s Reise, Summe %2$s', '%1$s Reisen, Summe %2$s', d.anzahl, 'hbaes-reisekostenabrechnung' ), d.anzahl, geld( d.summe ) )
							),
							d.csv ? el( Fragment, null, ' ', el( 'a', { className: 'button button-small', href: d.csv }, __( 'CSV exportieren', 'hbaes-reisekostenabrechnung' ) ) ) : null
						),
						el( ReisenTabelle, {
							reisen: d.reisen,
							spalten: [ 'antragsteller', 'zweck', 'reiseziel', 'zeitraum', 'status', 'erstattet_auf', 'summe' ],
							von: props.ansicht,
							leer: __( 'Keine Reisen gefunden.', 'hbaes-reisekostenabrechnung' ),
							serverSeitig: true,
							statusTexte: kontext.status,
						} ),
						el( Blaettern, {
							seite: d.seite,
							seiten: d.seiten,
							anzahl: d.anzahl,
							onSeite: ( s ) => gehe( url( Object.assign( {}, route, { ansicht: props.ansicht, seite: s } ) ) ),
						} )
				  )
				: null,
			frage
				? el( Rueckfrage, {
						titel: frage.oeffnen ? __( 'Archivjahr wieder öffnen', 'hbaes-reisekostenabrechnung' ) : __( 'Jahresabschluss', 'hbaes-reisekostenabrechnung' ),
						text: frage.oeffnen
							? /* translators: 1: Jahr, 2: Anzahl Reisen. */
							  sprintf( __( 'Archivjahr %1$d wieder öffnen? %2$d Reise(n) erscheinen dann wieder in der Übersicht und den Arbeitslisten.', 'hbaes-reisekostenabrechnung' ), frage.jahr, frage.anzahl )
							: /* translators: 1: Jahr, 2: Anzahl Reisen. */
							  sprintf( __( 'Jahr %1$d abschließen? %2$d Reise(n) werden archiviert und sind danach schreibgeschützt.', 'hbaes-reisekostenabrechnung' ), frage.jahr, frage.anzahl ),
						knopf: frage.oeffnen ? __( 'Wieder öffnen', 'hbaes-reisekostenabrechnung' ) : __( 'Archivieren', 'hbaes-reisekostenabrechnung' ),
						onJa: () => archivAktion( frage.jahr, frage.oeffnen ),
						onNein: () => setFrage( null ),
				  } )
				: null
		);
	}

	function Jahresabschluss( props ) {
		const a = props.abschluss;
		return el(
			Fragment,
			null,
			a.darf_archivieren
				? el(
						Fragment,
						null,
						el( 'h2', null, __( 'Jahresabschluss', 'hbaes-reisekostenabrechnung' ) ),
						el(
							'p',
							{ className: 'description' },
							__( 'Archiviert werden alle erstatteten und abgelehnten Reisen mit Reisebeginn im gewählten Jahr. Sie verschwinden aus der Übersicht und den Arbeitslisten und sind danach schreibgeschützt. Noch offene Reisen bleiben und können später mit einem weiteren Abschluss nachgeholt werden.', 'hbaes-reisekostenabrechnung' )
						),
						a.kandidaten.length === 0
							? el( 'div', { className: 'notice notice-info inline' }, el( 'p', null, __( 'Zurzeit gibt es keine abgeschlossenen Reisen, die archiviert werden können.', 'hbaes-reisekostenabrechnung' ) ) )
							: el(
									'table',
									{ className: 'widefat striped hbaes-rk-tabelle' },
									el(
										'thead',
										null,
										el(
											'tr',
											null,
											el( 'th', { scope: 'col' }, __( 'Jahr', 'hbaes-reisekostenabrechnung' ) ),
											el( 'th', { scope: 'col', className: 'num' }, __( 'Archivierbar', 'hbaes-reisekostenabrechnung' ) ),
											el( 'th', { scope: 'col', className: 'num' }, __( 'Noch offen', 'hbaes-reisekostenabrechnung' ) ),
											el( 'th', { scope: 'col', className: 'num' }, __( 'Summe', 'hbaes-reisekostenabrechnung' ) ),
											el( 'th', { scope: 'col' } )
										)
									),
									el(
										'tbody',
										null,
										a.kandidaten.map( ( k ) =>
											el(
												'tr',
												{ key: k.jahr },
												el( 'td', { 'data-label': __( 'Jahr', 'hbaes-reisekostenabrechnung' ) }, k.jahr ),
												el( 'td', { className: 'num', 'data-label': __( 'Archivierbar', 'hbaes-reisekostenabrechnung' ) }, k.archivierbar ),
												el( 'td', { className: 'num', 'data-label': __( 'Noch offen', 'hbaes-reisekostenabrechnung' ) }, k.offen ),
												el( 'td', { className: 'num', 'data-label': __( 'Summe', 'hbaes-reisekostenabrechnung' ) }, geld( k.summe ) ),
												el(
													'td',
													{ className: 'num' },
													el( 'button', { type: 'button', className: 'button', onClick: () => props.onFrage( { jahr: k.jahr, anzahl: k.archivierbar, oeffnen: false } ) }, __( 'Archivieren', 'hbaes-reisekostenabrechnung' ) )
												)
											)
										)
									)
							  )
				  )
				: null,
			el( 'h2', null, __( 'Archivierte Jahre', 'hbaes-reisekostenabrechnung' ) ),
			a.jahre.length === 0
				? el( 'p', null, __( 'Noch kein Jahr archiviert.', 'hbaes-reisekostenabrechnung' ) )
				: el(
						'table',
						{ className: 'widefat striped hbaes-rk-tabelle' },
						el(
							'thead',
							null,
							el(
								'tr',
								null,
								el( 'th', { scope: 'col' }, __( 'Jahr', 'hbaes-reisekostenabrechnung' ) ),
								el( 'th', { scope: 'col', className: 'num' }, __( 'Reisen', 'hbaes-reisekostenabrechnung' ) ),
								el( 'th', { scope: 'col', className: 'num' }, __( 'Summe', 'hbaes-reisekostenabrechnung' ) ),
								el( 'th', { scope: 'col' }, __( 'Zuletzt archiviert', 'hbaes-reisekostenabrechnung' ) ),
								a.darf_oeffnen ? el( 'th', { scope: 'col' } ) : null
							)
						),
						el(
							'tbody',
							null,
							a.jahre.map( ( j ) =>
								el(
									'tr',
									{ key: j.jahr },
									el( 'td', { 'data-label': __( 'Jahr', 'hbaes-reisekostenabrechnung' ) }, j.jahr ),
									el( 'td', { className: 'num', 'data-label': __( 'Reisen', 'hbaes-reisekostenabrechnung' ) }, j.anzahl ),
									el( 'td', { className: 'num', 'data-label': __( 'Summe', 'hbaes-reisekostenabrechnung' ) }, geld( j.summe ) ),
									el( 'td', { 'data-label': __( 'Zuletzt archiviert', 'hbaes-reisekostenabrechnung' ) }, j.zuletzt ),
									a.darf_oeffnen
										? el(
												'td',
												{ className: 'num' },
												el( 'button', { type: 'button', className: 'button', onClick: () => props.onFrage( { jahr: j.jahr, anzahl: j.anzahl, oeffnen: true } ) }, __( 'Wieder öffnen', 'hbaes-reisekostenabrechnung' ) )
										  )
										: null
								)
							)
						)
				  )
		);
	}

	/* ------------------------------------------------------------------ Formular Kopfdaten */

	/**
	 * Dauer zwischen zwei datetime-local-Werten als Text (Vorschau, der Server rechnet selbst).
	 *
	 * @param {string} beginn Beginn.
	 * @param {string} ende   Ende.
	 * @return {string} Text oder ''.
	 */
	function dauerText( beginn, ende ) {
		const a = Date.parse( beginn );
		const b = Date.parse( ende );
		if ( ! a || ! b || b <= a ) {
			return '';
		}
		const minuten = Math.round( ( b - a ) / 60000 );
		const tage = Math.floor( minuten / 1440 );
		const stunden = Math.floor( ( minuten % 1440 ) / 60 );
		const rest = minuten % 60;
		const teile = [];
		if ( tage ) {
			/* translators: %d: Anzahl Tage. */
			teile.push( sprintf( _n( '%d Tag', '%d Tage', tage, 'hbaes-reisekostenabrechnung' ), tage ) );
		}
		if ( stunden ) {
			/* translators: %d: Anzahl Stunden. */
			teile.push( sprintf( __( '%d Std.', 'hbaes-reisekostenabrechnung' ), stunden ) );
		}
		if ( rest ) {
			/* translators: %d: Anzahl Minuten. */
			teile.push( sprintf( __( '%d Min.', 'hbaes-reisekostenabrechnung' ), rest ) );
		}
		return teile.join( ' ' );
	}

	function Feld( props ) {
		const id = 'hbaes-rk-app-' + props.name;
		return el(
			'tr',
			null,
			el( 'th', { scope: 'row' }, el( 'label', { htmlFor: id }, props.label, props.pflicht ? ' *' : '' ) ),
			el(
				'td',
				null,
				el( props.mehrzeilig ? 'textarea' : 'input', {
					id,
					type: props.mehrzeilig ? undefined : props.typ || 'text',
					className: props.mehrzeilig ? 'large-text' : 'regular-text',
					rows: props.mehrzeilig ? 4 : undefined,
					value: props.wert,
					required: props.pflicht,
					placeholder: props.platzhalter,
					onChange: ( e ) => props.onChange( props.name, e.target.value ),
				} ),
				props.hinweis ? el( 'p', { className: 'description' }, props.hinweis ) : null
			)
		);
	}

	function ReiseFormular( props ) {
		const { kontext, route, melden } = props;
		const neu = 'neu' === route.ansicht;
		const [ z ] = useDaten( neu ? null : NS + '/reisen/' + route.reise + '/detail' );
		const [ werte, setWerte ] = useState( neu ? { zweck: '', reiseziel: '', mitreisende: '', beginn: '', ende: '', bemerkung: '' } : null );
		const [ sendet, setSendet ] = useState( false );

		useEffect( () => {
			if ( z.daten && ! werte ) {
				const d = z.daten;
				setWerte( { zweck: d.zweck, reiseziel: d.reiseziel, mitreisende: d.mitreisende, beginn: d.beginn, ende: d.ende, bemerkung: d.bemerkung } );
			}
		}, [ z.daten, werte ] );

		const titel = neu ? kontext.titel.neu : __( 'Reise bearbeiten', 'hbaes-reisekostenabrechnung' );
		const zurueck = neu ? url( { ansicht: 'meine' } ) : url( { ansicht: 'detail', reise: route.reise, von: route.von } );
		if ( z.fehler ) {
			return el( Fragment, null, el( Kopf, { titel } ), el( Fehler, { fehler: z.fehler } ) );
		}
		if ( ! werte ) {
			return el( Fragment, null, el( Kopf, { titel } ), el( Laden ) );
		}
		if ( ! neu && z.daten && ! z.daten.bearbeitbar ) {
			return el( Fragment, null, el( Kopf, { titel } ), el( 'div', { className: 'notice inline notice-warning' }, el( 'p', null, __( 'Diese Reise kann nicht mehr bearbeitet werden.', 'hbaes-reisekostenabrechnung' ) ) ), el( Zurueck, { href: zurueck } ) );
		}
		const setze = ( name, wert ) => setWerte( Object.assign( {}, werte, { [ name ]: wert } ) );
		const dauer = dauerText( werte.beginn, werte.ende );

		const absenden = ( e ) => {
			e.preventDefault();
			setSendet( true );
			apiFetch( { path: NS + '/reisen' + ( neu ? '' : '/' + route.reise ), method: neu ? 'POST' : 'PUT', data: werte } ).then(
				( a ) => {
					melden( 'success', a.meldung, true );
					gehe( url( { ansicht: 'detail', reise: a.id, von: route.von } ), ! neu );
				},
				( f ) => {
					setSendet( false );
					melden( 'error', fehlerText( f ) );
				}
			);
		};

		return el(
			Fragment,
			null,
			el( Kopf, { titel } ),
			el( Zurueck, { href: zurueck } ),
			neu && kontext.neu_hinweis ? el( 'p', { className: 'description' }, kontext.neu_hinweis ) : null,
			el(
				'form',
				{ className: 'hbaes-rk-karte hbaes-rk-app-formular', onSubmit: absenden },
				el(
					'table',
					{ className: 'form-table', role: 'presentation' },
					el(
						'tbody',
						null,
						el( Feld, { name: 'zweck', label: __( 'Reisezweck', 'hbaes-reisekostenabrechnung' ), wert: werte.zweck, pflicht: true, platzhalter: __( 'z. B. Wettkampf, Lehrgang, Tagung', 'hbaes-reisekostenabrechnung' ), onChange: setze } ),
						el( Feld, { name: 'reiseziel', label: __( 'Reiseziel', 'hbaes-reisekostenabrechnung' ), wert: werte.reiseziel, pflicht: true, onChange: setze } ),
						el( Feld, { name: 'mitreisende', label: __( 'Mitreisende', 'hbaes-reisekostenabrechnung' ), wert: werte.mitreisende, hinweis: __( 'Optional, mehrere durch Komma getrennt.', 'hbaes-reisekostenabrechnung' ), onChange: setze } ),
						el( Feld, { name: 'beginn', typ: 'datetime-local', label: __( 'Beginn (Abfahrt)', 'hbaes-reisekostenabrechnung' ), wert: werte.beginn, pflicht: true, onChange: setze } ),
						el( Feld, {
							name: 'ende',
							typ: 'datetime-local',
							label: __( 'Ende (Rückkehr)', 'hbaes-reisekostenabrechnung' ),
							wert: werte.ende,
							pflicht: true,
							/* translators: %s: Dauer, z. B. „1 Tag 4 Std.“. */
							hinweis: dauer ? sprintf( __( 'Dauer: %s', 'hbaes-reisekostenabrechnung' ), dauer ) : '',
							onChange: setze,
						} ),
						el( Feld, { name: 'bemerkung', mehrzeilig: true, label: __( 'Bemerkung', 'hbaes-reisekostenabrechnung' ), wert: werte.bemerkung, onChange: setze } )
					)
				),
				el(
					'p',
					{ className: 'submit' },
					el( 'button', { type: 'submit', className: 'button button-primary', disabled: sendet }, neu ? __( 'Reise anlegen', 'hbaes-reisekostenabrechnung' ) : __( 'Speichern', 'hbaes-reisekostenabrechnung' ) ),
					sendet ? el( Spinner ) : null
				)
			)
		);
	}

	/* ------------------------------------------------------------------ Detail */

	/**
	 * Formular einer Position (Fahrt, Übernachtung, Spese) in der Karte.
	 *
	 * @param {Object} props typ, reise, position (oder null), onFertig, melden.
	 * @return {Object} Element.
	 */
	function PositionsFormular( props ) {
		const { typ, reise, position } = props;
		const f = reise.formular;
		const start = position
			? Object.assign( {}, position, {
					wahl: position.wahl,
					kilometer: null === position.kilometer || undefined === position.kilometer ? '' : String( position.kilometer ).replace( '.', ',' ),
					betrag: String( position.betrag ).replace( '.', ',' ),
					menge: null === position.menge || undefined === position.menge ? '' : String( position.menge ).replace( '.', ',' ),
			  } )
			: { datum: f.von, verkehrsmittel: 'pkw_privat', strecke: '', kilometer: '', betrag: '', beleg_id: 0, naechte: 1, unterkunft: '', fruehstueck_inklusive: false, wahl: f.spesenarten.length ? f.spesenarten[ 0 ].name : f.sonstige, spesenart: '', menge: '1' };
		const [ w, setW ] = useState( start );
		const [ sendet, setSendet ] = useState( false );
		const setze = ( name, wert ) => setW( Object.assign( {}, w, { [ name ]: wert } ) );
		const idp = 'hbaes-rk-pos-' + typ + '-';
		const km = 'fahrtkosten' === typ && Object.prototype.hasOwnProperty.call( f.km_saetze, w.verkehrsmittel );
		const art = 'spesen' === typ ? f.spesenarten.find( ( a ) => a.name === w.wahl ) : null;
		const zeitraum = 'spesen' !== typ || f.spesen_im_zeitraum;

		const zeile = ( name, label, eingabe, hinweis ) =>
			el( 'p', { className: 'hbaes-rk-app-feld' }, el( 'label', { htmlFor: idp + name }, label ), eingabe, hinweis ? el( 'span', { className: 'description' }, hinweis ) : null );
		const text = ( name, attr ) => el( 'input', Object.assign( { id: idp + name, type: 'text', value: w[ name ] ?? '', onChange: ( e ) => setze( name, e.target.value ) }, attr || {} ) );

		const felder = [ zeile( 'datum', __( 'Datum', 'hbaes-reisekostenabrechnung' ) + ' *', text( 'datum', { type: 'date', required: true, min: zeitraum ? f.von : undefined, max: zeitraum ? f.bis : undefined } ) ) ];
		if ( 'fahrtkosten' === typ ) {
			felder.push(
				zeile(
					'verkehrsmittel',
					__( 'Verkehrsmittel', 'hbaes-reisekostenabrechnung' ),
					el( 'select', { id: idp + 'verkehrsmittel', value: w.verkehrsmittel, onChange: ( e ) => setze( 'verkehrsmittel', e.target.value ) }, Object.keys( props.verkehrsmittel ).map( ( k ) => el( 'option', { key: k, value: k }, props.verkehrsmittel[ k ] ) ) )
				),
				zeile( 'strecke', __( 'Strecke', 'hbaes-reisekostenabrechnung' ) + ' *', text( 'strecke', { required: true, placeholder: __( 'z. B. Linz – München', 'hbaes-reisekostenabrechnung' ), className: 'regular-text' } ) ),
				km
					? zeile(
							'kilometer',
							__( 'Kilometer', 'hbaes-reisekostenabrechnung' ) + ' *',
							text( 'kilometer', { inputMode: 'decimal', required: true, size: 8 } ),
							/* translators: 1: km-Satz, 2: Betrag. */
							sprintf( __( '× %1$s €/km = %2$s (berechnet beim Speichern)', 'hbaes-reisekostenabrechnung' ), zahl( f.km_saetze[ w.verkehrsmittel ], 2 ), geld( dezimal( w.kilometer ) * f.km_saetze[ w.verkehrsmittel ] ) )
					  )
					: zeile( 'betrag', __( 'Betrag (€)', 'hbaes-reisekostenabrechnung' ) + ' *', text( 'betrag', { inputMode: 'decimal', required: true, size: 10 } ) )
			);
		} else if ( 'uebernachtungen' === typ ) {
			felder.push(
				zeile( 'naechte', __( 'Nächte', 'hbaes-reisekostenabrechnung' ) + ' *', text( 'naechte', { type: 'number', min: 1, required: true, className: 'small-text' } ) ),
				zeile( 'unterkunft', __( 'Unterkunft', 'hbaes-reisekostenabrechnung' ) + ' *', text( 'unterkunft', { required: true, className: 'regular-text' } ) ),
				zeile( 'betrag', __( 'Betrag (€)', 'hbaes-reisekostenabrechnung' ) + ' *', text( 'betrag', { inputMode: 'decimal', required: true, size: 10 } ) ),
				el(
					'p',
					{ key: 'fi', className: 'hbaes-rk-app-feld' },
					el( 'label', null, el( 'input', { type: 'checkbox', checked: !! w.fruehstueck_inklusive, onChange: ( e ) => setze( 'fruehstueck_inklusive', e.target.checked ) } ), ' ', __( 'Frühstück im Preis enthalten', 'hbaes-reisekostenabrechnung' ) )
				)
			);
		} else {
			felder.push(
				zeile(
					'wahl',
					__( 'Spesenart', 'hbaes-reisekostenabrechnung' ),
					el(
						'select',
						{ id: idp + 'wahl', value: w.wahl, onChange: ( e ) => setze( 'wahl', e.target.value ) },
						f.spesenarten.map( ( a ) => el( 'option', { key: a.name, value: a.name }, a.name + ' (' + geld( a.preis ) + ')' ) ),
						el( 'option', { value: f.sonstige }, __( 'Sonstige', 'hbaes-reisekostenabrechnung' ) )
					)
				),
				art
					? zeile(
							'menge',
							__( 'Menge', 'hbaes-reisekostenabrechnung' ) + ' *',
							text( 'menge', { inputMode: 'decimal', required: true, size: 8 } ),
							/* translators: 1: Einzelpreis, 2: Betrag. */
							sprintf( __( '× %1$s = %2$s', 'hbaes-reisekostenabrechnung' ), geld( art.preis ), geld( dezimal( w.menge ) * art.preis ) )
					  )
					: el(
							Fragment,
							{ key: 'sonst' },
							zeile( 'spesenart', __( 'Bezeichnung', 'hbaes-reisekostenabrechnung' ) + ' *', text( 'spesenart', { required: true, className: 'regular-text', placeholder: __( 'z. B. Startgeld', 'hbaes-reisekostenabrechnung' ) } ) ),
							zeile( 'betrag', __( 'Betrag (€)', 'hbaes-reisekostenabrechnung' ) + ' *', text( 'betrag', { inputMode: 'decimal', required: true, size: 10 } ) )
					  )
			);
		}
		felder.push(
			zeile(
				'beleg_id',
				__( 'Beleg', 'hbaes-reisekostenabrechnung' ),
				el(
					'select',
					{ id: idp + 'beleg_id', value: w.beleg_id || 0, onChange: ( e ) => setze( 'beleg_id', parseInt( e.target.value, 10 ) ) },
					el( 'option', { value: 0 }, __( '– kein Beleg –', 'hbaes-reisekostenabrechnung' ) ),
					reise.belege.map( ( b ) => el( 'option', { key: b.id, value: b.id }, b.name + ( b.beschreibung ? ' – ' + b.beschreibung : '' ) ) )
				)
			)
		);

		const absenden = ( e ) => {
			e.preventDefault();
			setSendet( true );
			const daten = { datum: w.datum, beleg_id: w.beleg_id || 0 };
			if ( 'fahrtkosten' === typ ) {
				Object.assign( daten, { verkehrsmittel: w.verkehrsmittel, strecke: w.strecke, kilometer: km ? w.kilometer : '', betrag: km ? '' : w.betrag } );
			} else if ( 'uebernachtungen' === typ ) {
				Object.assign( daten, { naechte: w.naechte, unterkunft: w.unterkunft, betrag: w.betrag, fruehstueck_inklusive: w.fruehstueck_inklusive ? 1 : '' } );
			} else {
				Object.assign( daten, art ? { spesenart_wahl: art.name, menge: w.menge } : { spesenart_wahl: f.sonstige, spesenart: w.spesenart, betrag: w.betrag } );
			}
			const pfad = NS + '/reisen/' + reise.id + '/positionen/' + typ + ( position ? '/' + position.id : '' );
			apiFetch( { path: pfad, method: position ? 'PUT' : 'POST', data: daten } ).then(
				( a ) => {
					props.onFertig( true, a.meldung );
				},
				( fehler ) => {
					setSendet( false );
					props.melden( 'error', fehlerText( fehler ) );
				}
			);
		};

		return el(
			'form',
			{ className: 'hbaes-rk-app-positionsformular', onSubmit: absenden },
			el( 'h3', null, position ? __( 'Position bearbeiten', 'hbaes-reisekostenabrechnung' ) : __( 'Neue Position', 'hbaes-reisekostenabrechnung' ) ),
			el( 'div', { className: 'hbaes-rk-app-felder' }, felder ),
			el(
				'p',
				null,
				el( 'button', { type: 'submit', className: 'button button-primary', disabled: sendet }, __( 'Speichern', 'hbaes-reisekostenabrechnung' ) ),
				' ',
				el( 'button', { type: 'button', className: 'button', onClick: () => props.onFertig( false ) }, __( 'Abbrechen', 'hbaes-reisekostenabrechnung' ) ),
				sendet ? el( Spinner ) : null
			)
		);
	}

	/**
	 * Karte einer frei erfassbaren Kostenart mit Tabelle, Bearbeiten und Löschen in der Zeile.
	 *
	 * @param {Object} props typ, titel, reise, spalten, zeilen, kontext, melden, neuLaden, offen.
	 * @return {Object} Element.
	 */
	function PositionsKarte( props ) {
		const { typ, reise } = props;
		const [ bearbeiten, setBearbeiten ] = useState( props.offen || null ); // 'neu' oder Positions-ID.
		const [ frage, setFrage ] = useState( null );
		const spalten = props.spalten;
		const fertig = ( gespeichert, text ) => {
			if ( gespeichert ) {
				// Erst neu laden, dann melden: Meldung und neue Beträge erscheinen gemeinsam.
				props.neuLaden().then( () => {
					setBearbeiten( null );
					props.melden( 'success', text );
				} );
				return;
			}
			setBearbeiten( null );
		};
		const loeschen = ( p ) => {
			setFrage( null );
			apiFetch( { path: NS + '/reisen/' + reise.id + '/positionen/' + typ + '/' + p.id, method: 'DELETE' } ).then(
				( a ) => {
					props.neuLaden().then( () => props.melden( 'success', a.meldung ) );
				},
				( f ) => props.melden( 'error', fehlerText( f ) )
			);
		};

		return el(
			'section',
			{ className: 'hbaes-rk-karte', id: 'rk-' + typ },
			el( 'div', { className: 'hbaes-rk-karte-kopf' }, el( 'h2', null, props.titel ), el( 'span', { className: 'hbaes-rk-karte-betrag' }, geld( reise.summen[ typ ] ) ) ),
			el(
				'table',
				{ className: 'widefat striped hbaes-rk-tabelle' },
				el(
					'thead',
					null,
					el(
						'tr',
						null,
						spalten.map( ( s ) => el( 'th', { key: s.k, className: s.num ? 'num' : undefined }, s.t ) ),
						reise.bearbeitbar ? el( 'th', null ) : null
					)
				),
				el(
					'tbody',
					null,
					props.zeilen.length === 0
						? el( 'tr', null, el( 'td', { className: 'hbaes-rk-leer', colSpan: spalten.length + ( reise.bearbeitbar ? 1 : 0 ) }, props.leer ) )
						: props.zeilen.map( ( p ) =>
								bearbeiten === p.id
									? el(
											'tr',
											{ key: p.id },
											el(
												'td',
												{ colSpan: spalten.length + 1 },
												el( PositionsFormular, { typ, reise, position: p, verkehrsmittel: props.kontext.verkehrsmittel, melden: props.melden, onFertig: fertig } )
											)
									  )
									: el(
											'tr',
											{ key: p.id },
											spalten.map( ( s ) => el( 'td', { key: s.k, className: s.num ? 'num' : undefined, 'data-label': s.t }, s.w( p ) ) ),
											reise.bearbeitbar
												? el(
														'td',
														{ className: 'num hbaes-rk-zeilenaktionen' },
														el( 'button', { type: 'button', className: 'button button-small', onClick: () => setBearbeiten( p.id ) }, __( 'Bearbeiten', 'hbaes-reisekostenabrechnung' ) ),
														' ',
														el( 'button', { type: 'button', className: 'button button-small hbaes-rk-gefahr', onClick: () => setFrage( p ) }, __( 'Löschen', 'hbaes-reisekostenabrechnung' ) )
												  )
												: null
									  )
						  )
				)
			),
			reise.bearbeitbar
				? 'neu' === bearbeiten
					? el( PositionsFormular, { typ, reise, position: null, verkehrsmittel: props.kontext.verkehrsmittel, melden: props.melden, onFertig: fertig } )
					: el( 'p', null, el( 'button', { type: 'button', className: 'button', onClick: () => setBearbeiten( 'neu' ) }, '+ ', props.neuText ) )
				: null,
			frage
				? el( Rueckfrage, {
						titel: __( 'Position löschen', 'hbaes-reisekostenabrechnung' ),
						text: __( 'Diese Position wirklich löschen?', 'hbaes-reisekostenabrechnung' ),
						knopf: __( 'Löschen', 'hbaes-reisekostenabrechnung' ),
						gefahr: true,
						onJa: () => loeschen( frage ),
						onNein: () => setFrage( null ),
				  } )
				: null
		);
	}

	function VerpflegungsKarte( props ) {
		const { reise } = props;
		const tage = reise.verpflegung || [];
		const [ auswahl, setAuswahl ] = useState( {} );
		const [ sendet, setSendet ] = useState( false );
		useEffect( () => {
			const a = {};
			tage.forEach( ( t ) => {
				a[ t.datum ] = { fruehstueck: t.fruehstueck, mittagessen: t.mittagessen, abendessen: t.abendessen };
			} );
			setAuswahl( a );
		}, [ reise ] ); // eslint-disable-line react-hooks/exhaustive-deps
		const geaendert = tage.some( ( t ) => auswahl[ t.datum ] && [ 'fruehstueck', 'mittagessen', 'abendessen' ].some( ( m ) => auswahl[ t.datum ][ m ] !== t[ m ] ) );
		const mahlzeiten = [ [ 'fruehstueck', __( 'Frühstück', 'hbaes-reisekostenabrechnung' ) ], [ 'mittagessen', __( 'Mittagessen', 'hbaes-reisekostenabrechnung' ) ], [ 'abendessen', __( 'Abendessen', 'hbaes-reisekostenabrechnung' ) ] ];

		const speichern = () => {
			setSendet( true );
			const daten = {};
			Object.keys( auswahl ).forEach( ( d ) => {
				daten[ d ] = {};
				mahlzeiten.forEach( ( [ m ] ) => {
					if ( auswahl[ d ][ m ] ) {
						daten[ d ][ m ] = 1;
					}
				} );
			} );
			apiFetch( { path: NS + '/reisen/' + reise.id + '/mahlzeiten', method: 'POST', data: { mahlzeiten: daten } } ).then(
				( a ) => {
					setSendet( false );
					props.neuLaden().then( () => props.melden( 'success', a.meldung ) );
				},
				( f ) => {
					setSendet( false );
					props.melden( 'error', fehlerText( f ) );
				}
			);
		};

		return el(
			'section',
			{ className: 'hbaes-rk-karte', id: 'rk-verpflegung' },
			el( 'div', { className: 'hbaes-rk-karte-kopf' }, el( 'h2', null, __( 'Verpflegungsmehraufwand', 'hbaes-reisekostenabrechnung' ) ), el( 'span', { className: 'hbaes-rk-karte-betrag' }, geld( reise.summen.verpflegung ) ) ),
			el( 'p', { className: 'description' }, __( 'Die Tage ergeben sich aus Beginn und Ende. Gestellte Mahlzeiten kürzen die Pauschale.', 'hbaes-reisekostenabrechnung' ) ),
			el(
				'table',
				{ className: 'widefat striped hbaes-rk-tabelle' },
				el(
					'thead',
					null,
					el(
						'tr',
						null,
						el( 'th', null, __( 'Datum', 'hbaes-reisekostenabrechnung' ) ),
						el( 'th', null, __( 'Tag', 'hbaes-reisekostenabrechnung' ) ),
						el( 'th', { className: 'num' }, __( 'Pauschale', 'hbaes-reisekostenabrechnung' ) ),
						mahlzeiten.map( ( [ m, t ] ) => el( 'th', { key: m }, t ) ),
						el( 'th', { className: 'num' }, __( 'Kürzung', 'hbaes-reisekostenabrechnung' ) ),
						el( 'th', { className: 'num' }, __( 'Betrag', 'hbaes-reisekostenabrechnung' ) )
					)
				),
				el(
					'tbody',
					null,
					tage.length === 0
						? el( 'tr', null, el( 'td', { className: 'hbaes-rk-leer', colSpan: 8 }, __( 'Keine Verpflegungstage.', 'hbaes-reisekostenabrechnung' ) ) )
						: tage.map( ( t ) =>
								el(
									'tr',
									{ key: t.datum },
									el( 'td', { 'data-label': __( 'Datum', 'hbaes-reisekostenabrechnung' ) }, t.datum_text ),
									el( 'td', { 'data-label': __( 'Tag', 'hbaes-reisekostenabrechnung' ) }, t.tagesart ),
									el( 'td', { className: 'num', 'data-label': __( 'Pauschale', 'hbaes-reisekostenabrechnung' ) }, geld( t.pauschale ) ),
									mahlzeiten.map( ( [ m, titel ] ) =>
										el(
											'td',
											{ key: m, 'data-label': titel },
											reise.bearbeitbar && reise.formular.verpflegung_abrechnen
												? el( 'input', {
														type: 'checkbox',
														'aria-label': titel + ' ' + t.datum_text,
														checked: !! ( auswahl[ t.datum ] && auswahl[ t.datum ][ m ] ),
														onChange: ( e ) => setAuswahl( Object.assign( {}, auswahl, { [ t.datum ]: Object.assign( {}, auswahl[ t.datum ], { [ m ]: e.target.checked } ) } ) ),
												  } )
												: t[ m ]
												? '✓'
												: '–'
										)
									),
									el( 'td', { className: 'num', 'data-label': __( 'Kürzung', 'hbaes-reisekostenabrechnung' ) }, t.kuerzung > 0 ? '− ' + geld( t.kuerzung ) : '–' ),
									el( 'td', { className: 'num', 'data-label': __( 'Betrag', 'hbaes-reisekostenabrechnung' ) }, geld( t.betrag ) )
								)
						  )
				)
			),
			reise.bearbeitbar && reise.formular.verpflegung_abrechnen && tage.length > 0
				? el(
						'p',
						null,
						el( 'button', { type: 'button', className: 'button', disabled: ! geaendert || sendet, onClick: speichern }, __( 'Mahlzeiten speichern', 'hbaes-reisekostenabrechnung' ) ),
						sendet ? el( Spinner ) : null
				  )
				: null
		);
	}

	function BelegKarte( props ) {
		const { reise } = props;
		const [ beschreibung, setBeschreibung ] = useState( '' );
		const [ laedt, setLaedt ] = useState( false );
		const [ ueber, setUeber ] = useState( false );
		const [ frage, setFrage ] = useState( null );
		const eingabe = useRef( null );

		const hochladen = ( datei ) => {
			if ( ! datei ) {
				return;
			}
			const form = new window.FormData();
			form.append( 'beleg', datei );
			form.append( 'beschreibung', beschreibung );
			setLaedt( true );
			apiFetch( { path: NS + '/reisen/' + reise.id + '/belege', method: 'POST', body: form } ).then(
				( a ) => {
					setLaedt( false );
					setBeschreibung( '' );
					if ( eingabe.current ) {
						eingabe.current.value = '';
					}
					props.neuLaden().then( () => props.melden( 'success', a.meldung ) );
				},
				( f ) => {
					setLaedt( false );
					props.melden( 'error', fehlerText( f ) );
				}
			);
		};
		const loeschen = ( b ) => {
			setFrage( null );
			apiFetch( { path: NS + '/reisen/' + reise.id + '/belege/' + b.id, method: 'DELETE' } ).then(
				( a ) => {
					props.neuLaden().then( () => props.melden( 'success', a.meldung ) );
				},
				( f ) => props.melden( 'error', fehlerText( f ) )
			);
		};

		return el(
			'section',
			{ className: 'hbaes-rk-karte', id: 'rk-belege' },
			el( 'div', { className: 'hbaes-rk-karte-kopf' }, el( 'h2', null, __( 'Belege', 'hbaes-reisekostenabrechnung' ) ), el( 'span', { className: 'hbaes-rk-karte-betrag' }, reise.belege.length ) ),
			el(
				'table',
				{ className: 'widefat striped hbaes-rk-tabelle' },
				el(
					'thead',
					null,
					el(
						'tr',
						null,
						el( 'th', null, __( 'Datei', 'hbaes-reisekostenabrechnung' ) ),
						el( 'th', null, __( 'Beschreibung', 'hbaes-reisekostenabrechnung' ) ),
						el( 'th', { className: 'num' }, __( 'Größe', 'hbaes-reisekostenabrechnung' ) ),
						el( 'th', null, __( 'Hochgeladen', 'hbaes-reisekostenabrechnung' ) ),
						reise.bearbeitbar ? el( 'th', null ) : null
					)
				),
				el(
					'tbody',
					null,
					reise.belege.length === 0
						? el( 'tr', null, el( 'td', { className: 'hbaes-rk-leer', colSpan: reise.bearbeitbar ? 5 : 4 }, __( 'Keine Belege hochgeladen.', 'hbaes-reisekostenabrechnung' ) ) )
						: reise.belege.map( ( b ) =>
								el(
									'tr',
									{ key: b.id },
									el( 'td', { 'data-label': __( 'Datei', 'hbaes-reisekostenabrechnung' ) }, el( 'a', { href: b.url }, b.name ) ),
									el( 'td', { 'data-label': __( 'Beschreibung', 'hbaes-reisekostenabrechnung' ) }, b.beschreibung || '–' ),
									el( 'td', { className: 'num', 'data-label': __( 'Größe', 'hbaes-reisekostenabrechnung' ) }, b.groesse ),
									el( 'td', { 'data-label': __( 'Hochgeladen', 'hbaes-reisekostenabrechnung' ) }, b.hochgeladen ),
									reise.bearbeitbar
										? el( 'td', { className: 'num' }, el( 'button', { type: 'button', className: 'button button-small hbaes-rk-gefahr', onClick: () => setFrage( b ) }, __( 'Löschen', 'hbaes-reisekostenabrechnung' ) ) )
										: null
								)
						  )
				)
			),
			reise.bearbeitbar
				? el(
						'div',
						{
							className: 'hbaes-rk-ablage' + ( ueber ? ' ist-ueber' : '' ),
							onDragOver( e ) {
								e.preventDefault();
								setUeber( true );
							},
							onDragLeave: () => setUeber( false ),
							onDrop( e ) {
								e.preventDefault();
								setUeber( false );
								hochladen( e.dataTransfer.files[ 0 ] );
							},
						},
						el( 'p', { className: 'hbaes-rk-ablage-text' }, laedt ? el( Fragment, null, el( Spinner ), ' ', __( 'Wird hochgeladen …', 'hbaes-reisekostenabrechnung' ) ) : __( 'Beleg hierher ziehen oder Datei wählen (PDF, JPG, PNG, höchstens 10 MB).', 'hbaes-reisekostenabrechnung' ) ),
						el(
							'p',
							null,
							el( 'label', { className: 'screen-reader-text', htmlFor: 'hbaes-rk-app-beschreibung' }, __( 'Beschreibung', 'hbaes-reisekostenabrechnung' ) ),
							el( 'input', { id: 'hbaes-rk-app-beschreibung', type: 'text', className: 'regular-text', value: beschreibung, placeholder: __( 'Beschreibung, z. B. Hotelrechnung', 'hbaes-reisekostenabrechnung' ), onChange: ( e ) => setBeschreibung( e.target.value ) } ),
							' ',
							el( 'input', { ref: eingabe, type: 'file', accept: '.pdf,.jpg,.jpeg,.png', disabled: laedt, 'aria-label': __( 'Datei wählen', 'hbaes-reisekostenabrechnung' ), onChange: ( e ) => hochladen( e.target.files[ 0 ] ) } )
						)
				  )
				: null,
			frage
				? el( Rueckfrage, {
						titel: __( 'Beleg löschen', 'hbaes-reisekostenabrechnung' ),
						/* translators: %s: Dateiname. */
						text: sprintf( __( 'Beleg „%s“ wirklich löschen? Verweise in den Positionen werden entfernt.', 'hbaes-reisekostenabrechnung' ), frage.name ),
						knopf: __( 'Löschen', 'hbaes-reisekostenabrechnung' ),
						gefahr: true,
						onJa: () => loeschen( frage ),
						onNein: () => setFrage( null ),
				  } )
				: null
		);
	}

	/**
	 * Aktionsleiste: PDF, Bearbeiten, Statuswechsel mit Rückfrage, Ablehnen mit Grund, Erstatten mit Zahlungsweg.
	 *
	 * @param {Object} props reise, route, kontext, melden, neuLaden.
	 * @return {Object} Element.
	 */
	function Aktionen( props ) {
		const { reise, route, kontext } = props;
		const a = reise.aktionen;
		const [ frage, setFrage ] = useState( null );
		const [ ablehnen, setAblehnen ] = useState( false );
		const [ grund, setGrund ] = useState( '' );
		const [ weg, setWeg ] = useState( '' );
		const [ bemerkung, setBemerkung ] = useState( '' );
		const [ sendet, setSendet ] = useState( false );

		const wechseln = ( neu, extra ) => {
			setFrage( null );
			setSendet( true );
			apiFetch( { path: NS + '/reisen/' + reise.id + '/status', method: 'POST', data: Object.assign( { neu }, extra || {} ) } ).then(
				( antwort ) => {
					setSendet( false );
					setAblehnen( false );
					if ( ! antwort.reise ) {
						props.melden( 'success', antwort.meldung, true );
						gehe( url( { ansicht: konfig.seiten[ route.von ] ? route.von : 'meine' } ) );
						return;
					}
					props.neuLaden().then( () => props.melden( 'success', antwort.meldung ) );
				},
				( f ) => {
					setSendet( false );
					props.melden( 'error', fehlerText( f ) );
				}
			);
		};
		const loeschen = () => {
			setFrage( null );
			apiFetch( { path: NS + '/reisen/' + reise.id, method: 'DELETE' } ).then(
				( antwort ) => {
					props.melden( 'success', antwort.meldung, true );
					gehe( url( { ansicht: 'meine' } ) );
				},
				( f ) => props.melden( 'error', fehlerText( f ) )
			);
		};
		const fragen = {
			einreichen: [ __( 'Reise einreichen', 'hbaes-reisekostenabrechnung' ), __( 'Reise einreichen? Danach ist sie gesperrt, bis sie genehmigt oder abgelehnt wird oder du sie zurückziehst.', 'hbaes-reisekostenabrechnung' ), __( 'Einreichen', 'hbaes-reisekostenabrechnung' ), () => wechseln( 'eingereicht' ) ],
			zurueckziehen: [ __( 'Zurückziehen', 'hbaes-reisekostenabrechnung' ), __( 'Reise zurückziehen? Sie wird wieder zum Entwurf.', 'hbaes-reisekostenabrechnung' ), __( 'Zurückziehen', 'hbaes-reisekostenabrechnung' ), () => wechseln( 'entwurf' ) ],
			genehmigen: [ __( 'Genehmigen', 'hbaes-reisekostenabrechnung' ), __( 'Reise genehmigen?', 'hbaes-reisekostenabrechnung' ), __( 'Genehmigen', 'hbaes-reisekostenabrechnung' ), () => wechseln( 'genehmigt' ) ],
			loeschen: [ __( 'Reise löschen', 'hbaes-reisekostenabrechnung' ), __( 'Reise samt Positionen und Belegen löschen? Ein Reisekosten-Admin kann sie 30 Tage lang wiederherstellen.', 'hbaes-reisekostenabrechnung' ), __( 'Löschen', 'hbaes-reisekostenabrechnung' ), loeschen, true ],
		};
		const knopf = ( schluessel, text, primaer ) =>
			a[ schluessel ]
				? el( 'button', { type: 'button', className: 'button' + ( primaer ? ' button-primary' : '' ) + ( 'loeschen' === schluessel ? ' hbaes-rk-gefahr' : '' ), disabled: sendet, onClick: () => setFrage( schluessel ) }, text )
				: null;

		return el(
			Fragment,
			null,
			el(
				'div',
				{ className: 'hbaes-rk-aktionen' },
				el( 'a', { className: 'button', href: reise.pdf }, __( 'PDF herunterladen', 'hbaes-reisekostenabrechnung' ) ),
				reise.bearbeitbar ? el( Verweis, { className: 'button', href: url( { ansicht: 'bearbeiten', reise: reise.id, von: route.von } ) }, __( 'Kopfdaten bearbeiten', 'hbaes-reisekostenabrechnung' ) ) : null,
				knopf( 'einreichen', __( 'Einreichen', 'hbaes-reisekostenabrechnung' ), true ),
				knopf( 'zurueckziehen', __( 'Zurückziehen', 'hbaes-reisekostenabrechnung' ) ),
				knopf( 'genehmigen', __( 'Genehmigen', 'hbaes-reisekostenabrechnung' ), true ),
				a.ablehnen ? el( 'button', { type: 'button', className: 'button hbaes-rk-gefahr', 'aria-expanded': ablehnen, onClick: () => setAblehnen( ! ablehnen ) }, __( 'Ablehnen …', 'hbaes-reisekostenabrechnung' ) ) : null,
				knopf( 'loeschen', __( 'Löschen', 'hbaes-reisekostenabrechnung' ) ),
				sendet ? el( Spinner ) : null
			),
			ablehnen
				? el(
						'form',
						{
							className: 'hbaes-rk-karte hbaes-rk-ablehnen',
							onSubmit( e ) {
								e.preventDefault();
								wechseln( 'abgelehnt', { grund } );
							},
						},
						el( 'label', { htmlFor: 'hbaes-rk-app-grund' }, el( 'strong', null, __( 'Begründung der Ablehnung', 'hbaes-reisekostenabrechnung' ), ' *' ) ),
						el( 'textarea', { id: 'hbaes-rk-app-grund', className: 'large-text', rows: 3, required: true, value: grund, onChange: ( e ) => setGrund( e.target.value ) } ),
						el( 'p', { className: 'description' }, __( 'Die Ablehnung ist endgültig.', 'hbaes-reisekostenabrechnung' ) ),
						el( 'p', null, el( 'button', { type: 'submit', className: 'button hbaes-rk-gefahr', disabled: sendet || ! grund.trim() }, __( 'Ablehnen', 'hbaes-reisekostenabrechnung' ) ) )
				  )
				: null,
			a.erstatten
				? el(
						'form',
						{
							className: 'hbaes-rk-karte hbaes-rk-entscheidung',
							onSubmit( e ) {
								e.preventDefault();
								wechseln( 'erstattet', { erstattet_auf: weg, erstattung_bemerkung: bemerkung } );
							},
						},
						el( 'h2', null, __( 'Erstatten', 'hbaes-reisekostenabrechnung' ) ),
						el(
							'p',
							null,
							el( 'label', { htmlFor: 'hbaes-rk-app-weg' }, __( 'Erstattet auf', 'hbaes-reisekostenabrechnung' ), ' * ' ),
							el(
								'select',
								{ id: 'hbaes-rk-app-weg', required: true, value: weg, onChange: ( e ) => setWeg( e.target.value ) },
								el( 'option', { value: '' }, __( '– bitte wählen –', 'hbaes-reisekostenabrechnung' ) ),
								Object.keys( kontext.erstattungswege ).map( ( k ) => el( 'option', { key: k, value: k }, kontext.erstattungswege[ k ] ) )
							),
							' ',
							el( 'label', { className: 'screen-reader-text', htmlFor: 'hbaes-rk-app-bemerkung' }, __( 'Bemerkung', 'hbaes-reisekostenabrechnung' ) ),
							el( 'input', {
								id: 'hbaes-rk-app-bemerkung',
								type: 'text',
								className: 'regular-text',
								required: 'sonstiges' === weg,
								value: bemerkung,
								placeholder: 'sonstiges' === weg ? __( 'Bemerkung (Pflicht bei Sonstiges)', 'hbaes-reisekostenabrechnung' ) : __( 'Bemerkung, z. B. Buchungsreferenz', 'hbaes-reisekostenabrechnung' ),
								onChange: ( e ) => setBemerkung( e.target.value ),
							} ),
							' ',
							el( 'button', { type: 'submit', className: 'button button-primary', disabled: sendet || ! weg }, __( 'Als erstattet markieren', 'hbaes-reisekostenabrechnung' ) )
						)
				  )
				: null,
			frage && fragen[ frage ]
				? el( Rueckfrage, {
						titel: fragen[ frage ][ 0 ],
						text: fragen[ frage ][ 1 ],
						knopf: fragen[ frage ][ 2 ],
						onJa: fragen[ frage ][ 3 ],
						gefahr: !! fragen[ frage ][ 4 ],
						onNein: () => setFrage( null ),
				  } )
				: null
		);
	}

	function Detail( props ) {
		const { route, kontext, melden } = props;
		const [ z, neuLaden ] = useDaten( NS + '/reisen/' + route.reise + '/detail' );
		const r = z.daten;
		const zurueck = url( { ansicht: konfig.seiten[ route.von ] && 'dashboard' !== route.von ? route.von : 'meine' } );

		if ( z.fehler ) {
			return el( Fragment, null, el( Kopf, { titel: __( 'Reise', 'hbaes-reisekostenabrechnung' ) } ), el( Zurueck, { href: zurueck } ), el( Fehler, { fehler: z.fehler } ) );
		}
		if ( ! r ) {
			return el( Fragment, null, el( Kopf, { titel: __( 'Reise', 'hbaes-reisekostenabrechnung' ) } ), el( Laden ) );
		}

		const eckdaten = [
			[ __( 'Mandant', 'hbaes-reisekostenabrechnung' ), r.mandant_name ],
			[ __( 'Reiseziel', 'hbaes-reisekostenabrechnung' ), r.reiseziel ],
			[ __( 'Mitreisende', 'hbaes-reisekostenabrechnung' ), r.mitreisende ],
			[ __( 'Zeitraum', 'hbaes-reisekostenabrechnung' ), r.zeitraum ],
			[ __( 'Dauer', 'hbaes-reisekostenabrechnung' ), r.dauer ],
			[ __( 'Erfasst von', 'hbaes-reisekostenabrechnung' ), r.antragsteller ],
			[ __( 'Eingereicht am', 'hbaes-reisekostenabrechnung' ), r.eingereicht ],
			[ 'abgelehnt' === r.status ? __( 'Abgelehnt', 'hbaes-reisekostenabrechnung' ) : __( 'Genehmigt', 'hbaes-reisekostenabrechnung' ), r.entschieden && r.selbst_entschieden ? r.entschieden + ' – ' + __( 'eigene Reise, ohne Vier-Augen-Prinzip', 'hbaes-reisekostenabrechnung' ) : r.entschieden ],
			[ __( 'Ablehnungsgrund', 'hbaes-reisekostenabrechnung' ), r.ablehnungsgrund ],
			[ __( 'Erstattet', 'hbaes-reisekostenabrechnung' ), r.erstattet && r.selbst_erstattet ? r.erstattet + ' – ' + __( 'eigene Reise, ohne Vier-Augen-Prinzip', 'hbaes-reisekostenabrechnung' ) : r.erstattet ],
			[ __( 'Erstattet auf', 'hbaes-reisekostenabrechnung' ), r.erstattet_auf ],
			[ __( 'Archiviert', 'hbaes-reisekostenabrechnung' ), r.archiviert ],
			[ __( 'Bemerkung', 'hbaes-reisekostenabrechnung' ), r.bemerkung ],
		].filter( ( e ) => e[ 1 ] );
		const vm = kontext.verkehrsmittel;
		const belegZelle = ( p ) => p.beleg || '–';

		return el(
			'div',
			{ className: 'hbaes-rk-app-detail' },
			el( Kopf, { titel: r.titel }, el( 'span', { className: 'hbaes-rk-app-marken' }, el( StatusMarke, { status: r.status, text: r.status_text, archiviert: !! r.archiviert } ), z.laden ? el( Spinner ) : null ) ),
			el( Zurueck, { href: zurueck } ),
			r.hinweise.map( ( h, i ) => el( 'div', { key: i, className: 'notice notice-info inline' }, el( 'p', null, h ) ) ),
			el( Aktionen, { reise: r, route, kontext, melden, neuLaden } ),
			el(
				'div',
				{ className: 'hbaes-rk-raster' },
				el(
					'section',
					{ className: 'hbaes-rk-karte' },
					el( 'div', { className: 'hbaes-rk-karte-kopf' }, el( 'h2', null, __( 'Reisedaten', 'hbaes-reisekostenabrechnung' ) ), el( 'span', { className: 'description' }, '#' + r.id ) ),
					el( 'dl', { className: 'hbaes-rk-eckdaten' }, eckdaten.map( ( e, i ) => el( Fragment, { key: i }, el( 'dt', null, e[ 0 ] ), el( 'dd', null, e[ 1 ] ) ) ) )
				),
				el(
					'section',
					{ className: 'hbaes-rk-karte' },
					el( 'div', { className: 'hbaes-rk-karte-kopf' }, el( 'h2', null, __( 'Summen', 'hbaes-reisekostenabrechnung' ) ) ),
					el(
						'div',
						{ className: 'hbaes-rk-summen' },
						el(
						'table',
						null,
						el(
							'tbody',
							null,
							KOSTENARTEN.filter( ( k ) => 'verpflegung' !== k || r.verpflegung ).filter( ( k ) => 'uebernachtungen' !== k || r.uebernachtungen ).map( ( k ) =>
								el(
									'tr',
									{ key: k },
									el( 'th', { scope: 'row' }, el( 'span', { className: 'hbaes-rk-farbfeld hbaes-rk-serie--' + k, 'aria-hidden': 'true' } ), ' ', props.kostenartNamen[ k ] ),
									el( 'td', { className: 'num' }, geld( r.summen[ k ] ) )
								)
							),
							el( 'tr', { className: 'hbaes-rk-summe' }, el( 'th', { scope: 'row' }, __( 'Gesamt', 'hbaes-reisekostenabrechnung' ) ), el( 'th', { className: 'num' }, geld( r.summen.gesamt ) ) )
						)
					)
					)
				)
			),
			el( PositionsKarte, {
				typ: 'fahrtkosten',
				titel: __( 'Fahrtkosten', 'hbaes-reisekostenabrechnung' ),
				neuText: __( 'Fahrt hinzufügen', 'hbaes-reisekostenabrechnung' ),
				leer: __( 'Keine Fahrten erfasst.', 'hbaes-reisekostenabrechnung' ),
				offen: 'fahrtkosten' === route.typ ? route.pos || 'neu' : null,
				reise: r,
				zeilen: r.fahrtkosten,
				kontext,
				melden,
				neuLaden,
				spalten: [
					{ k: 'datum', t: __( 'Datum', 'hbaes-reisekostenabrechnung' ), w: ( p ) => p.datum_text },
					{ k: 'vm', t: __( 'Verkehrsmittel', 'hbaes-reisekostenabrechnung' ), w: ( p ) => vm[ p.verkehrsmittel ] || p.verkehrsmittel_text },
					{ k: 'strecke', t: __( 'Strecke', 'hbaes-reisekostenabrechnung' ), w: ( p ) => p.strecke },
					{ k: 'km', t: __( 'km', 'hbaes-reisekostenabrechnung' ), num: true, w: ( p ) => ( null === p.kilometer ? '–' : zahl( p.kilometer, 1 ) ) },
					{ k: 'satz', t: __( 'Satz', 'hbaes-reisekostenabrechnung' ), num: true, w: ( p ) => ( null === p.km_satz ? '–' : zahl( p.km_satz, 2 ) + ' €/km' ) },
					{ k: 'betrag', t: __( 'Betrag', 'hbaes-reisekostenabrechnung' ), num: true, w: ( p ) => geld( p.betrag ) },
					{ k: 'beleg', t: __( 'Beleg', 'hbaes-reisekostenabrechnung' ), w: belegZelle },
				],
			} ),
			r.verpflegung ? el( VerpflegungsKarte, { reise: r, melden, neuLaden } ) : null,
			r.uebernachtungen
				? el( PositionsKarte, {
						typ: 'uebernachtungen',
						titel: __( 'Übernachtungen', 'hbaes-reisekostenabrechnung' ),
						neuText: __( 'Übernachtung hinzufügen', 'hbaes-reisekostenabrechnung' ),
						leer: __( 'Keine Übernachtungen erfasst.', 'hbaes-reisekostenabrechnung' ),
						offen: 'uebernachtungen' === route.typ ? route.pos || 'neu' : null,
						reise: Object.assign( {}, r, { bearbeitbar: r.bearbeitbar && r.formular.uebernachtungen_abrechnen } ),
						zeilen: r.uebernachtungen,
						kontext,
						melden,
						neuLaden,
						spalten: [
							{ k: 'datum', t: __( 'Anreise', 'hbaes-reisekostenabrechnung' ), w: ( p ) => p.datum_text },
							{ k: 'naechte', t: __( 'Nächte', 'hbaes-reisekostenabrechnung' ), num: true, w: ( p ) => p.naechte },
							{ k: 'unterkunft', t: __( 'Unterkunft', 'hbaes-reisekostenabrechnung' ), w: ( p ) => p.unterkunft + ( p.fruehstueck_inklusive ? ' (' + __( 'mit Frühstück', 'hbaes-reisekostenabrechnung' ) + ')' : '' ) },
							{ k: 'betrag', t: __( 'Betrag', 'hbaes-reisekostenabrechnung' ), num: true, w: ( p ) => geld( p.betrag ) },
							{ k: 'beleg', t: __( 'Beleg', 'hbaes-reisekostenabrechnung' ), w: belegZelle },
						],
				  } )
				: null,
			el( PositionsKarte, {
				typ: 'spesen',
				titel: __( 'Spesen', 'hbaes-reisekostenabrechnung' ),
				neuText: __( 'Spese hinzufügen', 'hbaes-reisekostenabrechnung' ),
				leer: __( 'Keine Spesen erfasst.', 'hbaes-reisekostenabrechnung' ),
				offen: 'spesen' === route.typ ? route.pos || 'neu' : null,
				reise: r,
				zeilen: r.spesen,
				kontext,
				melden,
				neuLaden,
				spalten: [
					{ k: 'datum', t: __( 'Datum', 'hbaes-reisekostenabrechnung' ), w: ( p ) => p.datum_text },
					{ k: 'art', t: __( 'Spesenart', 'hbaes-reisekostenabrechnung' ), w: ( p ) => p.text },
					{ k: 'betrag', t: __( 'Betrag', 'hbaes-reisekostenabrechnung' ), num: true, w: ( p ) => geld( p.betrag ) },
					{ k: 'beleg', t: __( 'Beleg', 'hbaes-reisekostenabrechnung' ), w: belegZelle },
				],
			} ),
			el( BelegKarte, { reise: r, melden, neuLaden } )
		);
	}

	/* ------------------------------------------------------------------ App */

	function App() {
		const [ route, setRoute ] = useState( routeAusUrl );
		const [ meldung, setMeldung ] = useState( null );
		const behalten = useRef( false );
		const [ k ] = useDaten( NS + '/kontext' );

		useEffect( () => {
			const wechsel = () => {
				setRoute( routeAusUrl() );
				// Meldung einer Aktion, die selbst die Ansicht wechselt (z. B. „Reise angelegt“), bleibt einmal stehen.
				if ( behalten.current ) {
					behalten.current = false;
				} else {
					setMeldung( null );
				}
			};
			window.addEventListener( 'popstate', wechsel );
			window.addEventListener( 'hbaes-rk-route', wechsel );
			return () => {
				window.removeEventListener( 'popstate', wechsel );
				window.removeEventListener( 'hbaes-rk-route', wechsel );
			};
		}, [] );

		useEffect( () => {
			menueMarkieren( route );
		}, [ route ] );

		const melden = useCallback( ( typ, text, ueberWechsel ) => {
			behalten.current = !! ueberWechsel;
			setMeldung( { typ, text, nr: Date.now() } );
		}, [] );

		if ( k.fehler ) {
			return el( Fehler, { fehler: k.fehler } );
		}
		if ( ! k.daten ) {
			return el( Laden );
		}
		const kontext = k.daten;
		const kostenartNamen = {
			fahrtkosten: __( 'Fahrtkosten', 'hbaes-reisekostenabrechnung' ),
			verpflegung: __( 'Verpflegung', 'hbaes-reisekostenabrechnung' ),
			uebernachtungen: __( 'Übernachtungen', 'hbaes-reisekostenabrechnung' ),
			spesen: __( 'Spesen', 'hbaes-reisekostenabrechnung' ),
		};
		const p = { route, kontext, melden, kostenartNamen };
		let inhalt;
		switch ( route.ansicht ) {
			case 'detail':
				inhalt = el( Detail, Object.assign( { key: 'd' + route.reise }, p ) );
				break;
			case 'neu':
			case 'bearbeiten':
				inhalt = el( ReiseFormular, Object.assign( { key: route.ansicht + route.reise }, p ) );
				break;
			case 'meine':
				inhalt = el( MeineReisen, p );
				break;
			case 'genehmigen':
			case 'erstatten':
				inhalt = el( Arbeitsliste, Object.assign( { key: route.ansicht, ansicht: route.ansicht }, p ) );
				break;
			case 'uebersicht':
			case 'archiv':
				inhalt = el( Suchliste, Object.assign( { key: route.ansicht, ansicht: route.ansicht }, p ) );
				break;
			default:
				inhalt = el( Dashboard, p );
		}

		const klassisch = new URL( window.location.href );
		klassisch.searchParams.set( 'hbaes_rk_ansicht', 'klassisch' );
		klassisch.searchParams.set( '_wpnonce', konfig.ansichtNonce );

		return el(
			Fragment,
			null,
			el(
				'div',
				{ className: 'hbaes-rk-app-meldung', 'aria-live': 'polite' },
				meldung
					? el(
							'div',
							{ key: meldung.nr, className: 'notice inline notice-' + meldung.typ + ' is-dismissible' },
							el( 'p', null, meldung.text ),
							el( 'button', { type: 'button', className: 'notice-dismiss', onClick: () => setMeldung( null ) }, el( 'span', { className: 'screen-reader-text' }, __( 'Hinweis ausblenden', 'hbaes-reisekostenabrechnung' ) ) )
					  )
					: null
			),
			inhalt,
			el( 'p', { className: 'hbaes-rk-app-fuss' }, el( 'a', { href: klassisch.toString() }, __( 'Klassische Ansicht', 'hbaes-reisekostenabrechnung' ) ) )
		);
	}

	/**
	 * Menüpunkte des Arbeitsbereichs ohne Neuladen öffnen.
	 */
	function menueAbfangen() {
		const menue = document.getElementById( 'toplevel_page_' + konfig.seiten.dashboard );
		if ( ! menue ) {
			return;
		}
		const slugs = Object.values( konfig.seiten );
		menue.addEventListener( 'click', ( e ) => {
			const a = e.target.closest( 'a' );
			if ( ! a || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey ) {
				return;
			}
			const ziel = new URL( a.href, window.location.href );
			if ( ! ziel.pathname.endsWith( '/admin.php' ) || ! slugs.includes( ziel.searchParams.get( 'page' ) ) ) {
				return;
			}
			e.preventDefault();
			gehe( ziel.toString() );
		} );
	}

	function starten() {
		const wurzel = document.getElementById( 'hbaes-rk-app' );
		if ( ! wurzel ) {
			return;
		}
		if ( wp.element.createRoot ) {
			wp.element.createRoot( wurzel ).render( el( App ) );
		} else {
			wp.element.render( el( App ), wurzel );
		}
		menueAbfangen();
	}

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', starten );
	} else {
		starten();
	}
} )( window.wp, window.hbaesRkApp );
