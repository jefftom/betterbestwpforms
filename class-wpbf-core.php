<?php
/**
 * Core Plugin Class
 *
 * @package WPBetterForms
 * @since 1.0.0
 */

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Main plugin class
 */
class WPBF_Core {
    
    /**
     * Plugin instance
     *
     * @var WPBF_Core
     */
    private static $instance = null;
    
    /**
     * Admin instance
     *
     * @var object
     */
    private $admin = null;
    
    /**
     * Frontend instance
     *
     * @var object
     */
    private $frontend = null;
    
    /**
     * API instance
     *
     * @var object
     */
    private $api = null;
    
    /**
     * Get plugin instance
     *
     * @return WPBF_Core
     */
    public static function get_instance() {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    /**
     * Constructor
     */
    private function __construct() {
        $this->init_hooks();
        $this->load_dependencies();
    }
    
    /**
     * Initialize hooks
     */
    private function init_hooks() {
        // Core actions
        add_action( 'init', [ $this, 'init' ] );
        add_action( 'wpbf_daily_maintenance', [ $this, 'daily_maintenance' ] );
        
        // Email hooks
        add_action( 'wp_mail_failed', [ $this, 'log_mail_failure' ] );
        
        // Asset hooks
        add_action( 'wp_enqueue_scripts', [ $this, 'register_assets' ] );
        add_action( 'admin_enqueue_scripts', [ $this, 'register_admin_assets' ] );
        
        // Shortcode
        add_shortcode( 'wpbetterforms', [ $this, 'render_form_shortcode' ] );
        
        // AJAX handlers
        add_action( 'wp_ajax_wpbf_submit_form', [ $this, 'ajax_submit_form' ] );
        add_action( 'wp_ajax_nopriv_wpbf_submit_form', [ $this, 'ajax_submit_form' ] );
    }
    
    /**
     * Load dependencies
     */
    private function load_dependencies() {
        // Core classes always loaded
        require_once WPBF_PLUGIN_DIR . 'includes/functions.php';
        require_once WPBF_PLUGIN_DIR . 'includes/class-wpbf-logger.php';
        require_once WPBF_PLUGIN_DIR . 'includes/class-wpbf-security.php';
        require_once WPBF_PLUGIN_DIR . 'includes/class-wpbf-database.php';
    }
    
    /**
     * Initialize plugin
     */
    public function init() {
        // Check database version for updates
        $this->maybe_update_database();
        
        // Register post types if needed
        $this->register_post_types();
        
        // Initialize integrations
        $this->init_integrations();
    }
    
    /**
     * Initialize admin
     */
    public function init_admin() {
        if ( ! is_admin() ) {
            return;
        }
        
        require_once WPBF_PLUGIN_DIR . 'includes/admin/class-wpbf-admin.php';
        $this->admin = new WPBF_Admin();
    }
    
    /**
     * Initialize frontend
     */
    public function init_frontend() {
        if ( is_admin() ) {
            return;
        }
        
        require_once WPBF_PLUGIN_DIR . 'includes/frontend/class-wpbf-frontend.php';
        $this->frontend = new WPBF_Frontend();
    }
    
    /**
     * Initialize REST API
     */
    public function init_rest_api() {
        require_once WPBF_PLUGIN_DIR . 'includes/api/class-wpbf-rest-api.php';
        $this->api = new WPBF_REST_API();
    }
    
    /**
     * Initialize WP-CLI commands
     */
    public function init_cli() {
        if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
            return;
        }
        
        require_once WPBF_PLUGIN_DIR . 'includes/cli/class-wpbf-cli.php';
        WP_CLI::add_command( 'wpbf', 'WPBF_CLI' );
    }
    
