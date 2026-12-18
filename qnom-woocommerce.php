<?php
/**
 * Plugin Name: Qnom for WooCommerce
 * Description: Adds Qnom bank-transfer checkout to WooCommerce. Free: $0.50 per confirmed successful payment. Pro: $0.30 per confirmed successful payment plus a $25 monthly subscription. Usage fees are invoiced weekly; incomplete and cancelled orders are not charged, and Qnom does not deduct fees from the buyer's transfer.
 * Version: 1.0.0
 * Requires Plugins: woocommerce
 * Text Domain: qnom-for-woocommerce
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 */

if (!defined('ABSPATH')) {
    exit;
}

add_action('before_woocommerce_init', function () {
    if (class_exists('Automattic\\WooCommerce\\Utilities\\FeaturesUtil')) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', __FILE__, true);
    }
});

add_action('plugins_loaded', 'qnom_woocommerce_load_gateway', 11);

function qnom_woocommerce_load_gateway() {
    if (!class_exists('WC_Payment_Gateway')) {
        return;
    }

    class WC_Gateway_Qnom extends WC_Payment_Gateway {
        const DEFAULT_QNOM_URL = 'https://qnom.inducort.com';

        public function __construct() {
            $this->id                 = 'qnom';
            $this->method_title       = 'Qnom Pay';
            $this->method_description = 'Qnom bank-transfer checkout. Free: $0.50 per confirmed successful payment. Pro: $0.30 per confirmed successful payment plus a $25 monthly subscription. Usage fees are invoiced weekly; incomplete and cancelled orders are not charged, and Qnom never deducts fees from the buyer transfer.';
            $this->has_fields         = false;
            $this->supports           = array('products');

            $this->init_form_fields();
            $this->init_settings();

            $this->title       = $this->get_option('title', 'Qnom Pay');
            $this->description = $this->get_option('description', 'Pay by bank transfer via Qnom.');
            $this->enabled     = $this->get_option('enabled', 'no');

            add_action('woocommerce_update_options_payment_gateways_' . $this->id, array($this, 'process_admin_options'));
        }

        public function init_form_fields() {
            $this->form_fields = array(
                'enabled' => array(
                    'title'   => 'Enable/Disable',
                    'type'    => 'checkbox',
                    'label'   => 'Enable Qnom Pay',
                    'default' => 'no',
                ),
                'title' => array(
                    'title'       => 'Title',
                    'type'        => 'text',
                    'description' => 'Shown to customers at checkout.',
                    'default'     => 'Qnom Pay',
                    'desc_tip'    => true,
                ),
                'description' => array(
                    'title'       => 'Description',
                    'type'        => 'textarea',
                    'description' => 'Shown to customers at checkout.',
                    'default'     => 'Pay by bank transfer via Qnom.',
                    'desc_tip'    => true,
                ),
                'qnom_url' => array(
                    'title'       => 'Qnom URL',
                    'type'        => 'text',
                    'description' => 'Use the Qnom service URL. The default is https://qnom.inducort.com.',
                    'default'     => self::DEFAULT_QNOM_URL,
                    'desc_tip'    => true,
                ),
                'api_key' => array(
                    'title'       => 'Qnom API key',
                    'type'        => 'password',
                    'description' => 'Create or copy your merchant API key in the Qnom dashboard. It is sent only from your WordPress server and is never exposed to shoppers.',
                    'default'     => '',
                    'desc_tip'    => true,
                ),
                'fees_notice' => array(
                    'title'       => 'Fees and billing',
                    'type'        => 'title',
                    'description' => 'Free: $0.50 per confirmed successful payment. Pro: $0.30 per confirmed successful payment plus the $25 monthly Pro subscription. Usage fees are invoiced weekly and the Pro subscription monthly. Incomplete or cancelled orders are not charged. Fees are not deducted from the buyer\'s transfer.<br><span dir="rtl">Free: ‏0.50$ لكل دفعة ناجحة مؤكدة. Pro: ‏0.30$ لكل دفعة ناجحة مؤكدة، إضافة إلى اشتراك Pro بقيمة 25$ شهرياً. تُفوتر رسوم الاستخدام أسبوعياً واشتراك Pro شهرياً. لا رسوم على الطلبات غير المكتملة أو الملغاة، ولا تُخصم الرسوم من حوالة المشتري.</span>',
                ),
                'fee_acknowledged' => array(
                    'title'   => 'Required fee agreement',
                    'type'    => 'checkbox',
                    'label'   => 'I agree: Free is $0.50 per confirmed successful payment; Pro is $0.30 per confirmed successful payment plus a $25 monthly subscription. Usage fees are invoiced weekly and the Pro subscription monthly. Incomplete or cancelled orders are not charged; fees are not deducted from the buyer transfer.',
                    'default' => 'no',
                ),
            );
        }

        public function is_available() {
            return parent::is_available()
                && trim((string) $this->get_option('api_key', '')) !== ''
                && get_option('woocommerce_qnom_webhook_configured', 'no') === 'yes';
        }

        public function process_admin_options() {
            $agreement_key = $this->get_field_key('fee_acknowledged');
            if (!isset($_POST[$agreement_key])) {
                WC_Admin_Settings::add_error('You must acknowledge Qnom\'s fee and weekly-billing terms before saving these settings.');
                return false;
            }

            $url_key = $this->get_field_key('qnom_url');
            $posted_url = isset($_POST[$url_key]) ? trim((string) wp_unslash($_POST[$url_key])) : self::DEFAULT_QNOM_URL;
            $parsed_url = wp_parse_url($posted_url);
            if (!is_array($parsed_url) || empty($parsed_url['host']) || strtolower($parsed_url['scheme'] ?? '') !== 'https') {
                WC_Admin_Settings::add_error('Qnom URL must be a valid HTTPS URL.');
                return false;
            }

            $saved = parent::process_admin_options();
            if (!$saved) {
                return false;
            }

            $this->init_settings();
            $this->title       = $this->get_option('title', 'Qnom Pay');
            $this->description = $this->get_option('description', 'Pay by bank transfer via Qnom.');
            $this->enabled     = $this->get_option('enabled', 'no');

            $api_key = trim((string) $this->get_option('api_key', ''));
            if ($api_key === '') {
                update_option('woocommerce_qnom_webhook_configured', 'no', false);
                if ($this->enabled === 'yes') {
                    WC_Admin_Settings::add_error('Add your Qnom API key before enabling Qnom Pay.');
                }
                return $saved;
            }

            $this->configure_webhook($api_key);
            return $saved;
        }

        private function configure_webhook($api_key) {
            $base_url = untrailingslashit(trim((string) $this->get_option('qnom_url', self::DEFAULT_QNOM_URL)));
            $webhook_url = rest_url('qnom/v1/webhook');
            $parsed_webhook = wp_parse_url($webhook_url);
            if (!is_array($parsed_webhook) || strtolower($parsed_webhook['scheme'] ?? '') !== 'https') {
                update_option('woocommerce_qnom_webhook_configured', 'no', false);
                WC_Admin_Settings::add_error('The WordPress REST webhook URL must use HTTPS.');
                return;
            }

            $secret = (string) get_option('woocommerce_qnom_webhook_secret', '');
            if ($secret === '') {
                try {
                    $secret = bin2hex(random_bytes(32));
                } catch (Throwable $error) {
                    update_option('woocommerce_qnom_webhook_configured', 'no', false);
                    WC_Admin_Settings::add_error('Could not generate a secure Qnom webhook secret.');
                    return;
                }
                update_option('woocommerce_qnom_webhook_secret', $secret, false);
            }

            update_option('woocommerce_qnom_webhook_configured', 'no', false);
            $response = wp_remote_post($base_url . '/api/merchant/activation', array(
                'timeout' => 20,
                'headers' => array(
                    'Content-Type' => 'application/json',
                    'x-api-key'    => $api_key,
                ),
                'body' => wp_json_encode(array(
                    'webhook_only'   => true,
                    'webhook_url'    => $webhook_url,
                    'webhook_secret' => $secret,
                )),
            ));

            if (is_wp_error($response)) {
                WC_Admin_Settings::add_error('Could not configure the Qnom webhook: ' . $response->get_error_message());
                return;
            }

            $body = json_decode(wp_remote_retrieve_body($response), true);
            if (wp_remote_retrieve_response_code($response) < 200
                || wp_remote_retrieve_response_code($response) >= 300
                || !is_array($body)
                || empty($body['webhook_configured'])) {
                WC_Admin_Settings::add_error('Qnom did not accept the webhook configuration. Check the API key and Qnom URL, then save again.');
                return;
            }

            update_option('woocommerce_qnom_webhook_configured', 'yes', false);
        }

        public function process_payment($order_id) {
            $order = wc_get_order($order_id);
            if (!$order) {
                wc_add_notice('Unable to load this order for Qnom payment.', 'error');
                return array('result' => 'failure');
            }

            $currency = strtoupper((string) $order->get_currency());
            if (!in_array($currency, array('EUR', 'USD'), true)) {
                wc_add_notice('Qnom currently supports EUR and USD orders only.', 'error');
                return array('result' => 'failure');
            }

            $total = (float) wc_format_decimal($order->get_total(), 2);
            $amount_cents = (int) round($total * 100);
            if ($amount_cents < 1 || $amount_cents > 1000000) {
                wc_add_notice('The order total must be between 0.01 and 10000.00 in the selected currency for Qnom.', 'error');
                return array('result' => 'failure');
            }

            $base_url = untrailingslashit(trim((string) $this->get_option('qnom_url', self::DEFAULT_QNOM_URL)));
            $existing_id = (int) $order->get_meta('_qnom_order_id', true);
            $existing_url = (string) $order->get_meta('_qnom_pay_url', true);
            if ($existing_id > 0) {
                if ((int) $order->get_meta('_qnom_amount_cents', true) === $amount_cents
                    && strtoupper((string) $order->get_meta('_qnom_currency', true)) === $currency
                    && hash_equals($base_url . '/pay/' . $existing_id, $existing_url)) {
                    return array('result' => 'success', 'redirect' => $existing_url);
                }
                wc_add_notice('Qnom checkout was already started for this order. Create a new WooCommerce order if its total or currency has changed.', 'error');
                return array('result' => 'failure');
            }

            $api_key = trim((string) $this->get_option('api_key', ''));
            $response = wp_remote_post($base_url . '/api/orders', array(
                'timeout' => 20,
                'headers' => array(
                    'Content-Type' => 'application/json',
                    'x-api-key'    => $api_key,
                ),
                'body' => wp_json_encode(array(
                    'amount_cents' => $amount_cents,
                    'currency'     => $currency,
                    'description'  => sprintf('WooCommerce order #%s', $order->get_order_number()),
                )),
            ));

            if (is_wp_error($response)) {
                wc_add_notice('Qnom could not be reached. Please try again.', 'error');
                return array('result' => 'failure');
            }

            $payload = json_decode(wp_remote_retrieve_body($response), true);
            $qnom_id = is_array($payload) && isset($payload['id']) ? (int) $payload['id'] : 0;
            $reference = is_array($payload) && isset($payload['reference']) ? (string) $payload['reference'] : '';
            $pay_path = is_array($payload) && isset($payload['pay_url']) ? (string) $payload['pay_url'] : '';
            if (wp_remote_retrieve_response_code($response) < 200
                || wp_remote_retrieve_response_code($response) >= 300
                || $qnom_id < 1
                || $reference === ''
                || !preg_match('#^/pay/' . preg_quote((string) $qnom_id, '#') . '$#', $pay_path)
                || (int) ($payload['amount_cents'] ?? 0) !== $amount_cents
                || strtoupper((string) ($payload['currency'] ?? '')) !== $currency) {
                wc_add_notice('Qnom could not create a matching payment order. Please contact the store if the problem continues.', 'error');
                return array('result' => 'failure');
            }

            $order->update_meta_data('_qnom_order_id', $qnom_id);
            $order->update_meta_data('_qnom_reference', $reference);
            $order->update_meta_data('_qnom_amount_cents', $amount_cents);
            $order->update_meta_data('_qnom_currency', $currency);
            $order->update_meta_data('_qnom_pay_url', $base_url . $pay_path);
            $order->add_order_note(sprintf('Customer redirected to Qnom Pay. Qnom reference: %s', $reference));
            $order->save();

            return array(
                'result'   => 'success',
                'redirect' => $base_url . $pay_path,
            );
        }
    }

    add_filter('woocommerce_payment_gateways', function ($gateways) {
        $gateways[] = 'WC_Gateway_Qnom';
        return $gateways;
    });
}

