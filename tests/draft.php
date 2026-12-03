<?php
// The draft citation check: which findings are shown. Usage: php draft.php <path-to-plugin-dir>
$GLOBALS['af_plugin_dir'] = $argv[1];
require __DIR__ . '/stubs.php';
foreach ( array( 'parser', 'quote', 'graph' ) as $f ) { require AF_DIR . "includes/class-af-$f.php"; }
function add_action() {} function register_rest_route() {}
class AF_Service { static function registry() { return array( 'catechism' => array( 'title' => 'Catechism of the Catholic Church', 'short' => 'CCC' ), 'laudato-si' => array( 'title' => 'Laudato si’', 'short' => 'LS' ) ); } }
require AF_DIR . 'includes/class-af-draft.php';
AF_Draft::$show_uncited = true; // the tests below cover the rule; it is switched off by default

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
$kinds = array_map( function ( $f ) { return $f['status']; }, $out['flags'] );
sort( $kinds );
check( 'the conflict, the not-found and the uncited quotation are flagged', array( 'conflict', 'not_found', 'uncited' ) === $kinds, json_encode( $kinds ) );
check( 'an uncited quotation is headed by where its words are', 'uncited' === $out['flags'][2]['status'] && 'CCC 10' === $out['flags'][2]['anchor'] && 'Uncited quotation' === $out['flags'][2]['label'], json_encode( $out['flags'][2] ) );
check( 'not found asks whether it is a translation or a paraphrase', false !== strpos( $out['flags'][1]['ask'], 'translation or a paraphrase' ) );
check( 'a wrong cite is headed by its anchor and called "Wrong citation"', 'CCC 2267' === $out['flags'][0]['anchor'] && 'Wrong citation' === $out['flags'][0]['label'], json_encode( $out['flags'][0] ) );
check( 'it says where the words are', array( 'CCC 2266' ) === $out['flags'][0]['found'], json_encode( $out['flags'][0] ) );
check( 'words found nowhere are headed by the anchor and called "Cited text not found"', 'Laudato si’ 12' === $out['flags'][1]['anchor'] && 'Cited text not found' === $out['flags'][1]['label'] && array() === $out['flags'][1]['found'], json_encode( $out['flags'][1] ) );

$res['translation'] = true;
$out = AF_Draft::flags_from( $res );
check( 'a translation is not compared', 2 === count( $out['flags'] ) && 'conflict' === $out['flags'][0]['status'] && '' !== $out['note'], json_encode( $out ) );

// A cite the plugin could not read as any citation: a document outside the registry, or a paragraph number the document does not have.
class FakeAn { function names_in( $t ) { return false !== stripos( $t, 'laudato' ) ? array( 'laudato-si' ) : array(); } function doc_max( $id ) { return 246; } }
$cq = function ( $i, $status, $cite, $best = true ) {
	$x = q( $i, $status, $best ? array( 'doc' => 'laudato-si', 'locators' => array( 7 ), 'coverage' => 1 ) : null, array() );
	$x['cite'] = $cite;
	return $x;
};
$res2 = array( 'quotes' => array(
	$cq( 1, 'low', '(Veritatis Splendor 20)' ),
	$cq( 2, 'low', '[1]' ),
	$cq( 3, 'low', '' ),
	$cq( 4, 'low', 'https://example.org/doc/20' ),
	$cq( 5, 'low', 'Ibid.' ),
	$cq( 6, 'no_match', 'Code of Canon Law 1055', false ),
	$cq( 7, 'low', 'Laudato si 999' ),
	$cq( 8, 'low', 'Laudato si’, 2015' ),
	$cq( 10, 'medium', 'Laudato si 888' ),
	$cq( 9, 'high', 'Veritatis Splendor 20' ),
	$cq( 11, 'partial', 'Laudato si 99999', false ),
), 'summary' => array(), 'post_id' => 0, 'translation' => false );
$res2['quotes'][ count( $res2['quotes'] ) - 1 ]['typed'] = array( array( 'doc' => 'amoris-laetitia', 'loc' => array( 302 ), 'indexed' => true, 'attached' => false ) );
$o2 = AF_Draft::flags_from( $res2, new FakeAn() );
$by = array(); foreach ( $o2['flags'] as $f ) { $by[ $f['anchor'] ] = $f; }
check( 'a cite for a document we do not have is "Cited document not in Registry", with where the words are', isset( $by['Veritatis Splendor 20'] ) && 'Cited document not in Registry' === $by['Veritatis Splendor 20']['label'] && array( 'Laudato si’ 7' ) === $by['Veritatis Splendor 20']['found'], json_encode( $o2['flags'] ) );
check( 'a cite of its own is still checked when the only cite read is one borrowed from the text before it', isset( $by['Laudato si 99999'] ) && 'Cited paragraph does not exist' === $by['Laudato si 99999']['label'], json_encode( $o2['flags'] ) );
check( 'so is one whose words are found nowhere', isset( $by['Code of Canon Law 1055'] ) && 'Cited document not in Registry' === $by['Code of Canon Law 1055']['label'] && array() === $by['Code of Canon Law 1055']['found'] );
check( 'a registry document with a paragraph it does not have', isset( $by['Laudato si 999'] ) && 'Cited paragraph does not exist' === $by['Laudato si 999']['label'] );
check( 'a number past the last paragraph is flagged even when the words were placed by the document named', isset( $by['Laudato si 888'] ) );
check( 'a footnote marker, ibid, a link, a year and an already-read cite are not flagged as cites (a quote with no cite is uncited)', 6 === count( $o2['flags'] ), json_encode( array_keys( $by ) ) );
$oldq = q( 1, 'high', array( 'doc' => 'catechism', 'locators' => array( 2267 ), 'coverage' => 1 ), array( $t( 'catechism', 2267 ) ) );
$o3 = AF_Draft::flags_from( array( 'quotes' => array( $oldq ), 'summary' => array(), 'post_id' => 0, 'translation' => false ), null, array( $oldq['hash'] => array( 'doc' => 'catechism', 'locator' => 2267, 'label' => 'second edition (1997)' ) ) );
check( 'words that are an earlier wording are flagged as old wording', 1 === count( $o3['flags'] ) && 'Old wording' === $o3['flags'][0]['label'] && 'CCC 2267' === $o3['flags'][0]['anchor'], json_encode( $o3['flags'] ) );

