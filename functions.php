<?php
/**
 * Helper Functions
 *
 * Common utility functions used throughout the plugin
 *
 * @package WPBetterForms
 * @since 1.0.0
 */

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Get a form by ID
 *
 * @param int $form_id
 * @return object|false
 */
function wpbf_get_form( $form_id ) {
    global $wpdb;
    
    $form_id = absint( $form_id );
    
    if ( ! $form_id ) {
        return false;
    }
    
    // Check cache first
    $cache_key = 'wpbf_form_' . $form_id;
    $form = wp_cache_get( $cache_key, 'wpbf' );
    
    if ( false === $form ) {
        $table = $wpdb->prefix . 'wpbf_forms';
        $form = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT * FROM {$table} WHERE id = %d AND status = 'publish'",
                $form_id
            )
        );
        
        if ( $form ) {
            // Get fields
            $fields_table = $wpdb->prefix . 'wpbf_form_fields';
            $form->fields = $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT * FROM {$fields_table} WHERE form_id = %d ORDER BY position",
                    $form_id
                )
            );
            
            // Decode settings
            if ( $form->settings ) {
                $form->settings = json_decode( $form->settings, true );
            }
            
            // Decode field settings
            foreach ( $form->fields as $field ) {
                if ( $field->settings ) {
                    $field->settings = json_decode( $field->settings, true );
                }
            }
            
            // Cache for 1 hour
            wp_cache_set( $cache_key, $form, 'wpbf', HOUR_IN_SECONDS );
        }
    }
    
    return $form;
}

/**
 * Get all forms
 *
 * @param array $args Query arguments
 * @return array
 */
function wpbf_get_forms( $args = [] ) {
    global $wpdb;
    
    $defaults = [
        'status' => 'publish',
        'orderby' => 'title',
        'order' => 'ASC',
        'limit' => -1,
        'offset' => 0,
    ];
    
    $args = wp_parse_args( $args, $defaults );
    
    $table = $wpdb->prefix . 'wpbf_forms';
    
    $query = "SELECT * FROM {$table} WHERE 1=1";
    
    if ( $args['status'] ) {
        $query .= $wpdb->prepare( " AND status = %s", $args['status'] );
    }
    
    $query .= " ORDER BY {$args['orderby']} {$args['order']}";
    
    if ( $args['limit'] > 0 ) {
        $query .= $wpdb->prepare( " LIMIT %d OFFSET %d", $args['limit'], $args['offset'] );
    }
    
    return $wpdb->get_results( $query );
}

/**
 * Render a form
 *
 * @param int $form_id
 * @param array $args
 * @return string
 */
function wpbf_render_form( $form_id, $args = [] ) {
    $defaults = [
        'title' => true,
        'description' => true,
        'ajax' => true,
    ];
    
    $args = wp_parse_args( $args, $defaults );
    
    // Get form renderer
    require_once WPBF_PLUGIN_DIR . 'includes/frontend/class-wpbf-form-renderer.php';
    $renderer = new WPBF_Form_Renderer();
    
    return $renderer->render( $form_id, $args );
}

/**
 * Sanitize form data
 *
 * @param array $data
 * @param string $field_type
 * @return mixed
 */
function wpbf_sanitize_field_value( $data, $field_type ) {
    switch ( $field_type ) {
        case 'email':
            return sanitize_email( $data );
            
        case 'url':
            return esc_url_raw( $data );
            
        case 'number':
            return is_numeric( $data ) ? $data : 0;
            
        case 'tel':
            return preg_replace( '/[^0-9+\-\(\) ]/', '', $data );
            
        case 'textarea':
            return sanitize_textarea_field( $data );
            
        case 'checkbox':
            return is_array( $data ) ? array_map( 'sanitize_text_field', $data ) : [];
            
        case 'select':
        case 'radio':
        case 'text':
        default:
            return sanitize_text_field( $data );
    }
}

/**
 * Validate field value
 *
 * @param mixed $value
 * @param array $field
 * @return bool|WP_Error
 */
