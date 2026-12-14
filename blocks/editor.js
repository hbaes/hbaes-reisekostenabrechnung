/**
 * Editor der Blöcke „Reisekosten: Erfassung“ und „Reisekosten: Meine Reisen“.
 *
 * Beide Blöcke sind dynamisch (Ausgabe in PHP, Frontend\Bloecke). Im Editor erscheint nur ein Platzhalter, weil der Inhalt
 * vom angemeldeten Benutzer abhängt. Ohne Build-Schritt geschrieben (wp.element.createElement statt JSX).
 */
( function ( blocks, element, blockEditor, components, i18n ) {
	'use strict';

	var el = element.createElement;
	var __ = i18n.__;

	var texte = {
		'hbaes-reisekosten/erfassung': __( 'Zeigt angemeldeten Benutzern mit dem Recht „Reisekosten erfassen“ das Formular „Neue Reise“. Danach werden Fahrten, Übernachtungen, Spesen, Mahlzeiten und Belege direkt auf dieser Seite erfasst und die Reise eingereicht.', 'hbaes-reisekostenabrechnung' ),
		'hbaes-reisekosten/meine-reisen': __( 'Zeigt angemeldeten Benutzern mit dem Recht „Reisekosten erfassen“ ihre eigenen Reisen mit Status und Summe. Ein Klick öffnet die Detailansicht auf dieser Seite.', 'hbaes-reisekostenabrechnung' ),
	};

	Object.keys( texte ).forEach( function ( name ) {
		blocks.registerBlockType( name, {
			edit: function () {
				var typ = blocks.getBlockType( name );
				return el(
					'div',
					blockEditor.useBlockProps(),
					el( components.Placeholder, {
						icon: typ ? typ.icon.src : 'clipboard',
						label: typ ? typ.title : name,
						instructions: texte[ name ] + ' ' + __( 'Besucher ohne Anmeldung sehen einen Anmelde-Link, Benutzer ohne Recht einen Hinweis.', 'hbaes-reisekostenabrechnung' ),
					} )
				);
			},
			save: function () {
				return null;
			},
		} );
	} );
} )( window.wp.blocks, window.wp.element, window.wp.blockEditor, window.wp.components, window.wp.i18n );
