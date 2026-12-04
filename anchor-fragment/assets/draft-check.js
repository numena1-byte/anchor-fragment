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

	/* Marking flagged text in the editor. Uses the CSS Custom Highlight API in the visual editor's own document, so the
	   post's HTML is never touched (nothing is added to the content, nothing can be saved by accident). Where the browser
	   lacks it, the text is only selected when its problem is clicked. */
	var STYLE_ID = 'af-draft-highlight-style';
	function visualEditor() {
		var ed = window.tinymce && window.tinymce.get && window.tinymce.get( 'content' );
		return ed && ! ed.isHidden() ? ed : null;
	}
	function norm( ch ) {
		if ( /[‘’‛]/.test( ch ) ) { return "'"; }
		if ( /[“”„]/.test( ch ) ) { return '"'; }
		if ( /[\s ]/.test( ch ) ) { return ' '; }
		return ch.toLowerCase();
	}
	function normText( t ) {
		var out = '';
		for ( var i = 0; i < t.length; i++ ) {
			var c = norm( t.charAt( i ) );
			if ( ' ' === c && ( '' === out || ' ' === out.charAt( out.length - 1 ) ) ) { continue; }
			out += c;
		}
		return out.replace( / $/, '' );
	}
	// The editor's text as one normalised string, with a map back to text nodes.
	function textMap( root ) {
		var doc = root.ownerDocument, walker = doc.createTreeWalker( root, 4 ), map = [], str = '', n;
		while ( ( n = walker.nextNode() ) ) {
			var v = n.nodeValue;
			for ( var i = 0; i < v.length; i++ ) {
				var c = norm( v.charAt( i ) );
				if ( ' ' === c && ( '' === str || ' ' === str.charAt( str.length - 1 ) ) ) { continue; }
				str += c;
				map.push( [ n, i ] );
			}
		}
		return { str: str, map: map };
	}
	function rangeFor( tm, doc, start, len ) {
		if ( start < 0 || ! tm.map[ start ] || ! tm.map[ start + len - 1 ] ) { return null; }
		var r = doc.createRange(), a = tm.map[ start ], b = tm.map[ start + len - 1 ];
		r.setStart( a[ 0 ], a[ 1 ] );
		r.setEnd( b[ 0 ], b[ 1 ] + 1 );
		return r;
	}
	// The flag's words: the start of the quotation, and its cite (the one at or after the quotation, if there are several).
	function findRanges( tm, doc, f, used ) {
		var found = [], qi = -1;
		var q = normText( f.quote || '' );
		used = used || {};
		[ q, q.slice( 0, 60 ), q.slice( 0, 30 ) ].some( function ( needle ) {
			if ( needle.length < 12 ) { return false; }
			var i = tm.str.indexOf( needle );
			while ( i >= 0 && used[ i ] ) { i = tm.str.indexOf( needle, i + 1 ); } // the same words twice: the next one
			if ( i < 0 ) { return false; }
			qi = i;
			used[ i ] = true;
			found.push( rangeFor( tm, doc, i, needle.length ) );
			return true;
		} );
		// "Wording differs": the words of the quotation that the cited paragraph does not have, marked inside the quotation.
		var marked = 0;
		( f.stretches || [] ).forEach( function ( st ) {
			if ( qi < 0 || ! st ) { return; }
			var re;
			try {
				re = new RegExp( st.split( ' ' ).map( function ( w ) { return w.replace( /[.*+?^${}()|[\]\\]/g, '\\$&' ); } ).join( '[^\\p{L}\\p{N}]+' ), 'u' );
			} catch ( e ) { return; }
			var m = re.exec( tm.str.slice( qi, qi + 4000 ) );
			if ( m ) { found.push( rangeFor( tm, doc, qi + m.index, m[ 0 ].length ) ); marked++; }
		} );
		if ( marked && found.length > marked ) { found.shift(); } // the exact words are marked: not also the start of the quotation
		var a = normText( f.anchor || '' );
		if ( a.length >= 4 && ! f.stretches ) {
			var j = tm.str.indexOf( a, Math.max( qi, 0 ) );
			if ( j < 0 ) { j = tm.str.indexOf( a ); }
			if ( j >= 0 ) { found.push( rangeFor( tm, doc, j, a.length ) ); }
		}
		return found.filter( Boolean );
	}
	function clearMarks() {
		var ed = visualEditor();
		var w = ed && ed.getWin();
		if ( w && w.CSS && w.CSS.highlights ) { w.CSS.highlights.delete( 'af-flag' ); }
	}
	function markFlags( flags ) {
		var ed = visualEditor();
		if ( ! ed ) { return; }
		var w = ed.getWin(), doc = ed.getDoc();
		clearMarks();
		if ( ! flags.length || ! w.CSS || ! w.CSS.highlights || ! w.Highlight ) { return; }
		if ( ! doc.getElementById( STYLE_ID ) ) {
			var st = doc.createElement( 'style' );
			st.id = STYLE_ID;
			st.setAttribute( 'data-mce-bogus', 'all' );
			st.textContent = '::highlight(af-flag){background-color:#fcf0b0;}';
			doc.head.appendChild( st );
		}
		var tm = textMap( doc.body ), all = [], used = {};
		flags.forEach( function ( f ) { f.__r = findRanges( tm, doc, f, used ); all = all.concat( f.__r ); } );
		if ( all.length ) { w.CSS.highlights.set( 'af-flag', new w.Highlight( ...all ) ); }
	}
	// Scroll to a problem in the editor and select its words.
	function showInEditor( f ) {
		var ed = visualEditor();
		if ( ed ) {
			var doc = ed.getDoc(), r = f.__r && f.__r[ 0 ] && f.__r[ 0 ].startContainer.isConnected ? f.__r[ 0 ] : findRanges( textMap( doc.body ), doc, f )[ 0 ];
			if ( r ) {
				var el = r.startContainer.parentElement;
				if ( el && el.scrollIntoView ) { el.scrollIntoView( { block: 'center', behavior: 'smooth' } ); }
				ed.focus();
				ed.selection.setRng( r );
				return;
			}
		}
		var ta = document.getElementById( 'content' );
		if ( ta && ! ed ) {
			var i = ta.value.toLowerCase().indexOf( ( f.quote || '' ).slice( 0, 30 ).toLowerCase() );
			if ( i >= 0 ) {
				ta.focus();
				ta.setSelectionRange( i, i + Math.min( ( f.quote || '' ).length, 110 ) );
				var line = ta.value.slice( 0, i ).split( '\n' ).length;
				ta.scrollTop = Math.max( 0, ( line - 3 ) * 18 );
			}
		}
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
				var h = document.createElement( 'a' );
				h.href = '#';
				h.style.cssText = 'font-weight:600;text-decoration:none';
				h.title = 'Show this in the editor';
				h.textContent = f.anchor;
				h.addEventListener( 'click', function ( e ) { e.preventDefault(); showInEditor( f ); } );
				li.appendChild( h );
				li.appendChild( document.createTextNode( ' \u2014 ' + f.label ) );
				li.appendChild( document.createElement( 'br' ) );
				var q = document.createElement( 'em' );
				q.textContent = f.shortcode ? f.quote : '\u201C' + f.quote.replace( /^[\u201C"]/, '' ) + '\u2026\u201D';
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
		try { markFlags( r.checked && r.flags ? r.flags : [] ); } catch ( e ) { /* marking is a convenience; never break the box */ }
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
