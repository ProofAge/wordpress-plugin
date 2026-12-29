# ProofAge Age Verification for WordPress

**Platform:** https://proofage.net | **Docs:** https://docs.proofage.net/integration/plugins/wordpress | **WordPress.org:** https://wordpress.org/plugins/proofage-age-verification/

A WordPress plugin for integrating with the ProofAge API — age-gate your WooCommerce store and restrict access to age-sensitive pages without handling identity documents server-side.

## About ProofAge

ProofAge is an online age verification platform enabling websites to confirm users meet minimum age requirements through a hosted, privacy-focused KYC process — without server-side document handling. It supports alcohol/tobacco/cannabis commerce, adult content platforms, gambling sites, and age-restricted subscriptions.

This plugin provides a first-class WordPress and WooCommerce integration: an admin settings page with product and category targeting, three hosted-flow launch modes (iframe modal, redirect, new tab), HMAC-signed webhook handling, and multilingual support via Polylang and WPML.

## What It Does

- Adds a dedicated admin settings page with a Connect ProofAge button and the gate behavior.
- Supports site-wide, category-based, and product-level protection rules.
- Protects WooCommerce product pages, add-to-cart flows, cart validation, and checkout validation, or asks only at checkout, before payment.
- Stores a ProofAge verification snapshot on WooCommerce orders and shows it in the admin order details panel.
- Uses ProofAge webhooks together with browser-side return reconciliation and status polling.
- Stores only minimal verification state: status, verification ID, external ID, return URL, timestamps, expiry, and a session token.

## Supported Browser Flows

- `iframe`: opens the hosted ProofAge verification inside a modal iframe on the current page.
- `redirect`: opens the hosted ProofAge verification in the current browser tab.
- `new_tab`: opens the hosted ProofAge verification in a new browser tab.

## External Service Disclosure

