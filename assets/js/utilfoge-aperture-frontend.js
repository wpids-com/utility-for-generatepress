( function () {
	'use strict';

	function openDialog( dialog ) {
		if ( ! dialog || dialog.open ) {
			return;
		}
		if ( typeof dialog.showModal === 'function' ) {
			dialog.showModal();
		} else {
			dialog.setAttribute( 'open', '' );
		}
	}

	function closeDialog( dialog ) {
		if ( ! dialog ) {
			return;
		}
		if ( typeof dialog.close === 'function' && dialog.open ) {
			dialog.close();
		} else {
			dialog.removeAttribute( 'open' );
		}
	}

	document.querySelectorAll( '[data-uf-aperture]' ).forEach( function ( dialog ) {
		var id = dialog.getAttribute( 'data-uf-aperture' );
		var trigger = dialog.getAttribute( 'data-uf-trigger' ) || 'click';
		var selector = dialog.getAttribute( 'data-uf-selector' ) || '';
		var delay = parseInt( dialog.getAttribute( 'data-uf-delay' ) || '0', 10 );
		var backdrop = dialog.getAttribute( 'data-uf-backdrop' ) === '1';

		dialog.querySelectorAll( '[data-uf-aperture-close]' ).forEach( function ( btn ) {
			btn.addEventListener( 'click', function () { closeDialog( dialog ); } );
		} );

		if ( backdrop ) {
			dialog.addEventListener( 'click', function ( e ) {
				if ( e.target === dialog ) {
					closeDialog( dialog );
				}
			} );
		}

		var targets = '[data-aperture="' + id + '"]' + ( selector ? ', ' + selector : '' );
		document.querySelectorAll( targets ).forEach( function ( el ) {
			el.addEventListener( 'click', function ( e ) {
				e.preventDefault();
				openDialog( dialog );
			} );
		} );

		if ( trigger === 'load' ) {
			setTimeout( function () { openDialog( dialog ); }, Math.max( 0, delay ) );
		} else if ( trigger === 'exit' ) {
			var fired = false;
			document.addEventListener( 'mouseout', function ( e ) {
				if ( fired || e.clientY > 10 ) {
					return;
				}
				fired = true;
				openDialog( dialog );
			} );
		}
	} );
} )();
