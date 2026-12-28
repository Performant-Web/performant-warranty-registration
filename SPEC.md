# SPEC: Performant Warranty Registration

<!-- This file moves to a public repo. Facts about other plugins only: nothing about the companies behind them, and nothing about our plans. -->

| Field | Value |
| --- | --- |
| Slug | `performant-warranty-registration` (free on WordPress.org when checked 2026-12-25; recheck before submission) |
| Status | approved 2026-12-25 |
| Category | business-sites |
| Last updated | 2026-12-25 |
| Minimum versions | WordPress 6.8, PHP 8.0 (factory `research/PRODUCTION_PROFILE.md`) |
| Research | factory `research/performant-warranty-registration.md` (figures of 2026-12-25), rechecked in §4 and §16 |
| Taste and defaults | factory [`design-guidance.md`](https://github.com/Performant-Web/factory/blob/main/design-guidance.md) |
| Prefix | `perfwarranty_` (options, hooks, table); REST `performant-warranty/v1`; namespace `Performant\WarrantyRegistration`; CLI `wp performant-warranty` |

## 1. One-liner

Let customers register what they bought. You keep a searchable list and a CSV export on your own site, and nothing is sent anywhere.

(129 characters.)

## 2. The problem and who has it

A maker of equipment or building products wants buyers to register the product (model, serial number, purchase date, dealer) so a warranty claim can be checked later. Today that is a contact form whose emails pile up in an inbox, or a spreadsheet kept by hand. Nobody can search it, and the personal data in it has no way to be exported or erased on request.

| User | Job they hire it for | How they'll judge it |
| --- | --- | --- |
| Manufacturer or distributor (site owner) | Collect registrations on their own site, find one by serial number or email, export the list | Puts the form on a page in minutes, finds a serial in seconds, bots don't fill the list |
| Customer | Register a product they bought | One short form, a confirmation, no account |
| Support or sales person | Check whether a serial was registered, by whom and when | Opens the list, types the serial, sees the row |
| Site owner's privacy contact | Answer a data request | Uses WordPress's own Export and Erase Personal Data tools and they cover this plugin |

## 3. Evidence: the pains we fix

The category has no plugin with more than 70 installs (§4), so there are no low-star reviews to quote; the research found none (research file, "What users complain about"). Each pain below is therefore a failure mode of the job itself, taken from the research's build notes and from STANDARDS, not a quoted complaint. We say so rather than invent quotes.

| # | Pain | Source | Our answer |
| --- | --- | --- | --- |
| P1 | A public form attracts bots and fake serials, and the list fills with junk | research, "What it takes to build" (spam) | Honeypot and per-visitor rate limit; no CAPTCHA service (F2) |
| P2 | Customer data sits in the site with no way to export or erase it on request | research (personal data); STANDARDS §5.4 | WordPress exporter and eraser registered; suggested privacy text (F7) |
| P3 | The same serial is registered twice, or mistyped, and the store can't tell | research (duplicates and typos) | Duplicates are flagged for the owner, never blocked silently (F3) |
| P4 | A CSV opened in a spreadsheet runs a formula planted in a cell | research (export) | Cells starting `=`, `+`, `-`, `@`, tab or carriage return are made text (F5) |
| P5 | The form breaks behind a page cache because the nonce expired | research (caching) | The form page is identical for every visitor and carries no nonce or per-visitor value (F1) |
| P6 | The store emails registrants things they didn't ask for | research (could go wrong) | Only a receipt for the registration the person just made; never marketing (F4) |

## 4. Competitors and our angle

Public facts only. Figures are from the WordPress.org API and plugin pages read 2026-12-25.

| Plugin | Active installs | Last updated | Rating | Does well | Falls short |
| --- | --- | --- | --- | --- | --- |
| [ClaimPress: Warranty, Return, Refund, Exchange & RMA for WooCommerce](https://wordpress.org/plugins/claimpress-warranty-refunds-returns-for-woocommerce/) | 70 | 2026-12-20 | 100% (3 ratings) | Warranty terms per product, claims, serial numbers with duplicate detection, customer portal | Needs WooCommerce; built around claims and returns, not a registration form on any site |
| [Digital Warranty Card Generator](https://wordpress.org/plugins/digital-warranty-card-generator/) | 40 | 2026-11-26 | 100% (1 rating) | Makes a PDF warranty card | Generates a card; its description lists no registration form, list or export |
| [Return Refund and Exchange For WooCommerce](https://wordpress.org/plugins/woo-refund-and-exchange-lite/) | 4,000+ | 2026-11-12 | 94% (124 ratings; 7 are 1–2★) | Returns and exchanges | A returns tool; a different job |
| [Serial Codes Generator and Validator](https://wordpress.org/plugins/serial-codes-generator-and-validator/) | 700 | 2026-12-23 | 92% (13 ratings) | Generates and checks codes | Checks codes; does not collect registrations |

**Our angle in one sentence:** a registration form and a searchable list that work on any WordPress site, with the personal-data tools built in and no outside service.

**Parity with the closest competitor's free version.** The closest in job is ClaimPress (read 2026-12-25: its description, FAQ and setup guide). Its warranty, claim, return and paid-plan features are a different job; the rows that overlap a registration are below.

| Their free version | Ours (v0.1 / later / not doing) | Where |
| --- | --- | --- |
| Serial number or IMEI field with duplicate detection | v0.1: serial field; duplicates flagged | F1, F3 |
| Notification email to the store | v0.1: off until the owner switches it on, with the address | F4 |
| Confirmation email to the customer | v0.1: on by default, can be switched off | F4 |
| A page where a customer files something without an account | v0.1: the registration page, no account | F1 |
| Works with WooCommerce orders (HPOS) | v0.1: optional order number, linked when WooCommerce is active; works without it | F6 |
| Warranty length per product, expiry dates | later | §7 |
| Paid warranty plans, upsells | not doing | §7 |
| Claims, RMA, returns, exchanges, refunds | not doing (a different job) | §7 |
| Photo or video proof, file uploads | later (uploads are a privacy and storage risk) | §7 |
| PDF warranty card or certificate | later | §7 |
| Analytics | later | §7 |

**v0.2 rows** (the later rows above, written out; the v0.1 rows stay as they are):

| Their free version | Ours | Where |
| --- | --- | --- |
| Warranty length per product, expiry dates | **v0.2:** length in months per model (and a default), expiry worked out from the purchase date and shown to the owner; no reminders | F9 |
| PDF warranty card or certificate | **v0.2:** a printable certificate page for the owner (browser print or "save as PDF"); a generated PDF file is not in v0.2 | F10 |
| Analytics | **v0.2:** counts on our own screen, from our own table; no outside service | F11 |
| Photo or video proof, file uploads | not in v0.2 (storage and new personal data; see the PR's "Decisions for Mike") | |

## 5. Search keywords

| Field | Value |
| --- | --- |
| Head keyword phrase (in the name) | warranty registration |
| Tags (up to 5) | warranty registration, product registration, serial number, registration form, warranty |
| Other phrases for the readme | register a product, serial number registration, product registration form, warranty list, export registrations to CSV |

How these were chosen: the research's seed searches (`product registration form wordpress`, `warranty registration form`, `serial number registration plugin`); no search volumes were measured.

## 6. Must never

On top of STANDARDS.md §1. Each is tested (§12).

1. **Send data to any outside service.** No registration, count or email address leaves the site except through the site's own mail to the people named in F4. (Test: the outbound-request logger sees nothing during every flow.)
2. **Send marketing or any other email to registrants.** The only email a registrant gets is the receipt for the registration they just made.
3. **Delete a registration automatically.** No expiry job, no retention timer. Rows go only by the owner's delete, a bulk delete, WordPress's eraser, or uninstall (F7, §14).
4. **Set a cookie or use browser storage.** Not for the form, the rate limit or the receipt.
5. **Block a customer silently.** A flagged duplicate or a held registration still shows the customer the normal confirmation; the owner sees the flag. A rate-limited visitor sees a plain message saying to try again later.
6. **Export a spreadsheet formula.** Every CSV cell is escaped (F5).
7. **Store the visitor's IP address or user agent in a registration.** The rate limit keeps only a keyed hash that expires within an hour.
8. **Require an account, WooCommerce, Dealer Locator or any other plugin.**
9. **Show one registration to another visitor.** Nothing a visitor submits is displayed publicly; the list is administrators only.

## 7. Scope

All of it free.

| Capability | In v0.1 |
| --- | --- |
| Registration form as a block and as a shortcode `[performant_warranty_form]` | Yes |
| Fields: model, serial number, purchase date, dealer, name, email, phone (optional), order number (optional) | Yes; fixed set, each can be hidden except model, serial, purchase date, name and email |
| Dealer as a text box, or a choice from Dealer Locator when it is active | Yes |
| Searchable list (model, serial, name, email, dealer), filter by status, sort | Yes |
| Status: `registered`, `needs_review`, `void`; owner changes it | Yes |
| Duplicate-serial flag | Yes |
| CSV export (all, or the current filter) | Yes |
| Receipt to the customer; notice to the owner (off until switched on) | Yes |
| Personal-data exporter, eraser, suggested privacy text | Yes |
| Honeypot and rate limit | Yes |
| Optional WooCommerce order link | Yes |
| Delete one or many registrations | Yes |
| Works behind a page cache | Yes |

**In v0.2** (all free; each fits §6, needs no outside connection, no dependency and no new personal data):

| Capability | In v0.2 |
| --- | --- |
| **v0.2** Warranty length per model, with a default; expiry date and "active / expired" shown on the detail screen, the list and the CSV | Yes (F9) |
| **v0.2** Printable certificate for one registration, opened by the owner | Yes (F10) |
| **v0.2** Insights: registrations per month, per status, top models | Yes (F11) |

Still later, and not written into this SPEC until Mike decides: reminders before expiry (they contact registrants, §6.2), a list of valid serials to check against (needs a new table), file uploads, a generated PDF file, claim handling.

**Not doing (v1), and why:**
- Warranty length, expiry dates and reminders, PDF certificates, a list of valid serials to check against, claim handling: need decisions about terms and about contacting registrants; later.
- File uploads (proof of purchase): storage and privacy risk; later.
- Address fields: the smallest useful data set is kept (a warranty check needs who, what, when and where bought).
- CAPTCHA services and any outside spam check: STANDARDS N4.
- Marketing email, newsletter sign-up, CRM push: §6.
- Automatic deletion: §6; the owner chooses.
- Custom fields and a form builder: a fixed form is cheaper to keep up and test.

## 8. User flows and acceptance criteria

Code lives in namespace `Performant\WarrantyRegistration` under `src/`; the front-end script under `assets/`. The list below uses the field limits: model 120 characters, serial 80, dealer 160, name 120, email 190, phone 40, order number 40. All text is trimmed and sanitised; the purchase date is a real calendar date, not in the future, and not before 1990-01-01.

**F1 Register a product (the form).** Components: `Form\Block`, `Form\Shortcode`, `Form\Renderer`, `Form\Submit`, `Registration\Validator`. The form is plain HTML posting to `admin-post.php` (action `perfwarranty_submit`, logged-out allowed). JavaScript is an enhancement that sends the same fields to the REST route and shows the answer in place. The markup is the same for every visitor and contains no nonce, no timestamp and no per-visitor value, so a full-page cache can store it. Success and error messages are in the markup, hidden; the redirect after a no-JavaScript post returns to the same page with `#perfwarranty-done` or `#perfwarranty-error`, and CSS `:target` shows the message (`#perfwarranty-later` when the rate limit turned the visitor away). Each field has a hidden hint, `perfwarranty-error-<field>`. When a page has more than one form, the n-th form (n ≥ 2) adds `-<n>` to every id (`#perfwarranty-done-2`, `perfwarranty-error-model-2`) and posts its number in `perfwarranty_instance`, so the redirect returns to that form's own message. It also holds a required checkbox with the owner's privacy wording (default text: "I agree that my details are stored by this site to record my warranty registration."), and the time it was ticked is stored.
- [ ] Given the form on a page, when a visitor fills every required field with valid values and submits, then one row is stored with status `registered`, the visitor sees the success message, and the page URL gains `#perfwarranty-done` when JavaScript is off.
- [ ] Given a required field is empty, or the email is invalid, or the date is in the future or not a date, when submitted, then nothing is stored and the visitor sees which field to fix (server-side; the browser's own checks are an extra).
- [ ] Given a value longer than its limit, when submitted, then nothing is stored and the message names the field.
- [ ] Given a field the owner hid, when its value is posted anyway, then it is ignored and not stored.
- [ ] Given the page is served from a full-page cache (the test fetches it twice and compares), when a visitor submits, then it succeeds on the cached copy.
- [ ] Given the page is saved with the form twice, when submitted, then each form posts to its own handler and one row is stored.
- [ ] Given JavaScript is off, when the visitor submits, then the same result as with JavaScript, by redirect.
- [ ] Given the privacy checkbox is not ticked, when submitted, then nothing is stored.
- [ ] Given a logged-in visitor, when submitting, then nothing about their account is stored.
- Edge cases: the same email registers 20 products (all stored, within the rate limit); a name with emoji or right-to-left text is stored and shown; a serial of `' OR 1=1 --` is stored as text.

**F2 Spam protection.** Components: `Spam\Guard`. A hidden honeypot field (named so a password manager skips it) and a rate limit. The rate limit keeps a counter in a transient keyed by `hash_hmac('sha256', ip, wp_salt())` (never the address), expiring after one hour. Defaults, adjustable with filters: 5 registrations per visitor per hour and 200 per site per hour.
- [ ] Given the honeypot field is filled, when submitted, then no row is stored, the visitor sees the normal success message, and the owner's status screen counts one "turned away" this hour.
- [ ] Given a visitor has made 5 registrations in the last hour, when they submit a sixth, then nothing is stored and the message says to try again later.
- [ ] Given the site-wide limit is reached, when any visitor submits, then the same message appears and the status screen shows the limit was hit.
- [ ] Given behind a proxy, when `X-Forwarded-For` is sent by a visitor, then it is ignored unless the owner's `perfwarranty_trusted_proxy_header` filter names that header.
- [ ] Given the table holds the row cap (F8), when a visitor submits, then nothing is stored and the owner sees the cap on the status screen.
- Edge cases: two visitors behind one office address share a limit (documented in the FAQ); the transient counter never reaches the database as a personal value.

**F3 Duplicates and review.** Components: `Registration\Repository`, `Registration\Validator`. A serial is compared by its key: trimmed, upper-cased, with spaces and dashes removed.
- [ ] Given a stored row with serial `ab-123 4` for model X, when another registration has serial `AB1234` for model X, then the new row is stored with status `needs_review` and the visitor sees the normal success message.
- [ ] Given the same serial for a different model, when registered, then it is not flagged.
- [ ] Given a `needs_review` row, when the owner sets it to `registered` or `void`, then the status changes, the time is stored, and the row no longer shows as flagged.
- [ ] Given the list, when filtered by `needs_review`, then only those rows appear, and each shows the other row with the same key.

**F4 Emails.** Components: `Mail\Receipt`, `Mail\OwnerNotice`. Both use `wp_mail()`, plain text, no tracking pixel, no link except the owner's own site address.
- [ ] Given the receipt is on (the default), when a registration is stored, then the registrant gets one email containing what they entered and the registration date; nothing else is added.
- [ ] Given a flagged duplicate, when stored, then the receipt is still sent.
- [ ] Given the receipt is switched off, when stored, then no email goes to the registrant.
- [ ] Given the owner notice is off (the default), when stored, then no email goes to the owner. The owner sees the switch and the address field on the plugin's main screen (STANDARDS N13) and what the email would say.
- [ ] Given the notice is on with an address, when stored, then one email goes to that address with the registration's fields and a link to its screen in the admin.
- [ ] Given `wp_mail()` fails, when sending, then the row is kept, and the status screen shows "an email failed" with the error (STANDARDS N10).
- [ ] Given a honeypot or rate-limited submission, when it is turned away, then no email is sent.
- Edge cases: a registrant's name containing a line break cannot add an email header (the value is stripped of newlines before it is used in a subject or header); a name of `<script>` is plain text in the body.

**F5 List, search, status, export.** Components: `Admin\ListScreen`, `Admin\DetailScreen`, `Export\Csv`, `Export\CellEscaper`. One submenu: Tools → Warranty Registrations. Capability `manage_options`.
- [ ] Given 30 rows, when the owner opens the list, then it shows 25 rows per page with model, serial, name, email, dealer, purchase date, status and registration date, newest first, with its empty state when there are none ("No registrations yet" and how to add the form).
- [ ] Given a search term, when the owner searches, then rows match on exact serial key, or a begins-with on email, name or model, and the match is by index (no full-table scan; §10).
- [ ] Given a row, when the owner opens it, then every field shows, with the flag, the status control, and Delete.
- [ ] Given selected rows, when the owner chooses Delete, then a confirmation shows the number, and on confirming the rows are gone.
- [ ] Given a filter and a search, when the owner presses Export CSV, then the file holds every matching row (not only the page shown), with a header row, UTF-8, the columns in the list plus phone, order number, privacy-checkbox time and status time.
- [ ] Given a cell value starting with `=`, `+`, `-`, `@`, a tab or a carriage return, when exported, then it is prefixed with a single quote so a spreadsheet reads text. A phone beginning `+` therefore exports as `'+...`; this is documented in the FAQ.
- [ ] Given 100,000 rows, when exporting, then the file streams in batches of 500 rows by id with no file written to disk and memory flat (§10).
- [ ] Given a user without `manage_options`, when they open the screen or call the export, then the answer is 403 and no data is returned. The export action also checks a nonce.
- [ ] Given a name that is `"><img src=x onerror=alert(1)>`, when the list or detail shows it, then it appears as text.

**F6 Optional links: Dealer Locator and WooCommerce orders.** Components: `Links\DealerLocator`, `Links\Orders`.
- [x] Given Dealer Locator is active with dealers (up to 500), when the form shows the dealer field, then it is a choice of those dealers plus "Other" with a text box; the row stores the dealer's name and its id.
- [x] Given Dealer Locator is not active, or has more than 500 dealers, when the form shows the dealer field, then it is a text box only.
- [ ] Given a stored dealer id whose dealer was later deleted, when the owner opens the row, then the name stored on the row shows and no error.
- [ ] Given WooCommerce is active and the owner shows the order number field, when a registration includes a number that matches an order, then the detail screen links to that order and the list marks it; a number that matches nothing is stored as typed and is not an error.
- [ ] Given WooCommerce is not active, when the form shows, then there is no order number field, and no error.
- [ ] Given HPOS on or off, when the link is made, then it works through WooCommerce's own order functions, with no direct query of order tables.
- Edge cases: the customer enters someone else's order number: nothing about the order is shown to the visitor; only the owner sees the link.

**F7 Privacy: export, erase, policy text.** Components: `Privacy\Exporter`, `Privacy\Eraser` (through C13). Matched by email address, case-insensitive, 50 rows per page.
- [ ] Given a registration for `a@example.com`, when an administrator runs Tools → Export Personal Data for that address, then the file has a "Product registrations" group with every field of each row.
- [ ] Given the same address, when they run Erase Personal Data, then those rows are deleted and the message says how many were removed.
- [ ] Given no rows for the address, when either tool runs, then it reports nothing found and no error.
- [ ] Given more than 50 rows for one address, when either tool runs, then it pages and finishes.
- [ ] Given the Privacy Policy guide page, when it loads, then it suggests text saying what the plugin stores, that it stays on the site, and that registrations are kept until the owner deletes them.

**F8 Status screen and limits.** Components: `Status\Header`, `Registration\Table`. The plugin's main screen opens with a status header (green, amber, red) from CORE C3.
- [ ] Given the table is missing or the wrong version, when the screen opens, then it is red with the cause and a "Repair" action that runs the migration.
- [ ] Given the last email failed, or the row cap is reached, or the rate limit was hit this hour, when the screen opens, then it is amber with the cause and fix.
- [ ] Given the table holds 100,000 rows (the default cap, adjustable by `perfwarranty_row_cap`), when a registration arrives, then it is refused as in F2.
- [ ] Given the form is not on any published page or post, when the screen opens, then it says so and shows the shortcode to copy. (Checked by a bounded search for the block and shortcode in published content, run when the owner opens the screen, at most 200 posts.)
- [ ] Given a healthy install, when the screen opens, then it is green and shows: registrations today, this month, in total, and flagged.

**F9 Warranty length and expiry (v0.2).** Components: `Warranty\Terms`, `Admin\TermsForm`. The owner sets a length in whole months (1 to 120) for a model, and an optional default for every other model. Rules live in the existing option `perfwarranty_settings` under `warranty_terms` (at most 200 rules; model matched trimmed and case-insensitive, exact). The expiry is worked out when shown: purchase date plus the months, clamped to the month's last day (31 Jan + 1 month = 28 Feb). Nothing about it is stored on a registration, so changing a rule changes every row at once, and no row is rewritten. Nothing is sent, scheduled or deleted when a warranty expires. The form does not show the expiry to the visitor (§6.9 and the receipt stays as F4 defines it). The editor is on the plugin's main screen, in the same place as the email switches, with `manage_options` and a nonce.
- [ ] Given a rule of 24 months for model `X100` and a row for `x100 ` bought 2025-03-31, when the owner opens the row, then it shows the expiry 2027-03-31 and "Active" or "Expired" against today's date in the site's timezone.
- [ ] Given a purchase on 2024-01-31 and a rule of 1 month, when shown, then the expiry is 2024-02-29.
- [ ] Given a model with no rule and a default of 12 months, when shown, then the default applies; with neither, the screen shows "No warranty length set" and no error.
- [ ] Given the owner saves a length of 0, 121, a fraction, text, or a 201st rule, when saved, then nothing is saved and the message names the problem.
- [ ] Given the list, when it shows, then each row has an expiry cell computed from the rules; the list's search, order and queries are the same as in F5 (no new query per row).
- [ ] Given a CSV export, when it runs, then it has two more columns, expiry and warranty state, written through `Export\CellEscaper`.
- [ ] Given a user without `manage_options`, when they post the rules, then the answer is 403 and nothing is saved.
- [ ] Given the rules are never set, when any screen opens, then it looks and behaves as in v0.1.
- Empty state: the editor shows "No warranty lengths yet" and what a rule does. Error state: a save that fails keeps the old rules and says so.
- Edge cases: a model name with right-to-left text or emoji; a purchase date on 29 February; a rule changed after rows exist (rows follow the new rule); the expiry date passes at midnight in a non-UTC timezone.

**F10 Printable certificate (v0.2).** Components: `Admin\Certificate`. A button "Print certificate" on the detail screen opens one admin-only page for that registration: the site name, the model, serial, purchase date, dealer, registrant's name, registration date and, when F9 gives one, the expiry. The page has a print stylesheet; the owner prints it or saves it as a PDF with the browser. No PDF is made by us, and no file is written. It is never sent to the registrant and never reachable by a visitor.
- [ ] Given a row, when the owner opens its certificate, then every value above shows as text, and the page carries only our own style (no outside font, image or script).
- [ ] Given a row with a name of `"><img src=x onerror=alert(1)>`, when the certificate shows, then it appears as text.
- [ ] Given a user without `manage_options`, or a logged-out visitor, when they request the certificate URL, then the answer is 403 and no data is returned; the action checks a nonce.
- [ ] Given an id that does not exist, when requested, then the owner sees "Registration not found" and no error.
- [ ] Given a row with no warranty length set, when the certificate shows, then the expiry line is left out.
- Empty and error states: as for the detail screen (C3). Edge cases: the longest values in every field wrap and do not run off the page; a row whose dealer was deleted prints the stored name.

**F11 Insights (v0.2).** Components: `Status\Insights`. A section on the plugin's main screen under the status header, for administrators only: registrations per month for the last 12 months, the count per status, and the ten most registered models. Counts only; no name, email or serial appears. The result is kept for one hour in a transient with a "Refresh" action, so opening the screen repeatedly costs no query.
- [ ] Given rows over 14 months, when the owner opens the main screen, then the month counts cover the last 12 months in the site's timezone, and the status counts add up to the total.
- [ ] Given the top models, when shown, then it lists at most ten, ties broken by name, and each model is output as text.
- [ ] Given no rows, when the section opens, then it shows "Nothing to count yet" and no error.
- [ ] Given the cached result is under an hour old, when the screen opens, then no insight query runs; "Refresh" runs it again.
- [ ] Given a user without `manage_options`, when they call the refresh action, then the answer is 403 and the nonce is checked.
- [ ] Given every flow of this feature, when it runs, then the outbound-request logger sees nothing.
- Error state: when a query fails, the section says so and the rest of the screen still loads.

## 9. Design

- **Components** (16, one job each; CORE C1–C14 excluded):
  1. `Registration\Table`: schema, creation and repair through C12.
  2. `Registration\Repository`: insert, find, search, count, delete, status change; all SQL prepared.
  3. `Registration\Validator`: field rules, limits, serial key, date check.
  4. `Form\Renderer`: the form markup and its hidden messages.
  5. `Form\Block`: block registration (`block.json`, dynamic, no build output stored in the database).
  6. `Form\Shortcode`: `[performant_warranty_form]`.
  7. `Form\Submit`: the `admin-post.php` handler and the REST route; one code path.
  8. `Spam\Guard`: honeypot and rate limit.
  9. `Mail\Receipt`: the customer's email.
  10. `Mail\OwnerNotice`: the owner's email, off until switched on.
  11. `Admin\ListScreen`: list table, search, filters, bulk delete, the main-screen switches.
  12. `Admin\DetailScreen`: one row, status change, flag, links.
  13. `Export\Csv`, with `Export\CellEscaper`: the streamed export and its escaping.
  14. `Privacy\Exporter` and `Privacy\Eraser`, with the policy text.
  15. `Links\DealerLocator` and `Links\Orders`: the two optional reads, each a no-op when its plugin is missing.
  16. `Status\Header`: the status checks of F8.
- **Data.** One custom table `{prefix}perfwarranty_registrations`: `id` bigint unsigned auto-increment primary key; `created_gmt` datetime; `status` varchar(20); `status_gmt` datetime; `model` varchar(120); `serial` varchar(80); `serial_key` varchar(80); `purchase_date` date; `dealer_name` varchar(160); `dealer_id` bigint unsigned null; `order_ref` varchar(40) null; `name` varchar(120); `email` varchar(190); `phone` varchar(40) null; `ack_gmt` datetime. Indexes: `serial_key` plus `model` (the duplicate check and search), `name` (the begins-with search on name), `model` (the begins-with search on model), `email`, `status` plus `created_gmt` (the list filter and order). Each text index is at most 120 characters (480 bytes in utf8mb4), under the 767-byte limit on any InnoDB row format. Row cap 100,000. No IP address, no user agent, no user id.

| Setting / stored data | Where stored | Default | Removed on uninstall? |
| --- | --- | --- | --- |
| Registrations | the custom table | none | Yes, unless "keep data" is ticked |
| Settings: hidden fields, privacy checkbox text, receipt on, owner notice on and its address, success message | one option `perfwarranty_settings`, autoload off | receipt on; owner notice off; all fields shown | Yes, unless "keep data" |
| "Keep data on uninstall" | option `perfwarranty_keep_data` | off | Yes |
| Table version | option `perfwarranty_db_version`, autoload off | | Yes |
| Rate-limit counters | transients, one hour | | Yes |
| Counters for "turned away" and the last mail error | transient or option, bounded to the last hour and last error | | Yes |
| One-off message after a failed save on the main screen or the warranty editor: `perfwarranty_settings_error_<user id>`, `perfwarranty_terms_error_<user id>` | transients, 60 seconds | | Yes |
| Warranty lengths (v0.2) | inside `perfwarranty_settings`, key `warranty_terms` | no rules | Yes, unless "keep data" |
| Insights result (v0.2) | transient `perfwarranty_insights`, one hour | | Yes |

- **Other classes in the code, and where they sit.** `Core\Settings` is CORE C2 (the settings registry); `Admin\Diagnostics` is CORE C8; `Lifecycle` is CORE C12; `Privacy\PolicyText` is CORE C13's policy text; `Plugin`, `Requirements` and `Autoloader` are CORE C1. `Admin\ListTable` (the table) and `Admin\SettingsPanel` (the switches and text on the main screen) are parts of component 11.
- **v0.2 components** (continuing the list above; each has one job): 17. `Warranty\Terms`: read, validate and apply the length rules, work out the expiry. 18. `Admin\TermsForm`: the editor and its save action on the main screen. 19. `Admin\Certificate`: the printable page for one row. 20. `Status\Insights`: the counts of F11.
- **v0.2 data.** No new table, column or index, and no migration. Rules go in the existing option `perfwarranty_settings` (key `warranty_terms`). The insights result is one transient, `perfwarranty_insights`, one hour, aggregate numbers only, removed on uninstall with the other transients. New filter: `perfwarranty_insights_ttl`. New admin-post actions: `perfwarranty_save_terms`, `perfwarranty_certificate`, `perfwarranty_refresh_insights`, each with `manage_options` and a nonce.

- **Hooks and REST.** `POST /performant-warranty/v1/registrations`: public by design (visitors are not logged in), so it has no capability or nonce; the permission callback is explicit (`__return_true`, with a comment) and the guards of F2 and the validation of F1 apply. Its error shape is C4's. No other route. The export and delete actions use `admin-post.php` or the list screen with `manage_options` and a nonce. Actions: `perfwarranty_registered( $id )` after storing. Filters: `perfwarranty_row_cap`, `perfwarranty_rate_limit_visitor`, `perfwarranty_rate_limit_site`, `perfwarranty_trusted_proxy_header`, `perfwarranty_statuses`, `perfwarranty_receipt_message`, `perfwarranty_export_columns`. These names are a public API (STANDARDS N7).
- **Admin UI.** One submenu, Tools → Warranty Registrations (STANDARDS N2), with a main screen (status header, the two email switches, the list) and a detail screen. Empty, loading and error states from C3. No notice outside our screen, no dashboard widget.
- **Component → flows map.**

| Component (path) | Flows (§8) | Roles |
| --- | --- | --- |
| `src/Form/*` | F1, F6 | visitor (logged out), customer (subscriber), administrator |
| `src/Spam/Guard` | F2 | visitor |
| `src/Registration/*` | F1, F3, F5, F7, F8 | visitor, administrator |
| `src/Mail/*` | F4 | visitor, administrator |
| `src/Admin/*` | F3, F4, F5, F8 | administrator, editor (must be refused) |
| `src/Export/*` | F5 | administrator, editor (must be refused) |
| `src/Privacy/*` | F7 | administrator |
| `src/Links/*` | F6 | visitor, administrator |
| `src/Status/Header` | F8 | administrator |

## 10. Performance budget

Ceilings are starting points. The developer confirms them on the first measurement and a change to a number is a SPEC change (§15 question 1).

| Context | Budget | How measured |
| --- | --- | --- |
| Front-end page without the form (active vs inactive) | +0 queries, 0 bytes of our code (PR gate); time recorded, judged nightly | QUALITY.md §5 |
| Page with the form | +1 query (the settings option, autoload off) when Dealer Locator is absent; +2 when present; our script and style load only on a page that has the form; no outside request | query count and request log on the form page |
| The submit request (the product's job) | ≤ 12 queries and ≤ 150 ms of our code, not counting `wp_mail()` | a test on that request, small and large fixture |
| Our admin list on 100,000 rows | ≤ 12 queries, every search by an index, ≤ 300 ms | the large fixture, nightly for time |
| CSV export of 100,000 rows | batches of 500, no temp file, memory growth under 10 MB between the first and last batch | the large fixture |
| Background work | none; there is no scheduled job | no cron event is registered (a test) |

**v0.2 budget lines:**

| Context | Budget | How measured |
| --- | --- | --- |
| Front-end pages, with or without the form | unchanged from the rows above: v0.2 adds +0 queries and 0 bytes to any front-end page, because nothing in v0.2 runs there | the same query count and request log |
| Our admin list on 100,000 rows with expiry cells | no more queries than v0.1's 12 (the rules come from the settings option already loaded); ≤ 300 ms | the large fixture |
| Main screen with Insights, cache cold, 100,000 rows | ≤ 5 extra queries, each by an index, ≤ 500 ms; with the cache warm, 0 extra queries | the large fixture |
| Certificate page | ≤ 4 queries | a test on that request |
| Background work | still none; the one-hour transient expires by itself, no cron event | the no-cron test |

## 11. Compatibility

- Versions: `research/PRODUCTION_PROFILE.md` floors (WordPress 6.8, PHP 8.0) and matrix.
- Runs alongside: the conflict set, page caches (the form is cache-safe, F1), Dealer Locator (F6), WooCommerce (F6), WPForms and similar plugins (independent), Elementor and Oxygen (through the shortcode), block themes.
- Multisite: supported. Each site has its own table, created on activation and by `wp_initialize_site`, removed when the site is deleted (core's `wpmu_drop_tables` filter, `Lifecycle::drop_tables`) and on uninstall. A network admin sees no combined list in v0.1.
- Block editor: the block. Classic editor, Elementor, Oxygen: the shortcode. Widgets: a shortcode in a text widget works; no widget of our own.
- WooCommerce: optional; HPOS and block checkout declared compatible; it only reads orders through WooCommerce's functions.

## 12. Tests that prove it

| Pain # / flow # | Test (type, file) | Passes when |
| --- | --- | --- |
| P1, F2 | PHPUnit `GuardTest`; Playwright `spam.spec` | honeypot, both limits, proxy header ignored, no IP stored |
| P2, F7 | PHPUnit `PrivacyTest` | exporter and eraser output, paging, empty case, policy text |
| P3, F3 | PHPUnit `DuplicateTest` | key rule, model rule, status changes |
| P4, F5 | PHPUnit `CellEscaperTest`, `CsvTest` | each leading character, tab, CR, phone case, header row, filter applied |
| P5, F1 | Playwright `cache.spec` | the page served twice is byte-identical; a submit on the cached copy works |
| P6, F4 | PHPUnit `MailTest` | receipt content, off switches, header injection, failure recorded |
| F1 | PHPUnit `ValidatorTest`, `SubmitTest`; Playwright `form.spec` (JS on and off) | every F1 criterion |
| F5 | Playwright `list.spec`, `permissions.spec`; PHPUnit `RepositoryTest` | search by index, bulk delete, 403 for editor and subscriber, nonce |
| F6 | PHPUnit `LinksTest`; Playwright `links.spec` | with and without each plugin; deleted dealer; HPOS on and off |
| F8 | PHPUnit `StatusTest`, `LifecycleTest` | each status row; cap; repair |
| §6.1 and §6.4 | org suite: outbound-request logger and cookie check | none during any flow |
| §6.3 | PHPUnit `NoAutoDeleteTest` | no scheduled event; nothing deletes rows over time |
| §14 | upgrade suite; leftover scan | table and options gone after uninstall; kept when "keep data" |

**v0.2 tests:**

| Flow | Test (type, file) | Passes when |
| --- | --- | --- |
| F9 | PHPUnit `TermsTest` | month-end clamp, 29 February, case-insensitive model, default, no rule, bounds 1 to 120, 200-rule cap, timezone at midnight |
| F9 | PHPUnit `CsvTest` (extended); Playwright `list.spec` (extended) | the two columns, escaped; the expiry cell; 403 on save for an editor |
| F10 | PHPUnit `CertificateTest`; Playwright `certificate.spec` | all values as text, 403 for editor and visitor, nonce, missing id, no outside request |
| F11 | PHPUnit `InsightsTest` | 12-month window, status sum, top ten and ties, empty state, cache and refresh, 403 |
| §6.1, §6.2, §6.3 | org suite and `NoAutoDeleteTest` (re-run) | still no outside request, no extra email, no scheduled event, with v0.2 on |
| §14 | upgrade suite (v0.1 to v0.2) | no migration runs, rows unchanged, transient gone after uninstall |


Edge cases to test: empty list; 100,000 rows; a visitor with JavaScript off; two forms on one page; a form in a cached page; a registration with the maximum length in every field; right-to-left text; an editor and a subscriber calling the export; multisite activation on a new site; Dealer Locator deactivated after rows were stored; WooCommerce deactivated; `wp_mail` failing; clock in a non-UTC timezone near midnight (the purchase date is a date, not a time).

## 13. Privacy, security and outside connections

- **External requests: none.** No feature calls any outside service. Readme "External services" says so. Email goes through the site's own `wp_mail()`: the receipt to the registrant and, if switched on, the notice to the address the owner set.
- **Personal data stored:** name, email, phone (if shown), model, serial number, purchase date, dealer, order number, the time the privacy box was ticked. In the site's own database only. Kept until the owner deletes it (§6.3). Registered with the WordPress exporter and eraser by email address (F7), and described in the suggested privacy policy text.
- **Security:** the public route and the `admin-post` action accept only the declared fields, validate and sanitise each (F1), and use prepared statements. Output is escaped on every screen and in the emails. Admin screens, delete and export need `manage_options` and a nonce; the registration form itself carries none because it must work behind a page cache (the guards of F2 stand in; a forged cross-site post can only add a row the guards already limit). The honeypot field and rate limit are the only spam checks. The CSV is escaped (F5). The rate limit uses a keyed hash, never the address.
- **Cookies:** none. **Telemetry:** none.

## 14. Install, upgrade, deactivate, uninstall

- **Install:** creates the table and verifies it (STANDARDS §5.1); a failure shows red on our screen, not as a fatal. The privacy text is registered.
- **Upgrade:** versioned, idempotent migrations through C12, tested from every released version. A migration never deletes or rewrites a registration's values.
- **Deactivate:** removes nothing and stops nothing of ours except serving the form (the block prints nothing; the shortcode, no longer registered, shows its own text, `[performant_warranty_form]`, which WordPress does for any unregistered shortcode). Rows stay.
- **Uninstall:** removes the table, options and transients on every site of a multisite, unless "keep data on uninstall" is ticked. If it is ticked, nothing is removed.
- **Multisite:** per-site, as in §11.

## 15. Open questions

1. **Budget numbers (§10):** the developer measures the submit request, the list and the export on the first working build and proposes final numbers in the PR that adds the budget test. Resolves: developer; approves: the lead.
2. **Block or shortcode output in a page with two forms:** whether the hidden messages need unique ids (one per form instance). Resolves: developer, by the F1 two-forms test. **Answered (#14):** yes; the first form keeps F1's ids and the n-th adds `-<n>` to every id (F1).
3. **Whether to prefix an exported phone number's leading `+` with a quote** (F5), or leave a phone column as text some other way. Resolves: developer, by testing in the common spreadsheets; any other answer is a spec change.
4. **Dealer Locator's post type and its public data** (F6): read through its documented functions only; the developer confirms they exist in the version then released. Resolves: developer.

5. **(v0.2) Expiry filter and sort in the list:** the expiry is worked out when shown (F9), so the list cannot filter or sort by it without a stored column. Whether v0.2 needs that is decided by the first users' feedback; a column means a migration (see the PR's "Decisions for Mike"). Resolves: lead; approves: Mike.
6. **(v0.2) Whether the month grouping of F11 is fast enough on the existing `status` plus `created_gmt` index** at 100,000 rows. Resolves: developer, by the large fixture; a new index is a spec change.

## 16. Sources

- [ClaimPress description, FAQ and setup guide](https://wordpress.org/plugins/claimpress-warranty-refunds-returns-for-woocommerce/) and the [WordPress.org plugin API](https://api.wordpress.org/plugins/info/1.0/claimpress-warranty-refunds-returns-for-woocommerce.json), read 2026-12-25.
- [Digital Warranty Card Generator](https://wordpress.org/plugins/digital-warranty-card-generator/), API, read 2026-12-25.
- [Return Refund and Exchange For WooCommerce](https://wordpress.org/plugins/woo-refund-and-exchange-lite/) and [Serial Codes Generator and Validator](https://wordpress.org/plugins/serial-codes-generator-and-validator/): figures from the research of 2026-12-25.
- WordPress personal-data exporter and eraser: [Plugin Handbook, Privacy](https://developer.wordpress.org/plugins/privacy/).
- Factory documents: `STANDARDS.md` §1, §3, §5; `CORE.md` C3, C4, C12, C13; `research/PRODUCTION_PROFILE.md`.
