( function () {
	'use strict';

	var cfg = window.wgbgoCard || {};
	var grid = document.querySelector( '.wgbgo-grid' );
	var status = document.querySelector( '.wgbgo-status' );
	if ( ! grid || ! cfg.ajaxUrl ) {
		return;
	}

	grid.addEventListener( 'click', function ( event ) {
		var button = event.target.closest( '.wgbgo-square' );
		if ( ! button || ! grid.contains( button ) ) {
			return;
		}
		var body = new window.URLSearchParams();
		body.set( 'action', 'wgbgo_toggle_square' );
		body.set( 'nonce', cfg.nonce || '' );
		body.set( 'party', cfg.party || '' );
		body.set( 'token', cfg.token || '' );
		body.set( 'exp', String( cfg.exp || '' ) );
		body.set( 'index', button.getAttribute( 'data-index' ) || '' );
		button.disabled = true;
		window.fetch( cfg.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			headers: {
				'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8'
			},
			body: body.toString()
		} ).then( function ( response ) {
			return response.json();
		} ).then( function ( payload ) {
			button.disabled = false;
			if ( ! payload || ! payload.success || ! payload.data ) {
				if ( status ) {
					status.textContent = cfg.error || '';
				}
				return;
			}
			var marked = !! payload.data.marked;
			button.classList.toggle( 'is-marked', marked );
			button.setAttribute( 'aria-pressed', marked ? 'true' : 'false' );
			if ( status ) {
				status.textContent = '';
			}
		} ).catch( function () {
			button.disabled = false;
			if ( status ) {
				status.textContent = cfg.error || '';
			}
		} );
	} );
}() );
