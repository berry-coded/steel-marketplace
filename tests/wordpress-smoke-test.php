<?php
/** Run only on the disposable development site: wp eval-file /tests/wordpress-smoke-test.php */
if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'development' !== wp_get_environment_type() ) {
	throw new RuntimeException( 'This smoke test requires WP-CLI and a development site.' );
}

use SteelMarketplace\Accounts;

$checks = 0;
$users = array();
$product = null;
$expect = static function ( $condition, $message ) use ( &$checks ) {
	++$checks;
	if ( ! $condition ) {
		throw new RuntimeException( $message );
	}
};
try {
	$expect( class_exists( 'WooCommerce' ) && class_exists( Accounts::class ), 'Both plugins must load.' );
	foreach ( array( 'steel_buyer', 'steel_seller' ) as $role_name ) {
		$role = get_role( $role_name );
		$expect( $role && $role->has_cap( 'read' ), 'Marketplace role exists.' );
		$expect( ! $role->has_cap( 'manage_options' ) && ! $role->has_cap( 'edit_products' ), 'Marketplace role does not grant administration.' );
	}
	foreach ( array( 'steel_buyer', 'steel_seller', 'steel_seller' ) as $role ) {
		$id = wp_insert_user( array( 'user_login' => 'steel_test_' . wp_generate_password( 12, false ), 'user_pass' => wp_generate_password( 32 ), 'role' => $role ) );
		if ( is_wp_error( $id ) ) {
			throw new RuntimeException( $id->get_error_message() );
		}
		$users[] = $id;
	}
	list( $buyer, $seller, $other ) = $users;
	wp_set_current_user( 0 );
	$expect( false !== strpos( Accounts::render(), 'Register or sign in' ), 'Guests receive a login link.' );
	wp_set_current_user( $seller );
	update_user_meta( $seller, Accounts::PROFILE_KEY, array( 'company' => '<script>alert(1)</script>', 'contact' => 'Test', 'interests' => '钢板', 'country' => 'CN' ) );
	update_user_meta( $seller, Accounts::STATUS_KEY, 'submitted' );
	$html = Accounts::render();
	$expect( false !== strpos( $html, 'Awaiting review' ), 'Submitted dashboard status.' );
	$expect( false === strpos( $html, '<script>' ) && false !== strpos( $html, '&lt;script&gt;' ), 'Profile markup is escaped.' );
	$expect( ! Accounts::can_manage_supplier_resource( $seller ), 'Unapproved supplier access denied.' );
	update_user_meta( $seller, Accounts::STATUS_KEY, 'approved' );
	$expect( Accounts::can_manage_supplier_resource( $seller ), 'Approved supplier can access their resources.' );
	$expect( ! Accounts::can_manage_supplier_resource( $other ), 'Cross-supplier access denied.' );
	$expect( false !== strpos( Accounts::render(), 'Verification: no checks recorded' ), 'Approval does not create verification.' );
	update_user_meta( $seller, Accounts::STATUS_KEY, 'suspended' );
	$expect( ! Accounts::can_manage_supplier_resource( $seller ), 'Suspension revokes resource access.' );
	$expect( false === strpos( Accounts::render(), '<form' ), 'Suspended profile cannot be edited.' );
	wp_set_current_user( $buyer );
	$expect( ! Accounts::can_manage_supplier_resource( $seller ), 'Buyer cannot manage supplier resources.' );
	$expect( false !== strpos( Accounts::render(), 'Buyer account' ), 'Buyer dashboard renders.' );
	$expect( isset( WC()->countries->get_countries()['CN'], WC()->countries->get_countries()['ZA'] ), 'International country options exist.' );
	global $wpdb;
	$name = 'steel-smoke-' . $seller;
	$expect( '1' === (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 0)', $name ) ), 'Database supports named locks.' );
	$expect( '1' === (string) $wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $name ) ), 'Database releases named locks.' );

	$product = new WC_Product_Simple();
	$product->set_name( 'Steel smoke test — temporary' );
	$product->set_status( 'draft' );
	$product->update_meta_data( '_steel_grade', 'S355' );
	$product->save();
	$expect( 'S355' === wc_get_product( $product->get_id() )->get_meta( '_steel_grade' ), 'Steel specifications persist with WooCommerce CRUD.' );
	$GLOBALS['product'] = $product;
	$tabs = apply_filters( 'woocommerce_product_tabs', array() );
	$expect( isset( $tabs['steel_specifications'] ), 'Steel product tab registers.' );
	WP_CLI::success( $checks . ' WordPress/WooCommerce smoke checks passed.' );
} finally {
	wp_set_current_user( 0 );
	if ( $product && $product->get_id() ) {
		$product->delete( true );
	}
	require_once ABSPATH . 'wp-admin/includes/user.php';
	foreach ( $users as $id ) {
		wp_delete_user( $id );
	}
}
