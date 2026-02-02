<?php
/**
 * Configuration resolver for Virtual Variation Attributes.
 *
 * Provides inheritance logic for virtual attribute settings,
 * allowing product-level defaults with per-variation overrides.
 *
 * @package WC_Virtual_Variation_Attributes
 */

defined( 'ABSPATH' ) || exit;

/**
 * WC_VVA_Config class.
 */
class WC_VVA_Config {

	/**
	 * Get virtual attribute values for a variation.
	 *
	 * Returns variation override if set, otherwise returns product defaults.
	 *
	 * @param int $variation_id Variation ID.
	 * @return array Parsed values array keyed by attribute name.
	 */
	public function get_values( $variation_id ) {
		$product_id = wp_get_post_parent_id( $variation_id );

		// Check for variation override first.
		$variation_values = get_post_meta( $variation_id, '_virtual_attributes_values', true );

		if ( ! empty( $variation_values ) && is_array( $variation_values ) ) {
			// Check if any values are actually set.
			$has_values = false;
			foreach ( $variation_values as $attr_values ) {
				if ( ! empty( trim( $attr_values ) ) ) {
					$has_values = true;
					break;
				}
			}

			if ( $has_values ) {
				return $this->parse_values( $variation_values );
			}
		}

		// Fall back to product defaults.
		$default_values = get_post_meta( $product_id, '_virtual_attributes_default_values', true );

		if ( ! empty( $default_values ) && is_array( $default_values ) ) {
			return $this->parse_values( $default_values );
		}

		return array();
	}

	/**
	 * Get raw values (unparsed) for a variation.
	 *
	 * Returns variation override if set, otherwise returns product defaults.
	 *
	 * @param int $variation_id Variation ID.
	 * @return array Raw values array keyed by attribute name (comma-separated strings).
	 */
	public function get_raw_values( $variation_id ) {
		$product_id = wp_get_post_parent_id( $variation_id );

		// Check for variation override first.
		$variation_values = get_post_meta( $variation_id, '_virtual_attributes_values', true );

		if ( ! empty( $variation_values ) && is_array( $variation_values ) ) {
			$has_values = false;
			foreach ( $variation_values as $attr_values ) {
				if ( ! empty( trim( $attr_values ) ) ) {
					$has_values = true;
					break;
				}
			}

			if ( $has_values ) {
				return $variation_values;
			}
		}

		// Fall back to product defaults.
		$default_values = get_post_meta( $product_id, '_virtual_attributes_default_values', true );

		if ( ! empty( $default_values ) && is_array( $default_values ) ) {
			return $default_values;
		}

		return array();
	}

	/**
	 * Get price formula for a variation.
	 *
	 * Returns variation override if set, otherwise returns product default.
	 * Falls back to 'base' if nothing is configured.
	 *
	 * @param int $variation_id Variation ID.
	 * @return string Formula string.
	 */
	public function get_formula( $variation_id ) {
		$product_id = wp_get_post_parent_id( $variation_id );

		// Check for variation override first.
		$variation_formula = get_post_meta( $variation_id, '_virtual_attributes_price_formula', true );

		if ( ! empty( $variation_formula ) ) {
			return $variation_formula;
		}

		// Fall back to product default.
		$default_formula = get_post_meta( $product_id, '_virtual_attributes_default_formula', true );

		if ( ! empty( $default_formula ) ) {
			return $default_formula;
		}

		return 'base';
	}

	/**
	 * Get SKU template for a variation.
	 *
	 * Returns variation override if set, otherwise returns product default.
	 *
	 * @param int $variation_id Variation ID.
	 * @return string SKU template string, or empty string if not set.
	 */
	public function get_sku_template( $variation_id ) {
		$product_id = wp_get_post_parent_id( $variation_id );

		// Check for variation override first.
		$variation_template = get_post_meta( $variation_id, '_virtual_attributes_sku_template', true );

		if ( ! empty( $variation_template ) ) {
			return $variation_template;
		}

		// Fall back to product default.
		$default_template = get_post_meta( $product_id, '_virtual_attributes_default_sku_template', true );

		if ( ! empty( $default_template ) ) {
			return $default_template;
		}

		return '';
	}

