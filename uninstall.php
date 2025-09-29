<?php
/**
 * Uninstall WP BetterForms
 *
 * Handles data deletion when plugin is deleted through WordPress admin
 * Only runs if user has opted in to delete data on uninstall
 *
 * @package WPBetterForms
 * @since 1.0.0
 */

// Exit if accessed directly
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
    exit;
}

// Check if user has opted in to delete data
$delete_data = get_option( 'wpbf_delete_data_on_uninstall', false );

if ( ! $delete_data ) {
    // User hasn't opted in, preserve data
    return;
}

global $wpdb;

// Delete plugin options
$options = [
    'wpbf_settings',
    'wpbf_delete_data_on_uninstall',
    'wpbf_db_version',
    'wpbf_install_date',
    'wpbf_license_key',
    'wpbf_license_status',
    'wpbf_email_log_enabled',
    'wpbf_form_cache',
    'wpbf_stats_cache',
];

foreach ( $options as $option ) {
    delete_option( $option );
    delete_site_option( $option ); // For multisite
}

// Delete transients
$wpdb->query( 
    $wpdb->prepare( 
        "DELETE FROM {$wpdb->options} 
         WHERE option_name LIKE %s 
         OR option_name LIKE %s",
        $wpdb->esc_like( '_transient_wpbf_' ) . '%',
        $wpdb->esc_like( '_transient_timeout_wpbf_' ) . '%'
    )
);

// Delete user meta
$wpdb->query( 
    $wpdb->prepare( 
        "DELETE FROM {$wpdb->usermeta} 
         WHERE meta_key LIKE %s",
        $wpdb->esc_like( 'wpbf_' ) . '%'
    )
);

// Delete custom tables
$tables = [
    'wpbf_forms',
    'wpbf_form_fields',
    'wpbf_entries',
    'wpbf_entry_values',
    'wpbf_entry_notes',
    'wpbf_activity_log',
    'wpbf_email_queue',
    'wpbf_webhook_queue',
];

foreach ( $tables as $table ) {
    $table_name = $wpdb->prefix . $table;
    $wpdb->query( "DROP TABLE IF EXISTS {$table_name}" );
}

// Delete uploaded files
$upload_dir = wp_upload_dir();
$wpbf_upload_dir = $upload_dir['basedir'] . '/wpbf-uploads';

if ( is_dir( $wpbf_upload_dir ) ) {
    wpbf_delete_directory( $wpbf_upload_dir );
}

// Delete log files
$log_dir = $upload_dir['basedir'] . '/wpbf-logs';
if ( is_dir( $log_dir ) ) {
    wpbf_delete_directory( $log_dir );
}

// Clear scheduled cron events
$cron_events = [
    'wpbf_daily_maintenance',
    'wpbf_process_email_queue',
    'wpbf_process_webhook_queue',
    'wpbf_cleanup_old_logs',
    'wpbf_calculate_stats',
];

foreach ( $cron_events as $event ) {
    $timestamp = wp_next_scheduled( $event );
    if ( $timestamp ) {
        wp_unschedule_event( $timestamp, $event );
    }
}

// Clear any capabilities added
$roles = wp_roles()->get_names();
foreach ( array_keys( $roles ) as $role_name ) {
    $role = get_role( $role_name );
    if ( $role ) {
        $role->remove_cap( 'wpbf_manage_forms' );
        $role->remove_cap( 'wpbf_view_entries' );
        $role->remove_cap( 'wpbf_delete_entries' );
        $role->remove_cap( 'wpbf_export_entries' );
        $role->remove_cap( 'wpbf_manage_settings' );
    }
}

// Clear rewrite rules
flush_rewrite_rules();

// Clear object cache
wp_cache_flush();

/**
 * Recursively delete a directory
 *
 * @param string $dir Directory path
 * @return bool
 */
function wpbf_delete_directory( $dir ) {
    if ( ! is_dir( $dir ) ) {
        return false;
    }
    
    $files = array_diff( scandir( $dir ), [ '.', '..' ] );
    
    foreach ( $files as $file ) {
        $path = $dir . '/' . $file;
        if ( is_dir( $path ) ) {
            wpbf_delete_directory( $path );
        } else {
            unlink( $path );
        }
    }
    
    return rmdir( $dir );
}
