/**
 * Editor der Blöcke „Reisekosten: Erfassung“, „Meine Reisen“, „Genehmigung“, „Abrechnung“, „Übersicht“, „Archiv“ und
 * „Dashboard“.
 *
 * Alle Blöcke sind dynamisch (Ausgabe in PHP, Frontend\Bloecke). Im Editor erscheint nur ein Platzhalter, weil der Inhalt
 * vom angemeldeten Benutzer abhängt. Ohne Build-Schritt geschrieben (wp.element.createElement statt JSX).
 */
( function ( blocks, element, blockEditor, components, i18n ) {
	'use strict';

	var el = element.createElement;
	var __ = i18n.__;

	var texte = {
		'hbaes-reisekosten/erfassung': __( 'Zeigt angemeldeten Benutzern mit dem Recht „Reisekosten erfassen“ das Formular „Neue Reise“. Danach werden Fahrten, Übernachtungen, Spesen, Mahlzeiten und Belege direkt auf dieser Seite erfasst und die Reise eingereicht.', 'hbaes-reisekostenabrechnung' ),
		'hbaes-reisekosten/meine-reisen': __( 'Zeigt angemeldeten Benutzern mit dem Recht „Reisekosten erfassen“ ihre eigenen Reisen mit Status und Summe. Ein Klick öffnet die Detailansicht auf dieser Seite.', 'hbaes-reisekostenabrechnung' ),
		'hbaes-reisekosten/genehmigung': __( 'Zeigt angemeldeten Benutzern mit dem Recht „Reisen genehmigen“ die eingereichten Reisen anderer (Reiter Offen/Erledigt). Ein Klick öffnet die Detailansicht mit Genehmigen und Ablehnen auf dieser Seite.', 'hbaes-reisekostenabrechnung' ),
		'hbaes-reisekosten/abrechnung': __( 'Zeigt angemeldeten Benutzern mit dem Recht „Reisen erstatten“ die genehmigten Reisen anderer (Reiter Offen/Erstattet). Ein Klick öffnet die Detailansicht, dort wird die Reise mit Zahlungsweg als erstattet markiert.', 'hbaes-reisekostenabrechnung' ),
		'hbaes-reisekosten/uebersicht': __( 'Zeigt angemeldeten Benutzern mit dem Recht „Reisen genehmigen“, „Reisen erstatten“ oder „Reisekosten verwalten“ alle Reisen, die sie einsehen dürfen (ohne archivierte), mit Filtern, Gesamtsumme und CSV-Export. Ein Klick öffnet die Detailansicht auf dieser Seite.', 'hbaes-reisekostenabrechnung' ),
		'hbaes-reisekosten/archiv': __( 'Zeigt angemeldeten Benutzern mit dem Recht „Reisen genehmigen“, „Reisen erstatten“ oder „Reisekosten verwalten“ das Archiv: Jahresabschluss (Abrechnung und Reisekosten-Admin), archivierte Jahre (Wieder öffnen nur Reisekosten-Admin) und archivierte Reisen mit Filtern, CSV-Export und Detailansicht.', 'hbaes-reisekostenabrechnung' ),
		'hbaes-reisekosten/dashboard': __( 'Zeigt angemeldeten Benutzern mit dem Recht „Reisekosten erfassen“ die Kennzahlen des Mandanten: eigene offene Reisen, Arbeitslisten (je nach Recht), Erstattungen je Monat und Kostenart und die letzten Statuswechsel. Nur Anzeige, ohne Links auf andere Seiten.', 'hbaes-reisekostenabrechnung' ),
	};

	// Mandanten aus PHP (Frontend\Bloecke), 0 = aktiver Mandant des Besuchers.
	var mandanten = window.hbaesRkMandanten || [];
	var optionen = [ { value: 0, label: __( 'Aktiver Mandant des Benutzers', 'hbaes-reisekostenabrechnung' ) } ].concat(
		mandanten.map( function ( m ) {
			return { value: m.id, label: m.name };
		} )
	);

	Object.keys( texte ).forEach( function ( name ) {
		blocks.registerBlockType( name, {
			edit: function ( props ) {
				var typ = blocks.getBlockType( name );
				var auswahl = el( components.SelectControl, {
					label: __( 'Mandant', 'hbaes-reisekostenabrechnung' ),
					value: props.attributes.mandant || 0,
					options: optionen,
					onChange: function ( wert ) {
						props.setAttributes( { mandant: parseInt( wert, 10 ) || 0 } );
					},
				} );
				return el(
					element.Fragment,
					null,
					el( blockEditor.InspectorControls, null, el( components.PanelBody, { title: __( 'Einstellungen', 'hbaes-reisekostenabrechnung' ) }, auswahl ) ),
					el(
						'div',
						blockEditor.useBlockProps(),
						el(
							components.Placeholder,
							{
								icon: typ ? typ.icon.src : 'clipboard',
								label: typ ? typ.title : name,
								instructions: texte[ name ] + ' ' + __( 'Besucher ohne Anmeldung sehen einen Anmelde-Link, Benutzer ohne Recht im gewählten Mandanten einen Hinweis.', 'hbaes-reisekostenabrechnung' ),
							},
							mandanten.length > 1 ? auswahl : null
						)
					)
				);
			},
			save: function () {
				return null;
			},
		} );
	} );
} )( window.wp.blocks, window.wp.element, window.wp.blockEditor, window.wp.components, window.wp.i18n );
