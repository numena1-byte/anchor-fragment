<?php
// The draft citation check: which findings are shown. Usage: php draft.php <path-to-plugin-dir>
$GLOBALS['af_plugin_dir'] = $argv[1];
require __DIR__ . '/stubs.php';
foreach ( array( 'parser', 'quote', 'graph' ) as $f ) { require AF_DIR . "includes/class-af-$f.php"; }
function add_action() {} function register_rest_route() {}
class AF_Service { static function registry() { return array( 'catechism' => array( 'title' => 'Catechism of the Catholic Church', 'short' => 'CCC' ), 'laudato-si' => array( 'title' => 'Laudato si’', 'short' => 'LS' ) ); } }
require AF_DIR . 'includes/class-af-draft.php';

function q( $i, $status, $best, $typed ) {
	return array( 'i' => $i, 'hash' => 'h' . $i, 'excerpt' => "quote $i", 'words' => 30, 'status' => $status, 'best' => $best, 'alt' => array(), 'typed' => $typed );
}
$t = function ( $doc, $loc ) { return array( 'doc' => $doc, 'loc' => array( $loc ), 'indexed' => true, 'attached' => true ); };

$res = array( 'quotes' => array(
	q( 1, 'high', array( 'doc' => 'catechism', 'locators' => array( 2267 ), 'coverage' => 1 ), array( $t( 'catechism', 2267 ) ) ),
	q( 2, 'conflict', array( 'doc' => 'catechism', 'locators' => array( 2266 ), 'coverage' => 1 ), array( $t( 'catechism', 2267 ) ) ),
	q( 3, 'no_match', null, array( $t( 'laudato-si', 12 ) ) ),
	q( 4, 'low', array( 'doc' => 'catechism', 'locators' => array( 10 ), 'coverage' => 1 ), array() ),
	q( 5, 'ambiguous', array( 'doc' => 'catechism', 'locators' => array( 10 ), 'coverage' => 1 ), array() ),
	q( 6, 'no_match', null, array( array( 'doc' => 'catechism', 'loc' => array( 5 ), 'indexed' => true, 'attached' => false ) ) ),
	q( 7, 'no_match', null, array( array( 'doc' => 'catechism', 'loc' => array( 5 ), 'indexed' => false, 'attached' => true ) ) ),
), 'summary' => array(), 'post_id' => 0, 'translation' => false );

$out = AF_Draft::flags_from( $res );
check( 'all quotations counted', 7 === $out['checked'] );
check( 'only the conflict and the not-found are flagged', 2 === count( $out['flags'] ), json_encode( $out['flags'] ) );
check( 'a wrong cite is headed by its anchor and called "Wrong citation"', 'CCC 2267' === $out['flags'][0]['anchor'] && 'Wrong citation' === $out['flags'][0]['label'], json_encode( $out['flags'][0] ) );
check( 'it says where the words are', array( 'CCC 2266' ) === $out['flags'][0]['found'], json_encode( $out['flags'][0] ) );
check( 'words found nowhere are headed by the anchor and called "Citation not found"', 'Laudato si’ 12' === $out['flags'][1]['anchor'] && 'Citation not found' === $out['flags'][1]['label'] && array() === $out['flags'][1]['found'], json_encode( $out['flags'][1] ) );

$res['translation'] = true;
$out = AF_Draft::flags_from( $res );
check( 'a translation is not compared', 1 === count( $out['flags'] ) && 'conflict' === $out['flags'][0]['status'] && '' !== $out['note'], json_encode( $out ) );

// A cite for a document we do not have, on words that are in one of ours.
$lowq = function ( $i, $cite ) { $x = q( $i, 'low', array( 'doc' => 'laudato-si', 'locators' => array( 7 ), 'coverage' => 1 ), array() ); $x['cite'] = $cite; return $x; };
$res2 = array( 'quotes' => array( $lowq( 1, '(Veritatis Splendor 20)' ), $lowq( 2, '[1]' ), $lowq( 3, '' ), $lowq( 4, 'https://example.org/doc/20' ), $lowq( 5, 'Ibid.' ) ), 'summary' => array(), 'post_id' => 0, 'translation' => false );
$o2 = AF_Draft::flags_from( $res2 );
check( 'a cite we cannot read, on words found in our documents, is a wrong citation', 1 === count( $o2['flags'] ) && 'Veritatis Splendor 20' === $o2['flags'][0]['anchor'] && 'Wrong citation' === $o2['flags'][0]['label'] && array( 'Laudato si’ 7' ) === $o2['flags'][0]['found'], json_encode( $o2['flags'] ) );

echo $fail ? "\n$fail FAILED\n" : "\nall passed\n";
exit( $fail ? 1 : 0 );
