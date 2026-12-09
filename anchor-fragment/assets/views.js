/* Citation views (Tools > Citation views): the citation graph as charts and networks. Needs afViews = { rest, graph, nonce },
   afFetch, Chart (Chart.js) and cytoscape (Cytoscape.js). The numbers come from AF_Views::compute(); this file only draws them. */
( function () {
	'use strict';
	var cfg = window.afViews;
	var body = document.getElementById( 'af-views-body' );
	var scopeSel = document.getElementById( 'af-views-scope' );
	var statusEl = document.getElementById( 'af-views-status' );
	if ( ! cfg || ! body || ! window.Chart || ! window.cytoscape ) { return; }

	var PALETTE = [ '#2b6cb0', '#d97706', '#0f9d77', '#b83280', '#c05621', '#5a67d8', '#2c7a7b', '#975a16', '#6b46c1', '#4a5568', '#9b2c2c', '#38a169', '#805ad5', '#718096' ];
	var STATUS_NAMES = {
		high: 'Words agree with the cite', medium: 'Edited quotation fits', cross_reference: 'Catechism cross-reference', low: 'Weak match', partial: 'Partly matches',
		semantic: 'Second opinion agrees', conflict: 'Cite and words disagree', unchecked: 'Cite not checked', mention: 'Mention only', not_found: 'Words not found',
		shared: 'Same words in several texts', no_index: 'Document has no index', translation: 'Translation', ambiguous: 'Ambiguous'
	};
	var charts = [], cy = [];
	var colorOf = {};
	// Beyond the palette a colour is used again with a pattern on it, so no two documents look alike.
	var PATTERNS = [ 'stripes', 'dots', 'cross', 'lines' ];
	var patOf = {}, fillCache = {};
	function patternSvg( kind, base ) {
		var w = '#fff', d;
		if ( 'dots' === kind ) { d = '<circle cx="3" cy="3" r="1.6" fill="' + w + '"/><circle cx="9" cy="9" r="1.6" fill="' + w + '"/>'; }
		else if ( 'cross' === kind ) { d = '<path d="M0 0L12 12M12 0L0 12" stroke="' + w + '" stroke-width="1.4"/>'; }
		else if ( 'lines' === kind ) { d = '<path d="M0 3H12M0 9H12" stroke="' + w + '" stroke-width="2"/>'; }
		else { d = '<path d="M-2 2L2 -2M0 12L12 0M10 14L14 10" stroke="' + w + '" stroke-width="2.4"/>'; }
		return '<svg xmlns="http://www.w3.org/2000/svg" width="12" height="12"><rect width="12" height="12" fill="' + base + '"/>' + d + '</svg>';
	}
	function svgUrl( doc ) { return patOf[ doc ] ? 'data:image/svg+xml;utf8,' + encodeURIComponent( patternSvg( patOf[ doc ], colorOf[ doc ] ) ) : null; }
	// What a Chart.js bar is filled with: the plain colour, or a canvas pattern.
	function fill( doc ) {
		if ( ! patOf[ doc ] ) { return colorOf[ doc ]; }
		if ( ! fillCache[ doc ] ) {
			var cv = document.createElement( 'canvas' ), g;
			cv.width = cv.height = 12;
			g = cv.getContext( '2d' );
			g.fillStyle = colorOf[ doc ]; g.fillRect( 0, 0, 12, 12 );
			g.strokeStyle = g.fillStyle = '#fff'; g.lineWidth = 1.5;
			if ( 'dots' === patOf[ doc ] ) { [ [ 3, 3 ], [ 9, 9 ] ].forEach( function ( p ) { g.beginPath(); g.arc( p[ 0 ], p[ 1 ], 1.6, 0, 7 ); g.fill(); } ); }
			else if ( 'cross' === patOf[ doc ] ) { g.beginPath(); g.moveTo( 0, 0 ); g.lineTo( 12, 12 ); g.moveTo( 12, 0 ); g.lineTo( 0, 12 ); g.stroke(); }
			else if ( 'lines' === patOf[ doc ] ) { g.lineWidth = 2; g.beginPath(); g.moveTo( 0, 3 ); g.lineTo( 12, 3 ); g.moveTo( 0, 9 ); g.lineTo( 12, 9 ); g.stroke(); }
			else { g.lineWidth = 2.4; g.beginPath(); g.moveTo( -2, 2 ); g.lineTo( 2, -2 ); g.moveTo( 0, 12 ); g.lineTo( 12, 0 ); g.moveTo( 10, 14 ); g.lineTo( 14, 10 ); g.stroke(); }
			fillCache[ doc ] = document.createElement( 'canvas' ).getContext( '2d' ).createPattern( cv, 'repeat' );
		}
		return fillCache[ doc ];
	}
	var grid = null; // cards attach themselves here as soon as they are made: Chart.js and Cytoscape need an attached element

	// REST addresses already hold a "?" on sites with plain permalinks.
	function withQuery( base, q ) { return base + ( base.indexOf( '?' ) < 0 ? '?' : '&' ) + q; }

	function el( tag, attrs, text ) {
		var n = document.createElement( tag );
		Object.keys( attrs || {} ).forEach( function ( k ) { if ( 'style' === k ) { n.style.cssText = attrs[ k ]; } else { n.setAttribute( k, attrs[ k ] ); } } );
		if ( undefined !== text && null !== text ) { n.textContent = text; }
		return n;
	}

	function card( title, note, wide ) {
		var c = el( 'section', { style: 'background:#fff;border:1px solid #c3c4c7;border-radius:4px;padding:1em 1.25em;margin:0 0 1.25em;' + ( wide ? 'grid-column:1/-1' : '' ) } );
		c.appendChild( el( 'h2', { style: 'margin:0 0 .25em;font-size:1.1em' }, title ) );
		if ( note ) { c.appendChild( el( 'p', { style: 'margin:0 0 .75em;color:#50575e;max-width:60em' }, note ) ); }
		if ( grid ) { grid.appendChild( c ); }
		return c;
	}

	function postsPanel() {
		var d = el( 'div', { style: 'margin-top:.75em;padding:.6em .9em;background:#f6f7f7;border-left:3px solid #2271b1;display:none' } );
		d.show = function ( heading, posts, more, action ) {
			d.textContent = '';
			d.style.display = 'block';
			d.appendChild( el( 'strong', {}, heading ) );
			var ul = el( 'ul', { style: 'margin:.4em 0 0 1.2em;list-style:disc' } );
			posts.forEach( function ( p ) {
				var li = el( 'li' );
				var a = el( 'a', { href: p.url || '#', target: '_blank', rel: 'noopener' }, p.title || ( '#' + ( p.id || p.post_id ) ) );
				li.appendChild( a );
				ul.appendChild( li );
			} );
			d.appendChild( ul );
			if ( more ) { d.appendChild( el( 'p', { style: 'margin:.4em 0 0;color:#646970' }, more ) ); }
			if ( action ) {
				var b = el( 'button', { type: 'button', 'class': 'button button-small', style: 'margin-top:.6em' }, action.label );
				b.addEventListener( 'click', action.fn );
				d.appendChild( b );
			}
		};
		return d;
	}

	function chartBox( h ) {
		var box = el( 'div', { style: 'position:relative;height:' + h + 'px' } );
		var cv = el( 'canvas' );
		box.appendChild( cv );
		return { box: box, cv: cv };
	}

	function barDefaults( horizontal ) {
		return {
			indexAxis: horizontal ? 'y' : 'x', responsive: true, maintainAspectRatio: false,
			plugins: { legend: { display: false }, tooltip: { displayColors: false } },
			scales: { x: { grid: { color: '#eef0f2' }, ticks: { precision: 0 } }, y: { grid: { display: ! horizontal ? true : false, color: '#eef0f2' }, ticks: { precision: 0 } } }
		};
	}

	/* ---------------------------------------------------------------- bar charts */

	function docsChart( v ) {
		var c = card( 'Most cited documents', 'Posts that cite at least one text of each document. Hover for the number of different texts.' );
		var b = chartBox( 40 + v.by_doc.length * 26 );
		c.appendChild( b.box );
		charts.push( new Chart( b.cv, {
			type: 'bar',
			data: { labels: v.by_doc.map( function ( d ) { return d.label; } ), datasets: [ { data: v.by_doc.map( function ( d ) { return d.posts; } ), backgroundColor: v.by_doc.map( function ( d ) { return fill( d.doc ); } ), borderRadius: 2 } ] },
			options: Object.assign( barDefaults( true ), { plugins: { legend: { display: false }, tooltip: { displayColors: false, callbacks: {
				title: function ( it ) { return v.by_doc[ it[ 0 ].dataIndex ].title; },
				label: function ( it ) { var d = v.by_doc[ it.dataIndex ]; return d.posts + ' posts, ' + d.paragraphs + ' different texts'; }
			} } } } )
		} ) );
		return c;
	}

	/* ---------------------------------------------------------------- document clouds */

	// Words sized by posts, in alphabetical order, coloured as in the charts. Sizes are relative to the biggest word shown.
	function cloud( items, labelOf, titleOf, base, span ) {
		var d = el( 'div', { style: 'display:flex;flex-wrap:wrap;justify-content:center;align-items:baseline;gap:.15em .6em;line-height:1.15;padding:.3em' } );
		var max = Math.max.apply( null, items.map( function ( i ) { return i.posts; } ).concat( [ 1 ] ) );
		items.slice().sort( function ( a, b ) { return labelOf( a ).localeCompare( labelOf( b ) ); } ).forEach( function ( i ) {
			var size = base + span * Math.sqrt( i.posts / max );
			d.appendChild( el( 'span', { style: 'font-size:' + size.toFixed( 2 ) + 'em;font-weight:' + ( i.posts / max > .35 ? 600 : 400 ) + ';color:' + ( colorOf[ i.doc ] || '#50575e' ), title: titleOf( i ) }, labelOf( i ) ) );
		} );
		return d;
	}

	function docCloud( v ) {
		var c = card( 'Document cloud', 'Every document, sized by the number of posts that cite it.', true );
		var info = {}; v.by_doc.forEach( function ( d ) { info[ d.doc ] = d; } );
		c.appendChild( cloud( v.by_doc, function ( d ) { return d.label; }, function ( d ) { return d.title + ': ' + d.posts + ' posts'; }, .85, 2.6 ) );
		return c;
	}

	function authorClouds( v ) {
		var c = card( 'Document cloud per author', 'What each author cites, sized by that author’s own posts, so the biggest word is their most cited document, not necessarily the archive’s.', true );
		var info = {}; v.by_doc.forEach( function ( d ) { info[ d.doc ] = d; } );
		if ( ! v.authors_cloud.length ) { c.appendChild( el( 'p', {}, 'No author has enough posts in the graph yet.' ) ); return c; }
		var g = el( 'div', { style: 'display:grid;grid-template-columns:repeat(auto-fit,minmax(360px,1fr));gap:1em' } );
		v.authors_cloud.forEach( function ( a ) {
			var b = el( 'div', { style: 'border:1px solid #dcdcde;border-radius:4px;padding:.5em .8em' } );
			b.appendChild( el( 'div', { style: 'font-weight:600;margin-bottom:.2em' }, a.name + ' ' ) ).appendChild( el( 'span', { style: 'font-weight:400;color:#646970' }, '(' + a.posts + ' posts)' ) );
			b.appendChild( cloud( a.docs.slice( 0, 24 ), function ( d ) { return ( info[ d.doc ] || { label: d.doc } ).label; }, function ( d ) { return ( info[ d.doc ] ? info[ d.doc ].title : d.doc ) + ': ' + d.posts + ' of ' + a.posts + ' posts'; }, .8, 1.6 ) );
			g.appendChild( b );
		} );
		c.appendChild( g );
		return c;
	}

	function statusChart( v ) {
		var c = card( 'How sure the matcher is', 'Every edge in the graph by what the matcher concluded, whichever view is chosen above. The graph keeps them all; the other charts here use only the confident ones unless you pick the wider view.' );
		var rows = v.status_mix.slice();
		var b = chartBox( 40 + rows.length * 26 );
		c.appendChild( b.box );
		var strong = { high: 1, medium: 1, cross_reference: 1 };
		charts.push( new Chart( b.cv, {
			type: 'bar',
			data: { labels: rows.map( function ( r ) { return STATUS_NAMES[ r.status ] || r.status; } ), datasets: [ { data: rows.map( function ( r ) { return +r.edges; } ), backgroundColor: rows.map( function ( r ) { return strong[ r.status ] ? '#2b6cb0' : '#a7b1bd'; } ), borderRadius: 2 } ] },
			options: Object.assign( barDefaults( true ), { plugins: { legend: { display: false }, tooltip: { displayColors: false, callbacks: { label: function ( it ) { return it.raw + ' edges'; } } } } } )
		} ) );
		return c;
	}

	function yearChart( v ) {
		var c = card( 'Citations over the years', 'Posts per year that cite each document (the six most cited, the rest together). A post counts under the year it was published.' );
		var b = chartBox( 300 );
		c.appendChild( b.box );
		var ds = v.by_year.series.map( function ( s ) {
			return { label: s.label, data: s.values, backgroundColor: '_other' === s.doc ? '#c3c8ce' : fill( s.doc ), borderRadius: 1 };
		} );
		charts.push( new Chart( b.cv, {
			type: 'bar',
			data: { labels: v.by_year.years.map( String ), datasets: ds },
			options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { position: 'bottom', labels: { boxWidth: 12 } } }, scales: { x: { stacked: true, grid: { display: false } }, y: { stacked: true, grid: { color: '#eef0f2' }, ticks: { precision: 0 } } } }
		} ) );
		return c;
	}

	function topChart( v, panel ) {
		var c = card( 'Most cited texts', 'The twenty texts that the most posts cite. Click a bar to see the posts.' );
		var b = chartBox( 40 + v.top.length * 24 );
		c.appendChild( b.box );
		var chart = new Chart( b.cv, {
			type: 'bar',
			data: { labels: v.top.map( function ( p ) { return p.label; } ), datasets: [ { data: v.top.map( function ( p ) { return p.posts; } ), backgroundColor: v.top.map( function ( p ) { return fill( p.doc ); } ), borderRadius: 2 } ] },
			options: Object.assign( barDefaults( true ), {
				plugins: { legend: { display: false }, tooltip: { displayColors: false, callbacks: { label: function ( it ) { return it.raw + ' posts'; } } } },
				onClick: function ( e, els ) { if ( els.length ) { var p = v.top[ els[ 0 ].index ]; panel.show( p.label + ': cited by ' + p.posts + ' posts', p.list, p.posts > p.list.length ? 'Showing the ' + p.list.length + ' most recent.' : '' ); } },
				onHover: function ( e, els ) { e.native.target.style.cursor = els.length ? 'pointer' : 'default'; }
			} )
		} );
		charts.push( chart );
		c.appendChild( panel );
		return c;
	}

	/* ---------------------------------------------------------------- what a text is cited with */

	var selectTopic = null, selectText = null; // Set by the topic and companions cards, so each can send the reader to the other.
	var lastNear = ''; // The text being looked at, kept when the view is switched between confident and wider edges.

	function neighboursCard( v ) {
		var c = card( 'What a text is cited with', 'Pick a text to see which other texts the same posts cite. “Most often” ranks by posts in common. “Most distinctive” ranks by how much more often two texts turn up together than their own popularity would explain, so a text that sits beside everything does not crowd out the real companions.', true );
		var byLabel = {};
		v.texts.forEach( function ( t ) { byLabel[ t.label.toLowerCase() ] = t; } );
		var ctl = el( 'p', { style: 'margin:0 0 .6em;display:flex;flex-wrap:wrap;gap:.6em 1.2em;align-items:center' } );
		var list = el( 'datalist', { id: 'af-views-texts' } );
		v.texts.forEach( function ( t ) { list.appendChild( el( 'option', { value: t.label, label: t.posts + ( 1 === t.posts ? ' post' : ' posts' ) } ) ); } );
		var inp = el( 'input', { type: 'text', list: 'af-views-texts', placeholder: 'e.g. amoris-laetitia 303', style: 'min-width:16em', 'aria-label': 'Text' } );
		var lab1 = el( 'label' ); lab1.appendChild( document.createTextNode( 'Text ' ) ); lab1.appendChild( inp );
		var sort = el( 'select', { 'aria-label': 'Ranking' } );
		sort.appendChild( el( 'option', { value: 'most_often' }, 'Most often' ) );
		sort.appendChild( el( 'option', { value: 'most_distinctive' }, 'Most distinctive' ) );
		var lab2 = el( 'label' ); lab2.appendChild( document.createTextNode( 'Companions: ' ) ); lab2.appendChild( sort );
		ctl.appendChild( lab1 ); ctl.appendChild( lab2 ); ctl.appendChild( list );
		c.appendChild( ctl );
		var head = el( 'div', { style: 'margin:0 0 .5em' } );
		var holder = el( 'div' );
		var panel = postsPanel();
		c.appendChild( head ); c.appendChild( holder ); c.appendChild( panel );
		var data = null, chart = null;
		charts.push( { destroy: function () { if ( chart ) { chart.destroy(); chart = null; } } } );

		function draw() {
			if ( chart ) { chart.destroy(); chart = null; }
			holder.textContent = '';
			panel.style.display = 'none';
			if ( ! data ) { return; }
			var t = data.text;
			head.textContent = '';
			if ( ! data.found ) { head.appendChild( el( 'strong', {}, t.label ) ); head.appendChild( document.createTextNode( ' is not cited by any post in this view.' ) ); return; }
			head.appendChild( el( 'strong', {}, t.label ) );
			head.appendChild( document.createTextNode( ' is cited by ' + t.posts + ( 1 === t.posts ? ' post. ' : ' posts. ' ) ) );
			var allBtn = el( 'button', { type: 'button', 'class': 'button-link' }, 'Show them' );
			allBtn.addEventListener( 'click', function () { panel.show( t.label + ': cited by ' + t.posts + ' posts', data.posts, t.posts > data.posts.length ? 'Showing the ' + data.posts.length + ' most recent.' : '' ); } );
			head.appendChild( allBtn );
			if ( data.by_doc.length ) {
				head.appendChild( el( 'div', { style: 'color:#50575e;margin-top:.3em' }, 'Those posts also cite: ' + data.by_doc.slice( 0, 6 ).map( function ( d ) { return d.doc + ' (' + d.posts + ')'; } ).join( ', ' ) + ( data.by_doc.length > 6 ? ', and ' + ( data.by_doc.length - 6 ) + ' more documents' : '' ) + '.' ) );
			}
			if ( data.tags && data.tags.length ) {
				var tl = el( 'div', { style: 'color:#50575e;margin-top:.3em' }, 'Tagged: ' );
				data.tags.forEach( function ( g, i ) {
					var b = el( 'button', { type: 'button', 'class': 'button-link', title: 'See what this tag cites' }, g.name );
					b.addEventListener( 'click', function () { if ( selectTopic ) { selectTopic( g.id ); } } );
					tl.appendChild( b );
					tl.appendChild( document.createTextNode( ' (' + g.posts + ')' + ( i < data.tags.length - 1 ? ', ' : '.' ) ) );
				} );
				head.appendChild( tl );
			}
			var rows = ( data[ sort.value ] || [] ).slice( 0, 15 );
			var lift = 'most_distinctive' === sort.value;
			if ( ! rows.length ) {
				holder.appendChild( el( 'p', { style: 'color:#646970' }, 'most_distinctive' === sort.value ? 'No text is cited alongside this one in more than one post yet.' : 'No other text is cited in these posts.' ) );
				return;
			}
			var box = el( 'div', { style: 'position:relative;height:' + ( 50 + rows.length * 26 ) + 'px' } );
			var cv = el( 'canvas' );
			box.appendChild( cv ); holder.appendChild( box );
			chart = new Chart( cv, {
				type: 'bar',
				data: { labels: rows.map( function ( n ) { return n.label; } ), datasets: [ { data: rows.map( function ( n ) { return lift ? n.lift : n.shared; } ), backgroundColor: rows.map( function ( n ) { return fill( n.doc ); } ), borderRadius: 2 } ] },
				options: Object.assign( barDefaults( true ), {
					scales: { x: { grid: { color: '#eef0f2' }, ticks: { precision: lift ? 1 : 0 }, title: { display: true, text: lift ? 'times more often together than chance' : 'posts that cite both' } }, y: { grid: { display: false } } },
					plugins: { legend: { display: false }, tooltip: { displayColors: false, callbacks: {
						title: function ( it ) { return rows[ it[ 0 ].dataIndex ].label; },
						label: function ( it ) {
							var n = rows[ it.dataIndex ];
							return [ n.shared + ' of the ' + t.posts + ' posts cite both', n.posts + ' posts cite ' + n.label + ' in all', n.lift + ' times more often together than chance' ];
						}
					} } },
					onClick: function ( e, els ) {
						if ( ! els.length ) { return; }
						var n = rows[ els[ 0 ].index ];
						panel.show( t.label + ' and ' + n.label + ': ' + n.shared + ( 1 === n.shared ? ' post cites' : ' posts cite' ) + ' both', n.list, n.shared > n.list.length ? 'Showing the ' + n.list.length + ' most recent.' : '',
							{ label: 'Look at ' + n.label + ' instead', fn: function () { inp.value = n.label; pick(); } } );
					},
					onHover: function ( e, els ) { e.native.target.style.cursor = els.length ? 'pointer' : 'default'; }
				} )
			} );
		}

		function pick() {
			var t = byLabel[ inp.value.trim().toLowerCase() ];
			if ( ! t ) { return; }
			lastNear = t.label;
			var q = new URLSearchParams( { doc: t.doc, loc: String( t.loc ) } );
			if ( scopeSel.value ) { q.set( 'scope', scopeSel.value ); }
			head.textContent = 'Loading…';
			afFetch( cfg, withQuery( cfg.near, q.toString() ), {} ).then( function ( r ) { return r.json(); } ).then( function ( j ) { data = j; draw(); } )
				.catch( function () { head.textContent = 'Could not load the companions of ' + t.label + '.'; } );
		}
		inp.addEventListener( 'change', pick );
		sort.addEventListener( 'change', draw );
		selectText = function ( label ) { inp.value = label; pick(); c.scrollIntoView( { behavior: 'smooth', block: 'start' } ); };
		var start = byLabel[ lastNear.toLowerCase() ] || v.texts[ 0 ];
		if ( start ) { inp.value = start.label; pick(); }
		return c;
	}

	/* ---------------------------------------------------------------- topics (from the posts' tags) */

	var GROUPS = { tags: { one: 'tag', Cap: 'Tag', hint: 'Tags that are really people, series or formats can be hidden with × (kept in this browser).' }, authors: { one: 'author', Cap: 'Author', hint: 'Hide any author with × (kept in this browser).' }, categories: { one: 'category', Cap: 'Category', hint: 'Hide any category with × (kept in this browser).' } };
	var groupBy = 'tags', onGroup = []; // Which way the topic grid and topic card slice the posts; the grid's selector sets it.
	function hiddenKey() { return 'tags' === groupBy ? 'afViewsHiddenTags' : 'afViewsHidden_' + groupBy; }
	function hiddenTags() { try { return JSON.parse( window.localStorage.getItem( hiddenKey() ) || '[]' ); } catch ( e ) { return []; } }
	function saveHidden( list ) { try { window.localStorage.setItem( hiddenKey(), JSON.stringify( list ) ); } catch ( e ) { /* a convenience only */ } }

	function topicGrid( v ) {
		var m = null, g = GROUPS.tags;
		onGroup = [];
		var c = card( 'Topics and the documents they cite', 'x', true );
		var intro = c.querySelector( 'p' );
		var panel = postsPanel();
		var sel = el( 'select', { 'aria-label': 'Group posts by' } );
		[ 'tags', 'authors', 'categories' ].forEach( function ( k ) { sel.appendChild( el( 'option', { value: k }, 'By ' + GROUPS[ k ].one ) ); } );
		var ctl = el( 'p', { style: 'margin:0 0 .6em' } ); ctl.appendChild( sel );
		var note = el( 'p', { style: 'margin:0 0 .5em;color:#646970' } );
		var wrap = el( 'div', { style: 'overflow-x:auto' } );
		c.appendChild( ctl ); c.appendChild( note ); c.appendChild( wrap ); c.appendChild( panel );
		sel.value = groupBy;
		sel.addEventListener( 'change', function () { groupBy = sel.value; panel.style.display = 'none'; build(); onGroup.forEach( function ( f ) { f(); } ); } );

		function build() {
			m = v.groups[ groupBy ].matrix; g = GROUPS[ groupBy ];
			intro.textContent = 'One row for each ' + g.one + ' your posts carry. Each cell is the posts under that ' + g.one + ' that cite the document, shaded by the share of that ' + g.one + '’s posts. Click a cell for the posts, a name to see which texts it cites. ' + g.hint;
			var hide = hiddenTags();
			wrap.textContent = '';
			if ( ! m.rows.length ) { note.textContent = 'No ' + g.one + ' has enough posts in the graph yet.'; return; }
			var tbl = el( 'table', { style: 'border-collapse:separate;border-spacing:2px;font-size:12px' } );
			var th = el( 'tr' );
			th.appendChild( el( 'th', { style: 'text-align:left;vertical-align:bottom;padding:0 .5em .3em 0;font-weight:600' }, g.Cap + ' (posts)' ) );
			m.docs.forEach( function ( d ) { th.appendChild( el( 'th', { style: 'vertical-align:bottom;height:9.5em;padding:0;font-weight:600' } ) ).appendChild( el( 'div', { style: 'writing-mode:vertical-rl;transform:rotate(180deg);white-space:nowrap;margin:0 auto' }, d ) ); } );
			tbl.appendChild( th );
			var shown = 0;
			m.rows.forEach( function ( r ) {
				if ( hide.indexOf( r.id ) > -1 ) { return; }
				shown++;
				var tr = el( 'tr' );
				var nm = el( 'td', { style: 'padding:0 .5em 0 0;white-space:nowrap' } );
				var x = el( 'button', { type: 'button', 'class': 'button-link', title: 'Hide this ' + g.one, 'aria-label': 'Hide ' + r.name, style: 'color:#a7aaad;text-decoration:none;margin-right:.3em' }, '×' );
				x.addEventListener( 'click', function () { var h = hiddenTags(); h.push( r.id ); saveHidden( h ); build(); } );
				var tg = el( 'button', { type: 'button', 'class': 'button-link', title: 'See which texts this ' + g.one + ' cites' }, r.name );
				tg.addEventListener( 'click', function () { if ( selectTopic ) { selectTopic( r.id ); } } );
				nm.appendChild( x ); nm.appendChild( tg ); nm.appendChild( el( 'span', { style: 'color:#646970' }, ' (' + r.posts + ')' ) );
				tr.appendChild( nm );
				m.docs.forEach( function ( d ) {
					var n = r.cells[ d ] || 0, p = n / r.posts, l = 96 - Math.round( Math.sqrt( p ) * 62 );
					var td = el( 'td', { style: 'width:2.1em;height:1.9em;text-align:center;border-radius:2px;background:' + ( n ? 'hsl(212,70%,' + l + '%)' : '#f3f4f5' ) + ';color:' + ( l < 58 ? '#fff' : '#1d2327' ) + ( n ? ';cursor:pointer' : '' ), title: n ? r.name + ' → ' + d + ': ' + n + ' of ' + r.posts + ' posts (' + Math.round( p * 100 ) + '%)' : '' }, n ? String( n ) : '' );
					if ( n ) {
						td.addEventListener( 'click', function () {
							panel.show( r.name + ' and ' + d + ': ' + n + ' posts', [ { title: 'Loading…', url: '#' } ] );
							var q = new URLSearchParams( { tag: String( r.id ), doc: d, by: groupBy } );
							if ( scopeSel.value ) { q.set( 'scope', scopeSel.value ); }
							afFetch( cfg, withQuery( cfg.topic, q.toString() ), {} ).then( function ( x ) { return x.json(); } ).then( function ( j ) {
								panel.show( r.name + ' and ' + d + ': ' + n + ( 1 === n ? ' post' : ' posts' ), j.posts || [], ( j.posts || [] ).length < n ? 'Showing the ' + ( j.posts || [] ).length + ' most recent.' : '' );
							} ).catch( function () { panel.show( 'Could not load the posts.', [] ); } );
						} );
					}
					tr.appendChild( td );
				} );
				tbl.appendChild( tr );
			} );
			wrap.appendChild( tbl );
			note.textContent = '';
			if ( hide.length ) {
				note.appendChild( document.createTextNode( hide.length + ' hidden. ' ) );
				var back = el( 'button', { type: 'button', 'class': 'button-link' }, 'Show all' );
				back.addEventListener( 'click', function () { saveHidden( [] ); build(); } );
				note.appendChild( back );
			}
		}
		build();
		return c;
	}

	function topicCard( v ) {
		var c = card( 'What a topic cites', 'x', true );
		var intro = c.querySelector( 'p' );
		var tags = [], byName = {}, byId = {};
		var ctl = el( 'p', { style: 'margin:0 0 .6em;display:flex;flex-wrap:wrap;gap:.6em 1.2em;align-items:center' } );
		var list = el( 'datalist', { id: 'af-views-tags' } );
		var inp = el( 'input', { type: 'text', list: 'af-views-tags', style: 'min-width:16em' } );
		var lab1 = el( 'label' ); var labTxt = document.createTextNode( 'Tag ' ); lab1.appendChild( labTxt ); lab1.appendChild( inp );
		var sort = el( 'select', { 'aria-label': 'Ranking' } );
		sort.appendChild( el( 'option', { value: 'most_cited' }, 'Most cited' ) );
		sort.appendChild( el( 'option', { value: 'most_distinctive' }, 'Most distinctive' ) );
		var lab2 = el( 'label' ); lab2.appendChild( document.createTextNode( 'Texts: ' ) ); lab2.appendChild( sort );
		ctl.appendChild( lab1 ); ctl.appendChild( lab2 ); ctl.appendChild( list );
		c.appendChild( ctl );
		var head = el( 'div', { style: 'margin:0 0 .5em' } );
		var holder = el( 'div' );
		var panel = postsPanel();
		c.appendChild( head ); c.appendChild( holder ); c.appendChild( panel );
		var data = null, chart = null;
		charts.push( { destroy: function () { if ( chart ) { chart.destroy(); chart = null; } } } );

		function draw() {
			if ( chart ) { chart.destroy(); chart = null; }
			holder.textContent = ''; panel.style.display = 'none'; head.textContent = '';
			if ( ! data ) { return; }
			var t = data.tag;
			if ( ! data.found ) { head.textContent = ( t.name || 'This ' + GROUPS[ groupBy ].one ) + ' has no posts in this view.'; return; }
			head.appendChild( el( 'strong', {}, t.name ) );
			head.appendChild( document.createTextNode( ': ' + t.posts + ( 1 === t.posts ? ' post' : ' posts' ) + ' in the graph, citing ' + data.by_doc.length + ( 1 === data.by_doc.length ? ' document' : ' documents' ) + ( data.by_doc.length ? ', mostly ' + data.by_doc.slice( 0, 4 ).map( function ( d ) { return d.doc + ' (' + d.posts + ')'; } ).join( ', ' ) : '' ) + '.' ) );
			var lift = 'most_distinctive' === sort.value;
			var rows = ( data[ sort.value ] || [] ).slice( 0, 15 );
			if ( ! rows.length ) { holder.appendChild( el( 'p', { style: 'color:#646970' }, lift ? 'No text turns up under this ' + GROUPS[ groupBy ].one + ' more than across all posts, in at least two posts, yet.' : 'No texts.' ) ); return; }
			var box = el( 'div', { style: 'position:relative;height:' + ( 50 + rows.length * 26 ) + 'px' } );
			var cv = el( 'canvas' );
			box.appendChild( cv ); holder.appendChild( box );
			chart = new Chart( cv, {
				type: 'bar',
				data: { labels: rows.map( function ( n ) { return n.label; } ), datasets: [ { data: rows.map( function ( n ) { return lift ? n.lift : n.posts; } ), backgroundColor: rows.map( function ( n ) { return fill( n.doc ); } ), borderRadius: 2 } ] },
				options: Object.assign( barDefaults( true ), {
					scales: { x: { grid: { color: '#eef0f2' }, ticks: { precision: lift ? 1 : 0 }, title: { display: true, text: lift ? 'times more often under this ' + GROUPS[ groupBy ].one + ' than across all posts' : 'posts under this ' + GROUPS[ groupBy ].one + ' that cite it' } }, y: { grid: { display: false } } },
					plugins: { legend: { display: false }, tooltip: { displayColors: false, callbacks: {
						title: function ( it ) { return rows[ it[ 0 ].dataIndex ].label; },
						label: function ( it ) { var n = rows[ it.dataIndex ]; return [ n.posts + ' of the ' + t.posts + ' posts (' + n.share + '%) cite it', n.all + ' posts cite it in all', n.lift + ' times more often here than overall' ]; }
					} } },
					onClick: function ( e, els ) {
						if ( ! els.length ) { return; }
						var n = rows[ els[ 0 ].index ];
						panel.show( t.name + ' and ' + n.label + ': ' + n.posts + ( 1 === n.posts ? ' post' : ' posts' ), n.list, n.posts > n.list.length ? 'Showing the ' + n.list.length + ' most recent.' : '',
							{ label: 'See what ' + n.label + ' is cited with', fn: function () { if ( selectText ) { selectText( n.label ); } } } );
					},
					onHover: function ( e, els ) { e.native.target.style.cursor = els.length ? 'pointer' : 'default'; }
				} )
			} );
		}

		function pick() {
			var t = byName[ inp.value.trim().toLowerCase() ];
			if ( ! t ) { return; }
			var q = new URLSearchParams( { tag: String( t.id ), by: groupBy } );
			if ( scopeSel.value ) { q.set( 'scope', scopeSel.value ); }
			head.textContent = 'Loading…';
			afFetch( cfg, withQuery( cfg.topic, q.toString() ), {} ).then( function ( r ) { return r.json(); } ).then( function ( j ) { data = j; draw(); } )
				.catch( function () { head.textContent = 'Could not load ' + t.name + '.'; } );
		}
		inp.addEventListener( 'change', pick );
		sort.addEventListener( 'change', draw );
		selectTopic = function ( id ) { var t = byId[ id ]; if ( ! t ) { return; } inp.value = t.shown; pick(); c.scrollIntoView( { behavior: 'smooth', block: 'start' } ); };
		function setup() {
			var g = GROUPS[ groupBy ];
			tags = v.groups[ groupBy ].tags; byName = {}; byId = {}; data = null;
			var seen = {};
			tags.forEach( function ( t ) { var k = t.name.toLowerCase(); seen[ k ] = ( seen[ k ] || 0 ) + 1; } );
			tags.forEach( function ( t ) { t.shown = seen[ t.name.toLowerCase() ] > 1 ? t.name + ' #' + t.id : t.name; byName[ t.shown.toLowerCase() ] = t; byId[ t.id ] = t; } );
			intro.textContent = 'Pick a ' + g.one + ' to see which texts the posts under it cite. “Most cited” counts posts. “Most distinctive” shows the texts that turn up under this ' + g.one + ' more than across all your posts, by how many times more, so the texts that define a topic are not buried by the ones every post cites.';
			labTxt.nodeValue = g.Cap + ' '; inp.placeholder = 'tag' === groupBy ? 'a tag, e.g. liturgy' : 'a ' + g.one; inp.setAttribute( 'aria-label', g.Cap );
			list.textContent = '';
			tags.forEach( function ( t ) { list.appendChild( el( 'option', { value: t.shown, label: t.posts + ' posts' } ) ); } );
			inp.value = ''; holder.textContent = ''; head.textContent = ''; panel.style.display = 'none';
			if ( chart ) { chart.destroy(); chart = null; }
			if ( ! tags.length ) { head.textContent = 'No ' + g.one + ' has enough posts in the graph yet.'; return; }
			var first = tags.filter( function ( t ) { return t.posts >= 8; } )[ 0 ] || tags[ 0 ];
			inp.value = first.shown; pick();
		}
		onGroup.push( setup );
		setup();
		return c;
	}

	/* ---------------------------------------------------------------- heat strips */

	function shade( n, top ) {
		if ( ! n ) { return '#eef0f2'; }
		var t = Math.log( 1 + n ) / Math.log( 1 + Math.max( top, 2 ) );
		var l = 82 - Math.round( t * 52 ); // light blue to deep blue
		return 'hsl(212,70%,' + l + '%)';
	}

	function heatStrips( v, panel ) {
		var c = card( 'Which parts of each document get quoted', 'One strip per document, from its first text to its last. A darker mark is a text cited by more posts; grey is never cited. Hover for the paragraph, click to see the posts.', true );
		var top = 1;
		v.heat.forEach( function ( h ) { Object.keys( h.cells ).forEach( function ( k ) { top = Math.max( top, h.cells[ k ] ); } ); } );
		v.heat.forEach( function ( h ) {
			var row = el( 'div', { style: 'display:flex;align-items:center;gap:.75em;margin:.35em 0' } );
			row.appendChild( el( 'div', { style: 'width:13em;text-align:right;font-weight:600;flex:none;overflow:hidden;text-overflow:ellipsis;white-space:nowrap' }, h.label ) );
			var wrap = el( 'div', { style: 'flex:1;min-width:0' } );
			var cv = el( 'canvas', { style: 'width:100%;height:22px;display:block;cursor:pointer', role: 'img', 'aria-label': h.label + ': ' + h.cited + ' of ' + h.count + ' texts cited' } );
			wrap.appendChild( cv );
			row.appendChild( wrap );
			row.appendChild( el( 'div', { style: 'width:9em;color:#646970;flex:none' }, h.cited + ' of ' + h.count ) );
			c.appendChild( row );
			var cols = [];
			function draw() {
				var W = Math.max( 200, Math.floor( wrap.clientWidth ) ), H = 22, dpr = window.devicePixelRatio || 1;
				cv.width = W * dpr; cv.height = H * dpr;
				var g = cv.getContext( '2d' );
				g.scale( dpr, dpr );
				g.fillStyle = '#eef0f2'; g.fillRect( 0, 0, W, H );
				cols = [];
				// One column of pixels covers a run of paragraphs when there are more paragraphs than pixels; it shows the run's busiest one.
				var per = h.count / W;
				for ( var x = 0; x < W; x++ ) {
					var from = Math.floor( x * per ) + 1, to = Math.max( from, Math.floor( ( x + 1 ) * per ) ), best = 0, at = from;
					for ( var p = from; p <= to; p++ ) { var n = h.cells[ p ] || 0; if ( n > best ) { best = n; at = p; } }
					cols.push( { from: from, to: to, n: best, at: at } );
					if ( best ) { g.fillStyle = shade( best, top ); g.fillRect( x, 0, 1, H ); }
				}
			}
			draw();
			window.addEventListener( 'resize', draw );
			function colAt( e ) { var r = cv.getBoundingClientRect(); var x = Math.min( cols.length - 1, Math.max( 0, Math.floor( ( e.clientX - r.left ) / r.width * cols.length ) ) ); return cols[ x ]; }
			cv.addEventListener( 'mousemove', function ( e ) {
				var k = colAt( e );
				if ( k ) { cv.title = h.label + ' ' + ( k.from === k.to ? k.from : k.from + '–' + k.to ) + ( k.n ? ': cited by ' + k.n + ' post' + ( 1 === k.n ? '' : 's' ) : ': not cited' ); }
			} );
			cv.addEventListener( 'click', function ( e ) {
				var k = colAt( e );
				if ( ! k || ! k.n ) { return; }
				panel.show( h.label + ' ' + k.at + ': cited by ' + k.n + ' post' + ( 1 === k.n ? '' : 's' ) + ( k.from !== k.to ? ' (the busiest of texts ' + k.from + '–' + k.to + ')' : '' ), [ { title: 'Loading…', url: '#' } ] );
				var q = new URLSearchParams( { doc: h.doc, locator: String( k.at ), status: scopeSel.value || '' } );
				afFetch( cfg, withQuery( cfg.graph, q.toString() ), {} ).then( function ( r ) { return r.json(); } ).then( function ( j ) {
					var posts = ( j.posts || [] ).slice( 0, 30 );
					panel.show( h.label + ' ' + k.at + ': cited by ' + k.n + ' post' + ( 1 === k.n ? '' : 's' ) + ( k.from !== k.to ? ' (the busiest of texts ' + k.from + '–' + k.to + ')' : '' ), posts.map( function ( p ) { return { title: p.title, url: p.url }; } ), ( j.posts || [] ).length > 30 ? 'Showing 30.' : '' );
				} ).catch( function () { panel.show( 'Could not load the posts.', [] ); } );
			} );
		} );
		c.appendChild( panel );
		return c;
	}

	/* ---------------------------------------------------------------- networks */

	function network( title, note, nodes, edges, opts, panel ) {
		var c = card( title, note, true );
		var ctl = el( 'p', { style: 'margin:0 0 .5em' } );
		var lab = el( 'label' );
		lab.appendChild( document.createTextNode( opts.slider + ' ' ) );
		var slider = el( 'input', { type: 'range', min: '1', max: String( opts.max ), value: String( opts.start ), style: 'vertical-align:middle' } );
		var val = el( 'strong', {}, String( opts.start ) );
		lab.appendChild( slider ); lab.appendChild( document.createTextNode( ' ' ) ); lab.appendChild( val );
		ctl.appendChild( lab );
		var count = el( 'span', { style: 'margin-left:1em;color:#646970' } );
		ctl.appendChild( count );
		c.appendChild( ctl );
		var box = el( 'div', { style: 'height:' + ( opts.height || 520 ) + 'px;border:1px solid #dcdcde;border-radius:3px;background:#fcfcfd' } );
		c.appendChild( box );
		if ( panel ) { c.appendChild( panel ); }

		var maxPosts = Math.max.apply( null, nodes.map( function ( n ) { return n.posts; } ).concat( [ 1 ] ) );
		var maxEdge = Math.max.apply( null, edges.map( function ( e ) { return e.posts; } ).concat( [ 1 ] ) );
		var inst = cytoscape( {
			container: box,
			elements: [],
			style: [
				{ selector: 'node', style: { 'background-color': 'data(color)', label: 'data(label)', 'font-size': 11, color: '#1d2327', 'text-valign': 'bottom', 'text-margin-y': 3, width: 'data(size)', height: 'data(size)', 'border-width': 1, 'border-color': '#fff', 'text-background-color': '#fcfcfd', 'text-background-opacity': .8, 'text-background-padding': 1 } },
				{ selector: 'edge', style: { width: 'data(w)', 'line-color': '#9aa5b1', opacity: .55, 'curve-style': 'haystack', 'haystack-radius': 0 } },
				{ selector: 'node[img]', style: { 'background-image': 'data(img)', 'background-fit': 'none', 'background-repeat': 'repeat', 'background-width': 12, 'background-height': 12 } },
				{ selector: 'node:selected', style: { 'border-width': 3, 'border-color': '#1d2327' } },
				{ selector: '.dim', style: { opacity: .12 } },
				{ selector: 'edge.hl', style: { opacity: .95, 'line-color': '#2271b1' } }
			],
			wheelSensitivity: .3, minZoom: .3, maxZoom: 3
		} );
		cy.push( inst );
		function build() {
			var min = +slider.value;
			val.textContent = String( min );
			var els = [], linked = {};
			var use = edges.filter( function ( e ) { return e.posts >= min; } );
			use.forEach( function ( e ) { linked[ e.a ] = true; linked[ e.b ] = true; } );
			var shown = nodes.filter( function ( n ) { return opts.keepAll || linked[ opts.id( n ) ]; } );
			shown.forEach( function ( n ) { els.push( { data: { id: opts.id( n ), label: n.label, color: colorOf[ n.doc ], img: svgUrl( n.doc ), size: 14 + 34 * Math.sqrt( n.posts / maxPosts ), n: n } } ); } );
			use.forEach( function ( e ) { els.push( { data: { id: e.a + '~' + e.b, source: e.a, target: e.b, w: 1 + 7 * ( e.posts / maxEdge ), posts: e.posts } } ); } );
			inst.elements().remove();
			inst.add( els );
			count.textContent = shown.length + ' ' + opts.noun + ', ' + use.length + ' links';
			inst.layout( { name: 'cose', animate: false, randomize: true, nodeRepulsion: function () { return 9000; }, idealEdgeLength: function ( e ) { return 90 - 40 * ( e.data( 'posts' ) / maxEdge ); }, edgeElasticity: function () { return 60; }, gravity: .5, numIter: 1500, padding: 20 } ).run();
		}
		slider.addEventListener( 'input', build );
		inst.on( 'tap', 'node', function ( e ) {
			var n = e.target;
			inst.elements().addClass( 'dim' );
			n.closedNeighborhood().removeClass( 'dim' );
			n.connectedEdges().addClass( 'hl' );
			opts.onNode && opts.onNode( n.data( 'n' ), n.connectedEdges().map( function ( x ) { return x.data( 'posts' ) + ' with ' + x.connectedNodes().filter( function ( o ) { return o.id() !== n.id(); } ).map( function ( o ) { return o.data( 'label' ); } ).join( '' ); } ) );
		} );
		inst.on( 'tap', function ( e ) { if ( e.target === inst ) { inst.elements().removeClass( 'dim hl' ); } } );
		build();
		return c;
	}

	function docNetwork( v ) {
		var panel = el( 'div', { style: 'margin-top:.6em;color:#50575e;min-height:1.4em' }, 'Click a document to see which documents are cited together with it.' );
		var nodes = v.doc_network.nodes.map( function ( d ) { return { doc: d.doc, label: d.label, posts: d.posts, title: d.title }; } );
		var top = Math.max.apply( null, v.doc_network.edges.map( function ( e ) { return e.posts; } ).concat( [ 1 ] ) );
		return network( 'Documents cited together',
			'Each circle is a document, sized by the posts that cite it. A line joins two documents that the same post cites; a thicker line means more posts. The slider hides the thin lines, so the pairs that really go together stay.',
			nodes, v.doc_network.edges.map( function ( e ) { return e; } ),
			{ id: function ( n ) { return n.doc; }, slider: 'Show links shared by at least', max: Math.min( top, 60 ), start: Math.min( Math.max( 3, Math.round( top / 8 ) ), top ), noun: 'documents', height: 460,
			  onNode: function ( n, lines ) { panel.textContent = n.title + ': ' + n.posts + ' posts. ' + ( lines.length ? 'Cited together with: ' + lines.join( '; ' ) + ' (posts).' : 'No links at this setting.' ); } },
			panel );
	}

	function paraNetwork( v, panel ) {
		var nodes = v.para_network.nodes.map( function ( p ) { return { doc: p.doc, label: p.label, posts: p.posts, key: p.key, list: p.list }; } );
		var top = Math.max.apply( null, v.para_network.edges.map( function ( e ) { return e.posts; } ).concat( [ 1 ] ) );
		return network( 'Texts cited together',
			'The forty most cited texts. A line joins two texts that the same posts cite together; thicker means more posts. Circles are coloured by document, so you can see which texts of different documents travel together. Click a circle for its posts.',
			nodes, v.para_network.edges,
			{ id: function ( n ) { return n.key; }, slider: 'Show links shared by at least', max: Math.min( top, 20 ), start: Math.min( 2, top ), noun: 'texts', height: 560,
			  onNode: function ( n ) { panel.show( n.label + ': cited by ' + n.posts + ' posts', n.list, n.posts > n.list.length ? 'Showing the ' + n.list.length + ' most recent.' : '' ); } },
			panel );
	}

	/* ---------------------------------------------------------------- page */

	function render( v ) {
		charts.forEach( function ( c ) { c.destroy(); } ); charts = [];
		cy.forEach( function ( c ) { c.destroy(); } ); cy = [];
		body.textContent = '';
		if ( ! v.posts ) { body.appendChild( el( 'p', {}, 'No citations in the graph yet. Match some posts first.' ) ); return; }
		colorOf = {}; patOf = {}; fillCache = {};
		v.by_doc.forEach( function ( d, i ) { colorOf[ d.doc ] = PALETTE[ i % PALETTE.length ]; if ( i >= PALETTE.length ) { patOf[ d.doc ] = PATTERNS[ ( Math.floor( i / PALETTE.length ) - 1 ) % PATTERNS.length ]; } } );
		statusEl.textContent = v.posts + ' posts, ' + v.paragraphs + ' texts';
		grid = el( 'div', { style: 'display:grid;grid-template-columns:repeat(auto-fit,minmax(420px,1fr));gap:0 1.25em;max-width:1400px' } );
		body.appendChild( grid );
		// Kept for now: most cited documents, most cited texts, citations over the years, and the two maps. The other views
		// (match confidence, companions, topics, heat strips) are still in this file, switched off, and can be added back here.
		grid.appendChild( docsChart( v ) );
		grid.appendChild( docCloud( v ) );
		grid.appendChild( authorClouds( v ) );
		grid.appendChild( topChart( v, postsPanel() ) );
		grid.appendChild( yearChart( v ) );
		grid.appendChild( docNetwork( v ) );
		grid.appendChild( paraNetwork( v, postsPanel() ) );
	}

	function load() {
		statusEl.textContent = 'Loading…';
		var url = scopeSel.value ? withQuery( cfg.rest, 'scope=' + encodeURIComponent( scopeSel.value ) ) : cfg.rest;
		afFetch( cfg, url, {} ).then( function ( r ) { return r.json().then( function ( j ) { return { ok: r.ok, body: j }; } ); } ).then( function ( res ) {
			if ( ! res.ok ) { statusEl.textContent = ''; body.textContent = ''; body.appendChild( el( 'p', { style: 'color:#b32d2e' }, 'Could not load the views: ' + ( res.body.message || 'request failed' ) ) ); return; }
			render( res.body );
		} ).catch( function ( e ) { statusEl.textContent = ''; body.textContent = 'Could not load the views (' + e + ').'; } );
	}
	scopeSel.addEventListener( 'change', load );
	load();
}() );
