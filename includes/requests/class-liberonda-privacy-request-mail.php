<?php
/**
 * Transactional e-mails of the requests module. A message is a list of blocks
 * rendered both as HTML and as plain text, so the two versions always agree.
 *
 * Blocks: array( 'p', text ), array( 'quote', text ), array( 'facts', { label: value } ),
 * array( 'list', texts ), array( 'button', label, url ), array( 'small', text, url ).
 * The url of a small text is optional: where it stands in the text it becomes a link.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Liberonda_Privacy_Request_Mail {

	private static $plain = '';

	/** Text from the catalogue with its {placeholders} filled in. */
	public static function text( $key, $locale, $vars = array() ) {
		$profile = Liberonda_Privacy_Settings::get( 'profile' );
		$vars   += array(
			'site'    => Liberonda_Privacy_Settings::site_name(),
			'company' => $profile['company'] ? $profile['company'] : Liberonda_Privacy_Settings::site_name(),
			'email'   => self::contact(),
		);
		$map = array();
		foreach ( $vars as $k => $v ) {
			$map[ '{' . $k . '}' ] = (string) $v;
		}
		return strtr( Liberonda_Privacy_Texts::get( $key, $locale ), $map );
	}

	/** Address where the site owner receives requests. */
	public static function inbox() {
		foreach ( array( Liberonda_Privacy_Settings::get( 'requests', 'notify_email' ), Liberonda_Privacy_Settings::get( 'profile', 'email' ) ) as $email ) {
			if ( is_email( $email ) ) {
				return $email;
			}
		}
		return get_option( 'admin_email' );
	}

	/** Language of the site owner. On translated sites get_locale() is the visitor's. */
	public static function owner_locale() {
		return Liberonda_Privacy_Languages::owner();
	}

	/** Address shown to visitors; the site name when there is none, never the administrator's login address. */
	public static function contact() {
		foreach ( array( Liberonda_Privacy_Settings::get( 'profile', 'email' ), Liberonda_Privacy_Settings::get( 'requests', 'notify_email' ) ) as $email ) {
			if ( is_email( $email ) ) {
				return $email;
			}
		}
		return Liberonda_Privacy_Settings::site_name();
	}

	/**
	 * Text typed by a visitor, made safe for a message that may reach somebody
	 * else: nothing a mail program would turn into a link, so the form is of no
	 * use for spam or deception.
	 *
	 * @param string $keep Text to leave alone, for example the address of the recipient.
	 */
	public static function harmless( $text, $keep = '' ) {
		// Characters nobody sees can hide a link or turn the direction of the text.
		$text  = (string) preg_replace( '/[^\P{Cc}\t\r\n]|[\x{00AD}\x{034F}\x{061C}\x{115F}\x{1160}\x{17B4}\x{17B5}\x{180B}-\x{180F}\x{200B}-\x{200F}\x{2028}-\x{202E}\x{2060}-\x{206F}\x{3164}\x{FE00}-\x{FE0F}\x{FEFF}\x{FFA0}\x{FFF9}-\x{FFFB}\x{E0000}-\x{E0FFF}]/u', '', (string) $text );
		// Joined to other text, the address could be part of a link.
		$parts = '' === $keep ? array( $text ) : preg_split( '~(?<![\w.@/:-])' . preg_quote( $keep, '~' ) . '(?!\.?[\w@/:-])~u', $text );
		return implode( $keep, array_map( array( __CLASS__, 'break_links' ), $parts ) );
	}

	/** Spaces are put in and only slashes are taken out; repeated, because one change can complete another link. */
	private static function break_links( $text ) {
		$dot = '[.\x{2024}\x{3002}\x{FE52}\x{FF0E}\x{FF61}]';
		do {
			$before = $text;
			$text   = (string) preg_replace( array(
				'~\b([a-z][a-z0-9+.\-]*):(?=\S)~iu',
				'~[/\\\\]{2,}~',
				"~(?<=\S)($dot)(?=[\p{L}\p{M}]{2})|(?<=\bwww)($dot)(?=\S)~iu",
				"~(?<=\d)$dot(?=\d+ ?$dot ?\d+ ?$dot ?\d)~u",
			), array( '$1: ', ' ', '$1$2 ', '. ' ), $text );
		} while ( $text !== $before );
		return $text;
	}

	/** A name for a greeting, harmless and short. */
	public static function short_name( $name ) {
		return mb_substr( self::harmless( $name ), 0, 60 );
	}

	/** Counts one use per address and day; false once there were more than $max. */
	public static function quota( $bucket, $key, $max ) {
		return Liberonda_Privacy_REST::hit( $bucket . '|' . strtolower( $key ), DAY_IN_SECONDS ) <= $max;
	}

	/** @return bool Whether WordPress accepted the message for delivery. */
	public static function send( $to, $subject, $blocks, $locale, $reply_to = '' ) {
		if ( ! is_email( $to ) ) {
			return false;
		}
		$headers = array( 'Content-Type: text/html; charset=UTF-8' );
		if ( is_email( $reply_to ) ) {
			$headers[] = 'Reply-To: ' . $reply_to;
		}
		self::$plain = self::plain( $blocks );
		add_action( 'phpmailer_init', array( __CLASS__, 'attach_plain' ) );
		add_filter( 'wp_mail_from_name', array( __CLASS__, 'from_name' ), 5 );
		$ok = wp_mail( $to, self::one_line( $subject ), self::html( $subject, $blocks, $locale ), $headers );
		remove_action( 'phpmailer_init', array( __CLASS__, 'attach_plain' ) );
		remove_filter( 'wp_mail_from_name', array( __CLASS__, 'from_name' ), 5 );
		return (bool) $ok;
	}

	/** The site instead of "WordPress"; a name chosen elsewhere stays. */
	public static function from_name( $name ) {
		return 'WordPress' === $name ? Liberonda_Privacy_Settings::site_name() : $name;
	}

	public static function attach_plain( $mailer ) {
		$mailer->AltBody = self::$plain; // phpcs:ignore WordPress.NamingConventions.ValidVariableName
	}

	private static function one_line( $text ) {
		return trim( preg_replace( '/\s+/u', ' ', $text ) );
	}

	public static function plain( $blocks ) {
		$out = array();
		foreach ( $blocks as $b ) {
			switch ( $b[0] ) {
				case 'facts':
					$lines = array();
					foreach ( $b[1] as $label => $value ) {
						$lines[] = $label . ': ' . $value;
					}
					$out[] = implode( "\n", $lines );
					break;
				case 'list':
					$out[] = '- ' . implode( "\n- ", $b[1] );
					break;
				case 'button':
					$out[] = $b[1] . ":\n" . $b[2];
					break;
				case 'quote':
					$out[] = '> ' . str_replace( "\n", "\n> ", $b[1] );
					break;
				default:
					$out[] = $b[1];
			}
		}
		return implode( "\n\n", $out ) . "\n\n-- \n" . Liberonda_Privacy_Settings::site_name() . "\n" . home_url( '/' );
	}

	/** @param string $html Text already escaped. */
	private static function linked( $html, $url ) {
		return '' === $url ? $html : str_replace( esc_html( $url ), '<a href="' . esc_url( $url ) . '" style="color:inherit">' . esc_html( $url ) . '</a>', $html );
	}

	public static function html( $title, $blocks, $locale ) {
		$colors = Liberonda_Privacy_Settings::get( 'design', 'colors' );
		$button = substr( $colors['button'], 0, 7 );
		$label  = substr( $colors['button_text'], 0, 7 );
		$body   = '';
		foreach ( $blocks as $b ) {
			switch ( $b[0] ) {
				case 'facts':
					$rows = '';
					foreach ( $b[1] as $k => $v ) {
						$rows .= '<tr><td style="padding:8px 16px 8px 0;color:#5b6478;vertical-align:top;white-space:nowrap">' . esc_html( $k ) . '</td><td style="padding:8px 0;vertical-align:top">' . nl2br( esc_html( $v ) ) . '</td></tr>';
					}
					$body .= '<table role="presentation" cellpadding="0" cellspacing="0" style="width:100%;margin:0 0 20px;border-top:1px solid #d9dee8;border-bottom:1px solid #d9dee8;font-size:15px">' . $rows . '</table>';
					break;
				case 'list':
					$body .= '<ul style="margin:0 0 20px;padding-left:20px">';
					foreach ( $b[1] as $li ) {
						$body .= '<li style="margin:0 0 6px">' . esc_html( $li ) . '</li>';
					}
					$body .= '</ul>';
					break;
				case 'button':
					$body .= '<p style="margin:0 0 24px"><a href="' . esc_url( $b[2] ) . '" style="display:inline-block;background:' . esc_attr( $button ) . ';color:' . esc_attr( $label ) . ';padding:12px 22px;border-radius:8px;text-decoration:none;font-weight:600">' . esc_html( $b[1] ) . '</a></p>';
					break;
				case 'quote':
					$body .= '<div style="margin:0 0 20px;padding:14px 16px;background:#f4f6fa;border-radius:8px">' . nl2br( esc_html( $b[1] ) ) . '</div>';
					break;
				case 'small':
					$body .= '<p style="margin:0 0 16px;color:#5b6478;font-size:14px">' . self::linked( nl2br( esc_html( $b[1] ) ), isset( $b[2] ) ? $b[2] : '' ) . '</p>';
					break;
				default:
					$body .= '<p style="margin:0 0 16px">' . nl2br( esc_html( $b[1] ) ) . '</p>';
			}
		}
		$site = esc_html( Liberonda_Privacy_Settings::site_name() );
		return '<!DOCTYPE html><html lang="' . esc_attr( str_replace( '_', '-', $locale ) ) . '"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width"><title>' . esc_html( $title ) . '</title></head>'
			. '<body style="margin:0;padding:24px 12px;background:#f4f6fa;font-family:-apple-system,Segoe UI,Roboto,Helvetica,Arial,sans-serif;font-size:16px;line-height:1.55;color:#1c2333">'
			. '<table role="presentation" cellpadding="0" cellspacing="0" align="center" style="width:100%;max-width:560px;margin:0 auto;background:#ffffff;border:1px solid #d9dee8;border-radius:12px"><tr><td style="padding:28px">'
			. '<p style="margin:0 0 20px;color:#5b6478;font-size:14px">' . $site . '</p>'
			. '<h1 style="margin:0 0 18px;font-size:21px;line-height:1.3">' . esc_html( $title ) . '</h1>' . $body
			. '</td></tr></table><p style="max-width:560px;margin:16px auto 0;text-align:center;font-size:13px"><a href="' . esc_url( home_url( '/' ) ) . '" style="color:#5b6478">' . $site . '</a></p></body></html>';
	}
}
