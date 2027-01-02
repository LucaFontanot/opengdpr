# AGENTS.md

Technical map of the **Liberonda Privacy** plugin, version 2.3.0, for people and automated agents who change the code.

## Self-update rule

**Whoever adds, renames or removes a file, class, table, option, meta key, REST route, shortcode, block, PHP function, hook, JS global, event or cookie updates the matching section of this file in the same commit.** If a section is missing, add it. If something here is wrong, correct it.

---

## 1. Architecture

```
liberonda-privacy.php ─ Liberonda_Privacy_Loader::load() ─ Liberonda_Privacy_Core::boot() ─ init() of every module
                                                 │
   visitor's page                admin interface │              maintenance
   ───────────────               ─────────────── │              ───────────
   Liberonda_Privacy_Blocker rewrites         assets/admin/app.js            liberonda_privacy_daily_event
   the finished HTML             talks to liberonda-privacy/v1               (retention, reminders)
        │                                 │
   gate.js  restores what        settings, services, consents,
   the visitor allows            documents, requests, records
        │
   consent.js  banner, preferences ── cookie liberonda_privacy_consent ── POST liberonda-privacy/v1/consent
```

- **A module** is a class with a static `init()`, listed in `Liberonda_Privacy_Core::MODULES`. If it owns tables it also has a static `install()` and is listed in `Liberonda_Privacy_Core::TABLE_OWNERS`.
- **The server sends every visitor the same page.** PHP never looks at the consent cookie to build a page, so page caches stay correct. The browser decides.
- **One list of services** feeds the banner, the blocking, the cookie policy, the privacy policy and the checks.
- **One table of proofs** (`liberonda_privacy_records`) for forms, checkout, registration, comments and newsletters. Cookie choices have their own table, because they are anonymous.
- **The admin interface** is a small app inside wp-admin. React comes from WordPress (`wp.element`); nothing else is bundled.

Installation and upgrades run in `Liberonda_Privacy_Core::install()`, on activation and whenever `liberonda_privacy_db_version` differs from `Liberonda_Privacy_Settings::DB_VERSION`. A database lock stops two visitors from running it twice. `Liberonda_Privacy_Migrate` moves settings and logs from 1.x.

Version 1.x lived in the folder `wp-liberonda-privacy`, so WordPress sees two plugins. If the old one is active, `liberonda-privacy.php` only switches it off on activation and starts with the next request. When the old one is deleted, `Liberonda_Privacy_Migrate::keep_data()` first removes its `uninstall.php`, which would drop settings and proofs.

---

## 2. Directories

```
liberonda-privacy.php       Header, constants, WooCommerce compatibility (HPOS, block checkout)
uninstall.php         Deletes the data only if the owner asked for it in the settings
includes/
  core/               Boot, loader, settings, schema, texts, language, upgrade from 1.x
  multilingual/       Languages of the site; one file per multilingual plugin in adapters/
  rest/               Route helpers, throttling, settings, texts, pages, export and import
  services/           Library of services, the site's own choices, cookie database, adverts
    connections/      Services that need only an ID: what to ask and the provider's code
  blocker/            Rewriting of the page, the owner's custom scripts
  geo/                Country of a visitor from the address: lists of networks and their reader
  signals/            Google Consent Mode, WP Consent API
  advertising/        Signals to providers, purchases, opt-out for the USA, signal of IAB Europe
  frontend/           Cookie and its log, design, banner, links and buttons, external sites
  scanner/            Search for services and cookies in use, plan of the pages, weekly look
  consents/           Consent boxes, labels, presets, proofs, signature key
  integrations/       Base class and register; one file per host plugin in adapters/
  documents/          Facts about the site, the four documents, versions
  requests/           Requests register, forms, e-mails, withdrawal, account area, privacy tools
  captcha/            Optional check against robots by an outside service
  checks/             Compliance checks, order button, trial of a first visit, Site Health
  setup/              Guided setup
  admin/              Menu, page shell, data for the app
  i18n/               Catalogue of the texts for visitors; buttons whose words are set by law, in all the languages of the EU
src/admin/            Sources of the admin app (JSX and CSS)
assets/
  admin/              Built from src/admin: do not edit app.js and style.css. fonts/ is a source
  public/             Scripts and styles for visitors. consent.min.* and gate.min.js are built
  checkout/           Classic and block checkout, consents in the order screen
languages/            Translations (section 13)
tools/                Build, translation, cookie list, country list and version scripts
tests/                php/ (WP-CLI), e2e/ (Playwright), env/ (test site and scripts of the checks)
.github/workflows/    Checks and release
.wordpress-org/       Icons, banners and screenshots for the plugin directory
docs/                 Design document of version 2
build.sh              Makes dist/liberonda-privacy.zip
playwright.config.js  Browser tests, one at a time because they share the site
docker-compose.yml    Optional site on port 80 that uses the local wp/ folder
```

`wp/`, `dist/` and `node_modules/` are not in git.

---

## 3. Classes

File name: `includes/<area>/class-liberonda-privacy-<name>.php`. `Liberonda_Privacy_Loader::FILES` lists the files; adapters are found by file name.

