<?php
/**
 * Plugin Name: Virtual Variation Attributes
 * Plugin URI: https://example.com/wc-virtual-variation-attributes
 * Description: Extends WooCommerce product variations with virtual attributes for formula-based pricing and dynamic SKU generation.
 * Version: 1.2.0
 * Author: Your Name
 * Author URI: https://example.com
 * Text Domain: wc-virtual-variation-attributes
 * Domain Path: /languages
 * Requires at least: 5.8
 * Requires PHP: 7.4
 * WC requires at least: 5.0
 * WC tested up to: 8.0
 *
 * @package WC_Virtual_Variation_Attributes
 */

defined( 'ABSPATH' ) || exit;

// Define plugin constants.
define( 'WC_VVA_VERSION', '1.2.0' );
define( 'WC_VVA_PLUGIN_FILE', __FILE__ );
define( 'WC_VVA_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'WC_VVA_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

/**
 * Main plugin class.
 */
final class WC_Virtual_Variation_Attributes {

    /**
     * Single instance of the class.
     *
     * @var WC_Virtual_Variation_Attributes
     */
    private static $instance = null;

    /**
     * Admin instance.
     *
     * @var WC_VVA_Admin
     */
    public $admin;

    /**
     * Frontend instance.
     *
     * @var WC_VVA_Frontend
     */
    public $frontend;

    /**
     * Cart instance.
     *
     * @var WC_VVA_Cart
     */
    public $cart;

    /**
     * Price instance.
     *
     * @var WC_VVA_Price
     */
    public $price;

    /**
     * SKU instance.
     *
     * @var WC_VVA_SKU
     */
    public $sku;

    /**
     * Order instance.
     *
     * @var WC_VVA_Order
     */
    public $order;

    /**
     * Import instance.
     *
     * @var WC_VVA_Import
     */
    public $import;

    /**
     * Config instance.
     *
     * @var WC_VVA_Config
     */
    public $config;

    /**
     * Get single instance of the class.
     *
     * @return WC_Virtual_Variation_Attributes
     */
    public static function instance() {
        if ( is_null( self::$instance ) ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Constructor.
     */
    private function __construct() {
        $this->init_hooks();
    }

    /**
     * Initialize hooks.
     */
    private function init_hooks() {
        add_action( 'plugins_loaded', array( $this, 'init' ) );
        add_action( 'before_woocommerce_init', array( $this, 'declare_hpos_compatibility' ) );
    }

    /**
     * Initialize plugin after plugins are loaded.
     */
    public function init() {
        // Check if WooCommerce is active.
        if ( ! class_exists( 'WooCommerce' ) ) {
            add_action( 'admin_notices', array( $this, 'woocommerce_missing_notice' ) );
            return;
        }

        // Load text domain.
        load_plugin_textdomain( 'wc-virtual-variation-attributes', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );

        // Include required files.
        $this->includes();

        // Initialize classes.
        $this->init_classes();
    }

    /**
     * Declare HPOS compatibility.
     */
    public function declare_hpos_compatibility() {
        if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
            \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
        }
    }

    /**
     * Include required files.
     */
    private function includes() {
        require_once WC_VVA_PLUGIN_DIR . 'includes/class-wc-vva-config.php';
        require_once WC_VVA_PLUGIN_DIR . 'includes/class-wc-vva-admin.php';
        require_once WC_VVA_PLUGIN_DIR . 'includes/class-wc-vva-frontend.php';
        require_once WC_VVA_PLUGIN_DIR . 'includes/class-wc-vva-cart.php';
        require_once WC_VVA_PLUGIN_DIR . 'includes/class-wc-vva-price.php';
        require_once WC_VVA_PLUGIN_DIR . 'includes/class-wc-vva-sku.php';
        require_once WC_VVA_PLUGIN_DIR . 'includes/class-wc-vva-order.php';
        require_once WC_VVA_PLUGIN_DIR . 'includes/class-wc-vva-import.php';
    }

    /**
     * Initialize classes.
     */
    private function init_classes() {
        $this->config   = new WC_VVA_Config();
        $this->admin    = new WC_VVA_Admin();
        $this->frontend = new WC_VVA_Frontend();
        $this->cart     = new WC_VVA_Cart();
        $this->price    = new WC_VVA_Price();
        $this->sku      = new WC_VVA_SKU();
        $this->order    = new WC_VVA_Order();
        $this->import   = new WC_VVA_Import();
    }

    /**
     * WooCommerce missing notice.
     */
    public function woocommerce_missing_notice() {
        ?>
        <div class="notice notice-error">
            <p><?php esc_html_e( 'Virtual Variation Attributes requires WooCommerce to be installed and active.', 'wc-virtual-variation-attributes' ); ?></p>
        </div>
        <?php
    }
}

/**
 * Returns the main instance of WC_Virtual_Variation_Attributes.
 *
 * @return WC_Virtual_Variation_Attributes
 */
function wc_vva() {
    return WC_Virtual_Variation_Attributes::instance();
}

// Initialize the plugin.
wc_vva();
