<?php
// Related citations: ranking and labels. Usage: php related.php <path-to-plugin-dir>. Invented rows only.
$GLOBALS['af_plugin_dir'] = $argv[1];
define( 'AF_TEST', true );
require __DIR__ . '/stubs.php';
require AF_DIR . 'includes/class-af-related.php';

function e( $p, $doc, $loc, $author = 1, $date = '2024-01-01' ) { return array( 'post_id' => $p, 'doc' => $doc, 'loc' => $loc, 'author' => $author, 'date' => $date ); }
$mine = array( 'aa:1', 'aa:2', 'cc:7' );
$rows = array(
	e( 10, 'aa', 1 ), e( 10, 'aa', 2 ), e( 10, 'cc', 7 ),                 // shares all three
	e( 11, 'aa', 1, 2 ), e( 11, 'aa', 2, 2 ),                             // shares two, other author
	e( 12, 'aa', 1, 1, '2023-01-01' ), e( 12, 'aa', 2, 1, '2023-01-01' ), // shares the same two as 11, older
	e( 13, 'cc', 7 ),                                                     // one text of three: under half
	e( 99, 'zz', 9 ),                                                     // shares nothing
);
for ( $p = 20; $p <= 40; $p++ ) { $rows[] = e( $p, 'aa', 1 ); }           // aa:1 is cited by many other posts
$r  = AF_Related::rank( $mine, $rows );
$id = array_column( $r, 'post_id' );
check( '1 posts sharing nothing are left out', ! in_array( 99, $id, true ) );
check( '2 one shared text is not enough when it is under half of what this post cites', ! in_array( 13, $id, true ) && ! in_array( 20, $id, true ), json_encode( $id ) );
check( '3 the post sharing most of this post\'s citing ranks first', 10 === $r[0]['post_id'] && 1.0 === $r[0]['score'], json_encode( $r[0] ) );
check( '4 equal scores: newest first', array( 11, 12 ) === array_slice( $id, 1, 2 ) && $r[1]['score'] === $r[2]['score'], json_encode( $r ) );
check( '5 shared texts are listed rarest first', 'cc:7' === $r[0]['shared'][0] && 'aa:1' === $r[0]['shared'][2], json_encode( $r[0]['shared'] ) );
$one = AF_Related::rank( array( 'cc:7' ), $rows );
check( '6 a post that cites a single text is related to the posts citing it', array( 13, 10 ) === array_column( $one, 'post_id' ), json_encode( $one ) );
$a = AF_Related::rank( $mine, $rows, 8, 2 );
check( '7 author scope keeps only that author, ranked the same way', array( 11 ) === array_column( $a, 'post_id' ), json_encode( $a ) );
check( '8 the limit applies', 2 === count( AF_Related::rank( $mine, $rows, 2 ) ) );
check( '9 no texts, no posts', array() === AF_Related::rank( array(), $rows ) );
$big = AF_Related::rank( array( 'aa:1', 'aa:2' ), array( e( 50, 'aa', 1 ), e( 50, 'aa', 2 ), e( 51, 'aa', 1 ), e( 51, 'aa', 2 ) ) );
check( '10 the other post\'s own size does not matter', $big[0]['score'] === $big[1]['score'] );
$reg = array( 'aa' => array( 'title' => 'First Letter', 'short' => 'FL' ), 'bb' => array( 'title' => 'Second Charter' ) );
check( '11 labels use the short name, else the title', 'FL 12' === AF_Related::label( 'aa:12', $reg ) && 'Second Charter 3' === AF_Related::label( 'bb:3', $reg ) && 'zz 4' === AF_Related::label( 'zz:4', $reg ) );
$bd = AF_Related::by_document( array( 'aa:30', 'bb:2', 'aa:5', 'aa:31' ) );
check( '12 cited documents: most texts first, texts in order', array( 'aa', 'bb' ) === array_keys( $bd ) && array( 5, 30, 31 ) === $bd['aa'], json_encode( $bd ) );
echo $fail ? "\n$fail FAILED\n" : "\nall passed\n";
exit( $fail ? 1 : 0 );
