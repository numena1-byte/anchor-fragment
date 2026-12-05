/* afFetch( cfg, url, options ): fetch for the plugin's own REST calls. It sends the page's security token (cfg.nonce). If
   WordPress answers that the token has expired ("Cookie check failed", rest_cookie_invalid_nonce), as it does for an editor
   tab left open overnight, it asks WordPress for a fresh token, stores it in cfg.nonce and sends the request again once.
   If that fails too, the login itself has expired, and the answer says so in plain words. */
( function () {
	'use strict';

	function freshNonce() {
		var url = ( window.ajaxurl || '/wp-admin/admin-ajax.php' ) + '?action=rest-nonce';
		return fetch( url, { credentials: 'same-origin' } )
			.then( function ( r ) { return r.ok ? r.text() : ''; } )
			.then( function ( t ) { t = String( t ).trim(); return /^[a-f0-9]{6,20}$/i.test( t ) ? t : ''; } )
			.catch( function () { return ''; } );
	}

	function expired() {
		return new Response( JSON.stringify( { code: 'af_login_expired', message: 'Your login has expired. Log in again in another tab, then try again.' } ), { status: 403, headers: { 'Content-Type': 'application/json' } } );
	}

	function isStale( r ) {
		if ( 403 !== r.status ) { return Promise.resolve( false ); }
		return r.clone().json().then( function ( j ) { return !! j && 'rest_cookie_invalid_nonce' === j.code; } ).catch( function () { return false; } );
	}

	function send( cfg, url, opts ) {
		var o = Object.assign( {}, opts, { credentials: 'same-origin' } );
		o.headers = Object.assign( {}, opts && opts.headers, { 'X-WP-Nonce': cfg.nonce } );
		return fetch( url, o );
	}

	window.afFetch = function ( cfg, url, opts ) {
		opts = opts || {};
		return send( cfg, url, opts ).then( function ( r ) {
			return isStale( r ).then( function ( stale ) {
				if ( ! stale ) { return r; }
				return freshNonce().then( function ( n ) {
					if ( ! n ) { return expired(); }
					cfg.nonce = n;
					return send( cfg, url, opts ).then( function ( r2 ) {
						return isStale( r2 ).then( function ( again ) { return again ? expired() : r2; } );
					} );
				} );
			} );
		} );
	};
}() );
