<?php
/**
 * Admin functionality for Virtual Variation Attributes.
 *
 * @package WC_Virtual_Variation_Attributes
 */

defined( 'ABSPATH' ) || exit;

/**
 * WC_VVA_Admin class.
 */
class WC_VVA_Admin {

    /**
     * Constructor.
     */
    public function __construct() {
        // Product data tabs.
        add_filter( 'woocommerce_product_data_tabs', array( $this, 'add_product_data_tab' ) );
        add_action( 'woocommerce_product_data_panels', array( $this, 'add_product_data_panel' ) );
        add_action( 'woocommerce_process_product_meta', array( $this, 'save_product_data' ) );

        // Variation fields.
        add_action( 'woocommerce_product_after_variable_attributes', array( $this, 'add_variation_fields' ), 10, 3 );
        add_action( 'woocommerce_save_product_variation', array( $this, 'save_variation_fields' ), 10, 2 );

        // Admin scripts.
        add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_scripts' ) );
    }

    /**
     * Enqueue admin scripts.
     *
     * @param string $hook Current admin page.
     */
    public function enqueue_scripts( $hook ) {
        global $post;

        if ( 'post.php' !== $hook && 'post-new.php' !== $hook ) {
            return;
        }

        if ( ! $post || 'product' !== $post->post_type ) {
            return;
        }

        wp_enqueue_script(
            'wc-vva-admin',
            WC_VVA_PLUGIN_URL . 'assets/js/admin.js',
            array( 'jquery', 'wc-admin-variation-meta-boxes' ),
            WC_VVA_VERSION,
            true
        );

        wp_enqueue_style(
            'wc-vva-admin',
            WC_VVA_PLUGIN_URL . 'assets/css/admin.css',
            array(),
            WC_VVA_VERSION
        );
    }

    /**
     * Add Virtual Attributes tab to product data tabs.
     *
     * @param array $tabs Existing tabs.
     * @return array Modified tabs.
     */
    public function add_product_data_tab( $tabs ) {
        $tabs['virtual_attributes'] = array(
            'label'    => __( 'Virtual Attributes', 'wc-virtual-variation-attributes' ),
            'target'   => 'virtual_attributes_product_data',
            'class'    => array( 'show_if_variable' ),
            'priority' => 65,
        );

        return $tabs;
    }

    /**
     * Add Virtual Attributes panel content.
     */
    public function add_product_data_panel() {
        global $post;

        $virtual_attributes = get_post_meta( $post->ID, '_virtual_attributes_config', true );
        if ( ! is_array( $virtual_attributes ) ) {
            $virtual_attributes = array();
        }
        ?>
        <div id="virtual_attributes_product_data" class="panel woocommerce_options_panel hidden">
            <div class="options_group">
                <p class="form-field">
                    <label><?php esc_html_e( 'Virtual Attributes', 'wc-virtual-variation-attributes' ); ?></label>
                    <span class="description"><?php esc_html_e( 'Define virtual attributes that will be available on each variation. These do not create physical variations but affect pricing and SKU.', 'wc-virtual-variation-attributes' ); ?></span>
                </p>

                <div id="wc-vva-attributes-container">
                    <table class="wc-vva-attributes-table widefat">
                        <thead>
                            <tr>
                                <th><?php esc_html_e( 'Name (slug)', 'wc-virtual-variation-attributes' ); ?></th>
                                <th><?php esc_html_e( 'Label', 'wc-virtual-variation-attributes' ); ?></th>
                                <th style="width: 50px;"></th>
                            </tr>
                        </thead>
                        <tbody id="wc-vva-attributes-rows">
                            <?php
                            if ( ! empty( $virtual_attributes ) ) {
                                foreach ( $virtual_attributes as $index => $attr ) {
                                    $this->render_attribute_row( $index, $attr );
                                }
                            }
                            ?>
                        </tbody>
                        <tfoot>
                            <tr>
                                <td colspan="3">
                                    <button type="button" class="button button-secondary" id="wc-vva-add-attribute">
                                        <?php esc_html_e( 'Add Attribute', 'wc-virtual-variation-attributes' ); ?>
                                    </button>
                                </td>
                            </tr>
                        </tfoot>
                    </table>
                </div>

                <script type="text/template" id="wc-vva-attribute-row-template">
                    <?php $this->render_attribute_row( '{{INDEX}}', array( 'name' => '', 'label' => '' ) ); ?>
                </script>
            </div>
        </div>
        <?php
    }

