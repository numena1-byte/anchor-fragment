<?php
// The draft citation check: which findings are shown. Usage: php draft.php <path-to-plugin-dir>
$GLOBALS['af_plugin_dir'] = $argv[1];
require __DIR__ . '/stubs.php';
foreach ( array( 'parser', 'quote', 'graph' ) as $f ) { require AF_DIR . "includes/class-af-$f.php"; }
function add_action() {} function register_rest_route() {}
class AF_Service { static function registry() { return array( 'catechism' => array( 'title' => 'Catechism' ), 'laudato-si' => array( 'title' => 'Laudato si’' ) ); } }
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
check( 'conflict says where the words are', false !== strpos( $out['flags'][0]['message'], 'no. 2266' ) && false !== strpos( $out['flags'][0]['message'], 'no. 2267' ), $out['flags'][0]['message'] );
check( 'not found names the cited paragraph', 'not_found' === $out['flags'][1]['status'] && false !== strpos( $out['flags'][1]['message'], 'no. 12' ), $out['flags'][1]['message'] );

$res['translation'] = true;
$out = AF_Draft::flags_from( $res );
check( 'a translation is not compared', 1 === count( $out['flags'] ) && 'conflict' === $out['flags'][0]['status'] && '' !== $out['note'], json_encode( $out ) );

echo $fail ? "\n$fail FAILED\n" : "\nall passed\n";
exit( $fail ? 1 : 0 );
