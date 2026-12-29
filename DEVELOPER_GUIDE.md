# GiftFlow Developer Guide

## Quick Start

### Adding a Custom Block

```php
// 1. Create blocks/my-block/block.json
// 2. Register via filter:
add_filter('giftflow.blocks', function(array $blocks) {
    $blocks[] = plugin_dir_path(__FILE__) . 'blocks/my-block';
    return $blocks;
});
```

### Adding a Payment Gateway (Gateway API v1)

Payment gateways extend `GiftFlow\Gateways\Gateway_Base`, the class that Stripe, PayPal and direct bank transfer use. Add-ons such as GiftFlow Pro register their gateways through the hooks below.

```php
use GiftFlow\Gateways\Gateway_Base;

class My_Gateway extends Gateway_Base {

    protected function init_gateway() {
        $this->id          = 'mygateway';
        $this->title       = 'My Gateway';
        $this->description = 'Custom payment integration.';
        $this->supports    = array(); // Add 'recurring' to offer recurring donations.
    }

    // Runs on the giftflow_payment_methods_settings filter, so it must be public
    // and return the fields it received plus its own.
    public function register_settings_fields( $payment_fields = array() ) {
        $payment_fields['mygateway'] = array( /* settings fields for the payment methods screen */ );
        return $payment_fields;
    }

    public function template_html() {
        return '<button>Pay with My Gateway</button>';
    }

    public function process_payment( $data, $donation_id = 0 ) {
        // Return an array or WP_Error. The form reads $result['requires_action'] and similar keys.
    }
}

// Instantiate inside the registration action. Gateway_Base registers the instance on construction.
add_action( 'giftflow_register_gateways', function () {
    new My_Gateway();
} );
```

Gateway API v1 is the contract that add-ons rely on:

| Extension point | Type | Purpose |
|---|---|---|
| `giftflow_register_gateways` | action | Instantiate your gateway classes. |
| `giftflow_gateways_initialized` | action | Runs after every gateway is registered. |
| `giftflow_payment_methods_settings` | filter | Gateway settings fields. `Gateway_Base` hooks `register_settings_fields()`, which receives the fields array and must return it. |
| `giftflow_donation_form_v2_supported_gateways` | filter | Add your gateway ID to the list of gateways that the v2 form shows. |
| `giftflow_donation_form_v2_preset_amount_gateways` | filter | Gateway IDs whose recurring donations must use one of the campaign's preset amounts. Default `array( 'paypal' )`. See below. |
| `giftflow_gateway_supports_currency` | filter | `( bool $supported, string $gateway_id, string $currency )`, default `true`. Return `false` when your gateway cannot take the campaign currency. See "Currency rule" below. |
| `giftflow_campaign_currency_lock_reason` | filter | `( string $reason, int $campaign_id )`. Return a message to lock the campaign currency, for attempts or subscriptions your add-on keeps outside donation posts. |
| `giftflow_campaign_currency_history` | filter | `( string $currency, int $campaign_id )`. Used by the migration when no donation of the campaign recorded a currency: return the currency of your latest record (for example a P2P attribution). |
| `giftflow_campaign_currency_changed` | action | `( int $campaign_id, string $currency, string $previous )`. Fires after an unlocked campaign changed currency. Update records that follow the campaign currency. |
| `giftflow_{id}_currency` | filter | Deprecated since 1.5.0. No longer changes the currency: every gateway uses the Default Currency. A hooked callback triggers a deprecation notice. |
| `giftflow_payment_observed` | action | Receive a normalized, verified payment observation. Emit observations only after a verified server response or a verified webhook. |
| `giftflow_gateway_api_requirements` | filter | Declare the minimum Gateway API version you need. See below. |

**Client-side gateways.** When the checkout runs in the browser (for example, a payment modal), register a handler with the v2 form:

```js
window.GiftFlowDonationFormV2.registerGateway( 'mygateway', {
    // Add gateway data to the request body before it is sent.
    prepareBody( body, context ) {
        return { ...body, my_token: '...' };
    },
    // Handle the server response. Return true when the handler took over the flow.
    handleResult( json, context ) {
        const result = ( json.data && json.data.payment_result ) || {};
        if ( ! result.requires_action ) {
            return false;
        }
        // Open your modal, then call context.complete( data ) or context.fail( message, code ).
        return true;
    },
} );
```

