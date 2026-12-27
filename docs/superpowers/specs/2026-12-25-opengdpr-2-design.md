# OpenGDPR 2.0 — design

## Intent

A shop owner who knows nothing about the GDPR installs
it, confirms a handful of facts, and ends up with a correct banner, real legal
documents, correct checkboxes on every form and checkout, and a record they can
show to an authority. Everything runs inside the site: no account, no cloud,
no paid tier.

The owner of the project delegated the decisions. Everything below marked
**Call** was decided by the implementer, not by the owner.

### What was wrong in 1.6

- The site owner has to know what to ask for. The wizard asks eight screens of
  questions and then hands over a prompt to paste into an AI, not a document.
- Whether scripts are blocked was decided in PHP from the visitor's cookie. With
  a page cache, one visitor's "accept" was served to everyone else.
- Static `<script src>` tags were neutralised by a MutationObserver, which is
  too late for many of them.
- Only four hard-coded checkboxes; block-checkout links were rebuilt with
  regular expressions over the DOM and rendered badly.
- "EU only" was a setting with no implementation. Google Consent Mode missing.
- Interface: 21 stock WordPress settings screens over four top-level menus.

### Goals

1. From activation to a compliant site in minutes, without legal knowledge.
2. Every text, colour, position, and order that visitors see is editable
   visually, with a live preview.
3. Consent items are data: create any checkbox, put it anywhere.
4. Cache-safe blocking. The HTML is identical for every visitor.
5. Complete Italian and English, both interface and documents.

### Non-goals

Legal advice; IAB TCF certification; cloud scanning; a paid tier.

### Anti-goals

Nagging admin notices; dark patterns in the banner; claims of "100% compliance";
a mandatory "I accept the privacy policy" presented as if it were consent.

## Approaches considered

1. **Polish 1.6 in place.** Cheapest; keeps the four hard-coded checkboxes and
   the visitor-dependent HTML, which are the actual problems.
2. **New core on the existing plugin (chosen).** Same slug, class prefix,
   tables and options, with a migration. Replace the consent, form, checkout,
   document and admin layers.
3. **Separate new plugin.** Cleanest code, but abandons existing installations.

## Platform

WordPress 6.5+, PHP 7.4+. Class prefix `WPOG_`, text domain `wp-opengdpr`.
Admin app: React from WordPress (`wp-element`), written in JSX, bundled with
esbuild; sources in `app/src`, output committed in `build/`. No runtime CDN.

## Data model

Options (all through `WPOG_Settings`, all described by `WPOG_Schema`):

| Option | Content |
|---|---|
| `wpog_general` | behaviour of the cookie module |
| `wpog_design` | visual tokens for banner, preferences, launcher, checkboxes |
| `wpog_texts` | `{ locale: { key: text } }` visitor-facing text overrides |
| `wpog_profile` | facts about the business and site, used by the documents |
| `wpog_services` | `{ key: { active, category, source, note } }` services in use |
| `wpog_custom_services` | user-defined services, same shape as the library |
| `wpog_consents` | ordered list of consent items |
| `wpog_scripts` | user snippets |
| `wpog_documents` | `{ type: { page_id, version, published_at, extra } }` |
| `wpog_setup` | setup progress |

Tables: `wpog_consent_log` (cookie choices, kept), `wpog_records` (every other
consent, new), `wpog_requests` (data-subject and withdrawal requests, new),
`wpog_document_versions` (immutable snapshots, new), `wpog_scan` (scan
findings, new). Old form/terms logs are copied into `wpog_records` once.

### Consent item

```json
{
  "id": "newsletter",
  "title": "Newsletter",
  "kind": "notice | consent | agreement | declaration",
  "purpose": "privacy | terms | marketing | profiling | third_party | age | special | custom",
  "display": "checkbox | text",
  "required": false,
  "label": { "it_IT": "Vorrei ricevere novità. [Informativa privacy](privacy)", "en_US": "…" },
  "help":  { "it_IT": "" },
  "error": { "it_IT": "" },
  "locations": [ "woocommerce_checkout", "cf7:*", "wpforms:12" ],
  "conditions": { "audience": "all | guest | logged", "product_cats": [], "countries": [] },
  "connect": [ { "provider": "mailpoet", "list": "3" } ],
  "link_mode": "tab | modal",
  "active": true,
  "version": 1
}
```

