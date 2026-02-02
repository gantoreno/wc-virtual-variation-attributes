<?php
/**
 * Cart functionality for Virtual Variation Attributes.
 *
 * @package WC_Virtual_Variation_Attributes
 */

defined( 'ABSPATH' ) || exit;

/**
 * WC_VVA_Cart class.
 */
class WC_VVA_Cart {

    /**
     * Constructor.
     */
    public function __construct() {
        // Add virtual attributes to cart item data.
        add_filter( 'woocommerce_add_cart_item_data', array( $this, 'add_cart_item_data' ), 10, 3 );

        // Validate before adding to cart.
        add_filter( 'woocommerce_add_to_cart_validation', array( $this, 'validate_add_to_cart' ), 10, 5 );

        // Display virtual attributes in cart.
        add_filter( 'woocommerce_get_item_data', array( $this, 'get_item_data' ), 10, 2 );

        // Ensure unique cart item key for different virtual attribute combinations.
        add_filter( 'woocommerce_cart_item_key', array( $this, 'cart_item_key' ), 10, 3 );
    }

    /**
     * Add virtual attributes to cart item data.
     *
     * @param array $cart_item_data Cart item data.
     * @param int   $product_id     Product ID.
     * @param int   $variation_id   Variation ID.
     * @return array Modified cart item data.
     */
    public function add_cart_item_data( $cart_item_data, $product_id, $variation_id ) {
        // phpcs:disable WordPress.Security.NonceVerification.Missing

        if ( ! $variation_id ) {
            return $cart_item_data;
        }

        $virtual_attributes = get_post_meta( $product_id, '_virtual_attributes_config', true );

        if ( empty( $virtual_attributes ) || ! is_array( $virtual_attributes ) ) {
            return $cart_item_data;
        }

        if ( ! isset( $_POST['wc_vva'] ) ) {
            return $cart_item_data;
        }

        $posted_values = wp_unslash( $_POST['wc_vva'] );
        $vva_data      = array();

        foreach ( $virtual_attributes as $attr ) {
            $attr_name = $attr['name'];
            if ( isset( $posted_values[ $attr_name ] ) && '' !== $posted_values[ $attr_name ] ) {
                $vva_data[ $attr_name ] = array(
                    'label' => $attr['label'],
                    'value' => sanitize_text_field( $posted_values[ $attr_name ] ),
                );
            }
        }

        if ( ! empty( $vva_data ) ) {
            $cart_item_data['wc_vva'] = $vva_data;

            // Store variation ID for price calculation.
            $cart_item_data['wc_vva_variation_id'] = $variation_id;
        }

        // phpcs:enable

        return $cart_item_data;
    }

    /**
     * Validate virtual attributes before adding to cart.
     *
     * @param bool $passed         Whether validation passed.
     * @param int  $product_id     Product ID.
     * @param int  $quantity       Quantity.
     * @param int  $variation_id   Variation ID.
     * @param array $variations    Variation attributes.
     * @return bool Validation result.
     */
    public function validate_add_to_cart( $passed, $product_id, $quantity, $variation_id = 0, $variations = array() ) {
        // phpcs:disable WordPress.Security.NonceVerification.Missing

        if ( ! $variation_id ) {
            return $passed;
        }

        $virtual_attributes = get_post_meta( $product_id, '_virtual_attributes_config', true );

        if ( empty( $virtual_attributes ) || ! is_array( $virtual_attributes ) ) {
            return $passed;
        }

        // Check if variation has virtual attribute values configured (using config resolver for inheritance).
        $variation_values = wc_vva()->config->get_raw_values( $variation_id );

        if ( empty( $variation_values ) ) {
            return $passed;
        }

        $posted_values = isset( $_POST['wc_vva'] ) ? wp_unslash( $_POST['wc_vva'] ) : array();

        foreach ( $virtual_attributes as $attr ) {
            $attr_name = $attr['name'];

            // Check if this attribute has values configured for this variation (inherited or overridden).
            if ( empty( $variation_values[ $attr_name ] ) ) {
                continue;
            }

            // Check if value was provided.
            if ( ! isset( $posted_values[ $attr_name ] ) || '' === $posted_values[ $attr_name ] ) {
                wc_add_notice(
                    sprintf(
                        /* translators: %s: attribute label */
                        __( 'Please select a %s.', 'wc-virtual-variation-attributes' ),
                        $attr['label']
                    ),
                    'error'
                );
                $passed = false;
            }
        }

        // phpcs:enable

        return $passed;
    }

    /**
     * Display virtual attributes in cart.
     *
     * @param array $item_data Existing item data.
     * @param array $cart_item Cart item.
     * @return array Modified item data.
     */
    public function get_item_data( $item_data, $cart_item ) {
        if ( ! isset( $cart_item['wc_vva'] ) ) {
            return $item_data;
        }

        foreach ( $cart_item['wc_vva'] as $attr_name => $attr_data ) {
            $item_data[] = array(
                'key'   => $attr_data['label'],
                'value' => $attr_data['value'],
            );
        }

        return $item_data;
    }

    /**
     * Generate unique cart item key based on virtual attributes.
     *
     * @param string $cart_item_key Default cart item key.
     * @param int    $product_id    Product ID.
     * @param array  $cart_item_data Cart item data.
     * @return string Modified cart item key.
     */
    public function cart_item_key( $cart_item_key, $product_id, $cart_item_data ) {
        if ( isset( $cart_item_data['wc_vva'] ) && ! empty( $cart_item_data['wc_vva'] ) ) {
            // Create a hash of the virtual attributes to ensure unique cart items.
            $vva_hash      = md5( wp_json_encode( $cart_item_data['wc_vva'] ) );
            $cart_item_key = $cart_item_key . '_' . $vva_hash;
        }

        return $cart_item_key;
    }
}
