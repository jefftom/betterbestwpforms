<?php
/**
 * Logger Class
 *
 * Handles logging for debugging, email failures, and activity tracking
 *
 * @package WPBetterForms
 * @since 1.0.0
 */

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Logger class
 */
class WPBF_Logger {
    
    /**
     * Log directory path
     *
     * @var string
     */
    private $log_dir;
    
    /**
     * Max log file size (5MB)
     *
     * @var int
     */
    private $max_size = 5242880;
    
    /**
     * Max number of log files to keep
     *
     * @var int
     */
    private $max_files = 5;
    
    /**
     * Constructor
     */
    public function __construct() {
        $upload_dir = wp_upload_dir();
        $this->log_dir = $upload_dir['basedir'] . '/wpbf-logs';
        
        // Ensure log directory exists
        if ( ! file_exists( $this->log_dir ) ) {
            wp_mkdir_p( $this->log_dir );
            
            // Add .htaccess for security
            $htaccess = $this->log_dir . '/.htaccess';
            if ( ! file_exists( $htaccess ) ) {
                file_put_contents( $htaccess, 'deny from all' );
            }
        }
    }
    
    /**
     * Log a message
     *
     * @param string $type Log type (error, info, debug, email_failure, etc.)
     * @param mixed $message Message to log
     * @param array $context Additional context
     */
    public function log( $type, $message, $context = [] ) {
        // Check if logging is enabled
        if ( ! $this->is_logging_enabled( $type ) ) {
            return;
        }
        
        // Prepare log entry
        $entry = $this->prepare_entry( $type, $message, $context );
        
        // Get log file
        $file = $this->get_log_file( $type );
        
        // Check file size and rotate if needed
        if ( file_exists( $file ) && filesize( $file ) > $this->max_size ) {
            $this->rotate_log( $file );
        }
        
        // Write to log
        error_log( $entry, 3, $file );
        
        // Also log to database for important events
        if ( in_array( $type, [ 'error', 'security', 'email_failure' ], true ) ) {
            $this->log_to_database( $type, $message, $context );
        }
    }
    
    /**
     * Prepare log entry
     *
     * @param string $type
     * @param mixed $message
     * @param array $context
     * @return string
     */
    private function prepare_entry( $type, $message, $context ) {
        $timestamp = current_time( 'Y-m-d H:i:s' );
        $user_id = get_current_user_id();
        $ip = $this->get_ip_address();
        
        // Convert message to string if needed
        if ( is_array( $message ) || is_object( $message ) ) {
            $message = wp_json_encode( $message );
        }
        
        // Build entry
        $entry = sprintf(
            "[%s] [%s] [User: %d] [IP: %s] %s",
            $timestamp,
            strtoupper( $type ),
            $user_id,
            $ip,
            $message
        );
        
        // Add context if provided
        if ( ! empty( $context ) ) {
            $entry .= ' | Context: ' . wp_json_encode( $context );
        }
        
        $entry .= PHP_EOL;
        
        return $entry;
    }
    
    /**
     * Get log file path
     *
     * @param string $type
     * @return string
     */
    private function get_log_file( $type ) {
        $date = current_time( 'Y-m-d' );
        
        // Separate files for different types
        switch ( $type ) {
            case 'error':
            case 'critical':
                $filename = "error-{$date}.log";
                break;
            
            case 'email_failure':
            case 'email':
                $filename = "email-{$date}.log";
                break;
            
            case 'security':
                $filename = "security-{$date}.log";
                break;
            
            case 'debug':
                $filename = "debug-{$date}.log";
                break;
            
            default:
                $filename = "general-{$date}.log";
        }
        
        return $this->log_dir . '/' . $filename;
    }
    
    /**
     * Rotate log file
     *
     * @param string $file
     */
    private function rotate_log( $file ) {
        $info = pathinfo( $file );
        $base_name = $info['filename'];
        $extension = $info['extension'];
        
        // Rename current file
        $new_name = sprintf(
            '%s/%s-%s.%s',
            $info['dirname'],
            $base_name,
            current_time( 'His' ),
            $extension
        );
        
        rename( $file, $new_name );
        
        // Clean old files
        $this->clean_old_logs( $info['dirname'], $base_name );
    }
    