add_action('woocommerce_order_status_cancelled', 'qnom_woocommerce_cancel_remote_order');

function qnom_woocommerce_cancel_remote_order($order_id) {
    $order = wc_get_order($order_id);
    if (!$order || $order->get_payment_method() !== 'qnom') {
        return;
    }

    $qnom_order_id = (int) $order->get_meta('_qnom_order_id', true);
    if ($qnom_order_id < 1) {
        return;
    }

    $settings = get_option('woocommerce_qnom_settings', array());
    $api_key = is_array($settings) ? trim((string) ($settings['api_key'] ?? '')) : '';
    if ($api_key === '') {
        $order->add_order_note('Qnom cancellation could not be sent because the merchant API key is missing.');
        return;
    }

    $base_url = is_array($settings) && !empty($settings['qnom_url'])
        ? untrailingslashit(trim((string) $settings['qnom_url']))
        : WC_Gateway_Qnom::DEFAULT_QNOM_URL;
    $response = wp_remote_post($base_url . '/api/orders/' . $qnom_order_id . '/cancel', array(
        'timeout' => 20,
        'headers' => array(
            'Content-Type' => 'application/json',
            'x-api-key'    => $api_key,
        ),
        'body' => '{}',
    ));

    if (is_wp_error($response)
        || wp_remote_retrieve_response_code($response) < 200
        || wp_remote_retrieve_response_code($response) >= 300) {
        $order->add_order_note('Qnom could not confirm cancellation of its payment order. It may remain payable until Qnom can be reached.');
    }
}

