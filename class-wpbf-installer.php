<?php
/**
 * Plugin Installer Class
 *
 * Handles plugin installation, database setup, and updates
 *
 * @package WPBetterForms
 * @since 1.0.0
 */

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Installer class
 */
class WPBF_Installer {
    
    /**
     * Install plugin
     */
    public function install() {
        // Create tables
        $this->create_tables();
        
        // Set default options
        $this->set_default_options();
        
        // Create upload directories
        $this->create_directories();
        
        // Add capabilities
        $this->add_capabilities();
        
        // Save install date
        add_option( 'wpbf_install_date', current_time( 'mysql' ) );
        
        // Save database version
        update_option( 'wpbf_db_version', WPBF_DB_VERSION );
        
        // Flush rewrite rules
        flush_rewrite_rules();
    }
    
    /**
     * Create database tables
     */
    private function create_tables() {
        global $wpdb;
        
        $charset_collate = $wpdb->get_charset_collate();
        
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        
        // Forms table
        $table_name = $wpdb->prefix . 'wpbf_forms';
        $sql = "CREATE TABLE $table_name (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            title varchar(255) NOT NULL,
            slug varchar(255) NOT NULL,
            description text,
            settings longtext,
            status varchar(20) DEFAULT 'publish',
            created_by bigint(20) unsigned DEFAULT 0,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            updated_at datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY slug (slug),
            KEY status (status),
            KEY updated_at (updated_at)
        ) $charset_collate;";
        dbDelta( $sql );
        
