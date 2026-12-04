<?php
/** Development-only: never mount this file on a production site. */
defined( 'ABSPATH' ) || exit;
add_filter( 'pre_wp_mail', '__return_true' );
add_filter( 'woocommerce_allow_tracking', '__return_false' );