    /**
     * Register assets for frontend
     */
    public function register_assets() {
        // Only load on pages with forms
        if ( ! $this->page_has_form() ) {
            return;
        }
        
        // Register styles
        wp_register_style(
            'wpbf-frontend',
            WPBF_PLUGIN_URL . 'assets/css/frontend.min.css',
            [],
            WPBF_VERSION
        );
        
        // Register scripts
        wp_register_script(
            'wpbf-frontend',
            WPBF_PLUGIN_URL . 'assets/js/frontend.min.js',
            [],
            WPBF_VERSION,
            true
        );
        
        // Localize script
        wp_localize_script( 'wpbf-frontend', 'wpbf', [
            'ajax_url' => admin_url( 'admin-ajax.php' ),
            'rest_url' => rest_url( 'wpbf/v1/' ),
            'nonce' => wp_create_nonce( 'wpbf-frontend' ),
            'i18n' => [
                'error' => __( 'An error occurred. Please try again.', 'wp-betterforms' ),
                'required' => __( 'This field is required.', 'wp-betterforms' ),
                'email_invalid' => __( 'Please enter a valid email address.', 'wp-betterforms' ),
                'submitting' => __( 'Submitting...', 'wp-betterforms' ),
                'success' => __( 'Form submitted successfully!', 'wp-betterforms' ),
            ],
        ] );
        
        // Enqueue assets
        wp_enqueue_style( 'wpbf-frontend' );
        wp_enqueue_script( 'wpbf-frontend' );
    }
    
    /**
     * Register admin assets
     */
    public function register_admin_assets( $hook ) {
        // Only load on our admin pages
        if ( ! str_contains( $hook, 'wpbf' ) ) {
            return;
        }
        
        // Admin styles
        wp_enqueue_style(
            'wpbf-admin',
            WPBF_PLUGIN_URL . 'assets/css/admin.min.css',
            [ 'wp-components' ],
            WPBF_VERSION
        );
        
        // React app for form builder
        if ( str_contains( $hook, 'wpbf-form-builder' ) ) {
            wp_enqueue_script(
                'wpbf-form-builder',
                WPBF_PLUGIN_URL . 'assets/js/form-builder.min.js',
                [ 'wp-element', 'wp-components', 'wp-data', 'wp-api-fetch', 'lodash' ],
                WPBF_VERSION,
                true
            );
            
            wp_localize_script( 'wpbf-form-builder', 'wpbfBuilder', [
                'api_url' => rest_url( 'wpbf/v1/' ),
                'nonce' => wp_create_nonce( 'wp_rest' ),
                'assets_url' => WPBF_PLUGIN_URL . 'assets/',
                'fields' => $this->get_available_field_types(),
            ] );
        }
    }
    
    /**
     * Check if current page has a form
     *
     * @return bool
     */
    private function page_has_form() {
        global $post;
        
        if ( ! $post ) {
            return false;
        }
        
        // Check for shortcode
        if ( has_shortcode( $post->post_content, 'wpbetterforms' ) ) {
            return true;
        }
        
        // Check for block
        if ( has_block( 'wpbf/form', $post ) ) {
            return true;
        }
        
        // Check if programmatically added
        return apply_filters( 'wpbf_page_has_form', false, $post );
    }
    
    /**
     * Render form shortcode
     *
     * @param array $atts Shortcode attributes
     * @return string
     */
    public function render_form_shortcode( $atts ) {
        $atts = shortcode_atts( [
            'id' => 0,
            'title' => 'true',
            'description' => 'true',
            'ajax' => 'true',
        ], $atts );
        
        $form_id = absint( $atts['id'] );
        
        if ( ! $form_id ) {
            return '<p>' . esc_html__( 'Invalid form ID.', 'wp-betterforms' ) . '</p>';
        }
        
        // Get form renderer
        require_once WPBF_PLUGIN_DIR . 'includes/frontend/class-wpbf-form-renderer.php';
        $renderer = new WPBF_Form_Renderer();
        
        return $renderer->render( $form_id, $atts );
    }
    
    /**
     * AJAX form submission handler
     */
    public function ajax_submit_form() {
        // Verify nonce
        if ( ! check_ajax_referer( 'wpbf-frontend', 'nonce', false ) ) {
            wp_send_json_error( __( 'Security check failed.', 'wp-betterforms' ) );
        }
        
        // Get form processor
        require_once WPBF_PLUGIN_DIR . 'includes/class-wpbf-form-processor.php';
        $processor = new WPBF_Form_Processor();
        
        // Process submission
        $result = $processor->process( $_POST );
        
        if ( is_wp_error( $result ) ) {
            wp_send_json_error( $result->get_error_message() );
        }
        
        wp_send_json_success( $result );
    }
    
