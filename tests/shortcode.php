<?php
// The [af] link shortcode, the inline quotation, and what the graph and the draft box make of them.
// Usage: php shortcode.php <path-to-plugin-dir>. Invented documents only.
$GLOBALS['af_plugin_dir'] = $argv[1];
define( 'AF_TEST', true );
require __DIR__ . '/stubs.php';
foreach ( array( 'parser', 'fragment', 'matcher', 'analyzer', 'quote', 'graph' ) as $f ) { require AF_DIR . "includes/class-af-$f.php"; }
function add_action() {} function register_rest_route() {}
$registry = array(
	'test-document'   => array( 'id' => 'test-document', 'title' => 'Test Document', 'short' => 'TD', 'aliases' => array(), 'expected_count' => 8, 'url' => 'https://www.vatican.va/test/doc-a_test-document.html' ),
	'another-charter' => array( 'id' => 'another-charter', 'title' => 'Another Charter', 'short' => 'AC', 'aliases' => array( 'the other charter' ), 'expected_count' => 3, 'url' => 'https://www.vatican.va/test/doc-b_another-charter.html' ),
);
class AF_Service { static function registry() { return $GLOBALS['registry']; } static function editions() { return array(); } }
$GLOBALS['registry'] = $registry;
require AF_DIR . 'includes/class-af-shortcode.php';
require AF_DIR . 'includes/class-af-draft.php';
$an = new AF_Analyzer( $registry );

$r = function ( $s ) use ( $an ) { return AF_Shortcode::scan( $s, $an ); };

// 1. Reading the shortcode.
$x = $r( '[af doc="TD" p="3"]as the document says[/af]' );
check( '1a short code and number', 1 === count( $x ) && 'ok' === $x[0]['status'] && 'test-document' === $x[0]['doc'] && 3 === $x[0]['loc'] && 'as the document says' === $x[0]['text'], json_encode( $x ) );
$x = $r( '[af doc="Another Charter" p="2"]' );
check( '1b a title, no words', 'ok' === $x[0]['status'] && 'another-charter' === $x[0]['doc'] && 2 === $x[0]['loc'] && '' === $x[0]['text'], json_encode( $x ) );
$x = $r( '[af TD 5]words[/af]' );
check( '1c short form [af TD 5]', 'ok' === $x[0]['status'] && 5 === $x[0]['loc'], json_encode( $x ) );
$x = $r( '[af Test Document no. 7]words[/af]' );
check( '1d the title and "no." in the short form', 'ok' === $x[0]['status'] && 7 === $x[0]['loc'], json_encode( $x ) );
$x = $r( "[af doc=\xE2\x80\x9CTD\xE2\x80\x9D p=\xE2\x80\x9C3\xE2\x80\x9D]words[/af]" );
check( '1e curly quotes, as pasted from Google Docs or Word', 'ok' === $x[0]['status'] && 3 === $x[0]['loc'], json_encode( $x ) );
$x = $r( '[af doc="test-document" p="4"]words[/af]' );
check( '1f the registry id', 'ok' === $x[0]['status'] && 4 === $x[0]['loc'], json_encode( $x ) );
$x = $r( '[af doc="Veritatis Splendor" p="20"]words[/af]' );
check( '1g a document the registry does not have', 'no_doc' === $x[0]['status'], json_encode( $x ) );
$x = $r( '[af doc="TD" p="999"]words[/af]' );
check( '1h a paragraph the document does not have', 'no_paragraph' === $x[0]['status'] && 'test-document' === $x[0]['doc'], json_encode( $x ) );
$x = $r( '[af doc="TD"]words[/af]' );
check( '1i no paragraph given', 'no_paragraph' === $x[0]['status'], json_encode( $x ) );
$x = $r( '<p>One [af TD 1]first[/af] and two [af AC 2]second[/af], then [af TD 9]bad[/af].</p>' );
check( '1j several in one text, each its own', 3 === count( $x ) && 'first' === $x[0]['text'] && 'second' === $x[1]['text'] && 'no_paragraph' === $x[2]['status'], json_encode( $x ) );
check( '1k a bracket that is not ours is left alone', array() === $r( 'See [afternoon] and [Note 3] and [after 5].' ) );

// 2. What the matcher sees.
check( '2a the words stay, the tags go', 'He said as the document says now.' === AF_Shortcode::strip( 'He said [af TD 3]as the document says[/af] now.', $an ) );
check( '2b a shortcode with no words becomes its short cite', 'Quote here. TD 3' === AF_Shortcode::strip( 'Quote here. [af doc="TD" p="3"]', $an ) );
check( '2c a bad shortcode with no words leaves nothing', 'x ' === AF_Shortcode::strip( 'x [af doc="Nope" p="3"]', $an ) );

