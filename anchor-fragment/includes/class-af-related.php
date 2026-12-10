<?php
/**
 * "Related citations": a block after each post with (1) other posts that cite the same texts, as a carousel, and
 * (2) the documents this post cites, as a list.
 *
 * Only confident citations count (the author typed it and the words agree, or the Catechism footnotes link it).
 * Posts are ranked by the texts they share with this one, and a text that many posts cite counts for less than a rare
 * one, so sharing Catechism 1 does not outweigh sharing a passage few posts reach for. The scopes are site-wide (the
 * default), the same author, and other sites. Other sites need AT records; until something supplies them through the
 * af_related_cross_site filter, that scope is not offered.
 *
 * Off: set the option af_related to 0, or return false from the af_related_enabled filter.
 *
 * @package AnchorFragment
 */

if ( ! defined( 'ABSPATH' ) && ! defined( 'AF_TEST' ) ) {
	exit;
}

class AF_Related {

	const OPTION   = 'af_related';
	const SCOPE    = 'af_related_scope'; // 'site' (default) or 'author'
	const SHOWN    = 8;
	const TTL      = 21600; // six hours
	const MAX_KEYS = 400;

	public static function init() {
		add_filter( 'the_content', array( __CLASS__, 'filter' ), 30 );
	}

	public static function enabled() {
		return (bool) apply_filters( 'af_related_enabled', '0' !== (string) get_option( self::OPTION, '1' ) );
	}

	/** The content filter: a post shown on its own page only. */
	public static function filter( $content ) {
		if ( ! self::enabled() || ! is_singular( AF_Graph::post_types() ) || ! in_the_loop() || ! is_main_query() ) {
			return $content;
		}
		$id   = (int) get_the_ID();
		$html = self::html( $id );
		return '' === $html ? $content : $content . $html;
	}

	/* ------------------------------------------------------------------ ranking (no WordPress needed) */

	/** A single shared text counts as evidence only if it is at least this share of the texts this post cites. */
	const SINGLE_SHARE = 0.5;
	/** Weight of the overlap between the two posts' sets of documents. */
	const DOC_BONUS = 0.1;

	/**
	 * Rank other posts by how much of their citing they share with this one.
	 *
	 * Each shared text counts for its rarity: 1 / ln(2 + n)^2, where n is the number of other posts citing it, so a text
	 * every post cites adds almost nothing. The sum is divided by the geometric mean of the two posts' sizes (the number
	 * of texts each cites), so a post that cites forty texts and shares one is not as close as a short post that shares
	 * one. A small bonus rewards posts that cite the same documents. A post qualifies only with at least two shared
	 * texts, or with one text that makes up at least half of what this post cites (a post that cites a single text is
	 * related to others citing it); weaker matches are left out rather than padded in.
	 *
	 * @param string[] $mine     "doc:loc" keys cited by the post.
	 * @param array[]  $rows     { post_id, doc, loc, author } for the other posts' edges on any of those texts.
	 * @param array    $profiles post id => doc => number of texts that post cites in that document (all its texts).
	 * @param int      $limit    Posts to return.
	 * @param int      $author   Optional: only this author's posts.
	 * @return array[] each { post_id, score, shared: string[] } best first; shared lists the rarest texts first.
	 */
	public static function rank( array $mine, array $rows, array $profiles = array(), $limit = self::SHOWN, $author = 0 ) {
		$mine_set = array_flip( $mine );
		$cited    = array(); // key => post id => true (all other posts citing it)
		$by_post  = array(); // post id => key => true
		$auth     = array();
		foreach ( $rows as $r ) {
			$key = (string) $r['doc'] . ':' . (int) $r['loc'];
			if ( ! isset( $mine_set[ $key ] ) ) {
				continue;
			}
			$pid                     = (int) $r['post_id'];
			$cited[ $key ][ $pid ]   = true;
			$by_post[ $pid ][ $key ] = true;
			$auth[ $pid ]            = (int) ( $r['author'] ?? 0 );
		}
		$my_docs = array();
		foreach ( $mine as $k ) {
			$my_docs[ explode( ':', $k )[0] ] = true;
		}
		$a   = max( 1, count( $mine ) );
		$out = array();
		foreach ( $by_post as $pid => $keys ) {
			if ( $author && $auth[ $pid ] !== (int) $author ) {
				continue;
			}
			$sum    = 0.0;
			$weight = array();
			foreach ( array_keys( $keys ) as $k ) {
				$n            = count( $cited[ $k ] );
				$weight[ $k ] = 1 / pow( log( 2 + $n ), 2 );
				$sum         += $weight[ $k ];
			}
			if ( count( $keys ) < 2 && count( $keys ) / $a < self::SINGLE_SHARE ) {
				continue;
			}
			$theirs = $profiles[ $pid ] ?? array();
			$b      = max( count( $keys ), array_sum( $theirs ) );
			$union  = count( $my_docs + array_flip( array_keys( $theirs ) ) );
			$inter  = count( array_intersect_key( $my_docs, $theirs ) );
			$score  = $sum / sqrt( $a * $b ) + self::DOC_BONUS * ( $union ? $inter / $union : 0 );
			arsort( $weight );
			$out[] = array( 'post_id' => $pid, 'score' => round( $score, 4 ), 'shared' => array_keys( $weight ) );
		}
		usort( $out, function ( $x, $y ) {
			return $y['score'] <=> $x['score'] ?: count( $y['shared'] ) <=> count( $x['shared'] ) ?: $y['post_id'] <=> $x['post_id'];
		} );
		return array_slice( $out, 0, $limit );
	}

