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

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'add_page' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_action( 'rest_api_init', array( __CLASS__, 'register_route' ) );
	}

	/**
	 * @param array[] $rows     { post_id, doc, loc, title, yr } from AF_Graph::edge_rows().
	 * @param array   $registry id => entry (title, short, expected_count).
	 * @return array
	 */
	public static function compute( array $rows, array $registry ) {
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
	public static function neighbours( array $rows, $doc, $loc, $limit = self::NEIGHBOURS ) {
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
			return array( 'found' => false, 'text' => array( 'key' => $target, 'doc' => (string) $doc, 'loc' => (int) $loc, 'label' => $label( $target ), 'posts' => 0 ), 'posts' => array(), 'by_doc' => array(), 'most_often' => array(), 'most_distinctive' => array() );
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
			'most_often'       => array_slice( $often, 0, $limit ),
			'most_distinctive' => array_slice( $dist, 0, $limit ),
		);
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

	public static function handle_neighbours( WP_REST_Request $req ) {
		AF_Graph::maybe_install();
		$scope = in_array( (string) $req['scope'], array( 'weaker', 'all' ), true ) ? (string) $req['scope'] : '';
		$rows  = AF_Graph::edge_rows( array( 'status' => AF_Graph::status_set( $scope ) ) );
		$out   = self::neighbours( $rows, sanitize_key( (string) $req['doc'] ), (int) $req['loc'] );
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
		$out   = self::compute( AF_Graph::edge_rows( $f ), AF_Service::registry() );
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
