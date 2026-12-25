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
* The registration form's markup: the same for every visitor so a page cache can store it, with hidden messages, a honeypot field and the privacy checkbox. Its stylesheet loads only on a page with the form.
* Submitting the form: a plain post to admin-post.php works without JavaScript; with JavaScript the same fields go to a public REST route and the answer shows in place. Nothing about the visitor (IP address, browser, account) is stored.
* Uninstall removes the plugin's tables, options and transients on every site, unless "keep data on uninstall" is set. Deactivating removes nothing.
