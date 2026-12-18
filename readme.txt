=== Qnom for WooCommerce ===
Contributors: qnom
Tags: woocommerce, payment gateway, bank transfer
Requires at least: 6.5
Tested up to: 7.2
Stable tag: 1.0.0
Requires PHP: 7.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Accept bank-transfer payments through Qnom from WooCommerce.

== Description ==

Qnom for WooCommerce creates a Qnom payment order for a WooCommerce checkout and redirects the customer to Qnom's hosted payment page. The customer transfers funds directly to the merchant; Qnom does not deduct fees from the transfer.

The default Qnom service URL is https://qnom.inducort.com.

The gateway supports EUR and USD orders from 0.01 to 10,000.00. It uses a merchant API key from the WordPress server to create orders and configure the webhook.

When the gateway settings are saved, the plugin automatically sends the WordPress webhook URL and a secret to Qnom. Incoming webhook requests are verified with an HMAC-SHA256 signature before matching the Qnom order, reference, amount, and currency to the WooCommerce order. Confirmed successful payments complete the WooCommerce order. Partial or overpayments are placed on hold, and expired payments are cancelled.

When an unpaid WooCommerce order is cancelled, the plugin sends an authenticated cancellation request to Qnom so that the related Qnom order can no longer be paid or matched.

The gateway supports the classic WooCommerce checkout. It does not register a Checkout Block payment method.

== Fees and billing ==

* Free: $0.50 per confirmed successful payment.
* Pro: $0.30 per confirmed successful payment, plus a $25 monthly Pro subscription.
* Usage fees are invoiced weekly. The Pro subscription is invoiced monthly.
* Incomplete or cancelled orders are not charged.
* Fees are not deducted from the buyer's transfer.

== Installation ==

1. Upload the qnom-woocommerce folder to the /wp-content/plugins/ directory, or install the ZIP file through the WordPress Plugins screen.
2. Activate Qnom for WooCommerce in the WordPress Plugins screen.
3. Go to WooCommerce > Settings > Payments > Qnom Pay.
4. Enter your merchant API key from the Qnom dashboard. Keep the Qnom URL as https://qnom.inducort.com unless you use another Qnom service URL.
5. Enable Qnom Pay, accept the fee terms, and save the settings. Saving configures the webhook automatically. Your WordPress site must have a public HTTPS URL.
6. Use the classic WooCommerce checkout shortcode [woocommerce_checkout].

== Frequently Asked Questions ==

= Where do I get the API key? =

Create an API key in the Qnom merchant dashboard, then enter it in the Qnom Pay settings in WooCommerce. The key is sent from your WordPress server, not exposed to shoppers.

= How are payment updates verified? =

Qnom sends status updates to the webhook URL configured by the plugin. The plugin validates the HMAC-SHA256 signature and checks that the order ID, reference, amount, and currency match before changing the WooCommerce order.

= What happens when I cancel an unpaid WooCommerce order? =

The plugin sends an authenticated cancellation request to Qnom. If Qnom cannot be reached or rejects the request, a note is added to the WooCommerce order.

= Which checkout types are supported? =

The plugin supports the classic WooCommerce checkout. It does not currently register a WooCommerce Checkout Block payment method.

== Changelog ==

= 1.0.0 =
* Initial release.
