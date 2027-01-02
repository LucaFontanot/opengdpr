<?php
/**
 * Tag processor that can also replace whole elements.
 *
 * The parent changes attributes only. Here replacements are collected as spans
 * of the original HTML and applied in one pass at the end.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Liberonda_Privacy_HTML extends WP_HTML_Tag_Processor {

	/** @var array { offset, length, text } in document order. */
	private $changes = array();

	/** Position and length of the current tag, up to the closing tag for elements that hold text. */
	public function span() {
		$this->set_bookmark( 'here' );
		$b      = $this->bookmarks['here'];
		$start  = $b->start;
		$length = $b->length;
		// WordPress 6.5 leaves out the closing ">".
		if ( '>' !== substr( $this->html, $start + $length - 1, 1 ) && '>' === substr( $this->html, $start + $length, 1 ) ) {
			++$length;
		}
		$name = $this->get_tag();
		if ( $this->is_tag_closer() || ! in_array( $name, array( 'SCRIPT', 'STYLE', 'IFRAME' ), true ) ) {
			return array( $start, $length );
		}
		// Some versions of WordPress already count the text and the closing tag, others stop at the opening one.
		$open = strlen( self::first_tag( substr( $this->html, $start, $length ) ) );
		if ( $length <= $open && preg_match( '#</' . $name . '(?=[\s/>])#i', $this->html, $m, PREG_OFFSET_CAPTURE, $start + $open ) ) {
			$length = $m[0][1] - $start + 1 + strlen( self::first_tag( '<' . substr( $this->html, $m[0][1] + 2 ) ) );
		}
		return array( $start, $length );
	}

	/** The tag at the start of a piece of HTML, up to its own ">" and not one inside an attribute. */
	public static function first_tag( $html ) {
		// Under another name it is an ordinary tag, so nothing that follows belongs to it.
		$t = new self( '<x-' . substr( $html, 1 ) );
		if ( ! $t->next_tag() ) {
			return $html;
		}
		$span = $t->span();
		return substr( $html, 0, $span[1] - 2 );
	}

	public function slice( $span ) {
		return substr( $this->html, $span[0], $span[1] );
	}

	public function replace( $offset, $length, $text ) {
		$this->changes[] = array( $offset, $length, $text );
	}

	/** The document with every replacement applied. */
	public function result() {
		usort( $this->changes, function ( $a, $b ) {
			// What is only added goes before what is replaced in the same place.
			return $a[0] === $b[0] ? $a[1] - $b[1] : $a[0] - $b[0];
		} );
		$out = '';
		$at  = 0;
		foreach ( $this->changes as $c ) {
			if ( $c[0] < $at ) {
				continue;
			}
			$out .= substr( $this->html, $at, $c[0] - $at ) . $c[2];
			$at   = $c[0] + $c[1];
		}
		return $out . substr( $this->html, $at );
	}
}