- `kind: consent` can never be required: consent must be free (art. 7(4)).
  The sanitiser enforces it, and the editor explains why.
- `kind: notice` with `display: text` is the correct way to present a privacy
  notice; a required acknowledgement checkbox stays available.
- Labels are **not HTML**. Links use `[text](target)` with target `privacy`,
  `cookie`, `terms`, `withdrawal` or a URL. `WPOG_Label::segments()` turns a
  label into `[ {text, href?} ]`, from which PHP and React build real elements.
  No renderer ever parses HTML again; this is the fix for the checkout links.
- `version` increases when the meaning changes (label or kind).

### Service library

`includes/services/library.php` returns an array keyed by slug:

```php
'google-analytics' => array(
  'name' => 'Google Analytics 4', 'provider' => 'Google Ireland Ltd.',
  'country' => 'IE', 'transfer' => 'US', 'dpf' => true,
  'category' => 'analytics',
  'purpose' => array( 'it' => '…', 'en' => '…' ),
  'privacy_url' => 'https://…',
  'domains'  => array( 'google-analytics.com', 'googletagmanager.com/gtag/js' ),
  'inline'   => array( 'gtag(' ),
  'plugins'  => array( 'google-site-kit/google-site-kit.php' ),
  'cookies'  => array( array( 'name' => '_ga', 'duration' => '2 years', 'type' => 'http' ) ),
  'embed'    => false,
)
```

The library drives blocking, scanning, the cookie policy, the privacy policy
and embed placeholders, so a service is described once.

## Modules and contracts

| Module | Public surface |
|---|---|
| Settings | `WPOG_Settings::get/update/text`, `WPOG_Schema::sanitize( $group, $in )` |
| Services | `WPOG_Services::library/active/match_url/match_inline/activate` |
| Blocker | rewrites the final HTML; client restores on consent |
| Frontend | banner, preferences, launcher; events `wpog:consent`, `window.WPOG` |
| Signals | Google Consent Mode v2, WP Consent API, GPC |
| Consents | `WPOG_Consents::all/for_location/save`, `WPOG_Label` |
| Renderer | `WPOG_Consent_Renderer::html( $location, $ctx )`, `::validate( $location, $posted, $ctx )`, `::record( … )` |
| Integrations | one adapter per plugin, extending `WPOG_Integration` |
| Records | `WPOG_Records::log/query/withdraw/for_subject` |
| Scanner | `WPOG_Scanner::plan/scan_url/ingest/finish` |
| Documents | `WPOG_Documents::render( $type, $locale )`, `publish`, `versions` |
| Requests | public form, deadlines, export/erasure, order withdrawal |
| Checks | `WPOG_Checks::run()` → list with status, reason, fix action |
| Setup | `WPOG_Setup::detect/apply` |
| REST | `wpog/v2/*`, `manage_options`, used only by the admin app |

### Cache-safe blocking

The server blocks every active service in every category except `necessary`, for
every visitor. It never reads the consent cookie. A small inline head script
reads the cookie in the browser and restores what is allowed. The nonce is
dropped from the public consent log endpoint (it expires in cached pages);
origin check, strict payload validation and rate limiting replace it.

### Setup

Detects: site name, address, email, WooCommerce data, language, active plugins,
existing legal pages, services found by the scan. Then shows what it found and
asks only for what is missing. "Finish" creates or updates the pages, activates
services, creates the consent items and their placements, and enables the
banner. Every step can be redone later and nothing is lost by leaving midway.

### Admin interface

It lives inside wp-admin: one top-level menu with a real submenu page for each
section (Overview, Banner & design, Cookies & services, Consents, Documents,
Requests, Records, Settings). Each page has its own URL, keeps the WordPress
sidebar and admin bar, and works with the browser's back button. There is no
separate platform and no full-screen takeover. What changes is the content of
the pages: a modern component set instead of settings tables. The order and
visibility of the submenu entries can be changed.

## Testing

`tests/env` builds a disposable site with WooCommerce and the supported form
and newsletter plugins. PHP tests run in WordPress through WP-CLI
(`tests/php`); browser scenarios use Playwright (`tests/e2e`).
