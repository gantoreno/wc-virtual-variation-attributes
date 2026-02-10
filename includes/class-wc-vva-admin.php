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
     * Option key for global virtual attributes preferences.
     */
    const GLOBAL_SETTINGS_OPTION = 'wc_vva_global_settings';

    /**
     * Constructor.
     */
    public function __construct()
    {
        // Product data tabs.
        add_filter('woocommerce_product_data_tabs', array($this, 'add_product_data_tab'));
        add_action('woocommerce_product_data_panels', array($this, 'add_product_data_panel'));
        add_action('woocommerce_process_product_meta', array($this, 'save_product_data'));

        // Global settings page.
        add_action('admin_menu', array($this, 'register_global_settings_page'));
        add_action('admin_post_wc_vva_save_global_settings', array($this, 'save_global_settings'));
        add_action('wp_ajax_wc_vva_apply_global_settings_to_products', array($this, 'ajax_apply_global_settings_to_products'));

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

        $is_product_editor = ('post.php' === $hook || 'post-new.php' === $hook) && $post && 'product' === $post->post_type;
        $is_global_settings_page = 'woocommerce_page_wc-vva-global-settings' === $hook;

        if (!$is_product_editor && !$is_global_settings_page) {
            return;
        }

        $script_deps = array('jquery');
        if ($is_product_editor) {
            $script_deps[] = 'wc-admin-variation-meta-boxes';
        }

        wp_enqueue_script(
            'wc-vva-admin',
            WC_VVA_PLUGIN_URL . 'assets/js/admin.js',
            $script_deps,
            WC_VVA_VERSION,
            true
        );

        wp_localize_script(
            'wc-vva-admin',
            'wc_vva_admin_params',
            array(
                'is_global_page' => $is_global_settings_page,
                'ajax_url' => admin_url('admin-ajax.php'),
                'bulk_nonce' => wp_create_nonce('wc_vva_bulk_apply_global_settings'),
                'i18n' => array(
                    'bulk_confirm' => __('Apply these global virtual attribute settings to all existing products?', 'wc-virtual-variation-attributes'),
                    'bulk_running' => __('Applying settings...', 'wc-virtual-variation-attributes'),
                    'bulk_complete' => __('Bulk apply complete.', 'wc-virtual-variation-attributes'),
                    'bulk_failed' => __('Bulk apply failed. Please try again.', 'wc-virtual-variation-attributes'),
                ),
            )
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

        $this->render_settings_form_sections($virtual_attributes, $default_values, $default_formula, $default_sku_template, 'product');
    }

    /**
     * Register global settings page under WooCommerce.
     */
    public function register_global_settings_page()
    {
        add_submenu_page(
            'woocommerce',
            __('Global Virtual Attributes', 'wc-virtual-variation-attributes'),
            __('Global Virtual Attributes', 'wc-virtual-variation-attributes'),
            'manage_woocommerce',
            'wc-vva-global-settings',
            array($this, 'render_global_settings_page')
        );
    }

    /**
     * Render global settings page.
     */
    public function render_global_settings_page()
    {
        if (!current_user_can('manage_woocommerce')) {
            return;
        }

        $settings = $this->get_global_settings();

        ?>
        <div class="wrap wc-vva-global-settings-wrap">
            <h1><?php esc_html_e('Global Virtual Attributes', 'wc-virtual-variation-attributes'); ?></h1>
            <p>
                <?php esc_html_e('Define default virtual attributes centrally. In the next step, these settings will be copied to all existing products.', 'wc-virtual-variation-attributes'); ?>
            </p>

            <?php
            $updated_flag = isset($_GET['wc_vva_updated']) ? sanitize_text_field(wp_unslash($_GET['wc_vva_updated'])) : '';
            if ('1' === $updated_flag) :
            ?>
                <div class="notice notice-success is-dismissible">
                    <p><?php esc_html_e('Global virtual attributes saved.', 'wc-virtual-variation-attributes'); ?></p>
                </div>
            <?php endif; ?>

            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <input type="hidden" name="action" value="wc_vva_save_global_settings" />
                <?php wp_nonce_field('wc_vva_save_global_settings', 'wc_vva_global_settings_nonce'); ?>

                <?php
                $this->render_settings_form_sections(
                    $settings['virtual_attributes'],
                    $settings['default_values'],
                    $settings['default_formula'],
                    $settings['default_sku_template'],
                    'global'
                );
                ?>

                <p class="submit">
                    <button type="submit" class="button button-primary">
                        <?php esc_html_e('Save Global Preferences', 'wc-virtual-variation-attributes'); ?>
                    </button>
                    <button type="button" class="button button-secondary" id="wc-vva-apply-global-settings">
                        <?php esc_html_e('Copy to All Existing Products', 'wc-virtual-variation-attributes'); ?>
                    </button>
                </p>
                <p class="description">
                    <?php esc_html_e('Copies the current values in this form to every existing WooCommerce product.', 'wc-virtual-variation-attributes'); ?>
                </p>

                <div id="wc-vva-bulk-progress" class="wc-vva-bulk-progress" style="display:none;">
                    <p class="wc-vva-bulk-progress-label"></p>
                    <div class="wc-vva-bulk-progress-bar">
                        <span class="wc-vva-bulk-progress-fill" style="width:0%;"></span>
                    </div>
                </div>
                <div id="wc-vva-bulk-summary"></div>
            </form>
        </div>
        <?php
    }

    /**
     * Save global settings.
     */
    public function save_global_settings()
    {
        if (!current_user_can('manage_woocommerce')) {
            wp_die(esc_html__('You do not have permission to perform this action.', 'wc-virtual-variation-attributes'));
        }

        check_admin_referer('wc_vva_save_global_settings', 'wc_vva_global_settings_nonce');

        $settings = $this->sanitize_settings_from_request();

        update_option(self::GLOBAL_SETTINGS_OPTION, $settings, false);

        wp_safe_redirect(
            add_query_arg(
                array(
                    'page' => 'wc-vva-global-settings',
                    'wc_vva_updated' => '1',
                ),
                admin_url('admin.php')
            )
        );
        exit;
    }

    /**
     * AJAX handler for applying global settings to all existing products.
     */
    public function ajax_apply_global_settings_to_products()
    {
        if (!current_user_can('manage_woocommerce')) {
            wp_send_json_error(
                array('message' => __('You do not have permission to perform this action.', 'wc-virtual-variation-attributes')),
                403
            );
        }

        check_ajax_referer('wc_vva_bulk_apply_global_settings', 'nonce');

        // phpcs:disable WordPress.Security.NonceVerification.Missing
        $page = isset($_POST['page']) ? absint($_POST['page']) : 1;
        $per_page = isset($_POST['per_page']) ? absint($_POST['per_page']) : 50;
        $form_serialized = isset($_POST['form_serialized']) ? wp_unslash($_POST['form_serialized']) : '';
        // phpcs:enable

        if ($page < 1) {
            $page = 1;
        }

        if ($per_page < 1 || $per_page > 200) {
            $per_page = 50;
        }

        $form_data = array();
        if (!empty($form_serialized) && is_string($form_serialized)) {
            parse_str($form_serialized, $form_data);
        }

        $settings = $this->sanitize_settings_from_source($form_data);

        // Persist the same values that are being copied.
        update_option(self::GLOBAL_SETTINGS_OPTION, $settings, false);

        $query = new WP_Query(
            array(
                'post_type' => 'product',
                'post_status' => array('publish', 'private', 'draft', 'pending', 'future'),
                'posts_per_page' => $per_page,
                'paged' => $page,
                'orderby' => 'ID',
                'order' => 'ASC',
                'fields' => 'ids',
                'no_found_rows' => false,
            )
        );

        $product_ids = $query->posts;
        $total_products = (int) $query->found_posts;

        if (empty($product_ids)) {
            wp_send_json_success(
                array(
                    'processed_in_batch' => 0,
                    'updated_in_batch' => 0,
                    'total_products' => $total_products,
                    'is_done' => true,
                )
            );
        }

        $updated_count = 0;
        foreach ($product_ids as $product_id) {
            $this->apply_settings_to_product((int) $product_id, $settings);
            $updated_count++;
        }

        $processed_so_far = (($page - 1) * $per_page) + count($product_ids);
        $is_done = $processed_so_far >= $total_products;

        wp_send_json_success(
            array(
                'processed_in_batch' => count($product_ids),
                'updated_in_batch' => $updated_count,
                'total_products' => $total_products,
                'next_page' => $page + 1,
                'is_done' => $is_done,
            )
        );
    }

    /**
     * Render shared settings form sections.
     *
     * @param array  $virtual_attributes   Attributes config.
     * @param array  $default_values       Default values map.
     * @param string $default_formula      Default formula.
     * @param string $default_sku_template Default SKU template.
     * @param string $context              Rendering context: product|global.
     */
    private function render_settings_form_sections($virtual_attributes, $default_values, $default_formula, $default_sku_template, $context = 'product')
    {
        $container_id = 'product' === $context ? 'virtual_attributes_product_data' : 'wc-vva-global-settings';
        $container_classes = 'product' === $context ? 'hidden panel woocommerce_options_panel' : 'wc-vva-global-settings-panel';

        ?>
        <div id="<?php echo esc_attr($container_id); ?>" class="<?php echo esc_attr($container_classes); ?>">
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
     * Get global settings from options.
     *
     * @return array Normalized global settings.
     */
    private function get_global_settings()
    {
        $settings = get_option(self::GLOBAL_SETTINGS_OPTION, array());

        if (!is_array($settings)) {
            $settings = array();
        }

        $virtual_attributes = isset($settings['virtual_attributes']) && is_array($settings['virtual_attributes'])
            ? $settings['virtual_attributes']
            : array();

        $default_values = isset($settings['default_values']) && is_array($settings['default_values'])
            ? $settings['default_values']
            : array();

        $default_formula = isset($settings['default_formula']) ? sanitize_text_field($settings['default_formula']) : '';
        $default_sku_template = isset($settings['default_sku_template']) ? sanitize_text_field($settings['default_sku_template']) : '';

        return array(
            'virtual_attributes' => $virtual_attributes,
            'default_values' => $default_values,
            'default_formula' => $default_formula,
            'default_sku_template' => $default_sku_template,
        );
    }

    /**
     * Build sanitized settings from request payload.
     *
     * @return array Sanitized settings payload.
     */
    private function sanitize_settings_from_request()
    {
        // phpcs:disable WordPress.Security.NonceVerification.Missing
        $source = wp_unslash($_POST);
        // phpcs:enable
        return $this->sanitize_settings_from_source($source);
    }

    /**
     * Build sanitized settings from an arbitrary source array.
     *
     * @param array $source Settings source payload.
     * @return array Sanitized settings payload.
     */
    private function sanitize_settings_from_source($source)
    {
        $attributes = array();

        if (isset($source['_virtual_attributes']) && is_array($source['_virtual_attributes'])) {
            foreach ($source['_virtual_attributes'] as $attr) {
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
        }

        $default_values = array();
        if (isset($source['_virtual_attributes_default_values']) && is_array($source['_virtual_attributes_default_values'])) {
            foreach ($source['_virtual_attributes_default_values'] as $attr_name => $attr_values) {
                $default_values[sanitize_key($attr_name)] = sanitize_text_field($attr_values);
            }
        }

        $default_formula = isset($source['_virtual_attributes_default_formula'])
            ? sanitize_text_field($source['_virtual_attributes_default_formula'])
            : '';

        $default_sku_template = isset($source['_virtual_attributes_default_sku_template'])
            ? sanitize_text_field($source['_virtual_attributes_default_sku_template'])
            : '';

        return array(
            'virtual_attributes' => $attributes,
            'default_values' => $default_values,
            'default_formula' => $default_formula,
            'default_sku_template' => $default_sku_template,
        );
    }

    /**
     * Apply a settings payload to a product.
     *
     * @param int   $product_id Product ID.
     * @param array $settings   Sanitized settings.
     */
    private function apply_settings_to_product($product_id, $settings)
    {
        if (empty($settings['virtual_attributes'])) {
            delete_post_meta($product_id, '_virtual_attributes_config');
            delete_post_meta($product_id, '_virtual_attributes_default_values');
            delete_post_meta($product_id, '_virtual_attributes_default_formula');
            delete_post_meta($product_id, '_virtual_attributes_default_sku_template');
            delete_post_meta($product_id, '_vva_price_range_cache');
            return;
        }

        update_post_meta($product_id, '_virtual_attributes_config', $settings['virtual_attributes']);

        if (!empty(array_filter($settings['default_values']))) {
            update_post_meta($product_id, '_virtual_attributes_default_values', $settings['default_values']);
        } else {
            delete_post_meta($product_id, '_virtual_attributes_default_values');
        }

        if (!empty($settings['default_formula'])) {
            update_post_meta($product_id, '_virtual_attributes_default_formula', $settings['default_formula']);
        } else {
            delete_post_meta($product_id, '_virtual_attributes_default_formula');
        }

        if (!empty($settings['default_sku_template'])) {
            update_post_meta($product_id, '_virtual_attributes_default_sku_template', $settings['default_sku_template']);
        } else {
            delete_post_meta($product_id, '_virtual_attributes_default_sku_template');
        }

        delete_post_meta($product_id, '_vva_price_range_cache');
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
        $settings = $this->sanitize_settings_from_request();

        if (empty($settings['virtual_attributes'])) {
            delete_post_meta($post_id, '_virtual_attributes_config');
            delete_post_meta($post_id, '_virtual_attributes_default_values');
            delete_post_meta($post_id, '_virtual_attributes_default_formula');
            delete_post_meta($post_id, '_virtual_attributes_default_sku_template');
            return;
        }

        if (!empty($settings['virtual_attributes'])) {
            update_post_meta($post_id, '_virtual_attributes_config', $settings['virtual_attributes']);
        } else {
            delete_post_meta($post_id, '_virtual_attributes_config');
        }

        if (!empty(array_filter($settings['default_values']))) {
            update_post_meta($post_id, '_virtual_attributes_default_values', $settings['default_values']);
        } else {
            delete_post_meta($post_id, '_virtual_attributes_default_values');
        }

        if (!empty($settings['default_formula'])) {
            update_post_meta($post_id, '_virtual_attributes_default_formula', $settings['default_formula']);
        } else {
            delete_post_meta($post_id, '_virtual_attributes_default_formula');
        }

        if (!empty($settings['default_sku_template'])) {
            update_post_meta($post_id, '_virtual_attributes_default_sku_template', $settings['default_sku_template']);
        } else {
            delete_post_meta($post_id, '_virtual_attributes_default_sku_template');
        }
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
