=== ProofAge Age Verification ===
Contributors: proofage
Tags: age verification, age gate, woocommerce, checkout, ecommerce
Requires at least: 6.4
Tested up to: 7.1
Requires PHP: 8.1
Stable tag: 0.5.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Adds ProofAge-powered age verification to WordPress and WooCommerce storefronts.

== Description ==

ProofAge Age Verification integrates the hosted ProofAge verification flow with WordPress and WooCommerce.

With this plugin you can:

* protect the full site or selected WordPress pages and post categories
* protect WooCommerce products and product categories
* block add-to-cart, cart, checkout, and Store API flows until verification is complete, or ask only at checkout, before payment
* show a full-page gate or a blocking overlay, depending on the protected content
* launch the hosted ProofAge flow in an iframe modal, the current window, or a new tab
* store a verification snapshot on WooCommerce orders and show it in the admin order details panel
* localize gate copy and pass the supported storefront language to ProofAge when creating a verification

The plugin uses the hosted ProofAge flow and webhooks together with browser-side return reconciliation and status polling.

Supported browser flows:

* open the hosted verification in an iframe modal on the current page
* redirect in the current window
* open the hosted verification in a new tab

This version intentionally does not support:

* a custom in-page ProofAge capture UI
* theme-specific quick-view integrations beyond the generic add-to-cart interception hooks

== External services ==

This plugin connects to two ProofAge services. A ProofAge account is required. ProofAge Privacy Policy: https://proofage.net/privacy. ProofAge Terms of Service: https://proofage.net/terms.

= ProofAge connect service (app.proofage.net) =

Used only while you connect the site to a ProofAge workspace, when you click Connect ProofAge on the settings page. The plugin sends the plugin's public client ID, a one-time device code and, once you have approved the connection in ProofAge, a one-time access token. In return it receives the workspace's public key and a secret key made for this site, which it stores in the WordPress database and uses to sign its API requests.

= ProofAge API (api.proofage.net) =

Used to create verifications, fetch verification status and set up the webhook subscription through which ProofAge sends results to this site. When a shopper starts verification, the plugin sends limited verification request data to ProofAge, such as an external identifier, callback or return URL, supported storefront language, and verification-related metadata. To set up the subscription the plugin sends this site's webhook address. Each request identifies the plugin through an X-ProofAge-Sdk header and a User-Agent carrying the plugin, WordPress, PHP, and (when active) WooCommerce versions.

= Data stored locally =

The plugin stores the connection (keys and workspace name) and limited verification state in WordPress and WooCommerce, including verification status, verification ID, external ID, return URL, timestamps, session token, and optional order verification metadata. Uninstalling the plugin removes the connection and deletes this site's webhook subscription in ProofAge.

== Installation ==

1. Upload the proofage-age-verification folder to the /wp-content/plugins/ directory, or install the plugin through WordPress.
2. Activate ProofAge Age Verification in the WordPress admin.
3. Go to Settings -> ProofAge Verification.
4. Click Connect ProofAge. The page shows a code: open the ProofAge link, sign in, enter the code, pick a workspace and click Allow.
5. Configure launch mode, gate texts, verification TTL, and protection scope.

Nothing is copied between ProofAge and WordPress: the plugin receives a key made for this site and subscribes its own webhook address, so ProofAge sends results to your site. Until the site is connected, protected pages stay locked.

The plugin automatically appends an origin query parameter so shoppers can be returned to the page where they started verification.

== Frequently Asked Questions ==

= Does this plugin support WooCommerce? =

Yes. It supports WooCommerce product protection, category protection, single-product gating, loop add-to-cart interception, cart validation, checkout validation, and Store API add-to-cart validation for block-based flows.

= Can I protect only specific products or categories? =

Yes. You can combine site-wide rules with product, product-category, page, and WordPress post-category targeting. Exclusions are also supported.

= Can I ask shoppers to verify only at checkout? =