| Class | Responsibility |
|---|---|
| `Liberonda_Privacy_Loader`, `Liberonda_Privacy_Core` | Load the files; boot the modules, install, schedule |
| `Liberonda_Privacy_Schema` | Type, default and limits of every setting. Defaults, sanitising and the admin controls all come from it |
| `Liberonda_Privacy_Settings` | Reads and saves the setting groups; addresses of the legal pages; names of the site and of pages as plain text |
| `Liberonda_Privacy_Texts` | Texts for visitors: the owner's version, then the built-in one |
| `Liberonda_Privacy_Languages`, `Liberonda_Privacy_Multilingual` | Languages of the site, whichever plugin manages them; contract of an adapter, and the answer for a site with one language |
| `Liberonda_Privacy_Language` | Language of the visitors' texts, regional variants, plurals, dates |
| `Liberonda_Privacy_Migrate` | From 1.x to 2.0, in steps; database lock; keeps the data when the old plugin is deleted |
| `Liberonda_Privacy_REST` | `admin()` and `open()` to register routes, `throttle()`, routes for settings, texts, pages, export and import |
| `Liberonda_Privacy_Services` | Library plus the site's changes and custom services; matches addresses and inline code to a service |
| `Liberonda_Privacy_Connections` | Services connected with an ID: catalogue, check of the values, code in the page, services loaded twice |
| `Liberonda_Privacy_Ads` | Places for adverts, `[liberonda_privacy_ad]` |
| `Liberonda_Privacy_Advertising` | Settings of the page "Advertising", kind of Google adverts, its checks, data for `advertising.js` |
| `Liberonda_Privacy_Vendor_Signals` | Repeats the choice to the providers that have a call for it |
| `Liberonda_Privacy_Conversions` | Purchases, told to the chosen services on the page that thanks for the order |
| `Liberonda_Privacy_Opt_Out`, `Liberonda_Privacy_GPP` | Opt-out of sale and sharing for the USA, `[liberonda_privacy_optout]`; the same as a signal for US exchanges |
| `Liberonda_Privacy_TCF`, `Liberonda_Privacy_GVL` | Signal of IAB Europe, only with the owner's own registration; list of its vendors |
| `Liberonda_Privacy_Cookie_Database` | Descriptions of cookies: loads the included `includes/services/cookies.json` into its table at installation and once per version of the plugin (`maybe_load()`), then takes from the Open Cookie Database only what is new or changed |
| `Liberonda_Privacy_Blocker`, `Liberonda_Privacy_HTML` | Rewrite the finished page; print `gate.js` and its configuration |
| `Liberonda_Privacy_Scripts` | The owner's own snippets, each with a category |
| `Liberonda_Privacy_Signals` | Consent signals for Google tags and the WP Consent API |
| `Liberonda_Privacy_Consent` | Cookie format, `POST /consent`, list and export of cookie choices |
| `Liberonda_Privacy_Logger` | Table of cookie choices; shortens IP addresses |
| `Liberonda_Privacy_Notices` | Copies of the cookie notice as visitors saw it, one per different content and language |
| `Liberonda_Privacy_Design` | CSS variables from the design settings, ready-made designs, contrast |
| `Liberonda_Privacy_Public` | Banner script and style, preview, `[liberonda_privacy_settings]`, `[liberonda_privacy_cookie_table]` |
| `Liberonda_Privacy_Links` | Links and buttons to the preferences and the legal pages, row in the footer, entries for menus, data of the page "Buttons & codes" |
| `Liberonda_Privacy_Cross_Domain` | The same banner on the owner's other sites |
| `Liberonda_Privacy_Scanner` | Reads pages on the server and in a hidden frame of the administrator's browser |
| `Liberonda_Privacy_Scan_Plan`, `Liberonda_Privacy_Scan_Weekly`, `Liberonda_Privacy_Set_Cookie` | Which pages are read; weekly look by the server, with an e-mail only when there is something new; reader of `Set-Cookie` |
| `Liberonda_Privacy_Caches` | Empties the page caches of plugins and hosts, remembers what failed |
| `Liberonda_Privacy_Server_Cookies` | Takes cookies that need consent out of the server's answer, if the owner asks |
| `Liberonda_Privacy_Theme_Scripts` | Releases scripts of the active theme that waited only because they depend on a blocked one |
| `Liberonda_Privacy_First_Visit` | What a first visit receives before a choice and after a refusal |
| `Liberonda_Privacy_Site_Health` | Test in Site Health, report for support, missing tables |
| `Liberonda_Privacy_Notice_Stats` | Daily counters of the notice |
| `Liberonda_Privacy_Evidence` | ZIP of the proofs for an authority |
| `Liberonda_Privacy_CLI` | The `wp liberonda-privacy` commands |
| `Liberonda_Privacy_Consents`, `Liberonda_Privacy_Label`, `Liberonda_Privacy_Presets` | Consent boxes, their texts with links, ready-made boxes |
| `Liberonda_Privacy_Consent_Renderer` | Boxes as HTML, validation, signed list of what was shown |
| `Liberonda_Privacy_Records` | Proof of consent: write (`log()`; `snapshot()` now and `log_snapshot()` later), withdraw, search, anonymise, delete when old |
| `Liberonda_Privacy_Secret` | Key for signatures and pseudonyms |
| `Liberonda_Privacy_REST_Consents` | Routes for consents and proofs |
| `Liberonda_Privacy_Integration`, `Liberonda_Privacy_Integrations` | Contract of an adapter; register of the active ones |
| `Liberonda_Privacy_Documents` | The four documents: sections, versions, publishing, block, shortcode |
| `Liberonda_Privacy_Phrases` | The owner's version of any sentence of the documents: safe HTML, list for the editor, checks before saving |
| `Liberonda_Privacy_Facts` | What the documents know about the site; retention periods, transfers |
| `Liberonda_Privacy_National` | What changes with the country of the owner: guarantee, complaints, mediation, age of consent, years for orders, e-mails to customers; what a buyer from another country keeps (`BUYER`), national rules on cookies |
| `Liberonda_Privacy_Document_Privacy`, `Liberonda_Privacy_Document_Cookie`, `Liberonda_Privacy_Document_Terms`, `Liberonda_Privacy_Document_Withdrawal` | Sections of each document |
| `Liberonda_Privacy_Document_Instructions` | Official model instructions on withdrawal (Annex I.A of Directive 2011/83/EU), filled in with the facts; the wording is in `includes/documents/withdrawal-instructions.php` |
| `Liberonda_Privacy_Editions` | Versions of the documents for single countries: which exist, address of each, which one a visitor or an order gets, chooser in the page |
| `Liberonda_Privacy_Document_Reader` | The section that an edition adds for the people of its country |
| `Liberonda_Privacy_World` | Privacy laws outside Europe (`LAWS`): rights, days to answer, appeal, age, authority; the part for the United States with categories, sale and sharing |
| `Liberonda_Privacy_Geo`, `Liberonda_Privacy_Geo_Database` | Country, and for the USA and Canada the state, of a visitor; reader of the `.dat` lists |
| `Liberonda_Privacy_Requests` | Register of requests: workflow, deadlines, reminders |
| `Liberonda_Privacy_Request_Dates`, `Liberonda_Privacy_Request_Form`, `Liberonda_Privacy_Request_Mail` | Legal dates and holidays; public form, blocks, built-in addresses; e-mails |
| `Liberonda_Privacy_Withdrawal`, `Liberonda_Privacy_Withdrawal_Form`, `Liberonda_Privacy_Withdrawal_Admin` | Online withdrawal: rules; public steps; exceptions and order screen |
| `Liberonda_Privacy_Account` | Privacy area of a person: WooCommerce tab and `[liberonda_privacy_account]` |
| `Liberonda_Privacy_Privacy_Tools` | WordPress export and erase tools (`lbp-consents`, `lbp-requests`) |
| `Liberonda_Privacy_Captcha` | Cloudflare Turnstile or Google reCAPTCHA in the public forms, comments and registration; its settings, keys and entry in the list of services |
| `Liberonda_Privacy_Checks`, `Liberonda_Privacy_Order_Button` | Checks with automatic fixes; order button that states the obligation to pay |
| `Liberonda_Privacy_Setup` | Detects what the site has, asks the rest, applies the answers |
| `Liberonda_Privacy_Admin` | Menu "Liberonda Privacy", page shell, `window.liberondaPrivacyAdmin` |

Admin pages: `liberonda-privacy` (Overview), `lbp-design`, `lbp-services`, `lbp-connect` (Connect services), `lbp-advertising`, `lbp-codes` (Buttons & codes), `lbp-consents`, `lbp-documents`, `lbp-requests`, `lbp-records`, `lbp-settings`, and `lbp-setup`, which is not in the menu. The pages are in `src/admin/pages/`, shared parts in `src/admin/ui/`.

### Multilingual plugins

`liberonda-translate` Liberonda Translate, `polylang` Polylang, `wpml` WPML, `translatepress` TranslatePress, `weglot` Weglot, `qtranslate` qTranslate-XT, `gtranslate` GTranslate, in this order when more than one is active (`Liberonda_Privacy_Languages::ORDER`). The class is `Liberonda_Privacy_Multilingual_` plus the key.

### Integrations

| Group | Key and host (oldest version accepted) |
|---|---|
| Forms | `cf7` Contact Form 7 (5.4), `wpforms` WPForms (1.6), `ninja_forms` Ninja Forms (3.4), `fluentform` Fluent Forms (5.0), `forminator` Forminator (1.15), `formidable` Formidable Forms (5.0), `everest_forms` Everest Forms (1.6), `arforms` ARForms (1.6.5), `sureforms` SureForms (2.12.9), `jetpack_forms` Jetpack Forms, `liberonda-forms` Liberonda Forms (its API 1.0), `elementor` Elementor Pro, `gravity_forms` Gravity Forms (2.5), `custom` any other form |
| Newsletters | `mailpoet` MailPoet, `mc4wp` Mailchimp for WordPress (4.8), `newsletter` Newsletter (8.0), `fluentcrm` FluentCRM (lists only) |
| Shop | `woocommerce_checkout` (8.6; classic, block and pay-for-order), `woocommerce_register` |
| Accounts, comments | `ultimate_member` Ultimate Member (2.6), `registration` WordPress registration, `comments` comments and reviews |

The class is `Liberonda_Privacy_` plus the file name, for example `Liberonda_Privacy_Ninja_Forms`. `Liberonda_Privacy_Adapter` holds what form adapters share, `Liberonda_Privacy_WooCommerce_Blocks` the block checkout, `Liberonda_Privacy_Audience` what newsletter adapters share, `Liberonda_Privacy_WooCommerce_Shop` what the shop adapters share, `Liberonda_Privacy_WooCommerce_Order_Documents` the terms and the information on withdrawal attached to the order e-mail.

`Liberonda_Privacy_Liberonda_Forms` uses `liberonda_forms_extra_html` (boxes), `liberonda_forms_extra_errors` (missing ticks), `liberonda_forms_entry_meta` (snapshot kept with the message under `liberonda-privacy`: `submission`, `given_at`, `consents`) and `liberonda_forms_entry_created` (proof, at once or when the message leaves the quarantine). Ids of the boxes are `{instance}-lbp-{item}`, because a page can hold copies of a form. The consent fields of Liberonda Forms are recorded by Liberonda Forms itself through `Liberonda_Privacy_Records::log()` as `liberonda_forms_{form}_{key}`; `note()`, the check `liberonda_forms_twice` and `liberonda_forms_form_notices` (editor of Liberonda Forms) name the forms that ask the same thing twice.

---

## 4. Tables

All have the site prefix. Dates are in UTC, except `liberonda_privacy_consent_log`, which uses the time of the site as in 1.x.

