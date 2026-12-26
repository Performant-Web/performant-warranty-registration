/**
 * The "Copy diagnostics" button. Without JavaScript the text can still be selected in its box.
 */
( function () {
	'use strict';

	const button = document.getElementById( 'perfwarranty-copy' );
	if ( ! button || ! navigator.clipboard ) {
		return;
	}
	button.addEventListener( 'click', function () {
		const box = document.getElementById(
			button.getAttribute( 'data-target' )
		);
		navigator.clipboard.writeText( box.value ).then( function () {
			if ( window.wp && window.wp.a11y ) {
				window.wp.a11y.speak( window.perfwarrantyAdmin.copied );
			}
		} );
	} );
} )();
