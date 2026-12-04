<?php
/** Run: php tests/account-policy-test.php (no WordPress required). */
define( 'ABSPATH', __DIR__ );
require_once __DIR__ . '/../steel-marketplace/includes/class-account-policy.php';

use SteelMarketplace\Account_Policy as Policy;

$checks = 0;
function expect( $actual, $expected, $message ) {
	global $checks;
	++$checks;
	if ( $actual !== $expected ) {
		fwrite( STDERR, 'FAIL: ' . $message . PHP_EOL );
		exit( 1 );
	}
}

expect( Policy::may_onboard( array( 'customer' ) ), true, 'Customers can onboard.' );
expect( Policy::may_onboard( array( 'subscriber' ) ), true, 'Subscribers can onboard.' );
foreach ( array( array(), array( 'administrator' ), array( 'shop_manager' ), array( 'customer', 'editor' ), array( 'steel_seller' ) ) as $roles ) {
	expect( Policy::may_onboard( $roles ), false, 'Staff and existing marketplace roles cannot self-convert.' );
}
expect( Policy::account_type( array( 'steel_buyer' ) ), 'buyer', 'Buyer identity.' );
expect( Policy::account_type( array( 'steel_seller' ) ), 'seller', 'Seller identity.' );
expect( Policy::account_type( array( 'steel_buyer', 'steel_seller' ) ), '', 'Ambiguous dual accounts fail closed.' );
expect( Policy::may_edit_profile( 'seller', 'suspended' ), false, 'Suspension cannot be bypassed by editing.' );
expect( Policy::may_edit_profile( 'seller', 'changes_requested' ), true, 'Requested corrections can be submitted.' );
expect( Policy::may_edit_profile( 'seller', 'unknown' ), false, 'Unknown seller state fails closed.' );
expect( Policy::may_edit_profile( 'buyer', '' ), true, 'Buyer can edit their profile.' );

$allowed = array( 'submitted:approved', 'submitted:changes_requested', 'submitted:suspended', 'changes_requested:suspended', 'approved:changes_requested', 'approved:suspended', 'suspended:changes_requested' );
foreach ( array( 'submitted', 'approved', 'changes_requested', 'suspended', 'unknown' ) as $from ) {
	foreach ( array( 'submitted', 'approved', 'changes_requested', 'suspended', 'unknown' ) as $to ) {
		expect( Policy::may_review( $from, $to ), in_array( $from . ':' . $to, $allowed, true ), 'Review transition ' . $from . ' to ' . $to );
	}
}

expect( Policy::owns_supplier_resource( 10, 10, 'seller', 'approved' ), true, 'Approved owner has access.' );
expect( Policy::owns_supplier_resource( 10, 11, 'seller', 'approved' ), false, 'Cross-supplier access denied.' );
expect( Policy::owns_supplier_resource( 10, 10, 'buyer', 'approved' ), false, 'Buyers cannot manage suppliers.' );
expect( Policy::owns_supplier_resource( 0, 0, 'seller', 'approved' ), false, 'Anonymous access denied.' );
foreach ( array( 'submitted', 'changes_requested', 'suspended', '' ) as $status ) {
	expect( Policy::owns_supplier_resource( 10, 10, 'seller', $status ), false, 'Unapproved owners cannot manage supplier resources.' );
}
echo 'PASS: ' . $checks . ' policy checks.' . PHP_EOL;