| Table | Owner | Content |
|---|---|---|
| `liberonda_privacy_consent_log` | `Liberonda_Privacy_Logger` | Cookie choices: random id, categories, services (`allowed.~refused`; empty in rows older than 2.0.4), action, policy version, shortened IP, browser. Also `given_at` (UTC), `method` (`accept`, `refuse`, `close`, `preferences`, `embed`, `api`, `small`), `notice`, `page` (path only), `site`, `gpc`, `late`, `country`, `region`: a new column is one line in `Liberonda_Privacy_Logger::CONTEXT` |
| `liberonda_privacy_notices` | `Liberonda_Privacy_Notices` | Content of each notice shown (texts, services, purposes, colours) with its SHA-256 hash. Copies older than 90 days that no proof names are deleted, except the latest of each language |
| `liberonda_privacy_records` | `Liberonda_Privacy_Records` | Proofs: item and version, kind, purpose, action, exact text, documents with version and hash, place, order or entry, person as a pseudonym, language. `created_at` is when the row was written; `given_at` (NULL in all other rows) is when the person sent a form that was accepted later. `Liberonda_Privacy_Records::when()` gives the date that counts |
| `liberonda_privacy_requests` | `Liberonda_Privacy_Requests` | Requests and withdrawals: reference, type, status, channel, person, statement with hash, log, dates. `owed` holds the messages still to send (`OWES_RECEIPT`, `OWES_NOTICE`) |
| `liberonda_privacy_document_versions` | `Liberonda_Privacy_Documents` | Every version of every document per country (`''` is the general document) and language, with SHA-256 hash |
| `liberonda_privacy_scan` | `Liberonda_Privacy_Scanner` | What the scan found (`detail`, `missed`) and what the owner decided. Status: `new`, `resolved`, `ignored`, `gone`, `kept`, `aside` |
| `liberonda_privacy_notice_stats` | `Liberonda_Privacy_Notice_Stats` | Number per day and event (`visit`, `page`), 400 days, no personal data |
| `liberonda_privacy_open_cookie_db` | `Liberonda_Privacy_Cookie_Database` | Cookie descriptions. Ids that start with `local-` are not from the Open Cookie Database |

`liberonda_privacy_records.action`: `given`, `unconfirmed` (ticked by somebody who has not proved to read an address that had left; no consent until confirmed), `refused`, `shown`, `withdrawn`, `objected`, `lifted`.

Left by 1.x: `liberonda_privacy_form_consent_log` and `liberonda_privacy_terms_consent_log` are copied to `liberonda_privacy_records` in small steps and dropped 90 days after the copy. `liberonda_privacy_detections` and `liberonda_privacy_legal_prompts` are no longer used and stay until the plugin is deleted with its data.

---

## 5. Options

| Option | Content |
|---|---|
| `liberonda_privacy_general`, `liberonda_privacy_design`, `liberonda_privacy_profile`, `liberonda_privacy_setup`, `liberonda_privacy_requests`, `liberonda_privacy_captcha` | Setting groups; the fields are in `Liberonda_Privacy_Schema` and in the `liberonda_privacy_schema` filters of `Liberonda_Privacy_Requests`, `Liberonda_Privacy_Facts`, `Liberonda_Privacy_Captcha` and `Liberonda_Privacy_Order_Button` |
| `liberonda_privacy_texts` | The owner's texts: `{ locale: { key: text } }` |
| `liberonda_privacy_consents`, `liberonda_privacy_consents_history` | Consent boxes; versions replaced in the last 90 days, for forms still open or cached |
| `liberonda_privacy_services`, `liberonda_privacy_custom_services`, `liberonda_privacy_scripts` | Choices about services, the owner's services, custom snippets. The snippets run only while `general.advanced` is on |
| `liberonda_privacy_connections`, `liberonda_privacy_connections_twice` | Connected services `{ slug: { active, values } }`; pages where one of them was met a second time |
| `liberonda_privacy_languages` | Last list of languages given by the multilingual plugin, for the moments when it cannot answer yet |
| `liberonda_privacy_cross_domains` | Other sites that may load the banner |
| `liberonda_privacy_documents` | For each document: order, hidden sections, own sections and texts added to a section (`custom`), rewritten sentences (`phrases`, `{ locale: { built-in text: the owner's } }`). What differs in the version for a country is under `countries`, `{ code: … }` |
| `liberonda_privacy_editions` | Versions for single countries `{ code: { types, languages } }`; the code is `DE`, or `US-CA` for a state |
| `liberonda_privacy_geo` | Setting group: where the country comes from (`source`), what a visitor from a country with its own version sees (`suggest`) |
| `liberonda_privacy_captcha_secret`, `liberonda_privacy_captcha_state` | Secret key of the check against robots, never sent to a browser, shown or exported; mark of the keys that were tried, last failure |
| `liberonda_privacy_notices_known`, `liberonda_privacy_proofs_lost`, `liberonda_privacy_rewrite_errors` | Latest notices; choices refused by the register per day, thirty days; last ten failures of the rewriting |
| `liberonda_privacy_cookie_since` | When the sites of a network got a cookie of their own; 0 on a new site |
| `liberonda_privacy_advertising` | Setting group of the page "Advertising" |
| `liberonda_privacy_tcf_state`, `liberonda_privacy_gvl` | Verified number of the platform and chosen vendors, never exported; list of the vendors, not autoloaded |
| `liberonda_privacy_n_<end>_<md5>` | Counters of the limits. `<end>` is when the window ends. Written only by `Liberonda_Privacy_REST::hit()`, deleted every day |
| `liberonda_privacy_scan_state`, `liberonda_privacy_scan_weekly` | Progress of the scan with the result of each page; of the weekly look |
| `liberonda_privacy_first_visit`, `liberonda_privacy_theme_scripts`, `liberonda_privacy_server_cookies` | Last trial of a first visit; theme scripts that were released; last 20 cookies held back |
| `liberonda_privacy_caches_version`, `liberonda_privacy_caches_last` | Version whose caches were emptied; last result |
| `liberonda_privacy_cookie_db_loaded`, `liberonda_privacy_cookie_db_last_fetch` | Version of the plugin whose cookie list was loaded; date of the list, that of the file or of the last download |
| `liberonda_privacy_secret` | Signature key. Never exported, never shown |
| `liberonda_privacy_setup_offered` | The setup has been offered |
| `liberonda_privacy_db_version`, `liberonda_privacy_migrated_v2`, `liberonda_privacy_migrate_records` | State of the upgrade |

Export and import cover the options in `Liberonda_Privacy_REST::PORTABLE`. Options of 1.x (`liberonda_privacy_banner`, `liberonda_privacy_popup`, `liberonda_privacy_categories`, `liberonda_privacy_translations`, `liberonda_privacy_form_consent`, `liberonda_privacy_terms_consent`, `liberonda_privacy_blocker_rules`, `liberonda_privacy_cookie_policy`) are read once and left alone, so that a return to 1.x is possible.

Transients: `liberonda_privacy_open_setup`, `liberonda_privacy_cookie_db_failed`, `liberonda_privacy_captcha_down` (one minute), `liberonda_privacy_captcha_up` (five), `liberonda_privacy_tcf_<md5>` (vendors of the window, one day).

## 6. Meta

| Where | Key | Content |
|---|---|---|
| User | `liberonda_privacy_menu` | Order and hidden items of the plugin's menu |
| User | `_liberonda_privacy_verified_email` | Address the person has proved to read |
| User | `_liberonda_privacy_consent_privacy`, `_liberonda_privacy_consent_marketing`, `_liberonda_privacy_consent_date`, `_liberonda_privacy_consent_ip` | From 1.x; only exported and erased |
| Order | `_liberonda_privacy_consents` | Consents given at checkout |
| Order | `_liberonda_privacy_documents_sent` | Ids of the rows of `liberonda_privacy_document_versions` that reached the customer, separated by commas |
| Order | `_liberonda_privacy_delivered_at`, `_liberonda_privacy_withdrawal_request` | Delivery date; reference of the withdrawal |
| Product, product category | `_liberonda_privacy_withdrawal` | Reason why there is no right of withdrawal |

Order data is read and written through the WooCommerce order object, never through post meta.

---

## 7. REST

### `liberonda-privacy/v1`, administrators

`manage_options` and the WordPress REST nonce, through `Liberonda_Privacy_REST::admin()`.

