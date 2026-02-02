<?php
/**
 * Price calculation functionality for Virtual Variation Attributes.
 *
 * @package WC_Virtual_Variation_Attributes
 */

defined( 'ABSPATH' ) || exit;

/**
 * WC_VVA_Price class.
 */
class WC_VVA_Price {

    /**
     * Constructor.
     */
    public function __construct() {
        add_action( 'woocommerce_before_calculate_totals', array( $this, 'calculate_cart_item_prices' ), 20 );

        // Filter price display for products with virtual attributes.
        add_filter( 'woocommerce_get_price_html', array( $this, 'filter_price_html' ), 10, 2 );
        add_filter( 'woocommerce_variable_price_html', array( $this, 'filter_variable_price_html' ), 10, 2 );

        // Invalidate price range cache when product/variation is saved.
        add_action( 'woocommerce_process_product_meta', array( $this, 'invalidate_price_cache' ) );
        add_action( 'woocommerce_save_product_variation', array( $this, 'invalidate_price_cache_for_variation' ), 10, 2 );
    }

    /**
     * Calculate prices for cart items with virtual attributes.
     *
     * @param WC_Cart $cart Cart object.
     */
    public function calculate_cart_item_prices( $cart ) {
        if ( is_admin() && ! defined( 'DOING_AJAX' ) ) {
            return;
        }

        if ( did_action( 'woocommerce_before_calculate_totals' ) >= 2 ) {
            return;
        }

        foreach ( $cart->get_cart() as $cart_item_key => $cart_item ) {
            if ( ! isset( $cart_item['wc_vva'] ) || empty( $cart_item['wc_vva'] ) ) {
                continue;
            }

            $variation_id = isset( $cart_item['variation_id'] ) ? $cart_item['variation_id'] : 0;

            if ( ! $variation_id ) {
                continue;
            }

            // Use config resolver for inheritance.
            $formula = wc_vva()->config->get_formula( $variation_id );

            if ( empty( $formula ) || 'base' === $formula ) {
                continue;
            }

            // Get base price from variation.
            $base_price = (float) $cart_item['data']->get_regular_price();

            // Build variables array.
            $variables = array(
                'base' => $base_price,
            );

            foreach ( $cart_item['wc_vva'] as $attr_name => $attr_data ) {
                // Try to convert value to number for calculation.
                // Note: Enum-type attributes will have non-numeric values (e.g., "glossy", "matte")
                // which are intentionally treated as 0 in formulas. Users are warned in the admin
                // if they attempt to use enum attributes in price formulas.
                $value = $attr_data['value'];
                if ( is_numeric( $value ) ) {
                    $variables[ $attr_name ] = (float) $value;
                } else {
                    // For non-numeric values (including enum types), use 0 in formulas.
                    $variables[ $attr_name ] = 0;
                }
            }

            // Calculate price using formula.
            $calculated_price = $this->evaluate_formula( $formula, $variables );

            if ( false !== $calculated_price && $calculated_price >= 0 ) {
                $cart_item['data']->set_price( $calculated_price );
            }
        }
    }

    /**
     * Evaluate a mathematical formula with variables.
     *
     * @param string $formula   The formula string.
     * @param array  $variables Array of variable names and values.
     * @return float|false Calculated result or false on error.
     */
    public function evaluate_formula( $formula, $variables ) {
        // Replace variable names with their values.
        $expression = $formula;

        // Sort by length descending to avoid partial replacements.
        uksort( $variables, function( $a, $b ) {
            return strlen( $b ) - strlen( $a );
        });

        foreach ( $variables as $name => $value ) {
            $expression = preg_replace(
                '/\b' . preg_quote( $name, '/' ) . '\b/',
                (string) $value,
                $expression
            );
        }

        // Validate that expression only contains allowed characters.
        // Allowed: numbers, operators, parentheses, decimal points, spaces.
        if ( ! preg_match( '/^[\d\+\-\*\/\(\)\.\s]+$/', $expression ) ) {
            return false;
        }

        // Remove any whitespace.
        $expression = preg_replace( '/\s+/', '', $expression );

        // Parse and evaluate the expression.
        try {
            $result = $this->parse_expression( $expression );
            return $result;
        } catch ( Exception $e ) {
            return false;
        }
    }

    /**
     * Parse and evaluate a mathematical expression.
     * Implements a simple recursive descent parser.
     *
     * @param string $expression The expression to parse.
     * @return float The result.
     */
    private function parse_expression( $expression ) {
        $this->pos        = 0;
        $this->expression = $expression;
        $this->length     = strlen( $expression );

        $result = $this->parse_addition();

        if ( $this->pos < $this->length ) {
            throw new Exception( 'Unexpected character at position ' . $this->pos );
        }

        return $result;
    }