If `prepareBody` returns nothing, the form keeps the body it passed in. Fields it adds are not part of the retry key, so a retry after a network error reuses the same submission key. While `handleResult` has taken over, the Submit button stays disabled until the handler calls `context.complete()` or `context.fail()`; call one of them on every path, including when the donor closes your modal.

Stripe and PayPal do not register a handler, so their flows are unchanged.

**Preset amounts for recurring donations.** Some gateways charge a recurring donation against a plan with a fixed amount. Add your gateway ID to `giftflow_donation_form_v2_preset_amount_gateways` so that a recurring donation through it uses one of the campaign's preset amounts:

```php
add_filter( 'giftflow_donation_form_v2_preset_amount_gateways', function ( $gateway_ids ) {
    $gateway_ids[] = 'mygateway';
    return $gateway_ids;
} );
```

The form receives the list as `presetAmountGateways`. When the donation type is recurring and one of these gateways is selected, the custom amount input is disabled (`aria-disabled="true"`) and shows a `?` button inside the field whose tooltip explains the rule (text from `amounts.presetOnlyTip` in the form config, translatable), the preset buttons stay selectable, and an amount that is not a preset becomes the first preset. Choosing one-time or another gateway enables the input again, if the campaign allows custom amounts. The server applies the same rule: a recurring submission through a listed gateway whose amount is not a campaign preset is rejected with the validation error `amount_not_preset`. A campaign without preset amounts is not restricted.

**Declaring a version requirement.** The installed Gateway API version is `GIFTFLOW_GATEWAY_API_VERSION` (currently `1`). Declare the minimum you need:

```php
add_filter( 'giftflow_gateway_api_requirements', function ( $requirements ) {
    $requirements['my-addon'] = array(
        'name' => 'My Add-on',
        'min'  => 1,
    );
    return $requirements;
} );
```

When the installed version is lower than `min`, users with the `manage_options` capability see an error notice on the Dashboard and Plugins screens of the site where GiftFlow is active. On multisite the notice appears on each site's own Dashboard and Plugins screens, not on the Network Admin screens, and only to users who have `manage_options` on that site. The add-on remains responsible for turning off its own features in that case.

The version changes only for additive, backward-compatible changes. Behaviour that a version has published stays in place for at least two minor releases.

### Accessing Settings

```php
use GiftFlow\Settings\SettingsRegistry;

// Get global setting: $0.25 minimum
$min = $settings->get('min_amount');

// Get campaign override:
$currency = $settings->get('currency', $campaign_id);

// Get block-level override:
$color = $settings->get('progress_bar_color', $campaign_id, $block_attrs);

// Get all settings:
$all = $settings->get_all();
```

### Using the Container

```php
$container = GiftFlow\Core\Plugin::instance()->container();

$currency   = $container->get(\GiftFlow\Services\CurrencyService::class);
$formatted  = $currency->format_amount(2500); // "$25.00" (minor units of the Default Currency)
$yen        = $currency->format_amount(1000, 'JPY'); // JPY symbol + "1,000": JPY has no decimals

$gateways   = $container->get(\GiftFlow\Gateways\GatewayRegistry::class);
$stripe     = $gateways->get_gateway('stripe');
```

### REST API

```
GET  /wp-json/giftflow/v2/settings
POST /wp-json/giftflow/v2/settings
GET  /wp-json/giftflow/v2/settings/defaults
GET  /wp-json/giftflow/v2/campaigns?per_page=10
GET  /wp-json/giftflow/v2/dashboard/overview
GET  /wp-json/giftflow/v2/dashboard/charts?period=30d
GET  /wp-json/giftflow/v2/dashboard/tracked-campaigns
POST /wp-json/giftflow/v2/dashboard/tracked-campaigns   {"campaign_ids": [12, 7]}
GET  /wp-json/giftflow/v2/campaign/{id}/settings
POST /wp-json/giftflow/v2/campaign/{id}/settings
```

### Dashboard overview page