Yes. In Settings -> ProofAge Verification, under Protection scope, set "When to verify WooCommerce shoppers" to "Only at checkout, before payment". New installations start with it. Shoppers can then open protected products and categories, see prices and add these products to the cart. The verification opens at checkout, only when the cart contains a protected product; other orders are not asked. An unverified shopper cannot pay for a protected product through the checkout page, the block checkout, an express payment button or an order's payment link. If minors must not see the products themselves, choose "From the product page on". If you use site-wide protection, it keeps covering every page.

= Does it work with membership plugins and page builders such as Elementor? =

Yes. The plugin protects WordPress pages, post categories or the whole site, whichever page builder made them, so it works alongside a membership plugin. Content a membership plugin keeps in its own post types (courses or lessons, for example) is covered when you protect the whole site. The plugin does not connect to the membership plugin itself: it asks for verification before the protected content opens, and does not change membership levels or roles.

= How long does a visitor stay verified? =

As long as the Verification TTL you set on the settings page: from 1 hour up to 30 days (720 hours), 24 hours by default. The result is kept in a signed cookie in the visitor's browser and, if the visitor is logged in when they verify, on their WordPress account too, so a member is not asked again on another device. When the TTL runs out, the visitor verifies again.

= Can I require verification only in some countries or states? =

Not in the plugin. It protects the content you choose for every visitor, and neither the plugin nor ProofAge keeps a list of the places where age verification is required by law. Most sites verify every visitor before restricted content: nothing to keep current, and no VPN loophole. To verify only visitors from certain locations, you need your own IP geolocation and your own list of regions.

= Can I try the flow without paying? =

Yes. Create a test workspace in ProofAge and connect the plugin to it. Test verifications are never billed: you go through the real flow with your camera, then approve or decline the verification in the ProofAge console and see how your site responds. The visitor's location plays no part. See https://docs.proofage.net/integration/sandbox-testing

= How much does it cost? =

See https://proofage.net/pricing

= Can I translate the gate texts? =

Yes. The Gate texts can be translated through Polylang or WPML String Translation. The plugin also passes the current storefront language to ProofAge when it matches a supported ProofAge SDK language.

= Does this plugin use an external service? =

Yes. This plugin connects to ProofAge to create verifications, fetch status updates, and process webhook callbacks. A ProofAge account is required; you connect it with the Connect ProofAge button. See the External services section for what is sent where.

= My site uses Cloudflare or a security plugin. Do I need to change anything? =

Possibly. Bot protection such as Cloudflare's Bot Fight Mode, or a security plugin such as Wordfence, can answer ProofAge's webhooks with a challenge page instead of passing them to the plugin. The ProofAge console then shows the delivery with a 403. Allow ProofAge's address, 34.155.100.128, in your firewall. See https://docs.proofage.net/integration/webhooks-blocked for the steps for Cloudflare and other firewalls. Until you do, a shopper who returns to your site after verifying is still let in, but one who closes the tab first is not.

= What data does the plugin send to ProofAge and store locally? =

When a shopper starts verification, the plugin sends limited verification request data to ProofAge, such as an external identifier, callback or return URL, supported storefront language, and verification-related metadata. The plugin stores limited verification state locally in WordPress and WooCommerce, including verification status, verification ID, external ID, return URL, timestamps, session token, and optional order verification metadata.

= Where can I review the ProofAge legal documents? =

The ProofAge Privacy Policy is available at https://proofage.net/privacy and the Terms of Service are available at https://proofage.net/terms.

= Does the plugin store verification data on orders? =

Yes. For WooCommerce orders the plugin stores a ProofAge verification snapshot in order meta and displays the verification result in the admin order details view.

= Does this plugin embed ProofAge in an iframe or modal? =

Yes. Hosted verification can open in an iframe modal, in the current window, or in a new tab, depending on the selected launch mode.

== Changelog ==

= 0.5.0 =

* New setting "When to verify WooCommerce shoppers". With "Only at checkout, before payment", shoppers view protected products and add them to the cart without verifying, and verify before they pay. Orders without a protected product are not asked. New installations start with this choice. A site that already uses the plugin keeps asking from the product page on until you change the setting.
* With this setting, the block checkout, express payment buttons, PayPal Payments buttons and an order's payment link also refuse an unverified shopper when the order contains a protected product. Purchases by AI agents through PayPal Payments or the Stripe gateway are declined for protected products, because there is no shopper to verify.

