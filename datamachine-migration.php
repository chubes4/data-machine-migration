<?php
/**
 * Plugin Name: Data Machine Migration
 * Plugin URI: https://chubes.net/datamachine-migration
 * Description: Migration tool to convert Data Machine dm_ prefixes to datamachine_ prefixes for WordPress repository compliance.
 * Version: 1.0.0
 * Author: Chris Huber
 * Author URI: https://chubes.net
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: datamachine-migration
 * Requires at least: 5.0
  * Tested up to: 6.8
 * Requires PHP: 7.4
 *
 * @package DataMachineMigration
 */

if (!defined('ABSPATH')) {
    exit;
}

// Define constants
define('DATAMACHINE_MIGRATION_VERSION', '1.0.0');
define('DATAMACHINE_MIGRATION_PATH', plugin_dir_path(__FILE__));
define('DATAMACHINE_MIGRATION_URL', plugin_dir_url(__FILE__));

// Autoloader for plugin classes
spl_autoload_register(function ($class_name) {
    if (strpos($class_name, 'DataMachineMigration\\') === 0) {
        $class_name = str_replace('DataMachineMigration\\', '', $class_name);

        // Convert PascalCase to kebab-case
        $file_name = strtolower(preg_replace('/([a-z])([A-Z])/', '$1-$2', $class_name));
        $file_name = 'class-' . str_replace('_', '-', $file_name) . '.php';
        $file_path = DATAMACHINE_MIGRATION_PATH . 'includes/' . $file_name;

        if (file_exists($file_path)) {
            require_once $file_path;
        }
    }
});

// Initialize the plugin
function data_machine_migration_init() {
    // Load text domain
    load_plugin_textdomain(
        'datamachine-migration',
        false,
        dirname(plugin_basename(__FILE__)) . '/languages'
    );

    // Initialize admin interface if in admin
    if (is_admin()) {
        new DataMachineMigration\Admin_Interface();
    }
}
add_action('plugins_loaded', 'data_machine_migration_init');

// Activation hook
register_activation_hook(__FILE__, function() {
    // Create migration status option
    add_option('data_machine_migration_status', [
        'version' => DATAMACHINE_MIGRATION_VERSION,
        'installed' => current_time('mysql'),
        'migration_completed' => false,
        'steps_completed' => []
    ]);
});

// Deactivation hook
register_deactivation_hook(__FILE__, function() {
    // Cleanup can be added here if needed
});