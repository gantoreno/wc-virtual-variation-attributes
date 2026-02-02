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

### Step 1: Define Virtual Attributes

1. Edit a **Variable Product**
2. Go to the **Virtual Attributes** tab in Product Data
3. Add attributes with a name (slug) and label:
   - Name: `width` | Label: `Width (inches)`
   - Name: `height` | Label: `Height (inches)`
4. Save the product

### Step 2: Configure Per Variation

1. Go to the **Variations** tab
2. Expand a variation
3. You'll see new fields under "Virtual Attributes":

**Attribute Values** (comma-separated):
```
Width: 12, 14, 16, 18, 20, 24
Height: 12, 14, 16, 18, 20, 24
```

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

4. Save the variation

### Step 3: Frontend Experience

When customers:
1. Select a variation (e.g., "Glossy")
2. Virtual attribute dropdowns appear
3. They select width and height
4. Price updates in real-time
5. Add to cart includes all selections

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
- Any virtual attribute name - Replaced with the selected numeric value

Non-numeric attribute values are treated as `0` in formulas.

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
// Get virtual attributes config for a product
$attributes = get_post_meta($product_id, '_virtual_attributes_config', true);

// Get variation settings
$values = get_post_meta($variation_id, '_virtual_attributes_values', true);
$formula = get_post_meta($variation_id, '_virtual_attributes_price_formula', true);
$sku_template = get_post_meta($variation_id, '_virtual_attributes_sku_template', true);

// Access plugin classes
$price = wc_vva()->price->evaluate_formula($formula, $variables);
$sku = wc_vva()->sku->generate_sku_from_data($variation_id, $vva_data);
```

### Order Item Meta

Virtual attribute data is stored on order line items:
- Individual attributes as visible meta (label => value)
- `_wc_vva_data` - Raw attribute data array
- `_wc_vva_computed_sku` - Generated SKU
- `_wc_vva_price_formula` - Formula used for price calculation

## FAQ

**Q: Can I use text values (not numbers) in formulas?**
A: Text values are treated as `0` in formulas. Use them for SKU templates instead.

**Q: What happens if I delete a virtual attribute?**
A: Existing cart items and orders retain their data. New orders won't have that attribute.

**Q: Can different variations have different virtual attributes?**
A: Virtual attributes are defined at the product level, but you can leave the values empty for specific variations to hide them.

**Q: Is there a limit to the number of virtual attributes?**
A: No hard limit, but consider UX with too many dropdowns.

## License

GPL v2 or later

## Contributing

Issues and pull requests welcome on GitHub.
