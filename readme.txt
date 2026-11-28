=== Agenekt ===
Contributors: velocityautomation
Tags: crm, chat widget, forms, woocommerce, booking
Requires at least: 6.4
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Connect WordPress to your Agenekt workspace in one click: embed chat, forms and booking, and sync users, orders and leads.

== Description ==

Agenekt connects your WordPress site to your Agenekt workspace (the platform account, an agency or a client account) in one click — no API key to copy. Then:

**Put your workspace on your pages**

* **Chat widget** – a floating chat button on every page (with pages to exclude), or the chat inside a page.
* **Forms** – in the page, as a popup, a slide-in or a floating button.
* **Booking calendars, surveys, quizzes, funnels, stores and webinars** – embedded and resized to fit their content.
* **Reviews** – your reviews widget.
* **Support request form** – visitors send a request and it arrives as a ticket in your workspace.
* **QR codes** – for the current page or any link, drawn on the page with no outside service.

Once connected, you pick forms, calendars, chat widgets and pages **from a list** in the block editor and Elementor — no slugs or links to copy.

**Send your website's activity to your workspace**

Switch each one on separately:

* **New WordPress users** — and, with one button, everyone who already has an account.
* **WooCommerce** — customers, and orders when they are paid, refunded or cancelled (with items and totals).
* **Form plugins** — submissions from Contact Form 7, Elementor Pro Forms, WPForms, Gravity Forms and Ninja Forms.

People are matched by email, so nobody is duplicated. Each one can start workflows in your workspace with the "Website Activity" trigger — for example a welcome sequence for new accounts or a follow-up after a paid order. Sending never subscribes anyone to marketing messages.

Everything is sent in the background: a slow or unreachable workspace never slows a visitor down or loses a lead. Failed sends are retried automatically and listed on the **Activity** tab with a Retry button, and the dashboard widget shows the connection at a glance.

= Built to be safe and fast =

* The site key is created by the connection itself, stored encrypted, and never shown on a page.
* Only links on your app address, or domains you allow, can be embedded.
* Password and payment fields from form plugins are never sent.
* Scripts load only on pages that use them.
* Agencies can use their own white-label app address.

== External services ==

This plugin connects to the Agenekt application, operated by Velocity Automation, Corp. (by default at https://connect.agenekt.com, or the white-label address an administrator enters in the plugin settings). Nothing is sent until an administrator connects the site, adds an embed or switches on the chat widget.

* **Connecting** sends this site's address and name to the application (in the administrator's browser), then exchanges a one-time code for a site key from this site's server.
* **The workspace list** (forms, calendars, chat widgets, pages and which features are available) is read from the application by this site's server, at most every ten minutes while someone edits pages, and when an administrator presses Refresh.
* **Sync** (only what an administrator switches on) sends from this site's server: for new or existing users their name, email, website and, with WooCommerce, billing phone and company; for WooCommerce orders the billing name, email, phone, company and address, the order number, status, total, currency and items; for form plugins the submitted fields except passwords and payment details, the form's name and the page address.
* **Support requests** are sent from this site's server with what the visitor typed, the page address, the site language and the visitor's IP address (used only to limit repeated requests).
* **Forms, surveys, quizzes, funnels, stores, webinars and booking pages** are loaded from the application inside an iframe. The visitor's browser loads them directly from the application, which receives the visitor's IP address, browser details and anything they type or submit.
* **Form popups** load the script `form-embed.js` from the application.
* **The chat widget** loads the script `embed/agenekt-chat-widget.js` from the application. The visitor's browser sends chat messages, a random visitor ID and any contact details the visitor gives to the application.
* **The reviews widget** loads the script `widgets/agenekt-reviews.js` from the application, which reads that widget's public reviews.
* **The connection check** (run only when an administrator presses "Check connection") contacts the application from this site's server.
* **Disconnecting or deleting the plugin** tells the application to retire this site's key.

QR codes are drawn in the visitor's browser and send nothing.

Terms of service: https://www.agenekt.com/terms
Privacy policy: https://www.agenekt.com/privacy

== Installation ==

1. Install the plugin and activate it.
2. Open **Agenekt** in the admin menu and press **Connect**.
3. Sign in to your workspace and approve the connection. You come back to WordPress connected.
4. On the **Chat** tab, pick your chat widget and tick **Show on every page** if you want the floating button.
5. On the **Sync** tab, choose what to send to your workspace.
6. Add blocks or Elementor widgets from the **Agenekt** category.

Agencies with a white-label address: enter it under **App address** on the Connection tab and save before pressing Connect.

