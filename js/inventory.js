/**
 * Inventory sheet editor: add, move and remove items, and fill in the
 * description when an equipment ID is picked.
 */
( function () {
	'use strict';

	var form = document.getElementById( 'taas-inventory-form' );
	if ( ! form ) {
		return;
	}
	var body = form.querySelector( 'tbody' );
	var template = document.getElementById( 'taas-inventory-row' );
	var names = {};
	var changed = false;

	Array.prototype.forEach.call( document.getElementById( 'taas-equipment-ids' ).options, function ( option ) {
		names[ option.value ] = option.textContent;
	} );

	function add( before ) {
		var row = document.importNode( template.content, true ).querySelector( 'tr' );
		body.insertBefore( row, before || null );
		row.querySelector( 'input' ).focus();
		changed = true;
	}

	document.getElementById( 'taas-inventory-add' ).addEventListener( 'click', function () {
		add();
	} );

	body.addEventListener( 'click', function ( event ) {
		var button = event.target.closest( 'button[data-do]' );
		if ( ! button ) {
			return;
		}
		var row = button.closest( 'tr' );
		var action = button.getAttribute( 'data-do' );
		if ( 'remove' === action ) {
			row.remove();
		} else if ( 'up' === action && row.previousElementSibling ) {
			body.insertBefore( row, row.previousElementSibling );
			button.focus();
		} else if ( 'down' === action && row.nextElementSibling ) {
			body.insertBefore( row.nextElementSibling, row );
			button.focus();
		}
		changed = true;
	} );

	body.addEventListener( 'change', function ( event ) {
		changed = true;
		if ( 'items[id][]' !== event.target.name ) {
			return;
		}
		var id = event.target.value.trim().toUpperCase();
		event.target.value = id;
		if ( Object.prototype.hasOwnProperty.call( names, id ) ) {
			event.target.closest( 'tr' ).querySelector( '[name="items[description][]"]' ).value = names[ id ];
		}
	} );

	// Enter adds a line below instead of saving.
	body.addEventListener( 'keydown', function ( event ) {
		if ( 'Enter' === event.key && 'INPUT' === event.target.tagName ) {
			event.preventDefault();
			add( event.target.closest( 'tr' ).nextElementSibling );
		}
	} );

	form.addEventListener( 'submit', function () {
		changed = false;
	} );
	window.addEventListener( 'beforeunload', function ( event ) {
		if ( changed ) {
			event.preventDefault();
			event.returnValue = '';
		}
	} );
}() );
