=== Gatecraft: Event Tickets & QR Check-in ===
Contributors: gatecraftjp
Tags: event tickets, ticket sales, event registration, qr code, check-in
Requires at least: 6.7
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 2026.7.2.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

A free box office for WordPress: card, PayPal and local payments, QR tickets, a phone door scanner and built-in security. No fee per ticket.

== Description ==

Gatecraft turns your WordPress site into a complete box office for the events you run. Buyers pay you directly, get QR tickets by email, and your door staff check them in with a phone browser. Gatecraft takes no fee per ticket, bookings stay in your own WordPress database, and the security a ticket seller needs is built in and free.

It suits any event that needs tickets: concerts, conferences, community gatherings, workshops, festivals, networking nights and more, anywhere in the world.

https://www.youtube.com/watch?v=Ne8L5KGtsyU

The tour shows every edition. Some features need Gatecraft Pro.

Ticket pages live at one address on your site (default: /events/) and use your theme's header and footer. Everything else is managed under the "Gatecraft" menu in wp-admin, where Gatecraft has its own sidebar with your pages grouped by the job at hand.

= Sell tickets =

* Events and venues, with ticket categories that each have a price and a capacity (for example VIP 120, Standard 45, Student 25).
* Overselling is prevented with database row locks, also when many people buy at once.
* Repeating events: create many dates at once (daily, weekly on chosen days, monthly on a date or a weekday such as the second Friday, or a list of dates), with dates to skip. Each date is its own event, and changes can be applied to the others. Event pages let visitors pick a date.
* Public or unlisted events. An unlisted event has a private code in its address, kept out of search engines, and you can give it a new private address at any time.
* Discount codes, limited by event, ticket category, dates, number of uses and minimum tickets.
* A time zone per event, for events in another country or online. Dates, times and prices follow each visitor's language.
* A month calendar of your events, as a layout of the events list, the shortcode, the Elementor widget and the Gatecraft events block for the block editor.
* Blocks for the block editor: Gatecraft events, Gatecraft event (a whole event page with its ticket form) and Gatecraft ticket button. Pick the event from a list. Elementor widgets do the same.
* Duplicate an event to a new date, or cancel an event in one step with an optional email to the buyers.
* Import events, venues and tickets from The Events Calendar and Events Manager, as drafts to check and publish.

= Get paid, directly =

* Card payments with your own Stripe account, through Stripe Checkout.
* PayPal with your own PayPal account.
* Local payment methods through Stripe next to cards, switched on when you want them: iDEAL, Bancontact, EPS, Przelewy24, BLIK, TWINT and SEPA Direct Debit in Europe, and Cash App Pay, Amazon Pay, Affirm, Klarna, Afterpay and ACH bank debit in the US. More regions under Regional options below.
* Offline payments you define yourself (bank transfer, cash, a local wallet and so on) with your own instructions. Offline bookings wait as "Payment to confirm" until you confirm the payment, then the buyer receives their tickets.
* Choose which methods each event allows. Refunds from the booking page, a tax rate and name, and the currency you sell in.
* No fee per ticket and no share of your sales. Your payment provider charges its own fees.

= Tickets and the door =

* Emails with QR code tickets and a calendar invite. Edit every email's wording. An email log shows what was sent, and failed emails are retried.
* A printable ticket sheet with an organiser note and a larger QR code, which buyers can save as a PDF.
* Add to calendar and Google Calendar buttons on the event page, the booking page and the ticket email, and a calendar feed of your public events that calendar apps can subscribe to.
* Door scanner that runs in a phone's browser, with duplicate and wrong-event detection. No app to install.
* A dashboard with revenue, upcoming events and a daily sales chart, sales reports, and CSV exports of bookings and attendees.
* An alert to your team, in the admin and by email, when an event nears selling out.

= Security, included =