add_action('rest_api_init', function () {
    register_rest_route('qnom/v1', '/webhook', array(
        'methods'             => 'POST',
        'callback'            => 'qnom_woocommerce_handle_webhook',
        'permission_callback' => '__return_true',
    ));
});

function qnom_woocommerce_handle_webhook(WP_REST_Request $request) {
    $secret = (string) get_option('woocommerce_qnom_webhook_secret', '');
    $signature = (string) $request->get_header('x-qnom-signature');
    $raw_body = $request->get_body();

    if ($secret === '' || !preg_match('/^[a-f0-9]{64}$/i', $signature)) {
        return new WP_Error('qnom_invalid_signature', 'Invalid Qnom signature.', array('status' => 401));
    }
    $expected_signature = hash_hmac('sha256', $raw_body, $secret);
    if (!hash_equals($expected_signature, strtolower($signature))) {
        return new WP_Error('qnom_invalid_signature', 'Invalid Qnom signature.', array('status' => 401));
    }

    $payload = json_decode($raw_body, true);
    if (!is_array($payload)
        || !isset($payload['order_id'], $payload['reference'], $payload['status'], $payload['amount_cents'], $payload['currency'])
        || !is_int($payload['order_id'])
        || !is_int($payload['amount_cents'])
        || !is_string($payload['reference'])
        || !is_string($payload['status'])
        || !is_string($payload['currency'])) {
        return new WP_Error('qnom_invalid_payload', 'Invalid Qnom webhook payload.', array('status' => 400));
    }

    $status = $payload['status'];
    if (!in_array($status, array('paid', 'short', 'over', 'expired'), true)) {
        return new WP_Error('qnom_invalid_status', 'Unsupported Qnom order status.', array('status' => 400));
    }

    $orders = wc_get_orders(array(
        'limit'    => 1,
        'return'   => 'objects',
        'meta_key' => '_qnom_order_id',
        'meta_value' => (string) $payload['order_id'],
    ));
    $order = !empty($orders) ? $orders[0] : false;
    if (!$order) {
        return new WP_Error('qnom_order_not_found', 'WooCommerce order not found.', array('status' => 404));
    }

    $expected_amount = (int) $order->get_meta('_qnom_amount_cents', true);
    $expected_currency = strtoupper((string) $order->get_meta('_qnom_currency', true));
    $expected_reference = (string) $order->get_meta('_qnom_reference', true);
    $current_amount = (int) round((float) wc_format_decimal($order->get_total(), 2) * 100);

    if ((int) $order->get_meta('_qnom_order_id', true) !== $payload['order_id']
        || $expected_amount < 1
        || $payload['amount_cents'] !== $expected_amount
        || $current_amount !== $expected_amount
        || strtoupper($payload['currency']) !== $expected_currency
        || !hash_equals($expected_reference, $payload['reference'])) {
        return new WP_Error('qnom_order_mismatch', 'Qnom webhook did not match the WooCommerce order.', array('status' => 409));
    }

    if ($status === 'paid') {
        if (!isset($payload['paid_amount_cents']) || !is_int($payload['paid_amount_cents']) || $payload['paid_amount_cents'] !== $expected_amount) {
            return new WP_Error('qnom_amount_mismatch', 'Confirmed payment amount did not match the order.', array('status' => 409));
        }
        if (!$order->is_paid()) {
            $order->payment_complete((string) $payload['order_id']);
            $order->add_order_note(sprintf('Qnom confirmed successful payment. Reference: %s', $expected_reference));
        }
    } elseif ($status === 'expired') {
        if (!$order->is_paid() && !$order->has_status(array('cancelled', 'refunded'))) {
            $order->update_status('cancelled', 'Qnom payment order expired before payment was confirmed.');
        }
    } elseif (!$order->is_paid() && !$order->has_status(array('cancelled', 'refunded', 'on-hold'))) {
        $paid_amount = isset($payload['paid_amount_cents']) && is_int($payload['paid_amount_cents']) ? $payload['paid_amount_cents'] : 0;
        $order->update_status('on-hold', sprintf('Qnom payment requires review (%s, %d cents received).', $status, $paid_amount));
    }

    return new WP_REST_Response(array('received' => true), 200);
}
