<?php
/**
 * Security Class
 *
 * Handles security features including validation, sanitization, rate limiting, and spam protection
 *
 * @package WPBetterForms
 * @since 1.0.0
 */

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Security handler class
 */
class WPBF_Security {
    
    /**
     * Instance
     *
     * @var WPBF_Security
     */
    private static $instance = null;
    
    /**
     * Get instance
     *
     * @return WPBF_Security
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
        // Add security headers
        add_action( 'send_headers', [ $this, 'add_security_headers' ] );
    }
    
    /**
     * Create nonce for form
     *
     * @param int $form_id
     * @return string
     */
    public function create_nonce( $form_id ) {
        return wp_create_nonce( 'wpbf_form_' . $form_id );
    }
    
    /**
     * Verify nonce for form
     *
     * @param string $nonce
     * @param int $form_id
     * @return bool
     */
    public function verify_nonce( $nonce, $form_id ) {
        return wp_verify_nonce( $nonce, 'wpbf_form_' . $form_id );
    }
    
    /**
     * Check honeypot field
     *
     * @param array $data Submitted form data
     * @return bool True if honeypot is empty (valid), false if filled (spam)
     */
    public function check_honeypot( $data ) {
        $honeypot_field = 'wpbf_hp_' . substr( md5( time() ), 0, 6 );
        
        // If honeypot field exists and has value, it's spam
        if ( isset( $data[$honeypot_field] ) && ! empty( $data[$honeypot_field] ) ) {
            $this->log_spam_attempt( 'honeypot' );
            return false;
        }
        
        return true;
    }
    
    /**
     * Check rate limiting
     *
     * @param int $form_id
     * @param string $identifier IP address or user ID
     * @return bool True if within limits, false if rate limited
     */
    public function check_rate_limit( $form_id, $identifier = null ) {
        $settings = get_option( 'wpbf_settings', [] );
        
        if ( empty( $settings['rate_limit_enabled'] ) ) {
            return true;
        }
        
        $max_attempts = isset( $settings['rate_limit_max'] ) ? (int) $settings['rate_limit_max'] : 5;
        $window = isset( $settings['rate_limit_window'] ) ? (int) $settings['rate_limit_window'] : 60;
        
        if ( ! $identifier ) {
            $identifier = $this->get_client_ip();
        }
        
        $key = 'wpbf_rate_' . md5( $form_id . '_' . $identifier );
        $attempts = get_transient( $key );
        
        if ( false === $attempts ) {
            set_transient( $key, 1, $window );
            return true;
        }
        
        if ( $attempts >= $max_attempts ) {
            $this->log_spam_attempt( 'rate_limit' );
            return false;
        }
        
        set_transient( $key, $attempts + 1, $window );
        return true;
    }
    
    /**
     * Validate reCAPTCHA
     *
     * @param string $response
     * @return bool
     */
    public function verify_recaptcha( $response ) {
        $settings = get_option( 'wpbf_settings', [] );
        
        if ( empty( $settings['recaptcha_secret_key'] ) ) {
            return true; // Pass if not configured
        }
        
        $verify_url = 'https://www.google.com/recaptcha/api/siteverify';
        
        $response = wp_remote_post( $verify_url, [
            'body' => [
                'secret' => $settings['recaptcha_secret_key'],
                'response' => $response,
                'remoteip' => $this->get_client_ip(),
            ],
            'timeout' => 10,
        ] );
        
        if ( is_wp_error( $response ) ) {
            return false;
        }
        
        $body = wp_remote_retrieve_body( $response );
        $result = json_decode( $body, true );
        
        if ( ! $result['success'] ) {
            $this->log_spam_attempt( 'recaptcha' );
            return false;
        }
        
        // Check score for v3
        if ( isset( $result['score'] ) && $result['score'] < 0.5 ) {
            $this->log_spam_attempt( 'recaptcha_score' );
            return false;
        }
        
        return true;
    }
    
