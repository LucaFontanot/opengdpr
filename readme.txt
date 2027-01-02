=== Liberonda Privacy ===
Contributors: lucafont
Tags: gdpr, cookie consent, privacy policy, consent, woocommerce
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 2.3.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Privacy for the whole site: cookies, forms, shop, legal pages and requests from visitors, with proof of consent. All data stays on your site.

== Description ==

A website has more to do for privacy than show a cookie banner. Forms, newsletters, the checkout, the legal pages and the requests people send you all have their rules. Liberonda Privacy takes care of these jobs in one place, in plain words.

It works on your own server. There is no account to open, no paid version and no limit on visits.

= Start here =

A guided setup looks at your site first: which plugins you use, which services your pages load, whether you have a shop. It asks only for what it cannot find out and shows you a summary. When you confirm, it puts the banner, the consent boxes and the legal pages in place. Pages you wrote yourself stay as they are unless you decide otherwise.

After that, the overview shows what is in order, what is missing and why it matters. Many problems have a button that fixes them.

= Cookies and services =

* Banner and preferences in your colours, with a live preview and ready-made designs. Accept and reject have the same weight.
* Scripts, videos, maps, fonts and pixels of known services wait until the visitor agrees. Videos and maps show a notice in their place, of the same size.
* A library of almost 600 services, with their cookies and privacy pages. You can add your own.
* A scan finds the services and cookies your site uses.
* Works with page caches: every visitor receives the same page, and the browser applies the choice.
* Google Consent Mode v2, WP Consent API and Global Privacy Control.
* The same banner on your other websites, even if they do not run WordPress.

= Connect services with your ID =

Analytics, pixels, adverts, chats, newsletters and other tools: choose yours, type the ID and that is all. You can also paste the whole code of the provider, and the plugin finds the ID in it. The code is added to the site, waits for the visitor's consent, and appears in the banner and in the cookie policy. You need no other plugin and no change to the theme. For a service that is not in the list, paste its code and choose a category.

= Buttons and codes =

One page of the menu holds everything you can place in your site: buttons and links for the cookie preferences and the legal pages, documents, forms and places for adverts. Copy the code, add a link to a menu, or show all the links at the bottom of every page with one switch.

= Advertising =

* A connected service hears the visitor's choice in its own way, also when consent is withdrawn.
* Purchases of WooCommerce can be told to the services you choose, only for visitors who allow them and without personal data.
* Google adverts: normal, not personalised or limited.
* For visitors from the United States: a link to say no to the sale and sharing of personal information. The signal of the browser (Global Privacy Control) counts as a no.
* The signal of IAB Europe (TCF), if you have a registration of your own as a consent platform.

Purchases, the link for the United States and the signal of IAB Europe are off until you switch them on.

= Forms, newsletters and accounts =

* The right text for each case. A contact form usually needs information, not a consent box; a newsletter needs consent. The ready-made boxes know the difference.
* A consent box is never ticked in advance. It is never mandatory, except on a form whose only purpose is to subscribe.
* Every acceptance is stored with the exact text the person saw, the version of the document and the date.
* When someone withdraws a consent, the plugin can remove them from the connected mailing list.

Works with Contact Form 7, WPForms, Ninja Forms, Fluent Forms, Forminator, Formidable Forms, Everest Forms, ARForms, SureForms, Jetpack Forms, Liberonda Forms, Elementor Pro*, Gravity Forms*, MailPoet, Mailchimp for WordPress, Newsletter, FluentCRM, Ultimate Member, and with WordPress comments and registration. For any other form there is a shortcode.

*Elementor Pro and Gravity Forms: written for their public interfaces, not yet tested on the paid products.*

= WooCommerce =

* Consent boxes in the classic checkout, in the block checkout and in the registration form, also only for some products. The consents appear in the order.
* Online withdrawal: customers can withdraw from a purchase on your site in two steps, as EU law has required since 19 June 2026. They receive an acknowledgement by e-mail and you find the request in the order. Exceptions can be set for a product or a category.
* An order button that says the order must be paid.

= Legal pages =

Privacy policy, cookie policy, terms of sale and withdrawal page, written from your data and from the services your site really uses. The privacy and cookie policies follow your settings. Every published version is kept.

You can add versions for single countries, each in the languages you want: they add the rights, the deadlines and the authority of the people who live there, in Europe and in more than thirty other countries, with the states of the USA. The plugin works out the country from the address of the visitor, on your own site and without asking anybody. People can always choose another version.

These are model texts. Have a professional check them before you rely on them.

= Requests from visitors =

A form for access, correction, deletion and the other rights. The plugin confirms the address, keeps the register, calculates the deadline and reminds you in time. It prepares the export and erase tools that WordPress already has.

