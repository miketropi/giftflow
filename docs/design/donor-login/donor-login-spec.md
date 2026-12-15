# Donor sign-in panel: UI and spec

Scope: the frosted sign-in panel opened from the Donation Form v2 (Free). Entry points: the link "Log in to fill in your details" under "Your information", and the Log in button in the Pro reward row (`giftflow:open-donor-auth`).
Diagram: `donor-login-ui.excalidraw` (desktop, mobile, states, flow, tokens). Open it in Excalidraw via File > Open.

## 1. Layout

### Desktop (≥ 768px)
- Panel is `position: absolute; inset: 0` over `.gf-v2-layout`, so it covers the donation form and not the page.
- Frost layer: `background: paper @ 55%`, `backdrop-filter: blur(10px) saturate(1.1)`.
- Card: 420px wide max, 22px padding, 14px row gap, `--gf-v2-radius-card`, 1px `--gf-v2-line` border, shadow `0 12px 40px rgba(0,0,0,.14)`, centred.
- Header: title "Donor account" (18px, 600), close button 32px round at the top right.
- Tabs: pill buttons. Log in, Register (only when `canRegister`), Forgot password. Active tab: ink background, paper text.

### Mobile (< 768px)
- Panel is `position: fixed; inset: 0`, so it covers the screen while the sheet scrolls underneath.
- Card fills the width with 16px side margin. Buttons full width, minimum 44px tall.
- The card stays above the soft keyboard. Scroll the card into view if an input is focused.

## 2. Fields

| Tab | Fields | Submit |
|---|---|---|
| Log in | Email or username (`log`), Password (`pwd`), Keep me logged in (`remember`, default on) | Log in |
| Register (if allowed) | Email (`email`), First name (`first_name`), Last name (`last_name`), Password min 8 (`pwd`) | Create account |
| Forgot password | Email or username (`user_login`) | Send reset link |

Labels are always visible (no placeholder-only labels). Autocomplete: `username`, `current-password`, `email`, `given-name`, `family-name`, `new-password`.

## 3. States

| State | Trigger | Panel shows |
|---|---|---|
| Idle | Panel opens | Empty fields, first field focused |
| Submitting | Submit | Button label "Logging in…" / "Creating account…" / "Sending…", disabled |
| Invalid credentials | 400 `invalid_credentials` | "The email or password is not correct." Role `alert`. Values kept |
| Missing fields | 400 `missing_fields` | Message for the current tab. Values kept |
| Throttled | 429 `throttled` | "Too many attempts. Wait a few minutes and try again." |
| Invalid nonce | 403 `invalid_nonce` | "Your session has expired. Reload the page and try again." |
| Registration closed | 400 `registration_disabled` | Message. Register tab hidden in practice |
| Email exists | 400 `email_exists` | "An account with this email already exists. Log in instead." |
| Weak password | 400 `weak_password` | "Use at least 8 characters for the password." |
| Network failure | fetch throws | "The connection failed. Check your network and try again." |
| Reset sent | Forgot password success | Same message whether or not the account exists. Status role |
| Signed in | Login or register success | Panel closes. Donor name and email fill and become read-only. Log in prompt removed |

Note: on a wrong password, the password field should be cleared and focused. Not yet implemented (see open items).

## 4. Behaviour

- No page reload. Typed donation values and payment widgets (Stripe, PayPal) stay mounted.
- Enter in a field submits the current tab.
- Escape closes the panel only, not the donation modal (`stopPropagation`).
- Focus: first input on open and on tab change.
- After success, the form emits `giftflow:donor-auth-changed` with `{ authenticated, donor, nonces }`. The nonces include `rest`, which Pro reward requests use.
- Close button and Escape return focus to the element that opened the panel. Not yet implemented.

## 5. Accessibility

- Panel: `role="dialog"`, `aria-modal="true"`, `aria-label="Donor account"`.
- Tabs: `role="tab"` with `aria-selected`. Arrow-key navigation between tabs is not implemented yet.
- Error text is `role="alert"`. Success and reset text is `role="status"`.
- Contrast: body text uses `--gf-v2-ink` on paper. Check the muted text (`--gf-v2-muted`) against the frost colour.
- Touch targets: 44px minimum on mobile.
- Respect `prefers-reduced-motion`: the fade-in is disabled in that case (already done).