    /**
     * Current position in expression.
     *
     * @var int
     */
    private $pos = 0;

    /**
     * Expression being parsed.
     *
     * @var string
     */
    private $expression = '';

    /**
     * Expression length.
     *
     * @var int
     */
    private $length = 0;

    /**
     * Parse addition and subtraction.
     *
     * @return float
     */
    private function parse_addition() {
        $left = $this->parse_multiplication();

        while ( $this->pos < $this->length ) {
            $char = $this->expression[ $this->pos ];

            if ( '+' === $char ) {
                $this->pos++;
                $left += $this->parse_multiplication();
            } elseif ( '-' === $char ) {
                $this->pos++;
                $left -= $this->parse_multiplication();
            } else {
                break;
            }
        }

        return $left;
    }

    /**
     * Parse multiplication and division.
     *
     * @return float
     */
    private function parse_multiplication() {
        $left = $this->parse_unary();

        while ( $this->pos < $this->length ) {
            $char = $this->expression[ $this->pos ];

            if ( '*' === $char ) {
                $this->pos++;
                $left *= $this->parse_unary();
            } elseif ( '/' === $char ) {
                $this->pos++;
                $divisor = $this->parse_unary();
                if ( 0 == $divisor ) {
                    throw new Exception( 'Division by zero' );
                }
                $left /= $divisor;
            } else {
                break;
            }
        }

        return $left;
    }

    /**
     * Parse unary operators (negation).
     *
     * @return float
     */
    private function parse_unary() {
        if ( $this->pos < $this->length && '-' === $this->expression[ $this->pos ] ) {
            $this->pos++;
            return -$this->parse_primary();
        }

        if ( $this->pos < $this->length && '+' === $this->expression[ $this->pos ] ) {
            $this->pos++;
        }

        return $this->parse_primary();
    }

    /**
     * Parse primary expressions (numbers and parentheses).
     *
     * @return float
     */
    private function parse_primary() {
        // Handle parentheses.
        if ( $this->pos < $this->length && '(' === $this->expression[ $this->pos ] ) {
            $this->pos++;
            $result = $this->parse_addition();

            if ( $this->pos >= $this->length || ')' !== $this->expression[ $this->pos ] ) {
                throw new Exception( 'Missing closing parenthesis' );
            }

            $this->pos++;
            return $result;
        }

        // Parse number.
        return $this->parse_number();
    }

    /**
     * Parse a number.
     *
     * @return float
     */
    private function parse_number() {
        $start = $this->pos;

        while ( $this->pos < $this->length && ( ctype_digit( $this->expression[ $this->pos ] ) || '.' === $this->expression[ $this->pos ] ) ) {
            $this->pos++;
        }

        if ( $start === $this->pos ) {
            throw new Exception( 'Expected number at position ' . $this->pos );
        }

        $number = substr( $this->expression, $start, $this->pos - $start );
        return (float) $number;
    }

    /**
     * Filter the price HTML for variable products with virtual attributes.
     *
     * @param string     $price_html The price HTML.
     * @param WC_Product $product    The product.
     * @return string Modified price HTML.
     */
    public function filter_price_html( $price_html, $product ) {
        if ( ! $product->is_type( 'variable' ) ) {
            return $price_html;
        }

        $range = $this->get_price_range( $product->get_id() );

        if ( false === $range ) {
            return $price_html;
        }

        return $this->format_price_range( $range['min'], $range['max'] );
    }

    /**
     * Filter the variable product price HTML.
     *
     * @param string              $price_html The price HTML.
     * @param WC_Product_Variable $product    The product.
     * @return string Modified price HTML.
     */
    public function filter_variable_price_html( $price_html, $product ) {
        $range = $this->get_price_range( $product->get_id() );

        if ( false === $range ) {
            return $price_html;
        }

        return $this->format_price_range( $range['min'], $range['max'] );
    }

