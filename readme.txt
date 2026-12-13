=== Tinker Payments for WooCommerce ===
Contributors: tinker
Tags: woocommerce, payments, gateway
Requires at least: 6.4
Tested up to: 6.7
Requires PHP: 8.2
Stable tag: 0.3.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Accept payments through Tinker Payments in WooCommerce.

== Description ==

Tinker Payments for WooCommerce provides:

* SDK-based payment initiation and query via `tinker/payments-php-sdk`.
* SDK webhook parsing + signature verification.
* SDK refunds from the WooCommerce order screen.
* SDK subscription operations (create/list/cancel plans and subscriptions) through authenticated admin REST routes.

== Installation ==

1. Upload the plugin to `/wp-content/plugins/`.
2. Run `composer install` in the plugin directory.
3. Activate the plugin from WordPress admin.
4. Go to WooCommerce > Settings > Payments > Tinker Payments.
5. Add your API keys and webhook signing secret.

== Changelog ==

= 0.3.0 =
* Requires Tinker PHP SDK 0.6.
* Online refunds from the WooCommerce order screen.
* Handles refunded, expired, blocked and reversed payment webhooks.

= 0.2.0 =
* Integrated official Tinker PHP SDK for payments, webhooks, and subscriptions.
* Added authenticated admin REST routes for SDK operations.

= 0.1.0 =
* Initial scaffold.