    /**
     * Render a single attribute row.
     *
     * @param int|string $index Row index.
     * @param array      $attr  Attribute data.
     */
    private function render_attribute_row( $index, $attr ) {
        $name  = isset( $attr['name'] ) ? $attr['name'] : '';
        $label = isset( $attr['label'] ) ? $attr['label'] : '';
        ?>
        <tr class="wc-vva-attribute-row" data-index="<?php echo esc_attr( $index ); ?>">
            <td>
                <input type="text"
                       name="_virtual_attributes[<?php echo esc_attr( $index ); ?>][name]"
                       value="<?php echo esc_attr( $name ); ?>"
                       placeholder="<?php esc_attr_e( 'e.g., width', 'wc-virtual-variation-attributes' ); ?>"
                       class="wc-vva-attr-name"
                       pattern="[a-z0-9_]+"
                       title="<?php esc_attr_e( 'Lowercase letters, numbers, and underscores only', 'wc-virtual-variation-attributes' ); ?>" />
            </td>
            <td>
                <input type="text"
                       name="_virtual_attributes[<?php echo esc_attr( $index ); ?>][label]"
                       value="<?php echo esc_attr( $label ); ?>"
                       placeholder="<?php esc_attr_e( 'e.g., Width (inches)', 'wc-virtual-variation-attributes' ); ?>"
                       class="wc-vva-attr-label" />
            </td>
            <td>
                <button type="button" class="button wc-vva-remove-attribute" title="<?php esc_attr_e( 'Remove', 'wc-virtual-variation-attributes' ); ?>">&times;</button>
            </td>
        </tr>
        <?php
    }

    /**
     * Save product-level virtual attributes configuration.
     *
     * @param int $post_id Product ID.
     */
    public function save_product_data( $post_id ) {
        // phpcs:disable WordPress.Security.NonceVerification.Missing
        if ( ! isset( $_POST['_virtual_attributes'] ) ) {
            delete_post_meta( $post_id, '_virtual_attributes_config' );
            return;
        }

        $raw_attributes = wp_unslash( $_POST['_virtual_attributes'] );
        $attributes     = array();

        foreach ( $raw_attributes as $attr ) {
            $name  = isset( $attr['name'] ) ? sanitize_key( $attr['name'] ) : '';
            $label = isset( $attr['label'] ) ? sanitize_text_field( $attr['label'] ) : '';

            if ( ! empty( $name ) ) {
                $attributes[] = array(
                    'name'  => $name,
                    'label' => $label ? $label : $name,
                );
            }
        }

        if ( ! empty( $attributes ) ) {
            update_post_meta( $post_id, '_virtual_attributes_config', $attributes );
        } else {
            delete_post_meta( $post_id, '_virtual_attributes_config' );
        }
        // phpcs:enable
    }