    /**
     * Sanitize form submission data
     *
     * @param array $data Raw form data
     * @param array $fields Form field definitions
     * @return array Sanitized data
     */
    public function sanitize_form_data( $data, $fields ) {
        $sanitized = [];
        
        foreach ( $fields as $field ) {
            if ( ! isset( $data[$field->name] ) ) {
                continue;
            }
            
            $value = $data[$field->name];
            
            switch ( $field->type ) {
                case 'email':
                    $sanitized[$field->name] = sanitize_email( $value );
                    break;
                    
                case 'url':
                    $sanitized[$field->name] = esc_url_raw( $value );
                    break;
                    
                case 'textarea':
                    $sanitized[$field->name] = sanitize_textarea_field( $value );
                    break;
                    
                case 'number':
                    $sanitized[$field->name] = is_numeric( $value ) ? $value : '';
                    break;
                    
                case 'tel':
                    $sanitized[$field->name] = preg_replace( '/[^0-9+\-\(\)\s]/', '', $value );
                    break;
                    
                case 'checkbox':
                    $sanitized[$field->name] = is_array( $value ) 
                        ? array_map( 'sanitize_text_field', $value )
                        : sanitize_text_field( $value );
                    break;
                    
                case 'select':
                case 'radio':
                    // Validate against allowed options
                    if ( ! empty( $field->settings['options'] ) ) {
                        $allowed = array_column( $field->settings['options'], 'value' );
                        if ( in_array( $value, $allowed, true ) ) {
                            $sanitized[$field->name] = sanitize_text_field( $value );
                        }
                    } else {
                        $sanitized[$field->name] = sanitize_text_field( $value );
                    }
                    break;
                    
                case 'file':
                    // File handling is done separately
                    break;
                    
                default:
                    $sanitized[$field->name] = sanitize_text_field( $value );
            }
        }
        
        return apply_filters( 'wpbf_sanitize_form_data', $sanitized, $data, $fields );
    }
    
    /**
     * Validate form submission
     *
     * @param array $data Sanitized form data
     * @param array $fields Form field definitions
     * @return array|WP_Error Array of validated data or WP_Error on failure
     */
    public function validate_form_data( $data, $fields ) {
        $errors = [];
        
        foreach ( $fields as $field ) {
            $value = isset( $data[$field->name] ) ? $data[$field->name] : '';
            $settings = $field->settings;
            
            // Required field check
            if ( ! empty( $settings['required'] ) && empty( $value ) ) {
                $errors[$field->name] = sprintf(
                    /* translators: %s: Field label */
                    __( '%s is required.', 'wp-betterforms' ),
                    $field->label
                );
                continue;
            }
            
            // Skip validation if field is empty and not required
            if ( empty( $value ) ) {
                continue;
            }
            
            // Type-specific validation
            switch ( $field->type ) {
                case 'email':
                    if ( ! is_email( $value ) ) {
                        $errors[$field->name] = __( 'Please enter a valid email address.', 'wp-betterforms' );
                    }
                    break;
                    
                case 'url':
                    if ( ! filter_var( $value, FILTER_VALIDATE_URL ) ) {
                        $errors[$field->name] = __( 'Please enter a valid URL.', 'wp-betterforms' );
                    }
                    break;
                    
                case 'number':
                    if ( ! is_numeric( $value ) ) {
                        $errors[$field->name] = __( 'Please enter a valid number.', 'wp-betterforms' );
                    } else {
                        // Min/max validation
                        if ( isset( $settings['min'] ) && $value < $settings['min'] ) {
                            $errors[$field->name] = sprintf(
                                /* translators: %s: Minimum value */
                                __( 'Minimum value is %s.', 'wp-betterforms' ),
                                $settings['min']
                            );
                        }
                        if ( isset( $settings['max'] ) && $value > $settings['max'] ) {
                            $errors[$field->name] = sprintf(
                                /* translators: %s: Maximum value */
                                __( 'Maximum value is %s.', 'wp-betterforms' ),
                                $settings['max']
                            );
                        }
                    }
                    break;
                    
                case 'tel':
                    // Basic phone validation
                    if ( ! empty( $settings['pattern'] ) ) {
                        if ( ! preg_match( '/' . $settings['pattern'] . '/', $value ) ) {
                            $errors[$field->name] = __( 'Please enter a valid phone number.', 'wp-betterforms' );
                        }
                    }
                    break;
                    
                case 'date':
                    // Validate date format
                    $format = ! empty( $settings['date_format'] ) ? $settings['date_format'] : 'Y-m-d';
                    $d = DateTime::createFromFormat( $format, $value );
                    if ( ! $d || $d->format( $format ) !== $value ) {
                        $errors[$field->name] = __( 'Please enter a valid date.', 'wp-betterforms' );
                    }
                    break;
            }
            
            // Custom validation patterns
            if ( ! empty( $settings['pattern'] ) && ! preg_match( '/' . $settings['pattern'] . '/', $value ) ) {
                $errors[$field->name] = ! empty( $settings['pattern_message'] )
                    ? $settings['pattern_message']
                    : __( 'Invalid format.', 'wp-betterforms' );
            }
            
            // Character length validation
            if ( isset( $settings['minlength'] ) && strlen( $value ) < $settings['minlength'] ) {
                $errors[$field->name] = sprintf(
                    /* translators: %d: Minimum length */
                    __( 'Minimum %d characters required.', 'wp-betterforms' ),
                    $settings['minlength']
                );
            }
            
            if ( isset( $settings['maxlength'] ) && strlen( $value ) > $settings['maxlength'] ) {
                $errors[$field->name] = sprintf(
                    /* translators: %d: Maximum length */
                    __( 'Maximum %d characters allowed.', 'wp-betterforms' ),
                    $settings['maxlength']
                );
            }
        }
        
        // Allow custom validation
        $errors = apply_filters( 'wpbf_validate_form_data', $errors, $data, $fields );
        
        if ( ! empty( $errors ) ) {
            return new WP_Error( 'validation_failed', __( 'Validation failed.', 'wp-betterforms' ), $errors );
        }
        
        return $data;
    }
    
