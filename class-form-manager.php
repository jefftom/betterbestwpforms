<?php
/**
 * Admin Form Manager
 *
 * @package WPBetterForms
 * @since 1.0.0
 */

namespace WPBetterForms\Admin;

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Form Manager Class
 */
class FormManager {
    
    /**
     * Database instance
     */
    private $db;
    
    /**
     * Constructor
     */
    public function __construct() {
        $this->db = new \WPBetterForms\Database();
        $this->init_hooks();
    }
    
    /**
     * Initialize hooks
     */
    private function init_hooks() {
        add_action( 'admin_menu', [ $this, 'add_menu_pages' ] );
        add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_assets' ] );
        add_action( 'wp_ajax_wpbf_get_form_list', [ $this, 'ajax_get_form_list' ] );
        add_action( 'wp_ajax_wpbf_duplicate_form', [ $this, 'ajax_duplicate_form' ] );
        add_action( 'wp_ajax_wpbf_delete_form', [ $this, 'ajax_delete_form' ] );
    }
    
    /**
     * Render forms list page
     */
    public function render_forms_page() {
        ?>
        <div class="wrap wpbf-admin-wrap">
            <h1 class="wp-heading-inline"><?php _e( 'Forms', 'wp-betterforms' ); ?></h1>
            <a href="<?php echo admin_url( 'admin.php?page=wpbf-new' ); ?>" class="page-title-action">
                <?php _e( 'Add New', 'wp-betterforms' ); ?>
            </a>
            
            <hr class="wp-header-end">
            
            <?php $this->show_notices(); ?>
            
            <div class="wpbf-forms-list">
                <div class="tablenav top">
                    <div class="alignleft actions">
                        <select id="bulk-action-selector-top">
                            <option value="-1"><?php _e( 'Bulk Actions', 'wp-betterforms' ); ?></option>
                            <option value="delete"><?php _e( 'Delete', 'wp-betterforms' ); ?></option>
                            <option value="duplicate"><?php _e( 'Duplicate', 'wp-betterforms' ); ?></option>
                        </select>
                        <button class="button action"><?php _e( 'Apply', 'wp-betterforms' ); ?></button>
                    </div>
                    
                    <div class="alignright">
                        <input type="search" id="form-search" placeholder="<?php _e( 'Search forms...', 'wp-betterforms' ); ?>">
                    </div>
                </div>
                
                <table class="wp-list-table widefat fixed striped">
                    <thead>
                        <tr>
                            <td class="manage-column column-cb check-column">
                                <input type="checkbox" id="cb-select-all">
                            </td>
                            <th class="manage-column column-title column-primary">
                                <?php _e( 'Title', 'wp-betterforms' ); ?>
                            </th>
                            <th class="manage-column"><?php _e( 'Shortcode', 'wp-betterforms' ); ?></th>
                            <th class="manage-column"><?php _e( 'Entries', 'wp-betterforms' ); ?></th>
                            <th class="manage-column"><?php _e( 'Conversion', 'wp-betterforms' ); ?></th>
                            <th class="manage-column"><?php _e( 'Created', 'wp-betterforms' ); ?></th>
                        </tr>
                    </thead>
                    <tbody id="wpbf-forms-tbody">
                        <?php $this->render_forms_rows(); ?>
                    </tbody>
                </table>
                
                <div class="tablenav bottom">
                    <?php $this->render_pagination(); ?>
                </div>
            </div>
        </div>
        <?php
    }
    
    /**
     * Render form rows
     */
    private function render_forms_rows() {
        $paged = isset( $_GET['paged'] ) ? max( 1, intval( $_GET['paged'] ) ) : 1;
        $per_page = 20;
        
        $forms = $this->db->get_forms( [
            'limit' => $per_page,
            'offset' => ( $paged - 1 ) * $per_page,
        ] );
        
        if ( empty( $forms ) ) {
            ?>
            <tr>
                <td colspan="6" class="no-items">
                    <?php _e( 'No forms found.', 'wp-betterforms' ); ?>
                    <a href="<?php echo admin_url( 'admin.php?page=wpbf-new' ); ?>">
                        <?php _e( 'Create your first form', 'wp-betterforms' ); ?>
                    </a>
                </td>
            </tr>
            <?php
            return;
        }
        
        foreach ( $forms as $form ) {
            $edit_url = admin_url( 'admin.php?page=wpbf-edit&form_id=' . $form->id );
            $entries_url = admin_url( 'admin.php?page=wpbf-entries&form_id=' . $form->id );
            
            $stats = $this->db->get_statistics( $form->id );
            $entries_count = $stats['total_entries'];
            $conversion_rate = $stats['conversion_rate'];
            
            ?>
            <tr>
                <th scope="row" class="check-column">
                    <input type="checkbox" name="form[]" value="<?php echo $form->id; ?>">
                </th>
                <td class="title column-title has-row-actions column-primary">
                    <strong>
                        <a href="<?php echo esc_url( $edit_url ); ?>" class="row-title">
                            <?php echo esc_html( $form->title ); ?>
                        </a>
                    </strong>
                    <div class="row-actions">
                        <span class="edit">
                            <a href="<?php echo esc_url( $edit_url ); ?>"><?php _e( 'Edit', 'wp-betterforms' ); ?></a> |
                        </span>
                        <span class="duplicate">
                            <a href="#" data-form-id="<?php echo $form->id; ?>" class="wpbf-duplicate-form">
                                <?php _e( 'Duplicate', 'wp-betterforms' ); ?>
                            </a> |
                        </span>
                        <span class="trash">
                            <a href="#" data-form-id="<?php echo $form->id; ?>" class="wpbf-delete-form">
                                <?php _e( 'Trash', 'wp-betterforms' ); ?>
                            </a>
                        </span>
                    </div>
                </td>
                <td>
                    <input type="text" class="wpbf-shortcode" value="[wpbetterforms id=&quot;<?php echo $form->id; ?>&quot;]" readonly>
                </td>
                <td>
                    <a href="<?php echo esc_url( $entries_url ); ?>">
                        <?php echo number_format_i18n( $entries_count ); ?>
                    </a>
                </td>
                <td>
                    <?php echo esc_html( $conversion_rate . '%' ); ?>
                </td>
                <td>
                    <?php echo esc_html( date_i18n( get_option( 'date_format' ), strtotime( $form->created_at ) ) ); ?>
                </td>
            </tr>
            <?php
        }
    }
    
