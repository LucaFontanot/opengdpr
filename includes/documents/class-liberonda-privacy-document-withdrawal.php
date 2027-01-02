<?php
/**
 * Information on the right of withdrawal, with the model form. The wording
 * follows Annex I of Directive 2011/83/EU and the national rules.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Liberonda_Privacy_Document_Withdrawal {

	/** Cases in which the law gives no right of withdrawal: code => text. */
	public static function exception_texts( Liberonda_Privacy_Facts $f ) {
		return array(
			'custom_made'       => $f->t( 'prodotti fatti su misura o chiaramente personalizzati per te', 'goods made to your specifications or clearly personalised' ),
			'perishable'        => $f->t( 'prodotti che si deteriorano o scadono rapidamente', 'goods that deteriorate or expire rapidly' ),
			'sealed_hygiene'    => $f->t( 'prodotti sigillati che non si possono restituire per motivi igienici o di salute, se li hai aperti dopo la consegna', 'sealed goods that cannot be returned for hygiene or health reasons, if you opened them after delivery' ),
			'mixed'             => $f->t( 'prodotti che dopo la consegna si mescolano ad altri in modo inseparabile', 'goods that become inseparably mixed with others after delivery' ),
			'sealed_media'      => $f->t( 'registrazioni audio o video e programmi sigillati, se li hai aperti dopo la consegna', 'sealed audio or video recordings and software, if you opened them after delivery' ),
			'periodicals'       => $f->t( 'giornali, periodici e riviste, esclusi gli abbonamenti', 'newspapers, periodicals and magazines, except subscriptions' ),
			'dated_services'    => $f->t( 'alloggio non residenziale, trasporto di beni, noleggio di auto, ristorazione e attività del tempo libero con una data o un periodo preciso', 'non-residential accommodation, transport of goods, car hire, catering and leisure activities for a specific date or period' ),
			'urgent_repairs'    => $f->t( 'riparazioni o manutenzioni urgenti che ci hai chiesto di fare a casa tua', 'urgent repairs or maintenance you asked us to carry out at your home' ),
			'price_fluctuation' => $f->t( 'beni o servizi il cui prezzo dipende dai mercati finanziari', 'goods or services whose price depends on financial markets' ),
			'alcohol'           => $f->t( 'bevande alcoliche il cui prezzo è concordato all’ordine, la cui consegna avviene solo dopo 30 giorni e il cui valore dipende dai mercati', 'alcoholic drinks whose price is agreed when ordering, which can only be delivered after 30 days and whose value depends on the market' ),
			'auction'           => $f->t( 'contratti conclusi in un’asta pubblica', 'contracts concluded at a public auction' ),
		);
	}

	public static function sections( Liberonda_Privacy_Facts $f ) {
		$uk  = 'UK' === $f->regime;
		$law = 'IT' === $f->regime ? 'art. 49(1)(h), 52-59 Codice del consumo' : ( $uk ? 'Consumer Contracts Regulations 2013, schedule 3' : 'art. 6(1)(h)-(k), 9-16 Directive 2011/83/EU' );
		$out = array();
		$add = function ( $id, $it, $en, $body, $required = '' ) use ( &$out, $f ) {
			if ( '' !== $body ) {
				$out[] = array( 'id' => $id, 'title' => $f->t( $it, $en ), 'body' => $body, 'required' => $required );
			}
		};
		$intro = $f->p(
			'Se hai acquistato come consumatore su {site} puoi recedere dal contratto entro 14 giorni, senza dare spiegazioni. Questa pagina spiega come fare e che cosa succede dopo.',
			$uk ? 'If you bought from {site} as a consumer you can cancel the contract within 14 days, without giving any reason. This page explains how to do it and what happens next.' : 'If you bought from {site} as a consumer you can withdraw from the contract within 14 days, without giving any reason. This page explains how to do it and what happens next.'
		);
		$add( 'period', 'Quanto tempo hai', 'How long you have', $intro . self::period( $f ), $law );
		$add( 'how', 'Come recedere', $uk ? 'How to cancel' : 'How to withdraw', self::how( $f ) . $f->identity(), $law );
		$add( 'effects', 'Rimborso e restituzione', 'Refund and return', self::effects( $f ), $law );
		$add( 'exceptions', 'Quando il recesso non è previsto', $uk ? 'When you cannot cancel' : 'When there is no right of withdrawal', self::exceptions( $f ), $law );
		$add( 'official', 'Istruzioni ufficiali sul recesso', 'Official instructions on withdrawal', self::official( $f ), $law );
		$add( 'form', 'Modulo di recesso tipo', $uk ? 'Model cancellation form' : 'Model withdrawal form', self::form( $f ), $law );
		$add( 'guarantee', 'Se il prodotto è difettoso', 'If the product is faulty', ! $f->sells( 'physical' ) && ! $f->sells( 'digital' ) ? '' : $f->p(
			'Il recesso è diverso dalla garanzia. Se un prodotto è difettoso o non corrisponde a quanto promesso hai altri diritti, che valgono anche dopo i 14 giorni: li trovi nelle [condizioni di vendita](terms).',
			( $uk ? 'Cancelling' : 'Withdrawal' ) . ' is different from the guarantee. If a product is faulty or not as promised you have other rights, which also apply after the 14 days: you will find them in our [terms of sale](terms).'
		) );
		return $out;
	}

	/** The model of the law, filled in: whoever gives it has informed the customer correctly (art. 6(4)). */
	public static function official( Liberonda_Privacy_Facts $f ) {
		$model = Liberonda_Privacy_Document_Instructions::html( $f );
		return $model ? $f->p( 'Questo è il testo previsto dalla legge, completato con i nostri dati.', 'This is the text set by law, completed with our details.' ) . $model : '';
	}

	public static function period( Liberonda_Privacy_Facts $f ) {
		$items = array();
		if ( $f->sells( 'physical' ) ) {
			$items[] = $f->t( 'per i prodotti: dal giorno in cui tu, o una persona indicata da te diversa dal corriere, ricevi il prodotto. Se un ordine arriva in più consegne, conta l’ultima;', 'for goods: from the day on which you, or a person you name other than the carrier, receive them. If an order arrives in several deliveries, the last one counts;' );
			if ( $f->sells( 'subscriptions' ) ) {
				$items[] = $f->t( 'per le consegne periodiche: dal giorno in cui ricevi il primo prodotto;', 'for regular deliveries: from the day on which you receive the first item;' );
			}
		}
		if ( $f->sells( 'digital' ) || $f->sells( 'services' ) || $f->sells( 'subscriptions' ) ) {
			$items[] = $f->t( 'per i servizi e i contenuti digitali: dal giorno in cui si conclude il contratto;', 'for services and digital content: from the day the contract is concluded;' );
		}
		$html = '<p>' . $f->t( 'I 14 giorni si contano:', 'The 14 days are counted:' ) . '</p>' . Liberonda_Privacy_Facts::sentence( $items )
			. '<p>' . ( 'UK' === $f->regime ? '' : $f->t( 'Se l’ultimo giorno è festivo, un sabato o una domenica, il termine arriva alla fine del primo giorno lavorativo successivo.', 'If the last day is a public holiday, a Saturday or a Sunday, the period runs until the end of the next working day.' ) . ' ' )
				. $f->t( 'Basta che tu invii la comunicazione prima della scadenza.', 'It is enough to send your notice before the deadline.' ) . '</p>';
		$days = (int) $f->p['returns_days'];
		if ( $days > 14 && $f->sells( 'physical' ) ) {
			$html .= $f->p( 'Oltre a quanto prevede la legge, accettiamo i resi dei prodotti fino a {days} giorni dalla consegna, alle stesse condizioni.', 'Beyond what the law requires, we accept returns of goods up to {days} days after delivery, on the same conditions.', array( 'days' => $days ) );
		}
		return $html;
	}

	public static function how( Liberonda_Privacy_Facts $f ) {
		$url  = Liberonda_Privacy_Settings::page_url( 'withdrawal' );
		$uk   = 'UK' === $f->regime;
		$html = '';
		if ( $url && $f->reaches_eu() ) {
			// Sentence set by Annex I.A of the directive, note 3.
			$html .= '<p>' . $f->h( 'Puoi recedere online con la funzione {link}.', $uk ? 'You can cancel online with the function {link}.' : 'You can withdraw online with the function {link}.', array( 'link' => Liberonda_Privacy_Facts::page_link( 'withdrawal', $url, $f->t( 'recedere dal contratto qui', 'withdraw from contract here' ) ) ) ) . ' '
				. $f->t( 'Se la usi, ti trasmetteremo senza indebito ritardo un avviso di ricevimento del recesso su un supporto durevole (ad esempio per email), con il suo contenuto e la data e l’ora della sua trasmissione.', 'If you use it, we will send you an acknowledgement of receipt on a durable medium (e.g. by email), including its content and the date and time of its submission, without undue delay.' ) . '</p>';
		}
		return $html . '<p>' . $f->h(
			( $html ? 'In alternativa puoi comunicarci la tua decisione' : 'Comunicaci la tua decisione' ) . ' {contact}, o con qualsiasi altra dichiarazione chiara. Puoi usare il modulo tipo, ma non è obbligatorio. Indica il tuo nome e il numero d’ordine; non devi spiegare il motivo.',
			( $html ? 'Alternatively you can tell us your decision' : 'Tell us your decision' ) . ' {contact}, or with any other clear statement. You can use the model form, but you do not have to. Give your name and order number; you do not need to explain why.',
			array( 'contact' => $f->write_to() )
		) . '</p>';
	}

	public static function effects( Liberonda_Privacy_Facts $f ) {
		$goods = $f->sells( 'physical' );
		$html  = $f->p(
			'Ti rimborsiamo tutti i pagamenti ricevuti' . ( $goods ? ', compresa la consegna standard più economica che offriamo,' : '' ) . ' senza ritardo e comunque entro 14 giorni da quando ci comunichi il recesso. Usiamo lo stesso mezzo di pagamento che hai usato tu, salvo che tu accetti espressamente un mezzo diverso, e il rimborso non ti costa nulla.' . ( $goods ? ' Se avevi scelto una consegna più costosa di quella standard, la differenza non è rimborsata.' : '' ),
			'We refund all payments received' . ( $goods ? ', including the cheapest standard delivery we offer,' : '' ) . ' without undue delay and in any case within 14 days of you telling us. We use the same payment method you used, unless you expressly agree to another one, and the refund costs you nothing.' . ( $goods ? ' If you chose a more expensive delivery option than the standard one, the difference is not refunded.' : '' )
		);
		if ( $goods ) {
			$where = $f->p['returns_address'] ? $f->p['returns_address'] : ( $f->p['address'] ? $f->company() . ', ' . $f->address() : '' );
			$html .= '<p>' . $f->h(
				'Rispedisci i prodotti senza ritardo e comunque entro 14 giorni da quando ci hai comunicato il recesso' . ( $where ? ', a: {address}.' : ', all’indirizzo che ti indicheremo.' ) . ' Basta spedirli prima della scadenza.',
				'Send the goods back without undue delay and in any case within 14 days of telling us' . ( $where ? ', to: {address}.' : ', to the address we will give you.' ) . ' It is enough to send them before the deadline.',
				array( 'address' => esc_html( preg_replace( '/\s*[\r\n]+\s*/', ', ', trim( $where ) ) ) )
			) . ' '
				. self::return_cost( $f )
				. ' ' . $f->t( 'Possiamo trattenere il rimborso finché non riceviamo i prodotti o la prova che li hai spediti.', 'We may withhold the refund until we receive the goods or proof that you have sent them back.' ) . '</p>'
				. $f->p( 'Puoi aprire la confezione e provare il prodotto come faresti in un negozio. Se lo usi più del necessario per valutarne natura, caratteristiche e funzionamento, rispondi della diminuzione del suo valore.', 'You can open the packaging and try the product as you would in a shop. If you use it more than needed to establish its nature, characteristics and functioning, you are liable for the loss in value.' );
		}
		if ( $f->sells( 'services' ) || $f->sells( 'subscriptions' ) ) {
			$html .= $f->p( 'Se ci hai chiesto di iniziare un servizio durante i 14 giorni e poi recedi, paghi solo la parte già svolta, in proporzione al prezzo totale.', 'If you asked us to start a service during the 14 days and then change your mind, you pay only for the part already performed, in proportion to the total price.' );
		}
		return $html;
	}

	/** Bulky goods need an amount: without it the seller pays (art. 6(6) of the directive). */
	private static function return_cost( Liberonda_Privacy_Facts $f ) {
		if ( 'seller' === $f->p['returns_paid_by'] ) {
			return $f->t( 'Il costo della restituzione è a nostro carico.', 'We pay the cost of returning them.' );
		}
		$bulky  = $f->p['bulky_goods'];
		$amount = array( 'amount' => $f->p['bulky_amount'] );
		if ( 'none' === $bulky ) {
			return $f->t( 'Il costo diretto della restituzione è a tuo carico.', 'You pay the direct cost of returning the goods.' );
		}
		if ( 'seller' === $bulky || '' === $amount['amount'] ) {
			return $f->t( 'Il costo diretto della restituzione è a tuo carico, tranne per i prodotti che non si possono spedire per posta: per quelli lo paghiamo noi.', 'You pay the direct cost of returning the goods, except for goods that cannot be sent by post: we pay for those.' );
		}
		return 'amount' === $bulky
			? $f->t( 'Il costo diretto della restituzione è a tuo carico. Per i prodotti che per natura non si possono spedire per posta è di {amount}.', 'You pay the direct cost of returning the goods. For goods that by their nature cannot be sent by post, it is {amount}.', $amount )
			: $f->t( 'Il costo diretto della restituzione è a tuo carico. Per i prodotti che per natura non si possono spedire per posta è stimato al massimo in circa {amount}.', 'You pay the direct cost of returning the goods. For goods that by their nature cannot be sent by post, it is estimated at a maximum of about {amount}.', $amount );
	}

	public static function exceptions( Liberonda_Privacy_Facts $f ) {
		$items = array();
		if ( $f->sells( 'digital' ) ) {
			$items[] = $f->t( 'contenuti digitali non forniti su un supporto materiale, se la fornitura è iniziata con il tuo consenso espresso, hai riconosciuto che così perdi il recesso e te lo abbiamo confermato per email;', 'digital content not supplied on a tangible medium, if supply has begun with your express consent, you acknowledged that you thereby lose this right and we confirmed this by email;' );
		}
		if ( $f->sells( 'services' ) ) {
			$items[] = $f->t( 'servizi già completamente eseguiti, se li abbiamo iniziati con il tuo accordo espresso e avevi riconosciuto che avresti perso il recesso una volta terminati;', 'services already fully performed, if we started them with your express agreement and you acknowledged that you would lose this right once they were completed;' );
		}
		$texts = self::exception_texts( $f );
		foreach ( $f->p['withdrawal_exceptions'] as $key ) {
			$items[] = ( isset( $texts[ $key ] ) ? $texts[ $key ] : esc_html( rtrim( $key, '.;' ) ) ) . ';';
		}
		if ( ! $items ) {
			return '';
		}
		return $f->p( 'La legge esclude il recesso, tra gli altri, in questi casi che possono riguardare i nostri ordini:', 'The law excludes this right in certain cases. These may concern our orders:' ) . Liberonda_Privacy_Facts::sentence( $items )
			. ( $f->p['withdrawal_exceptions'] ? $f->p( 'Se un articolo rientra in uno di questi casi lo indichiamo prima dell’acquisto. Per il resto dell’ordine il recesso rimane possibile.', 'If an item falls into one of these cases we say so before you buy. You can still change your mind about the rest of the order.' ) : '' );
	}

	/** Annex I.B of the directive (Annex I.B of the Italian Consumer Code). */
	public static function form( Liberonda_Privacy_Facts $f ) {
		$uk    = 'UK' === $f->regime;
		$blank = '<span class="lbp-doc__blank"></span>';
		$to    = implode( ', ', array_filter( array( $f->company(), $f->p['address'] ? $f->address() : '', $f->p['email'] ) ) );
		$f->law = true;
		$html   = '<div class="lbp-doc__form">' . $f->p( '(compila e restituisci questo modulo solo se desideri recedere dal contratto)', $uk ? '(complete and return this form only if you wish to cancel the contract)' : '(complete and return this form only if you wish to withdraw from the contract)' ) . Liberonda_Privacy_Facts::ul( array(
			$f->t( 'Destinatario: ', 'To: ' ) . esc_html( $to ),
			$f->t( 'Con la presente io/noi (*) notifico/notifichiamo (*) il recesso dal mio/nostro (*) contratto di vendita dei seguenti beni/servizi (*): ', $uk ? 'I/We (*) hereby give notice that I/We (*) cancel my/our (*) contract of sale of the following goods (*)/for the supply of the following service (*): ' : 'I/We (*) hereby give notice that I/We (*) withdraw from my/our (*) contract of sale of the following goods (*)/for the provision of the following service (*): ' ) . $blank,
			$f->t( 'Ordinato il (*)/ricevuto il (*): ', 'Ordered on (*)/received on (*): ' ) . $blank,
			$f->t( 'Nome del/dei consumatore(i): ', 'Name of consumer(s): ' ) . $blank,
			$f->t( 'Indirizzo del/dei consumatore(i): ', 'Address of consumer(s): ' ) . $blank,
			$f->t( 'Firma del/dei consumatore(i) (solo se il modulo è inviato su carta): ', 'Signature of consumer(s) (only if this form is notified on paper): ' ) . $blank,
			$f->t( 'Data: ', 'Date: ' ) . $blank,
		) ) . $f->p( '(*) Cancella la dicitura inutile.', '(*) Delete as appropriate.' ) . '</div>';
		$f->law = false;
		return $html;
	}
}
