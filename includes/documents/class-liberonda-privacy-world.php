<?php
/**
 * Privacy laws outside the EU, the EEA, the United Kingdom and Switzerland: what
 * they give to a reader on top of the rights the document already lists.
 *
 * Read in official texts, or in copies of them, in December 2026. What was found only
 * in other sources is not here, or has nothing but the name of the authority.
 * Several of these laws bind only companies above a certain size, which the plugin
 * cannot know: the texts say "where this law applies to us".
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Liberonda_Privacy_World {

	/**
	 * { place: { law, from, rights, days, unit, more, appeal, age, authority: { name, address }, signal } }
	 *
	 * from    first day on which the law counts, when it is still to come
	 * rights  keys of right(), only what is not among the rights given to everybody
	 * days    to answer a request; unit "business" for working days; more: once, on top
	 * appeal  days to answer who does not accept a refusal; 0 where the law has none
	 * age     from which a young person consents alone
	 * signal  the law asks to obey the signal of the browser
	 *
	 * A state takes from its country what it does not say itself.
	 */
	const LAWS = array(
		'AL'    => array( 'authority' => array( 'Komisioneri për të Drejtën e Informimit dhe Mbrojtjen e të Dhënave Personale', 'https://www.idp.al' ) ),
		'AR'    => array( 'law' => 'Ley 25.326', 'days' => 10, 'authority' => array( 'Agencia de Acceso a la Información Pública (AAIP)', 'https://www.argentina.gob.ar/aaip' ) ),
		'AU'    => array( 'law' => 'Privacy Act 1988', 'rights' => array( 'source' ), 'days' => 30, 'authority' => array( 'Office of the Australian Information Commissioner (OAIC)', 'https://www.oaic.gov.au/privacy/privacy-complaints' ) ),
		'BA'    => array( 'law' => 'Zakon o zaštiti ličnih podataka', 'age' => 16, 'authority' => array( 'Agencija za zaštitu ličnih podataka', 'https://azlp.ba' ) ),
		'BR'    => array( 'law' => 'Lei Geral de Proteção de Dados (Lei 13.709/2018)', 'rights' => array( 'anonymise', 'shared_with', 'no_consent', 'review' ), 'days' => 15, 'authority' => array( 'Agência Nacional de Proteção de Dados (ANPD)', 'https://www.gov.br/anpd' ) ),
		'CA'    => array( 'law' => 'Personal Information Protection and Electronic Documents Act (PIPEDA)', 'days' => 30, 'more' => 30, 'authority' => array( 'Office of the Privacy Commissioner of Canada', 'https://www.priv.gc.ca/en/report-a-concern/' ) ),
		'CA-QC' => array( 'law' => 'Loi sur la protection des renseignements personnels dans le secteur privé', 'rights' => array( 'deindex', 'review' ), 'more' => 0, 'age' => 14, 'authority' => array( 'Commission d’accès à l’information du Québec', 'https://www.cai.gouv.qc.ca' ) ),
		'CL'    => array( 'law' => 'Ley 21.719', 'from' => '2027-10-15', 'rights' => array( 'block' ), 'days' => 30, 'more' => 30 ),
		'CN'    => array( 'law' => '中华人民共和国个人信息保护法', 'rights' => array( 'explain', 'refuse_auto', 'close' ), 'age' => 14, 'authority' => array( '国家互联网信息办公室', 'https://www.cac.gov.cn' ) ),
		'CO'    => array( 'law' => 'Ley 1581 de 2012', 'rights' => array( 'proof' ), 'days' => 10, 'unit' => 'business', 'more' => 5, 'age' => 18, 'authority' => array( 'Superintendencia de Industria y Comercio', 'https://www.sic.gov.co' ) ),
		'IL'    => array( 'authority' => array( 'הרשות להגנת הפרטיות', 'https://www.gov.il/en/departments/the_privacy_protection_authority' ) ),
		'IN'    => array( 'law' => 'Digital Personal Data Protection Act, 2023', 'from' => '2027-05-13', 'rights' => array( 'nominate', 'grievance' ), 'age' => 18, 'authority' => array( 'Data Protection Board of India', 'https://www.meity.gov.in' ) ),
		'JP'    => array( 'authority' => array( '個人情報保護委員会', 'https://www.ppc.go.jp' ) ),
		'KE'    => array( 'law' => 'Data Protection Act, 2019', 'authority' => array( 'Office of the Data Protection Commissioner', 'https://www.odpc.go.ke' ) ),
		'KR'    => array( 'law' => '개인정보 보호법', 'rights' => array( 'suspend', 'refuse_auto' ), 'days' => 10, 'age' => 14, 'authority' => array( '개인정보보호위원회', 'https://www.pipc.go.kr' ) ),
		'MA'    => array( 'law' => 'Loi 09-08', 'authority' => array( 'Commission nationale de contrôle de la protection des données à caractère personnel (CNDP)', 'https://www.cndp.ma' ) ),
		'MD'    => array( 'authority' => array( 'Centrul Național pentru Protecția Datelor cu Caracter Personal', 'https://datepersonale.md' ) ),
		'ME'    => array( 'authority' => array( 'Agencija za zaštitu ličnih podataka i slobodan pristup informacijama', 'https://www.azlp.me' ) ),
		'MK'    => array( 'authority' => array( 'Агенција за заштита на личните податоци', 'https://azlp.mk' ) ),
		'MY'    => array( 'authority' => array( 'Jabatan Perlindungan Data Peribadi', 'https://www.pdp.gov.my' ) ),
		'NG'    => array( 'law' => 'Nigeria Data Protection Act, 2023', 'authority' => array( 'Nigeria Data Protection Commission', 'https://ndpc.gov.ng' ) ),
		'NZ'    => array( 'authority' => array( 'Office of the Privacy Commissioner', 'https://www.privacy.org.nz' ) ),
		'PE'    => array( 'law' => 'Ley 29733', 'days' => 20, 'age' => 14, 'authority' => array( 'Autoridad Nacional de Protección de Datos Personales', 'https://www.gob.pe/anpd' ) ),
		'PH'    => array( 'law' => 'Data Privacy Act of 2012 (RA 10173)', 'rights' => array( 'damages' ), 'authority' => array( 'National Privacy Commission', 'https://privacy.gov.ph' ) ),
		'RS'    => array( 'law' => 'Закон о заштити података о личности', 'age' => 15, 'authority' => array( 'Повереник за информације од јавног значаја и заштиту података о личности', 'https://www.poverenik.rs' ) ),
		'SG'    => array( 'authority' => array( 'Personal Data Protection Commission', 'https://www.pdpc.gov.sg' ) ),
		'TH'    => array( 'law' => 'พระราชบัญญัติคุ้มครองข้อมูลส่วนบุคคล พ.ศ. 2562', 'days' => 30, 'age' => 10, 'authority' => array( 'สำนักงานคณะกรรมการคุ้มครองข้อมูลส่วนบุคคล', 'https://www.pdpc.or.th' ) ),
		'TR'    => array( 'law' => '6698 sayılı Kişisel Verilerin Korunması Kanunu (KVKK)', 'rights' => array( 'shared_with', 'tell_others', 'refuse_auto', 'damages' ), 'days' => 30, 'authority' => array( 'Kişisel Verileri Koruma Kurumu (KVKK)', 'https://www.kvkk.gov.tr' ) ),
		'TW'    => array( 'law' => '個人資料保護法', 'rights' => array( 'stop' ), 'days' => 15, 'more' => 15, 'authority' => array( '個人資料保護委員會籌備處', 'https://www.pdpc.gov.tw' ) ),
		'UA'    => array( 'authority' => array( 'Уповноважений Верховної Ради України з прав людини', 'https://www.ombudsman.gov.ua' ) ),
		'UY'    => array( 'law' => 'Ley 18.331', 'days' => 5, 'unit' => 'business', 'authority' => array( 'Unidad Reguladora y de Control de Datos Personales (URCDP)', 'https://www.gub.uy/unidad-reguladora-control-datos-personales' ) ),
		'ZA'    => array( 'law' => 'Protection of Personal Information Act 4 of 2013 (POPIA)', 'authority' => array( 'Information Regulator', 'https://inforegulator.org.za' ) ),

		// One experience for the whole country: the strictest answer of any state, the one used when the state is not known.
		'US'    => array( 'days' => 45, 'more' => 45, 'appeal' => 45, 'signal' => true ),
		'US-AL' => array( 'law' => 'HB 351 (2026)', 'from' => '2027-05-01', 'appeal' => 0, 'authority' => array( 'Attorney General of Alabama', 'https://www.alabamaag.gov' ) ),
		'US-CA' => array( 'law' => 'California Consumer Privacy Act (CCPA)', 'appeal' => 0, 'authority' => array( 'California Privacy Protection Agency', 'https://cppa.ca.gov/webapplications/complaint' ) ),
		'US-CO' => array( 'law' => 'Colorado Privacy Act', 'authority' => array( 'Attorney General of Colorado', 'https://coag.gov' ) ),
		'US-CT' => array( 'law' => 'Connecticut Data Privacy Act', 'appeal' => 60, 'authority' => array( 'Attorney General of Connecticut', 'https://portal.ct.gov/ag' ) ),
		'US-DE' => array( 'law' => 'Delaware Personal Data Privacy Act', 'appeal' => 60, 'authority' => array( 'Delaware Department of Justice', 'https://attorneygeneral.delaware.gov' ) ),
		'US-FL' => array( 'law' => 'Florida Digital Bill of Rights', 'appeal' => 60, 'authority' => array( 'Florida Department of Legal Affairs', 'https://www.myfloridalegal.com' ) ),
		'US-IA' => array( 'law' => 'Iowa Consumer Data Protection Act', 'appeal' => 60, 'authority' => array( 'Attorney General of Iowa', 'https://www.iowaattorneygeneral.gov' ) ),
		'US-IN' => array( 'law' => 'Indiana Consumer Data Protection Act', 'appeal' => 60, 'authority' => array( 'Attorney General of Indiana', 'https://www.in.gov/attorneygeneral' ) ),
		'US-KY' => array( 'law' => 'Kentucky Consumer Data Protection Act', 'appeal' => 60, 'authority' => array( 'Attorney General of Kentucky', 'https://www.ag.ky.gov' ) ),
		'US-LA' => array( 'law' => 'Act 502 of 2026', 'from' => '2027-01-01', 'appeal' => 60, 'authority' => array( 'Attorney General of Louisiana', 'https://www.ag.state.la.us' ) ),
		'US-MD' => array( 'law' => 'Maryland Online Data Privacy Act', 'appeal' => 60, 'authority' => array( 'Attorney General of Maryland', 'https://www.marylandattorneygeneral.gov' ) ),
		'US-MN' => array( 'law' => 'Minnesota Consumer Data Privacy Act', 'authority' => array( 'Attorney General of Minnesota', 'https://www.ag.state.mn.us' ) ),
		'US-MT' => array( 'law' => 'Montana Consumer Data Privacy Act', 'appeal' => 60, 'authority' => array( 'Montana Department of Justice', 'https://dojmt.gov' ) ),
		'US-NE' => array( 'law' => 'Nebraska Data Privacy Act', 'authority' => array( 'Attorney General of Nebraska', 'https://ago.nebraska.gov' ) ),
		'US-NH' => array( 'law' => 'RSA 507-H', 'appeal' => 60, 'authority' => array( 'New Hampshire Department of Justice', 'https://www.doj.nh.gov' ) ),
		'US-NJ' => array( 'law' => 'New Jersey Data Privacy Act', 'authority' => array( 'New Jersey Division of Consumer Affairs', 'https://www.njconsumeraffairs.gov' ) ),
		'US-OK' => array( 'law' => 'SB 546 (2026)', 'from' => '2027-01-01', 'appeal' => 60, 'authority' => array( 'Attorney General of Oklahoma', 'https://oag.ok.gov' ) ),
		'US-OR' => array( 'law' => 'Oregon Consumer Privacy Act', 'authority' => array( 'Oregon Department of Justice', 'https://www.doj.state.or.us' ) ),
		'US-RI' => array( 'law' => 'Rhode Island Data Transparency and Privacy Protection Act', 'authority' => array( 'Attorney General of Rhode Island', 'https://riag.ri.gov' ) ),
		'US-TN' => array( 'law' => 'Tennessee Information Protection Act', 'appeal' => 60, 'authority' => array( 'Attorney General of Tennessee', 'https://www.tn.gov/attorneygeneral.html' ) ),
		'US-TX' => array( 'law' => 'Texas Data Privacy and Security Act', 'appeal' => 60, 'authority' => array( 'Attorney General of Texas', 'https://www.texasattorneygeneral.gov' ) ),
		'US-UT' => array( 'law' => 'Utah Consumer Privacy Act', 'appeal' => 0, 'authority' => array( 'Attorney General of Utah', 'https://attorneygeneral.utah.gov' ) ),
		'US-VA' => array( 'law' => 'Virginia Consumer Data Protection Act', 'appeal' => 60, 'authority' => array( 'Attorney General of Virginia', 'https://www.oag.state.va.us' ) ),
		'US-VT' => array( 'law' => 'Act 145 of 2026', 'from' => '2028-01-01', 'appeal' => 60, 'authority' => array( 'Attorney General of Vermont', 'https://ago.vermont.gov' ) ),
		'US-WA' => array( 'law' => 'My Health My Data Act', 'authority' => array( 'Attorney General of Washington', 'https://www.atg.wa.gov' ) ),
	);

	/** Rules of a place on a day; empty when nothing is known. A law still to come says only which authority there is. */
	public static function rules( $code, $day = '' ) {
		$day     = $day ? $day : current_time( 'Y-m-d' );
		$country = substr( (string) $code, 0, 2 );
		$out     = array();
		foreach ( array_unique( array( $country, (string) $code ) ) as $place ) {
			$law = isset( self::LAWS[ $place ] ) ? self::LAWS[ $place ] : array();
			if ( isset( $law['from'] ) && $day < $law['from'] ) {
				$law = array_intersect_key( $law, array( 'authority' => 1 ) );
			}
			$out = $law + $out;
		}
		return $out;
	}

	public static function is_us( $code ) {
		return 'US' === substr( (string) $code, 0, 2 );
	}

	/**
	 * Last moment to answer a request of somebody in that place, or '' when the law
	 * there leaves at least the time that everybody has.
	 */
	public static function due( $code, $received_at, $extended = false ) {
		$rules = self::rules( $code );
		if ( empty( $rules['days'] ) ) {
			return '';
		}
		$days = $rules['days'] + ( $extended && ! empty( $rules['more'] ) ? $rules['more'] : 0 );
		$day  = strtotime( $received_at . ' UTC' );
		if ( ! empty( $rules['unit'] ) ) {
			while ( $days > 0 ) {
				$day  += DAY_IN_SECONDS;
				$days -= (int) gmdate( 'N', $day ) < 6 ? 1 : 0;
			}
			return gmdate( 'Y-m-d H:i:s', $day );
		}
		return gmdate( 'Y-m-d H:i:s', $day + $days * DAY_IN_SECONDS );
	}

	/* ------------------------------------------------------ In the documents */

	/** Section of the privacy policy for the people of a place. */
	public static function privacy( Liberonda_Privacy_Facts $f ) {
		$rules = self::rules( $f->reader );
		if ( ! $rules ) {
			return '';
		}
		if ( self::is_us( $f->reader ) ) {
			return self::us( $f, $rules );
		}
		$rights = isset( $rules['rights'] ) ? array_map( function ( $id ) use ( $f ) {
			return self::right( $f, $id );
		}, $rules['rights'] ) : array();
		$html   = '';
		if ( $rights ) {
			$html .= '<p>' . $f->h( 'Quando questa legge si applica a noi, {law}, oltre ai diritti già descritti puoi:', 'Where this law applies to us, {law}, besides the rights already described you can:', array( 'law' => esc_html( $rules['law'] ) ) ) . '</p>' . Liberonda_Privacy_Facts::sentence( $rights );
		} elseif ( isset( $rules['law'] ) ) {
			$html .= '<p>' . $f->h( 'Quando questa legge si applica a noi, {law}, puoi esercitare anche in base ad essa i diritti già descritti.', 'Where this law applies to us, {law}, you can use the rights already described under it too.', array( 'law' => esc_html( $rules['law'] ) ) ) . '</p>';
		}
		return $html . self::times( $f, $rules ) . self::authority( $f, $rules );
	}

	/** What the cookie policy adds. */
	public static function cookie( Liberonda_Privacy_Facts $f ) {
		$rules = self::rules( $f->reader );
		return self::is_us( $f->reader ) ? self::sale( $f ) . self::authority( $f, $rules ) : self::authority( $f, $rules );
	}

	private static function right( Liberonda_Privacy_Facts $f, $id ) {
		switch ( $id ) {
			case 'source':
				return $f->t( 'chiederci da dove abbiamo avuto i tuoi dati;', 'ask us where we got your data;' );
			case 'anonymise':
				return $f->t( 'chiedere di rendere anonimi, bloccare o cancellare i dati inutili, eccessivi o usati contro la legge;', 'ask us to anonymise, block or delete data that is unnecessary, excessive or used against the law;' );
			case 'shared_with':
				return $f->t( 'sapere a chi abbiamo comunicato i tuoi dati;', 'know with whom we have shared your data;' );
			case 'no_consent':
				return $f->t( 'sapere che puoi negare il consenso e che cosa succede se lo fai;', 'know that you can refuse consent, and what happens if you do;' );
			case 'review':
				return $f->t( 'chiedere che sia riesaminata una decisione presa solo da un sistema automatico;', 'ask for the review of a decision made only by an automated system;' );
			case 'deindex':
				return $f->t( 'chiedere che i tuoi dati non siano più diffusi, o che i link collegati al tuo nome siano tolti dai risultati, quando la legge lo prevede;', 'ask us to stop spreading your data, or to have links attached to your name removed from results, where the law provides for it;' );
			case 'block':
				return $f->t( 'chiedere di bloccare per un periodo l’uso dei tuoi dati;', 'ask us to block the use of your data for a time;' );
			case 'explain':
				return $f->t( 'chiederci di spiegare le regole con cui trattiamo i dati;', 'ask us to explain the rules by which we process data;' );
			case 'refuse_auto':
				return $f->t( 'opporti a una decisione presa solo da un sistema automatico e chiederne la spiegazione;', 'object to a decision made only by an automated system and ask for an explanation of it;' );
			case 'close':
				return $f->t( 'chiudere il tuo account, se ne hai uno;', 'close your account, if you have one;' );
			case 'proof':
				return $f->t( 'chiedere la prova del consenso che ci hai dato;', 'ask for proof of the consent you gave us;' );
			case 'nominate':
				return $f->t( 'indicare una persona che eserciti i tuoi diritti dopo la tua morte o se non puoi farlo tu;', 'name a person who uses your rights after your death or when you cannot;' );
			case 'grievance':
				return $f->t( 'presentare a noi un reclamo, a cui rispondiamo;', 'send us a grievance, which we answer;' );
			case 'suspend':
				return $f->t( 'chiedere di sospendere il trattamento dei tuoi dati;', 'ask us to suspend the processing of your data;' );
			case 'damages':
				return $f->t( 'chiedere il risarcimento del danno causato da un uso dei dati contrario alla legge;', 'claim compensation for damage caused by unlawful use of your data;' );
			case 'tell_others':
				return $f->t( 'chiedere che chi ha ricevuto i tuoi dati sia informato della correzione o della cancellazione;', 'ask that whoever received your data be told of the correction or deletion;' );
			case 'stop':
				return $f->t( 'chiedere di non raccogliere e non usare più i tuoi dati;', 'ask us to stop collecting and using your data;' );
		}
		return '';
	}

	/** Time to answer, only where it is shorter than the month that everybody has. */
	private static function times( Liberonda_Privacy_Facts $f, $rules ) {
		if ( empty( $rules['days'] ) || ( $rules['days'] >= 30 && empty( $rules['more'] ) ) ) {
			return '';
		}
		$n    = array( 'days' => (string) $rules['days'], 'more' => isset( $rules['more'] ) ? (string) $rules['more'] : '' );
		$work = ! empty( $rules['unit'] );
		$text = $work
			? $f->t( 'Rispondiamo alle tue richieste entro {days} giorni lavorativi.', 'We answer your requests within {days} working days.', $n )
			: $f->t( 'Rispondiamo alle tue richieste entro {days} giorni.', 'We answer your requests within {days} days.', $n );
		if ( ! empty( $rules['more'] ) ) {
			$text .= ' ' . ( $work
				? $f->t( 'Se serve più tempo te ne spieghiamo il motivo entro quel termine e rispondiamo entro altri {more} giorni lavorativi.', 'If we need more time we tell you why within that period and answer within another {more} working days.', $n )
				: $f->t( 'Se serve più tempo te ne spieghiamo il motivo entro quel termine e rispondiamo entro altri {more} giorni.', 'If we need more time we tell you why within that period and answer within another {more} days.', $n ) );
		}
		return '<p>' . $text . '</p>';
	}

	private static function authority( Liberonda_Privacy_Facts $f, $rules ) {
		if ( empty( $rules['authority'] ) ) {
			return '';
		}
		$link = '<a href="' . esc_url( $rules['authority'][1] ) . '" rel="noopener">' . esc_html( $rules['authority'][0] ) . '</a>';
		return '<p>' . $f->h( 'Puoi rivolgerti anche all’autorità del luogo in cui vivi: {authority}.', 'You can also turn to the authority of the place where you live: {authority}.', array( 'authority' => $link ) ) . '</p>';
	}

	/* -------------------------------------------------------- United States */

	private static function us( Liberonda_Privacy_Facts $f, $rules ) {
		$html = isset( $rules['law'] )
			? '<p>' . $f->h( 'Questa parte riguarda chi vive in questo Stato e vale quando la sua legge si applica a noi: {law}.', 'This part is for people who live in this state and counts where its law applies to us: {law}.', array( 'law' => esc_html( $rules['law'] ) ) ) . '</p>'
			: $f->p( 'Questa parte riguarda chi vive negli Stati Uniti e vale quando la legge del tuo Stato si applica a noi.', 'This part is for people who live in the United States and counts where the law of your state applies to us.' );
		$html .= $f->p( 'Negli ultimi dodici mesi abbiamo raccolto queste categorie di dati. Le fonti, gli scopi e i tempi di conservazione sono quelli descritti sopra per ogni attività.', 'In the last twelve months we have collected these categories of personal information. The sources, the purposes and the retention periods are those described above for each activity.' ) . self::categories( $f );
		$html .= self::sale( $f );
		$html .= $f->p( 'Puoi chiederci:', 'You can ask us:' ) . Liberonda_Privacy_Facts::sentence( array(
			$f->t( 'di sapere quali dati raccogliamo, da dove vengono, perché li usiamo e a chi li comunichiamo, e di averne una copia;', 'to know what we collect, where it comes from, why we use it and to whom we disclose it, and to receive a copy;' ),
			$f->t( 'di correggere o cancellare i tuoi dati;', 'to correct or delete your data;' ),
			$f->t( 'l’elenco delle aziende a cui li abbiamo comunicati;', 'for the list of the companies to which we disclosed it;' ),
			$f->t( 'di non vendere né condividere i tuoi dati e di non usarli per pubblicità mirata o per profili che incidono su di te in modo rilevante;', 'not to sell or share your data, and not to use it for targeted advertising or for profiling with significant effects on you;' ),
			$f->t( 'di usare i dati sensibili solo per quanto serve a darti ciò che hai chiesto.', 'to use sensitive data only as needed to provide what you asked for.' ),
		) );
		$html .= $f->p( 'Non ti trattiamo peggio perché usi questi diritti. Una persona autorizzata da te può fare la richiesta al tuo posto: possiamo chiedere una prova dell’autorizzazione. Verifichiamo la tua identità solo per mostrare, correggere o cancellare dati, mai per una richiesta di non vendere o condividere.', 'We do not treat you worse because you use these rights. A person you authorise can make the request for you: we may ask for proof of the authorisation. We check your identity only to show, correct or delete data, never for a request not to sell or share.' );
		$html .= self::times( $f, $rules );
		if ( ! empty( $rules['appeal'] ) ) {
			$html .= '<p>' . $f->h( 'Se rifiutiamo una richiesta puoi chiederci di riesaminarla, {contact}. Rispondiamo per iscritto entro {days} giorni e ti spieghiamo il motivo.', 'If we refuse a request you can appeal, {contact}. We answer in writing within {days} days and explain why.', array( 'contact' => $f->write_to(), 'days' => (string) $rules['appeal'] ) ) . '</p>';
		}
		return $html . self::authority( $f, $rules );
	}

	/** Categories with the names used by the law of California, from what the site has. */
	private static function categories( Liberonda_Privacy_Facts $f ) {
		$web   = $f->services( array( 'analytics', 'marketing' ) );
		$asked = $f->s['shop'] || $f->newsletter() || ! empty( $f->s['forms'] ) || ! empty( $f->s['accounts'] ) || ! empty( $f->s['comments'] );
		return Liberonda_Privacy_Facts::sentence( array(
			$asked
				? $f->t( '<strong>identificativi</strong>: nome, indirizzo email, indirizzo IP e altri recapiti che ci dai;', '<strong>identifiers</strong>: name, email address, IP address and other contact details you give us;' )
				: $f->t( '<strong>identificativi</strong>: indirizzo IP e, se ci scrivi, i tuoi recapiti;', '<strong>identifiers</strong>: IP address and, if you write to us, your contact details;' ),
			$f->s['shop'] ? $f->t( '<strong>informazioni commerciali</strong>: ordini, prodotti acquistati, pagamenti e resi;', '<strong>commercial information</strong>: orders, products bought, payments and returns;' ) : '',
			$web
				? $f->t( '<strong>attività in rete</strong>: pagine visitate, azioni sul sito, browser e dispositivo;', '<strong>internet or other electronic network activity</strong>: pages visited, actions on the site, browser and device;' )
				: $f->t( '<strong>attività in rete</strong>: i dati tecnici del collegamento e del browser;', '<strong>internet or other electronic network activity</strong>: technical data about the connection and the browser;' ),
			$f->t( '<strong>posizione approssimativa</strong>: il Paese o lo Stato ricavato dall’indirizzo IP;', '<strong>geolocation data</strong>: only the country or state worked out from the IP address;' ),
		) );
	}

	/** Whether data is sold or shared, and how to say no. */
	private static function sale( Liberonda_Privacy_Facts $f ) {
		$ads      = $f->services( array( 'marketing' ) );
		$partners = $f->items( 'third_party', 'consent' ) ? $f->join( $f->p['marketing_partners'] ) : '';
		$html     = $ads
			? '<p>' . $f->h( 'Alcune leggi chiamano “vendita” o “condivisione” anche il passaggio di dati sulla tua visita ad aziende pubblicitarie, senza che ci sia un pagamento. Su questo sito possono riceverli, solo se hai accettato i loro cookie: {list}.', 'Some laws also call it a “sale” or “sharing” when data about your visit reaches advertising companies, even without a payment. On this site these can receive it, only if you accepted their cookies: {list}.', array( 'list' => $f->join( wp_list_pluck( $ads, 'provider' ) ) ) ) . '</p>'
			: $f->p( 'Non comunichiamo i dati sulla tua visita ad aziende pubblicitarie.', 'We do not disclose data about your visit to advertising companies.' );
		if ( $partners ) {
			$html .= '<p>' . $f->h( 'Con il tuo consenso comunichiamo i tuoi recapiti, per il loro marketing, a: {list}.', 'With your consent we disclose your contact details, for their marketing, to: {list}.', array( 'list' => $partners ) ) . '</p>';
		}
		$html .= $f->p( 'Non vendiamo né condividiamo consapevolmente dati di persone sotto i 16 anni.', 'We do not knowingly sell or share data of people under 16.' );
		if ( $ads || $partners ) {
			$link  = class_exists( 'Liberonda_Privacy_Opt_Out' ) && Liberonda_Privacy_Opt_Out::on()
				? $f->t( 'Puoi opporti in ogni momento, senza account, con [questo comando](#lbp-optout).', 'You can opt out at any time, without an account, with [this control](#lbp-optout).' )
				: $f->t( 'Puoi opporti in ogni momento, senza account, nelle [preferenze](#lbp-settings).', 'You can opt out at any time, without an account, in the [preferences](#lbp-settings).' );
			$html .= '<p>' . $link . ( Liberonda_Privacy_Settings::get( 'general', 'respect_gpc' ) ? ' ' . $f->t( 'Se il tuo browser invia il segnale Global Privacy Control lo trattiamo come un’opposizione, per quel browser.', 'If your browser sends the Global Privacy Control signal we treat it as an opt-out, for that browser.' ) : '' ) . '</p>';
		}
		return $html;
	}
}