| Route | Methods |
|---|---|
| `/settings`, `/settings/{group}` | GET; POST, DELETE (back to defaults) |
| `/texts`, `/pages`, `/menu` | GET, POST; GET; POST |
| `/export`, `/import` | GET; POST |
| `/services`, `/services/{slug}`, `/custom-services/{slug}` | GET; POST; PUT, DELETE |
| `/scripts` | GET, PUT (also needs `unfiltered_html` and the setting `advanced`) |
| `/connections`, `/connections/{slug}` | GET; PUT, DELETE (also need `unfiltered_html`) |
| `/advertising`; `/tcf`, `/tcf/refresh` | GET, POST; GET, POST, and POST |
| `/codes`, `/codes/menu` | GET; POST (also needs `edit_theme_options`) |
| `/scan`, `/scan/start`, `/scan/url`, `/scan/ingest`, `/scan/finish`, `/scan/findings/{id}` | GET; the others POST |
| `/first-visit`; `/first-visit/start`, `/first-visit/server`, `/first-visit/browser` | GET; POST. `/scan/start` accepts `size` (`quick`, `normal`, `all`) and `resume` |
| `/server-cookies`, `/notice-stats`, `/evidence`, `/report` | GET |
| `/cookie-log`, `/cookie-log/export`, `/cookie-log/notice/{id}` | GET |
| `/cross-domains` | GET, PUT |
| `/consents`, `/consents/preview` | GET, PUT; POST |
| `/records`, `/records/export`, `/records/withdraw` | GET; GET; POST |
| `/documents`, `/documents/{type}/preview`, `/documents/{type}/versions`, `/documents/{type}/versions/{id}` | GET |
| `/documents/{type}/publish`, `/documents/{type}/sections`, `/documents/{type}/texts` | POST |
| `/editions`, `/editions/{code}` | GET; PUT, DELETE |
| `/geo` | GET |
| `/checks`, `/checks/{id}/fix` | GET; POST |
| `/setup`, `/setup/apply` | GET; POST |
| `/captcha`, `/captcha/test` | GET, POST; POST |
| `/requests`, `/requests/{id}` | GET, POST; GET, POST, DELETE |
| `/withdrawal/exceptions` | GET, PUT |

### Public

Registered with `Liberonda_Privacy_REST::open()` and limited per address and hour. An IPv6 network of 64 bits counts as one address.

| Route | Rules |
|---|---|
| `POST liberonda-privacy/v1/consent` | Same origin, strict check of the body. Writes the log and sets the cookie again, because browsers shorten the life of cookies set by scripts |
| `POST liberonda-privacy/v1/seen` | `visit` or `page`: adds one to a daily number, answers 204 |
| `POST liberonda-privacy/v1/ui` | The same as `/consent`, tried when that one does not get through. A proof with `late` is accepted for seven days and sets no cookie |
| `GET liberonda-privacy/v1/consents/current` | Boxes of a place with a fresh signature, for cached pages |
| `POST liberonda-privacy/v1/where` | `{ n, country, region, by }`, never cached. The browser sends a random word `n` and believes only an answer that repeats it |
| `POST liberonda-privacy/v1/opt-out` | Same origin. Renews the cookie of the opt-out, stores nothing |
| `GET liberonda-privacy/v1/tcf/vendors` | The chosen vendors, the same for everybody, cacheable; 404 when the signal is off |
| `POST liberonda-privacy/v1/account/consent` | Logged-in person, own consents only; the nonce identifies the user |
| `GET liberonda-privacy/v1/consent-bridge`, `POST liberonda-privacy/v1/consent-bridge/log` | Only for the origins in `liberonda_privacy_cross_domains`. Still v1, because other sites embed the address |

There are no `admin-ajax.php` or `admin-post.php` actions. Public forms post to their own page and work without JavaScript.

---

## 8. Shortcodes, blocks, PHP functions

| Shortcode | Shows |
|---|---|
| `[liberonda_privacy_settings label="" class="" type="button\|link"]` | Opens the cookie preferences. A link to `#lbp-settings` or an element with the class `lbp-open` does the same |
| `[liberonda_privacy_link to="settings\|privacy\|cookie\|terms\|withdrawal\|requests" label="" type="link\|button" class=""]` | A link or button; nothing if the page does not exist |
| `[liberonda_privacy_links]` | All the links in a row. The setting `footer_links` prints it at the bottom of every page. For shops in Portugal that sell to consumers it ends with the electronic complaints book |
| `[liberonda_privacy_ad slot=""]`, `[liberonda_privacy_ad unit="" sizes="300x250"]` | An advert of the connected AdSense or Ad Manager account |
| `[liberonda_privacy_optout label="" type="link\|button" class=""]` | Opt-out of sale and sharing for the USA. A link to `#lbp-optout` or the class `lbp-optout` does the same |
| `[liberonda_privacy_cookie_table category=""]` | Table of the cookies in use |
| `[liberonda_privacy_document type="privacy\|cookie\|terms\|withdrawal" country="" lang=""]` | A document; with `country` always the version for that country |
| `[liberonda_privacy_consents form="" items=""]` | Consent boxes for a form without an adapter |
| `[liberonda_privacy_requests]`, `[liberonda_privacy_withdrawal]`, `[liberonda_privacy_account]` | Requests form, online withdrawal, privacy area |
| `[liberonda_privacy_withdrawal_link]` | Link to the online withdrawal |

Contact Form 7 tags: `[liberonda_privacy_consents]`, `[liberonda_privacy_consent item_id]`, and from 1.x `[liberonda_privacy_privacy_consent]` and `[liberonda_privacy_marketing_consent]`.

Blocks: `liberonda-privacy/link`, `liberonda-privacy/document`, `liberonda-privacy/requests`, `liberonda-privacy/withdrawal`, `liberonda-privacy/account`, `liberonda-privacy/optout`, and `liberonda-privacy/checkout-consents`, an inner block of the block checkout that the plugin places by itself.

The page of a document answers to `?liberonda_privacy_country=de` (`any` for the general version) and `?liberonda_privacy_lang=de_DE`.

`?liberonda_privacy_view=ui` serves the script of the notice, and with `&as=css` its style, when the normal files are refused.

Without a page of their own, the two forms answer at `?liberonda_privacy_view=requests` and `?liberonda_privacy_view=withdrawal`.

| Function | Use in a custom form |
|---|---|
| `liberonda_privacy_consents_html( $form )` | Markup of the boxes |
| `liberonda_privacy_consents_errors( $form, $values )` | Missing mandatory boxes as `{ id: message }` |
| `liberonda_privacy_consents_record( $form, $ctx, $values )` | Stores the proof |

WP-CLI: `wp liberonda-privacy status | checks | scan [--pages] | first-visit [--page=] | export | import <file> | purge-cache | log export --from --to`. `checks` ends with code 1 if something fails; `import` needs `--user`.

`Liberonda_Privacy_Consent::allowed()` and `Liberonda_Privacy_Consent::current()` read the visitor's choice in PHP. Use them only in answers that are never cached.

---

## 9. Hooks

Actions:

| Action | When |
|---|---|
| `liberonda_privacy_settings_updated`, `liberonda_privacy_services_updated`, `liberonda_privacy_consents_saved` | Something was saved. The first two also clear page caches |
| `liberonda_privacy_services_met` | A public page loads services by itself, not through `Liberonda_Privacy_Connections` or `Liberonda_Privacy_Scripts` (list of slugs) |
| `liberonda_privacy_consent_given`, `liberonda_privacy_consent_withdrawn` | A proof was written; adapters update their mailing lists. Not fired for a proof written late if the person decided or asked to stop since, or if it is older than the register keeps |
| `liberonda_privacy_consent_unconfirmed` | An address that had left was typed again; adapters may only ask it to confirm by e-mail |
| `liberonda_privacy_custom_form_recorded` | A form with `[liberonda_privacy_consents]` was sent |
| `liberonda_privacy_document_published`, `liberonda_privacy_setup_done` | |
| `liberonda_privacy_request_received`, `liberonda_privacy_request_status` | A request arrived from an identified person; its status changed |
| `liberonda_privacy_import` | Settings are being imported |
| `liberonda_privacy_register_endpoints`, `liberonda_privacy_deactivated` | Activation; deactivation |

Filters:

