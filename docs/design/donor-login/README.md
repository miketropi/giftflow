# Donor sign-in (donation form v2): design

Design for the donor sign-in popup over Donation Form v2: Log in, Register (when "Anyone can register" is on), Forgot password, and Google sign-in on Log in and Register. Desktop popup, mobile full-screen, shared components, flows, states, tokens, and open items.

**Status: spec only, not implemented.** Items marked SPEC or PROPOSED are not in the code yet.

## Files

| File | What it is |
|------|------------|
| `donor-login-ui.excalidraw` | Canvas scene (open in Excalidraw). Source of truth for the layout. |
| `donor-login-ui.png` | Offline render of the scene for quick review. |
| `donor-login-spec.md` | Written spec: fields, rules, states, behaviour, accessibility, security, open decisions. |
| `source/system.py` | Shared component helpers and tokens used to draw the scene. |
| `source/screens.py` | Builds the scene. Run from `source/`: `python3 -I screens.py` writes `sign-in-ui.excalidraw` into the same folder. |

## Tokens

Values are the CSS fallbacks in `assets/css/donation-form-v2.css`. The live theme presets (`contrast`, `base`, `surface`, `paragraph`, `primary`, `secondary`) override them, so check against the theme before build.

## Open items

- Register tab hidden: `users_can_register` is off on the test site.
- Google sign-in: config is in Settings > Options with API Keys > Google sign-in (`giftflow_options_with_api_keys_options`, sub-key `google_login`). The Client ID must be provided by the team before build. See spec section 11.
- Inline errors for email and password, the show/hide password toggle, and consent wording are still decisions.
