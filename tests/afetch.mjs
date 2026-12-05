// The request helper: retries once with a fresh token, and says so plainly when the login is gone. Usage: node afetch.mjs <plugin dir>
import fs from 'fs';
const dir = process.argv[2].replace(/\/$/, '');
let fail = 0;
function check( label, cond, detail = '' ) { console.log( ( cond ? '  ok   ' : '  FAIL ' ) + label + ( cond ? '' : '  -> ' + detail ) ); if ( ! cond ) { fail++; } }
function res( status, body ) { return new Response( typeof body === 'string' ? body : JSON.stringify( body ), { status } ); }

async function scenario( handler ) {
	const calls = [];
	globalThis.window = globalThis;
	globalThis.ajaxurl = '/wp-admin/admin-ajax.php';
	globalThis.fetch = async ( url, o ) => { calls.push( { url, nonce: o && o.headers && o.headers[ 'X-WP-Nonce' ] } ); return handler( url, o, calls ); };
	delete globalThis.afFetch;
	( 0, eval )( fs.readFileSync( dir + '/assets/af-fetch.js', 'utf8' ) );
	const cfg = { nonce: 'oldoldold1' };
	const r = await globalThis.afFetch( cfg, '/wp-json/x', { method: 'POST', headers: { 'Content-Type': 'application/json' } } );
	return { r, j: await r.json(), calls, cfg };
}

let s = await scenario( ( url ) => res( 200, { ok: 1 } ) );
check( '1 a good token: one request, nothing else', 1 === s.calls.length && s.j.ok === 1 && 'oldoldold1' === s.calls[ 0 ].nonce );

s = await scenario( ( url, o, calls ) => {
	if ( /rest-nonce/.test( url ) ) { return res( 200, 'abc123def45' ); }
	return 'oldoldold1' === calls[ calls.length - 1 ].nonce ? res( 403, { code: 'rest_cookie_invalid_nonce', message: 'Cookie check failed' } ) : res( 200, { ok: 2 } );
} );
check( '2 an expired token: fresh one fetched and the request repeated', 3 === s.calls.length && s.j.ok === 2 && 'abc123def45' === s.calls[ 2 ].nonce && 'abc123def45' === s.cfg.nonce, JSON.stringify( s.calls ) );

s = await scenario( ( url ) => /rest-nonce/.test( url ) ? res( 200, '0' ) : res( 403, { code: 'rest_cookie_invalid_nonce', message: 'Cookie check failed' } ) );
check( '3 the login is gone: a plain message, not "Cookie check failed"', /login has expired/.test( s.j.message ) && 403 === s.r.status && 2 === s.calls.length, JSON.stringify( s.j ) );

s = await scenario( ( url, o, calls ) => /rest-nonce/.test( url ) ? res( 200, 'abc123def45' ) : res( 403, { code: 'rest_cookie_invalid_nonce' } ) );
check( '4 still refused after a fresh token: asks once, then the plain message', /login has expired/.test( s.j.message ) && 3 === s.calls.length, JSON.stringify( s.calls ) );

s = await scenario( ( url ) => res( 403, { code: 'rest_forbidden', message: 'Sorry' } ) );
check( '5 another 403 is passed through untouched', 'rest_forbidden' === s.j.code && 1 === s.calls.length );

s = await scenario( ( url ) => res( 500, { message: 'boom' } ) );
check( '6 a server error is passed through untouched', 500 === s.r.status && 'boom' === s.j.message && 1 === s.calls.length );

console.log( fail ? '\n' + fail + ' FAILED' : '\nall passed' );
process.exit( fail ? 1 : 0 );
