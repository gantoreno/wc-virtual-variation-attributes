# Virtual Variation Attributes for WooCommerce

Extend WooCommerce product variations with virtual attributes that support formula-based pricing and dynamic SKU generation.

## What It Does

Standard WooCommerce variations create a separate product entry for each attribute combination. For products with many options (like custom sizes), this becomes unmanageable.

**Virtual Variation Attributes** lets you add extra selectable options to variations without creating exponential combinations. These virtual attributes can:

- Calculate prices using mathematical formulas
- Generate dynamic SKUs based on selections
- Display as dropdowns on the product page
- Persist through cart and checkout to order records

### Example Use Case

A print shop sells posters in 3 materials (Glossy, Matte, Canvas) - these are normal WooCommerce variations.

Each material can be ordered in custom sizes: 12", 14", 16", 18", 20", 24" for both width and height.

**Without this plugin:** 3 materials × 6 widths × 6 heights = 108 variations to manage.

**With this plugin:** 3 variations + virtual width/height attributes. Price formula: `base + (width * height * 0.02)`

## Requirements

- WordPress 5.8+
- WooCommerce 5.0+
- PHP 7.4+

## Installation

1. Download or clone this repository
2. Upload to `/wp-content/plugins/wc-virtual-variation-attributes/`
3. Activate the plugin through the WordPress Plugins menu

## Usage

### Global Settings (Site-Wide)

You can now define virtual attribute defaults globally from the WordPress sidebar:

1. Go to **WooCommerce > Global Virtual Attributes**
2. Configure:
   - Attributes list (name, label, type)
   - Default values per attribute
   - Default price formula
   - Default SKU template
3. Click **Save Global Preferences** to store site-wide defaults
4. Click **Copy to All Existing Products** to apply the current form values across all products
5. Confirm the action, then watch live progress and final summary

This bulk apply action updates product-level virtual attribute defaults for all existing products.

### Step 1: Define Virtual Attributes

1. Edit a **Variable Product**
2. Go to the **Virtual Attributes** tab in Product Data
3. Add attributes with a name (slug), label, and type:
   - Name: `width` | Label: `Width (inches)` | Type: `Number`
   - Name: `height` | Label: `Height (inches)` | Type: `Number`
   - Name: `finish` | Label: `Finish` | Type: `Enum`
4. Save the product

#### Attribute Types

- **Number**: Numeric values that can be used in price formulas (e.g., 12, 14, 16)
- **Enum**: Text options for selection only, not used in calculations (e.g., glossy, matte)

### Step 2: Configure Per Variation

1. Go to the **Variations** tab
2. Expand a variation
3. You'll see new fields under "Virtual Attributes":

**Attribute Values** (comma-separated):
```
Width: 12, 14, 16, 18, 20, 24
Height: 12, 14, 16, 18, 20, 24
Finish: glossy:Glossy Finish, matte:Matte Finish, satin:Satin
```

For enum attributes, you can use `value:label` format where:
- `value` is stored and submitted
- `label` is displayed to customers

If no colon is used, the value is used as both.

**Price Formula**:
```
base + (width * height * 0.02)
```
Available variables: `base` (variation price) and any virtual attribute names.

**SKU Template**:
```
{sku}-{width}x{height}
```
Available placeholders: `{sku}` (variation SKU) and `{attribute_name}`.

