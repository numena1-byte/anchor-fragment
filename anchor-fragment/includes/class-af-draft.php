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

	/** "Wording differs" fires only for a near match: enough words judged, most found (and a solid stretch of them), a short differing stretch or two. */
	const WORDING_MIN_WORDS     = 12;
	const WORDING_MIN_COVERAGE  = 0.7;
	const WORDING_MIN_MATCHED   = 8;
	const WORDING_MAX_DIFFERING = 8;
	const WORDING_MAX_STRETCHES = 3;

	/** Whether a quotation with no cite is listed. Off: it would be the most common message by far, and the least certain (a cite may be in a note, or the lead-in may name the source). */
	public static $show_uncited = false;

	/** Post meta holding the author's answers to "is this a translation or a paraphrase?": "hash|doc|locator" => yes | no. */
	const META = 'af_draft_answers';

	public static function init() {
		add_action( 'add_meta_boxes', array( __CLASS__, 'add_box' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_action( 'rest_api_init', array( __CLASS__, 'register_route' ) );
	}

	public static function register_route() {
		register_rest_route(
			'anchorfrag/v1',
			'/draft-answer',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'handle_answer' ),
				'permission_callback' => function () {
					return current_user_can( 'edit_posts' );
				},
			)
		);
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

	/** The answers recorded for a post. */
	public static function answers( $post_id ) {
		$a = $post_id ? get_post_meta( (int) $post_id, self::META, true ) : array();
		return is_array( $a ) ? $a : array();
	}

	public static function handle_answer( WP_REST_Request $req ) {
		$p       = $req->get_json_params();
		$post_id = isset( $p['post_id'] ) ? (int) $p['post_id'] : 0;
		if ( ! $post_id || ! current_user_can( 'edit_post', $post_id ) ) {
			return new WP_Error( 'af_no_post', 'You cannot edit that post.', array( 'status' => 403 ) );
		}
		$r = self::answer( $post_id, (string) ( $p['hash'] ?? '' ), sanitize_key( (string) ( $p['doc'] ?? '' ) ), (int) ( $p['loc'] ?? 0 ), (string) ( $p['answer'] ?? '' ) );
		return is_wp_error( $r ) ? $r : rest_ensure_response( $r );
	}

	/**
	 * The author's answer to "Is this a translation or a paraphrase?" for one cited paragraph.
	 *   yes  the cite is right and the meaning matches: the editor stops flagging it, and the graph counts the cite (confirmed)
	 *   no   leave this cite out: the editor stops flagging it, and the graph leaves the cite out (rejected)
	 * The answer is kept with the post, so it also applies when the post is saved and matched.
	 */
	public static function answer( $post_id, $hash, $doc, $loc, $answer ) {
		if ( ! in_array( $answer, array( 'yes', 'no', '' ), true ) || ! preg_match( '/^[0-9a-f]{16}$/', $hash ) || '' === $doc || $loc < 1 ) {
			return new WP_Error( 'af_answer', 'Not a valid answer.', array( 'status' => 400 ) );
		}
		$all = self::answers( $post_id );
		$k   = $hash . '|' . $doc . '|' . $loc;
		if ( '' === $answer ) {
			unset( $all[ $k ] );
		} else {
			$all[ $k ] = $answer;
		}
		update_post_meta( (int) $post_id, self::META, $all );
		if ( '' === $answer ) {
			self::apply_one( $post_id, $hash, $doc, $loc, '' ); // undo in the graph too
		}
		self::apply_answers( $post_id );
		return array( 'answer' => $answer, 'key' => $k );
	}

	/** Carry the answers over to the graph, for the quotations it already has (called again each time a post is matched). */
	public static function apply_answers( $post_id ) {
		foreach ( self::answers( $post_id ) as $k => $ans ) {
			list( $hash, $doc, $loc ) = array_pad( explode( '|', (string) $k ), 3, '' );
			self::apply_one( $post_id, $hash, $doc, (int) $loc, $ans );
		}
	}

	private static function apply_one( $post_id, $hash, $doc, $loc, $ans ) {
		global $wpdb;
		$row = $wpdb->get_row(
			$wpdb->prepare( 'SELECT quote_ord FROM ' . AF_Graph::table() . " WHERE post_id = %d AND quote_hash = %s AND doc = %s AND loc_num = %d AND basis = 'typed' LIMIT 1", (int) $post_id, $hash, $doc, (int) $loc ),
			ARRAY_A
		);
		if ( $row ) {
			AF_Fix::set_state( (int) $post_id, $hash, (int) $row['quote_ord'], '' === $ans ? '' : ( 'yes' === $ans ? 'ok' : 'reject' ) );
		}
	}

	public static function handle( WP_REST_Request $req ) {
		$p = $req->get_json_params();
		return rest_ensure_response(
			self::check(
				isset( $p['content'] ) ? (string) $p['content'] : '',
				isset( $p['tags'] ) ? (array) $p['tags'] : array(),
				isset( $p['title'] ) ? (string) $p['title'] : '',
				isset( $p['post_id'] ) ? (int) $p['post_id'] : 0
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
		wp_enqueue_script( 'af-draft-check', plugins_url( 'assets/draft-check.js', AF_DIR . 'anchor-fragment.php' ), array( 'af-fetch' ), AF_VERSION, true );
		wp_add_inline_script(
			'af-draft-check',
			'window.afDraft = ' . wp_json_encode(
				array(
					'rest'   => rest_url( 'anchorfrag/v1/draft-check' ),
					'answer' => rest_url( 'anchorfrag/v1/draft-answer' ),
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
	public static function check( $content, array $tags, $title, $post_id = 0 ) {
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
		$links          = AF_Shortcode::links( $content, $analyzer );
		$bare           = AF_Shortcode::strip( $content, $analyzer );
		$res            = $analyzer->analyze( wpautop( $bare ), $tags, function ( $doc_id ) {
			return AF_Service::load_index_for_match( $doc_id );
		} );
		$res['links']       = $links;
		$res['post_id']     = 0;
		$res['translation'] = $translation;
		// Note markers in the draft ([1], a superscript number): a cite may be in a note, which this check cannot see.
		$res['has_notes'] = (bool) preg_match( '/<sup\b|\[\s*\^?\d{1,3}\s*\]|\x{00B9}|\x{00B2}|\x{00B3}/u', $content );

		// Words that match only an earlier wording of a paragraph (the Catechism's no. 2267 before 2018): ask again against the
		// current text alone, for the quotations the earlier wordings could have placed.
		$old = array();
		foreach ( (array) $res['quotes'] as $q ) {
			if ( empty( $q['best'] ) || ! in_array( $q['status'], array( 'high', 'medium', 'low', 'conflict' ), true ) ) {
				continue;
			}
			foreach ( AF_Service::editions( $q['best']['doc'] ) as $e ) {
				if ( in_array( (int) $e['locator'], array_map( 'intval', $q['best']['locators'] ), true ) ) {
					$old[ $q['hash'] ] = array( 'doc' => $q['best']['doc'], 'locator' => (int) $e['locator'], 'label' => isset( $e['label'] ) ? (string) $e['label'] : '' );
				}
			}
		}
		if ( $old ) {
			$plain = $analyzer->analyze( wpautop( $bare ), $tags, function ( $doc_id ) {
				return AF_Service::load_index( $doc_id );
			} );
			$still = array();
			foreach ( (array) $plain['quotes'] as $q ) {
				if ( ! empty( $q['best'] ) && in_array( $q['status'], array( 'high', 'medium', 'low', 'conflict', 'cross_reference' ), true ) ) {
					$still[ $q['hash'] ] = true;
				}
			}
			$old = array_diff_key( $old, $still );
		}

		$out = self::flags_from( $res, $analyzer, $old, $post_id && current_user_can( 'edit_post', $post_id ) ? self::answers( $post_id ) : array() );
		$out['post_id'] = (int) $post_id;
		return $out;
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
	public static function flags_from( array $res, $analyzer = null, array $old = array(), array $answers = array() ) {
		$rows = AF_Graph::rows_from_result( $res );
		// The cites the author wrote for each quotation, not the guesses made from the quotation before it.
		$firm   = array();
		$qstat = array();
		foreach ( (array) $res['quotes'] as $q ) {
			$qstat[ $q['i'] ] = $q['status'];
			foreach ( (array) ( $q['typed'] ?? array() ) as $t ) {
				if ( empty( $t['soft'] ) && ! empty( $t['doc'] ) ) {
					foreach ( (array) $t['loc'] as $l ) {
						$firm[ $q['i'] ][ $t['doc'] . '|' . (int) $l ] = true;
					}
				}
			}
		}
		$by_q = array();
		foreach ( $rows as $r ) {
			if ( in_array( $r['status'], array( 'conflict', 'not_found' ), true ) && 'typed' === $r['basis'] ) {
				// A quotation too short to place is not "not found", and a cite that was only guessed is not the author's.
				if ( 'too_short' === ( $qstat[ $r['quote_ord'] ] ?? '' ) || empty( $firm[ $r['quote_ord'] ][ $r['doc'] . '|' . (int) $r['loc_num'] ] ) ) {
					continue;
				}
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
					if ( isset( $answers[ $q['hash'] . '|' . $r['doc'] . '|' . (int) $r['loc_num'] ] ) ) {
						continue; // The author has answered the translation-or-paraphrase question for this one.
					}
					$flag            = array(
						'anchor' => $anchor,
						'status' => $status,
						'label'  => 'conflict' === $status ? 'Wrong citation' : 'Cited text not found',
						'quote'  => (string) $q['excerpt'],
						'found'  => array(),
					);
					if ( 'not_found' === $status ) {
						$flag['ask']  = 'Is this a translation or a paraphrase?';
						$flag['hash'] = (string) $q['hash'];
						$flag['doc']  = (string) $r['doc'];
						$flag['loc']  = (int) $r['loc_num'];
						$flag['detail'] = 'If so, the words will not match the Vatican text.';
					}
					if ( 'conflict' === $status && ! empty( $q['best'] ) ) {
						foreach ( $q['best']['locators'] as $loc ) {
							$flag['found'][] = self::anchor_label( $q['best']['doc'], $loc );
						}
					}
					$flags[] = $flag;
				}
			}
		}
		// A quotation with a cite that the plugin could not read as a citation of any document it has. The cite is either
		// for a document outside the registry, or names a registry document with a paragraph number it does not have.
		foreach ( (array) $res['quotes'] as $q ) {
			$cite = isset( $q['cite'] ) ? trim( (string) $q['cite'] ) : '';
			$attached = false;
			foreach ( (array) ( $q['typed'] ?? array() ) as $t ) {
				if ( ! isset( $t['attached'] ) || $t['attached'] ) {
					$attached = true;
				}
			}
			if ( ! in_array( $q['status'], array( 'low', 'medium', 'no_match', 'partial', 'out_of_scope' ), true ) || $attached || '' === $cite ) {
				continue;
			}
			if ( ! preg_match( '/\p{L}{2}/u', $cite ) || ! preg_match( '/\d/', $cite ) || preg_match( '#https?://#i', $cite ) ) {
				continue;
			}
			$anchor = trim( preg_replace( '/^[\s(\[\x{2014}\x{2013}-]+|[\s)\].,;]+$/u', '', $cite ) );
			$found  = array();
			if ( ! empty( $q['best'] ) && 'low' === $q['status'] ) {
				foreach ( $q['best']['locators'] as $loc ) {
					$found[] = self::anchor_label( $q['best']['doc'], $loc );
				}
			}
			$named = $analyzer ? $analyzer->names_in( $cite ) : array();
			if ( $named ) {
				// A registry document with a number it does not have. A year ("Laudato si’, 2015") is not a paragraph number.
				$top = 0;
				foreach ( $named as $id ) {
					$top = max( $top, $analyzer->doc_max( $id ) );
				}
				$nums = array();
				preg_match_all( '/(?<!\d)\d{1,6}(?!\d)/', $cite, $nm );
				foreach ( $nm[0] as $n ) {
					if ( (int) $n > $top && ! ( (int) $n >= 1500 && (int) $n <= 2100 ) ) {
						$nums[] = (int) $n;
					}
				}
				if ( ! $nums ) {
					continue;
				}
				$flags[] = array( 'anchor' => $anchor, 'status' => 'no_paragraph', 'label' => 'Cited paragraph does not exist', 'quote' => (string) $q['excerpt'], 'found' => $found );
				continue;
			}
			$flags[] = array( 'anchor' => $anchor, 'status' => 'not_in_registry', 'label' => 'Cited document not in Registry', 'quote' => (string) $q['excerpt'], 'found' => $found );
		}
		// An [af] link shortcode that names no document we have, or a paragraph the document does not have.
		foreach ( (array) ( $res['links'] ?? array() ) as $l ) {
			if ( 'ok' === ( $l['status'] ?? 'ok' ) ) {
				continue;
			}
			$none    = 'no_doc' === $l['status'];
			$flags[] = array(
				'anchor'    => '' !== trim( (string) $l['name'] ) ? trim( (string) $l['name'] ) : (string) $l['open'],
				'status'    => $none ? 'not_in_registry' : 'no_paragraph',
				'label'     => $none ? 'Cited document not in Registry' : 'Cited paragraph does not exist',
				'quote'     => (string) $l['open'],
				'found'     => array(),
				'shortcode' => true,
				'detail'    => $none ? 'This link shortcode names a document the plugin does not have, so it will not be a link.' : 'This link shortcode names a paragraph the document does not have, so it will not be a link.',
			);
		}
		// Old wording: the words are an earlier wording of a paragraph, and the cite (if any) names that paragraph.
		foreach ( (array) $res['quotes'] as $q ) {
			if ( isset( $old[ $q['hash'] ] ) ) {
				$o       = $old[ $q['hash'] ];
				$flags[] = array(
					'anchor' => self::anchor_label( $o['doc'], $o['locator'] ),
					'status' => 'old_wording',
					'label'  => 'Old wording',
					'quote'  => (string) $q['excerpt'],
					'found'  => array(),
					'detail' => 'These words are an earlier wording of this paragraph' . ( '' !== $o['label'] ? ': ' . $o['label'] : '' ) . '. The current text differs.',
				);
			}
		}
		// Wording differs: most of the words are in the paragraph the author cited, and a short stretch is not. Only for a quotation
		// whose cite is firm; the first thing the author is asked is whether it is a translation or a paraphrase.
		foreach ( (array) $res['quotes'] as $q ) {
			$w = $q['wording'] ?? null;
			if ( ! is_array( $w ) || 'partial' !== $q['status'] || isset( $old[ $q['hash'] ] ) || ! empty( $res['translation'] ) ) {
				continue;
			}
			if ( $w['judged'] < self::WORDING_MIN_WORDS || $w['coverage'] < self::WORDING_MIN_COVERAGE || $w['matched'] < self::WORDING_MIN_MATCHED || $w['differing'] < 1 || $w['differing'] > self::WORDING_MAX_DIFFERING || count( $w['stretches'] ) > self::WORDING_MAX_STRETCHES ) {
				continue;
			}
			if ( isset( $answers[ $q['hash'] . '|' . $w['doc'] . '|' . (int) $w['loc'] ] ) ) {
				continue;
			}
			$bits = array();
			foreach ( $w['stretches'] as $st ) {
				$bits[] = "\u{201C}" . implode( ' ', $st ) . "\u{201D}";
			}
			$flags[] = array(
				'anchor'    => self::anchor_label( $w['doc'], $w['loc'] ),
				'status'    => 'wording',
				'label'     => 'Wording differs',
				'quote'     => (string) $q['excerpt'],
				'found'     => array(),
				'detail'    => 'Most of these words are in this paragraph, but not: ' . implode( ', ', $bits ) . '. (Spelled as the quotation has it, lower case; a few words next to it may be marked too.)',
				'stretches' => array_map( function ( $st ) {
					return implode( ' ', $st );
				}, $w['stretches'] ),
				'ask'       => 'Is this a translation or a paraphrase?',
				'hash'      => (string) $q['hash'],
				'doc'       => (string) $w['doc'],
				'loc'       => (int) $w['loc'],
			);
		}
		// Uncited: the words are in one of our documents, and nothing in the draft names a cite for them.
		foreach ( self::$show_uncited ? (array) $res['quotes'] : array() as $q ) {
			if ( empty( $q['best'] ) || '' !== trim( (string) ( $q['cite'] ?? '' ) ) || isset( $old[ $q['hash'] ] ) ) {
				continue;
			}
			// No cite of its own: nothing typed at all, or only guesses carried over from the quotation before it that the words do not bear out.
			$own = false;
			foreach ( (array) ( $q['typed'] ?? array() ) as $t ) {
				if ( empty( $t['soft'] ) ) {
					$own = true;
				}
			}
			if ( $own || ! in_array( $q['status'], array( 'low', 'conflict' ), true ) ) {
				continue;
			}
			// A footnote or note marker right after it ("[1]") means the cite is in a note this check cannot see.
			if ( preg_match( '/^[\s\x{2019}"\x{201D}]*(?:\[\s*\d{1,3}\s*\]|\(\s*\d{1,3}\s*\)|\x{00B9}|\x{00B2}|\x{00B3})/u', (string) ( $q['around']['after'] ?? '' ) ) ) {
				continue;
			}
			$flags[] = array(
				'anchor' => self::anchor_label( $q['best']['doc'], $q['best']['locators'][0] ) . ( count( $q['best']['locators'] ) > 1 ? ' (and ' . ( count( $q['best']['locators'] ) - 1 ) . ' more)' : '' ),
				'status' => 'uncited',
				'label'  => 'Uncited quotation',
				'quote'  => (string) $q['excerpt'],
				'found'  => array(),
				'detail' => 'These words are in this paragraph, and no cite was found for them.' . ( ! empty( $res['has_notes'] ) ? ' This draft has note markers: a cite in a note cannot be seen here.' : '' ),
			);
		}
		$seen_q = array();
		foreach ( (array) $res['quotes'] as $q ) {
			$seen_q[] = array(
				'quote'  => mb_substr( (string) $q['excerpt'], 0, 60 ),
				'status' => $q['status'],
				'cite'   => isset( $q['cite'] ) ? $q['cite'] : '',
				'after'  => mb_substr( (string) ( $q['around']['after'] ?? '' ), 0, 40 ),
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
