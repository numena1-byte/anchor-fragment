<?php
/**
 * Citation views: the graph drawn as charts and networks (Tools > Citation views).
 *
 * compute() turns the graph's edges into what the page draws: posts per document, posts per year, how often each paragraph is
 * cited, and which documents and paragraphs are cited together in the same post. It is pure, so it is tested without WordPress.
 * The page itself (assets/views.js) draws it with Chart.js and Cytoscape.js, both shipped in assets/vendor.
 *
 * @package AnchorFragment
 */

if ( ! defined( 'ABSPATH' ) && ! defined( 'AF_TEST' ) ) {
	exit;
}

class AF_Views {

	const TOP_PARAGRAPHS = 40; // Paragraphs in the paragraph network.
	const TOP_LIST       = 20; // Paragraphs in the bar chart.
	const POSTS_PER_PARA = 12; // Citing posts listed for each of them.
	const TOPIC_ROWS     = 40; // Tags in the topics grid.
	const TOPIC_DOCS     = 14; // Documents (columns) in the topics grid.
	const MIN_TAG_POSTS  = 8;  // A tag needs this many posts in the graph to get a row in the grid.
	const MIN_PICK       = 3;  // ... and this many to be offered in the topic picker.

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'add_page' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_action( 'rest_api_init', array( __CLASS__, 'register_route' ) );
	}

	/**
	 * @param array[] $rows     { post_id, doc, loc, title, yr } from AF_Graph::edge_rows().
	 * @param array   $registry id => entry (title, short, expected_count).
	 * @param array   $terms    post id => [ { id, name } ]: the tags of each post (see terms_for()). Optional.
	 * @param array   $more     Optional: 'authors' and 'categories', each post id => [ { id, name } ], grouped the same way as the tags.
	 * @return array
	 */
	public static function compute( array $rows, array $registry, array $terms = array(), array $more = array() ) {
		$posts_by_para = array(); // "doc:loc" => post id => title
		$posts_by_doc  = array(); // doc => post id => true
		$paras_by_doc  = array(); // doc => loc => post count
		$post_paras    = array(); // post id => "doc:loc" => true
		$post_docs     = array(); // post id => doc => true
		$year_docs     = array(); // yr => doc => post id => true
		foreach ( $rows as $r ) {
			$pid = (int) $r['post_id'];
			$doc = (string) $r['doc'];
			$loc = (int) $r['loc'];
			$key = $doc . ':' . $loc;
			$posts_by_para[ $key ][ $pid ] = (string) $r['title'];
			$posts_by_doc[ $doc ][ $pid ]  = true;
			$post_paras[ $pid ][ $key ]    = true;
			$post_docs[ $pid ][ $doc ]     = true;
			if ( ! empty( $r['yr'] ) ) {
				$year_docs[ (int) $r['yr'] ][ $doc ][ $pid ] = true;
			}
		}
		foreach ( $posts_by_para as $key => $posts ) {
			list( $doc, $loc ) = explode( ':', $key );
			$paras_by_doc[ $doc ][ (int) $loc ] = count( $posts );
		}
		$label = function ( $doc ) use ( $registry ) {
			// The registry id (e.g. "dei-verbum"): unique, unlike the short codes, two of which are both "DV".
			return (string) $doc;
		};

		// Posts per document.
		$docs = array();
		foreach ( $posts_by_doc as $doc => $posts ) {
			$docs[] = array(
				'doc'        => $doc,
				'label'      => $label( $doc ),
				'title'      => isset( $registry[ $doc ]['title'] ) ? (string) $registry[ $doc ]['title'] : $doc,
				'posts'      => count( $posts ),
				'paragraphs' => count( $paras_by_doc[ $doc ] ?? array() ),
			);
		}
		usort( $docs, function ( $a, $b ) {
			return $b['posts'] <=> $a['posts'] ?: strcmp( $a['doc'], $b['doc'] );
		} );

		// Posts per year, by document (the six most cited, and the rest together).
		$years = array_keys( $year_docs );
		sort( $years );
		$main = array_slice( array_column( $docs, 'doc' ), 0, 6 );
		$ser  = array();
		foreach ( $main as $doc ) {
			$ser[ $doc ] = array();
		}
		$ser['_other'] = array();
		foreach ( $years as $y ) {
			foreach ( array_keys( $ser ) as $doc ) {
				$ser[ $doc ][] = 0;
			}
			$i = count( $years ) ? array_search( $y, $years, true ) : 0;
			foreach ( $year_docs[ $y ] as $doc => $posts ) {
				$k = in_array( $doc, $main, true ) ? $doc : '_other';
				$ser[ $k ][ $i ] += count( $posts );
			}
		}
		$by_year = array( 'years' => $years, 'series' => array() );
		foreach ( $ser as $doc => $vals ) {
			if ( '_other' === $doc && 0 === array_sum( $vals ) ) {
				continue;
			}
			$by_year['series'][] = array( 'doc' => $doc, 'label' => '_other' === $doc ? 'Other documents' : $label( $doc ), 'values' => $vals );
		}

		// How often each paragraph is cited, document by document.
		$heat = array();
		foreach ( $paras_by_doc as $doc => $cells ) {
			$max         = max( array_keys( $cells ) );
			$expected    = isset( $registry[ $doc ]['expected_count'] ) ? (int) $registry[ $doc ]['expected_count'] : 0;
			$heat[ $doc ] = array( 'doc' => $doc, 'label' => $label( $doc ), 'count' => max( $max, $expected ), 'cells' => $cells, 'cited' => count( $cells ) );
		}
		uasort( $heat, function ( $a, $b ) use ( $posts_by_doc ) {
			return count( $posts_by_doc[ $b['doc'] ] ) <=> count( $posts_by_doc[ $a['doc'] ] ) ?: strcmp( $a['doc'], $b['doc'] );
		} );

		// The most cited paragraphs.
		$ranked = array();
		foreach ( $posts_by_para as $key => $posts ) {
			$ranked[ $key ] = count( $posts );
		}
		arsort( $ranked );
		$ranked_keys = array_keys( $ranked );
		// Equal counts keep a stable order: document, then paragraph.
		usort( $ranked_keys, function ( $a, $b ) use ( $ranked ) {
			if ( $ranked[ $b ] !== $ranked[ $a ] ) {
				return $ranked[ $b ] <=> $ranked[ $a ];
			}
			list( $da, $la ) = explode( ':', $a );
			list( $db, $lb ) = explode( ':', $b );
			return strcmp( $da, $db ) ?: (int) $la <=> (int) $lb;
		} );
		$mk_para = function ( $key ) use ( $posts_by_para, $ranked, $label ) {
			list( $doc, $loc ) = explode( ':', $key );
			$posts = $posts_by_para[ $key ];
			krsort( $posts );
			$list = array();
			foreach ( array_slice( $posts, 0, self::POSTS_PER_PARA, true ) as $pid => $title ) {
				$list[] = array( 'id' => (int) $pid, 'title' => $title );
			}
			return array( 'key' => $key, 'doc' => $doc, 'loc' => (int) $loc, 'label' => $label( $doc ) . ' ' . (int) $loc, 'posts' => $ranked[ $key ], 'list' => $list );
		};
		$top = array();
		foreach ( array_slice( $ranked_keys, 0, self::TOP_LIST ) as $key ) {
			$top[] = $mk_para( $key );
		}

		// Documents cited in the same post.
		$doc_pairs = array();
		foreach ( $post_docs as $ds ) {
			$ds = array_keys( $ds );
			sort( $ds );
			for ( $i = 0; $i < count( $ds ); $i++ ) {
				for ( $j = $i + 1; $j < count( $ds ); $j++ ) {
					$k               = $ds[ $i ] . '|' . $ds[ $j ];
					$doc_pairs[ $k ] = ( $doc_pairs[ $k ] ?? 0 ) + 1;
				}
			}
		}
		$doc_edges = array();
		foreach ( $doc_pairs as $k => $n ) {
			list( $a, $b ) = explode( '|', $k );
			$doc_edges[]   = array( 'a' => $a, 'b' => $b, 'posts' => $n );
		}
		usort( $doc_edges, function ( $x, $y ) {
			return $y['posts'] <=> $x['posts'] ?: strcmp( $x['a'] . $x['b'], $y['a'] . $y['b'] );
		} );

		// Paragraphs cited in the same post, among the most cited ones.
		$nodes = array();
		foreach ( array_slice( $ranked_keys, 0, self::TOP_PARAGRAPHS ) as $key ) {
			$nodes[ $key ] = $mk_para( $key );
		}
		$para_pairs = array();
		foreach ( $post_paras as $keys ) {
			$in = array_values( array_filter( array_keys( $keys ), function ( $k ) use ( $nodes ) {
				return isset( $nodes[ $k ] );
			} ) );
			sort( $in );
			for ( $i = 0; $i < count( $in ); $i++ ) {
				for ( $j = $i + 1; $j < count( $in ); $j++ ) {
					$k                = $in[ $i ] . '|' . $in[ $j ];
					$para_pairs[ $k ] = ( $para_pairs[ $k ] ?? 0 ) + 1;
				}
			}
		}
		$para_edges = array();
		foreach ( $para_pairs as $k => $n ) {
			list( $a, $b ) = explode( '|', $k );
			$para_edges[]  = array( 'a' => $a, 'b' => $b, 'posts' => $n );
		}
		usort( $para_edges, function ( $x, $y ) {
			return $y['posts'] <=> $x['posts'] ?: strcmp( $x['a'] . $x['b'], $y['a'] . $y['b'] );
		} );

		// Every cited text, for the picker in "what a text is cited with".
		$texts = array();
		foreach ( $ranked_keys as $key ) {
			list( $doc, $loc ) = explode( ':', $key );
			$texts[]           = array( 'key' => $key, 'doc' => $doc, 'loc' => (int) $loc, 'label' => $label( $doc ) . ' ' . (int) $loc, 'posts' => $ranked[ $key ] );
		}

		return array(
			'posts'       => count( $post_paras ),
			'texts'       => $texts,
			'topics'      => self::topics( $rows, $terms ),
			'authors_cloud' => self::author_docs( $rows, $more['authors'] ?? array() ),
			'groups'      => array(
				'tags'       => self::topics( $rows, $terms ),
				'authors'    => self::topics( $rows, $more['authors'] ?? array() ),
				'categories' => self::topics( $rows, $more['categories'] ?? array() ),
			),
			'paragraphs'  => count( $posts_by_para ),
			'by_doc'      => $docs,
			'by_year'     => $by_year,
			'heat'        => array_values( $heat ),
			'top'         => $top,
			'doc_network' => array( 'nodes' => $docs, 'edges' => $doc_edges ),
			'para_network' => array( 'nodes' => array_values( $nodes ), 'edges' => $para_edges ),
		);
	}

	const NEIGHBOURS     = 20; // Companions listed for one text.
	const POSTS_PER_PAIR = 30; // Posts listed for a text and one companion.

	/**
	 * What one text is cited with: the other texts that the posts citing it also cite.
	 *
	 * "shared" is the number of posts that cite both. A text cited by many posts shows up beside everything, so each companion also
	 * carries "lift": how many times more often the two are cited together than chance would give, given how often each is cited
	 * (shared x all posts / (posts citing this text x posts citing the companion)). Lift above 1 means a real affinity.
	 *
	 * @param array[] $rows  { post_id, doc, loc, title, yr } from AF_Graph::edge_rows().
	 * @param string  $doc   Registry id.
	 * @param int     $loc   Text number.
	 * @param int     $limit Companions listed in each ranking.
	 * @return array { found, text, posts[], by_doc[], most_often[], most_distinctive[] }
	 */
	public static function neighbours( array $rows, $doc, $loc, $limit = self::NEIGHBOURS, array $terms = array() ) {
		$target     = (string) $doc . ':' . (int) $loc;
		$post_texts = array(); // post id => key => true
		$by_text    = array(); // key => post id => true
		$info       = array(); // post id => { id, title, yr }
		foreach ( $rows as $r ) {
			$pid                               = (int) $r['post_id'];
			$key                               = (string) $r['doc'] . ':' . (int) $r['loc'];
			$post_texts[ $pid ][ $key ]        = true;
			$by_text[ $key ][ $pid ]           = true;
			$info[ $pid ]                      = array( 'id' => $pid, 'title' => (string) $r['title'], 'yr' => (int) ( $r['yr'] ?? 0 ) );
		}
		$label = function ( $key ) {
			list( $d, $l ) = explode( ':', $key );
			return $d . ' ' . (int) $l;
		};
		$list = function ( array $ids ) use ( $info ) {
			krsort( $ids );
			$out = array();
			foreach ( array_slice( array_keys( $ids ), 0, self::POSTS_PER_PAIR ) as $pid ) {
				$out[] = $info[ $pid ];
			}
			return $out;
		};
		if ( empty( $by_text[ $target ] ) ) {
			return array( 'found' => false, 'text' => array( 'key' => $target, 'doc' => (string) $doc, 'loc' => (int) $loc, 'label' => $label( $target ), 'posts' => 0 ), 'posts' => array(), 'by_doc' => array(), 'tags' => array(), 'most_often' => array(), 'most_distinctive' => array() );
		}
		$mine  = $by_text[ $target ];
		$total = count( $post_texts );
		$share = array(); // key => post id => true
		$docs  = array(); // doc => post id => true
		foreach ( $mine as $pid => $_ ) {
			foreach ( $post_texts[ $pid ] as $key => $__ ) {
				if ( $key === $target ) {
					continue;
				}
				$share[ $key ][ $pid ] = true;
				$docs[ explode( ':', $key )[0] ][ $pid ] = true;
			}
		}
		$nb = array();
		foreach ( $share as $key => $ids ) {
			list( $d, $l ) = explode( ':', $key );
			$n             = count( $ids );
			$all           = count( $by_text[ $key ] );
			$nb[]          = array(
				'key'    => $key,
				'doc'    => $d,
				'loc'    => (int) $l,
				'label'  => $label( $key ),
				'shared' => $n,
				'posts'  => $all,
				'lift'   => round( ( $n * $total ) / ( count( $mine ) * $all ), 1 ),
				'list'   => $list( $ids ),
			);
		}
		$cmp = function ( $a, $b, $first, $second ) {
			return $b[ $first ] <=> $a[ $first ] ?: $b[ $second ] <=> $a[ $second ] ?: strcmp( $a['doc'], $b['doc'] ) ?: $a['loc'] <=> $b['loc'];
		};
		$often = $nb;
		usort( $often, function ( $a, $b ) use ( $cmp ) {
			return $cmp( $a, $b, 'shared', 'lift' );
		} );
		// "Most distinctive": companions seen together more than once, ranked by lift.
		$dist = array_values( array_filter( $nb, function ( $x ) {
			return $x['shared'] >= 2;
		} ) );
		usort( $dist, function ( $a, $b ) use ( $cmp ) {
			return $cmp( $a, $b, 'lift', 'shared' );
		} );
		$bd = array();
		foreach ( $docs as $d => $ids ) {
			$bd[] = array( 'doc' => $d, 'posts' => count( $ids ) );
		}
		usort( $bd, function ( $a, $b ) {
			return $b['posts'] <=> $a['posts'] ?: strcmp( $a['doc'], $b['doc'] );
		} );
		return array(
			'found'            => true,
			'text'             => array( 'key' => $target, 'doc' => (string) $doc, 'loc' => (int) $loc, 'label' => $label( $target ), 'posts' => count( $mine ) ),
			'posts'            => $list( $mine ),
			'by_doc'           => $bd,
			'tags'             => self::tags_of( array_keys( $mine ), $terms ),
			'most_often'       => array_slice( $often, 0, $limit ),
			'most_distinctive' => array_slice( $dist, 0, $limit ),
		);
	}

	/** The tags most common among some posts: [ { name, posts } ]. */
	private static function tags_of( array $post_ids, array $terms, $limit = 8 ) {
		$n    = array();
		$name = array();
		foreach ( $post_ids as $pid ) {
			foreach ( $terms[ $pid ] ?? array() as $t ) {
				$n[ (int) $t['id'] ]    = ( $n[ (int) $t['id'] ] ?? 0 ) + 1;
				$name[ (int) $t['id'] ] = (string) $t['name'];
			}
		}
		arsort( $n );
		$out = array();
		foreach ( $n as $id => $c ) {
			$out[] = array( 'id' => $id, 'name' => $name[ $id ], 'posts' => $c );
		}
		usort( $out, function ( $a, $b ) {
			return $b['posts'] <=> $a['posts'] ?: strcmp( $a['name'], $b['name'] );
		} );
		return array_slice( $out, 0, $limit );
	}

	/**
	 * Posts per document for each author, for the document clouds.
	 *
	 * @param array $authors post id => [ { id, name } ].
	 * @return array[] { id, name, posts, docs: [ { doc, posts } ] }, authors with at least MIN_TAG_POSTS posts, most posts first.
	 */
	public static function author_docs( array $rows, array $authors ) {
		$post_docs = array();
		foreach ( $rows as $r ) {
			$post_docs[ (int) $r['post_id'] ][ (string) $r['doc'] ] = true;
		}
		$by = array(); // id => { name, posts: pid => true }
		foreach ( $post_docs as $pid => $_ ) {
			foreach ( $authors[ $pid ] ?? array() as $a ) {
				$by[ (int) $a['id'] ]['name']          = (string) $a['name'];
				$by[ (int) $a['id'] ]['posts'][ $pid ] = true;
			}
		}
		$out = array();
		foreach ( $by as $id => $a ) {
			if ( count( $a['posts'] ) < self::MIN_TAG_POSTS ) {
				continue;
			}
			$n = array();
			foreach ( $a['posts'] as $pid => $__ ) {
				foreach ( $post_docs[ $pid ] as $d => $___ ) {
					$n[ $d ] = ( $n[ $d ] ?? 0 ) + 1;
				}
			}
			arsort( $n );
			$docs = array();
			foreach ( $n as $d => $c ) {
				$docs[] = array( 'doc' => (string) $d, 'posts' => $c );
			}
			$out[] = array( 'id' => $id, 'name' => $a['name'], 'posts' => count( $a['posts'] ), 'docs' => $docs );
		}
		usort( $out, function ( $x, $y ) {
			return $y['posts'] <=> $x['posts'] ?: strcmp( $x['name'], $y['name'] );
		} );
		return $out;
	}

	/**
	 * Topics from the posts' tags: which documents the posts under each tag cite.
	 *
	 * @param array[] $rows  { post_id, doc, loc, title, yr }.
	 * @param array   $terms post id => [ { id, name } ].
	 * @return array { tags: [ { id, name, posts } ] for the picker, matrix: { docs: string[], rows: [ { id, name, posts, cells: doc => posts } ] } }
	 */
	public static function topics( array $rows, array $terms ) {
		$post_docs = array(); // post id => doc => true
		foreach ( $rows as $r ) {
			$post_docs[ (int) $r['post_id'] ][ (string) $r['doc'] ] = true;
		}
		$tags = array(); // id => { name, posts: post id => true }
		foreach ( $post_docs as $pid => $_ ) {
			foreach ( $terms[ $pid ] ?? array() as $t ) {
				$id                       = (int) $t['id'];
				$tags[ $id ]['name']      = (string) $t['name'];
				$tags[ $id ]['posts'][ $pid ] = true;
			}
		}
		$doc_posts = array();
		foreach ( $post_docs as $ds ) {
			foreach ( $ds as $d => $__ ) {
				$doc_posts[ $d ] = ( $doc_posts[ $d ] ?? 0 ) + 1;
			}
		}
		uksort( $doc_posts, function ( $a, $b ) use ( $doc_posts ) {
			return $doc_posts[ $b ] <=> $doc_posts[ $a ] ?: strcmp( $a, $b );
		} );
		$docs = array_slice( array_keys( $doc_posts ), 0, self::TOPIC_DOCS );
		$list = array();
		foreach ( $tags as $id => $t ) {
			$list[] = array( 'id' => $id, 'name' => $t['name'], 'posts' => count( $t['posts'] ) );
		}
		usort( $list, function ( $a, $b ) {
			return $b['posts'] <=> $a['posts'] ?: strcmp( $a['name'], $b['name'] );
		} );
		$pick = array_values( array_filter( $list, function ( $t ) {
			return $t['posts'] >= self::MIN_PICK;
		} ) );
		$grid = array();
		foreach ( array_slice( array_filter( $list, function ( $t ) {
			return $t['posts'] >= self::MIN_TAG_POSTS;
		} ), 0, self::TOPIC_ROWS ) as $t ) {
			$cells = array();
			foreach ( $docs as $d ) {
				$n = 0;
				foreach ( $tags[ $t['id'] ]['posts'] as $pid => $__ ) {
					if ( isset( $post_docs[ $pid ][ $d ] ) ) {
						$n++;
					}
				}
				if ( $n ) {
					$cells[ $d ] = $n;
				}
			}
			$grid[] = array( 'id' => $t['id'], 'name' => $t['name'], 'posts' => $t['posts'], 'cells' => $cells );
		}
		return array( 'tags' => $pick, 'matrix' => array( 'docs' => $docs, 'rows' => $grid ) );
	}

	/**
	 * The texts that the posts under one tag cite, and the ones that set the topic apart.
	 *
	 * "lift" is how many times more often a text turns up under this tag than across all posts: (posts under the tag citing it / posts
	 * under the tag) / (all posts citing it / all posts). Above 1, the text belongs to the topic more than to the archive at large.
	 *
	 * @param string $doc Optional registry id: also list the tag's posts that cite that document.
	 * @return array { found, tag, by_doc[], most_cited[], most_distinctive[], posts[] }
	 */
	public static function topic( array $rows, array $terms, $tag_id, $doc = '', $limit = self::NEIGHBOURS ) {
		$tag_id     = (int) $tag_id;
		$post_texts = array(); // post id => key => true
		$by_text    = array(); // key => post id => true
		$info       = array();
		foreach ( $rows as $r ) {
			$pid                        = (int) $r['post_id'];
			$key                        = (string) $r['doc'] . ':' . (int) $r['loc'];
			$post_texts[ $pid ][ $key ] = true;
			$by_text[ $key ][ $pid ]    = true;
			$info[ $pid ]               = array( 'id' => $pid, 'title' => (string) $r['title'], 'yr' => (int) ( $r['yr'] ?? 0 ) );
		}
		$name = '';
		$mine = array(); // post id => true
		foreach ( $post_texts as $pid => $_ ) {
			foreach ( $terms[ $pid ] ?? array() as $t ) {
				if ( (int) $t['id'] === $tag_id ) {
					$mine[ $pid ] = true;
					$name         = (string) $t['name'];
				}
			}
		}
		$empty = array( 'found' => false, 'tag' => array( 'id' => $tag_id, 'name' => $name, 'posts' => 0 ), 'by_doc' => array(), 'most_cited' => array(), 'most_distinctive' => array(), 'posts' => array() );
		if ( ! $mine ) {
			return $empty;
		}
		$list = function ( array $ids, $cap ) use ( $info ) {
			krsort( $ids );
			$out = array();
			foreach ( array_slice( array_keys( $ids ), 0, $cap ) as $pid ) {
				$out[] = $info[ $pid ];
			}
			return $out;
		};
		$T      = count( $mine );
		$N      = count( $post_texts );
		$counts = array(); // key => post id => true (posts under the tag)
		$docs   = array();
		foreach ( $mine as $pid => $_ ) {
			foreach ( $post_texts[ $pid ] as $key => $__ ) {
				$counts[ $key ][ $pid ]                  = true;
				$docs[ explode( ':', $key )[0] ][ $pid ] = true;
			}
		}
		$all = array();
		foreach ( $counts as $key => $ids ) {
			list( $d, $l ) = explode( ':', $key );
			$n             = count( $ids );
			$a             = count( $by_text[ $key ] );
			$all[]         = array(
				'key'    => $key,
				'doc'    => $d,
				'loc'    => (int) $l,
				'label'  => $d . ' ' . (int) $l,
				'posts'  => $n,
				'all'    => $a,
				'share'  => (int) round( 100 * $n / $T ),
				'lift'   => round( ( $n * $N ) / ( $T * $a ), 1 ),
				'list'   => $list( $ids, self::POSTS_PER_PARA ),
			);
		}
		$cited = $all;
		usort( $cited, function ( $a, $b ) {
			return $b['posts'] <=> $a['posts'] ?: $b['lift'] <=> $a['lift'] ?: strcmp( $a['doc'], $b['doc'] ) ?: $a['loc'] <=> $b['loc'];
		} );
		$dist = array_values( array_filter( $all, function ( $x ) {
			return $x['posts'] >= 2 && $x['lift'] > 1;
		} ) );
		usort( $dist, function ( $a, $b ) {
			return $b['lift'] <=> $a['lift'] ?: $b['posts'] <=> $a['posts'] ?: strcmp( $a['doc'], $b['doc'] ) ?: $a['loc'] <=> $b['loc'];
		} );
		$bd = array();
		foreach ( $docs as $d => $ids ) {
			$bd[] = array( 'doc' => $d, 'posts' => count( $ids ) );
		}
		usort( $bd, function ( $a, $b ) {
			return $b['posts'] <=> $a['posts'] ?: strcmp( $a['doc'], $b['doc'] );
		} );
		$posts = array();
		if ( '' !== (string) $doc && isset( $docs[ $doc ] ) ) {
			$posts = $list( $docs[ $doc ], self::POSTS_PER_PAIR );
		}
		return array(
			'found'            => true,
			'tag'              => array( 'id' => $tag_id, 'name' => $name, 'posts' => $T ),
			'by_doc'           => $bd,
			'most_cited'       => array_slice( $cited, 0, $limit ),
			'most_distinctive' => array_slice( $dist, 0, $limit ),
			'posts'            => $posts,
		);
	}

	/** The tags of the posts in these edges: post id => [ { id, name } ]. Which taxonomies count can be changed with the af_views_taxonomies filter. */
	public static function terms_for( array $rows, $by = 'tags' ) {
		global $wpdb;
		$by = in_array( $by, array( 'authors', 'categories' ), true ) ? $by : 'tags';
		$ids = array();
		foreach ( $rows as $r ) {
			$ids[ (int) $r['post_id'] ] = true;
		}
		$out = array();
		if ( 'authors' === $by ) {
			foreach ( array_chunk( array_keys( $ids ), 500 ) as $chunk ) {
				$in   = implode( ',', array_map( 'intval', $chunk ) );
				$recs = $wpdb->get_results( "SELECT p.ID AS post_id, u.ID AS id, u.display_name AS name FROM {$wpdb->posts} p JOIN {$wpdb->users} u ON u.ID = p.post_author WHERE p.ID IN ({$in})", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- ids are integers.
				foreach ( (array) $recs as $x ) {
					$out[ (int) $x['post_id'] ][] = array( 'id' => (int) $x['id'], 'name' => (string) $x['name'] );
				}
			}
			return $out;
		}
		$tax = 'categories' === $by ? array( 'category' ) : (array) apply_filters( 'af_views_taxonomies', array( 'post_tag' ) );
		if ( ! $ids || ! $tax ) {
			return $out;
		}
		$in_tax = "'" . implode( "','", array_map( 'esc_sql', $tax ) ) . "'";
		foreach ( array_chunk( array_keys( $ids ), 500 ) as $chunk ) {
			$in   = implode( ',', array_map( 'intval', $chunk ) );
			$recs = $wpdb->get_results( "SELECT tr.object_id AS post_id, t.term_id AS id, t.name AS name FROM {$wpdb->term_relationships} tr JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id JOIN {$wpdb->terms} t ON t.term_id = tt.term_id WHERE tt.taxonomy IN ({$in_tax}) AND tr.object_id IN ({$in})", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- ids are integers, taxonomies escaped.
			foreach ( (array) $recs as $x ) {
				$out[ (int) $x['post_id'] ][] = array( 'id' => (int) $x['id'], 'name' => html_entity_decode( (string) $x['name'], ENT_QUOTES, 'UTF-8' ) );
			}
		}
		return $out;
	}

	/* ------------------------------------------------------------------ the page */

	public static function register_route() {
		register_rest_route(
			'anchorfrag/v1',
			'/views',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'handle' ),
				'permission_callback' => function () {
					return current_user_can( 'edit_posts' );
				},
			)
		);
		register_rest_route(
			'anchorfrag/v1',
			'/views/topic',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'handle_topic' ),
				'permission_callback' => function () {
					return current_user_can( 'edit_posts' );
				},
			)
		);
		register_rest_route(
			'anchorfrag/v1',
			'/views/neighbours',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'handle_neighbours' ),
				'permission_callback' => function () {
					return current_user_can( 'edit_posts' );
				},
			)
		);
	}

	public static function handle_topic( WP_REST_Request $req ) {
		AF_Graph::maybe_install();
		$scope = in_array( (string) $req['scope'], array( 'weaker', 'all' ), true ) ? (string) $req['scope'] : '';
		$rows  = AF_Graph::edge_rows( array( 'status' => AF_Graph::status_set( $scope ) ) );
		$out   = self::topic( $rows, self::terms_for( $rows, (string) $req['by'] ), (int) $req['tag'], sanitize_key( (string) $req['doc'] ) );
		$urls  = array();
		$add   = function ( array &$posts ) use ( &$urls ) {
			foreach ( $posts as &$post ) {
				if ( ! isset( $urls[ $post['id'] ] ) ) {
					$urls[ $post['id'] ] = get_permalink( (int) $post['id'] );
				}
				$post['url'] = $urls[ $post['id'] ];
			}
		};
		$add( $out['posts'] );
		foreach ( array( 'most_cited', 'most_distinctive' ) as $k ) {
			foreach ( $out[ $k ] as &$n ) {
				$add( $n['list'] );
			}
			unset( $n );
		}
		return rest_ensure_response( $out );
	}

	public static function handle_neighbours( WP_REST_Request $req ) {
		AF_Graph::maybe_install();
		$scope = in_array( (string) $req['scope'], array( 'weaker', 'all' ), true ) ? (string) $req['scope'] : '';
		$rows  = AF_Graph::edge_rows( array( 'status' => AF_Graph::status_set( $scope ) ) );
		$out   = self::neighbours( $rows, sanitize_key( (string) $req['doc'] ), (int) $req['loc'], self::NEIGHBOURS, self::terms_for( $rows ) );
		$urls  = array();
		$add   = function ( array &$posts ) use ( &$urls ) {
			foreach ( $posts as &$post ) {
				if ( ! isset( $urls[ $post['id'] ] ) ) {
					$urls[ $post['id'] ] = get_permalink( (int) $post['id'] );
				}
				$post['url'] = $urls[ $post['id'] ];
			}
		};
		$add( $out['posts'] );
		foreach ( array( 'most_often', 'most_distinctive' ) as $k ) {
			foreach ( $out[ $k ] as &$n ) {
				$add( $n['list'] );
			}
			unset( $n );
		}
		return rest_ensure_response( $out );
	}

	public static function handle( WP_REST_Request $req ) {
		AF_Graph::maybe_install();
		$scope = in_array( (string) $req['scope'], array( 'weaker', 'all' ), true ) ? (string) $req['scope'] : '';
		$f     = array( 'status' => AF_Graph::status_set( $scope ) );
		$rows  = AF_Graph::edge_rows( $f );
		$out   = self::compute( $rows, AF_Service::registry(), self::terms_for( $rows ), array( 'authors' => self::terms_for( $rows, 'authors' ), 'categories' => self::terms_for( $rows, 'categories' ) ) );
		$sum   = AF_Graph::summary( $f );
		$out['status_mix'] = $sum['by_status'];
		$out['scope']      = $scope;
		// The posts listed under the bars and in the network get their addresses.
		$urls = array();
		$add  = function ( &$paras ) use ( &$urls ) {
			foreach ( $paras as &$p ) {
				foreach ( $p['list'] as &$post ) {
					if ( ! isset( $urls[ $post['id'] ] ) ) {
						$urls[ $post['id'] ] = get_permalink( (int) $post['id'] );
					}
					$post['url'] = $urls[ $post['id'] ];
				}
			}
		};
		$add( $out['top'] );
		$add( $out['para_network']['nodes'] );
		return rest_ensure_response( $out );
	}

	public static function add_page() {
		add_management_page( 'Citation views', 'Citation views', 'edit_posts', 'af-views', array( __CLASS__, 'render_page' ) );
	}

	public static function enqueue( $hook ) {
		if ( 'tools_page_af-views' !== $hook ) {
			return;
		}
		$base = plugins_url( 'assets/', AF_DIR . 'anchor-fragment.php' );
		wp_enqueue_script( 'af-chartjs', $base . 'vendor/chart.umd.min.js', array(), '4.6.2', true );
		wp_enqueue_script( 'af-cytoscape', $base . 'vendor/cytoscape.min.js', array(), '3.35.0', true );
		wp_enqueue_script( 'af-views', $base . 'views.js', array( 'af-fetch', 'af-chartjs', 'af-cytoscape' ), AF_VERSION, true );
		wp_add_inline_script(
			'af-views',
			'window.afViews = ' . wp_json_encode(
				array(
					'rest'  => rest_url( 'anchorfrag/v1/views' ),
					'near'  => rest_url( 'anchorfrag/v1/views/neighbours' ),
					'topic' => rest_url( 'anchorfrag/v1/views/topic' ),
					'graph' => rest_url( 'anchorfrag/v1/graph' ),
					'nonce' => wp_create_nonce( 'wp_rest' ),
				)
			) . ';',
			'before'
		);
	}

	public static function render_page() {
		?>
		<div class="wrap" id="af-views">
			<h1>Citation views</h1>
			<p style="max-width:56em">The citation graph drawn as charts. Each count is a post, not a quotation: a post that cites a text three times counts once. The numbers follow the review filter: <strong>confident</strong> edges are the ones the matcher or a reviewer stands behind; <strong>with weaker matches</strong> adds low, partial and second-opinion edges.</p>
			<p><label>Show <select id="af-views-scope"><option value="">Confident edges</option><option value="weaker">With weaker matches</option></select></label> <span id="af-views-status" aria-live="polite" style="margin-left:1em;color:#646970"></span></p>
			<div id="af-views-body"></div>
		</div>
		<?php
	}
}
