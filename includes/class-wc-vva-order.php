<?php
/**
 * Order storage functionality for Virtual Variation Attributes.
 *
 * @package WC_Virtual_Variation_Attributes
 */

defined( 'ABSPATH' ) || exit;

/**
 * WC_VVA_Order class.
 */
class WC_VVA_Order {

    /**
     * Constructor.
     */
    public function __construct() {
        // Save virtual attributes to order line item.
        add_action( 'woocommerce_checkout_create_order_line_item', array( $this, 'save_order_item_meta' ), 10, 4 );

        // Display in admin order view (happens automatically via meta).
    }

    /**
     * Save virtual attributes to order line item.
     *
     * @param WC_Order_Item_Product $item          Order item.
     * @param string                $cart_item_key Cart item key.
     * @param array                 $values        Cart item values.
     * @param WC_Order              $order         Order object.
     */
    public function save_order_item_meta( $item, $cart_item_key, $values, $order ) {
        if ( ! isset( $values['wc_vva'] ) || empty( $values['wc_vva'] ) ) {
            return;
        }

        // Save each virtual attribute as order item meta.
        foreach ( $values['wc_vva'] as $attr_name => $attr_data ) {
            $item->add_meta_data( $attr_data['label'], $attr_data['value'], true );
        }

        // Save the raw data for potential programmatic access.
        $item->add_meta_data( '_wc_vva_data', $values['wc_vva'], true );

        // Generate and save computed SKU.
        $sku = wc_vva()->sku->generate_sku( $values );
        if ( $sku ) {
            $item->add_meta_data( '_wc_vva_computed_sku', $sku, true );
            $item->add_meta_data( __( 'Computed SKU', 'wc-virtual-variation-attributes' ), $sku, true );
        }

        // Calculate and save the computed price.
        $variation_id = isset( $values['variation_id'] ) ? $values['variation_id'] : 0;
        if ( $variation_id ) {
            // Use config resolver for inheritance.
            $formula = wc_vva()->config->get_formula( $variation_id );
            if ( $formula && 'base' !== $formula ) {
                $item->add_meta_data( '_wc_vva_price_formula', $formula, true );
            }
        }
    }
}