	/** "Amoris laetitia 303" for a key, from a registry. */
	public static function label( $key, array $registry ) {
		list( $d, $l ) = explode( ':', $key );
		$name = ! empty( $registry[ $d ]['short'] ) ? $registry[ $d ]['short'] : ( $registry[ $d ]['title'] ?? $d );
		return $name . ' ' . (int) $l;
	}

	/** The documents a post cites: doc => [ locs ], documents in registry order of first appearance, texts ascending. */
	public static function by_document( array $mine ) {
		$out = array();
		foreach ( $mine as $key ) {
			list( $d, $l ) = explode( ':', $key );
			$out[ $d ][]   = (int) $l;
		}
		foreach ( $out as &$locs ) {
			sort( $locs );
		}
		uasort( $out, function ( $a, $b ) {
			return count( $b ) <=> count( $a );
		} );
		return $out;
	}

	/* ------------------------------------------------------------------ data */

	/** "doc:loc" keys the post cites, confidently. */
	public static function mine( $post_id ) {
		$out = array();
		foreach ( AF_Graph::edge_rows( array( 'status' => AF_Graph::status_set( 'high' ), 'post_id' => (int) $post_id ) ) as $r ) {
			$out[ $r['doc'] . ':' . (int) $r['loc'] ] = true;
		}
		return array_keys( $out );
	}

	/** Edges of other published posts on any of these texts. */
	public static function others( array $keys, $post_id ) {
		global $wpdb;
		if ( ! $keys ) {
			return array();
		}
		$t     = AF_Graph::table();
		$types = AF_Graph::post_types();
		$in_t  = implode( ',', array_fill( 0, count( $types ), '%s' ) );
		$in_k  = implode( ',', array_fill( 0, count( $keys ), '%s' ) );
		$sts   = AF_Graph::status_set( 'high' );
		$in_s  = implode( ',', array_fill( 0, count( $sts ), '%s' ) );
		$sql   = "SELECT c.post_id AS post_id, c.doc AS doc, c.loc_num AS loc, p.post_author AS author FROM {$t} c JOIN {$wpdb->posts} p ON p.ID = c.post_id WHERE p.post_status = 'publish' AND p.post_type IN ({$in_t}) AND c.post_id <> %d AND (c.confirmed IS NULL OR c.confirmed = 1) AND (c.status IN ({$in_s}) OR c.confirmed = 1) AND CONCAT(c.doc, ':', c.loc_num) IN ({$in_k})";
		$args  = array_merge( $types, array( (int) $post_id ), $sts, $keys );
		return (array) $wpdb->get_results( $wpdb->prepare( $sql, $args ), ARRAY_A ); // phpcs:ignore WordPress.DB
	}