// The answer to "is this a translation or a paraphrase?" hides that flag, and a flag carries what is needed to answer it.
$nf = AF_Draft::flags_from( array( 'quotes' => array( q( 3, 'no_match', null, array( $t( 'laudato-si', 12 ) ) ) ), 'summary' => array(), 'post_id' => 0, 'translation' => false ) );
check( 'a not-found flag can be answered', 1 === count( $nf['flags'] ) && 'h3' === $nf['flags'][0]['hash'] && 'laudato-si' === $nf['flags'][0]['doc'] && 12 === $nf['flags'][0]['loc'] && false !== strpos( $nf['flags'][0]['ask'], 'translation or a paraphrase' ), json_encode( $nf['flags'] ) );
$ans = AF_Draft::flags_from( array( 'quotes' => array( q( 3, 'no_match', null, array( $t( 'laudato-si', 12 ) ) ) ), 'summary' => array(), 'post_id' => 0, 'translation' => false ), null, array(), array( 'h3|laudato-si|12' => 'yes' ) );
check( 'once answered, it is no longer flagged', 0 === count( $ans['flags'] ), json_encode( $ans['flags'] ) );

// A cite carried over from the quotation before it is a guess, not the author's cite.
$soft = array( 'doc' => 'laudato-si', 'loc' => array( 12 ), 'indexed' => true, 'soft' => true );
$sc = q( 1, 'conflict', array( 'doc' => 'catechism', 'locators' => array( 2267 ), 'coverage' => 1 ), array( $soft ) ); $sc['cite'] = '';
$sn = q( 2, 'no_match', null, array( $soft ) ); $sn['cite'] = '';
$st = q( 3, 'too_short', null, array( $t( 'catechism', 2267 ) ) ); $st['cite'] = '(CCC 2267)';
$sl = q( 4, 'low', array( 'doc' => 'catechism', 'locators' => array( 10 ), 'coverage' => 1 ), array() ); $sl['cite'] = ''; $sl['around'] = array( 'before' => '', 'after' => '[1] Some footnote text' );
$o4 = AF_Draft::flags_from( array( 'quotes' => array( $sc, $sn, $st, $sl ), 'summary' => array(), 'post_id' => 0, 'translation' => false ) );
$k4 = array_map( function ( $f ) { return $f['status'] . ':' . $f['anchor']; }, $o4['flags'] );
check( 'a guessed cite that the words do not bear out makes it an uncited quotation, not a wrong citation', array( 'uncited:CCC 2267' ) === $k4, json_encode( $k4 ) );
check( 'a quotation too short to place is not "not found", a guessed cite on unmatched words says nothing, and a note marker means the cite is in a note', 1 === count( $o4['flags'] ) );
$o5 = AF_Draft::flags_from( array( 'quotes' => array( $sl ), 'summary' => array(), 'post_id' => 0, 'translation' => false, 'has_notes' => true ) );
$sl2 = $sl; $sl2['around']['after'] = '';
$o6 = AF_Draft::flags_from( array( 'quotes' => array( $sl2 ), 'summary' => array(), 'post_id' => 0, 'translation' => false, 'has_notes' => true ) );
check( 'with note markers in the draft an uncited quotation says a cite in a note cannot be seen', 1 === count( $o6['flags'] ) && false !== strpos( $o6['flags'][0]['detail'], 'cite in a note cannot be seen' ), json_encode( $o6['flags'] ) );

