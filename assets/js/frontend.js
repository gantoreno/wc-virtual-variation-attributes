/**
 * Frontend JavaScript for Virtual Variation Attributes.
 *
 * @package WC_Virtual_Variation_Attributes
 */

(function($) {
    'use strict';

    var WC_VVA_Frontend = {
        /**
         * Current variation ID.
         */
        currentVariationId: null,

        /**
         * Flag to track if dropdowns are populated.
         */
        isPopulated: false,

        /**
         * Initialize.
         */
        init: function() {
            if (typeof wc_vva_params === 'undefined') {
                return;
            }

            this.$form = $('form.variations_form');
            this.$container = $('.wc-vva-virtual-attributes');
            this.$addToCartButton = this.$form.find('.single_add_to_cart_button');

            if (!this.$form.length || !this.$container.length) {
                return;
            }

            this.bindEvents();
        },

        /**
         * Bind event handlers.
         */
        bindEvents: function() {
            var self = this;

            // Listen for variation found/reset.
            this.$form.on('found_variation', function(event, variation) {
                self.onVariationFound(variation);
            });

            this.$form.on('reset_data', function() {
                // Only reset if no variation is currently selected
                var wcSelectValue = self.$form.find('.variations select').first().val();
                if (!wcSelectValue || wcSelectValue === '') {
                    self.onVariationReset();
                }
            });

            // Also listen on the variation form for show_variation (alternative event)
            this.$form.on('show_variation', function(event, variation, purchasable) {
                if (variation && variation.variation_id) {
                    self.onVariationFound(variation);
                }
            });

            // Fallback: listen to WooCommerce's variation input change
            this.$form.on('change', '.variations select:not(.wc-vva-select)', function() {
                setTimeout(function() {
                    var $input = self.$form.find('input.variation_id, input[name="variation_id"]');
                    var variationId = $input.val();

                    // If WooCommerce set the value, use it
                    if (variationId && variationId !== '0' && variationId !== '') {
                        var newVariationId = parseInt(variationId, 10);
                        if (self.currentVariationId !== newVariationId) {
                            var variation = { variation_id: newVariationId };
                            self.onVariationFound(variation);
                        }
                        return;
                    }

                    // Otherwise, manually match the variation
                    var matchedVariation = self.findMatchingVariation();
                    if (matchedVariation) {
                        // Set the variation_id input so WooCommerce accepts the add to cart
                        var $variationInput = self.$form.find('input.variation_id, input[name="variation_id"]');
                        $variationInput.val(matchedVariation.variation_id);

                        if (self.currentVariationId !== matchedVariation.variation_id) {
                            self.onVariationFound(matchedVariation);
                        }
                    }
                }, 300);
            });

            // Listen for virtual attribute changes.
            // Stop propagation to prevent WooCommerce from seeing this as a form change
            this.$container.on('change click focus', '.wc-vva-select', function(e) {
                e.stopPropagation();
            });

            this.$container.on('change', '.wc-vva-select', function(e) {
                self.onVirtualAttributeChange();
            });
        },

        /**
         * Find matching variation based on selected attributes.
         *
         * @return {Object|null} Matching variation or null.
         */
        findMatchingVariation: function() {
            var variations = this.$form.data('product_variations');

            if (!variations || !variations.length) {
                return null;
            }

            // Get selected attributes
            var selectedAttrs = {};
            this.$form.find('.variations select').each(function() {
                var $select = $(this);
                var attrName = $select.data('attribute_name') || $select.attr('name');
                var value = $select.val();
                if (value) {
                    selectedAttrs[attrName] = value;
                }
            });

            // Find matching variation
            for (var i = 0; i < variations.length; i++) {
                var variation = variations[i];
                var isMatch = true;

                for (var attrName in selectedAttrs) {
                    var selectedValue = selectedAttrs[attrName];
                    var variationValue = variation.attributes[attrName];

                    // Empty string in variation means "any"
                    if (variationValue !== '' && variationValue !== selectedValue) {
                        isMatch = false;
                        break;
                    }
                }

                if (isMatch) {
                    return variation;
                }
            }

            return null;
        },

        /**
         * Handle variation found event.
         *
         * @param {Object} variation Variation data.
         */
        onVariationFound: function(variation) {
            var newVariationId = variation.variation_id;

            // Skip if we're already showing this variation with populated dropdowns
            if (this.currentVariationId === newVariationId && this.isPopulated) {
                return;
            }

            this.currentVariationId = newVariationId;

            var variationData = wc_vva_params.variation_data[this.currentVariationId];

            if (!variationData) {
                this.$container.hide();
                this.enableAddToCart();
                return;
            }

            if ($.isEmptyObject(variationData.values)) {
                this.$container.hide();
                this.enableAddToCart();
                return;
            }

            // Populate dropdowns with values for this variation.
            this.populateDropdowns(variationData.values);

            // Show the container.
            this.$container.show();

            // Check if all are selected.
            this.onVirtualAttributeChange();
        },

        /**
         * Handle variation reset event.
         */
        onVariationReset: function() {
            this.currentVariationId = null;
            this.isPopulated = false;
            this.$container.hide();
            this.resetDropdowns();
        },

        /**
         * Populate dropdowns with values for selected variation.
         *
         * @param {Object} values Attribute values object.
         */
        populateDropdowns: function(values) {
            var self = this;

            this.$container.find('.wc-vva-select').each(function() {
                var $select = $(this);
                var attrName = $select.data('attribute-name');
                var attrValues = values[attrName] || [];

                // Clear existing options except the first (placeholder).
                $select.find('option:not(:first)').remove();

                // Add new options.
                $.each(attrValues, function(index, value) {
                    $select.append(
                        $('<option></option>').val(value).text(value)
                    );
                });

                // Reset selection.
                $select.val('');
            });

            this.isPopulated = true;
        },

        /**
         * Reset all dropdowns.
         */
        resetDropdowns: function() {
            this.$container.find('.wc-vva-select').each(function() {
                var $select = $(this);
                $select.find('option:not(:first)').remove();
                $select.val('');
            });
        },

        /**
         * Handle virtual attribute change.
         */
        onVirtualAttributeChange: function() {
            var allSelected = this.checkAllSelected();

            if (allSelected) {
                this.enableAddToCart();
                this.updatePrice();
            } else {
                this.disableAddToCart();
            }
        },

        /**
         * Check if all virtual attributes are selected.
         *
         * @return {boolean} True if all selected.
         */
        checkAllSelected: function() {
            var allSelected = true;

            this.$container.find('.wc-vva-select').each(function() {
                var $select = $(this);
                // Only check selects that have options (are configured for this variation).
                if ($select.find('option').length > 1 && !$select.val()) {
                    allSelected = false;
                    return false; // Break loop.
                }
            });

            return allSelected;
        },

        /**
         * Enable the add to cart button.
         */
        enableAddToCart: function() {
            this.$addToCartButton
                .removeClass('disabled wc-variation-selection-needed')
                .prop('disabled', false);
        },

        /**
         * Disable the add to cart button.
         */
        disableAddToCart: function() {
            this.$addToCartButton
                .addClass('disabled wc-variation-selection-needed')
                .prop('disabled', true);
        },

        /**
         * Update the displayed price based on formula.
         */
        updatePrice: function() {
            if (!this.currentVariationId) {
                return;
            }

            var variationData = wc_vva_params.variation_data[this.currentVariationId];

            if (!variationData || !variationData.formula) {
                return;
            }

            // Gather variable values.
            var variables = {
                base: variationData.base_price
            };

            this.$container.find('.wc-vva-select').each(function() {
                var $select = $(this);
                var attrName = $select.data('attribute-name');
                var value = $select.val();

                // Try to parse as number.
                var numValue = parseFloat(value);
                variables[attrName] = isNaN(numValue) ? 0 : numValue;
            });

            // Evaluate formula.
            var calculatedPrice = this.evaluateFormula(variationData.formula, variables);

            if (calculatedPrice !== false && calculatedPrice >= 0) {
                this.displayPrice(calculatedPrice);
            }
        },

        /**
         * Evaluate a mathematical formula with variables.
         *
         * @param {string} formula   The formula string.
         * @param {Object} variables Variable name-value pairs.
         * @return {number|false} Calculated result or false on error.
         */
        evaluateFormula: function(formula, variables) {
            var expression = formula;

            // Sort variable names by length descending to avoid partial replacements.
            var sortedNames = Object.keys(variables).sort(function(a, b) {
                return b.length - a.length;
            });

            // Replace variable names with values.
            for (var i = 0; i < sortedNames.length; i++) {
                var name = sortedNames[i];
                var value = variables[name];
                var regex = new RegExp('\\b' + name + '\\b', 'g');
                expression = expression.replace(regex, String(value));
            }

            // Validate expression contains only safe characters.
            if (!/^[\d\+\-\*\/\(\)\.\s]+$/.test(expression)) {
                return false;
            }

            try {
                // Use Function constructor instead of eval for slightly better safety.
                var result = new Function('return ' + expression)();
                return typeof result === 'number' && isFinite(result) ? result : false;
            } catch (e) {
                return false;
            }
        },

        /**
         * Display the calculated price.
         *
         * @param {number} price Calculated price.
         */
        displayPrice: function(price) {
            var formattedPrice = this.formatPrice(price);

            var priceHtml = '<span class="woocommerce-Price-amount amount">' +
                            '<bdi>' + formattedPrice + '</bdi>' +
                            '</span>';

            // Try multiple selectors for the price display
            var $priceElement = this.$form.find('.woocommerce-variation-price .price');

            if (!$priceElement.length) {
                $priceElement = this.$form.find('.woocommerce-variation-price');
            }

            if (!$priceElement.length) {
                $priceElement = this.$form.find('.single_variation_wrap .price');
            }

            if (!$priceElement.length) {
                $priceElement = this.$form.find('.price').first();
            }

            if ($priceElement.length) {
                $priceElement.html(priceHtml);
            } else {
                // Try outside the form - in the product summary
                $priceElement = $('.summary .price, .product .price, .woocommerce-variation-price').first();
                if ($priceElement.length) {
                    $priceElement.html(priceHtml);
                }
            }
        },

        /**
         * Format a price according to WooCommerce settings.
         *
         * @param {number} price Price to format.
         * @return {string} Formatted price.
         */
        formatPrice: function(price) {
            var params = wc_vva_params;
            var priceStr = price.toFixed(params.decimals);

            // Add thousand separators.
            var parts = priceStr.split('.');
            parts[0] = parts[0].replace(/\B(?=(\d{3})+(?!\d))/g, params.thousand_separator);

            if (parts.length > 1) {
                priceStr = parts[0] + params.decimal_separator + parts[1];
            } else {
                priceStr = parts[0];
            }

            // Apply price format.
            var formatted = params.price_format
                .replace('%1$s', '<span class="woocommerce-Price-currencySymbol">' + params.currency_symbol + '</span>')
                .replace('%2$s', priceStr);

            return formatted;
        }
    };

    // Initialize when document is ready.
    $(document).ready(function() {
        WC_VVA_Frontend.init();
    });

})(jQuery);