* Buyers sign in with a 6-digit code sent to their email, with no password and no WordPress user. My tickets shows every booking made with that address, including earlier guest bookings, and they can sign out everywhere. Their name and email are stored encrypted.
* Free bookings confirmed by email before tickets are issued, so bots cannot claim every free place.
* High-demand protection: a quick person check at checkout (Cloudflare Turnstile) for events where bots would otherwise take the tickets.
* A limit on how much of a paid event bookings that are not paid yet can hold at once, so nobody can hold your tickets without paying.
* Staff roles for managers and door staff, login lockout and an audit log. Uploaded images are re-encoded and strict security headers are sent.
* Confirm it's you: before risky changes, such as giving someone staff access, changing payment details or sign-in settings, or downloading many people's details, staff enter their password again, at most once every 15 minutes.
* Security alerts by email to every Gatecraft admin straight away: new WordPress administrators or ticketing managers, payment details or sign-in settings changed and many failed staff sign-ins. Staff also get an email when their account signs in from a browser it has not used before.
* An optional check that refuses passwords found in known data breaches (off until you switch it on).
* Security check: every Gatecraft program file is compared once an hour with the file list of the release (and, if you switch it on, with the checksums WordPress.org publishes). Changed, missing or unexpected files, including program files in the Gatecraft uploads folder, are reported to every admin at once.
* Personal data export and erase through WordPress's privacy tools, and consent to hear from you collected at checkout, with an Audience list of who agreed, the wording and the date.

= Your brand, your language =

* Your logo, brand colour and button style. Ticket pages use your theme's header and footer.
* The living gate on event pages: a gate of dots that fills in as tickets sell. Status wording such as Sold out and Few left, and link previews with the event image.
* Share buttons on public event pages: WhatsApp, Facebook, X, LINE, email and copy link. Plain links: nothing loads from those sites until a visitor taps one.
* Links in the footer of your ticket pages: Instagram, Facebook, X, LinkedIn and your website with their own icons, and up to 8 other links with a general icon.
* Optional agreement to your terms at checkout, and policy pages.
* Ticket pages, emails, tickets and the admin in every language translated on translate.wordpress.org or added with a plugin such as Loco Translate (English and Japanese ship with the plugin). A language switcher for visitors, buyers and staff, a language per event, and emails in each buyer's language.

= Regional options =

* Japan: konbini and PayPay through Stripe, PayPay or bank transfer as offline methods, and a business details page for the Specified Commercial Transactions notice. Gatecraft Pro adds qualified invoices.
* India: Razorpay for events in Indian rupees (UPI, cards including RuPay, netbanking and wallets), with refunds.
* Europe and the US: the local Stripe methods listed above, and prices typed the way each country writes them.

= Gatecraft Pro =

An optional paid add-on for organisers who need more: Sign in with Google, Audience tools and emails to your audience, imports from other ticketing platforms, the visual page designer and a QR code designer, a currency per event, tracking links, approval before payment, automatic and group discounts, checkout questions, waiting lists, invoices, ticket transfer, guest passes, Apple Wallet and Google Wallet passes, event reminders, Excel exports, an event wrap-up report and Google Sheets sync. Everything listed above stays free and works without it.

== Installation ==

1. Install from Plugins > Add New, or upload the zip, and activate.
2. Go to Gatecraft > Settings: set your brand, the ticket page address, currency and payment methods. Set the currency before the first booking; it locks once bookings exist.
3. Permalinks must not be set to "Plain" (Settings > Permalinks).
4. Optional services: set up Stripe, PayPal, Razorpay and Cloudflare Turnstile under Gatecraft > Settings > Integrations. Follow the steps and paste your keys; Gatecraft checks them with the service, stores them encrypted and makes the Stripe and PayPal webhooks itself. Changing keys that are in use takes effect after a day, and every admin is told. You can put the keys in wp-config.php instead, which always wins:

    define('GATECRAFT_STRIPE_SECRET', 'sk_live_...');
    define('GATECRAFT_STRIPE_WEBHOOK_SECRET', 'whsec_...');

   define('GATECRAFT_INTEGRATIONS_IN_CONFIG_ONLY', true); switches setting up in the admin off. The Integrations page lists every constant.

Background work (emails and expiring unpaid holds) runs every minute through WP-Cron. On a live site, run it from a real cron job:

    define('DISABLE_WP_CRON', true);
    * * * * * cd /path/to/site && wp gatecraft worker --quiet

Requires the PHP extensions sodium, gd, mbstring and openssl. The plugin shows a notice if one is missing. The intl extension is recommended: with it, dates and prices follow each visitor's language beyond English and Japanese.

== Frequently Asked Questions ==

= Is there a fee per ticket? =

No. Gatecraft takes nothing from your ticket sales. Card and PayPal payments go straight to your own Stripe, PayPal or Razorpay account, which charge their usual processing fees. Offline payments and free events cost nothing.

= Can I move from another events or ticketing plugin? =

