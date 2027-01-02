<?php
/**
 * Cookie policy, written from the services in use.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Liberonda_Privacy_Document_Cookie {

	public static function sections( Liberonda_Privacy_Facts $f ) {
		$optional = $f->services( array( 'functional', 'analytics', 'marketing' ) );
		$out      = array();
		$add      = function ( $id, $it, $en, $body, $required = '' ) use ( &$out, $f ) {
			if ( '' !== $body ) {
				$out[] = array( 'id' => $id, 'title' => $f->t( $it, $en ), 'body' => $body, 'required' => $required );
			}
		};
		$law      = 'IT' === $f->regime ? 'art. 122 D.Lgs. 196/2003' : ( 'UK' === $f->regime ? 'PECR, regulation 6' : 'art. 5(3) Directive 2002/58/EC' );
		$add( 'what', 'Che cosa sono i cookie', 'What cookies are', $f->p(
			'I cookie sono piccoli file di testo che un sito salva sul tuo dispositivo per riconoscerlo durante la visita o in quelle successive. Esistono strumenti che fanno cose simili, come la memoria locale del browser, i pixel e gli identificativi del dispositivo: qui, quando parliamo di cookie, intendiamo anche questi.',
			'Cookies are small text files that a site saves on your device to recognise it during your visit or on later ones. Other tools do similar things, such as the browser’s local storage, pixels and device identifiers: when we say cookies here, we mean these too.'
		) . '<p>' . $f->t( 'Il titolare del trattamento è {company}. Per sapere come trattiamo gli altri dati personali leggi l’[informativa privacy](privacy).', 'The controller is {company}. To find out how we process other personal data, read our [privacy policy](privacy).' ) . '</p>', $law );
		$add( 'choices', 'Le tue scelte', 'Your choices', self::choices( $f, $optional ), $law );
		$add( 'criteria', 'Come li classifichiamo', 'How we classify them', self::criteria( $f, $optional ), $law );
		$add( 'list', 'I cookie che usiamo', 'The cookies we use', self::listing( $f ), $law );
		$add( 'transfers', 'UK' === $f->regime ? 'Dati trattati fuori dal Regno Unito' : 'Dati trattati fuori dallo Spazio economico europeo', 'UK' === $f->regime ? 'Data processed outside the United Kingdom' : 'Data processed outside the European Economic Area', $f->transfers() ? Liberonda_Privacy_Document_Privacy::transfers( $f ) : '', 'art. 13(1)(f) GDPR' );
		$add( 'browser', 'Gestire i cookie dal browser', 'Managing cookies from your browser', $f->p(
			'Puoi anche bloccare o cancellare i cookie dalle impostazioni del browser, di solito nella sezione dedicata alla privacy. Se blocchi quelli tecnici, alcune parti del sito potrebbero non funzionare. Se cancelli i cookie, perdiamo anche il ricordo delle tue scelte e te le chiederemo di nuovo.',
			'You can also block or delete cookies in your browser settings, usually in the privacy section. If you block technical cookies, some parts of the site may not work. If you delete cookies, we also lose the record of your choices and will ask you again.'
		) );
		$authority = $f->authority();
		$add( 'rights', 'I tuoi diritti', 'Your rights', '<p>' . $f->h( 'Puoi chiederci accesso, rettifica, cancellazione, limitazione e portabilità dei dati raccolti con i cookie, opporti al loro uso e revocare il consenso, {contact}. I dettagli sono nell’[informativa privacy](privacy).', 'You can ask us for access, rectification, erasure, restriction and portability of data collected through cookies, object to its use and withdraw your consent, {contact}. Details are in the [privacy policy](privacy).', array( 'contact' => $f->write_to() ) ) . ( $authority ? ' ' . $f->h( 'Puoi anche presentare reclamo a: {authority}.', 'You can also lodge a complaint with: {authority}.', array( 'authority' => $authority ) ) : '' ) . '</p>', 'art. 13(2)(b)-(d) GDPR' );
		return $out;
	}

	private static function choices( Liberonda_Privacy_Facts $f, $optional ) {
		if ( ! $optional ) {
			return $f->p( 'Usiamo solo cookie tecnici, che non richiedono consenso. Se in futuro ne aggiungeremo altri, ti chiederemo prima il permesso.', 'We only use technical cookies, which do not require consent. If we add others in the future, we will ask for your permission first.' );
		}
		return $f->p(
			'Alla prima visita sono attivi solo i cookie tecnici. Gli altri partono soltanto se li accetti. Se chiudi l’avviso o rifiuti, il sito continua a funzionare senza di essi. Ricordiamo la tua scelta per {time}; te la chiediamo di nuovo prima solo se cambiano in modo significativo i cookie usati o chi li gestisce.',
			'On your first visit only technical cookies are active. The others start only if you accept them. If you close the notice or refuse, the site keeps working without them. We remember your choice for {time}; we ask again earlier only if the cookies used, or those who manage them, change significantly.',
			array( 'time' => self::remembered( $f ) )
		) . '<p>' . $f->t( 'Puoi cambiare idea in ogni momento, con la stessa facilità con cui hai scelto:', 'You can change your mind at any time, as easily as you made your choice:' ) . '</p>'
		. '<p><button type="button" class="lbp-open lbp-doc__button wp-element-button">' . $f->t( 'Rivedi le tue scelte sui cookie', 'Review your cookie choices' ) . '</button></p>';
	}

	/** How long a cookie choice is remembered. */
	private static function remembered( Liberonda_Privacy_Facts $f ) {
		$days = max( 1, (int) Liberonda_Privacy_Settings::get( 'general', 'consent_duration' ) );
		return $days >= 180 && $days <= 186 ? $f->period( 6 ) : $f->period_days( $days );
	}

	private static function criteria( Liberonda_Privacy_Facts $f, $optional ) {
		$law = 'IT' === $f->regime
			? $f->t( 'art. 122 del Codice privacy, D.Lgs. 196/2003', 'Article 122 of the Italian Privacy Code, Legislative Decree 196/2003' )
			: ( 'UK' === $f->regime ? $f->t( 'regola 6 del regolamento britannico PECR', 'regulation 6 of the Privacy and Electronic Communications Regulations' ) : $f->t( 'art. 5, par. 3, della direttiva 2002/58/CE', 'Article 5(3) of Directive 2002/58/EC' ) );
		$items = array( $f->h( '<strong>Tecnici</strong>: indispensabili per inviarti le pagine o per una funzione che hai chiesto, come il carrello, l’accesso o il ricordo di queste scelte. Non richiedono consenso ({law});', '<strong>Technical</strong>: indispensable to send you the pages or for a feature you asked for, such as the cart, logging in or remembering these choices. They do not require consent ({law});', array( 'law' => $law ) ) );
		$types = array(
			'functional' => $f->t( '<strong>Funzionalità</strong>: aggiungono contenuti o comodità non indispensabili, come video, mappe o chat. Solo con il consenso;', '<strong>Features</strong>: add content or conveniences that are not indispensable, such as videos, maps or chat. Only with consent;' ),
			'analytics'  => $f->t( '<strong>Statistiche</strong>: misurano le visite e il modo in cui il sito viene usato. Solo con il consenso;', '<strong>Statistics</strong>: measure visits and how the site is used. Only with consent;' ),
			'marketing'  => $f->t( '<strong>Marketing e profilazione</strong>: riconoscono il tuo browser, anche su siti diversi, per mostrarti annunci in linea con i tuoi interessi e misurarli. Solo con il consenso;', '<strong>Marketing and profiling</strong>: recognise your browser, also across different sites, to show you ads that match your interests and measure them. Only with consent;' ),
		);
		$used  = array_unique( wp_list_pluck( $optional, 'category' ) );
		$items = array_merge( $items, array_values( array_intersect_key( $types, array_flip( $used ) ) ) );
		return $f->p( 'Guardiamo a che cosa serve ogni cookie, non a chi lo imposta. In base allo scopo lo assegniamo a una categoria:', 'We look at what each cookie is for, not at who sets it. Based on its purpose we assign it to a category:' )
			. Liberonda_Privacy_Facts::sentence( $items )
			. ( $optional ? $f->p( 'Se uno strumento ha più scopi, lo mettiamo nella categoria che richiede più tutela. Il consenso è la base giuridica di tutti i cookie non tecnici.', 'If a tool has more than one purpose, we put it in the category requiring the most protection. Consent is the legal basis for all non-technical cookies.' ) : '' );
	}

	private static function listing( Liberonda_Privacy_Facts $f ) {
		$titles  = array(
			'necessary'  => $f->t( 'Tecnici', 'Technical' ),
			'functional' => $f->t( 'Funzionalità', 'Features' ),
			'analytics'  => $f->t( 'Statistiche', 'Statistics' ),
			'marketing'  => $f->t( 'Marketing e profilazione', 'Marketing and profiling' ),
		);
		$cookies = array();
		foreach ( $f->s['cookies'] as $c ) {
			if ( 0 === strpos( $c['name'], Liberonda_Privacy_Consent::COOKIE_NAME ) ) {
				$c['duration'] = self::remembered( $f );
			}
			// A cookie met during a scan may also be in the description of the service: that one says more.
			$cookies[ $c['service'] ] = ( isset( $cookies[ $c['service'] ] ) ? $cookies[ $c['service'] ] : array() ) + array( $c['type'] . ':' . $c['name'] => $c );
		}
		$html = '';
		foreach ( $titles as $category => $title ) {
			$services = $f->services( $category );
			$cards    = '';
			foreach ( $services as $slug => $s ) {
				$cards .= self::card( $f, $s, isset( $cookies[ $slug ] ) ? $cookies[ $slug ] : array() );
			}
			if ( $cards ) {
				$html .= '<h3>' . $title . '</h3>' . $cards;
			}
		}
		return $html;
	}

	private static function card( Liberonda_Privacy_Facts $f, $s, $cookies ) {
		$purpose = Liberonda_Privacy_Services::purpose( $s, $f->locale );
		$name    = $f->phrase( Liberonda_Privacy_Services::name( $s, $f->locale ), array(), true );
		$meta    = array();
		if ( ! empty( $s['first_party'] ) ) {
			$meta[] = $f->t( 'Impostati da questo sito', 'Set by this site' );
		} elseif ( ! empty( $s['provider'] ) ) {
			$where  = ! empty( $s['country'] ) ? ', ' . $f->country_name( $s['country'] ) : '';
			$meta[] = $f->h( 'Fornitore: {name}', 'Provider: {name}', array( 'name' => esc_html( $f->phrase( $s['provider'], array(), true ) . $where ) ) );
		}
		if ( ! empty( $s['privacy_url'] ) ) {
			$meta[] = '<a href="' . esc_url( $s['privacy_url'] ) . '" rel="noopener nofollow">' . $f->t( 'Informativa privacy del fornitore', 'Provider’s privacy policy' ) . '<span class="screen-reader-text"> (' . esc_html( $name ) . ')</span></a>';
		}
		$html = '<div class="lbp-doc__service"><h4>' . esc_html( $name ) . '</h4>'
			. ( $purpose ? '<p>' . esc_html( $f->phrase( $purpose, array(), true ) ) . '</p>' : '' )
			. ( $meta ? '<p class="lbp-doc__meta">' . implode( '. ', $meta ) . '.</p>' : '' );
		if ( ! $cookies ) {
			return $html . '<p class="lbp-doc__meta">' . $f->t( 'Non risultano cookie salvati direttamente da questo strumento; il fornitore riceve comunque l’indirizzo IP e i dati tecnici del browser.', 'We have not found cookies saved directly by this tool; the provider still receives the IP address and technical data from the browser.' ) . '</p></div>';
		}
		// One purpose for the whole service is already written above the table.
		$single = ! array_filter( $cookies, function ( $c ) use ( $purpose ) {
			return $c['purpose'] && $c['purpose'] !== $purpose;
		} );
		$rows   = '';
		foreach ( $cookies as $c ) {
			$rows .= '<tr><td><code>' . esc_html( $c['name'] ) . '</code>' . ( 'http' === $c['type'] ? '' : ' <span class="lbp-doc__meta">' . $f->t( 'memoria del browser', 'browser storage' ) . '</span>' ) . '</td>' . ( $single ? '' : '<td>' . esc_html( $f->phrase( $c['purpose'] ? $c['purpose'] : $purpose, array(), true ) ) . '</td>' ) . '<td>' . esc_html( $c['duration'] ? $f->phrase( $c['duration'], array(), true, $c['name'] ) : $f->t( 'stabilita dal fornitore', 'set by the provider' ) ) . '</td></tr>';
		}
		return $html . '<div class="lbp-doc__scroll" role="region" tabindex="0" aria-label="' . esc_attr( $f->t( 'Cookie di {name}', 'Cookies of {name}', array( 'name' => $name ) ) ) . '"><table><thead><tr><th scope="col">' . $f->phrase( 'Cookie' ) . '</th>' . ( $single ? '' : '<th scope="col">' . $f->t( 'A cosa serve', 'What it is for' ) . '</th>' ) . '<th scope="col">' . $f->t( 'Durata', 'Duration' ) . '</th></tr></thead><tbody>' . $rows . '</tbody></table></div></div>';
	}
}
