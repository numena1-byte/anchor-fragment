<?php
/**
 * The [af] shortcode: links the words inside it to the paragraph of a source document.
 *
 *   [af doc="AL" p="291"]as Francis says[/af]      the words become a link to Amoris laetitia, no. 291
 *   [af doc="Laudato si" p="12"]                   no words: the link reads "LS 12"
 *   [af AL 291]as Francis says[/af]                the short form works too
 *
 * The shortcode only links. It does not quote anything, so the author's own words stay in the post. The graph records it
 * as a mention of that paragraph (basis "link"); the draft box flags a document or paragraph that does not exist.
 *
 * @package AnchorFragment
 */

if ( ! defined( 'ABSPATH' ) && ! defined( 'AF_TEST' ) ) {
	exit;
}

class AF_Shortcode {

	const TAG = 'af';

	/** [af attributes] optionally followed by words and [/af]. Group 1: the attributes. Group 2: the words, when closed. */
	const RE = '/\[af(?=[\s\]])((?:[^\]"\x{201C}\x{201D}]|"[^"]*"|\x{201C}[^\x{201D}]*\x{201D})*)\](?:((?:(?!\[af[\s\]]).)*?)\[\/af\])?/su';

	public static function init() {
		add_shortcode( self::TAG, array( __CLASS__, 'render' ) );
	}

	/**
	 * The attributes of one shortcode.
	 *
	 * @param string $s What is inside the brackets after "af".
	 * @return array { named: name => value, pos: string[] }
	 */
	public static function parse_atts( $s ) {
		// Straight quotes, whatever the text went through (Google Docs and Word turn them curly).
		$s = str_replace( array( "\xE2\x80\x9C", "\xE2\x80\x9D", "\xE2\x80\x9E", "\xE2\x80\xB3" ), '"', (string) $s );
		$named = array();
		$pos   = array();
		if ( preg_match_all( '/([A-Za-z_][\w-]*)\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\']+))|"([^"]*)"|(\S+)/u', $s, $m, PREG_SET_ORDER ) ) {
			foreach ( $m as $x ) {
				if ( isset( $x[1] ) && '' !== $x[1] ) {
					$v = '';
					foreach ( array( 2, 3, 4 ) as $g ) {
						if ( isset( $x[ $g ] ) && '' !== $x[ $g ] ) {
							$v = $x[ $g ];
						}
					}
					$named[ strtolower( $x[1] ) ] = trim( $v );
				} elseif ( isset( $x[5] ) && '' !== $x[5] ) {
					$pos[] = trim( $x[5] );
				} elseif ( isset( $x[6] ) && '' !== $x[6] ) {
					$pos[] = trim( $x[6] );
				}
			}
		}
		return array( 'named' => $named, 'pos' => $pos );
	}

	/**
	 * Read the document and paragraph a shortcode names.
	 *
	 * @param array       $atts     { named, pos } from parse_atts().
	 * @param AF_Analyzer $analyzer Knows the registry's names.
	 * @return array { status: ok|no_doc|no_paragraph, doc, loc, name, p }
	 */
	public static function resolve( array $atts, AF_Analyzer $analyzer ) {
		$n    = $atts['named'];
		$pos  = $atts['pos'];
		$doc  = '';
		foreach ( array( 'doc', 'd', 'document' ) as $k ) {
			if ( isset( $n[ $k ] ) && '' !== $n[ $k ] ) {
				$doc = $n[ $k ];
				break;
			}
		}
		$p = '';
		foreach ( array( 'p', 'no', 'n', 'para', 'paragraph', 'loc' ) as $k ) {
			if ( isset( $n[ $k ] ) && '' !== $n[ $k ] ) {
				$p = $n[ $k ];
				break;
			}
		}
		if ( '' === $doc && $pos ) {
			// [af AL 291] or [af Amoris laetitia 291]: the last number is the paragraph, the words before it the document.
			$all = implode( ' ', $pos );
			if ( preg_match( '/^(.*?)[\s,#.]*(?:nn?\.|nos?\.|#)?\s*(\d{1,6}(?:\s*[-\x{2013}]\s*\d{1,6})?)\s*$/u', $all, $m ) ) {
				$doc = trim( $m[1] );
				$p   = '' !== $p ? $p : $m[2];
			} else {
				$doc = $all;
			}
		}
		$name = trim( $doc . ' ' . $p );
		$out  = array( 'status' => 'no_doc', 'doc' => '', 'loc' => 0, 'name' => $name, 'p' => $p );
		$id   = self::doc_id( $doc, $analyzer );
		if ( '' === $id ) {
			return $out;
		}
		$out['doc']    = $id;
		$out['status'] = 'no_paragraph';
		if ( ! preg_match( '/^\D*(\d{1,6})/', $p, $m ) ) {
			return $out;
		}
		$loc = (int) $m[1];
		$max = $analyzer->doc_max( $id );
		if ( $loc < 1 || ( $max > 0 && $loc > $max ) ) {
			return $out;
		}
		$out['loc']    = $loc;
		$out['status'] = 'ok';
		return $out;
	}