Yes. Gatecraft imports events, venues and ticket types from The Events Calendar and Events Manager, as drafts to check and publish. Gatecraft Pro also imports attendee and order lists exported from other ticketing platforms, matched column by column.

= Can buyers pay in cash or by bank transfer? =

Yes. Add the method under Gatecraft > Settings > Checkout and payments with your instructions. The buyer sees them after booking and by email. You confirm the payment on the booking page, which sends the QR tickets.

= How do I add tickets to a normal page? =

Use the shortcodes:

    [gatecraft_events limit="6" category="Music"]   Grid of upcoming public events. Add view="small", "medium", "wide", "full" or "list" to change the layout.
    [gatecraft_button event="event-address" label="Get tickets"]   Button to one event's ticket page.
    [gatecraft_event slug="event-address"]   The whole event page with booking, inside any page.

With Elementor, drag the Gatecraft event, Gatecraft events or Gatecraft ticket button widget from the Gatecraft group in the Elementor panel and pick the event from a list. No shortcode to type.

= Can I use Gatecraft in my language? =

Yes. Gatecraft uses standard WordPress translations. Japanese ships with the plugin; other languages come from translate.wordpress.org, or you can make your own with a plugin such as Loco Translate. Switch each language on under Gatecraft > Settings > Regional. With no default chosen, visitors see the site's WordPress language when Gatecraft has it.

= Does it work with my theme? =

Ticket pages are wrapped in your theme's header and footer. Each release is tested with the most used themes: Twenty Twenty-Five, Twenty Twenty-Four, Hello Elementor, Astra, Kadence, GeneratePress, OceanWP, Blocksy, Neve and Extendable, on desktop and phone. Styles are scoped so they do not change the rest of your site.

= What are the WP-CLI commands? =

    wp gatecraft worker                        Run the background work now.
    wp gatecraft unlock <login-or-email>       Clear sign-in lockouts.

== Screenshots ==

1. An event page on your own site, with the living gate that fills in as tickets sell.
2. Booking on a phone: choose tickets, enter your details and pick how to pay.
3. Tickets on the buyer's phone, with a large QR code and the full ticket.
4. The door scanner runs in the phone's browser. Green lets a guest in. Amber shows a ticket that was already used.
5. The dashboard: sales, tickets issued, and payments waiting for you to confirm.
6. Ticket categories, each with its own price and capacity.
7. Bookings waiting for an offline payment, ready to confirm.
8. The month calendar of your events, with category filters. It can be the events list on your ticket pages, or a Gatecraft events block anywhere on your site.
9. Payment methods: Stripe, PayPal, Razorpay, and local methods in Europe, the US and Japan, each switched on when you want it.
10. The Security check: every program file is compared with the release once an hour, with plain advice for your site.
11. Integrations: set up Stripe, PayPal, Razorpay and Cloudflare Turnstile from the admin. Gatecraft checks the keys and stores them encrypted.

== External services ==

Gatecraft works without any external service. These connections are used only if you set them up:

= Stripe (card payments) =

Used when you set up Stripe and turn on card payments. When you set it up, the key is checked with Stripe, Gatecraft creates its webhook in your Stripe account and reads which payment methods are switched on there. When a buyer chooses to pay by card, the plugin sends the booking reference, ticket names, quantities, prices, currency and the buyer's email address to Stripe to create a Checkout session, and receives payment confirmations from Stripe's webhook. Refunds you start from the booking page are also sent to Stripe.
Stripe Services Agreement: https://stripe.com/legal/ssa
Stripe Privacy Policy: https://stripe.com/privacy

= PayPal (payments) =

Used when you set up PayPal and turn on PayPal. When you set it up, the keys are checked with PayPal and Gatecraft creates its webhook in your PayPal app. When a buyer chooses PayPal, the plugin sends PayPal the booking's total, currency, booking number, event title and the addresses to return to, and the buyer pays on PayPal's page. Gatecraft then asks PayPal to take the payment and checks it, receives payment updates from PayPal's webhook (each one checked with PayPal), and sends refunds you start from the booking page. The buyer's details on PayPal are handled by PayPal.
PayPal User Agreement: https://www.paypal.com/legalhub/useragreement-full
PayPal Privacy Statement: https://www.paypal.com/myaccount/privacy/privacyhub

= Razorpay (payments in India) =

