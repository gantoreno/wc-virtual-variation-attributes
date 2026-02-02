<?php
/**
 * Admin functionality for Virtual Variation Attributes.
 *
 * @package WC_Virtual_Variation_Attributes
 */

defined('ABSPATH') || exit;

/**
 * WC_VVA_Admin class.
 */
class WC_VVA_Admin
{

    /**
     * Constructor.
     */
    public function __construct()
    {
        // Product data tabs.
        add_filter('woocommerce_product_data_tabs', array($this, 'add_product_data_tab'));
        add_action('woocommerce_product_data_panels', array($this, 'add_product_data_panel'));
        add_action('woocommerce_process_product_meta', array($this, 'save_product_data'));

        // Variation fields.
        add_action('woocommerce_product_after_variable_attributes', array($this, 'add_variation_fields'), 10, 3);
        add_action('woocommerce_save_product_variation', array($this, 'save_variation_fields'), 10, 2);

        // Admin scripts.
        add_action('admin_enqueue_scripts', array($this, 'enqueue_scripts'));
    }

    /**
     * Enqueue admin scripts.
     *
     * @param string $hook Current admin page.
     */
    public function enqueue_scripts($hook)
    {
        global $post;

        if ('post.php' !== $hook && 'post-new.php' !== $hook) {
            return;
        }

        if (!$post || 'product' !== $post->post_type) {
            return;
        }

        wp_enqueue_script(
            'wc-vva-admin',
            WC_VVA_PLUGIN_URL . 'assets/js/admin.js',
            array('jquery', 'wc-admin-variation-meta-boxes'),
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
    public function add_product_data_tab($tabs)
    {
        $tabs['virtual_attributes'] = array(
            'label' => __('Virtual Attributes', 'wc-virtual-variation-attributes'),
            'target' => 'virtual_attributes_product_data',
            'class' => array('show_if_variable'),
            'priority' => 65,
        );

        return $tabs;
    }

    /**
     * Add Virtual Attributes panel content.
     */
    public function add_product_data_panel()
    {
        global $post;

        $virtual_attributes = get_post_meta($post->ID, '_virtual_attributes_config', true);
        if (!is_array($virtual_attributes)) {
            $virtual_attributes = array();
        }

        $default_values = get_post_meta($post->ID, '_virtual_attributes_default_values', true);
        $default_formula = get_post_meta($post->ID, '_virtual_attributes_default_formula', true);
        $default_sku_template = get_post_meta($post->ID, '_virtual_attributes_default_sku_template', true);

        if (!is_array($default_values)) {
            $default_values = array();
        }
        ?>
        <div id="virtual_attributes_product_data" class="hidden panel woocommerce_options_panel">
            <div class="options_group">
                <p class="form-field">
                    <label><?php esc_html_e('Virtual Attributes', 'wc-virtual-variation-attributes'); ?></label>
                    <span
                        class="description"><?php esc_html_e('Define virtual attributes that will be available on each variation. These do not create physical variations but affect pricing and SKU.', 'wc-virtual-variation-attributes'); ?></span>
                </p>

                <div id="wc-vva-attributes-container">
                    <table class="wc-vva-attributes-table widefat">
                        <thead>
                            <tr>
                                <th>
                                    <?php esc_html_e('Name (slug)', 'wc-virtual-variation-attributes'); ?>
                                    <span
                                        class="wc-vva-th-hint"><?php esc_html_e('Used in formulas and templates', 'wc-virtual-variation-attributes'); ?></span>
                                </th>
                                <th>
                                    <?php esc_html_e('Label', 'wc-virtual-variation-attributes'); ?>
                                    <span
                                        class="wc-vva-th-hint"><?php esc_html_e('Displayed to customers', 'wc-virtual-variation-attributes'); ?></span>
                                </th>
                                <th>
                                    <?php esc_html_e('Type', 'wc-virtual-variation-attributes'); ?>
                                    <span
                                        class="wc-vva-th-hint"><?php esc_html_e('Number for calculations, Enum for text options', 'wc-virtual-variation-attributes'); ?></span>
                                </th>
                                <th style="width: 50px;"></th>
                            </tr>
                        </thead>
                        <tbody id="wc-vva-attributes-rows">
                            <?php
                            if (!empty($virtual_attributes)) {
                                foreach ($virtual_attributes as $index => $attr) {
                                    $this->render_attribute_row($index, $attr);
                                }
                            }
                            ?>
                        </tbody>
                        <tfoot>
                            <tr>
                                <td colspan="3">
                                    <button type="button" class="button button-secondary" id="wc-vva-add-attribute">
                                        <?php esc_html_e('Add Attribute', 'wc-virtual-variation-attributes'); ?>
                                    </button>
                                </td>
                            </tr>
                        </tfoot>
                    </table>
                </div>

                <script type="text/template" id="wc-vva-attribute-row-template">
                                    <?php $this->render_attribute_row('{{INDEX}}', array('name' => '', 'label' => '', 'type' => 'number')); ?>
                                </script>
            </div>

            <div class="options_group wc-vva-defaults-section">
                <p class="form-field wc-vva-section-title">
                    <strong><?php esc_html_e('Default Values', 'wc-virtual-variation-attributes'); ?></strong>
                    <span
                        class="description"><?php esc_html_e('Set default values for each attribute. These will be inherited by all variations unless overridden.', 'wc-virtual-variation-attributes'); ?></span>
                </p>

                <div id="wc-vva-default-values-container">
                    <?php if (!empty($virtual_attributes)): ?>
                        <?php foreach ($virtual_attributes as $attr): ?>
                            <?php
                            $attr_name = $attr['name'];
                            $attr_label = $attr['label'];
                            $attr_value = isset($default_values[$attr_name]) ? $default_values[$attr_name] : '';
                            $values_array = array_filter(array_map('trim', explode(',', $attr_value)));
                            ?>
                            <p class="form-row form-row-full wc-vva-default-value-row"
                                data-attribute="<?php echo esc_attr($attr_name); ?>">
                                <label for="vva_default_values_<?php echo esc_attr($attr_name); ?>">
                                    <?php echo esc_html($attr_label); ?>
                                    <code class="wc-vva-attr-slug"><?php echo esc_html($attr_name); ?></code>
                                </label>
                                <input type="text" id="vva_default_values_<?php echo esc_attr($attr_name); ?>"
                                    name="_virtual_attributes_default_values[<?php echo esc_attr($attr_name); ?>]"
                                    value="<?php echo esc_attr($attr_value); ?>"
                                    placeholder="<?php esc_attr_e('e.g., 12, 14, 16, 18, 20', 'wc-virtual-variation-attributes'); ?>"
                                    class="short wc-vva-default-value-input" />
                                <?php if (!empty($values_array)): ?>
                                    <span class="wc-vva-values-preview">
                                        <?php esc_html_e('Dropdown options:', 'wc-virtual-variation-attributes'); ?>
                                        <?php foreach ($values_array as $val): ?>
                                            <code><?php echo esc_html($val); ?></code>
                                        <?php endforeach; ?>
                                        <span class="wc-vva-values-count">(<?php echo count($values_array); ?>)</span>
                                    </span>
                                <?php endif; ?>
                            </p>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <p class="wc-vva-no-attributes-message">
                            <?php esc_html_e('Add virtual attributes above to configure default values.', 'wc-virtual-variation-attributes'); ?>
                        </p>
                    <?php endif; ?>
                </div>
            </div>

            <div class="options_group wc-vva-defaults-section">
                <p class="form-field wc-vva-section-title">
                    <strong><?php esc_html_e('Default Price Formula', 'wc-virtual-variation-attributes'); ?></strong>
                    <span
                        class="description"><?php esc_html_e('Set a default price formula. This will be inherited by all variations unless overridden.', 'wc-virtual-variation-attributes'); ?></span>
                </p>

                <p class="form-row form-row-full">
                    <label for="vva_default_formula">
                        <?php esc_html_e('Price Formula', 'wc-virtual-variation-attributes'); ?>
                    </label>
                    <input type="text" id="vva_default_formula" name="_virtual_attributes_default_formula"
                        value="<?php echo esc_attr($default_formula); ?>"
                        placeholder="<?php esc_attr_e('e.g., base + (width * height * 0.02)', 'wc-virtual-variation-attributes'); ?>"
                        class="short" />
                    <span class="description">
                        <?php
                        $variables = array('base');
                        foreach ($virtual_attributes as $attr) {
                            $variables[] = $attr['name'];
                        }
                        printf(
                            /* translators: %s: comma-separated list of available variables */
                            esc_html__('Available variables: %s', 'wc-virtual-variation-attributes'),
                            '<code>' . esc_html(implode(', ', $variables)) . '</code>'
                        );
                        ?>
                    </span>
                </p>
            </div>

            <div class="options_group wc-vva-defaults-section">
                <p class="form-field wc-vva-section-title">
                    <strong><?php esc_html_e('Default SKU Template', 'wc-virtual-variation-attributes'); ?></strong>
                    <span
                        class="description"><?php esc_html_e('Set a default SKU template. This will be inherited by all variations unless overridden.', 'wc-virtual-variation-attributes'); ?></span>
                </p>

                <p class="form-row form-row-full">
                    <label for="vva_default_sku_template">
                        <?php esc_html_e('SKU Template', 'wc-virtual-variation-attributes'); ?>
                    </label>
                    <input type="text" id="vva_default_sku_template" name="_virtual_attributes_default_sku_template"
                        value="<?php echo esc_attr($default_sku_template); ?>"
                        placeholder="<?php esc_attr_e('e.g., {sku}-{width}x{height}', 'wc-virtual-variation-attributes'); ?>"
                        class="short" />
                    <span class="description">
                        <?php
                        $placeholders = array('{sku}');
                        foreach ($virtual_attributes as $attr) {
                            $placeholders[] = '{' . $attr['name'] . '}';
                        }
                        printf(
                            /* translators: %s: comma-separated list of available placeholders */
                            esc_html__('Available placeholders: %s', 'wc-virtual-variation-attributes'),
                            '<code>' . esc_html(implode(', ', $placeholders)) . '</code>'
                        );
                        ?>
                    </span>
                </p>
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
    private function render_attribute_row($index, $attr)
    {
        $name = isset($attr['name']) ? $attr['name'] : '';
        $label = isset($attr['label']) ? $attr['label'] : '';
        $type = isset($attr['type']) ? $attr['type'] : 'number';
        ?>
        <tr class="wc-vva-attribute-row" data-index="<?php echo esc_attr($index); ?>">
            <td>
                <div class="wc-vva-input-wrapper">
                    <input type="text" name="_virtual_attributes[<?php echo esc_attr($index); ?>][name]"
                        value="<?php echo esc_attr($name); ?>"
                        placeholder="<?php esc_attr_e('e.g., width', 'wc-virtual-variation-attributes'); ?>"
                        class="wc-vva-attr-name" pattern="[a-z0-9_]+"
                        title="<?php esc_attr_e('Lowercase letters, numbers, and underscores only', 'wc-virtual-variation-attributes'); ?>" />
                    <?php if (!empty($name)): ?>
                        <span class="wc-vva-slug-preview">
                            <?php
                            printf(
                                /* translators: %s: attribute slug usage examples */
                                esc_html__('Use as: %s', 'wc-virtual-variation-attributes'),
                                '<code>' . esc_html($name) . '</code> ' . esc_html__('or', 'wc-virtual-variation-attributes') . ' <code>{' . esc_html($name) . '}</code>'
                            );
                            ?>
                        </span>
                    <?php endif; ?>
                </div>
            </td>
            <td>
                <div class="wc-vva-input-wrapper">
                    <input type="text" name="_virtual_attributes[<?php echo esc_attr($index); ?>][label]"
                        value="<?php echo esc_attr($label); ?>"
                        placeholder="<?php esc_attr_e('e.g., Width (inches)', 'wc-virtual-variation-attributes'); ?>"
                        class="wc-vva-attr-label" />
                    <?php if (!empty($label)): ?>
                        <span class="wc-vva-label-preview">
                            <?php
                            printf(
                                /* translators: %s: attribute label */
                                esc_html__('Shown as: "%s"', 'wc-virtual-variation-attributes'),
                                esc_html($label)
                            );
                            ?>
                        </span>
                    <?php endif; ?>
                </div>
            </td>
            <td>
                <select name="_virtual_attributes[<?php echo esc_attr($index); ?>][type]"
                    class="wc-vva-attr-type">
                    <option value="number" <?php selected($type, 'number'); ?>>
                        <?php esc_html_e('Number', 'wc-virtual-variation-attributes'); ?>
                    </option>
                    <option value="enum" <?php selected($type, 'enum'); ?>>
                        <?php esc_html_e('Enum', 'wc-virtual-variation-attributes'); ?>
                    </option>
                </select>
            </td>
            <td>
                <button type="button" class="button wc-vva-remove-attribute"
                    title="<?php esc_attr_e('Remove', 'wc-virtual-variation-attributes'); ?>">&times;</button>
            </td>
        </tr>
        <?php
    }

    /**
     * Save product-level virtual attributes configuration.
     *
     * @param int $post_id Product ID.
     */
    public function save_product_data($post_id)
    {
        // phpcs:disable WordPress.Security.NonceVerification.Missing

        // Save attribute definitions.
        if (!isset($_POST['_virtual_attributes'])) {
            delete_post_meta($post_id, '_virtual_attributes_config');
            delete_post_meta($post_id, '_virtual_attributes_default_values');
            delete_post_meta($post_id, '_virtual_attributes_default_formula');
            delete_post_meta($post_id, '_virtual_attributes_default_sku_template');
            return;
        }

        $raw_attributes = wp_unslash($_POST['_virtual_attributes']);
        $attributes = array();

        foreach ($raw_attributes as $attr) {
            $name = isset($attr['name']) ? sanitize_key($attr['name']) : '';
            $label = isset($attr['label']) ? sanitize_text_field($attr['label']) : '';
            $type = isset($attr['type']) && in_array($attr['type'], array('number', 'enum'), true) ? $attr['type'] : 'number';

            if (!empty($name)) {
                $attributes[] = array(
                    'name' => $name,
                    'label' => $label ? $label : $name,
                    'type' => $type,
                );
            }
        }

        if (!empty($attributes)) {
            update_post_meta($post_id, '_virtual_attributes_config', $attributes);
        } else {
            delete_post_meta($post_id, '_virtual_attributes_config');
        }

        // Save default values.
        if (isset($_POST['_virtual_attributes_default_values'])) {
            $raw_values = wp_unslash($_POST['_virtual_attributes_default_values']);
            $default_values = array();

            foreach ($raw_values as $attr_name => $attr_values) {
                $default_values[sanitize_key($attr_name)] = sanitize_text_field($attr_values);
            }

            if (!empty(array_filter($default_values))) {
                update_post_meta($post_id, '_virtual_attributes_default_values', $default_values);
            } else {
                delete_post_meta($post_id, '_virtual_attributes_default_values');
            }
        }

        // Save default formula.
        if (isset($_POST['_virtual_attributes_default_formula'])) {
            $default_formula = sanitize_text_field(wp_unslash($_POST['_virtual_attributes_default_formula']));
            if (!empty($default_formula)) {
                update_post_meta($post_id, '_virtual_attributes_default_formula', $default_formula);
            } else {
                delete_post_meta($post_id, '_virtual_attributes_default_formula');
            }
        }

        // Save default SKU template.
        if (isset($_POST['_virtual_attributes_default_sku_template'])) {
            $default_sku_template = sanitize_text_field(wp_unslash($_POST['_virtual_attributes_default_sku_template']));
            if (!empty($default_sku_template)) {
                update_post_meta($post_id, '_virtual_attributes_default_sku_template', $default_sku_template);
            } else {
                delete_post_meta($post_id, '_virtual_attributes_default_sku_template');
            }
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
    public function add_variation_fields($loop, $variation_data, $variation)
    {
        $product_id = wp_get_post_parent_id($variation->ID);
        $virtual_attributes = get_post_meta($product_id, '_virtual_attributes_config', true);

        if (empty($virtual_attributes) || !is_array($virtual_attributes)) {
            return;
        }

        // Get product-level defaults for placeholders.
        $default_values = get_post_meta($product_id, '_virtual_attributes_default_values', true);
        $default_formula = get_post_meta($product_id, '_virtual_attributes_default_formula', true);
        $default_sku_template = get_post_meta($product_id, '_virtual_attributes_default_sku_template', true);

        if (!is_array($default_values)) {
            $default_values = array();
        }

        // Get variation-level overrides.
        $variation_values = get_post_meta($variation->ID, '_virtual_attributes_values', true);
        $price_formula = get_post_meta($variation->ID, '_virtual_attributes_price_formula', true);
        $sku_template = get_post_meta($variation->ID, '_virtual_attributes_sku_template', true);

        if (!is_array($variation_values)) {
            $variation_values = array();
        }

        // Check if this variation has any overrides set.
        $has_overrides = wc_vva()->config->has_overrides($variation->ID);
        ?>
        <div class="wc-vva-variation-fields">
            <p class="form-row form-row-full wc-vva-section-header">
                <strong><?php esc_html_e('Virtual Attributes', 'wc-virtual-variation-attributes'); ?></strong>
                <span class="wc-vva-inherits-label">
                    <?php if ($has_overrides): ?>
                        <span
                            class="wc-vva-override-badge"><?php esc_html_e('Has Overrides', 'wc-virtual-variation-attributes'); ?></span>
                    <?php else: ?>
                        <span
                            class="wc-vva-inherits-badge"><?php esc_html_e('Inherits from product', 'wc-virtual-variation-attributes'); ?></span>
                    <?php endif; ?>
                </span>
            </p>

            <p class="form-row form-row-full wc-vva-toggle-row">
                <a href="#" class="wc-vva-toggle-overrides" data-loop="<?php echo esc_attr($loop); ?>">
                    <?php if ($has_overrides): ?>
                        <?php esc_html_e('Edit overrides', 'wc-virtual-variation-attributes'); ?>
                    <?php else: ?>
                        <?php esc_html_e('Override defaults for this variation', 'wc-virtual-variation-attributes'); ?>
                    <?php endif; ?>
                    <span class="dashicons dashicons-arrow-down-alt2"></span>
                </a>
            </p>

            <div class="wc-vva-override-section <?php echo $has_overrides ? 'wc-vva-expanded' : ''; ?>"
                data-loop="<?php echo esc_attr($loop); ?>">
                <p class="wc-vva-override-notice">
                    <?php esc_html_e('Leave fields empty to use product-level defaults.', 'wc-virtual-variation-attributes'); ?>
                </p>

                <?php foreach ($virtual_attributes as $attr): ?>
                    <?php
                    $attr_name = $attr['name'];
                    $attr_label = $attr['label'];
                    $attr_value = isset($variation_values[$attr_name]) ? $variation_values[$attr_name] : '';
                    $default_value = isset($default_values[$attr_name]) ? $default_values[$attr_name] : '';
                    $placeholder = !empty($default_value)
                        ? sprintf(
                            /* translators: %s: inherited default value */
                            __('Inherited: %s', 'wc-virtual-variation-attributes'),
                            $default_value
                        )
                        : __('e.g., 12, 14, 16, 18, 20', 'wc-virtual-variation-attributes');
                    ?>
                    <p class="form-row form-row-full">
                        <label for="vva_values_<?php echo esc_attr($attr_name); ?>_<?php echo esc_attr($loop); ?>">
                            <?php echo esc_html($attr_label); ?>
                            <code class="wc-vva-attr-slug"><?php echo esc_html($attr_name); ?></code>
                            <span
                                class="wc-vva-field-hint"><?php esc_html_e('(comma-separated values)', 'wc-virtual-variation-attributes'); ?></span>
                        </label>
                        <input type="text" id="vva_values_<?php echo esc_attr($attr_name); ?>_<?php echo esc_attr($loop); ?>"
                            name="vva_values[<?php echo esc_attr($loop); ?>][<?php echo esc_attr($attr_name); ?>]"
                            value="<?php echo esc_attr($attr_value); ?>" placeholder="<?php echo esc_attr($placeholder); ?>"
                            class="short wc-vva-override-field" />
                    </p>
                <?php endforeach; ?>

                <?php
                $formula_placeholder = !empty($default_formula)
                    ? sprintf(
                        /* translators: %s: inherited default formula */
                        __('Inherited: %s', 'wc-virtual-variation-attributes'),
                        $default_formula
                    )
                    : __('e.g., base + (width * height * 0.02)', 'wc-virtual-variation-attributes');
                ?>
                <p class="form-row form-row-full">
                    <label for="vva_price_formula_<?php echo esc_attr($loop); ?>">
                        <?php esc_html_e('Price Formula', 'wc-virtual-variation-attributes'); ?>
                    </label>
                    <input type="text" id="vva_price_formula_<?php echo esc_attr($loop); ?>"
                        name="vva_price_formula[<?php echo esc_attr($loop); ?>]" value="<?php echo esc_attr($price_formula); ?>"
                        placeholder="<?php echo esc_attr($formula_placeholder); ?>" class="short wc-vva-override-field" />
                    <span class="description">
                        <?php
                        $variables = array('base');
                        foreach ($virtual_attributes as $attr) {
                            $variables[] = $attr['name'];
                        }
                        printf(
                            /* translators: %s: comma-separated list of available variables */
                            esc_html__('Available variables: %s', 'wc-virtual-variation-attributes'),
                            '<code>' . esc_html(implode(', ', $variables)) . '</code>'
                        );
                        ?>
                    </span>
                </p>

                <?php
                $sku_placeholder = !empty($default_sku_template)
                    ? sprintf(
                        /* translators: %s: inherited default SKU template */
                        __('Inherited: %s', 'wc-virtual-variation-attributes'),
                        $default_sku_template
                    )
                    : __('e.g., {sku}-{width}x{height}', 'wc-virtual-variation-attributes');
                ?>
                <p class="form-row form-row-full">
                    <label for="vva_sku_template_<?php echo esc_attr($loop); ?>">
                        <?php esc_html_e('SKU Template', 'wc-virtual-variation-attributes'); ?>
                    </label>
                    <input type="text" id="vva_sku_template_<?php echo esc_attr($loop); ?>"
                        name="vva_sku_template[<?php echo esc_attr($loop); ?>]" value="<?php echo esc_attr($sku_template); ?>"
                        placeholder="<?php echo esc_attr($sku_placeholder); ?>" class="short wc-vva-override-field" />
                    <span class="description">
                        <?php
                        $placeholders = array('{sku}');
                        foreach ($virtual_attributes as $attr) {
                            $placeholders[] = '{' . $attr['name'] . '}';
                        }
                        printf(
                            /* translators: %s: comma-separated list of available placeholders */
                            esc_html__('Available placeholders: %s', 'wc-virtual-variation-attributes'),
                            '<code>' . esc_html(implode(', ', $placeholders)) . '</code>'
                        );
                        ?>
                    </span>
                </p>
            </div>
        </div>
        <?php
    }

    /**
     * Save variation-level virtual attribute fields.
     *
     * @param int $variation_id Variation ID.
     * @param int $loop         Variation loop index.
     */
    public function save_variation_fields($variation_id, $loop)
    {
        // phpcs:disable WordPress.Security.NonceVerification.Missing

        // Save attribute values.
        if (isset($_POST['vva_values'][$loop])) {
            $raw_values = wp_unslash($_POST['vva_values'][$loop]);
            $values = array();

            foreach ($raw_values as $attr_name => $attr_values) {
                $values[sanitize_key($attr_name)] = sanitize_text_field($attr_values);
            }

            update_post_meta($variation_id, '_virtual_attributes_values', $values);
        }

        // Save price formula.
        if (isset($_POST['vva_price_formula'][$loop])) {
            $formula = sanitize_text_field(wp_unslash($_POST['vva_price_formula'][$loop]));
            update_post_meta($variation_id, '_virtual_attributes_price_formula', $formula);
        }

        // Save SKU template.
        if (isset($_POST['vva_sku_template'][$loop])) {
            $sku_template = sanitize_text_field(wp_unslash($_POST['vva_sku_template'][$loop]));
            update_post_meta($variation_id, '_virtual_attributes_sku_template', $sku_template);
        }

        // phpcs:enable
    }
}
