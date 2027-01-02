<?php
/**
 * Privacy policy: articles 13 and 14 GDPR, one block per real activity.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Liberonda_Privacy_Document_Privacy {

	/** @return array List of { id, title, body, required } */
	public static function sections( Liberonda_Privacy_Facts $f ) {
		$out = array();
		$add = function ( $id, $it, $en, $body, $required = '' ) use ( &$out, $f ) {
			if ( '' !== $body ) {
				$out[] = array( 'id' => $id, 'title' => $f->t( $it, $en ), 'body' => $body, 'required' => $required );
			}
		};
		$add( 'controller', 'Chi tratta i tuoi dati', 'Who processes your data', self::controller( $f ), 'art. 13(1)(a)-(b) GDPR' );
		$add( 'activities', 'Quali dati trattiamo e perché', 'What data we process and why', self::activities( $f ), 'art. 13(1)(c)-(d), 13(2)(a), 13(2)(e) GDPR' );
		$add( 'cookies', 'Cookie e strumenti simili', 'Cookies and similar tools', self::cookies( $f ), 'art. 13(1)(c) GDPR' );
		$add( 'sources', 'Dati che non ci hai dato tu', 'Data we did not get from you', self::sources( $f ), 'art. 14(1)(d), 14(2)(f) GDPR' );
		$add( 'recipients', 'Chi riceve i tuoi dati', 'Who receives your data', self::recipients( $f ), 'art. 13(1)(e) GDPR' );
		$add( 'transfers', 'UK' === $f->regime ? 'Trasferimenti fuori dal Regno Unito' : 'Trasferimenti fuori dallo Spazio economico europeo', 'UK' === $f->regime ? 'Transfers outside the United Kingdom' : 'Transfers outside the European Economic Area', self::transfers( $f ), 'art. 13(1)(f) GDPR' );
		$add( 'automated', 'Decisioni automatizzate e profilazione', 'Automated decisions and profiling', self::automated( $f ), 'art. 13(2)(f) GDPR' );
		$add( 'rights', 'I tuoi diritti', 'Your rights', self::rights( $f ), 'art. 13(2)(b)-(c) GDPR' );
		$add( 'objection', 'Il tuo diritto di opporti', 'Your right to object', self::objection( $f ), 'art. 21(4) GDPR' );
		$add( 'complaint', 'Reclamo all’autorità', 'Complaints to the authority', self::complaint( $f ), 'art. 13(2)(d) GDPR' );
		$add( 'minors', 'Minori', 'Children', self::minors( $f ) );
		$add( 'security', 'Come proteggiamo i dati', 'How we protect data', self::security( $f ) );
		$add( 'changes', 'Modifiche a questa informativa', 'Changes to this policy', $f->p(
			'Aggiorniamo questa informativa quando cambia il modo in cui trattiamo i dati. In cima alla pagina trovi la versione e la data. Se una modifica incide in modo significativo sui tuoi diritti ti avvisiamo prima che si applichi, quando abbiamo un tuo recapito, e ti chiediamo un nuovo consenso se serve.',
			'We update this policy when the way we process data changes. The version and date are shown at the top of the page. If a change significantly affects your rights we tell you before it applies, whenever we have your contact details, and we ask for your consent again if it is needed.'
		) );
		return $out;
	}

	private static function controller( Liberonda_Privacy_Facts $f ) {
		$html = self::brief( $f ) . $f->p(
			'Questa informativa spiega quali dati personali raccogliamo attraverso {site}, perché lo facciamo e quali diritti hai. Il titolare del trattamento, cioè chi decide come e perché usare i tuoi dati, è:',
			'This policy explains which personal data we collect through {site}, why we do so and what rights you have. The controller, that is the party deciding how and why your data is used, is:'
		) . $f->identity();
		if ( $f->p['has_dpo'] ) {
			$dpo   = array_filter( array( esc_html( $f->p['dpo_name'] ), $f->mail( $f->p['dpo_email'] ) ) );
			$html .= '<p>' . $f->h( 'Abbiamo nominato un responsabile della protezione dei dati (DPO), a cui puoi rivolgerti per qualsiasi questione sui tuoi dati' . ( $dpo ? ': {contact}.' : '.' ), 'We have appointed a data protection officer (DPO), whom you can contact about anything concerning your data' . ( $dpo ? ': {contact}.' : '.' ), array( 'contact' => implode( ', ', $dpo ) ) ) . '</p>';
		}
		if ( 'OTHER' === $f->regime && $f->p['eu_rep'] ) {
			$html .= $f->p( 'Il nostro rappresentante nell’Unione europea è {rep}. Puoi contattarlo per ogni questione sul trattamento dei tuoi dati.', 'Our representative in the European Union is {rep}. You can contact them about anything concerning the processing of your data.', array( 'rep' => $f->p['eu_rep'] ) );
		}
		return $html;
	}

	/** The essential on top: purposes, recipients and rights. */
	private static function brief( Liberonda_Privacy_Facts $f ) {
		$titles = implode( '; ', wp_list_pluck( self::blocks( $f ), 'title' ) );
		return '<div class="lbp-doc__callout"><p>' . $f->h(
			'<strong>In breve.</strong> Usiamo i dati per questi scopi: {list}. Li ricevono solo i fornitori e gli altri soggetti necessari a raggiungerli. Puoi chiederci accesso, correzione e cancellazione, opporti e revocare i consensi: [ecco come](#lbp-privacy-rights).',
			'<strong>In brief.</strong> We use data for these purposes: {list}. Only the providers and other parties needed for them receive it. You can ask us for access, correction and erasure, object and withdraw your consent: [this is how](#lbp-privacy-rights).',
			array( 'list' => $titles )
		) . '</p></div>';
	}

	/* ---------------------------------------------------------- Activities */

	private static function activities( Liberonda_Privacy_Facts $f ) {
		$html = $f->p(
			'Trattiamo solo i dati che servono per gli scopi elencati qui sotto. Per ognuno indichiamo i dati usati, la base giuridica, per quanto tempo li conserviamo e che cosa succede se non li fornisci. Se non usi una funzione, il trattamento corrispondente non ti riguarda.',
			'We only process the data needed for the purposes listed below. For each one we state the data used, the legal basis, how long we keep the data and what happens if you do not provide it. If you do not use a feature, the related processing does not concern you.'
		);
		foreach ( self::blocks( $f ) as $b ) {
			$html .= '<h3>' . $b['title'] . '</h3><p>' . $b['purpose'] . '</p>' . Liberonda_Privacy_Facts::dl( array(
				array( $f->t( 'Dati', 'Data' ), $b['data'] ),
				array( $f->t( 'Base giuridica', 'Legal basis' ), $b['basis'] ),
				array( $f->t( 'Conservazione', 'How long' ), $b['keep'] ),
				array( $f->t( 'Devi fornirli?', 'Must you provide it?' ), isset( $b['must'] ) ? $b['must'] : '' ),
				array( $f->t( 'Destinatari', 'Recipients' ), isset( $b['who'] ) ? $b['who'] : '' ),
			) );
		}
		return $html;
	}

	/**
	 * Activities in the order a visitor meets them.
	 *
	 * @return array List of { id, title, purpose, data, basis, keep, must?, who? } in safe HTML.
	 */
	public static function blocks( Liberonda_Privacy_Facts $f ) {
		$b    = array();
		$it   = 'IT' === $f->regime;
		// Legal bases, always with the plain meaning before the article.
		$contract = $f->t( 'esecuzione di un contratto o di misure richieste da te prima del contratto (art. 6, par. 1, lett. b {gdpr})', 'performing a contract, or taking steps you asked for before entering into one (Article 6(1)(b) {gdpr})' );
		$law      = $f->t( 'adempimento di un obbligo di legge (art. 6, par. 1, lett. c {gdpr})', 'compliance with a legal obligation (Article 6(1)(c) {gdpr})' );
		$consent  = $f->t( 'il tuo consenso (art. 6, par. 1, lett. a {gdpr})', 'your consent (Article 6(1)(a) {gdpr})' );
		$interest = function ( $it, $en ) use ( $f ) {
			return $f->t( 'nostro legittimo interesse {reason} (art. 6, par. 1, lett. f {gdpr})', 'our legitimate interest in {reason} (Article 6(1)(f) {gdpr})', array( 'reason' => $f->pick( $it, $en ) ) );
		};
		$free     = $f->t( 'No, è facoltativo e non ha conseguenze sull’uso del sito. Puoi revocare il consenso quando vuoi.', 'No, it is optional and has no effect on your use of the site. You can withdraw your consent at any time.' );
		$picture  = $f->gravatar() ? $f->t( ' Un codice ricavato dalla tua email viene usato per chiedere al servizio Gravatar (Automattic) la tua immagine del profilo.', ' A code derived from your email is used to request your profile picture from the Gravatar service (Automattic).' ) . ( Liberonda_Privacy_Services::needs_consent( 'gravatar' ) ? $f->t( ' Le immagini si caricano solo nel browser di chi le ha consentite.', ' The pictures load only in the browser of people who have allowed them.' ) : '' ) : '';
		$and_then = $f->t( ' Per le fatture e i documenti contabili: ', ' For invoices and accounting documents: ' );

		$b[] = array(
			'id'      => 'browsing',
			'title'   => $f->t( 'Navigazione e sicurezza del sito', 'Browsing and site security' ),
			'purpose' => $f->t( 'Quando apri una pagina, il server registra alcuni dati tecnici necessari a inviartela, a farla funzionare e a riconoscere guasti, abusi e attacchi.', 'When you open a page, the server records some technical data needed to send it to you, to keep it working and to detect faults, abuse and attacks.' ),
			'data'    => $f->t( 'indirizzo IP, data e ora, pagina richiesta, pagina di provenienza, tipo di browser e di dispositivo.', 'IP address, date and time, page requested, referring page, browser and device type.' ),
			'basis'   => $interest( 'a mantenere il sito sicuro e funzionante', 'keeping the site secure and working' ) . '.',
			'keep'    => $f->t( 'non più di {n}, salvo che servano più a lungo per accertare un abuso o un reato.', 'no longer than {n}, unless needed for longer to establish abuse or an offence.', array( 'n' => $f->period( $f->months( 'logs' ) ) ) ),
			'must'    => $f->t( 'Il browser li trasmette automaticamente: senza di essi il sito non può risponderti.', 'Your browser sends it automatically: without it the site cannot respond.' ),
		);

		if ( Liberonda_Privacy_Geo::needed() ) {
			$b[] = array(
				'id'      => 'place',
				'title'   => $f->t( 'Paese da cui ti colleghi', 'Country you connect from' ),
				'purpose' => $f->t( 'Ricaviamo il Paese dal tuo indirizzo IP per mostrarti le informazioni e le scelte che valgono lì. Il risultato può essere sbagliato, per esempio se usi una VPN: puoi sempre scegliere un’altra versione dei documenti.', 'We work out your country from your IP address to show you the information and choices that apply there. The result can be wrong, for example if you use a VPN: you can always choose another version of the documents.' ),
				'data'    => $f->t( 'indirizzo IP, Paese e, per Stati Uniti e Canada, Stato o provincia.', 'IP address, country and, for the United States and Canada, state or province.' ),
				'basis'   => $interest( 'ad applicare le regole corrette', 'applying the right rules' ) . '.',
				'keep'    => $f->t( 'non conserviamo l’indirizzo per questo scopo. Se fai una scelta, il registro delle prove indica anche il Paese.', 'we do not keep the address for this purpose. If you make a choice, the register of proofs also states the country.' ),
				'must'    => $f->t( 'No. Se il Paese non si può ricavare, leggi la versione generale.', 'No. If the country cannot be worked out, you read the general version.' ),
				'who'     => Liberonda_Privacy_Geo::is_local()
					? $f->h( 'nessuno: la ricerca avviene sul nostro sito, in un elenco di reti fornito da {source}.', 'nobody: the search takes place on our own site, in a list of networks provided by {source}.', array( 'source' => '<a href="' . esc_url( Liberonda_Privacy_Geo::CREDIT ) . '" rel="noopener">DB-IP</a>' ) )
					: $f->t( 'il fornitore della rete che ci trasmette le tue richieste ci comunica il Paese.', 'the provider of the network that forwards your requests to us tells us the country.' ),
			);
		}

		$captcha = Liberonda_Privacy_Captcha::in_use();
		if ( $captcha ) {
			$asks = 'necessary' !== $captcha['category'];
			$b[]  = array(
				'id'      => 'captcha',
				'title'   => $f->t( 'Protezione dei moduli dai robot', 'Protection of forms from robots' ),
				'purpose' => $f->phrase( Liberonda_Privacy_Services::purpose( $captcha, $f->locale ), array(), true ),
				'data'    => $f->t( 'indirizzo IP, tipo di browser e di dispositivo, pagina e uso della pagina. Il fornitore li riceve solo quando inizi a compilare un modulo.', 'IP address, browser and device type, page and use of the page. The provider receives them only when you start to fill in a form.' ),
				'basis'   => ( $asks ? $consent : $interest( 'a proteggere i moduli dallo spam e dagli abusi', 'protecting forms from spam and abuse' ) ) . '.',
				'keep'    => $f->t( 'non conserviamo questi dati. Il fornitore li conserva secondo la sua informativa.', 'we do not keep this data. The provider keeps it as described in its own policy.' ),
				'must'    => $f->t( 'Serve per inviare i moduli protetti. In alternativa puoi scriverci via email.', 'It is needed to send the protected forms. Otherwise you can write to us by email.' ),
				'who'     => Liberonda_Privacy_Services::name( $captcha, $f->locale ) . ' (' . $captcha['provider'] . ').',
			);
		}

		$b[] = array(
			'id'      => 'contact',
			'title'   => $f->t( 'Richieste e messaggi', 'Enquiries and messages' ),
			'purpose' => $f->t( 'Se ci scrivi da un modulo del sito o via email, usiamo i dati solo per risponderti e per gestire la tua richiesta.', 'If you write to us through a form on this site or by email, we use the data only to reply and to handle your request.' ),
			'data'    => $f->t( 'nome, recapiti e tutto ciò che scrivi nel messaggio o negli altri campi del modulo.', 'name, contact details and whatever you write in the message or in the other fields of the form.' ),
			'basis'   => $f->t( 'misure richieste da te prima di un contratto (art. 6, par. 1, lett. b {gdpr}); per i messaggi di altro tipo, il nostro legittimo interesse a rispondere a chi ci scrive (lett. f).', 'steps you asked for before entering into a contract (Article 6(1)(b) {gdpr}); for other messages, our legitimate interest in replying to people who write to us (point (f)).' ),
			'keep'    => $f->t( '{n} dall’ultimo contatto. Se la richiesta porta a un contratto, valgono i tempi previsti per i contratti.', '{n} from the last contact. If the request leads to a contract, the period for contracts applies.', array( 'n' => $f->period( $f->months( 'contact' ) ) ) ),
			'must'    => $f->t( 'I campi obbligatori servono a risponderti; senza di essi non possiamo gestire la richiesta. Gli altri sono facoltativi.', 'Required fields are needed to reply; without them we cannot handle the request. The others are optional.' ),
		);

		if ( $f->s['shop'] ) {
			$years = $f->period( $f->months( 'orders' ) );
			$b[]   = array(
				'id'      => 'orders',
				'title'   => $f->t( 'Ordini e fatturazione', 'Orders and invoicing' ),
				'purpose' => $f->t( 'Se acquisti, trattiamo i dati per concludere e gestire l’ordine: pagamento, ' . ( $f->sells( 'physical' ) ? 'spedizione, ' : '' ) . 'assistenza, fatture e contabilità.', 'If you buy something, we process the data to conclude and manage the order: payment, ' . ( $f->sells( 'physical' ) ? 'delivery, ' : '' ) . 'support, invoices and accounts.' ),
				'data'    => $f->t( 'nome, indirizzo, email, telefono, dati di fatturazione, prodotti acquistati, importi ed esito del pagamento.', 'name, address, email, phone, billing details, items bought, amounts and payment outcome.' ),
				'basis'   => $contract . '.' . $and_then . $law . '.',
				'keep'    => $f->t( '{n} dalla fine dell’anno in cui è stato fatto l’ordine, per gli obblighi contabili e fiscali e per far valere o difendere un diritto.', '{n} from the end of the year of the order, to meet accounting and tax obligations and to establish or defend legal claims.', array( 'n' => $years ) ),
				'must'    => $f->t( 'Sì per i campi obbligatori del checkout: senza di essi non possiamo concludere il contratto o emettere i documenti fiscali.', 'Yes for the required checkout fields: without them we cannot conclude the contract or issue tax documents.' ),
				'who'     => self::order_recipients( $f ),
			);
			if ( $f->to_consumers() ) {
				$b[] = array(
					'id'      => 'withdrawal',
					'title'   => $f->t( 'Recesso, resi e garanzia', 'Withdrawal, returns and guarantee' ),
					'purpose' => $f->t( 'Se eserciti il recesso, restituisci un prodotto o chiedi l’intervento della garanzia, usiamo i dati per riceverne la dichiarazione, confermartela, rimborsarti e documentare la pratica.', 'If you withdraw from a purchase, return a product or use your legal guarantee, we use the data to receive your statement, acknowledge it, refund you and document the case.' ),
					'data'    => $f->t( 'nome, email, numero d’ordine, prodotti, contenuto della richiesta con data e ora; un IBAN solo se non è possibile rimborsarti sullo stesso mezzo di pagamento.', 'name, email, order number, items, content of the request with date and time; a bank account only if we cannot refund you through the original payment method.' ),
					'basis'   => $law . $f->t( ': le norme a tutela dei consumatori.', ': consumer protection law.' ),
					'keep'    => $f->t( 'come per gli ordini, {n}.', 'as for orders, {n}.', array( 'n' => $years ) ),
					'must'    => $f->t( 'Bastano i dati che identificano te e il contratto. Non ti chiediamo il motivo del recesso.', 'Only the data identifying you and the contract is needed. We do not ask why you are withdrawing.' ),
				);
			}
			if ( $f->s['reviews'] ) {
				$b[] = array(
					'id'      => 'reviews',
					'title'   => $f->t( 'Recensioni dei prodotti', 'Product reviews' ),
					'purpose' => $f->t( 'Se scrivi una recensione la pubblichiamo nella pagina del prodotto.', 'If you write a review we publish it on the product page.' ),
					'data'    => $f->t( 'nome visualizzato, voto, testo, email (non pubblicata), indirizzo IP e, se il controllo è attivo, il collegamento con il tuo acquisto.', 'display name, rating, text, email (not published), IP address and, where the check is enabled, the link to your purchase.' ) . $picture,
					'basis'   => $interest( 'a mostrare opinioni autentiche sui prodotti', 'showing genuine opinions about our products' ) . '.',
					'keep'    => $f->t( 'finché la recensione è pubblicata. Puoi chiederne la rimozione in ogni momento.', 'for as long as the review is published. You can ask us to remove it at any time.' ),
					'must'    => $f->t( 'No, scrivere una recensione è facoltativo.', 'No, writing a review is optional.' ),
				);
			}
		}

		if ( $f->s['accounts'] ) {
			$b[] = array(
				'id'      => 'account',
				'title'   => $f->t( 'Account personale', 'Personal account' ),
				'purpose' => $f->t( 'Se ti registri, usiamo i dati per creare il tuo account e farti accedere all’area riservata.', 'If you register, we use the data to create your account and give you access to your personal area.' ),
				'data'    => $f->t( 'nome utente, email, password (conservata in forma cifrata e non leggibile da noi) e le altre informazioni che inserisci nel profilo.', 'username, email, password (stored in a scrambled form that we cannot read) and any other information you add to your profile.' ),
				'basis'   => $contract . '.',
				'keep'    => $f->t( 'fino alla cancellazione dell’account, che puoi chiedere in ogni momento.', 'until the account is deleted, which you can request at any time.' )
					. ( $f->months( 'account' ) ? $f->t( ' Gli account inutilizzati vengono eliminati dopo {n}.', ' Unused accounts are deleted after {n}.', array( 'n' => $f->period( $f->months( 'account' ) ) ) ) : '' )
					. ( $f->s['shop'] ? $f->t( ' I dati degli ordini seguono i tempi indicati sopra.', ' Order data follows the period stated for orders.' ) : '' ),
				'must'    => $f->s['shop'] && $f->s['guest'] ? $f->t( 'No: puoi acquistare anche senza registrarti.', 'No: you can also buy without registering.' ) : $f->t( 'Solo se vuoi un account.', 'Only if you want an account.' ),
			);
		}

		if ( $f->s['comments'] ) {
			$b[] = array(
				'id'      => 'comments',
				'title'   => $f->t( 'Commenti', 'Comments' ),
				'purpose' => $f->t( 'Se lasci un commento lo pubblichiamo sotto l’articolo e lo controlliamo per evitare spam e abusi.', 'If you leave a comment we publish it under the article and check it to prevent spam and abuse.' ),
				'data'    => $f->t( 'nome, email (non pubblicata), eventuale sito web, testo, indirizzo IP e tipo di browser.', 'name, email (not published), website if given, text, IP address and browser type.' ) . $picture,
				'basis'   => $interest( 'a ospitare una discussione aperta e senza abusi', 'hosting an open discussion free from abuse' ) . '.',
				'keep'    => $f->t( 'finché il commento è pubblicato. Puoi chiederne la rimozione in ogni momento.', 'for as long as the comment is published. You can ask us to remove it at any time.' ),
				'must'    => $f->t( 'Nome ed email servono per commentare; il resto è facoltativo.', 'Name and email are needed to comment; the rest is optional.' ),
			);
		}

		if ( $f->newsletter() ) {
			$b[] = self::newsletter( $f, $consent, $free, $it );
		}

		if ( $f->soft_optin() ) {
			$b[] = array(
				'id'      => 'soft_optin',
				'title'   => $f->t( 'Email su prodotti simili a quelli acquistati', 'Emails about products similar to those you bought' ),
				'purpose' => $f->t( 'Se hai acquistato da noi, possiamo usare l’email che ci hai dato per l’ordine per proporti nostri prodotti o servizi simili. Puoi rifiutare già al momento dell’acquisto e poi in ogni messaggio, gratis e con un clic.', 'If you have bought from us, we may use the email you gave for the order to offer you similar products or services of ours. You can refuse when you buy and then in every message, free of charge and with one click.' ),
				'data'    => $f->t( 'email e acquisti fatti.', 'email and past purchases.' ),
				'basis'   => $interest( 'a informare i nostri clienti', 'keeping our customers informed' ) . ( $it ? $f->t( ' e art. 130, comma 4, del Codice privacy (D.Lgs. 196/2003).', ' and Article 130(4) of the Italian Privacy Code (Legislative Decree 196/2003).' ) : ( 'UK' === $f->regime ? $f->t( ' e regola 22(3) del regolamento britannico PECR.', ' and regulation 22(3) of the Privacy and Electronic Communications Regulations (PECR).' ) : $f->t( ' e norme nazionali che attuano l’art. 13, par. 2, della direttiva 2002/58/CE.', ' and national rules implementing Article 13(2) of Directive 2002/58/EC.' ) ) ),
				'keep'    => $f->t( 'finché non ti opponi.', 'until you object.' ),
				'must'    => $f->t( 'No. Puoi opporti in ogni momento senza alcun effetto sugli ordini.', 'No. You can object at any time, with no effect on your orders.' ),
			);
		}

		if ( $f->p['profiling'] || $f->items( 'profiling' ) ) {
			$b[] = array(
				'id'      => 'profiling',
				'title'   => $f->t( 'Offerte personalizzate', 'Personalised offers' ),
				'purpose' => $f->t( 'Con il tuo consenso separato analizziamo i tuoi acquisti e il tuo uso del sito per proporti contenuti e offerte più vicini ai tuoi interessi.', 'With your separate consent we analyse your purchases and your use of the site to offer you content and offers closer to your interests.' ),
				'data'    => $f->t( 'acquisti, pagine e prodotti visti, interazioni con le nostre email.', 'purchases, pages and products viewed, interactions with our emails.' ),
				'basis'   => $consent . '.',
				'keep'    => $f->t( 'fino alla revoca del consenso, e comunque i dati di dettaglio usati per l’analisi non oltre {n}.', 'until you withdraw consent, and in any case detailed data used for the analysis no longer than {n}.', array( 'n' => $f->period( 12 ) ) ),
				'must'    => $free,
			);
		}

		if ( $f->items( 'third_party', 'consent' ) ) {
			$partners = $f->join( $f->p['marketing_partners'] );
			$b[]      = array(
				'id'      => 'third_party',
				'title'   => $f->t( 'Comunicazione a terzi per il loro marketing', 'Sharing with third parties for their marketing' ),
				'purpose' => $f->t( 'Solo se dai un consenso specifico, comunichiamo i tuoi recapiti ad altre aziende che li useranno per le proprie comunicazioni promozionali, come titolari autonomi.', 'Only if you give specific consent, we share your contact details with other businesses, which will use them for their own promotional messages as independent controllers.' ),
				'data'    => $f->t( 'nome e recapiti.', 'name and contact details.' ),
				'basis'   => $consent . $f->t( ', distinto da quello per le nostre comunicazioni.', ', separate from the one for our own messages.' ),
				'keep'    => $f->t( 'fino alla revoca del consenso. Per i dati già comunicati puoi rivolgerti anche a chi li ha ricevuti.', 'until you withdraw consent. For data already shared you can also contact those who received it.' ),
				'must'    => $free,
				'who'     => $partners ? Liberonda_Privacy_Facts::stop( $partners ) : '',
			);
		}

		if ( $f->p['special_data'] || $f->items( 'special' ) ) {
			$b[] = array(
				'id'      => 'special',
				'title'   => $f->t( 'Dati particolari', 'Special categories of data' ),
				'purpose' => $f->t( 'Alcune richieste possono riguardare informazioni delicate, per esempio sulla salute. Le trattiamo solo per dare seguito alla tua richiesta e solo se ce le fornisci tu.', 'Some requests may involve sensitive information, for example about health. We process it only to act on your request and only if you provide it.' ),
				'data'    => $f->t( 'le informazioni sulla salute o di altro tipo particolare che scegli di indicare.', 'the health information or other special information you choose to give.' ),
				'basis'   => $f->t( 'il tuo consenso esplicito (art. 9, par. 2, lett. a {gdpr}).', 'your explicit consent (Article 9(2)(a) {gdpr}).' ),
				'keep'    => $f->t( 'per il tempo necessario a gestire la richiesta, e comunque non oltre {n}.', 'for as long as needed to handle the request, and no longer than {n}.', array( 'n' => $f->period( $f->months( 'contact' ) ) ) ),
				'must'    => $f->t( 'No. Se però la richiesta riguarda proprio quelle informazioni, senza consenso non possiamo gestirla.', 'No. If the request is about that very information, however, we cannot handle it without your consent.' ),
			);
		}

		$b = array_merge( $b, self::declared( $f, $contract, $interest ), self::tools( $f, $consent, $free ) );

		if ( $f->p['ai_features'] ) {
			$b[] = array(
				'id'      => 'ai',
				'title'   => $f->t( 'Assistente automatico', 'Automated assistant' ),
				'purpose' => $f->t( 'Sul sito può risponderti un sistema di intelligenza artificiale. Te lo segnaliamo quando inizi a usarlo. Non inserire dati che non servono alla tua domanda.', 'An artificial intelligence system may answer you on this site. We tell you when you start using it. Please do not enter data that your question does not need.' ),
				'data'    => $f->t( 'il testo della conversazione e i dati tecnici necessari a farla funzionare.', 'the text of the conversation and the technical data needed to run it.' ),
				'basis'   => $interest( 'a offrire assistenza rapida a chi la chiede', 'offering quick support to people who ask for it' ) . '.',
				'keep'    => $f->t( 'non oltre {n}.', 'no longer than {n}.', array( 'n' => $f->period( $f->months( 'contact' ) ) ) ),
				'must'    => $f->t( 'No. Puoi sempre scriverci direttamente.', 'No. You can always write to us directly.' ),
			);
		}

		$b[] = self::proof( $f, $law, $interest );
		$b[] = array(
			'id'      => 'requests',
			'title'   => $f->t( 'Richieste sui tuoi diritti e tutela legale', 'Requests about your rights and legal protection' ),
			'purpose' => $f->t( 'Usiamo i dati necessari per rispondere quando eserciti i tuoi diritti e, se occorre, per far valere o difendere un diritto in sede giudiziaria o stragiudiziale.', 'We use the data needed to respond when you exercise your rights and, where necessary, to establish or defend legal claims, in or out of court.' ),
			'data'    => $f->t( 'recapiti, contenuto della richiesta e risposta; per una controversia, solo i dati pertinenti.', 'contact details, content of the request and our reply; for a dispute, only the relevant data.' ),
			'basis'   => $law . $f->t( ' e, per le controversie, il nostro legittimo interesse a tutelarci (lett. f).', ' and, for disputes, our legitimate interest in protecting ourselves (point (f)).' ),
			'keep'    => $f->t( '{n} dalla chiusura della richiesta; per una controversia, fino alla sua conclusione.', '{n} from the closing of the request; for a dispute, until it is concluded.', array( 'n' => $f->period( $f->months( 'requests' ) ) ) ),
		);
		return $b;
	}

	private static function newsletter( Liberonda_Privacy_Facts $f, $consent, $free, $it ) {
		$law = $it ? $f->t( ' e art. 130, commi 1 e 2, del Codice privacy (D.Lgs. 196/2003)', ' and Article 130(1)-(2) of the Italian Privacy Code (Legislative Decree 196/2003)' ) : '';
		$how = '';
		if ( 'individual' === $f->p['newsletter_tracking'] ) {
			$how = $f->t( ' Le email contengono strumenti che rilevano se e quando le apri e su quali link fai clic, per capire quali contenuti interessano.', ' The emails contain tools that detect whether and when you open them and which links you click, to understand which content is of interest.' )
				. ( 'yes' === $f->p['tracking_refusal'] ? $f->t( ' Puoi disattivare solo questo rilevamento e continuare a ricevere le email.', ' You can switch off this detection alone and keep receiving the emails.' ) : $f->t( ' Se non vuoi questo rilevamento puoi scriverci o annullare l’iscrizione.', ' If you do not want this detection you can write to us or unsubscribe.' ) );
		} elseif ( 'aggregate' === $f->p['newsletter_tracking'] ) {
			$how = $f->t( ' Misuriamo solo quante aperture riceve ogni invio, in forma anonima e complessiva, senza sapere chi ha aperto il messaggio.', ' We only measure how many times each mailing is opened, anonymously and as a total, without knowing who opened it.' );
		} elseif ( 'none' === $f->p['newsletter_tracking'] ) {
			$how = $f->t( ' Non rileviamo se apri le email.', ' We do not detect whether you open the emails.' );
		}
		return array(
			'id'      => 'newsletter',
			'title'   => $f->t( 'Newsletter e comunicazioni commerciali', 'Newsletter and marketing messages' ),
			'purpose' => $f->t( 'Se lo chiedi, ti inviamo via email novità e offerte. Ogni messaggio contiene un link per smettere di riceverlo.', 'If you ask for it, we send you news and offers by email. Every message has a link to stop receiving them.' ) . $how,
			'data'    => $f->t( 'email, nome se indicato, data e modalità dell’iscrizione' . ( 'individual' === $f->p['newsletter_tracking'] ? ', aperture e clic' : '' ) . '.', 'email, name if given, date and method of subscription' . ( 'individual' === $f->p['newsletter_tracking'] ? ', opens and clicks' : '' ) . '.' ),
			'basis'   => $consent . $law . '.',
			'keep'    => $f->t( 'fino alla revoca del consenso. Dopo la revoca conserviamo solo la prova del consenso e della revoca.', 'until you withdraw consent. After that we only keep proof of the consent and of its withdrawal.' ),
			'must'    => $free,
			'who'     => $f->mailers() ? $f->t( 'il servizio con cui gestiamo gli invii: {list}.', 'the service we use to manage mailings: {list}.', array( 'list' => html_entity_decode( $f->join( $f->mailers() ), ENT_QUOTES, 'UTF-8' ) ) ) : '',
		);
	}

	private static function order_recipients( Liberonda_Privacy_Facts $f ) {
		$online = array_diff_key( $f->s['gateways'], array_flip( array( 'bacs', 'cheque', 'cod' ) ) );
		$html   = '';
		if ( $online ) {
			$html .= $f->h( 'i fornitori dei pagamenti che scegli al checkout ({list}): i dati della carta li ricevono loro, noi conosciamo solo l’esito;', 'the payment providers you choose at checkout ({list}): they receive the card details, we only learn the outcome;', array( 'list' => $f->join( $online ) ) ) . ' ';
		}
		if ( $f->sells( 'physical' ) ) {
			$html .= $f->t( 'i corrieri;', 'couriers;' ) . ' ';
		}
		return $html . $f->t( 'le banche; chi ci assiste per la contabilità; l’amministrazione fiscale.', 'banks; our accountants; the tax authorities.' );
	}

	/** Activities that only the owner knows about, ticked in the setup. */
	private static function declared( Liberonda_Privacy_Facts $f, $contract, $interest ) {
		$b    = array();
		$have = array_flip( $f->p['activities'] );
		if ( isset( $have['jobs'] ) ) {
			$b[] = array(
				'id'      => 'jobs',
				'title'   => $f->t( 'Candidature', 'Job applications' ),
				'purpose' => $f->t( 'Se ci invii un curriculum lo usiamo per valutare la tua candidatura. Ti chiediamo di non inserire dati su salute, opinioni o altri aspetti delicati, se non è indispensabile.', 'If you send us a CV we use it to assess your application. Please do not include data about health, opinions or other sensitive matters unless it is essential.' ),
				'data'    => $f->t( 'recapiti, formazione, esperienze e quanto riporti nel curriculum.', 'contact details, education, experience and whatever your CV contains.' ),
				'basis'   => $contract . '.',
				'keep'    => $f->t( '{n} dal ricevimento.', '{n} from receipt.', array( 'n' => $f->period( $f->months( 'jobs' ) ) ) ),
				'must'    => $f->t( 'Servono i recapiti e le informazioni utili alla valutazione.', 'Contact details and information relevant to the assessment are needed.' ),
			);
		}
		if ( isset( $have['bookings'] ) ) {
			$b[] = array(
				'id'      => 'bookings',
				'title'   => $f->t( 'Prenotazioni e appuntamenti', 'Bookings and appointments' ),
				'purpose' => $f->t( 'Se prenoti, usiamo i dati per confermare, ricordarti e gestire la prenotazione.', 'If you book, we use the data to confirm, remind you of and manage the booking.' ),
				'data'    => $f->t( 'nome, recapiti, data, servizio richiesto ed eventuali note.', 'name, contact details, date, service requested and any notes.' ),
				'basis'   => $contract . '.',
				'keep'    => $f->t( '{n} dalla data della prenotazione, salvo i documenti fiscali.', '{n} from the booking date, except for tax documents.', array( 'n' => $f->period( $f->months( 'bookings' ) ) ) ),
				'must'    => $f->t( 'Sì per i campi obbligatori: senza di essi non possiamo registrare la prenotazione.', 'Yes for the required fields: without them we cannot record the booking.' ),
			);
		}
		if ( isset( $have['donations'] ) || isset( $have['membership'] ) ) {
			$b[] = array(
				'id'      => 'support',
				'title'   => $f->t( 'Iscrizioni e donazioni', 'Memberships and donations' ),
				'purpose' => $f->t( 'Se ti iscrivi o fai una donazione, usiamo i dati per gestire il rapporto, le ricevute e gli adempimenti amministrativi.', 'If you become a member or donate, we use the data to manage the relationship, receipts and administrative duties.' ),
				'data'    => $f->t( 'dati anagrafici, recapiti, importi e date dei versamenti.', 'personal details, contact details, amounts and dates of payments.' ),
				'basis'   => $contract . '.',
				'keep'    => $f->t( 'per la durata del rapporto e poi per {n}, per gli obblighi contabili.', 'for the duration of the relationship and then for {n}, to meet accounting obligations.', array( 'n' => $f->period( $f->months( 'orders' ) ) ) ),
				'must'    => $f->t( 'Sì per i campi obbligatori: senza di essi non possiamo gestire l’iscrizione o la donazione.', 'Yes for the required fields: without them we cannot manage the membership or donation.' ),
			);
		}
		if ( isset( $have['phone'] ) ) {
			$b[] = array(
				'id'      => 'phone',
				'title'   => $f->t( 'Contatti per telefono e messaggistica', 'Contact by phone and messaging apps' ),
				'purpose' => $f->t( 'Se ci chiami o ci scrivi con un’app di messaggistica, usiamo i dati per risponderti. L’app tratta i tuoi dati anche per conto proprio, secondo la sua informativa.', 'If you call us or write to us through a messaging app, we use the data to reply. The app also processes your data on its own account, under its own policy.' ),
				'data'    => $f->t( 'numero di telefono, nome visualizzato e contenuto dei messaggi.', 'phone number, display name and content of the messages.' ),
				'basis'   => $interest( 'a rispondere a chi ci contatta', 'replying to people who contact us' ) . '.',
				'keep'    => $f->t( '{n} dall’ultimo contatto.', '{n} from the last contact.', array( 'n' => $f->period( $f->months( 'contact' ) ) ) ),
				'must'    => $f->t( 'No: puoi contattarci anche via email.', 'No: you can also contact us by email.' ),
			);
		}
		return $b;
	}

	/** Statistics, advertising and embedded content, from the services in use. */
	private static function tools( Liberonda_Privacy_Facts $f, $consent, $free ) {
		$b     = array();
		$names = function ( $services ) use ( $f ) {
			return $f->join( array_map( function ( $s ) use ( $f ) {
				$name = Liberonda_Privacy_Services::name( $s, $f->locale );
				return $name . ( ! empty( $s['provider'] ) && $s['provider'] !== $name ? ' (' . $s['provider'] . ')' : '' );
			}, $services ) ) . '.';
		};
		$keep  = $f->t( 'per la durata indicata nella [cookie policy](cookie) per ogni strumento, o fino alla revoca del consenso.', 'for the duration stated for each tool in the [cookie policy](cookie), or until you withdraw consent.' );
		$rows  = array(
			'analytics'  => array(
				$f->t( 'Statistiche', 'Statistics' ),
				$f->t( 'Con il tuo consenso misuriamo come viene usato il sito, per capire che cosa funziona e migliorarlo.', 'With your consent we measure how the site is used, to understand what works and improve it.' ),
				$f->t( 'pagine viste, durata delle visite, tipo di dispositivo, area geografica approssimativa, identificativi online.', 'pages viewed, length of visits, device type, approximate location, online identifiers.' ),
			),
			'marketing'  => array(
				$f->t( 'Pubblicità e misurazione delle campagne', 'Advertising and campaign measurement' ),
				$f->t( 'Con il tuo consenso noi e i nostri partner usiamo strumenti che riconoscono il tuo browser per mostrarti annunci in linea con i tuoi interessi e misurarne i risultati.', 'With your consent we and our partners use tools that recognise your browser to show you ads that match your interests and to measure their results.' ),
				$f->t( 'pagine e prodotti visti, azioni sul sito, identificativi online e pubblicitari, indirizzo IP.', 'pages and products viewed, actions on the site, online and advertising identifiers, IP address.' ),
			),
			'functional' => array(
				$f->t( 'Contenuti e funzioni di altri fornitori', 'Content and features from other providers' ),
				$f->t( 'Con il tuo consenso carichiamo contenuti ospitati altrove, come video, mappe o chat. Quando si caricano, il fornitore riceve i dati tecnici del tuo browser.', 'With your consent we load content hosted elsewhere, such as videos, maps or chat. When it loads, the provider receives technical data from your browser.' ),
				$f->t( 'indirizzo IP, tipo di browser, pagina visitata e uso del contenuto.', 'IP address, browser type, page visited and use of the content.' ),
			),
		);
		foreach ( $rows as $category => $r ) {
			$services = $f->services( $category );
			if ( 'functional' === $category && Liberonda_Privacy_Captcha::in_use() ) {
				unset( $services[ Liberonda_Privacy_Captcha::in_use()['slug'] ] ); // It has a paragraph of its own.
			}
			if ( $services ) {
				$b[] = array( 'id' => $category, 'title' => $r[0], 'purpose' => $r[1], 'data' => $r[2], 'basis' => $consent . $f->t( ', che dai o rifiuti dal pannello delle preferenze.', ', which you give or refuse in the preferences panel.' ), 'keep' => $keep, 'must' => $free, 'who' => $names( $services ) );
			}
		}
		return $b;
	}

	/** What this plugin itself stores. Also used for the WordPress policy guide. */
	public static function proof( Liberonda_Privacy_Facts $f, $law, $interest ) {
		$g    = Liberonda_Privacy_Settings::get( 'general' );
		$keep = array();
		if ( $g['log_enabled'] ) {
			$keep[] = $f->t( 'scelte sui cookie: ', 'cookie choices: ' ) . ( $g['log_retention_days'] ? $f->period_days( (int) $g['log_retention_days'] ) : $f->t( 'finché servono a dimostrare il consenso', 'as long as needed to prove consent' ) );
		}
		$keep[] = $f->t( 'consensi e accettazioni nei moduli e negli ordini: ', 'consents and acceptances in forms and orders: ' ) . ( $g['records_retention_days'] ? $f->period_days( (int) $g['records_retention_days'] ) : $f->t( 'finché servono a dimostrare il consenso', 'as long as needed to prove consent' ) );
		return array(
			'id'      => 'proof',
			'title'   => $f->t( 'Prova delle tue scelte', 'Proof of your choices' ),
			'purpose' => $f->t( 'Dobbiamo poter dimostrare i consensi che ci dai. Registriamo le tue scelte, anche i rifiuti e i testi mostrati, per rispettarle e per poterle documentare.', 'We must be able to prove the consents you give us. We record your choices, including refusals and the texts shown, in order to respect them and be able to document them.' ),
			'data'    => $f->t( 'scelta, data e ora, testo mostrato, pagina, indirizzo IP abbreviato, tipo di browser, un codice casuale e, per i moduli, un’impronta della tua email da cui non si può leggere l’indirizzo.', 'choice, date and time, text shown, page, shortened IP address, browser type, a random code and, for forms, a fingerprint of your email from which the address cannot be read.' ) . ' ' . $f->t( 'Per le scelte sui cookie annotiamo anche come hai risposto, il segnale privacy del browser e il Paese, o lo Stato, ricavato dall’indirizzo.', 'For cookie choices we also note how you answered, the privacy signal of the browser and the country or state worked out from the address.' ),
			'basis'   => $f->t( 'obbligo di legge per la prova dei consensi (art. 6, par. 1, lett. c, e art. 7, par. 1, {gdpr}); per il resto, ', 'legal obligation for the proof of consent (Article 6(1)(c) and Article 7(1) {gdpr}); for the rest, ' ) . $interest( 'a documentare il rispetto delle norme e a poterlo dimostrare', 'documenting compliance and being able to demonstrate it' ) . '.',
			'keep'    => implode( '; ', $keep ) . '.',
			'must'    => $f->t( 'La registrazione è automatica quando fai una scelta.', 'It is recorded automatically when you make a choice.' ),
		);
	}

	/* ------------------------------------------------------ Other sections */

	private static function cookies( Liberonda_Privacy_Facts $f ) {
		$optional = $f->services( array( 'functional', 'analytics', 'marketing' ) );
		return $f->p(
			'Il sito usa cookie e strumenti simili. Quelli tecnici sono necessari al funzionamento e non richiedono consenso.' . ( $optional ? ' Gli altri si attivano solo se lo permetti, e puoi cambiare idea quando vuoi.' : ' Non usiamo altri tipi di cookie.' ) . ' L’elenco completo, con durata e fornitori, è nella [cookie policy](cookie).',
			'This site uses cookies and similar tools. Technical ones are necessary for it to work and do not require consent.' . ( $optional ? ' The others are only activated if you allow them, and you can change your mind at any time.' : ' We do not use any other kind of cookie.' ) . ' The full list, with durations and providers, is in the [cookie policy](cookie).'
		);
	}

	private static function sources( Liberonda_Privacy_Facts $f ) {
		if ( ! in_array( 'external', $f->p['activities'], true ) ) {
			return '';
		}
		return $f->p(
			'A volte riceviamo nome, recapiti e dati dell’ordine o della richiesta da altri: marketplace, partner commerciali o persone che ci segnalano il tuo contatto. Li usiamo solo per gli scopi descritti sopra. Se non ne sei già al corrente, ti informiamo della provenienza al primo contatto e comunque entro un mese. Puoi chiederci in ogni momento da chi abbiamo avuto i tuoi dati.',
			'Sometimes we receive your name, contact details and order or enquiry data from others: marketplaces, business partners or people who refer you to us. We use it only for the purposes described above. If you do not already know, we tell you where it came from when we first contact you and within one month at the latest. You can ask us at any time who gave us your data.'
		);
	}

	private static function recipients( Liberonda_Privacy_Facts $f ) {
		$host  = $f->p['hosting_name'] ? $f->t( 'chi ospita il sito: {name}', 'the company hosting this site: {name}', array( 'name' => $f->p['hosting_name'] ) ) : $f->t( 'chi ospita il sito e ne cura la manutenzione tecnica', 'the companies that host this site and maintain it technically' );
		$items = array( $host . ';' );
		if ( $f->p['hosting_name'] ) {
			$items[] = $f->t( 'chi cura la manutenzione tecnica del sito e della posta elettronica;', 'those who maintain the site and our email technically;' );
		}
		if ( $f->s['shop'] ) {
			$items[] = $f->t( 'fornitori di pagamento, banche' . ( $f->sells( 'physical' ) ? ', corrieri' : '' ) . ' e consulenti contabili, per gli ordini;', 'payment providers, banks' . ( $f->sells( 'physical' ) ? ', couriers' : '' ) . ' and accountants, for orders;' );
		}
		$tools = array_filter( $f->s['services'], function ( $s ) {
			return ! empty( $s['provider'] ) && ( empty( $s['first_party'] ) );
		} );
		if ( $f->gravatar() ) {
			$items[] = $f->t( 'Gravatar (Automattic), per le immagini del profilo accanto ai commenti e alle recensioni;', 'Gravatar (Automattic), for the profile pictures next to comments and reviews;' );
		}
		if ( $f->newsletter() && $f->mailers() ) {
			$items[] = $f->h( 'il servizio di invio delle email: {list};', 'the service that sends our emails: {list};', array( 'list' => $f->join( $f->mailers() ) ) );
		}
		if ( $tools ) {
			$items[] = $f->h( 'i fornitori degli strumenti attivi sul sito, nei limiti delle tue scelte: {list};', 'the providers of the tools active on this site, within the limits of your choices: {list};', array( 'list' => $f->join( wp_list_pluck( $tools, 'provider' ) ) ) );
		}
		$partners = $f->items( 'third_party', 'consent' ) ? $f->join( $f->p['marketing_partners'] ) : '';
		if ( $partners ) {
			$items[] = $f->h( 'le aziende a cui hai acconsentito di comunicare i tuoi recapiti per il loro marketing: {list};', 'the businesses you agreed we may share your contact details with for their marketing: {list};', array( 'list' => $partners ) );
		}
		foreach ( $f->p['recipients'] as $r ) {
			$items[] = esc_html( rtrim( $r, '.;' ) ) . ';';
		}
		$items[] = $f->t( 'autorità pubbliche, quando la legge lo impone.', 'public authorities, when the law requires it.' );
		return $f->p( 'Non rendiamo pubblici i tuoi dati, salvo ciò che scegli di pubblicare tu. Possono riceverli, solo per quanto serve:', 'We do not make your data public, except for what you choose to publish. The following may receive it, only as far as needed:' )
			. Liberonda_Privacy_Facts::ul( $items )
			. $f->p(
				'Chi tratta i dati per nostro conto lo fa sulla base di un contratto e delle nostre istruzioni, come responsabile del trattamento. Altri, come banche, corrieri e autorità, decidono da soli come trattarli e sono titolari autonomi. Con alcuni fornitori possiamo decidere insieme scopi e mezzi: in quel caso puoi chiederci il contenuto essenziale dell’accordo.',
				'Those who process data on our behalf do so under a contract and following our instructions, as processors. Others, such as banks, couriers and authorities, decide for themselves how to process it and are independent controllers. With some providers we may decide purposes and means together: in that case you can ask us for the essence of the arrangement.'
			);
	}

	/** Shared with the cookie policy. */
	public static function transfers( Liberonda_Privacy_Facts $f ) {
		$rows = $f->transfers();
		$uk   = 'UK' === $f->regime;
		if ( ! $rows && ! $f->p['hosting_country'] ) {
			return $f->p( 'Se un fornitore tratta i dati fuori ' . ( $uk ? 'dal Regno Unito' : 'dallo Spazio economico europeo' ) . ', lo consentiamo solo verso Paesi con una protezione riconosciuta come adeguata o con clausole contrattuali approvate dalle autorità.', 'If a provider processes data outside the ' . ( $uk ? 'United Kingdom' : 'European Economic Area' ) . ', we allow it only towards countries whose protection is recognised as adequate or under contractual clauses approved by the authorities.' );
		}
		if ( ! $rows ) {
			return $uk
				? $f->p( 'I dati sono conservati nel Regno Unito. Se in futuro un fornitore dovesse trattarli altrove, lo faremo solo con le garanzie previste dallo UK GDPR e aggiorneremo questa informativa.', 'Data is kept in the United Kingdom. If a provider ever needs to process it elsewhere, we will allow it only with the safeguards required by the UK GDPR and will update this policy.' )
				: $f->p( 'Conserviamo i dati nello Spazio economico europeo. Se in futuro un fornitore dovesse trattarli altrove, lo faremo solo con le garanzie previste dal capo V del GDPR e aggiorneremo questa informativa.', 'We keep data within the European Economic Area. If a provider ever needs to process it elsewhere, we will allow it only with the safeguards required by Chapter V of the GDPR and will update this policy.' );
		}
		$why = array(
			'adequacy' => $uk ? $f->t( 'Paese coperto dalle decisioni di adeguatezza del Regno Unito', 'country covered by UK adequacy regulations' ) : $f->t( 'Paese che la Commissione europea considera adeguato', 'country the European Commission considers adequate' ),
			'dpf'      => $uk ? $f->t( 'estensione britannica del Data Privacy Framework per i destinatari certificati; per gli altri, clausole contrattuali approvate', 'UK Extension to the Data Privacy Framework for certified recipients; for others, approved contractual clauses' ) : $f->t( 'decisione di adeguatezza (UE) 2023/1795, per i destinatari certificati al Data Privacy Framework; in mancanza, clausole contrattuali tipo (UE) 2021/914', 'adequacy decision (EU) 2023/1795, for recipients certified under the Data Privacy Framework; otherwise, standard contractual clauses (EU) 2021/914' ),
			'scc'      => $uk ? $f->t( 'accordo internazionale sul trasferimento dei dati (IDTA) o addendum britannico alle clausole contrattuali tipo', 'International Data Transfer Agreement (IDTA) or the UK Addendum to the standard contractual clauses' ) : $f->t( 'clausole contrattuali tipo (UE) 2021/914 e, dove serve, misure aggiuntive', 'standard contractual clauses (EU) 2021/914 and, where needed, additional measures' ),
		);
		// Canada and its commercial organisations: the decision covers only them.
		$partly = $uk ? $why['adequacy'] : $f->t( 'Paese che la Commissione europea considera adeguato per le organizzazioni commerciali', 'country the European Commission considers adequate for commercial organisations' );
		$by     = array();
		foreach ( $rows as $r ) {
			$by[ $r['country'] . '|' . $r['basis'] ][] = $r['provider'];
		}
		$items = array();
		foreach ( $by as $key => $names ) {
			list( $country, $basis ) = explode( '|', $key );
			$items[] = '<strong>' . esc_html( $f->country_name( $country ) ) . '</strong> – ' . $f->join( $names ) . ': ' . ( 'CA' === $country && 'adequacy' === $basis ? $partly : $why[ $basis ] ) . '.';
		}
		return ( $uk
			? $f->p( 'Alcuni fornitori possono trattare i dati fuori dal Regno Unito. Ecco dove e con quale garanzia:', 'Some providers may process data outside the United Kingdom. This is where, and with which safeguard:' )
			: $f->p( 'Alcuni fornitori possono trattare i dati fuori dallo Spazio economico europeo. Ecco dove e con quale garanzia:', 'Some providers may process data outside the European Economic Area. This is where, and with which safeguard:' )
		) . Liberonda_Privacy_Facts::ul( $items ) . '<p>' . $f->h( 'Puoi avere una copia delle garanzie, o sapere dove sono disponibili, {contact}.', 'You can obtain a copy of the safeguards, or find out where they are available, {contact}.', array( 'contact' => $f->write_to() ) ) . '</p>';
	}

	private static function automated( Liberonda_Privacy_Facts $f ) {
		if ( $f->p['automated'] ) {
			return $f->p(
				'Alcune decisioni sono prese con strumenti automatici, per esempio per bloccare pagamenti sospetti o per definire condizioni personalizzate. Si basano sui dati dell’ordine e sul comportamento sul sito, confrontati con regole che segnalano le situazioni anomale o attribuiscono una condizione, e possono portare al rifiuto dell’ordine o a un’offerta diversa. Se un prezzo è personalizzato con mezzi automatici lo indichiamo prima dell’acquisto. Puoi sempre chiedere che la decisione sia rivista da una persona, esprimere la tua opinione e contestarla.',
				'Some decisions are made by automated means, for example to block suspicious payments or to set personalised conditions. They rely on order data and behaviour on the site, compared with rules that flag anomalies or assign a condition, and may lead to an order being refused or to a different offer. If a price is personalised by automated means we say so before you buy. You can always ask for a person to review the decision, express your point of view and contest it.'
			);
		}
		$profiling = $f->p['profiling'] || $f->items( 'profiling' ) || $f->services( 'marketing' );
		return $f->p(
			'Non prendiamo decisioni basate unicamente su trattamenti automatizzati che producano effetti giuridici o incidano in modo simile su di te.' . ( $profiling ? ' La profilazione per offerte e annunci personalizzati avviene solo con il tuo consenso e serve soltanto a scegliere che cosa mostrarti.' : '' ),
			'We do not make decisions based solely on automated processing that have legal effects on you or affect you in a similarly significant way.' . ( $profiling ? ' Profiling for personalised offers and ads takes place only with your consent and only serves to choose what to show you.' : '' )
		);
	}

	private static function rights( Liberonda_Privacy_Facts $f ) {
		$url  = Liberonda_Privacy_Settings::page_url( 'requests' );
		$html = $f->p( 'In ogni momento e gratuitamente puoi chiederci:', 'At any time and free of charge you can ask us:' ) . Liberonda_Privacy_Facts::ul( array(
			$f->t( '<strong>accesso</strong>: sapere se trattiamo tuoi dati e averne una copia;', 'for <strong>access</strong>: to know whether we process your data and receive a copy;' ),
			$f->t( '<strong>rettifica</strong>: correggere o completare i dati sbagliati;', 'for <strong>rectification</strong>: to correct or complete inaccurate data;' ),
			$f->t( '<strong>cancellazione</strong>: eliminarli, salvo quelli che la legge ci obbliga a conservare, come le fatture;', 'for <strong>erasure</strong>: to delete it, except for data the law requires us to keep, such as invoices;' ),
			$f->t( '<strong>limitazione</strong>: sospenderne l’uso, per esempio mentre verifichiamo una contestazione;', 'for <strong>restriction</strong>: to pause its use, for example while we check a dispute;' ),
			'FR' === $f->country() || 'FR' === $f->reader ? $f->t( '<strong>istruzioni per dopo la morte</strong>: dirci che cosa fare dei tuoi dati, conservarli, cancellarli o comunicarli a qualcuno, dopo la tua morte;', 'to leave <strong>instructions for after your death</strong>: whether your data should be kept, deleted or passed on to someone;' ) : '',
			$f->t( '<strong>portabilità</strong>: ricevere in un formato leggibile da un computer i dati che ci hai dato, o trasmetterli ad altri;', 'for <strong>portability</strong>: to receive the data you gave us in a machine-readable format, or have it sent to someone else;' ),
			$f->t( '<strong>revoca del consenso</strong>: ritirare un consenso quando vuoi, con la stessa facilità con cui l’hai dato. La revoca non rende illecito quanto fatto prima.', 'to <strong>withdraw consent</strong>: at any time and as easily as you gave it. Withdrawal does not affect what was done lawfully before.' ),
		) );
		$ways = $url
			? $f->h( 'Puoi usare la [pagina delle richieste](requests) o contattarci {contact}.', 'You can use the [requests page](requests) or contact us {contact}.', array( 'contact' => $f->write_to() ) )
			: $f->h( 'Puoi esercitarli {contact}.', 'You can exercise these rights {contact}.', array( 'contact' => $f->write_to() ) );
		return $html . '<p>' . $ways . ' ' . $f->t(
			'Rispondiamo senza ritardo e comunque entro un mese. Se la richiesta è complessa possiamo impiegare fino a due mesi in più, ma ti avvisiamo entro il primo mese spiegandoti il motivo. Ti chiediamo altre informazioni per identificarti solo se abbiamo dubbi ragionevoli su chi sei.',
			'We reply without delay and within one month at the latest. If the request is complex we may take up to two more months, but we tell you within the first month and explain why. We ask for more information to identify you only if we have reasonable doubts about who you are.'
		) . '</p>';
	}

	private static function objection( Liberonda_Privacy_Facts $f ) {
		$marketing = $f->newsletter() || $f->soft_optin();
		return '<div class="lbp-doc__callout">' . $f->p(
			'<strong>Puoi opporti in ogni momento</strong>, per motivi legati alla tua situazione particolare, ai trattamenti basati sul nostro legittimo interesse. In quel caso smettiamo, salvo motivi legittimi e prevalenti o la necessità di difendere un diritto.',
			'<strong>You can object at any time</strong>, on grounds relating to your particular situation, to processing based on our legitimate interest. In that case we stop, unless there are compelling legitimate grounds or a legal claim to defend.'
		) . $f->p(
			'<strong>Se usiamo i dati per il marketing diretto</strong> puoi opporti senza dare spiegazioni, e smettiamo sempre.' . ( $marketing ? ' Basta il link presente in ogni email.' : '' ),
			'<strong>If we use your data for direct marketing</strong> you can object without giving any reason, and we always stop.' . ( $marketing ? ' The link in every email is enough.' : '' )
		) . '<p>' . $f->h( 'Puoi farlo {contact}.', 'You can do so {contact}.', array( 'contact' => $f->write_to() ) ) . '</p></div>';
	}

	private static function complaint( Liberonda_Privacy_Facts $f ) {
		$name = $f->authority();
		if ( ! $name ) {
			return $f->p(
				'Se ritieni che il trattamento dei tuoi dati violi la legge, puoi presentare reclamo all’autorità per la protezione dei dati del Paese in cui vivi o lavori o in cui è avvenuta la violazione, e puoi rivolgerti al giudice.',
				'If you believe that the processing of your data breaks the law, you can lodge a complaint with the data protection authority of the country where you live or work or where the breach took place, and you can go to court.'
			);
		}
		$text = 'UK' === $f->regime
			? $f->h( 'Se ritieni che il trattamento dei tuoi dati violi la legge, puoi presentare un reclamo a noi, con la [pagina delle richieste](requests) o ai nostri recapiti. Ne confermiamo la ricezione entro 30 giorni, lo esaminiamo senza ritardo e ti comunichiamo l’esito. Puoi rivolgerti anche a: {authority}, o al giudice.', 'If you think our use of your data breaks the law, you can complain to us, using the [requests page](requests) or our contact details. We acknowledge your complaint within 30 days, look into it without undue delay and tell you the outcome. You can also complain to: {authority}, or go to court.', array( 'authority' => $name ) )
			: $f->h( 'Se ritieni che il trattamento dei tuoi dati violi la legge, puoi presentare reclamo a: {authority} oppure all’autorità del Paese dell’Unione in cui vivi o lavori o in cui è avvenuta la violazione. Puoi anche rivolgerti al giudice.', 'If you believe that the processing of your data breaks the law, you can lodge a complaint with: {authority} or with the authority of the EU country where you live or work or where the breach took place. You can also go to court.', array( 'authority' => $name ) );
		return '<p>' . $text . '</p>';
	}

	private static function minors( Liberonda_Privacy_Facts $f ) {
		$age = (string) $f->digital_age();
		if ( 'only_adults' === $f->p['minors'] ) {
			return $f->p( 'Il sito è riservato a persone maggiorenni. Non raccogliamo consapevolmente dati di minori: se ce ne accorgiamo li cancelliamo.', 'This site is for adults only. We do not knowingly collect data about children: if we find any, we delete it.' );
		}
		if ( 'yes' === $f->p['minors'] ) {
			$who = 'FR' === ( $f->reader ? $f->reader : $f->country() )
				? $f->t( 'Quando chiediamo un consenso per usare i dati e hai meno di {age} anni, il consenso va dato insieme da te e da un genitore o da chi ne ha la responsabilità.', 'When we ask for consent to use data and you are under {age}, you and a parent or guardian must give consent together.', array( 'age' => $age ) )
				: $f->t( 'Quando chiediamo un consenso per usare i dati e hai meno di {age} anni, serve l’autorizzazione di un genitore o di chi ne ha la responsabilità.', 'When we ask for consent to use data and you are under {age}, a parent or guardian must authorise it.', array( 'age' => $age ) );
			return '<p>' . $f->t( 'Il sito si rivolge anche a ragazze e ragazzi.', 'This site is also intended for young people.' ) . ' ' . $who . ' '
				. $f->t( 'Possiamo verificarlo con mezzi ragionevoli. Senza consenso puoi comunque usare il resto del sito. I genitori possono scriverci per vedere o cancellare i dati dei figli.', 'We may check this by reasonable means. You can still use the rest of the site without giving consent. Parents can write to us to see or delete their children’s data.' ) . '</p>';
		}
		return $f->p( 'Il sito non è rivolto ai minori di {age} anni e non raccogliamo consapevolmente loro dati. Se pensi che un minore ci abbia fornito dati, scrivici e li cancelleremo.', 'This site is not intended for children under {age} and we do not knowingly collect their data. If you think a child has given us data, write to us and we will delete it.', array( 'age' => $age ) );
	}

	private static function security( Liberonda_Privacy_Facts $f ) {
		return $f->p(
			'Adottiamo misure tecniche e organizzative adeguate al rischio' . ( $f->s['https'] ? ', tra cui la connessione cifrata' : '' ) . '. Se una violazione dei dati comportasse un rischio elevato per i tuoi diritti, ti avviseremmo senza ritardo.',
			'We take technical and organisational measures suited to the risk' . ( $f->s['https'] ? ', including an encrypted connection' : '' ) . '. If a data breach put your rights at high risk, we would tell you without delay.'
		);
	}
}