| Area | Filters |
|---|---|
| Settings and texts | `liberonda_privacy_multilingual_adapter`, `liberonda_privacy_schema`, `liberonda_privacy_texts_catalog`, `liberonda_privacy_visitor_texts`, `liberonda_privacy_page_url`, `liberonda_privacy_design_presets`, `liberonda_privacy_menu_badge` |
| Services and blocking | `liberonda_privacy_services_library`, `liberonda_privacy_connections_catalogue`, `liberonda_privacy_own_hosts`, `liberonda_privacy_blocker_runs`, `liberonda_privacy_block_dependent`, `liberonda_privacy_gate_script`, `liberonda_privacy_public_config`, `liberonda_privacy_used_categories`, `liberonda_privacy_scan_urls`, `liberonda_privacy_shared_host` (sites of a network that share a host), `liberonda_privacy_caches`, `liberonda_privacy_first_visit_urls`, `liberonda_privacy_containers` (elements where a script draws a map) |
| Consents | `liberonda_privacy_consent_context` (more columns of the register of choices), `liberonda_privacy_consent_must_confirm`, `liberonda_privacy_consents_for_location`, `liberonda_privacy_integrations`, `liberonda_privacy_custom_forms` |
| Documents | `liberonda_privacy_document_sections`, `liberonda_privacy_document_facts`, `liberonda_privacy_document_fingerprint`, `liberonda_privacy_dpf_valid` |
| Requests and withdrawal | `liberonda_privacy_request_due`, `liberonda_privacy_public_holidays`, `liberonda_privacy_order_delivered_at`, `liberonda_privacy_withdrawal_deadline`, `liberonda_privacy_vat_meta_keys`, `liberonda_privacy_order_document_emails` (ids of the WooCommerce e-mails that can carry the documents of the order) |
| Country | `liberonda_privacy_geo_location` (`{ country, region, by }`), `liberonda_privacy_geo_needed` (`true` when an extension needs `/where` in the browser) |
| Checks, setup, network | `liberonda_privacy_checks`, `liberonda_privacy_setup_services`, `liberonda_privacy_trust_proxy_headers` (off: the address of the connection is used. `true` for one proxy, or the number of proxies: the address is the one the first of them added at the right of `X-Forwarded-For`) |

Scheduled: `liberonda_privacy_scan_step` (next ten pages of the weekly look), `liberonda_privacy_daily_event` (retention of the three registers, reminders, end of the 1.x logs) and the single event `liberonda_privacy_withdrawal_deliver`, which sends the acknowledgement of a withdrawal if the first attempt was interrupted. `liberonda_privacy_withdrawal_retry` runs every hour while messages about withdrawals are owed, for seven days at most.

---

## 10. In the browser

| Global | Content |
|---|---|
| `liberondaPrivacy` | `open()`, `close()`, `get()`, `set( categories, action, services )`, `allowed( category or service )`, `reset()` |
| `liberondaPrivacyGate` | Inline, first script of the page: configuration, matching, restoring of blocked elements |
| `liberondaPrivacyOptout` | `open()`, `set( true or false )`, `opted()`, `denies()`: opt-out for the USA |
| `__gpp`, `__tcfapi` | Interfaces defined by the advertising industry, only when switched on |
| `liberondaPrivacyAdvertising`, `liberondaPrivacyGppConfig`, `Liberonda_Privacy_TCF`, `liberondaPrivacyLayer`, `liberondaPrivacyOptoutBlock`, `liberondaPrivacyConfig`, `liberondaPrivacyPreview`, `liberondaPrivacyDocs`, `liberondaPrivacyBoxes`, `liberondaPrivacyCaptcha`, `liberondaPrivacyDocumentBlock`, `liberondaPrivacyEditions`, `liberondaPrivacyEditionLinks`, `liberondaPrivacyLinkBlock`, `liberondaPrivacyProbe`, `liberondaPrivacyCheckoutBlock`, `liberondaPrivacyAdmin` | Data for one script each. Internal |

Events: `liberonda_privacy:consent` on `document` after every choice (`detail` is the content of the cookie); `liberonda_privacy_consent_update` in the `dataLayer` of Google tags; `wp_consent_type_defined` for the WP Consent API. Between frames of the admin interface: messages `liberonda_privacy:design`, `liberonda_privacy:ready`, `lbp-scan` and `lbp-first`.

### Cookie

For the choices there is one: `liberonda_privacy_consent`, `Path=/`, `SameSite=Lax`, `Secure` on HTTPS, 184 days by default, six calendar months, and never less.

```
{ "id": "…", "date": "…", "version": "1.0",
  "categories": { "necessary": true, "functional": false, "analytics": true, "marketing": false },
  "services": { "slug": false },
  "action": "accept_all | reject_all | custom" }
```

`services` holds the choice for every service that needs consent; a category is `true` only when none of its services was refused. If the encoded value grows beyond 3000 bytes, the list takes its short form: `"services": { "*": "allowed.allowed.~refused.refused" }`. PHP and JavaScript both read the two forms. The sites of a network in subdirectories use `liberonda_privacy_consent_<blog id>`. `localStorage.liberonda_privacy_unsent` holds one proof that could not be sent. A new `version` (`policy_version`) asks everybody again.

With the opt-out for the USA there is also `liberonda_privacy_optout` (`1` opted out, `0` a yes confirmed later; 395 days). In the storage of the browser: `liberonda_privacy_sent` (purchases already told), `liberonda_privacy_tcf`, and `liberonda_privacy_region` for the session.

### Blocking

1. `Liberonda_Privacy_Blocker` opens the innermost output buffer, so caches and optimisers receive a page that is already safe.
2. Whatever loads from a service that needs consent loses its address or type: scripts, frames, images, links, players, drawings, table backgrounds, `srcset`, `poster`, `srcdoc` (`Liberonda_Privacy_Blocker::LOADS`), and inline scripts that import a module from there. The originals go into `data-lbp-*` attributes (`Liberonda_Privacy_Blocker::MARKS`) signed with a key that changes with each page; the same attributes found in the content are removed.
   - Styles: `@import` and `@font-face` rules are cut into a style element of their own. Any other `url()` becomes `var(--lbp-…,none)`, and the variable gets its value after the choice. In a drawing the same holds for `fill`, `mask`, `filter` and similar (`Liberonda_Privacy_Blocker::PAINT`).
   - An import map with blocked names is written by `liberondaPrivacyGate.map()`, without those names until they are allowed.
   - Addresses are compared after they are read as browsers read them: final dot, backslashes, `https:host`, encoded characters, `<base href>`.
   - A page without known services comes out unchanged, apart from the gate.
   - The regular expressions of the blocker and of `gate.js` read text of strangers. At every character only one alternative may fit, or a short text can stop the browser. Tests repeat hostile pieces and measure the time. If a call fails because the text is too long, the whole style or script waits.
3. `gate.js` does the same for what scripts add later, also in shadow roots and in frames without an address, and stops `fetch`, `WebSocket`, `EventSource`, workers, fonts and forms sent by a script into a frame. It restores what the visitor allows, in the original order, also in copies of a `<template>` and in open shadow roots. Requests without an element are not sent again.
   A page sends `X-Liberonda-Privacy-Key` when something was blocked: the gate learns from it the key of content that arrives later. If the rewriting fails, `Liberonda_Privacy_Blocker::minimal()` still blocks with plain patterns. AMP pages go through `rewrite_amp()`, which removes instead of blocking.
4. Embeds show a notice of the same size (`.lbp-embed`), with "load once" and "always load".

On the owner's other sites nothing rewrites the page. Code written by hand there waits when it is marked `<script type="text/plain" data-lbp-key="bridge" data-lbp-service="slug" data-lbp-url="https://…">`.

Not touched: the admin area, feeds, REST, embeds, the customizer and page builder editors. A service first met on a public page is added to the list by itself when `detections` is on.

---

## 11. Rules for changes

