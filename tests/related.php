<?php
// Related citations: ranking and labels. Usage: php related.php <path-to-plugin-dir>. Invented rows only.
$GLOBALS['af_plugin_dir'] = $argv[1];
define( 'AF_TEST', true );
require __DIR__ . '/stubs.php';
require AF_DIR . 'includes/class-af-related.php';

function e( $p, $doc, $loc, $author = 1 ) { return array( 'post_id' => $p, 'doc' => $doc, 'loc' => $loc, 'author' => $author ); }
$mine = array( 'aa:1', 'aa:2', 'cc:7', 'dd:5' );
$rows = array(
	e( 10, 'aa', 1 ), e( 10, 'aa', 2 ),                 // shares two texts
	e( 11, 'cc', 7, 2 ),                                // shares one rare text (only 3 posts cite cc:7), other author
	e( 12, 'aa', 1, 2 ),                                // shares only aa:1, which many posts cite
	e( 13, 'cc', 7 ), e( 14, 'cc', 7 ),                 // other posts on cc:7: one big, one small
	e( 15, 'dd', 5 ), e( 16, 'dd', 5 ),                 // dd:5: same size, one also cites the same document (cc) elsewhere
	e( 99, 'zz', 9 ),                                   // shares nothing
);
for ( $p = 20; $p <= 40; $p++ ) { $rows[] = e( $p, 'aa', 1 ); } // aa:1 is cited by 23 other posts
$profiles = array(
	10 => array( 'aa' => 2 ),
	11 => array( 'cc' => 1 ),
	12 => array( 'aa' => 1 ),
	13 => array( 'cc' => 1, 'ee' => 40 ),               // cites 41 texts, shares one
	14 => array( 'cc' => 1, 'ee' => 3 ),                // cites 4 texts, shares one
	15 => array( 'dd' => 1, 'ee' => 3 ),
	16 => array( 'dd' => 1, 'aa' => 3 ),                // overlaps the document of this post's texts (aa)
);
$r  = AF_Related::rank( $mine, $rows, $profiles );
$id = array_column( $r, 'post_id' );
check( '1 posts sharing nothing are left out', ! in_array( 99, $id, true ) );
check( '2 one shared text is not enough when it is under half of what this post cites', ! in_array( 12, $id, true ) && ! in_array( 20, $id, true ) && ! in_array( 11, $id, true ), json_encode( $id ) );
check( '3 two shared texts rank first, rarest first within the post', 10 === $r[0]['post_id'] && array( 'aa:2', 'aa:1' ) === $r[0]['shared'], json_encode( $r[0] ) );
$small = AF_Related::rank( array( 'cc:7', 'aa:2' ), $rows, $profiles );
check( '4 one shared text qualifies when it is at least half of what this post cites', in_array( 11, array_column( $small, 'post_id' ), true ) );
$sid = array_column( $small, 'post_id' );
check( '5 a short post sharing a text is closer than a long post sharing the same one', array_search( 14, $sid ) < array_search( 13, $sid ), json_encode( $sid ) );
$dd = AF_Related::rank( array( 'dd:5', 'aa:2' ), $rows, $profiles );
$did = array_column( $dd, 'post_id' );
check( '6 citing the same documents lifts a post', array_search( 16, $did ) < array_search( 15, $did ), json_encode( $dd ) );
$a = AF_Related::rank( array( 'cc:7', 'aa:2' ), $rows, $profiles, 8, 2 );
check( '7 author scope keeps only that author, ranked the same way', array( 11 ) === array_column( $a, 'post_id' ), json_encode( $a ) );
check( '8 the limit applies', 2 === count( AF_Related::rank( array( 'cc:7', 'aa:2' ), $rows, $profiles, 2 ) ) );
check( '9 no texts, no posts', array() === AF_Related::rank( array(), $rows ) );
$reg = array( 'aa' => array( 'title' => 'First Letter', 'short' => 'FL' ), 'bb' => array( 'title' => 'Second Charter' ) );
check( '10 labels use the short name, else the title', 'FL 12' === AF_Related::label( 'aa:12', $reg ) && 'Second Charter 3' === AF_Related::label( 'bb:3', $reg ) && 'zz 4' === AF_Related::label( 'zz:4', $reg ) );
$bd = AF_Related::by_document( array( 'aa:30', 'bb:2', 'aa:5', 'aa:31' ) );
check( '11 cited documents: most texts first, texts in order', array( 'aa', 'bb' ) === array_keys( $bd ) && array( 5, 30, 31 ) === $bd['aa'], json_encode( $bd ) );
echo $fail ? "\n$fail FAILED\n" : "\nall passed\n";
exit( $fail ? 1 : 0 );
