=== GiftFlow – Donation & Fundraising ===
Contributors: bearsthemes
Tags: donations, fundraising, charity, nonprofit, campaigns
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 8.2
Stable tag: 1.5.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Accept donations with Stripe, PayPal or bank transfer, run fundraising campaigns, and manage donors from your WordPress site.

== Description ==

GiftFlow helps non-profits, charities and community groups raise money directly from their own website. Create campaigns with goals and progress bars, publish a donation form with a popup or inline layout, accept one-time payments through Stripe, PayPal or bank transfer, and keep every donor and gift in one place inside the WordPress admin.

GiftFlow is built on the block editor. Every part of a campaign page, from the donation button to the donor thank-you page, is a block you can place and style without code. It also works with classic themes through templates and shortcodes.

Live demo: [giftflow.beplusthemes.com](https://giftflow.beplusthemes.com/)

https://www.youtube.com/watch?v=zPSbGdzSw4g

= Free features =

**Campaigns**

* Unlimited campaigns with a description, story, image gallery, location, start and end dates.
* Fundraising goal with a progress bar that shows the amount raised and the percentage reached.
* Preset donation amounts and an optional custom amount, with minimum and maximum limits.
* Campaign categories.

**Donations and donors**

* Donation records with status tracking: pending, completed, failed, refunded and cancelled.
* Donor profiles with contact details, address and donation history.
* Anonymous donation option.
* Donor accounts: donors can sign in, register, reset their password and view their donations from a Donor Account page. Optional Google sign-in is available.
* Donation Form v2 with one-time payments through Stripe and PayPal.
* Stripe and PayPal payments in sandbox or live mode, with connection and webhook setup from the settings screen.

**Payment methods**

* Stripe: credit and debit cards.
* PayPal: PayPal Smart Payment Buttons.
* Direct bank transfer: your own bank details and payment instructions, with a reference number for each donation.

**Forms and protection**

* Donation form as a Gutenberg block, a shortcode, or a popup opened from a donation button.
* Google reCAPTCHA (v2 and v3) to block spam submissions.
* Server-side checks on every donation: amounts, campaign status and donation type.

**Email and notifications**

* Donor receipts and thank-you emails when a donation is completed.
* Administrator notifications for new donations.
* Editable email templates and a test email tool.

**Reporting**

* Admin dashboard with total raised, donation counts and recent activity.
* Campaign-level donation list.
* Donation export to CSV, with date filters.
* Event history for each donation.

**Gutenberg blocks (19)**

* Campaign Card, Campaign List, Campaigns Grid, Campaigns Carousel and Campaigns Carousel 2.
* Featured Campaign and Similar Campaign Carousel.
* Campaign Content, Campaign Images, Campaign Location and Campaign Status Bar for single campaign pages.
* Donation Button and Donation Form v2.
* Donor Account and Thank Donor.
* Share Campaign with Facebook, X, LinkedIn, WhatsApp, Pinterest, Reddit and Telegram.
* Donation FAQs, Sponsor Logos, Sponsors Testimonials Carousel and Volunteer CTA.

**Shortcodes**

* `[giftflow_campaign_grid]`
* `[giftflow_campaign_status_bar]`
* `[giftflow_donation_form]`

**Theme support**

* Works with block themes (campaign, donor account and thank-you templates are included) and with classic themes.
* Works with most page builders through the blocks and shortcodes.

**Developers**

* Hooks and filters for donations, campaigns, donors, gateways and emails.
* Gateway API for adding new payment methods.

= GiftFlow Pro =

GiftFlow Pro is an add-on for GiftFlow. It needs the free GiftFlow plugin, which must be active, and an active Pro licence. Get it at [beplusthemes.com](https://beplusthemes.com/products/giftflow-donation-fundraising/).

* **Recurring donations:** monthly recurring donations through Stripe and PayPal, including renewal cycles, payment retries and donor-managed subscription status. Donors can cancel their own subscription from the donor account.
* **Apple Pay and Google Pay:** wallet payments in Donation Form v2 through Stripe.
* **Donation rewards:** a reward catalogue with physical items, digital files and recognition rewards. Rewards can be attached to a campaign, with a minimum donation amount and a quantity limit. Digital files are delivered through expiring, revocable download links with download limits. Administrators track fulfilment with carrier and tracking numbers, and donors receive emails about their rewards. Rewards are also listed in the donor account, and the catalogue can be exported and imported.
* **Recognition rewards:** PDF certificates and a public Supporter Wall. A supporter's name appears on the wall only after they agree to be listed.
* **Peer-to-peer fundraising:** personal fundraising pages under a campaign, with a goal, a story, an image, a thank-you message and a share link. Each person has one page per campaign. Pages go through a review step before they are published, and donations are credited to the fundraiser and to the campaign total. Fundraisers manage their page from their donor account.
* **Donor leaderboard:** a ranking of top supporters for one campaign or the whole site, for this month, this year or all time. It shows podium cards for the top five, tiers and optional badges. Names appear only with the supporter's consent, and anonymous gifts are not counted.
* **Finance and operations export:** donor records, individual gifts and campaign summaries for accounting, audit trails and reporting.
* **MCP AI access:** connect AI assistants to GiftFlow through the Model Context Protocol. Administrators connect with an Application Password, and donors connect with a personal key that they can revoke. Requires WordPress 6.9 or later and the MCP Adapter plugin version 0.7.1 or later. If the adapter is missing, only this feature is turned off.
* **Pro blocks:** Campaign Carousel 3, Campaigns Grid v2, Featured Campaign v2, Donor Card, Donor Leaderboard, Fundraiser Page and Supporter Wall.

= Payment Gateways =

* **Stripe** – credit and debit card payments using the Stripe PHP SDK. Recurring donations need GiftFlow Pro.
* **PayPal** – PayPal Smart Payment Buttons using the PayPal REST API v2. Recurring donations need GiftFlow Pro.
* **Direct Bank Transfer** – manual bank transfer with your own account details.

= Build and source code =

The plugin's JavaScript and CSS files are compiled with Laravel Mix (webpack). The source of every compiled file is included in the plugin. For each `*.bundle.js` file in `assets/js/`, the readable source is the matching `*.js` file in the same folder. The full project, including the build configuration, is available at [github.com/miketropi/giftflow](https://github.com/miketropi/giftflow).

To rebuild the assets:

1. Run `npm install`.
2. Run `npm run dev` to watch for changes during development, or `npm run build` for a minified production build.

== Installation ==

= Install from the WordPress admin =

1. Go to **Plugins > Add New**.
2. Search for **GiftFlow**.
3. Click **Install Now**, then **Activate**.

= Manual installation =

1. Upload the `giftflow` folder to the `/wp-content/plugins/` directory.
2. Activate the plugin from the **Plugins** screen.
3. Go to **GiftFlow > Settings** to configure the plugin.

= After activation =

1. Go to **GiftFlow > Settings** and set your currency and organisation details.
2. Under **Payment Methods**, connect Stripe and/or PayPal, or enter your bank transfer details.
3. Choose the donation form and thank-you pages in the general settings.
4. Create your first campaign under **Campaigns > Add New**, then add a donation block or button to the page.
5. Make a test donation in sandbox mode before you switch to live mode.

== Frequently Asked Questions ==

= Is GiftFlow free? =

Yes. The core plugin is free and includes campaigns, donations, donor accounts, one-time payments through Stripe and PayPal, bank transfer, email notifications and reporting. GiftFlow Pro adds recurring donations, Apple Pay and Google Pay, donation rewards, peer-to-peer fundraising, the donor leaderboard, finance exports and MCP AI access.

= Does GiftFlow support recurring donations? =

Recurring donations are part of GiftFlow Pro. With an active Pro licence, Stripe and PayPal can process monthly recurring donations. The free version supports one-time donations.

= Which payment gateways are supported? =

GiftFlow supports Stripe, PayPal and direct bank transfer. Developers can add other payment methods with the gateway API.

= Can I test payments before going live? =

Yes. Stripe and PayPal each have a sandbox and a live mode. Use sandbox mode with test accounts to check the full donation flow, then switch to live mode in the payment settings.

= Can I customise the donation form? =

You can change the form's accent colour, button text and display options in the block settings. For deeper changes, use the hooks and filters provided by the plugin, or override the templates in your theme.

= Is GiftFlow compatible with page builders and block themes? =

Yes. GiftFlow uses Gutenberg blocks and shortcodes, so it works in the block editor and in most page builders. It includes templates for block themes and template files for classic themes.

= Can I export donation data? =

Yes. The free version exports donations to CSV from the admin, with date filters. GiftFlow Pro adds finance and operations exports for donors, gifts and campaign summaries.

= Does GiftFlow send email notifications? =

Yes. Donors receive a thank-you email when a donation is completed, and administrators receive a notification for new donations. Email templates can be edited from the settings.

= Does GiftFlow protect forms from spam? =

Yes. You can enable Google reCAPTCHA on donation forms. The plugin also checks every donation on the server before it is saved.

= Do donors need an account to give? =

No. Donors can give as guests. Donor accounts are optional and let donors view their donations, manage their profile and, with GiftFlow Pro, manage their subscriptions.

= What are the system requirements? =

WordPress 6.0 or higher, PHP 8.2 or higher, and an SSL certificate for secure payments. Stripe and PayPal each need an account with API keys from that provider.

= Where can I get support? =

Use the support forum on this page for questions about the free version. For GiftFlow Pro, contact Beplus support through [beplusthemes.com](https://beplusthemes.com/products/giftflow-donation-fundraising/).

== Screenshots ==

1. Dashboard: donations and donors chart, campaign tracking and one-click CSV exports.
2. Campaigns list with goal, amount raised, start and end dates, status and categories.
3. Donation form: one-time or recurring gifts, preset amounts, donor details and payment method in one modal.
4. Payment settings: connect Stripe, PayPal or bank transfer and switch between sandbox and live.
5. Donor management: every donor with name, email, phone and address.
6. Donations list with amount, payment method, status, donor, campaign and environment.
7. Campaign page with progress, location, days left, share links and a Donate button.
8. Thank-you rewards in the donation form (Pro): physical gifts and recognition badges unlocked by amount.
9. Payment step: card via Stripe (with Link), PayPal or direct bank transfer.
10. Campaign editor: goal, start and end dates, status and fundraising options.
11. Campaign grid (Pro): searchable, filterable campaign archive with progress and supporters.
12. Featured campaign (Pro): gallery, public supporters, quick amounts and Donate button.
13. Rewards manager (Pro): physical and recognition rewards with minimums, frequency and inventory.
14. Peer-to-peer fundraising (Pro): fundraiser pages, moderation and appreciation emails.
15. Donor account: dashboard with quick actions.
16. Donor account: donation history with date filters and receipt details.
17. Donor account: personal fundraising pages (Pro).

== External Services ==

GiftFlow connects to the third-party services below. A connection is made only when the site administrator enables the related feature, or when a visitor uses it. Review each service's terms and privacy policy before you enable it.

= Stripe (stripe.com) =

GiftFlow uses Stripe to process credit and debit card donations.

* **Service provider:** Stripe, Inc.
* **Service URL:** [https://stripe.com](https://stripe.com)
* **Terms of service:** [https://stripe.com/legal](https://stripe.com/legal)
* **Privacy policy:** [https://stripe.com/privacy](https://stripe.com/privacy)

**Data sent:** donation amount and currency, donor name and email address, billing details if collected, and donation metadata such as the donation ID and campaign ID. Card details are entered in and processed by Stripe; they are not stored on your server.

**When:** when a donor submits a donation with Stripe, when an administrator processes a refund, and when GiftFlow checks webhook signatures to update payment status.

= PayPal (paypal.com) =

GiftFlow uses PayPal to process donations through PayPal accounts and PayPal Smart Payment Buttons. It communicates with the PayPal REST API at:

* Production: [https://api.paypal.com](https://api.paypal.com)
* Sandbox: [https://api.sandbox.paypal.com](https://api.sandbox.paypal.com)

* **Service provider:** PayPal Holdings, Inc.
* **Service URL:** [https://www.paypal.com](https://www.paypal.com)
* **Terms of service:** [https://www.paypal.com/webapps/mpp/ua/useragreement-full](https://www.paypal.com/webapps/mpp/ua/useragreement-full)
* **Privacy policy:** [https://www.paypal.com/webapps/mpp/ua/privacy-full](https://www.paypal.com/webapps/mpp/ua/privacy-full)

**Data sent:** donation amount and currency, donor name and email address, order description, transaction metadata and return URLs.

**When:** when a donor starts a donation with PayPal, when GiftFlow creates and captures a PayPal order, and when an administrator processes a refund.

= Google reCAPTCHA (google.com/recaptcha) =

GiftFlow can use Google reCAPTCHA to protect donation forms from spam and automated submissions.

* **Service provider:** Google LLC
* **Service URL:** [https://www.google.com/recaptcha](https://www.google.com/recaptcha)
* **Terms of service:** [https://policies.google.com/terms](https://policies.google.com/terms)
* **Privacy policy:** [https://policies.google.com/privacy](https://policies.google.com/privacy)

**Data sent:** the visitor's IP address, browser and device information, and interaction data on the form.

**When:** when a donation form with reCAPTCHA is loaded and when a visitor submits it.

= Google Sign-In (accounts.google.com) =

Donor accounts can offer sign-in with Google when the administrator enables it under Options with API Keys > Google login.

* **Service provider:** Google LLC
* **Terms of service:** [https://policies.google.com/terms](https://policies.google.com/terms)
* **Privacy policy:** [https://policies.google.com/privacy](https://policies.google.com/privacy)

**Data sent:** the sign-in request and, after the visitor approves it, the name and email address Google shares with the site.

**When:** when a visitor chooses to sign in with Google.

= Google Maps Platform (developers.google.com/maps) =

GiftFlow can show a campaign's location on a map and look up addresses to place it.

* **Service provider:** Google LLC
* **Service URL:** [https://developers.google.com/maps](https://developers.google.com/maps)
* **Terms of service:** [https://cloud.google.com/maps-platform/terms](https://cloud.google.com/maps-platform/terms)
* **Privacy policy:** [https://policies.google.com/privacy](https://policies.google.com/privacy)

**Data sent:** location queries and map coordinates, your Google Maps API key, and the visitor's IP address, which Google receives when map tiles load.

**When:** when a page with a campaign map is loaded and when an address is geocoded.

= Social sharing (Share Campaign block) =

The Share Campaign block links to the sharing pages of the networks listed below. The site server sends no data to these services. The visitor's browser opens the share link only when the visitor clicks a button.

* **Facebook:** [https://www.facebook.com/sharer/sharer.php](https://www.facebook.com/sharer/sharer.php)
* **X:** [https://twitter.com/intent/tweet](https://twitter.com/intent/tweet)
* **LinkedIn:** [https://www.linkedin.com/sharing/share-offsite/](https://www.linkedin.com/sharing/share-offsite/)
* **WhatsApp:** [https://api.whatsapp.com/send](https://api.whatsapp.com/send) – [Terms](https://www.whatsapp.com/legal/terms-of-service) and [Privacy policy](https://www.whatsapp.com/legal/privacy-policy)
* **Pinterest:** [https://pinterest.com/pin/create/button/](https://pinterest.com/pin/create/button/)
* **Reddit:** [https://reddit.com/submit](https://reddit.com/submit)
* **Telegram:** [https://t.me/share/url](https://t.me/share/url)

**Data sent:** the page URL and title or description that the visitor chooses to share.

= Important privacy notice =

Site administrators are responsible for complying with privacy laws that apply to their site, such as the GDPR. We recommend that you disclose these services in your privacy policy, obtain any consent your jurisdiction requires before personal data is sent, and review each provider's data processing terms.

== Changelog ==

= 1.5.1 =
* Fixed: the goal amount and the preset donation amounts on a campaign show the symbol of the campaign currency, not the site currency. The symbol updates when the currency changes.
* Changed: the campaign Currency field is a searchable select. Each option shows the currency name, code, symbol and countries.

= 1.5.0 =
* Added: a GiftFlow donations widget and a Latest donations widget on the WordPress dashboard. The overview shows per-currency totals, KPIs, campaign tracking and a chart. The latest donations list shows the status, gateway, donor avatar, and an Anonymous tag where it applies. Donors without a record are marked as unknown, with a hover explanation.
* Added: a gateway API contract, so payment gateway add-ons can declare the API version they need.
* Added: a CLI command to check the currency data of donations.
* Changed: the currency switch on the dashboard is a select field.
* Changed: donation form v2 shows gateway icons as SVG and aligns the custom amount prefix.

= 1.4.4 =
* Changed: GiftFlow now requires PHP 8.2 or later. Sites on an older PHP version keep 1.4.3 until PHP is upgraded.
* Changed: the plugin readme is rewritten, with a feature overview, a clear Free and Pro comparison, a promo video and 17 screenshots.

= 1.4.3 =
* Fixed: the donor account donation detail showed "Anonymous: Yes" for every donation. It now shows the correct value.

= 1.4.2 =
* Fixed: donors can cancel their own Stripe subscription from the donor account. Donors can only cancel subscriptions for their own donations. Administrators are not affected.
* Changed: the cancellation history records whether the donor or an administrator cancelled the subscription.
* Changed: an expired page session shows a message to reload the page, instead of a blank error.

= 1.4.1 =
* Changed: donation form fields use a white background with black text.
* Changed: the scrolling column of the donation form is at most 868px tall.
* Changed: the campaign image box no longer has a shadow.
* Fixed: the donation form footer stays above the content on desktop.

= 1.4.0 =
* Added: donor accounts in Donation Form v2. Donors can sign in, create an account and reset their password from a popup over the form. Registration is available when WordPress allows it.
* Added: optional Google sign-in for donors. Set it up under Options with API Keys > Google login.
* Added: first and last name on one row at registration, with a password confirmation field.
* Fixed: after a donor signs in, reward choices and reopening the form work without a page reload.
* Fixed: the sign-in popup no longer jumps while the Google button loads.

= 1.3.0 =
* Added: Apple Pay and Google Pay in Donation Form v2, enabled with the Stripe setting "Enable Apple Pay + Google Pay". This is a GiftFlow Pro feature and needs an active Pro licence.
* Changed: the Apple Pay and Google Pay button appears below the card number field.

= 1.2.1 =
* Changed: tested up to WordPress 7.2.

= 1.2.0 =
* Added: Donation Form v2 popup. The single campaign donate button and the campaign card open the v2 popup. The v1 form remains available.
* Added: Donation Form v2 block with a button or inline display, automatic or chosen campaign, accent colour and button options.
* Added: Donation Form v2 editor preview that shows the button as configured.
* Added: one-time Stripe and PayPal payments in Donation Form v2. Monthly Stripe and PayPal recurring donations need an active GiftFlow Pro licence.
* Changed: a recurring-only campaign without recurring available shows a notice instead of a one-time form.
* Changed: the Donation Form v2 open-donate event works on pages that only have an inline form.

= 1.1.17 =
* Fixed: Stripe amounts are rounded to minor units, so 19.99 is charged as 1999 cents (one-time and recurring).
* Fixed: donation submissions are validated on the server: global minimum and maximum amounts, campaign existence and status, donation-type settings and preset-only amounts.
* Fixed: the campaign Donations tab and the dashboard "Total raised" count only completed donations.
* Fixed: donor accounts are created only when a donation is completed. The welcome email links to set a password instead of sending a plain-text password.
* Fixed: donor names are split into first and last name. Donation ownership checks are case-insensitive.
* Fixed: the campaign status bar shows the goal, amount raised and progress correctly.
* Fixed: bank transfer reference numbers are validated on the server, are longer and must be unique.
* Fixed: Stripe and PayPal use the site currency by default instead of USD.
* Fixed: CSV export requires the manage_options capability, honours the date filters and protects against spreadsheet formula injection.
* Fixed: reCAPTCHA handles transport failures and treats an incomplete key pair as disabled, instead of blocking every donation.
* Added: the Share block supports a custom URL.

= 1.1.16 =
* Fixed: the donor account dashboard no longer shows a warning for logged-in users without a matching donor record.
* Fixed: the anonymous donation option is honoured for every checkbox value that means "yes".
* Fixed: a refused checkout extension is returned as an error and can stop the payment.
* Added: extension points for adding tabs to the Campaign Details meta box, and a filter for a campaign's raised amount.

= 1.1.15 =
* Added: a sidebar slot in the donor account navigation for extensions.
* Improved: the donor account navigation stays in place on wide screens.
* Fixed: the donor thank-you email is sent once, when a donation is completed, for every payment method.
* Fixed: the admin new-donation notification waits for a confirmed payment for Stripe and PayPal.

= 1.1.14 =
* Added: Stripe and PayPal connection management with Sandbox and Live configuration. Each profile stores its own credentials and webhook endpoint.
* Added: Connect and Auto Configure creates the webhook endpoint through the provider's API. Check Configuration reports differences and Repair fixes them.
* Improved: each payment is tied to the environment that created it, so sandbox and live data never mix.
* Fixed: PayPal order capture no longer fails because of a missing JSON content type.

= 1.0.16 =
* Fixed: a JavaScript conflict between the PhotoSwipe library and WooCommerce. PhotoSwipe has been removed.
* Added: a built-in lightbox for campaign image galleries.

= 1.0.15 =
* Fixed: a redirect problem on donation-related pages.

= 1.0.14 =
* Added: block theme templates for campaigns, donor accounts and thank-you pages.
* Added: the Thank Donor page template and block.
* Improved: the admin onboarding notice and help links.
* Fixed: compatibility with WordPress 6.9 and third-party caching plugins.

= 1.0.1 =
* Initial public release: donation management, Stripe and PayPal payments, campaigns, Gutenberg blocks, admin dashboard, CSV export and email notifications.

== Upgrade Notice ==

= 1.4.4 =
GiftFlow now requires PHP 8.2 or later. Check your PHP version before you update.

= 1.4.3 =
Fixes the anonymous donation label in the donor account. No action needed.

= 1.4.0 =
Adds donor accounts and optional Google sign-in to Donation Form v2. Existing donations are not changed.

= 1.0.1 =
Initial release of GiftFlow. Configure your payment gateway settings after installation.