    /**
     * Clean old log files
     *
     * @param string $dir
     * @param string $base_name
     */
    private function clean_old_logs( $dir, $base_name ) {
        $files = glob( $dir . '/' . $base_name . '-*.log' );
        
        if ( count( $files ) > $this->max_files ) {
            // Sort by modification time
            usort( $files, function( $a, $b ) {
                return filemtime( $a ) - filemtime( $b );
            });
            
            // Delete oldest files
            $to_delete = count( $files ) - $this->max_files;
            for ( $i = 0; $i < $to_delete; $i++ ) {
                unlink( $files[$i] );
            }
        }
    }
    
    /**
     * Rotate logs (called by cron)
     */
    public function rotate_logs() {
        $retention_days = get_option( 'wpbf_log_retention_days', 30 );
        
        if ( $retention_days <= 0 ) {
            return;
        }
        
        $cutoff_date = strtotime( "-{$retention_days} days" );
        
        // Get all log files
        $files = glob( $this->log_dir . '/*.log' );
        
        foreach ( $files as $file ) {
            if ( filemtime( $file ) < $cutoff_date ) {
                unlink( $file );
            }
        }
    }
    
    /**
     * Log to database
     *
     * @param string $type
     * @param string $message
     * @param array $context
     */
    private function log_to_database( $type, $message, $context ) {
        global $wpdb;
        
        $table = $wpdb->prefix . 'wpbf_activity_log';
        
        $wpdb->insert(
            $table,
            [
                'user_id' => get_current_user_id(),
                'event_type' => $type,
                'details' => wp_json_encode( [
                    'message' => $message,
                    'context' => $context,
                ] ),
                'ip_address' => $this->get_ip_address(),
            ],
            [ '%d', '%s', '%s', '%s' ]
        );
        
        // Clean old database logs
        $this->clean_database_logs();
    }
    
    /**
     * Clean old database logs
     */
    private function clean_database_logs() {
        global $wpdb;
        
        $retention_days = get_option( 'wpbf_db_log_retention_days', 90 );
        
        if ( $retention_days <= 0 ) {
            return;
        }
        
        $table = $wpdb->prefix . 'wpbf_activity_log';
        $cutoff_date = date( 'Y-m-d', strtotime( "-{$retention_days} days" ) );
        
        $wpdb->query(
            $wpdb->prepare(
                "DELETE FROM {$table} WHERE created_at < %s",
                $cutoff_date
            )
        );
    }
    
    /**
     * Check if logging is enabled for type
     *
     * @param string $type
     * @return bool
     */
    private function is_logging_enabled( $type ) {
        // Always log errors and security issues
        if ( in_array( $type, [ 'error', 'critical', 'security' ], true ) ) {
            return true;
        }
        
        // Check specific settings
        switch ( $type ) {
            case 'email_failure':
            case 'email':
                return get_option( 'wpbf_email_log_enabled', true );
            
            case 'debug':
                return defined( 'WP_DEBUG' ) && WP_DEBUG && defined( 'WPBF_DEBUG' ) && WPBF_DEBUG;
            
            default:
                return get_option( 'wpbf_general_log_enabled', false );
        }
    }
    
    /**
     * Get user's IP address
     *
     * @return string
     */
    private function get_ip_address() {
        $ip_keys = [ 'HTTP_CF_CONNECTING_IP', 'HTTP_CLIENT_IP', 'HTTP_X_FORWARDED_FOR', 'HTTP_X_FORWARDED', 'HTTP_X_CLUSTER_CLIENT_IP', 'HTTP_FORWARDED_FOR', 'HTTP_FORWARDED', 'REMOTE_ADDR' ];
        
        foreach ( $ip_keys as $key ) {
            if ( array_key_exists( $key, $_SERVER ) === true ) {
                $ips = explode( ',', $_SERVER[$key] );
                foreach ( $ips as $ip ) {
                    $ip = trim( $ip );
                    
                    if ( filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) !== false ) {
                        return $ip;
                    }
                }
            }
        }
        