    /**
     * Render pagination
     */
    private function render_pagination() {
        $total_forms = $this->db->wpdb->get_var( 
            "SELECT COUNT(*) FROM {$this->db->get_table( 'forms' )} WHERE status = 'active'" 
        );
        
        $per_page = 20;
        $total_pages = ceil( $total_forms / $per_page );
        $current_page = isset( $_GET['paged'] ) ? max( 1, intval( $_GET['paged'] ) ) : 1;
        
        if ( $total_pages <= 1 ) {
            return;
        }
        
        $page_links = paginate_links( [
            'base' => add_query_arg( 'paged', '%#%' ),
            'format' => '',
            'prev_text' => '&laquo;',
            'next_text' => '&raquo;',
            'total' => $total_pages,
            'current' => $current_page,
        ] );
        
        if ( $page_links ) {
            echo '<div class="tablenav-pages">' . $page_links . '</div>';
        }
    }
    
    /**
     * Show admin notices
     */
    private function show_notices() {
        if ( isset( $_GET['message'] ) ) {
            $message = '';
            $type = 'success';
            
            switch ( $_GET['message'] ) {
                case 'created':
                    $message = __( 'Form created successfully.', 'wp-betterforms' );
                    break;
                case 'updated':
                    $message = __( 'Form updated successfully.', 'wp-betterforms' );
                    break;
                case 'deleted':
                    $message = __( 'Form deleted successfully.', 'wp-betterforms' );
                    break;
                case 'duplicated':
                    $message = __( 'Form duplicated successfully.', 'wp-betterforms' );
                    break;
                case 'error':
                    $message = __( 'An error occurred. Please try again.', 'wp-betterforms' );
                    $type = 'error';
                    break;
            }
            
            if ( $message ) {
                printf( 
                    '<div class="notice notice-%s is-dismissible"><p>%s</p></div>',
                    esc_attr( $type ),
                    esc_html( $message )
                );
            }
        }
    }
    
    /**
     * AJAX: Get form list
     */
    public function ajax_get_form_list() {
        check_ajax_referer( 'wpbf-admin', 'nonce' );
        
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( -1 );
        }
        
        $forms = $this->db->get_forms();
        
        wp_send_json_success( $forms );
    }
    
    /**
     * AJAX: Duplicate form
     */
    public function ajax_duplicate_form() {
        check_ajax_referer( 'wpbf-admin', 'nonce' );
        
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( -1 );
        }
        
        $form_id = isset( $_POST['form_id'] ) ? intval( $_POST['form_id'] ) : 0;
        
        if ( ! $form_id ) {
            wp_send_json_error( [ 'message' => __( 'Invalid form ID', 'wp-betterforms' ) ] );
        }
        
        // Get original form
        $form = $this->db->get_form( $form_id );
        
        if ( ! $form ) {
            wp_send_json_error( [ 'message' => __( 'Form not found', 'wp-betterforms' ) ] );
        }
        
        // Create duplicate
        $new_form_data = [
            'title' => $form->title . ' (Copy)',
            'description' => $form->description,
            'settings' => $form->settings,
            'notifications' => $form->notifications,
            'confirmations' => $form->confirmations,
        ];
        
        $new_form_id = $this->db->create_form( $new_form_data );
        
        if ( ! $new_form_id ) {
            wp_send_json_error( [ 'message' => __( 'Failed to duplicate form', 'wp-betterforms' ) ] );
        }
        
        // Duplicate fields
        foreach ( $form->fields as $field ) {
            $this->db->wpdb->insert(
                $this->db->get_table( 'form_fields' ),
                [
                    'form_id' => $new_form_id,
                    'type' => $field->type,
                    'label' => $field->label,
                    'name' => $field->name,
                    'settings' => $field->settings,
                    'validation' => $field->validation,
                    'conditional_logic' => $field->conditional_logic,
                    'field_order' => $field->field_order,
                ]
            );
        }
        
        wp_send_json_success( [
            'message' => __( 'Form duplicated successfully', 'wp-betterforms' ),
            'form_id' => $new_form_id,
        ] );
    }
    
    /**
     * AJAX: Delete form
     */
    public function ajax_delete_form() {
        check_ajax_referer( 'wpbf-admin', 'nonce' );
        
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( -1 );
        }
        
        $form_id = isset( $_POST['form_id'] ) ? intval( $_POST['form_id'] ) : 0;
        
        if ( ! $form_id ) {
            wp_send_json_error( [ 'message' => __( 'Invalid form ID', 'wp-betterforms' ) ] );
        }
        
        $result = $this->db->delete_form( $form_id );
        
        if ( $result ) {
            wp_send_json_success( [
                'message' => __( 'Form deleted successfully', 'wp-betterforms' ),
            ] );
        } else {
            wp_send_json_error( [
                'message' => __( 'Failed to delete form', 'wp-betterforms' ),
            ] );
        }
    }
}
