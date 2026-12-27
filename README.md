# OpenGDPR

A WordPress plugin that takes care of the privacy of a whole website: cookies, forms, shop, legal pages, requests from visitors, and proof of consent. It runs on your own server, without an account and without a paid version.

It helps with the work the law asks for. It does not replace legal advice: the documents are model texts, to be checked by a professional.

## What it does

- **Guided setup.** Finds out which plugins and services the site uses, asks for the rest, and puts everything in place.
- **Cookies and services.** Banner and preferences, a library of more than 160 services, a scan, and blocking until the visitor agrees. The page is the same for every visitor, so page caches work. Google Consent Mode v2, WP Consent API, Global Privacy Control.
- **Connected services.** Analytics, pixels, adverts, chats, newsletters and other tools with only an ID: the plugin adds the code and starts it for the visitors who agree.
- **Buttons and codes.** One page with every button, link and shortcode, ready to copy.
- **Consent boxes.** The right text for contact forms, newsletters, accounts, comments and checkout. Optional consents are never mandatory and never ticked in advance.
- **WooCommerce.** Classic and block checkout, registration, online withdrawal from purchases, order button that states the obligation to pay.
- **Legal documents.** Privacy policy, cookie policy, terms of sale and withdrawal page, written from the data of the site, with a history of versions.
- **Requests.** Form, register, legal deadlines, reminders, and the export and erase tools of WordPress.
- **Proof of consent.** The exact text shown, document version and date, with a shortened IP address and a pseudonym instead of the e-mail address.
- **Overview.** What is in order, what is missing and why, often with a button that fixes it.

The interface, the texts for visitors and the documents are in English, Italian, German, French, Spanish, Dutch, Polish and Portuguese and follow the language of WordPress, WPML or Polylang.

### Integrations

| | |
|---|---|
| Forms | Contact Form 7, WPForms, Ninja Forms, Fluent Forms, Forminator, Formidable Forms, Everest Forms, ARForms², SureForms, Jetpack Forms, Elementor Pro¹, Gravity Forms¹, any other form with a shortcode or three PHP functions |
| Newsletters | MailPoet, Mailchimp for WordPress, Newsletter, FluentCRM |
| Shop | WooCommerce |
| Accounts and comments | Ultimate Member, WordPress registration, WordPress comments |

¹ Not yet tested on the paid product.<br>
² Tested on the free ARForms Form Builder. The paid ARForms is prepared but not yet tested.

## Requirements

- WordPress 6.5 or later
- PHP 7.4 or later
- WooCommerce 8.6 or later, only for the shop functions

## Installation

Build the package (see below) or take it from the [releases](https://github.com/LucaFontanot/wp-opengdpr/releases), then upload the ZIP in **Plugins → Add New → Upload Plugin**. After activation the guided setup opens.

A plain copy of the repository works too: the built files are included.

Coming from 1.x: install and activate this version **before** you delete the old one, which had another folder name. The old one is switched off by itself, and settings and proofs of consent move over. If you delete 1.x first, it deletes them. The two old log tables are removed 90 days after they were copied. Make a backup first.

## Shortcodes

The page **Buttons & codes** of the menu writes them for you.

| Shortcode | Shows |
|---|---|
| `[wpog_link to="settings" type="button"]` | Button or link to the cookie preferences (`settings`) or to a page: `privacy`, `cookie`, `terms`, `withdrawal`, `requests` |
| `[wpog_links]` | All these links in a row |
| `[wpog_ad slot=""]`, `[wpog_ad unit="" sizes=""]` | Place for an advert of a connected Google AdSense or Ad Manager account |
| `[wpog_settings]` | Button that opens the cookie preferences |
| `[wpog_cookie_table]` | Table of the cookies in use |
| `[wpog_document type="privacy"]` | A document: `privacy`, `cookie`, `terms` or `withdrawal` |
| `[wpog_consents]` | Consent boxes, inside a form |
| `[wpog_requests]` | Form for privacy requests |
| `[wpog_withdrawal]` | Online withdrawal from purchases |
| `[wpog_withdrawal_link]` | Link to the online withdrawal |
| `[wpog_account]` | Privacy area of a logged-in person |

In the browser, `WPOG.open()` opens the preferences, `WPOG.allowed( 'analytics' )` tells whether a category or service is allowed, and the event `wpog:consent` on `document` announces each choice.

## Development

You need Node.js 20.11 or later. For the test site you also need Docker, for the translations GNU gettext.

```
npm ci
npm run build      # admin interface and visitors' scripts
npm run watch      # the same, at every change
npm run i18n       # translations; needs the test site
./build.sh         # dist/opengdpr.zip
```

The admin interface is in `src/admin`. Do not edit `assets/admin/app.js`, `assets/admin/style.css` and `assets/public/consent.min.*`: they are built.

### Test site

```
tests/env/setup.sh   # WordPress with WooCommerce and the plugins to integrate
tests/env/seed.sh    # an Italian demo shop
```

- Site: http://localhost:8093, user `admin`, password `admin`
- E-mails sent by the site: http://localhost:8095

The repository is mounted in the site, so changes are visible after a reload. `docker-compose.yml` in the root is a second, bare site on port 80 for those who want the files of WordPress in the local folder `wp/`.

### Tests

PHP, one area at a time:

```
docker compose -f tests/env/docker-compose.yml exec -T cli \
  wp eval-file wp-content/plugins/opengdpr/tests/php/consents-test.php
```

Browser, with the test site running. Playwright is not among the dependencies:

```
npm install --no-save @playwright/test axe-core
npx playwright install chromium
npx playwright test tests/e2e
```

The structure of the code, all hooks and the rules for changes are in [AGENTS.md](AGENTS.md).

## Licence

Copyright 2026 Luca Fontanot. GPL version 2 or later, see `LICENSE`. The typeface of the admin pages, Schibsted Grotesk, is under the SIL Open Font License 1.1. Descriptions of unknown cookies come from the [Open Cookie Database](https://github.com/jkwakman/Open-Cookie-Database) (Apache License 2.0), which is downloaded and not included.
