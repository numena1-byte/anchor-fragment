<?php
// Related citations: ranking and labels. Usage: php related.php <path-to-plugin-dir>. Invented rows only.
$GLOBALS['af_plugin_dir'] = $argv[1];
define( 'AF_TEST', true );
require __DIR__ . '/stubs.php';
require AF_DIR . 'includes/class-af-related.php';

function e( $p, $doc, $loc, $author = 1 ) { return array( 'post_id' => $p, 'doc' => $doc, 'loc' => $loc, 'author' => $author ); }
$mine = array( 'aa:1', 'aa:2', 'cc:7' );
$rows = array(
	e( 10, 'aa', 1 ), e( 10, 'aa', 2 ),                 // shares two texts
	e( 11, 'cc', 7, 2 ),                                // shares one rare text, other author
	e( 12, 'aa', 1, 2 ), e( 13, 'aa', 1 ), e( 14, 'aa', 1 ), e( 15, 'aa', 1 ), // aa:1 is common
	e( 16, 'zz', 9 ),                                   // shares nothing
);
$r = AF_Related::rank( $mine, $rows );
check( '1 posts sharing nothing are left out', ! in_array( 16, array_column( $r, 'post_id' ), true ) );
check( '2 more shared texts rank higher', 10 === $r[0]['post_id'] && array( 'aa:2', 'aa:1' ) === $r[0]['shared'], json_encode( $r[0] ) );
check( '3 a rare shared text outranks a very common one', array_search( 11, array_column( $r, 'post_id' ) ) < array_search( 12, array_column( $r, 'post_id' ) ), json_encode( array_column( $r, 'post_id' ) ) );
check( '4 shared texts are listed rarest first', 'aa:2' === $r[0]['shared'][0] );
$a = AF_Related::rank( $mine, $rows, 8, 2 );
check( '5 author scope keeps only that author, ranked the same way', array( 11, 12 ) === array_column( $a, 'post_id' ), json_encode( $a ) );
check( '6 the limit applies', 2 === count( AF_Related::rank( $mine, $rows, 2 ) ) );
check( '7 no texts, no posts', array() === AF_Related::rank( array(), $rows ) );
$reg = array( 'aa' => array( 'title' => 'First Letter', 'short' => 'FL' ), 'bb' => array( 'title' => 'Second Charter' ) );
check( '8 labels use the short name, else the title', 'FL 12' === AF_Related::label( 'aa:12', $reg ) && 'Second Charter 3' === AF_Related::label( 'bb:3', $reg ) && 'zz 4' === AF_Related::label( 'zz:4', $reg ) );
$bd = AF_Related::by_document( array( 'aa:30', 'bb:2', 'aa:5', 'aa:31' ) );
check( '9 cited documents: most texts first, texts in order', array( 'aa', 'bb' ) === array_keys( $bd ) && array( 5, 30, 31 ) === $bd['aa'], json_encode( $bd ) );
echo $fail ? "\n$fail FAILED\n" : "\nall passed\n";
exit( $fail ? 1 : 0 );
