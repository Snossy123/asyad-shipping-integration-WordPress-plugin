<?php
/**
 * Product Custom Fields for Order API Integration
 *
 * Adds HS Code and customs-related fields to WooCommerce products
 *
 * @package Order_API_Integration
 */

// Exit if accessed directly
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * OAPI_Product_Fields class
 *
 * Handles custom product fields for customs and HS codes
 */
class OAPI_Product_Fields {

	/**
	 * Initialize hooks
	 */
	public static function init() {
		// Add custom fields to product data tabs
		add_action( 'woocommerce_product_options_general_product_data', array( __CLASS__, 'add_custom_fields' ) );
		
		// Save custom fields
		add_action( 'woocommerce_process_product_meta', array( __CLASS__, 'save_custom_fields' ) );
		
		// Add fields to variable products
		add_action( 'woocommerce_product_after_variable_attributes', array( __CLASS__, 'add_variable_custom_fields' ), 10, 3 );
		add_action( 'woocommerce_save_product_variation', array( __CLASS__, 'save_variable_custom_fields' ), 10, 2 );
		
		// Display HS Code in product admin
		add_action( 'woocommerce_product_after_variable_attributes_js', array( __CLASS__, 'add_variable_custom_fields_js' ) );
	}

	/**
	 * Add custom fields to product general tab
	 */
	public static function add_custom_fields() {
		global $post;
		
		$product = wc_get_product( $post->ID );
		$hs_code = $product ? $product->get_meta( '_oapi_hs_code' ) : '';
		$customs_description = $product ? $product->get_meta( '_oapi_customs_description' ) : '';
		$origin_country = $product ? $product->get_meta( '_oapi_origin_country' ) : '';
		
		echo '<div class="options_group">';
		
		woocommerce_wp_text_input( array(
			'id'          => '_oapi_hs_code',
			'label'       => __( 'HS Code (Harmonized System)', 'order-api-integration' ),
			'placeholder' => __( 'e.g., 0409.00.00', 'order-api-integration' ),
			'desc_tip'    => true,
			'description' => __( 'HS Code from Oman Customs Tariff 2022. Used for customs declaration.', 'order-api-integration' ),
			'value'       => $hs_code,
		) );
		
		woocommerce_wp_textarea_input( array(
			'id'          => '_oapi_customs_description',
			'label'       => __( 'Customs Description', 'order-api-integration' ),
			'placeholder' => __( 'Detailed description for customs', 'order-api-integration' ),
			'desc_tip'    => true,
			'description' => __( 'Detailed product description for customs declaration (in Arabic or English).', 'order-api-integration' ),
			'value'       => $customs_description,
		) );
		
		woocommerce_wp_text_input( array(
			'id'          => '_oapi_origin_country',
			'label'       => __( 'Country of Origin', 'order-api-integration' ),
			'placeholder' => __( 'e.g., Oman, UAE', 'order-api-integration' ),
			'desc_tip'    => true,
			'description' => __( 'Country where the product was manufactured or produced.', 'order-api-integration' ),
			'value'       => $origin_country,
		) );
		
		echo '</div>';
	}

	/**
	 * Save custom fields
	 *
	 * @param int $post_id Post ID.
	 */
	public static function save_custom_fields( $post_id ) {
		$product = wc_get_product( $post_id );
		if ( ! $product ) {
			return;
		}

		// Save HS Code
		if ( isset( $_POST['_oapi_hs_code'] ) ) {
			$hs_code = sanitize_text_field( wp_unslash( $_POST['_oapi_hs_code'] ) );
			$product->update_meta_data( '_oapi_hs_code', $hs_code );
		}

		// Save Customs Description
		if ( isset( $_POST['_oapi_customs_description'] ) ) {
			$customs_description = sanitize_textarea_field( wp_unslash( $_POST['_oapi_customs_description'] ) );
			$product->update_meta_data( '_oapi_customs_description', $customs_description );
		}

		// Save Origin Country
		if ( isset( $_POST['_oapi_origin_country'] ) ) {
			$origin_country = sanitize_text_field( wp_unslash( $_POST['_oapi_origin_country'] ) );
			$product->update_meta_data( '_oapi_origin_country', $origin_country );
		}

		$product->save();
	}

