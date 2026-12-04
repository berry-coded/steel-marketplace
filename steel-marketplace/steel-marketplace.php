<?php
/**
 * Plugin Name: Steel Marketplace
 * Description: Steel specifications and buyer/seller onboarding for a developing B2B WooCommerce marketplace.
 * Version: 0.2.0
 * Requires at least: 6.5
 * Requires PHP: 7.4
 * Requires Plugins: woocommerce
 * Text Domain: steel-marketplace
 */

namespace SteelMarketplace;

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/includes/class-accounts.php';
register_activation_hook( __FILE__, array( Accounts::class, 'install' ) );

add_action( 'plugins_loaded', function () {
	if ( ! class_exists( 'WooCommerce' ) ) {
		add_action( 'admin_notices', function () {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'Steel Marketplace requires WooCommerce to be active.', 'steel-marketplace' ) . '</p></div>';
		} );
		return;
	}
	require_once __DIR__ . '/includes/class-product-specifications.php';
	Product_Specifications::register();
	Accounts::register();
} );