== Frequently Asked Questions ==

= Do I need an API key or a paid add-on? =

No. The Connect button creates the connection. Connecting a website works on every plan.

= Contacts are not arriving =

Open the **Activity** tab. Waiting items are sent every few minutes; failed ones show why and can be retried. If your host has switched WordPress background tasks (WP-Cron) off, ask them to run `wp-cron.php` every few minutes — the connection check tells you when this is the problem.

= Can I use it without connecting? =

Yes, for embeds: open "Cannot use the Connect button?" on the Connection tab, enter your workspace slug and use the shortcodes. Pickers, sync and the support form need a connection.

= A link I pasted shows an error instead of the page =

For safety the plugin only embeds links on your app address. If your funnel or store uses its own domain, add that domain under **Allowed domains**.

= The chat button does not appear =

Check that the widget is switched on in your workspace, that this site's domain is in the widget's allowed domains, and that the current page is not in **Hide on these pages**.

== Shortcodes ==

* `[agenekt_form form="contact-us" mode="inline"]` – mode can be inline, popup, slide or button.
* `[agenekt_survey url="…"]`, `[agenekt_quiz url="…"]`, `[agenekt_funnel url="…"]`, `[agenekt_store url="…"]`, `[agenekt_webinar url="…"]`, `[agenekt_booking url="…"]`
* `[agenekt_embed type="page" url="…" height="auto"]`
* `[agenekt_chat height="600"]`
* `[agenekt_support phone="1" company="0"]`
* `[agenekt_reviews widget="rw_…"]`
* `[agenekt_qr url="" size="200" label="Scan me" download="1"]`

== Third-party code ==

QR codes are generated with qrcode-generator by Kazuhiko Arase, MIT license (https://github.com/kazuhikoarase/qrcode-generator). "QR Code" is a registered trademark of DENSO WAVE INCORPORATED.

== Changelog ==

= 1.1.0 =
* Everything now uses the Agenekt name: shortcodes (for example [agenekt_form]), blocks, Elementor widgets, scripts and stored settings.
* After updating, connect the site again from the Agenekt menu.

= 1.0.8 =
* The default app address is now https://connect.agenekt.com. Sites with their own (white-label) address keep it.
* Terms and privacy links point to agenekt.com.

= 1.0.7 =
* Plugin renamed to Agenekt (slug and text domain agenekt). Your settings, connection and shortcodes are unchanged.
* The settings screen script is now loaded with wp_enqueue_script.
* The plugin is always labelled Agenekt in WordPress; the "Name shown in WordPress" setting was removed.

= 1.0.6 =
* After a form is sent, the page scrolls back to its thank-you message instead of leaving the visitor at the bottom of the page.

= 1.0.5 =
* Embedded forms and pages resize using the plugin's own message only.
* Deleting an older copy of the plugin no longer fails or removes the connection the current copy uses.
* Code quality: escaping, translation domain and database queries brought in line with Plugin Check.

= 1.0.4 =
* Plugin folder and text domain renamed.

= 1.0.3 =
* New default workspace address. Sites that set their own (white-label) address keep it.

= 1.0.2 =
* Forms now show in the language of the page they are on. On a translated page (WPML or Polylang), the form's labels, options, buttons and messages appear in that language. Add lang="fr" to a shortcode to choose a language yourself.

= 1.0.1 =
* Sync tab explains the new "Website Activity" workflow trigger (sign-ups, customers, orders and form submissions, filterable by website and form).

= 1.0.0 =
* One-click Connect: approve the connection in your workspace, no API key. Disconnect from either side.
* Pick forms, booking calendars, chat widgets, surveys, quizzes, funnels, stores, webinars and reviews from a list in the block editor and Elementor.
* Sync to your workspace: new and existing WordPress users, WooCommerce customers and orders, and submissions from Contact Form 7, Elementor Pro Forms, WPForms, Gravity Forms and Ninja Forms. Each starts workflows by event name.
* Background sending with automatic retries, an Activity tab and a dashboard widget.
* New: Support request form (tickets in your workspace) and Reviews widget — blocks, Elementor widgets and shortcodes.
* Settings in tabs: Connection, Chat, Sync, Activity, Add to pages. Your workspace's name is used in WordPress once connected.
* Deleting the plugin removes everything it stored and retires its key.

= 0.1.0 =
* First release: settings and connection check, chat widget (site-wide and inline), forms (inline, popup, slide-in, button), embeds for surveys, quizzes, funnels, stores, webinars and booking, and QR codes. Blocks, Elementor widgets and shortcodes.