	/** The registry id for a document named in the shortcode: an id, a short code ("AL"), a title or an alias. */
	private static function doc_id( $doc, AF_Analyzer $analyzer ) {
		$doc = trim( (string) $doc );
		if ( '' === $doc ) {
			return '';
		}
		$ids = $analyzer->names_in( $doc );
		if ( $ids ) {
			return (string) $ids[0];
		}
		// An id itself ("amoris-laetitia").
		$spaced = str_replace( array( '-', '_' ), ' ', strtolower( $doc ) );
		$ids    = $analyzer->names_in( $spaced );
		return $ids ? (string) $ids[0] : '';
	}

	/**
	 * Every shortcode in a text.
	 *
	 * @return array[] each { raw, open, text, status, doc, loc, name, p }; "open" is the opening tag as typed.
	 */
	public static function scan( $text, AF_Analyzer $analyzer ) {
		$out = array();
		if ( false === stripos( (string) $text, '[af' ) || ! preg_match_all( self::RE, (string) $text, $ms, PREG_SET_ORDER ) ) {
			return $out;
		}
		foreach ( $ms as $m ) {
			$closed = isset( $m[2] ) && false !== strpos( $m[0], '[/af]' );
			$open   = '[af' . $m[1] . ']';
			$out[]  = array( 'raw' => $m[0], 'open' => $open, 'text' => $closed ? trim( preg_replace( '/\s+/u', ' ', self::plain( $m[2] ) ) ) : '' ) + self::resolve( self::parse_atts( $m[1] ), $analyzer );
		}
		return $out;
	}

	/** What the graph records: the shortcodes that name a real paragraph. */
	public static function links( $text, AF_Analyzer $analyzer ) {
		return self::scan( $text, $analyzer );
	}

	/**
	 * The text with each shortcode replaced by what it shows, for the matcher: the words inside it, or the short cite
	 * ("AL 291") when it has none, so that a bare [af AL 291] after a quotation reads as its cite.
	 */
	public static function strip( $text, AF_Analyzer $analyzer ) {
		if ( false === stripos( (string) $text, '[af' ) ) {
			return $text;
		}
		return preg_replace_callback(
			self::RE,
			function ( $m ) use ( $analyzer ) {
				if ( isset( $m[2] ) && false !== strpos( $m[0], '[/af]' ) && '' !== trim( $m[2] ) ) {
					return $m[2];
				}
				$r = self::resolve( self::parse_atts( $m[1] ), $analyzer );
				return 'ok' === $r['status'] ? self::label( $r['doc'], $r['loc'] ) : '';
			},
			(string) $text
		);
	}

	/** "AL 291": the short code when the document has one, otherwise its title. */
	public static function label( $doc, $loc ) {
		$reg   = AF_Service::registry();
		$short = isset( $reg[ $doc ]['short'] ) ? (string) $reg[ $doc ]['short'] : '';
		$title = isset( $reg[ $doc ]['title'] ) ? (string) $reg[ $doc ]['title'] : (string) $doc;
		return ( '' !== $short ? $short : $title ) . ' ' . (int) $loc;
	}

	/** The link, or the plain words when the document or paragraph does not exist. */
	public static function anchor( $label_html, $url ) {
		if ( '' === (string) $url ) {
			return $label_html;
		}
		return '<a class="af-cite af-link" href="' . htmlspecialchars( (string) $url, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' ) . '" rel="noopener">' . $label_html . '</a>';
	}

	/** The shortcode callback. */
	public static function render( $atts, $content = null, $tag = '' ) {
		static $analyzer = null;
		if ( null === $analyzer ) {
			$analyzer = new AF_Analyzer( AF_Service::registry() );
		}
		$named = array();
		$pos   = array();
		foreach ( (array) $atts as $k => $v ) {
			$v = trim( (string) $v, " \t\"'\xE2\x80\x9C\xE2\x80\x9D\xE2\x80\x9E\xE2\x80\xB3" );
			if ( is_int( $k ) ) {
				$pos[] = $v;
			} else {
				$named[ strtolower( $k ) ] = $v;
			}
		}
		$r    = self::resolve( array( 'named' => $named, 'pos' => $pos ), $analyzer );
		$body = ( null !== $content && '' !== trim( (string) $content ) ) ? do_shortcode( $content ) : ( 'ok' === $r['status'] ? esc_html( self::label( $r['doc'], $r['loc'] ) ) : esc_html( $r['name'] ) );
		if ( 'ok' !== $r['status'] ) {
			return $body;
		}
		$url = AF_Cite_Links::url_for( $r['doc'], $r['loc'] );
		if ( '' === $url ) {
			$reg = AF_Service::registry();
			$url = isset( $reg[ $r['doc'] ]['url'] ) ? (string) $reg[ $r['doc'] ]['url'] : '';
		}
		return self::anchor( $body, $url );
	}

	/** Strip tags in a way that also works in the tests, where WordPress is not loaded. */
	private static function plain( $s ) {
		return function_exists( 'wp_strip_all_tags' ) ? wp_strip_all_tags( $s ) : strip_tags( (string) $s );
	}
}
