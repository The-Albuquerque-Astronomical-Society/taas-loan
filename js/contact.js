/**
 * Package Status page: open, print and close a borrower's contact information, and
 * check before sending a return request.
 */
( function () {
	'use strict';

	document.addEventListener( 'click', function ( event ) {
		var target = event.target;
		var button = target.closest( '[data-taas-contact], [data-taas-print], [data-taas-close]' );
		var ask = target.closest( '[data-taas-confirm]' );
		var dialog;

		if ( ask ) {
			if ( ! window.confirm( ask.getAttribute( 'data-taas-confirm' ) ) ) {
				event.preventDefault();
			}
			return;
		}
		if ( ! button ) {
			// A click outside the box is on the dialog itself.
			if ( target.matches( 'dialog.taas-contact' ) ) {
				dialog = target.getBoundingClientRect();
				if ( event.clientX < dialog.left || event.clientX > dialog.right || event.clientY < dialog.top || event.clientY > dialog.bottom ) {
					target.close();
				}
			}
			return;
		}
		if ( button.hasAttribute( 'data-taas-contact' ) ) {
			dialog = document.getElementById( 'taas-contact-' + button.getAttribute( 'data-taas-contact' ) );
			// Directly in the page, so printing can hide everything else.
			document.body.appendChild( dialog );
			dialog.addEventListener( 'close', function () {
				document.body.classList.remove( 'taas-contact-open' );
			}, { once: true } );
			document.body.classList.add( 'taas-contact-open' );
			dialog.showModal();
		} else if ( button.hasAttribute( 'data-taas-print' ) ) {
			window.print();
		} else {
			button.closest( 'dialog' ).close();
		}
	} );
}() );
