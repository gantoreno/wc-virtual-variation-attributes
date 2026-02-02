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
                $value = $attr_data['value'];
                if ( is_numeric( $value ) ) {
                    $variables[ $attr_name ] = (float) $value;
                } else {
                    // For non-numeric values, we can't use them in formula.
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
}
