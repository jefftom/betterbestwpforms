<?php
/**
 * PSR-4 Autoloader for WP BetterForms
 *
 * @package WPBetterForms
 * @since 1.0.0
 */

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * PSR-4 compliant autoloader class
 */
class WPBF_Autoloader {
    
    /**
     * Namespace prefix
     *
     * @var string
     */
    private static $prefix = 'WPBetterForms\\';
    
    /**
     * Base directory for namespace
     *
     * @var string
     */
    private static $base_dir;
    
    /**
     * Register the autoloader
     */
    public static function register() {
        self::$base_dir = WPBF_PLUGIN_DIR . 'includes/';
        spl_autoload_register( [ __CLASS__, 'autoload' ] );
    }
    
    /**
     * Autoload function
     *
     * @param string $class The class name to load
     */
    public static function autoload( $class ) {
        // Check if class uses our namespace
        $len = strlen( self::$prefix );
        if ( strncmp( self::$prefix, $class, $len ) !== 0 ) {
            return;
        }
        
        // Get relative class name
        $relative_class = substr( $class, $len );
        
        // Replace namespace separator with directory separator
        // and convert to lowercase with hyphens for WordPress standards
        $path_parts = explode( '\\', $relative_class );
        $file_parts = [];
        
        foreach ( $path_parts as $part ) {
            // Convert CamelCase to kebab-case
            $part = strtolower( preg_replace( '/([a-z])([A-Z])/', '$1-$2', $part ) );
            $file_parts[] = $part;
        }
        
        // Build file path
        $file_name = 'class-' . array_pop( $file_parts ) . '.php';
        $file_path = self::$base_dir;
        
        if ( ! empty( $file_parts ) ) {
            $file_path .= implode( '/', $file_parts ) . '/';
        }
        
        $file = $file_path . $file_name;
        
        // Special case for interfaces
        if ( str_contains( $class, 'Interface' ) ) {
            $file = str_replace( 'class-', 'interface-', $file );
        }
        
        // Special case for traits
        if ( str_contains( $class, 'Trait' ) ) {
            $file = str_replace( 'class-', 'trait-', $file );
        }
        
        // Require the file if it exists
        if ( file_exists( $file ) ) {
            require_once $file;
        }
    }
}
