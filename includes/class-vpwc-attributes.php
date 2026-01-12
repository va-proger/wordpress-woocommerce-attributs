<?php
/**
 * Main plugin class
 *
 * @package VPWC_Attributes
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Main VPWC_Attributes class
 */
class VPWC_Attributes {

    /**
     * Plugin version
     *
     * @var string
     */
    const VERSION = '1.0.0';

    /**
     * Instance of this class
     *
     * @var VPWC_Attributes
     */
    private static $instance = null;

    /**
     * Get instance
     *
     * @return VPWC_Attributes
     */
    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Constructor
     */
    private function __construct() {
        $this->init();
    }

    /**
     * Initialize plugin
     */
    private function init() {
        // Check WooCommerce
        if (!function_exists('wc_get_attribute_taxonomies')) {
            add_action('admin_notices', [$this, 'woocommerce_missing_notice']);
            return;
        }

        // Load dependencies
        $this->load_dependencies();

        // Initialize components
        if (is_admin()) {
            VPWC_Attributes_Admin::get_instance();
        } else {
            VPWC_Attributes_Public::get_instance();
        }
    }

    /**
     * Load plugin dependencies
     */
    private function load_dependencies() {
        require_once plugin_dir_path(__FILE__) . 'class-vpwc-attributes-settings.php';
        require_once plugin_dir_path(dirname(__FILE__)) . 'admin/class-vpwc-attributes-admin.php';
        require_once plugin_dir_path(dirname(__FILE__)) . 'public/class-vpwc-attributes-public.php';
    }

    /**
     * WooCommerce missing notice
     */
    public function woocommerce_missing_notice() {
        ?>
        <div class="notice notice-error">
            <p><?php echo esc_html__('VPWC Attribute Display Settings требует установленного и активированного плагина WooCommerce.', 'vpwc-attributes'); ?></p>
        </div>
        <?php
    }
}

