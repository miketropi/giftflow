# Donation Form v2: PayPal recurring

Status: planned. Decision (owner): build a v2 subscription flow, not keep PayPal on v1.

## What already exists (v1, reuse)

- `PayPal_Gateway::get_or_create_paypal_plan()` creates or reuses the plan for an amount and interval.
- `PayPal_Gateway::create_paypal_subscription()` creates the subscription and returns the approval link.
- `PayPal_Gateway::ajax_create_subscription()` is the v1 entry point. It sends the donor to PayPal.
- Return URL handler (roadmap Phase 5) and webhook events (Phase 6) process approved subscriptions.

## What v2 needs

1. **Server endpoint** `giftflow_donation_form_v2_paypal_subscribe`. It validates with the v2 validator (recurring allowed for PayPal only here), runs the same pre-checks as `ajax_paypal_create` (reCAPTCHA, server-owned fields, checkout extension), creates the pending donation, and returns the approval URL. It calls the v1 plan and subscription helpers; it does not copy them.
2. **Return to v2.** The approval URL returns to the v2 page with `giftflow_v2_return=1` and the donation id, as Stripe 3DS does. The v2 form then calls a confirm endpoint that checks the subscription status on the server before showing success.
3. **Frontend.** Recurring plus PayPal shows the PayPal choice and a redirect button (no SDK Buttons for subscriptions in phase 1). Reuse the redirect pattern from the Stripe 3DS return.
4. **Idempotency.** Use the submission key from the form (per attempt). A retry returns the same subscription approval for that donation, not a second one.
5. **Tests.** Unit tests for the validator path; browser E2E against PayPal sandbox (approval step done by the owner); webhook check that the donation becomes `completed` on the first charge.

## Out of scope for phase 1

- Changing the v1 PayPal subscription behaviour.
- Reward and P2P with PayPal recurring (refused until the extension supports recurring PayPal).

## Open

- Whether recurring PayPal in v2 must show the same H-state (H9) as Stripe. Proposed: yes.
