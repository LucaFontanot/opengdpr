<?php
/**
 * Terms and conditions of sale for shops selling to consumers in Italy, the EU
 * and the United Kingdom. Business-only shops get the parts that concern them.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Liberonda_Privacy_Document_Terms {

	public static function sections( Liberonda_Privacy_Facts $f ) {
		$out = array();
		$add = function ( $id, $it, $en, $body, $required = '' ) use ( &$out, $f ) {
			if ( '' !== $body ) {
				$out[] = array( 'id' => $id, 'title' => $f->t( $it, $en ), 'body' => $body, 'required' => $required );
			}
		};
		$b2c  = $f->to_consumers();
		$law  = function ( $it, $eu, $uk ) use ( $f, $b2c ) {
			return $b2c ? ( 'IT' === $f->regime ? $it : ( 'UK' === $f->regime ? $uk : $eu ) ) : '';
		};
		$ccr  = 'Consumer Contracts Regulations 2013, schedule 2';
		$add( 'seller', 'Chi vende', 'Who is selling', self::seller( $f ), $law( 'art. 49(1)(b)-(d) Codice del consumo, art. 7 D.Lgs. 70/2003', 'art. 6(1)(b)-(d) Directive 2011/83/EU', $ccr ) );
		$add( 'scope', 'A che cosa si applicano queste condizioni', 'What these terms apply to', self::scope( $f ) );
		$add( 'products', 'Prodotti e servizi', 'Products and services', self::products( $f ), $law( 'art. 49(1)(a) Codice del consumo', 'art. 6(1)(a) Directive 2011/83/EU', $ccr ) );
		$add( 'order', 'Come si conclude l’ordine', 'How an order is placed', self::order( $f ), $law( 'art. 12-13 D.Lgs. 70/2003', 'art. 10-11 Directive 2000/31/EC', 'Electronic Commerce Regulations 2002, regulation 9' ) );
		$add( 'prices', 'Prezzi', 'Prices', self::prices( $f ), $law( 'art. 49(1)(e) Codice del consumo', 'art. 6(1)(e) Directive 2011/83/EU', $ccr ) );
		$add( 'payment', 'Pagamento', 'Payment', self::payment( $f ), $law( 'art. 49(1)(g) Codice del consumo', 'art. 6(1)(g) Directive 2011/83/EU', $ccr ) );
		$add( 'delivery', 'Consegna', 'Delivery', $f->sells( 'physical' ) ? self::delivery( $f ) : '', $law( 'art. 49(1)(g), 61 e 63 Codice del consumo', 'art. 18 and 20 Directive 2011/83/EU', 'Consumer Rights Act 2015, sections 28-29' ) );
		$add( 'digital', 'Contenuti digitali', 'Digital content', $f->sells( 'digital' ) ? self::digital( $f ) : '' );
		$add( 'services', 'Servizi', 'Services', $f->sells( 'services' ) ? self::services( $f ) : '' );
		$add( 'subscriptions', 'Abbonamenti', 'Subscriptions', $f->sells( 'subscriptions' ) ? self::subscriptions( $f ) : '', $law( 'art. 49(1)(q)-(r) Codice del consumo', 'art. 6(1)(o)-(p) Directive 2011/83/EU', $ccr ) );
		if ( $b2c ) {
			$uk = 'UK' === $f->regime;
			$add( 'withdrawal', 'Diritto di recesso', $uk ? 'Your right to cancel' : 'Right of withdrawal', self::withdrawal( $f ), $law( 'art. 49(1)(h)-(m) e 52-59 Codice del consumo', 'art. 6(1)(h)-(k), 9-16 Directive 2011/83/EU', 'Consumer Contracts Regulations 2013, regulations 29-38' ) );
			$add( 'guarantee', $uk ? 'Prodotti difettosi o non conformi' : 'Garanzia legale di conformità', $uk ? 'Faulty or misdescribed items' : 'Legal guarantee of conformity', self::guarantee( $f ), $law( 'art. 49(1)(n) e 128-135-vicies ter Codice del consumo', 'art. 6(1)(l) Directive 2011/83/EU', 'Consumer Rights Act 2015' ) );
		}
		$add( 'business', 'Clienti professionali', 'Business customers', 'consumers' === $f->p['sells_to'] ? '' : self::business( $f ) );
		$add( 'reviews', 'Recensioni', 'Reviews', $f->s['reviews'] ? self::reviews( $f ) : '', $law( 'art. 22(5-bis) Codice del consumo', 'art. 7(6) Directive 2005/29/EC', '' ) );
		$add( 'support', 'Assistenza e reclami', 'Support and complaints', self::support( $f ), $law( 'art. 49(1)(d), (g), (v) e 141-sexies Codice del consumo', 'art. 6(1)(g), (t) Directive 2011/83/EU', $ccr ) );
		$add( 'liability', 'Responsabilità', 'Liability', self::liability( $f ) );
		$add( 'privacy', 'Dati personali', 'Personal data', $f->p( 'Trattiamo i dati necessari all’ordine come descritto nell’[informativa privacy](privacy).', 'We process the data needed for your order as described in our [privacy policy](privacy).' ) );
		$add( 'law', 'Legge applicabile e foro', 'Governing law and courts', self::law( $f ) );
		return $out;
	}

	private static function seller( Liberonda_Privacy_Facts $f ) {
		return $f->p( 'I prodotti e servizi offerti su {site} sono venduti da:', 'The products and services offered on {site} are sold by:' ) . $f->identity( true )
			. $f->p( 'Puoi usare questi recapiti per qualsiasi domanda, prima e dopo l’acquisto, e per inviare un reclamo. Contattarci non comporta costi oltre a quelli del tuo operatore.', 'You can use these contact details for any question, before and after buying, and to send a complaint. Contacting us costs nothing beyond your provider’s normal rates.' );
	}

	private static function scope( Liberonda_Privacy_Facts $f ) {
		$who = array(
			'consumers' => $f->p( 'Vendiamo a consumatori, cioè a persone che acquistano per scopi estranei alla propria attività professionale o imprenditoriale.', 'We sell to consumers, that is people buying for purposes outside their trade, business or profession.' ),
			'business'  => $f->p( 'Vendiamo solo a chi acquista per la propria attività professionale o imprenditoriale. Le norme a tutela dei consumatori, compreso il diritto di recesso, non si applicano a questi acquisti.', 'We sell only to customers buying for their trade, business or profession. Consumer protection rules, including the right of withdrawal, do not apply to these purchases.' ),
			'both'      => $f->p( 'Vendiamo sia a consumatori sia a professionisti e imprese. È consumatore chi acquista per scopi estranei alla propria attività professionale o imprenditoriale: le parti che riguardano il recesso e la garanzia dei consumatori valgono solo per lui.', 'We sell both to consumers and to businesses. A consumer is anyone buying for purposes outside their trade, business or profession: the parts on withdrawal and on consumer guarantees apply only to them.' ),
		);
		return $f->p( 'Queste condizioni regolano tutti gli acquisti fatti su {site}. Per ogni ordine vale la versione pubblicata nel momento in cui lo invii; puoi salvarla o stamparla da questa pagina. Le versioni precedenti sono disponibili su richiesta.', 'These terms govern all purchases made on {site}. Each order is subject to the version published when you place it; you can save or print it from this page. Earlier versions are available on request.' )
			. $who[ $f->p['sells_to'] ]
			. ( 'only_adults' === $f->p['minors']
				? $f->p( 'Per acquistare devi essere maggiorenne. Possiamo chiederti di confermarlo durante l’ordine e, quando la legge lo richiede, alla consegna.', 'You must be of legal age to buy. We may ask you to confirm this when ordering and, where the law requires it, on delivery.' )
				: $f->p( 'Per acquistare devi essere maggiorenne o avere l’autorizzazione di un genitore o di chi ne ha la responsabilità.', 'To buy you must be of legal age or have the authorisation of a parent or guardian.' ) );
	}

	private static function products( Liberonda_Privacy_Facts $f ) {
		// Art. 6(1)(u) and (v) of Directive 2011/83/EU, added by Directive (EU) 2024/825.
		$repair = $f->sells( 'physical' ) && $f->to_consumers() && in_array( $f->regime, array( 'IT', 'EU' ), true );
		return $f->p(
			'Le caratteristiche essenziali di ogni prodotto o servizio sono nella sua pagina. Le immagini servono a rappresentarlo: piccole differenze di colore possono dipendere dallo schermo, ma ciò che ricevi deve corrispondere alla descrizione.',
			'The main characteristics of each product or service are on its page. Images are there to represent it: slight differences in colour may depend on your screen, but what you receive must match the description.'
		) . $f->p(
			'Se dopo l’ordine un articolo risulta non disponibile, ti avvisiamo subito e puoi scegliere se attendere, accettare un’alternativa o annullare e ricevere il rimborso di quanto pagato per quell’articolo.',
			'If an item turns out to be unavailable after you order, we tell you immediately and you can choose to wait, accept an alternative or cancel and be refunded what you paid for that item.'
		) . ( $repair ? $f->p(
			'Se per un prodotto esiste un indice di riparabilità, lo trovi nella sua pagina. Altrimenti, quando il produttore ci fornisce informazioni su pezzi di ricambio, istruzioni e limiti di riparazione, le riportiamo lì.',
			'If a product has a reparability score, you will find it on its page. Otherwise, when the producer gives us information on spare parts, repair instructions and repair restrictions, we state it there.'
		) : '' );
	}

	private static function order( Liberonda_Privacy_Facts $f ) {
		return Liberonda_Privacy_Facts::ul( array(
			$f->t( 'Scegli gli articoli e aggiungili al carrello.', 'Choose the items and add them to the cart.' ),
			$f->t( 'Al checkout inserisci i dati richiesti e scegli il pagamento' . ( $f->sells( 'physical' ) ? ' e la consegna' : '' ) . '.', 'At checkout enter the required details and choose a payment method' . ( $f->sells( 'physical' ) ? ' and a delivery option' : '' ) . '.' ),
			$f->t( 'Controlla il riepilogo con prezzo totale e costi. Fino a questo momento puoi correggere i dati, modificare il carrello o abbandonare l’ordine.', 'Check the summary with the total price and costs. Until this point you can correct your details, change the cart or abandon the order.' ),
			$f->t( 'Con il pulsante finale invii l’ordine e ti impegni a pagare.', 'With the final button you place the order and undertake to pay.' ),
			$f->t( 'Ricevi subito un’email che conferma la ricezione dell’ordine e ne riporta il riepilogo.', 'You immediately receive an email confirming that we received your order, with a summary.' ),
		), 'ol' ) . $f->p(
			'Il contratto è concluso quando ti confermiamo per email che accettiamo l’ordine o, se avviene prima, quando ti comunichiamo la spedizione o ti diamo accesso a ciò che hai comprato. Possiamo non accettare un ordine se il pagamento non va a buon fine, se l’articolo non è disponibile, se c’è un errore evidente di prezzo o un fondato sospetto di frode: in questi casi ti avvisiamo e, se hai già pagato, ti rimborsiamo tutto senza ritardo.',
			'The contract is concluded when we confirm by email that we accept your order or, if earlier, when we tell you it has been shipped or give you access to what you bought. We may decline an order if payment fails, if the item is unavailable, if there is an obvious pricing error or a well-founded suspicion of fraud: in these cases we tell you and, if you have already paid, refund you in full without delay.'
		) . $f->p(
			'Conserviamo i dati dell’ordine nei nostri sistemi' . ( $f->s['accounts'] ? ' e, se hai un account, puoi rivederli nella tua area personale' : '' ) . '. La conferma via email è la tua copia: conservala. Il contratto si conclude nella lingua in cui leggi il sito durante l’acquisto.',
			'We keep order details in our systems' . ( $f->s['accounts'] ? ' and, if you have an account, you can view them in your personal area' : '' ) . '. The confirmation email is your copy: please keep it. The contract is concluded in the language in which you read the site when buying.'
		);
	}

	private static function prices( Liberonda_Privacy_Facts $f ) {
		$tax = $f->to_consumers()
			? $f->p( 'I prezzi sono in {currency} e comprendono l’IVA e le altre imposte quando dovute. ' . ( $f->sells( 'physical' ) ? 'I costi di consegna e ogni altra spesa' : 'Eventuali altre spese' ) . ' sono indicati nel riepilogo prima dell’invio dell’ordine: non paghi nulla che non sia stato mostrato lì.', 'Prices are in {currency} and include VAT and other taxes where due. ' . ( $f->sells( 'physical' ) ? 'Delivery costs and any other charge' : 'Any other charges' ) . ' are shown in the summary before you place the order: you do not pay anything that was not shown there.', array( 'currency' => self::currency( $f ) ) )
			: $f->p( 'I prezzi sono in {currency}. Imposte, costi di consegna e ogni altra spesa sono indicati nel riepilogo prima dell’invio dell’ordine.', 'Prices are in {currency}. Taxes, delivery costs and any other charge are shown in the summary before you place the order.', array( 'currency' => self::currency( $f ) ) );
		$abroad = $f->sells( 'physical' ) && self::beyond_home_market( $f )
			? $f->p( 'Per le consegne fuori dal mercato in cui abbiamo sede possono essere dovuti dazi o imposte d’importazione nel Paese di destinazione. Se conosciamo l’importo lo indichiamo prima dell’ordine.', 'For deliveries outside the market where we are based, customs duties or import taxes may be due in the destination country. If we know the amount, we state it before you order.' ) : '';
		return $tax . $f->p( 'Possiamo cambiare i prezzi in ogni momento, ma per il tuo ordine vale quello mostrato quando lo invii.', 'We may change prices at any time, but your order is subject to the price shown when you place it.' ) . $abroad
			. ( $f->p['automated'] ? $f->p( 'Se un prezzo è stato personalizzato con mezzi automatici lo indichiamo accanto al prezzo, prima dell’ordine.', 'If a price has been personalised by automated means we say so next to the price, before you order.' ) : '' );
	}

	private static function currency( Liberonda_Privacy_Facts $f ) {
		$names = array(
			'EUR' => $f->t( 'euro', 'euros' ),
			'GBP' => $f->t( 'sterline britanniche', 'pounds sterling' ),
			'USD' => $f->t( 'dollari statunitensi', 'US dollars' ),
			'CHF' => $f->t( 'franchi svizzeri', 'Swiss francs' ),
		);
		$code  = $f->s['currency'] ? $f->s['currency'] : ( 'UK' === $f->regime ? 'GBP' : 'EUR' );
		return isset( $names[ $code ] ) ? $names[ $code ] : $code;
	}

	private static function beyond_home_market( Liberonda_Privacy_Facts $f ) {
		$home = 'UK' === $f->regime ? array( 'GB' ) : Liberonda_Privacy_Facts::EU;
		return (bool) array_diff( $f->ships_to(), $home );
	}

	private static function payment( Liberonda_Privacy_Facts $f ) {
		$g     = $f->s['gateways'];
		$html  = $g
			? '<p>' . $f->h( 'Puoi pagare con: {list}.', 'You can pay by: {list}.', array( 'list' => $f->join( $g, true ) ) ) . '</p>'
			: $f->p( 'I metodi di pagamento accettati sono indicati al checkout.', 'The accepted payment methods are shown at checkout.' );
		$notes = array();
		if ( isset( $g['bacs'] ) ) {
			$notes[] = $f->t( 'Con il bonifico, l’ordine viene lavorato quando riceviamo l’accredito. Le coordinate sono nell’email con il riepilogo dell’ordine.', 'If you pay by bank transfer, we process the order once we receive the funds. The bank details are in the email with your order summary.' );
		}
		if ( isset( $g['cod'] ) && $f->sells( 'physical' ) ) {
			$notes[] = $f->t( 'Con il pagamento alla consegna, paghi quando ricevi il pacco. Se è previsto un costo aggiuntivo lo vedi nel riepilogo.', 'If you pay on delivery, you pay when you receive the parcel. Any extra cost is shown in the summary.' );
		}
		if ( array_diff_key( $g, array_flip( array( 'bacs', 'cod', 'cheque' ) ) ) ) {
			$notes[] = $f->t( 'I pagamenti online sono gestiti dal fornitore scelto su una connessione protetta: noi non vediamo i dati completi della tua carta.', 'Online payments are handled by the provider you choose over a secure connection: we do not see your full card details.' );
		}
		return $html . ( $notes ? '<p>' . implode( ' ', $notes ) . '</p>' : '' );
	}

	private static function delivery( Liberonda_Privacy_Facts $f ) {
		$to = $f->ships_to();
		if ( $to && count( $to ) <= 8 ) {
			$where = '<p>' . $f->h( 'Consegniamo in: {list}.', 'We deliver to: {list}.', array( 'list' => $f->join( array_map( array( $f, 'country_name' ), $to ) ) ) ) . '</p>';
		} else {
			$where = $f->p( 'Consegniamo nei Paesi che puoi selezionare al checkout.', 'We deliver to the countries you can select at checkout.' );
		}
		$days = (int) $f->p['delivery_days'];
		$when = $days
			? $f->p( 'Salvo tempi diversi indicati nella pagina del prodotto o al checkout, la consegna avviene ' . ( 1 === $days ? 'entro 1 giorno lavorativo' : 'entro {days} giorni lavorativi' ) . ' dalla conferma dell’ordine.', 'Unless a different time is stated on the product page or at checkout, we deliver within ' . ( 1 === $days ? '1 working day' : '{days} working days' ) . ' of confirming your order.', array( 'days' => $days ) )
			: $f->p( 'I tempi di consegna sono indicati nella pagina del prodotto o al checkout.', 'Delivery times are stated on the product page or at checkout.' );
		if ( ! $f->to_consumers() ) {
			return $where . $when;
		}
		$it = 'IT' === $f->regime;
		return $where . $when . '<p>' . $f->t(
			'Consegniamo comunque entro 30 giorni dalla conclusione del contratto, salvo che abbiamo concordato con te un termine diverso' . ( $it ? ' (art. 61 del Codice del consumo)' : '' ) . '.',
			'In any case we deliver within 30 days of the contract being concluded, unless we have agreed a different time with you' . ( $it ? ' (Article 61 of the Italian Consumer Code)' : '' ) . '.'
		) . ' ' . $f->t(
			'Se il termine non viene rispettato puoi concederci un tempo supplementare adeguato; se passa anche quello, puoi sciogliere il contratto e riavere tutto quello che hai pagato. Puoi farlo subito se la data era essenziale per te e ce l’avevi detto, o se rifiutiamo di consegnare.',
			'If we miss the deadline you can give us an appropriate additional period; if that passes too, you can end the contract and get back everything you paid. You can do so straight away if the date was essential to you and you had told us, or if we refuse to deliver.'
		) . '</p>' . $f->p(
			'Il rischio di perdita o danno durante il trasporto è nostro finché il pacco non arriva nelle tue mani o in quelle di una persona che hai indicato, salvo che abbia scelto tu un corriere non proposto da noi. Se il pacco è danneggiato, segnalalo al corriere e scrivici con una foto: ci aiuta a risolvere prima, ma non è una condizione per far valere i tuoi diritti.',
			'We bear the risk of loss or damage in transit until the parcel reaches you or a person you named, unless you chose a carrier we did not offer. If the parcel is damaged, tell the courier and send us a photo: it helps us solve the problem sooner, but your rights do not depend on it.'
		);
	}

	private static function digital( Liberonda_Privacy_Facts $f ) {
		return $f->p(
			'I contenuti digitali vengono messi a disposizione con un link o nella tua area personale dopo la conferma del pagamento. Requisiti tecnici, formati e compatibilità sono indicati nella pagina del prodotto. Salvo indicazione diversa, puoi usarli per scopi personali: non puoi rivenderli né pubblicarli.',
			'Digital content is made available through a link or in your personal area once payment is confirmed. Technical requirements, formats and compatibility are stated on the product page. Unless stated otherwise you may use it for personal purposes: you may not resell or publish it.'
		) . $f->p(
			'Ti forniamo gli aggiornamenti necessari a mantenerli conformi, compresi quelli di sicurezza, per il periodo che puoi ragionevolmente aspettarti o per quello indicato nella pagina del prodotto.',
			'We provide the updates needed to keep it in conformity, including security updates, for the period you can reasonably expect or for the one stated on the product page.'
		);
	}

	private static function services( Liberonda_Privacy_Facts $f ) {
		return $f->p(
			'Modalità, durata e tempi di esecuzione di ogni servizio sono descritti nella sua pagina o concordati con te prima dell’ordine. Li eseguiamo con la diligenza e la competenza richieste dal tipo di attività.',
			'The way each service is performed, its duration and its timing are described on its page or agreed with you before you order. We perform services with the care and skill the activity requires.'
		);
	}

	private static function subscriptions( Liberonda_Privacy_Facts $f ) {
		return $f->p(
			'Prima dell’ordine indichiamo il prezzo per ogni periodo di fatturazione, la durata minima se prevista e le condizioni di rinnovo. Puoi inviare la disdetta in ogni momento' . ( $f->s['accounts'] ? ', dalla tua area personale o ai nostri recapiti' : ' ai nostri recapiti' ) . '. L’abbonamento termina alla fine del periodo già pagato oppure, se è prevista una durata minima, alla fine di quella. La disdetta è diversa dal recesso, che puoi esercitare nei primi 14 giorni.',
			'Before you order we state the price for each billing period, any minimum term and the renewal conditions. You can send us your cancellation at any time' . ( $f->s['accounts'] ? ', from your personal area or using our contact details' : ' using our contact details' ) . '. The subscription ends when the period already paid for expires or, if there is a minimum term, at the end of that term. This is different from the right to change your mind, which you can use in the first 14 days.'
		);
	}

	private static function withdrawal( Liberonda_Privacy_Facts $f ) {
		$uk    = 'UK' === $f->regime;
		$html  = $f->p( 'Se sei un consumatore hai 14 giorni per cambiare idea, senza dare spiegazioni.', 'If you are a consumer you have 14 days to change your mind, without giving any reason.' )
			. Liberonda_Privacy_Document_Withdrawal::period( $f ) . Liberonda_Privacy_Document_Withdrawal::how( $f ) . Liberonda_Privacy_Document_Withdrawal::effects( $f );
		$no    = Liberonda_Privacy_Document_Withdrawal::exceptions( $f );
		$html .= $no ? '<h3>' . $f->t( 'Quando il recesso non è previsto', $uk ? 'When you cannot cancel' : 'When there is no right of withdrawal' ) . '</h3>' . $no : '';
		if ( Liberonda_Privacy_Documents::is_placed( 'withdrawal' ) ) {
			return $html . $f->p( 'Informazioni complete e modulo tipo sono nella pagina sul [diritto di recesso](withdrawal).', $uk ? 'Full information and the model form are on the page about your [right to cancel](withdrawal).' : 'Full information and the model form are on the page about the [right of withdrawal](withdrawal).' );
		}
		$model = Liberonda_Privacy_Document_Withdrawal::official( $f );
		$html .= $model ? '<h3>' . $f->t( 'Istruzioni ufficiali sul recesso', 'Official instructions on withdrawal' ) . '</h3>' . $model : '';
		return $html . '<h3>' . $f->t( 'Modulo di recesso tipo', $uk ? 'Model cancellation form' : 'Model withdrawal form' ) . '</h3>' . Liberonda_Privacy_Document_Withdrawal::form( $f );
	}

	private static function guarantee( Liberonda_Privacy_Facts $f ) {
		$html  = '';
		$goods = $f->sells( 'physical' );
		if ( 'UK' === $f->regime ) {
			$html = $f->p(
				'Ciò che vendiamo deve essere di qualità soddisfacente, adatto allo scopo e conforme alla descrizione, come prevede il Consumer Rights Act 2015.',
				'Under the Consumer Rights Act 2015, what we sell must be of satisfactory quality, fit for purpose and as described.'
			);
			if ( $goods ) {
				$html .= Liberonda_Privacy_Facts::ul( array(
					$f->t( 'Entro 30 giorni puoi restituire un prodotto difettoso e avere il rimborso completo.', 'Within 30 days you can reject a faulty item and get a full refund.' ),
					$f->t( 'Dopo puoi chiedere la riparazione o la sostituzione; se non risolvono il problema, puoi avere una riduzione del prezzo o restituire il prodotto.', 'After that you can ask for a repair or replacement; if that does not solve the problem, you can have a price reduction or reject the item.' ),
					$f->t( 'Nei primi sei mesi si presume che il difetto ci fosse già alla consegna. Puoi far valere i tuoi diritti fino a sei anni in Inghilterra, Galles e Irlanda del Nord e cinque in Scozia.', 'In the first six months the fault is presumed to have been there on delivery. You can bring a claim for up to six years in England, Wales and Northern Ireland, and five in Scotland.' ),
				) );
			}
			if ( $f->sells( 'digital' ) ) {
				$html .= $f->p( 'Se un contenuto digitale è difettoso hai diritto alla riparazione o alla sostituzione.', 'If digital content is faulty you are entitled to a repair or replacement.' );
			}
			if ( $f->sells( 'services' ) || $f->sells( 'subscriptions' ) ) {
				$html .= $f->p( 'Se un servizio non è svolto con cura e competenza ragionevoli puoi chiederci di ripeterlo o avere una riduzione del prezzo.', 'If a service is not carried out with reasonable care and skill you can ask us to repeat it or get a price reduction.' );
			}
			return $html . self::claim( $f );
		}

		$html = ( $goods ? Liberonda_Privacy_National::goods( $f ) : '' ) . ( $f->sells( 'digital' ) ? Liberonda_Privacy_National::digital( $f ) : '' );
		// This guarantee does not cover plain services: their quality is in the section about them.
		return $html ? $html . self::claim( $f ) : '';
	}

	private static function claim( Liberonda_Privacy_Facts $f ) {
		return '<p>' . $f->h( 'Per segnalare un problema contattaci {contact}, indicando il numero d’ordine e il difetto. Le eventuali garanzie aggiuntive offerte da noi o dal produttore sono descritte nella pagina del prodotto e non limitano i diritti che ti dà la legge.', 'To report a problem contact us {contact}, giving the order number and the defect. Any additional guarantee offered by us or by the manufacturer is described on the product page and does not limit the rights the law gives you.', array( 'contact' => $f->write_to() ) ) . '</p>';
	}

	private static function business( Liberonda_Privacy_Facts $f ) {
		return $f->p(
			'A chi acquista per la propria attività non si applicano il diritto di recesso e la garanzia previsti per i consumatori: valgono le norme generali sulla vendita' . ( 'IT' === $f->regime ? ' del Codice civile' : '' ) . '. Controlla la merce alla consegna e segnalaci i vizi per iscritto nei tempi previsti dalla legge.',
			'Customers buying for their business do not have the right of withdrawal or the guarantee provided for consumers: the general rules on sales' . ( 'IT' === $f->regime ? ' of the Italian Civil Code' : '' ) . ' apply. Please check the goods on delivery and report defects in writing within the time allowed by law.'
		);
	}

	private static function reviews( Liberonda_Privacy_Facts $f ) {
		$how = array(
			'buyers'   => $f->p( 'Può recensire un prodotto solo chi lo ha acquistato su questo sito: lo controlliamo confrontando la recensione con gli ordini.', 'Only people who bought a product on this site can review it: we check this by comparing the review with our orders.' ),
			'labelled' => $f->p( 'Chiunque può scrivere una recensione. Quelle collegate a un ordine fatto su questo sito sono contrassegnate come acquisto verificato; per le altre non verifichiamo che l’autore abbia usato o comprato il prodotto.', 'Anyone can write a review. Those linked to an order placed on this site are marked as a verified purchase; for the others we do not check whether the author used or bought the product.' ),
			'open'     => $f->p( 'Chiunque può scrivere una recensione. Non verifichiamo che l’autore abbia usato o comprato il prodotto.', 'Anyone can write a review. We do not check whether the author used or bought the product.' ),
		);
		return $how[ $f->s['reviews'] ] . $f->p( 'Pubblichiamo le recensioni positive e quelle negative. Togliamo soltanto quelle offensive, illecite o estranee al prodotto.', 'We publish positive and negative reviews alike. We only remove those that are offensive, unlawful or unrelated to the product.' );
	}

	private static function support( Liberonda_Privacy_Facts $f ) {
		return '<p>' . $f->h( 'Se qualcosa non va, contattaci {contact}. Indica il numero d’ordine e descrivi il problema.', 'If something goes wrong, contact us {contact}. Give the order number and describe the problem.', array( 'contact' => $f->write_to() ) ) . ' ' . Liberonda_Privacy_National::reply_time( $f ) . '</p>'
			. ( $f->to_consumers() ? Liberonda_Privacy_National::out_of_court( $f ) : '' )
			. ( $f->p['accessibility_url'] ? '<p>' . $f->h( 'Come rendiamo accessibile il sito, e come segnalarci un problema, è spiegato nella {link}.', 'How we make this site accessible, and how to report a problem, is explained on the {link}.', array( 'link' => '<a href="' . esc_url( $f->p['accessibility_url'] ) . '">' . $f->t( 'pagina sull’accessibilità', 'accessibility page' ) . '</a>' ) ) . '</p>' : '' );
	}

	private static function liability( Liberonda_Privacy_Facts $f ) {
		return $f->p(
			'Rispondiamo dei danni causati dal nostro inadempimento secondo le regole di legge. Non rispondiamo dei ritardi dovuti a eventi imprevedibili e fuori dal nostro controllo, ma ti avvisiamo appena possibile e, se l’attesa si prolunga, puoi annullare l’ordine e avere il rimborso.',
			'We are liable for damage caused by our breach of contract according to the law. We are not liable for delays due to unforeseeable events beyond our control, but we tell you as soon as possible and, if the wait is prolonged, you can cancel the order and be refunded.'
		) . ( $f->to_consumers() ? $f->p( 'Nulla in queste condizioni esclude o limita i diritti che la legge riconosce ai consumatori, né la nostra responsabilità per dolo, colpa grave, morte o lesioni personali.', 'Nothing in these terms excludes or limits the rights the law gives consumers, or our liability for wilful misconduct, gross negligence, death or personal injury.' ) : '' );
	}

	private static function law( Liberonda_Privacy_Facts $f ) {
		$b2c = $f->to_consumers();
		if ( 'UK' === $f->regime ) {
			$laws = array(
				'england'  => $f->p( 'Il contratto è regolato dal diritto di Inghilterra e Galles.', 'The contract is governed by the law of England and Wales.' ),
				'scotland' => $f->p( 'Il contratto è regolato dal diritto della Scozia.', 'The contract is governed by the law of Scotland.' ),
				'ni'       => $f->p( 'Il contratto è regolato dal diritto dell’Irlanda del Nord.', 'The contract is governed by the law of Northern Ireland.' ),
			);
			$html = isset( $laws[ $f->p['uk_law'] ] ) ? $laws[ $f->p['uk_law'] ] : $f->p( 'Il contratto è regolato dalla legge del territorio del Regno Unito in cui abbiamo sede.', 'The contract is governed by the law of the part of the United Kingdom where we are established.' );
			return $html . ( $b2c ? $f->p( 'Puoi rivolgerti anche ai tribunali della parte del Regno Unito in cui vivi. Se vivi in un altro Paese verso cui vendiamo, conservi le tutele inderogabili della tua legge e puoi rivolgerti ai tuoi tribunali.', 'You can also bring proceedings in the courts of the part of the United Kingdom where you live. If you live in another country we sell to, you keep the mandatory protection of your own law and can use your local courts.' ) : '' );
		}
		if ( 'IT' === $f->regime ) {
			$html = $f->p( 'Il contratto è regolato dalla legge italiana.', 'The contract is governed by Italian law.' );
			return $html . ( $b2c ? $f->p( 'Se sei un consumatore, per ogni controversia è competente il giudice del luogo in cui hai la residenza o il domicilio in Italia (art. 66-bis del Codice del consumo). Se vivi in un altro Paese dell’Unione europea conservi le tutele inderogabili della tua legge e puoi rivolgerti ai tribunali del tuo Paese.', 'If you are a consumer, the competent court for any dispute is that of your place of residence or domicile in Italy (Article 66-bis of the Italian Consumer Code). If you live in another EU country you keep the mandatory protection of your own law and can go to the courts of your country.' ) : '' );
		}
		$html = $f->p( 'Il contratto è regolato dalla legge del Paese in cui abbiamo sede ({country}).', 'The contract is governed by the law of the country where we are established ({country}).', array( 'country' => $f->own_country() ) );
		return $html . ( $b2c ? $f->p( 'Se sei un consumatore conservi le tutele inderogabili della legge del Paese in cui vivi e puoi rivolgerti ai suoi tribunali.', 'If you are a consumer you keep the mandatory protection of the law of the country where you live and can go to its courts.' ) : '' );
	}
}