- **A module does not read settings inside `init()`**: that closes the list of fields before the other modules have added theirs. Wait for the `init` of WordPress.
- **Evidence of the scan.** A cookie name of one to three characters proves no service, except `_ga`. What was in the browser before the scan is `aside`. Only two complete scans can say that something is gone.
- **A cookie held back on the server never changes the body of the page.**
- **`assets/public/optout-icon.svg` is the official icon of California** for "Your Privacy Choices": it is not redrawn or recoloured. Without the file the option is hidden.
- **`Liberonda_Privacy_Blocker::minimal()` reads attributes in order**, never by searching names in the text of a tag, and writes values with `htmlspecialchars()`.
- **A script never takes addresses, code or settings from an attribute of the page.** Authors can write `data-*`: the attribute holds at most a name, the data are printed by the server in a script.
- **An answer of the server never undoes a later choice.** Only an opt-out is sent to `/opt-out`; a proof stays in `liberonda_privacy_unsent` until the register has it, and one that arrives twice is stored once (`Liberonda_Privacy_Logger::has()`).
- **Same page for everybody.** No output that depends on the visitor's cookie. What differs is decided in the browser or in an uncached answer.
- **Languages are asked only to `Liberonda_Privacy_Languages`.** `current()` is the visitor's, `owner()` that of who runs the site. `get_locale()` and `determine_locale()` can be either on a translated site: only the screens for administrators use them. A language never says which country's law applies.
- **A document does not depend on the page that asks for it.** It is built inside `Liberonda_Privacy_Languages::in()`, and `Liberonda_Privacy_Facts::site()` reads the site in the language of the owner. Otherwise every visit in another language would write a new version (`multilingual-test.php`).
- **The country is a guess, and never changes the page.** PHP uses it only in answers that are never cached (`/where`, the registers). An unknown country means the general document and the strictest rules. Consent is asked in the same way everywhere: an owner in the EU, the EEA or the United Kingdom owes it to every visitor.
- **An edition adds, it does not replace.** Identity, governing law, tax periods and authority of the owner stay. `Liberonda_Privacy_Document_Reader` adds what the reader's country gives. A value not read in an official text is left out (`Liberonda_Privacy_National::BUYER`, `null`).
- **A law outside Europe is quoted only if its text was read** (`Liberonda_Privacy_World::LAWS`); of the others there is only the authority. Many bind only large companies, so the text says "where this law applies to us". A law with `from` counts by itself from that day. In a request, `data.place` is the edition the person was under, and can only make the deadline shorter.
- **For an order the country of the invoice decides,** not the address of the connection (`Liberonda_Privacy_Editions::place_of()`). An edition is named in a proof only if the person could read it: when editions are only offered, the proof has the general document.
- **What another plugin would translate once more is marked** with `Liberonda_Privacy_Languages::mark()`: the text shown must be the text in the proof.
- **Proofs are never edited.** A withdrawal is a new row. Only two things touch old rows: erasure of a person, which blanks IP, browser and account, and the retention period.
- **A proof written late takes its place by the day of the person** (`given_at`, UTC). Every question about the present state orders by `COALESCE( given_at, created_at )`; at the same second the late row loses. It never counts as proved, never undoes a later withdrawal, objection or request to stop (`Liberonda_Privacy_Requests::stops_after()`), and is deleted by its own date, so before the withdrawal that followed it.
- **What waits is a snapshot.** Between sending and acceptance an item can change or disappear: `Liberonda_Privacy_Records::snapshot()` keeps text, documents, version and language, `log_snapshot()` writes them with the same `submission`, each item once, and returns `''` if a part could not be written. Lists are only those the item had then and still has.
- **What was shown is signed.** A form sends the signed version and language of its texts, so the proof holds the text that was really on the page.
- **A consent can never be mandatory** and no box is pre-ticked. A privacy policy is information (`notice`), not something to accept.
- **An address in a form proves nothing.** Only somebody who is logged in and has verified the address (`Liberonda_Privacy_Account::is_verified()`) is put back on a list directly. Everybody else gets the confirmation e-mail of the host plugin, at most three a day; where the host cannot send one, nobody is added. The register says `unconfirmed` until the click, then a `given` row with the same text follows.
- **What a request says about itself is not trusted.** Whether it is a draft, a page of a form, a payment or an update is decided the way the host decides it, never from a field alone.
- **An accepted form always has its proof.** Limits refuse a form before it is accepted.
- **IP addresses are always shortened** before they are stored. The person in a proof is an HMAC of the e-mail address.
- **Closing the banner is stored as `reject_all` with the method `close`**: nobody said the word no.
- **What comes with a proof never enters the cookie.** `Liberonda_Privacy_Consent::context()` checks it apart from `validate()`.
- **The marks of another page prove nothing without its key.** Only the address of a known service is taken from them.
- **Who hides the banner with a content blocker is left alone** unless the owner switches on `general.persistent_notice`. Without an answer nothing that needs consent starts.
- **After an opt-out or the signal of the browser** the notice does not come back by itself, and a yes needs a second confirmation (`liberondaPrivacyOptout.denies()`).
- **The signal of IAB Europe never starts from settings or an import**, only from `POST /tcf` with a number found in the public list. The four categories are never translated into its purposes.
- **The page of an order carries no personal data for advertising**: numbers of the order only, and names of products only if the owner wants them.
- **No request to third parties** from the visitor's browser or from the server, except the news of the cookie list, downloaded when an administrator starts a scan and the list is older than 90 days, the lists of vendors and platforms of IAB Europe, taken by the server only while that signal is on, and the check against robots, if the owner switches it on.
- **The withdrawal form is public, so its sender is a stranger** unless a signed link or the account of the order says otherwise (`Liberonda_Privacy_Withdrawal::is_proven()`). A statement of a stranger is stored and acknowledged within limits, but does not change the status of the order or the quantities left, and the page never tells whether the order exists. Statements without an order have a list of their own (`Liberonda_Privacy_Requests::LOOSE`) and are deleted after the retention period, counted from the day they arrived.
- **The personal link of an order proves who is writing**, so a page prints it only for the logged-in customer or with the key of the order in the address (`Liberonda_Privacy_Withdrawal_Form::holds()`); the public order tracking page has the plain form. An order takes statements only while something is left, at most thirty a day, one at a time (`Liberonda_Privacy_Withdrawal::store()`).
- **The customer keeps the texts of the order.** The first e-mail about an order (`Liberonda_Privacy_WooCommerce_Order_Documents::EMAILS`) has one HTML file for the terms and one for the information on withdrawal, made from the stored version, never from the present text. The version is the one whose hash is in the proof of the order; without a proof, the one published last before the order. If the accepted page is not a document of the plugin, or a stored copy does not match its hash, nothing is attached and the message does not mention it. Later messages do not repeat the files, unless a newer version was accepted when paying or the owner sends the order again. Renewals carry none. The files are in a folder of the system's temporary directory with a random name, deleted when the message has left, at the end of the request and once a day. A failure is written in the WooCommerce log and never stops the message.
- **Every word of a document can be rewritten by the owner.** A text reaches a document only through `Liberonda_Privacy_Facts::t()`, `p()`, `h()`, `pick()` or, when it is not a pair of literals, `phrase()`. `documents-test.php` finds any word that does not. A rewritten sentence belongs to one document and one language and is stored under the built-in text: when that text changes, the sentence stops applying, and the editor and the check `own_texts` say so. An empty text removes the sentence; titles cannot be empty. Texts set by law are written while `Liberonda_Privacy_Facts::$law` is on, so that the editor warns.
- **What a stranger reads after a withdrawal is always the same.** `Liberonda_Privacy_Withdrawal::next_text()` speaks of products or services only when the sender is proven.
- **Complaints about data (`Liberonda_Privacy_Requests::COMPLAINT`) exist only for owners in the United Kingdom**, and there they are not a setting. The thirty days are for the acknowledgement, which leaves by itself when the person confirms the address; they are not longer at a weekend and cannot be extended.
- **A check never says that something is wrong when it cannot know.** `Liberonda_Privacy_Order_Button::CLEAR` lists whole texts per language; any other wording is to be read by a person.
- **An account owns an address only after it proved it** (`Liberonda_Privacy_Account::is_verified()`, `owner_of()`). Before that it sees no history of the address and changes no consent.
- **What a stranger typed goes into an e-mail only through `Liberonda_Privacy_Request_Mail::harmless()`** and has a maximum length.
- **The check against robots is required where it is on.** A form goes on without it only when the server itself finds that the service does not answer or refuses the keys, never because a browser says so. The keys count only after the administrator has tried them. WordPress runs some of its checks twice, so `Liberonda_Privacy_Captcha::check()` keeps its answer for the rest of the request. The service is contacted when a person starts to use the form and has allowed it.
- **What an owner types for a connected service ends up inside a script.** `Liberonda_Privacy_Connections::check()` accepts only values that match the whole pattern of the field and contain none of the characters of `UNSAFE`, also when they come from the database or from an import.
- **Code that waits is printed only if the page will be rewritten.** Snippets, connections and adverts ask `Liberonda_Privacy_Blocker::holds()` first. If the rewriting fails, `without_own()` takes that code out of the page.
- **An advert belongs to the connected account.** Authors can write `[liberonda_privacy_ad]`, so `Liberonda_Privacy_Ads` refuses an Ad Manager path whose network code is not the connected one (`Liberonda_Privacy_Ads::network()`).
- **Snippets of the owner depend on `general.advanced`**, off on a new site. While it is off they stay in the database, are not printed (`Liberonda_Privacy_Scripts::running()`) and cannot be changed. Only who has `unfiltered_html` can change the setting: `Liberonda_Privacy_REST` drops it from settings and imports and keeps it on a reset. `Liberonda_Privacy_Migrate::keep_scripts()` turns it on once, on sites that had snippets before 2.0.2 of the database. Connections, adverts and custom CSS do not depend on it.
- **A connection that is paused or removed becomes undecided** (`Liberonda_Privacy_Services::forget()`, only for services whose source is `connection`; those the owner listed by hand stay), never "switched off": if the site loads the service in another way, it must still wait.
- **The plugin must not slow the site down.** Options read on every page exist and are autoloaded (`Liberonda_Privacy_Core::install()` creates the empty ones). In the page nothing looks at the whole document again when something is added: `consent.js` and `gate.js` read only the new nodes. Lists and exports of the registers continue from the last row (`before`), never with a growing `OFFSET`; old rows are deleted in pieces.
- Escape late, prepare SQL, check capability and nonce, limit public routes with `Liberonda_Privacy_REST::throttle()`.
- PHP 7.4 syntax, tabs, `ABSPATH` guard in every file, comments only where the reason is not obvious.
- Accessibility: WCAG 2.2 AA, keyboard, visible focus, reduced motion.
- **The owner is responsible, and the plugin says so.** `Responsibility` (`src/admin/ui`) appears in the overview, on the documents page, before publishing and at the end of the setup, where it must be ticked. Never write that the plugin guarantees compliance. `README.md` and `readme.txt` have the same note.
- Texts are short and plain, in the interface as in the documents.

