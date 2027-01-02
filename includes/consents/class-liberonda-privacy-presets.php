<?php
/**
 * Ready-made consent items with legally sound wording.
 *
 * A privacy policy is information (art. 13 GDPR), so it is shown, not accepted.
 * Sending a form or placing an order needs no privacy consent (art. 6(1)(b)).
 * Terms are a contract and are accepted. Marketing is a free choice.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Liberonda_Privacy_Presets {

	/** Complete item for an id, or null. */
	public static function get( $id ) {
		$all = self::all();
		return isset( $all[ $id ] ) ? $all[ $id ] : null;
	}

	/**
	 * All presets as { id: item }. On top of the item fields each one has
	 * 'when' (what it is for) and 'edit' (true if the text must be completed
	 * before use); both are dropped when the item is saved.
	 */
	public static function all() {
		$text = array( 'Liberonda_Privacy_Language', 'each' );
		$out  = array();
		$add  = function ( $id, $title, $when, $item ) use ( &$out ) {
			$out[ $id ] = array_merge(
				Liberonda_Privacy_Consents::sanitize( array_merge( array( 'id' => $id, 'title' => $title ), $item ) ),
				array( 'when' => $when, 'edit' => ! empty( $item['edit'] ) )
			);
		};

		$add( 'privacy_forms', __( 'Privacy notice for forms', 'liberonda-privacy' ), __( 'Contact forms. Tells people what happens to their data. No box to tick: answering a message needs no consent.', 'liberonda-privacy' ), array(
			'kind'    => 'notice',
			'purpose' => 'privacy',
			'display' => 'text',
			'label'   => $text(
				'Useremo i dati che inserisci solo per rispondere alla tua richiesta. Leggi l’[informativa privacy](privacy).',
				'We will use the data you enter only to reply to your request. Read our [privacy policy](privacy).'
			),
		) );
		$add( 'marketing_forms', __( 'Newsletter', 'liberonda-privacy' ), __( 'Forms where people can also subscribe to your news. Always optional.', 'liberonda-privacy' ), array(
			'kind'    => 'consent',
			'purpose' => 'marketing',
			'label'   => $text(
				'Desidero ricevere via email novità e offerte da {company}. Posso revocare il consenso in ogni momento dal link in ogni email.',
				'I would like to receive news and offers from {company} by email. I can withdraw my consent at any time using the link in every email.'
			),
		) );
		$add( 'privacy_shop', __( 'Privacy notice at checkout', 'liberonda-privacy' ), __( 'Shown before the order button. An order is a contract, so it needs information and not consent.', 'liberonda-privacy' ), array(
			'kind'      => 'notice',
			'purpose'   => 'privacy',
			'display'   => 'text',
			'locations' => array( 'woocommerce_checkout' ),
			'label'     => $text(
				'Trattiamo i tuoi dati per gestire l’ordine e adempiere agli obblighi di legge. Dettagli nell’[informativa privacy](privacy).',
				'We process your data to handle your order and meet our legal obligations. Details in our [privacy policy](privacy).'
			),
		) );
		$add( 'terms_shop', __( 'Terms and conditions of sale', 'liberonda-privacy' ), __( 'The customer accepts your terms before ordering.', 'liberonda-privacy' ), array(
			'kind'      => 'agreement',
			'purpose'   => 'terms',
			'required'  => true,
			'locations' => array( 'woocommerce_checkout' ),
			'label'     => $text(
				'Ho letto e accetto le [condizioni generali di vendita](terms).',
				'I have read and accept the [terms and conditions of sale](terms).'
			),
			'error'     => $text(
				'Per completare l’ordine accetta le condizioni generali di vendita.',
				'Please accept the terms and conditions of sale to complete your order.'
			),
		) );
		$add( 'marketing_shop', __( 'Newsletter at checkout', 'liberonda-privacy' ), __( 'Customers can subscribe to your news while ordering. Do not use it together with “Offers to existing customers”.', 'liberonda-privacy' ), array(
			'kind'      => 'consent',
			'purpose'   => 'marketing',
			'locations' => array( 'woocommerce_checkout' ),
			'label'     => $text(
				'Desidero ricevere via email novità e offerte da {company}. Posso revocare il consenso in ogni momento dal link in ogni email.',
				'I would like to receive news and offers from {company} by email. I can withdraw my consent at any time using the link in every email.'
			),
		) );
		$add( 'soft_optin_shop', __( 'Offers to existing customers', 'liberonda-privacy' ), __( 'Lets you email buyers about your own similar products without asking for consent, as long as they can say no here and in every message. Email only.', 'liberonda-privacy' ), array(
			'kind'      => 'objection',
			'purpose'   => 'marketing',
			'locations' => array( 'woocommerce_checkout' ),
			'label'     => $text(
				'Non voglio ricevere email su prodotti simili a quelli che acquisto.',
				'I do not want emails about products similar to those I buy.'
			),
			'help'      => $text(
				'Se non spunti la casella, {company} potrà inviartele. Puoi opporti in ogni momento, gratis, dal link in ogni email.',
				'If you leave this box empty, {company} may send them to you. You can object at any time, free of charge, using the link in every email.'
			),
		) );
		$add( 'age_shop', __( 'Minimum age to buy', 'liberonda-privacy' ), __( 'For products that cannot be sold to minors, such as alcohol. Limit it to the right product categories.', 'liberonda-privacy' ), array(
			'kind'      => 'declaration',
			'purpose'   => 'age',
			'required'  => true,
			'locations' => array( 'woocommerce_checkout' ),
			'label'     => $text( 'Dichiaro di avere almeno 18 anni.', 'I confirm that I am at least 18 years old.' ),
			'error'     => $text(
				'Per acquistare questi prodotti devi confermare di avere almeno 18 anni.',
				'To buy these products you must confirm that you are at least 18 years old.'
			),
		) );
		$add( 'digital_content_waiver', __( 'Immediate access to digital content', 'liberonda-privacy' ), __( 'Shown only with downloadable products. Without this request the customer keeps the 14-day right of withdrawal even after downloading. The text is repeated in the order email, as the law requires.', 'liberonda-privacy' ), array(
			'kind'       => 'declaration',
			'purpose'    => 'custom',
			'required'   => true,
			'email'      => true,
			'locations'  => array( 'woocommerce_checkout' ),
			'conditions' => array( 'products' => 'digital' ),
			'label'      => $text(
				'Chiedo di ricevere subito il contenuto digitale, prima della fine del periodo di recesso, e riconosco che così perdo il diritto di recesso.',
				'I ask to receive the digital content immediately, before the withdrawal period ends, and I acknowledge that I thereby lose my right of withdrawal.'
			),
			'error'      => $text(
				'Per ricevere subito il contenuto digitale conferma la richiesta di accesso immediato.',
				'To receive the digital content immediately, please confirm your request for immediate access.'
			),
		) );
		$add( 'privacy_register', __( 'Privacy notice for registration', 'liberonda-privacy' ), __( 'Shown where people create an account.', 'liberonda-privacy' ), array(
			'kind'      => 'notice',
			'purpose'   => 'privacy',
			'display'   => 'text',
			'locations' => array( 'woocommerce_register' ),
			'label'     => $text(
				'Useremo i tuoi dati per creare e gestire il tuo account. Dettagli nell’[informativa privacy](privacy).',
				'We will use your data to create and manage your account. Details in our [privacy policy](privacy).'
			),
		) );
		$add( 'privacy_comments', __( 'Privacy notice for comments', 'liberonda-privacy' ), __( 'Shown under the comment form.', 'liberonda-privacy' ), array(
			'kind'    => 'notice',
			'purpose' => 'privacy',
			'display' => 'text',
			'label'   => $text(
				'Useremo i dati che inserisci per pubblicare e moderare il commento. Leggi l’[informativa privacy](privacy).',
				'We will use the data you enter to publish and moderate your comment. Read our [privacy policy](privacy).'
			),
		) );
		$add( 'profiling', __( 'Personalised offers', 'liberonda-privacy' ), __( 'Needed if you study what each person buys or views to send tailored offers. It must be separate from the newsletter.', 'liberonda-privacy' ), array(
			'kind'    => 'consent',
			'purpose' => 'profiling',
			'label'   => $text(
				'Acconsento all’analisi dei miei acquisti e delle mie visite da parte di {company} per ricevere offerte personalizzate.',
				'I agree to {company} analysing my purchases and visits to send me personalised offers.'
			),
		) );
		$add( 'third_party', __( 'Sharing contacts with other companies', 'liberonda-privacy' ), __( 'Only if other companies will use the contacts for their own marketing. Name them, or at least their business sectors. Your email service does not count as another company.', 'liberonda-privacy' ), array(
			'kind'    => 'consent',
			'purpose' => 'third_party',
			'edit'    => true,
			'label'   => $text(
				'Acconsento alla comunicazione dei miei dati di contatto a … (nomi o settori delle aziende) per le loro comunicazioni promozionali via email.',
				'I agree to my contact details being shared with … (names or sectors of the companies) for their own marketing by email.'
			),
		) );
		$add( 'special_data', __( 'Health and other sensitive data', 'liberonda-privacy' ), __( 'For forms that ask about health, religion, biometrics and similar. First consider whether you need the question at all.', 'liberonda-privacy' ), array(
			'kind'    => 'consent',
			'purpose' => 'special',
			'edit'    => true,
			'label'   => $text(
				'Acconsento espressamente al trattamento dei dati sulla salute che inserisco, per … (finalità specifica).',
				'I explicitly consent to the processing of the health data I enter, for … (specific purpose).'
			),
		) );
		$add( 'minors', __( 'Age for online services', 'liberonda-privacy' ), 
			/* translators: %d: age in years */
			sprintf( __( 'In your country people can give their own consent online from the age of %d. Below that a parent must do it.', 'liberonda-privacy' ), Liberonda_Privacy_National::digital_age( Liberonda_Privacy_Settings::get( 'profile' ) ) ), array(
			'kind'     => 'declaration',
			'purpose'  => 'age',
			'required' => true,
			'label'    => $text( 'Dichiaro di avere almeno {min_age} anni.', 'I confirm that I am at least {min_age} years old.' ),
			'error'    => $text(
				'Se hai meno di {min_age} anni, chiedi a un genitore o tutore di contattarci.',
				'If you are under {min_age}, please ask a parent or guardian to contact us.'
			),
		) );
		return $out;
	}
}