AF_Draft::$show_uncited = false;
$off = AF_Draft::flags_from( array( 'quotes' => array( $sl2 ), 'summary' => array(), 'post_id' => 0, 'translation' => false ) );
check( 'an uncited quotation is not listed by default', 0 === count( $off['flags'] ), json_encode( $off['flags'] ) );

// "Wording differs": a near match against the cited paragraph, with a short stretch that is not in it.
$wq = function ( $i, $status, array $w ) {
	$x = q( $i, $status, array( 'doc' => 'laudato-si', 'locators' => array( 12 ), 'coverage' => 0.4 ), array( array( 'doc' => 'laudato-si', 'loc' => array( 12 ), 'indexed' => true, 'attached' => true ) ) );
	$x['wording'] = $w + array( 'judged' => 14, 'matched' => 12, 'coverage' => 0.857, 'differing' => 2, 'stretches' => array( array( 'speghetti', 'monster' ) ), 'runs' => 4, 'doc' => 'laudato-si', 'loc' => 12 );
	return $x;
};
$r7 = array( 'quotes' => array( $wq( 1, 'partial', array() ), $wq( 2, 'partial', array( 'coverage' => 0.6, 'matched' => 8, 'differing' => 6, 'stretches' => array( array( 'a', 'b' ), array( 'c', 'd' ), array( 'e' ), array( 'f' ) ) ) ), $wq( 3, 'partial', array( 'judged' => 9 ) ), $wq( 6, 'partial', array( 'coverage' => 0.6, 'matched' => 7 ) ), $wq( 4, 'high', array() ), $wq( 5, 'partial', array( 'differing' => 0, 'stretches' => array() ) ) ), 'summary' => array(), 'post_id' => 0, 'translation' => false );
$o7 = AF_Draft::flags_from( $r7 );
$wf = array_values( array_filter( $o7['flags'], function ( $f ) { return 'wording' === $f['status']; } ) );
check( 'a near match with a short differing stretch is "Wording differs"', 1 === count( $wf ) && 'Wording differs' === $wf[0]['label'] && 'quote 1' === $wf[0]['quote'], json_encode( $o7['flags'] ) );
check( 'it names the words, asks the translation question and carries what is needed to answer it', false !== strpos( $wf[0]['detail'], "\u{201C}speghetti monster\u{201D}" ) && 'Is this a translation or a paraphrase?' === $wf[0]['ask'] && 'h1' === $wf[0]['hash'] && 'laudato-si' === $wf[0]['doc'] && 12 === $wf[0]['loc'] && array( 'speghetti monster' ) === $wf[0]['stretches'], json_encode( $wf[0] ) );
check( 'too many differing words or stretches, too few words judged, a match, or nothing differing: not flagged', 1 === count( $wf ) );
$o8 = AF_Draft::flags_from( $r7, null, array(), array( 'h1|laudato-si|12' => 'yes' ) );
check( 'once the author has answered, it is not shown again', 0 === count( array_filter( $o8['flags'], function ( $f ) { return 'wording' === $f['status']; } ) ) );
$r9 = $r7; $r9['translation'] = true;
$o9 = AF_Draft::flags_from( $r9 );
check( 'a draft that looks like a translation is not compared', 0 === count( array_filter( $o9['flags'], function ( $f ) { return 'wording' === $f['status']; } ) ) );
$r10 = array( 'quotes' => array( $wq( 1, 'partial', array( 'judged' => 14, 'matched' => 11, 'coverage' => 0.786, 'differing' => 3, 'stretches' => array( array( 'the', 'speghetti', 'monster' ) ) ) ) ), 'summary' => array(), 'post_id' => 0, 'translation' => false );
$o10 = AF_Draft::flags_from( $r10 );
check( 'the "speghetti monster" case (11 of 14 words in the paragraph, the end differs) is flagged', 1 === count( $o10['flags'] ) && 'Wording differs' === $o10['flags'][0]['label'], json_encode( $o10['flags'] ) );
echo $fail ? "\n$fail FAILED\n" : "\nall passed\n";
exit( $fail ? 1 : 0 );
