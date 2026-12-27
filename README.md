# GGAIA 2027 theme

The WordPress theme behind the Global Generative AI Award site. It is a hand-built
theme with no page builder: templates print the design's own markup and class names,
and the design's CSS and JS files ship as they were written.

- Requires WordPress 6.5+, PHP 8.0+
- Depends on Advanced Custom Fields and Classic Editor
- Designed for pixel parity with the static design in `reference/design-pages/`

## File structure

```
ggaia-2027/
  style.css                 theme header and a reset only - no component rules
  functions.php             requires only
  front-page.php            home page composition
  page.php, index.php       default templates
  page-templates/           template-entry.php (the entry form), template-narrow.php
  single-winner.php         a winner profile, including the voices section
  archive-winner.php        the winners index
  taxonomy-cycle.php        a cycle archive
  single-award_category.php, archive-award_category.php
  parts/
    header/, footer/        site header, footer directory and legal row
    components/             banner, breadcrumb, winner card, voices, rubric,
                            key dates, route chooser, FAQ list, fee card, CTA
  inc/
    setup.php               theme supports, menus, image sizes
    tokens.php, tokens.generated.php   design tokens from tokens.json
    post-types.php          winner, award_category, faq, judging_criterion, key_date
    taxonomies.php          cycle, entry_route, faq_group + the cycle helpers
    fields.php              five ACF field groups plus the page banner group
    settings.php            Settings > Award cycle
    cycle.php               ggaia_cycle() and the key-date role override
    queries.php             the queries behind the home and archive sections
    rewrite.php             /ggaia-{year}.ics and /worksheet.txt
    assets.php              enqueueing, including the entry page assets
    admin.php               admin columns, filters, ordering
    entry.php               entry page routing, Stripe seam, validation, webhook
    submissions.php         the entries table, private PDFs, the Entries screen,
                            reconciliation
    audit.php               the activity log
    security.php            login rate limit, headers, enumeration, xml-rpc
    migrate-strings.php     one-time content clean-ups (preview wording, date roles)
    voice-media.php         ggaia_media_url(), the voice media migration
    shortcodes.php, template-tags.php, nav-walker.php, install.php
  assets/
    css/                    the design's own stylesheets, plus payment.css
                            and entry-confirm.css
    js/                     the design's entry.js, plus entry-submit.js,
                            entry-payment.js, entry-confirm.js
    img/, worksheet.txt
```

## Content types and where their values live

| Content | Where an editor changes it |
|---|---|
| Pages | Pages → the page. Body in the Classic Editor, lead in the Excerpt, banner kicker and search description in the "Page banner and search" box |
| Winners | Winners → a winner. Title, body, and the "Winner details" box (recognition, country, entrant type, summary, logo, and the voice fields) |
| Categories | Categories → a category. "Category details" box |
| FAQs | FAQs → a question. Answer and order in the box; the group is a term |
| Judging criteria | Judging → a criterion. Weight, description, order |
| Key dates | Key dates → a date. Date, label, highlight, order, and **what this date controls** |
| Cycle settings | Settings → Award cycle (cycle number, year, dates, fees, contact and notification addresses, entry page) |
| Cycle terms | Winners → Cycles (2023, 2024, 2025, 2026, 2027) |

## Winner archives and `-1` queries

The winners index, each cycle archive and the home winners grid load every matching
winner (`posts_per_page => -1`). That is intentional: the search box and cycle filter
in `filters.js` hide cards that are already in the page. Four cycles stay small. If
one cycle grows past a few hundred cards, revisit server pagination together with a
filter that no longer assumes the full set is in the DOM.

## Adding a cycle

1. Winners → Cycles → add the new year (for example 2028). Ordinals and the "Cycle N"
   labels derive from the terms, so nothing in code needs changing.
2. Settings → Award cycle: set the cycle number word, the year, the four dates, the
   fees and the entry page.
3. Key dates: add the rows for the new cycle and set **what this date controls** on
   entries open, early deadline, final deadline and winners announced. Those four
   roles are what the entry button, the calendar file, the entry form labels and the
   early-fee decision read.