= 0.4.2 =

* A verification that asks the person to retake an image ("resubmission requested") is no longer treated as failed: the verification window stays open for the retake and the gate keeps waiting for the new decision. Only declined, abandoned and expired verifications close the gate as failed.
* The gate now checks the verification status every 2 seconds only while it is changing: after 2 minutes without a change it checks every 10 seconds, and after 30 minutes without a change it stops and closes the verification window. The verification is kept, so the next page load picks it up again and a late approval still opens the gate.
* The gate stops checking when the visitor's session has expired, instead of checking for 30 minutes on every page view.

= 0.4.1 =

* The verification modal is now allowed to read the device's motion sensors, so that ProofAge can tell a phone from an emulator when a workspace has "Mobile devices only" on.
* The verification modal is now allowed to open the browser's digital ID wallet prompt, for workspaces that offer a digital ID wallet.

= 0.4.0 =

* Every request to ProofAge now carries a timestamp that is part of its signature, so a captured request cannot be replayed later.
* Creating a verification or the webhook subscription now carries an idempotency key, so a repeated request cannot create a duplicate.
* If ProofAge refuses a create request because an identical one was signed in the same second, the plugin waits a second and sends it again once.
* If the clock of the site is off, the plugin learns the difference from ProofAge's answer and corrects its timestamps instead of reporting a lost connection.

= 0.3.0 =

* Connect ProofAge: a button on the settings page connects the site to your ProofAge workspace. The API key and secret key fields are gone, and nothing is copied between ProofAge and WordPress.
* The plugin subscribes its own webhook address in ProofAge, so you no longer paste the webhook URL into the workspace settings.
* The settings page shows which workspace is connected and whether it is a test or live workspace.
* If the key is deleted in ProofAge, the settings page says so and protected pages stay locked until you connect again.
* The webhook endpoint answers 410 to a delivery it cannot verify, so ProofAge removes subscriptions this site no longer holds a key for.
* Uninstalling the plugin removes its webhook subscription in ProofAge.

= 0.2.2 =

* Links to the ProofAge site, Privacy Policy and Terms of Service point at proofage.net.

= 0.2.1 =

* The plugin calls the ProofAge API at its new address, api.proofage.net. The previous address keeps working, so nothing needs to change on your site.

= 0.2.0 =

* Each ProofAge API request now identifies the plugin through an X-ProofAge-Sdk header and a User-Agent with the plugin, WordPress, PHP and (when active) WooCommerce versions.
* A data.updated webhook (a correction of document fields, not a decision) is acknowledged without changing the verification session.

= 0.1.0 =

* Initial release.
* Added WordPress and WooCommerce protection rules.
* Added hosted verification launch flows for iframe modal, redirect, and new tab.
* Added WooCommerce order verification snapshot in admin order details.
* Added multilingual gate text support through Polylang and WPML String Translation.
* Added storefront language passthrough for supported ProofAge SDK languages.

== Upgrade Notice ==

= 0.5.0 =

You can now ask WooCommerce shoppers to verify only at checkout. Your site keeps asking from the product page on until you choose it in Settings -> ProofAge Verification.

= 0.4.2 =

A visitor asked to retake a photo is no longer shown a failure, and the gate checks the verification status less often while nothing changes. No action is needed.

= 0.4.1 =

The verification modal can now read the device's motion sensors and open the browser's digital ID wallet prompt. No action is needed.

= 0.4.0 =

Requests to ProofAge are now signed with a timestamp and creating a verification is idempotent. No action is needed; the site stays connected.

= 0.3.0 =

The API key and secret key fields are replaced by a Connect ProofAge button. After updating, open Settings -> ProofAge Verification and click Connect ProofAge. Until then protected pages stay locked.

= 0.2.2 =

Links point at proofage.net. No settings change.

= 0.2.1 =

Uses ProofAge's new API address. No settings change.

= 0.2.0 =

Handles ProofAge's new data.updated webhook correctly and identifies the plugin to the ProofAge API.

= 0.1.0 =

 Initial release.
