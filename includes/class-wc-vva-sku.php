<?php
/**
 * SKU generation functionality for Virtual Variation Attributes.
 *
 * @package WC_Virtual_Variation_Attributes
 */

defined( 'ABSPATH' ) || exit;

/**
 * WC_VVA_SKU class.
 */
class WC_VVA_SKU {

    /**
     * Constructor.
     */
    public function __construct() {
        // Add computed SKU to cart item display.
        add_filter( 'woocommerce_get_item_data', array( $this, 'add_sku_to_item_data' ), 20, 2 );
    }

    /**
     * Add computed SKU to cart item data.
     *
     * @param array $item_data Existing item data.
     * @param array $cart_item Cart item.
     * @return array Modified item data.
     */
    public function add_sku_to_item_data( $item_data, $cart_item ) {
        if ( ! isset( $cart_item['wc_vva'] ) || empty( $cart_item['wc_vva'] ) ) {
            return $item_data;
        }

        $computed_sku = $this->generate_sku( $cart_item );

        if ( $computed_sku ) {
            $item_data[] = array(
                'key'   => __( 'SKU', 'wc-virtual-variation-attributes' ),
                'value' => $computed_sku,
            );
        }

        return $item_data;
    }

    /**
     * Generate computed SKU from template.
     *
     * @param array $cart_item Cart item data.
     * @return string|false Computed SKU or false if no template.
     */
    public function generate_sku( $cart_item ) {
        $variation_id = isset( $cart_item['variation_id'] ) ? $cart_item['variation_id'] : 0;

        if ( ! $variation_id ) {
            return false;
        }

        // Use config resolver for inheritance.
        $sku_template = wc_vva()->config->get_sku_template( $variation_id );

        if ( empty( $sku_template ) ) {
            return false;
        }

        // Get base SKU from variation.
        $variation = wc_get_product( $variation_id );
        if ( ! $variation ) {
            return false;
        }

        $base_sku = $variation->get_sku();

        // Build replacement array.
        $replacements = array(
            '{sku}' => $base_sku,
        );

        // Add virtual attribute values.
        if ( isset( $cart_item['wc_vva'] ) && is_array( $cart_item['wc_vva'] ) ) {
            foreach ( $cart_item['wc_vva'] as $attr_name => $attr_data ) {
                $replacements[ '{' . $attr_name . '}' ] = $attr_data['value'];
            }
        }

        // Perform replacements.
        $computed_sku = str_replace(
            array_keys( $replacements ),
            array_values( $replacements ),
            $sku_template
        );

        return $computed_sku;
    }

    /**
     * Generate computed SKU from order item meta.
     *
     * @param int   $variation_id Variation ID.
     * @param array $vva_data     Virtual attribute data.
     * @return string|false Computed SKU or false if no template.
     */
    public function generate_sku_from_data( $variation_id, $vva_data ) {
        // Use config resolver for inheritance.
        $sku_template = wc_vva()->config->get_sku_template( $variation_id );

        if ( empty( $sku_template ) ) {
            return false;
        }

        $variation = wc_get_product( $variation_id );
        if ( ! $variation ) {
            return false;
        }

        $base_sku = $variation->get_sku();

        // Build replacement array.
        $replacements = array(
            '{sku}' => $base_sku,
        );

        // Add virtual attribute values.
        if ( is_array( $vva_data ) ) {
            foreach ( $vva_data as $attr_name => $attr_data ) {
                $value = is_array( $attr_data ) && isset( $attr_data['value'] ) ? $attr_data['value'] : $attr_data;
                $replacements[ '{' . $attr_name . '}' ] = $value;
            }
        }

        // Perform replacements.
        $computed_sku = str_replace(
            array_keys( $replacements ),
            array_values( $replacements ),
            $sku_template
        );

        return $computed_sku;
    }
}
