# Donation Form v2: PayPal recurring

Status: phase 1 built (Free). Decision (owner): build a v2 subscription flow, not keep PayPal on v1.

Phase 1 done: `PayPal_Gateway::create_subscription_for_v2()`, `ajax_paypal_subscribe` (validator, reCAPTCHA, server-owned fields, submission key replay), JS redirect for monthly PayPal, `recurring` support on PayPal.
Verified on beplus-adons-dev (sandbox): recurring PayPal shows "Continue to PayPal" and lands on the sandbox subscription page; retry with the same key returns the same donation and approval link; the v1 return URL accepts the v2 donation and redirects to the thank-you page.
Not verified: approval by a buyer (the owner completes it in sandbox), webhook activation of the first payment, and the thank-you page showing the v2 success state (the donor lands on the v1 thank-you page for now).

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

## Rewards on monthly PayPal (status)

Built: the monthly path runs `CheckoutExtension::prepare` as one-time does, binds the reward before PayPal is called and again with the subscription ID, and releases the hold on refusal or failure. P2P on monthly PayPal is refused before anything is created.

Verified in the browser as a fresh donor: reward ID and checkout session reach the server, the approval URL is returned, the reward ID is stored on the donation. A second attempt by the same donor returns `giftflow_rewards_already_granted`.

Open (important): the reward claim is consumed at bind. Bind happens when the subscription is created, before the donor approves on PayPal. A donor who abandons the approval keeps the claim, and the reward cannot be granted again for that campaign. The fix is to bind only when the subscription is active (webhook or return with `ACTIVE`), as Rewards does for other gateways. Not done yet.
