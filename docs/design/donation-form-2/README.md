# Donation Form v2 (`giftflow_donation_form_2`): UI Spec

A new donation form with a React frontend. Logic is the same as `giftflow_donation_form` (v1); v2 improves the UI/UX only. This phase is spec only, not implemented yet.

## Scope and phases

- **Phase 1 (current):** a shortcode, `[giftflow_donation_form_2]`. Shortcodes give flexible placement while the form settles.
- **Phase 2 (later):** a Gutenberg block, converted from the shortcode once it is stable. The block reuses the same template and JS bundle. Nothing in phase 1 should block that conversion.

## Changes from the first draft

Changes made after review of the first draft. Each one is marked as a decision or a correction.

| # | Change | Type |
|---|--------|------|
| 1 | Scope limited to a shortcode in phase 1. Gutenberg block moved to phase 2. | Decision |
| 2 | Popup AJAX handler must choose the shortcode by a `form` parameter (`form=2` renders v2). The handler currently always renders `giftflow_donation_form`. Shortcode `giftflow_donation_form_2` must be registered. | Superseded by #20 (v2 uses its own AJAX actions; v1 handler is not changed) |
| 3 | `donationFormLoaded` payload must match v1 (`{self, form}`), because Stripe, PayPal and reCAPTCHA read `e.detail`. | Correction |
| 4 | Submit body is JSON (`Content-Type: application/json`), not `FormData`. The server reads `php://input`. | Correction |
| 5 | `donation_type` sent by the client is `one-time` or `recurring`. Campaign meta keys are `_one_time` and `_recurring`. The mapping must be explicit. | Correction |
| 6 | v2 markup must not use the class `.donation-form`. v1 auto-initializes that class (`assets/js/forms.js`). | Correction |
| 7 | Mobile uses one page with a reward accordion, not the two-step wizard of v1. | Decision (intentional UX change) |
| 8 | The Pro hook for blocking rewards with bank transfer is `giftflow_pro_rewards_gateway_supported` (`giftflow-pro/src/Rewards/Checkout.php`). | Correction |
| 9 | Server must enforce the 2-decimal rule for custom amounts, not only the client. | Correction |
| 10 | Server must enforce length limits (name ≤ 100, message ≤ 500), not only the client. | Correction |
| 11 | `GiftFlowModal` (`assets/js/util/modal.js`) dispatches no events today. Adding the v2 events is part of the implementation, not existing behavior. | Correction |
| 12 | Canvas labels, sample data and UI copy must be in English (see Language). | Decision |
| 13 | Section H (states) redrawn to match the main desktop UI: same colors, radius, input, chip, card and CTA styles. | Correction |
| 14 | Payment method icons use the plugin's own SVGs from `includes/icons.php`: `credit-card` (Stripe), `paypal` (PayPal), `bank` (Bank transfer). The main UI payment cards show the same icons next to the label. | Correction |
| 15 | Added H11 (thank-you panel) and H12 (error panel). Content and layout follow `templates/donation-form-thank-you.php` and `templates/donation-form-error.php`; the v2 template reuses both. | Decision |
| 16 | Shortcode gets `display` (inline or modal), `button_text`, `default_amount` and `class`. Modal trigger uses the existing `donation-btn` markup and `donationButton_Handle`, not `data-giftflow-donate`. | Decision |
| 17 | React owns the whole flow (state, reward, P2P, payment, submit) in Free and Pro. No vanilla JS reward UI. | Decision |
| 18 | Free is the base platform with the same features as v1. Pro extends it through a JS extension API and PHP hooks/filters. Pro does not change the DOM. | Decision |
| 19 | New Free functions for v2 (config, contract version, legacy bridge). Pro's current DOM and eventHub integration is replaced by the extension API. | Decision |
| 20 | Isolation from v1: v2 gets its own AJAX actions (`giftflow_get_campaign_donation_form_v2`, `giftflow_donation_form_v2`), nonces, trigger script, validator and handler. v1 files are not edited. Shared code is only called, never changed. | Decision |
| 21 | Pro's minimum Free version for v2 is enforced by the v2 contract check at runtime (`giftflow_donation_form_v2_contract_version()`), with a `Requires Plugins` version as a secondary check. The number is set at release. | Decision |
| 22 | Full separation from v1 (Changes #20 extended). v2 uses only `giftflow_donation_form_v2_*` names for slots, filters and actions. v2 never fires a v1 name, so v1 panel hooks (`hooks.php`) and v1 filters cannot run on v2. Pro registers its v2 listeners on v2 names; its v1 listeners stay for v1. | Decision |
| 23 | reCAPTCHA: the v2 handler calls the existing function `giftflow_donation_form_validate_recaptcha()` directly, not through the v1 action hook. Generic backend pieces that are not tied to v1 stay shared: donation creation, gateway dispatch, `giftflow_checkout_extension_*`, `giftflow_donation_after_payment_processed`, gateway nonces and scripts. | Decision |
| 24 | Goal: when v2 is stable, v1 (`Forms::process_donation`, v1 template, v1 JS, `hooks.php` panel attachments) can be removed without touching v2. Shared generic pieces in #23 stay. | Decision |
| 25 | Reward states H13–H18 added, taken from Pro's i18n strings (`giftflow-pro/src/Rewards/Admin.php`): sold out, below minimum, already received, currency mismatch, campaign not accepting rewards, reward unavailable after selection. | Decision |
| 26 | Pro reward UI is React. Direction A chosen: Free owns the React runtime and form; Pro registers its reward component through `registerSection`. The bank-transfer lock is owned by React: Free reads the `bankSupportsRewards` flag and disables the option in state. Pro does not write to the DOM. | Decision |
| 27 | Field contract checked in code (see §8b). Two dependencies were missing from the spec: PayPal reads `amount` (set by its JS from `donation_amount`), and Stripe reads `payment_method_id` (set by its JS after Stripe Elements). v2 must provide both. | Finding |
| 28 | PayPal: v2 sends both `amount` and `donation_amount`. TODO comments in v1 code mark the `amount` fallback for cleanup when v1 is removed. | Decision |
| 29 | Phase 1 scope: v2 offers Direct Bank Transfer only. Stripe and PayPal are added in phase 2 through a v2 bridge. The gateway list is filtered by `giftflow_donation_form_v2_supported_gateways` (default `['direct_bank_transfer']`). | Decision |
| 30 | Recurring needs a gateway that declares `recurring` in its supports and has `<id>_recurring_enabled` on (same rule as v1 UI). The server enforces it (`gateway_no_recurring`). The recurring option is hidden when no v2 gateway qualifies. | Decision |
| 31 | Server errors not tied to a visible field (for example `campaign_closed`) are shown in the banner, not dropped. | Decision |
| 32 | Implementation status (phase 1): backend, validator, React inline and modal, trigger, bank flow. Verified in WordPress Playground (see Implementation status). Not yet done: Stripe, PayPal, client reCAPTCHA token, Pro integration. | Status |
| 33 | Rewards are not offered with Direct Bank Transfer in v2 (Pro rule, product decision). PayPal is locked for rewards in v2 as a temporary technical limit: its checkout extension is not wired into the v2 PayPal flow yet (`paypal_unsupported`). Lift it when that is built. | Decision (bank, product); Limit (PayPal, technical) |
| 34 | Reward with recurring: eligibility follows the reward `frequency` option, not whether the donor gave before. `once_per_donor`: refused while this donor holds or has received this reward in this campaign (a reserved hold blocks until it expires, as one-time giving does); a donor who gave earlier without taking the reward may take it later. `every_eligible_donation`: always eligible. The reward is claimed when the first payment completes (monthly PayPal). Enforced by Pro. | Decision (product), confirmed by Mike |
| 35 | Stripe: `return_url` is sent on every PaymentIntent create and every confirm (`prepare_payment_intent_data`, `confirm_donation_intent`, v1 `handle_return_url`). Earlier `confirm_exception` errors (donations 2451 to 2456) came from confirms made before this fix. None since 2457. | Decision |
| 36 | Stripe recurring in v2: a 3DS first invoice returns `requires_action` (the form confirms it with `confirmCardPayment`). A paid first invoice completes the donation in the same request, and 3DS completion goes through the subscription's latest invoice, so the paid observation uses the invoice ID like `invoice.paid`. The webhook skips the duplicate first-payment event when already completed. The `giftflow_v2_hook_<id>` option is kept as the one-time claim for `giftflow_donation_after_payment_processed`: about one row per 3DS donation, not autoloaded, not removed. | Decision |
| 37 | Multi-component checkout extension (Free Core, design only, not implemented). Core holds up to two components, one per owner, each with its own `attempt_key`, state and replay. Observation keys are unique per component. Contract version 2. Details in section 15. | Decision (technical, Free) |

## Files

| File | Content |
|------|---------|
| `donation-form-2-spec.excalidraw` | Desktop and mobile wireframes, annotations 1–10, flow D, validation E, hooks F, animation G |
| `donation-form-2-spec.png` | Preview image of the file above |
| `README.md` | This file: flow, validation, hooks, filters, animation, icons, tokens |

Open the canvas at `http://localhost:3000/` (local Excalidraw). The canvas currently has 388 elements.

## Language

This README, the canvas (`donation-form-2-spec.excalidraw`) and the PNG preview all use English copy. Sample names use international examples (e.g. "Alex M.").

## 1. Shortcode and display modes

Shortcode: `[giftflow_donation_form_2 campaign_id=ID display=inline|modal]`

Phase 1 ships the shortcode only. The Gutenberg block (phase 2) takes the same attributes.

### Attributes

| Attribute | Type | Default | Description |
|-----------|------|---------|-------------|
| `campaign_id` | int | `0` | Required. Campaign to donate to. Renders nothing if empty or invalid. Same as v1. |
| `display` | `inline` or `modal` | `inline` | `inline`: the form is rendered in the page. `modal`: renders a "Donate Now" button that opens the form in a modal. |
| `button_text` | string | `Donate Now` | Label of the trigger button. Used only when `display="modal"`. |
| `default_amount` | float | First preset, or `10` | Preselected amount. Same as v1. In modal mode it is passed to the popup as the preset. |
| `class` | string | empty | Extra CSS class. Added to the wrapper in inline mode, or to the trigger button in modal mode. |

Examples:

```
[giftflow_donation_form_2 campaign_id=12]
[giftflow_donation_form_2 campaign_id=12 display=modal button_text="Give now" default_amount=50 class="my-cta"]
```

Modal width follows the global `modalWidth` setting (default `720px`). A per-shortcode override is an open question (see section 9).

### Inline mode

The server renders the template and React mounts into `.giftflow-form[data-campaign-id]`. The data is the same as v1.

### Modal mode

The shortcode renders a trigger button with the same markup and data attributes as the existing `giftflow/donation-button` block. A new v2 trigger script (`assets/js/donation-form-v2-trigger.js`) handles the click. `assets/js/util/donation-button.js` is not changed.

```html
<button type="button" class="donation-btn giftflow-v2-trigger [class]"
        data-campaign-id="12"
        data-campaign-title="Campaign title"
        data-preset-amount="50">Donate Now</button>
```

Click flow: the v2 trigger calls the new AJAX action `giftflow_get_campaign_donation_form_v2` (nonce `giftflow_common_nonce`), opens `GiftFlowModal`, and React mounts inside the modal.

**Isolation:** v1's `giftflow_get_campaign_donation_form` and `donation-button.js` keep their current behavior. v2 uses its own action, which renders `giftflow_donation_form_2`.

**Disabled state:** the button gets `donation-btn--disabled` when the campaign is not `publish` or is `closed` or `pending`. Same rule as the block.

Inline and modal share one template and one JS bundle. Modal mode does not duplicate logic.

## 1b. Architecture: React-first, Free base, Pro extensions

Decided after the Pro review. Applies to both Free and Pro.

### Principles

- **React owns all UI state and behavior** for the whole flow: donation type, amount, donor data, reward, P2P, payment method, gateway fields, validation, submit and result.
- **PHP renders a shell only.** The container `.giftflow-form[data-campaign-id]` carries a JSON config in `data-config`. PHP also runs `do_action` slots so Pro can output server-side markup where needed.
- **Pro extends, never mutates the DOM.** Pro registers React sections and filters through the JS extension API, and uses PHP hooks for server logic.
- **v1 compatibility is a bridge, not the design.** v2 keeps the v1 names and events that existing gateway JS and integrations read, but nothing in v2 is built on top of DOM scraping.

### Free vs Pro

| Area | Free | Pro |
|------|------|-----|
| Shortcode, modal trigger, AJAX | Yes (`giftflow_donation_form_2`, new v2 AJAX actions) | Not involved |
| React form: type, amount, donor, payment selection | Yes | Not involved |
| Gateway fields (Stripe Elements, PayPal, bank info) | Yes | Not involved |
| Validation (client and server) | Yes | Adds reward rules via filter |
| Submit pipeline and result panels | Yes | Adds reward and P2P fields via filter |
| Reward section | Empty by default; no UI | React section registered through `registerSection` |
| Reward REST calls | None | Existing `giftflow-pro/v1` routes |
| Bank-transfer rule for rewards | Generic `paymentMethods` filter | Registers its rule on that filter; server still enforces `giftflow_pro_rewards_gateway_supported` |
| P2P section | Slot only | React section registered through `registerSection` |
| License gating | None | Pro registers only when the license is active |
| Compatibility bridge (hidden inputs, `eventHub`) | Yes | Reads only, through the bridge |

### New Free functions

PHP (new class `GiftFlow\Frontend\Donation_Form_V2`; global helpers use the `giftflow_` prefix). All are new; none change v1 functions:

| Function | Purpose |
|----------|---------|
| `giftflow_donation_form_v2_contract_version(): int` | Returns `1`. Pro checks this before registering. Increase it when a hook or JS API signature changes. |
| `giftflow_donation_form_v2_config( int $campaign_id, array $args ): array` | Builds the React config (campaign, amounts, gateways, donor prefill, options). Filter: `giftflow_donation_form_v2_config`. |
| `giftflow_donation_form_v2_bridge_markup( array $args ): string` | Outputs hidden `donation_amount` and `payment_method` inputs, kept in sync by React, for v1 gateway JS. Filter `giftflow_donation_form_v2_legacy_bridge` (default `true`). |
| `giftflow_donation_form_v2_fields( array $fields, array $context ): array` | Server-side final field map before `giftflow_donation_form_before_process_donation`. |
| `giftflow_donation_form_v2_validate( array $data ): array\|WP_Error` | v2 validator. Includes the gateway-enabled check. Separate from `Forms::validate_donation_data`, which v1 keeps. |
| `Donation_Form_V2::ajax_get_form()` / `ajax_submit()` | Handlers for `giftflow_get_campaign_donation_form_v2` and `giftflow_donation_form_v2`. |

Slots (PHP `do_action`, v2 names only, fully separate from v1):
`giftflow_donation_form_v2_before_form`, `giftflow_donation_form_v2_before_donor_information`, `giftflow_donation_form_v2_after_donor_information`, `giftflow_donation_form_v2_after_payment_method`, `giftflow_donation_form_v2_after_form`.

JS (global `window.GiftFlowDonationFormV2`):

| API | Purpose |
|-----|---------|
| `registerSection({ id, position, component, isVisible(state) })` | Adds a React section at `before_form`, `before_donor_information`, `after_payment_method` or `after_form`. Pro uses it for rewards and P2P. |
| `addFilter(name, fn)` | Filters: `paymentMethods` (list with `disabled` and `reason`), `validation` (extra errors), `fields` (submit payload), `summaryLines`, `ctaLabel`. |
| `addAction(name, fn)` | Subscribes to the `giftflow:*` events listed in section 4. |
| `eventHub` | Adapter with `on` and `emit` for the v1 names `donationFormBeforeSubmit`, `donationFormAfterSubmit`, `donationAmountChanged`, `paymentConfirmed`. Keeps the v1 Stripe and PayPal scripts working. |
| `getFields()` | Returns the live field map used by v1 gateway JS. |

### How Pro plugs in

- **Rewards:** `registerSection` at `before_donor_information`, data from the existing REST routes. Payload added through the `fields` filter (`reward_id`, `checkout_session`), not through `eventHub` injection.
- **Bank-transfer rule:** a `paymentMethods` filter marks `direct_bank_transfer` as `disabled` with a reason when a reward is selected. The server rule `giftflow_pro_rewards_gateway_supported` still enforces it.
- **P2P:** `registerSection` at `before_form`, session carried in the `fields` filter.
- **Separation:** Pro registers its v2 listeners on the `giftflow_donation_form_v2_*` names. Its v1 listeners are unchanged and only affect v1 forms.
- **Contract check:** Pro registers its integration only if `giftflow_donation_form_v2_contract_version()` is supported. Without Free v2, Pro's v2 integration does nothing.

### Compatibility with the current Pro code

Pro's current reward and P2P code (vanilla TypeScript, DOM reads) targets v1 only. It keeps working for v1 forms. For v2, Pro migrates to the extension API. The bridge is removed once Pro no longer needs it.

## 2. Flow

Lane D of the canvas shows three paths:

1. **Inline:** shortcode → server renders template (same data as v1) → React mounts → event `giftflow:form:mounted`.
2. **Popup:** v2 trigger button → AJAX `giftflow_get_campaign_donation_form_v2` with nonce `giftflow_common_nonce` → `GiftFlowModal` opens and injects HTML → React mounts → event `giftflow:form:open`, then `giftflow:form:mounted`.
3. **Submit:** React validates on the client → event `giftflow:beforeSubmit` → AJAX `giftflow_donation_form_v2` (nonce `giftflow_donation_form_v2`) → v2 validator and handler → `giftflow:success` or `giftflow:error`.

**Decision:** v2 has its own AJAX actions and nonces. v1 endpoints are not changed, so v1 keeps working even if v2 has a bug. Shared logic (gateway dispatch, donation creation, mail, currency formatting) is called as-is. Where v2 needs different behavior, a v2 function is added instead of changing the shared one.

**Mount order:** same as v1. `donationFormLoaded` fires after the payment panel is visible, so Stripe and PayPal JS can mount their elements.

**`donationFormLoaded` payload:** `{self, form}`, as in v1. `form` is the DOM element containing `input[name="payment_method"]`.

**Request format:** JSON body with `Content-Type: application/json`.

**Selector:** v2 markup does not use `.donation-form`.

## 3. Validation

### Client (React), runs on blur and on submit

| Field | Rule | Message |
|-------|------|---------|
| Amount | Number, > 0, within `[min_amount, max_amount]` (`giftflow_general_options`) | Below the amount input |
| Custom amount | At most 2 decimal places (step 0.01) | Below the amount input |
| Amount (campaign disables custom) | Preset values only | Chips only |
| Donation type recurring | Only when the campaign enables `_recurring` | Recurring card hidden |
| Name | Required, trimmed, max 100 characters | Below the field |
| Email | Required, valid format (`validateValue('email')`) | Below the field |
| Message | Max 500 characters, optional | Character counter |
| Reward | Login required, meets minimum, in stock | Status on the card (`belowMin`, `unavailable`) |
| Reward + bank transfer | Blocked in the UI (Pro rule) | Notice on the reward bar |
| Payment method | Gateway must be enabled and support the selected type | Card hidden or disabled |
| Card (Stripe) | Error from Stripe Elements | Below the card field |

### Server (`Forms::validate_donation_data`), always runs again

- Amount > 0, ≥ min, ≤ max.
- Amount has at most 2 decimal places when custom. **To add.**
- Campaign must be `publish`, not `closed` or `pending`.
- Name and email are valid; `payment_method` is not empty.
- Name ≤ 100 characters and message ≤ 500 characters. **To add.**
- `donation_type` maps to `_one_time` or `_recurring` (see Changes #5).
- When custom amounts are disabled, amount must be one of the presets.
- Nonce `giftflow_donation_form_v2`, and reCAPTCHA if enabled. The v2 handler calls `giftflow_donation_form_validate_recaptcha()` directly, not through a v1 hook.
- **New compared with v1:** check that the gateway is enabled. Added only in the v2 validator. The v1 validator is not changed.
- Reward: `CheckoutExtension::prepare()`. Pro adds eligibility checks.

Order: nonce → sanitize → reCAPTCHA → validate.

### Error states

- Field error: shown inline, `aria-invalid="true"`, focus moves to the first invalid field, shake animation.
- Server error: banner above the CTA, mapped by `code` from the JSON response.
- Submitting: CTA disabled with a spinner; double submit is blocked until a response arrives.
- Network error or timeout: generic message, entered data is kept.

## 4. Hooks and filters

### Shared generic hooks (kept, not v1-specific)

| Type | Name | Arguments |
|------|------|-----------|
| filter | `giftflow_checkout_extension_prepare` | `$extension`, `$fields`, `$context` |
| action | `giftflow_checkout_extension_bound` / `_failed` | — |
| action | `giftflow_donation_after_payment_processed` | `$donation_id`, `$payment_result` |

### v2 hooks and slots (new, fully separate from v1)

| Type | Name | Arguments |
|------|------|-----------|
| filter | `giftflow_donation_form_v2_config` | `$config`, `$campaign_id`, `$args` |
| filter | `giftflow_donation_form_v2_fields` | `$fields`, `$context` |
| action | `giftflow_donation_form_v2_before_process_donation` | `$fields` |
| filter | `giftflow_donation_form_v2_legacy_bridge` | `$enabled` (default `true`) |
| filter | `giftflow_form_v2_donation_types` | `$types`, `$campaign_id` |
| filter | `giftflow_form_v2_donation_form_atts` | `$atts`, `$campaign_id` |
| filter | `giftflow_donation_form_v2_amount_step` | `$step` |
| filter | `giftflow_donation_form_v2_payment_method_supports_class` | `$class`, `$supports`, `$method` |
| action | `giftflow_donation_form_v2_before_form` | `$args` |
| action | `giftflow_donation_form_v2_before_donor_information` | — |
| action | `giftflow_donation_form_v2_after_donor_information` | — |
| action | `giftflow_donation_form_v2_after_payment_method` | `$args` |
| action | `giftflow_donation_form_v2_after_form` | `$args` |

### New in v2 (CustomEvent on `document`, with `detail`)

| Event | Detail | Notes |
|-------|--------|-------|
| `giftflow:form:mounted` | `{form, campaignId}` | After React finishes mounting |
| `giftflow:form:open` | `{campaignId}` | Popup only |
| `giftflow:form:close` | `{reason}` | `x`, `overlay`, `escape`, `success` |
| `giftflow:amount:change` | `{amount, type}` | |
| `giftflow:reward:select` | `{rewardId}` | Pro |
| `giftflow:payment:change` | `{method}` | |
| `giftflow:beforeSubmit` | `{fields, resolve, reject}` | Cancelable; supports async |
| `giftflow:success` | `{donationId}` | |
| `giftflow:error` | `{code, message}` | |

**Compatibility:** still fires `donationFormLoaded` and supports v1's `initDonationForm`, so Stripe/PayPal JS and existing integrations keep working.

## 5. Animation

| Situation | Motion |
|-----------|--------|
| Inline open | Fade in + translateY 8px, 240ms |
| Popup open, desktop | Overlay fade 200ms; card scale .96 → 1, 240ms ease-out |
| Popup open, mobile | Bottom sheet slides up 280ms, `cubic-bezier(.2,.8,.2,1)` |
| Close | Reverse, 180ms |
| Select type / amount / reward | Scale 1 → 1.02 → 1, 150ms |
| Reward accordion | Height auto, 200ms |
| Step or section change | Opacity + translate 6px, 180ms |
| Progress bar | Width 0 → 39.58% over 600ms on mount (**placeholder**; see Open questions #6) |
| Field error | Shake 3px × 2, 240ms, red border |
| CTA while submitting | Spinner, 800ms linear loop |
| `prefers-reduced-motion` | Remove transforms, keep opacity |

## 6. Border radius

Excalidraw only has adaptive roundness (type 3), so the canvas uses it for every rounded shape. The px values below are the targets for CSS:

| Token | px | Used for |
|-------|----|----------|
| `--gf2-radius-modal` | 20 | Modal, mobile sheet, left and right panels |
| `--gf2-radius-card` | 12 | Donation type card, reward card, payment card, accordion |
| `--gf2-radius-control` | 8 | Input, amount chip, CTA, card number |
| `--gf2-radius-pill` | 999 | Radio, close X button, dot |

Sticky mobile header and footer use the same radius role as the modal. No square corners remain.

## 7. Icons

All icons are Lucide SVGs from `lucide-react` 0.544.0. Stroke width 2, `currentColor`, size 12–20px. **Open:** the version in the repo has not been verified (see Open questions #7).

| Icon | Used for |
|------|----------|
| `info` | Min/max hint, reward hint, donation type hint |
| `x` | Modal close button |
| `chevron-down` | Reward accordion (mobile) |
| `gift` | "Your reward" label (mobile) |
| `credit-card` | Card number field, Stripe icon |
| `lock` | Security note below the CTA |
| `arrow-right` | "Complete Donation" CTA |
| `repeat` | Recurring card (planned) |
| `heart` | One-time card (planned) |
| `paypal` | PayPal method (plugin SVG from `includes/icons.php`, not the Lucide `wallet`) |
| `bank` | Bank transfer method (plugin SVG from `includes/icons.php`, same glyph as Lucide `landmark`) |
| `circle-alert` | Validation error icon (planned) |
| `eye-off` | Anonymous donation checkbox (planned) |

## 8. Parity with v1

- Shortcode attributes `campaign_id` and `default_amount`: kept.
- Gateways filtered by `is_enabled()`: kept.
- One-time and recurring donation types: kept.
- Logged-in users: name and email prefilled and read-only: kept.
- Fields `donor_name`, `donor_email`, `donor_message`, `anonymous_donation`, `campaign_id`, `wp_nonce`, `recurring_interval`: kept with the same names.
- Thank-you and error panels: v2 has its own prefixed copies of the v1 markup, so v1 panel hooks in `hooks.php` are never triggered by v2.
- reCAPTCHA: same check, called directly by the v2 handler. P2P and Rewards: Pro registers on the v2 slots.
- **New:** server checks that the gateway is enabled (v2 validator only; v1 is unchanged).
- **Intentional difference:** mobile is one page, not the two-step wizard (Changes #7).

## 8b. Verified gateway and Pro contracts (code audit)

Checked against code on the current branch. The first two tables are fields the gateway reads from the submitted payload. v2 must send the same keys.

| Gateway | Field read from payload | Set by | Required |
|---|---|---|---|
| All | `_checkout_extension` | `CheckoutExtension::prepare` (Free) / Pro reward JS | optional |
| Stripe | `donation_amount` | form input | yes |
| Stripe | `payment_method_id` | `stripe-donation.js` via `onSetField` after Stripe Elements | yes (card) |
| Stripe | `campaign_id`, `donor_email`, `donor_name` | form fields | yes |
| Stripe | `donation_type`, `recurring_interval`, `recurring_number_of_times` | form fields | recurring only |
| PayPal | `amount` | `paypal-donation.js` copies `donation_amount` into `amount` | yes |
| PayPal | `donation_amount`, `campaign_id`, `donor_email`, `donor_name`, `donation_type` | form fields | yes |
| PayPal | `donor_message`, `anonymous_donation`, `recurring_interval` | form fields | optional / recurring |
| PayPal | `orderID` (capture), `donation_id` (process) | PayPal SDK / server | flow-specific |
| Bank transfer | `donation_amount`, `reference_number` | form / server | `reference_number` optional |

Decision (#28): v2 sends both `amount` and `donation_amount` to PayPal. No v1 behavior changes. When donation form v1 is removed, the server reads `donation_amount` only and the `amount` fallback is deleted. Code TODOs mark this spot: `assets/js/paypal-donation.js` (create-order and subscription) and `includes/gateways/class-paypal.php` (`ajax_create_order`).

Nonces used by gateway AJAX: `giftflow_paypal_nonce` (create/capture/subscription), `giftflow_donation_nonce` (process), `giftflow_stripe_nonce` (Stripe cancel). v2 uses its own nonce for its handler and does not reuse these.

Pro contracts (verified):

- Rewards: `giftflow_checkout_extension_prepare` (`Rewards\Module::prepare_extension`), `_bound` (`Checkout::bind`), `_failed` (`Checkout::failed`), `giftflow_payment_observed` (`Claims::observe`), `giftflow_bank_transfer_environment`, `giftflow_donation_detail_table_rows`. Bank rule: `Checkout::gateway_supports_rewards()` with filter `giftflow_pro_rewards_gateway_supported`, enforced in `Checkout::prepare`.
- P2P: `giftflow_checkout_extension_prepare` (`P2P\Checkout::prepare`), `_validate_binding` (`P2P\Checkout::validate_binding`, defined in Free `CheckoutExtension::bind`), `_failed` (`P2P\Checkout::failed`), `giftflow_donation_after_payment_processed` (`P2P\Module::on_payment_processed`), `giftflow_donation_form_before_form` (`PublicPage::form_fields`, which renders `p2p_session`), `giftflow_paypal_subscription_created`, `giftflow_stripe_recurring_renewal_created`, `giftflow_paypal_recurring_renewal_created`.
- P2P session is read from `input[data-gf-p2p-session], input[name="p2p_session"]` (`p2p-checkout.ts:75`). v2 must render this slot, or P2P donations are recorded as direct campaign donations (comment in `p2p-checkout.ts:153`).
- Not yet verified by running: the React port of the reward UI, and the P2P flow end to end.

## 9. Open questions

1. Reward card for guests: show dimmed (as drawn) or hide completely? *Proposed:* dimmed, with a "Log in" link. Guests can see the reward value, which encourages login.
2. Mobile: keep v1's two steps, or one page like desktop? *Proposed:* one page with a reward accordion (Changes #7).
3. Palette: use the mockup palette or the plugin's current tokens (`#000`, `#10B981`)? *Proposed:* plugin tokens. The mockup palette does not match the plugin palette. Check the plugin CSS tokens before deciding.
4. Mobile header X: close the modal, or go back a step? *Proposed:* close the modal. If a back action is needed, use a separate back arrow.
5. Should the popup keep state after close and reopen for the same campaign? *Proposed:* reset the form on close or after success, to avoid stale data and paying for the wrong campaign.
6. Progress bar: it is hardcoded at 39.58%. Should it show real `raised / goal` data, and what should it show when there is no goal or the total exceeds the goal?
7. Verify that `lucide-react` 0.544.0 is in the repo's dependencies before implementation.
   Note: the minimum Free version for Pro's v2 integration is enforced by the contract check (Changes #21). The version number is set at release.
8. Modal width: follow the global `modalWidth` setting only, or add a `modal_width` shortcode attribute? *Proposed:* global setting only for phase 1.

## 10. Open edge cases

Not covered by the current spec:

- Popup is open when the campaign is closed or its goal is reached.
- Closed or pending campaigns: the v2 form request (`giftflow_get_campaign_donation_form_v2`) returns 409 `campaign_closed` (checked in code). The goal-reached case is not covered.
- Reward goes out of stock after it is selected. The README has the `unavailable` state, but the canvas has no matching H-state.
- Gateway is disabled between page load and submit.
- Network error after the server has already created the donation. A retry may create a duplicate. Decide on an idempotency key or a defined behavior.
- Stripe `requires_action` (3DS) and PayPal redirects that leave the page.
- Free edition, where Pro is inactive: how reward UI is hidden.
- Campaign without a goal, or raised amount above the goal.

## 11. Accessibility

Done: focus stays inside the modal and returns to the trigger on close; Escape closes; page scroll is locked while the modal is open; each field error has an id and its input carries `aria-describedby`; the payment method group is linked to its error; the server error banner has `role="alert"`.

Open:

- Focus trap in the popup; return focus to the trigger button on close.
- Escape closes the modal. The `giftflow:form:close` event with `reason: escape` exists, but the behavior is not described.
- Lock background scroll while the popup is open.
- `role="radiogroup"` for amount chips and donation type cards.
- `aria-live` region for server error banners.
- `aria-describedby` linking each field to its error message.
- Focus order on mobile bottom sheet.
- Reduced motion: the spinner needs a non-motion alternative.

## 12. Render notes

- The Excalidraw skill loads `@excalidraw/excalidraw` from esm.sh without a pinned version. The current build fails with a 404 on a sub-dependency. The PNG was rendered with the pinned version `0.18.0`.
- The canvas at `localhost:3000` receives the scene through `POST /api/elements/sync` and icons through `POST /api/files`. Refresh the page to see the latest version.

## 13. States and conditions (canvas block H)

| Code | Condition | UI change |
|------|-----------|-----------|
| H1 | Amount outside [min, max]; invalid email | Red border, inline message below field, CTA disabled |
| H2 | Server error, or submitting | Red banner above CTA with data kept; CTA shows "Processing…"; fields locked |
| H3 | Payment = Stripe | Show Name on card and card number (Stripe Elements) |
| H4 | Payment = PayPal | Hide card fields, show a notice that the user will continue to PayPal; CTA "Continue with PayPal" |
| H5 | Payment = Bank transfer | Show transfer details; reward locked; CTA "Confirm donation" |
| H6 | Reward = Physical | Show shipping address (address, city, postal code, country) |
| H7 | Reward = Digital | No address; note that the link is sent by email |
| H8 | Reward = Recognition (Badge, Certificate, Wall) | Show display name and consent checkbox |
| H9 | Donation type = Recurring | Chip and CTA change to Monthly; summary shows the `repeat` icon |
| H10 | Guest or logged in | Guest: reward dimmed + Log in; logged in: reward selectable |
| H11 | Process completed (`giftflow_donation_form` success) | Thank-you panel: success icon, title "Thank You for Your Generous Support!", confirmation message, donated amount and campaign name, "Return to Campaign" button |
| H12 | Server or gateway error | Error panel: error icon, title "Oops! Something Went Wrong", server message, four recovery tips, "Try Again" and "Contact Support" buttons |
| H13 | Reward sold out | Card shows "Sold out" and is disabled; other cards stay selectable; "N remaining" shown on available cards |
| H14 | Amount below reward minimum | Card disabled and shows "Donate at least $X to receive this reward" |
| H15 | Donor already received this reward | Card disabled with "Already received for this campaign" |
| H16 | Reward not available in donation currency | Card disabled with "Not available in this currency"; currency shown as a locked field |
| H17 | Campaign not accepting rewards | Reward section read-only with a notice; donation remains allowed |
| H18 | Selected reward became unavailable | Card marked unavailable, red banner asks for another choice, CTA disabled until a reward is available or declined |

Combination rules: a reward is available only when the payment method is not bank transfer. The Recognition consent checkbox appears only when a reward is selected. The address step for Physical appears only when a Physical reward is selected.

## 14. Implementation status (phase 1)

Built in Free: `includes/frontend/class-donation-form-v2.php` (shortcode, AJAX, config, submit pipeline), `class-donation-form-v2-validator.php` (pure rules), global `giftflow_donation_form_v2_*` helpers in `common.php`, React source `assets/js/donation-form-v2.js`, trigger `assets/js/donation-form-v2-trigger.js`, CSS `assets/css/donation-form-v2.css`. Controller is wired in `src/Core/Plugin.php::init_frontend()` (the live path; `Loader` is not used).

Build: `npm run build:donation-form-v2` (config `webpack.donation-form-v2.config.js`, React mapped to `wp.element`). Outputs `assets/js/donation-form-v2.bundle.js` and `donation-form-v2-trigger.bundle.js`.

Verified:

- `composer lint` passes. `composer test:unit`: 158 tests pass, 14 of them for the v2 validator.
- JS lint passes (`wp-scripts lint-js`) on both v2 sources.
- Playground (blueprint with a seeded fixture, scratch only): inline mounts once; client rules show messages (below minimum, decimals); server-only errors reach the banner; modal opens with the default preset, closes on Escape and on success; a bank donation is stored and counted in admin.
- Server negative tests: bad or missing nonce 403; bad JSON 400; disabled gateway, invalid email, long name, non-campaign id, bad amount format all 422; recurring through bank rejected; extra fields (`status`, `amount`, `_checkout_extension`) ignored.

Added after review: reCAPTCHA v3 token is sent on submit when the site has it configured (same script as v1; token fetched at submit time). Modal keeps Tab focus inside the panel. `getFields(rootEl)` returns the values of one form. Body is capped at 64 KB before decoding. `anonymous_donation` is parsed as a boolean. Server re-validates against the context rebuilt after the fields filter.

Verified on beplus-adons-dev.local (QA pages, private): inline and modal render; bank donation stored with correct meta; the submit request carries the reCAPTCHA token when a site key is set (checked by aborting the request, no donation created).

Phase 2 (block) started: `giftflow/donation-form-v2` is registered in `blocks/donation-form-v2/block.php`. Its render callback calls the shortcode, so the block and the shortcode give the same markup. The editor script is `assets/js/donation-form-v2-block.bundle.js`, built by `npm run build:donation-form-v2`. Verified on the Local site: the block renders the form on the frontend and registers in the block editor without JS errors.

Known behaviour: v2 does not fire v1 hooks (`giftflow_donation_form_before_process_donation`, `giftflow_donation_form_fields`). Only the v2 hooks above run. Listeners on the v1 hooks will not see v2 donations.

Fixed after the review: a logged-in donor's name and email come from the account on the server (m6, checked in the browser: a tampered body is stored with the account values). The reCAPTCHA failure status (m7, HTTP 403) was reverted: the helper is also hooked into the v1 form (`includes/hooks.php`), and v1 JavaScript was not checked for a 403 response. v2 reads the JSON `success` field on any status, so v2 does not need the 403.

Known gaps (follow-ups): The bridge HTML is inserted as HTML; it comes from core, but a filter could add markup (m9). reCAPTCHA follows v1 on transport errors: the check does not reject when Google cannot be reached.

Stripe (sandbox, beplus-adons-dev.local, Stripe test keys):

- Card flow: the browser creates a PaymentMethod with Stripe Elements. The server creates the PaymentIntent with `confirmation_method=manual` and `confirm=true`. The return URL is the v2 page (the browser sends `return_url`; the server only accepts a same-site URL and adds `giftflow_v2_return=1` and `donation_id`).
- Plain card (4242) completes and the donation is `completed`. Declined card (4000 0000 0000 9995) shows the Stripe message in the form.
- 3D Secure (4000 0025 0000 3155): the form calls `handleCardAction(client_secret)`. After the challenge, Stripe returns to the v2 page. The form calls `POST giftflow_donation_form_v2_confirm`, which confirms the intent on the server with the same `return_url`, then shows the success panel. Donation `completed`.
- Server confirm is required because the intent is manual. `Stripe_Gateway::confirm_donation_intent()` checks the donation meta with `hash_equals` before it confirms.
- Known issue in v1 (not changed here): v1 3DS uses `confirmCardPayment`, which Stripe rejects for manual intents. The v1 return handler now confirms `requires_confirmation` intents on the server, but the v1 browser flow is still unverified.
- Known issue (shared with v1): `_stripe_charge_id` stays empty because the shared handler reads `charges->data`. Declined and abandoned attempts leave `pending` donations.

PayPal (sandbox, v2 one-time only):

- The Buttons are rendered by the PayPal JS SDK. `createOrder` validates on the client, then calls `giftflow_donation_form_v2_paypal_create`. That endpoint re-validates on the server, creates the order through the v1 pipeline (`create_order_for_v2`), and returns `orderID`. The donation record is created at capture, as in v1.
- `onApprove` calls `giftflow_donation_form_v2_paypal_capture`, which captures the order (`capture_order_for_v2`), creates the donation, and returns `donation_id`.
- Verified: the SDK loads, the button renders, the normal submit is hidden for PayPal, and the create endpoint returns a real sandbox `orderID`. Capture rejects unknown orders (402).
- Not verified: an approved sandbox payment end to end. That needs a sandbox buyer login and is still to do.
- PayPal monthly donations use a subscription (`giftflow_donation_form_v2_paypal_subscribe`). The donor is redirected to PayPal (the popup flow was discussed and kept as redirect). The v1 return handler confirms the subscription. Verified: the approval URL is created, a retry with the same submission key returns the same donation, and the return URL accepts the v2 donation. Not verified: buyer approval, webhook activation of the first payment. The normal submit still rejects PayPal with `paypal_use_button`.
- Reward and P2P checkout extensions: the PayPal create path calls `CheckoutExtension::prepare` (no refusal code exists in code any more; the old `paypal_unsupported` note was out of date). Not verified end to end with a reward or P2P on PayPal; see the Pro checks.

Stripe recurring in v2 is verified (one-time and recurring E2E pass with typed card input; the earlier 'not done' note was out of date).

Not yet done: an approved PayPal sandbox payment end to end (one-time and monthly), PayPal monthly webhook activation, PHP integration tests against a real WordPress test database, a live reCAPTCHA round trip (needs real keys on a test site), visual parity with the H-states on the canvas (current CSS is a placeholder).

## 15. Checkout extension with more than one component (design, no code yet)

Status: design revised after wB review (F1 to F5). Not implemented. It replaces the single-slot model of `CheckoutExtension` for donations that carry a reward and a P2P attribution together. Product decision: D-13 in the Pro decision log. Technical decisions: T-22 to T-28 in the Pro decision log, and row 37 above.

### Problem

Core holds one extension: one `attempt_key`, one `reward_id`, one set of `META_*` keys. A second owner replaces the first. P2P (priority 20) replaces Rewards (priority 10), so a combined donation cannot carry both.

### Model

- `extension = { components: [C1, C2] }`, at most two components. A single-component extension normalizes to a one-item list.
- Each component holds: `attempt_key`, `owner` (`reward` or `p2p`), `amount_minor`, `currency`, `environment`, `donation_id`, `provider_id`, `replay_response` (already filtered by its owner), `reward_id`, and `state` (`pending`, `bound`, `released`).
- Owners add a component with `CheckoutExtension::add_component()`. They never replace the list.
- The top-level keys mirror the first component, so gateway code that reads `attempt_key` keeps working for single-component checkouts.

### (a) Core changes (Free, `src/Services/CheckoutExtension.php`)

- `sanitize()`: normalize to a list, cap at two, reject duplicate attempt keys, and require identical `amount_minor`, `currency` and `environment` (`giftflow_checkout_extension_mismatch`).
- `donation_meta()`: writes the same `META_*` keys from the first component, plus `_giftflow_checkout_components` (JSON: `attempt_key`, `owner`, `state`, `reward_id`).
- `from_donation()`: returns the stored components; without that meta it returns the legacy single component.
- `bind()`: runs `FILTER_VALIDATE_BINDING` on every component before any side effect. Then, for each component in order: write `pending`, run `ACTION_BOUND` with the component, write `bound`. A validation failure returns `WP_Error` before anything is written.
- `failed()`: runs `ACTION_FAILED` once per component, and writes `released`.
- Gateway and form callers (Stripe, PayPal, `Forms`, `Donation_Form_V2`, `Donations`) stay unchanged for `prepare`, `bind` and `failed`, because they pass the whole extension to Core.
- Not unchanged: the observation emitters and readers (see F1). Readers at `class-stripe.php` line 1197, `class-paypal.php` line 1999, `StripeWebhookDispatcher` line 870, `PayPalWebhookDispatcher` lines 733 and 773, and `BankTransferObservation` line 106 read `META_ATTEMPT`, `META_AMOUNT` or `META_CURRENCY`. Each must read the component list instead. The amount check at `PayPalWebhookDispatcher` line 733 stays correct because T-23 makes the amount equal across components.

### (b) Owner selection

- Listeners still receive one component, the same shape as today. The existing guards keep working: Rewards `bind` and `failed` look up `reservations` by `attempt_key`; P2P `validate_binding` and `failed` act only on the `p2p:` prefix.
- Each owner must be a no-op for components it does not own. This is a test in the matrix.

### (c) Amount and currency

- Core enforces agreement (T-23). Rewards keeps its `minimum_minor` check on the donation amount. P2P uses the same amount from the checkout context.
- To verify before code: how `P2P\Checkout::create_attempt` reads the amount.

### (d) Compatibility

- Historical donations and attempts have no components list. They read through the legacy path and keep their existing event keys. No migration.
- `P2P_CONTRACT_VERSION` (Free) and `Gate::CONTRACT_VERSION` (Pro) move from 1 to 2 together (T-28). Pro v2 on Core v1 keeps P2P off, as it does today. Reward with P2P needs contract 2.
- Single-component attempts in flight at upgrade time complete on the legacy path.

### F1: Observation keys are unique per component

- New key: `<gateway>:<env>:<subject>:<kind>|<h16>`, where `h16` is the first 16 hex characters of `sha256(attempt_key)`, computed for each component.
- Every emitter loops over the components of the donation:
  - Stripe: `class-stripe.php` `emit_observation` (line 1203) and `StripeWebhookDispatcher` (line 877).
  - PayPal: `class-paypal.php` (lines 2005 and 2038) and `PayPalWebhookDispatcher` (lines 780 and 829).
  - Bank: `BankTransferObservation` (line 112). The key keeps the donation ID and adds the `h16` suffix.
- A donation without components keeps the current key, so existing events still deduplicate.
- Consumers dedupe on `(gateway, environment, event_key)` (`Rewards\Claims` line 193). Two components on one invoice or charge then produce two rows, and neither is dropped.
- Known third row: `PayPalWebhookDispatcher::observe_unbound` emits one legacy row before a donation exists. When the donation is bound later, the bind-time rows carry the suffixes. The consumers are idempotent per attempt key (reviewed in c49369f), so this path yields up to three rows for one payment. This is accepted; the invariant is one row per component plus at most one pre-bind row.
- Length: the key stays below the 191-character limit for Stripe and PayPal identifiers. Test this with the longest real identifiers.

### F2: Partial bind and reconcile

- Each component moves `pending` to `bound`, or `pending` to `released` through `failed()`.
- Reward claim consumption (per the reward's frequency: once per donor, or every eligible donation) and the P2P attribution row are written only when the component reaches `bound`. A component that stays `pending` consumes nothing.
- Reconcile runs on the paid observation and on a cron event every 5 minutes while a donation has a `pending` component. It runs `bind` again for each pending component. Listeners must be idempotent per `attempt_key`. To verify for Rewards `bind` and the P2P attribution insert.
- Retry rule (decided): three attempts, spaced about 1, 3 and 6 minutes (about 10 minutes in total). A component that still cannot bind is released with `failed($component, 'bind_incomplete', true)`.
- If a sibling is already `bound`, reconcile reverts it too. A new compensating action, `giftflow_checkout_extension_unbound`, lets Pro delete the reward claim and mark the attribution `released`. The donation gets an admin notice.
- The donor has already paid when this happens, so the admin notice is the recovery path. Decided: the donor is not emailed automatically. Staff handle the case from the admin notice.

### F3: Prepare-time refusal releases holds

- Rewards (priority 10) creates a reservation and adds its component. P2P (priority 20) then refuses.
- P2P calls `CheckoutExtension::failed( $incoming_reward_component, 'p2p_refused', true )` before it returns the `WP_Error`. The reservation is released in the same prepare.
- General rule: any owner that returns `WP_Error` after an incoming component exists releases that component first. Core cannot do this itself, because a `WP_Error` carries no extension.
- Test: a reward with one unit of stock, plus a P2P refusal. The stock is restored and no attempt remains.

### F4: Replay whitelist per component

- Each component carries its own `replay_response`. Its owner applies its whitelist before storing it.
- P2P's whitelist keeps the nested `payment_result` object and its allowlisted keys (`status`, `id`). Today it drops them, so `payment_result` is always empty.
- `_gf_p2p_checkout_response` keeps the P2P replay, filtered the same way.
- Test: the stored replay contains `payment_result.status = succeeded`. The v2 confirm path stores `payment_result` as an object with `status`, not a list (`class-donation-form-v2.php`, `ajax_confirm` success action).

### (e) Test matrix

1. Reward only: one-time, recurring first donation, recurring renewal.
2. P2P only: one-time, recurring.
3. Both: one-time and recurring first donation. One donation, two components bound, two observation rows, one attribution row, one reward claim.
4. One refused: reward out of stock (whole checkout refused, no P2P attribution). P2P ineligible (reward hold released, F3).
5. Amount or currency mismatch between components: `WP_Error`, no donation.
6. Partial bind: the second listener throws. The donation stays `pending` for that component, and reconcile completes it. A forced permanent failure releases it and reverts the sibling.
7. Stripe 3DS: `requires_action`, then `succeeded`. Each component binds once. An abandoned 3DS calls `failed()` for both and releases both holds.
8. Webhook replay of the paid event for both components: deduplicated, no second claim, no second attribution.
9. PayPal: the combined-donation rule must be confirmed first. The `paypal_unsupported` refusal was removed in cd394b7, so no code currently refuses PayPal with P2P or reward. Test create, capture and cancel for both components once the rule is confirmed.
10. Compatibility: a legacy single-component donation keeps its event keys. Core v1 with Pro v2 keeps P2P off.
11. Replay whitelist: nested `payment_result` status is kept.
12. Each owner is a no-op for components it does not own.

### Open items

- Decided: retry window is three attempts over about 10 minutes (F2). The donor is not told automatically; the admin notice is the only signal.
- Verify before code: Rewards `bind` creates the claim only at bind; the P2P attribution insert is idempotent per `attempt_key`; `P2P\Checkout::create_attempt` reads the amount from the checkout context.
- PayPal: confirm the rule for combined donations. The `paypal_unsupported` refusal was removed in cd394b7.
