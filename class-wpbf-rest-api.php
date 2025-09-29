<?php
/**
 * REST API Class
 *
 * Handles all REST API endpoints for the plugin
 *
 * @package WPBetterForms
 * @since 1.0.0
 */

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * REST API handler class
 */
class WPBF_REST_API {
    
    /**
     * API namespace
     *
     * @var string
     */
    private $namespace = 'wpbf/v1';
    
    /**
     * Constructor
     */
    public function __construct() {
        add_action( 'rest_api_init', [ $this, 'register_routes' ] );
    }
    
    /**
     * Register REST API routes
     */
    public function register_routes() {
        // Forms endpoints
        register_rest_route( $this->namespace, '/forms', [
            [
                'methods' => WP_REST_Server::READABLE,
                'callback' => [ $this, 'get_forms' ],
                'permission_callback' => [ $this, 'get_forms_permission' ],
                'args' => [
                    'per_page' => [
                        'default' => 10,
                        'sanitize_callback' => 'absint',
                    ],
                    'page' => [
                        'default' => 1,
                        'sanitize_callback' => 'absint',
                    ],
                    'status' => [
                        'default' => 'publish',
                        'sanitize_callback' => 'sanitize_text_field',
                    ],
                ],
            ],
            [
                'methods' => WP_REST_Server::CREATABLE,
                'callback' => [ $this, 'create_form' ],
                'permission_callback' => [ $this, 'create_form_permission' ],
                'args' => [
                    'title' => [
                        'required' => true,
                        'sanitize_callback' => 'sanitize_text_field',
                    ],
                    'description' => [
                        'sanitize_callback' => 'sanitize_textarea_field',
                    ],
                    'fields' => [
                        'required' => true,
                        'type' => 'array',
                    ],
                ],
            ],
        ] );
        
        // Single form endpoints
        register_rest_route( $this->namespace, '/forms/(?P<id>\d+)', [
            [
                'methods' => WP_REST_Server::READABLE,
                'callback' => [ $this, 'get_form' ],
                'permission_callback' => [ $this, 'get_form_permission' ],
                'args' => [
                    'id' => [
                        'validate_callback' => [ $this, 'validate_form_id' ],
                    ],
                ],
            ],
            [
                'methods' => WP_REST_Server::EDITABLE,
                'callback' => [ $this, 'update_form' ],
                'permission_callback' => [ $this, 'update_form_permission' ],
                'args' => [
                    'id' => [
                        'validate_callback' => [ $this, 'validate_form_id' ],
                    ],
                ],
            ],
            [
                'methods' => WP_REST_Server::DELETABLE,
                'callback' => [ $this, 'delete_form' ],
                'permission_callback' => [ $this, 'delete_form_permission' ],
                'args' => [
                    'id' => [
                        'validate_callback' => [ $this, 'validate_form_id' ],
                    ],
                ],
            ],
        ] );
        
        // Form submission endpoint (public)
        register_rest_route( $this->namespace, '/forms/(?P<id>\d+)/submit', [
            'methods' => WP_REST_Server::CREATABLE,
            'callback' => [ $this, 'submit_form' ],
            'permission_callback' => [ $this, 'submit_form_permission' ],
            'args' => [
                'id' => [
                    'validate_callback' => [ $this, 'validate_form_id' ],
                ],
            ],
        ] );
        
        // Entries endpoints
        register_rest_route( $this->namespace, '/entries', [
            'methods' => WP_REST_Server::READABLE,
            'callback' => [ $this, 'get_entries' ],
            'permission_callback' => [ $this, 'get_entries_permission' ],
            'args' => [
                'form_id' => [
                    'sanitize_callback' => 'absint',
                ],
                'per_page' => [
                    'default' => 20,
                    'sanitize_callback' => 'absint',
                ],
                'page' => [
                    'default' => 1,
                    'sanitize_callback' => 'absint',
                ],
                'status' => [
                    'default' => 'submitted',
                    'sanitize_callback' => 'sanitize_text_field',
                ],
            ],
        ] );
        
        // Single entry endpoints
        register_rest_route( $this->namespace, '/entries/(?P<id>\d+)', [
            [
                'methods' => WP_REST_Server::READABLE,
                'callback' => [ $this, 'get_entry' ],
                'permission_callback' => [ $this, 'get_entry_permission' ],
                'args' => [
                    'id' => [
                        'validate_callback' => [ $this, 'validate_entry_id' ],
                    ],
                ],
            ],
            [
                'methods' => WP_REST_Server::EDITABLE,
                'callback' => [ $this, 'update_entry' ],
                'permission_callback' => [ $this, 'update_entry_permission' ],
                'args' => [
                    'id' => [
                        'validate_callback' => [ $this, 'validate_entry_id' ],
                    ],
                ],
            ],
            [
                'methods' => WP_REST_Server::DELETABLE,
                'callback' => [ $this, 'delete_entry' ],
                'permission_callback' => [ $this, 'delete_entry_permission' ],
                'args' => [
                    'id' => [
                        'validate_callback' => [ $this, 'validate_entry_id' ],
                    ],
                ],
            ],
        ] );
        
        // Settings endpoints
        register_rest_route( $this->namespace, '/settings', [
            [
                'methods' => WP_REST_Server::READABLE,
                'callback' => [ $this, 'get_settings' ],
                'permission_callback' => [ $this, 'manage_settings_permission' ],
            ],
            [
                'methods' => WP_REST_Server::EDITABLE,
                'callback' => [ $this, 'update_settings' ],
                'permission_callback' => [ $this, 'manage_settings_permission' ],
            ],
        ] );
        
        // Statistics endpoint
        register_rest_route( $this->namespace, '/statistics', [
            'methods' => WP_REST_Server::READABLE,
            'callback' => [ $this, 'get_statistics' ],
            'permission_callback' => [ $this, 'view_statistics_permission' ],
            'args' => [
                'form_id' => [
                    'sanitize_callback' => 'absint',
                ],
                'date_from' => [
                    'sanitize_callback' => 'sanitize_text_field',
                ],
                'date_to' => [
                    'sanitize_callback' => 'sanitize_text_field',
                ],
            ],
        ] );
        
        // System status endpoint
        register_rest_route( $this->namespace, '/system-status', [
            'methods' => WP_REST_Server::READABLE,
            'callback' => [ $this, 'get_system_status' ],
            'permission_callback' => [ $this, 'view_system_status_permission' ],
        ] );
        
        // Email test endpoint
        register_rest_route( $this->namespace, '/test-email', [
            'methods' => WP_REST_Server::CREATABLE,
            'callback' => [ $this, 'test_email' ],
            'permission_callback' => [ $this, 'test_email_permission' ],
            'args' => [
                'to' => [
                    'required' => true,
                    'validate_callback' => [ $this, 'validate_email' ],
                ],
            ],
        ] );
    }
    
