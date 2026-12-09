<?php
// Citation views: what the page draws, from the graph's edges. Usage: php views.php <path-to-plugin-dir>. Invented rows only.
$GLOBALS['af_plugin_dir'] = $argv[1];
define( 'AF_TEST', true );
require __DIR__ . '/stubs.php';
require AF_DIR . 'includes/class-af-views.php';

$reg = array(
	'aa' => array( 'title' => 'First Letter', 'short' => 'FL', 'expected_count' => 10 ),
	'bb' => array( 'title' => 'Second Charter', 'short' => '', 'expected_count' => 5 ),
	'cc' => array( 'title' => 'Third Note', 'short' => 'TN', 'expected_count' => 3 ),
);
function r( $post, $doc, $loc, $yr, $title = null ) { return array( 'post_id' => $post, 'doc' => $doc, 'loc' => $loc, 'title' => $title ?? "Post $post", 'yr' => $yr ); }
$rows = array(
	r( 1, 'aa', 3, 2020 ), r( 1, 'aa', 4, 2020 ), r( 1, 'bb', 2, 2020 ),
	r( 2, 'aa', 3, 2021 ), r( 2, 'bb', 2, 2021 ),
	r( 3, 'aa', 3, 2021 ), r( 3, 'cc', 1, 2021 ),
	r( 4, 'bb', 5, 2022 ),
);
$v = AF_Views::compute( $rows, $reg );

check( '1 posts and paragraphs counted once each', 4 === $v['posts'] && 5 === $v['paragraphs'], json_encode( array( $v['posts'], $v['paragraphs'] ) ) );
$bd = array_column( $v['by_doc'], null, 'doc' );
check( '2 posts per document, most cited first', 'aa' === $v['by_doc'][0]['doc'] && 3 === $bd['aa']['posts'] && 3 === $bd['bb']['posts'] && 1 === $bd['cc']['posts'] && 2 === $bd['aa']['paragraphs'], json_encode( $v['by_doc'] ) );
check( '3 documents are labelled by their registry id, which is unique', 'bb' === $bd['bb']['label'] && 'aa' === $bd['aa']['label'] );
check( '4 years in order, with posts per document', array( 2020, 2021, 2022 ) === $v['by_year']['years'], json_encode( $v['by_year']['years'] ) );
$ser = array_column( $v['by_year']['series'], 'values', 'doc' );
check( '5 posts per year by document', array( 1, 2, 0 ) === $ser['aa'] && array( 1, 1, 1 ) === $ser['bb'] && array( 0, 1, 0 ) === $ser['cc'], json_encode( $ser ) );
$heat = array_column( $v['heat'], null, 'doc' );
check( '6 heat: a cell per cited paragraph, the document length from the registry', 3 === $heat['aa']['cells'][3] && 1 === $heat['aa']['cells'][4] && 10 === $heat['aa']['count'] && 2 === $heat['aa']['cited'], json_encode( $heat['aa'] ) );
check( '7 heat strip is as long as the highest cited paragraph if the registry is shorter', 5 === $heat['bb']['count'] );
check( '8 top paragraphs: aa 3 is cited by 3 posts and comes first, with its posts listed newest first', 'aa:3' === $v['top'][0]['key'] && 3 === $v['top'][0]['posts'] && array( 3, 2, 1 ) === array_column( $v['top'][0]['list'], 'id' ), json_encode( $v['top'][0] ) );
check( '9 a tie keeps a stable order (document, then paragraph)', 'bb:2' === $v['top'][1]['key'] && 2 === $v['top'][1]['posts'], json_encode( array_column( $v['top'], 'key' ) ) );
$de = array();
foreach ( $v['doc_network']['edges'] as $e ) { $de[ $e['a'] . '|' . $e['b'] ] = $e['posts']; }
check( '10 documents cited together: aa and bb in posts 1 and 2, aa and cc in post 3', array( 'aa|bb' => 2, 'aa|cc' => 1 ) === $de, json_encode( $de ) );
$pe = array();
foreach ( $v['para_network']['edges'] as $e ) { $pe[ $e['a'] . '|' . $e['b'] ] = $e['posts']; }
check( '11 paragraphs cited together: aa:3 with bb:2 in two posts', 2 === ( $pe['aa:3|bb:2'] ?? 0 ) && 1 === ( $pe['aa:3|cc:1'] ?? 0 ) && 1 === ( $pe['aa:3|aa:4'] ?? 0 ), json_encode( $pe ) );
check( '12 no edge ties a paragraph to itself or twice', ! isset( $pe['aa:3|aa:3'] ) && 6 >= count( $pe ) );
$e = AF_Views::compute( array(), $reg );
check( '13 an empty graph gives empty views, not errors', 0 === $e['posts'] && array() === $e['by_doc'] && array() === $e['heat'] && array() === $e['top'] && array() === $e['by_year']['years'], json_encode( $e ) );

