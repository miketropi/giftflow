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
| `giftflow_{id}_currency` | filter | Currency that donations through the gateway are recorded in. Defaults to the site currency. |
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
$formatted  = $currency->format_amount(2500); // "$25.00"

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
GET  /wp-json/giftflow/v2/campaign/{id}/settings
POST /wp-json/giftflow/v2/campaign/{id}/settings
```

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
