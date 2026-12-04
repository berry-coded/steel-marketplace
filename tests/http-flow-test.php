<?php
/** Exercise actual admin-post handlers through the private Docker network. */
if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'development' !== wp_get_environment_type() ) {
	throw new RuntimeException( 'Requires the development site and WP-CLI.' );
}

use SteelMarketplace\Accounts;

$users = array();
$checks = 0;
$expect = static function ( $condition, $message ) use ( &$checks ) {
	++$checks;
	if ( ! $condition ) {
		throw new RuntimeException( $message );
	}
};
$authenticate = static function ( $id ) {
	wp_set_current_user( $id );
	$expiry = time() + 600;
	$token = WP_Session_Tokens::get_instance( $id )->create( $expiry );
	$logged = wp_generate_auth_cookie( $id, $expiry, 'logged_in', $token );
	$_COOKIE[ LOGGED_IN_COOKIE ] = $logged;
	return LOGGED_IN_COOKIE . '=' . $logged . '; ' . AUTH_COOKIE . '=' . wp_generate_auth_cookie( $id, $expiry, 'auth', $token ) . '; ' . SECURE_AUTH_COOKIE . '=' . wp_generate_auth_cookie( $id, $expiry, 'secure_auth', $token );
};
$post = static function ( $cookie, $body ) {
	$response = wp_remote_post( 'http://wordpress/wp-admin/admin-post.php', array( 'timeout' => 30, 'redirection' => 0, 'headers' => array( 'Cookie' => $cookie ), 'body' => $body ) );
	if ( is_wp_error( $response ) ) {
		throw new RuntimeException( $response->get_error_message() );
	}
	return wp_remote_retrieve_response_code( $response );
};
$review_fields = static function ( $seller ) {
	ob_start();
	Accounts::admin_page();
	$html = ob_get_clean();
	if ( ! preg_match( '/name="supplier_id" value="' . $seller . '".*?name="revision" value="([^"]+)"/s', $html, $match ) ) {
		throw new RuntimeException( 'Review form was not rendered.' );
	}
	return array( 'action' => 'steel_review_supplier', 'supplier_id' => $seller, 'revision' => $match[1], 'steel_nonce' => wp_create_nonce( 'steel_review_' . $seller ) );
};
try {
	foreach ( array( 'customer', 'customer', 'administrator' ) as $role ) {
		$id = wp_insert_user( array( 'user_login' => 'steel_http_' . wp_generate_password( 12, false ), 'user_pass' => wp_generate_password( 32 ), 'role' => $role ) );
		if ( is_wp_error( $id ) ) {
			throw new RuntimeException( $id->get_error_message() );
		}
		$users[] = $id;
	}
	list( $seller, $buyer, $admin ) = $users;
	$cookie = $authenticate( $seller );
	$fields = array( 'action' => 'steel_save_profile', 'steel_nonce' => wp_create_nonce( 'steel_save_profile' ), 'account_type' => 'seller', 'company' => '测试钢铁公司', 'contact' => 'Test contact', 'interests' => '钢板', 'country' => 'CN', 'supplier_type' => 'mill', 'destinations' => 'Worldwide', 'status' => 'approved', 'verification' => 'verified', 'role' => 'administrator', 'user_id' => $buyer );
	$expect( 403 === $post( $cookie, array_merge( $fields, array( 'steel_nonce' => 'invalid' ) ) ), 'Invalid nonce rejected.' );
	$expect( 302 === $post( $cookie, $fields ), 'Seller onboarding accepts valid submission.' );
	clean_user_cache( $seller );
	$expect( in_array( 'steel_seller', get_userdata( $seller )->roles, true ), 'Server assigns only seller role.' );
	$expect( 'submitted' === Accounts::status( $seller ), 'Submitted approval cannot be forged.' );
	$expect( '测试钢铁公司' === Accounts::profile( $seller )['company'], 'Chinese company text persists.' );
	$expect( array() === Accounts::profile( $buyer ), 'Forged target user does not change another account.' );
	$expect( '' === get_user_meta( $seller, '_steel_verification', true ), 'Verification input is ignored.' );
	$expect( 403 === $post( $cookie, array( 'action' => 'steel_review_supplier', 'supplier_id' => $seller ) ), 'Seller cannot review applications.' );
	$admin_cookie = $authenticate( $admin );
	$review = $review_fields( $seller );
	$expect( 302 === $post( $admin_cookie, array_merge( $review, array( 'status' => 'approved' ) ) ), 'Administrator approval succeeds.' );
	clean_user_cache( $seller );
	$expect( 'approved' === Accounts::status( $seller ), 'Approval persists.' );
	$cookie = $authenticate( $seller );
	$fields['steel_nonce'] = wp_create_nonce( 'steel_save_profile' );
	$fields['company'] = 'Revised company';
	$expect( 302 === $post( $cookie, $fields ), 'Approved supplier may resubmit profile.' );
	clean_user_cache( $seller );
	$expect( 'submitted' === Accounts::status( $seller ), 'Editing withdraws approval.' );
	$admin_cookie = $authenticate( $admin );
	$expect( 409 === $post( $admin_cookie, array_merge( $review, array( 'status' => 'approved', 'steel_nonce' => wp_create_nonce( 'steel_review_' . $seller ) ) ) ), 'Outdated review snapshot rejected.' );
	$review = $review_fields( $seller );
	$expect( 302 === $post( $admin_cookie, array_merge( $review, array( 'status' => 'suspended', 'review_note' => 'Test suspension' ) ) ), 'Administrator may suspend supplier.' );
	$cookie = $authenticate( $seller );
	$fields['steel_nonce'] = wp_create_nonce( 'steel_save_profile' );
	$expect( 403 === $post( $cookie, $fields ), 'Suspension cannot be bypassed by profile submission.' );
	$cookie = $authenticate( $buyer );
	$fields['steel_nonce'] = wp_create_nonce( 'steel_save_profile' );
	$fields['account_type'] = 'buyer';
	$fields['country'] = 'ZA';
	$expect( 302 === $post( $cookie, $fields ), 'International buyer onboarding succeeds.' );
	clean_user_cache( $buyer );
	$expect( in_array( 'steel_buyer', get_userdata( $buyer )->roles, true ), 'Buyer role persists.' );
	$fields['account_type'] = 'seller';
	$expect( 302 === $post( $cookie, $fields ), 'Existing buyer may edit profile.' );
	clean_user_cache( $buyer );
	$expect( in_array( 'steel_buyer', get_userdata( $buyer )->roles, true ), 'Buyer cannot self-switch to seller.' );
	WP_CLI::success( $checks . ' HTTP onboarding/review checks passed.' );
} finally {
	wp_set_current_user( 0 );
	unset( $_COOKIE[ LOGGED_IN_COOKIE ] );
	require_once ABSPATH . 'wp-admin/includes/user.php';
	foreach ( $users as $id ) {
		wp_delete_user( $id );
	}
}