// What one text is cited with.
$nb = AF_Views::neighbours( $rows, 'aa', 3 );
check( '14 neighbours: found, with the posts that cite the text', $nb['found'] && 3 === $nb['text']['posts'] && array( 3, 2, 1 ) === array_column( $nb['posts'], 'id' ), json_encode( $nb['text'] ) );
$often = array_column( $nb['most_often'], null, 'key' );
check( '15 neighbours: bb:2 shares two posts, aa:4 and cc:1 one each; the text is not its own neighbour', 2 === $often['bb:2']['shared'] && 1 === $often['aa:4']['shared'] && 1 === $often['cc:1']['shared'] && ! isset( $often['aa:3'] ), json_encode( array_column( $nb['most_often'], 'shared', 'key' ) ) );
check( '16 neighbours: ranked by posts shared, ties by lift then document and text', 'bb:2' === $nb['most_often'][0]['key'], json_encode( array_column( $nb['most_often'], 'key' ) ) );
// aa:3 is in 3 of 4 posts, bb:2 in 2 posts, shared 2: lift = 2 x 4 / (3 x 2) = 1.3; cc:1 in 1 post, shared 1: 1 x 4 / (3 x 1) = 1.3.
check( '17 neighbours: lift is shared x all posts / (posts of each)', 1.3 === $often['bb:2']['lift'] && 1.3 === $often['cc:1']['lift'], json_encode( array_column( $nb['most_often'], 'lift', 'key' ) ) );
check( '18 neighbours: "most distinctive" leaves out companions seen together only once', array( 'bb:2' ) === array_column( $nb['most_distinctive'], 'key' ), json_encode( array_column( $nb['most_distinctive'], 'key' ) ) );
check( '19 neighbours: the shared posts are listed for each companion, newest first', array( 2, 1 ) === array_column( $often['bb:2']['list'], 'id' ), json_encode( $often['bb:2']['list'] ) );
check( '20 neighbours: documents cited alongside, by posts', array( array( 'doc' => 'bb', 'posts' => 2 ), array( 'doc' => 'aa', 'posts' => 1 ), array( 'doc' => 'cc', 'posts' => 1 ) ) === $nb['by_doc'], json_encode( $nb['by_doc'] ) );
$nf = AF_Views::neighbours( $rows, 'aa', 99 );
check( '21 neighbours: a text nobody cites is not found, and nothing breaks', ! $nf['found'] && array() === $nf['most_often'] && 0 === $nf['text']['posts'] );
check( '22 compute lists every cited text for the picker, most cited first', 5 === count( $v['texts'] ) && 'aa:3' === $v['texts'][0]['key'] && 'aa 3' === $v['texts'][0]['label'], json_encode( array_column( $v['texts'], 'key' ) ) );