### How to add

- **An integration:** `includes/integrations/adapters/class-liberonda-privacy-<name>.php` with a class that extends `Liberonda_Privacy_Integration` (`Liberonda_Privacy_Adapter` for forms, `Liberonda_Privacy_Audience` for newsletters). Implement `key()`, `name()`, `available()` and `register()`; `forms()`, `lists()` with `standing()`, `add()`, `ask()` and `unsubscribe()` (`Liberonda_Privacy_Adapter::subscribe()` chooses between adding and asking; call `confirmed()` when the host reports the click), `group()` and `note()` when they apply. The file is found by itself. A box is placed with `key` or `key:*` for all forms, `key:12` for one.
- **A multilingual plugin:** a class that extends `Liberonda_Privacy_Multilingual` in `includes/multilingual/adapters/` and its key in `Liberonda_Privacy_Languages::ORDER`. `publish_page()` never replaces what the owner wrote. From another plugin: `liberonda_privacy_multilingual_adapter`.
- **A service:** one `$add( … )` in `includes/services/library.php`; the head of the file explains the fields. From another plugin: `liberonda_privacy_services_library`. `shares` names services that use the same addresses: the addresses count for the one that is active. Set `verified` only after a check against the vendor's own documentation.
- **The lists of countries:** `npm run geo` before a release, not at every change: each version adds five megabytes to the history. It downloads DB-IP Lite, checks the sums, some known addresses and the size, and writes `includes/geo/country.dat` and `region.dat`. The licence (CC BY 4.0) asks for the credit: `LICENSE-data.txt`, the panel, the privacy policy and `readme.txt`.
- **A rule for the readers of a country:** outside Europe in `Liberonda_Privacy_World::LAWS`; in Europe in `Liberonda_Privacy_National` (`BUYER`, `COOKIES`, `AGE`) with a value read in an official text, or in `Liberonda_Privacy_Document_Reader`.
- **The cookie list:** `npm run cookies` before a release. `includes/services/cookies.json` is built, do not edit it by hand: the entries of the Open Cookie Database are copied as they are, those with an id `local-…` only add names it does not have and are kept from one build to the next. `npm run cookies -- open.json more.json` adds another list; an entry that says only the service has no category and no description. Sites load the new file when `LIBERONDA_PRIVACY_VERSION` changes. `includes/services/cookies-license.txt` is the licence of the Open Cookie Database and must stay beside it.
- **A connection** (a service that needs only an ID): the service must be in the library. Add its slug to a file in `includes/services/connections/` with `group`, `fields`, `code`, `place`, `link` to the help page of the provider and, when the owner must know something, `note`. Each field has `label`, `example`, `pattern` and `find`, which takes the value from a pasted snippet. For a field with `options`, `find` is a list `{ option: expression }`, so that a pasted snippet also sets the region. `case` is `lower`, or `host` to change only the name of the server. The delimiter of the expressions is `~`. The code must be the one the provider documents, without `<noscript>`, comments, `document.write` or `document.currentScript`, because it runs later. `connections-test.php` and `connect.spec.js` check every entry. From another plugin: `liberonda_privacy_connections_catalogue`.
- **A check:** an id in `Liberonda_Privacy_Checks::CHECKS` and a method `check_<id>()`; `fix_<id>()` if it can be fixed automatically. From another plugin: `liberonda_privacy_checks`.
- **A setting:** a field in `Liberonda_Privacy_Schema`, or through `liberonda_privacy_schema`. Nothing else is needed to save and sanitise it.
- **A text for visitors:** an entry in `includes/i18n/texts.php` (or the `liberonda_privacy_texts_catalog` filter) with section, label, English and Italian. The owner can then change it in the settings.
- **A text of the documents:** Italian and English next to each other, `$f->t( 'Italiano', 'English' )`. Rewording one takes away the version of the owners who had changed it, so do it only when needed. A list whose items end with a semicolon goes through `Liberonda_Privacy_Facts::sentence()`.
- **A rule of one country:** in `Liberonda_Privacy_National`, never a condition on the country inside a document. Without a verified source leave the general text: the country is then missing from the constants and a check asks the owner to confirm.
- **A question about the business:** `Liberonda_Privacy_Setup::questions()`. The step `more` is for rare cases: the guided setup skips it, the documents page shows it under “Special cases”.
- **A text of the admin interface:** `__( 'English', 'liberonda-privacy' )`.
- After any of the last three: `npm run i18n`.

---

## 12. Build and tests

```
npm ci               # versions of package-lock.json, so that builds are identical
npm run build        # src/admin to assets/admin, consent.min.* and gate.min.js
npm run watch
npm run i18n         # needs GNU gettext and the test site
npm run cookies      # includes/services/cookies.json from the present Open Cookie Database
npm run geo          # includes/geo/*.dat from the present DB-IP Lite
npm run test:e2e     # all browser tests; add a file name for one of them
./build.sh           # dist/liberonda-privacy.zip
```

Test site (Docker project `lbp-test`):

```
tests/env/setup.sh   # WordPress, WooCommerce and the plugins to integrate
tests/env/seed.sh    # an Italian shop: products, payments, legal pages, both checkouts
```

- Site: http://localhost:8093, user `admin`, password `admin`. Another port: `LIBERONDA_PRIVACY_PORT`.
- E-mails: http://localhost:8095 (`LIBERONDA_PRIVACY_MAIL_PORT`). None leaves the machine.
- The repository is mounted read-only, so changes are live after a reload. `setup.sh` installs the other plugins without activating them.

```
# PHP: advertising, blocker, caches, captcha, checks, connections, consents, cookies, core, diagnosis, documents, editions, first-visit, forms, frontend, instructions, language, multilingual, liberonda-forms, order-documents, records, requests, scanner, services, setup, woocommerce
docker compose -f tests/env/docker-compose.yml exec -T cli \
  wp eval-file wp-content/plugins/liberonda-privacy/tests/php/consents-test.php
```

`tests/env/php.sh` runs them all. The suites can run at the same time, except `documents`, `editions`, `setup` and `order-documents`, which run one after the other: the first three delete every document version that appeared while they ran.

`tests/vectors/` has strings made with the reference libraries of the advertising signals. `tests/php/helpers.php` has the assertions; `tests/php/sandbox.php` keeps options in memory, so a test leaves the site as it was, and `liberonda_privacy_own_table()` gives it an empty table.

Browser tests are in `tests/e2e/` (advertising, banner, blocker, captcha, checkout, connect, countries, documents, fallback, forms, liberonda-forms, requests, scan) and use `@playwright/test`. The ARForms tests borrow one of its templates and are skipped where the plugin is not active, so also on GitHub: the plugin directory has closed its page (December 2026). Liberonda Forms is not in the directory yet: `LIBERONDA_PRIVACY_LIBERONDA_FORMS=<ZIP or folder> tests/env/setup.sh` installs it, and without it its tests are skipped. Run `npx playwright install chromium` once. Variables: `LIBERONDA_PRIVACY_URL`, `LIBERONDA_PRIVACY_MAIL`, `LIBERONDA_PRIVACY_SHOTS` (folder for screenshots).

### On GitHub

`checks.yml` runs on pull requests, on `master` and by hand. Each group of browser tests has a new site of its own. The same scripts work on this computer:

