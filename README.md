# WP BetterForms

A next-generation WordPress form plugin with superior performance, visual styling, and developer-first extensibility. Optimized for shared hosting environments with <100KB frontend footprint.

## Key Features

- **Performance-First**: <100KB JavaScript/CSS footprint, lazy loading, tree-shaking
- **Modern Architecture**: React-based admin, REST API, custom database tables for scale
- **Shared Hosting Ready**: Works on WordPress 6.1+ and PHP 7.4+ with minimal resources
- **Security-First**: CSRF protection, nonces, sanitization, rate limiting built-in
- **Email Reliability**: Queue system with retry logic, failure logging, SMTP test
- **Developer-Friendly**: Comprehensive hooks, REST/GraphQL API ready, PSR-4 autoloading

## Requirements

- WordPress 6.1 or higher
- PHP 7.4 or higher
- MySQL 5.6+ / MariaDB 10.0+
- 64MB minimum memory (128MB recommended)
- PHP extensions: json, mysqli

## Installation

1. Upload the `wp-betterforms` folder to `/wp-content/plugins/`
2. Activate through the 'Plugins' menu in WordPress
3. Plugin will auto-create database tables and directories
4. Visit WP BetterForms → Welcome for setup guide

## Directory Structure

```
wp-betterforms/
├── assets/                  # Pre-built CSS/JS (minified)
│   ├── css/
│   │   ├── admin.min.css
│   │   └── frontend.min.css
│   └── js/
│       ├── admin.min.js
│       ├── form-builder.min.js
│       └── frontend.min.js
├── includes/                # Core PHP classes
│   ├── admin/              # Admin-specific classes
│   ├── api/                # REST API handlers
│   ├── cli/                # WP-CLI commands
│   ├── frontend/           # Frontend rendering
│   ├── integrations/       # Third-party integrations
│   ├── class-wpbf-core.php
│   ├── class-wpbf-autoloader.php
│   ├── class-wpbf-installer.php
│   ├── class-wpbf-logger.php
│   └── functions.php
├── languages/              # Translation files
├── vendor/                 # Composer packages (if used)
├── wp-betterforms.php      # Main plugin file
└── uninstall.php          # Clean uninstall handler
```

## Database Tables

The plugin creates the following custom tables for optimal performance:

- `{prefix}_wpbf_forms` - Form configurations
- `{prefix}_wpbf_form_fields` - Form field definitions  
- `{prefix}_wpbf_entries` - Form submissions
- `{prefix}_wpbf_entry_values` - Submission field values
- `{prefix}_wpbf_entry_notes` - Admin notes on entries
- `{prefix}_wpbf_activity_log` - Activity and error logging
- `{prefix}_wpbf_email_queue` - Email queue with retry logic
- `{prefix}_wpbf_webhook_queue` - Webhook queue with retry

## Usage

### Basic Form Display

```php
// Shortcode
[wpbetterforms id="1"]

// PHP Function
<?php echo wpbf_render_form( 1 ); ?>

// With options
[wpbetterforms id="1" title="false" ajax="false"]
```

### Developer Hooks

```php
// Modify form before render
add_filter( 'wpbf_form_before_render', function( $form ) {
    // Modify form
    return $form;
});

// After form submission
add_action( 'wpbf_after_form_submit', function( $entry_id, $form_id ) {
    // Custom processing
}, 10, 2 );

// Add custom field type
add_filter( 'wpbf_field_types', function( $types ) {
    $types['custom'] = __( 'My Custom Field' );
    return $types;
});
```

### REST API Endpoints

```
GET    /wp-json/wpbf/v1/forms
POST   /wp-json/wpbf/v1/forms
GET    /wp-json/wpbf/v1/forms/{id}
PUT    /wp-json/wpbf/v1/forms/{id}
DELETE /wp-json/wpbf/v1/forms/{id}
POST   /wp-json/wpbf/v1/forms/{id}/submit
GET    /wp-json/wpbf/v1/entries
GET    /wp-json/wpbf/v1/statistics
GET    /wp-json/wpbf/v1/system-status
POST   /wp-json/wpbf/v1/test-email
```

## Configuration

### Email Settings

```php
// wp-config.php constants (optional)
define( 'WPBF_EMAIL_FROM', 'noreply@example.com' );
define( 'WPBF_EMAIL_FROM_NAME', 'Your Site' );
define( 'WPBF_EMAIL_LOG', true );
```

### Performance Tuning

```php
// Enable debug logging
define( 'WPBF_DEBUG', true );

// Set cache TTL (seconds)
define( 'WPBF_CACHE_TTL', 3600 );

// Limit form processing time
define( 'WPBF_MAX_EXECUTION_TIME', 30 );
```

## Security Features

- **Nonce Verification**: All forms use WordPress nonces
- **Rate Limiting**: Configurable per-IP and per-form limits
- **Honeypot**: Built-in honeypot spam protection
- **File Upload Security**: MIME type validation, virus scan hooks
- **SQL Injection Protection**: Prepared statements throughout
- **XSS Prevention**: Output escaping and sanitization
- **CSRF Protection**: Token validation on all write operations

## Performance Optimizations

- **Lazy Loading**: JavaScript loads only when forms are present
- **Tree Shaking**: Unused code eliminated at build time
- **Database Indexing**: Optimized queries with proper indexes
- **Object Caching**: Compatible with Redis/Memcached
- **CDN Ready**: Static assets with versioning
- **Conditional Loading**: Admin assets only on plugin pages

## Troubleshooting

### Check System Status

Visit **WP BetterForms → System Status** to check:
- PHP/WordPress versions
- Database table status
- Directory permissions
- Email configuration
- Error logs

### Enable Debug Logging

```php
// wp-config.php
define( 'WP_DEBUG', true );
define( 'WP_DEBUG_LOG', true );
define( 'WPBF_DEBUG', true );
```

Logs are stored in `/wp-content/uploads/wpbf-logs/`

### Test Email Configuration

1. Go to **WP BetterForms → Settings → Email**
2. Click "Send Test Email"
3. Check logs if email fails

## Uninstallation

The plugin preserves data by default when deleted. To completely remove:

1. Go to **WP BetterForms → Settings → Advanced**
2. Check "Delete all data on uninstall"
3. Save settings
4. Deactivate and delete plugin

## Support

- Documentation: https://wpbetterforms.com/docs/
- Support Forum: https://wordpress.org/support/plugin/wp-betterforms/
- GitHub Issues: https://github.com/wpbetterforms/wp-betterforms/issues

## License

GPL v2 or later - https://www.gnu.org/licenses/gpl-2.0.html

## Credits

Built with ❤️ for the WordPress community.
Optimized for shared hosting environments.
