<?php
/**
 * Citation check for a draft that is still being written (classic editor).
 *
 * The same analyzer that reads published posts is run on the text in the editor. Nothing is fetched, saved or
 * recorded in the graph: it only reads the indexes already stored here. Only strong findings are shown:
 *   conflict   the author typed one paragraph, but the quoted words are in another
 *   not_found  the author typed a paragraph of an indexed document, and the quoted words are in none of it
 */

if ( ! defined( 'ABSPATH' ) && ! defined( 'AF_TEST' ) ) {
	exit;
}

class AF_Draft {

	/** Longest draft checked, in characters. */
	const MAX = 400000;

	public static function init() {
		add_action( 'add_meta_boxes', array( __CLASS__, 'add_box' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_action( 'rest_api_init', array( __CLASS__, 'register_route' ) );
	}

	public static function register_route() {
		register_rest_route(
			'anchorfrag/v1',
			'/draft-check',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'handle' ),
				'permission_callback' => function () {
					return current_user_can( 'edit_posts' );
				},
			)
		);
	}

	public static function handle( WP_REST_Request $req ) {
		$p = $req->get_json_params();
		return rest_ensure_response(
			self::check(
				isset( $p['content'] ) ? (string) $p['content'] : '',
				isset( $p['tags'] ) ? (array) $p['tags'] : array(),
				isset( $p['title'] ) ? (string) $p['title'] : ''
			)
		);
	}

	public static function add_box() {
		if ( current_user_can( 'edit_posts' ) ) {
			add_meta_box( 'af-draft-check', 'Citation check', array( __CLASS__, 'box' ), array( 'post', 'page' ), 'side', 'default' );
		}
	}

	public static function box() {
		echo '<div id="af-draft-check-body" aria-live="polite"><p>Checks the quotations and citations in this draft against the Vatican texts when you pause typing or paste.</p></div>';
	}