        return isset( $_SERVER['REMOTE_ADDR'] ) ? $_SERVER['REMOTE_ADDR'] : '0.0.0.0';
    }
    
    /**
     * Get logs for display
     *
     * @param string $type
     * @param int $lines Number of lines to retrieve
     * @return array
     */
    public function get_logs( $type = 'all', $lines = 100 ) {
        $logs = [];
        
        if ( $type === 'all' ) {
            $files = glob( $this->log_dir . '/*.log' );
        } else {
            $date = current_time( 'Y-m-d' );
            $files = [ $this->get_log_file( $type ) ];
        }
        
        foreach ( $files as $file ) {
            if ( ! file_exists( $file ) ) {
                continue;
            }
            
            $file_logs = $this->tail( $file, $lines );
            $logs = array_merge( $logs, $file_logs );
        }
        
        // Sort by timestamp (newest first)
        usort( $logs, function( $a, $b ) {
            return strtotime( $b['timestamp'] ) - strtotime( $a['timestamp'] );
        });
        
        return array_slice( $logs, 0, $lines );
    }
    
    /**
     * Read last N lines from file
     *
     * @param string $file
     * @param int $lines
     * @return array
     */
    private function tail( $file, $lines = 100 ) {
        $data = [];
        
        $fp = fopen( $file, 'r' );
        if ( ! $fp ) {
            return $data;
        }
        
        // Get file size
        $size = filesize( $file );
        
        // Start from end
        $buffer_size = min( $size, $lines * 512 ); // Estimate ~512 bytes per line
        fseek( $fp, -$buffer_size, SEEK_END );
        
        // Read to end
        $buffer = fread( $fp, $buffer_size );
        fclose( $fp );
        
        // Parse lines
        $lines_array = explode( "\n", $buffer );
        $lines_array = array_filter( $lines_array ); // Remove empty lines
        $lines_array = array_slice( $lines_array, -$lines ); // Get last N lines
        
        foreach ( $lines_array as $line ) {
            $parsed = $this->parse_log_line( $line );
            if ( $parsed ) {
                $data[] = $parsed;
            }
        }
        
        return $data;
    }
    
    /**
     * Parse log line
     *
     * @param string $line
     * @return array|false
     */
    private function parse_log_line( $line ) {
        // Match log format: [timestamp] [type] [User: id] [IP: address] message
        $pattern = '/^\[([^\]]+)\]\s+\[([^\]]+)\]\s+\[User:\s+(\d+)\]\s+\[IP:\s+([^\]]+)\]\s+(.+)$/';
        
        if ( preg_match( $pattern, $line, $matches ) ) {
            return [
                'timestamp' => $matches[1],
                'type' => $matches[2],
                'user_id' => (int) $matches[3],
                'ip' => $matches[4],
                'message' => $matches[5],
                'raw' => $line,
            ];
        }
        
        return false;
    }
    
    /**
     * Clear all logs
     */
    public function clear_logs() {
        $files = glob( $this->log_dir . '/*.log' );
        
        foreach ( $files as $file ) {
            unlink( $file );
        }
        
        // Also clear database logs
        global $wpdb;
        $table = $wpdb->prefix . 'wpbf_activity_log';
        $wpdb->query( "TRUNCATE TABLE {$table}" );
    }
    
    /**
     * Export logs
     *
     * @param string $type
     * @return string File path
     */
    public function export_logs( $type = 'all' ) {
        $export_dir = $this->log_dir . '/exports';
        
        if ( ! file_exists( $export_dir ) ) {
            wp_mkdir_p( $export_dir );
        }
        
        $filename = sprintf(
            'wpbf-logs-%s-%s.zip',
            $type,
            current_time( 'Y-m-d-His' )
        );
        
        $export_file = $export_dir . '/' . $filename;
        
        // Create ZIP
        $zip = new ZipArchive();
        
        if ( $zip->open( $export_file, ZipArchive::CREATE ) !== true ) {
            return false;
        }
        
        // Add log files
        if ( $type === 'all' ) {
            $files = glob( $this->log_dir . '/*.log' );
        } else {
            $files = glob( $this->log_dir . '/' . $type . '-*.log' );
        }
        
        foreach ( $files as $file ) {
            $zip->addFile( $file, basename( $file ) );
        }
        
        $zip->close();
        
        return $export_file;
    }
}