	/** For these posts: post id => doc => how many texts the post cites in it (confident citations, all its texts). */
	public static function profiles( array $post_ids ) {
		global $wpdb;
		if ( ! $post_ids ) {
			return array();
		}
		$t    = AF_Graph::table();
		$sts  = AF_Graph::status_set( 'high' );
		$in_s = implode( ',', array_fill( 0, count( $sts ), '%s' ) );
		$out  = array();
		foreach ( array_chunk( array_map( 'intval', $post_ids ), 400 ) as $chunk ) {
			$in_p = implode( ',', $chunk );
			$sql  = "SELECT c.post_id AS post_id, c.doc AS doc, COUNT(DISTINCT c.loc_num) AS n FROM {$t} c WHERE c.post_id IN ({$in_p}) AND (c.confirmed IS NULL OR c.confirmed = 1) AND (c.status IN ({$in_s}) OR c.confirmed = 1) GROUP BY c.post_id, c.doc";
			foreach ( (array) $wpdb->get_results( $wpdb->prepare( $sql, $sts ), ARRAY_A ) as $r ) { // phpcs:ignore WordPress.DB
				$out[ (int) $r['post_id'] ][ (string) $r['doc'] ] = (int) $r['n'];
			}
		}
		return $out;
	}

	/** Related posts for the scopes on offer: [ 'site' => [...], 'author' => [...] ]. Cached for a few hours. */
	public static function related( $post_id ) {
		$key = 'af_rel_' . (int) $post_id . '_' . AF_VERSION;
		$hit = get_transient( $key );
		if ( is_array( $hit ) ) {
			return $hit;
		}
		$mine = self::mine( $post_id );
		$data = array( 'mine' => $mine, 'site' => array(), 'author' => array() );
		if ( $mine ) {
			$use    = array_slice( $mine, 0, self::MAX_KEYS );
			$rows     = self::others( $use, $post_id );
			$author   = (int) get_post_field( 'post_author', $post_id );
			$profiles = self::profiles( array_values( array_unique( array_map( 'intval', array_column( $rows, 'post_id' ) ) ) ) );
			$data['site']   = self::rank( $use, $rows, $profiles, self::SHOWN );
			$data['author'] = self::rank( $use, $rows, $profiles, self::SHOWN, $author );
		}
		set_transient( $key, $data, self::TTL );
		return $data;
	}

	/* ------------------------------------------------------------------ output */

	/** The parts of the block, in order: "cited" (documents this post cites) and "related" (the carousel). */
	public static function parts() {
		$opt   = (string) get_option( 'af_related_parts', 'cited,related' );
		$parts = array_values( array_intersect( array_map( 'trim', explode( ',', $opt ) ), array( 'cited', 'related' ) ) );
		$parts = (array) apply_filters( 'af_related_parts', $parts ? $parts : array( 'cited', 'related' ) );
		return array_values( array_intersect( $parts, array( 'cited', 'related' ) ) );
	}

	/** The block: one box holding the parts. Each part is its own method, so they can be shown apart or reordered. */
	public static function html( $post_id ) {
		$d = self::related( $post_id );
		if ( empty( $d['mine'] ) ) {
			return '';
		}
		$reg = AF_Service::registry();
		$out = '';
		foreach ( self::parts() as $part ) {
			$out .= 'cited' === $part ? self::cited_part( $d['mine'], $reg ) : self::related_part( $post_id, $d, $reg );
		}
		if ( '' === $out ) {
			return '';
		}
		wp_enqueue_style( 'af-related', plugins_url( 'assets/related.css', AF_DIR . 'anchor-fragment.php' ), array(), AF_VERSION );
		wp_enqueue_script( 'af-related', plugins_url( 'assets/related.js', AF_DIR . 'anchor-fragment.php' ), array(), AF_VERSION, true );
		return '<aside class="afrel" aria-label="Citations in this post and related posts">' . $out . '</aside>';
	}