function wpbf_validate_field( $value, $field ) {
    $errors = [];
    
    // Required check
    if ( ! empty( $field['settings']['required'] ) && empty( $value ) ) {
        $errors[] = sprintf(
            /* translators: %s: Field label */
            __( '%s is required.', 'wp-betterforms' ),
            $field['label']
        );
    }
    
    // Type-specific validation
    switch ( $field['type'] ) {
        case 'email':
            if ( ! empty( $value ) && ! is_email( $value ) ) {
                $errors[] = __( 'Please enter a valid email address.', 'wp-betterforms' );
            }
            break;
            
        case 'url':
            if ( ! empty( $value ) && ! filter_var( $value, FILTER_VALIDATE_URL ) ) {
                $errors[] = __( 'Please enter a valid URL.', 'wp-betterforms' );
            }
            break;
            
        case 'number':
            if ( ! empty( $value ) && ! is_numeric( $value ) ) {
                $errors[] = __( 'Please enter a valid number.', 'wp-betterforms' );
            }
            
            // Min/max validation
            if ( isset( $field['settings']['min'] ) && $value < $field['settings']['min'] ) {
                $errors[] = sprintf(
                    /* translators: %s: Minimum value */
                    __( 'Value must be at least %s.', 'wp-betterforms' ),
                    $field['settings']['min']
                );
            }
            
            if ( isset( $field['settings']['max'] ) && $value > $field['settings']['max'] ) {
                $errors[] = sprintf(
                    /* translators: %s: Maximum value */
                    __( 'Value must not exceed %s.', 'wp-betterforms' ),
                    $field['settings']['max']
                );
            }
            break;
    }
    
    // Custom validation
    $custom_errors = apply_filters( 'wpbf_validate_field', [], $value, $field );
    $errors = array_merge( $errors, $custom_errors );
    
    if ( ! empty( $errors ) ) {
        return new WP_Error( 'validation_error', implode( ' ', $errors ) );
    }
    
    return true;
}

/**
 * Get user IP address
 *
 * @return string
 */