## 6. Security and limits

- Nonce `giftflow_donor_auth` on every request. Created while logged out.
- Per-IP throttle: 5 failures per 15 minutes, per bucket (login, register, lost).
- Same reply for an unknown account and a wrong password. Password reset reply does not reveal accounts.
- Passwords are not sanitised (they are compared and hashed as typed).
- Notes for the improvement list: REMOTE_ADDR behind a proxy shares one bucket; consider a reCAPTCHA gate after several failures (not needed for now per product decision).

## 7. Design tokens

- Paper `--gf-v2-paper`, surface `--gf-v2-surface`, line `--gf-v2-line`, ink `--gf-v2-ink`, muted `--gf-v2-muted`, accent `--gf-v2-accent`, danger `--gf-v2-danger`.
- Radius: `--gf-v2-radius-card` (card), `--gf-v2-radius-modal` (frost layer corners).
- Type: heading 18px/600, labels 14px, body 14–16px, button 16–18px.

## 8. Open items for the next iteration

1. Clear and focus the password field after a failed login. DONE: password cleared and focused, email kept.
2. Restore focus to the trigger when the panel closes. DONE: focus returns to the element that opened the panel.
3. Arrow-key support on the tab list. DONE: Left/Right move between visible tabs and wrap; focus stays on the tab.
4. Show a "Log out" or "Signed in as" line after success, if the design wants one.
5. Check the muted text contrast on the frost layer.
6. Confirm the Register tab appears when the site allows registration (not testable on the local site, which has it off).
7. Google sign-in (login and register): built, behind the switch and Client ID in Options with API Keys. Needs a Client ID to be tested live. See section 11.

## 9. Implementation references

- JS: `assets/js/donation-form-v2.js` → `DonorAuthPanel`, `applySession`, the `giftflow:open-donor-auth` listener.
- CSS: `assets/css/donation-form-v2.css` → `.gf-v2-auth*`, `.gf-v2-auth-prompt`, `.gf-v2-auth-link`.
- PHP: `includes/frontend/class-donation-form-v2-auth.php`; tests: `tests/Integration/DonationFormV2AuthTest.php`.
- Pro reward row: `giftflow-pro/assets/donation-form-v2/RewardSection.ts` (Log in button).

## 10. Register view (when "Anyone can register" is on)

Shown as a third tab between Log in and Forgot password. Hidden when the site does not allow registration. The footer on the Log in view shows "New here? Create an account" only when `canRegister` is true.

Register has two paths: the email form below, and "Continue with Google" (section 11). The Google button sits under the divider, the same place as on the Log in view.

### Fields
| Field | Name | Required | Rule | Autocomplete |
|---|---|---|---|---|
| Email address | `email` | yes | valid email; not already registered | `email` |
| First name | `first_name` | yes (UI) | text | `given-name` |
| Last name | `last_name` | yes (UI) | text | `family-name` |
| Password | `pwd` | yes | at least 8 characters | `new-password` |

Layout: desktop puts First and Last name side by side; mobile stacks every field. The helper text under Password says "At least 8 characters."

Note: the server does not require first and last name. The UI requires them so the donor record has a name for receipts. Decide before build whether the server enforces it too.

### States
| State | Current behaviour | PROPOSED |
|---|---|---|
| Idle | Create account enabled | same |
| Submitting | "Creating account…", disabled | same |
| missing_fields | banner | banner |
| invalid_email | banner "Enter a valid email address." | inline under Email |
| weak_password | banner "Use at least 8 characters for the password." | inline under Password |
| email_exists | banner, "Log in instead" in the text | banner with a Log in button that switches tab and keeps the email |
| registration_disabled | tab hidden; direct call returns banner | same |
| throttled (429) | banner | same |
| Success | welcome mail sent, panel closes, donor fields fill and lock | same |

### Flow
1. Donor opens the Register tab.
2. Fills the fields and submits. The request carries the auth nonce.
3. Server checks: registration allowed, throttle, field validation, email not already taken.
4. Creates the user with role `giftflow_donor`, and links or creates the donor record by email.
5. Sends the standard WordPress welcome mail, signs the donor in, and returns the session payload.
6. The form fills the donor fields, locks them, and replaces the nonces.

