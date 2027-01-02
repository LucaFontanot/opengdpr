![Liberonda Privacy](.wordpress-org/banner-1544x500.png)

# Liberonda Privacy

[![Checks](https://github.com/LucaFontanot/opengdpr/actions/workflows/checks.yml/badge.svg)](https://github.com/LucaFontanot/opengdpr/actions/workflows/checks.yml)

A WordPress plugin that takes care of the privacy of a whole website: cookies, forms, shop, legal pages, requests from visitors, and proof of consent. It runs on your own server, without an account and without a paid version.

It helps with the work the law asks for. It does not replace legal advice: see [Responsibility](#responsibility).

[Download](https://github.com/LucaFontanot/opengdpr/releases/latest) · [Installation](#installation) · [What it does](#what-it-does) · [Integrations](#integrations) · [Shortcodes](#shortcodes) · [Development](#development)

## How it works

1. **You answer a few questions.** The guided setup reads the site, asks only for what it cannot find out, and puts the banner, the consent boxes and the legal pages in place.
2. **A visitor opens a page.** Scripts, videos, maps, fonts and pixels of known services wait. The page is the same for everybody, so page caches work.
3. **The visitor chooses.** What was allowed starts, without loading the page again. The rest stays off, and the choice can be changed at any time.
4. **The proof stays with you.** For forms, orders and registrations the site keeps the exact text shown, the version of the documents and the date.
5. **The overview keeps watch.** It says what is in order, what is missing and why, often with a button that fixes it.

## What it does

### Guided setup and overview

The setup finds out which plugins and services the site uses and fills in what it can. Pages you wrote yourself stay as they are unless you decide otherwise. From then on, the overview is the place to look.

| Guided setup | Overview |
|---|---|
| ![First step of the setup, with the details found on the site highlighted](.wordpress-org/screenshot-2.png) | ![List of the areas in order and of the things to do, beside the site as a visitor sees it](.wordpress-org/screenshot-1.png) |

### Banner and design

Ready-made designs, colours, shapes, texts and positions, with a live preview on a computer, a tablet and a phone. Accept and reject have the same weight. Google Consent Mode v2, WP Consent API and Global Privacy Control are supported, and the same banner can appear on your other websites, even without WordPress.

![Design page with the ready-made designs and the live preview](.wordpress-org/screenshot-3.png)

| The banner on a site | A video that waits for consent |
|---|---|
| ![Cookie banner with the buttons to accept, reject and customise](.wordpress-org/screenshot-4.png) | ![Notice in the place of a video, with buttons to show it once or always](.wordpress-org/screenshot-5.png) |

### Cookies and services

A library of more than 160 services with their cookies, and a scan that finds those your site uses. One list feeds the banner, the blocking, the cookie policy and the privacy policy.

To add analytics, pixels, adverts, chats or newsletters you only need your ID: the plugin adds the code and starts it for the visitors who agree.

| Services in use | Connect a service with its ID |
|---|---|
| ![List of the services, grouped by category](.wordpress-org/screenshot-6.png) | ![Connected services and the catalogue to choose from](.wordpress-org/screenshot-11.png) |

### Consent boxes and proof

The right text for contact forms, newsletters, accounts, comments and checkout. Optional consents are never mandatory, except on a form whose only purpose is to subscribe, and never ticked in advance. If somebody asks whether a person agreed, the register has the answer: what they read, when and where, with a shortened IP address and a pseudonym instead of the e-mail address.

| Consent boxes | Proof of consent |
|---|---|
| ![Consent boxes with the places where they appear](.wordpress-org/screenshot-7.png) | ![Search in the register of consents](.wordpress-org/screenshot-10.png) |

### Legal documents

Privacy policy, cookie policy, terms of sale and withdrawal page, written from the data of the site and from the services it really uses, with a history of versions. Click any sentence to change or remove it; add, hide and reorder the sections. What you write is your responsibility.

![A sentence of the privacy policy open for editing beside the document](.wordpress-org/screenshot-8.png)

### Versions for each country

Add a version of a document for a country, or for a state of the USA, in the languages you want. It adds the rights, the deadlines and the authority of the people who live there. The country comes from the visitor's address, looked up on your own site in a list that is part of the plugin. Everybody can choose another version.

### Advertising

The providers hear the choice of the visitor in their own way. Purchases can be told to the services you choose, without personal data. For the United States there is a link to say no to the sale and sharing of data, and the signal of the browser counts. Purchases and this link are off until you switch them on.

### Requests from visitors

A form for access, correction, deletion and the other rights. The plugin confirms the address, calculates the deadline, sends reminders, and says step by step what to do, with the export and erase tools of WordPress.

![A request with the days left and the steps to follow](.wordpress-org/screenshot-9.png)

### WooCommerce

- Consent boxes in the classic and block checkout and in the registration, also only for some products.
- Online withdrawal from purchases in two steps, with an acknowledgement by e-mail and exceptions for products or categories.
- The accepted terms and the information on withdrawal attached to the e-mail of the order.
- An order button that states the obligation to pay.

### Buttons and codes

One page with every button, link and shortcode, ready to copy. One switch shows all the legal links at the bottom of every page.

![Page that makes a button or a link and shows its code](.wordpress-org/screenshot-12.png)

### Languages

The interface, the texts for visitors and the documents are in English, Italian, German, French, Spanish, Dutch, Polish and Portuguese and follow the language of WordPress or of the multilingual plugin: Liberonda Translate, Polylang, WPML, TranslatePress, Weglot, qTranslate-XT or GTranslate.

## Integrations

| | |
|---|---|
| Forms | Contact Form 7, WPForms, Ninja Forms, Fluent Forms, Forminator, Formidable Forms, Everest Forms, ARForms², SureForms, Jetpack Forms, Liberonda Forms, Elementor Pro¹, Gravity Forms¹, any other form with a shortcode or three PHP functions |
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

Download `liberonda-privacy.zip` from the [releases](https://github.com/LucaFontanot/opengdpr/releases/latest) or build it (see below), then upload it in **Plugins → Add New → Upload Plugin**. After activation the guided setup opens.

A plain copy of the repository works too: the built files are included.

Coming from 1.x: install and activate this version **before** you delete the old one, which had another folder name. The old one is switched off by itself, and settings and proofs of consent move over. If you delete 1.x first, it deletes them. The two old log tables are removed 90 days after they were copied. Make a backup first.

## Shortcodes

The page **Buttons & codes** of the menu writes them for you.

| Shortcode | Shows |
|---|---|
| `[liberonda_privacy_link to="settings" type="button"]` | Button or link to the cookie preferences (`settings`) or to a page: `privacy`, `cookie`, `terms`, `withdrawal`, `requests` |
| `[liberonda_privacy_links]` | All these links in a row |
| `[liberonda_privacy_optout]` | Opt-out of the sale and sharing of data, for visitors from the United States |
| `[liberonda_privacy_ad slot=""]`, `[liberonda_privacy_ad unit="" sizes=""]` | Place for an advert of a connected Google AdSense or Ad Manager account |
| `[liberonda_privacy_settings]` | Button that opens the cookie preferences |
| `[liberonda_privacy_cookie_table]` | Table of the cookies in use |
| `[liberonda_privacy_document type="privacy"]` | A document: `privacy`, `cookie`, `terms` or `withdrawal` |
| `[liberonda_privacy_consents]` | Consent boxes, inside a form |
| `[liberonda_privacy_requests]` | Form for privacy requests |
| `[liberonda_privacy_withdrawal]` | Online withdrawal from purchases |
| `[liberonda_privacy_withdrawal_link]` | Link to the online withdrawal |
| `[liberonda_privacy_account]` | Privacy area of a logged-in person |

In the browser, `liberondaPrivacy.open()` opens the preferences, `liberondaPrivacy.allowed( 'analytics' )` tells whether a category or service is allowed, and the event `liberonda_privacy:consent` on `document` announces each choice.

## Development

You need Node.js 20.11 or later. For the test site you also need Docker, for the translations GNU gettext.

```
npm ci
npm run build      # admin interface and visitors' scripts
npm run watch      # the same, at every change
npm run i18n       # translations; needs the test site
npm run cookies    # updates the included list of cookies
./build.sh         # dist/liberonda-privacy.zip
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

With the test site running:

```
tests/env/php.sh                # all the PHP tests
npx playwright install chromium # once
npm run test:e2e                # all the browser tests
```

On GitHub the same checks run on every pull request and on `master`, together with the syntax of the oldest and newest PHP, the translations and the Plugin Check of WordPress. A tag such as `v2.0.0` runs them again and publishes the ZIP in the releases.

The structure of the code, all hooks and the rules for changes are in [AGENTS.md](AGENTS.md).

## Responsibility

Data protection is a serious matter, and no plugin can make a site compliant by itself. Liberonda Privacy can make mistakes. Its documents, deadlines, checks and descriptions of services are a starting point, not legal advice.

Whoever runs the site is responsible for it. Check the documents before and after you publish them, check that the banner, the blocking of services, the forms and the requests work on your site, and repeat this after updates and changes. Ask a lawyer when needed.

The plugin is provided "as is", without warranty of any kind. As far as the law allows, its authors accept no liability for errors, for fines, claims or losses, or for the use made of the plugin. See also sections 11 and 12 of the [licence](LICENSE).

## Licence

Copyright 2026 Luca Fontanot. GPL version 2 or later, see `LICENSE`. The typeface of the admin pages, Schibsted Grotesk, is under the SIL Open Font License 1.1. Descriptions of unknown cookies come from the [Open Cookie Database](https://github.com/jkwakman/Open-Cookie-Database) (Apache License 2.0), which is included together with entries from other lists; the site downloads only its later changes. The lists of networks per country are made from DB-IP Lite: [IP Geolocation by DB-IP](https://db-ip.com) (CC BY 4.0).
