# GiftFlow Donation Form v2: open the popup from your code

Shareable version: https://claude.ai/artifact/WYSSMXeGwxVYcZUbTEP1Fa

As of 2026-12-10.

## Overview

Your own button, link or widget can open the Donation Form v2 popup. Dispatch one browser event with the campaign and any defaults you want. The popup opens over the page with the amount, donation type and donor details already filled in.

Use this when the donate action lives outside a GiftFlow Donation Form v2 block.

## Quick start

Add this to a page, or to a script that runs on it. Replace `12` with your campaign ID.

```javascript
window.dispatchEvent( new CustomEvent( 'giftflow:open-donate-v2', {
	detail: {
		campaignId: 12,
		amount: 50,
		donationType: 'one-time',
		donor: { name: 'Ada Donor', email: 'ada@example.com' },
	},
} ) );
```

The popup needs the Donation Form v2 scripts on the page. See [Setup](#setup) below.

## Options

All fields go in the `detail` object of the event. Only `campaignId` is required.

| Field | Type | Required | Default | What it does |
| --- | --- | --- | --- | --- |
| `campaignId` | number | Yes | None | The campaign to donate to. |
| `amount` | number | No | The campaign's first preset amount | Starting amount. An amount that is not a preset shows as a custom amount. `0` or a missing value uses the default. |
| `donationType` | string | No | The first type the campaign offers | `one-time` or `recurring`. If the campaign does not offer the requested type, the first offered type is used. |
| `fundraiserId` | number | No | `0` (none) | The fundraiser to credit with the donation. |
| `accent` | string | No | The block's accent colour | A hex colour such as `#7f4d3e`, or a theme colour preset. |
| `donor.name` | string | No | Empty | Pre-fills the donor's name. Guests only. |
| `donor.email` | string | No | Empty | Pre-fills the donor's email. Guests only. An invalid email is ignored. |

## Events

**`giftflow:open-donate-v2`** opens the popup. Send it to `window`.

**`giftflow:donate-v2-error`** reports a problem that stopped the popup opening. Its `detail.message` says what went wrong.

```javascript
window.addEventListener( 'giftflow:donate-v2-error', ( event ) => {
	console.log( event.detail.message );
} );
```

Errors include a missing `campaignId`, a closed campaign, and a network failure.

## Behaviour

- **Campaign settings still apply.** The popup shows the campaign's goal, preset amounts, donation types and payment methods. The event cannot change them.
- **Donation types.** `donationType` is used only when the campaign offers that type. Recurring is offered only when the campaign allows it and a recurring-capable gateway is enabled.
- **Donor details.** `donor` pre-fills the form for guests only. A logged-in visitor always sees their own account details.
- **One popup at a time.** If a popup is already open, the event does nothing.
- **Closed campaigns.** A campaign that is not accepting donations sends an error event and no popup opens.

## Setup

The popup's scripts load on any page that has a GiftFlow Donation Form v2 block or shortcode. On other pages, the event does nothing until the scripts are loaded.

To load them on every front-end page, add this filter to your theme's `functions.php` or to a small plugin:

```php
add_filter( 'giftflow_donation_form_v2_load_everywhere', '__return_true' );
```

This also loads the payment and spam-check scripts the form uses. Turn it on only if your own pages need the popup.

## Troubleshooting

| Symptom | Likely cause | Fix |
| --- | --- | --- |
| Nothing happens | The popup scripts are not on the page | Add a Donation Form v2 block, or enable the filter in Setup. |
| Error: `campaignId is required.` | The event has no `campaignId`, or it is not a number | Send the campaign ID as a number. |
| Error: `This campaign is not accepting donations.` | The campaign is closed or not published | Check the campaign's status and dates. |
| Error: `Network error. Please try again.` | The request to the site failed | Check the connection and try again. |
| Amount or donation type ignored | The campaign does not offer that amount or type | Check the campaign's presets and donation types. |
| Donor details ignored | The visitor is logged in | Logged-in visitors always see their own account details. |
