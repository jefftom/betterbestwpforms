<?php
/**
 * Database Class
 *
 * Handles all database operations with prepared statements and caching
 *
 * @package WPBetterForms
 * @since 1.0.0
 */

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Database handler class
 */
class WPBF_Database {
    
    /**
     * Instance
     *
     * @var WPBF_Database
     */
    private static $instance = null;
    
    /**
     * WordPress database object
     *
     * @var wpdb
     */
    private $wpdb;
    
    /**
     * Table names
     *
     * @var array
     */
    private $tables = [];
    
    /**
     * Get instance
     *
     * @return WPBF_Database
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
        global $wpdb;
        $this->wpdb = $wpdb;
        
        // Set table names
        $this->tables = [
            'forms' => $wpdb->prefix . 'wpbf_forms',
            'fields' => $wpdb->prefix . 'wpbf_form_fields',
            'entries' => $wpdb->prefix . 'wpbf_entries',
            'entry_values' => $wpdb->prefix . 'wpbf_entry_values',
            'entry_notes' => $wpdb->prefix . 'wpbf_entry_notes',
            'activity_log' => $wpdb->prefix . 'wpbf_activity_log',
            'email_queue' => $wpdb->prefix . 'wpbf_email_queue',
            'webhook_queue' => $wpdb->prefix . 'wpbf_webhook_queue',
        ];
    }
    
    /**
     * Get table name
     *
     * @param string $table
     * @return string
     */
    public function get_table( $table ) {
        return isset( $this->tables[$table] ) ? $this->tables[$table] : '';
    }
    
    /**
     * Insert form
     *
     * @param array $data
     * @return int|false Form ID on success, false on failure
     */
    public function insert_form( $data ) {
        $defaults = [
            'title' => '',
            'slug' => '',
            'description' => '',
            'settings' => [],
            'status' => 'publish',
            'created_by' => get_current_user_id(),
        ];
        
        $data = wp_parse_args( $data, $defaults );
        
        // Encode settings if array
        if ( is_array( $data['settings'] ) ) {
            $data['settings'] = wp_json_encode( $data['settings'] );
        }
        
        // Generate unique slug if not provided
        if ( empty( $data['slug'] ) ) {
            $data['slug'] = $this->generate_unique_slug( sanitize_title( $data['title'] ), 'forms' );
        }
        
        $result = $this->wpdb->insert(
            $this->tables['forms'],
            [
                'title' => $data['title'],
                'slug' => $data['slug'],
                'description' => $data['description'],
                'settings' => $data['settings'],
                'status' => $data['status'],
                'created_by' => $data['created_by'],
            ],
            [ '%s', '%s', '%s', '%s', '%s', '%d' ]
        );
        
        if ( $result === false ) {
            return false;
        }
        
        $form_id = $this->wpdb->insert_id;
        
        // Clear cache
        $this->clear_form_cache();
        
        return $form_id;
    }
    
    /**
     * Update form
     *
     * @param int $form_id
     * @param array $data
     * @return bool
     */
    public function update_form( $form_id, $data ) {
        // Encode settings if array
        if ( isset( $data['settings'] ) && is_array( $data['settings'] ) ) {
            $data['settings'] = wp_json_encode( $data['settings'] );
        }
        
        // Update timestamp
        $data['updated_at'] = current_time( 'mysql' );
        
        $result = $this->wpdb->update(
            $this->tables['forms'],
            $data,
            [ 'id' => $form_id ],
            null,
            [ '%d' ]
        );
        
        // Clear cache
        $this->clear_form_cache( $form_id );
        
        return $result !== false;
    }
    
    /**
     * Delete form
     *
     * @param int $form_id
     * @return bool
     */
    public function delete_form( $form_id ) {
        // Delete form
        $result = $this->wpdb->delete(
            $this->tables['forms'],
            [ 'id' => $form_id ],
            [ '%d' ]
        );
        
        if ( $result === false ) {
            return false;
        }
        
        // Delete related data
        $this->wpdb->delete( $this->tables['fields'], [ 'form_id' => $form_id ], [ '%d' ] );
        $this->wpdb->delete( $this->tables['entries'], [ 'form_id' => $form_id ], [ '%d' ] );
        
        // Clear cache
        $this->clear_form_cache( $form_id );
        
        return true;
    }
    