- `GET giftflow/v1/dashboard/overview` adds `donors_who_gave` (distinct donors with a completed donation, counted once across currencies), `campaigns_ending_month` (active campaigns whose `_end_date` is in the current month) and a `count` per `totals_by_currency` entry.
- Each `recent_donations` row also has `gateway` (the gateway title, filter `giftflow_dashboard_gateway_label`), `avatar_url` (a Gravatar URL that returns 404 when the donor has no image, empty when site avatars are off; filter `giftflow_dashboard_donor_avatar_url`) and `date_short` ("23 Dec, 09:14").
- Overview v3 (F-16): type scale 12, 13, 14, 16, 20 and 28 px only; square cards with a 1px #dcdcde border; Gutenberg-style buttons (`.giftflow-btn`, `--primary`, `--small`, `--block`, `--link`).
- Help tab system info comes from `giftflow_get_dashboard_system_info()` (filter `giftflow_dashboard_system_info`). It is localized as `giftflow_admin.system_info` on the dashboard screen only and holds versions, the Default Currency and enabled gateways with their mode. It holds no keys or URLs.
- Styles: `.__monospace` (amounts, dates, percentages) and the `--gfh-font-sans` / `--gfh-font-mono` system stacks are in `admin/css/_dashboard-view.scss`. No font files.
- The dashboard loads `build/admin.js` and `build/admin.css`. `build/` is git-ignored, so a release must run `npm run build`.

### Tracked campaigns (dashboard)

The "Campaigns Tracking" widget shows campaigns the admin picks, stored per user in the user meta `giftflow_tracked_campaigns` (an ordered array of campaign IDs). `GiftFlow\Services\TrackedCampaigns` reads and saves it.