        // Form fields table
        $table_name = $wpdb->prefix . 'wpbf_form_fields';
        $sql = "CREATE TABLE $table_name (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            form_id bigint(20) unsigned NOT NULL,
            type varchar(50) NOT NULL,
            label varchar(255),
            name varchar(100) NOT NULL,
            settings longtext,
            position int(11) DEFAULT 0,
            parent_id bigint(20) unsigned DEFAULT 0,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY form_id_position (form_id, position),
            KEY parent_id (parent_id),
            KEY type (type)
        ) $charset_collate;";
        dbDelta( $sql );
        
        // Entries table
        $table_name = $wpdb->prefix . 'wpbf_entries';
        $sql = "CREATE TABLE $table_name (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            form_id bigint(20) unsigned NOT NULL,
            user_id bigint(20) unsigned DEFAULT 0,
            ip_address varchar(45),
            user_agent varchar(255),
            referer_url text,
            status varchar(20) DEFAULT 'submitted',
            is_read tinyint(1) DEFAULT 0,
            is_starred tinyint(1) DEFAULT 0,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            updated_at datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY form_id_created (form_id, created_at),
            KEY user_id (user_id),
            KEY status (status),
            KEY is_read (is_read),
            KEY is_starred (is_starred)
        ) $charset_collate;";
        dbDelta( $sql );
        
        // Entry values table
        $table_name = $wpdb->prefix . 'wpbf_entry_values';
        $sql = "CREATE TABLE $table_name (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            entry_id bigint(20) unsigned NOT NULL,
            field_id bigint(20) unsigned NOT NULL,
            value longtext,
            value_numeric decimal(20,5) DEFAULT NULL,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY entry_id (entry_id),
            KEY field_id (field_id),
            KEY value_numeric (value_numeric)
        ) $charset_collate;";
        dbDelta( $sql );
        
        // Entry notes table
        $table_name = $wpdb->prefix . 'wpbf_entry_notes';
        $sql = "CREATE TABLE $table_name (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            entry_id bigint(20) unsigned NOT NULL,
            user_id bigint(20) unsigned NOT NULL,
            note text NOT NULL,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY entry_id (entry_id),
            KEY user_id (user_id)
        ) $charset_collate;";
        dbDelta( $sql );
        
        // Activity log table
        $table_name = $wpdb->prefix . 'wpbf_activity_log';
        $sql = "CREATE TABLE $table_name (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            form_id bigint(20) unsigned DEFAULT 0,
            entry_id bigint(20) unsigned DEFAULT 0,
            user_id bigint(20) unsigned DEFAULT 0,
            event_type varchar(50) NOT NULL,
            details longtext,
            ip_address varchar(45),
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY form_id_created (form_id, created_at),
            KEY event_type (event_type),
            KEY user_id (user_id)
        ) $charset_collate;";
        dbDelta( $sql );
        
        // Email queue table
        $table_name = $wpdb->prefix . 'wpbf_email_queue';
        $sql = "CREATE TABLE $table_name (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            entry_id bigint(20) unsigned NOT NULL,
            recipient varchar(255) NOT NULL,
            subject varchar(255),
            body longtext,
            headers text,
            attachments text,
            status varchar(20) DEFAULT 'pending',
            attempts tinyint(3) DEFAULT 0,
            scheduled_at datetime DEFAULT CURRENT_TIMESTAMP,
            sent_at datetime DEFAULT NULL,
            PRIMARY KEY (id),
            KEY status_scheduled (status, scheduled_at),
            KEY entry_id (entry_id)
        ) $charset_collate;";
        dbDelta( $sql );
        
        // Webhook queue table
        $table_name = $wpdb->prefix . 'wpbf_webhook_queue';
        $sql = "CREATE TABLE $table_name (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            entry_id bigint(20) unsigned NOT NULL,
            webhook_url text NOT NULL,
            payload longtext,
            headers text,
            status varchar(20) DEFAULT 'pending',
            attempts tinyint(3) DEFAULT 0,
            response_code int(3) DEFAULT NULL,
            response_body text,
            scheduled_at datetime DEFAULT CURRENT_TIMESTAMP,
            sent_at datetime DEFAULT NULL,
            PRIMARY KEY (id),
            KEY status_scheduled (status, scheduled_at),
            KEY entry_id (entry_id)
        ) $charset_collate;";
        dbDelta( $sql );
    }
    
    /**
     * Set default options
     */
    private function set_default_options() {
        // General settings
        add_option( 'wpbf_settings', [
            'uninstall_delete_data' => false,
            'email_from_name' => get_bloginfo( 'name' ),
            'email_from_address' => get_bloginfo( 'admin_email' ),
            'email_log_enabled' => true,
            'email_log_days' => 30,
            'entry_retention_days' => 0, // 0 = keep forever
            'recaptcha_site_key' => '',
            'recaptcha_secret_key' => '',
            'honeypot_enabled' => true,
            'rate_limit_enabled' => true,
            'rate_limit_max' => 5,
            'rate_limit_window' => 60, // seconds
        ] );
        
        // Performance settings
        add_option( 'wpbf_performance', [
            'lazy_load_assets' => true,
            'minify_css' => true,
            'minify_js' => true,
            'cache_forms' => true,
            'cache_ttl' => 3600,
        ] );
        
        // Delete data on uninstall (default: false)
        add_option( 'wpbf_delete_data_on_uninstall', false );
    }
    
    /**
     * Create necessary directories
     */
    private function create_directories() {
        $upload_dir = wp_upload_dir();
        
        // Create uploads directory for form files
        $wpbf_upload_dir = $upload_dir['basedir'] . '/wpbf-uploads';
        if ( ! file_exists( $wpbf_upload_dir ) ) {
            wp_mkdir_p( $wpbf_upload_dir );
            
            // Add .htaccess for security
            $htaccess = $wpbf_upload_dir . '/.htaccess';
            if ( ! file_exists( $htaccess ) ) {
                $rules = "Options -Indexes\n";
                $rules .= "<FilesMatch '\.(php|php3|php4|php5|php7|phps|phtml|pl|py|jsp|asp|sh|cgi)$'>\n";
                $rules .= "    Order Deny,Allow\n";
                $rules .= "    Deny from all\n";
                $rules .= "</FilesMatch>\n";
                file_put_contents( $htaccess, $rules );
            }
            
            // Add index.php for extra security
            $index = $wpbf_upload_dir . '/index.php';
            if ( ! file_exists( $index ) ) {
                file_put_contents( $index, '<?php // Silence is golden' );
            }
        }
        
        // Create logs directory
        $log_dir = $upload_dir['basedir'] . '/wpbf-logs';
        if ( ! file_exists( $log_dir ) ) {
            wp_mkdir_p( $log_dir );
            
            // Add .htaccess to prevent direct access
            $htaccess = $log_dir . '/.htaccess';
            if ( ! file_exists( $htaccess ) ) {
                file_put_contents( $htaccess, 'deny from all' );
            }
            
            // Add index.php
            $index = $log_dir . '/index.php';
            if ( ! file_exists( $index ) ) {
                file_put_contents( $index, '<?php // Silence is golden' );
            }
        }
    }
    
    /**
     * Add capabilities to roles
     */
    private function add_capabilities() {
        // Administrator gets all capabilities
        $admin = get_role( 'administrator' );
        if ( $admin ) {
            $admin->add_cap( 'wpbf_manage_forms' );
            $admin->add_cap( 'wpbf_view_entries' );
            $admin->add_cap( 'wpbf_delete_entries' );
            $admin->add_cap( 'wpbf_export_entries' );
            $admin->add_cap( 'wpbf_manage_settings' );
        }
        
        // Editor can manage forms and view entries
        $editor = get_role( 'editor' );
        if ( $editor ) {
            $editor->add_cap( 'wpbf_manage_forms' );
            $editor->add_cap( 'wpbf_view_entries' );
            $editor->add_cap( 'wpbf_export_entries' );
        }
        
        // Author can view entries for their forms
        $author = get_role( 'author' );
        if ( $author ) {
            $author->add_cap( 'wpbf_view_entries' );
        }
    }
    
    /**
     * Update database
     *
     * @param string $current_version Current database version
     */
    public function update( $current_version ) {
        // Version 1.0.1 updates
        if ( version_compare( $current_version, '1.0.1', '<' ) ) {
            $this->update_1_0_1();
        }
        
        // Version 1.1.0 updates
        if ( version_compare( $current_version, '1.1.0', '<' ) ) {
            $this->update_1_1_0();
        }
        
        // Update database version
        update_option( 'wpbf_db_version', WPBF_DB_VERSION );
        
        // Clear caches
        wp_cache_flush();
    }
    
    /**
     * Update to version 1.0.1
     */
    private function update_1_0_1() {
        // Example update: Add new column
        global $wpdb;
        
        $table_name = $wpdb->prefix . 'wpbf_entries';
        $column = $wpdb->get_results( 
            $wpdb->prepare(
                "SELECT * FROM INFORMATION_SCHEMA.COLUMNS 
                WHERE TABLE_NAME = %s AND COLUMN_NAME = %s",
                $table_name,
                'spam_score'
            )
        );
        
        if ( empty( $column ) ) {
            $wpdb->query( "ALTER TABLE {$table_name} ADD spam_score tinyint(3) DEFAULT 0 AFTER status" );
        }
    }
    
    /**
     * Update to version 1.1.0
     */
    private function update_1_1_0() {
        // Future updates go here
    }
}