function wpbf_get_ip_address() {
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
 * Format bytes to human readable
 *
 * @param int $bytes
 * @param int $precision
 * @return string
 */
function wpbf_format_bytes( $bytes, $precision = 2 ) {
    $units = [ 'B', 'KB', 'MB', 'GB', 'TB' ];
    
    $bytes = max( $bytes, 0 );
    $pow = floor( ( $bytes ? log( $bytes ) : 0 ) / log( 1024 ) );
    $pow = min( $pow, count( $units ) - 1 );
    
    $bytes /= pow( 1024, $pow );
    
    return round( $bytes, $precision ) . ' ' . $units[$pow];
}

/**
 * Check if form has conditional logic
 *
 * @param int $form_id
 * @return bool
 */
function wpbf_form_has_conditional_logic( $form_id ) {
    $form = wpbf_get_form( $form_id );
    
    if ( ! $form || empty( $form->fields ) ) {
        return false;
    }
    
    foreach ( $form->fields as $field ) {
        if ( ! empty( $field->settings['conditional_logic'] ) ) {
            return true;
        }
    }
    
    return false;
}

/**
 * Get form statistics
 *
 * @param int $form_id
 * @param string $period
 * @return array
 */
function wpbf_get_form_stats( $form_id, $period = 'all' ) {
    global $wpdb;
    
    $table = $wpdb->prefix . 'wpbf_entries';
    $where = $wpdb->prepare( "WHERE form_id = %d", $form_id );
    
    // Add date filter
    switch ( $period ) {
        case 'today':
            $where .= " AND DATE(created_at) = CURDATE()";
            break;
            
        case 'week':
            $where .= " AND created_at >= DATE_SUB(NOW(), INTERVAL 1 WEEK)";
            break;
            
        case 'month':
            $where .= " AND created_at >= DATE_SUB(NOW(), INTERVAL 1 MONTH)";
            break;
            
        case 'year':
            $where .= " AND created_at >= DATE_SUB(NOW(), INTERVAL 1 YEAR)";
            break;
    }
    
    // Get total entries
    $total = $wpdb->get_var( "SELECT COUNT(*) FROM {$table} {$where}" );
    
    // Get conversion rate (requires page views tracking)
    $views = get_post_meta( $form_id, '_wpbf_form_views', true );
    $conversion = $views > 0 ? round( ( $total / $views ) * 100, 2 ) : 0;
    
    return [
        'total_entries' => (int) $total,
        'form_views' => (int) $views,
        'conversion_rate' => $conversion,
    ];
}

/**
 * Check rate limiting
 *
 * @param string $identifier
 * @param int $max_attempts
 * @param int $window_seconds
 * @return bool True if allowed, false if rate limited
 */
function wpbf_check_rate_limit( $identifier, $max_attempts = 5, $window_seconds = 60 ) {
    $transient_key = 'wpbf_rate_limit_' . md5( $identifier );
    $attempts = get_transient( $transient_key );
    
    if ( false === $attempts ) {
        set_transient( $transient_key, 1, $window_seconds );
        return true;
    }
    
    if ( $attempts >= $max_attempts ) {
        return false;
    }
    
    set_transient( $transient_key, $attempts + 1, $window_seconds );
    return true;
}

/**
 * Send form notification email
 *
 * @param int $entry_id
 * @param array $notification
 * @return bool
 */
function wpbf_send_notification( $entry_id, $notification ) {
    global $wpdb;
    
    // Get entry data
    $entry_table = $wpdb->prefix . 'wpbf_entries';
    $values_table = $wpdb->prefix . 'wpbf_entry_values';
    
    $entry = $wpdb->get_row(
        $wpdb->prepare(
            "SELECT * FROM {$entry_table} WHERE id = %d",
            $entry_id
        )
    );
    
    if ( ! $entry ) {
        return false;
    }
    
    // Get form
    $form = wpbf_get_form( $entry->form_id );
    
    // Get entry values
    $values = $wpdb->get_results(
        $wpdb->prepare(
            "SELECT v.*, f.label, f.type 
             FROM {$values_table} v
             JOIN {$wpdb->prefix}wpbf_form_fields f ON v.field_id = f.id
             WHERE v.entry_id = %d",
            $entry_id
        )
    );
    
    // Prepare email data
    $to = wpbf_process_smart_tags( $notification['to'], $entry, $values );
    $subject = wpbf_process_smart_tags( $notification['subject'], $entry, $values );
    $message = wpbf_process_smart_tags( $notification['message'], $entry, $values );
    
    // Set headers
    $headers = [];
    $headers[] = 'Content-Type: text/html; charset=UTF-8';
    
    if ( ! empty( $notification['from_name'] ) && ! empty( $notification['from_email'] ) ) {
        $headers[] = sprintf(
            'From: %s <%s>',
            $notification['from_name'],
            $notification['from_email']
        );
    }
    
    if ( ! empty( $notification['reply_to'] ) ) {
        $headers[] = 'Reply-To: ' . $notification['reply_to'];
    }
    
    // Queue email
    $queue_table = $wpdb->prefix . 'wpbf_email_queue';
    $wpdb->insert(
        $queue_table,
        [
            'entry_id' => $entry_id,
            'recipient' => $to,
            'subject' => $subject,
            'body' => $message,
            'headers' => implode( "\r\n", $headers ),
            'status' => 'pending',
        ],
        [ '%d', '%s', '%s', '%s', '%s', '%s' ]
    );
    
    // Process immediately if not using queue
    if ( ! get_option( 'wpbf_use_email_queue', false ) ) {
        return wp_mail( $to, $subject, $message, $headers );
    }
    
    return true;
}

/**
 * Process smart tags in text
 *
 * @param string $text
 * @param object $entry
 * @param array $values
 * @return string
 */
function wpbf_process_smart_tags( $text, $entry, $values ) {
    // Entry tags
    $text = str_replace( '{entry_id}', $entry->id, $text );
    $text = str_replace( '{submission_date}', $entry->created_at, $text );
    $text = str_replace( '{ip_address}', $entry->ip_address, $text );
    
    // Field value tags
    foreach ( $values as $value ) {
        $tag = '{field:' . $value->field_id . '}';
        $text = str_replace( $tag, $value->value, $text );
        
        // Also support field label tags
        $label_tag = '{' . sanitize_title( $value->label ) . '}';
        $text = str_replace( $label_tag, $value->value, $text );
    }
    
    // Site tags
    $text = str_replace( '{site_title}', get_bloginfo( 'name' ), $text );
    $text = str_replace( '{site_url}', get_bloginfo( 'url' ), $text );
    $text = str_replace( '{admin_email}', get_bloginfo( 'admin_email' ), $text );
    
    // User tags
    if ( is_user_logged_in() ) {
        $user = wp_get_current_user();
        $text = str_replace( '{user_display_name}', $user->display_name, $text );
        $text = str_replace( '{user_email}', $user->user_email, $text );
        $text = str_replace( '{user_login}', $user->user_login, $text );
    }
    
    return apply_filters( 'wpbf_process_smart_tags', $text, $entry, $values );
}

/**
 * Check if plugin is in debug mode
 *
 * @return bool
 */
function wpbf_is_debug() {
    return defined( 'WPBF_DEBUG' ) && WPBF_DEBUG;
}

/**
 * Log debug message
 *
 * @param string $message
 * @param array $context
 */
function wpbf_debug( $message, $context = [] ) {
    if ( ! wpbf_is_debug() ) {
        return;
    }
    
    $logger = new WPBF_Logger();
    $logger->log( 'debug', $message, $context );
}
