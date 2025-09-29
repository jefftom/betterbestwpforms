<?php
/**
 * Plugin Name: WP BetterForms
 * Plugin URI: https://wpbetterforms.com
 * Description: Next-generation WordPress form plugin with superior performance, visual styling, and developer-first extensibility. Optimized for shared hosting.
 * Version: 1.0.0
 * Author: WP BetterForms Team
 * Author URI: https://wpbetterforms.com
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: wp-betterforms
 * Domain Path: /languages
 * Requires at least: 6.1
 * Requires PHP: 7.4
 * 
 * @package WPBetterForms
 */

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// Define plugin constants
define( 'WPBF_VERSION', '1.0.0' );
define( 'WPBF_PLUGIN_FILE', __FILE__ );
define( 'WPBF_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'WPBF_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'WPBF_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );
define( 'WPBF_DB_VERSION', '1.0.0' );
define( 'WPBF_MIN_PHP', '7.4' );
define( 'WPBF_MIN_WP', '6.1' );

// PHP 7.4 compatibility polyfills
if ( ! function_exists( 'str_contains' ) ) {
    function str_contains( $haystack, $needle ) {
        return $needle !== '' && strpos( $haystack, $needle ) !== false;
    }
}

if ( ! function_exists( 'str_starts_with' ) ) {
    function str_starts_with( $haystack, $needle ) {
        return strpos( $haystack, $needle ) === 0;
    }
}

if ( ! function_exists( 'str_ends_with' ) ) {
    function str_ends_with( $haystack, $needle ) {
        $length = strlen( $needle );
        return $length > 0 ? substr( $haystack, -$length ) === $needle : true;
    }
}

/**
 * Check plugin requirements
 *
 * @return bool|WP_Error True if requirements met, WP_Error otherwise
 */
function wpbf_check_requirements() {
    $errors = [];
    
    // Check PHP version
    if ( version_compare( PHP_VERSION, WPBF_MIN_PHP, '<' ) ) {
        $errors[] = sprintf(
            /* translators: 1: Current PHP version, 2: Required PHP version */
            __( 'WP BetterForms requires PHP %2$s or higher. Your server is running PHP %1$s.', 'wp-betterforms' ),
            PHP_VERSION,
            WPBF_MIN_PHP
        );
    }
    
    // Check WordPress version
    global $wp_version;
    if ( version_compare( $wp_version, WPBF_MIN_WP, '<' ) ) {
        $errors[] = sprintf(
            /* translators: 1: Current WordPress version, 2: Required WordPress version */
            __( 'WP BetterForms requires WordPress %2$s or higher. You are running WordPress %1$s.', 'wp-betterforms' ),
            $wp_version,
            WPBF_MIN_WP
        );
    }
    
    // Check required PHP extensions
    $required_extensions = [ 'json', 'mysqli' ];
    foreach ( $required_extensions as $ext ) {
        if ( ! extension_loaded( $ext ) ) {
            $errors[] = sprintf(
                /* translators: %s: PHP extension name */
                __( 'WP BetterForms requires the PHP %s extension to be installed.', 'wp-betterforms' ),
                $ext
            );
        }
    }
    
    // Check memory limit (recommend at least 64M for shared hosting)
    $memory_limit = ini_get( 'memory_limit' );
    if ( $memory_limit ) {
        $memory_bytes = wp_convert_hr_to_bytes( $memory_limit );
        $minimum_memory = 64 * 1024 * 1024; // 64MB
        
        if ( $memory_bytes < $minimum_memory ) {
            $errors[] = sprintf(
                /* translators: 1: Current memory limit, 2: Recommended memory limit */
                __( 'WP BetterForms recommends at least %2$s of memory. Your server has %1$s.', 'wp-betterforms' ),
                $memory_limit,
                '64M'
            );
        }
    }
    
    return empty( $errors ) ? true : new WP_Error( 'wpbf_requirements', implode( '<br>', $errors ) );
}

/**
 * Plugin activation hook
 */
function wpbf_activate() {
    // Check requirements
    $requirements = wpbf_check_requirements();
    if ( is_wp_error( $requirements ) ) {
        wp_die( 
            esc_html( $requirements->get_error_message() ),
            esc_html__( 'Plugin Activation Error', 'wp-betterforms' ),
            [ 'back_link' => true ]
        );
    }
    
    // Load installer class
    require_once WPBF_PLUGIN_DIR . 'includes/class-wpbf-installer.php';
    
    // Run installation
    $installer = new WPBF_Installer();
    $installer->install();
    
    // Schedule cron events
    if ( ! wp_next_scheduled( 'wpbf_daily_maintenance' ) ) {
        wp_schedule_event( time() + DAY_IN_SECONDS, 'daily', 'wpbf_daily_maintenance' );
    }
    
    // Set activation flag for welcome redirect
    set_transient( 'wpbf_activation_redirect', true, 30 );
}
register_activation_hook( __FILE__, 'wpbf_activate' );

/**
 * Plugin deactivation hook
 */
function wpbf_deactivate() {
    // Unschedule cron events
    $timestamp = wp_next_scheduled( 'wpbf_daily_maintenance' );
    if ( $timestamp ) {
        wp_unschedule_event( $timestamp, 'wpbf_daily_maintenance' );
    }
    
    // Clear any background processing
    delete_transient( 'wpbf_processing_queue' );
    
    // Flush rewrite rules
    flush_rewrite_rules();
}
register_deactivation_hook( __FILE__, 'wpbf_deactivate' );

/**
 * Load autoloader
 */
function wpbf_autoloader() {
    // Check for vendor autoload first (if composer packages are bundled)
    if ( file_exists( WPBF_PLUGIN_DIR . 'vendor/autoload.php' ) ) {
        require_once WPBF_PLUGIN_DIR . 'vendor/autoload.php';
    }
    
    // Load our PSR-4 autoloader
    require_once WPBF_PLUGIN_DIR . 'includes/class-wpbf-autoloader.php';
    
    // Register autoloader
    WPBF_Autoloader::register();
}

/**
 * Initialize plugin
 */
function wpbf_init_plugin() {
    // Check requirements on each page load
    $requirements = wpbf_check_requirements();
    if ( is_wp_error( $requirements ) ) {
        add_action( 'admin_notices', function() use ( $requirements ) {
            ?>
            <div class="notice notice-error">
                <p><?php echo wp_kses_post( $requirements->get_error_message() ); ?></p>
            </div>
            <?php
        });
        
        // Deactivate plugin if requirements not met
        require_once ABSPATH . 'wp-admin/includes/plugin.php';
        deactivate_plugins( WPBF_PLUGIN_BASENAME );
        
        return;
    }
    
    // Load autoloader
    wpbf_autoloader();
    
    // Initialize main plugin class
    require_once WPBF_PLUGIN_DIR . 'includes/class-wpbf-core.php';
    
    // Get plugin instance
    $plugin = WPBF_Core::get_instance();
    
    // Initialize based on context
    if ( is_admin() ) {
        $plugin->init_admin();
    } else {
        $plugin->init_frontend();
    }
    
    // Always initialize REST API
    if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
        $plugin->init_rest_api();
    }
    
    // Initialize CLI if available
    if ( defined( 'WP_CLI' ) && WP_CLI ) {
        $plugin->init_cli();
    }
}
add_action( 'plugins_loaded', 'wpbf_init_plugin', 10 );

/**
 * Load plugin text domain
 */
function wpbf_load_textdomain() {
    load_plugin_textdomain(
        'wp-betterforms',
        false,
        dirname( WPBF_PLUGIN_BASENAME ) . '/languages'
    );
}
add_action( 'init', 'wpbf_load_textdomain' );

/**
 * Admin notice for successful activation
 */
function wpbf_activation_notice() {
    if ( get_transient( 'wpbf_activation_redirect' ) ) {
        delete_transient( 'wpbf_activation_redirect' );
        
        if ( ! isset( $_GET['activate-multi'] ) ) {
            wp_safe_redirect( admin_url( 'admin.php?page=wpbf-welcome' ) );
            exit;
        }
    }
}
add_action( 'admin_init', 'wpbf_activation_notice' );BetterForms\Core\Plugin::instance();
    });
    
    // Activation hook
    register_activation_hook(__FILE__, function() {
        \WP