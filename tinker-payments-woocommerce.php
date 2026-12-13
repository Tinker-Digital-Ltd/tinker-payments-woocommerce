<?php
/**
 * Plugin Name: Tinker Payments for WooCommerce
 * Plugin URI:  https://tinkerpayments.com/
 * Description: Accept payments via Tinker Payments in WooCommerce.
 * Version:     0.3.0
 * Author:      Tinker
 * Author URI:  https://tinkerpayments.com/
 * License:     GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: tinker-payments-woocommerce
 * Domain Path: /languages
 *
 * @package TinkerPaymentsWooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'TINKER_WC_VERSION', '0.3.0' );
define( 'TINKER_WC_PLUGIN_FILE', __FILE__ );
define( 'TINKER_WC_PLUGIN_PATH', plugin_dir_path( __FILE__ ) );
define( 'TINKER_WC_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

$autoload_path = TINKER_WC_PLUGIN_PATH . 'vendor/autoload.php';
if ( file_exists( $autoload_path ) ) {
	require_once $autoload_path;
}

require_once TINKER_WC_PLUGIN_PATH . 'includes/class-tinker-logger.php';
require_once TINKER_WC_PLUGIN_PATH . 'includes/class-tinker-client.php';
require_once TINKER_WC_PLUGIN_PATH . 'includes/class-tinker-webhook-controller.php';
require_once TINKER_WC_PLUGIN_PATH . 'includes/class-tinker-admin-rest-controller.php';

/**
 * Admin warning if SDK is missing.
 */
function tinker_wc_maybe_warn_sdk_missing() {
	if ( class_exists( '\\Tinker\\TinkerPayments' ) ) {
		return;
	}

	echo '<div class="notice notice-error"><p>';
	echo esc_html__( 'Tinker Payments SDK is missing. Run composer install in the plugin directory.', 'tinker-payments-woocommerce' );
	echo '</p></div>';
}

/**
 * Bootstrap plugin integrations.
 */
function tinker_wc_bootstrap() {
	if ( ! class_exists( 'WooCommerce' ) ) {
		return;
	}

	require_once TINKER_WC_PLUGIN_PATH . 'includes/class-wc-gateway-tinker.php';

	if ( is_admin() && ! class_exists( '\\Tinker\\TinkerPayments' ) ) {
		add_action( 'admin_notices', 'tinker_wc_maybe_warn_sdk_missing' );
	}

	add_filter(
		'woocommerce_payment_gateways',
		static function ( $methods ) {
			$methods[] = 'WC_Gateway_Tinker';
			return $methods;
		}
	);

	$webhook_controller = new Tinker_Webhook_Controller();
	$webhook_controller->init();

	$admin_controller = new Tinker_Admin_REST_Controller();
	$admin_controller->init();
}
add_action( 'plugins_loaded', 'tinker_wc_bootstrap', 11 );
