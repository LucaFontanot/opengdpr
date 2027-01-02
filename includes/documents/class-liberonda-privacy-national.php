<?php
/**
 * What changes from one country to another: periods, bodies and sentences
 * required by the law of the seller. Everything else is common to the EU.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Liberonda_Privacy_National {

	/** Countries whose guarantee period is written in the terms. For the others the text stays general. */
	const GUARANTEE = array( 'IT', 'AT', 'DE', 'DK', 'ES', 'FI', 'FR', 'GB', 'IE', 'LU', 'LV', 'MT', 'NL', 'PL', 'PT', 'SE', 'SK' );

	/** Months for which invoices and orders are kept. Elsewhere the owner has to ask an accountant. */
	const ORDERS = array( 'IT' => 120, 'FR' => 120, 'DE' => 96, 'ES' => 72, 'IE' => 72, 'GB' => 72 );

	/** Age from which people can consent alone to an online service (art. 8 GDPR). */
	const AGE = array( 'IT' => 14, 'AT' => 14, 'BG' => 14, 'CY' => 14, 'ES' => 14, 'LT' => 14, 'BE' => 13, 'EE' => 13, 'FI' => 13, 'GB' => 13, 'LV' => 13, 'MT' => 13, 'NO' => 13, 'PT' => 13, 'SE' => 13, 'CZ' => 15, 'DK' => 15, 'FR' => 15, 'GR' => 15, 'SI' => 15 );

	/**
	 * What the law gives a consumer who lives there, in months: how long the
	 * seller answers for defects, how long a defect is presumed to have been there
	 * on delivery, how much a repair adds. 0 is a rule with no fixed number, null
	 * something not found in an official text: the document then says nothing.
	 */
	const BUYER = array(
		'AT' => array( 24, 12, 12 ),
		'DE' => array( 24, 12, 12 ),
		'DK' => array( 24, 12, null ),
		'ES' => array( 36, 24, null ),
		'FI' => array( 0, 12, null ),
		'FR' => array( 24, 24, 12 ),
		'GB' => array( null, 6, null ),
		'IE' => array( 72, 12, null ),
		'IT' => array( 24, 12, 12 ),
		'LU' => array( 24, 12, null ),
		'LV' => array( 24, 12, null ),
		'MT' => array( 24, 12, null ),
		'NL' => array( 0, 12, null ),
		'NO' => array( 24, 24, null ),
		'PL' => array( 24, 24, null ),
		'PT' => array( 36, 24, 6 ),
		'SE' => array( 36, 24, null ),
		'SI' => array( 24, null, null ),
		'SK' => array( 24, null, null ),
		'CH' => array( 24, null, null ),
	);

	/** Countries where no law yet makes the guarantee longer after a repair (December 2026). */
	const NO_REPAIR_RULE = array( 'BG', 'CY', 'EE', 'ES', 'LU', 'LV', 'NL', 'RO', 'SE' );

	/** The national rule on cookies, where it was read in an official text. */
	const COOKIES = array(
		'AT' => '§ 165(3) TKG 2021',
		'BE' => 'art. 10/2, loi du 30 juillet 2018 / wet van 30 juli 2018',
		'BG' => 'чл. 4а ЗЕТ',
		'HR' => 'čl. 43. ZEK (NN 76/2022)',
		'CY' => 'Law 112(I)/2004, 99(5)',
		'DK' => 'bekendtgørelse nr. 1148 af 9. december 2011, §§ 3-4',
		'FI' => 'laki 917/2014, 205 §',
		'FR' => 'art. 82, loi Informatique et Libertés',
		'DE' => '§ 25 TDDDG',
		'IE' => 'S.I. No. 336/2011, reg. 5',
		'IT' => 'art. 122, D.Lgs. 196/2003',
		'LV' => 'Informācijas sabiedrības pakalpojumu likums, 7.1 pants',
		'LU' => 'loi modifiée du 30 mai 2005, art. 4(3)(e)',
		'MT' => 'S.L. 586.01, reg. 5',
		'NL' => 'art. 11.7a Telecommunicatiewet',
		'PL' => 'art. 399-400, Prawo komunikacji elektronicznej',
		'PT' => 'art. 5.º, Lei n.º 41/2004',
		'RO' => 'Legea nr. 506/2004, art. 4',
		'SK' => '§ 109 ods. 8, zákon č. 452/2021 Z. z.',
		'SI' => '225. člen ZEKom-2',
		'ES' => 'art. 22.2 LSSI (Ley 34/2002)',
		'SE' => '9 kap. 28 § lagen (2022:482)',
		'LI' => 'Art. 61(4) KomG',
		'NO' => 'ekomloven § 3-15',
		'GB' => 'Privacy and Electronic Communications Regulations 2003, regulation 6 and Schedule A1',
		'CH' => 'Art. 45c FMG (LTC)',
	);

	/** Countries where e-mails to existing customers need consent too. */
	const NO_SOFT_OPTIN = array( 'PL' );

	/** Electronic complaints book that shops in Portugal must link to. */
	const COMPLAINTS_BOOK = 'https://www.livroreclamacoes.pt';

	/** The age chosen by the owner wins; 14 is only the default of the setting. */
	public static function digital_age( $profile ) {
		$age = (int) $profile['min_age'];
		if ( 14 !== $age ) {
			return $age;
		}
		$country = strtoupper( $profile['country'] );
		return isset( self::AGE[ $country ] ) ? self::AGE[ $country ] : 16;
	}

	public static function cookie_law( $country ) {
		return isset( self::COOKIES[ $country ] ) ? self::COOKIES[ $country ] : '';
	}

	public static function allows_soft_optin( $country ) {
		return ! in_array( strtoupper( $country ), self::NO_SOFT_OPTIN, true );
	}

	/* ---------------------------------------------------------- Guarantee */

	/** What a customer from another country keeps, whatever the law of the seller. Lines of a list. */
	public static function for_buyer( Liberonda_Privacy_Facts $f, $c ) {
		if ( ! isset( self::BUYER[ $c ] ) ) {
			return array();
		}
		list( $months, $presumed, $repair ) = self::BUYER[ $c ];
		$rows = array();
		if ( 'GB' === $c ) {
			$rows[] = $f->t( 'Entro 30 giorni puoi restituire un prodotto difettoso e avere il rimborso completo.', 'Within 30 days you can reject a faulty item and get a full refund.' );
		} elseif ( 0 === $months ) {
			$rows[] = self::lifetime( $f );
		} elseif ( $months ) {
			$rows[] = $f->t( 'Rispondiamo dei difetti dei prodotti che si manifestano entro {time} dalla consegna.', 'We are liable for defects in the goods that appear within {time} of delivery.', array( 'time' => $f->period( $months ) ) );
			if ( 'NO' === $c ) {
				$rows[] = $f->t( 'Per i prodotti fatti per durare molto più a lungo il termine è di cinque anni.', 'For goods meant to last much longer the period is five years.' );
			}
		}
		if ( $presumed ) {
			$rows[] = $f->t( 'Se un difetto si manifesta entro {time} dalla consegna, di regola si presume che ci fosse già.', 'If a defect appears within {time} of delivery, as a rule it is presumed to have been there already.', array( 'time' => $f->period( $presumed ) ) );
		}
		if ( 'PT' === $c ) {
			$rows[] = self::six_months( $f );
		} elseif ( 12 === $repair ) {
			$rows[] = self::twelve_months( $f );
		}
		return $rows;
	}

	private static function lifetime( Liberonda_Privacy_Facts $f ) {
		return $f->t( 'Un prodotto deve funzionare per tutto il tempo che puoi ragionevolmente aspettarti da un prodotto di quel tipo: la legge non fissa una durata uguale per tutti.', 'A product must work for as long as you can reasonably expect from a product of that kind: the law sets no single period.' );
	}

	private static function twelve_months( Liberonda_Privacy_Facts $f ) {
		return $f->t( 'Se un prodotto viene riparato in garanzia, il periodo dura dodici mesi in più, una sola volta.', 'If goods are repaired under the guarantee, the period lasts twelve months longer, once only.' );
	}

	private static function six_months( Liberonda_Privacy_Facts $f ) {
		return $f->t( 'Ogni riparazione in garanzia prolunga il termine di sei mesi, fino a quattro volte.', 'Each repair under the guarantee extends the period by six months, up to four times.' );
	}

	/** Guarantee on goods in Italy and the EU. The United Kingdom has a text of its own. */
	public static function goods( Liberonda_Privacy_Facts $f ) {
		$c = $f->country();
		if ( 'IE' === $c ) {
			return $f->p(
				'I prodotti devono essere conformi al contratto. Se non lo sono, entro 30 giorni puoi sciogliere il contratto e avere il rimborso. Dopo puoi chiedere la riparazione o la sostituzione e, se non risolvono, una riduzione del prezzo o il rimborso. Puoi far valere questi diritti fino a sei anni dalla consegna.',
				'Goods must conform to the contract. If they do not, you can end the contract within 30 days and be refunded. After that you can ask for repair or replacement and, if that does not solve the problem, a price reduction or a refund. You can use these rights for up to six years from delivery.'
			);
		}
		return self::period( $f, $c ) . $f->p(
			'Se un prodotto è difettoso o non corrisponde alla descrizione puoi scegliere tra riparazione e sostituzione, gratuite, salvo che il rimedio scelto sia impossibile o sproporzionato. Puoi chiedere una riduzione del prezzo o sciogliere il contratto e avere il rimborso se non provvediamo in tempi ragionevoli, se rifiutiamo di farlo, se il difetto si ripresenta o se è così grave da giustificarlo subito. Per un difetto di lieve entità non puoi sciogliere il contratto. Finché non abbiamo rimediato puoi sospendere il pagamento di quanto resta da versare.',
			'If a product is defective or does not match its description you can choose between repair and replacement, free of charge, unless the remedy chosen is impossible or disproportionate. You can ask for a price reduction, or end the contract and be refunded, if we do not act within a reasonable time, if we refuse to, if the defect returns or if it is serious enough to justify this at once. You cannot end the contract over a minor defect. Until we have put things right you can withhold any part of the price still due.'
		) . self::after_repair( $f, $c )
			. ( 'FR' === $c ? $f->p(
				'Oltre alla garanzia legale di conformità hai la garanzia per i vizi nascosti prevista dal Codice civile francese. Puoi sciogliere la vendita o chiedere una riduzione del prezzo.',
				'Besides the legal guarantee of conformity you have the guarantee against hidden defects under the French Civil Code. You can cancel the sale and get your money back, or ask for a price reduction.'
			) : '' )
			. ( 'yes' === $f->p['guarantee_notice'] ? $f->p(
				'L’avviso ufficiale europeo sulla garanzia legale è disponibile prima dell’ordine. Se il produttore offre una garanzia commerciale di durabilità superiore a due anni, trovi l’etichetta ufficiale nella pagina del prodotto.',
				'The official European notice on the legal guarantee is available before you order. If the producer offers a commercial guarantee of durability of more than two years, you will find the official label on the product page.'
			) : '' );
	}

	private static function period( Liberonda_Privacy_Facts $f, $c ) {
		switch ( $c ) {
			case 'IT':
				return $f->p(
					'I prodotti sono coperti dalla garanzia legale di conformità per i difetti che si manifestano entro due anni dalla consegna (artt. 128 e seguenti del Codice del consumo).',
					'Products are covered by the legal guarantee of conformity for defects that appear within two years of delivery (Articles 128 and following of the Italian Consumer Code).'
				);
			case 'AT':
			case 'DE':
			case 'DK':
			case 'FR':
			case 'LU':
			case 'LV':
			case 'MT':
			case 'PL':
			case 'SK':
				return $f->p(
					'Rispondiamo dei difetti di conformità dei prodotti che si manifestano entro due anni dalla consegna.',
					'We are liable for any lack of conformity in the goods that appears within two years of delivery.'
				);
			case 'ES':
				return $f->p(
					'Rispondiamo dei difetti di conformità dei prodotti che si manifestano entro tre anni dalla consegna. Per i prodotti usati il termine può essere più breve, ma mai inferiore a un anno, se lo abbiamo concordato con te.',
					'We are liable for any lack of conformity in the goods that appears within three years of delivery. For used goods the period may be shorter, but never less than one year, if we have agreed this with you.'
				);
			case 'SE':
				return $f->p(
					'Rispondiamo dei difetti di conformità dei prodotti che si manifestano entro tre anni dalla consegna. Segnalaceli appena puoi: entro due mesi da quando li scopri sei sempre in tempo.',
					'We are liable for any lack of conformity in the goods that appears within three years of delivery. Tell us as soon as you can: within two months of discovering it you are always in time.'
				);
			case 'FI':
				return '<p>' . self::lifetime( $f ) . ' ' . $f->t(
					'Se il difetto si manifesta entro un anno dalla consegna si presume che ci fosse già. Segnalacelo appena puoi: entro due mesi da quando lo scopri sei sempre in tempo.',
					'If a defect appears within one year of delivery it is presumed to have been there already. Tell us as soon as you can: within two months of discovering it you are always in time.'
				) . '</p>';
			case 'PT':
				return $f->p(
					'Rispondiamo dei difetti di conformità dei prodotti che si manifestano entro tre anni dalla consegna. Se il difetto si manifesta nei primi 30 giorni puoi chiedere subito la sostituzione o la risoluzione del contratto. Per i prodotti usati possiamo concordare con te un termine più breve, non inferiore a 18 mesi.',
					'We are liable for any lack of conformity in the goods that appears within three years of delivery. If it appears in the first 30 days you can ask at once for a replacement or end the contract. For used goods we may agree a shorter period with you, not less than 18 months.'
				);
			case 'NL':
				return $f->p(
					'Un prodotto deve funzionare per tutto il tempo che puoi ragionevolmente aspettarti da un prodotto di quel tipo: la legge olandese non fissa una durata uguale per tutti. Se il difetto si manifesta entro un anno dalla consegna si presume che ci fosse già. Segnalacelo appena puoi: entro due mesi da quando lo scopri sei sempre in tempo.',
					'A product must work for as long as you can reasonably expect from a product of that kind: Dutch law sets no single period. If a defect appears within one year of delivery it is presumed to have been there already. Tell us as soon as you can: within two months of discovering it you are always in time.'
				);
		}
		return $f->p(
			'I prodotti sono coperti dalla garanzia legale di conformità per i difetti che si manifestano entro due anni dalla consegna, salvo periodi più lunghi previsti dalla legge del tuo Paese.',
			'Products are covered by the legal guarantee of conformity for defects that appear within two years of delivery, unless the law of your country provides for a longer period.'
		);
	}

	private static function after_repair( Liberonda_Privacy_Facts $f, $c ) {
		if ( 'IT' === $c ) {
			return $f->p(
				'Per i contratti conclusi dal 31 luglio 2026, se il prodotto viene riparato in garanzia la nostra responsabilità dura dodici mesi in più, una sola volta. L’azione si prescrive in ogni caso dopo ventisei mesi dalla consegna, salvo che il difetto ti sia stato nascosto intenzionalmente. Se siamo noi a chiederti in giudizio di eseguire il contratto, puoi sempre far valere il difetto.',
				'For contracts concluded from 31 July 2026, if the goods are repaired under the guarantee our liability lasts twelve months longer, once only. Legal action is in any case time-barred twenty-six months after delivery, unless the defect was intentionally hidden from you. If we take you to court to enforce the contract, you can always rely on the defect.'
			);
		}
		if ( 'PT' === $c ) {
			return '<p>' . self::six_months( $f ) . '</p>';
		}
		if ( in_array( $c, array( 'AT', 'DE', 'FR' ), true ) ) {
			return '<p>' . self::twelve_months( $f ) . '</p>';
		}
		// Directive (EU) 2024/1799 adds twelve months, but only through the law of each country.
		return 'EU' === $f->regime && ! in_array( $c, self::NO_REPAIR_RULE, true ) ? $f->p( 'Se un prodotto viene riparato in garanzia, la legge può prolungare questo periodo.', 'If goods are repaired under the guarantee, the law may extend this period.' ) : '';
	}

	/** Digital content and digital services in Italy and the EU. */
	public static function digital( Liberonda_Privacy_Facts $f ) {
		$it   = 'IT' === $f->regime;
		$also = $f->sells( 'physical' );
		$html = $f->p(
			( $also ? 'Anche i contenuti e i servizi digitali' : 'I contenuti e i servizi digitali' ) . ' devono essere conformi al contratto' . ( $it ? ' (artt. 135-octies e seguenti del Codice del consumo)' : '' ) . '. Se non lo sono, puoi chiedere che vengano corretti senza spese e, se non è possibile o non avviene in tempi ragionevoli, avere una riduzione del prezzo o sciogliere il contratto.',
			'Digital content and digital services must ' . ( $also ? 'also ' : '' ) . 'conform to the contract' . ( $it ? ' (Articles 135-octies and following of the Italian Consumer Code)' : '' ) . '. If they do not, you can ask for them to be put right free of charge and, if that is impossible or does not happen within a reasonable time, have a price reduction or end the contract.'
		);
		// The period of these countries has not been verified for digital content.
		if ( 'OTHER' !== $f->regime && ! in_array( $f->country(), array( 'IE', 'NL', 'PT' ), true ) ) {
			$html .= $f->p(
				'Per i contenuti e i servizi forniti in un’unica soluzione rispondiamo dei difetti che si manifestano entro due anni dalla fornitura; per quelli forniti in modo continuativo, per tutta la durata del contratto.',
				'For content and services supplied once we are liable for defects that appear within two years of supply; for those supplied continuously, for the whole length of the contract.'
			);
		}
		return $html . $f->p( 'Se conosciamo il periodo minimo in cui riceverai gli aggiornamenti, lo trovi nella pagina del prodotto.', 'If we know the minimum period during which you will receive updates, you will find it on the product page.' );
	}

	/* --------------------------------------------------------- Complaints */

	/** How soon a complaint is answered. */
	public static function reply_time( Liberonda_Privacy_Facts $f ) {
		switch ( $f->to_consumers() ? $f->country() : '' ) {
			case 'ES':
				return $f->t( 'Rispondiamo ai reclami il prima possibile e comunque entro 15 giorni.', 'We answer complaints as soon as possible and in any case within 15 days.' );
			case 'PL':
				return $f->t( 'Rispondiamo ai reclami entro 14 giorni, per email o su carta. Se non lo facciamo, il reclamo si considera accolto.', 'We answer complaints within 14 days, by email or on paper. If we do not, the complaint is considered accepted.' );
			case 'PT':
				return $f->h( 'Ti rispondiamo il prima possibile. Puoi presentare un reclamo anche nel {link}: lì rispondiamo entro 15 giorni lavorativi.', 'We will reply as soon as possible. You can also file a complaint in the {link}: there we reply within 15 working days.', array( 'link' => '<a href="' . esc_url( self::COMPLAINTS_BOOK ) . '">' . $f->t( 'libro dei reclami elettronico', 'electronic complaints book' ) . '</a>' ) );
		}
		return $f->t( 'Ti rispondiamo il prima possibile.', 'We will reply as soon as possible.' );
	}

	/** Mediation and dispute resolution outside the courts. */
	public static function out_of_court( Liberonda_Privacy_Facts $f ) {
		$c    = $f->country();
		$name = $f->p['adr_name'];
		if ( 'DE' === $c && 'no' === $f->p['adr_takes_part'] ) {
			return $f->p( 'Non siamo obbligati né disposti a partecipare a procedure di conciliazione davanti a un organismo per i consumatori. Puoi comunque rivolgerti al giudice.', 'We are neither obliged nor willing to take part in dispute resolution proceedings before a consumer dispute resolution body. You can still go to court.' );
		}
		if ( ! $name ) {
			return $f->p( 'Se non troviamo una soluzione, puoi proporre di rivolgerci a un organismo di risoluzione alternativa delle controversie (ADR). Se un reclamo resta irrisolto ti comunichiamo, per iscritto, se accettiamo di farlo e a quale organismo. Puoi comunque rivolgerti al giudice.', 'If we cannot find a solution, you can propose that we turn to an alternative dispute resolution (ADR) body. If a complaint remains unresolved we tell you in writing whether we agree to do so and which body to use. You can still go to court.' );
		}
		$url  = $f->p['adr_url'];
		$body = implode( ', ', array_filter( array( esc_html( $name ), esc_html( $f->p['adr_address'] ), $url ? '<a href="' . esc_url( $url ) . '">' . esc_html( preg_replace( '~^https?://(www\.)?|/$~', '', $url ) ) . '</a>' : '' ) ) );
		if ( 'FR' === $c ) {
			return '<p>' . $f->h( 'Se non troviamo una soluzione entro tempi ragionevoli puoi rivolgerti gratuitamente al nostro mediatore dei consumatori: {body}. Prima devi averci inviato un reclamo scritto. Puoi comunque rivolgerti al giudice.', 'If we do not find a solution within a reasonable time you can turn free of charge to our consumer mediator: {body}. You must first have sent us a written complaint. You can still go to court.', array( 'body' => $body ) ) . '</p>';
		}
		if ( 'DE' === $c ) {
			return '<p>' . $f->h( 'Se non troviamo una soluzione, partecipiamo alla procedura di conciliazione davanti a questo organismo per i consumatori: {body}. Puoi comunque rivolgerti al giudice.', 'If we cannot find a solution, we take part in dispute resolution proceedings before this consumer dispute resolution body: {body}. You can still go to court.', array( 'body' => $body ) ) . '</p>';
		}
		return '<p>' . $f->h( 'Se non troviamo una soluzione, puoi rivolgerti all’organismo di risoluzione alternativa delle controversie a cui aderiamo: {body}. Puoi comunque rivolgerti al giudice.', 'If we cannot find a solution, you can turn to the alternative dispute resolution body we have joined: {body}. You can still go to court.', array( 'body' => $body ) ) . '</p>';
	}
}
