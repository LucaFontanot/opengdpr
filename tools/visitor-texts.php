<?php
/**
 * Lists every text shown to visitors, for tools/i18n.mjs. Run with WP-CLI:
 * wp eval-file tools/visitor-texts.php
 *
 * Texts are written in the code as an Italian and an English literal. Either may
 * be put together with '.' and '?:'; every sentence that can come out is listed.
 * Prints { texts: [ { it, en, used } ], plurals: [ { it, en, used } ], labels: [],
 * translations: { language: { English text: translation } }, errors: [] }.
 */

if ( ! defined( 'WP_CLI' ) ) {
	exit;
}

class Liberonda_Privacy_Visitor_Texts {

	/** Calls that take the two literals, with the position of the Italian one. */
	const CALLS = array( '->t' => 0, '->p' => 0, '$add' => 1, '$text' => 0, '::pick' => 0, '::each' => 0, '->h' => 0, '$interest' => 0 );

	private $tokens;
	private $at;
	private $path;
	private $out = array( 'texts' => array(), 'plurals' => array(), 'errors' => array() );

	public function run() {
		$dir = LIBERONDA_PRIVACY_PLUGIN_DIR . 'includes/';
		foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ) ) as $file ) {
			$path = substr( $file->getPathname(), strlen( LIBERONDA_PRIVACY_PLUGIN_DIR ) );
			if ( 'php' === $file->getExtension() && 'includes/services/library.php' !== $path ) {
				$this->file( $path );
			}
		}
		foreach ( Liberonda_Privacy_Language::MONTHS as $it => $month ) {
			$this->add( 'texts', $it, $month, 'month in a date such as "{day} {month} {year}"' );
		}
		foreach ( Liberonda_Privacy_Facts::PAIRS as $pair ) {
			list( $it, $en ) = explode( '|', $pair );
			$this->add( 'texts', $it, $en, 'country' );
		}
		foreach ( Liberonda_Privacy_Texts::catalog() as $key => $t ) {
			$this->add( 'texts', $t['it'], $t['en'], 'text "' . $key . '": ' . $t['label'] );
		}
		foreach ( require $dir . 'services/library.php' as $slug => $s ) {
			if ( isset( $s['name_en'] ) ) {
				$this->add( 'texts', $s['name'], $s['name_en'], "service $slug, name" );
			}
			$this->add( 'texts', $s['purpose']['it'], $s['purpose']['en'], "service $slug, what it is for" );
			foreach ( $s['cookies'] as $c ) {
				if ( isset( $c['purpose'] ) ) {
					$this->add( 'texts', $c['purpose']['it'], $c['purpose']['en'], "cookie {$c['name']} of $slug" );
				}
			}
		}
		$sort = function ( $a, $b ) {
			return strnatcmp( $a['used'][0], $b['used'][0] );
		};
		foreach ( array( 'texts', 'plurals' ) as $kind ) {
			uasort( $this->out[ $kind ], $sort );
			$this->out[ $kind ] = array_values( $this->out[ $kind ] );
		}
		$this->out['labels']       = array_values( array_unique( wp_list_pluck( Liberonda_Privacy_Texts::catalog(), 'label' ) ) );
		$this->out['translations'] = array();
		foreach ( glob( LIBERONDA_PRIVACY_PLUGIN_DIR . 'languages/visitors/*.php' ) as $path ) {
			$this->out['translations'][ basename( $path, '.php' ) ] = require $path;
		}
		$this->out['translations'] = (object) $this->out['translations'];
		echo wp_json_encode( $this->out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
	}

	private function add( $kind, $it, $en, $used ) {
		$key = 'plurals' === $kind ? $en[1] : $en;
		if ( '' === $key ) {
			return;
		}
		$row = isset( $this->out[ $kind ][ $key ] ) ? $this->out[ $kind ][ $key ] : array( 'it' => $it, 'en' => $en, 'used' => array() );
		if ( ! in_array( $used, $row['used'], true ) ) {
			$row['used'][] = $used;
		}
		$this->out[ $kind ][ $key ] = $row;
	}

	private function file( $path ) {
		$this->path   = $path;
		$this->tokens = array_values( array_filter( token_get_all( file_get_contents( LIBERONDA_PRIVACY_PLUGIN_DIR . $path ) ), function ( $t ) {
			return ! is_array( $t ) || ! in_array( $t[0], array( T_WHITESPACE, T_COMMENT, T_DOC_COMMENT ), true );
		} ) );
		$count = count( $this->tokens );
		for ( $i = 2; $i < $count; $i++ ) {
			if ( '(' !== $this->text( $i ) || 'function' === $this->text( $i - 2 ) ) {
				continue;
			}
			$before = $this->text( $i - 2 );
			$name   = ( in_array( $before, array( '->', '::' ), true ) ? $before : '' ) . $this->text( $i - 1 );
			$plural = '::plural' === $name || '->n' === $name;
			if ( ! $plural && ( ! isset( self::CALLS[ $name ] ) || ( '$add' === $name && false === strpos( $path, '/documents/' ) ) ) ) {
				continue;
			}
			$line = $this->line( $i );
			try {
				$args  = $this->arguments( $i + 1 );
				$first = $plural ? 1 : self::CALLS[ $name ];
				if ( ! isset( $args[ $first + 1 ] ) ) {
					continue;
				}
				// Texts handed on from one helper to the next.
				if ( '$it' === $this->text( $args[ $first ][0] ) ) {
					continue;
				}
				if ( $plural ) {
					$pair = array( $this->pair( $args[ $first ] ), $this->pair( $args[ $first + 1 ] ) );
					$this->add( 'plurals', $pair[0], $pair[1], "$path:$line" );
					continue;
				}
				$it = $this->sentences( $args[ $first ] );
				foreach ( $this->sentences( $args[ $first + 1 ] ) as $s ) {
					$match = array_filter( $it, function ( $o ) use ( $s ) {
						return ! array_diff_assoc( array_intersect_key( $o['when'], $s['when'] ), $s['when'] );
					} );
					$this->add( 'texts', $match ? reset( $match )['text'] : '', $s['text'], "$path:$line" . ( '$interest' === $name ? ', fills {reason}' : '' ) );
				}
			} catch ( Exception $e ) {
				$this->out['errors'][] = "$path:$line " . $e->getMessage();
			}
		}
	}

	private function text( $i ) {
		return is_array( $this->tokens[ $i ] ) ? $this->tokens[ $i ][1] : $this->tokens[ $i ];
	}

	private function line( $i ) {
		while ( ! is_array( $this->tokens[ $i ] ) ) {
			$i--;
		}
		return $this->tokens[ $i ][2];
	}

	/** Start and end of each argument from a position after the opening bracket. */
	private function arguments( $i ) {
		$out   = array();
		$start = $i;
		$depth = 0;
		for ( ; ; $i++ ) {
			$t = $this->text( $i );
			if ( 0 === $depth && ( ',' === $t || ')' === $t ) ) {
				if ( $i > $start ) {
					$out[] = array( $start, $i );
				}
				if ( ')' === $t ) {
					return $out;
				}
				$start = $i + 1;
			} elseif ( in_array( $t, array( '(', '[', '{' ), true ) ) {
				$depth++;
			} elseif ( in_array( $t, array( ')', ']', '}' ), true ) ) {
				$depth--;
			}
		}
	}

	/** array( 'one', 'many' ) */
	private function pair( $range ) {
		$args = 'array' === $this->text( $range[0] ) ? $this->arguments( $range[0] + 2 ) : array();
		if ( 2 !== count( $args ) ) {
			throw new Exception( 'needs array( one, many )' );
		}
		return array( $this->sentences( $args[0] )[0]['text'], $this->sentences( $args[1] )[0]['text'] );
	}

	/** Every text an argument can become: [ { text, when: { condition: yes or no } } ]. */
	private function sentences( $range ) {
		$this->at = $range[0];
		$out      = $this->expression( $range[1] );
		if ( $this->at !== $range[1] ) {
			throw new Exception( 'is not a literal: ' . $this->source( $this->at, $range[1] ) );
		}
		return $out;
	}

	private function source( $from, $to ) {
		return implode( ' ', array_map( array( $this, 'text' ), $from < $to ? range( $from, $to - 1 ) : array() ) );
	}

	/** Position of the '?' of a condition at this level, or 0. */
	private function question( $end ) {
		$depth = 0;
		for ( $i = $this->at; $i < $end; $i++ ) {
			$t = $this->text( $i );
			if ( '(' === $t || '[' === $t ) {
				$depth++;
			} elseif ( ')' === $t || ']' === $t ) {
				if ( --$depth < 0 ) {
					return 0;
				}
			} elseif ( 0 === $depth && ( '?' === $t || ':' === $t ) ) {
				return '?' === $t ? $i : 0;
			}
		}
		return 0;
	}

	private function expression( $end ) {
		$mark = $this->question( $end );
		if ( $mark ) {
			$condition = $this->source( $this->at, $mark );
			$this->at  = $mark + 1;
			$yes       = $this->expression( $end );
			$this->expect( ':' );
			$no = $this->expression( $end );
			return array_merge( $this->given( $yes, $condition, true ), $this->given( $no, $condition, false ) );
		}
		$out = $this->part( $end );
		while ( $this->at < $end && '.' === $this->text( $this->at ) ) {
			$this->at++;
			$next = $this->part( $end );
			$all  = array();
			foreach ( $out as $a ) {
				foreach ( $next as $b ) {
					if ( ! array_diff_assoc( array_intersect_key( $a['when'], $b['when'] ), $b['when'] ) ) {
						$all[] = array( 'text' => $a['text'] . $b['text'], 'when' => $a['when'] + $b['when'] );
					}
				}
			}
			$out = $all;
		}
		return $out;
	}

	private function given( $list, $condition, $value ) {
		$out = array();
		foreach ( $list as $s ) {
			if ( ! isset( $s['when'][ $condition ] ) || $s['when'][ $condition ] === $value ) {
				$s['when'][ $condition ] = $value;
				$out[]                   = $s;
			}
		}
		return $out;
	}

	private function expect( $text ) {
		if ( $text !== $this->text( $this->at ) ) {
			throw new Exception( "expected '$text' at '" . $this->text( $this->at ) . "'" );
		}
		$this->at++;
	}

	private function part( $end ) {
		$t = $this->tokens[ $this->at ];
		if ( '(' === $t ) {
			$this->at++;
			$out = $this->expression( $end );
			$this->expect( ')' );
			return $out;
		}
		if ( ! is_array( $t ) || T_CONSTANT_ENCAPSED_STRING !== $t[0] ) {
			throw new Exception( 'is not a literal: ' . $this->source( $this->at, min( $end, $this->at + 8 ) ) );
		}
		$this->at++;
		$text = "'" === $t[1][0] ? str_replace( array( "\\'", '\\\\' ), array( "'", '\\' ), substr( $t[1], 1, -1 ) ) : stripcslashes( substr( $t[1], 1, -1 ) );
		return array( array( 'text' => $text, 'when' => array() ) );
	}
}

( new Liberonda_Privacy_Visitor_Texts() )->run();
