<?php
namespace SteelMarketplace;

defined( 'ABSPATH' ) || exit;

/** Pure policy shared by handlers and future supplier-facing modules. */
final class Account_Policy {
	public static function account_type( array $roles ) {
		$buyer = in_array( 'steel_buyer', $roles, true );
		$seller = in_array( 'steel_seller', $roles, true );
		if ( $buyer === $seller ) {
			return '';
		}
		return $seller ? 'seller' : 'buyer';
	}

	public static function may_onboard( array $roles ) {
		return count( $roles ) > 0 && ! array_diff( $roles, array( 'customer', 'subscriber' ) );
	}

	public static function may_edit_profile( $type, $status ) {
		return 'buyer' === $type || ( 'seller' === $type && in_array( $status, array( 'submitted', 'changes_requested', 'approved' ), true ) );
	}

	public static function may_review( $from, $to ) {
		$transitions = array(
			'submitted' => array( 'approved', 'changes_requested', 'suspended' ),
			'changes_requested' => array( 'suspended' ),
			'approved' => array( 'changes_requested', 'suspended' ),
			'suspended' => array( 'changes_requested' ),
		);
		return isset( $transitions[ $from ] ) && in_array( $to, $transitions[ $from ], true );
	}

	public static function owns_supplier_resource( $actor_id, $owner_id, $type, $status ) {
		return $actor_id > 0 && $owner_id > 0 && (int) $actor_id === (int) $owner_id
			&& 'seller' === $type && 'approved' === $status;
	}
}