    /**
     * Get forms
     *
     * @param WP_REST_Request $request
     * @return WP_REST_Response
     */
    public function get_forms( $request ) {
        global $wpdb;
        
        $per_page = $request->get_param( 'per_page' );
        $page = $request->get_param( 'page' );
        $status = $request->get_param( 'status' );
        $offset = ( $page - 1 ) * $per_page;
        
        $table = $wpdb->prefix . 'wpbf_forms';
        
        $forms = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM {$table} 
                WHERE status = %s 
                ORDER BY updated_at DESC 
                LIMIT %d OFFSET %d",
                $status,
                $per_page,
                $offset
            )
        );
        
        $total = $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*) FROM {$table} WHERE status = %s",
                $status
            )
        );
        
        return new WP_REST_Response( [
            'forms' => $forms,
            'total' => (int) $total,
            'pages' => ceil( $total / $per_page ),
        ], 200 );
    }
    
    /**
     * Create form
     *
     * @param WP_REST_Request $request
     * @return WP_REST_Response|WP_Error
     */
    public function create_form( $request ) {
        global $wpdb;
        
        $title = $request->get_param( 'title' );
        $description = $request->get_param( 'description' );
        $fields = $request->get_param( 'fields' );
        $settings = $request->get_param( 'settings' );
        
        // Generate slug
        $slug = sanitize_title( $title );
        $slug = $this->get_unique_slug( $slug );
        
        // Insert form
        $result = $wpdb->insert(
            $wpdb->prefix . 'wpbf_forms',
            [
                'title' => $title,
                'slug' => $slug,
                'description' => $description,
                'settings' => wp_json_encode( $settings ),
                'created_by' => get_current_user_id(),
            ],
            [ '%s', '%s', '%s', '%s', '%d' ]
        );
        
        if ( ! $result ) {
            return new WP_Error( 'db_error', __( 'Failed to create form.', 'wp-betterforms' ) );
        }
        
        $form_id = $wpdb->insert_id;
        
        // Insert fields
        foreach ( $fields as $position => $field ) {
            $wpdb->insert(
                $wpdb->prefix . 'wpbf_form_fields',
                [
                    'form_id' => $form_id,
                    'type' => $field['type'],
                    'label' => $field['label'],
                    'name' => $field['name'],
                    'settings' => wp_json_encode( $field['settings'] ),
                    'position' => $position,
                ],
                [ '%d', '%s', '%s', '%s', '%s', '%d' ]
            );
        }
        
        // Clear cache
        delete_transient( 'wpbf_forms_cache' );
        
        return new WP_REST_Response( [
            'id' => $form_id,
            'message' => __( 'Form created successfully.', 'wp-betterforms' ),
        ], 201 );
    }
    
    /**
     * Submit form
     *
     * @param WP_REST_Request $request
     * @return WP_REST_Response|WP_Error
     */
    public function submit_form( $request ) {
        $form_id = $request->get_param( 'id' );
        
        // Get form processor
        require_once WPBF_PLUGIN_DIR . 'includes/class-wpbf-form-processor.php';
        $processor = new WPBF_Form_Processor();
        
        // Process submission
        $result = $processor->process_api( $form_id, $request->get_params() );
        
        if ( is_wp_error( $result ) ) {
            return $result;
        }
        
        return new WP_REST_Response( $result, 200 );
    }
    
    /**
     * Get system status
     *
     * @return WP_REST_Response
     */
    public function get_system_status() {
        $status = [
            'environment' => [
                'php_version' => PHP_VERSION,
                'wp_version' => get_bloginfo( 'version' ),
                'plugin_version' => WPBF_VERSION,
                'memory_limit' => ini_get( 'memory_limit' ),
                'max_execution_time' => ini_get( 'max_execution_time' ),
                'upload_max_filesize' => ini_get( 'upload_max_filesize' ),
            ],
            'database' => $this->get_database_status(),
            'directories' => $this->check_directories(),
            'email' => $this->check_email_status(),
        ];
        
        return new WP_REST_Response( $status, 200 );
    }
    
    /**
     * Test email
     *
     * @param WP_REST_Request $request
     * @return WP_REST_Response
     */
    public function test_email( $request ) {
        $to = $request->get_param( 'to' );
        
        $subject = sprintf(
            /* translators: %s: Site name */
            __( 'Test Email from %s', 'wp-betterforms' ),
            get_bloginfo( 'name' )
        );
        
        $message = sprintf(
            /* translators: %s: Current date/time */
            __( 'This is a test email sent from WP BetterForms on %s.', 'wp-betterforms' ),
            current_time( 'mysql' )
        );
        
        $result = wp_mail( $to, $subject, $message );
        
        if ( $result ) {
            return new WP_REST_Response( [
                'success' => true,
                'message' => __( 'Test email sent successfully.', 'wp-betterforms' ),
            ], 200 );
        }
        
        return new WP_REST_Response( [
            'success' => false,
            'message' => __( 'Failed to send test email. Please check your email configuration.', 'wp-betterforms' ),
        ], 500 );
    }
    
    // Permission callbacks
    
    public function get_forms_permission() {
        return current_user_can( 'wpbf_manage_forms' ) || current_user_can( 'manage_options' );
    }
    
    public function create_form_permission() {
        return current_user_can( 'wpbf_manage_forms' ) || current_user_can( 'manage_options' );
    }
    
    public function get_form_permission() {
        return current_user_can( 'wpbf_manage_forms' ) || current_user_can( 'manage_options' );
    }
    
    public function update_form_permission() {
        return current_user_can( 'wpbf_manage_forms' ) || current_user_can( 'manage_options' );
    }
    
    public function delete_form_permission() {
        return current_user_can( 'wpbf_manage_forms' ) || current_user_can( 'manage_options' );
    }
    
    public function submit_form_permission() {
        // Public endpoint, but verify nonce for security
        return wp_verify_nonce( $_SERVER['HTTP_X_WP_NONCE'] ?? '', 'wp_rest' );
    }
    
    public function get_entries_permission() {
        return current_user_can( 'wpbf_view_entries' ) || current_user_can( 'manage_options' );
    }
    
    public function get_entry_permission() {
        return current_user_can( 'wpbf_view_entries' ) || current_user_can( 'manage_options' );
    }
    
    public function update_entry_permission() {
        return current_user_can( 'wpbf_manage_forms' ) || current_user_can( 'manage_options' );
    }
    
    public function delete_entry_permission() {
        return current_user_can( 'wpbf_delete_entries' ) || current_user_can( 'manage_options' );
    }
    
    public function manage_settings_permission() {
        return current_user_can( 'wpbf_manage_settings' ) || current_user_can( 'manage_options' );
    }
    
    public function view_statistics_permission() {
        return current_user_can( 'wpbf_view_entries' ) || current_user_can( 'manage_options' );
    }
    
    public function view_system_status_permission() {
        return current_user_can( 'manage_options' );
    }
    
    public function test_email_permission() {
        return current_user_can( 'manage_options' );
    }
    
    // Validation callbacks
    
    public function validate_form_id( $value, $request, $param ) {
        if ( ! is_numeric( $value ) || $value <= 0 ) {
            return new WP_Error( 'invalid_form_id', __( 'Invalid form ID.', 'wp-betterforms' ) );
        }
        return true;
    }
    
    public function validate_entry_id( $value, $request, $param ) {
        if ( ! is_numeric( $value ) || $value <= 0 ) {
            return new WP_Error( 'invalid_entry_id', __( 'Invalid entry ID.', 'wp-betterforms' ) );
        }
        return true;
    }
    
    public function validate_email( $value, $request, $param ) {
        if ( ! is_email( $value ) ) {
            return new WP_Error( 'invalid_email', __( 'Invalid email address.', 'wp-betterforms' ) );
        }
        return true;
    }
    
    // Helper methods
    
    private function get_unique_slug( $slug ) {
        global $wpdb;
        $table = $wpdb->prefix . 'wpbf_forms';
        $original_slug = $slug;
        $count = 1;
        
        while ( $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE slug = %s", $slug ) ) ) {
            $slug = $original_slug . '-' . $count;
            $count++;
        }
        
        return $slug;
    }
    
    private function get_database_status() {
        global $wpdb;
        
        $tables = [
            'wpbf_forms',
            'wpbf_form_fields',
            'wpbf_entries',
            'wpbf_entry_values',
        ];
        
        $status = [];
        
        foreach ( $tables as $table ) {
            $table_name = $wpdb->prefix . $table;
            $exists = $wpdb->get_var( "SHOW TABLES LIKE '{$table_name}'" ) === $table_name;
            $count = $exists ? $wpdb->get_var( "SELECT COUNT(*) FROM {$table_name}" ) : 0;
            
            $status[$table] = [
                'exists' => $exists,
                'count' => (int) $count,
            ];
        }
        
        return $status;
    }
    
    private function check_directories() {
        $upload_dir = wp_upload_dir();
        
        return [
            'uploads' => [
                'path' => $upload_dir['basedir'] . '/wpbf-uploads',
                'writable' => wp_is_writable( $upload_dir['basedir'] . '/wpbf-uploads' ),
            ],
            'logs' => [
                'path' => $upload_dir['basedir'] . '/wpbf-logs',
                'writable' => wp_is_writable( $upload_dir['basedir'] . '/wpbf-logs' ),
            ],
        ];
    }
    
    private function check_email_status() {
        global $wpdb;
        
        $table = $wpdb->prefix . 'wpbf_email_queue';
        
        return [
            'pending' => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE status = 'pending'" ),
            'failed' => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE status = 'failed'" ),
            'sent_today' => (int) $wpdb->get_var( 
                $wpdb->prepare(
                    "SELECT COUNT(*) FROM {$table} WHERE status = 'sent' AND DATE(sent_at) = %s",
                    current_time( 'Y-m-d' )
                )
            ),
        ];
    }
}
