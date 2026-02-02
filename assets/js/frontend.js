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
         * Flag to track if exact price is being shown (prevents range from overwriting).
         */
        showingExactPrice: false,

        /**
         * Original SKU before virtual attribute modification.
         */
        originalSku: null,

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
            this.showingExactPrice = false; // Reset when variation changes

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

            // Let onVirtualAttributeChange handle price display.
            // It will show exact price if all selected, or range if not.
            this.onVirtualAttributeChange();
        },

        /**
         * Handle variation reset event.
         */
        onVariationReset: function() {
            this.currentVariationId = null;
            this.isPopulated = false;
            this.showingExactPrice = false;
            this.originalSku = null;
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
                var attrType = wc_vva_params.attribute_types[attrName] || 'number';

                // Clear existing options except the first (placeholder).
                $select.find('option:not(:first)').remove();

                // Add new options.
                $.each(attrValues, function(index, item) {
                    var optValue, optLabel;

                    if (attrType === 'enum' && typeof item === 'object' && item.value !== undefined) {
                        // Enum type with value:label pairs.
                        optValue = item.value;
                        optLabel = item.label;
                    } else {
                        // Number type or simple string.
                        optValue = typeof item === 'object' ? item.value : item;
                        optLabel = typeof item === 'object' ? item.label : item;
                    }

                    $select.append(
                        $('<option></option>').val(optValue).text(optLabel)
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
                // Show exact calculated price when all attributes are selected.
                this.showingExactPrice = true;
                this.updatePrice();
                this.updateSku();
            } else {
                this.disableAddToCart();
                // Show price range when not all attributes are selected.
                this.showingExactPrice = false;
                this.showVariationPriceRange();
                this.resetSku();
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
         * Shows the exact calculated price when all attributes are selected.
         */
        updatePrice: function() {
            if (!this.currentVariationId) {
                return;
            }

            var variationData = wc_vva_params.variation_data[this.currentVariationId];

            if (!variationData) {
                return;
            }

            // If no formula or formula is just "base", show base price.
            if (!variationData.formula || variationData.formula === 'base') {
                this.displayPrice(variationData.base_price);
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
            } else {
                // Fallback to base price if formula fails.
                this.displayPrice(variationData.base_price);
            }
        },

        /**
         * Show the price range for the current variation.
         * Calculates min/max based on numeric attribute bounds.
         */
        showVariationPriceRange: function() {
            // Don't show range if we're supposed to be showing exact price.
            if (this.showingExactPrice) {
                return;
            }

            if (!this.currentVariationId) {
                return;
            }

            var variationData = wc_vva_params.variation_data[this.currentVariationId];

            if (!variationData || !variationData.formula) {
                return;
            }

            // Calculate bounds for numeric attributes.
            var bounds = this.getNumericAttributeBounds(variationData.values);

            if ($.isEmptyObject(bounds)) {
                // No numeric attributes, just show base price.
                this.displayPrice(variationData.base_price);
                return;
            }

            // Calculate min and max prices.
            var minVariables = { base: variationData.base_price };
            var maxVariables = { base: variationData.base_price };

            for (var attrName in bounds) {
                minVariables[attrName] = bounds[attrName].min;
                maxVariables[attrName] = bounds[attrName].max;
            }

            var minPrice = this.evaluateFormula(variationData.formula, minVariables);
            var maxPrice = this.evaluateFormula(variationData.formula, maxVariables);

            if (minPrice === false) minPrice = variationData.base_price;
            if (maxPrice === false) maxPrice = variationData.base_price;

            // Ensure min <= max.
            var actualMin = Math.min(minPrice, maxPrice);
            var actualMax = Math.max(minPrice, maxPrice);

            if (actualMin === actualMax) {
                this.displayPrice(actualMin);
            } else {
                this.displayPriceRange(actualMin, actualMax);
            }
        },

        /**
         * Get numeric attribute bounds from variation values.
         *
         * @param {Object} values Attribute values object.
         * @return {Object} Bounds keyed by attribute name with min/max.
         */
        getNumericAttributeBounds: function(values) {
            var bounds = {};
            var attrTypes = wc_vva_params.attribute_types || {};

            for (var attrName in values) {
                var attrType = attrTypes[attrName] || 'number';

                // Only process numeric attributes.
                if (attrType !== 'number') {
                    continue;
                }

                var attrValues = values[attrName];
                var numericValues = [];

                for (var i = 0; i < attrValues.length; i++) {
                    var val = attrValues[i];
                    var numVal = parseFloat(val);
                    if (!isNaN(numVal)) {
                        numericValues.push(numVal);
                    }
                }

                if (numericValues.length > 0) {
                    bounds[attrName] = {
                        min: Math.min.apply(null, numericValues),
                        max: Math.max.apply(null, numericValues)
                    };
                }
            }

            return bounds;
        },

        /**
         * Display a price range.
         *
         * @param {number} min Minimum price.
         * @param {number} max Maximum price.
         */
        displayPriceRange: function(min, max) {
            var formattedMin = this.formatPrice(min);
            var formattedMax = this.formatPrice(max);

            var priceHtml = '<span class="woocommerce-Price-amount amount">' +
                            '<bdi>' + formattedMin + '</bdi>' +
                            '</span>' +
                            '<span class="wc-vva-price-separator"> – </span>' +
                            '<span class="woocommerce-Price-amount amount">' +
                            '<bdi>' + formattedMax + '</bdi>' +
                            '</span>';

            this.updatePriceElement(priceHtml, true);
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

            this.updatePriceElement(priceHtml, false);
        },

        /**
         * Update the price display element with HTML.
         *
         * @param {string} priceHtml The price HTML to display.
         * @param {boolean} isRange Whether this is a range display (true) or exact price (false).
         */
        updatePriceElement: function(priceHtml, isRange) {
            // Target the specific wrapper we added in PHP.
            var $vvaPrice = $('.wc-vva-computed-price');

            if ($vvaPrice.length) {
                // Update only our specific wrapper elements.
                $vvaPrice.each(function() {
                    $(this).html(priceHtml);
                });
            } else {
                // Fallback: if wrapper not found, try to find and wrap price elements.
                var $priceElements = $('.summary .price, .product .price').not('.cart_totals .price, .widget_shopping_cart .price');

                $priceElements.each(function() {
                    var $el = $(this);
                    // Skip if already has our wrapper.
                    if ($el.find('.wc-vva-computed-price').length) {
                        $el.find('.wc-vva-computed-price').html(priceHtml);
                    } else {
                        // Wrap content and update.
                        $el.html('<span class="wc-vva-computed-price">' + priceHtml + '</span>');
                    }
                });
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
        },

        /**
         * Update the displayed SKU based on template.
         */
        updateSku: function() {
            if (!this.currentVariationId) {
                return;
            }

            var variationData = wc_vva_params.variation_data[this.currentVariationId];

            if (!variationData) {
                return;
            }

            var computedSku = this.generateSku(variationData);

            if (computedSku) {
                this.displaySku(computedSku);
            }
        },

        /**
         * Generate computed SKU from template.
         *
         * @param {Object} variationData Variation data object.
         * @return {string} Generated SKU.
         */
        generateSku: function(variationData) {
            var template = variationData.sku_template;
            var baseSku = variationData.base_sku || '';

            // If no template, return base SKU.
            if (!template) {
                return baseSku;
            }

            var sku = template;

            // Replace {sku} placeholder with base SKU.
            sku = sku.replace(/\{sku\}/gi, baseSku);

            // Replace attribute placeholders with selected values.
            var self = this;
            this.$container.find('.wc-vva-select').each(function() {
                var $select = $(this);
                var attrName = $select.data('attribute-name');
                var value = $select.val() || '';

                // Replace {attribute_name} placeholder.
                var regex = new RegExp('\\{' + attrName + '\\}', 'gi');
                sku = sku.replace(regex, value);
            });

            return sku;
        },

        /**
         * Get the SKU element (supports both classic and block themes).
         *
         * @return {jQuery} SKU element.
         */
        getSkuElement: function() {
            // Try block-based SKU first, then classic selectors.
            var $sku = $('[data-block-name="woocommerce/product-sku"] .wp-block-woocommerce-product-sku__value');

            if (!$sku.length) {
                $sku = $('[data-block-name="woocommerce/product-sku"]');
            }

            if (!$sku.length) {
                $sku = $('.wp-block-woocommerce-product-sku .wc-block-components-product-sku');
            }

            if (!$sku.length) {
                $sku = $('.product_meta .sku, .sku_wrapper .sku');
            }

            return $sku;
        },

        /**
         * Display the computed SKU.
         *
         * @param {string} sku The SKU to display.
         */
        displaySku: function(sku) {
            var $skuElement = this.getSkuElement();

            if ($skuElement.length) {
                // Store original SKU for reset if not already stored.
                if (!this.originalSku) {
                    this.originalSku = $skuElement.first().text();
                }

                // For block elements, we need to find the text node or value span.
                var $valueSpan = $skuElement.find('.wp-block-woocommerce-product-sku__value');
                if ($valueSpan.length) {
                    $valueSpan.text(sku);
                } else {
                    // Update text content, preserving any prefix like "SKU: ".
                    var currentText = $skuElement.text();
                    var prefixMatch = currentText.match(/^(SKU:\s*)/i);
                    if (prefixMatch) {
                        $skuElement.text(prefixMatch[1] + sku);
                    } else {
                        $skuElement.text(sku);
                    }
                }
            }
        },

        /**
         * Reset SKU to variation's base SKU.
         */
        resetSku: function() {
            if (!this.currentVariationId) {
                return;
            }

            var variationData = wc_vva_params.variation_data[this.currentVariationId];

            if (variationData && variationData.base_sku) {
                var $skuElement = this.getSkuElement();
                if ($skuElement.length) {
                    var $valueSpan = $skuElement.find('.wp-block-woocommerce-product-sku__value');
                    if ($valueSpan.length) {
                        $valueSpan.text(variationData.base_sku);
                    } else {
                        var currentText = $skuElement.text();
                        var prefixMatch = currentText.match(/^(SKU:\s*)/i);
                        if (prefixMatch) {
                            $skuElement.text(prefixMatch[1] + variationData.base_sku);
                        } else {
                            $skuElement.text(variationData.base_sku);
                        }
                    }
                }
            }
        }
    };

    // Initialize when document is ready.
    $(document).ready(function() {
        WC_VVA_Frontend.init();
    });

})(jQuery);
