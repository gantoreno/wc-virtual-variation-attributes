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
            });
        },

        /**
         * Handle variations loaded event.
         */
        onVariationsLoaded: function() {
            // Variations panel has been reloaded, our fields should be there.
            // This is useful for debugging or additional initialization.
        }
    };

    // Initialize when document is ready.
    $(document).ready(function() {
        WC_VVA_Admin.init();
    });

})(jQuery);
