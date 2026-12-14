/*! NK Outbound Tracker admin | GPL-2.0-or-later */
( function () {
	'use strict';
	document.addEventListener( 'click', function ( e ) {
		var t = e.target && e.target.closest ? e.target.closest( '[data-nkot-print]' ) : null;
		if ( t ) { e.preventDefault(); window.print(); }
	} );
	document.addEventListener( 'focusin', function ( e ) {
		if ( e.target && e.target.hasAttribute && e.target.hasAttribute( 'data-nkot-select' ) ) { e.target.select(); }
	} );
	document.addEventListener( 'submit', function ( e ) {
		var msg = e.target && e.target.getAttribute ? e.target.getAttribute( 'data-nkot-confirm' ) : null;
		if ( msg && ! window.confirm( msg ) ) { e.preventDefault(); }
	} );
}() );
