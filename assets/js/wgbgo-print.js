( function () {
	'use strict';

	var labels = window.wgbgoPrint || {};

	function renderCode( el, index ) {
		if ( typeof qrcode !== 'function' ) {
			return;
		}
		var data = el.getAttribute( 'data-wgbgo-qr' ) || '';
		if ( ! data ) {
			return;
		}
		var alt = el.getAttribute( 'data-wgbgo-qr-alt' ) || '';
		try {
			var qr = qrcode( 0, 'M' );
			qr.addData( data );
			qr.make();
			el.innerHTML = qr.createSvgTag( 4, 8, {
				text: alt,
				id: 'wgbgo-qr-desc-' + index
			} );
		} catch ( err ) {
			el.textContent = data;
		}
	}

	document.querySelectorAll( '.wgbgo-qr' ).forEach( function ( el, index ) {
		renderCode( el, index );
	} );

	var printButton = document.getElementById( 'wgbgo-print' );
	if ( printButton ) {
		printButton.addEventListener( 'click', function () {
			window.print();
		} );
	}

	document.querySelectorAll( '.wgbgo-copy' ).forEach( function ( button ) {
		button.addEventListener( 'click', function () {
			var url = button.getAttribute( 'data-url' ) || '';
			if ( ! url || ! navigator.clipboard ) {
				return;
			}
			navigator.clipboard.writeText( url ).then( function () {
				button.textContent = labels.copied || 'Copied!';
				window.setTimeout( function () {
					button.textContent = labels.copy || 'Copy link';
				}, 2000 );
			} );
		} );
	} );
}() );