    /**
     * Add virtual attribute fields to variation panel.
     *
     * @param int     $loop           Variation loop index.
     * @param array   $variation_data Variation data.
     * @param WP_Post $variation      Variation post object.
     */
    public function add_variation_fields( $loop, $variation_data, $variation ) {
        $product_id = wp_get_post_parent_id( $variation->ID );
        $virtual_attributes = get_post_meta( $product_id, '_virtual_attributes_config', true );

        if ( empty( $virtual_attributes ) || ! is_array( $virtual_attributes ) ) {
            return;
        }

        $variation_values  = get_post_meta( $variation->ID, '_virtual_attributes_values', true );
        $price_formula     = get_post_meta( $variation->ID, '_virtual_attributes_price_formula', true );
        $sku_template      = get_post_meta( $variation->ID, '_virtual_attributes_sku_template', true );

        if ( ! is_array( $variation_values ) ) {
            $variation_values = array();
        }
        ?>
        <div class="wc-vva-variation-fields">
            <p class="form-row form-row-full wc-vva-section-header">
                <strong><?php esc_html_e( 'Virtual Attributes', 'wc-virtual-variation-attributes' ); ?></strong>
            </p>

            <?php foreach ( $virtual_attributes as $attr ) : ?>
                <?php
                $attr_name  = $attr['name'];
                $attr_label = $attr['label'];
                $attr_value = isset( $variation_values[ $attr_name ] ) ? $variation_values[ $attr_name ] : '';
                ?>
                <p class="form-row form-row-full">
                    <label for="vva_values_<?php echo esc_attr( $attr_name ); ?>_<?php echo esc_attr( $loop ); ?>">
                        <?php echo esc_html( $attr_label ); ?> <?php esc_html_e( '(comma-separated values)', 'wc-virtual-variation-attributes' ); ?>
                    </label>
                    <input type="text"
                           id="vva_values_<?php echo esc_attr( $attr_name ); ?>_<?php echo esc_attr( $loop ); ?>"
                           name="vva_values[<?php echo esc_attr( $loop ); ?>][<?php echo esc_attr( $attr_name ); ?>]"
                           value="<?php echo esc_attr( $attr_value ); ?>"
                           placeholder="<?php esc_attr_e( 'e.g., 12, 14, 16, 18, 20', 'wc-virtual-variation-attributes' ); ?>"
                           class="short" />
                </p>
            <?php endforeach; ?>

            <p class="form-row form-row-full">
                <label for="vva_price_formula_<?php echo esc_attr( $loop ); ?>">
                    <?php esc_html_e( 'Price Formula', 'wc-virtual-variation-attributes' ); ?>
                </label>
                <input type="text"
                       id="vva_price_formula_<?php echo esc_attr( $loop ); ?>"
                       name="vva_price_formula[<?php echo esc_attr( $loop ); ?>]"
                       value="<?php echo esc_attr( $price_formula ); ?>"
                       placeholder="<?php esc_attr_e( 'e.g., base + (width * height * 0.02)', 'wc-virtual-variation-attributes' ); ?>"
                       class="short" />
                <span class="description">
                    <?php
                    $variables = array( 'base' );
                    foreach ( $virtual_attributes as $attr ) {
                        $variables[] = $attr['name'];
                    }
                    printf(
                        /* translators: %s: comma-separated list of available variables */
                        esc_html__( 'Available variables: %s', 'wc-virtual-variation-attributes' ),
                        '<code>' . esc_html( implode( ', ', $variables ) ) . '</code>'
                    );
                    ?>
                </span>
            </p>

            <p class="form-row form-row-full">
                <label for="vva_sku_template_<?php echo esc_attr( $loop ); ?>">
                    <?php esc_html_e( 'SKU Template', 'wc-virtual-variation-attributes' ); ?>
                </label>
                <input type="text"
                       id="vva_sku_template_<?php echo esc_attr( $loop ); ?>"
                       name="vva_sku_template[<?php echo esc_attr( $loop ); ?>]"
                       value="<?php echo esc_attr( $sku_template ); ?>"
                       placeholder="<?php esc_attr_e( 'e.g., {sku}-{width}x{height}', 'wc-virtual-variation-attributes' ); ?>"
                       class="short" />
                <span class="description">
                    <?php
                    $placeholders = array( '{sku}' );
                    foreach ( $virtual_attributes as $attr ) {
                        $placeholders[] = '{' . $attr['name'] . '}';
                    }
                    printf(
                        /* translators: %s: comma-separated list of available placeholders */
                        esc_html__( 'Available placeholders: %s', 'wc-virtual-variation-attributes' ),
                        '<code>' . esc_html( implode( ', ', $placeholders ) ) . '</code>'
                    );
                    ?>
                </span>
            </p>
        </div>
        <?php
    }

    /**
     * Save variation-level virtual attribute fields.
     *
     * @param int $variation_id Variation ID.
     * @param int $loop         Variation loop index.
     */
    public function save_variation_fields( $variation_id, $loop ) {
        // phpcs:disable WordPress.Security.NonceVerification.Missing

        // Save attribute values.
        if ( isset( $_POST['vva_values'][ $loop ] ) ) {
            $raw_values = wp_unslash( $_POST['vva_values'][ $loop ] );
            $values     = array();

            foreach ( $raw_values as $attr_name => $attr_values ) {
                $values[ sanitize_key( $attr_name ) ] = sanitize_text_field( $attr_values );
            }

            update_post_meta( $variation_id, '_virtual_attributes_values', $values );
        }

        // Save price formula.
        if ( isset( $_POST['vva_price_formula'][ $loop ] ) ) {
            $formula = sanitize_text_field( wp_unslash( $_POST['vva_price_formula'][ $loop ] ) );
            update_post_meta( $variation_id, '_virtual_attributes_price_formula', $formula );
        }

        // Save SKU template.
        if ( isset( $_POST['vva_sku_template'][ $loop ] ) ) {
            $sku_template = sanitize_text_field( wp_unslash( $_POST['vva_sku_template'][ $loop ] ) );
            update_post_meta( $variation_id, '_virtual_attributes_sku_template', $sku_template );
        }

        // phpcs:enable
    }
}
