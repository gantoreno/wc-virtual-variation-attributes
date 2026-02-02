/**
 * Admin JavaScript for Virtual Variation Attributes.
 *
 * @package WC_Virtual_Variation_Attributes
 */

(function($) {
    'use strict';

    var WC_VVA_Admin = {
        /**
         * Row index counter.
         */
        rowIndex: 0,

        /**
         * Initialize.
         */
        init: function() {
            this.bindEvents();
            this.initRowIndex();
        },

        /**
         * Bind event handlers.
         */
        bindEvents: function() {
            // Add new attribute row.
            $(document).on('click', '#wc-vva-add-attribute', this.addAttributeRow.bind(this));

            // Remove attribute row.
            $(document).on('click', '.wc-vva-remove-attribute', this.removeAttributeRow.bind(this));

            // Reload variations when product is saved (to show updated attribute fields).
            $(document).on('woocommerce_variations_loaded', this.onVariationsLoaded.bind(this));

            // Toggle variation override section.
            $(document).on('click', '.wc-vva-toggle-overrides', this.toggleOverrides.bind(this));

            // Sync default value fields when attributes change.
            $(document).on('change keyup', '#wc-vva-attributes-rows input', this.debounce(this.syncDefaultValuesFields.bind(this), 500));

            // Update attribute row previews as user types.
            $(document).on('input', '#wc-vva-attributes-rows .wc-vva-attr-name', this.updateSlugPreview.bind(this));
            $(document).on('input', '#wc-vva-attributes-rows .wc-vva-attr-label', this.updateLabelPreview.bind(this));

            // Update default values preview as user types.
            $(document).on('input', '.wc-vva-default-value-input', this.updateValuesPreview.bind(this));
        },

        /**
         * Initialize row index based on existing rows.
         */
        initRowIndex: function() {
            var maxIndex = 0;
            $('#wc-vva-attributes-rows .wc-vva-attribute-row').each(function() {
                var index = parseInt($(this).data('index'), 10);
                if (!isNaN(index) && index >= maxIndex) {
                    maxIndex = index + 1;
                }
            });
            this.rowIndex = maxIndex;
        },

        /**
         * Add a new attribute row.
         *
         * @param {Event} e Click event.
         */
        addAttributeRow: function(e) {
            e.preventDefault();

            var template = $('#wc-vva-attribute-row-template').html();
            var html = template.replace(/\{\{INDEX\}\}/g, this.rowIndex);

            $('#wc-vva-attributes-rows').append(html);
            this.rowIndex++;

            // Update default values section after adding attribute.
            this.syncDefaultValuesFields();
        },

        /**
         * Remove an attribute row.
         *
         * @param {Event} e Click event.
         */
        removeAttributeRow: function(e) {
            e.preventDefault();

            var $button = $(e.currentTarget);
            var $row = $button.closest('.wc-vva-attribute-row');

            $row.fadeOut(200, function() {
                $(this).remove();
                // Update default values section after removing attribute.
                WC_VVA_Admin.syncDefaultValuesFields();
            });
        },

        /**
         * Handle variations loaded event.
         */
        onVariationsLoaded: function() {
            // Variations panel has been reloaded, our fields should be there.
            // Initialize override sections to collapsed state if no overrides.
        },

        /**
         * Update the slug preview when user types in the name field.
         *
         * @param {Event} e Input event.
         */
        updateSlugPreview: function(e) {
            var $input = $(e.currentTarget);
            var $wrapper = $input.closest('.wc-vva-input-wrapper');
            var name = $input.val().trim().toLowerCase().replace(/[^a-z0-9_]/g, '');
            var $preview = $wrapper.find('.wc-vva-slug-preview');

            if (name) {
                var previewHtml = 'Use as: <code>' + this.escapeHtml(name) + '</code> or <code>{' + this.escapeHtml(name) + '}</code>';
                if ($preview.length) {
                    $preview.html(previewHtml);
                } else {
                    $wrapper.append('<span class="wc-vva-slug-preview">' + previewHtml + '</span>');
                }
            } else {
                $preview.remove();
            }
        },

        /**
         * Update the label preview when user types in the label field.
         *
         * @param {Event} e Input event.
         */
        updateLabelPreview: function(e) {
            var $input = $(e.currentTarget);
            var $wrapper = $input.closest('.wc-vva-input-wrapper');
            var label = $input.val().trim();
            var $preview = $wrapper.find('.wc-vva-label-preview');

            if (label) {
                var previewHtml = 'Shown as: "' + this.escapeHtml(label) + '"';
                if ($preview.length) {
                    $preview.html(previewHtml);
                } else {
                    $wrapper.append('<span class="wc-vva-label-preview">' + previewHtml + '</span>');
                }
            } else {
                $preview.remove();
            }
        },

        /**
         * Update the values preview when user types in a default values field.
         *
         * @param {Event} e Input event.
         */
        updateValuesPreview: function(e) {
            var $input = $(e.currentTarget);
            var $row = $input.closest('.wc-vva-default-value-row');
            var valuesStr = $input.val().trim();
            var $preview = $row.find('.wc-vva-values-preview');

            // Parse comma-separated values.
            var values = valuesStr.split(',')
                .map(function(v) { return v.trim(); })
                .filter(function(v) { return v.length > 0; });

            if (values.length > 0) {
                var previewHtml = 'Dropdown options: ';
                values.forEach(function(val) {
                    previewHtml += '<code>' + WC_VVA_Admin.escapeHtml(val) + '</code> ';
                });
                previewHtml += '<span class="wc-vva-values-count">(' + values.length + ')</span>';

                if ($preview.length) {
                    $preview.html(previewHtml);
                } else {
                    $input.after('<span class="wc-vva-values-preview">' + previewHtml + '</span>');
                }
            } else {
                $preview.remove();
            }
        },

        /**
         * Toggle the variation override section.
         *
         * @param {Event} e Click event.
         */
        toggleOverrides: function(e) {
            e.preventDefault();

            var $toggle = $(e.currentTarget);
            var loop = $toggle.data('loop');
            var $section = $('.wc-vva-override-section[data-loop="' + loop + '"]');
            var $icon = $toggle.find('.dashicons');

            $section.toggleClass('wc-vva-expanded');

            if ($section.hasClass('wc-vva-expanded')) {
                $section.slideDown(200);
                $icon.removeClass('dashicons-arrow-down-alt2').addClass('dashicons-arrow-up-alt2');
            } else {
                $section.slideUp(200);
                $icon.removeClass('dashicons-arrow-up-alt2').addClass('dashicons-arrow-down-alt2');
            }
        },

        /**
         * Sync default value input fields when attributes change.
         * Updates the default values section to match current attribute definitions.
         */
        syncDefaultValuesFields: function() {
            var $container = $('#wc-vva-default-values-container');
            var attributes = [];

            // Collect current attributes.
            $('#wc-vva-attributes-rows .wc-vva-attribute-row').each(function() {
                var $row = $(this);
                var name = $row.find('.wc-vva-attr-name').val().trim();
                var label = $row.find('.wc-vva-attr-label').val().trim() || name;

                if (name) {
                    attributes.push({
                        name: name,
                        label: label
                    });
                }
            });

            // If no attributes, show message.
            if (attributes.length === 0) {
                $container.html('<p class="wc-vva-no-attributes-message">Add virtual attributes above to configure default values.</p>');
                return;
            }

            // Get current values from existing inputs.
            var currentValues = {};
            $container.find('.wc-vva-default-value-row').each(function() {
                var attrName = $(this).data('attribute');
                var value = $(this).find('input').val();
                currentValues[attrName] = value;
            });

            // Build new fields HTML.
            var html = '';
            attributes.forEach(function(attr) {
                var value = currentValues[attr.name] || '';
                var values = value.split(',').map(function(v) { return v.trim(); }).filter(function(v) { return v.length > 0; });

                html += '<div class="form-row form-row-full wc-vva-default-value-row" data-attribute="' + WC_VVA_Admin.escapeHtml(attr.name) + '">';
                html += '<label for="vva_default_values_' + WC_VVA_Admin.escapeHtml(attr.name) + '">';
                html += WC_VVA_Admin.escapeHtml(attr.label);
                html += ' <code class="wc-vva-attr-slug">' + WC_VVA_Admin.escapeHtml(attr.name) + '</code>';
                html += '</label>';
                html += '<input type="text" ';
                html += 'id="vva_default_values_' + WC_VVA_Admin.escapeHtml(attr.name) + '" ';
                html += 'name="_virtual_attributes_default_values[' + WC_VVA_Admin.escapeHtml(attr.name) + ']" ';
                html += 'value="' + WC_VVA_Admin.escapeHtml(value) + '" ';
                html += 'placeholder="e.g., 12, 14, 16, 18, 20" ';
                html += 'class="short wc-vva-default-value-input" />';

                // Add values preview if there are values.
                if (values.length > 0) {
                    html += '<span class="wc-vva-values-preview">Dropdown options: ';
                    values.forEach(function(val) {
                        html += '<code>' + WC_VVA_Admin.escapeHtml(val) + '</code> ';
                    });
                    html += '<span class="wc-vva-values-count">(' + values.length + ')</span></span>';
                }

                html += '</div>';
            });

            $container.html(html);

            // Also update the formula and SKU template variable hints.
            this.updateVariableHints(attributes);
        },

        /**
         * Update the variable hints in formula and SKU template descriptions.
         *
         * @param {Array} attributes Array of attribute objects.
         */
        updateVariableHints: function(attributes) {
            var variables = ['base'];
            var placeholders = ['{sku}'];

            attributes.forEach(function(attr) {
                variables.push(attr.name);
                placeholders.push('{' + attr.name + '}');
            });

            // Update formula description.
            var $formulaDesc = $('#vva_default_formula').siblings('.description');
            if ($formulaDesc.length) {
                $formulaDesc.html('Available variables: <code>' + variables.join(', ') + '</code>');
            }

            // Update SKU template description.
            var $skuDesc = $('#vva_default_sku_template').siblings('.description');
            if ($skuDesc.length) {
                $skuDesc.html('Available placeholders: <code>' + placeholders.join(', ') + '</code>');
            }
        },

        /**
         * Escape HTML special characters.
         *
         * @param {string} str String to escape.
         * @return {string} Escaped string.
         */
        escapeHtml: function(str) {
            if (!str) return '';
            var div = document.createElement('div');
            div.textContent = str;
            return div.innerHTML;
        },

        /**
         * Debounce function to limit how often a function is called.
         *
         * @param {Function} func Function to debounce.
         * @param {number} wait Wait time in milliseconds.
         * @return {Function} Debounced function.
         */
        debounce: function(func, wait) {
            var timeout;
            return function() {
                var context = this;
                var args = arguments;
                clearTimeout(timeout);
                timeout = setTimeout(function() {
                    func.apply(context, args);
                }, wait);
            };
        }
    };

    // Initialize when document is ready.
    $(document).ready(function() {
        WC_VVA_Admin.init();
    });

})(jQuery);