Google path: Continue with Google → same session payload (section 11). Google sign-up has no password step.

### Open decisions
- Inline errors for email and password (PROPOSED above): confirm before build.
- Show/hide password toggle: not in the mockup yet. Propose adding it.
- Whether to require a consent checkbox or link to the privacy policy on the Register view. Not in the code today.
- Email sign-up creates a WordPress account with a password the donor chose. Google sign-up creates one with no password. Decision needed: whether Google sign-up asks the donor to set a password afterwards (proposed: no, the donor uses Google again or sets one through Forgot password).

## 11. Google sign-in (login and register)

Google is an option next to the email form on both the Log in and Register tabs. The button label is "Continue with Google" on both tabs (decided: one label, one flow, no separate sign-up wording).

### Configuration
- Location: plugin settings, tab **Options with API Keys**, new section **Google sign-in**. Stored in `giftflow_options_with_api_keys_options`, sub-key `google_login`. It follows the same pattern as the existing `google_recaptcha` and `google_maps` sections.
- Fields:
  - `google_login_enabled`: checkbox, default off.
  - `google_login_client_id`: text, the OAuth 2.0 Client ID (type: Web application).
- No client secret is needed. The ID-token flow only verifies the token and does not exchange a code.
- In Google Cloud Console, add the authorised JavaScript origins: the local site (`http://beplus-adons-dev.local`) and the production domain.
- The button is shown only when the checkbox is on AND a Client ID is saved. If the checkbox is on with no Client ID, the settings page shows a warning and the button stays hidden.

### Flow (login and register)
1. Donor clicks "Continue with Google". Google Identity Services opens its popup and returns a credential (ID token).
2. The client POSTs the ID token to `giftflow_donor_auth_google` with the auth nonce.
3. Server verifies the token: signature against Google's keys, `iss` is `accounts.google.com` or `https://accounts.google.com`, `aud` equals the saved Client ID, `exp` not passed, `nonce` matches the one issued for this session, and `email_verified` is true.
4. Server looks up the email:
   - A donor account (`giftflow_donor` role, or a donor record linked to the email): sign in.
   - A staff account (any role other than `giftflow_donor`, such as admin, editor, shop manager): refuse. Never link staff accounts to Google.
   - No account: create a user with role `giftflow_donor` and no usable password. Link or create the donor record. Take first and last name from `given_name` and `family_name` when present.
5. Return the same session payload as the password flow. The form fills the donor fields, locks them, and replaces the nonces.

### Fields filled from Google
| Donor field | Source | Editable after sign-in |
|---|---|---|
| Email | token `email` (verified) | No, locked |
| First name | `given_name` | No, locked |
| Last name | `family_name` | No, locked |

### Google states
| State | Trigger | UI | Code |
|---|---|---|---|
| Button hidden | Disabled, or no Client ID | No button, nothing shown | — |
| Popup closed | Donor closes the Google popup | No message, nothing changes | — |
| Invalid token | Bad signature, wrong `aud`, expired, wrong `nonce` | Banner "Google sign-in failed. Try again." | google_invalid_token |
| Unverified email | `email_verified` is false | Banner "Your Google email is not verified." | google_unverified_email |
| Staff account | Email belongs to a non-donor account | Banner "This email is used for a staff account. Log in with your password." | google_staff_account |
| Throttled | Too many failed attempts | Banner "Too many attempts…" | 429 throttled |
| Success | Verified donor or new donor | Panel closes, donor fields fill and lock | session payload |

### Security
- Verify every token on the server. Never trust the email or name the client sends.
- Use the `nonce` parameter in the Google init and check it in the token, so a token cannot be replayed.
- Apply the same throttle as the password login.
- Never log the ID token.
- Google-created accounts have no usable password. Forgot password lets the donor set one.

### Open decisions
- Link an existing donor account by verified email: proposed yes.
- Staff accounts: proposed refuse with the message above, never link.
- Whether Google sign-up asks for a password afterwards (see section 10).
- Whether the Google button should also appear inside the donation form's "Already donated before?" prompt, or only in the popup. Proposed: popup only.
