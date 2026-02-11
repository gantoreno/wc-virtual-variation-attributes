<?php
/**
 * CSV import integration for Virtual Variation Attributes.
 *
 * @package WC_Virtual_Variation_Attributes
 */

defined( 'ABSPATH' ) || exit;

/**
 * WC_VVA_Import class.
 */
class WC_VVA_Import {

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_filter( 'woocommerce_csv_product_import_mapping_options', array( $this, 'register_mapping_options' ) );
		add_filter( 'woocommerce_csv_product_import_mapping_default_columns', array( $this, 'register_default_column_mapping' ) );
		add_filter( 'woocommerce_product_import_pre_insert_product_object', array( $this, 'apply_imported_data_to_product_object' ), 10, 2 );
		add_action( 'woocommerce_product_import_inserted_product_object', array( $this, 'invalidate_price_range_cache_after_import' ), 10, 2 );
	}

	/**
	 * Register custom CSV mapping options.
	 *
	 * @param array $options Existing mapping options.
	 * @return array
	 */
	public function register_mapping_options( $options ) {
		$options['vva_attributes_json']     = __( 'VVA Attributes JSON', 'wc-virtual-variation-attributes' );
		$options['vva_default_values_json'] = __( 'VVA Default Values JSON', 'wc-virtual-variation-attributes' );
		$options['vva_default_formula']     = __( 'VVA Default Formula', 'wc-virtual-variation-attributes' );
		$options['vva_default_sku_template'] = __( 'VVA Default SKU Template', 'wc-virtual-variation-attributes' );
		$options['vva_values_json']         = __( 'VVA Values JSON', 'wc-virtual-variation-attributes' );
		$options['vva_price_formula']       = __( 'VVA Price Formula', 'wc-virtual-variation-attributes' );
		$options['vva_sku_template']        = __( 'VVA SKU Template', 'wc-virtual-variation-attributes' );

		return $options;
	}

	/**
	 * Register default mapping for custom CSV columns.
	 *
	 * @param array $columns Existing default mappings.
	 * @return array
	 */
	public function register_default_column_mapping( $columns ) {
		$columns['vva_attributes_json']      = 'vva_attributes_json';
		$columns['vva_default_values_json']  = 'vva_default_values_json';
		$columns['vva_default_formula']      = 'vva_default_formula';
		$columns['vva_default_sku_template'] = 'vva_default_sku_template';
		$columns['vva_values_json']          = 'vva_values_json';
		$columns['vva_price_formula']        = 'vva_price_formula';
		$columns['vva_sku_template']         = 'vva_sku_template';

		return $columns;
	}

	/**
	 * Apply imported VVA data to product object before insert.
	 *
	 * Parent product columns:
	 * - vva_attributes_json
	 * - vva_default_values_json
	 * - vva_default_formula
	 * - vva_default_sku_template
	 *
	 * Variation columns:
	 * - vva_values_json
	 * - vva_price_formula
	 * - vva_sku_template
	 *
	 * @param WC_Product $product Product object.
	 * @param array      $data    Parsed import row data.
	 * @return WC_Product
	 */
	public function apply_imported_data_to_product_object( $product, $data ) {
		if ( ! $product || ! is_array( $data ) ) {
			return $product;
		}

		$is_variation = $product->is_type( 'variation' );

		// Parent-product settings.
		if ( ! $is_variation ) {
			$this->apply_parent_row_data( $product, $data );
		}

		// Variation settings.
		if ( $is_variation ) {
			$this->apply_variation_row_data( $product, $data );
		}

		return $product;
	}

	/**
	 * Invalidate price range cache for imported products.
	 *
	 * @param WC_Product $product Imported product.
	 * @param array      $data    Parsed import row data.
	 */
	public function invalidate_price_range_cache_after_import( $product, $data ) {
		if ( ! $product ) {
			return;
		}

		$product_id = $product->get_id();
		if ( $product_id ) {
			delete_post_meta( $product_id, '_vva_price_range_cache' );
		}

		if ( $product->is_type( 'variation' ) ) {
			$parent_id = $product->get_parent_id();
			if ( $parent_id ) {
				delete_post_meta( $parent_id, '_vva_price_range_cache' );
			}
		}
	}

	/**
	 * Apply parent row CSV data.
	 *
	 * @param WC_Product $product Product object.
	 * @param array      $data    Parsed import row.
	 */
	private function apply_parent_row_data( $product, $data ) {
		if ( array_key_exists( 'vva_attributes_json', $data ) ) {
			$attributes = $this->decode_json_array( $data['vva_attributes_json'] );
			if ( is_array( $attributes ) ) {
				$attributes = $this->sanitize_attributes_config( $attributes );
				if ( ! empty( $attributes ) ) {
					$product->update_meta_data( '_virtual_attributes_config', $attributes );
				} else {
					$product->delete_meta_data( '_virtual_attributes_config' );
				}
			}
		}

		if ( array_key_exists( 'vva_default_values_json', $data ) ) {
			$default_values = $this->decode_json_array( $data['vva_default_values_json'] );
			if ( is_array( $default_values ) ) {
				$default_values = $this->sanitize_values_map( $default_values );
				if ( ! empty( array_filter( $default_values ) ) ) {
					$product->update_meta_data( '_virtual_attributes_default_values', $default_values );
				} else {
					$product->delete_meta_data( '_virtual_attributes_default_values' );
				}
			}
		}

		if ( array_key_exists( 'vva_default_formula', $data ) ) {
			$formula = sanitize_text_field( $data['vva_default_formula'] );
			if ( '' !== $formula ) {
				$product->update_meta_data( '_virtual_attributes_default_formula', $formula );
			} else {
				$product->delete_meta_data( '_virtual_attributes_default_formula' );
			}
		}

		if ( array_key_exists( 'vva_default_sku_template', $data ) ) {
			$sku_template = sanitize_text_field( $data['vva_default_sku_template'] );
			if ( '' !== $sku_template ) {
				$product->update_meta_data( '_virtual_attributes_default_sku_template', $sku_template );
			} else {
				$product->delete_meta_data( '_virtual_attributes_default_sku_template' );
			}
		}
	}

	/**
	 * Apply variation row CSV data.
	 *
	 * @param WC_Product $product Product object.
	 * @param array      $data    Parsed import row.
	 */
	private function apply_variation_row_data( $product, $data ) {
		if ( array_key_exists( 'vva_values_json', $data ) ) {
			$values = $this->decode_json_array( $data['vva_values_json'] );
			if ( is_array( $values ) ) {
				$values = $this->sanitize_values_map( $values );
				if ( ! empty( array_filter( $values ) ) ) {
					$product->update_meta_data( '_virtual_attributes_values', $values );
				} else {
					$product->delete_meta_data( '_virtual_attributes_values' );
				}
			}
		}

		if ( array_key_exists( 'vva_price_formula', $data ) ) {
			$formula = sanitize_text_field( $data['vva_price_formula'] );
			if ( '' !== $formula ) {
				$product->update_meta_data( '_virtual_attributes_price_formula', $formula );
			} else {
				$product->delete_meta_data( '_virtual_attributes_price_formula' );
			}
		}

		if ( array_key_exists( 'vva_sku_template', $data ) ) {
			$sku_template = sanitize_text_field( $data['vva_sku_template'] );
			if ( '' !== $sku_template ) {
				$product->update_meta_data( '_virtual_attributes_sku_template', $sku_template );
			} else {
				$product->delete_meta_data( '_virtual_attributes_sku_template' );
			}
		}
	}

	/**
	 * Decode JSON string as associative array.
	 *
	 * @param mixed $raw Raw input.
	 * @return array|null Returns array on success, null on invalid JSON.
	 */
	private function decode_json_array( $raw ) {
		if ( is_array( $raw ) ) {
			return $raw;
		}

		if ( ! is_string( $raw ) ) {
			return null;
		}

		$trimmed = trim( $raw );
		if ( '' === $trimmed ) {
			return array();
		}

		$decoded = json_decode( $trimmed, true );
		if ( ! is_array( $decoded ) ) {
			return null;
		}

		return $decoded;
	}

	/**
	 * Sanitize attributes config array.
	 *
	 * @param array $attributes Raw attributes.
	 * @return array
	 */
	private function sanitize_attributes_config( $attributes ) {
		$sanitized = array();

		foreach ( $attributes as $attribute ) {
			if ( ! is_array( $attribute ) ) {
				continue;
			}

			$name  = isset( $attribute['name'] ) ? sanitize_key( $attribute['name'] ) : '';
			$label = isset( $attribute['label'] ) ? sanitize_text_field( $attribute['label'] ) : '';
			$type  = isset( $attribute['type'] ) && in_array( $attribute['type'], array( 'number', 'enum' ), true )
				? $attribute['type']
				: 'number';

			if ( '' === $name ) {
				continue;
			}

			$sanitized[] = array(
				'name'  => $name,
				'label' => '' !== $label ? $label : $name,
				'type'  => $type,
			);
		}

		return $sanitized;
	}

	/**
	 * Sanitize values map where each key is an attribute name and each value
	 * is either a comma-separated string or an array of values.
	 *
	 * @param array $values_map Raw values map.
	 * @return array
	 */
	private function sanitize_values_map( $values_map ) {
		$sanitized = array();

		foreach ( $values_map as $attribute_name => $attribute_values ) {
			$key = sanitize_key( $attribute_name );
			if ( '' === $key ) {
				continue;
			}

			if ( is_array( $attribute_values ) ) {
				$flat = array();
				foreach ( $attribute_values as $single_value ) {
					$single_value = sanitize_text_field( (string) $single_value );
					if ( '' !== trim( $single_value ) ) {
						$flat[] = trim( $single_value );
					}
				}
				$sanitized[ $key ] = implode( ', ', $flat );
				continue;
			}

			$sanitized[ $key ] = sanitize_text_field( (string) $attribute_values );
		}

		return $sanitized;
	}
}