    /**
     * Get form
     *
     * @param int $form_id
     * @return object|null
     */
    public function get_form( $form_id ) {
        // Check cache
        $cache_key = 'wpbf_form_' . $form_id;
        $form = wp_cache_get( $cache_key, 'wpbf' );
        
        if ( false === $form ) {
            $form = $this->wpdb->get_row(
                $this->wpdb->prepare(
                    "SELECT * FROM {$this->tables['forms']} WHERE id = %d",
                    $form_id
                )
            );
            
            if ( $form ) {
                // Decode settings
                if ( $form->settings ) {
                    $form->settings = json_decode( $form->settings, true );
                }
                
                // Get fields
                $form->fields = $this->get_form_fields( $form_id );
                
                // Cache for 1 hour
                wp_cache_set( $cache_key, $form, 'wpbf', HOUR_IN_SECONDS );
            }
        }
        
        return $form;
    }
    
    /**
     * Get forms
     *
     * @param array $args
     * @return array
     */
    public function get_forms( $args = [] ) {
        $defaults = [
            'status' => '',
            'orderby' => 'title',
            'order' => 'ASC',
            'limit' => -1,
            'offset' => 0,
            'search' => '',
        ];
        
        $args = wp_parse_args( $args, $defaults );
        
        $where = '1=1';
        $values = [];
        
        if ( ! empty( $args['status'] ) ) {
            $where .= ' AND status = %s';
            $values[] = $args['status'];
        }
        
        if ( ! empty( $args['search'] ) ) {
            $where .= ' AND (title LIKE %s OR description LIKE %s)';
            $search = '%' . $this->wpdb->esc_like( $args['search'] ) . '%';
            $values[] = $search;
            $values[] = $search;
        }
        
        $orderby = in_array( $args['orderby'], [ 'id', 'title', 'created_at', 'updated_at' ], true ) 
            ? $args['orderby'] 
            : 'title';
        
        $order = in_array( strtoupper( $args['order'] ), [ 'ASC', 'DESC' ], true ) 
            ? strtoupper( $args['order'] ) 
            : 'ASC';
        
        $query = "SELECT * FROM {$this->tables['forms']} WHERE {$where} ORDER BY {$orderby} {$order}";
        
        if ( $args['limit'] > 0 ) {
            $query .= ' LIMIT %d OFFSET %d';
            $values[] = $args['limit'];
            $values[] = $args['offset'];
        }
        
        if ( ! empty( $values ) ) {
            $query = $this->wpdb->prepare( $query, $values );
        }
        
        return $this->wpdb->get_results( $query );
    }
    
    /**
     * Get form fields
     *
     * @param int $form_id
     * @return array
     */
    public function get_form_fields( $form_id ) {
        $fields = $this->wpdb->get_results(
            $this->wpdb->prepare(
                "SELECT * FROM {$this->tables['fields']} 
                WHERE form_id = %d 
                ORDER BY position, id",
                $form_id
            )
        );
        
        // Decode settings for each field
        foreach ( $fields as $field ) {
            if ( $field->settings ) {
                $field->settings = json_decode( $field->settings, true );
            }
        }
        
        return $fields;
    }
    
    /**
     * Insert form field
     *
     * @param array $data
     * @return int|false Field ID on success, false on failure
     */
    public function insert_field( $data ) {
        $defaults = [
            'form_id' => 0,
            'type' => 'text',
            'label' => '',
            'name' => '',
            'settings' => [],
            'position' => 0,
            'parent_id' => 0,
        ];
        
        $data = wp_parse_args( $data, $defaults );
        
        // Encode settings if array
        if ( is_array( $data['settings'] ) ) {
            $data['settings'] = wp_json_encode( $data['settings'] );
        }
        
        // Generate name if not provided
        if ( empty( $data['name'] ) ) {
            $data['name'] = 'field_' . uniqid();
        }
        
        $result = $this->wpdb->insert(
            $this->tables['fields'],
            [
                'form_id' => $data['form_id'],
                'type' => $data['type'],
                'label' => $data['label'],
                'name' => $data['name'],
                'settings' => $data['settings'],
                'position' => $data['position'],
                'parent_id' => $data['parent_id'],
            ],
            [ '%d', '%s', '%s', '%s', '%s', '%d', '%d' ]
        );
        
        if ( $result === false ) {
            return false;
        }
        
        // Clear form cache
        $this->clear_form_cache( $data['form_id'] );
        
        return $this->wpdb->insert_id;
    }
    
