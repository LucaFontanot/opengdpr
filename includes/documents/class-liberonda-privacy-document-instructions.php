<?php
/**
 * The official model instructions on withdrawal, filled in with the facts of
 * the site. The wording is in withdrawal-instructions.php and never changes
 * with the texts for visitors; only the short lines that say which case a
 * sentence is for are ours.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Liberonda_Privacy_Document_Instructions {

	/** @var array { language: { key: official text } } */
	private static $wording = null;

	/** One complete model for each kind of contract, or '' where the model of the directive does not apply. */
	public static function html( Liberonda_Privacy_Facts $f ) {
		if ( ! $f->to_consumers() || 'UK' === $f->regime || ! $f->reaches_eu() ) {
			return '';
		}
		$kinds = array();
		if ( $f->sells( 'physical' ) ) {
			$kinds['goods'] = $f->t( 'Se acquisti prodotti', 'If you buy goods' );
		}
		// A subscription is a regular delivery when the shop sells goods, a service otherwise.
		if ( $f->sells( 'services' ) || ( $f->sells( 'subscriptions' ) && ! $f->sells( 'physical' ) ) ) {
			$kinds['services'] = $f->t( 'Se acquisti servizi', 'If you buy services' );
		}
		if ( $f->sells( 'digital' ) ) {
			$kinds['digital'] = $f->t( 'Se acquisti contenuti digitali senza supporto materiale', 'If you buy digital content without a tangible medium' );
		}
		$html = '';
		foreach ( $kinds as $kind => $title ) {
			$html .= count( $kinds ) > 1 ? '<h3>' . $title . '</h3>' . self::model( $f, $kind, 'h4' ) : self::model( $f, $kind, 'h3' );
		}
		return $html;
	}

	/**
	 * Official texts in the language of the document. Owners in Italy have the wording of the
	 * Codice del consumo. The owner can change them too: the editor warns that they are set by law.
	 */
	private static function wording( Liberonda_Privacy_Facts $f ) {
		if ( null === self::$wording ) {
			self::$wording = require __DIR__ . '/withdrawal-instructions.php';
		}
		$lang = isset( self::$wording[ $f->lang ] ) ? $f->lang : 'en';
		$out  = ( 'it' === $lang && 'IT' === $f->regime ? self::$wording['it_IT'] : array() ) + self::$wording[ $lang ];
		$vars = array(
			'{start}'   => '…',
			'{person}'  => '…',
			'{trader}'  => self::trader( $f ),
			'{url}'     => Liberonda_Privacy_Settings::page_url( 'withdrawal' ),
			'{address}' => $f->p['returns_address'],
			'{amount}'  => self::amount( $f ),
		);
		foreach ( $out as $key => $text ) {
			$used        = array_filter( $vars, function ( $name ) use ( $text ) {
				return false !== strpos( $text, $name );
			}, ARRAY_FILTER_USE_KEY );
			$out[ $key ] = $f->fixed( $text, array_combine( array_map( function ( $name ) {
				return trim( $name, '{}' );
			}, array_keys( $used ) ), $used ) );
		}
		return $out;
	}

	private static function model( Liberonda_Privacy_Facts $f, $kind, $tag ) {
		$w     = self::wording( $f );
		$goods = 'goods' === $kind;
		$url   = Liberonda_Privacy_Settings::page_url( 'withdrawal' );
		$how   = strtr( $w['how'], array( '{trader}' => self::trader( $f ) ) );
		if ( $url ) {
			$how .= ' ' . strtr( $w['online'], array( '{url}' => Liberonda_Privacy_Facts::page_link( 'withdrawal', $url, esc_html( $url ) ) ) );
		}
		$html = "<$tag>{$w['right']}</$tag><p>{$w['right_text']}</p>"
			. ( $goods ? self::deliveries( $f, $w ) : '<p>' . self::expires( $w, 'start_contract' ) . '</p>' )
			. "<p>$how</p><p>{$w['deadline']}</p><$tag>{$w['effects']}</$tag>"
			. '<p>' . $w['refund'] . ( $goods ? ' ' . $w['withhold'] : '' ) . '</p>';
		if ( $goods ) {
			$html .= '<p>' . self::send_back( $f, $w ) . '</p>' . self::cost( $f, $w ) . '<p>' . $w['value'] . '</p>';
		}
		return $html . ( 'services' === $kind ? '<p>' . $w['services'] . '</p>' : '' );
	}

	private static function expires( $w, $start ) {
		return strtr( $w['expires'], array( '{start}' => $w[ $start ] ) );
	}

	/** The model has another sentence for each form of delivery. Which one applies depends on the order, so all are here. */
	private static function deliveries( Liberonda_Privacy_Facts $f, $w ) {
		$cases = array(
			'start_goods' => $f->t( 'Ordine che arriva in una sola consegna:', 'Order that arrives in one delivery:' ),
			'start_last'  => $f->t( 'Più prodotti ordinati insieme ma consegnati separatamente:', 'Several products ordered together but delivered separately:' ),
			'start_lot'   => $f->t( 'Prodotto consegnato in più lotti o pezzi:', 'One product delivered in several lots or pieces:' ),
		);
		if ( $f->sells( 'subscriptions' ) ) {
			$cases['start_first'] = $f->t( 'Consegne periodiche:', 'Regular deliveries:' );
		}
		$items = array();
		foreach ( $cases as $start => $label ) {
			$items[] = "<strong>$label</strong> " . self::expires( $w, $start );
		}
		return Liberonda_Privacy_Facts::ul( $items );
	}

	/** Name, geographical address, telephone number and e-mail address. */
	private static function trader( Liberonda_Privacy_Facts $f ) {
		return implode( ', ', array_filter( array( esc_html( $f->company() ), $f->p['address'] ? esc_html( $f->address() ) : '', esc_html( $f->p['phone'] ), $f->mail() ) ) );
	}

	private static function send_back( Liberonda_Privacy_Facts $f, $w ) {
		$other = trim( preg_replace( '/\s*[\r\n]+\s*/', ', ', trim( $f->p['returns_address'] ) ), ' ,;' );
		$to    = '' === $other || $other === $f->address() ? '' : strtr( $w['person'], array( '{address}' => esc_html( $other ) ) );
		return strtr( $w['send'], array( '{person}' => $to ) );
	}

	/** Who pays for the return. Goods that cannot go by post have a sentence of their own. */
	private static function cost( Liberonda_Privacy_Facts $f, $w ) {
		$post   = $w[ 'seller' === $f->p['returns_paid_by'] ? 'cost_seller' : 'cost_customer' ];
		$bulky  = $f->p['bulky_goods'];
		$amount = self::amount( $f );
		if ( 'none' === $bulky || ( 'seller' === $bulky && $post === $w['cost_seller'] ) ) {
			return "<p>$post</p>";
		}
		$items = array( '<strong>' . $f->t( 'Prodotti che si possono spedire per posta:', 'Goods that can be sent by post:' ) . "</strong> $post" );
		// An amount that is not known is not invented: without it the customer does not owe these costs.
		if ( 'seller' === $bulky || '' !== $amount ) {
			$items[] = '<strong>' . $f->t( 'Prodotti che per loro natura non si possono spedire normalmente per posta:', 'Goods that by their nature cannot normally be sent by post:' ) . '</strong> '
				. strtr( $w[ 'cost_' . $bulky ], array( '{amount}' => esc_html( $amount ) ) );
		}
		return Liberonda_Privacy_Facts::ul( $items );
	}

	/** "50 EUR" as in the model. An amount written with another currency or in words stays as it is. */
	private static function amount( Liberonda_Privacy_Facts $f ) {
		$typed  = rtrim( trim( $f->p['bulky_amount'] ), '.' );
		$number = preg_replace( '/[\s\x{00A0}]*(€|\beuros?\b|\beur\b)[\s\x{00A0}]*/iu', '', $typed );
		if ( ! preg_match( '/^\d[\d.,\s]*$/u', $number ) ) {
			return $typed;
		}
		return $number . ' ' . ( $number !== $typed || ! $f->s['currency'] ? 'EUR' : $f->s['currency'] );
	}
}