Used when you set up Razorpay and turn it on, for events priced in Indian rupees. When you set it up, the keys are checked with Razorpay. When a buyer chooses Razorpay, the plugin sends Razorpay the booking's total, the currency, the booking number, the event title, the buyer's name and email address and the address to return to, and the buyer pays on Razorpay's page. Gatecraft then reads the payment link from Razorpay to check the payment, receives payment updates from Razorpay's webhook, and sends refunds you start from the booking page.
Razorpay Terms of Use: https://razorpay.com/terms/
Razorpay Privacy Policy: https://razorpay.com/privacy/

= Google Calendar (calendar links) =

The Google Calendar buttons are plain links. Nothing is sent until a visitor clicks one: their browser then opens calendar.google.com with the event's title, times, address and page link filled in.
Google Terms of Service: https://policies.google.com/terms
Google Privacy Policy: https://policies.google.com/privacy

= Pwned Passwords (breached password check) =

Used only when an admin switches on "Refuse passwords found in data breaches" under Gatecraft > Settings > Sign-in and security. When someone sets a new password on the site, the plugin sends the first 5 characters of the password's SHA-1 hash to api.pwnedpasswords.com and checks the answer on your server. The password itself, and the rest of its hash, never leave the site. Nothing else is sent.
Have I Been Pwned API terms: https://haveibeenpwned.com/API/v3
Have I Been Pwned Privacy Policy: https://haveibeenpwned.com/Privacy

= Cloudflare Turnstile (high-demand protection) =

Used only when you set up Turnstile and switch on "High-demand protection" for an event. On that event's page the Turnstile script is loaded from challenges.cloudflare.com and checks that the buyer is a person. When the buyer books, Gatecraft sends the Turnstile answer and the buyer's IP address to Cloudflare to verify it. No other data is sent.
Cloudflare Website and Online Services Terms: https://www.cloudflare.com/website-terms/
Cloudflare Turnstile Privacy Addendum: https://www.cloudflare.com/turnstile-privacy-policy/
Cloudflare Privacy Policy: https://www.cloudflare.com/privacypolicy/

= WordPress.org checksums (Security check) =

