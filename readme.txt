=== Performant Warranty Registration ===
Contributors: performantweb
Tags: warranty registration, product registration, serial number, registration form, warranty
Requires at least: 6.8
Tested up to: 7.2
Requires PHP: 8.0
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Let customers register what they bought. You keep a searchable list and a CSV export on your own site, and nothing is sent anywhere.

== Description ==

Performant Warranty Registration lets customers register a product with a serial number registration form. It keeps a warranty list on your own site, with a search, status for each registration and a CSV export of the list. It needs no account, WooCommerce or any other plugin.

* A product registration form, added as the "Warranty registration form" block or the `[performant_warranty_form]` shortcode.
* A duplicate serial number for the same model is flagged "Needs review" for you. The customer sees the normal confirmation.
* Tools → Warranty Registrations: search by serial, email, name or model, change a status, delete rows after a confirmation, and export registrations to CSV.
* The customer gets a plain-text receipt of what they entered. You can also turn on an owner notice, sent to an address you choose.
* WordPress's Export and Erase Personal Data tools cover registrations, matched by email address.
* Spam protection: a hidden honeypot field, and a limit on how many registrations one visitor and the whole site can send each hour.
* Optional: with WooCommerce, the form asks for an order number and the registration links to that order. With Performant Dealer Locator, the dealer field lists your dealers.

== Installation ==

1. Install and activate Performant Warranty Registration. There is nothing else to set up.
2. Add the "Warranty registration form" block to a page. In the classic editor, Elementor, Oxygen or a text widget, add the shortcode `[performant_warranty_form]` instead.
3. Find the registrations under Tools → Warranty Registrations.

== FAQ ==

= Why was a customer told "Too many registrations right now. Please try again later."? =

One visitor can send 5 registrations an hour, and the whole site 200 an hour. Both limits can be changed with the `perfwarranty_rate_limit_visitor` and `perfwarranty_rate_limit_site` filters. Visitors behind one office or mobile network share an address, so they share a limit.

= Why does a phone number start with an apostrophe in the CSV? =

A spreadsheet runs a cell that starts with `=`, `+`, `-` or `@`, or with a tab or carriage return, as a formula. The export puts a quote in front of such a cell so it is read as text. A phone number beginning with `+` therefore appears as `'+...`.

= Does it work with page caching? =

Yes. The form has no value that differs from one visitor to the next, so a page cache can store it.

= Are duplicates blocked? =

No. A registration with the same serial number and model as an earlier one is marked "Needs review" in the list. The customer sees the normal confirmation: "Thank you. Your registration has been received."

= Is anything deleted automatically? =

Never. A registration is removed only when you delete it, when a WordPress erase request removes it, or when the plugin is uninstalled with "Keep registrations and settings when the plugin is deleted" not ticked.

= What happens when I deactivate the plugin? =

Nothing is removed. Registrations and settings stay. The block prints nothing, and the shortcode shows as its own text until you activate the plugin again.

== External services ==

This plugin connects to no outside service. Registrations, counts and settings stay in your site's database. Email is sent only through your site's own mail: the customer's receipt, and the owner's notice if you switch it on.

== Changelog ==

= 0.1.0 =
* In development.
* Release package: the zip holds the plugin's code, assets and readme only; repo docs, tests and dev tooling are left out.
* Settings on Tools → Warranty Registrations: the receipt and owner notice switches and the owner's address, which fields to hide, the privacy checkbox text, the success message, and "Keep registrations and settings when the plugin is deleted".
* A status header at the top of Tools → Warranty Registrations, green, amber or red, with the cause and what to do. Red with a Repair button when the table is missing or out of date. Amber when an email failed, the row cap was reached or the site-wide limit turned registrations away. It also counts today, this month, the total, the registrations needing review and those turned away this hour.
* Copy diagnostics: a box and button at the bottom of Tools → Warranty Registrations, and a section in Site Health → Info, with versions, settings, counts and problems for support. No registrant details or email addresses; nothing is sent anywhere. On multisite, network-active plugins are listed too, marked (network).
* Warranty expiry: set a warranty length in months (1 to 120) for each model, with an optional default for every other model, on Tools → Warranty Registrations (up to 200 models). The list has a "Warranty expires" column and the detail screen a row, with the date and Active or Expired, once a length is set. Nothing is sent or deleted when a warranty expires. The CSV export has two more columns, "Warranty expires" and "Warranty" (Active or Expired), blank for a row with no length.
* Printable certificate: a "Print certificate" button on the detail screen opens an admin-only page (site name, model, serial, purchase date, dealer, name, registration date and expiry) to print or save as a PDF from the browser. Nothing is sent, stored or loaded from outside the site.
* When Performant Dealer Locator is active with up to 500 dealers, the form's dealer field is a choice of those dealers plus "Other"; the registration stores the dealer's name and id. Otherwise it stays a text box.
* Privacy: WordPress's Export and Erase Personal Data tools cover registrations, matched by email address (any letter case), 50 at a time. Erasing deletes the matching registrations. Suggested privacy policy text is added to the Privacy Policy guide.
* The registration form's markup: the same for every visitor so a page cache can store it, with hidden messages, a honeypot field and the privacy checkbox. Its stylesheet loads only on a page with the form.
* Submitting the form: a plain post to admin-post.php works without JavaScript; with JavaScript the same fields go to a public REST route and the answer shows in place. Nothing about the visitor (IP address, browser, account) is stored.
* Insights: the main screen shows registrations per month (last 12), per status and the ten most registered models, counted on your own site and kept for an hour, with a Refresh button. Counts only; nothing is sent anywhere.
* Uninstall removes the plugin's tables, options and transients on every site, unless "keep data on uninstall" is set. Deactivating removes nothing.
* Spam protection: a hidden honeypot field, a limit of 5 registrations per visitor and 200 per site each hour (filterable), and a plain "try again later" message when the limit or the row cap is reached. Only a keyed hash of the address is kept, in a transient that expires within the hour.
* The site-wide limit shown on the status header and in Copy diagnostics is the limit enforced: one source, never below 1 even when the filter sets less.
* The registrant gets one plain-text receipt of what they entered and the registration date, on by default (it can be switched off). No headers, tracking or links except the site's address. A failed send keeps the registration and records the last mail error.
* Export CSV on the registrations list: every row matching the current view and search, streamed in batches, with a UTF-8 byte-order mark. Cells starting with =, +, - or @ (or a tab or carriage return) get a leading quote so a spreadsheet reads them as text.
* Works with WooCommerce orders (optional): with WooCommerce active the form asks for an optional order number, and you see a link to that order on the registration. Nothing is read or shown to the customer; HPOS and block checkout are declared compatible.
* Tools → Warranty Registrations: open one registration to see every field, the other rows with the same serial, change its status or delete it after a confirmation.
* Tools → Warranty Registrations: the list of registrations with status views, search by serial, email, name or model, newest-first paging and bulk delete after a confirmation.
* The owner's notice: off by default; when switched on with a valid address, one plain-text email per registration with every field, the status, the date and time and a link to the registration in the admin. A flagged duplicate's subject starts "[Needs review]". A failed send keeps the registration and records the error.