	/**
	 * Check if a variation has any overrides set.
	 *
	 * @param int $variation_id Variation ID.
	 * @return bool True if variation has overrides.
	 */
	public function has_overrides( $variation_id ) {
		// Check values override.
		$variation_values = get_post_meta( $variation_id, '_virtual_attributes_values', true );
		if ( ! empty( $variation_values ) && is_array( $variation_values ) ) {
			foreach ( $variation_values as $attr_values ) {
				if ( ! empty( trim( $attr_values ) ) ) {
					return true;
				}
			}
		}

		// Check formula override.
		$variation_formula = get_post_meta( $variation_id, '_virtual_attributes_price_formula', true );
		if ( ! empty( $variation_formula ) ) {
			return true;
		}

		// Check SKU template override.
		$variation_template = get_post_meta( $variation_id, '_virtual_attributes_sku_template', true );
		if ( ! empty( $variation_template ) ) {
			return true;
		}

		return false;
	}

	/**
	 * Parse comma-separated values into arrays.
	 *
	 * @param array $values Raw values array.
	 * @return array Parsed values with arrays of trimmed values.
	 */
	private function parse_values( $values ) {
		$parsed = array();

		foreach ( $values as $attr_name => $attr_values ) {
			$parsed_vals = array_map( 'trim', explode( ',', $attr_values ) );
			$parsed_vals = array_filter( $parsed_vals, 'strlen' );
			$parsed[ $attr_name ] = array_values( $parsed_vals );
		}

		return $parsed;
	}

	/**
	 * Get the virtual attributes config for a product.
	 *
	 * @param int $product_id Product ID.
	 * @return array Attributes config array.
	 */
	public function get_attributes_config( $product_id ) {
		$config = get_post_meta( $product_id, '_virtual_attributes_config', true );

		if ( ! is_array( $config ) ) {
			return array();
		}

		// Ensure backwards compatibility - default type to 'number'.
		foreach ( $config as $index => $attr ) {
			if ( ! isset( $attr['type'] ) ) {
				$config[ $index ]['type'] = 'number';
			}
		}

		return $config;
	}

	/**
	 * Parse enum value:label pairs.
	 *
	 * @param string $value_string The value string (may be "value:label" or just "value").
	 * @return array Array with 'value' and 'label' keys.
	 */
	public function parse_enum_value( $value_string ) {
		if ( strpos( $value_string, ':' ) !== false ) {
			$parts = explode( ':', $value_string, 2 );
			return array(
				'value' => trim( $parts[0] ),
				'label' => trim( $parts[1] ),
			);
		}

		return array(
			'value' => $value_string,
			'label' => $value_string,
		);
	}

	/**
	 * Get parsed values for frontend dropdowns.
	 * For enum types, returns value:label pairs.
	 *
	 * @param int $variation_id Variation ID.
	 * @return array Parsed values with value/label pairs for enums.
	 */
	public function get_parsed_values_for_frontend( $variation_id ) {
		$product_id = wp_get_post_parent_id( $variation_id );
		$config = $this->get_attributes_config( $product_id );
		$raw_values = $this->get_values( $variation_id );

		$parsed = array();
		$type_map = array();

		// Build type map.
		foreach ( $config as $attr ) {
			$type_map[ $attr['name'] ] = isset( $attr['type'] ) ? $attr['type'] : 'number';
		}

		foreach ( $raw_values as $attr_name => $values ) {
			$type = isset( $type_map[ $attr_name ] ) ? $type_map[ $attr_name ] : 'number';

			if ( 'enum' === $type ) {
				// Parse value:label pairs.
				$parsed[ $attr_name ] = array();
				foreach ( $values as $val ) {
					$parsed[ $attr_name ][] = $this->parse_enum_value( $val );
				}
			} else {
				// For number type, keep simple array format.
				$parsed[ $attr_name ] = $values;
			}
		}

		return $parsed;
	}
}