4. Menus: point the cycle links at the new term if the design's menu names it.

## Adding a winner with voices media

1. Winners → Add winner. Title is the organization or person, exactly as the design
   prints it. The theme keeps the design's slug on save, so a repeated name across
   cycles does not become `-2`.
2. Fill the "Winner details" box, set the Cycle and the Entry route, and the featured
   image.
3. For a voice: turn on "In their own words", choose video or statement, then fill
   the person's name and role, upload the video (or paste a hosted URL), the poster
   frame, the captions, the transcript, and set the order in the voices row.
   The poster description is the alt text; leave it empty to use "person · role".

## The two single sources

**Fees.** Settings → Award cycle is the only place a fee is written. The form's
estimate (through `wp_localize_script`), the server-side total in
`ggaia_entry_total()` and the fee card all read those five values. Changing a fee
changes the page and the amount that would be charged together.

**Key dates.** The Key dates list is the only place a date is written. A row whose
"what this date controls" is set to entries open, early deadline, final deadline or
winners announced overrides the matching Settings field, and everything that depends
on a date reads `ggaia_cycle()`, which applies that override. The Settings fields are
only a fallback for a site whose list is empty. Dates are normalised to `Y-m-d` at
both boundaries, because ACF stores them as `Ymd`.

## Security model

