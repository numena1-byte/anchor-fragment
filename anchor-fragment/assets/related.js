( function () {
	'use strict';
	document.querySelectorAll( '.afrel' ).forEach( function ( box ) {
		var panels = box.querySelectorAll( '.afrel-panel' ), tabs = box.querySelectorAll( '.afrel-tab' );
		function arrows( p ) {
			var t = p.querySelector( '.afrel-track' ), prev = p.querySelector( '.afrel-prev' ), next = p.querySelector( '.afrel-next' );
			prev.disabled = t.scrollLeft < 4;
			next.disabled = t.scrollLeft + t.clientWidth >= t.scrollWidth - 4;
		}
		panels.forEach( function ( p ) {
			var t = p.querySelector( '.afrel-track' );
			p.querySelector( '.afrel-prev' ).addEventListener( 'click', function () { t.scrollBy( { left: -t.clientWidth * 0.8, behavior: 'smooth' } ); } );
			p.querySelector( '.afrel-next' ).addEventListener( 'click', function () { t.scrollBy( { left: t.clientWidth * 0.8, behavior: 'smooth' } ); } );
			t.addEventListener( 'scroll', function () { arrows( p ); }, { passive: true } );
			arrows( p );
		} );
		tabs.forEach( function ( tab ) {
			tab.addEventListener( 'click', function () {
				tabs.forEach( function ( x ) { x.setAttribute( 'aria-selected', x === tab ? 'true' : 'false' ); } );
				panels.forEach( function ( p ) { p.hidden = p.getAttribute( 'data-scope' ) !== tab.getAttribute( 'data-scope' ); if ( ! p.hidden ) { arrows( p ); } } );
			} );
		} );
	} );
}() );