= What it does not do =

No plugin can make a website compliant by itself. This one helps you with a large part of the work, and tells you what remains to be done by hand. The texts and deadlines follow Italian and EU law. The versions for other countries add what we read in their laws; have them checked by a professional of the country.

= Your responsibility =

Data protection is a serious matter. This plugin can make mistakes and does not give legal advice. Whoever runs the site is responsible for checking the documents it writes and that the banner, the blocking of services, the forms and the requests work, also after updates, with the help of a lawyer when needed.

The plugin is provided "as is", without warranty of any kind. As far as the law allows, its authors accept no liability for errors, for fines, claims or losses, or for the use made of the plugin.

= Languages =

English, Italian, German, French, Spanish, Dutch, Polish and Portuguese are included, for the admin pages, the texts for visitors and the documents. The plugin follows the language of WordPress, and works with WPML and Polylang.

== Installation ==

1. Install the plugin and activate it.
2. The guided setup opens by itself on a new site. You also find it in the overview, in the menu **Liberonda Privacy**.
3. Read the documents it published and change what does not fit your business.
4. Go back to the overview from time to time, and run the scan again when you add a plugin or a service.

The shop functions need WooCommerce 8.6 or later.

== Frequently Asked Questions ==

= Does my site comply with the law once the plugin is active? =

Not by itself. The plugin gives you the tools, prepares the texts and shows what is missing. What is true about your business, such as how long you keep invoices or who else sees the data, only you can say. Have the texts checked by a professional.

= Does the plugin send data to anyone? =

Not to us, and not to anyone else unless you ask for it. The plugin downloads a public list of cookies when an administrator starts a scan, and if you connect a consent box to a Mailchimp list, it sends the e-mail address of who ticks the box to Mailchimp. See "External services" below.

= Does it work with a cache plugin? =

Yes. The page is the same for every visitor and the choice is applied in the browser. When you change a setting, the plugin asks the most common cache plugins to clear their pages. If yours is not among them, clear the cache by hand.

= Can everything be blocked before consent? =

Scripts, frames, images and styles from known services are held back, also when another script adds them later. A cookie that your own server sets with the page cannot be stopped this way: it must be switched off in the plugin that sets it. The scan and the overview help you find what is left.

= Why is there no "I accept the privacy policy" box in my form? =

Because a privacy policy is information. You must give it, but nobody has to accept it. The plugin shows a sentence with a link instead. If you want, you can still add a box.

= I use a form that is not in the list. =

Put `[liberonda_privacy_consents]` inside the form, if it is sent to your own site. Developers can use the functions `liberonda_privacy_consents_html()`, `liberonda_privacy_consents_errors()` and `liberonda_privacy_consents_record()`.

= Where is the link to change the cookie choices? =

A small button stays on the page. In **Liberonda Privacy > Buttons & codes** you make a button or a link, with its code to copy. Any link to `#lbp-settings` works too.

= How do I add Google Analytics or a pixel? =

Open **Liberonda Privacy > Connect services**, choose the service and type your ID. Remove the old code from your theme or from the other plugin first, or visits count twice. The plugin counts page views. Purchases are sent only to the services you choose in **Liberonda Privacy > Advertising**.

If your service is not in the list and you know code, turn on **Liberonda Privacy > Settings > Advanced**. Then you can paste the code of the provider in **Cookies & services > Your scripts**.

= Can I use it with Google AdSense or Ad Manager? =

Yes, with a limit. In the European Economic Area, the United Kingdom and Switzerland, Google shows personalised adverts only with a banner that Google has certified. This one is not, so Google may show non-personalised or limited adverts, which usually earn less. If you have a registration of your own with IAB Europe, you can switch on its signal in **Liberonda Privacy > Advertising**; the certification by Google remains a matter between you and Google.

= Can I change the texts? =

Yes, all the texts for visitors, for each language of the site. In the legal documents you can change or remove every single sentence, and rearrange, hide and add sections.

= What happens to the proofs of consent if I delete the plugin? =

They stay in the database, because you may need them. If you want everything removed, switch on "Delete all data together with the plugin" in the settings before you delete the plugin.

= I come from version 1.x. What changes? =

Install and activate this version before you delete the old one. The old one is switched off by itself, your settings and proofs move over, and then you can delete it. If you delete 1.x first, it deletes your settings and proofs.

== Screenshots ==

1. The overview: what is in order and what to do next.
2. The guided setup.
3. The design page with the live preview of the banner.
4. The banner on a site.
5. A video waiting for consent.
6. The list of cookies and services.
7. The consent boxes and the places where they appear.
8. The legal documents, where every sentence can be changed.
9. A request with its deadline.
10. The proof of consent.
11. Connecting services such as Google Analytics with only an ID.
12. Buttons, links and codes to place in the pages.