- This plugin requires a ProofAge account. It connects to your workspace with a key made for this site when you click Connect ProofAge.
- It uses two hosts. `app.proofage.net` is used only while connecting: the plugin sends it its public client ID, a one-time device code and a one-time token, and receives the workspace keys. `api.proofage.net` is the ProofAge API: it creates verifications, fetches verification status and sets up the webhook subscription through which ProofAge sends results to the site.
- When a shopper starts verification, the plugin sends limited verification request data to ProofAge, such as an external identifier, callback or return URL, supported storefront language, and verification-related metadata.
- Each ProofAge API request identifies the plugin through the `X-ProofAge-Sdk` header and a User-Agent carrying the plugin, WordPress, PHP, and (when active) WooCommerce versions.
- The plugin stores limited verification state locally in WordPress and WooCommerce, including verification status, verification ID, external ID, return URL, timestamps, session token, and optional order verification metadata.
- Privacy Policy: [https://proofage.net/privacy](https://proofage.net/privacy)
- Terms of Service: [https://proofage.net/terms](https://proofage.net/terms)

## Installation

1. Copy the `proofage-age-verification` directory into `wp-content/plugins/`.
2. Activate **ProofAge Age Verification** in the WordPress admin.
3. Open `Settings -> ProofAge Verification`.
4. Click **Connect ProofAge**. The page shows a code: open the ProofAge link, sign in, enter the code, pick a workspace and click **Allow**. The plugin receives a key made for this site and subscribes its own webhook address (`https://your-store.example/wp-json/proofage/v1/webhook`), so nothing is pasted anywhere.
5. Configure launch mode, gate texts, TTL, and product/category targeting rules.

Until the site is connected, protected pages stay locked and visitors see "Age verification is temporarily unavailable." The webhook address must be a public `https` URL; on a site ProofAge cannot reach, the plugin checks results when the shopper comes back instead.

The plugin appends an `origin` query parameter automatically for each verification attempt so the shopper can be returned to the correct page after the hosted flow finishes.

## Configuration Notes

- Product and category overrides are available only when WooCommerce is active.
- For guests, verification state is tracked with a signed browser cookie plus a server-side transient.
- For authenticated users, verification also persists to user meta, but access still requires the current browser session token.
- The connectivity test in the settings page uses the `GET /v1/consent` ProofAge endpoint.
- When Polylang or WPML String Translation is active, the Gate texts fields act as source strings and can be translated through the multilingual plugin UI.
- Verification creation passes the current storefront language to ProofAge when it matches a supported ProofAge SDK language.

## Developer Notes

### Main Entry Points

- `proofage-age-verification.php` boots the plugin.
- `src/Plugin.php` wires all modules together.
- `src/ProofAge/ApiClient.php` handles outbound ProofAge API requests.
- `src/Verification/RulesEngine.php` resolves global, category, product, and exclusion precedence.
- `src/Verification/StateRepository.php` stores cookie, transient, and user-meta state.
- `src/Http/RestRoutes.php` exposes the session, status, and webhook endpoints.

### Runtime Flow

1. Frontend JavaScript calls `POST /wp-json/proofage/v1/session`.
2. The plugin creates a ProofAge verification and stores a pending local session.
3. The shopper completes the hosted flow via iframe modal, redirect, or a new tab.
4. ProofAge sends a webhook to `/wp-json/proofage/v1/webhook`.
5. The browser returns to `/?proofage-return=1`, where the plugin reconciles transient state and updates the local session when a terminal decision is available.

## Supported Protection Points

- Site-wide page gating.
- WooCommerce single product gating.
- Loop add-to-cart interception.
- Server-side add-to-cart validation.
- Cart validation.
- Checkout validation.
- Store API add-to-cart validation for block-based flows.

With **When to verify WooCommerce shoppers** set to **Only at checkout**, only the last steps are guarded: the checkout page, classic and Store API checkout, PayPal Payments' button requests, and the payment page of an existing order. Product pages, add-to-cart and the cart stay open.

## Verification

The current implementation includes focused Pest tests for:

- launch-mode sanitization
- rule precedence
- ProofAge request signing
- webhook signature verification
- approval/session binding
- authenticated session confirmation rules

## Additional Resources

- **Platform:** https://proofage.net
- **Docs:** https://docs.proofage.net/integration/plugins/wordpress
- **Live Demo:** https://demo.proofage.net
- **Node SDK:** `@proofage/node` on npm

### Integrations for other platforms

| Platform | Repository | Use-case |
|---|---|---|
| **Node.js** | [ProofAge/node-client](https://github.com/ProofAge/node-client) | Node.js age verification client — HMAC-signed API calls, webhook verification for Express, Hono, Next.js and other Node.js frameworks |
| **WordPress** | this repo | Age gate plugin for WordPress — WooCommerce age verification, age-restricted pages, adult content gating |
| **Laravel** | [ProofAge/laravel-client](https://github.com/ProofAge/laravel-client) | Laravel age verification client — HMAC-signed API calls, webhook handling, middleware for age-restricted routes |
| **Next.js** | [ProofAge/demo](https://github.com/ProofAge/demo) | Full-stack age verification demo with JS SDK, server routes, and webhook receiver |

## License

The MIT License (MIT). Please see [License File](LICENSE.md) for more information.

## Development

- `composer install` then `composer test` runs the PHPUnit suite. It needs no WordPress: `tests/bootstrap.php` stubs the few WordPress functions the API client uses. `composer test:js` runs the storefront polling schedule test with Node (no npm install needed).
- `tests/fixtures/hmac-vectors.json` is copied byte for byte from the ProofAge PHP SDK (`resources/hmac-vectors.json`). Copy it again when the signing rules change.
- To make a release, run `bin/build-release.sh <target-dir>` (for example the svn `trunk`). It copies the plugin with `rsync --delete`, leaves out what `.distignore` lists (tests, `vendor`, Composer files, `bin`) and fails if any of them is still there. Do not rsync the repository by hand: that would ship PHPUnit. The script never runs svn.