- Both routes need `manage_options` and the REST nonce (`X-WP-Nonce`, action `wp_rest`). Every ID goes through `absint`; duplicates and zeros are dropped.
- At most 6 campaigns. Saving 7 or more returns `400 giftflow_tracked_campaigns_limit`.
- Only published `campaign` posts can be saved. Others return `400 giftflow_tracked_campaigns_unavailable`, with the IDs in `data.unavailable`.
- Reading never writes. Stored IDs that are no longer published (draft, trash or deleted) come back in `unavailable`, so the settings modal can show them as "Unavailable" for the admin to remove.
- Saving an empty list deletes the meta, and the widget shows the default: the 3 published campaigns with status `active` and the highest progress, ties by newest ID, labelled "Top 3 of N" (N active campaigns).
- The response has `selection`, `unavailable` (`id`, `title`, `post_status`), `is_default`, `campaigns` (with `currency`, and `__goal_amount` and `__raised_amount` formatted in the campaign's currency), `total_active` (default list only), `max` and `campaigns_url`.
- Before 1.5.0 the selection lived in the browser (`localStorage` key `giftflow_dashboard_store`). On the first dashboard load the old list is sent to the account once, only if the account has no selection yet; unpublished IDs are dropped. Then the key is removed.

### Hook Reference

| Hook | Type | Description |
|------|------|-------------|
| `giftflow.services` | Filter | Register additional services in container |
| `giftflow.blocks` | Filter | Register third-party block directories |
| `giftflow.blocks_registered` | Action | Fires after all blocks are registered |
| `giftflow.gateways` | Filter | Filter registered gateway instances |
| `giftflow/donation.created` | Action | Fires when a donation is created |
| `giftflow/donation.completed` | Action | Fires when a donation is completed |
| `giftflow/campaign.published` | Action | Fires when a campaign is published |
| `giftflow/settings.save` | Filter | Filter settings before save |
| `giftflow_campaign_single_content_tabs` | Filter | Modify campaign content tabs |
| `giftflow_campaign_grid_query_args` | Filter | Modify campaign grid query args |
| `giftflow_post_type.registered` | Action | Fires after post type registration |
| `giftflow_recurring_status_labels` | Filter | Labels for recurring statuses on the donor's My Donations list. See below. |
| `giftflow_donation_box_sections` | Action | Sections inside the donation's Transaction Details box. See below. |

### Donation box sections

Gateways and add-ons do not add their own meta box to a donation. They render a section inside the one shared box, **Transaction Details**, through this action:

```php
do_action( 'giftflow_donation_box_sections', $post ); // $post: the donation WP_Post.
```

- **Name and argument:** `giftflow_donation_box_sections`, one argument, the donation `WP_Post`. It fires once per render, after the box's fields and before the renewal link (since 1.5.0).
- **Who may render:** any gateway or add-on, for its own donations only. A section checks the donation first (payment method, its own meta, the capability it needs) and renders nothing when the donation is not its own.
- **Order:** Free's Stripe recurring section uses priority 10 and PayPal 11 (`Donation_Transaction_Meta::render_stripe_recurring_section()` and `render_paypal_recurring_section()`). Use a later priority, for example 20, to appear after them.
- **Markup:** output a block such as `<div class="giftflow-recurring-details">…</div>`. Keep AJAX actions and nonces in the section itself.

```php
add_action( 'giftflow_donation_box_sections', function ( $post ) {
	if ( 'razorpay' !== get_post_meta( $post->ID, '_payment_method', true ) ) {
		return; // Not ours: render nothing.
	}
	echo '<div class="giftflow-recurring-details">…</div>';
}, 20 );
```

### Recurring status labels

The donor's My Donations list shows the recurring status of a parent donation (`_recurring_status`) as a tag. `giftflow_get_recurring_status_label( $status )` returns the text, and `giftflow_get_recurring_status_labels()` returns the full map. Built-in labels:

| Value | Label |
|-------|-------|
| `pending` | Pending |
| `active` | Active |
| `past_due` | Past due |
| `unpaid` | Unpaid |
| `suspended` | Suspended |
| `cancelled` | Cancelled |
| `expired` | Expired |
| `completed` | Completed |

Labels are translatable (text domain `giftflow`). Add or replace labels with `giftflow_recurring_status_labels`:

```php
add_filter( 'giftflow_recurring_status_labels', function ( $labels ) {
    $labels['halted'] = __( 'Halted', 'my-addon' );
    return $labels;
} );
```

A value without a label is shown as stored, with its first letter capitalised. The tag keeps the CSS class `gfw-recurring-status-{value}`.

### Currency rule

The currency belongs to the **campaign**. A new campaign stores the global **Default Currency** (GiftFlow > Settings > General) of that moment in the campaign meta `_giftflow_campaign_currency`. Donation form v2, the classic form, Stripe, PayPal, P2P, rewards and every checkout extension read the campaign currency. Changing the Default Currency later only affects campaigns created afterwards. A request never chooses its own currency.

- **Supported list.** The admin currency list (`includes/currency.php`, filter `giftflow_common_currencies`) is the only list. `CheckoutMoney::supported_currencies()` returns it, limited to ISO 4217 codes, and `CheckoutMoney::is_supported_currency()` checks against it.
- **Campaign currency.** `giftflow_get_campaign_currency( $campaign_id )` (or `CheckoutMoney::campaign_currency()`) returns it; without a campaign, the Default Currency. `CheckoutMoney::require_campaign_currency( $currency, $campaign_id )` returns `true` or a `WP_Error` with the message "This campaign accepts donations in USD only." `CheckoutExtension::prepare()` refuses a component in another currency, so P2P and rewards get the same rule. Form v2 submits the currency it shows (`currency`), and the classic form posts it as a hidden field: both servers refuse a different one. `CheckoutMoney::require_default_currency()` is kept for add-ons built on 1.5.0.
- **Donation currency.** Every donation stores the campaign currency when it is created (`_giftflow_payment_currency`; renewals copy their parent's). `giftflow_get_donation_currency( $donation_id )` returns it, or the campaign currency for older donations. The donation list, the donation screen, receipts, emails and My Donations format the amount with it.
- **Lock.** The currency can change on the campaign screen only while the campaign has no donation. A donation post of any status counts, so a pending checkout attempt and a subscription lock it too. Locked, the field is read-only with the reason "The currency cannot change after donations exist. Create a new campaign to use another currency." The lock is enforced on the meta itself (`update_post_metadata`, `add_post_metadata` and `delete_post_metadata` guards), so the REST API and WP-CLI cannot bypass it. Change it in code with `CampaignCurrency::change( $campaign_id, $currency )`, which returns `true` or a `WP_Error`. Add-ons add their own lock with `giftflow_campaign_currency_lock_reason`.
- **Totals.** Amounts in different currencies are never added together and never converted. `giftflow_get_total_donations_by_currency()` returns the completed donations' totals in major units keyed by currency code, for example `[ 'USD' => 12504.0, 'INR' => 990.0 ]`, most donations first. Each donation counts in its own currency (donation meta, else campaign meta, else the Default Currency), in one query. `giftflow_format_totals_by_currency( $totals )` gives one line per currency joined with " · ", for example "$12,504.00 · ₹990.00". The dashboard overview (`giftflow/v1/dashboard/overview` and `giftflow/v2/dashboard/overview`) returns `total_raised` only when every donation shares one currency; otherwise `total_raised` is `null`. It also returns `totals_by_currency` (a list of `currency`, `total` and `__total`), and `__total_raised` (v1) or `total_raised_formatted` (v2) holds the joined string. `giftflow_get_total_donations_amount()` and its wrapper `GiftFlow\Functions\get_total_donations_amount()` are deprecated since 1.5.0 and kept for third-party code. They return the completed total in the Default Currency only, leaving other currencies out; use `giftflow_get_total_donations_by_currency()` instead.
- **Dashboard chart.** `giftflow_get_donations_overview_stats_by_period( $period )` (`giftflow/v1/dashboard/statistics/charts` as `donations_overview_chart_by_period`, `giftflow/v2/dashboard/charts` as `donations_overview`) returns one amount series per currency and one donor series. The response has:
  - `labels`
  - `currencies`: the codes with donations in the range, most donations first
  - `currency_formats`: per code, `symbol`, `template` and `decimals`
  - `donationsByCurrency`: per code, one amount per label, 0 for an empty period
  - `donorsData`
  - `buckets`: per label, `label`, `donation_amount_by_currency` and `donors_count`

  A currency without donations in the range is left out. `donorsData` counts distinct donors who gave in the period across all currencies; a donation without a donor ID counts as one donor. Before 1.5.0 it counted new donor records. The summed `donationsData` key is removed. The chart draws one line per currency, each on its own axis with its own symbol, plus the donor bars.
- **Campaign raised amount.** `giftflow_get_campaign_raised_amount( $campaign_id )` adds only completed donations in the campaign currency: a donation's `_giftflow_payment_currency`, or the campaign currency when the donation has none. A legacy donation recorded in another currency is left out, not converted. The return value is still a float in the campaign currency, and the `giftflow_campaign_raised_amount` filter still runs.
- **Top donors.** `giftflow_get_top_donors()` groups by donor and currency. A donor who gave in two currencies appears once per currency, and each row has a `currency` key next to `amount`.
- **Migration.** `CampaignCurrency::migrate()` gives every campaign without the meta a currency, once and in batches: the currency of its most recent donation that recorded one, else the add-on history (`giftflow_campaign_currency_history`), else the Default Currency at the time of the first run (kept in the option `giftflow_campaign_currency_migration`). A campaign that already has a currency is never changed, so running it again changes nothing. Until it runs, `giftflow_get_campaign_currency()` reads the same rule without writing.
- **Upgrade backfill and data check.** `GiftFlow\Services\CurrencyDataCheck::run( $dry_run = true, $limit = 200 )` counts campaigns without `_giftflow_campaign_currency`, donations without `_giftflow_payment_currency`, and donations whose stored currency differs from their campaign's stored currency, and lists up to 50 IDs of each. The dry run (the default) writes nothing. An apply run (`run( false, $limit )`) does one batch: campaigns through `CampaignCurrency::migrate()`, then, once every campaign has a currency, donations get `CampaignCurrency::for_donation()` stored only where the meta is missing. Existing values are never overwritten, so a second run changes nothing. Mismatches are reported only, never changed: they are a data question for the admin. Counts in the report are what is left after the run.
  - Automatic: one batch per admin request on `admin_init` (priority 7, after the campaign migration) while the option `giftflow_currency_data_version` is below `CurrencyDataCheck::VERSION` (1). The run that finds nothing left stores the version, and later requests only read the option. There is no admin notice.
  - WP-CLI: `wp giftflow currency-check` (dry run, with the mismatch table) and `wp giftflow currency-check --apply [--limit=N]` (batches until nothing is left).
  - Keys and versions: `_giftflow_payment_currency` (donation meta, since 1.1.15), `_giftflow_campaign_currency` (campaign meta, 1.5.0), `giftflow_campaign_currency_migration` (option, 1.5.0), `giftflow_currency_data_version` (option, integer, 1.5.0). Raise `CurrencyDataCheck::VERSION` in a later release to run the check again.

```php
use GiftFlow\Services\CampaignCurrency;

giftflow_get_campaign_currency( 123 );          // "USD"
giftflow_get_donation_currency( 456 );          // "USD", even after the Default Currency moved to INR
CampaignCurrency::lock_reason( 123 );           // '' while unlocked, else the message
CampaignCurrency::change( 123, 'EUR' );         // true, or WP_Error 'giftflow_campaign_currency_locked'

add_filter( 'giftflow_campaign_currency_lock_reason', function ( $reason, $campaign_id ) {
    return my_addon_has_open_attempts( $campaign_id ) ? CampaignCurrency::lock_message() : $reason;
}, 10, 2 );
```
- **Minor units.** `CheckoutMoney::EXPONENTS` is the ISO 4217 table of decimals (from List One, published 2026-09-17). It is the only source for minor units. Never multiply by 100.

```php
use GiftFlow\Services\CheckoutMoney;

CheckoutMoney::exponent( 'JPY' );          // 0  (USD 2, KWD 3)
CheckoutMoney::to_minor( '19.99', 'USD' ); // 1999
CheckoutMoney::to_minor( '1000', 'JPY' );  // 1000
CheckoutMoney::to_minor( '1.234', 'KWD' ); // 1234
CheckoutMoney::from_minor( 1234, 'KWD' );  // "1.234"
CheckoutMoney::to_minor( '10', 'XYZ' );    // WP_Error: unknown codes never fall back to two decimals
```

`to_minor()` works on the decimal text, so there is no float drift. Extra digits round half away from zero, as the old `round( $amount * 100 )` did, so two-decimal currencies give the same result as before.

**Provider rules on top of ISO.** Stripe takes ISK and UGX in two-decimal form (`Stripe_Gateway::stripe_amount()`, see docs.stripe.com/currencies). PayPal takes HUF and TWD in whole units only (`PayPal_Gateway::paypal_amount_value()`, see developer.paypal.com/reference/currency-codes). Add a gateway's own exceptions in that gateway, after `to_minor()`.

**Gateways that cannot take the currency.** Return `false` from `giftflow_gateway_supports_currency`:

```php
add_filter( 'giftflow_gateway_supports_currency', function ( $supported, $gateway_id, $currency ) {
    return 'mygateway' === $gateway_id ? 'INR' === $currency : $supported;
}, 10, 3 );
```

`$currency` is the campaign currency. Donation form v2 then shows the method as disabled, with the reason "This payment method does not support {CURRENCY}." (`Gateway_API::unsupported_currency_message()`). The v2 and classic form servers refuse the same request with that message. `Gateway_API::gateway_currency( $gateway_id, $campaign_id )` returns the currency a gateway charges for a campaign.

**One currency per page for PayPal.** The PayPal JavaScript SDK takes one currency per page load. GiftFlow loads it with the currency of the campaign on a single campaign page, and with the Default Currency elsewhere. On a page that lists campaigns in different currencies, a PayPal payment for a campaign in another currency can fail, because the order currency differs from the SDK currency. This is not tested yet.

**Withdrawn codes.** Codes with no current ISO 4217 entry were removed from the admin list: BOP, BGN, HRK, EEK, GHC, LVL, LTL, ANG, VEF and ZWD (withdrawn), plus GGP, IMP, JEP and TVD (never ISO codes). A site that still stores one keeps it selected, marked "no longer supported", and admins see a notice until they choose a current currency.

## Class Architecture

```
GiftFlow\Core\AbstractModule ← all domain classes
├── AssetLoader        — script/style enqueuing
├── Compat             — backward compatibility
├── BlockRegistry      — block auto-discovery
├── SettingsRegistry   — settings with inheritance
├── GatewayRegistry    — gateway collection
│
GiftFlow\Gateways\
├── GatewayInterface          — identity + render
├── PaymentProcessorInterface — process payment
├── WebhookHandlerInterface   — handle webhooks
├── SettingsProviderInterface — admin settings
├── AbstractGateway           — base implementation
├── PaymentResult             — immutable result value object
│
GiftFlow\PostTypes\AbstractPostType    — CPT base
GiftFlow\Meta\AbstractMetaBox          — meta box base
GiftFlow\Services\{Currency,Email}Service — shared services
GiftFlow\REST\{Settings,Dashboard,Campaign}Controller — REST endpoints
```
