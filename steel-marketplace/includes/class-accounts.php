<?php
namespace SteelMarketplace;

defined( 'ABSPATH' ) || exit;
require_once __DIR__ . '/class-account-policy.php';

final class Accounts {
	const PROFILE_KEY = '_steel_company_profile';
	const STATUS_KEY = '_steel_application_status';

	public static function install() {
		add_role( 'steel_buyer', __( 'Steel buyer', 'steel-marketplace' ), array( 'read' => true ) );
		add_role( 'steel_seller', __( 'Steel seller', 'steel-marketplace' ), array( 'read' => true ) );
		update_option( 'steel_marketplace_accounts_version', '1', false );
	}

	public static function register() {
		if ( '1' !== get_option( 'steel_marketplace_accounts_version' ) ) {
			self::install();
		}
		add_shortcode( 'steel_marketplace_account', array( __CLASS__, 'render' ) );
		add_action( 'woocommerce_account_dashboard', array( __CLASS__, 'account_dashboard' ) );
		add_action( 'admin_post_steel_save_profile', array( __CLASS__, 'save' ) );
		add_action( 'admin_post_steel_review_supplier', array( __CLASS__, 'review' ) );
		add_action( 'admin_menu', array( __CLASS__, 'admin_menu' ) );
	}

	private static function posted( $key ) {
		return isset( $_POST[ $key ] ) && is_string( $_POST[ $key ] ) ? sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) : '';
	}

	public static function account_dashboard() {
		// All dynamic values are escaped by render().
		echo self::render(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	private static function too_long( $value, $limit ) {
		$count = preg_match_all( '/./us', $value );
		return false === $count || $count > $limit;
	}

	private static function fail( $message, $code = 403 ) {
		wp_die( esc_html( $message ), esc_html__( 'Steel Marketplace', 'steel-marketplace' ), array( 'response' => $code ) );
	}

	/** Serialize profile submissions and reviews across requests for one user. */
	private static function acquire_lock( $user_id ) {
		global $wpdb;
		$name = 'steel-account-' . substr( hash( 'sha256', $wpdb->usermeta . ':' . $user_id ), 0, 48 );
		$acquired = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 5)', $name ) );
		if ( '1' !== (string) $acquired ) {
			self::fail( __( 'This account is being updated or the database cannot lock it. Please try again; contact the administrator if this continues.', 'steel-marketplace' ), 503 );
		}
		// wp_die() and redirects terminate the request; always release on shutdown.
		register_shutdown_function( static function () use ( $wpdb, $name ) {
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $name ) );
		} );
		// Another request may have changed user data while this request waited.
		clean_user_cache( $user_id );
	}

	public static function profile( $user_id ) {
		$profile = get_user_meta( $user_id, self::PROFILE_KEY, true );
		return is_array( $profile ) ? $profile : array();
	}

	public static function status( $user_id ) {
		return (string) get_user_meta( $user_id, self::STATUS_KEY, true );
	}

	/** Owner IDs must come from a server-loaded resource, never request parameters. */
	public static function can_manage_supplier_resource( $owner_id ) {
		$user = wp_get_current_user();
		return Account_Policy::owns_supplier_resource( $user->ID, $owner_id, Account_Policy::account_type( $user->roles ), self::status( $user->ID ) );
	}

	private static function statuses() {
		return array(
			'submitted' => __( 'Awaiting review', 'steel-marketplace' ),
			'approved' => __( 'Approved', 'steel-marketplace' ),
			'changes_requested' => __( 'Changes requested', 'steel-marketplace' ),
			'suspended' => __( 'Suspended', 'steel-marketplace' ),
		);
	}

	private static function fields() {
		return array(
			'company' => __( 'Company name', 'steel-marketplace' ),
			'contact' => __( 'Contact name', 'steel-marketplace' ),
			'interests' => __( 'Steel categories and capabilities / sourcing interests', 'steel-marketplace' ),
		);
	}

	private static function supplier_types() {
		return array( 'mill' => __( 'Mill', 'steel-marketplace' ), 'distributor' => __( 'Distributor', 'steel-marketplace' ), 'fabricator' => __( 'Fabricator', 'steel-marketplace' ) );
	}

	public static function save() {
		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! is_user_logged_in() ) {
			self::fail( __( 'Please sign in to save your profile.', 'steel-marketplace' ) );
		}
		check_admin_referer( 'steel_save_profile', 'steel_nonce' );
		self::acquire_lock( get_current_user_id() );
		$user = get_userdata( get_current_user_id() );
		if ( ! $user ) {
			self::fail( __( 'Account no longer exists.', 'steel-marketplace' ) );
		}
		$type = Account_Policy::account_type( $user->roles );
		$is_new = '' === $type;
		if ( $is_new && ! Account_Policy::may_onboard( $user->roles ) ) {
			self::fail( __( 'Use a buyer or seller account for marketplace onboarding.', 'steel-marketplace' ) );
		}
		if ( $is_new ) {
			$type = self::posted( 'account_type' );
			if ( ! in_array( $type, array( 'buyer', 'seller' ), true ) ) {
				self::fail( __( 'Choose buyer or seller.', 'steel-marketplace' ), 400 );
			}
		} elseif ( ! Account_Policy::may_edit_profile( $type, self::status( $user->ID ) ) ) {
			self::fail( __( 'Your application cannot be edited at this time. Contact the marketplace administrator.', 'steel-marketplace' ) );
		}
		$profile = array();
		foreach ( self::fields() as $key => $label ) {
			$value = self::posted( $key );
			if ( '' === $value || self::too_long( $value, 500 ) ) {
				self::fail( __( 'Complete each required field using no more than 500 characters.', 'steel-marketplace' ), 400 );
			}
			$profile[ $key ] = $value;
		}
		$profile['country'] = self::posted( 'country' );
		$countries = WC()->countries->get_countries();
		if ( ! isset( $countries[ $profile['country'] ] ) ) {
			self::fail( __( 'Choose a valid country or region.', 'steel-marketplace' ), 400 );
		}
		if ( 'seller' === $type ) {
			$profile['supplier_type'] = self::posted( 'supplier_type' );
			$profile['destinations'] = self::posted( 'destinations' );
			if ( ! isset( self::supplier_types()[ $profile['supplier_type'] ] ) || '' === $profile['destinations'] || self::too_long( $profile['destinations'], 500 ) ) {
				self::fail( __( 'Choose a supplier type and describe the destinations you serve (up to 500 characters).', 'steel-marketplace' ), 400 );
			}
		}
		// Fixed allowlist: ownership, membership, verification and approval are never accepted from the form.
		if ( 'seller' === $type ) {
			// Withdraw approval before changing the company details administrators reviewed.
			update_user_meta( $user->ID, self::STATUS_KEY, 'submitted' );
		}
		update_user_meta( $user->ID, self::PROFILE_KEY, $profile );
		if ( $is_new ) {
			$user->set_role( 'steel_' . $type );
		}
		$return = wp_validate_redirect( self::posted( 'return_url' ), wc_get_page_permalink( 'myaccount' ) );
		wp_safe_redirect( $return );
		exit;
	}

	private static function input( $key, $label, $value ) {
		echo '<p><label for="steel-' . esc_attr( $key ) . '">' . esc_html( $label ) . ' *</label><br><input class="input-text" id="steel-' . esc_attr( $key ) . '" name="' . esc_attr( $key ) . '" value="' . esc_attr( $value ) . '" maxlength="500" required></p>';
	}

	private static function select( $key, $label, $choices, $value, $required = true ) {
		echo '<p><label for="steel-' . esc_attr( $key ) . '">' . esc_html( $label ) . ( $required ? ' *' : '' ) . '</label><br><select id="steel-' . esc_attr( $key ) . '" name="' . esc_attr( $key ) . '"' . ( $required ? ' required' : '' ) . '><option value="">' . esc_html__( 'Choose…', 'steel-marketplace' ) . '</option>';
		foreach ( $choices as $key_value => $text ) {
			echo '<option value="' . esc_attr( $key_value ) . '" ' . selected( $value, $key_value, false ) . '>' . esc_html( $text ) . '</option>';
		}
		echo '</select></p>';
	}

	public static function render() {
		if ( ! is_user_logged_in() ) {
			return '<p>' . esc_html__( 'Create an account or sign in, then return here to complete your marketplace profile.', 'steel-marketplace' ) . '</p><a href="' . esc_url( wc_get_page_permalink( 'myaccount' ) ) . '">' . esc_html__( 'Register or sign in', 'steel-marketplace' ) . '</a>';
		}
		$user = wp_get_current_user();
		$type = Account_Policy::account_type( $user->roles );
		if ( '' === $type && ! Account_Policy::may_onboard( $user->roles ) ) {
			return '<p>' . esc_html__( 'Use a customer account to complete marketplace onboarding. Administrator and staff accounts are not converted.', 'steel-marketplace' ) . '</p>';
		}
		$profile = self::profile( $user->ID );
		$status = self::status( $user->ID );
		ob_start();
		echo '<section class="steel-marketplace-account"><h2>' . esc_html( 'seller' === $type ? __( 'Seller dashboard', 'steel-marketplace' ) : __( 'Marketplace account', 'steel-marketplace' ) ) . '</h2>';
		if ( 'seller' === $type ) {
			$statuses = self::statuses();
			echo '<p>' . esc_html__( 'Application status:', 'steel-marketplace' ) . ' <strong>' . esc_html( $statuses[ $status ] ?? __( 'Contact administrator', 'steel-marketplace' ) ) . '</strong></p>';
			echo '<p>' . esc_html__( 'Verification: no checks recorded. Membership: not assigned.', 'steel-marketplace' ) . '</p>';
			$note = get_user_meta( $user->ID, '_steel_review_note', true );
			if ( is_string( $note ) && '' !== $note ) {
				echo '<p>' . esc_html__( 'Latest reviewer feedback:', 'steel-marketplace' ) . ' ' . esc_html( $note ) . '</p>';
			}
			echo '<p>' . esc_html__( 'Product management, RFQs, messaging and statistics will become available in upcoming releases.', 'steel-marketplace' ) . '</p>';
		}
		if ( '' !== $type && ! Account_Policy::may_edit_profile( $type, $status ) ) {
			echo '<p>' . esc_html__( 'Profile editing is unavailable. Contact the marketplace administrator.', 'steel-marketplace' ) . '</p></section>';
			return ob_get_clean();
		}
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="steel_save_profile">';
		wp_nonce_field( 'steel_save_profile', 'steel_nonce' );
		echo '<input type="hidden" name="return_url" value="' . esc_url( get_permalink() ) . '">';
		if ( '' === $type ) {
			self::select( 'account_type', __( 'Account type', 'steel-marketplace' ), array( 'buyer' => __( 'Buyer', 'steel-marketplace' ), 'seller' => __( 'Seller', 'steel-marketplace' ) ), '' );
		} else {
			echo '<p>' . esc_html( 'buyer' === $type ? __( 'Buyer account', 'steel-marketplace' ) : __( 'Seller account', 'steel-marketplace' ) ) . '</p>';
		}
		foreach ( self::fields() as $key => $label ) {
			self::input( $key, $label, $profile[ $key ] ?? '' );
		}
		self::select( 'country', __( 'Company country / region', 'steel-marketplace' ), WC()->countries->get_countries(), $profile['country'] ?? '' );
		if ( 'buyer' !== $type ) {
			echo '<fieldset><legend>' . esc_html__( 'Seller details — required only for sellers', 'steel-marketplace' ) . '</legend>';
			self::select( 'supplier_type', __( 'Supplier type', 'steel-marketplace' ), self::supplier_types(), $profile['supplier_type'] ?? '', 'seller' === $type );
			echo '<p><label for="steel-destinations">' . esc_html__( 'Destinations served (countries/regions, or worldwide)', 'steel-marketplace' ) . '</label><br><input id="steel-destinations" name="destinations" maxlength="500" value="' . esc_attr( $profile['destinations'] ?? '' ) . '"' . ( 'seller' === $type ? ' required' : '' ) . '></p></fieldset>';
			echo '<p>' . esc_html__( 'Seller submissions require review. Updating a seller profile submits it for review again. Approval does not grant a verification badge.', 'steel-marketplace' ) . '</p>';
		}
		echo '<button class="button" type="submit">' . esc_html__( 'Save profile / submit application', 'steel-marketplace' ) . '</button></form></section>';
		return ob_get_clean();
	}

	public static function admin_menu() {
		add_users_page( __( 'Steel suppliers', 'steel-marketplace' ), __( 'Steel suppliers', 'steel-marketplace' ), 'manage_options', 'steel-suppliers', array( __CLASS__, 'admin_page' ) );
	}

	public static function review() {
		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! current_user_can( 'manage_options' ) ) {
			self::fail( __( 'Administrator access required.', 'steel-marketplace' ) );
		}
		$id = absint( self::posted( 'supplier_id' ) );
		check_admin_referer( 'steel_review_' . $id, 'steel_nonce' );
		self::acquire_lock( $id );
		$user = get_userdata( $id );
		$to = self::posted( 'status' );
		if ( ! $user || ! current_user_can( 'edit_user', $id ) || 'seller' !== Account_Policy::account_type( $user->roles ) || ! Account_Policy::may_review( self::status( $id ), $to ) ) {
			self::fail( __( 'This application cannot make that status change. Refresh the review page.', 'steel-marketplace' ), 409 );
		}
		$note = self::posted( 'review_note' );
		if ( self::too_long( $note, 1000 ) || ( in_array( $to, array( 'changes_requested', 'suspended' ), true ) && '' === $note ) ) {
			self::fail( __( 'Provide reviewer feedback for changes or suspension (up to 1,000 characters).', 'steel-marketplace' ), 400 );
		}
		// Reject a stale review after profile changes; compare the reviewed profile and status.
		$revision = self::review_token( $id );
		if ( ! hash_equals( $revision, self::posted( 'revision' ) ) ) {
			self::fail( __( 'The application changed. Refresh and review the latest details.', 'steel-marketplace' ), 409 );
		}
		update_user_meta( $id, self::STATUS_KEY, $to );
		update_user_meta( $id, '_steel_review_note', $note );
		update_user_meta( $id, '_steel_last_review', array( 'by' => get_current_user_id(), 'at' => gmdate( 'c' ), 'status' => $to ) );
		wp_safe_redirect( admin_url( 'users.php?page=steel-suppliers' ) );
		exit;
	}

	private static function review_token( $id ) {
		return hash_hmac( 'sha256', wp_json_encode( array( self::profile( $id ), self::status( $id ) ) ), wp_salt( 'nonce' ) );
	}

	public static function admin_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			self::fail( __( 'Administrator access required.', 'steel-marketplace' ) );
		}
		$page = isset( $_GET['paged'] ) && is_scalar( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
		$query = new \WP_User_Query( array( 'role' => 'steel_seller', 'number' => 20, 'offset' => ( $page - 1 ) * 20, 'orderby' => 'ID', 'order' => 'DESC' ) );
		echo '<div class="wrap"><h1>' . esc_html__( 'Steel supplier applications', 'steel-marketplace' ) . '</h1>';
		if ( ! $query->get_results() ) {
			echo '<p>' . esc_html__( 'No supplier applications yet.', 'steel-marketplace' ) . '</p>';
		}
		foreach ( $query->get_results() as $supplier ) {
			$profile = self::profile( $supplier->ID );
			$status = self::status( $supplier->ID );
			echo '<hr><h2>' . esc_html( $profile['company'] ?? $supplier->display_name ) . '</h2><dl>';
			foreach ( array_merge( self::fields(), array( 'country' => __( 'Country', 'steel-marketplace' ), 'supplier_type' => __( 'Supplier type', 'steel-marketplace' ), 'destinations' => __( 'Destinations', 'steel-marketplace' ) ) ) as $key => $label ) {
				echo '<dt><strong>' . esc_html( $label ) . '</strong></dt><dd>' . esc_html( $profile[ $key ] ?? '' ) . '</dd>';
			}
			echo '</dl><p>' . esc_html__( 'Status:', 'steel-marketplace' ) . ' ' . esc_html( self::statuses()[ $status ] ?? $status ) . '</p>';
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="steel_review_supplier"><input type="hidden" name="supplier_id" value="' . esc_attr( $supplier->ID ) . '"><input type="hidden" name="revision" value="' . esc_attr( self::review_token( $supplier->ID ) ) . '">';
			wp_nonce_field( 'steel_review_' . $supplier->ID, 'steel_nonce' );
			echo '<p><label>' . esc_html__( 'Decision', 'steel-marketplace' ) . ' <select name="status" required><option value="">' . esc_html__( 'Choose…', 'steel-marketplace' ) . '</option>';
			foreach ( self::statuses() as $value => $label ) {
				if ( Account_Policy::may_review( $status, $value ) ) {
					echo '<option value="' . esc_attr( $value ) . '">' . esc_html( $label ) . '</option>';
				}
			}
			echo '</select></label></p><p><label>' . esc_html__( 'Feedback visible to seller', 'steel-marketplace' ) . '<br><textarea name="review_note" rows="3" cols="60" maxlength="1000"></textarea></label></p><button class="button" type="submit">' . esc_html__( 'Save decision', 'steel-marketplace' ) . '</button></form>';
		}
		$pages = (int) ceil( $query->get_total() / 20 );
		if ( $page > 1 ) {
			echo '<a class="button" href="' . esc_url( add_query_arg( 'paged', $page - 1, admin_url( 'users.php?page=steel-suppliers' ) ) ) . '">' . esc_html__( 'Previous', 'steel-marketplace' ) . '</a> ';
		}
		if ( $page < $pages ) {
			echo '<a class="button" href="' . esc_url( add_query_arg( 'paged', $page + 1, admin_url( 'users.php?page=steel-suppliers' ) ) ) . '">' . esc_html__( 'Next', 'steel-marketplace' ) . '</a>';
		}
		echo '</div>';
	}
}
