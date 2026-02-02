<?php
/**
 * Frontend functionality for Virtual Variation Attributes.
 *
 * @package WC_Virtual_Variation_Attributes
 */

defined( 'ABSPATH' ) || exit;

/**
 * WC_VVA_Frontend class.
 */
class WC_VVA_Frontend {

    /**
     * Constructor.
     */
    public function __construct() {
        add_action( 'woocommerce_before_add_to_cart_button', array( $this, 'render_virtual_attributes' ) );
        add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_scripts' ) );
    }

    /**
     * Enqueue frontend scripts.
     */
    public function enqueue_scripts() {
        if ( ! is_product() ) {
            return;
        }

        global $post;

        if ( ! $post ) {
            return;
        }

        $product = wc_get_product( $post->ID );

        if ( ! $product || ! $product->is_type( 'variable' ) ) {
            return;
        }

        $virtual_attributes = get_post_meta( $product->get_id(), '_virtual_attributes_config', true );

        if ( empty( $virtual_attributes ) ) {
            return;
        }

        wp_enqueue_script(
            'wc-vva-frontend',
            WC_VVA_PLUGIN_URL . 'assets/js/frontend.js',
            array( 'jquery', 'wc-add-to-cart-variation' ),
            WC_VVA_VERSION,
            true
        );

        wp_enqueue_style(
            'wc-vva-frontend',
            WC_VVA_PLUGIN_URL . 'assets/css/frontend.css',
            array(),
            WC_VVA_VERSION
        );

        // Prepare variation data for JS.
        $variation_data = $this->get_variation_data( $product );

        wp_localize_script(
            'wc-vva-frontend',
            'wc_vva_params',
            array(
                'virtual_attributes' => $virtual_attributes,
                'variation_data'     => $variation_data,
                'currency_symbol'    => get_woocommerce_currency_symbol(),
                'price_format'       => get_woocommerce_price_format(),
                'decimals'           => wc_get_price_decimals(),
                'decimal_separator'  => wc_get_price_decimal_separator(),
                'thousand_separator' => wc_get_price_thousand_separator(),
                'i18n'               => array(
                    'select_option'  => __( 'Choose an option', 'wc-virtual-variation-attributes' ),
                    'required_field' => __( 'Please select all virtual attributes before adding to cart.', 'wc-virtual-variation-attributes' ),
                ),
            )
        );
    }

    /**
     * Get variation data for all variations.
     *
     * @param WC_Product_Variable $product Product object.
     * @return array Variation data.
     */
    private function get_variation_data( $product ) {
        $data       = array();
        $variations = $product->get_available_variations();

        foreach ( $variations as $variation ) {
            $variation_id = $variation['variation_id'];

            $values       = get_post_meta( $variation_id, '_virtual_attributes_values', true );
            $formula      = get_post_meta( $variation_id, '_virtual_attributes_price_formula', true );
            $sku_template = get_post_meta( $variation_id, '_virtual_attributes_sku_template', true );
            $base_price   = $variation['display_price'];
            $base_sku     = get_post_meta( $variation_id, '_sku', true );

            // Parse comma-separated values into arrays.
            $parsed_values = array();
            if ( is_array( $values ) ) {
                foreach ( $values as $attr_name => $attr_values ) {
                    $parsed = array_map( 'trim', explode( ',', $attr_values ) );
                    $parsed = array_filter( $parsed, 'strlen' );
                    $parsed_values[ $attr_name ] = array_values( $parsed );
                }
            }

            $data[ $variation_id ] = array(
                'values'       => $parsed_values,
                'formula'      => $formula ? $formula : 'base',
                'sku_template' => $sku_template,
                'base_price'   => (float) $base_price,
                'base_sku'     => $base_sku,
            );
        }

        return $data;
    }

    /**
     * Render virtual attribute dropdowns on the product page.
     */
    public function render_virtual_attributes() {
        global $product;

        if ( ! $product || ! $product->is_type( 'variable' ) ) {
            return;
        }

        $virtual_attributes = get_post_meta( $product->get_id(), '_virtual_attributes_config', true );

        if ( empty( $virtual_attributes ) || ! is_array( $virtual_attributes ) ) {
            return;
        }

        ?>
        <div class="wc-vva-virtual-attributes" style="display: none;">
            <table class="variations wc-vva-variations-table">
                <tbody>
                    <?php foreach ( $virtual_attributes as $attr ) : ?>
                        <tr class="wc-vva-attribute-row" data-attribute="<?php echo esc_attr( $attr['name'] ); ?>">
                            <th class="label">
                                <label for="wc-vva-<?php echo esc_attr( $attr['name'] ); ?>">
                                    <?php echo esc_html( $attr['label'] ); ?>
                                </label>
                            </th>
                            <td class="value">
                                <select
                                    id="wc-vva-<?php echo esc_attr( $attr['name'] ); ?>"
                                    name="wc_vva[<?php echo esc_attr( $attr['name'] ); ?>]"
                                    class="wc-vva-select"
                                    data-attribute-name="<?php echo esc_attr( $attr['name'] ); ?>"
                                    required
                                >
                                    <option value=""><?php esc_html_e( 'Choose an option', 'wc-virtual-variation-attributes' ); ?></option>
                                </select>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php
    }
}
