<?php
/**
 * Label format for consent texts: plain text with [text](target) links.
 *
 * Targets are privacy, cookie, terms, withdrawal, requests or an http(s) URL.
 * Every renderer (PHP, React checkout, e-mail, log) builds its output from
 * segments(), so no code ever has to parse HTML out of a label.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPOG_Label {

	const TARGETS = array( 'privacy', 'cookie', 'terms', 'withdrawal', 'requests' );

	/**
	 * @return array List of { text, href?, target? }. A link whose page does not
	 *               exist yet degrades to plain text.
	 */
	public static function segments( $label ) {
		$label = self::placeholders( (string) $label );
		$out   = array();
		$parts = preg_split( '/\[([^\]\[]+)\]\(([^()\s]+)\)/u', $label, -1, PREG_SPLIT_DELIM_CAPTURE );
		if ( false === $parts ) {
			return array( array( 'text' => $label ) );
		}
		for ( $i = 0, $n = count( $parts ); $i < $n; $i += 3 ) {
			if ( '' !== $parts[ $i ] ) {
				$out[] = array( 'text' => $parts[ $i ] );
			}
			if ( isset( $parts[ $i + 2 ] ) ) {
				$known = in_array( $parts[ $i + 2 ], self::TARGETS, true );
				$href  = $known ? WPOG_Settings::page_url( $parts[ $i + 2 ] ) : esc_url_raw( $parts[ $i + 2 ], array( 'http', 'https', 'mailto' ) );
				$seg   = array( 'text' => $parts[ $i + 1 ] );
				if ( $href ) {
					$seg['href'] = $href;
					if ( $known ) {
						$seg['target'] = $parts[ $i + 2 ];
					}
				}
				$out[] = $seg;
			}
		}
		return $out;
	}

	public static function html( $label, $link_mode = 'tab' ) {
		$html = '';
		foreach ( self::segments( $label ) as $s ) {
			if ( empty( $s['href'] ) ) {
				$html .= esc_html( $s['text'] );
				continue;
			}
			$modal = 'modal' === $link_mode && ! empty( $s['target'] ) ? ' data-wpog-doc="' . esc_attr( $s['target'] ) . '"' : '';
			$html .= '<a href="' . esc_url( $s['href'] ) . '" target="_blank" rel="noopener"' . $modal . '>' . esc_html( $s['text'] ) . '</a>';
		}
		return $html;
	}

	/** Plain text with the addresses in brackets; this is what the record keeps. */
	public static function text( $label, $with_urls = true ) {
		$text = '';
		foreach ( self::segments( $label ) as $s ) {
			$text .= $s['text'];
			if ( $with_urls && ! empty( $s['href'] ) ) {
				$text .= ' (' . $s['href'] . ')';
			}
		}
		return $text;
	}

	/** Convert a 1.x HTML label to the 2.0 format. */
	public static function from_html( $html ) {
		$html = str_replace( array( '{privacy_url}', '{terms_url}', '{cookie_url}' ), array( 'privacy', 'terms', 'cookie' ), (string) $html );
		$html = preg_replace_callback(
			'/<a\s[^>]*href=["\']([^"\']+)["\'][^>]*>(.*?)<\/a>/is',
			function ( $m ) {
				return '[' . wp_strip_all_tags( $m[2] ) . '](' . trim( $m[1] ) . ')';
			},
			$html
		);
		return self::sanitize( html_entity_decode( (string) $html, ENT_QUOTES, 'UTF-8' ) );
	}

	/** Like sanitize_textarea_field(), which would also strip %xx from the addresses. */
	public static function sanitize( $label ) {
		$label = wp_check_invalid_utf8( (string) $label );
		return trim( wp_strip_all_tags( wp_pre_kses_less_than( $label ) ) );
	}

	private static function placeholders( $label ) {
		$p       = WPOG_Settings::get( 'profile' );
		$company = $p['company'] ? $p['company'] : WPOG_Settings::site_name();
		return strtr( $label, array(
			// "S.r.l." at the end of a sentence already brings its full stop.
			'{company}.' => rtrim( $company, '.' ) . '.',
			'{company}'  => $company,
			'{site}'     => WPOG_Settings::site_name(),
			'{min_age}'  => (string) WPOG_National::digital_age( $p ),
			'{email}'    => $p['email'],
		) );
	}
}
