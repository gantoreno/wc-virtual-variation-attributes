# Virtual Variation Attributes for WooCommerce

## Overview

This plugin extends WooCommerce variable products with "virtual attributes" - additional selectable options that don't create physical variations but affect pricing and SKU generation dynamically.

**Use case example:** A print shop sells posters in different materials (glossy, matte) as variations. With this plugin, they can add width and height as virtual attributes with values like 12, 14, 16, 18, 20 inches. The price calculates dynamically using a formula like `base + (width * height * 0.02)` and the SKU becomes `POSTER-GLOSSY-12x16`.

## Architecture

```
wc-virtual-variation-attributes/
├── wc-virtual-variation-attributes.php   # Main plugin file, singleton pattern
├── includes/
│   ├── class-wc-vva-config.php           # Configuration resolver (inheritance logic)
│   ├── class-wc-vva-admin.php            # Admin UI (product tab, global settings page, bulk apply)
│   ├── class-wc-vva-frontend.php         # Product page rendering and JS data
│   ├── class-wc-vva-cart.php             # Cart item data, validation, unique keys
│   ├── class-wc-vva-price.php            # Formula-based price calculation & price range
│   ├── class-wc-vva-sku.php              # Dynamic SKU generation from templates
│   ├── class-wc-vva-order.php            # Order line item meta storage
│   └── class-wc-vva-import.php           # CSV importer mapping + VVA meta ingestion
├── assets/
│   ├── js/admin.js                       # Admin attribute row management, validation
│   ├── js/frontend.js                    # Dropdown population, price preview
│   ├── css/admin.css                     # Admin styles
│   └── css/frontend.css                  # Frontend styles
```

## Key Concepts

### Virtual Attributes (Product Level)
Stored in `_virtual_attributes_config` post meta as an array:
```php
[
    ['name' => 'width', 'label' => 'Width (inches)', 'type' => 'number'],
    ['name' => 'height', 'label' => 'Height (inches)', 'type' => 'number'],
    ['name' => 'finish', 'label' => 'Finish', 'type' => 'enum']
]
```

### Attribute Types
- **number** - Numeric values used in price formulas (e.g., 12, 14, 16)
- **enum** - Text options not used in calculations (e.g., glossy, matte)

Enum attributes support `value:label` format for different display vs stored values:
```
glossy:Glossy Finish, matte:Matte Finish, satin:Satin Finish
```
The label is shown in dropdowns, but the value is stored and submitted.

### Variation Settings (Per Variation)
Each variation stores:
- `_virtual_attributes_values` - Comma-separated values for each attribute (e.g., `['width' => '12, 14, 16', 'height' => '12, 14, 16']`)
- `_virtual_attributes_price_formula` - Math expression using `base` and attribute names (e.g., `base + (width * height * 0.02)`)
- `_virtual_attributes_sku_template` - Template string with optional filters (e.g., `{sku|left:4}-{width|pad:3:0}x{height}`)

### Global Settings (Site-Wide)
Global preferences are stored in the `wc_vva_global_settings` option with:
- `virtual_attributes`
- `default_values`
- `default_formula`
- `default_sku_template`

Admin location: **WooCommerce > Global Virtual Attributes**.

Bulk apply action copies the current global form values to all existing WooCommerce products in AJAX batches.

### Cart Item Data
Virtual attribute selections are stored in cart as:
```php
$cart_item['wc_vva'] = [
    'width' => ['label' => 'Width (inches)', 'value' => '16'],
    'height' => ['label' => 'Height (inches)', 'value' => '20']
];
```

## Data Flow

1. **Admin saves product** → Virtual attributes config saved to parent product
2. **Admin saves variation** → Values, formula, SKU template saved to variation
3. **Customer selects variation** → `found_variation` JS event triggers dropdown population
4. **Customer selects virtual attributes** → Price updates in real-time (JS formula evaluation)
5. **Add to cart** → Validation ensures all required attributes selected, data stored in cart
6. **Price calculation** → `woocommerce_before_calculate_totals` hook applies formula
7. **Order created** → Virtual attributes and computed SKU saved as order item meta

Global flow:
1. **Admin saves global settings** → Preferences saved to `wc_vva_global_settings`
2. **Admin clicks copy to all products** → AJAX batches update product metas for all products
3. **Progress UI updates** → Shows processed/total and summary

## WooCommerce Hooks Used

### Filters
- `woocommerce_product_data_tabs` - Add "Virtual Attributes" tab
- `woocommerce_add_cart_item_data` - Store selections in cart
- `woocommerce_add_to_cart_validation` - Validate selections
- `woocommerce_get_item_data` - Display in cart/checkout
- `woocommerce_cart_item_key` - Unique cart items per attribute combo
- `woocommerce_get_price_html` - Display price range for variable products
- `woocommerce_variable_price_html` - Display price range for variable products

### Actions
- `woocommerce_product_data_panels` - Render tab content
- `woocommerce_process_product_meta` - Save product config
- `woocommerce_product_after_variable_attributes` - Variation fields
- `woocommerce_save_product_variation` - Save variation settings
- `woocommerce_before_calculate_totals` - Apply calculated prices
- `woocommerce_checkout_create_order_line_item` - Save to order
- `admin_menu` - Register global settings page
- `admin_post_wc_vva_save_global_settings` - Save global settings form
- `wp_ajax_wc_vva_apply_global_settings_to_products` - Bulk apply global settings to all products
- `woocommerce_product_import_inserted_product_object` - Invalidate VVA price range cache after CSV import

