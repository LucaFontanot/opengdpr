<?php
/**
 * Built-in visitor-facing texts.
 * Labels may contain [text](target) links, see Liberonda_Privacy_Label.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$liberonda_privacy_t = function ( $section, $label, $en, $it ) {
	return compact( 'section', 'label', 'en', 'it' );
};

return array(
	// Banner.
	'banner_title'      => $liberonda_privacy_t( 'banner', 'Title', 'Your privacy, your choice', 'La tua privacy, la tua scelta' ),
	'banner_message'    => $liberonda_privacy_t( 'banner', 'Message', 'We use cookies and similar tools that the site needs. With your consent, we and third parties use others for {purposes}. If you close this notice or refuse, only the necessary ones are used. You can change your mind at any time.', 'Usiamo cookie e strumenti simili necessari al sito. Con il tuo consenso, noi e terze parti ne usiamo altri per {purposes}. Se chiudi questo avviso o rifiuti, restano attivi solo quelli necessari. Puoi cambiare idea quando vuoi.' ),
	'banner_accept'     => $liberonda_privacy_t( 'banner', 'Accept button', 'Accept all', 'Accetta tutti' ),
	'banner_reject'     => $liberonda_privacy_t( 'banner', 'Reject button', 'Reject all', 'Rifiuta tutti' ),
	'banner_customize'  => $liberonda_privacy_t( 'banner', 'Customise button', 'Customise', 'Personalizza' ),
	'banner_close'      => $liberonda_privacy_t( 'banner', 'Close button (screen readers)', 'Close and continue without accepting', 'Chiudi e continua senza accettare' ),
	'link_privacy'      => $liberonda_privacy_t( 'banner', 'Privacy policy link', 'Privacy policy', 'Informativa privacy' ),
	'link_cookie'       => $liberonda_privacy_t( 'banner', 'Cookie policy link', 'Cookie policy', 'Cookie policy' ),
	'link_terms'        => $liberonda_privacy_t( 'banner', 'Terms link', 'Terms and conditions', 'Termini e condizioni' ),

	// Preferences panel.
	'prefs_title'       => $liberonda_privacy_t( 'preferences', 'Title', 'Cookie preferences', 'Preferenze cookie' ),
	'prefs_intro'       => $liberonda_privacy_t( 'preferences', 'Introduction', 'Choose which cookies you allow. Technical cookies are always active because the site cannot work without them.', 'Scegli quali cookie consentire. Quelli tecnici sono sempre attivi perché senza di essi il sito non funziona.' ),
	'prefs_save'        => $liberonda_privacy_t( 'preferences', 'Save button', 'Save my choices', 'Salva le mie scelte' ),
	'prefs_close'       => $liberonda_privacy_t( 'preferences', 'Close button (screen readers)', 'Close preferences', 'Chiudi le preferenze' ),
	'prefs_always_on'   => $liberonda_privacy_t( 'preferences', 'Always active label', 'Always active', 'Sempre attivi' ),
	'prefs_services'    => $liberonda_privacy_t( 'preferences', 'Services heading', 'Services used', 'Servizi utilizzati' ),
	'prefs_gpc'         => $liberonda_privacy_t( 'preferences', 'Global Privacy Control notice', 'Your browser asks sites not to track you, so optional cookies start switched off.', 'Il tuo browser chiede ai siti di non tracciarti: i cookie facoltativi partono disattivati.' ),
	'prefs_your_choice' => $liberonda_privacy_t( 'preferences', 'Last choice line', 'Your last choice: {date}. Reference: {id}', 'La tua ultima scelta: {date}. Riferimento: {id}' ),
	'col_cookie'        => $liberonda_privacy_t( 'preferences', 'Table: name', 'Cookie', 'Cookie' ),
	'col_provider'      => $liberonda_privacy_t( 'preferences', 'Table: provider', 'Provider', 'Fornitore' ),
	'col_purpose'       => $liberonda_privacy_t( 'preferences', 'Table: purpose', 'Purpose', 'Finalità' ),
	'col_duration'      => $liberonda_privacy_t( 'preferences', 'Table: duration', 'Duration', 'Durata' ),

	// Categories.
	'cat_necessary'       => $liberonda_privacy_t( 'categories', 'Technical: name', 'Technical', 'Tecnici' ),
	'cat_necessary_desc'  => $liberonda_privacy_t( 'categories', 'Technical: description', 'Needed for basic functions such as security, login, cart and remembering these choices.', 'Servono alle funzioni di base: sicurezza, accesso, carrello e memorizzazione di queste scelte.' ),
	'cat_functional'      => $liberonda_privacy_t( 'categories', 'Features: name', 'Features', 'Funzionalità' ),
	'cat_functional_desc' => $liberonda_privacy_t( 'categories', 'Features: description', 'Enable extras such as videos, maps and live chat.', 'Attivano contenuti aggiuntivi come video, mappe e chat.' ),
	'cat_analytics'       => $liberonda_privacy_t( 'categories', 'Statistics: name', 'Statistics', 'Statistiche' ),
	'cat_analytics_desc'  => $liberonda_privacy_t( 'categories', 'Statistics: description', 'Help us understand how the site is used so that we can improve it.', 'Ci aiutano a capire come viene usato il sito per migliorarlo.' ),
	'cat_marketing'       => $liberonda_privacy_t( 'categories', 'Marketing: name', 'Marketing', 'Marketing' ),
	'cat_marketing_desc'  => $liberonda_privacy_t( 'categories', 'Marketing: description', 'Used by us and by third parties to show ads based on your interests and to measure them.', 'Usati da noi e da terze parti per mostrare annunci in base ai tuoi interessi e misurarne i risultati.' ),

	// Launcher and embeds.
	'launcher_label'    => $liberonda_privacy_t( 'launcher', 'Button text', 'Cookie preferences', 'Preferenze cookie' ),
	'embed_title'       => $liberonda_privacy_t( 'embeds', 'Blocked content: title', 'Content from {service}', 'Contenuto di {service}' ),
	'embed_text'        => $liberonda_privacy_t( 'embeds', 'Blocked content: text', 'To show this content, {service} may set cookies in the “{category}” category.', 'Per mostrare questo contenuto, {service} può usare cookie della categoria “{category}”.' ),
	'embed_once'        => $liberonda_privacy_t( 'embeds', 'Blocked content: load once', 'Show this time', 'Mostra solo ora' ),
	'embed_always'      => $liberonda_privacy_t( 'embeds', 'Blocked content: always allow', 'Always allow “{category}”', 'Consenti sempre “{category}”' ),

	// Versions of the documents for single countries.
	'edition_general'   => $liberonda_privacy_t( 'documents', 'Versions by country: the general one', 'General version', 'Versione generale' ),
	'edition_for'       => $liberonda_privacy_t( 'documents', 'Versions by country: version you are reading', 'Version for {country}', 'Versione per {country}' ),
	'edition_choose'    => $liberonda_privacy_t( 'documents', 'Versions by country: open the list', 'Choose another country', 'Scegli un altro Paese' ),
	'edition_found'     => $liberonda_privacy_t( 'documents', 'Versions by country: chosen automatically', 'Chosen from the country you are connected from.', 'Scelta in base al Paese da cui ti colleghi.' ),
	'edition_offer'     => $liberonda_privacy_t( 'documents', 'Versions by country: suggestion', 'There is a version for {country}.', 'C’è una versione per {country}.' ),
	'edition_read'      => $liberonda_privacy_t( 'documents', 'Versions by country: link of the suggestion', 'Read it', 'Leggila' ),

	// Forms.
	'consent_required'  => $liberonda_privacy_t( 'forms', 'Default error message', 'Tick this box to continue.', 'Spunta questa casella per continuare.' ),
	'optional'          => $liberonda_privacy_t( 'forms', 'Optional marker', 'optional', 'facoltativo' ),
);