	public static function enqueue( $hook ) {
		if ( ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) || ! current_user_can( 'edit_posts' ) ) {
			return;
		}
		wp_enqueue_script( 'af-draft-check', plugins_url( 'assets/draft-check.js', AF_DIR . 'anchor-fragment.php' ), array(), AF_VERSION, true );
		wp_add_inline_script(
			'af-draft-check',
			'window.afDraft = ' . wp_json_encode(
				array(
					'rest'  => rest_url( 'anchorfrag/v1/draft-check' ),
					'nonce' => wp_create_nonce( 'wp_rest' ),
				)
			) . ';',
			'before'
		);
	}

	/**
	 * @param string   $content Editor text (HTML, not yet run through wpautop).
	 * @param string[] $tags    Tag names typed so far.
	 * @param string   $title   Post title.
	 * @return array { checked, quotes, flags[], note }
	 */
	public static function check( $content, array $tags, $title ) {
		$content = (string) $content;
		if ( strlen( $content ) > self::MAX ) {
			return array( 'checked' => 0, 'flags' => array(), 'note' => 'The draft is too long to check here.' );
		}
		$tags = array_values( array_filter( array_map( 'trim', array_map( 'strval', $tags ) ), 'strlen' ) );

		// Same rule as for a saved post: a translation quotes the site's own rendering, so its wording is not expected to match.
		$translation = false;
		foreach ( $tags as $t ) {
			if ( preg_match( '/translat/i', $t ) ) {
				$translation = true;
			}
		}
		if ( preg_match( '/translat/i', (string) $title ) || AF_Service::own_translation( wp_strip_all_tags( $content ) ) ) {
			$translation = true;
		}

		$analyzer = new AF_Analyzer( AF_Service::registry() );
		$analyzer->set_xref( AF_Xref::map() );
		$res            = $analyzer->analyze( wpautop( $content ), $tags, function ( $doc_id ) {
			return AF_Service::load_index_for_match( $doc_id );
		} );
		$res['post_id']     = 0;
		$res['translation'] = $translation;

		return self::flags_from( $res );
	}

	/** "Donum veritatis 20": the document's name and the paragraph. A very long title (the Catechism's) gives its short code, "CCC 2267". */
	public static function anchor_label( $doc, $loc ) {
		$reg   = AF_Service::registry();
		$title = isset( $reg[ $doc ]['title'] ) ? (string) $reg[ $doc ]['title'] : (string) $doc;
		$short = isset( $reg[ $doc ]['short'] ) ? (string) $reg[ $doc ]['short'] : '';
		$name  = ( mb_strlen( $title ) > 28 && '' !== $short ) ? $short : $title;
		return $name . ' ' . $loc;
	}

	/** Pick the strong findings out of an analyzer result. Pure, so it can be tested. */
	public static function flags_from( array $res ) {
		$rows = AF_Graph::rows_from_result( $res );
		$by_q = array();
		foreach ( $rows as $r ) {
			if ( in_array( $r['status'], array( 'conflict', 'not_found' ), true ) && 'typed' === $r['basis'] ) {
				$by_q[ $r['quote_ord'] ][ $r['status'] ][] = $r;
			}
		}
		$flags = array();
		foreach ( (array) $res['quotes'] as $q ) {
			if ( empty( $by_q[ $q['i'] ] ) ) {
				continue;
			}
			foreach ( $by_q[ $q['i'] ] as $status => $list ) {
				// One finding for each paragraph the author cited, headed by that cite.
				$seen = array();
				foreach ( $list as $r ) {
					$anchor = self::anchor_label( $r['doc'], $r['loc_num'] );
					if ( isset( $seen[ $anchor ] ) ) {
						continue;
					}
					$seen[ $anchor ] = true;
					$flag            = array(
						'anchor' => $anchor,
						'status' => $status,
						'label'  => 'conflict' === $status ? 'Wrong citation' : 'Citation not found',
						'quote'  => (string) $q['excerpt'],
						'found'  => array(),
					);
					if ( 'conflict' === $status && ! empty( $q['best'] ) ) {
						foreach ( $q['best']['locators'] as $loc ) {
							$flag['found'][] = self::anchor_label( $q['best']['doc'], $loc );
						}
					}
					$flags[] = $flag;
				}
			}
		}
		// A quotation whose words are in one of our documents, with a cite that the plugin could not read as any of them
		// ("Veritatis splendor 20": a document we do not have): the cite is probably for another document, or wrong.
		foreach ( (array) $res['quotes'] as $q ) {
			$cite = isset( $q['cite'] ) ? trim( (string) $q['cite'] ) : '';
			if ( 'low' !== $q['status'] || ! empty( $q['typed'] ) || empty( $q['best'] ) || '' === $cite ) {
				continue;
			}
			if ( ! preg_match( '/\p{L}{3}/u', $cite ) || ! preg_match( '/\d/', $cite ) || preg_match( '#https?://#i', $cite ) ) {
				continue;
			}
			$found = array();
			foreach ( $q['best']['locators'] as $loc ) {
				$found[] = self::anchor_label( $q['best']['doc'], $loc );
			}
			$flags[] = array(
				'anchor' => trim( preg_replace( '/^[\s(\[\x{2014}\x{2013}-]+|[\s)\].,;]+$/u', '', $cite ) ),
				'status' => 'conflict',
				'label'  => 'Wrong citation',
				'quote'  => (string) $q['excerpt'],
				'found'  => $found,
			);
		}
		$seen_q = array();
		foreach ( (array) $res['quotes'] as $q ) {
			$seen_q[] = array(
				'quote'  => mb_substr( (string) $q['excerpt'], 0, 60 ),
				'status' => $q['status'],
				'cite'   => isset( $q['cite'] ) ? $q['cite'] : '',
				'typed'  => array_map( function ( $t ) {
					return ( isset( $t['doc'] ) ? $t['doc'] : '?' ) . ' ' . implode( ',', (array) ( $t['loc'] ?? array() ) ) . ( ! empty( $t['soft'] ) ? ' soft' : '' ) . ( isset( $t['attached'] ) && ! $t['attached'] ? ' unattached' : '' ) . ( isset( $t['indexed'] ) && ! $t['indexed'] ? ' unindexed' : '' );
				}, (array) ( $q['typed'] ?? array() ) ),
			);
		}
		return array(
			'checked' => count( (array) $res['quotes'] ),
			'flags'   => $flags,
			'note'    => ! empty( $res['translation'] ) ? 'This draft looks like a translation, so wording is not compared.' : '',
			'seen'    => $seen_q,
		);
	}
}