| Script | What it checks |
|---|---|
| `tools/version.mjs [tag]` | One version in the plugin header, `LIBERONDA_PRIVACY_VERSION`, the stable tag and the changelog of `readme.txt`. Prints the notes of the release |
| `tests/env/syntax.sh` | Syntax of the PHP files; the workflow runs it with the oldest and the newest PHP |
| `tests/env/php.sh` | All the PHP suites |
| `tests/env/translations.sh` | Every language is complete and its files are up to date |
| `tests/env/plugin-check.sh` | Plugin Check of WordPress on `dist/liberonda-privacy.zip` |

The host plugins are installed in their latest version, so the checks can fail after a change of theirs.

`release.yml` starts with a tag `v1.2.3`: it runs all the checks and publishes in the releases the very ZIP that passed them. To release: change the version in the three places, write the changelog, merge into `master`, then `git tag v1.2.3` and `git push origin v1.2.3`. It does not send anything to the plugin directory of WordPress. The actions are pinned to a commit; the comment beside it names the version.

---

## 13. Languages

- English and Italian texts for visitors are written side by side in the code.
- `Liberonda_Privacy_Language` looks for other languages in `languages/visitors/<language>.php`, as `{ English text: translation }`. Regional variants use the file of their language; without a translation the text appears in English.
- The language follows WordPress or the multilingual plugin of the site (`Liberonda_Privacy_Languages`). Publishing a document also puts it on the page of every other language.
- The admin interface uses the usual WordPress files, `languages/liberonda-privacy-<locale>.po`, `.mo` and `.json`.
- `languages/liberonda-privacy-<locale>.l10n.php` holds the same texts as the `.mo`. WordPress prefers it because PHP keeps it in memory: the `.mo` would be read again on every request. The i18n tool writes both.
- `tools/i18n.mjs` (`npm run i18n`) collects the texts and updates every language in its list `LANGUAGES`: Italian, German, French, Spanish, Dutch, Polish, Portuguese. All are complete.
- `npm run i18n -- check de` lists what is missing or wrong in a language. `export de` writes a work file to `dist/i18n/`, `import FILE` reads it back. Do not write in the built files by hand.
- `tools/visitor-texts.php` finds the visitors' texts in the code. `tools/fixed-wording.json` holds the words set by EU law, which are not translated freely.
- `includes/documents/withdrawal-instructions.php` holds the model instructions on withdrawal in the eight languages, word for word from EUR-Lex, and the two sentences that differ in the Italian Codice del consumo. It is a text of the law, slips included: it stays out of `languages/visitors/` and `i18n.mjs`, and nobody rewords or translates it in the code. Only the owner of a site can change it, for that site. When the law changes, take the new text from EUR-Lex and Normattiva and update the hashes in `instructions-test.php`. Other languages show it in English.
- A new language needs an entry in `LANGUAGES`, and its plural rule in `Liberonda_Privacy_Language::plural()` if it is not the usual one.

---

## 14. Known limits

- The check against robots is not added to the block checkout or to forms of other plugins, which have their own. If a reCAPTCHA key is deleted at Google, no token arrives and the server cannot tell why: people see the contact address.
- Elementor Pro and Gravity Forms are written against their public interfaces and not yet tested on the paid products. The paid ARForms is written against the hook names of the free one and not yet tested either.
- Without ajax, ARForms empties the fields to `0` when the server refuses a form. Ajax is its default.
- The law behind the documents, the deadlines and the wording is that of Italy and the EU. Public holidays are complete only for Italy; other countries use `liberonda_privacy_public_holidays`.
- The documents of an order are files that exist only while the e-mail is sent. A plugin that keeps messages in a queue and sends them in a later request must copy the attachments, or they are missing. Orders of a point of sale have no attachments.
- A complaint of the United Kingdom is acknowledged after the person has opened the link in the first e-mail. Those never confirmed stay in the register for thirty days: the owner has to look at them.
- The rules in `Liberonda_Privacy_National` were read in official sources in December 2026 and not checked by lawyers of each country. The extension of the guarantee after a repair (Directive (EU) 2024/1799) is written in full only for Italy; elsewhere the text says that the law may extend the period. Codes of conduct and the cancellation button for subscriptions of German law are not provided.
- The adapters for Liberonda Translate 2.1 and Polylang were tried on the real plugins. Those for WPML, Weglot, TranslatePress, qTranslate-XT and GTranslate are written against their public functions and not yet tried. With the free GTranslate the browser translates and the server never learns the language.
- One owner and one country of establishment per site. The versions for other countries add the rights of the readers; they are not documents for a second company.
- The country of an address is right most of the time, not always: VPNs, mobile networks and company networks can be elsewhere. The lists were not tried on 32-bit PHP. The headers of the content networks follow their documentation.
- Laws outside Europe were read in December 2026, some in archived copies, and not by lawyers of each country. The plugin does not know whether they bind the owner. Special duties are not covered: representatives, registrations, transfer procedures, the table of transmissions of Japan, separate consents of China and Korea, health data in Washington.
- For BE, BG, HR, CY, CZ, EE, GR, HU, LT and RO the national period of the guarantee was not read in an official text: their versions only say that the law of the country stays valid.
- FluentCRM can only ask people who receive nothing yet, so a subscriber who is not on a list is not added to it by a form. Mailchimp does not tell the site who confirmed: the proof stays `unconfirmed`. It also asks once per audience, so a box connected to several audiences sends several messages. Newsletter asks unsubscribed people only when its own setting for them allows it.
- `[liberonda_privacy_consents]` cannot notice a form sent without its hidden field. Code that handles the form should call `liberonda_privacy_consents_errors()`.
- `gate.js` cannot stop: `location` of a frame changed by a script, an address that a script computes and passes to `import()`, imports inside external module files, requests made by a worker other than the scripts it imports by name, `@import` inside a CSS file of the site, WebRTC and service workers. In Safari, images in a document made with `DOMParser` load when they are copied into the page. In Chrome, a background set through `element.style` loads if the script forces a layout in the same step.
- WordPress reads the `<title>` and the `<style>` of a drawing as plain text, browsers do not: an element hidden there is left to `gate.js`, which can come too late (a script in Firefox).
- What was blocked in a closed shadow root written in HTML (`<template shadowrootmode="closed">`) does not come back after the choice.
- Without the key of its page, content loaded later gets back frames, images and links, but not scripts, `srcset`, styles or backgrounds.
- Maps drawn by a script have a notice only where `Liberonda_Privacy_Blocker::CONTAINERS` names their element, and the page loads again after the choice.
- If the server cannot open its own address, the weekly look and the server half of the first visit do not work. The browser half does.
- PHP allows one `header_register_callback`: another plugin that uses it switches off `server_cookies`. Cookies added by the web server or a content network are out of reach.
- The cache plugins were tested with stand-ins only. The choice is not shared between subdomains.
- AMP and the cookie of subdirectory networks were not tried on real installations.
- The addresses in `<a ping>` are not held back.
- An own module that imports a blocked name fails, and runs only on the next page view after the choice.
- Cookies set by the server with an HTTP header cannot be held back by rewriting the page. Neither can what a browser extension or another domain does.
- WooCommerce does not know when a parcel was delivered. Without a date, the withdrawal period starts from the completed order plus a margin.
- Most services in the library have commonly observed cookie durations; `verified` marks those checked with the vendor.
- Connected services measure page views and what the provider's code finds by itself. Purchases are sent only to the services chosen in Advertising; other events of the shop are not. Reddit and Criteo purchases are left out, because their calls could not be confirmed.
- The codes of connected services were read in the documentation of the providers and run in tests with invented IDs, not with real accounts. For Mouseflow, Brevo Conversations, ActiveCampaign, GetResponse, X, Quora, Reddit, Outbrain, Amazon Ads, AdRoll and Teads the full code is not in a public page: it follows the provider's public script, its template for tag managers, or common use.
- The signal of IAB Europe needs the owner's own registration as a platform: the plugin has none, and no certification by Google. Without it, in the EEA, the United Kingdom and Switzerland, Google AdSense and Ad Manager show at most non-personalised or limited adverts; Teads, The Trade Desk and Outbrain also ask for that signal. Google Additional Consent and publisher restrictions are not provided.
- The signal for US exchanges covers sixteen states, not `usnat`, Maryland, Indiana, Kentucky and Rhode Island. No advertising signal or purchase was tried with a real account.
- A visitor whose browser sends the signal does not see the banner when the opt-out is on, so statistics stay off until they open the preferences.
- The transfer data (`dpf`) are a snapshot of the date in `dpf_checked`.