Every write is checked for a capability and a nonce. The entry endpoint requires a
REST nonce, is rate limited per IP on two counters (twenty accepted submissions an hour
by default, and a higher ceiling of forty rejected attempts an hour, so a flood of bad
requests is counted without using up a real applicant's allowance), and validates every
field server-side with the same rules the browser applies: required organization fields,
one validated project list (fees and report counts come from that list, never from client
integers), the five answers and the summary present and inside their word limits per
project, a phone number with country code, a valid email and URL, a real category slug
matched to its entry route, and one PDF per project accepted only after checking its
bytes, its extension and its size. A hidden honeypot field travels with every real
submission, empty; a bot that fills every field it finds is refused. Uploaded PDFs live
**outside the served tree**. Set `GGAIA_ENTRIES_DIR` in `wp-config.php` to an absolute
path the web server cannot serve (on WAMP, that is typically outside `www`, for example
`D:/wamp64/ggaia-private-entries`). The `ggaia_entries_path` filter can supply the same
path. When unset, the theme tries a sibling of the WordPress directory named
`ggaia-private-entries` and refuses it when that location is still web-reachable. There
is no uploads fallback. Files use a random 32-character name and a gated download
handler that needs the capability and a per-entry, per-file nonce.
Payments use Stripe. By default the theme is test-mode only: keys come from
`GGAIA_STRIPE_TEST_SECRET` / `GGAIA_STRIPE_TEST_PUBLISHABLE` (or filters) and are
refused unless they start with `sk_test_` / `pk_test_`, amounts come from the stored
entry, and the webhook is authenticated by its signature and is idempotent. Live
events (`livemode: true`) are refused while live mode is off. **Go-live:** set
`define( 'GGAIA_STRIPE_LIVE', true );` in `wp-config.php`, put `sk_live_` / `pk_live_`
keys in those same constants, replace `GGAIA_STRIPE_WEBHOOK_SECRET` with the live
endpoint’s `whsec_` signing secret (and `GGAIA_STRIPE_WEBHOOK_SECRET_PREVIOUS` if
rotating), tick **Take payments for entries** in Settings → Award cycle, and point
the live Stripe webhook at the same endpoint. The `ggaia_stripe_enable` filter can
override the checkbox; missing keys still keep the paid path off. **Newsletter:** set
`GGAIA_MAILERLITE_API_TOKEN` and `GGAIA_MAILERLITE_GROUP_ID` in `wp-config.php`
(never in the database or the repo), then tick **Offer newsletter signup on the entry
form** in Settings → Award cycle. Without both constants the checkbox stays hidden.
The `ggaia_mailerlite_enable` filter can override the switch. MailerLite runs after
the entry is stored and never blocks submission. Leaving live keys in place with `GGAIA_STRIPE_LIVE` off logs a
security line (at most once an hour) and shows an admin notice. **Deploy:** ship the
PHP theme together with `assets/js/entry-submit.js` and `assets/js/entry-payment.js`;
a server that gets new PHP without those JS files refuses every submission. Enqueued
URLs already use `filemtime`, so browsers pick up changed JS once the files are on
disk. Client IP for rate limits comes from `REMOTE_ADDR` unless that address is
listed in `GGAIA_TRUSTED_PROXIES` (comma-separated IPs or CIDRs, or the
`ggaia_trusted_proxies` filter); only then are `X-Forwarded-For` /
`CF-Connecting-IP` consulted. The admin has a login rate limiter, closed
enumeration, disabled XML-RPC and application passwords, and a small set of
security headers. The theme does not send a Content-Security-Policy (set that at
the host or CDN; when Stripe payments are on, allow `https://js.stripe.com` and
Stripe’s API). Nothing in the theme writes SQL without `prepare()`.

Counter rate limits (`ggaia_counter_add` / `ggaia_counter_refund`) rely on InnoDB
transactions and are not covered by the unit suite (no database stub). Confirm on
the server that `wp_ggaia_counters` is InnoDB after deploy.

## Tests

The theme ships a dependency-free unit suite: plain PHP, no composer, no PHPUnit,
no WordPress install and no database. WordPress functions the code under test
touches are stubbed in `tests/wp-stubs.php`, and those stubs are marked as such.

Run it from the theme directory:

    php tests/run.php        (or: sh tests/run.sh)

It prints one line per test with pass or fail, a final count, and exits non-zero if
anything failed. The same command runs as the `unit-tests` job in the CI workflow
(`reference/ci/phpcs.yml`).

What it covers: the fee total for one project, additional projects, the
three-project package and the feedback report; the early/standard decision at
23:58, 23:59:59 and 00:00:30 GMT with a site timezone that is not UTC; the entry
window before, at and after both deadlines; the phone rules including a dotted
number and one without a country code; the word limits exactly at the limit and one
over; the cycle ordinal and lead sentence for the first five cycles and a sixth;
ACF's `Ymd` dates normalised to `Y-m-d`; ICS folding at 75 octets including a
multi-byte character on the boundary; and the upload name, size, type and header
checks against a real PDF and a renamed PHP file.

## Deploying

1. Build the zip from `wp-content/themes`: `zip -qr ggaia-2027.zip ggaia-2027`.
2. In wp-admin: Appearance → Themes → Add Theme → Upload Theme, choose the zip.
3. Click **Install Now** and wait for the page to come back (about 15 seconds).
4. Because the theme is already installed, WordPress offers **"Replace installed with
   uploaded"**. Click it and wait about 45 seconds.
5. Confirm the version actually changed: fetch
   `/wp-content/themes/ggaia-2027/style.css` and read the `Version:` line. The host
   proxy caches that file, so add a cache-busting query string. Do not trust the
   admin's success message alone.
6. Run the smoke test.

## Smoke test

`reference/smoke/smoke.mjs` checks the 50 known URLs, the deliberate 404, PHP
warnings, the five entry steps and the absence of preview markers, and with
credentials it also creates and deletes a test entry through the admin.

```
npm i puppeteer
node reference/smoke/smoke.mjs https://staging3.generativeaiawards.com
SMOKE_USER=... SMOKE_PASS=... node reference/smoke/smoke.mjs https://generativeaiawards.com
```

One line per check; exit code 1 on any failure.

## Coding standards

`phpcs.xml.dist` configures PHPCS with the WordPress standard. The CI workflow that
runs it is at `reference/ci/phpcs.yml` - copy it to `.github/workflows/` to enable.
Locally:

```
composer global require squizlabs/php_codesniffer wp-coding-standards/wpcs
phpcs --standard=wp-content/themes/ggaia-2027/phpcs.xml.dist wp-content/themes/ggaia-2027
```