    /**
     * Validate file upload
     *
     * @param array $file $_FILES array element
     * @param array $settings Field settings
     * @return true|WP_Error
     */
    public function validate_file_upload( $file, $settings ) {
        // Check for upload errors
        if ( $file['error'] !== UPLOAD_ERR_OK ) {
            return new WP_Error( 'upload_error', $this->get_upload_error_message( $file['error'] ) );
        }
        
        // Check file size
        $max_size = ! empty( $settings['max_file_size'] ) 
            ? $settings['max_file_size'] * 1024 * 1024  // Convert MB to bytes
            : 5 * 1024 * 1024; // Default 5MB
            
        if ( $file['size'] > $max_size ) {
            return new WP_Error( 'file_too_large', sprintf(
                /* translators: %s: Maximum file size */
                __( 'File size exceeds maximum allowed size of %s.', 'wp-betterforms' ),
                size_format( $max_size )
            ) );
        }
        
        // Check file type
        $allowed_types = ! empty( $settings['allowed_file_types'] )
            ? explode( ',', $settings['allowed_file_types'] )
            : [ 'jpg', 'jpeg', 'png', 'gif', 'pdf', 'doc', 'docx' ];
            
        $file_ext = strtolower( pathinfo( $file['name'], PATHINFO_EXTENSION ) );
        
        if ( ! in_array( $file_ext, $allowed_types, true ) ) {
            return new WP_Error( 'invalid_file_type', sprintf(
                /* translators: %s: Allowed file types */
                __( 'Invalid file type. Allowed types: %s', 'wp-betterforms' ),
                implode( ', ', $allowed_types )
            ) );
        }
        
        // Verify MIME type
        $file_info = wp_check_filetype_and_ext( $file['tmp_name'], $file['name'] );
        
        if ( ! $file_info['type'] ) {
            return new WP_Error( 'invalid_mime_type', __( 'Invalid file type detected.', 'wp-betterforms' ) );
        }
        
        // Additional security checks
        if ( $this->is_executable_file( $file['name'] ) ) {
            return new WP_Error( 'security_risk', __( 'Executable files are not allowed.', 'wp-betterforms' ) );
        }
        
        // Virus scan hook (for integration with security plugins)
        $scan_result = apply_filters( 'wpbf_scan_uploaded_file', true, $file );
        if ( is_wp_error( $scan_result ) ) {
            return $scan_result;
        }
        
        return true;
    }
    
    /**
     * Check if file is executable
     *
     * @param string $filename
     * @return bool
     */
    private function is_executable_file( $filename ) {
        $dangerous = [ 'php', 'phtml', 'php3', 'php4', 'php5', 'php7', 'phps', 'pl', 'py', 'cgi', 'asp', 'js', 'exe', 'com', 'bat', 'sh', 'cmd' ];
        $ext = strtolower( pathinfo( $filename, PATHINFO_EXTENSION ) );
        
        return in_array( $ext, $dangerous, true );
    }
    