    /**
     * Update form fields
     *
     * @param int $form_id
     * @param array $fields
     * @return bool
     */
    public function update_form_fields( $form_id, $fields ) {
        // Delete existing fields
        $this->wpdb->delete(
            $this->tables['fields'],
            [ 'form_id' => $form_id ],
            [ '%d' ]
        );
        
        // Insert new fields
        foreach ( $fields as $position => $field ) {
            $field['form_id'] = $form_id;
            $field['position'] = $position;
            $this->insert_field( $field );
        }
        
        // Clear form cache
        $this->clear_form_cache( $form_id );
        
        return true;
    }
    
    /**
     * Insert entry
     *
     * @param array $data
     * @return int|false Entry ID on success, false on failure
     */
    public function insert_entry( $data ) {
        $defaults = [
            'form_id' => 0,
            'user_id' => get_current_user_id(),
            'ip_address' => wpbf_get_ip_address(),
            'user_agent' => isset( $_SERVER['HTTP_USER_AGENT'] ) ? $_SERVER['HTTP_USER_AGENT'] : '',
            'referer_url' => isset( $_SERVER['HTTP_REFERER'] ) ? $_SERVER['HTTP_REFERER'] : '',
            'status' => 'submitted',
            'is_read' => 0,
            'is_starred' => 0,
        ];
        
        $data = wp_parse_args( $data, $defaults );
        
        $result = $this->wpdb->insert(
            $this->tables['entries'],
            [
                'form_id' => $data['form_id'],
                'user_id' => $data['user_id'],
                'ip_address' => $data['ip_address'],
                'user_agent' => $data['user_agent'],
                'referer_url' => $data['referer_url'],
                'status' => $data['status'],
                'is_read' => $data['is_read'],
                'is_starred' => $data['is_starred'],
            ],
            [ '%d', '%d', '%s', '%s', '%s', '%s', '%d', '%d' ]
        );
        
        if ( $result === false ) {
            return false;
        }
        
        return $this->wpdb->insert_id;
    }
    
    /**
     * Insert entry values
     *
     * @param int $entry_id
     * @param array $values
     * @return bool
     */
    public function insert_entry_values( $entry_id, $values ) {
        foreach ( $values as $field_id => $value ) {
            // Handle arrays (checkboxes, multi-select)
            if ( is_array( $value ) ) {
                $value = implode( ', ', $value );
            }
            
            // Determine if numeric
            $value_numeric = is_numeric( $value ) ? $value : null;
            
            $this->wpdb->insert(
                $this->tables['entry_values'],
                [
                    'entry_id' => $entry_id,
                    'field_id' => $field_id,
                    'value' => $value,
                    'value_numeric' => $value_numeric,
                ],
                [ '%d', '%d', '%s', '%f' ]
            );
        }
        
        return true;
    }
    
    /**
     * Get entries
     *
     * @param array $args
     * @return array
     */
    public function get_entries( $args = [] ) {
        $defaults = [
            'form_id' => 0,
            'user_id' => 0,
            'status' => '',
            'is_read' => null,
            'is_starred' => null,
            'date_from' => '',
            'date_to' => '',
            'orderby' => 'created_at',
            'order' => 'DESC',
            'limit' => 20,
            'offset' => 0,
        ];
        
        $args = wp_parse_args( $args, $defaults );
        
        $where = '1=1';
        $values = [];
        
        if ( ! empty( $args['form_id'] ) ) {
            $where .= ' AND form_id = %d';
            $values[] = $args['form_id'];
        }
        
        if ( ! empty( $args['user_id'] ) ) {
            $where .= ' AND user_id = %d';
            $values[] = $args['user_id'];
        }
        
        if ( ! empty( $args['status'] ) ) {
            $where .= ' AND status = %s';
            $values[] = $args['status'];
        }
        
        if ( $args['is_read'] !== null ) {
            $where .= ' AND is_read = %d';
            $values[] = (int) $args['is_read'];
        }
        
        if ( $args['is_starred'] !== null ) {
            $where .= ' AND is_starred = %d';
            $values[] = (int) $args['is_starred'];
        }
        
        if ( ! empty( $args['date_from'] ) ) {
            $where .= ' AND created_at >= %s';
            $values[] = $args['date_from'];
        }
        
        if ( ! empty( $args['date_to'] ) ) {
            $where .= ' AND created_at <= %s';
            $values[] = $args['date_to'];
        }
        
        $orderby = in_array( $args['orderby'], [ 'id', 'created_at', 'updated_at' ], true ) 
            ? $args['orderby'] 
            : 'created_at';
        
        $order = in_array( strtoupper( $args['order'] ), [ 'ASC', 'DESC' ], true ) 
            ? strtoupper( $args['order'] ) 
            : 'DESC';
        
        $query = "SELECT * FROM {$this->tables['entries']} WHERE {$where} ORDER BY {$orderby} {$order}";
        
        if ( $args['limit'] > 0 ) {
            $query .= ' LIMIT %d OFFSET %d';
            $values[] = $args['limit'];
            $values[] = $args['offset'];
        }
        
        if ( ! empty( $values ) ) {
            $query = $this->wpdb->prepare( $query, $values );
        }
        
        return $this->wpdb->get_results( $query );
    }
    