== External services ==

**Open Cookie Database on GitHub.** The plugin includes a copy of this public list, to describe cookies its own library does not know, and downloads it again only to add what is new or changed. The download starts only when an administrator starts a scan and the list is older than 90 days. Your server contacts `raw.githubusercontent.com`; GitHub sees the address of the server and the name "Liberonda Privacy". Nothing about your site or your visitors is sent. [Terms of GitHub](https://docs.github.com/en/site-policy/github-terms/github-terms-of-service), [privacy of GitHub](https://docs.github.com/en/site-policy/privacy-policies/github-general-privacy-statement).

**IAB Europe, only if you switch on its signal.** With a registration of your own as a consent platform you can turn on the signal of the Transparency and Consent Framework. Then your server downloads the public lists of vendors and platforms from `vendor-list.consensu.org` and `cmplist.consensu.org`: when an administrator sets it up or asks for them again, and once the stored list has expired. IAB Europe sees the address of the server and the name "Liberonda Privacy". Nothing about your site or your visitors is sent. [IAB Europe and the framework](https://iabeurope.eu/transparency-consent-framework/), [privacy policy](https://iabeurope.eu/privacy-policy/).

**Mailchimp, only if you use it.** If you use the plugin "Mailchimp for WordPress" and connect a consent box to one of your lists, the plugin sends the e-mail address of a person who ticks the box, and later the withdrawal of the consent, to `api.mailchimp.com` with the key saved in that plugin. [Terms of Mailchimp](https://mailchimp.com/legal/terms/), [privacy of Mailchimp](https://www.intuit.com/privacy/statement/).

**Cloudflare Turnstile, only if you switch it on.** An optional check against robots for privacy requests, withdrawals, comments and registration. When a visitor starts to fill in a protected form, and has allowed the service, the browser loads the check from `challenges.cloudflare.com`; Cloudflare receives the IP address and technical data of the browser. When the form is sent, your server sends the result of the check and your secret key to the same address, and nothing about the visitor. [Terms of Cloudflare](https://www.cloudflare.com/website-terms/), [privacy of Turnstile](https://www.cloudflare.com/turnstile-privacy-policy/).

**Google reCAPTCHA, only if you switch it on.** The same check, by Google. When a visitor starts to fill in a protected form, and has allowed the service, the browser loads the check from `www.recaptcha.net` and `www.gstatic.com`; Google receives the IP address, technical data of the browser and data about the use of the page. When the form is sent, your server sends the result of the check and your secret key to `www.google.com`, and nothing about the visitor. [Terms of Google Cloud](https://cloud.google.com/terms), [data processing by Google Cloud](https://cloud.google.com/terms/data-processing-addendum).

**The services already on your site, during a scan.** To find them, a scan opens your own pages in the administrator's browser without blocking anything. That browser then contacts the services on those pages, as it did before the plugin was installed. Visitors are not affected.

**The services you connect.** On the page "Connect services" you can add the code of a provider to your site by typing your ID. Nothing is connected until you do it. From then on, the browser of a visitor who allows that service loads the provider's code and sends it at least the IP address, technical data of the browser and the address of the page. The page tells you what each service does, the cookie banner and the cookie policy name the company and link to its privacy page. The terms are those of your account with the provider.

The plugin contacts no other service. The services in its library are used only if you connect them, or if another plugin or your theme adds them to your site.

== Privacy ==

What the plugin stores, always in the database of your site:

* **Cookie choices:** a random number, the date, the choice, the version of the policy, the page, the shortened IP address, the country worked out from it and the browser. Deleted after 365 days, unless you change the period.
* **Proofs of consent:** the text shown, the choice, the date, the page or order, the shortened IP address, the browser, the account if there is one, and a code calculated from the e-mail address instead of the address itself. The content of the form is not stored. Deleted after five years, unless you change the period.
* **Requests and withdrawals:** what the person wrote, name, e-mail address, and the steps taken. Deleted five years after they are closed, unless you change the period.

The shortened IP address lacks the last part, so it does not point to one connection.

In the browser of the visitor there is one cookie, `liberonda_privacy_consent`, which remembers the choice for 184 days, six months, by default.

The plugin takes part in the export and erase tools of WordPress, and suggests a text for your privacy policy.

== Third-party material ==

* **Schibsted Grotesk**, the typeface of the admin pages. Copyright 2023 The Schibsted-Grotesk Project Authors, SIL Open Font License 1.1. The files and the licence are in `assets/admin/fonts/`. Visitors never load it.
* **Open Cookie Database**, Apache License 2.0, https://github.com/jkwakman/Open-Cookie-Database. A copy without the field `domain`, in another layout and completed with entries from other lists, is in `includes/services/cookies.json`; the licence is beside it.
* **IP Geolocation by DB-IP**, https://db-ip.com, Creative Commons Attribution 4.0. The lists of networks in `includes/geo/` are made from DB-IP Lite: only the country, and for the USA and Canada the state, in another layout. The licence is beside them. The search takes place on your site.

No other library is included. The admin pages use the React that comes with WordPress.

`assets/admin/app.js` and `assets/admin/style.css` are built from `src/admin`; `consent.min.js` and `consent.min.css` from the files of the same name beside them. Sources and build instructions: https://github.com/LucaFontanot/opengdpr

== Changelog ==

= 2.3.0 =

* New: works with Liberonda Forms, also without JavaScript, in forms of several pages and in several copies on a page.
* New: a message that waits in quarantine gets its proof when you accept it, with the texts the person read and the day they sent it. A message you refuse leaves no proof.
* New: a proof written later than the form shows both dates in the register, in the CSV file and in the export for the person.
* New: a warning when a form of Liberonda Forms and one of your boxes ask the same thing twice.
* Better: who withdrew, objected or asked to stop while their message was waiting is not put back on a mailing list.
* Better: when code that listens to `liberonda_privacy_consent_given`, `liberonda_privacy_consent_withdrawn` or `liberonda_privacy_consent_unconfirmed` fails, the form still goes through and the other consents are recorded. The error goes to the PHP log.
* Changed: the register of proofs has one more column. It is added by itself at the first visit after the update; existing proofs stay as they are. If you go back to 2.2.0, that version does not know the second date: a consent recorded late can then look newer than the withdrawal that followed it. Take a backup first, or update again.

= 2.2.0 =

* New: versions of the documents for single countries and languages, chosen by the country of the visitor, with the rights, deadlines and authorities of that country.
* New: list of networks per country inside the plugin. No address is sent to anybody.
* New: works with the languages of Liberonda Translate, Polylang, WPML, TranslatePress, Weglot, qTranslate-XT and GTranslate.
* New: almost 600 services in the library.
* New: page "Advertising": signals to the providers, purchases, opt-out for the United States, kind of Google adverts, signal of IAB Europe.
* New: the register of cookie choices shows each service, the page and the country.
* New: legal wording of the order and withdrawal buttons in all the languages of the EU.
* New: trial of a first visit: what your site sends before a choice and after a refusal.
* New: the scan shows for how long each cookie stays and who writes it; a weekly look tells you what is new.
* New: copy of every notice shown, and a ZIP with the proofs for an authority.
* New: caches of the common cache plugins and hosts are emptied after a change; test and report in Site Health; commands for WP-CLI.
* Better: what needs consent stays blocked also if the page cannot be rewritten, and in AMP pages. Refused cookies are deleted at every visit.
* Better: the notice and the proof get through when files are refused or the connection fails.
* Changed: a choice is remembered for six calendar months (184 days) on new sites.

= 2.0.0 =

A new version, rewritten from the ground up.

* New: guided setup, overview with checks and automatic fixes, redesigned admin pages.
* New: library of services and a scan. Known services are blocked without writing rules.
* New: a page to connect analytics, advertising, chats, newsletters and other tools with an ID.
* New: a page with all the buttons, links and shortcodes.
* New: privacy policy, cookie policy, terms of sale and withdrawal page, with versions. You can rewrite every sentence. They replace the generator of prompts for AI.
* New: register of privacy requests with deadlines, and online withdrawal for WooCommerce.
* New: nine more form plugins, any other form with a shortcode, four newsletter plugins, Ultimate Member, comments and WordPress registration.
* New: consent boxes with ready-made texts, conditions for products and links to mailing lists.
* New: one register for all proofs of consent, with the exact text shown and withdrawals.
* New: Google Consent Mode v2, WP Consent API, Global Privacy Control.
* Changed: the page no longer depends on the visitor's choice, so page caches work.
* Changed: forms show the privacy information as a sentence instead of a mandatory consent.
* Removed: the option to show the banner only to visitors from the EU.
* Requires WordPress 6.5 and, for the shop, WooCommerce 8.6.

= 1.6.0 =

* The banner on other websites.

== Upgrade Notice ==

= 2.0.0 =
Activate this version before you delete 1.x, which would delete settings and proofs; they move over by themselves. Real legal documents replace the AI prompt generator: copy saved prompts you need first. The two old log tables are removed 90 days after the copy. Make a backup.