SKU templates also support **filters** for string manipulation. See [SKU Template Filters](#sku-template-filters) below.

4. Save the variation

### Step 3: Frontend Experience

When customers:
1. See a **price range** on the product page (calculated from min/max attribute values)
2. Select a variation (e.g., "Glossy")
3. Virtual attribute dropdowns appear
4. Price range updates to show variation-specific min/max
5. They select width and height
6. **Exact calculated price** displays when all attributes are selected
7. Add to cart includes all selections

### CSV Import (Parent + Variation JSON)

The plugin supports WooCommerce CSV import with dedicated machine headers:

- `vva_attributes_json`
- `vva_default_values_json`
- `vva_default_formula`
- `vva_default_sku_template`
- `vva_values_json`
- `vva_price_formula`
- `vva_sku_template`

Parent product row (defines attributes):

```json
vva_attributes_json: [{"name":"width","label":"Width","type":"number"},{"name":"height","label":"Height","type":"number"}]
vva_default_values_json: {"width":"12,14,16","height":"18,24,30"}
vva_default_formula: base + (width * height * 0.02)
vva_default_sku_template: {sku}-{width}x{height}
```

Variation row (sets variation overrides):

```json
vva_values_json: {"width":"12,14,16","height":"18,24,30"}
vva_price_formula: base + (width * height * 0.03)
vva_sku_template: {sku}-{width}x{height}
```

Notes:
- Parent must define attributes (`vva_attributes_json`) before variation overrides are meaningful.
- JSON arrays for values are also accepted and converted to comma-separated strings.
- Import updates VVA meta and invalidates VVA price range cache automatically.
- Invalid/empty JSON is ignored (existing values are left unchanged for that field).

## Formula Syntax

Formulas support standard mathematical operations:

| Operator | Description |
|----------|-------------|
| `+` | Addition |
| `-` | Subtraction |
| `*` | Multiplication |
| `/` | Division |
| `()` | Grouping |

### Examples

```
base + 10                           # Add flat fee
base * 1.5                          # 50% markup
base + (width * height * 0.02)      # Area-based pricing
(base + width + height) * 1.1       # Combined with markup
```

### Variables

- `base` - The variation's regular price
- Any **number-type** virtual attribute name - Replaced with the selected numeric value

**Note:** Enum-type attributes and non-numeric values are treated as `0` in formulas. The admin will show a warning if you use an enum attribute in a formula.

## SKU Template Filters

SKU templates support pipe-based filters for powerful string manipulation. Filters are applied using the syntax `{variable|filter:arg1:arg2}`.

### Available Filters

| Filter | Description | Example | Result |
|--------|-------------|---------|--------|
| `substr:start:length` | Extract substring | `{sku\|substr:0:4}` | First 4 chars |
| `left:length` | First N characters | `{sku\|left:4}` | First 4 chars |
| `right:length` | Last N characters | `{sku\|right:2}` | Last 2 chars |
| `upper` | Convert to uppercase | `{sku\|upper}` | UPPERCASE |
| `lower` | Convert to lowercase | `{sku\|lower}` | lowercase |
| `pad:length:char:dir` | Pad string | `{width\|pad:3:0}` | Zero-pad to 3 chars |
| `trim` | Remove whitespace | `{value\|trim}` | Trimmed string |

### Filter Examples

```
{sku}-{width}x{height}                    # Basic: PROD123-12x16
{sku|left:4}-{width|pad:3:0}              # First 4 + padded: PROD-012
{sku|upper}-{width}x{height}              # Uppercase: PROD123-12x16
{sku|substr:0:-2}                         # Remove last 2: PROD1
{width|pad:3:0}x{height|pad:3:0}          # Both padded: 012x016
```

### Chaining Filters

Filters can be chained with multiple pipes:
```
{sku|left:4|upper}                        # First 4 chars, then uppercase
{width|pad:3:0|upper}                     # Pad, then uppercase (for hex values)
```

### Substring Operations

The `substr` filter follows PHP's `substr()` behavior:
- `{sku|substr:2}` - Everything from position 2 onwards
- `{sku|substr:0:4}` - First 4 characters
- `{sku|substr:2:3}` - 3 characters starting at position 2
- `{sku|substr:0:-2}` - Everything except last 2 characters
- `{sku|substr:-3}` - Last 3 characters

## Cart & Order Data

Virtual attribute selections are:
- Displayed in the cart and checkout
- Saved to order line items
- Visible in admin order details
- Stored with computed SKU for fulfillment

## Compatibility

- **HPOS (High-Performance Order Storage)**: Fully compatible
- **Block Themes**: Works with classic product templates
- **Caching Plugins**: No known conflicts

## For Developers

### Accessing Plugin Data

```php
// Get virtual attributes config for a product (includes type field)
$attributes = wc_vva()->config->get_attributes_config($product_id);
// Returns: [['name' => 'width', 'label' => 'Width', 'type' => 'number'], ...]

// Get variation settings (with inheritance from product defaults)
$values = wc_vva()->config->get_values($variation_id);
$formula = wc_vva()->config->get_formula($variation_id);
$sku_template = wc_vva()->config->get_sku_template($variation_id);

// Get price range for a product
$range = wc_vva()->price->get_price_range($product_id);
// Returns: ['min' => 10.00, 'max' => 50.00] or false

// Access plugin classes
$price = wc_vva()->price->evaluate_formula($formula, $variables);
$sku = wc_vva()->sku->generate_sku_from_data($variation_id, $vva_data);

// Parse SKU template with filters
$replacements = ['sku' => 'PROD123', 'width' => '12', 'height' => '16'];
$result = wc_vva()->sku->parse_template('{sku|left:4}-{width}x{height}', $replacements);
// Returns: 'PROD-12x16'
```

### Order Item Meta

Virtual attribute data is stored on order line items:
- Individual attributes as visible meta (label => value)
- `_wc_vva_data` - Raw attribute data array
- `_wc_vva_computed_sku` - Generated SKU
- `_wc_vva_price_formula` - Formula used for price calculation

## FAQ

**Q: Can I use text values (not numbers) in formulas?**
A: Use the **Enum** type for text options. Enum values are treated as `0` in formulas (a warning is shown in admin). They work great for SKU templates and displaying options to customers.

**Q: How does the price range work?**
A: The plugin calculates min/max prices using the smallest and largest values of each number-type attribute. This range displays on shop pages and before all attributes are selected. Once all attributes are chosen, the exact price is shown.

**Q: What happens if I delete a virtual attribute?**
A: Existing cart items and orders retain their data. New orders won't have that attribute.

**Q: Can different variations have different virtual attributes?**
A: Virtual attributes are defined at the product level, but you can leave the values empty for specific variations to hide them.

**Q: Is there a limit to the number of virtual attributes?**
A: No hard limit, but consider UX with too many dropdowns.

**Q: Do CSV headers need special casing (camelCase, title case, etc.)?**
A: No. Use the machine headers exactly as documented (e.g., `vva_attributes_json`). WooCommerce can map other labels manually, but exact machine headers auto-map reliably.

## License

GPL v2 or later

## Contributing

Issues and pull requests welcome on GitHub.

## Changelog

### 1.2.0

- Added WooCommerce CSV import support for VVA machine headers.
- Added parent-row JSON import for VVA attributes/defaults/formula/template.
- Added variation-row JSON import for VVA values/formula/template overrides.
- Added importer mapping integration and automatic cache invalidation post-import.

### 1.1.0

- Added **WooCommerce > Global Virtual Attributes** admin page.
- Added global preference storage for virtual attributes, default values, formulas, and SKU templates.
- Added bulk copy flow to apply global settings to all existing products.
- Added confirm dialog, live progress bar, and completion summary for bulk apply.