    /**
     * Get entry
     *
     * @param int $entry_id
     * @return object|null
     */
    public function get_entry( $entry_id ) {
        $entry = $this->wpdb->get_row(
            $this->wpdb->prepare(
                "SELECT * FROM {$this->tables['entries']} WHERE id = %d",
                $entry_id
            )
        );
        
        if ( $entry ) {
            // Get entry values
            $entry->values = $this->get_entry_values( $entry_id );
            
            // Get entry notes
            $entry->notes = $this->get_entry_notes( $entry_id );
        }
        
        return $entry;
    }
    
    /**
     * Get entry values
     *
     * @param int $entry_id
     * @return array
     */
    public function get_entry_values( $entry_id ) {
        return $this->wpdb->get_results(
            $this->wpdb->prepare(
                "SELECT v.*, f.label, f.type, f.name
                FROM {$this->tables['entry_values']} v
                JOIN {$this->tables['fields']} f ON v.field_id = f.id
                WHERE v.entry_id = %d",
                $entry_id
            )
        );
    }
    
    /**
     * Get entry notes
     *
     * @param int $entry_id
     * @return array
     */
    public function get_entry_notes( $entry_id ) {
        return $this->wpdb->get_results(
            $this->wpdb->prepare(
                "SELECT n.*, u.display_name
                FROM {$this->tables['entry_notes']} n
                LEFT JOIN {$this->wpdb->users} u ON n.user_id = u.ID
                WHERE n.entry_id = %d
                ORDER BY n.created_at DESC",
                $entry_id
            )
        );
    }
    
    /**
     * Update entry status
     *
     * @param int $entry_id
     * @param string $status
     * @return bool
     */
    public function update_entry_status( $entry_id, $status ) {
        return $this->wpdb->update(
            $this->tables['entries'],
            [ 'status' => $status, 'updated_at' => current_time( 'mysql' ) ],
            [ 'id' => $entry_id ],
            [ '%s', '%s' ],
            [ '%d' ]
        ) !== false;
    }
    
    /**
     * Mark entry as read
     *
     * @param int $entry_id
     * @return bool
     */
    public function mark_entry_read( $entry_id ) {
        return $this->wpdb->update(
            $this->tables['entries'],
            [ 'is_read' => 1 ],
            [ 'id' => $entry_id ],
            [ '%d' ],
            [ '%d' ]
        ) !== false;
    }
    
    /**
     * Toggle entry star
     *
     * @param int $entry_id
     * @return bool
     */
    public function toggle_entry_star( $entry_id ) {
        $entry = $this->get_entry( $entry_id );
        
        if ( ! $entry ) {
            return false;
        }
        
        return $this->wpdb->update(
            $this->tables['entries'],
            [ 'is_starred' => $entry->is_starred ? 0 : 1 ],
            [ 'id' => $entry_id ],
            [ '%d' ],
            [ '%d' ]
        ) !== false;
    }
    