    /**
     * Get upload error message
     *
     * @param int $error_code
     * @return string
     */
    private function get_upload_error_message( $error_code ) {
        switch ( $error_code ) {
            case UPLOAD_ERR_INI_SIZE:
            case UPLOAD_ERR_FORM_SIZE:
                return __( 'File size exceeds maximum allowed size.', 'wp-betterforms' );
                
            case UPLOAD_ERR_PARTIAL:
                return __( 'File was only partially uploaded.', 'wp-betterforms' );
                
            case UPLOAD_ERR_NO_FILE:
                return __( 'No file was uploaded.', 'wp-betterforms' );
                
            case UPLOAD_ERR_NO_TMP_DIR:
            case UPLOAD_ERR_CANT_WRITE:
                return __( 'Failed to write file to disk.', 'wp-betterforms' );
                
            case UPLOAD_ERR_EXTENSION:
                return __( 'File upload stopped by extension.', 'wp-betterforms' );
                
            default:
                return __( 'Unknown upload error occurred.', 'wp-betterforms' );
        }
    }
    
    /**
     * Get client IP address
     *
     * @return string
     */
    public function get_client_ip() {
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
     * Log spam attempt
     *
     * @param string $type Type of spam detection
     * @param array $context Additional context
     */
    private function log_spam_attempt( $type, $context = [] ) {
        $logger = new WPBF_Logger();
        $logger->log( 'spam', sprintf( 'Spam attempt blocked: %s', $type ), array_merge( [
            'ip' => $this->get_client_ip(),
            'user_agent' => isset( $_SERVER['HTTP_USER_AGENT'] ) ? $_SERVER['HTTP_USER_AGENT'] : '',
            'referer' => isset( $_SERVER['HTTP_REFERER'] ) ? $_SERVER['HTTP_REFERER'] : '',
        ], $context ) );
    }
    
    /**
     * Add security headers
     */
    public function add_security_headers() {
        if ( ! is_admin() ) {
            header( 'X-Content-Type-Options: nosniff' );
            header( 'X-Frame-Options: SAMEORIGIN' );
            header( 'X-XSS-Protection: 1; mode=block' );
            
            if ( is_ssl() ) {
                header( 'Strict-Transport-Security: max-age=31536000; includeSubDomains' );
            }
        }
    }
    
    /**
     * Check spam score
     *
     * @param array $data Form data
     * @return int Spam score (0-100, higher = more likely spam)
     */
    public function calculate_spam_score( $data ) {
        $score = 0;
        
        // Check for common spam patterns
        $spam_words = [ 'viagra', 'cialis', 'casino', 'lottery', 'click here', 'free money', 'make money' ];
        $content = implode( ' ', $data );
        $content_lower = strtolower( $content );
        
        foreach ( $spam_words as $word ) {
            if ( str_contains( $content_lower, $word ) ) {
                $score += 20;
            }
        }
        
        // Check for excessive links
        if ( preg_match_all( '/https?:\/\//i', $content, $matches ) > 3 ) {
            $score += 30;
        }
        
        // Check for all caps
        if ( strlen( $content ) > 10 && $content === strtoupper( $content ) ) {
            $score += 20;
        }
        
        // Check submission speed (too fast = likely bot)
        if ( isset( $_POST['wpbf_form_loaded'] ) ) {
            $loaded_time = absint( $_POST['wpbf_form_loaded'] );
            $submit_time = time();
            $time_diff = $submit_time - $loaded_time;
            
            if ( $time_diff < 3 ) { // Less than 3 seconds
                $score += 50;
            }
        }
        
        return min( $score, 100 );
    }
    
    /**
     * Generate CSRF token
     *
     * @param string $action
     * @return string
     */
    public function generate_csrf_token( $action = 'wpbf_form' ) {
        $session_id = session_id();
        if ( empty( $session_id ) ) {
            session_start();
        }
        
        $token = bin2hex( random_bytes( 32 ) );
        $_SESSION['wpbf_csrf_' . $action] = $token;
        
        return $token;
    }
    
    /**
     * Verify CSRF token
     *
     * @param string $token
     * @param string $action
     * @return bool
     */
    public function verify_csrf_token( $token, $action = 'wpbf_form' ) {
        $session_id = session_id();
        if ( empty( $session_id ) ) {
            session_start();
        }
        
        if ( ! isset( $_SESSION['wpbf_csrf_' . $action] ) ) {
            return false;
        }
        
        $valid = hash_equals( $_SESSION['wpbf_csrf_' . $action], $token );
        
        // Clear token after use
        unset( $_SESSION['wpbf_csrf_' . $action] );
        
        return $valid;
    }
}