	/**
	 * Add custom fields to variable products
	 *
	 * @param int     $loop Loop index.
	 * @param array   $variation_data Variation data.
	 * @param WP_Post $variation Variation post object.
	 */
	public static function add_variable_custom_fields( $loop, $variation_data, $variation ) {
		$variation_product = wc_get_product( $variation->ID );
		$hs_code = $variation_product ? $variation_product->get_meta( '_oapi_hs_code' ) : '';
		$customs_description = $variation_product ? $variation_product->get_meta( '_oapi_customs_description' ) : '';
		$origin_country = $variation_product ? $variation_product->get_meta( '_oapi_origin_country' ) : '';
		
		echo '<div class="form-row form-row-full">';
		echo '<h4>' . esc_html__( 'Customs Information', 'order-api-integration' ) . '</h4>';
		echo '</div>';
		
		woocommerce_wp_text_input( array(
			'id'            => '_oapi_hs_code[' . $loop . ']',
			'name'          => '_oapi_hs_code[' . $loop . ']',
			'label'         => __( 'HS Code', 'order-api-integration' ),
			'placeholder'   => __( 'e.g., 0409.00.00', 'order-api-integration' ),
			'value'         => $hs_code,
			'wrapper_class' => 'form-row form-row-first',
		) );
		
		woocommerce_wp_text_input( array(
			'id'            => '_oapi_origin_country[' . $loop . ']',
			'name'          => '_oapi_origin_country[' . $loop . ']',
			'label'         => __( 'Country of Origin', 'order-api-integration' ),
			'placeholder'   => __( 'e.g., Oman', 'order-api-integration' ),
			'value'         => $origin_country,
			'wrapper_class' => 'form-row form-row-last',
		) );
		
		woocommerce_wp_textarea_input( array(
			'id'            => '_oapi_customs_description[' . $loop . ']',
			'name'          => '_oapi_customs_description[' . $loop . ']',
			'label'         => __( 'Customs Description', 'order-api-integration' ),
			'placeholder'   => __( 'Detailed description for customs', 'order-api-integration' ),
			'value'         => $customs_description,
			'wrapper_class' => 'form-row form-row-full',
		) );
	}

	/**
	 * Save variable product custom fields
	 *
	 * @param int $variation_id Variation ID.
	 * @param int $loop Loop index.
	 */
	public static function save_variable_custom_fields( $variation_id, $loop ) {
		$variation = wc_get_product( $variation_id );
		if ( ! $variation ) {
			return;
		}

		// Save HS Code
		if ( isset( $_POST['_oapi_hs_code'][ $loop ] ) ) {
			$hs_code = sanitize_text_field( wp_unslash( $_POST['_oapi_hs_code'][ $loop ] ) );
			$variation->update_meta_data( '_oapi_hs_code', $hs_code );
		}

		// Save Customs Description
		if ( isset( $_POST['_oapi_customs_description'][ $loop ] ) ) {
			$customs_description = sanitize_textarea_field( wp_unslash( $_POST['_oapi_customs_description'][ $loop ] ) );
			$variation->update_meta_data( '_oapi_customs_description', $customs_description );
		}

		// Save Origin Country
		if ( isset( $_POST['_oapi_origin_country'][ $loop ] ) ) {
			$origin_country = sanitize_text_field( wp_unslash( $_POST['_oapi_origin_country'][ $loop ] ) );
			$variation->update_meta_data( '_oapi_origin_country', $origin_country );
		}

		$variation->save();
	}

	/**
	 * Add JavaScript for variable product fields
	 */
	public static function add_variable_custom_fields_js() {
		?>
		<script type="text/javascript">
		jQuery(document).ready(function($) {
			// Add customs fields template for new variations
			$('.woocommerce_variations').on('woocommerce_variations_added', function() {
				// Fields will be added automatically via the hook
			});
		});
		</script>
		<?php
	}

	/**
	 * Get HS Code for a product
	 *
	 * @param WC_Product|int $product Product object or ID.
	 * @return string HS Code or empty string.
	 */
	public static function get_hs_code( $product ) {
		if ( ! $product instanceof WC_Product ) {
			$product = wc_get_product( $product );
		}
		
		if ( ! $product ) {
			return '';
		}
		
		return $product->get_meta( '_oapi_hs_code' );
	}

	/**
	 * Get customs description for a product
	 *
	 * @param WC_Product|int $product Product object or ID.
	 * @return string Customs description or empty string.
	 */
	public static function get_customs_description( $product ) {
		if ( ! $product instanceof WC_Product ) {
			$product = wc_get_product( $product );
		}
		
		if ( ! $product ) {
			return '';
		}
		
		return $product->get_meta( '_oapi_customs_description' );
	}

	/**
	 * Get origin country for a product
	 *
	 * @param WC_Product|int $product Product object or ID.
	 * @return string Origin country or empty string.
	 */
	public static function get_origin_country( $product ) {
		if ( ! $product instanceof WC_Product ) {
			$product = wc_get_product( $product );
		}
		
		if ( ! $product ) {
			return '';
		}
		
		return $product->get_meta( '_oapi_origin_country' );
	}
}

// Initialize product fields
add_action( 'woocommerce_loaded', array( 'OAPI_Product_Fields', 'init' ) );