    /**
     * Daily maintenance tasks
     */
    public function daily_maintenance() {
        // Clean old logs
        $this->clean_old_logs();
        
        // Clean old entries if configured
        $this->clean_old_entries();
        
        // Process failed email queue
        $this->retry_failed_emails();
        
        // Update statistics
        $this->update_statistics();
    }
    
    /**
     * Log mail failures
     *
     * @param WP_Error $error
     */
    public function log_mail_failure( $error ) {
        if ( ! get_option( 'wpbf_email_log_enabled', false ) ) {
            return;
        }
        
        $logger = new WPBF_Logger();
        $logger->log( 'email_failure', [
            'error' => $error->get_error_message(),
            'data' => $error->get_error_data(),
        ] );
    }
    
    /**
     * Check and update database if needed
     */
    private function maybe_update_database() {
        $current_version = get_option( 'wpbf_db_version', '0' );
        
        if ( version_compare( $current_version, WPBF_DB_VERSION, '<' ) ) {
            require_once WPBF_PLUGIN_DIR . 'includes/class-wpbf-installer.php';
            $installer = new WPBF_Installer();
            $installer->update( $current_version );
        }
    }
    
    /**
     * Register custom post types if needed
     */
    private function register_post_types() {
        // We use custom tables, but may need CPT for compatibility
        // This is a placeholder for future extensions
    }
    
    /**
     * Initialize integrations
     */
    private function init_integrations() {
        // Load integration classes
        $integrations = [
            'mailchimp',
            'stripe',
            'zapier',
            'slack',
        ];
        
        foreach ( $integrations as $integration ) {
            $file = WPBF_PLUGIN_DIR . 'includes/integrations/class-wpbf-' . $integration . '.php';
            if ( file_exists( $file ) ) {
                require_once $file;
            }
        }
        
        do_action( 'wpbf_init_integrations' );
    }
    
    /**
     * Get available field types
     *
     * @return array
     */
    private function get_available_field_types() {
        return apply_filters( 'wpbf_field_types', [
            'text' => __( 'Text', 'wp-betterforms' ),
            'email' => __( 'Email', 'wp-betterforms' ),
            'tel' => __( 'Phone', 'wp-betterforms' ),
            'url' => __( 'URL', 'wp-betterforms' ),
            'number' => __( 'Number', 'wp-betterforms' ),
            'textarea' => __( 'Textarea', 'wp-betterforms' ),
            'select' => __( 'Dropdown', 'wp-betterforms' ),
            'radio' => __( 'Radio', 'wp-betterforms' ),
            'checkbox' => __( 'Checkbox', 'wp-betterforms' ),
            'file' => __( 'File Upload', 'wp-betterforms' ),
            'date' => __( 'Date', 'wp-betterforms' ),
            'time' => __( 'Time', 'wp-betterforms' ),
            'hidden' => __( 'Hidden', 'wp-betterforms' ),
            'html' => __( 'HTML', 'wp-betterforms' ),
            'divider' => __( 'Divider', 'wp-betterforms' ),
        ] );
    }
    
    /**
     * Clean old log files
     */
    private function clean_old_logs() {
        $logger = new WPBF_Logger();
        $logger->rotate_logs();
    }
    
    /**
     * Clean old entries
     */
    private function clean_old_entries() {
        $retention_days = get_option( 'wpbf_entry_retention_days', 0 );
        
        if ( $retention_days > 0 ) {
            global $wpdb;
            $table = $wpdb->prefix . 'wpbf_entries';
            $date = date( 'Y-m-d', strtotime( "-{$retention_days} days" ) );
            
            $wpdb->query(
                $wpdb->prepare(
                    "DELETE FROM {$table} WHERE created_at < %s",
                    $date
                )
            );
        }
    }
    
    /**
     * Retry failed emails
     */
    private function retry_failed_emails() {
        require_once WPBF_PLUGIN_DIR . 'includes/class-wpbf-email-queue.php';
        $queue = new WPBF_Email_Queue();
        $queue->process_failed();
    }
    
    /**
     * Update form statistics
     */
    private function update_statistics() {
        require_once WPBF_PLUGIN_DIR . 'includes/class-wpbf-statistics.php';
        $stats = new WPBF_Statistics();
        $stats->calculate_daily();
    }
}
