=== Performant Warranty Registration ===
Tags: warranty registration, product registration, serial number, registration form, warranty
Requires at least: 6.8
Tested up to: 7.2
Requires PHP: 8.0
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Let customers register what they bought. You keep a searchable list and a CSV export on your own site, and nothing is sent anywhere.

== Description ==

Performant Warranty Registration is in development and not yet released.

== Changelog ==

= 0.1.0 =
* In development.
* When Performant Dealer Locator is active with up to 500 dealers, the form's dealer field is a choice of those dealers plus "Other"; the registration stores the dealer's name and id. Otherwise it stays a text box.
* Privacy: WordPress's Export and Erase Personal Data tools cover registrations, matched by email address (any letter case), 50 at a time. Erasing deletes the matching registrations. Suggested privacy policy text is added to the Privacy Policy guide.
* The registration form's markup: the same for every visitor so a page cache can store it, with hidden messages, a honeypot field and the privacy checkbox. Its stylesheet loads only on a page with the form.
* Submitting the form: a plain post to admin-post.php works without JavaScript; with JavaScript the same fields go to a public REST route and the answer shows in place. Nothing about the visitor (IP address, browser, account) is stored.
* Uninstall removes the plugin's tables, options and transients on every site, unless "keep data on uninstall" is set. Deactivating removes nothing.
* Spam protection: a hidden honeypot field, a limit of 5 registrations per visitor and 200 per site each hour (filterable), and a plain "try again later" message when the limit or the row cap is reached. Only a keyed hash of the address is kept, in a transient that expires within the hour.
* The registrant gets one plain-text receipt of what they entered and the registration date, on by default (it can be switched off). No headers, tracking or links except the site's address. A failed send keeps the registration and records the last mail error.
* Export CSV on the registrations list: every row matching the current view and search, streamed in batches, with a UTF-8 byte-order mark. Cells starting with =, +, - or @ (or a tab or carriage return) get a leading quote so a spreadsheet reads them as text.
* Works with WooCommerce orders (optional): with WooCommerce active the form asks for an optional order number, and you see a link to that order on the registration. Nothing is read or shown to the customer; HPOS and block checkout are declared compatible.
* Tools → Warranty Registrations: open one registration to see every field, the other rows with the same serial, change its status or delete it after a confirmation.
* Tools → Warranty Registrations: the list of registrations with status views, search by serial or email, newest-first paging and bulk delete after a confirmation.
* The owner's notice: off by default; when switched on with a valid address, one plain-text email per registration with every field, the status, the date and time and a link to the registration in the admin. A flagged duplicate's subject starts "[Needs review]". A failed send keeps the registration and records the error.