Used only when an admin switches on "Compare program files with WordPress.org" under Gatecraft > Settings > Sign-in and security. The Security check then downloads the published file checksums of the installed Gatecraft version from downloads.wordpress.org, once per version. The request sends only the version number (and your site's usual request details such as its IP address).
WordPress.org Privacy Policy: https://wordpress.org/about/privacy/

= YouTube and Vimeo (videos in event descriptions) =

Used only when you paste a YouTube or Vimeo link into an event description. The video is shown in an embedded player, which the visitor's browser loads from YouTube (www.youtube-nocookie.com) or Vimeo (player.vimeo.com) when they open the event page. The plugin itself sends nothing to these services; the visitor's browser sends its usual request (IP address, browser details) to load the player.
YouTube Terms of Service: https://www.youtube.com/t/terms
Google Privacy Policy: https://policies.google.com/privacy
Vimeo Terms of Service: https://vimeo.com/terms
Vimeo Privacy Policy: https://vimeo.com/privacy

== Source code and libraries ==

All code and the stylesheet are human-readable and unminified. There is no build step.

* php-qrcode by chillerlan (MIT): https://github.com/chillerlan/php-qrcode
* php-settings-container by chillerlan (MIT): https://github.com/chillerlan/php-settings-container
* jsQR by Cosmo Wolfe (Apache 2.0), used by the door scanner: https://github.com/cozmo/jsQR
* Inter font by Rasmus Andersson (SIL Open Font License 1.1): https://github.com/rsms/inter

== Privacy ==

The plugin stores bookings, buyer names, email addresses, optional phone numbers and checkout answers in your WordPress database. They are included in Tools > Export Personal Data and Tools > Erase Personal Data. Staff sign-ins, payments confirmed and settings changes are recorded in an audit log. For buyers who sign in, an account holds their email address and name (both encrypted), the Google account ID if they used Google sign-in, and the time of the last sign-in. For staff accounts, a cookie (gatecraft_dev) and a list of up to 20 browsers the account has used are kept, to send the new-browser notice.

== Changelog ==

= 2026.7.2.0 =
* New: a fixed, versioned connection for other plugins, such as Gatecraft Membership, so they keep working with future Gatecraft versions.
* Changed: when another plugin has an error while working with Gatecraft, Gatecraft carries on without it and tells admins which plugin it was. Bookings, payments and the door keep working.
* Security and reliability improvements.

= 2026.7.1.0 =
* Changed: Gatecraft no longer adds its own two-step sign-in for staff. Staff sign in with their WordPress account as on the rest of your site. If you want a second step, use a WordPress two-factor plugin: it now covers Gatecraft too.
* Security and reliability improvements.

= 2026.6.0.1 =
* Security and reliability improvements.

= 2026.6.0.0 =
* New: buyers sign in with a code sent to their email. No password, and no WordPress user is made. Earlier guest bookings with the same address appear under My tickets.
* New: buyers can sign out everywhere.
* The idle sign-out setting applies to signed-in buyers too.
* Gatecraft Pro 2026.5.2.0 goes with this version.
* Security and reliability improvements.

= 2026.5.2.1 =
* New: give an unlisted event a new private address from its page, for example when its link was shared more widely than you wanted. The old address stops working; tickets and bookings stay as they are.
* New: under Settings, Security, choose how much of a paid event bookings that are not paid yet can hold at once.
* Security and reliability improvements.

= 2026.5.2.0 =
* New: a Gatecraft sidebar on every Gatecraft screen, so the pages you need are easier to find. Pages are grouped by the job at hand (events, sales, the door, admin), with icons and counts of what is waiting. The WordPress menu shows as its icon strip on these screens.
* New: each event is organised in sections (Event page, Tickets, Promote, Guests, Messages), each with its own views, instead of one long row of tabs. Occasional jobs such as Duplicate, Repeat dates and Backup are in the ... menu next to the title.

= 2026.5.1.0 =
* New: works with Gatecraft Membership. Other plugins can now hear when a ticket is checked in at the door, and add a short note under a ticket type on the event page (for example "Member price").

= 2026.5.0.1 =
* Security and reliability improvements.

= 2026.5.0.0 =
* New: set up Stripe, PayPal, Razorpay and Cloudflare Turnstile under Gatecraft > Settings > Integrations. Paste your keys and Gatecraft checks them with the service; no file to edit. Gatecraft makes the Stripe and PayPal webhooks itself and shows which payment methods are switched on in your Stripe account.
* New: keys set up in the admin are stored encrypted. Changing keys that are in use takes effect after a day, every admin is told, and any admin can cancel the change. Keys in wp-config.php keep working and always win.
* New: US payment methods through Stripe: Cash App Pay, Amazon Pay, Affirm, Klarna, Afterpay and ACH bank debit.
* New: Razorpay for events in India: UPI, cards including RuPay, netbanking and wallets, with refunds from the booking page.
* Security and reliability improvements.

= 2026.4.0.0 =
* New: guest-list tickets show "Guest pass" and what the guest is invited as, on the ticket and at the door scanner.
* New: the free plugin is ready for the new Gatecraft Pro features: ticket transfers, a currency for each event, tracking links, the QR code designer and event text in several languages. Ticket pages, the door scanner, emails and exports handle them, and they keep working if Pro is switched off.
* Improved: tracking short links and transferred tickets never set a cookie of their own.

= 2026.3.1.0 =
* New: Gatecraft event and Gatecraft ticket button blocks for the block editor.
* New: share buttons on public event pages and booking pages (LINE, WhatsApp, Facebook, X, email and copy link).
* Improved: prices and discount amounts can be typed the way people write them in each country, such as 12,50 or 1.234,56.
* Improved: card payment is only offered when a booking reaches Stripe's minimum charge for the currency, with a clear message otherwise.

= 2026.3.0.0 =
* New: repeating events, high-demand protection and the Security check, now in the free plugin.
* New: a month calendar layout for the events list, the shortcode and the Elementor widget, and a Gatecraft events block for the block editor.
* New: import events, venues and tickets from The Events Calendar and Events Manager.
* Security and reliability improvements.

= 2026.2.0.0 =
* New: standard WordPress translations. Gatecraft can now be translated on translate.wordpress.org or with Loco Translate into any language, and uses the site language by default.
* New: a time zone per event, and dates, times and prices in the format of each visitor's language.
* New: iDEAL, Bancontact, EPS, Przelewy24, BLIK, TWINT and SEPA Direct Debit through Stripe, and the currencies PLN, CHF, SEK and DKK.
* New: Google Calendar links, calendar buttons on the event page and a calendar feed of public events.
* Security and reliability improvements.

= 2026.1.5.0 =
* New: Confirm it's you. Staff enter their password again before risky changes such as staff access, payment details, sign-in settings and large exports.
* New: security alerts by email to every Gatecraft admin, and a notice to staff when their account signs in from a new browser.
* New: an optional check that refuses passwords found in known data breaches.
* Security and reliability improvements.

= 2026.1.4.2 =
* New: show several Gatecraft events on one page, with shortcodes or Elementor widgets. Each one books on its own.
* Improved: order pages stay open while the buyer keeps browsing them.
* Reliability improvements.

= 2026.1.4.1 =
* Security and reliability improvements.

= 2026.1.4.0 =
* New: Elementor widgets. Drag Gatecraft event, Gatecraft events or Gatecraft ticket button from the Gatecraft group in the Elementor panel, then choose the event from a list.
* Fixed: In the Elementor editor, an event added with the [gatecraft_event] shortcode now shows with its proper styles.
* Fixed: On pages that show an event with the [gatecraft_event] shortcode, the total now updates as tickets are chosen, and the form keeps what the buyer typed after a checkout message.
* Improved: Pages with a Gatecraft shortcode load its styles in the page head, so the block never flashes unstyled.
* Tested with Elementor 4.4 and with the most used themes: Twenty Twenty-Five, Twenty Twenty-Four, Hello Elementor, Astra, Kadence, GeneratePress, OceanWP, Blocksy and Neve.

= 2026.1.3.12 =
* Changed: Unlisted events get a private code at the end of their address, so only people with the link can find them. They are also kept out of search engines.
* Fixed: An event whose address was only numbers could not be opened.
* Improved: Security and reliability improvements.

= 2026.1.3.11 =
* Improved: Gatecraft now runs in WordPress Playground, so you can try it in your browser with Live Preview.
* Improved: Sites without the PHP sodium extension can now run Gatecraft, using the copy that comes with WordPress.

= 2026.1.3.10 =
* Changed: The admin menu is now called Gatecraft, with the Gatecraft mark as its icon. All screens are under it as before.
* Fixed: When checkout showed a message (for example a missing name), the ticket panel layout shifted on wide screens.
* Fixed: CSV exports no longer write warnings to the PHP log on PHP 8.4 and later.

= 2026.1.3.9 =
* Fixed: On a new site, the plugin could stop with an error the first time it was activated.

= 2026.1.3.8 =
* New: Japanese is included. Turn it on in Tickets > Settings > Regional for ticket pages, emails, tickets and the admin.
* New: The language switcher is included. Visitors switch language in the page header, signed-in buyers on their account page, and staff in the admin.

= 2026.1.3.7 =
* Changed: The link in the "confirm your email" message opens a page with a Confirm button, so mail scanners that open links cannot confirm a booking.
* Changed: "Pay" opens the booking page, where the Pay button starts the card payment.
* Changed: Background work runs every 15 minutes, and right away when there is email to send.
* Code quality and security improvements, following the WordPress.org plugin review.

= 2026.1.3.6 =
* Code quality improvements, following the WordPress.org plugin review.

= 2026.1.3.5 =
* Changed: Ticketing pages use the site header and footer through a registered block template on block themes.
* Changed: Needs WordPress 6.7 or later.
* Fixed: Selected filters, the active language and dark buttons are readable on classic themes when "Match my theme" is on.
* Code quality improvements, following the WordPress.org plugin review.

= 2026.1.3.4 =
* Changed: The free plugin is in English. Japanese pages, emails and tickets now come with Gatecraft Pro, so translations on WordPress.org can follow the standard route.
* Changed: Page colours and layout sizes are added through the WordPress style queue.
* Code quality and compatibility improvements, following the WordPress.org plugin review.

= 2026.1.3.3 =
* New: A new ticket design for the page where buyers open their tickets, made for phones. The QR code comes first and large in the colour of its ticket category, tap it to enlarge it on a white screen, and the screen stays awake. The ticket carries the same design as the PDF: event band with your logo, venue, date, ticket holder and category. Checked-in and cancelled tickets are clearly marked.
* Changed: The PDF ticket uses the same design, with a colour per ticket category (the colour set on the category, or one chosen from its name).

= 2026.1.3.2 =
* Changed: The About page (Tickets > About) is rewritten. It follows one ticket through its six gates, lists what Free and Pro include side by side as information, and gathers a few small tips. The Full edition is no longer mentioned.

= 2026.1.3.1 =
* Changed: The version is now shown as WF.2026.1.3.1 for Gatecraft and WP.2026.1.3.1 for Gatecraft Pro in the admin, under Tickets > About. The plugin version number itself stays 2026.1.3.1.

= 2026.1.3.0 =
* New: Footer links on the ticket pages. Add Instagram, Facebook, X, LinkedIn and website links, which show each channel's own icon, and other links, which show a general icon, under Tickets > Settings > Content and messages. Existing Instagram, X and LinkedIn links keep working.

= 2026.1.2.2 =
* Changed: The description now lists more of what the plugin does: event cancelling and duplicating, Konbini and PayPay, refunds, tax, terms at checkout, the printable ticket sheet, the email log, the dashboard and the security features.

= 2026.1.2.1 =
* Changed: Release notes are now published on the Gatecraft website instead of inside the plugin.

= 2026.1.2.0 =
* Changed: Sign in with Google, the language switcher and the Audience tools (filters, saved lists, tags, export and adding people) are now part of Gatecraft Pro.
* The free plugin still collects consent at checkout and shows the Audience list, and runs your ticket pages and emails in English or Japanese.

= 2026.1.1.0 =
* Changed: the visual page designer, invoices, emails to your audience, high-demand protection and imports from other platforms are now part of Gatecraft Pro. Designs made with the designer keep showing on your event pages.
* The free plugin keeps card and offline payments, QR tickets, the door scanner, discount codes, email confirmation for free bookings, the Audience list and its export, and Japanese.

= 2026.1.0.9 =
* Changed: "Powered by Gatecraft" on ticket pages, printed tickets and emails is off unless you turn it on (Settings, Site text and messages).
* Code quality improvements.

= 2026.1.0.8 =
* No changes to the WordPress plugin (a change for the Business Edition updates page).

= 2026.1.0.7 =
* Changed: a clearer, more colourful admin, with a colour for each area and the running version always in view.

= 2026.1.0.6 =
* Changed: updated Gatecraft brand colours and artwork.

= 2026.1.0.5 =
* New: protection from ticket bots. An optional person check at checkout for high-demand events (Cloudflare Turnstile), and email confirmation before free tickets are issued.

= 2026.1.0.4 =
* Security and reliability improvements throughout. Updating is recommended.

= 2026.1.0.3 =
* No changes to the WordPress plugin (a change for the Business Edition updater).

= 2026.1.0.2 =
* Changed: more space around the Powered by Gatecraft line.

= 2026.1.0.1 =
* Changed: the living gate shows exactly how many places are taken.

= 2026.1.0.0 =
The first public release. Versions are numbered YEAR.RELEASE.FEATURE.PATCH from here on.

* Events, ticket categories with early-bird prices, venues with sections, and capacity for the event, each category and the venue.
* Event pages you design on the page itself, with colours, fonts, banner shapes and full-width layouts, for the whole site or one event.
* The living gate: the Gatecraft gate fills in as tickets sell, and the red dot appears in the doorway when the doors open.
* Booking with built-in spam protection, discount codes, an optional limit per booking, guest lists and door sales.
* Card payments, konbini and PayPay through Stripe; bank transfer, PayPay, cash and your own methods, with payment details per event and a queue to confirm them.
* Tax included or added, and invoices with sequential numbers and the Japanese registration number.
* QR tickets by email, a print-ready ticket sheet, calendar invites and email text you can edit.
* A check-in scanner in the browser on any phone or tablet, and a door staff role.
* An audience list with news and notices, and import of contacts and past bookings from Peatix, Eventbrite, Ticket Tailor, LivePocket, TIGET or any CSV file.
* A dashboard, reports, CSV exports, notifications, a daily summary, email and audit logs, and a quick finder (Ctrl+K).
* Staff roles, personal data export and erasure, and English and Japanese throughout.
* "Match my theme", the [gatecraft_event] shortcode (works on Elementor pages) and a description editor with the Media Library.
* The Gatecraft brand in the admin and About Gatecraft. Your own logo and colours on the ticket pages, emails and tickets, and an optional "Powered by Gatecraft" line, off unless you turn it on.
* Gatecraft Pro adds approval before payment, checkout questions, automatic and group discounts, a waiting list, repeating events, Apple and Google Wallet passes, reminders and messages to ticket holders, Excel exports, more reports and Google Sheets sync.
