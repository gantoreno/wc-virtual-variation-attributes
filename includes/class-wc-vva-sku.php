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

        // AJAX handlers for frontend SKU computation.
        add_action( 'wp_ajax_wc_vva_compute_sku', array( $this, 'ajax_compute_sku' ) );
        add_action( 'wp_ajax_nopriv_wc_vva_compute_sku', array( $this, 'ajax_compute_sku' ) );
    }

    /**
     * AJAX handler for computing SKU.
     */
    public function ajax_compute_sku() {
        $variation_id = isset( $_POST['variation_id'] ) ? absint( $_POST['variation_id'] ) : 0;
        $vva_data     = isset( $_POST['vva_data'] ) && is_array( $_POST['vva_data'] )
            ? array_map( 'sanitize_text_field', $_POST['vva_data'] )
            : array();

        if ( ! $variation_id ) {
            wp_send_json_error( array( 'message' => 'Invalid variation' ) );
        }

        $sku = $this->generate_sku_from_data( $variation_id, $vva_data );

        wp_send_json_success( array( 'sku' => $sku ? $sku : '' ) );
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

        // Build VVA data array from cart item.
        $vva_data = array();
        if ( isset( $cart_item['wc_vva'] ) && is_array( $cart_item['wc_vva'] ) ) {
            foreach ( $cart_item['wc_vva'] as $attr_name => $attr_data ) {
                $vva_data[ $attr_name ] = $attr_data['value'];
            }
        }

        return $this->generate_sku_from_data( $variation_id, $vva_data );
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

        // Build replacement array (without braces - parser handles that).
        $replacements = array(
            'sku' => $base_sku,
        );

        // Add virtual attribute values.
        if ( is_array( $vva_data ) ) {
            foreach ( $vva_data as $attr_name => $attr_data ) {
                $value = is_array( $attr_data ) && isset( $attr_data['value'] ) ? $attr_data['value'] : $attr_data;
                $replacements[ $attr_name ] = $value;
            }
        }

        // Parse template with filter support.
        return $this->parse_template( $sku_template, $replacements );
    }

    /**
     * Parse a SKU template with variable replacement and filter support.
     *
     * Supports syntax like:
     * - {sku} - Simple variable replacement
     * - {width|pad:3:0} - Variable with filter
     * - {sku|left:4|upper} - Variable with chained filters
     *
     * @param string $template     The SKU template.
     * @param array  $replacements Variable name => value pairs.
     * @return string Parsed template.
     */
    public function parse_template( $template, $replacements ) {
        // Match {variable} or {variable|filter:args|filter2:args}
        $pattern = '/\{([a-z_][a-z0-9_]*)(\|[^}]+)?\}/i';

        $self = $this;

        return preg_replace_callback(
            $pattern,
            function ( $matches ) use ( $replacements, $self ) {
                $var_name = strtolower( $matches[1] );
                $filters  = isset( $matches[2] ) ? substr( $matches[2], 1 ) : '';
                $value    = isset( $replacements[ $var_name ] ) ? $replacements[ $var_name ] : '';

                if ( $filters ) {
                    $value = $self->apply_filters( $value, $filters );
                }

                return $value;
            },
            $template
        );
    }

    /**
     * Apply a chain of filters to a value.
     *
     * @param string $value         The value to filter.
     * @param string $filter_string Pipe-separated filter chain (e.g., "pad:3:0|upper").
     * @return string Filtered value.
     */
    public function apply_filters( $value, $filter_string ) {
        $filters = explode( '|', $filter_string );

        foreach ( $filters as $filter ) {
            $parts = explode( ':', $filter );
            $name  = array_shift( $parts );
            $args  = $parts;

            $value = $this->apply_single_filter( $value, $name, $args );
        }

        return $value;
    }

    /**
     * Apply a single filter to a value.
     *
     * Supported filters:
     * - substr:start:length - Substring
     * - upper - Uppercase
     * - lower - Lowercase
     * - pad:length:char:dir - Pad string (dir: left|right, default: left)
     * - trim - Trim whitespace
     * - left:length - First N characters
     * - right:length - Last N characters
     *
     * @param string $value  The value to filter.
     * @param string $filter Filter name.
     * @param array  $args   Filter arguments.
     * @return string Filtered value.
     */
    private function apply_single_filter( $value, $filter, $args ) {
        $filter = strtolower( trim( $filter ) );

        switch ( $filter ) {
            case 'substr':
                $start  = isset( $args[0] ) ? (int) $args[0] : 0;
                $length = isset( $args[1] ) ? (int) $args[1] : null;
                return null !== $length ? substr( $value, $start, $length ) : substr( $value, $start );

            case 'upper':
            case 'strtoupper':
                return strtoupper( $value );

            case 'lower':
            case 'strtolower':
                return strtolower( $value );

            case 'pad':
            case 'str_pad':
                $length   = isset( $args[0] ) ? (int) $args[0] : 0;
                $char     = isset( $args[1] ) ? $args[1] : '0';
                $dir      = isset( $args[2] ) ? strtolower( $args[2] ) : 'left';
                $pad_type = 'right' === $dir ? STR_PAD_RIGHT : STR_PAD_LEFT;
                return str_pad( $value, $length, $char, $pad_type );

            case 'trim':
                return trim( $value );

            case 'left':
                $length = isset( $args[0] ) ? (int) $args[0] : 0;
                return substr( $value, 0, $length );

            case 'right':
                $length = isset( $args[0] ) ? (int) $args[0] : 0;
                return $length > 0 ? substr( $value, -$length ) : '';

            default:
                // Unknown filter, return value unchanged.
                return $value;
        }
    }
}
