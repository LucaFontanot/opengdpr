<?php
/**
 * The sentences of the documents in the owner's words.
 *
 * Every text a document is made of can be replaced. A replacement belongs to one
 * document and one language and is kept under the built-in text it replaces, so
 * it stops applying when an update brings another text or when the site no longer
 * needs the sentence. The editor then lists it among those not in use.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Liberonda_Privacy_Phrases {

	/** Longest text the owner can write in place of one sentence. */
	const MAX = 5000;

	/** Between a text and the thing it belongs to, for texts that repeat with another meaning. */
	const ABOUT = "\u{E003}";

	const TAGS = array( 'strong' => array(), 'b' => array(), 'em' => array(), 'i' => array(), 'br' => array() );

	/** @var array { id: { key, vars, law, plain } } of the texts asked for while a preview is written. */
	public static $seen = array();

	public static function id( $key ) {
		return substr( md5( $key ), 0, 12 );
	}

	/** The built-in text without what it belongs to. */
	private static function text( $key ) {
		return explode( self::ABOUT, $key, 2 )[0];
	}

	/** Spaces around a text join it to its neighbours: they are ours and always stay. */
	private static function edges( $text ) {
		preg_match( '/^([\s\x{00A0}\x{202F}]*)(.*?)([\s\x{00A0}\x{202F}]*)$/su', $text, $m );
		return $m ? array_slice( $m, 1 ) : array( '', $text, '' );
	}

	/** Safe HTML from the owner's words. A removed text leaves nothing, not even its spaces. */
	public static function dress( $own, $key, $plain ) {
		$own = trim( wp_kses( $own, self::TAGS ) );
		if ( '' === $own ) {
			return '';
		}
		list( $before, , $after ) = self::edges( self::text( $key ) );
		return $before . ( $plain ? esc_html( wp_strip_all_tags( $own ) ) : preg_replace( '/\R/u', '<br>', $own ) ) . $after;
	}

	/** The words that stand in the document when the owner has written none. */
	public static function built_in( $key ) {
		return self::edges( self::text( $key ) )[1];
	}

	/** What may be stored. dress() makes it safe again when it is shown. */
	private static function clean( $text ) {
		$text = preg_replace( '/[\x{E000}-\x{E003}]|\r/u', '', wp_check_invalid_utf8( (string) $text ) );
		return mb_substr( trim( str_replace( '&amp;', '&', wp_kses( $text, self::TAGS ) ) ), 0, self::MAX );
	}

	/** Remove what a taken away sentence leaves behind, and full stops written twice. */
	public static function tidy( $html ) {
		do {
			$before = $html;
			$html   = preg_replace( '~<(p|li|ul|h3|h4)(?: class="[^"]*")?>\s*</\1>~', '', $html );
		} while ( $html !== $before );
		return preg_replace( '/(?<!\.)\.\.(?!\.)/', '.', $html );
	}

	/* ------------------------------------------------------------- Editor */

	/** Ids in the order in which they appear in a marked text. */
	private static function ids( $html ) {
		preg_match_all( '/' . Liberonda_Privacy_Facts::OPEN . '#([0-9a-f]{12})' . Liberonda_Privacy_Facts::NAMED . '/u', $html, $m );
		return $m[1];
	}

	/**
	 * Everything that can be rewritten in a document.
	 *
	 * @param array  $sections Marked sections.
	 * @param string $frame    Marked HTML of what is around them.
	 * @param array  $own      { built-in text: the owner's } in this language.
	 * @return array { groups: [ { id, title, enabled, ids } ], texts: { id: text }, unused: [] }
	 */
	public static function listing( $sections, $frame, $own ) {
		$groups = array();
		$count  = array();
		$heads  = array();
		foreach ( $sections as $s ) {
			$ids      = array_merge( self::ids( $s['title'] ), self::ids( $s['body'] ) );
			$groups[] = array( 'id' => $s['id'], 'title' => Liberonda_Privacy_Facts::plain( $s['title'] ), 'enabled' => $s['enabled'], 'ids' => $ids );
			$heads    = array_merge( $heads, self::ids( $s['title'] ) );
			preg_match_all( '~<(?:h\d|dt|th|button)\b[^>]*>(' . Liberonda_Privacy_Facts::OPEN . '#[0-9a-f]{12}' . Liberonda_Privacy_Facts::NAMED . ')~u', $s['body'], $m );
			$heads = array_merge( $heads, self::ids( implode( '', $m[1] ) ) );
		}
		$groups[] = array( 'id' => '', 'title' => '', 'enabled' => true, 'ids' => self::ids( $frame ) );
		$texts    = array();
		foreach ( $groups as $i => $g ) {
			foreach ( $g['ids'] as $id ) {
				$count[ $id ] = isset( $count[ $id ] ) ? $count[ $id ] + 1 : 1;
			}
			$groups[ $i ]['ids'] = array_values( array_unique( $g['ids'] ) );
		}
		foreach ( array_intersect_key( self::$seen, $count ) as $id => $p ) {
			$text         = self::edges( self::text( $p['key'] ) )[1];
			$texts[ $id ] = array(
				'text'  => $text,
				'own'   => isset( $own[ $p['key'] ] ) ? $own[ $p['key'] ] : null,
				'vars'  => (object) array_map( array( 'Liberonda_Privacy_Facts', 'plain' ), $p['vars'] ),
				'times' => $count[ $id ],
				'law'   => $p['law'],
				'plain' => $p['plain'],
				'head'  => in_array( $id, $heads, true ),
			);
		}
		$unused = array();
		foreach ( $own as $key => $words ) {
			if ( ! isset( $texts[ self::id( $key ) ] ) ) {
				$unused[] = array( 'id' => self::id( $key ), 'text' => self::edges( self::text( $key ) )[1], 'own' => $words );
			}
		}
		$groups = array_values( array_filter( $groups, function ( $g ) {
			return $g['ids'];
		} ) );
		return array( 'groups' => $groups, 'texts' => (object) $texts, 'unused' => $unused );
	}

	/**
	 * Apply changes of the editor. Call it right after a preview, which tells what the texts are.
	 *
	 * @param array $own     Stored texts of the language.
	 * @param array $changes { id: new text, or null for the built-in one }.
	 * @param array $texts   'texts' of listing().
	 * @return array|WP_Error The new stored texts.
	 */
	public static function change( $own, $changes, $texts ) {
		$keys = array();
		foreach ( array_keys( $own ) as $key ) {
			$keys[ self::id( $key ) ] = (string) $key;
		}
		foreach ( self::$seen as $id => $p ) {
			$keys[ $id ] = $p['key'];
		}
		foreach ( $changes as $id => $words ) {
			if ( ! isset( $keys[ $id ] ) ) {
				return new WP_Error( 'liberonda_privacy_text_gone', __( 'This text is no longer in the document. Reload the page.', 'liberonda-privacy' ), array( 'status' => 409 ) );
			}
			$key = $keys[ $id ];
			if ( ! is_string( $words ) ) {
				unset( $own[ $key ] );
				continue;
			}
			if ( mb_strlen( $words ) > self::MAX ) {
				/* translators: %d: number of characters */
				return new WP_Error( 'liberonda_privacy_text_long', sprintf( __( 'A text can have at most %d characters.', 'liberonda-privacy' ), self::MAX ), array( 'status' => 400 ) );
			}
			$words = self::clean( $words );
			$about = isset( $texts[ $id ] ) ? $texts[ $id ] : array( 'head' => false, 'vars' => array(), 'text' => '' );
			if ( '' === $words && $about['head'] ) {
				return new WP_Error( 'liberonda_privacy_text_title', __( 'A title cannot be empty. To hide a whole section, switch it off under “Sections”.', 'liberonda-privacy' ), array( 'status' => 400 ) );
			}
			preg_match_all( '/\{([a-z_]+)\}/', $words, $m );
			$wrong = array_diff( $m[1], array_keys( (array) $about['vars'] ) );
			if ( $wrong ) {
				/* translators: %s: a word in braces, such as {name} */
				return new WP_Error( 'liberonda_privacy_text_field', sprintf( __( 'The site cannot fill in %s in this sentence.', 'liberonda-privacy' ), '{' . reset( $wrong ) . '}' ), array( 'status' => 400 ) );
			}
			if ( $words === $about['text'] ) {
				unset( $own[ $key ] );
			} else {
				$own[ $key ] = $words;
			}
		}
		return $own;
	}

	/** Texts from an exported file: { locale: { built-in text: the owner's } }. */
	public static function import( $saved, $in ) {
		foreach ( (array) $in as $locale => $texts ) {
			if ( ! preg_match( '/^[a-z]{2,3}(_[A-Za-z0-9]+)*$/', (string) $locale ) ) {
				continue;
			}
			foreach ( array_filter( (array) $texts, 'is_string' ) as $key => $words ) {
				if ( '' !== trim( (string) $key ) && mb_strlen( (string) $key ) <= self::MAX ) {
					$saved[ $locale ][ $key ] = self::clean( $words );
				}
			}
		}
		return $saved;
	}
}
