<?php
/**
 * Plugin Name: VPWC Attribute Display Settings
 * Plugin URI: https://github.com/yourusername/vpwc-attributes-display
 * Description: Управление выводом атрибутов WooCommerce (листинг/детальная/фильтр) из админки.
 * Version: 1.0.0
 * Author: VP
 * Author URI: https://example.com
 * Requires at least: 5.0
 * Requires PHP: 7.4
 * Tested up to: 6.4
 * Requires Plugins: woocommerce
 * Text Domain: vpwc-attributes
 * Domain Path: /languages
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 *
 * @package VPWC_Attributes
 */

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly.
}

// Define plugin constants
define('VPWC_ATTRIBUTES_VERSION', '1.0.0');
define('VPWC_ATTRIBUTES_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('VPWC_ATTRIBUTES_PLUGIN_URL', plugin_dir_url(__FILE__));
define('VPWC_ATTRIBUTES_PLUGIN_BASENAME', plugin_basename(__FILE__));

/**
 * Load plugin text domain
 */
function vpwc_attributes_load_textdomain() {
    load_plugin_textdomain(
        'vpwc-attributes',
        false,
        dirname(VPWC_ATTRIBUTES_PLUGIN_BASENAME) . '/languages'
    );
}
add_action('plugins_loaded', 'vpwc_attributes_load_textdomain', 5);

/**
 * Main plugin initialization
 */
function vpwc_attributes_init() {
    // Load main plugin class
    require_once VPWC_ATTRIBUTES_PLUGIN_DIR . 'includes/class-vpwc-attributes.php';

    // Initialize plugin
    VPWC_Attributes::get_instance();
}
add_action('plugins_loaded', 'vpwc_attributes_init', 10);