// Topics from tags. Alpha (tag 20): ten posts citing aa:1, three of them also bb:2. Beta (21): eight posts citing cc:1. Five untagged posts cite aa:1. Gamma (22): two of the Alpha posts.
$rows2  = array();
$terms2 = array();
for ( $p = 101; $p <= 110; $p++ ) { $rows2[] = r( $p, 'aa', 1, 2020 ); $terms2[ $p ][] = array( 'id' => 20, 'name' => 'Alpha' ); }
for ( $p = 101; $p <= 103; $p++ ) { $rows2[] = r( $p, 'bb', 2, 2020 ); }
for ( $p = 101; $p <= 102; $p++ ) { $terms2[ $p ][] = array( 'id' => 22, 'name' => 'Gamma' ); }
for ( $p = 201; $p <= 208; $p++ ) { $rows2[] = r( $p, 'cc', 1, 2021 ); $terms2[ $p ][] = array( 'id' => 21, 'name' => 'Beta' ); }
for ( $p = 301; $p <= 305; $p++ ) { $rows2[] = r( $p, 'aa', 1, 2022 ); }
$tp = AF_Views::topics( $rows2, $terms2 );
check( '23 topics: the picker offers tags with at least 3 posts, most posts first', array( 'Alpha', 'Beta' ) === array_column( $tp['tags'], 'name' ) && 10 === $tp['tags'][0]['posts'], json_encode( $tp['tags'] ) );
check( '24 topics: grid columns are the documents, most cited first', array( 'aa', 'cc', 'bb' ) === $tp['matrix']['docs'], json_encode( $tp['matrix']['docs'] ) );
$gr = array_column( $tp['matrix']['rows'], null, 'name' );
check( '25 topics: grid cells count the posts under the tag that cite each document; a tag under 8 posts has no row', array( 'aa' => 10, 'bb' => 3 ) === $gr['Alpha']['cells'] && array( 'cc' => 8 ) === $gr['Beta']['cells'] && ! isset( $gr['Gamma'] ), json_encode( $tp['matrix']['rows'] ) );
$tc = AF_Views::topic( $rows2, $terms2, 20, 'bb' );
check( '26 topic: tag found with its posts, and the documents they cite', $tc['found'] && 'Alpha' === $tc['tag']['name'] && 10 === $tc['tag']['posts'] && array( array( 'doc' => 'aa', 'posts' => 10 ), array( 'doc' => 'bb', 'posts' => 3 ) ) === $tc['by_doc'], json_encode( $tc['by_doc'] ) );
check( '27 topic: most cited first, with share of the topic\'s posts', 'aa:1' === $tc['most_cited'][0]['key'] && 10 === $tc['most_cited'][0]['posts'] && 100 === $tc['most_cited'][0]['share'] && 'bb:2' === $tc['most_cited'][1]['key'] && 30 === $tc['most_cited'][1]['share'], json_encode( array_column( $tc['most_cited'], 'share', 'key' ) ) );
// 23 posts in all. aa:1 is cited by 15 (10 under the tag): 10 x 23 / (10 x 15) = 1.5. bb:2 by 3 (3 under the tag): 3 x 23 / (10 x 3) = 2.3.
check( '28 topic: lift is how much more often a text turns up under the tag than overall', 1.5 === $tc['most_cited'][0]['lift'] && 2.3 === $tc['most_cited'][1]['lift'], json_encode( array_column( $tc['most_cited'], 'lift', 'key' ) ) );
check( '29 topic: "most distinctive" ranks by lift', array( 'bb:2', 'aa:1' ) === array_column( $tc['most_distinctive'], 'key' ), json_encode( array_column( $tc['most_distinctive'], 'key' ) ) );
check( '30 topic: the tag\'s posts that cite the document asked for, newest first', array( 103, 102, 101 ) === array_column( $tc['posts'], 'id' ), json_encode( $tc['posts'] ) );
$tn = AF_Views::topic( $rows2, $terms2, 99 );
check( '31 topic: an unknown tag is not found, and nothing breaks', ! $tn['found'] && array() === $tn['most_cited'] );
$nt = AF_Views::neighbours( $rows2, 'aa', 1, 20, $terms2 );
check( '32 neighbours: the tags of the posts that cite the text, most common first', array( array( 'id' => 20, 'name' => 'Alpha', 'posts' => 10 ), array( 'id' => 22, 'name' => 'Gamma', 'posts' => 2 ) ) === $nt['tags'], json_encode( $nt['tags'] ) );
check( '33 compute with no tags gives an empty topics block', array() === AF_Views::compute( $rows, $reg )['topics']['tags'] && array() === AF_Views::compute( $rows, $reg )['topics']['matrix']['rows'] );

$au = array(); foreach ( array( 101, 102, 103, 104, 105, 106, 107, 108, 109, 110 ) as $p ) { $au[ $p ][] = array( 'id' => 7, 'name' => 'Ann' ); }
foreach ( array( 201, 202, 203, 204, 205, 206, 207, 208 ) as $p ) { $au[ $p ][] = array( 'id' => 8, 'name' => 'Bob' ); }
$gc = AF_Views::compute( $rows2, $reg, $terms2, array( 'authors' => $au ) );
check( '34 groups: tags as before, and a grid of authors with their own cells', 'Alpha' === $gc['groups']['tags']['matrix']['rows'][0]['name'] && array( 'Ann', 'Bob' ) === array_column( $gc['groups']['authors']['matrix']['rows'], 'name' ) && array( 'cc' => 8 ) === $gc['groups']['authors']['matrix']['rows'][1]['cells'] && array() === $gc['groups']['categories']['matrix']['rows'], json_encode( $gc['groups']['authors'] ) );
$ta = AF_Views::topic( $rows2, $au, 8 );
check( '35 topic works for an author the same way', $ta['found'] && 'Bob' === $ta['tag']['name'] && 8 === $ta['tag']['posts'] && 'cc:1' === $ta['most_cited'][0]['key'], json_encode( $ta['tag'] ) );

$ac = AF_Views::author_docs( $rows2, $au );
check( '36 author clouds: posts per document for each author with enough posts, most posts first', array( 'Ann', 'Bob' ) === array_column( $ac, 'name' ) && array( array( 'doc' => 'aa', 'posts' => 10 ), array( 'doc' => 'bb', 'posts' => 3 ) ) === $ac[0]['docs'] && array( array( 'doc' => 'cc', 'posts' => 8 ) ) === $ac[1]['docs'], json_encode( $ac ) );
check( '37 compute carries the author clouds, empty without authors', array() === AF_Views::compute( $rows, $reg )['authors_cloud'] );

echo $fail ? "\n$fail FAILED\n" : "\nall passed\n";
exit( $fail ? 1 : 0 );