    /**
     * Get the price range for a variable product considering virtual attributes.
     *
     * @param int $product_id Product ID.
     * @return array|false Array with 'min' and 'max' keys, or false if no virtual attributes.
     */
    public function get_price_range( $product_id ) {
        // Check cache first.
        $cached = get_post_meta( $product_id, '_vva_price_range_cache', true );

        if ( ! empty( $cached ) && is_array( $cached ) ) {
            return $cached;
        }

        $product = wc_get_product( $product_id );

        if ( ! $product || ! $product->is_type( 'variable' ) ) {
            return false;
        }

        $virtual_attributes = wc_vva()->config->get_attributes_config( $product_id );

        if ( empty( $virtual_attributes ) ) {
            return false;
        }

        $variations = $product->get_available_variations();
        $config     = wc_vva()->config;

        $global_min = null;
        $global_max = null;

        foreach ( $variations as $variation ) {
            $variation_id = $variation['variation_id'];
            $formula      = $config->get_formula( $variation_id );
            $base_price   = (float) $variation['display_price'];

            // If no formula or just "base", use the base price.
            if ( empty( $formula ) || 'base' === $formula ) {
                if ( null === $global_min || $base_price < $global_min ) {
                    $global_min = $base_price;
                }
                if ( null === $global_max || $base_price > $global_max ) {
                    $global_max = $base_price;
                }
                continue;
            }

            // Get numeric attribute bounds for this variation.
            $bounds = $this->get_numeric_attribute_bounds( $variation_id );

            if ( empty( $bounds ) ) {
                // No numeric attributes, just use base price.
                if ( null === $global_min || $base_price < $global_min ) {
                    $global_min = $base_price;
                }
                if ( null === $global_max || $base_price > $global_max ) {
                    $global_max = $base_price;
                }
                continue;
            }

            // Calculate min price using minimum values.
            $min_variables = array( 'base' => $base_price );
            $max_variables = array( 'base' => $base_price );

            foreach ( $bounds as $attr_name => $attr_bounds ) {
                $min_variables[ $attr_name ] = $attr_bounds['min'];
                $max_variables[ $attr_name ] = $attr_bounds['max'];
            }

            $min_price = $this->evaluate_formula( $formula, $min_variables );
            $max_price = $this->evaluate_formula( $formula, $max_variables );

            // Handle formula evaluation failures.
            if ( false === $min_price ) {
                $min_price = $base_price;
            }
            if ( false === $max_price ) {
                $max_price = $base_price;
            }

            // Ensure min <= max (in case formula has inverse relationship).
            $actual_min = min( $min_price, $max_price );
            $actual_max = max( $min_price, $max_price );

            if ( null === $global_min || $actual_min < $global_min ) {
                $global_min = $actual_min;
            }
            if ( null === $global_max || $actual_max > $global_max ) {
                $global_max = $actual_max;
            }
        }

        if ( null === $global_min || null === $global_max ) {
            return false;
        }

        $range = array(
            'min' => $global_min,
            'max' => $global_max,
        );

        // Cache the result.
        update_post_meta( $product_id, '_vva_price_range_cache', $range );

        return $range;
    }

    /**
     * Get the min/max bounds for numeric attributes of a variation.
     *
     * @param int $variation_id Variation ID.
     * @return array Array keyed by attribute name with 'min' and 'max' values.
     */
    public function get_numeric_attribute_bounds( $variation_id ) {
        $product_id = wp_get_post_parent_id( $variation_id );
        $config     = wc_vva()->config;
        $attrs      = $config->get_attributes_config( $product_id );
        $values     = $config->get_values( $variation_id );

        $bounds = array();

        foreach ( $attrs as $attr ) {
            $attr_name = $attr['name'];
            $attr_type = isset( $attr['type'] ) ? $attr['type'] : 'number';

            // Only process numeric attributes.
            if ( 'number' !== $attr_type ) {
                continue;
            }

            if ( ! isset( $values[ $attr_name ] ) || empty( $values[ $attr_name ] ) ) {
                continue;
            }

            $attr_values = $values[ $attr_name ];
            $numeric_values = array();

            foreach ( $attr_values as $val ) {
                if ( is_numeric( $val ) ) {
                    $numeric_values[] = (float) $val;
                }
            }

            if ( empty( $numeric_values ) ) {
                continue;
            }

            $bounds[ $attr_name ] = array(
                'min' => min( $numeric_values ),
                'max' => max( $numeric_values ),
            );
        }

        return $bounds;
    }

    /**
     * Format a price range for display.
     *
     * @param float $min Minimum price.
     * @param float $max Maximum price.
     * @return string Formatted price range HTML.
     */
    private function format_price_range( $min, $max ) {
        if ( $min === $max ) {
            $price_html = wc_price( $min );
        } else {
            $price_html = wc_format_price_range( $min, $max );
        }

        // Wrap in a container that JavaScript can target for dynamic updates.
        return '<span class="wc-vva-computed-price">' . $price_html . '</span>';
    }

    /**
     * Invalidate the price range cache for a product.
     *
     * @param int $product_id Product ID.
     */
    public function invalidate_price_cache( $product_id ) {
        delete_post_meta( $product_id, '_vva_price_range_cache' );
    }

    /**
     * Invalidate the price range cache when a variation is saved.
     *
     * @param int $variation_id Variation ID.
     * @param int $loop         Loop index.
     */
    public function invalidate_price_cache_for_variation( $variation_id, $loop ) {
        $product_id = wp_get_post_parent_id( $variation_id );
        if ( $product_id ) {
            delete_post_meta( $product_id, '_vva_price_range_cache' );
        }
    }
}
