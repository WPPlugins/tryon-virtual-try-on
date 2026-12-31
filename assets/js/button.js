/**
 * TryOn Virtual: opens try-on when the shopper clicks the button.
 *
 * TryOn's script defines window.openTryOn once it has loaded the product. A click before that waits
 * for it (up to 15 seconds) with the button marked busy, so an early click is never lost.
 */
( function () {
	'use strict';

	var WAIT_MS = 15000;
	var STEP_MS = 100;

	function open( button ) {
		// Product level: variations are not sent to TryOn separately, the product's images are used.
		window.openTryOn();
		button.removeAttribute( 'aria-busy' );
	}

	function whenReady( button ) {
		if ( typeof window.openTryOn === 'function' ) {
			open( button );
			return;
		}
		button.setAttribute( 'aria-busy', 'true' );
		var waited = 0;
		var timer = window.setInterval( function () {
			waited += STEP_MS;
			if ( typeof window.openTryOn === 'function' ) {
				window.clearInterval( timer );
				open( button );
			} else if ( waited >= WAIT_MS ) {
				window.clearInterval( timer );
				button.removeAttribute( 'aria-busy' );
			}
		}, STEP_MS );
	}

	document.addEventListener( 'click', function ( event ) {
		var target = event.target;
		var button = target && target.closest ? target.closest( '[data-tryon-virtual-product]' ) : null;
		if ( ! button ) {
			return;
		}
		event.preventDefault();
		if ( button.getAttribute( 'aria-busy' ) === 'true' ) {
			return;
		}
		whenReady( button );
	} );
}() );
