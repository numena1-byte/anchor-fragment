/* Citation check box for the classic editor: after a pause in typing or pasting, sends the draft to the server and lists
   citations that look wrong. It never changes the text. Needs afDraft = { rest, nonce }. */
( function () {
	'use strict';
	var cfg = window.afDraft;
	var body = document.getElementById( 'af-draft-check-body' );
	if ( ! cfg || ! body ) { return; }

	var DELAY = 2500, timer = null, last = '', seq = 0;

	function getContent() {
		var ed = window.tinymce && window.tinymce.get && window.tinymce.get( 'content' );
		if ( ed && ! ed.isHidden() ) { return ed.getContent(); }
		var ta = document.getElementById( 'content' );
		return ta ? ta.value : '';
	}
	function getTags() {
		var ta = document.getElementById( 'tax-input-post_tag' );
		return ta ? ta.value.split( ',' ) : [];
	}
	function getTitle() {
		var t = document.getElementById( 'title' );
		return t ? t.value : '';
	}

	function show( nodes ) {
		while ( body.firstChild ) { body.removeChild( body.firstChild ); }
		nodes.forEach( function ( n ) { body.appendChild( n ); } );
	}
	function p( text, style ) {
		var n = document.createElement( 'p' );
		n.textContent = text;
		if ( style ) { n.style.cssText = style; }
		return n;
	}

	function render( r ) {
		var nodes = [];
		if ( ! r.checked && r.note ) {
			// Nothing was checked, and the note says why (the draft is too long): do not claim there are no quotations.
		} else if ( ! r.checked ) {
			nodes.push( p( 'No quotations found in this draft yet.' ) );
		} else if ( ! r.flags.length ) {
			nodes.push( p( 'Checked ' + r.checked + ' quotation' + ( 1 === r.checked ? '' : 's' ) + ': no citation problems found.' ) );
		} else {
			nodes.push( p( r.flags.length + ' citation' + ( 1 === r.flags.length ? '' : 's' ) + ' to look at (of ' + r.checked + ' quotation' + ( 1 === r.checked ? '' : 's' ) + '):', 'font-weight:600' ) );
			var ul = document.createElement( 'ul' );
			ul.style.cssText = 'margin:0 0 .5em 1.2em;list-style:disc';
			r.flags.forEach( function ( f ) {
				var li = document.createElement( 'li' );
				li.style.marginBottom = '.7em';
				var h = document.createElement( 'strong' );
				h.textContent = f.anchor;
				li.appendChild( h );
				li.appendChild( document.createTextNode( ' \u2014 ' + f.label ) );
				li.appendChild( document.createElement( 'br' ) );
				var q = document.createElement( 'em' );
				q.textContent = '\u201C' + f.quote + '\u2026\u201D';
				li.appendChild( q );
				if ( f.ask ) {
					var ask = document.createElement( 'div' );
					ask.style.cssText = 'margin-top:.3em';
					ask.appendChild( document.createTextNode( f.ask + ' ' ) );
					[ [ 'yes', 'Yes' ], [ 'no', 'No' ] ].forEach( function ( b ) {
						var btn = document.createElement( 'button' );
						btn.type = 'button';
						btn.className = 'button button-small';
						btn.style.marginRight = '.3em';
						btn.textContent = b[ 1 ];
						btn.title = 'yes' === b[ 0 ] ? 'The cite is right and the meaning matches: stop flagging it, and count it in the citation graph.' : 'Not a translation or paraphrase: stop flagging it, and leave this cite out of the citation graph.';
						btn.addEventListener( 'click', function () { answer( f, b[ 0 ], li ); } );
						ask.appendChild( btn );
					} );
					li.appendChild( ask );
				}
				var more = [];
				if ( f.found && f.found.length ) { more.push( 'Those words are in ' + f.found.join( '; ' ) + '.' ); }
				if ( f.detail ) { more.push( f.detail ); }
				more.forEach( function ( t ) {
					var w = document.createElement( 'div' );
					w.style.cssText = 'color:#646970;margin-top:.2em';
					w.textContent = t;
					li.appendChild( w );
				} );
				ul.appendChild( li );
			} );
			nodes.push( ul );
		}
		if ( r.note ) { nodes.push( p( r.note, 'color:#646970' ) ); }
		show( nodes );
	}

	function postId() {
		var n = document.getElementById( 'post_ID' );
		return n ? parseInt( n.value, 10 ) || 0 : 0;
	}

	function answer( f, ans, li ) {
		li.style.opacity = '.5';
		fetch( cfg.answer, {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'X-WP-Nonce': cfg.nonce, 'Content-Type': 'application/json' },
			body: JSON.stringify( { post_id: postId(), hash: f.hash, doc: f.doc, loc: f.loc, answer: ans } )
		} )
			.then( function ( r ) { return r.json().then( function ( j ) { return { ok: r.ok, body: j }; } ); } )
			.then( function ( res ) {
				if ( ! res.ok ) { li.style.opacity = ''; show( [ p( 'Could not save that answer: ' + ( res.body.message || 'request failed' ), 'color:#b32d2e' ) ] ); return; }
				last = '';
				run();
			} )
			.catch( function ( err ) { li.style.opacity = ''; show( [ p( 'Could not save that answer (' + err + ').', 'color:#b32d2e' ) ] ); } );
	}

	function run() {
		var content = getContent(), tags = getTags(), title = getTitle();
		var sig = content + '\u0001' + tags.join( ',' ) + '\u0001' + title;
		if ( sig === last ) { return; }
		last = sig;
		var mine = ++seq;
		show( [ p( 'Checking…', 'color:#646970' ) ] );
		fetch( cfg.rest, {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'X-WP-Nonce': cfg.nonce, 'Content-Type': 'application/json' },
			body: JSON.stringify( { content: content, tags: tags, title: title, post_id: postId() } )
		} )
			.then( function ( r ) { return r.json().then( function ( j ) { return { ok: r.ok, body: j }; } ); } )
			.then( function ( res ) {
				if ( mine !== seq ) { return; } // a newer check is under way
				if ( ! res.ok ) { show( [ p( 'The check could not run: ' + ( res.body.message || 'request failed' ), 'color:#b32d2e' ) ] ); last = ''; return; }
				render( res.body );
			} )
			.catch( function ( err ) { if ( mine === seq ) { show( [ p( 'The check could not run (' + err + ').', 'color:#b32d2e' ) ] ); last = ''; } } );
	}

	function soon() {
		clearTimeout( timer );
		timer = setTimeout( run, DELAY );
	}

	function hook( ed ) {
		if ( ! ed || 'content' !== ed.id || ed.afHooked ) { return; }
		ed.afHooked = true;
		ed.on( 'input keyup change paste cut SetContent', soon );
	}

	var ta = document.getElementById( 'content' );
	if ( ta ) { ta.addEventListener( 'input', soon ); }
	// The visual editor may be created before or after this script runs, so look for it until it is found.
	var tries = 0, finder = setInterval( function () {
		var ed = window.tinymce && window.tinymce.get && window.tinymce.get( 'content' );
		if ( ed ) { hook( ed ); }
		if ( ( ed && ed.afHooked ) || ++tries > 120 ) { clearInterval( finder ); }
	}, 500 );
	setTimeout( run, 1200 ); // check what is already there when the editor opens
}() );