// 3. The graph: a mention with its own basis, and nothing for a bad link.
$res  = array( 'quotes' => array(), 'links' => $r( '[af TD 3]good[/af] [af TD 99]bad[/af] [af doc="Nope" p="1"]worse[/af]' ) );
$rows = AF_Graph::rows_from_result( $res );
check( '3a one edge, for the good link only', 1 === count( $rows ), json_encode( $rows ) );
$row = reset( $rows );
check( '3b it is a mention with basis "link"', 'link' === $row['basis'] && 'mention' === $row['status'] && 'test-document' === $row['doc'] && 3 === $row['loc_num'] && '' !== $row['quote_hash'], json_encode( $row ) );
$key_a = array_keys( $rows );
$rows2 = AF_Graph::rows_from_result( array( 'quotes' => array(), 'links' => $r( '[af TD 3]good[/af]' ) ) );
check( '3c the same link gives the same key on the next match', $key_a === array_keys( $rows2 ) );

// 4. The draft box.
$out = AF_Draft::flags_from( array( 'quotes' => array(), 'links' => $r( '[af TD 3]good[/af] [af TD 99]bad[/af] [af doc="Nope" p="1"]worse[/af]' ), 'translation' => false ), $an );
$labels = array_map( function ( $f ) { return $f['label']; }, $out['flags'] );
sort( $labels );
check( '4a a bad document and a bad paragraph are flagged, a good link is not', array( 'Cited document not in Registry', 'Cited paragraph does not exist' ) === $labels, json_encode( $labels ) );
$q99 = null;
foreach ( $out['flags'] as $f ) { if ( 'Cited paragraph does not exist' === $f['label'] ) { $q99 = $f; } }
check( '4b its quote is the tag as typed, flagged as a shortcode', $q99 && '[af TD 99]' === $q99['quote'] && ! empty( $q99['shortcode'] ), json_encode( $q99 ) );

// 5. An inline quotation reads like any typed cite.
$p   = array( 'doc' => 'test-document', 'title' => 'Test Document', 'short' => 'TD', 'locator' => 3, 'text' => 'A lantern carried through the market at dusk reveals less about the road than about the one who carries it, for the light falls first on the hands and the face.', 'link' => 'https://www.vatican.va/x#:~:text=A' );
$html = AF_Quote::render_inline( $p );
check( '5a inline markup is a span with the document and paragraph', 0 === strpos( $html, '<span class="af-quote af-quote--inline" data-af-doc="test-document" data-af-locator="3">' ) && false !== strpos( $html, '&ldquo;A lantern' ) && false !== strpos( $html, 'Test Document, no. 3</a></cite>)' ) && false === strpos( $html, '<blockquote' ), $html );
$paras = array(
	'A lantern carried through the market at dusk reveals less about the road than about the one who carries it, for the light falls first on the hands and the face. We learn to trust those whose light does not blind us.',
	'Bread shared at a long table tastes of more than flour and salt, because the hunger it answers is never only of the body. The people who bake together also remember together, and memory is a kind of nourishment.',
	'Whoever claims the cloth alone has misunderstood the loom, and the pattern belongs to no one hand.',
);
$parsed = AF_Parser::parse( '<html><body><p>1. ' . $paras[2] . '</p><p>2. ' . $paras[1] . '</p><p>3. ' . $paras[0] . '</p></body></html>' );
$idx = AF_Matcher::build_index( $parsed['paragraphs'] );
$res = $an->analyze( '<p>As the document puts it, ' . $html . ' That is the point.</p>', array(), function () use ( $idx ) { return $idx; } );
check( '5b the matcher takes the inline quotation as a typed, correct cite', 1 === count( $res['quotes'] ) && 'high' === $res['quotes'][0]['status'] && array( 3 ) === $res['quotes'][0]['best']['locators'], json_encode( $res['quotes'] ) );

// 5c. A paragraph that itself quotes ("is against the will of God") is still one quotation, with its cite attached.
$nested = "Whoever claims the cloth alone has misunderstood the loom, and the pattern \xE2\x80\x9Cbelongs to no one hand\xE2\x80\x9D, as the old weavers said. Teachers of the weaving craft insist that a single thread proves nothing until it is drawn through many others, \xE2\x80\x9Cand that the pattern belongs to no one\xE2\x80\x9D.";
$p2   = array( 'doc' => 'test-document', 'title' => 'Test Document', 'short' => 'TD', 'locator' => 3, 'text' => $nested, 'link' => 'https://www.vatican.va/x' );
$h2   = AF_Quote::render_inline( $p2 );
check( '5c inner double quotation marks become single ones', false === strpos( $h2, "\xE2\x80\x9Cbelongs" ) && false !== strpos( $h2, "\xE2\x80\x98belongs" ) && 1 === substr_count( $h2, '&ldquo;' ), $h2 );
$parsed2 = AF_Parser::parse( '<html><body><p>1. x one two three.</p><p>2. y one two three.</p><p>3. ' . $nested . '</p></body></html>' );
$idx2 = AF_Matcher::build_index( $parsed2['paragraphs'] );
$res2 = $an->analyze( '<p>Here ' . $h2 . ' Then more.</p>', array(), function () use ( $idx2 ) { return $idx2; } );
check( '5d the nested-quote paragraph is one quotation, high, cite attached', 1 === count( $res2['quotes'] ) && 'high' === $res2['quotes'][0]['status'], json_encode( array_map( function ( $q ) { return array( $q['status'], $q['excerpt'] ); }, $res2['quotes'] ) ) );

echo $fail ? "\n$fail FAILED\n" : "\nall passed\n";
exit( $fail ? 1 : 0 );