	/** The carousel of posts citing the same texts, with the scope tabs. */
	public static function related_part( $post_id, array $d, array $reg ) {
		$scopes = array(
			'site'   => array( 'Across the site', $d['site'] ),
			'author' => array( 'Same author', $d['author'] ),
		);
		$cross = apply_filters( 'af_related_cross_site', null, (int) $post_id, $d['mine'] );
		if ( is_array( $cross ) ) {
			$scopes['cross'] = array( 'Other sites', $cross );
		}
		$scopes = array_filter( $scopes, function ( $s ) {
			return ! empty( $s[1] );
		} );
		if ( ! $scopes ) {
			return '';
		}
		$default = 'author' === get_option( self::SCOPE, 'site' ) ? 'author' : 'site';
		if ( ! isset( $scopes[ $default ] ) ) {
			$default = (string) key( $scopes );
		}
		$o  = '<section class="afrel-part afrel-more"><div class="afrel-head"><div><h2 class="afrel-title">You may also like…</h2><p class="afrel-note">Posts that cite the same texts</p></div>';
		if ( count( $scopes ) > 1 ) {
			$o .= '<div class="afrel-tabs" role="tablist">';
			foreach ( $scopes as $k => $s ) {
				$o .= '<button type="button" role="tab" class="afrel-tab" data-scope="' . esc_attr( $k ) . '" aria-selected="' . ( $k === $default ? 'true' : 'false' ) . '">' . esc_html( $s[0] ) . '</button>';
			}
			$o .= '</div>';
		}
		$o .= '</div>';
		foreach ( $scopes as $k => $s ) {
			$o .= '<div class="afrel-panel" data-scope="' . esc_attr( $k ) . '"' . ( $k === $default ? '' : ' hidden' ) . '>';
			$o .= '<button type="button" class="afrel-nav afrel-prev" aria-label="Previous">‹</button><ul class="afrel-track">';
			foreach ( $s[1] as $item ) {
				$o .= self::card( $item, $reg );
			}
			$o .= '</ul><button type="button" class="afrel-nav afrel-next" aria-label="Next">›</button></div>';
		}
		return $o . '</section>';
	}

	/** One carousel card: a post (from this site) or an item from another site. */
	private static function card( array $item, array $reg ) {
		if ( isset( $item['post_id'] ) ) {
			$id    = (int) $item['post_id'];
			$title = get_the_title( $id );
			$url   = get_permalink( $id );
			$img   = get_the_post_thumbnail_url( $id, 'medium_large' );
			$date  = get_the_date( '', $id );
			$site  = '';
			$labels = array_map( function ( $k ) use ( $reg ) {
				return self::label( $k, $reg );
			}, $item['shared'] );
		} else { // from another site, via the af_related_cross_site filter
			$title  = (string) ( $item['title'] ?? '' );
			$url    = (string) ( $item['url'] ?? '' );
			$img    = (string) ( $item['image'] ?? '' );
			$date   = (string) ( $item['date'] ?? '' );
			$site   = (string) ( $item['site'] ?? '' );
			$labels = array_map( 'strval', (array) ( $item['shared'] ?? array() ) );
		}
		$shown = array_slice( $labels, 0, 2 );
		$more  = count( $labels ) - count( $shown );
		$o     = '<li class="afrel-card"><a href="' . esc_url( $url ) . '">';
		$o    .= $img ? '<span class="afrel-img" style="background-image:url(' . esc_url( $img ) . ')"></span>' : '<span class="afrel-img afrel-noimg" aria-hidden="true"></span>';
		$o    .= '<span class="afrel-ttl">' . esc_html( $title ) . '</span>';
		$o    .= '<span class="afrel-meta">' . esc_html( trim( $site . ( $site && $date ? ' · ' : '' ) . $date ) ) . '</span>';
		$o    .= '<span class="afrel-shared">Cites ' . esc_html( implode( ', ', $shown ) ) . ( $more > 0 ? esc_html( ' and ' . $more . ' more' ) : '' ) . '</span>';
		return $o . '</a></li>';
	}

	/** "Cited in this post": each document with its texts as small tags. */
	public static function cited_part( array $mine, array $reg ) {
		$o = '<section class="afrel-part afrel-cited"><h2 class="afrel-title">Cited in this post</h2><ul class="afrel-docs">';
		foreach ( self::by_document( $mine ) as $doc => $locs ) {
			$title = $reg[ $doc ]['title'] ?? $doc;
			$name  = ! empty( $reg[ $doc ]['url'] ) ? '<a href="' . esc_url( $reg[ $doc ]['url'] ) . '">' . esc_html( $title ) . '</a>' : esc_html( $title );
			$o    .= '<li><span class="afrel-doc">' . $name . '</span> <span class="afrel-pills">';
			foreach ( array_slice( $locs, 0, 12 ) as $l ) {
				$o .= '<span class="afrel-pill">' . (int) $l . '</span>';
			}
			if ( count( $locs ) > 12 ) {
				$o .= '<span class="afrel-pill afrel-more-pill">+' . ( count( $locs ) - 12 ) . '</span>';
			}
			$o .= '</span></li>';
		}
		return $o . '</ul></section>';
	}
}
