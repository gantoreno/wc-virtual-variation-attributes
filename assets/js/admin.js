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
        isBulkRunning: false,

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

            // Validate formula when it changes.
            $(document).on('input', '#vva_default_formula, input[name^="vva_price_formula"]', this.validateFormula.bind(this));

            // Revalidate when attribute type changes.
            $(document).on('change', '.wc-vva-attr-type', this.onAttributeTypeChange.bind(this));

            // Bulk apply global settings.
            $(document).on('click', '#wc-vva-apply-global-settings', this.onBulkApplyClick.bind(this));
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
            var $warning = $row.find('.wc-vva-values-warning');

            // Get attribute type from the attribute rows.
            var attrName = $row.data('attribute');
            var attrType = this.getAttributeType(attrName);

            // Parse comma-separated values.
            var values = valuesStr.split(',')
                .map(function(v) { return v.trim(); })
                .filter(function(v) { return v.length > 0; });

            // For enum type, parse value:label pairs.
            var parsedValues = values.map(function(val) {
                if (attrType === 'enum' && val.indexOf(':') !== -1) {
                    var parts = val.split(':');
                    return {
                        value: parts[0].trim(),
                        label: parts.slice(1).join(':').trim()
                    };
                }
                return { value: val, label: val };
            });

            if (values.length > 0) {
                var previewHtml = 'Dropdown options: ';
                var invalidValues = [];

                parsedValues.forEach(function(item) {
                    var displayText = attrType === 'enum' && item.value !== item.label
                        ? item.value + ' → ' + item.label
                        : item.value;

                    // Check if number type has non-numeric values.
                    var isInvalid = attrType === 'number' && !WC_VVA_Admin.isNumeric(item.value);

                    if (isInvalid) {
                        invalidValues.push(item.value);
                        previewHtml += '<code class="wc-vva-invalid-value">' + WC_VVA_Admin.escapeHtml(displayText) + '</code> ';
                    } else {
                        previewHtml += '<code>' + WC_VVA_Admin.escapeHtml(displayText) + '</code> ';
                    }
                });
                previewHtml += '<span class="wc-vva-values-count">(' + values.length + ')</span>';

                if ($preview.length) {
                    $preview.html(previewHtml);
                } else {
                    $input.after('<span class="wc-vva-values-preview">' + previewHtml + '</span>');
                }

                // Show/update warning for invalid number values.
                if (invalidValues.length > 0 && attrType === 'number') {
                    var warningText = 'Warning: "' + invalidValues.join('", "') + '" ' +
                        (invalidValues.length === 1 ? 'is not a valid number and will be' : 'are not valid numbers and will be') +
                        ' treated as 0 in formulas.';
                    if ($warning.length) {
                        $warning.text(warningText);
                    } else {
                        $row.append('<span class="wc-vva-values-warning">' + warningText + '</span>');
                    }
                } else {
                    $warning.remove();
                }
            } else {
                $preview.remove();
                $warning.remove();
            }
        },

        /**
         * Get the type of an attribute by name.
         *
         * @param {string} attrName Attribute name.
         * @return {string} Attribute type ('number' or 'enum').
         */
        getAttributeType: function(attrName) {
            var type = 'number';
            $('#wc-vva-attributes-rows .wc-vva-attribute-row').each(function() {
                var $row = $(this);
                var name = $row.find('.wc-vva-attr-name').val().trim();
                if (name === attrName) {
                    type = $row.find('.wc-vva-attr-type').val() || 'number';
                    return false; // Break loop.
                }
            });
            return type;
        },

        /**
         * Check if a value is numeric.
         *
         * @param {string} value Value to check.
         * @return {boolean} True if numeric.
         */
        isNumeric: function(value) {
            return !isNaN(parseFloat(value)) && isFinite(value);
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
                var type = $row.find('.wc-vva-attr-type').val() || 'number';

                if (name) {
                    attributes.push({
                        name: name,
                        label: label,
                        type: type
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
         * Handle attribute type change.
         *
         * @param {Event} e Change event.
         */
        onAttributeTypeChange: function(e) {
            // Re-sync default value fields to update placeholders/hints.
            this.syncDefaultValuesFields();
            // Revalidate formula if exists.
            this.validateFormula();
        },

        /**
         * Handle bulk apply click.
         *
         * @param {Event} e Click event.
         */
        onBulkApplyClick: function(e) {
            e.preventDefault();

            if (this.isBulkRunning) {
                return;
            }

            var params = window.wc_vva_admin_params || {};
            var i18n = params.i18n || {};
            var confirmMessage = i18n.bulk_confirm || 'Apply these global virtual attribute settings to all existing products?';

            if (!window.confirm(confirmMessage)) {
                return;
            }

            var $form = $('.wc-vva-global-settings-wrap form').first();
            if (!$form.length) {
                return;
            }

            var serializedForm = $form.serialize();
            var state = {
                page: 1,
                perPage: 50,
                processed: 0,
                updated: 0,
                total: 0,
                formSerialized: serializedForm
            };

            this.isBulkRunning = true;
            this.setBulkUiRunning(true);
            this.renderBulkProgress(0, 0, i18n.bulk_running || 'Applying settings...');
            this.renderBulkSummary('', false);
            this.runBulkApplyBatch(state);
        },

        /**
         * Run one bulk apply batch and recurse until done.
         *
         * @param {Object} state Bulk apply state.
         */
        runBulkApplyBatch: function(state) {
            var self = this;
            var params = window.wc_vva_admin_params || {};
            var i18n = params.i18n || {};

            $.ajax({
                url: params.ajax_url,
                type: 'POST',
                dataType: 'json',
                data: {
                    action: 'wc_vva_apply_global_settings_to_products',
                    nonce: params.bulk_nonce,
                    page: state.page,
                    per_page: state.perPage,
                    form_serialized: state.formSerialized
                }
            }).done(function(response) {
                if (!response || !response.success || !response.data) {
                    self.handleBulkApplyFailure();
                    return;
                }

                var data = response.data;
                state.total = typeof data.total_products === 'number' ? data.total_products : state.total;
                state.processed += data.processed_in_batch || 0;
                state.updated += data.updated_in_batch || 0;

                self.renderBulkProgress(
                    state.processed,
                    state.total,
                    (i18n.bulk_running || 'Applying settings...') + ' ' + state.processed + '/' + state.total
                );

                if (data.is_done) {
                    self.isBulkRunning = false;
                    self.setBulkUiRunning(false);
                    self.renderBulkSummary(
                        (i18n.bulk_complete || 'Bulk apply complete.') + ' ' + state.updated + ' product(s) updated out of ' + state.total + '.',
                        true
                    );
                    return;
                }

                state.page = data.next_page || (state.page + 1);
                self.runBulkApplyBatch(state);
            }).fail(function() {
                self.handleBulkApplyFailure();
            });
        },

        /**
         * Handle bulk apply failure state.
         */
        handleBulkApplyFailure: function() {
            var params = window.wc_vva_admin_params || {};
            var i18n = params.i18n || {};

            this.isBulkRunning = false;
            this.setBulkUiRunning(false);
            this.renderBulkSummary(i18n.bulk_failed || 'Bulk apply failed. Please try again.', false);
        },

        /**
         * Enable or disable bulk apply controls while running.
         *
         * @param {boolean} isRunning Whether a bulk apply is running.
         */
        setBulkUiRunning: function(isRunning) {
            var $applyButton = $('#wc-vva-apply-global-settings');
            var $saveButton = $('.wc-vva-global-settings-wrap .button-primary');

            $applyButton.prop('disabled', isRunning);
            $saveButton.prop('disabled', isRunning);
        },

        /**
         * Render bulk progress bar and status text.
         *
         * @param {number} processed Processed products.
         * @param {number} total Total products.
         * @param {string} label Status text.
         */
        renderBulkProgress: function(processed, total, label) {
            var $progress = $('#wc-vva-bulk-progress');
            var $label = $progress.find('.wc-vva-bulk-progress-label');
            var $fill = $progress.find('.wc-vva-bulk-progress-fill');
            var percent = total > 0 ? Math.min(100, Math.round((processed / total) * 100)) : 0;

            $label.text(label || '');
            $fill.css('width', percent + '%');
            $progress.show();
        },

        /**
         * Render bulk summary notice.
         *
         * @param {string} text Summary text.
         * @param {boolean} success Whether summary is a success.
         */
        renderBulkSummary: function(text, success) {
            var $summary = $('#wc-vva-bulk-summary');

            if (!text) {
                $summary.empty();
                return;
            }

            $summary.html(
                '<div class="notice ' + (success ? 'notice-success' : 'notice-error') + ' is-dismissible"><p>' +
                this.escapeHtml(text) +
                '</p></div>'
            );
        },

        /**
         * Validate a formula for enum attribute usage.
         *
         * @param {Event} e Input event (optional).
         */
        validateFormula: function(e) {
            var self = this;
            var $formulaInput = e ? $(e.currentTarget) : $('#vva_default_formula');
            var formula = $formulaInput.val();

            if (!formula) {
                this.removeFormulaWarning($formulaInput);
                return;
            }

            // Get all attributes with their types.
            var enumAttrs = [];
            $('#wc-vva-attributes-rows .wc-vva-attribute-row').each(function() {
                var $row = $(this);
                var name = $row.find('.wc-vva-attr-name').val().trim();
                var type = $row.find('.wc-vva-attr-type').val() || 'number';

                if (name && type === 'enum') {
                    enumAttrs.push(name);
                }
            });

            // Check if any enum attributes are used in formula.
            var usedEnumAttrs = [];
            enumAttrs.forEach(function(attrName) {
                var regex = new RegExp('\\b' + attrName + '\\b');
                if (regex.test(formula)) {
                    usedEnumAttrs.push(attrName);
                }
            });

            if (usedEnumAttrs.length > 0) {
                var warningMsg = 'Warning: "' + usedEnumAttrs.join('", "') + '" ' +
                    (usedEnumAttrs.length === 1 ? 'is an enum and will be' : 'are enums and will be') +
                    ' treated as 0 in formulas.';
                this.showFormulaWarning($formulaInput, warningMsg);
            } else {
                this.removeFormulaWarning($formulaInput);
            }
        },

        /**
         * Show a warning message near the formula input.
         *
         * @param {jQuery} $input Formula input element.
         * @param {string} message Warning message.
         */
        showFormulaWarning: function($input, message) {
            var $wrapper = $input.parent();
            var $warning = $wrapper.find('.wc-vva-formula-warning');

            if ($warning.length === 0) {
                $warning = $('<span class="wc-vva-formula-warning"></span>');
                $input.after($warning);
            }

            $warning.text(message);
        },

        /**
         * Remove the formula warning.
         *
         * @param {jQuery} $input Formula input element.
         */
        removeFormulaWarning: function($input) {
            $input.parent().find('.wc-vva-formula-warning').remove();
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
