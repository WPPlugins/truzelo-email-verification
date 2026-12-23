=== Truzelo Email Verification ===
Contributors: recoonverifier
Tags: email verification, email validation, disposable email, woocommerce, contact form 7
Requires at least: 5.8
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Stop fake, mistyped and disposable email addresses in your forms, sign-ups and WooCommerce checkout — checked in real time.

== Description ==

Truzelo checks every email address the moment a visitor submits a form. Fake, mistyped and throwaway addresses are stopped with a friendly message, so your list stays clean and your emails reach real inboxes.

**Works with**

* WordPress user registration
* WooCommerce checkout (billing email)
* Guest comments
* Contact Form 7
* WPForms
* Elementor Pro forms
* Gravity Forms
* Fluent Forms

**What it blocks (you choose)**

* Invalid addresses — the mailbox does not exist
* Disabled mailboxes and known spam traps
* Disposable / temporary email services
* Optional: catch-all and unknown results

**Built to never get in the way**

* If the Truzelo API can't be reached, visitors are never blocked.
* Results are cached for 24 hours, so the same address is not checked twice.
* Your API key stays on your server and is never printed in page HTML.
* No email is ever sent to the address being checked.

Get a free account at [truzelo.com](https://truzelo.com) — 100 free credits on sign-up plus 25 free checks every day.

== Installation ==

1. In WordPress go to Plugins → Add New → Upload Plugin, choose the zip and click Install, then Activate.
2. Create a free account at truzelo.com and open **API & keys** to create a key (the *Verify* permission is enough).
3. Go to Settings → Truzelo, paste the key, click Save, then **Test connection**.
4. Choose which forms to protect and which results to block.

== Frequently Asked Questions ==

= Does it send an email to the address? =
No. Truzelo asks the recipient's mail server whether the mailbox exists and disconnects before any message is sent.

= What happens if the API is down or my credits run out? =
The form is submitted normally. Truzelo never blocks a visitor because of an outage.

= How many credits does it use? =
One credit per new address checked. Unknown results are never charged, and repeat checks of the same address within 24 hours are served from cache.

= Is it GDPR friendly? =
Only the email address being checked is sent to the Truzelo API over HTTPS. A Data Processing Agreement is available at truzelo.com/dpa.

== External services ==

This plugin connects to the Truzelo API (https://truzelo.com/api/verify) to check whether an email address can receive mail. It sends only the email address entered in the form, each time a protected form is submitted. Service: Truzelo, a product of Vexovix. [Terms of Service](https://truzelo.com/terms) · [Privacy Policy](https://truzelo.com/privacy).

== Changelog ==

= 1.1.0 =
* Added WPForms, Elementor Pro forms, Gravity Forms and Fluent Forms.
* Contact Form 7 now also checks optional email fields.
* Settings link on the Plugins screen; settings are removed when the plugin is deleted.
* Unknown results are no longer cached.

= 1.0.0 =
* First release: registration, WooCommerce checkout, comments and Contact Form 7.