    /**
     * Add entry note
     *
     * @param int $entry_id
     * @param string $note
     * @param int $user_id
     * @return int|false
     */
    public function add_entry_note( $entry_id, $note, $user_id = null ) {
        if ( ! $user_id ) {
            $user_id = get_current_user_id();
        }
        
        $result = $this->wpdb->insert(
            $this->tables['entry_notes'],
            [
                'entry_id' => $entry_id,
                'user_id' => $user_id,
                'note' => $note,
            ],
            [ '%d', '%d', '%s' ]
        );
        
        return $result ? $this->wpdb->insert_id : false;
    }
    
    /**
     * Delete entry
     *
     * @param int $entry_id
     * @return bool
     */
    public function delete_entry( $entry_id ) {
        // Delete entry
        $result = $this->wpdb->delete(
            $this->tables['entries'],
            [ 'id' => $entry_id ],
            [ '%d' ]
        );
        
        if ( $result === false ) {
            return false;
        }
        
        // Delete related data
        $this->wpdb->delete( $this->tables['entry_values'], [ 'entry_id' => $entry_id ], [ '%d' ] );
        $this->wpdb->delete( $this->tables['entry_notes'], [ 'entry_id' => $entry_id ], [ '%d' ] );
        
        return true;
    }
    
    /**
     * Get statistics
     *
     * @param int $form_id
     * @param array $args
     * @return array
     */
    public function get_statistics( $form_id = 0, $args = [] ) {
        $defaults = [
            'date_from' => date( 'Y-m-d', strtotime( '-30 days' ) ),
            'date_to' => date( 'Y-m-d' ),
        ];
        
        $args = wp_parse_args( $args, $defaults );
        
        $where = 'WHERE created_at >= %s AND created_at <= %s';
        $values = [ $args['date_from'] . ' 00:00:00', $args['date_to'] . ' 23:59:59' ];
        
        if ( $form_id ) {
            $where .= ' AND form_id = %d';
            $values[] = $form_id;
        }
        
        // Total entries
        $total = $this->wpdb->get_var(
            $this->wpdb->prepare(
                "SELECT COUNT(*) FROM {$this->tables['entries']} {$where}",
                $values
            )
        );
        
        // Entries by date
        $by_date = $this->wpdb->get_results(
            $this->wpdb->prepare(
                "SELECT DATE(created_at) as date, COUNT(*) as count
                FROM {$this->tables['entries']}
                {$where}
                GROUP BY DATE(created_at)
                ORDER BY date",
                $values
            )
        );
        
        // Top forms
        $top_forms = $this->wpdb->get_results(
            $this->wpdb->prepare(
                "SELECT f.id, f.title, COUNT(e.id) as count
                FROM {$this->tables['forms']} f
                LEFT JOIN {$this->tables['entries']} e ON f.id = e.form_id
                WHERE e.created_at >= %s AND e.created_at <= %s
                GROUP BY f.id
                ORDER BY count DESC
                LIMIT 10",
                $args['date_from'] . ' 00:00:00',
                $args['date_to'] . ' 23:59:59'
            )
        );
        
        return [
            'total' => (int) $total,
            'by_date' => $by_date,
            'top_forms' => $top_forms,
        ];
    }
    
    /**
     * Generate unique slug
     *
     * @param string $slug
     * @param string $table
     * @return string
     */
    private function generate_unique_slug( $slug, $table ) {
        $original_slug = $slug;
        $count = 1;
        
        while ( $this->wpdb->get_var(
            $this->wpdb->prepare(
                "SELECT id FROM {$this->tables[$table]} WHERE slug = %s",
                $slug
            )
        ) ) {
            $slug = $original_slug . '-' . $count;
            $count++;
        }
        
        return $slug;
    }
    
    /**
     * Clear form cache
     *
     * @param int $form_id Optional specific form ID
     */
    private function clear_form_cache( $form_id = null ) {
        if ( $form_id ) {
            wp_cache_delete( 'wpbf_form_' . $form_id, 'wpbf' );
        } else {
            wp_cache_flush();
        }
    }
    
    /**
     * Run query with error handling
     *
     * @param string $query
     * @return mixed
     */
    public function query( $query ) {
        $result = $this->wpdb->query( $query );
        
        if ( $result === false ) {
            $logger = new WPBF_Logger();
            $logger->log( 'error', 'Database query failed', [
                'query' => $query,
                'error' => $this->wpdb->last_error,
            ] );
        }
        
        return $result;
    }
}
