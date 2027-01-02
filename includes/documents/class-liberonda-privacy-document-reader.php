<?php
/**
 * What an edition adds for the people of its country. The owner's own law stays
 * in the rest of the document: a shop in Italy does not become a German one
 * because somebody in Germany reads its terms. Here is what those people keep
 * or receive on top of it.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Liberonda_Privacy_Document_Reader {

	/** The sections of a document, with the one for the country of its readers. */
	public static function add( $type, $sections, Liberonda_Privacy_Facts $f ) {
		if ( ! $f->reader ) {
			return $sections;
		}
		$body = call_user_func( array( __CLASS__, $type ), $f );
		if ( '' === $body ) {
			return $sections;
		}
		$own = array(
			'id'       => 'country',
			'title'    => $f->t( 'Regole del tuo Paese: {country}', 'Rules of your country: {country}', array( 'country' => self::name( $f ) ) ),
			'body'     => $body,
			'required' => '',
		);
		// After the rights, or before the closing sections.
		$after = array( 'privacy' => 'complaint', 'cookie' => 'rights', 'terms' => 'liability', 'withdrawal' => 'effects' );
		$at    = array_search( $after[ $type ], array_column( $sections, 'id' ), true );
		array_splice( $sections, false === $at ? count( $sections ) : $at + 1, 0, array( $own ) );
		return $sections;
	}

	private static function name( Liberonda_Privacy_Facts $f ) {
		return $f->phrase( Liberonda_Privacy_Editions::name( $f->reader, $f->locale ), array(), true );
	}

	/** Do the readers live where the owner is established? Then the document already says it. */
	private static function at_home( Liberonda_Privacy_Facts $f ) {
		return $f->country() === $f->reader;
	}

	/* ------------------------------------------------------------ Privacy */

	private static function privacy( Liberonda_Privacy_Facts $f ) {
		return self::authority( $f ) . Liberonda_Privacy_World::privacy( $f );
	}

	private static function cookie( Liberonda_Privacy_Facts $f ) {
		$law = Liberonda_Privacy_National::cookie_law( $f->reader );
		return ( $law ? '<p>' . $f->h( 'Nel tuo Paese i cookie sono regolati da: {law}.', 'In your country cookies are governed by: {law}.', array( 'law' => esc_html( $law ) ) ) . '</p>' : '' ) . self::authority( $f ) . Liberonda_Privacy_World::cookie( $f );
	}

	/** The authority of the place where a person lives receives complaints too (art. 77 GDPR). */
	private static function authority( Liberonda_Privacy_Facts $f ) {
		$name = self::at_home( $f ) ? '' : $f->authority( $f->reader );
		if ( ! $name ) {
			return '';
		}
		if ( 'CH' === $f->reader ) {
			return '<p>' . $f->h( 'Puoi segnalare una violazione delle norme svizzere sulla protezione dei dati a: {authority}.', 'You can report a breach of the Swiss data protection rules to: {authority}.', array( 'authority' => $name ) ) . '</p>';
		}
		return '<p>' . $f->h( 'Puoi presentare reclamo anche all’autorità del Paese in cui vivi: {authority}.', 'You can also lodge a complaint with the authority of the country where you live: {authority}.', array( 'authority' => $name ) ) . '</p>';
	}

	/* -------------------------------------------------------------- Terms */

	private static function terms( Liberonda_Privacy_Facts $f ) {
		if ( ! $f->to_consumers() || self::at_home( $f ) ) {
			return '';
		}
		$rows = $f->sells( 'physical' ) ? Liberonda_Privacy_National::for_buyer( $f, $f->reader ) : array();
		if ( 'CH' === $f->reader ) {
			$rows[] = $f->t( 'La legge svizzera non prevede un diritto di recesso per gli acquisti online: ti riconosciamo comunque quello descritto in queste condizioni.', 'Swiss law gives no right of withdrawal for online purchases: we grant you the one described in these terms all the same.' );
		}
		return $f->p(
			'Se acquisti come consumatore, oltre a quanto scritto in queste condizioni conservi i diritti che la legge del Paese in cui vivi ti garantisce e a cui non si può rinunciare. Se le due regole sono diverse vale quella più favorevole a te.',
			'If you buy as a consumer, besides what these terms say you keep the rights that the law of the country where you live guarantees you and that cannot be waived. If the two rules differ, the one more favourable to you applies.'
		) . ( $rows ? $f->p( 'In particolare:', 'In particular:' ) . Liberonda_Privacy_Facts::ul( $rows ) : '' );
	}

	/* --------------------------------------------------------- Withdrawal */

	private static function withdrawal( Liberonda_Privacy_Facts $f ) {
		return 'CH' !== $f->reader || self::at_home( $f ) ? '' : $f->p(
			'La legge svizzera non prevede un diritto di recesso per gli acquisti online. Ti riconosciamo comunque quello descritto in questa pagina, con gli stessi tempi e le stesse regole.',
			'Swiss law gives no right of withdrawal for online purchases. We grant you the one described on this page all the same, with the same periods and rules.'
		);
	}
}
