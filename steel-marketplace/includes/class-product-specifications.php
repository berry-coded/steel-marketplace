<?php
namespace SteelMarketplace;

defined( 'ABSPATH' ) || exit;

final class Product_Specifications {
	private static function fields() {
		return array(
			'grade' => __( 'Steel grade', 'steel-marketplace' ),
			'standard' => __( 'Material standard', 'steel-marketplace' ),
			'form' => __( 'Product form (plate, coil, beam, etc.)', 'steel-marketplace' ),
			'dimensions' => __( 'Dimensions (include units)', 'steel-marketplace' ),
			'finish' => __( 'Surface finish', 'steel-marketplace' ),
		);
	}

	public static function register() {
		add_filter( 'woocommerce_product_data_tabs', array( __CLASS__, 'tab' ) );
		add_action( 'woocommerce_product_data_panels', array( __CLASS__, 'panel' ) );
		add_action( 'woocommerce_admin_process_product_object', array( __CLASS__, 'save' ) );
		add_filter( 'woocommerce_product_tabs', array( __CLASS__, 'storefront_tab' ) );
	}

	public static function tab( $tabs ) {
		$tabs['steel_specifications'] = array(
			'label' => __( 'Steel specifications', 'steel-marketplace' ),
			'target' => 'steel_specifications_panel',
			'priority' => 65,
		);
		return $tabs;
	}

	public static function panel() {
		echo '<div id="steel_specifications_panel" class="panel woocommerce_options_panel hidden">';
		wp_nonce_field( 'steel_marketplace_specs', 'steel_marketplace_specs_nonce' );
		foreach ( self::fields() as $key => $label ) {
			woocommerce_wp_text_input( array( 'id' => '_steel_' . $key, 'label' => $label ) );
		}
		echo '</div>';
	}

	public static function save( $product ) {
		if ( ! current_user_can( 'edit_post', $product->get_id() ) ) {
			return;
		}
		$nonce = isset( $_POST['steel_marketplace_specs_nonce'] ) && is_string( $_POST['steel_marketplace_specs_nonce'] )
			? sanitize_text_field( wp_unslash( $_POST['steel_marketplace_specs_nonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'steel_marketplace_specs' ) ) {
			return;
		}
		foreach ( self::fields() as $key => $label ) {
			$name = '_steel_' . $key;
			if ( isset( $_POST[ $name ] ) && is_string( $_POST[ $name ] ) ) {
				$value = sanitize_text_field( wp_unslash( $_POST[ $name ] ) );
				if ( '' === $value ) {
					$product->delete_meta_data( $name );
				} else {
					$product->update_meta_data( $name, $value );
				}
			}
		}
	}

	public static function storefront_tab( $tabs ) {
		global $product;
		if ( ! $product instanceof \WC_Product ) {
			return $tabs;
		}
		foreach ( self::fields() as $key => $label ) {
			if ( '' !== (string) $product->get_meta( '_steel_' . $key ) ) {
				$tabs['steel_specifications'] = array(
					'title' => __( 'Steel specifications', 'steel-marketplace' ),
					'priority' => 25,
					'callback' => array( __CLASS__, 'render' ),
				);
				break;
			}
		}
		return $tabs;
	}

	public static function render() {
		global $product;
		if ( ! $product instanceof \WC_Product ) {
			return;
		}
		echo '<h2>' . esc_html__( 'Steel specifications', 'steel-marketplace' ) . '</h2><table class="shop_attributes"><tbody>';
		foreach ( self::fields() as $key => $label ) {
			$value = (string) $product->get_meta( '_steel_' . $key );
			if ( '' !== $value ) {
				echo '<tr><th scope="row">' . esc_html( $label ) . '</th><td>' . esc_html( $value ) . '</td></tr>';
			}
		}
		echo '</tbody></table>';
	}
}
