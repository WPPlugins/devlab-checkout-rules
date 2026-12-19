<?php
/**
 * Plugin Name: DevLab Checkout Rules
 * Description: Add conditional fields to the WooCommerce Checkout block and save the answers with each order.
 * Version: 0.3.4
 * Requires at least: 6.7
 * Requires PHP: 7.4
 * Requires Plugins: woocommerce
 * WC requires at least: 9.9
 * WC tested up to: 11.3.1
 * Author: CodersGround
 * Author URI: https://codersground.com/
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: devlab-checkout-rules
 * Domain Path: /languages
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/includes/class-dlcr-rules.php';

function dlcr_has_supported_woocommerce() {
	return defined( 'WC_VERSION' )
		&& version_compare( WC_VERSION, '9.9.0', '>=' )
		&& function_exists( 'woocommerce_register_additional_checkout_field' );
}

add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
		}
	}
);

add_action( 'init', array( 'DLCR_Rules', 'register_post_type' ) );
// The product condition needs WooCommerce's product types and taxonomies.
add_action( 'init', array( 'DLCR_Rules', 'register_checkout_fields' ), 20 );
add_action( 'woocommerce_store_api_checkout_update_order_from_request', array( 'DLCR_Rules', 'clear_hidden_answers' ), 10, 2 );
add_action( 'woocommerce_set_additional_field_value', array( 'DLCR_Rules', 'remember_dropdown_label' ), 10, 4 );

if ( is_admin() ) {
	require_once __DIR__ . '/includes/class-dlcr-admin.php';
	DLCR_Admin::init();
}