### Import Hooks
- `woocommerce_csv_product_import_mapping_options` - Registers VVA CSV columns in importer mapping UI.
- `woocommerce_csv_product_import_mapping_default_columns` - Auto-maps machine headers.
- `woocommerce_product_import_pre_insert_product_object` - Applies parsed VVA CSV data to product/variation meta before save.

Supported machine headers:
- Parent rows: `vva_attributes_json`, `vva_default_values_json`, `vva_default_formula`, `vva_default_sku_template`
- Variation rows: `vva_values_json`, `vva_price_formula`, `vva_sku_template`

Import behavior notes:
- JSON parsing is strict (`json_decode`); invalid JSON for a field is ignored.
- Empty JSON (`""`) for JSON-backed fields is treated as an empty structure.
- Values JSON accepts arrays or comma-separated strings and is normalized to the plugin's stored comma-separated format.
- Parent definitions must include attribute names expected by variation overrides.

## Price Range Display

The plugin displays calculated price ranges on shop/archive pages and single product pages:
- **Before variation selected**: Shows global min/max across all variations
- **After variation selected, before all virtual attributes selected**: Shows variation-specific range
- **After all virtual attributes selected**: Shows exact calculated price

Price ranges are cached in `_vva_price_range_cache` post meta and invalidated when product/variation is saved.

The price is wrapped in `<span class="wc-vva-computed-price">` for reliable JavaScript targeting.

## Formula Parser

The `WC_VVA_Price::evaluate_formula()` method implements a secure recursive descent parser supporting:
- Operators: `+`, `-`, `*`, `/`
- Parentheses for grouping
- Decimal numbers
- Named variables (replaced before parsing)

**Security:** Only allows `[\d\+\-\*\/\(\)\.\s]` after variable substitution. No `eval()`.

## SKU Template Parser

The `WC_VVA_SKU::parse_template()` method supports variable replacement with optional pipe-based filters.

### Syntax
```
{variable}                    # Simple replacement
{variable|filter}             # With filter
{variable|filter:arg1:arg2}   # With filter arguments
{variable|filter1|filter2}    # Chained filters
```

### Available Filters
| Filter | PHP Equivalent | Arguments |
|--------|---------------|-----------|
| `substr` | `substr()` | `start`, `length` (supports negative) |
| `left` | `substr(0, n)` | `length` |
| `right` | `substr(-n)` | `length` |
| `upper` | `strtoupper()` | none |
| `lower` | `strtolower()` | none |
| `pad` | `str_pad()` | `length`, `char` (default: '0'), `dir` (left/right) |
| `trim` | `trim()` | none |

### Implementation
- Uses `preg_replace_callback()` with pattern `/\{([a-z_][a-z0-9_]*)(\|[^}]+)?\}/i`
- Filters are processed via `apply_filters()` → `apply_single_filter()`
- Whitelisted filters only - unknown filters return value unchanged
- No `eval()` - all operations use native PHP string functions

### AJAX Endpoint
SKU generation uses AJAX for frontend display to ensure PHP filters work:
- Action: `wc_vva_compute_sku`
- Receives: `variation_id`, `vva_data` (attribute values)
- Returns: `{ success: true, data: { sku: 'COMPUTED-SKU' } }`

The frontend JS calls this endpoint when all virtual attributes are selected.

## Testing Notes

### Manual Testing Checklist
1. Create variable product with at least one attribute/variation
2. Add virtual attributes in the "Virtual Attributes" tab
3. Configure values, formula, and SKU template per variation
4. Frontend: verify dropdowns appear after selecting variation
5. Verify price updates when virtual attributes change
6. Add to cart, verify cart displays attributes and computed price
7. Complete checkout, verify order shows attributes and computed SKU

### Edge Cases
- Non-numeric virtual attribute values (treated as 0 in formulas)
- Enum attributes used in formulas (treated as 0, admin shows warning)
- Empty formula (uses base price)
- Division by zero (handled, returns false)
- Missing attribute values for a variation (fields hidden)

### SKU Template Filter Testing
- Simple template: `{sku}-{width}x{height}` → `PROD123-12x16`
- Left filter: `{sku|left:4}` → `PROD`
- Right filter: `{sku|right:3}` → `123`
- Pad filter: `{width|pad:3:0}` → `012`
- Negative substr: `{sku|substr:0:-2}` → `PROD1`
- Chained filters: `{sku|left:4|upper}` → `PROD`
- Unknown filter: `{sku|unknown}` → value unchanged

### Admin Validation
- **Number type with non-numeric values**: Warning shown but save allowed
- **Enum attribute in formula**: Warning shown that it will be treated as 0
- All validation is non-blocking (warns but doesn't prevent save)
- **Bulk apply**: Uses confirm dialog + progress bar + completion summary on global settings page

## Development Notes

### Adding New Features
- New functionality should follow the existing class pattern
- Register new classes in the main plugin file's `init_classes()` method
- Use `wc_vva()` helper function to access plugin instance and sub-classes

### Constants
- `WC_VVA_VERSION` - Plugin version
- `WC_VVA_PLUGIN_FILE` - Main plugin file path
- `WC_VVA_PLUGIN_DIR` - Plugin directory path
- `WC_VVA_PLUGIN_URL` - Plugin URL

### HPOS Compatibility
Plugin declares High-Performance Order Storage compatibility via `FeaturesUtil::declare_compatibility()`.

## Potential Improvements

- [ ] Add REST API endpoints for headless/block themes
- [x] Support for attribute value labels different from values (enum type with `value:label` format)
- [x] SKU template filters for string manipulation (substr, pad, upper, lower, etc.)
- [ ] Conditional logic (show attribute B only if attribute A has certain value)
- [ ] Min/max validation for numeric inputs
- [ ] Import/export of virtual attribute configurations
- [ ] Unit tests
