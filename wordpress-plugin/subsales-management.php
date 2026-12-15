<?php
/**
 * Plugin Name: Subsales Management
 * Plugin URI: https://github.com/jimmarks/Southington-BKMB-Subsales
 * Description: A comprehensive order management system for mobile app synchronization with WordPress backend. Includes multi-team management, Google Maps integration, and professional admin interface. ⚠️ WARNING: By default, deleting this plugin will permanently remove ALL data. Configure deletion settings in BKMB Subsales → Settings.
 * Version: 3.85.0
 * Author: Jim Marks
 * Author URI: https://github.com/jimmarks
 * Requires at least: 5.0
 * Tested up to: 6.4
 * Requires PHP: 8.0
 * License: MIT
 * License URI: https://opensource.org/licenses/MIT
 * Text Domain: subsales-management
 * Domain Path: /languages
 * Network: false
 * 
 * ============================================================
 * DEVELOPMENT STATE - Last Updated: 2026-01-06
 * ============================================================
 * Current Phase: Phase 6 (Settings Toggle)
 * See: DEVELOPMENT-STATE.md in repo root for full context
 * 
 * LOCKED ARCHITECTURE (DO NOT CHANGE):
 * - Phone: REQUIRED (NOT NULL, UNIQUE, 10 digits normalized)
 * - Email: OPTIONAL (can be empty string)
 * - Login: Name search + Phone entry (user-based mode)
 * - Multi-team: user_teams junction table for many-to-many
 * ============================================================
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// ---- Plugin constants ----
if ( ! defined( 'SUBSALES_VERSION' ) ) define( 'SUBSALES_VERSION', '3.85.0' );
if ( ! defined( 'SUBSALES_PLUGIN_URL' ) ) define( 'SUBSALES_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
if ( ! defined( 'SUBSALES_PLUGIN_PATH' ) ) define( 'SUBSALES_PLUGIN_PATH', plugin_dir_path( __FILE__ ) );
if ( ! defined( 'SUBSALES_PLUGIN_BASENAME' ) ) define( 'SUBSALES_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );

// ---- Auto-updates via GitHub Releases (Plugin Update Checker) ----
// Southington-BKMB-Subsales is a PUBLIC repo, so no auth token is needed here
// (contrast with private-repo setups, which define a token constant in
// wp-config.php - never in plugin source). Releases are built by
// .github/workflows/release.yml on every "vX.Y.Z" tag push.
require_once __DIR__ . '/lib/plugin-update-checker/plugin-update-checker.php';
use YahnisElsts\PluginUpdateChecker\v5\PucFactory;

$subsalesUpdateChecker = PucFactory::buildUpdateChecker(
    'https://github.com/jimmarks/Southington-BKMB-Subsales/',
    __FILE__,
    'subsales-management'
);
$subsalesUpdateChecker->getVcsApi()->enableReleaseAssets();
$subsalesUpdateChecker->setBranch( 'main' );

// ---- Implementation (merged from legacy bkmb file) ----

// Optional Composer autoload: if a vendor/autoload.php exists in the plugin directory
// require it so composer-installed libraries (for example PhpSpreadsheet) are available.
// This keeps the plugin functional when vendor/ isn't present (fallbacks remain).
$subsales_vendor_autoload = __DIR__ . '/vendor/autoload.php';
if ( file_exists( $subsales_vendor_autoload ) ) {
    require_once $subsales_vendor_autoload;
}

// Load modular classes
require_once SUBSALES_PLUGIN_PATH . 'includes/class-database.php';
require_once SUBSALES_PLUGIN_PATH . 'includes/class-rest-api.php';
require_once SUBSALES_PLUGIN_PATH . 'includes/class-pwa.php';
require_once SUBSALES_PLUGIN_PATH . 'includes/class-orders.php';
require_once SUBSALES_PLUGIN_PATH . 'includes/class-teams.php';
require_once SUBSALES_PLUGIN_PATH . 'includes/class-signups.php';
require_once SUBSALES_PLUGIN_PATH . 'includes/class-driver-signup.php';
require_once SUBSALES_PLUGIN_PATH . 'includes/class-admin-app.php';
require_once SUBSALES_PLUGIN_PATH . 'includes/class-driver-handoff.php';
require_once SUBSALES_PLUGIN_PATH . 'includes/class-routes.php'; // sales maps prototype (dev only)
require_once SUBSALES_PLUGIN_PATH . 'includes/class-dev-portal.php'; // /portal-dev/ - driver Route screen trial
require_once SUBSALES_PLUGIN_PATH . 'includes/class-admin-pages.php';
require_once SUBSALES_PLUGIN_PATH . 'includes/class-ajax-handlers.php';
require_once SUBSALES_PLUGIN_PATH . 'includes/class-zip-boundary.php';
require_once SUBSALES_PLUGIN_PATH . 'includes/class-delivery.php';
require_once SUBSALES_PLUGIN_PATH . 'includes/class-address-helper.php';
require_once SUBSALES_PLUGIN_PATH . 'includes/class-order-helper.php';
require_once SUBSALES_PLUGIN_PATH . 'includes/class-display-helper.php';
require_once SUBSALES_PLUGIN_PATH . 'includes/class-points-calculator.php';
require_once SUBSALES_PLUGIN_PATH . 'includes/class-sheet.php';
require_once SUBSALES_PLUGIN_PATH . 'includes/class-thank-you.php';
require_once SUBSALES_PLUGIN_PATH . 'includes/class-square-payments.php';
require_once SUBSALES_PLUGIN_PATH . 'includes/class-payment-attempts.php';
require_once SUBSALES_PLUGIN_PATH . 'includes/class-twilio-sms.php';
require_once SUBSALES_PLUGIN_PATH . 'includes/class-sms-queue.php';
require_once SUBSALES_PLUGIN_PATH . 'includes/class-sms-inbound.php';
require_once SUBSALES_PLUGIN_PATH . 'includes/class-receipt.php';
require_once SUBSALES_PLUGIN_PATH . 'admin/messages-page.php';
// Season setup wizard. Must be loaded here, not only from the Settings partials -
// admin-ajax.php never loads a Settings page, so the wizard's AJAX handlers would
// otherwise never be registered.
require_once SUBSALES_PLUGIN_PATH . 'includes/class-season-setup.php';

// Initialize database
Subsales_Database::init();

// Initialize background matcher

// Initialize REST API
Subsales_REST_API::init();

// Initialize PWA
Subsales_PWA::init();
Subsales_Thank_You::init();

// Initialize Orders
Subsales_Orders::init();

// Initialize Delivery
Subsales_Delivery::init();

// Initialize Signups (campaigns & registration)
Subsales_Signups::init();

// Initialize Driver Signups (parent/driver self-registration)
Subsales_Driver_Signup::init();
Subsales_Admin_App::init();
Subsales_Routes::init();
Subsales_Driver_Handoff::init();
Subsales_Dev_Portal::init();

// Initialize Admin Pages
Subsales_Admin_Pages::init();

// Initialize AJAX Handlers
Subsales_AJAX_Handlers::init();

// Initialize Census Boundaries

// Initialize Payment Attempts (hooks expire_stale_attempts onto the existing
// hourly cleanup action; Subsales_Square_Payments has no hooks of its own)
Subsales_Payment_Attempts::init();

// Initialize the SMS outbox (its own one-minute cron event for sending, plus
// housekeeping on the shared hourly hook, plus the order-created receipt hook)
Subsales_SMS_Queue::init();
Subsales_SMS_Inbound::init();
Subsales_Receipt::init();


// Activation/Deactivation hooks
register_activation_hook( __FILE__, 'subsales_activate' );
register_deactivation_hook( __FILE__, 'subsales_deactivate' );

/**
 * Run schema migrations after a plugin UPDATE, not just on activation.
 *
 * register_activation_hook() does NOT fire when a plugin is updated in place,
 * so any table added in a new version simply never got created on an existing
 * site - the admin had to know to deactivate and reactivate. That is exactly
 * how 3.2.0 shipped without wp_ss_address_review_queue: ingestion ran, found
 * addresses it couldn't place, and had nowhere to put them.
 *
 * create_tables() is idempotent (INFORMATION_SCHEMA checks + dbDelta), so
 * running it again whenever the stored version differs is safe and cheap.
 */
add_action( 'admin_init', 'subsales_maybe_upgrade_db' );
function subsales_maybe_upgrade_db() {
    if ( get_option( 'subsales_db_version' ) === SUBSALES_VERSION ) {
        return;
    }

    Subsales_Database::create_tables();
    update_option( 'subsales_db_version', SUBSALES_VERSION );

    if ( function_exists( 'subsales_log' ) ) {
        subsales_log( 'INFO', 'system', 'Database schema checked after version change', array(
            'version' => SUBSALES_VERSION,
        ) );
    }
}

function subsales_activate() {
    // Check WordPress version
    global $wp_version;
    if ( version_compare( $wp_version, '5.0', '<' ) ) {
        deactivate_plugins( SUBSALES_PLUGIN_BASENAME );
        wp_die( 'Subsales Management requires WordPress 5.0 or higher.' );
    }
    
    // Create database tables using Database class
    Subsales_Database::create_tables();
    
    // Ensure PWA page exists with default slug
    $slug = get_option( 'order_sync_portal_slug', 'subsales-portal' );
    order_sync_ensure_pwa_page( $slug );
    
    // Set activation flag for admin notice and onboarding
    set_transient( 'subsales_activated', true, 30 );
    // Use a dedicated transient to trigger the onboarding wizard once (checked by onboarding function)
    set_transient( 'subsales_show_onboarding', true, 60 );
    
    // Test logging system - write activation log
    subsales_log( 'INFO', 'system', 'Subsales Management plugin activated', array(
        'version' => SUBSALES_VERSION,
        'php_version' => PHP_VERSION,
        'wp_version' => $wp_version
    ), 'admin' );
    
    // Also write a debug log to test debug mode
    subsales_log( 'DEBUG', 'system', 'Activation debug test - this should only appear when debug mode is enabled', array(), 'admin' );
    
    // Regenerate ZIP index to ensure it's in sync with any existing ZIP data files
    subsales_update_zip_index();
    subsales_log( 'INFO', 'system', 'ZIP index regenerated during activation', array(), 'admin' );
}

/**
 * Deactivation hook - cleanup only
 */
function subsales_deactivate() {
    // Nothing to do on deactivation
    // Data deletion preference is handled via modal before deactivation
}

/**
 * Add deactivation modal and JavaScript to plugins page
 */
add_action( 'admin_footer-plugins.php', 'subsales_deactivation_modal' );
function subsales_deactivation_modal() {
    // Check if user has already made a choice
    $delete_on_uninstall = get_option( 'subsales_delete_on_uninstall', '' );
    $has_choice = ( $delete_on_uninstall === 'yes' || $delete_on_uninstall === 'no' );
    
    ?>
    <div id="subsales-deactivation-modal" style="display:none;">
        <div style="position: fixed; top: 0; left: 0; right: 0; bottom: 0; background: rgba(0,0,0,0.7); z-index: 160000;">
            <div style="position: absolute; top: 50%; left: 50%; transform: translate(-50%, -50%); background: white; padding: 30px; border-radius: 8px; max-width: 600px; box-shadow: 0 4px 20px rgba(0,0,0,0.3);">
                <h2 style="margin-top: 0; color: #d63638;">⚠️ Deactivating Subsales Management</h2>
                
                <?php if ( ! $has_choice ) : ?>
                    <p><strong>Before you deactivate, please tell us:</strong></p>
                    <p>Would you like to <strong>delete all plugin data</strong> when you eventually delete this plugin?</p>
                    
                    <div style="background: #f6f7f7; border: 1px solid #c3c4c7; padding: 15px; margin: 15px 0; border-radius: 4px;">
                        <p style="margin-top: 0;"><strong>This would include:</strong></p>
                        <ul style="margin-left: 20px; margin-bottom: 0;">
                            <li>All orders and customer data</li>
                            <li>All teams and team members</li>
                            <li>All activity logs</li>
                            <li>All plugin settings and configurations</li>
                            <li>PWA page and frontend portal</li>
                            <li>Uploaded ZIP data files</li>
                        </ul>
                    </div>
                    
                    <div style="margin-top: 20px; display: flex; gap: 10px; flex-wrap: wrap;">
                        <button type="button" class="button" onclick="subsalesDeactivateWithChoice('yes')" style="background: #d63638; border-color: #d63638; color: white;">
                            🗑️ Delete Data & Deactivate
                        </button>
                        <button type="button" class="button button-primary" onclick="subsalesDeactivateWithChoice('no')">
                            💾 Keep Data & Deactivate
                        </button>
                        <button type="button" class="button" onclick="subsalesCancelDeactivation()">
                            Cancel
                        </button>
                    </div>
                    
                    <p style="font-size: 12px; color: #646970; margin-top: 15px; margin-bottom: 0;">
                        You can change this setting anytime in <strong>BKMB Subsales → Settings</strong>
                    </p>
                <?php else : ?>
                    <p>Are you sure you want to deactivate Subsales Management?</p>
                    
                    <?php if ( $delete_on_uninstall === 'yes' ) : ?>
                        <div style="background: #fcf0f1; border: 1px solid #d63638; padding: 15px; margin: 15px 0; border-radius: 4px;">
                            <p style="margin: 0; color: #d63638;">
                                <strong>⚠️ Warning:</strong> Your data deletion setting is currently set to <strong>"Delete All Data"</strong>.
                                When you delete this plugin (not just deactivate), all your data will be permanently removed.
                            </p>
                        </div>
                    <?php else : ?>
                        <div style="background: #f0f6fc; border: 1px solid #0071a1; padding: 15px; margin: 15px 0; border-radius: 4px;">
                            <p style="margin: 0; color: #0071a1;">
                                <strong>✓ Your data will be kept safe.</strong> When you delete this plugin, your data will be preserved.
                            </p>
                        </div>
                    <?php endif; ?>
                    
                    <div style="margin-top: 20px; display: flex; gap: 10px;">
                        <button type="button" class="button button-primary" onclick="subsalesProceedDeactivation()">
                            Deactivate Plugin
                        </button>
                        <button type="button" class="button" onclick="subsalesCancelDeactivation()">
                            Cancel
                        </button>
                    </div>
                    
                    <p style="font-size: 12px; color: #646970; margin-top: 15px; margin-bottom: 0;">
                        Change deletion setting in <strong>BKMB Subsales → Settings</strong>
                    </p>
                <?php endif; ?>
            </div>
        </div>
    </div>
    
    <script>
    jQuery(document).ready(function($) {
        // Store the deactivation URL when clicked
        let deactivationUrl = null;
        
        // Intercept deactivate link clicks
        $('tr[data-plugin="subsales-management/subsales-management.php"] .deactivate a').on('click', function(e) {
            e.preventDefault();
            deactivationUrl = $(this).attr('href');
            $('#subsales-deactivation-modal').show();
        });
    });
    
    function subsalesDeactivateWithChoice(choice) {
        // Show saving state
        const modal = document.getElementById('subsales-deactivation-modal');
        modal.querySelector('div > div').innerHTML = '<div style="text-align: center; padding: 40px;"><p style="font-size: 18px;">⏳ Saving preference and deactivating...</p></div>';
        
        // Save choice and then deactivate
        jQuery.post(ajaxurl, {
            action: 'subsales_set_deletion_option',
            choice: choice,
            nonce: '<?php echo wp_create_nonce( 'subsales_deletion_option' ); ?>'
        }, function(response) {
            if (response.success) {
                // Preference saved, now deactivate
                subsalesProceedDeactivation();
            } else {
                modal.querySelector('div > div').innerHTML = '<div style="text-align: center; padding: 40px;"><p style="color: #d63638;">❌ Error saving preference. Please try again.</p><button class="button" onclick="subsalesCancelDeactivation()">Close</button></div>';
            }
        }).fail(function() {
            modal.querySelector('div > div').innerHTML = '<div style="text-align: center; padding: 40px;"><p style="color: #d63638;">❌ Connection error. Please try again.</p><button class="button" onclick="subsalesCancelDeactivation()">Close</button></div>';
        });
    }
    
    function subsalesProceedDeactivation() {
        // Get the stored deactivation URL and proceed
        const deactivationUrl = jQuery('tr[data-plugin="subsales-management/subsales-management.php"] .deactivate a').attr('href');
        if (deactivationUrl) {
            window.location.href = deactivationUrl;
        }
    }
    
    function subsalesCancelDeactivation() {
        document.getElementById('subsales-deactivation-modal').style.display = 'none';
    }
    </script>
    <?php
}

/**
 * AJAX handler for deletion option
 */
add_action( 'wp_ajax_subsales_set_deletion_option', 'subsales_ajax_set_deletion_option' );
function subsales_ajax_set_deletion_option() {
    check_ajax_referer( 'subsales_deletion_option', 'nonce' );
    
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_send_json_error( array( 'message' => 'Unauthorized' ) );
    }
    
    $choice = sanitize_text_field( $_POST['choice'] ?? '' );
    
    if ( $choice !== 'yes' && $choice !== 'no' ) {
        wp_send_json_error( array( 'message' => 'Invalid choice' ) );
    }
    
    update_option( 'subsales_delete_on_uninstall', $choice );
    delete_transient( 'subsales_show_deletion_prompt' );
    
    subsales_log( 'INFO', 'system', 'Data deletion preference set', array( 'choice' => $choice ), 'admin' );
    
    wp_send_json_success( array( 'choice' => $choice ) );
}

// Show admin notice on activation
add_action( 'admin_notices', 'subsales_activation_notice' );

function subsales_activation_notice() {
    if ( get_transient( 'subsales_activated' ) ) {
        delete_transient( 'subsales_activated' );
        
        global $wpdb;
    $teams_table = $wpdb->prefix . 'ss_teams';
    // Use proper string interpolation to check for table existence
    $table_exists = $wpdb->get_var( "SHOW TABLES LIKE '{$teams_table}'" ) === $teams_table;
        
        if ( $table_exists ) {
            echo '<div class="notice notice-success is-dismissible">';
            echo '<p><strong>Subsales Management activated successfully!</strong> Database tables created. You can now manage teams and orders from the <a href="' . admin_url( 'admin.php?page=subsales-management' ) . '">Subsales</a> menu.</p>';
            echo '</div>';
        } else {
            echo '<div class="notice notice-error is-dismissible">';
            echo '<p><strong>Subsales Management:</strong> Warning - Database tables may not have been created properly. Please deactivate and reactivate the plugin.</p>';
            echo '</div>';
        }
    }
}

// Helper: detect whether plugin is initialized (tables exist and essential options present)
function order_sync_is_initialized() {
    global $wpdb;
    $orders_table = $wpdb->prefix . 'ss_orders';
    $exists = $wpdb->get_var( "SHOW TABLES LIKE '{$orders_table}'" ) === $orders_table;
    if ( ! $exists ) return false;
    // check for a few core options
    $portal = get_option( 'order_sync_portal_slug', '' );
    $products = get_option( 'order_sync_products', '' );
    if ( empty( $portal ) ) return false;
    if ( empty( $products ) ) return false;
    return true;
}

// Helper to get products configuration as an array regardless of storage format (JSON string or array)
function order_sync_get_products_config() {
    return Subsales_PWA::get_products_config();
}

// Debug mode visual indicators
add_action( 'admin_notices', 'subsales_debug_mode_notice' );
add_action( 'admin_footer', 'subsales_debug_mode_badge' );

function subsales_debug_mode_notice() {
    // Debug notice removed - using only the debug toggle box on logs page and floating badge
    return;
}

function subsales_debug_mode_badge() {
    $debug_enabled = get_option( 'subsales_debug_logging_enabled', false );
    if ( ! $debug_enabled ) {
        return;
    }
    
    ?>
    <div id="subsales-debug-badge" style="position: fixed; bottom: 20px; right: 20px; z-index: 99999; background: #dc3545; color: #fff; padding: 12px 18px; border-radius: 50px; box-shadow: 0 4px 12px rgba(220,53,69,0.4); font-weight: bold; font-size: 13px; cursor: pointer; animation: pulse 2s infinite;">
        <span style="font-size: 16px; margin-right: 5px;">🔍</span> DEBUG MODE
    </div>
    <style>
        @keyframes pulse {
            0%, 100% { transform: scale(1); box-shadow: 0 4px 12px rgba(220,53,69,0.4); }
            50% { transform: scale(1.05); box-shadow: 0 6px 16px rgba(220,53,69,0.6); }
        }
        #subsales-debug-badge:hover {
            background: #bb2d3b;
            transform: scale(1.1) !important;
        }
    </style>
    <script>
    jQuery(document).ready(function($) {
        $('#subsales-debug-badge').on('click', function() {
            window.location.href = '?page=subsales-logs';
        });
    });
    </script>
    <?php
}

// Auto-regenerate ZIP index on admin_init if missing but ZIP files exist
add_action( 'admin_init', 'subsales_check_zip_index' );
function subsales_check_zip_index() {
    // Only check once per admin session to avoid overhead
    if ( get_transient( 'subsales_zip_index_checked' ) ) {
        return;
    }
    
    // Set transient to avoid checking again for 1 hour
    set_transient( 'subsales_zip_index_checked', true, HOUR_IN_SECONDS );
    
    // Check if zip-index.json exists
    $pwa_dir = plugin_dir_path( __FILE__ ) . 'pwa/';
    $index_file = $pwa_dir . 'zip-index.json';
    
    if ( file_exists( $index_file ) ) {
        return; // Index exists, nothing to do
    }
    
    // Index missing, check if we have any ZIP data files
    $upload = wp_upload_dir();
    $zipdata_dir = trailingslashit( $upload['basedir'] ) . 'subsales-zipdata/';
    
    if ( ! is_dir( $zipdata_dir ) ) {
        return; // No ZIP data directory, nothing to regenerate
    }
    
    $files = glob( $zipdata_dir . '*.json' );
    if ( empty( $files ) ) {
        return; // No ZIP files, nothing to regenerate
    }
    
    // We have ZIP files but no index - regenerate it
    subsales_update_zip_index();
    subsales_log( 'INFO', 'system', 'ZIP index auto-regenerated - was missing but ZIP files exist', array(
        'zip_count' => count( $files )
    ), 'admin' );
}

// If plugin is not initialized, show an onboarding modal to admins to walk through setup
add_action( 'admin_notices', 'order_sync_maybe_show_onboarding' );
function order_sync_maybe_show_onboarding() {
    if ( ! current_user_can( 'manage_options' ) ) return;

    // Only show the onboarding wizard immediately after activation. If the activation transient
    // is not present, don't display the setup modal anywhere else.
    if ( ! get_transient( 'subsales_show_onboarding' ) ) return;

    // If a recent import/set action asked to suppress onboarding, skip showing it briefly
    if ( get_transient( 'subsales_suppress_onboarding' ) ) { delete_transient( 'subsales_suppress_onboarding' ); delete_transient( 'subsales_show_onboarding' ); return; }

    // Remove the one-time activation transient now that we'll show the wizard
    delete_transient( 'subsales_show_onboarding' );

    // If initialized already for some reason, don't show
    if ( order_sync_is_initialized() ) return;

    // Output a professional initialization wizard with clear headers and better UX
    $nonce = wp_create_nonce( 'subsales_init_nonce' );
    ?>
    <style>
        #subsales-onboarding-overlay {
            position: fixed;
            left: 0;
            top: 0;
            right: 0;
            bottom: 0;
            background: rgba(0, 0, 0, 0.7);
            z-index: 99999;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }
        #subsales-onboarding-modal {
            background: #fff;
            border-radius: 8px;
            box-shadow: 0 10px 40px rgba(0, 0, 0, 0.3);
            width: 100%;
            max-width: 700px;
            max-height: 90vh;
            overflow-y: auto;
            animation: subsalesSlideIn 0.3s ease-out;
        }
        @keyframes subsalesSlideIn {
            from { opacity: 0; transform: translateY(-20px); }
            to { opacity: 1; transform: translateY(0); }
        }
        .subsales-onboarding-header {
            background: linear-gradient(135deg, #2d6cdf 0%, #1a4d9f 100%);
            color: #fff;
            padding: 30px;
            border-radius: 8px 8px 0 0;
            text-align: center;
        }
        .subsales-onboarding-header h1 {
            margin: 0 0 10px 0;
            font-size: 28px;
            font-weight: 600;
        }
        .subsales-onboarding-header p {
            margin: 0;
            opacity: 0.95;
            font-size: 15px;
        }
        .subsales-onboarding-progress {
            display: flex;
            justify-content: space-between;
            padding: 20px 30px;
            background: #f8f9fa;
            border-bottom: 1px solid #e0e0e0;
        }
        .subsales-progress-step {
            flex: 1;
            text-align: center;
            position: relative;
            padding: 0 10px;
        }
        .subsales-progress-step:not(:last-child)::after {
            content: '';
            position: absolute;
            top: 15px;
            right: -50%;
            width: 100%;
            height: 2px;
            background: #ddd;
            z-index: -1;
        }
        .subsales-progress-step.active .subsales-step-number {
            background: #2d6cdf;
            color: #fff;
        }
        .subsales-progress-step.completed .subsales-step-number {
            background: #46b450;
            color: #fff;
        }
        .subsales-progress-step.completed::after {
            background: #46b450;
        }
        .subsales-step-number {
            display: inline-block;
            width: 32px;
            height: 32px;
            line-height: 32px;
            border-radius: 50%;
            background: #ddd;
            color: #666;
            font-weight: 600;
            margin-bottom: 5px;
        }
        .subsales-step-label {
            display: block;
            font-size: 12px;
            color: #666;
            font-weight: 500;
        }
        .subsales-onboarding-body {
            padding: 30px;
            min-height: 280px;
        }
        .subsales-step-content {
            display: none;
        }
        .subsales-step-content.active {
            display: block;
        }
        .subsales-step-title {
            font-size: 22px;
            font-weight: 600;
            margin: 0 0 8px 0;
            color: #1a1a1a;
        }
        .subsales-step-description {
            color: #666;
            margin: 0 0 24px 0;
            font-size: 14px;
        }
        .subsales-form-group {
            margin-bottom: 20px;
        }
        .subsales-form-group label {
            display: block;
            font-weight: 600;
            margin-bottom: 8px;
            color: #333;
            font-size: 14px;
        }
        .subsales-form-group input[type="text"] {
            width: 100%;
            padding: 10px 12px;
            border: 1px solid #ddd;
            border-radius: 4px;
            font-size: 14px;
        }
        .subsales-form-group input[type="text"]:focus {
            border-color: #2d6cdf;
            outline: none;
            box-shadow: 0 0 0 3px rgba(45, 108, 223, 0.1);
        }
        .subsales-form-group .description {
            margin: 6px 0 0 0;
            font-size: 13px;
            color: #666;
            font-style: italic;
        }
        .subsales-product-row {
            display: grid;
            grid-template-columns: 2fr 1fr;
            gap: 12px;
            margin-bottom: 12px;
        }
        .subsales-review-section {
            background: #f8f9fa;
            border: 1px solid #e0e0e0;
            border-radius: 6px;
            padding: 20px;
        }
        .subsales-review-item {
            margin-bottom: 16px;
            padding-bottom: 16px;
            border-bottom: 1px solid #e0e0e0;
        }
        .subsales-review-item:last-child {
            margin-bottom: 0;
            padding-bottom: 0;
            border-bottom: none;
        }
        .subsales-review-label {
            font-weight: 600;
            color: #333;
            margin-bottom: 4px;
            font-size: 13px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        .subsales-review-value {
            color: #1a1a1a;
            font-size: 15px;
        }
        .subsales-onboarding-footer {
            padding: 20px 30px;
            background: #f8f9fa;
            border-top: 1px solid #e0e0e0;
            display: flex;
            justify-content: space-between;
            align-items: center;
            border-radius: 0 0 8px 8px;
        }
        .subsales-onboarding-footer button {
            padding: 10px 24px;
            font-size: 14px;
            font-weight: 500;
            border-radius: 4px;
            cursor: pointer;
            border: none;
            transition: all 0.2s;
        }
        .subsales-btn-cancel {
            background: transparent;
            color: #666;
            border: 1px solid #ddd !important;
        }
        .subsales-btn-cancel:hover {
            background: #f5f5f5;
            color: #333;
        }
        .subsales-btn-back {
            background: #fff;
            color: #666;
            border: 1px solid #ddd !important;
        }
        .subsales-btn-back:hover:not(:disabled) {
            background: #f5f5f5;
            color: #333;
        }
        .subsales-btn-back:disabled {
            opacity: 0.4;
            cursor: not-allowed;
        }
        .subsales-btn-next {
            background: #2d6cdf;
            color: #fff;
            border: none !important;
        }
        .subsales-btn-next:hover {
            background: #1a4d9f;
        }
        #onb_status {
            margin-top: 16px;
            padding: 12px;
            border-radius: 4px;
            text-align: center;
            font-weight: 500;
            display: none;
        }
        #onb_status.processing {
            background: #e3f2fd;
            color: #1976d2;
            border: 1px solid #90caf9;
        }
        #onb_status.success {
            background: #e8f5e9;
            color: #2e7d32;
            border: 1px solid #81c784;
        }
        #onb_status.error {
            background: #ffebee;
            color: #c62828;
            border: 1px solid #ef9a9a;
        }
    </style>
    <div id="subsales-onboarding-overlay">
        <div id="subsales-onboarding-modal">
            <!-- Header -->
            <div class="subsales-onboarding-header">
                <h1>🚀 Welcome to Subsales</h1>
                <p>Let's get your subsales system configured in just a few steps</p>
            </div>

            <!-- Progress Indicator -->
            <div class="subsales-onboarding-progress">
                <div class="subsales-progress-step active" data-step-indicator="1">
                    <span class="subsales-step-number">1</span>
                    <span class="subsales-step-label">Branding</span>
                </div>
                <div class="subsales-progress-step" data-step-indicator="2">
                    <span class="subsales-step-number">2</span>
                    <span class="subsales-step-label">Portal</span>
                </div>
                <div class="subsales-progress-step" data-step-indicator="3">
                    <span class="subsales-step-number">3</span>
                    <span class="subsales-step-label">Products</span>
                </div>
                <div class="subsales-progress-step" data-step-indicator="4">
                    <span class="subsales-step-number">4</span>
                    <span class="subsales-step-label">Teams</span>
                </div>
                <div class="subsales-progress-step" data-step-indicator="5">
                    <span class="subsales-step-number">5</span>
                    <span class="subsales-step-label">Review</span>
                </div>
            </div>

            <!-- Body -->
            <div class="subsales-onboarding-body">
                <!-- Step 1: Branding -->
                <div class="subsales-step-content active" data-step="1">
                    <h2 class="subsales-step-title">🎨 Customize Your Branding</h2>
                    <p class="subsales-step-description">Choose a brand name that will appear throughout your subsales portal and mobile app.</p>
                    <div class="subsales-form-group">
                        <label for="onb_branding">Brand Name</label>
                        <input id="onb_branding" type="text" value="<?php echo esc_attr( get_option( 'subsales_branding', 'Subsales' ) ); ?>" placeholder="e.g., BKMB Subsales" />
                        <p class="description">This will be displayed in the portal header and mobile app.</p>
                    </div>
                </div>

                <!-- Step 2: Portal & Maps -->
                <div class="subsales-step-content" data-step="2">
                    <h2 class="subsales-step-title">🌐 Portal & Maps Configuration</h2>
                    <p class="subsales-step-description">Set up your customer-facing portal and enable address autocomplete features.</p>
                    <div class="subsales-form-group">
                        <label for="onb_portal_slug">Portal URL Slug</label>
                        <input id="onb_portal_slug" type="text" value="<?php echo esc_attr( get_option( 'order_sync_portal_slug', 'subsales-portal' ) ); ?>" placeholder="subsales-portal" />
                        <p class="description">Your portal will be accessible at: <strong><?php echo esc_html( home_url( '/' ) ); ?><span id="slug_preview">subsales-portal</span>/</strong></p>
                    </div>
                    <div class="subsales-form-group">
                        <label for="onb_maps_key">Google Maps API Key (Optional)</label>
                        <input id="onb_maps_key" type="text" value="<?php echo esc_attr( get_option( 'order_sync_google_maps_api_key', '' ) ); ?>" placeholder="AIza..." />
                        <p class="description">Enables address autocomplete. <a href="https://console.cloud.google.com/apis/credentials" target="_blank" rel="noopener">Get your API key</a> or skip for now.</p>
                    </div>
                    <div class="subsales-form-group">
                        <label for="onb_zip_codes">ZIP Codes You Serve (Optional)</label>
                        <input id="onb_zip_codes" type="text" value="<?php echo esc_attr( get_option( 'subsales_served_zips', '' ) ); ?>" placeholder="e.g., 06489, 06479, 06451" />
                        <p class="description">Enter ZIP codes separated by commas. You can configure offline address data later in Settings → Address Extracts.</p>
                    </div>
                </div>

                <!-- Step 3: Products -->
                <div class="subsales-step-content" data-step="3">
                    <h2 class="subsales-step-title">📦 Configure Products</h2>
                    <p class="subsales-step-description">Add up to 3 sample products to get started. You can add more later in Settings.</p>
                    <div id="onb_products">
                        <!-- Column Headers -->
                        <div class="subsales-product-row" style="margin-bottom: 8px;">
                            <div>
                                <label style="display: block; font-size: 13px; font-weight: 600; color: #333; margin-bottom: 0;">Product Name</label>
                            </div>
                            <div>
                                <label style="display: block; font-size: 13px; font-weight: 600; color: #333; margin-bottom: 0;">Price ($)</label>
                            </div>
                        </div>
                        <!-- Product Row 1 -->
                        <div class="subsales-product-row">
                            <div>
                                <input class="onb_prod_name" type="text" placeholder="e.g., Turkey" value="Turkey" />
                            </div>
                            <div>
                                <input class="onb_prod_price" type="text" placeholder="20.00" value="20.00" />
                            </div>
                        </div>
                        <!-- Product Row 2 -->
                        <div class="subsales-product-row">
                            <div>
                                <input class="onb_prod_name" type="text" placeholder="e.g., Ham" value="Ham" />
                            </div>
                            <div>
                                <input class="onb_prod_price" type="text" placeholder="18.00" value="18.00" />
                            </div>
                        </div>
                        <!-- Product Row 3 -->
                        <div class="subsales-product-row">
                            <div>
                                <input class="onb_prod_name" type="text" placeholder="e.g., Combo" value="Combo" />
                            </div>
                            <div>
                                <input class="onb_prod_price" type="text" placeholder="35.00" value="35.00" />
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Step 4: Teams -->
                <div class="subsales-step-content" data-step="4">
                    <h2 class="subsales-step-title">👥 Create Your First Team & User</h2>
                    <p class="subsales-step-description">Set up your initial team and create the first user who can log in via the mobile app.</p>
                    
                    <h3 style="margin-top: 20px; margin-bottom: 12px; font-size: 16px; color: #333;">Team Information</h3>
                    <div class="subsales-form-group">
                        <label for="onb_team_name">Team Name</label>
                        <input id="onb_team_name" type="text" value="Default Team" placeholder="e.g., Sales Team A" />
                        <p class="description">A friendly name for your team.</p>
                    </div>
                    <div class="subsales-form-group">
                        <label for="onb_team_code">Team Access Code</label>
                        <input id="onb_team_code" type="text" value="changeme" placeholder="e.g., TEAM2024" />
                        <p class="description"><strong>Important:</strong> This code is for team-based login. Change this to something secure!</p>
                    </div>
                    
                    <h3 style="margin-top: 24px; margin-bottom: 12px; font-size: 16px; color: #333;">First User</h3>
                    <div class="subsales-form-group">
                        <label for="onb_user_name">User Name *</label>
                        <input id="onb_user_name" type="text" value="" placeholder="e.g., John Doe" required />
                        <p class="description">Required. This user will be assigned to the team above.</p>
                    </div>
                    <div class="subsales-form-group">
                        <label for="onb_user_phone">User Phone Number *</label>
                        <input id="onb_user_phone" type="tel" value="" placeholder="555-123-4567" pattern="[0-9]{3}[-\.\s]?[0-9]{3}[-\.\s]?[0-9]{4}" required />
                        <p class="description">Required. 10-digit phone number. This will be used for user-based login.</p>
                    </div>
                    <div class="subsales-form-group">
                        <label for="onb_user_email">User Email (Optional)</label>
                        <input id="onb_user_email" type="email" value="" placeholder="user@example.com" />
                        <p class="description">Optional. Email address for this user.</p>
                    </div>
                </div>

                <!-- Step 5: Review -->
                <div class="subsales-step-content" data-step="5">
                    <h2 class="subsales-step-title">✅ Review Your Configuration</h2>
                    <p class="subsales-step-description">Please review your settings before completing the initialization.</p>
                    <div class="subsales-review-section" id="onb_review"></div>
                </div>

                <div id="onb_status"></div>
            </div>

            <!-- Footer -->
            <div class="subsales-onboarding-footer">
                <button id="onb_cancel" class="subsales-btn-cancel">Dismiss</button>
                <div>
                    <button id="onb_prev" class="subsales-btn-back" disabled>← Back</button>
                    <button id="onb_next" class="subsales-btn-next">Next →</button>
                </div>
            </div>
        </div>
    </div>
    <script>
    (function(){
        var step = 1; 
        var max = 5;
        
        // Update portal slug preview in real-time
        var portalSlugInput = document.getElementById('onb_portal_slug');
        if (portalSlugInput) {
            portalSlugInput.addEventListener('input', function() {
                var preview = document.getElementById('slug_preview');
                if (preview) {
                    preview.textContent = this.value || 'subsales-portal';
                }
            });
        }
        
        function updateProgressIndicator() {
            for (var i = 1; i <= max; i++) {
                var indicator = document.querySelector('[data-step-indicator="' + i + '"]');
                if (indicator) {
                    indicator.classList.remove('active', 'completed');
                    if (i < step) {
                        indicator.classList.add('completed');
                    } else if (i === step) {
                        indicator.classList.add('active');
                    }
                }
            }
        }
        
        function showStep() {
            // Update content visibility
            var allSteps = document.querySelectorAll('.subsales-step-content');
            allSteps.forEach(function(el) {
                el.classList.remove('active');
            });
            var currentStep = document.querySelector('[data-step="' + step + '"]');
            if (currentStep) {
                currentStep.classList.add('active');
            }
            
            // Update progress indicator
            updateProgressIndicator();
            
            // Update buttons
            document.getElementById('onb_prev').disabled = (step <= 1);
            var nextBtn = document.getElementById('onb_next');
            if (step >= max) {
                nextBtn.innerHTML = '✓ Complete Setup';
                nextBtn.style.background = '#46b450';
            } else {
                nextBtn.innerHTML = 'Next →';
                nextBtn.style.background = '';
            }
            
            // Populate review on step 5
            if (step === 5) {
                var review = document.getElementById('onb_review');
                var html = '';
                
                // Branding
                html += '<div class="subsales-review-item">';
                html += '<div class="subsales-review-label">Brand Name</div>';
                html += '<div class="subsales-review-value">' + (document.getElementById('onb_branding').value || 'Subsales') + '</div>';
                html += '</div>';
                
                // Portal
                html += '<div class="subsales-review-item">';
                html += '<div class="subsales-review-label">Portal URL</div>';
                html += '<div class="subsales-review-value"><?php echo esc_js( home_url( '/' ) ); ?>' + (document.getElementById('onb_portal_slug').value || 'subsales-portal') + '/</div>';
                html += '</div>';
                
                // Google Maps
                var mapsKey = document.getElementById('onb_maps_key').value;
                html += '<div class="subsales-review-item">';
                html += '<div class="subsales-review-label">Google Maps API</div>';
                html += '<div class="subsales-review-value">' + (mapsKey ? '✓ API key provided' : '⚠ No API key (address autocomplete disabled)') + '</div>';
                html += '</div>';
                
                // ZIP Codes
                var zipCodes = document.getElementById('onb_zip_codes').value;
                html += '<div class="subsales-review-item">';
                html += '<div class="subsales-review-label">ZIP Codes Served</div>';
                html += '<div class="subsales-review-value">' + (zipCodes ? zipCodes : '(Not configured - can be set later)') + '</div>';
                html += '</div>';
                
                // Products
                var prodNames = document.querySelectorAll('.onb_prod_name');
                var prodPrices = document.querySelectorAll('.onb_prod_price');
                var productsList = '';
                var productCount = 0;
                for (var i = 0; i < prodNames.length; i++) {
                    if (prodNames[i].value) {
                        productCount++;
                        productsList += '<li><strong>' + prodNames[i].value + '</strong> - $' + (prodPrices[i].value || '0.00') + '</li>';
                    }
                }
                html += '<div class="subsales-review-item">';
                html += '<div class="subsales-review-label">Products (' + productCount + ')</div>';
                html += '<div class="subsales-review-value">' + (productsList ? '<ul style="margin: 8px 0; padding-left: 20px;">' + productsList + '</ul>' : 'No products configured') + '</div>';
                html += '</div>';
                
                // Team
                html += '<div class="subsales-review-item">';
                html += '<div class="subsales-review-label">Initial Team</div>';
                html += '<div class="subsales-review-value"><strong>' + (document.getElementById('onb_team_name').value || 'Default Team') + '</strong><br/>';
                html += '<small style="color: #666;">Team Access Code: ' + (document.getElementById('onb_team_code').value || 'changeme') + '</small></div>';
                html += '</div>';
                
                // User
                var userName = document.getElementById('onb_user_name').value;
                var userPhone = document.getElementById('onb_user_phone').value;
                var userEmail = document.getElementById('onb_user_email').value;
                html += '<div class="subsales-review-item">';
                html += '<div class="subsales-review-label">First User</div>';
                html += '<div class="subsales-review-value">';
                if (userName && userPhone) {
                    html += '<strong>' + userName + '</strong><br/>';
                    html += '<small style="color: #666;">📞 ' + userPhone + (userEmail ? '<br/>✉️ ' + userEmail : '') + '</small>';
                } else {
                    html += '<span style="color: #d63638;">⚠️ User name and phone number are required</span>';
                }
                html += '</div></div>';
                
                review.innerHTML = html;
            }
        }
        
        showStep();
        
        document.getElementById('onb_next').addEventListener('click', function() {
            if (step < max) {
                // Validate user fields before moving to review
                if (step === 4) {
                    var userName = document.getElementById('onb_user_name').value.trim();
                    var userPhone = document.getElementById('onb_user_phone').value.trim();
                    if (!userName) {
                        alert('Please enter a user name.');
                        return;
                    }
                    if (!userPhone) {
                        alert('Please enter a phone number.');
                        return;
                    }
                    // Validate phone number format (10 digits)
                    var phoneDigits = userPhone.replace(/[^0-9]/g, '');
                    if (phoneDigits.length !== 10 && phoneDigits.length !== 11) {
                        alert('Phone number must be 10 digits (or 11 with leading 1).');
                        return;
                    }
                }
                step++;
                showStep();
            } else {
                // Apply initialization via AJAX
                var fd = new FormData();
                fd.append('action', 'subsales_run_init');
                fd.append('nonce', '<?php echo $nonce; ?>');
                fd.append('branding', document.getElementById('onb_branding').value);
                fd.append('portal_slug', document.getElementById('onb_portal_slug').value);
                fd.append('maps_key', document.getElementById('onb_maps_key').value);
                fd.append('zip_codes', document.getElementById('onb_zip_codes').value);
                fd.append('team_name', document.getElementById('onb_team_name').value);
                fd.append('team_code', document.getElementById('onb_team_code').value);
                fd.append('user_name', document.getElementById('onb_user_name').value);
                fd.append('user_phone', document.getElementById('onb_user_phone').value);
                fd.append('user_email', document.getElementById('onb_user_email').value);
                
                // Products
                var names = document.querySelectorAll('.onb_prod_name');
                var prices = document.querySelectorAll('.onb_prod_price');
                for (var i = 0; i < names.length; i++) {
                    fd.append('product_name[]', names[i].value);
                    fd.append('product_price[]', prices[i].value);
                    fd.append('product_visible[]', '1');
                }
                
                var status = document.getElementById('onb_status');
                status.style.display = 'block';
                status.className = 'processing';
                status.innerHTML = '⏳ Initializing your subsales system...<br/><small>Creating database tables, portal page, and configuring settings...</small>';
                
                // Disable buttons during processing
                document.getElementById('onb_next').disabled = true;
                document.getElementById('onb_prev').disabled = true;
                document.getElementById('onb_cancel').disabled = true;
                
                fetch(ajaxurl, { method: 'POST', body: fd })
                    .then(function(r) { return r.json(); })
                    .then(function(j) {
                        if (!j || !j.success) {
                            status.className = 'error';
                            status.innerHTML = '❌ Initialization failed<br/><small>' + (j && j.data ? JSON.stringify(j.data) : 'Unknown error') + '</small>';
                            // Re-enable buttons
                            document.getElementById('onb_next').disabled = false;
                            document.getElementById('onb_prev').disabled = false;
                            document.getElementById('onb_cancel').disabled = false;
                        } else {
                            status.className = 'success';
                            status.innerHTML = '✅ Initialization complete!<br/><small>Redirecting to dashboard...</small>';
                            setTimeout(function() {
                                document.getElementById('subsales-onboarding-overlay').style.display = 'none';
                                window.location.href = '<?php echo admin_url( 'admin.php?page=subsales-management' ); ?>';
                            }, 1500);
                        }
                    })
                    .catch(function(e) {
                        status.className = 'error';
                        status.innerHTML = '❌ Network error<br/><small>' + e.message + '</small>';
                        // Re-enable buttons
                        document.getElementById('onb_next').disabled = false;
                        document.getElementById('onb_prev').disabled = false;
                        document.getElementById('onb_cancel').disabled = false;
                    });
            }
        });
        
        document.getElementById('onb_prev').addEventListener('click', function() {
            if (step > 1) {
                step--;
                showStep();
            }
        });
        
        document.getElementById('onb_cancel').addEventListener('click', function() {
            if (confirm('Are you sure you want to dismiss the setup wizard?\n\nYou can configure these settings later in the plugin settings page.')) {
                document.getElementById('subsales-onboarding-overlay').style.display = 'none';
            }
        });
    })();
    </script>
    <?php
}

// Hook to add admin menu
add_action( 'admin_menu', 'order_sync_admin_menu' );

// Add admin menu item
function order_sync_admin_menu() {
    // Add main menu item at position 26 (after Comments at 25)
    add_menu_page(
        'Subsales Management',           // Page title
        'Subsales',                     // Menu title
        'manage_options',                    // Capability
        'subsales-management',          // Menu slug
        array( 'Subsales_Admin_Pages', 'render_main_dashboard' ),  // Function
        'dashicons-clipboard',               // Icon
        26                                   // Position (after Comments)
    );
    
    // Add submenu pages
    add_submenu_page(
        'subsales-management',
        'Settings',
        'Settings',
        'manage_options',
        'subsales-settings',
        array( 'Subsales_Admin_Pages', 'render_settings_page' )
    );
    
    add_submenu_page(
        'subsales-management',
        'Teams Management',
        'Teams',
        'manage_options',
        'subsales-teams',
        'ss_teams_page'  // TODO: Extract to Subsales_Admin_Pages::render_teams_page()
    );
    
    add_submenu_page(
        'subsales-management',
        'Orders',
        'Orders',
        'manage_options',
        'subsales-orders',
        array( 'Subsales_Admin_Pages', 'render_orders_page' )
    );
    
    // Reports - Index page listing all reports
    add_submenu_page(
        'subsales-management',
        'Reports',
        'Reports',
        'manage_options',
        'subsales-reports',
        array( 'Subsales_Admin_Pages', 'render_reports_page' )
    );
    
    // Points Report - Hidden page (accessed via Reports index)
    add_submenu_page(
        null,
        'Points Report',
        'Points Report',
        'manage_options',
        'subsales-team-sales-report',
        array( 'Subsales_Admin_Pages', 'render_team_sales_report' )
    );
    
    // Address Coverage Report - Hidden page (accessed via Reports index)
    add_submenu_page(
        null,
        'Address Coverage Report',
        'Address Coverage Report',
        'manage_options',
        'subsales-address-coverage',
        'subsales_address_coverage_page'
    );
    
    // GPS Proximity Search - Hidden page (accessed via Reports index)
    add_submenu_page(
        null,
        'GPS Proximity Search',
        'GPS Proximity Search',
        'manage_options',
        'subsales-gps-proximity',
        'subsales_gps_proximity_page'
    );
    
    // Order Entry Distance - Hidden page (accessed via Reports index)
    add_submenu_page(
        null,
        'Order Entry Distance Analysis',
        'Order Entry Distance',
        'manage_options',
        'subsales-order-entry-distance',
        'subsales_order_entry_distance_page'
    );

    // Unread replies are the reason to come to this screen, so the count is in
    // the menu label itself - the same bubble core uses for pending comments.
    $subsales_unread = class_exists( 'Subsales_SMS_Inbound' ) ? Subsales_SMS_Inbound::unread_count() : 0;
    add_submenu_page(
        'subsales-management',
        'Text Messages',
        $subsales_unread > 0
            ? sprintf( 'Text Messages <span class="update-plugins count-%1$d"><span class="plugin-count">%1$d</span></span>', $subsales_unread )
            : 'Text Messages',
        'manage_options',
        'subsales-messages',
        'subsales_messages_page'
    );

    add_submenu_page(
        'subsales-management',
        'Delivery',
        'Delivery',
        'manage_options',
        'subsales-delivery',
        array( 'Subsales_Admin_Pages', 'render_delivery_page' )
    );
    
    // Campaign Dates is no longer a standalone item - it is the "Sales Days"
    // tab of the Seasons page (admin/seasons-page.php).

    add_submenu_page(
        'subsales-management',
        'Seasons',
        'Seasons',
        'manage_options',
        'subsales-seasons',
        array( 'Subsales_Admin_Pages', 'render_seasons_page' )
    );

    // The standalone "Address Extracts" menu is consolidated under
    // Settings → Address Management.

    // Logs also hosts the App Sessions tab, so it carries the live session badge.
    $active_pwa_count = count( Subsales_Database::get_active_pwa_sessions( 50 ) );
    $logs_menu_title  = $active_pwa_count > 0
        ? sprintf( 'Logs <span class="update-plugins count-%d"><span class="plugin-count">%d</span></span>', $active_pwa_count, $active_pwa_count )
        : 'Logs';

    add_submenu_page(
        'subsales-management',
        'System Logs',
        $logs_menu_title,
        'manage_options',
        'subsales-logs',
        'subsales_logs_page'
    );

    // Hidden submenu: Delivery distribution breakdown (accessed from delivery page)
    add_submenu_page(
        null,  // No parent - hidden from menu
        'Delivery Distribution Breakdown',
        'Distribution Breakdown',
        'manage_options',
        'subsales-delivery-breakdown',
        'subsales_delivery_breakdown_page'
    );

    // App Sessions is no longer a standalone item - it is the "App Sessions"
    // tab of the Logs page (subsales_logs_page()).
}

// AJAX handlers for address search and openaddresses (kept here due to complex logic)
add_action( 'wp_ajax_subsales_search_address', 'subsales_search_address_preview' );

// AJAX handlers for campaign management
add_action( 'wp_ajax_subsales_toggle_campaign', 'subsales_ajax_toggle_campaign' );
add_action( 'wp_ajax_subsales_delete_campaign', 'subsales_ajax_delete_campaign' );
add_action( 'wp_ajax_subsales_get_campaign_signups', 'subsales_ajax_get_campaign_signups' );
add_action( 'wp_ajax_subsales_get_campaign_counts', 'subsales_ajax_get_campaign_counts' );
add_action( 'wp_ajax_subsales_add_signup', 'subsales_ajax_add_signup' );
add_action( 'wp_ajax_subsales_remove_signup', 'subsales_ajax_remove_signup' );
add_action( 'wp_ajax_subsales_update_team_driver', 'subsales_ajax_update_team_driver' );
add_action( 'wp_ajax_subsales_search_members', 'subsales_ajax_search_members' );
add_action( 'wp_ajax_subsales_create_user_quick', 'subsales_ajax_create_user_quick' );

// NOTE: subsales_toggle_debug, subsales_get_active_sessions_count,
// subsales_refresh_zip_index and subsales_update_sales_mode are registered in
// Subsales_AJAX_Handlers::init().

// Import/Export handlers for users and teams
add_action( 'admin_post_subsales_export_users_teams', 'subsales_export_users_teams' );
add_action( 'admin_post_subsales_import_users_teams', 'subsales_import_users_teams' );

// NOTE: these handlers live in the Subsales_AJAX_Handlers class:
// - subsales_get_active_sessions_count_ajax()
// - subsales_toggle_debug_ajax()
// - subsales_refresh_zip_index_ajax()
// - subsales_update_sales_mode_ajax()


function subsales_search_address_preview() {
    check_ajax_referer( 'subsales_address_search', 'nonce' );
    if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error( 'Permission denied' );

    $address = isset( $_POST['address'] ) ? sanitize_text_field( $_POST['address'] ) : '';
    
    if ( empty( $address ) ) {
        wp_send_json_error( 'Address required' );
    }

    // Get served ZIP codes
    $served_zips = get_option( 'subsales_served_zips', array() );
    if ( empty( $served_zips ) ) {
        wp_send_json_error( 'No ZIP codes configured. Please configure served ZIP codes first.' );
    }

    $upload = wp_upload_dir();
    $base_dir = trailingslashit( $upload['basedir'] ) . 'subsales-zipdata';
    $all_results = array( 'local' => array( 'count' => 0, 'results' => array() ) );

    // Search across all served ZIP codes using local JSON files
    foreach ( $served_zips as $zip ) {
        $json_path = $base_dir . '/' . $zip . '.json';
        
        if ( ! file_exists( $json_path ) ) {
            continue;
        }
        
        $json_content = file_get_contents( $json_path );
        $addresses = json_decode( $json_content, true );
        
        if ( ! is_array( $addresses ) ) {
            continue;
        }
        
        // Search for matching addresses
        $search_lower = strtolower( trim( $address ) );
        foreach ( $addresses as $addr ) {
            if ( ! isset( $addr['label'] ) ) continue;
            
            $label_lower = strtolower( $addr['label'] );
            
            // Check if search term is in the address label
            if ( strpos( $label_lower, $search_lower ) !== false ) {
                $all_results['local']['results'][] = $addr;
                $all_results['local']['count']++;
            }
        }
    }

    $total = $all_results['local']['count'];
    wp_send_json_success( array( 'sources' => $all_results, 'total' => $total, 'zips_searched' => $served_zips ) );
}

// AJAX handler to delete ZIP extract files
add_action( 'wp_ajax_subsales_delete_zip_extract', 'subsales_delete_zip_extract' );
function subsales_delete_zip_extract() {
    check_ajax_referer( 'subsales_zip_delete', 'nonce' );
    if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error( 'Permission denied' );

    $zip = isset( $_POST['zip'] ) ? sanitize_text_field( $_POST['zip'] ) : '';
    if ( ! preg_match( '/^[0-9]{5}$/', $zip ) ) {
        wp_send_json_error( 'Invalid ZIP code format' );
    }

    $upload = wp_upload_dir();
    $base = trailingslashit( $upload['basedir'] ) . 'subsales-zipdata';
    $file = $base . '/' . $zip . '.json';

    if ( ! file_exists( $file ) ) {
        wp_send_json_error( 'File does not exist' );
    }

    if ( ! unlink( $file ) ) {
        wp_send_json_error( 'Failed to delete file' );
    }

    // Update zip-index.json to reflect existing extracts
    $saved_zips = get_option( 'subsales_served_zips', array() );
    $saved_zips = array_values( array_diff( $saved_zips, array( $zip ) ) );
    update_option( 'subsales_served_zips', $saved_zips );
    subsales_update_zip_index();

    wp_send_json_success( array( 'message' => 'ZIP extract deleted successfully', 'zip' => $zip ) );
}

// NOTE: subsales_refresh_zip_index hook now registered in Subsales_AJAX_Handlers::init()

// Helper: Get served ZIP codes as an array (handles both string and array formats)
function subsales_get_served_zips() {
    $zips = get_option( 'subsales_served_zips', array() );
    
    // Handle legacy string format (comma-separated)
    if ( is_string( $zips ) && ! empty( $zips ) ) {
        $zips = array_map( 'trim', explode( ',', $zips ) );
        $zips = array_filter( $zips ); // Remove empty values
    }
    
    // Ensure it's an array
    if ( ! is_array( $zips ) ) {
        $zips = array();
    }
    
    return $zips;
}

// Generate per-ZIP JSON extracts from the database (no API calls needed).
// This is the single producer of the PWA's {ZIP}.json files - keep it that way.
// Split out from the AJAX handler below so the ingestion pipeline can regenerate
// extracts in-process the moment it finishes writing addresses, instead of the
// browser having to fire a second request to do it.
// Returns array( 'ok' => bool, 'error' => string|null, 'results' => array, 'summary' => array ).
function subsales_generate_zip_extracts_core( $zips = null ) {
    global $wpdb;
    $table_name = $wpdb->prefix . 'ss_addresses';

    if ( $zips === null ) {
        $zips = subsales_get_served_zips();
    }
    if ( ! is_array( $zips ) || empty( $zips ) ) {
        return array(
            'ok'      => false,
            'error'   => 'No ZIPs configured. Please add ZIP codes in Settings → Overall → ZIP Codes first.',
            'results' => array(),
            'summary' => array(),
        );
    }

    $upload = wp_upload_dir(); 
    $base = trailingslashit( $upload['basedir'] ) . 'subsales-zipdata';
    if ( ! is_dir( $base ) ) wp_mkdir_p( $base );

    // Start logging
    $start_time = microtime( true );
    $user = wp_get_current_user();
    
    // Log ZIP generation start
    subsales_log( 'INFO', 'zip', 'ZIP extract generation started from database', array(
        'zip_count' => count( $zips ),
        'zips' => $zips
    ), 'admin', $user->ID, $user->display_name );
    
    $log_entry = array(
        'timestamp' => current_time( 'mysql' ),
        'user' => $user->display_name . ' (' . $user->user_login . ')',
        'zips_requested' => $zips,
        'results' => array(),
        'summary' => array()
    );

    $results = array();
    $total_addresses = 0;
    $success_count = 0;
    $error_count = 0;

    foreach ( $zips as $zip ) {
        $zip_start = microtime( true );
        
        // Query database for addresses in this ZIP that have coordinates
        $addresses = $wpdb->get_results( $wpdb->prepare(
            "SELECT * FROM {$table_name} WHERE zip = %s AND lat IS NOT NULL AND lng IS NOT NULL ORDER BY street, house_number",
            $zip
        ), ARRAY_A );
        
        if ( empty( $addresses ) ) {
            $res = array( 
                'error' => 'no_addresses', 
                'message' => 'No addresses with coordinates found for ZIP ' . $zip . '. Upload/geocode addresses first.',
                'count' => 0
            );
            $results[ $zip ] = $res;
            $error_count++;
            continue;
        }
        
        // Convert database records to PWA-compatible format
        $formatted = array();
        foreach ( $addresses as $addr ) {
            // Use full_address if available, otherwise construct from parts
            $label = ! empty( $addr['full_address'] ) ? $addr['full_address'] : '';
            if ( empty( $label ) ) {
                $parts = array_filter( array(
                    $addr['house_number'],
                    $addr['street'],
                    ! empty( $addr['unit'] ) ? 'Unit ' . $addr['unit'] : '',
                    $addr['city'],
                    $addr['state'],
                    $addr['zip']
                ) );
                $label = implode( ', ', $parts );
            }
            
            $formatted[] = array(
                'label' => $label,
                'street' => $addr['street'] ?? '',
                'house_number' => $addr['house_number'] ?? '',
                'unit' => $addr['unit'] ?? '',
                'city' => $addr['city'] ?? '',
                'state' => $addr['state'] ?? '',
                'postcode' => $addr['zip'] ?? '',
                'lat' => floatval( $addr['lat'] ),
                'lng' => floatval( $addr['lng'] ),
                'source' => $addr['source'] ?? 'unknown',
                'type' => $addr['type'] ?? 'residential'
            );
        }
        
        // Write to file
        $file = trailingslashit( $base ) . $zip . '.json';
        $written = file_put_contents( $file, wp_json_encode( $formatted ) );
        
        $zip_duration = round( microtime( true ) - $zip_start, 2 );
        
        if ( $written === false ) {
            $res = array( 'error' => 'write_failed', 'message' => 'Failed to write JSON file' );
            $error_count++;
        } else {
            $res = array(
                'count' => count( $formatted ),
                'file' => $file,
                'message' => count( $formatted ) . ' addresses exported from database',
                'duration' => $zip_duration,
                'source' => 'database',
                'zip' => $zip
            );
            $total_addresses += count( $formatted );
            $success_count++;
        }
        
        $results[ $zip ] = $res;
    }

    // Update zip-index.json in the PWA directory with existing extract files
    subsales_update_zip_index();

    // Complete log entry
    $total_duration = round( microtime( true ) - $start_time, 2 );
    $log_entry['results'] = $results;
    $log_entry['summary'] = array(
        'total_zips' => count( $zips ),
        'successful' => $success_count,
        'failed' => $error_count,
        'total_addresses' => $total_addresses,
        'duration_seconds' => $total_duration,
        'source' => 'wp_ss_addresses database'
    );

    // Save log to database
    subsales_save_generation_log( $log_entry );
    
    // Log ZIP generation completion
    subsales_log( 'INFO', 'zip', 'ZIP extract generation completed from database', array(
        'total_zips' => count( $zips ),
        'successful' => $success_count,
        'failed' => $error_count,
        'total_addresses' => $total_addresses,
        'duration_seconds' => $total_duration
    ), 'admin', $user->ID, $user->display_name );

    return array(
        'ok'      => true,
        'error'   => null,
        'results' => $results,
        'summary' => $log_entry['summary'],
    );
}

// AJAX handler wrapping the generator above.
add_action( 'wp_ajax_subsales_generate_zip_extracts', 'subsales_generate_zip_extracts' );
function subsales_generate_zip_extracts() {
    if ( ! current_user_can( 'manage_options' ) ) wp_die( 'Permission denied' );
    check_ajax_referer( 'subsales_zip_generate', 'nonce' );

    $out = subsales_generate_zip_extracts_core();
    if ( empty( $out['ok'] ) ) {
        wp_send_json_error( $out['error'] );
    }
    wp_send_json_success( $out['results'] );
}

// Parse Census ZCTA shapefile and cache ZIP polygons

// Extract ZIP polygons from ZCTA shapefile for configured ZIPs only

// Parse ZCTA shapefile geometries (simplified polygon extraction)


// Border-based ZIP assignment (IMPROVED: Uses polygon matching when available, falls back to sampling)
// Checks for cached ZIP polygons first, uses precise point-in-polygon if available

// Build ZIP boundaries from a sample of addresses (IMPROVED with randomization and validation)

// Check if a point is within bounding box

// Find nearest ZIP boundary center (fallback for edge cases)

// ===================================================================
// POLYGON-BASED ZIP MATCHING (Using Census ZCTA data)
// ===================================================================

// Find ZIP code by checking if point is inside any loaded polygon

// Check if a point is inside a polygon's bounding box (simplified for performance)
// Uses bounding box check - fast approximation suitable for ZIP codes

// Find nearest ZIP polygon center (fallback when point not in any polygon)

// ===================================================================
// END POLYGON-BASED ZIP MATCHING
// ===================================================================

// ===================================================================
// CT PARCEL INGESTION
// ===================================================================
//
// Pulls addresses straight from Connecticut's statewide parcel ArcGIS service
// (free, government-maintained) and assigns each one a ZIP by real
// point-in-polygon against Census ZCTA boundaries. Replaces the shapefile
// upload / Overpass / OpenAddresses sourcing paths.
//
// Two hard rules, both from the Buckland St data-corruption bug:
//   - A parcel whose ZIP isn't unambiguous goes to the review queue. Never a
//     default ZIP, never the nearest one, never the first one.
//   - Each ZIP is replaced wholesale, not merged, so a re-ingest can't leave
//     stale wrong-ZIP rows behind.

// CT statewide parcel layer. outSR=4326 makes the service hand back WGS84
// lat/lng directly, which is why this plugin has no reprojection code.
define( 'SUBSALES_PARCEL_SERVICE_URL', 'https://services3.arcgis.com/3FL1kr7L4LvwA2Kb/ArcGIS/rest/services/Connecticut_State_Parcel_Layer_2023/FeatureServer/0/query' );

// The service caps a page at 2000; 1000 keeps each response comfortably small.
define( 'SUBSALES_PARCEL_PAGE_SIZE', 1000 );

/**
 * Fetch one page of parcels for a town.
 *
 * @param string $town Town name as stored in Town_Name (upper case)
 * @param int $offset resultOffset
 * @param int $limit resultRecordCount
 * @return array|WP_Error Feature array, or WP_Error on failure
 */
function subsales_fetch_parcel_page( $town, $offset, $limit ) {
    $url = SUBSALES_PARCEL_SERVICE_URL . '?' . http_build_query( array(
        'where'             => "Town_Name='" . str_replace( "'", "''", $town ) . "'",
        'outFields'         => 'Town_Name,Location',
        'returnGeometry'    => 'true',
        'outSR'             => '4326',
        'f'                 => 'json',
        'resultOffset'      => intval( $offset ),
        'resultRecordCount' => intval( $limit ),
    ) );

    $response = wp_remote_get( $url, array( 'timeout' => 60 ) );

    if ( is_wp_error( $response ) ) {
        return new WP_Error( 'parcel_request_failed', 'Parcel request failed: ' . $response->get_error_message() );
    }

    $data = json_decode( wp_remote_retrieve_body( $response ), true );

    if ( ! empty( $data['error'] ) ) {
        $message = isset( $data['error']['message'] ) ? $data['error']['message'] : 'unknown error';
        return new WP_Error( 'parcel_service_error', 'Parcel service error: ' . $message );
    }

    if ( ! isset( $data['features'] ) || ! is_array( $data['features'] ) ) {
        return new WP_Error( 'parcel_bad_response', 'Parcel service returned no feature array.' );
    }

    return $data['features'];
}

/**
 * Write ingestion progress so the admin dashboard can poll it.
 *
 * @param string $status running|complete|error
 * @param int $percent 0-100
 * @param string $message Human-readable progress line
 * @return void
 */
function subsales_set_ingest_status( $status, $percent, $message ) {
    update_option( 'subsales_ingest_status', array(
        'status'   => $status,
        'percent'  => max( 0, min( 100, intval( $percent ) ) ),
        'message'  => $message,
        'complete' => ( 'running' !== $status ),
        'success'  => ( 'complete' === $status ),
        'updated'  => current_time( 'mysql' ),
    ), false );
}

/**
 * Ingest every parcel address for the configured town and file it under one of
 * the given ZIPs.
 *
 * @param array $zips ZIP codes to populate
 * @return array Summary: town, parcels, skipped, queued, zips (per-ZIP counts), errors
 * @since 3.2.0
 */
function subsales_ingest_zips( array $zips ) {
    global $wpdb;

    @set_time_limit( 0 );
    @ini_set( 'memory_limit', '512M' );

    $start_time = microtime( true );

    // One town covers all served ZIPs, so a single town name is enough.
    // ZIP -> town resolution is deliberately NOT built: add it only if the
    // fundraiser ever sells across a town line.
    $town = strtoupper( trim( get_option( 'subsales_parcel_town_name', 'SOUTHINGTON' ) ) );

    $summary = array(
        'town'       => $town,
        'parcels'    => 0,
        'skipped'    => 0,
        'duplicates' => 0,
        'queued'     => 0,
        'queue_failed' => 0,
        'retired'    => 0,
        'zips'       => array(),
        'errors'     => array(),
    );

    if ( empty( $zips ) ) {
        $summary['errors'][] = 'No ZIP codes supplied.';
        return $summary;
    }

    subsales_set_ingest_status( 'running', 2, 'Fetching ZIP boundaries...' );

    // Fetched fresh, held in memory only, never cached in wp_options.
    $boundaries = Subsales_Zip_Boundary::fetch_boundaries( $zips );

    if ( empty( $boundaries ) ) {
        $summary['errors'][] = 'Could not fetch ZIP boundaries. Nothing was changed.';
        subsales_set_ingest_status( 'error', 0, 'Could not fetch ZIP boundaries.' );
        subsales_log( 'ERROR', 'address', 'Parcel ingestion aborted: no ZIP boundaries', array( 'zips' => $zips ) );
        return $summary;
    }

    subsales_log( 'INFO', 'address', 'Parcel ingestion started', array(
        'town' => $town,
        'zips' => array_keys( $boundaries )
    ) );

    $by_zip = array();  // zip => rows ready for insert
    $seen = array();    // house|street keys already taken (condo collapse)
    $offset = 0;
    $fetch_failed = false;

    while ( true ) {
        subsales_set_ingest_status( 'running', min( 70, 5 + intval( $offset / 400 ) ),
            'Reading parcels ' . number_format( $offset ) . '+ for ' . $town . '...' );

        $features = subsales_fetch_parcel_page( $town, $offset, SUBSALES_PARCEL_PAGE_SIZE );

        if ( is_wp_error( $features ) ) {
            // A partial read must never reach the replace step - deleting a ZIP
            // and re-inserting half its parcels is worse than doing nothing.
            $fetch_failed = true;
            $summary['errors'][] = $features->get_error_message();
            subsales_log( 'ERROR', 'address', 'Parcel page fetch failed', array(
                'offset' => $offset,
                'error'  => $features->get_error_message()
            ) );
            break;
        }

        $page_count = count( $features );

        foreach ( $features as $feature ) {
            $summary['parcels']++;

            // Location is the property's own street address. Mailing_Address is
            // the OWNER's mailing address - frequently a different property or a
            // PO box - and must never be used here.
            $location = isset( $feature['attributes']['Location'] ) ? trim( $feature['attributes']['Location'] ) : '';
            $rings = isset( $feature['geometry']['rings'] ) ? $feature['geometry']['rings'] : array();

            if ( '' === $location || empty( $rings ) ) {
                $summary['skipped']++;
                continue;
            }

            $parsed = Subsales_Delivery::parse_address( $location );

            // parse_address() normalizes the suffix to the canonical abbreviation
            // (ST/DR/AV/...) which is what the PWA autocomplete expects to see.
            if ( ! $parsed || empty( $parsed['house_number'] ) || empty( $parsed['street'] ) ) {
                $summary['skipped']++;
                continue;
            }

            $centroid = Subsales_Zip_Boundary::centroid_of_rings( $rings );
            if ( ! $centroid ) {
                $summary['skipped']++;
                continue;
            }

            $zip = Subsales_Zip_Boundary::determine_zip( $centroid['lat'], $centroid['lng'], $boundaries );

            if ( null === $zip ) {
                // Zero matches or more than one. Queue it - never guess. A bad
                // parcel must not abort the run.
                $queued_ok = Subsales_Database::queue_address_for_review( array(
                    'reason'         => 'zip_undetermined',
                    'source_context' => 'ingestion',
                    'raw_address'    => $location,
                    'house_number'   => $parsed['house_number'],
                    'street'         => $parsed['street'],
                    'city'           => ucwords( strtolower( $town ) ),
                    'candidate_zips' => Subsales_Zip_Boundary::matching_zips( $centroid['lat'], $centroid['lng'], $boundaries ),
                    'lat'            => $centroid['lat'],
                    'lng'            => $centroid['lng'],
                ) );

                // Only count what actually landed. Reporting "238 sent to Needs
                // Review" while every insert silently failed (missing table) is
                // worse than reporting nothing.
                if ( $queued_ok ) {
                    $summary['queued']++;
                } else {
                    $summary['queue_failed']++;
                }
                continue;
            }

            // Collapse condo/multi-unit parcels to one base address. Units are
            // hand-typed by the seller into the PWA's Unit field and must never
            // be enumerated in autocomplete data. Done after ZIP resolution so an
            // unresolvable duplicate can't block the parcel that does resolve.
            $key = strtoupper( trim( $parsed['house_number'] ) ) . '|' . strtoupper( trim( $parsed['street'] ) );
            if ( isset( $seen[ $key ] ) ) {
                $summary['duplicates']++;
                continue;
            }
            $seen[ $key ] = true;

            $city = ucwords( strtolower( $town ) );

            $by_zip[ $zip ][] = array(
                'house_number' => $parsed['house_number'],
                'street'       => $parsed['street'],
                'unit'         => '',
                'city'         => $city,
                'state'        => 'CT',
                'zip'          => $zip,
                'lat'          => $centroid['lat'],
                'lng'          => $centroid['lng'],
                'source'       => 'parcel',
                'confidence'   => 'high',
                'type'         => 'residential',
                'full_address' => trim( $parsed['house_number'] . ' ' . $parsed['street'] ) . ', ' . $city . ', CT ' . $zip,
            );
        }

        if ( $page_count < SUBSALES_PARCEL_PAGE_SIZE ) {
            break; // Short page = last page.
        }

        $offset += SUBSALES_PARCEL_PAGE_SIZE;

        // Southington has ~18.4k parcels; this only trips if the service starts
        // ignoring resultOffset and paging forever.
        if ( $offset > 250000 ) {
            $fetch_failed = true;
            $summary['errors'][] = 'Pagination safety cap hit at ' . $offset . ' records.';
            break;
        }
    }

    if ( $fetch_failed ) {
        subsales_set_ingest_status( 'error', 0, 'Parcel read failed part-way through. No addresses were changed.' );
        subsales_log( 'ERROR', 'address', 'Parcel ingestion aborted before write', $summary );
        return $summary;
    }

    // Replace, don't merge - and do it per ZIP so one ZIP failing cannot wipe
    // another. Safe because ss_orders.address is free text, not a foreign key.
    $addresses_table = $wpdb->prefix . 'ss_addresses';
    $zip_total = max( 1, count( $by_zip ) );
    $zip_done = 0;

    foreach ( $by_zip as $zip => $rows ) {
        $zip_done++;
        subsales_set_ingest_status( 'running', 70 + intval( 25 * $zip_done / $zip_total ),
            'Writing ' . number_format( count( $rows ) ) . ' addresses for ' . $zip . '...' );

        // Replace only what the state records own. Anything a human added or
        // corrected by hand (source = 'manual') survives every re-ingest -
        // otherwise fixing an address would be undone the next time the ZIP was
        // refreshed, forever. The bulk insert below is INSERT IGNORE against the
        // (street, house_number, unit, zip) unique key, so a surviving manual row
        // also wins over the parcel row for the same address: the human
        // correction is the one that sticks.
        $deleted = $wpdb->query( $wpdb->prepare(
            "DELETE FROM {$addresses_table} WHERE zip = %s AND source <> 'manual'",
            $zip
        ) );

        if ( false === $deleted ) {
            $summary['errors'][] = 'ZIP ' . $zip . ': could not clear existing rows, left untouched.';
            subsales_log( 'ERROR', 'address', 'Parcel ingestion could not clear ZIP', array(
                'zip'   => $zip,
                'error' => $wpdb->last_error
            ) );
            continue;
        }

        $inserted = Subsales_Database::insert_addresses( $rows );

        $summary['zips'][ $zip ] = array(
            'resolved' => count( $rows ),
            'deleted'  => intval( $deleted ),
            'inserted' => intval( $inserted ),
        );
    }

    // Anything flagged on an earlier run that this run has now filed properly
    // (the classic case: the admin adds the ZIP that was missing and re-ingests)
    // stops counting as outstanding work. Runs after the writes above so it sees
    // the addresses this run just inserted.
    $summary['retired'] = Subsales_Database::retire_resolved_review_rows();

    // Refresh the PWA's zip-index.json. The per-ZIP JSON extracts are produced
    // by the unmodified subsales_generate_zip_extracts action - see the note in
    // subsales_ingest_zips_ajax().
    subsales_update_zip_index();

    $summary['duration'] = round( microtime( true ) - $start_time, 2 );

    // A failed queue write means those addresses were silently dropped - say so
    // loudly rather than reporting them as filed.
    if ( $summary['queue_failed'] > 0 ) {
        $summary['errors'][] = sprintf(
            '%s address(es) could not be saved to the review list. The review table may be missing - reload an admin page to run the schema check, then ingest again.',
            number_format( $summary['queue_failed'] )
        );
        subsales_log( 'ERROR', 'address', 'Review-queue writes failed during ingestion', array(
            'queue_failed' => $summary['queue_failed'],
        ) );
    }

    subsales_log( 'INFO', 'address', 'Parcel ingestion complete', $summary );

    $done_message = sprintf(
        '%s parcels read, %s addresses written, %s queued for review',
        number_format( $summary['parcels'] ),
        number_format( array_sum( wp_list_pluck( $summary['zips'], 'inserted' ) ) ),
        number_format( $summary['queued'] )
    );

    if ( $summary['retired'] > 0 ) {
        $done_message .= sprintf(
            ', %s previously flagged addresses are now resolved',
            number_format( $summary['retired'] )
        );
    }

    subsales_set_ingest_status(
        empty( $summary['errors'] ) ? 'complete' : 'error',
        100,
        $done_message
    );

    return $summary;
}

// AJAX handler to ingest parcel addresses for the configured ZIPs
add_action( 'wp_ajax_subsales_ingest_zips', 'subsales_ingest_zips_ajax' );
function subsales_ingest_zips_ajax() {
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_send_json_error( 'Permission denied' );
    }
    check_ajax_referer( 'subsales_ingest_zips', 'nonce' );

    // Explicit ZIP list from the form, otherwise everything configured.
    $zips = array();
    if ( ! empty( $_POST['zips'] ) ) {
        $raw = is_array( $_POST['zips'] ) ? $_POST['zips'] : explode( ',', sanitize_text_field( wp_unslash( $_POST['zips'] ) ) );
        foreach ( $raw as $zip ) {
            if ( ! is_scalar( $zip ) ) {
                continue;
            }
            $zip = preg_replace( '/[^0-9]/', '', (string) $zip );
            if ( strlen( $zip ) === 5 ) {
                $zips[] = $zip;
            }
        }
        $zips = array_values( array_unique( $zips ) );
    }

    if ( empty( $zips ) ) {
        $zips = subsales_get_served_zips();
    }

    if ( empty( $zips ) ) {
        wp_send_json_error( 'No ZIPs configured. Add ZIP codes in Settings → Overall → ZIP Codes first.' );
    }

    // Optional town override, persisted so the next run reuses it. Letters,
    // spaces and hyphens only - it goes into the service's WHERE clause.
    if ( ! empty( $_POST['town'] ) ) {
        $town = preg_replace( '/[^A-Za-z \-]/', '', sanitize_text_field( wp_unslash( $_POST['town'] ) ) );
        if ( '' !== trim( $town ) ) {
            update_option( 'subsales_parcel_town_name', strtoupper( trim( $town ) ) );
        }
    }

    $summary = subsales_ingest_zips( $zips );

    if ( empty( $summary['zips'] ) ) {
        wp_send_json_error( array(
            'message' => 'Ingestion produced no addresses. ' . implode( ' ', $summary['errors'] ),
            'summary' => $summary,
        ) );
    }

    // Regenerate the PWA's per-ZIP JSON in the same request, so a successful
    // ingest always leaves the seller-facing data in sync with ss_addresses.
    // Only the ZIPs we just ingested are regenerated.
    $extracts = subsales_generate_zip_extracts_core( array_keys( $summary['zips'] ) );

    wp_send_json_success( array(
        'summary'  => $summary,
        'extracts' => $extracts,
    ) );
}

// AJAX handler to poll ingestion progress
add_action( 'wp_ajax_subsales_ingest_status', 'subsales_ingest_status_ajax' );
function subsales_ingest_status_ajax() {
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_send_json_error( 'Permission denied' );
    }
    check_ajax_referer( 'subsales_ingest_zips', 'nonce' );

    wp_send_json_success( get_option( 'subsales_ingest_status', array(
        'status'   => 'idle',
        'percent'  => 0,
        'message'  => 'No ingestion in progress',
        'complete' => true,
        'success'  => false,
    ) ) );
}

// ===================================================================
// ADDRESS REVIEW QUEUE - AJAX
// ===================================================================
//
// Admin-paced. Nothing here runs on a timer and nothing is bulk.

// AJAX handler to resolve one review-queue row into the address database
add_action( 'wp_ajax_subsales_review_queue_resolve', 'subsales_review_queue_resolve_ajax' );
function subsales_review_queue_resolve_ajax() {
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_send_json_error( 'Permission denied' );
    }
    check_ajax_referer( 'subsales_address_review', 'nonce' );

    $id = isset( $_POST['id'] ) ? intval( $_POST['id'] ) : 0;
    if ( ! $id ) {
        wp_send_json_error( 'Missing review queue row id' );
    }

    $args = array();
    foreach ( array( 'house_number', 'street', 'city', 'zip', 'note' ) as $field ) {
        if ( isset( $_POST[ $field ] ) ) {
            $args[ $field ] = sanitize_text_field( wp_unslash( $_POST[ $field ] ) );
        }
    }
    if ( isset( $_POST['lat'] ) && '' !== $_POST['lat'] ) {
        $args['lat'] = floatval( $_POST['lat'] );
    }
    if ( isset( $_POST['lng'] ) && '' !== $_POST['lng'] ) {
        $args['lng'] = floatval( $_POST['lng'] );
    }

    $result = Subsales_Database::resolve_review_queue_row( $id, $args );

    if ( is_wp_error( $result ) ) {
        wp_send_json_error( $result->get_error_message() );
    }

    wp_send_json_success( array(
        'address_id'    => $result['address_id'],
        'pending_count' => Subsales_Database::count_review_queue_rows( 'pending' ),
    ) );
}

// AJAX handler to dismiss one review-queue row
add_action( 'wp_ajax_subsales_review_queue_dismiss', 'subsales_review_queue_dismiss_ajax' );
function subsales_review_queue_dismiss_ajax() {
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_send_json_error( 'Permission denied' );
    }
    check_ajax_referer( 'subsales_address_review', 'nonce' );

    $id = isset( $_POST['id'] ) ? intval( $_POST['id'] ) : 0;
    if ( ! $id ) {
        wp_send_json_error( 'Missing review queue row id' );
    }

    $note = isset( $_POST['note'] ) ? sanitize_text_field( wp_unslash( $_POST['note'] ) ) : '';

    if ( ! Subsales_Database::dismiss_review_queue_row( $id, $note ) ) {
        wp_send_json_error( 'Could not dismiss that row' );
    }

    wp_send_json_success( array(
        'pending_count' => Subsales_Database::count_review_queue_rows( 'pending' ),
    ) );
}

// AJAX handler to geocode ONE review-queue row via Google.
//
// This is the only Google Geocoding call in the entire address pipeline: one
// row, one click, triggered by an admin. Never bulk, never automatic - Google
// pricing is a hard constraint for this fundraiser.
add_action( 'wp_ajax_subsales_review_queue_geocode', 'subsales_review_queue_geocode_ajax' );
function subsales_review_queue_geocode_ajax() {
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_send_json_error( 'Permission denied' );
    }
    check_ajax_referer( 'subsales_address_review', 'nonce' );

    $id = isset( $_POST['id'] ) ? intval( $_POST['id'] ) : 0;
    $row = $id ? Subsales_Database::get_review_queue_row( $id ) : null;

    if ( ! $row ) {
        wp_send_json_error( 'Review queue row not found' );
    }

    $query = trim( $row['house_number'] . ' ' . $row['street'] );
    if ( '' === $query ) {
        $query = $row['raw_address'];
    }
    $query .= ', ' . ( ! empty( $row['city'] ) ? $row['city'] : 'Southington' ) . ', CT';

    // Already transient/table-cached inside geocode_address().
    $geo = Subsales_Delivery::geocode_address( $query );

    if ( ! $geo ) {
        wp_send_json_error( 'Google could not geocode that address' );
    }

    // Coordinates only - the ZIP still comes from point-in-polygon, never from
    // Google's formatted string.
    $zip = null;
    $boundaries = Subsales_Zip_Boundary::fetch_boundaries( subsales_get_served_zips() );
    if ( ! empty( $boundaries ) ) {
        $zip = Subsales_Zip_Boundary::determine_zip( $geo['lat'], $geo['lng'], $boundaries );
    }

    wp_send_json_success( array(
        'lat'               => $geo['lat'],
        'lng'               => $geo['lng'],
        'formatted_address' => isset( $geo['formatted_address'] ) ? $geo['formatted_address'] : '',
        'zip'               => $zip,
    ) );
}

// AJAX handler: work through the review queue in one pass instead of one click
// per row. Called repeatedly by the admin JS until nothing is left, so a slow
// batch can never hit a gateway timeout.
add_action( 'wp_ajax_subsales_review_queue_bulk', 'subsales_review_queue_bulk_ajax' );
function subsales_review_queue_bulk_ajax() {
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_send_json_error( 'Permission denied' );
    }
    check_ajax_referer( 'subsales_address_review', 'nonce' );

    $skip = isset( $_POST['skip'] ) ? array_map( 'intval', (array) $_POST['skip'] ) : array();

    wp_send_json_success( subsales_review_queue_bulk_pass( $skip ) );
}

/**
 * The ZIP of the nearest already-known address on the same street.
 *
 * These rows came out of the same parcel import as the rest of the book, so
 * their own neighbours are usually sitting in ss_addresses already with a ZIP
 * on them. 250 Gwen Rd taking the ZIP of 245 Gwen Rd, 260 feet across the
 * road, is not a guess - and unlike a street-wide majority it stays correct on
 * a road that genuinely spans two ZIPs, because it goes by distance.
 *
 * @param string $street Street name as stored (the book's own spelling).
 * @param float  $lat    Latitude of the row needing a ZIP.
 * @param float  $lng    Longitude of the row needing a ZIP.
 * @param string $city   Town as the parcel layer gave it, used to scope tier two.
 * @return array|null zip/city/house_number/street/miles, or null if nothing close.
 * @since 3.30.0
 */
function subsales_neighbour_zip( $street, $city, $lat, $lng ) {
    global $wpdb;

    if ( ! is_numeric( $lat ) || ! is_numeric( $lng ) ) {
        return null;
    }

    $table    = $wpdb->prefix . 'ss_addresses';
    $distance = "( 3959 * ACOS( LEAST( 1, COS( RADIANS( %f ) ) * COS( RADIANS( lat ) ) * COS( RADIANS( lng ) - RADIANS( %f ) ) + SIN( RADIANS( %f ) ) * SIN( RADIANS( lat ) ) ) ) )";

    // Same street first, and allow it a wider radius - a long road can run half
    // a mile between known houses and still plainly be the same road.
    if ( '' !== trim( (string) $street ) ) {
        $row = $wpdb->get_row( $wpdb->prepare(
            "SELECT zip, city, house_number, street, {$distance} AS miles
               FROM {$table}
              WHERE street = %s AND lat IS NOT NULL AND lng IS NOT NULL AND zip <> ''
           ORDER BY miles ASC
              LIMIT 1",
            $lat, $lng, $lat, $street
        ), ARRAY_A );

        if ( $row && floatval( $row['miles'] ) <= 0.5 ) {
            return $row;
        }
    }

    // Otherwise the closest known house in the same town, on any street, but
    // held to a quarter mile. Scoping to the town is what keeps this honest:
    // it can only ever hand back a ZIP that already belongs to this town.
    if ( '' === trim( (string) $city ) ) {
        return null;
    }

    $row = $wpdb->get_row( $wpdb->prepare(
        "SELECT zip, city, house_number, street, {$distance} AS miles
           FROM {$table}
          WHERE city = %s AND lat IS NOT NULL AND lng IS NOT NULL AND zip <> ''
       ORDER BY miles ASC
          LIMIT 1",
        $lat, $lng, $lat, $city
    ), ARRAY_A );

    return ( $row && floatval( $row['miles'] ) <= 0.25 ) ? $row : null;
}

/**
 * One pass of the bulk look-up: up to ten pending rows placed via Google.
 *
 * Split out of the AJAX handler so it can also be driven from wp-cli without
 * a second copy of the logic drifting away from what the button does.
 *
 * @param array $skip Queue row ids already tried and stuck this run.
 * @return array processed/resolved/failed/stuck_ids/remaining
 * @since 3.29.0
 */
function subsales_review_queue_bulk_pass( $skip = array() ) {
    $rows     = Subsales_Database::get_review_queue_rows( 300, 0, 'pending' );
    $rows     = array_slice( array_filter( $rows, function ( $r ) use ( $skip ) {
        return ! in_array( intval( $r['id'] ), $skip, true );
    } ), 0, 10 );
    $resolved = 0;
    $failed   = array();
    $stuck    = array();

    foreach ( $rows as $row ) {
        $id  = intval( $row['id'] );
        $lat = $row['lat'];
        $lng = $row['lng'];

        $label = trim( $row['house_number'] . ' ' . $row['street'] );
        if ( '' === $label ) {
            $label = $row['raw_address'];
        }

        // No coordinates yet - a seller typed this one, so find it first.
        if ( ! is_numeric( $lat ) || ! is_numeric( $lng ) ) {
            $query = $label . ', ' . ( ! empty( $row['city'] ) ? $row['city'] : 'Southington' ) . ', CT';
            $geo   = Subsales_Delivery::geocode_address( $query );
            if ( ! $geo ) {
                // Left pending on purpose. A row Google cannot find is exactly
                // the row a human needs to look at, so hiding it would defeat
                // the queue.
                $failed[]  = $label . ' - Google could not find it';
                $stuck[]   = $id;
                continue;
            }
            $lat = $geo['lat'];
            $lng = $geo['lng'];
        }

        // Ask the street first. It is free, it needs no network, and it is a
        // better answer than Google's for a rooftop on a town line.
        $neighbour = subsales_neighbour_zip( $row['street'], $row['city'], $lat, $lng );
        if ( $neighbour ) {
            $result = Subsales_Database::resolve_review_queue_row( $id, array(
                'zip'  => $neighbour['zip'],
                'lat'  => $lat,
                'lng'  => $lng,
                'note' => sprintf(
                    'Matched to %s %s (%s), %.2f miles away.',
                    $neighbour['house_number'],
                    $neighbour['street'],
                    $neighbour['zip'],
                    floatval( $neighbour['miles'] )
                ),
            ) );
            if ( is_wp_error( $result ) ) {
                $failed[] = $label . ' - ' . $result->get_error_message();
                $stuck[]  = $id;
                continue;
            }
            $resolved++;
            continue;
        }

        $place = Subsales_Delivery::reverse_geocode( $lat, $lng );
        if ( ! $place || '' === $place['zip'] ) {
            $failed[] = $label . ' - no ZIP came back';
            $stuck[]  = $id;
            continue;
        }

        $args = array(
            'zip'  => $place['zip'],
            'lat'  => $lat,
            'lng'  => $lng,
            'note' => 'Bulk look-up: ' . $place['formatted_address'],
        );

        // The town stays as the parcel layer gave it. Google's reverse geocode is
        // not reliable about jurisdiction at a town line - measured on Jeffrey
        // Ln, where the assessor has every parcel in Southington and Google
        // returned Meriden for some houses and Berlin for others, 60 metres
        // apart. Only the ZIP, the thing point-in-polygon could not settle, is
        // taken from Google.
        //
        // When Google's town disagrees with the parcel's, that disagreement is
        // the signal this rooftop sits on a boundary. Leave it for a person -
        // deciding it automatically is what put wrong towns in the book before.
        if ( 'zip_undetermined' === $row['reason']
             && '' !== $place['city']
             && '' !== (string) $row['city']
             && 0 !== strcasecmp( trim( $place['city'] ), trim( $row['city'] ) ) ) {
            $failed[] = $label . ' - on a town line (parcel says ' . $row['city'] . ', Google says ' . $place['city'] . ')';
            $stuck[]  = $id;
            continue;
        }

        // A seller-typed row has no parcel pedigree - its street and town were
        // parsed out of free text and are often mangled - so it takes Google's.
        if ( 'not_in_database' === $row['reason'] ) {
            if ( '' !== $place['city'] ) {
                $args['city'] = $place['city'];
            }
            if ( '' !== $place['house_number'] ) {
                $args['house_number'] = $place['house_number'];
            }
            if ( '' !== $place['street'] ) {
                $args['street'] = $place['street'];
            }
        }

        $result = Subsales_Database::resolve_review_queue_row( $id, $args );
        if ( is_wp_error( $result ) ) {
            $failed[] = $label . ' - ' . $result->get_error_message();
            $stuck[]  = $id;
            continue;
        }
        $resolved++;
    }

    return array(
        'processed'   => count( $rows ),
        'resolved'    => $resolved,
        'failed'      => $failed,
        'stuck_ids'   => $stuck,
        'remaining'   => Subsales_Database::count_review_queue_rows( 'pending' ),
    );
}

// AJAX handler to get upload status
add_action( 'wp_ajax_subsales_upload_status', 'subsales_upload_status_ajax' );
function subsales_upload_status_ajax() {
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_send_json_error( 'Permission denied' );
    }
    check_ajax_referer( 'subsales_upload_address', 'nonce' );
    
    $status = get_option( 'subsales_upload_status', array(
        'status' => 'idle',
        'percent' => 0,
        'status_text' => 'Idle',
        'message' => 'No upload in progress',
        'complete' => true,
        'success' => false
    ) );
    
    wp_send_json_success( $status );
}

// REST API callback: serve ZIP index dynamically (always current)
function subsales_get_zip_index_api( $request ) {
    // Get uploads directory for the ZIP data files
    $upload = wp_upload_dir();
    $zipdata_dir = trailingslashit( $upload['basedir'] ) . 'subsales-zipdata/';
    
    // Use relative path to avoid mixed content issues (HTTPS/HTTP)
    $zipdata_relative_path = '/wp-content/uploads/subsales-zipdata/';
    
    // Scan the uploads directory for existing .json files
    $existing_zips = array();
    if ( is_dir( $zipdata_dir ) ) {
        $files = glob( $zipdata_dir . '*.json' );
        if ( is_array( $files ) ) {
            foreach ( $files as $file ) {
                $basename = basename( $file, '.json' );
                // Validate it's a 5-digit ZIP code
                if ( preg_match( '/^[0-9]{5}$/', $basename ) ) {
                    $existing_zips[] = $basename;
                }
            }
        }
    }
    
    // Sort for consistent ordering
    sort( $existing_zips );
    
    // Create index with existing ZIP codes using relative path
    $index_data = array(
        'zips' => $existing_zips,
        'baseUrl' => $zipdata_relative_path,
        'timestamp' => current_time( 'timestamp' ),
        'count' => count( $existing_zips )
    );
    
    // Log the response for debugging
    subsales_log( 'DEBUG', 'api', 'ZIP index requested', array(
        'zip_count' => count( $existing_zips ),
        'zips' => implode( ', ', $existing_zips )
    ), 'api' );
    
    return new WP_REST_Response( $index_data, 200 );
}

// Helper: update zip-index.json in the PWA directory with the list of EXISTING extract files
function subsales_update_zip_index( $zips = null ) {
    // Get the plugin directory path
    $pwa_dir = plugin_dir_path( __FILE__ ) . 'pwa/';
    $index_file = $pwa_dir . 'zip-index.json';
    
    // Get uploads directory for the ZIP data files
    $upload = wp_upload_dir();
    $zipdata_dir = trailingslashit( $upload['basedir'] ) . 'subsales-zipdata/';
    
    // Use relative path to avoid mixed content issues (HTTPS/HTTP)
    // This works whether the site is on HTTP or HTTPS
    $zipdata_relative_path = '/wp-content/uploads/subsales-zipdata/';
    
    // Scan the uploads directory for existing .json files
    $existing_zips = array();
    if ( is_dir( $zipdata_dir ) ) {
        $files = glob( $zipdata_dir . '*.json' );
        if ( is_array( $files ) ) {
            foreach ( $files as $file ) {
                $basename = basename( $file, '.json' );
                // Validate it's a 5-digit ZIP code
                if ( preg_match( '/^[0-9]{5}$/', $basename ) ) {
                    $existing_zips[] = $basename;
                }
            }
        }
    }
    
    // Sort for consistent ordering
    sort( $existing_zips );
    
    // Create index with existing ZIP codes using relative path
    $index_data = array(
        'zips' => $existing_zips,
        'baseUrl' => $zipdata_relative_path
    );
    
    // Write the ZIP list as JSON
    $json = wp_json_encode( $index_data, JSON_PRETTY_PRINT );
    $written = file_put_contents( $index_file, $json );
    
    return $written !== false;
}

// REST API callback: serve PWA manifest dynamically
function subsales_serve_pwa_manifest( $request ) {
    $manifest_file = SUBSALES_PLUGIN_PATH . 'pwa/manifest.json';
    
    if ( ! file_exists( $manifest_file ) ) {
        return new WP_Error( 'manifest_not_found', 'Manifest file not found', array( 'status' => 404 ) );
    }
    
    // Read and parse manifest
    $manifest_raw = file_get_contents( $manifest_file );
    $manifest = json_decode( $manifest_raw, true );
    
    if ( ! is_array( $manifest ) ) {
        return new WP_Error( 'manifest_invalid', 'Invalid manifest JSON', array( 'status' => 500 ) );
    }
    
    // Rewrite icon URLs to absolute plugin paths
    if ( isset( $manifest['icons'] ) && is_array( $manifest['icons'] ) ) {
        $plugin_base = SUBSALES_PLUGIN_URL . 'pwa/';
        foreach ( $manifest['icons'] as $i => $icon ) {
            if ( isset( $icon['src'] ) ) {
                // If src is relative, make it absolute
                if ( strpos( $icon['src'], '//' ) === false && strpos( $icon['src'], 'http' ) !== 0 ) {
                    $manifest['icons'][ $i ]['src'] = $plugin_base . ltrim( $icon['src'], '/' );
                }
            }
        }
    }
    
    // Return manifest with proper headers
    $response = new WP_REST_Response( $manifest, 200 );
    $response->header( 'Content-Type', 'application/json' );
    $response->header( 'Cache-Control', 'public, max-age=3600' );
    $response->header( 'Access-Control-Allow-Origin', '*' );
    
    return $response;
}

// REST API callback: serve 192x192 PWA icon
function subsales_serve_pwa_icon_192( $request ) {
    $icon_file = SUBSALES_PLUGIN_PATH . 'pwa/icons/icon-192x192.png';
    
    if ( ! file_exists( $icon_file ) ) {
        return new WP_Error( 'icon_not_found', 'Icon file not found', array( 'status' => 404 ) );
    }
    
    // Serve the image file
    header( 'Content-Type: image/png' );
    header( 'Cache-Control: public, max-age=86400' );
    header( 'Access-Control-Allow-Origin: *' );
    readfile( $icon_file );
    exit;
}

// REST API callback: serve 512x512 PWA icon
function subsales_serve_pwa_icon_512( $request ) {
    $icon_file = SUBSALES_PLUGIN_PATH . 'pwa/icons/icon-512x512.png';
    
    if ( ! file_exists( $icon_file ) ) {
        return new WP_Error( 'icon_not_found', 'Icon file not found', array( 'status' => 404 ) );
    }
    
    // Serve the image file
    header( 'Content-Type: image/png' );
    header( 'Cache-Control: public, max-age=86400' );
    header( 'Access-Control-Allow-Origin: *' );
    readfile( $icon_file );
    exit;
}

// Helper: save generation log to WordPress options (keep last 20 entries)
function subsales_save_generation_log( $log_entry ) {
    $logs = get_option( 'subsales_generation_logs', array() );
    
    // Prepend new entry to beginning of array
    array_unshift( $logs, $log_entry );
    
    // Keep only last 20 entries
    $logs = array_slice( $logs, 0, 20 );
    
    update_option( 'subsales_generation_logs', $logs );
}

// Helper: get generation logs
function subsales_get_generation_logs( $limit = 10 ) {
    $logs = get_option( 'subsales_generation_logs', array() );
    return array_slice( $logs, 0, $limit );
}

/**
 * Generate ZIP code JSON files from database (Phase 7)
 * Filters to residential addresses only for PWA consumption
 * 
 * @param array $zip_codes Array of ZIP codes to generate
 * @return array Results with counts per ZIP
 */

// Enqueue admin assets for settings page (media uploader for header image)
add_action( 'admin_enqueue_scripts', 'order_sync_admin_assets' );
function order_sync_admin_assets( $hook ) {
    // Only load on our settings page
    if ( strpos( $hook, 'subsales-settings' ) === false && strpos( $hook, 'admin.php?page=subsales-settings' ) === false ) {
        return;
    }

    // WP media scripts
    wp_enqueue_media();
    wp_enqueue_script( 'subsales-admin-header', SUBSALES_PLUGIN_URL . 'assets/js/admin-header-image.js', array( 'jquery' ), SUBSALES_VERSION, true );
    
    // ZIP admin JS for Address Extracts tab
    wp_enqueue_script( 'subsales-zip-admin', SUBSALES_PLUGIN_URL . 'assets/js/subsales-zip-admin.js', array( 'jquery' ), SUBSALES_VERSION, true );
    wp_localize_script( 'subsales-zip-admin', 'SubsalesZipAdmin', array(
        'ajaxUrl' => admin_url( 'admin-ajax.php' ),
        'nonce' => wp_create_nonce( 'subsales_zip_generate' ),
        'deleteNonce' => wp_create_nonce( 'subsales_zip_delete' ),
        'searchNonce' => wp_create_nonce( 'subsales_address_search' ),
        'refreshIndexNonce' => wp_create_nonce( 'subsales_refresh_index' ),
    ) );
}

// Teams and Orders pages, DB functions, REST routes, etc. (merged implementation)
// Implementation merged from legacy files; shortcode name is 'subsales_pwa'.

// -- Teams management, orders page, DB creation and helpers --
// ============================================================
// DATABASE WRAPPER FUNCTIONS (for backward compatibility)
// All database operations delegated to Subsales_Database class
// ============================================================

function order_sync_create_table() {
    Subsales_Database::create_tables();
}

function order_sync_add_team( $name, $access_code, $description = '', $status = 'active' ) {
    return Subsales_Database::add_team( $name, $access_code, $description, $status );
}

function order_sync_get_teams() {
    return Subsales_Database::get_teams();
}

function order_sync_get_team_by_credentials( $team_name, $access_code ) {
    return Subsales_Database::get_team_by_credentials( $team_name, $access_code );
}

function subsales_log( $level, $category, $message, $context = array(), $source = 'admin', $user_id = null, $user_name = '' ) {
    Subsales_Database::log( $level, $category, $message, $context, $source, $user_id, $user_name );
}

function subsales_log_auth( $action, $user_id = null, $user_name = '', $context = array(), $source = 'pwa' ) {
    Subsales_Database::log_auth( $action, $user_id, $user_name, $context, $source );
}

function order_sync_verify_team_member( $email, $team_id ) {
    return Subsales_Database::verify_team_member( $email, $team_id );
}

// ============================================================
// End of Database Wrapper Functions
// ============================================================


// ============================================================
// SANITIZATION FUNCTIONS
// ============================================================

/**
 * Sanitize team name - allows all printable characters from keyboard
 * 
 * @param string $name Team name
 * @return string Sanitized team name
 */
function subsales_sanitize_team_name( $name ) {
    // Use WordPress sanitize_text_field which removes line breaks and control chars
    // but preserves all printable characters including special symbols
    $name = sanitize_text_field( $name );
    
    // Collapse multiple spaces to single space
    $name = preg_replace( '/\s+/', ' ', $name );
    
    // Trim whitespace
    $name = trim( $name );
    
    return $name;
}

/**
 * Sanitize team access code - alphanumeric only (letters and numbers)
 * 
 * @param string $code Access code
 * @return string Sanitized access code (alphanumeric only)
 */
function subsales_sanitize_team_code( $code ) {
    // Remove all non-alphanumeric characters
    $code = preg_replace( '/[^a-zA-Z0-9]/', '', $code );
    
    return $code;
}

/**
 * Sanitize user/member name - allows all printable characters from keyboard
 * 
 * @param string $name User name
 * @return string Sanitized user name
 */
function subsales_sanitize_user_name( $name ) {
    // Strip a slash left in front of a quote or another slash. Two names
    // reached the database as "Finn O\'Toole" because the import round-tripped
    // through $_POST and something added slashes twice while only one level was
    // stripped. No real name contains a backslash, so removing one before a
    // quote costs nothing and stops that class of bug reaching a child's name.
    $name = preg_replace( '/\\\\(?=[\'"\\\\])/', '', (string) $name );

    // Use WordPress sanitize_text_field which removes line breaks and control chars
    // but preserves all printable characters including special symbols
    $name = sanitize_text_field( $name );
    
    // Collapse multiple spaces to single space
    $name = preg_replace( '/\s+/', ' ', $name );
    
    // Trim whitespace
    $name = trim( $name );
    
    return $name;
}

// ============================================================
// End of Sanitization Functions
// ============================================================


// ============================================================
// REST API ROUTES
// Routes now registered via Subsales_REST_API class
// Handler functions remain below for compatibility
// ============================================================

// NOTE: AJAX handlers now registered in Subsales_AJAX_Handlers::init()
// The following registrations have been REMOVED to prevent conflicts:
// - wp_ajax_subsales_fetch_orders (now in class-ajax-handlers.php)
// - wp_ajax_subsales_get_order_by_db_id (now in class-ajax-handlers.php)
function subsales_get_order_by_db_id_ajax() {
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_send_json_error( 'Insufficient permissions' );
    }
    
    // Simple nonce check
    if ( ! isset( $_GET['nonce'] ) || ! wp_verify_nonce( $_GET['nonce'], 'wp_rest' ) ) {
        wp_send_json_error( 'Invalid nonce' );
    }
    
    $db_id = isset( $_GET['id'] ) ? intval( $_GET['id'] ) : 0;
    
    if ( ! $db_id ) {
        wp_send_json_error( 'Missing order ID' );
    }
    
    global $wpdb;
    $table = $wpdb->prefix . 'ss_orders';
    
    $order = $wpdb->get_row(
        $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $db_id ),
        ARRAY_A
    );
    
    if ( ! $order ) {
        wp_send_json_error( 'Order not found' );
    }
    
    // Parse order_data JSON
    $order['order_data'] = json_decode( $order['order_data'], true );

    // What was actually captured on a card, if anything. The edit screen needs
    // this to decide whether to offer Cancel & Refund - it cannot be read from
    // order_data, which is the seller's device's account of the order, not ours.
    $attempt = Subsales_Orders::captured_digital_payment( $order['order_data'] );
    $order['paid_amount'] = $attempt ? number_format( floatval( $attempt['total_amount'] ), 2, '.', '' ) : '';
    $order['refund_id']   = $attempt && ! empty( $attempt['refund_id'] ) ? $attempt['refund_id'] : '';

    // The Square side of a digital order, shown on the edit screen so an admin
    // can see it came back successfully without opening the Square dashboard.
    // Any outcome, not just a capture: an attempt that failed or was cancelled
    // is exactly what someone is looking for when an order looks wrong.
    $any_attempt = Subsales_Orders::payment_attempt_for( $order['order_data'] );
    $order['digital_payment'] = $any_attempt ? array(
        'status'      => $any_attempt['status'],
        'attempt_uid' => $any_attempt['attempt_uid'],
        'payment_id'  => $any_attempt['square_payment_id'],
        'order_id'    => $any_attempt['square_order_id'],
        'checkout_id' => $any_attempt['square_checkout_id'],
        'subtotal'    => number_format( floatval( $any_attempt['subtotal_amount'] ), 2, '.', '' ),
        'fee'         => number_format( floatval( $any_attempt['convenience_fee_amount'] ), 2, '.', '' ),
        'total'       => number_format( floatval( $any_attempt['total_amount'] ), 2, '.', '' ),
        'taken_by'    => $any_attempt['entered_by_name'],
        'started_at'  => $any_attempt['created_at'],
        'settled_at'  => $any_attempt['updated_at'],
        'refund_id'   => $any_attempt['refund_id'],
        'refunded_at' => $any_attempt['refunded_at'],
    ) : null;

    wp_send_json_success( $order );
}

function order_sync_fetch_orders_ajax() {
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_send_json_error( 'Insufficient permissions' );
    }

    check_ajax_referer( 'subsales_orders_nonce', 'nonce' );

    global $wpdb;
    $table = $wpdb->prefix . 'ss_orders';

    $start_date = isset( $_POST['start_date'] ) ? sanitize_text_field( $_POST['start_date'] ) : '';
    $end_date = isset( $_POST['end_date'] ) ? sanitize_text_field( $_POST['end_date'] ) : '';
    $filter_team = isset( $_POST['team_id'] ) ? intval( $_POST['team_id'] ) : 0;
    $filter_member = isset( $_POST['entered_by_id'] ) ? sanitize_text_field( $_POST['entered_by_id'] ) : '';
    $payment_method = isset( $_POST['payment_method'] ) ? sanitize_text_field( $_POST['payment_method'] ) : '';
    $tally_status = isset( $_POST['tally_status'] ) ? sanitize_text_field( $_POST['tally_status'] ) : 'all';
    $show_deleted = isset( $_POST['show_deleted'] ) && $_POST['show_deleted'] === '1';
    $search_query = isset( $_POST['search_query'] ) ? sanitize_text_field( $_POST['search_query'] ) : '';
    $page = isset( $_POST['page'] ) ? max(1,intval($_POST['page'])) : 1;
    $page_size = isset( $_POST['page_size'] ) ? intval( $_POST['page_size'] ) : 100;
    if ( $page_size <= 0 || $page_size > 100 ) $page_size = 100;

    // Season scope. Defaults to the current season so next season's reconciliation
    // queue does not silently include last season's stragglers; an explicit 0
    // means "all seasons", for looking back at a closed season on purpose.
    $season_id = isset( $_POST['season_id'] ) ? intval( $_POST['season_id'] ) : Subsales_Database::current_season_id();

    $where = array();
    $params = array();
    
    // Exclude deleted orders by default
    if ( ! $show_deleted ) {
        $where[] = "deleted = 0";
    }
    
    // Tally filter
    if ( $tally_status === 'untallied' ) {
        $where[] = "tallied = 0";
    } elseif ( $tally_status === 'tallied' ) {
        $where[] = "tallied = 1";
    }
    // 'all' means no tally filter
    
    // Quick search filter (customer name, address, or phone)
    if ( ! empty( $search_query ) ) {
        $where[] = "(order_data LIKE %s OR order_data LIKE %s OR order_data LIKE %s)";
        // Search in customer, address, and cellNumber fields
        $params[] = '%' . $wpdb->esc_like( '"customer"' ) . '%' . $wpdb->esc_like( $search_query ) . '%';
        $params[] = '%' . $wpdb->esc_like( '"address"' ) . '%' . $wpdb->esc_like( $search_query ) . '%';
        $params[] = '%' . $wpdb->esc_like( '"cellNumber"' ) . '%' . $wpdb->esc_like( $search_query ) . '%';
    }

    if ( ! empty( $start_date ) ) {
        $where[] = "created_at >= %s";
        $params[] = $start_date . ' 00:00:00';
    }
    if ( ! empty( $end_date ) ) {
        $where[] = "created_at <= %s";
        $params[] = $end_date . ' 23:59:59';
    }
    if ( $season_id > 0 ) {
        $where[] = "season_id = %d";
        $params[] = $season_id;
    }
    if ( $filter_team ) {
        $where[] = "team_id = %d";
        $params[] = $filter_team;
    }
    if ( ! empty( $filter_member ) ) {
        $where[] = "user_id = %s";
        $params[] = $filter_member;
    }

    // Improved payment filtering: try JSON_EXTRACT when available, otherwise fallback to LIKE
    $use_json = false;
    try {
        $res = $wpdb->get_results( "SELECT JSON_EXTRACT('{\"a\":1}','$.a') as jtest LIMIT 1" );
        if ( $res !== null ) $use_json = true;
    } catch ( Exception $e ) {
        $use_json = false;
    }

    if ( ! empty( $payment_method ) ) {
        if ( $use_json ) {
            if ( $payment_method === 'cash' ) {
                $where[] = "JSON_UNQUOTE(JSON_EXTRACT(order_data, '$.paymentMethod')) = %s";
                $params[] = 'cash';
            } elseif ( $payment_method === 'check' ) {
                // Check must have paymentMethod='check' OR a non-empty checkNumber
                $where[] = "(JSON_UNQUOTE(JSON_EXTRACT(order_data, '$.paymentMethod')) = %s OR (JSON_UNQUOTE(JSON_EXTRACT(order_data, '$.checkNumber')) IS NOT NULL AND JSON_UNQUOTE(JSON_EXTRACT(order_data, '$.checkNumber')) != ''))";
                $params[] = 'check';
            } elseif ( $payment_method === 'digital' ) {
                $where[] = "JSON_UNQUOTE(JSON_EXTRACT(order_data, '$.paymentMethod')) = %s";
                $params[] = 'digital';
            }
        } else {
            if ( $payment_method === 'cash' ) {
                $where[] = "order_data LIKE %s";
                $params[] = '%' . $wpdb->esc_like( '"paymentMethod"' ) . '%"cash"%';
            } elseif ( $payment_method === 'check' ) {
                // For LIKE fallback, we need to ensure checkNumber has a value after the colon
                // Match either paymentMethod:check or checkNumber with non-empty value
                $where[] = "(order_data LIKE %s OR (order_data LIKE %s AND order_data NOT LIKE %s))";
                $params[] = '%' . $wpdb->esc_like( '"paymentMethod"' ) . '%"check"%';
                $params[] = '%' . $wpdb->esc_like( '"checkNumber"' ) . '%';
                $params[] = '%' . $wpdb->esc_like( '"checkNumber":""' ) . '%';
            } elseif ( $payment_method === 'digital' ) {
                $where[] = "order_data LIKE %s";
                $params[] = '%' . $wpdb->esc_like( '"paymentMethod"' ) . '%"digital"%';
            }
        }
    }

    $where_sql = '';
    if ( ! empty( $where ) ) $where_sql = 'WHERE ' . implode( ' AND ', $where );

    // total count for pagination - prepare if we have params
    if ( ! empty( $params ) ) {
        $count_prepared = call_user_func_array( array( $wpdb, 'prepare' ), array_merge( array( "SELECT COUNT(*) FROM {$table} {$where_sql}" ), $params ) );
        $count = intval( $wpdb->get_var( $count_prepared ) );
    } else {
        $count = intval( $wpdb->get_var( "SELECT COUNT(*) FROM {$table} {$where_sql}" ) );
    }

    $pages = max(1, ceil( $count / $page_size ));
    if ( $page > $pages ) $page = $pages;
    $offset = ( $page - 1 ) * $page_size;

    // Fetch the whole filtered set, not just the page. Reconciling a sale day
    // needs the total for everything that matched the filter - the two big days
    // last season were 710 and 540 orders against a 100-row page, so page totals
    // alone meant adding up eight subtotals by hand. Rows outside the current
    // page are parsed for totals only; the per-row team/member lookups below stay
    // gated on $in_page so the query count is unchanged.
    // ponytail: loads the whole filtered set into memory to total it. Fine at one
    // season (1.7k orders); if "All seasons" across many years gets slow, move the
    // money into generated columns and total it with SUM() in SQL instead.
    $select_sql = "SELECT * FROM {$table} {$where_sql} ORDER BY created_at DESC";
    if ( ! empty( $params ) ) {
        $prepared = call_user_func_array( array( $wpdb, 'prepare' ), array_merge( array( $select_sql ), $params ) );
        $rows = $wpdb->get_results( $prepared, ARRAY_A );
    } else {
        $rows = $wpdb->get_results( $select_sql, ARRAY_A );
    }

    // Load configured products once for building products_map
    $configured_products = order_sync_get_products_config();

    $orders = array();
    $totals = array( 'cash' => 0.0, 'check' => 0.0, 'digital' => 0.0, 'grand' => 0.0, 'donations' => 0.0, 'product_totals' => array() );
    // Same shape as $totals, but across every row matching the filter.
    $filtered_totals = array( 'cash' => 0.0, 'check' => 0.0, 'digital' => 0.0, 'grand' => 0.0, 'donations' => 0.0, 'order_count' => 0, 'product_totals' => array() );
    // initialize product totals for the page
    foreach ( $configured_products as $pconf ) {
        $totals['product_totals'][ $pconf['id'] ] = 0;
        $filtered_totals['product_totals'][ $pconf['id'] ] = 0;
    }

    $row_index = -1;
    foreach ( $rows as $r ) {
        $row_index++;
        $in_page = ( $row_index >= $offset && $row_index < ( $offset + $page_size ) );

        $od = json_decode( $r['order_data'], true );
        if ( ! is_array( $od ) ) $od = array();

        $order_total = 0.0;
        $items_arr = array();
        // initialize products map with zeros for configured products
        $products_map = array();
        foreach ( $configured_products as $pconf ) {
            $products_map[ $pconf['id'] ] = 0;
        }

        if ( isset( $od['products'] ) && is_array( $od['products'] ) ) {
            foreach ( $od['products'] as $pr ) {
                $qty = isset( $pr['qty'] ) ? intval( $pr['qty'] ) : 0;
                $price = isset( $pr['price'] ) ? floatval( $pr['price'] ) : 0.0;
                $pid = isset( $pr['id'] ) ? $pr['id'] : null;
                $name = isset( $pr['name'] ) ? $pr['name'] : ( $pid ? $pid : 'item' );
                if ( $qty > 0 ) {
                    $items_arr[] = $name . ' × ' . $qty;
                    $order_total += $qty * $price;
                    if ( $pid ) {
                        if ( ! isset( $products_map[ $pid ] ) ) $products_map[ $pid ] = 0;
                        $products_map[ $pid ] += $qty;
                    }
                }
            }
        } else {
            // fallback: legacy qty fields -> populate products_map based on configured products
            if ( is_array( $configured_products ) ) {
                foreach ( $configured_products as $p ) {
                    $pid = $p['id'];
                    $labels = array( $pid . 'Qty', $pid . '_qty', $pid );
                    foreach ( $labels as $k ) {
                        if ( isset( $od[ $k ] ) ) {
                            $q = intval( $od[ $k ] );
                            if ( $q > 0 ) {
                                $items_arr[] = $p['name'] . ' × ' . $q;
                                $price = isset( $p['price'] ) ? floatval( $p['price'] ) : 0.0;
                                $order_total += $q * $price;
                                if ( ! isset( $products_map[ $pid ] ) ) $products_map[ $pid ] = 0;
                                $products_map[ $pid ] += $q;
                            }
                            break;
                        }
                    }
                }
            }
        }
        
        $donation = 0.0;
        if ( isset( $od['donationAmount'] ) ) {
            $donation = floatval( $od['donationAmount'] );
            $order_total += $donation;
        }

        $payment = '';;
        if ( isset( $od['paymentMethod'] ) && ! empty( $od['paymentMethod'] ) ) $payment = $od['paymentMethod'];
        else if ( ! empty( $od['checkNumber'] ) ) $payment = 'check';
        else if ( ! empty( $od['payCash'] ) || ! empty( $od['pay_cash'] ) ) $payment = 'cash';

        // Only include non-deleted orders in page totals
        $is_deleted = isset( $r['deleted'] ) && intval( $r['deleted'] ) === 1;
        if ( ! $is_deleted ) {
            $pay_l = strtolower( $payment );

            // Whole filtered set - this is the number you reconcile against.
            if ( $pay_l === 'check' )        $filtered_totals['check']   += $order_total;
            elseif ( $pay_l === 'cash' )     $filtered_totals['cash']    += $order_total;
            elseif ( $pay_l === 'digital' )  $filtered_totals['digital'] += $order_total;
            $filtered_totals['grand']     += $order_total;
            $filtered_totals['donations'] += $donation;
            $filtered_totals['order_count']++;
            foreach ( $products_map as $pid => $qty ) {
                if ( ! isset( $filtered_totals['product_totals'][ $pid ] ) ) $filtered_totals['product_totals'][ $pid ] = 0;
                $filtered_totals['product_totals'][ $pid ] += intval( $qty );
            }

            if ( $in_page ) {
                if ( $pay_l === 'check' )       $totals['check']   += $order_total;
                elseif ( $pay_l === 'cash' )    $totals['cash']    += $order_total;
                elseif ( $pay_l === 'digital' ) $totals['digital'] += $order_total;
                $totals['grand'] += $order_total;
                $totals['donations'] += $donation;

                // add to page product totals
                foreach ( $products_map as $pid => $qty ) {
                    if ( isset( $totals['product_totals'][ $pid ] ) ) {
                        $totals['product_totals'][ $pid ] += intval( $qty );
                    } else {
                        $totals['product_totals'][ $pid ] = intval( $qty );
                    }
                }
            }
        }

        // Everything below builds one displayed row, including per-row DB
        // lookups - skip it for rows that only contributed to the totals.
        if ( ! $in_page ) {
            continue;
        }

        $team_name = '';
        if ( ! empty( $r['team_id'] ) ) {
            $t = $wpdb->get_row( $wpdb->prepare( "SELECT name FROM {$wpdb->prefix}ss_teams WHERE id = %d", intval( $r['team_id'] ) ) );
            $team_name = $t ? $t->name : '';
        }

        // Get entered_by_name - try from order_data first, then lookup by user_id
        $entered_by_name = isset( $od['entered_by_name'] ) ? $od['entered_by_name'] : '';
        if ( empty( $entered_by_name ) && ! empty( $r['user_id'] ) ) {
            // Try to look up user name from team_members table
            $user_row = $wpdb->get_row( $wpdb->prepare( 
                "SELECT name FROM {$wpdb->prefix}ss_team_members WHERE id = %d", 
                intval( $r['user_id'] ) 
            ) );
            if ( $user_row ) {
                $entered_by_name = $user_row->name;
            }
        }
        // Normalize created_at to site-local timezone for display.
        // Orders are stored in GMT, convert to local time for display.
        $created_gmt = isset( $r['created_at'] ) ? $r['created_at'] : null;
        if ( $created_gmt ) {
            // Convert from GMT to local time using WordPress timezone
            $created_local_str = get_date_from_gmt( $created_gmt );
            $created_ts = strtotime( $created_local_str );
            $created_formatted = date_i18n( 'M j, Y g:i A', $created_ts );
        } else {
            $created_local_str = $created_gmt;
            $created_ts = $created_gmt ? strtotime( $created_gmt ) : null;
            $created_formatted = $created_ts ? date_i18n( 'M j, Y g:i A', $created_ts ) : '';
        }

        // Determine whether this order has been edited by checking sync_status
        // 'synced' = original order from PWA, 'updated' = edited by admin
        $edited = ( isset( $r['sync_status'] ) && $r['sync_status'] === 'updated' );
        
        // Get tallied info
        $tallied = isset( $r['tallied'] ) && intval( $r['tallied'] ) === 1;
        $tallied_at = isset( $r['tallied_at'] ) ? $r['tallied_at'] : null;
        $tallied_by = null;
        if ( $tallied && isset( $r['tallied_by_user_id'] ) ) {
            $tallied_user = get_userdata( intval( $r['tallied_by_user_id'] ) );
            if ( $tallied_user ) {
                $tallied_by = $tallied_user->display_name;
            }
        }

        $orders[] = array(
            'id' => isset( $r['id'] ) ? intval( $r['id'] ) : null,
            'order_id' => $r['order_id'],
            'created_at' => $created_local_str,
            'created_at_formatted' => $created_formatted,
            'created_at_ts' => $created_ts,
            'user_id' => $r['user_id'],
            'entered_by_name' => $entered_by_name,
            'team_name' => $team_name,
            // Shown under the order id. Sorted by entry time, a street that runs
            // 191, 203, 207, 209 Wild St then jumps to 181 Franklin Rd and back
            // to 213 Wild St makes the odd one out obvious at a glance.
            'address' => isset( $od['address'] ) ? (string) $od['address'] : '',
            'customer' => isset( $od['customer'] ) ? (string) $od['customer'] : '',
            'items' => implode( ', ', $items_arr ),
            'order_total' => round( $order_total, 2 ),
            'donation_amount' => $donation,
            'payment' => $payment,
            'payment_display' => $payment ? ucfirst($payment) : '',
            // Present only when a card payment was actually captured. Drives the
            // Cancel & Refund button, which must never appear for cash or check.
            'paid_amount' => ( function() use ( $od ) {
                $a = Subsales_Orders::captured_digital_payment( $od );
                return $a ? number_format( floatval( $a['total_amount'] ), 2, '.', '' ) : '';
            } )(),
            'edited' => $edited,
            'deleted' => isset( $r['deleted'] ) && intval( $r['deleted'] ) === 1,
            'tallied' => $tallied,
            'tallied_at' => $tallied_at,
            'tallied_by' => $tallied_by,
            // map of configured product id => quantity for this order
            'products_map' => $products_map
        );
    }

    $response = array(
        'orders' => $orders,
        'totals' => $totals,
        'filtered_totals' => $filtered_totals,
        'season_id' => $season_id,
        'total_count' => $count,
        'page' => $page,
        'pages' => $pages,
        'page_size' => $page_size,
    );

    wp_send_json_success( $response );
}

// AJAX endpoint to run migration helper from the admin UI (runs under current user, requires manage_options)
/* Migration AJAX handler removed per request. Migration tools (if any) should be removed separately. */

// AJAX endpoint to run initialization from the onboarding wizard
add_action( 'wp_ajax_subsales_run_init', 'order_sync_run_init_ajax' );
function order_sync_run_init_ajax() {
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_send_json_error( 'Insufficient permissions' );
    }
    check_ajax_referer( 'subsales_init_nonce', 'nonce' );

    global $wpdb;

    // Basic inputs
    $branding = isset( $_POST['branding'] ) ? sanitize_text_field( $_POST['branding'] ) : '';
    $portal_slug = isset( $_POST['portal_slug'] ) ? sanitize_text_field( $_POST['portal_slug'] ) : 'subsales-portal';
    $maps_key = isset( $_POST['maps_key'] ) ? sanitize_text_field( $_POST['maps_key'] ) : '';

    // products arrays
    $product_names = isset( $_POST['product_name'] ) ? (array) $_POST['product_name'] : array();
    $product_prices = isset( $_POST['product_price'] ) ? (array) $_POST['product_price'] : array();
    $product_vis = isset( $_POST['product_visible'] ) ? (array) $_POST['product_visible'] : array();

    // team
    $team_name = isset( $_POST['team_name'] ) ? subsales_sanitize_team_name( $_POST['team_name'] ) : '';
    $team_code = isset( $_POST['team_code'] ) ? subsales_sanitize_team_code( $_POST['team_code'] ) : '';

    // Create DB tables
    try {
        order_sync_create_table();
    } catch ( Exception $e ) {
        // non-fatal
    }

    // Save basic options
    if ( ! empty( $branding ) ) update_option( 'subsales_branding', $branding );
    update_option( 'order_sync_portal_slug', $portal_slug );
    if ( ! empty( $maps_key ) ) update_option( 'order_sync_google_maps_api_key', $maps_key );
    
    // Save ZIP codes if provided
    $zip_codes = isset( $_POST['zip_codes'] ) ? sanitize_text_field( $_POST['zip_codes'] ) : '';
    if ( ! empty( $zip_codes ) ) {
        // Convert comma-separated string to array
        $zip_array = array_map( 'trim', explode( ',', $zip_codes ) );
        $zip_array = array_filter( $zip_array ); // Remove empty values
        update_option( 'subsales_served_zips', $zip_array );
    }

    // Products
    $products = array();
    for ( $i = 0; $i < min( 10, count( $product_names ) ); $i++ ) {
        $name = sanitize_text_field( $product_names[ $i ] );
        if ( empty( $name ) ) continue;
        $price_raw = isset( $product_prices[ $i ] ) ? $product_prices[ $i ] : '0';
        $price = floatval( preg_replace( '/[^0-9.\-]/', '', $price_raw ) );
        $id = sanitize_title( $name ); if ( empty( $id ) ) $id = 'p' . time() . $i;
        $visible = in_array( (string) $i, $product_vis, true ) || in_array( $id, $product_vis, true ) || true;
        $products[] = array( 'id' => $id, 'name' => $name, 'price' => number_format( $price, 2, '.', '' ), 'visible' => $visible ? 1 : 0 );
    }
    if ( ! empty( $products ) ) update_option( 'order_sync_products', wp_json_encode( $products ) );

    // Ensure portal page
    order_sync_ensure_pwa_page( $portal_slug );

    // Create sample team if requested
    $team_id = null;
    if ( ! empty( $team_name ) && ! empty( $team_code ) ) {
        // If team exists, get its ID; otherwise create it
        $existing = $wpdb->get_row( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}ss_teams WHERE name = %s", $team_name ), ARRAY_A );
        if ( $existing ) {
            $team_id = $existing['id'];
        } else {
            $result = order_sync_add_team( $team_name, $team_code, 'Created by setup wizard' );
            if ( $result ) {
                $team_id = $wpdb->insert_id;
            }
        }
    }

    // Create user if requested and assign to team
    $user_name = isset( $_POST['user_name'] ) ? subsales_sanitize_user_name( $_POST['user_name'] ) : '';
    $user_phone = isset( $_POST['user_phone'] ) ? sanitize_text_field( $_POST['user_phone'] ) : '';
    $user_email = isset( $_POST['user_email'] ) ? sanitize_email( $_POST['user_email'] ) : '';
    
    if ( ! empty( $user_name ) && ! empty( $user_phone ) && $team_id ) {
        // Normalize phone to 10 digits
        $phone_normalized = preg_replace( '/[^0-9]/', '', $user_phone );
        if ( strlen( $phone_normalized ) === 11 && substr( $phone_normalized, 0, 1 ) === '1' ) {
            $phone_normalized = substr( $phone_normalized, 1 );
        }
        
        if ( strlen( $phone_normalized ) === 10 ) {
            // Create user
            $user_insert = $wpdb->insert(
                $wpdb->prefix . 'ss_team_members',
                array(
                    'team_id' => 0,  // Will use junction table for team assignment
                    'name' => $user_name,
                    'email' => $user_email ?: '',
                    'phone' => $phone_normalized,
                    'status' => 'active'
                ),
                array( '%d', '%s', '%s', '%s', '%s' )
            );
            
            if ( $user_insert ) {
                $user_id = $wpdb->insert_id;
                // Assign user to team via junction table
                $wpdb->insert(
                    $wpdb->prefix . 'ss_user_teams',
                    array(
                        'user_id' => $user_id,
                        'team_id' => $team_id
                    ),
                    array( '%d', '%d' )
                );
            }
        }
    }
    
    // Set default login mode to 'user'
    update_option( 'order_sync_login_mode', 'user' );

    wp_send_json_success( array( 'message' => 'Initialization completed' ) );
}

// Admin-post handler: export orders CSV
add_action( 'admin_post_subsales_export_orders', 'order_sync_admin_export_orders' );
function order_sync_admin_export_orders() {
    if ( ! current_user_can( 'manage_options' ) ) wp_die( 'Insufficient permissions' );
    check_admin_referer( 'subsales_export_nonce' );
    global $wpdb;
    $table = $wpdb->prefix . 'ss_orders';
    $rows = $wpdb->get_results( "SELECT * FROM {$table} ORDER BY created_at DESC", ARRAY_A );

    header( 'Content-Type: text/csv; charset=utf-8' );
    header( 'Content-Disposition: attachment; filename=subsales-orders-' . date('Ymd_His') . '.csv' );
    $out = fopen( 'php://output', 'w' );
    // header
    fputcsv( $out, array( 'id','order_id','user_id','team_id','order_data','sync_status','created_at','updated_at' ) );
    foreach ( $rows as $r ) {
        fputcsv( $out, array( $r['id'], $r['order_id'], $r['user_id'], $r['team_id'], $r['order_data'], $r['sync_status'], $r['created_at'], $r['updated_at'] ) );
    }
    fclose( $out );
    exit;
}

// Handle administrative CSV export (no routing) - one row per normalized address with aggregated product counts
add_action( 'admin_post_subsales_generate_admin_csv', 'order_sync_handle_generate_admin_csv' );
function order_sync_handle_generate_admin_csv() {
    if ( ! current_user_can( 'manage_options' ) ) wp_die( 'Insufficient permissions' );
    if ( ! isset( $_POST['_wpnonce'] ) || ! wp_verify_nonce( $_POST['_wpnonce'], 'subsales_generate_admin_csv' ) ) wp_die( 'Invalid nonce' );

    global $wpdb;
    $table = $wpdb->prefix . 'ss_orders';
    $delivery_date = isset( $_POST['delivery_date'] ) ? sanitize_text_field( $_POST['delivery_date'] ) : '';
    if ( ! empty( $delivery_date ) ) {
        $start_dt = $delivery_date . ' 00:00:00';
        $end_dt = $delivery_date . ' 23:59:59';
        $rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE created_at >= %s AND created_at <= %s AND deleted = 0 AND season_id = %d ORDER BY id ASC", $start_dt, $end_dt, Subsales_Database::current_season_id() ), ARRAY_A );
    } else {
        // This season only - it used to export every order ever taken.
        $rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE deleted = 0 AND season_id = %d ORDER BY id ASC", Subsales_Database::current_season_id() ), ARRAY_A );
    }

    $configured_products = order_sync_get_products_config();

    // group by normalized address
    $by_address = array();
    foreach ( $rows as $r ) {
        $od = json_decode( $r['order_data'], true );
        if ( ! is_array( $od ) ) $od = array();
        $products_map = array();
        foreach ( $configured_products as $pconf ) { $products_map[ $pconf['id'] ] = 0; }

        if ( isset( $od['products'] ) && is_array( $od['products'] ) ) {
            foreach ( $od['products'] as $pr ) {
                $qty = isset( $pr['qty'] ) ? intval( $pr['qty'] ) : 0;
                $pid = isset( $pr['id'] ) ? $pr['id'] : null;
                if ( $qty > 0 && $pid ) {
                    if ( ! isset( $products_map[ $pid ] ) ) $products_map[ $pid ] = 0;
                    $products_map[ $pid ] += $qty;
                }
            }
        } else {
            foreach ( $configured_products as $p ) {
                $pid = $p['id'];
                $labels = array( $pid . 'Qty', $pid . '_qty', $pid );
                foreach ( $labels as $k ) {
                    if ( isset( $od[ $k ] ) ) {
                        $q = intval( $od[ $k ] );
                        if ( $q > 0 ) { if ( ! isset( $products_map[ $pid ] ) ) $products_map[ $pid ] = 0; $products_map[ $pid ] += $q; }
                        break;
                    }
                }
            }
        }

        $total_qty = array_sum( array_values( $products_map ) );
        if ( $total_qty <= 0 ) continue; // skip donations/empty

        $address_raw = isset( $od['address'] ) ? $od['address'] : ( isset( $od['formatted_address'] ) ? $od['formatted_address'] : '' );
        $addr_norm = order_sync_normalize_address( $address_raw );
        if ( empty( $addr_norm ) ) continue;

        // Get seller name - if not in order data, look up by user_id
        $seller = isset( $od['entered_by_name'] ) ? $od['entered_by_name'] : ( isset( $od['seller'] ) ? $od['seller'] : ( isset( $od['user'] ) ? $od['user'] : '' ) );
        if ( empty( $seller ) && ! empty( $r['user_id'] ) ) {
            $member = $wpdb->get_row( $wpdb->prepare( "SELECT name FROM {$wpdb->prefix}ss_team_members WHERE id = %d", intval( $r['user_id'] ) ) );
            $seller = $member ? $member->name : 'Unknown (ID: ' . $r['user_id'] . ')';
        }
        $customer = isset( $od['customerName'] ) ? $od['customerName'] : ( isset( $od['customer'] ) ? $od['customer'] : ( isset( $od['name'] ) ? $od['name'] : '' ) );
        $phone = isset( $od['cellNumber'] ) ? $od['cellNumber'] : ( isset( $od['cell'] ) ? $od['cell'] : ( isset( $od['phone'] ) ? $od['phone'] : '' ) );

        if ( ! isset( $by_address[ $addr_norm ] ) ) $by_address[ $addr_norm ] = array( 'address_raw' => $address_raw, 'products' => array(), 'order_ids' => array(), 'customer' => $customer, 'phone' => $phone, 'seller' => $seller );
        foreach ( $products_map as $pid => $q ) { if ( ! isset( $by_address[ $addr_norm ]['products'][ $pid ] ) ) $by_address[ $addr_norm ]['products'][ $pid ] = 0; $by_address[ $addr_norm ]['products'][ $pid ] += intval( $q ); }
        $by_address[ $addr_norm ]['order_ids'][] = $r['order_id'];
    }

    if ( empty( $by_address ) ) {
        $msg = rawurlencode( 'No valid product orders found for ' . $delivery_date );
        wp_safe_redirect( admin_url( 'admin.php?page=subsales-delivery&subsales_delivery_result=' . $msg ) );
        exit;
    }

    // Stream CSV
    $filename = 'administrative_delivery_' . ( $delivery_date ? $delivery_date : 'all' ) . '_' . date('Ymd_His') . '.csv';
    header( 'Content-Type: text/csv; charset=utf-8' );
    header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
    $out = fopen( 'php://output', 'w' );
    $headers = array( 'Address' );
    foreach ( $configured_products as $pcol ) { $headers[] = $pcol['name']; }
    $headers = array_merge( $headers, array( 'Customer Name', 'Phone', 'Seller', 'Order IDs' ) );
    fputcsv( $out, $headers );

    foreach ( $by_address as $addr_norm => $g ) {
        $row = array();
        $row[] = $g['address_raw'];
        foreach ( $configured_products as $pcol ) { $pid = $pcol['id']; $row[] = isset( $g['products'][ $pid ] ) ? intval( $g['products'][ $pid ] ) : 0; }
        $row[] = $g['customer'];
        $row[] = $g['phone'];
        $row[] = $g['seller'];
        $row[] = implode('|', $g['order_ids']);
        fputcsv( $out, $row );
    }
    fclose( $out );
    exit;
}

// XLSX (printable workbook) generation — try PhpSpreadsheet and fall back to CSV
add_action( 'admin_post_subsales_generate_delivery_xlsx', 'order_sync_handle_generate_delivery_xlsx' );
function order_sync_handle_generate_delivery_xlsx() {
    if ( ! current_user_can( 'manage_options' ) ) wp_die( 'Insufficient permissions' );
    if ( ! isset( $_POST['_wpnonce_xlsx'] ) || ! wp_verify_nonce( $_POST['_wpnonce_xlsx'], 'subsales_generate_delivery_xlsx' ) ) wp_die( 'Invalid nonce' );

    global $wpdb;
    $table = $wpdb->prefix . 'ss_orders';

    $delivery_date = isset( $_POST['delivery_date'] ) ? sanitize_text_field( $_POST['delivery_date'] ) : '';
    $start_address = isset( $_POST['start_address'] ) ? sanitize_text_field( $_POST['start_address'] ) : '';
    update_option( 'order_sync_delivery_start_address', $start_address );
    $driver_count = isset( $_POST['driver_count'] ) ? max(1, intval( $_POST['driver_count'] )) : 2;
    if ( ! empty( $delivery_date ) ) {
        $start_dt = $delivery_date . ' 00:00:00';
        $end_dt = $delivery_date . ' 23:59:59';
        $rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE created_at >= %s AND created_at <= %s AND deleted = 0 ORDER BY id ASC", $start_dt, $end_dt ), ARRAY_A );
    } else {
        $rows = $wpdb->get_results( "SELECT * FROM {$table} WHERE deleted = 0 ORDER BY id ASC", ARRAY_A );
    }

    $configured_products = order_sync_get_products_config();

    // Build orders grouped by normalized address (reusing CSV logic)
    $by_address = array();
    foreach ( $rows as $r ) {
        $od = json_decode( $r['order_data'], true );
        if ( ! is_array( $od ) ) $od = array();
        $products_map = array();
        foreach ( $configured_products as $pconf ) { $products_map[ $pconf['id'] ] = 0; }
        if ( isset( $od['products'] ) && is_array( $od['products'] ) ) {
            foreach ( $od['products'] as $pr ) {
                $qty = isset( $pr['qty'] ) ? intval( $pr['qty'] ) : 0;
                $pid = isset( $pr['id'] ) ? $pr['id'] : null;
                if ( $qty > 0 && $pid ) {
                    if ( ! isset( $products_map[ $pid ] ) ) $products_map[ $pid ] = 0;
                    $products_map[ $pid ] += $qty;
                }
            }
        } else {
            foreach ( $configured_products as $p ) {
                $pid = $p['id'];
                $labels = array( $pid . 'Qty', $pid . '_qty', $pid );
                foreach ( $labels as $k ) {
                    if ( isset( $od[ $k ] ) ) {
                        $q = intval( $od[ $k ] );
                        if ( $q > 0 ) {
                            if ( ! isset( $products_map[ $pid ] ) ) $products_map[ $pid ] = 0;
                            $products_map[ $pid ] += $q;
                        }
                        break;
                    }
                }
            }
        }
        $total_qty = array_sum( array_values( $products_map ) );
        if ( $total_qty <= 0 ) continue;
        $address_raw = isset( $od['address'] ) ? $od['address'] : ( isset( $od['formatted_address'] ) ? $od['formatted_address'] : '' );
        $addr_norm = order_sync_normalize_address( $address_raw );
        if ( empty( $addr_norm ) ) continue;
        $team_name = '';
        if ( ! empty( $r['team_id'] ) ) {
            $t = $wpdb->get_row( $wpdb->prepare( "SELECT name FROM {$wpdb->prefix}ss_teams WHERE id = %d", intval( $r['team_id'] ) ) );
            $team_name = $t ? $t->name : '';
        }
        // Get seller name - if not in order data, look up by user_id
        $seller = isset( $od['entered_by_name'] ) ? $od['entered_by_name'] : ( isset( $od['seller'] ) ? $od['seller'] : ( isset( $od['user'] ) ? $od['user'] : '' ) );
        if ( empty( $seller ) && ! empty( $r['user_id'] ) ) {
            $member = $wpdb->get_row( $wpdb->prepare( "SELECT name FROM {$wpdb->prefix}ss_team_members WHERE id = %d", intval( $r['user_id'] ) ) );
            $seller = $member ? $member->name : 'Unknown (ID: ' . $r['user_id'] . ')';
        }
        $customer = isset( $od['customerName'] ) ? $od['customerName'] : ( isset( $od['customer'] ) ? $od['customer'] : ( isset( $od['name'] ) ? $od['name'] : '' ) );
        $phone = isset( $od['cellNumber'] ) ? $od['cellNumber'] : ( isset( $od['cell'] ) ? $od['cell'] : ( isset( $od['phone'] ) ? $od['phone'] : '' ) );

        $entry = array(
            'order_id' => $r['order_id'],
            'team' => $team_name,
            'seller' => $seller,
            'address_raw' => $address_raw,
            'address_norm' => $addr_norm,
            'products_map' => $products_map,
            'customer' => $customer,
            'phone' => $phone,
            'total_qty' => $total_qty,
        );

        if ( ! isset( $by_address[ $addr_norm ] ) ) {
            $by_address[ $addr_norm ] = array( 'address_raw' => $address_raw, 'orders' => array() );
        }
        $by_address[ $addr_norm ]['orders'][] = $entry;
    }

    if ( empty( $by_address ) ) {
        $msg = rawurlencode( 'No valid product orders found for ' . $delivery_date );
        wp_safe_redirect( admin_url( 'admin.php?page=subsales-delivery&subsales_delivery_result=' . $msg ) );
        exit;
    }

    $manifest_rows = array();
    foreach ( $by_address as $addr_norm => $group ) {
        $combined_products = array();
        foreach ( $configured_products as $p ) { $combined_products[ $p['id'] ] = 0; }
        $order_ids = array();
        $team = '';
        $seller = '';
        $customer = '';
        $phone = '';
        foreach ( $group['orders'] as $o ) {
            $order_ids[] = $o['order_id'];
            foreach ( $o['products_map'] as $pid => $q ) { if ( ! isset( $combined_products[ $pid ] ) ) $combined_products[ $pid ] = 0; $combined_products[ $pid ] += intval( $q ); }
            if ( empty( $team ) && ! empty( $o['team'] ) ) $team = $o['team'];
            if ( empty( $seller ) && ! empty( $o['seller'] ) ) $seller = $o['seller'];
            if ( empty( $customer ) && ! empty( $o['customer'] ) ) $customer = $o['customer'];
            if ( empty( $phone ) && ! empty( $o['phone'] ) ) $phone = $o['phone'];
        }
        $manifest_rows[] = array(
            'address_raw' => $group['address_raw'],
            'address_norm' => $addr_norm,
            'products_map' => $combined_products,
            'order_ids' => $order_ids,
            'team' => $team,
            'seller' => $seller,
            'customer' => $customer,
            'phone' => $phone,
        );
    }

    // Assign drivers
    $drivers = array(); $driver_counts = array();
    for ( $i = 1; $i <= $driver_count; $i++ ) { $drivers[ $i ] = array(); $driver_counts[ $i ] = 0; }
    usort( $manifest_rows, function( $a, $b ) {
        $ca = isset( $a['order_ids'] ) ? count( $a['order_ids'] ) : 0;
        $cb = isset( $b['order_ids'] ) ? count( $b['order_ids'] ) : 0;
        return $cb - $ca;
    } );
    foreach ( $manifest_rows as $mr ) {
        $count_here = isset( $mr['order_ids'] ) ? count( $mr['order_ids'] ) : 1;
        $min_driver = null; $min_count = null;
        foreach ( $driver_counts as $dnum => $cnt ) { if ( $min_driver === null || $cnt < $min_count ) { $min_driver = $dnum; $min_count = $cnt; } }
        $drivers[ $min_driver ][] = $mr;
        $driver_counts[ $min_driver ] += $count_here;
    }

    // If PhpSpreadsheet available, generate XLSX with one sheet per driver, formatted for printing
    if ( class_exists( '\PhpOffice\PhpSpreadsheet\Spreadsheet' ) ) {
        try {
            $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
            $sheetIndex = 0;
            foreach ( $drivers as $dnum => $drows ) {
                if ( $sheetIndex > 0 ) $spreadsheet->createSheet();
                $sheet = $spreadsheet->setActiveSheetIndex( $sheetIndex );
                $title = 'Driver ' . $dnum;
                // Excel sheet title max length 31
                $sheet->setTitle( substr( $title, 0, 31 ) );

                // Build header columns: Address, <products...>, Customer Name, Phone, Seller
                $columns = array( 'Address' );
                foreach ( $configured_products as $pcol ) { $columns[] = $pcol['name']; }
                $columns = array_merge( $columns, array( 'Customer Name', 'Phone', 'Seller' ) );
                $colCount = count( $columns );

                // Merge top row for driver/title
                $lastColLetter = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex( $colCount );
                $sheet->mergeCells( 'A1:' . $lastColLetter . '1' );
                $sheet->setCellValue( 'A1', 'Driver ' . $dnum . ( $delivery_date ? ' — ' . $delivery_date : '' ) );

                // Header labels on row 2
                $r = 2; $c = 1;
                foreach ( $columns as $col ) {
                    $cell = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex( $c ) . $r;
                    $sheet->setCellValue( $cell, $col );
                    $c++;
                }

                // Data rows starting at row 3
                $rowNum = 3;
                foreach ( $drows as $rdata ) {
                    $c = 1;
                    $sheet->setCellValue( \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex( $c ) . $rowNum, $rdata['address_raw'] ); $c++;
                    foreach ( $configured_products as $pcol ) {
                        $pid = $pcol['id'];
                        $sheet->setCellValue( \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex( $c ) . $rowNum, isset( $rdata['products_map'][ $pid ] ) ? intval( $rdata['products_map'][ $pid ] ) : 0 ); $c++;
                    }
                    $sheet->setCellValue( \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex( $c ) . $rowNum, $rdata['customer'] ); $c++;
                    $sheet->setCellValue( \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex( $c ) . $rowNum, $rdata['phone'] ); $c++;
                    $sheet->setCellValue( \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex( $c ) . $rowNum, $rdata['seller'] );
                    $rowNum++;
                }

                // Totals row
                $totalsRow = $rowNum;
                $c = 1;
                $sheet->setCellValue( \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex( $c ) . $totalsRow, 'Totals' ); $c++;
                $startDataRow = 3;
                $endDataRow = $rowNum - 1;
                foreach ( $configured_products as $pcol ) {
                    $colLetter = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex( $c );
                    if ( $endDataRow >= $startDataRow ) {
                        $sheet->setCellValue( $colLetter . $totalsRow, "=SUM({$colLetter}{$startDataRow}:{$colLetter}{$endDataRow})" );
                    } else {
                        $sheet->setCellValue( $colLetter . $totalsRow, 0 );
                    }
                    $c++;
                }

                // Column widths: Address wider, product columns moderate, others wider
                $sheet->getColumnDimension( 'A' )->setWidth( 50 );
                $colIndex = 2;
                foreach ( $configured_products as $pcol ) {
                    $colLetter = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex( $colIndex );
                    $sheet->getColumnDimension( $colLetter )->setWidth( 14 );
                    $colIndex++;
                }
                    $sheet->getColumnDimension( \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex( $colIndex ) )->setWidth( 28 ); $colIndex++;
                $sheet->getColumnDimension( \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex( $colIndex ) )->setWidth( 18 ); $colIndex++;
                $sheet->getColumnDimension( \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex( $colIndex ) )->setWidth( 22 );

                // Page setup: landscape, fit to width
                $sheet->getPageSetup()->setOrientation( \PhpOffice\PhpSpreadsheet\Worksheet\PageSetup::ORIENTATION_LANDSCAPE );
                $sheet->getPageSetup()->setPaperSize( \PhpOffice\PhpSpreadsheet\Worksheet\PageSetup::PAPERSIZE_LETTER );
                $sheet->getPageSetup()->setFitToPage( true );
                $sheet->getPageSetup()->setFitToWidth( 1 );
                $sheet->getPageSetup()->setFitToHeight( 0 );
                $sheet->getPageSetup()->setHorizontalCentered( true );

                // Styling: bold for title and headers
                $sheet->getStyle( 'A1:' . $lastColLetter . '2' )->getFont()->setBold( true );

                $sheetIndex++;
            }

            // send workbook
            $spreadsheet->setActiveSheetIndex( 0 );
            $filename = 'delivery_manifest_' . ( $delivery_date ? $delivery_date : 'all' ) . '_' . date('Ymd_His') . '.xlsx';
            header( 'Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' );
            header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
            $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx( $spreadsheet );
            $writer->save( 'php://output' );
            exit;
        } catch ( Exception $e ) {
            // fall through to CSV fallback
        }
    }

    // Fallback: stream CSV (same format as existing CSV export)
    $filename = 'delivery_manifest_' . ( $delivery_date ? $delivery_date : 'all' ) . '_' . date('Ymd_His') . '.csv';
    header( 'Content-Type: text/csv; charset=utf-8' );
    header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
    $out = fopen( 'php://output', 'w' );
    $headers = array( 'Driver', 'Address' );
    foreach ( $configured_products as $pcol ) { $headers[] = $pcol['name']; }
    $headers = array_merge( $headers, array( 'Customer Name', 'Phone', 'Seller' ) );
    fputcsv( $out, $headers );
    foreach ( $drivers as $dnum => $drows ) {
        foreach ( $drows as $r ) {
            $row = array();
            $row[] = $dnum;
            $row[] = $r['address_raw'];
            foreach ( $configured_products as $pcol ) { $pid = $pcol['id']; $row[] = isset( $r['products_map'][ $pid ] ) ? intval( $r['products_map'][ $pid ] ) : 0; }
            $row[] = $r['customer'];
            $row[] = $r['phone'];
            $row[] = $r['seller'];
            fputcsv( $out, $row );
        }
    }
    fclose( $out );
    exit;
}

// ============================================================================
// BACKWARD COMPATIBILITY: Legacy delivery functions
// New code should use Subsales_Delivery class methods directly
// ============================================================================

// ============================================================================
// END BACKWARD COMPATIBILITY
// ============================================================================

// Admin-post handler: export settings CSV (key,value)
add_action( 'admin_post_subsales_export_settings', 'order_sync_admin_export_settings' );
function order_sync_admin_export_settings() {
    if ( ! current_user_can( 'manage_options' ) ) wp_die( 'Insufficient permissions' );
    check_admin_referer( 'subsales_export_nonce' );
    $keys = array(
        'order_sync_portal_slug','order_sync_google_maps_api_key','subsales_branding','order_sync_products',
        'order_sync_primary_color','order_sync_style_variant','order_sync_interval','order_sync_session_duration',
        'order_sync_login_mode','subsales_header_image','subsales_served_zipcodes','subsales_delete_on_uninstall'
    );
    header( 'Content-Type: text/csv; charset=utf-8' );
    header( 'Content-Disposition: attachment; filename=subsales-settings-' . date('Ymd_His') . '.csv' );
    $out = fopen( 'php://output', 'w' );
    fputcsv( $out, array( 'option_key','option_value' ) );
    foreach ( $keys as $k ) {
        $v = get_option( $k );
        if ( is_array( $v ) || is_object( $v ) ) $v = wp_json_encode( $v );
        fputcsv( $out, array( $k, $v ) );
    }
    fclose( $out );
    exit;
}

// Export teams CSV
add_action( 'admin_post_subsales_export_teams', 'subsales_export_teams_csv' );
function subsales_export_teams_csv() {
    if ( ! current_user_can( 'manage_options' ) ) wp_die( 'Insufficient permissions' );
    check_admin_referer( 'subsales_export_nonce' );
    global $wpdb;
    $table = $wpdb->prefix . 'ss_teams';
    $rows = $wpdb->get_results( "SELECT * FROM {$table} ORDER BY id ASC", ARRAY_A );

    header( 'Content-Type: text/csv; charset=utf-8' );
    header( 'Content-Disposition: attachment; filename=subsales-teams-' . date('Ymd_His') . '.csv' );
    $out = fopen( 'php://output', 'w' );
    fputcsv( $out, array( 'id','team_name','access_code','created_at' ) );
    foreach ( $rows as $r ) {
        fputcsv( $out, array( $r['id'], $r['team_name'], $r['access_code'], $r['created_at'] ) );
    }
    fclose( $out );
    exit;
}

// Export team members CSV
add_action( 'admin_post_subsales_export_members', 'subsales_export_members_csv' );
function subsales_export_members_csv() {
    if ( ! current_user_can( 'manage_options' ) ) wp_die( 'Insufficient permissions' );
    check_admin_referer( 'subsales_export_nonce' );
    global $wpdb;
    $table = $wpdb->prefix . 'ss_team_members';
    $user_teams_table = $wpdb->prefix . 'ss_user_teams';
    
    // Get all members with their team assignments
    $rows = $wpdb->get_results( "
        SELECT m.*, GROUP_CONCAT(ut.team_id) as team_ids
        FROM {$table} m
        LEFT JOIN {$user_teams_table} ut ON m.id = ut.user_id
        GROUP BY m.id
        ORDER BY m.id ASC
    ", ARRAY_A );

    header( 'Content-Type: text/csv; charset=utf-8' );
    header( 'Content-Disposition: attachment; filename=subsales-members-' . date('Ymd_His') . '.csv' );
    $out = fopen( 'php://output', 'w' );
    fputcsv( $out, array( 'id','name','phone','email','team_ids','created_at' ) );
    foreach ( $rows as $r ) {
        fputcsv( $out, array( $r['id'], $r['name'], $r['phone'], $r['email'] ?? '', $r['team_ids'] ?? '', $r['created_at'] ) );
    }
    fclose( $out );
    exit;
}

// Export addresses CSV
add_action( 'admin_post_subsales_export_addresses', 'subsales_export_addresses_csv' );
function subsales_export_addresses_csv() {
    if ( ! current_user_can( 'manage_options' ) ) wp_die( 'Insufficient permissions' );
    check_admin_referer( 'subsales_export_nonce' );
    global $wpdb;
    $table = $wpdb->prefix . 'ss_addresses';
    $rows = $wpdb->get_results( "SELECT * FROM {$table} ORDER BY id ASC LIMIT 50000", ARRAY_A );

    header( 'Content-Type: text/csv; charset=utf-8' );
    header( 'Content-Disposition: attachment; filename=subsales-addresses-' . date('Ymd_His') . '.csv' );
    $out = fopen( 'php://output', 'w' );
    fputcsv( $out, array( 'id','address','city','state','zip','lat','lng','source','created_at' ) );
    foreach ( $rows as $r ) {
        fputcsv( $out, array( 
            $r['id'], 
            $r['address'] ?? '', 
            $r['city'] ?? '', 
            $r['state'] ?? '', 
            $r['zip'] ?? '', 
            $r['lat'] ?? '', 
            $r['lng'] ?? '', 
            $r['source'] ?? '', 
            $r['created_at'] ?? ''
        ) );
    }
    fclose( $out );
    exit;
}

/**
 * Build team sales report data
 * Used by both the admin reports page and the CSV export handler.
 * 
 * @param string $points_mode 'dollar' or 'order'
 * @param float $points_denomination Multiplier for points calculation
 * @param string $points_distribution 'individual' or 'team'
 * @param int $donation_bonus_enabled 1 or 0
 * @param float $donation_percentage Percentage of donations to add as bonus points
 * @param string $donation_distribution 'individual' or 'team'
 * @return array Report data rows
 * @since 2.2.1
 */
// Export team sales report CSV
add_action( 'admin_post_subsales_export_team_sales_report', 'subsales_export_team_sales_report_csv' );
function subsales_export_team_sales_report_csv() {
    if ( ! current_user_can( 'manage_options' ) ) wp_die( 'Insufficient permissions' );
    check_admin_referer( 'subsales_export_report', '_wpnonce' );
    
    // Get points calculation settings
    $points_mode = get_option( 'subsales_points_mode', 'product' );
    $points_denomination = floatval( get_option( 'subsales_points_denomination', 1.0 ) );
    $points_distribution = get_option( 'subsales_points_distribution', 'individual' );
    $donation_bonus_enabled = get_option( 'subsales_donation_bonus_enabled', 0 );
    $donation_percentage = floatval( get_option( 'subsales_donation_percentage', 50.0 ) );
    $donation_distribution = get_option( 'subsales_donation_distribution', 'team' );
    
    // Build report data
    // Same call the on-screen report makes (admin/reports-page.php), so the CSV
    // and the screen can no longer diverge - they used to run two different
    // implementations, only one of which was season-scoped.
    $season_id = isset( $_GET['season_id'] ) ? intval( $_GET['season_id'] ) : Subsales_Database::current_season_id();
    $org       = get_option( 'subsales_branding', 'Subsales' );

    $report_data = Subsales_Points_Calculator::build_report( 
        $points_mode, 
        $points_denomination, 
        $points_distribution,
        $donation_bonus_enabled,
        $donation_percentage,
        $donation_distribution,
        $season_id
    );

    $date     = date( 'n-j-y' );
    $filename = sanitize_file_name( str_replace( ' ', '', $org ) . 'PointsReport' . $date . '.csv' );
    
    // Set headers for CSV download
    header( 'Content-Type: text/csv; charset=utf-8' );
    header( 'Content-Disposition: attachment; filename=' . $filename );
    
    // Open output stream
    $output = fopen( 'php://output', 'w' );
    
    // The same breakdown the screen shows. Exporting points alone stripped out
    // exactly the columns that explain how a total was reached.
    fputcsv( $output, array( 'Date', 'Team', 'Person', 'Items', 'Sales', 'Donations', 'Orders', 'Points', 'Note' ) );

    foreach ( $report_data as $row ) {
        fputcsv( $output, array(
            $row['date'],
            $row['team_name'],
            $row['person_name'],
            intval( $row['product_quantity'] ),
            number_format( $row['sale_value'], 2, '.', '' ),
            number_format( $row['total_donations'], 2, '.', '' ),
            intval( $row['order_count'] ),
            number_format( $row['points'], 2, '.', '' ),
            empty( $row['off_roster'] ) ? '' : 'Not signed up for this team that day',
        ) );
    }
    
    fclose( $output );
    exit;
}

// ============================================================

// AJAX endpoint to validate a Google Maps API key from admin UI
add_action( 'wp_ajax_subsales_test_maps_key', 'order_sync_test_maps_key_ajax' );
function order_sync_test_maps_key_ajax() {
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_send_json_error( 'Insufficient permissions' );
    }
    check_ajax_referer( 'subsales_test_maps_key', 'nonce' );

    $key = isset( $_POST['key'] ) ? sanitize_text_field( $_POST['key'] ) : '';
    if ( empty( $key ) ) {
        // fall back to stored option
        $key = get_option( 'order_sync_google_maps_api_key', '' );
    }
    if ( empty( $key ) ) {
        wp_send_json_error( 'No API key provided' );
    }

    // Perform a lightweight Geocoding API request to validate the key
    $test_address = '1600 Amphitheatre Parkway, Mountain View, CA';
    $url = add_query_arg( array( 'address' => urlencode( $test_address ), 'key' => $key ), 'https://maps.googleapis.com/maps/api/geocode/json' );
    // Use wp_remote_get with a short timeout
    $resp = wp_remote_get( $url, array( 'timeout' => 10 ) );
    if ( is_wp_error( $resp ) ) {
        wp_send_json_error( 'Request error: ' . $resp->get_error_message() );
    }
    $code = wp_remote_retrieve_response_code( $resp );
    $body = wp_remote_retrieve_body( $resp );
    $json = json_decode( $body, true );
    if ( ! is_array( $json ) ) {
        wp_send_json_error( 'Invalid response from Google Maps API (HTTP ' . $code . ')' );
    }
    // Interpret response
    $status = isset( $json['status'] ) ? $json['status'] : 'UNKNOWN';
    $message = '';
    if ( isset( $json['error_message'] ) ) $message = $json['error_message'];
    if ( $status === 'OK' || $status === 'ZERO_RESULTS' ) {
        $first = isset( $json['results'][0]['formatted_address'] ) ? $json['results'][0]['formatted_address'] : '';
        wp_send_json_success( array( 'status' => $status, 'message' => $message, 'first_result' => $first, 'raw' => $json ) );
    }
    // Common errors: REQUEST_DENIED (invalid key/permissions), OVER_QUERY_LIMIT, etc.
    wp_send_json_error( array( 'status' => $status, 'message' => $message, 'raw' => $json ) );
}
// Permission callback
/**
 * Backward compatibility wrapper for permission check
 * Delegates to Subsales_REST_API::check_permissions()
 * 
 * @deprecated Use Subsales_REST_API::check_permissions() instead
 */
function order_sync_check_permissions( WP_REST_Request $request ) {
    return Subsales_REST_API::check_permissions( $request );
}

// Orders REST callbacks (get_orders, get_order_by_id, create_order, update_order, delete_order)
// Server time endpoint: returns current date and timestamp in site timezone plus GMT offset
function order_manager_get_server_time( WP_REST_Request $request ) {
    $ts = current_time( 'timestamp' );
    $date = date( 'Y-m-d', $ts );
    $gmt_offset = floatval( get_option( 'gmt_offset', 0 ) );
    return new WP_REST_Response( array( 'server_date' => $date, 'server_timestamp' => $ts, 'gmt_offset' => $gmt_offset ), 200 );
}

/**
 * Teams & User Management Functions (Backward Compatibility Wrappers)
 * All team/user functionality now handled by Subsales_Teams class
 */

/**
 * Get application configuration
 * Returns config including login mode, sales mode, branding, and sensitive data (for authenticated requests)
 * 
 * @param WP_REST_Request $request REST request
 * @return WP_REST_Response Configuration object
 */
function get_app_config( WP_REST_Request $request ) {
    // Only expose sensitive values (like Google Maps key) when the request includes valid team headers
    $is_authenticated = false;
    try{
        $is_authenticated = order_sync_check_permissions( $request ) === true;
    }catch(Exception $e){ $is_authenticated = false; }

    $google_maps_api_key = $is_authenticated ? get_option( 'order_sync_google_maps_api_key', '' ) : '';
    $portal_slug = get_option( 'order_sync_portal_slug', 'subsales-portal' );
    $portal_url = esc_url_raw( home_url( '/' . $portal_slug . '/' ) );

    $branding = get_option( 'subsales_branding', 'Subsales' );
    $header_image_id = intval( get_option( 'subsales_header_image', 0 ) );
    $header_image_url = $header_image_id ? wp_get_attachment_url( $header_image_id ) : '';
    $sales_enabled = (bool) get_option( 'subsales_sales_enabled', 1 );

    $products = order_sync_get_products_config();
    
    // Get login mode - ALWAYS return this (not sensitive)
    $login_mode = get_option( 'order_sync_login_mode', 'legacy' );
    
    // Get sales mode (Team vs Individual) - ALWAYS return this (not sensitive)
    $sales_mode = get_option( 'subsales_sales_mode', 'legacy' );
    
    // Get debug logging status - ALWAYS return this (not sensitive, just a boolean)
    // This allows PWA to know whether to send logs before authentication
    //
    // A watch on one person or session counts too, not just the global switch.
    // The heartbeat already honoured it, but that is every 30 seconds and only
    // after one has been sent: a watch turned on while somebody's app was shut
    // never reached them at all, and even with the app open the first half
    // minute was lost - which is exactly when a location prompt happens. The
    // app asks for this config at startup, so honouring it here turns logging
    // on from the first moment.
    $cfg_session = isset( $_GET['session_id'] ) ? sanitize_text_field( wp_unslash( $_GET['session_id'] ) ) : '';
    $cfg_user    = isset( $_GET['user_id'] ) ? intval( $_GET['user_id'] ) : 0;
    $debug_logging_enabled = Subsales_Database::is_debug_watched( $cfg_session, $cfg_user );

    return new WP_REST_Response( array(
        'google_maps_api_key' => $google_maps_api_key,
        'app_version' => SUBSALES_VERSION,
        'portal_url' => $portal_url,
        'brandName' => $branding,
        'brandingImage' => $header_image_url,
        'styleVariant' => get_option( 'order_sync_style_variant', 'default' ),
        'primaryColor' => get_option( 'order_sync_primary_color', '#2d6cdf' ),
        'sessionDuration' => intval( get_option( 'order_sync_session_duration', 86400000 ) ),
        'individualSessionDuration' => intval( get_option( 'subsales_individual_session_duration', 1209600000 ) ),
        'authenticated' => $is_authenticated,
        'products' => $products,
        'loginMode' => $login_mode,
        'salesMode' => $sales_mode,
        'salesEnabled' => $sales_enabled,
        'debugLoggingEnabled' => $debug_logging_enabled,
        'digitalPaymentsEnabled' => (bool) get_option( 'subsales_digital_payments_enabled', false )
    ), 200 );
}

/**
 * PWA Functions (Backward Compatibility Wrappers)
 * All PWA functionality now handled by Subsales_PWA class
 */

// Wrapper functions maintained for backward compatibility
// These are intentionally left empty as the PWA class registers hooks directly
// during Subsales_PWA::init() which is called early in plugin bootstrap.
// The add_action and add_shortcode calls below are also removed since they're
// now handled by the class.

// Note: add_action() removed - now handled by Subsales_PWA::init()

// Note: add_shortcode() removed - now handled by Subsales_PWA::init()

function order_sync_ensure_pwa_page( $slug = 'subsales-portal' ) {
    return Subsales_PWA::ensure_pwa_page( $slug );
}

// Clear only plugin options/settings (preserves orders/tables)
function order_sync_clear_settings() {
    // Remove persisted plugin options so the plugin is fully reset
    $option_keys = array(
        'order_sync_pwa_page_id',
        'order_sync_google_maps_api_key',
        'order_sync_interval',
        'order_sync_portal_slug',
        'order_sync_products',
        'order_sync_session_duration',
        'order_sync_style_variant',
        'order_sync_primary_color',
        'order_sync_login_mode',
        'subsales_branding',
        'subsales_delete_on_uninstall',
        'subsales_header_image',
        'subsales_served_zipcodes'
    );

    foreach ( $option_keys as $ok ) {
        delete_option( $ok );
    }
}

function subsales_uninstall() {
    $delete = get_option( 'subsales_delete_on_uninstall', 0 );
    if ( ! $delete ) return;

    global $wpdb;
    $tables = array(
        $wpdb->prefix . 'ss_orders',
        $wpdb->prefix . 'ss_teams',
        $wpdb->prefix . 'ss_team_members',
        $wpdb->prefix . 'ss_user_teams',
        $wpdb->prefix . 'ss_addresses'
    );

    foreach ( $tables as $table ) {
        $exists = $wpdb->get_var( "SHOW TABLES LIKE '{$table}'" ) === $table;
        if ( $exists ) $wpdb->query( "DROP TABLE IF EXISTS {$table}" );
    }

    delete_option( 'order_sync_google_maps_api_key' );
    delete_option( 'order_sync_interval' );
    delete_option( 'order_sync_portal_slug' );
    delete_option( 'order_sync_pwa_page_id' );
    delete_option( 'subsales_delete_on_uninstall' );
}
register_uninstall_hook( __FILE__, 'subsales_uninstall' );

/**
 * Get plugin version from plugin header (preferred) or fallback to SUBSALES_VERSION.
 * Uses get_file_data when available; falls back to parsing the file header.
 */
function order_sync_get_plugin_version() {
    $file = __FILE__;
    // Try WP helper if available
    if ( ! function_exists( 'get_file_data' ) ) {
        if ( file_exists( ABSPATH . 'wp-admin/includes/plugin.php' ) ) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }
    }
    if ( function_exists( 'get_file_data' ) ) {
        $data = get_file_data( $file, array( 'Version' => 'Version' ) );
        if ( ! empty( $data['Version'] ) ) return $data['Version'];
    }

    // Fallback: parse header comment for Version: line
    $contents = @file_get_contents( $file );
    if ( $contents ) {
        if ( preg_match( '/^\s*\*\s*Version:\s*(.+)$/mi', $contents, $m ) ) {
            return trim( $m[1] );
        }
    }

    if ( defined( 'SUBSALES_VERSION' ) ) return SUBSALES_VERSION;
    return '';
}

// Serve portal assets from plugin folder at portal path
// High priority (1) to intercept before WordPress routes to 404
add_action( 'template_redirect', 'subsales_serve_portal_assets', 1 );

// Also try to catch 404s for signup
add_action( 'wp', 'subsales_catch_signup_404', 1 );

// REST endpoint: nearby addresses by lat/lng + radius (meters)
/**
 * The app identifies itself with its own headers (digitalAuthHeaders() in
 * app.js). WordPress's CORS allow-list is fixed - Authorization, X-WP-Nonce,
 * Content-Disposition, Content-MD5, Content-Type - so a browser on any origin
 * other than home_url fails the preflight and never sends the request.
 *
 * That is what happened on 2026-09-29: a seller opened the app on
 * subsales.southingtonbkmb.com while home_url is the www host, and every
 * attempt to start a digital payment stopped at the preflight. The app showed
 * "Could not start the digital payment" and nothing reached the server, so
 * there was nothing in the logs to find - five OPTIONS and not one POST.
 */
add_filter( 'rest_allowed_cors_headers', function( $headers ) {
    return array_merge( (array) $headers, array( 'X-User-ID', 'X-Team-ID', 'X-Team-Name', 'X-Access-Code' ) );
} );

add_action( 'rest_api_init', function(){
    register_rest_route( 'subsales/v1', '/nearby', array(
        'methods' => 'GET',
        'callback' => 'subsales_rest_nearby',
        'permission_callback' => '__return_true',
    ) );
} );

function subsales_rest_nearby( WP_REST_Request $req ){
    $lat = floatval( $req->get_param('lat') );
    $lng = floatval( $req->get_param('lng') );
    $radius = intval( $req->get_param('r') ?: $req->get_param('radius') ?: 500 ); // meters
    $max = intval( $req->get_param('max') ?: 50 );

    if( !$lat || !$lng ){
        return new WP_REST_Response( array('error'=>'missing lat/lng'), 400 );
    }

    $upload = wp_upload_dir();
    $base = trailingslashit( $upload['basedir'] ) . 'subsales-zipdata';
    if ( ! is_dir( $base ) ) return rest_ensure_response( array('results'=>array()) );

    // bounding box approximation
    $degLat = $radius / 111320.0; // ~ meters per degree lat
    $degLng = $radius / (111320.0 * max(0.000001, cos( deg2rad( $lat ) )) );
    $minLat = $lat - $degLat; $maxLat = $lat + $degLat;
    $minLng = $lng - $degLng; $maxLng = $lng + $degLng;

    $files = glob( $base . '/*.json' );
    $out = array();

    foreach( $files as $f ){
        if( !is_readable($f) ) continue;
        $json = @file_get_contents($f);
        if( !$json ) continue;
        $arr = json_decode($json, true);
        if( !is_array($arr) ) continue;
        foreach( $arr as $rec ){
            if( !isset($rec['lat']) || !isset($rec['lng']) ) continue;
            $rlat = floatval($rec['lat']); $rlng = floatval($rec['lng']);
            if( $rlat < $minLat || $rlat > $maxLat || $rlng < $minLng || $rlng > $maxLng ) continue;
            // compute haversine distance
            $d = subsales_haversine_distance( $lat, $lng, $rlat, $rlng );
            if( $d <= $radius ){
                $rec['_distance_m'] = round($d);
                $out[] = $rec;
                if( count($out) >= $max ) break 2;
            }
        }
    }

    // sort by distance
    usort( $out, function($a,$b){ return ($a['_distance_m'] ?? 0) - ($b['_distance_m'] ?? 0); } );

    return rest_ensure_response( array('results'=>$out) );
}

function subsales_haversine_distance( $lat1, $lon1, $lat2, $lon2 ){
    // returns distance in meters
    $R = 6371000; // earth radius meters
    $phi1 = deg2rad($lat1); $phi2 = deg2rad($lat2);
    $dphi = deg2rad($lat2 - $lat1);
    $dlambda = deg2rad($lon2 - $lon1);
    $a = sin($dphi/2) * sin($dphi/2) + cos($phi1) * cos($phi2) * sin($dlambda/2) * sin($dlambda/2);
    $c = 2 * atan2( sqrt($a), sqrt(1-$a) );
    return $R * $c;
}
function subsales_serve_portal_assets() {
    $req_path = trim( parse_url( $_SERVER['REQUEST_URI'], PHP_URL_PATH ), '/' );
    
    // Debug logging
    
    // Serve signup page at /signup/ endpoint (independent of portal)
    // Match: signup, signup/, signup/index.html
    if ( $req_path === 'signup' || strpos( $req_path, 'signup/' ) === 0 ) {
        subsales_serve_signup_page();
        exit;
    }
    
    // Check if portal slug is configured before serving portal assets
    $portal_slug = get_option( 'order_sync_portal_slug', '' ); 
    if ( empty( $portal_slug ) ) return;
    
    $portal_base = trim( parse_url( home_url( '/' . $portal_slug . '/' ), PHP_URL_PATH ), '/' );

    // Also serve manifest at the site root (/manifest.json) to handle cases where the browser requests it from /
    if ( $req_path === 'manifest.json' ) {
        $file = SUBSALES_PLUGIN_PATH . 'pwa/manifest.json';
        if ( file_exists( $file ) ) {
            $manifest_raw = file_get_contents( $file );
            $manifest = json_decode( $manifest_raw, true );
            if ( is_array( $manifest ) && isset( $manifest['icons'] ) && is_array( $manifest['icons'] ) ) {
                $plugin_base = SUBSALES_PLUGIN_URL . 'pwa/';
                foreach ( $manifest['icons'] as $i => $icon ) {
                    if ( isset( $icon['src'] ) ) {
                        if ( strpos( $icon['src'], '//' ) === false && strpos( $icon['src'], 'http' ) !== 0 ) {
                            $manifest['icons'][ $i ]['src'] = $plugin_base . ltrim( $icon['src'], '/' );
                        }
                    }
                }
            }
            header( 'Content-Type: application/json' );
            header( 'Cache-Control: public, max-age=3600' );
            header( 'Access-Control-Allow-Origin: *' );
            http_response_code(200);
            echo wp_json_encode( $manifest );
            exit;
        }
    }

    if ( $req_path === $portal_base . '/service-worker.js' || 
         $req_path === $portal_base . 'service-worker.js' ||
         strpos( $req_path, '/service-worker.js' ) !== false ) {
        $file = SUBSALES_PLUGIN_PATH . 'pwa/service-worker.js';
        if ( file_exists( $file ) ) {
            // Serve publicly with permissive caching and CORS so browsers can register the SW without auth issues
            header( 'Content-Type: application/javascript' );
            header( 'Cache-Control: public, max-age=3600' );
            header( 'Access-Control-Allow-Origin: *' );
            http_response_code(200);
            // The worker is served from the portal path but its assets live in
            // the plugin directory, and it cannot work that out from its own
            // scope. Hand it the answer.
            echo str_replace(
                '__SUBSALES_PLUGIN_BASE__',
                esc_url_raw( SUBSALES_PLUGIN_URL . 'pwa/' ),
                file_get_contents( $file )
            );
            exit;
        } else {
            error_log( 'SUBSALES ERROR: Service worker file not found at: ' . $file );
        }
    }

    if ( $req_path === $portal_base || $req_path === $portal_base . '/index.html' || $req_path === $portal_base . '/' ) {
        $file = SUBSALES_PLUGIN_PATH . 'pwa/index.html';
        if ( file_exists( $file ) ) {
            $header_image_id = intval( get_option( 'subsales_header_image', 0 ) );
            $header_image_url = $header_image_id ? wp_get_attachment_url( $header_image_id ) : '';

            $settings = array(
                'apiBase' => esc_url_raw( rest_url( 'order-manager/v1' ) ),
                'pluginBase' => SUBSALES_PLUGIN_URL . 'pwa/',
                'portalBase' => esc_url_raw( home_url( '/' . get_option( 'order_sync_portal_slug', 'subsales-portal' ) . '/' ) ),
                'googleMapsApiKey' => get_option( 'order_sync_google_maps_api_key', '' ),
                'brandName' => get_option( 'subsales_branding', 'Subsales' ),
                'brandingImage' => $header_image_url,
                // Stamped on every PWA asset URL and on the service worker
                // registration. Without it the service worker cached app.js
                // cache-first under a hand-edited cache name, so a device kept
                // running the previous release's app against the new API until
                // its second load after an update.
                'assetVersion' => SUBSALES_VERSION,
                // The portal shell was the one config builder that left this
                // out, so the digital option stayed hidden on the only screen
                // that offers it however the setting was set.
                'digitalPaymentsEnabled' => (bool) get_option( 'subsales_digital_payments_enabled', false ),
            );
            // Include configured products so portal bootstraps with current product list
            $settings['products'] = order_sync_get_products_config();

            $html = file_get_contents( $file );
            $ver = '?v=' . rawurlencode( SUBSALES_VERSION );
            $inject = "<script>window.SUBSALES_PWA_CONFIG = " . wp_json_encode( $settings ) . ";</script>";
            $app_src = esc_url( $settings['pluginBase'] . 'app.js' ) . $ver;
            // Rewrite relative stylesheet hrefs to absolute plugin path to avoid portal-relative 404s
            $html = str_replace( 'href="styles.css"', 'href="' . esc_url( $settings['pluginBase'] . 'styles.css' ) . $ver . '"', $html );
            $new_html = str_replace( '<script src="app.js"></script>', $inject . "\n<script src=\"" . $app_src . "\"></script>", $html );
            // If replacement didn't find the exact marker (different spacing/paths), inject config before </head>
            if ( $new_html === $html ) {
                $pos = stripos( $html, '</head>' );
                if ( $pos !== false ) {
                    $new_html = substr_replace( $html, $inject . "\n<script src=\"" . $app_src . "\"></script>\n", $pos, 0 );
                } else {
                    // fallback: prepend to document
                    $new_html = $inject . "\n<script src=\"" . $app_src . "\"></script>\n" . $html;
                }
            }
            $html = $new_html;
            // Serve index publicly so the portal can be loaded without authentication.
            //
            // Never cache the shell. It carries the ?v= that points at this
            // release's app.js, so a cached copy keeps handing sellers the
            // previous release's code - for five minutes here, and indefinitely
            // once a proxy or the browser holds it. The assets it references are
            // versioned and can be cached hard; this document cannot.
            header( 'Content-Type: text/html; charset=utf-8' );
            header( 'Cache-Control: no-cache, no-store, must-revalidate, max-age=0' );
            header( 'Pragma: no-cache' );
            header( 'Access-Control-Allow-Origin: *' );
            echo $html; exit;
        }
    }

    if ( $req_path === $portal_base . '/manifest.json' ) {
        $file = SUBSALES_PLUGIN_PATH . 'pwa/manifest.json';
        if ( file_exists( $file ) ) {
            // Read and rewrite icon URLs to absolute plugin paths so browsers fetch icons directly
            $manifest_raw = file_get_contents( $file );
            $manifest = json_decode( $manifest_raw, true );
            if ( is_array( $manifest ) && isset( $manifest['icons'] ) && is_array( $manifest['icons'] ) ) {
                $plugin_base = SUBSALES_PLUGIN_URL . 'pwa/';
                foreach ( $manifest['icons'] as $i => $icon ) {
                    if ( isset( $icon['src'] ) ) {
                        // If src is already absolute, leave it alone
                        if ( strpos( $icon['src'], '//' ) === false && strpos( $icon['src'], 'http' ) !== 0 ) {
                            $manifest['icons'][ $i ]['src'] = $plugin_base . ltrim( $icon['src'], '/' );
                        }
                    }
                }
            }
            header( 'Content-Type: application/json' );
            header( 'Cache-Control: public, max-age=3600' );
            header( 'Access-Control-Allow-Origin: *' );
            // Explicit 200 in case other hooks attempted auth handling
            http_response_code(200);
            echo wp_json_encode( $manifest );
            exit;
        }
    }
    
    // Serve any other portal assets (icons, styles, images, etc.) from the pwa/ folder
    // More permissive: match any request containing '/icons/...'
    if ( preg_match('#/icons/(.+)$#', '/' . $req_path, $m) ) {
        $rel = 'icons/' . $m[1];
        $file = SUBSALES_PLUGIN_PATH . 'pwa/' . $rel;
        if ( file_exists( $file ) ) {
            $ext = strtolower( pathinfo( $file, PATHINFO_EXTENSION ) );
            switch ( $ext ) {
                case 'svg': $ct = 'image/svg+xml'; break;
                case 'png': $ct = 'image/png'; break;
                case 'jpg':
                case 'jpeg': $ct = 'image/jpeg'; break;
                case 'webp': $ct = 'image/webp'; break;
                case 'ico': $ct = 'image/x-icon'; break;
                case 'css': $ct = 'text/css'; break;
                case 'js': $ct = 'application/javascript'; break;
                case 'json': $ct = 'application/json'; break;
                default: $ct = 'application/octet-stream';
            }
            header( 'Content-Type: ' . $ct );
            header( 'Cache-Control: public, max-age=86400' );
            header( 'Access-Control-Allow-Origin: *' );
            readfile( $file );
            exit;
        }
    }
    
    // Serve other PWA files (CSS, JS) from portal base
    // Match: /portal/styles.css, /portal/pwa-logger.js, /portal/app.js, etc.
    if ( strpos( $req_path, $portal_base . '/' ) === 0 ) {
        $rel_file = substr( $req_path, strlen( $portal_base ) + 1 );
        // Only serve safe PWA files (prevent directory traversal)
        $allowed_files = array(
            'styles.css',
            'pwa-logger.js',
            'app.js',
            'address-autocomplete.js',
            'session-tracking.js',
            'global-suggestions.json',
            'zip-index.json'
        );
        
        if ( in_array( $rel_file, $allowed_files ) ) {
            $file = SUBSALES_PLUGIN_PATH . 'pwa/' . $rel_file;
            if ( file_exists( $file ) ) {
                $ext = strtolower( pathinfo( $file, PATHINFO_EXTENSION ) );
                switch ( $ext ) {
                    case 'css': $ct = 'text/css'; break;
                    case 'js': $ct = 'application/javascript'; break;
                    case 'json': $ct = 'application/json'; break;
                    default: $ct = 'text/plain';
                }
                header( 'Content-Type: ' . $ct . '; charset=utf-8' );
                header( 'Cache-Control: public, max-age=3600' );
                header( 'Access-Control-Allow-Origin: *' );
                readfile( $file );
                exit;
            }
        }
    }
}

/**
 * Catch signup 404s at wp hook (earlier than template_redirect)
 * NOTE: Moved to Subsales_Signups::catch_signup_404()
 */
function subsales_catch_signup_404() {
    $req_path = trim( parse_url( $_SERVER['REQUEST_URI'], PHP_URL_PATH ), '/' );
    
    if ( $req_path === 'signup' || strpos( $req_path, 'signup/' ) === 0 ) {
        // Mark as not 404
        global $wp_query;
        $wp_query->is_404 = false;
        status_header( 200 );
        subsales_serve_signup_page();
        exit;
    }
}

/**
 * Serve the signup page at /signup/ endpoint
 * Self-registration interface for team members to sign up for selling dates
 * NOTE: Moved to Subsales_Signups::serve_signup_page()
 * HTML template located in admin/signup-page.php
 */
function subsales_serve_signup_page() {
    $header_image_id = intval( get_option( 'subsales_header_image', 0 ) );
    $header_image_url = $header_image_id ? wp_get_attachment_url( $header_image_id ) : '';
    $brand_name = get_option( 'subsales_branding', 'Subsales' );
    $admin_email = get_option( 'subsales_admin_email', get_option( 'admin_email' ) );
    $primary_color = get_option( 'order_sync_primary_color', '#2d6cdf' );
    
    header( 'Content-Type: text/html; charset=utf-8' );
    header( 'Cache-Control: no-cache, must-revalidate' );
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title><?php echo esc_html( $brand_name ); ?> - Sign Up to Sell</title>
        <style>
            * { margin: 0; padding: 0; box-sizing: border-box; }
            body {
                font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Arial, sans-serif;
                background: #f5f5f5;
                color: #333;
                line-height: 1.6;
            }
            .container {
                max-width: 600px;
                margin: 0 auto;
                padding: 20px;
            }
            .header {
                text-align: center;
                padding: 20px 0;
                background: white;
                margin-bottom: 20px;
                border-radius: 8px;
                box-shadow: 0 2px 4px rgba(0,0,0,0.1);
            }
            .header img {
                max-width: 200px;
                height: auto;
                margin-bottom: 10px;
            }
            .header h1 {
                color: <?php echo esc_attr( $primary_color ); ?>;
                font-size: 24px;
            }
            .footer {
                text-align: center;
                padding: 20px 0;
                margin-top: 20px;
            }
            .footer-email-btn {
                display: inline-block;
                padding: 10px 20px;
                background: <?php echo esc_attr( $primary_color ); ?>;
                color: white;
                text-decoration: none;
                border-radius: 6px;
                font-size: 14px;
                transition: opacity 0.2s;
            }
            .footer-email-btn:hover {
                opacity: 0.9;
            }
            .card {
                background: white;
                padding: 30px;
                border-radius: 8px;
                box-shadow: 0 2px 8px rgba(0,0,0,0.1);
                margin-bottom: 20px;
            }
            .form-group {
                margin-bottom: 20px;
            }
            label {
                display: block;
                font-weight: 600;
                margin-bottom: 8px;
                color: #555;
            }
            input[type="text"],
            input[type="tel"],
            select {
                width: 100%;
                padding: 12px;
                border: 1px solid #ddd;
                border-radius: 4px;
                font-size: 16px;
            }
            input:focus, select:focus {
                outline: none;
                border-color: <?php echo esc_attr( $primary_color ); ?>;
            }
            .btn {
                width: 100%;
                padding: 14px;
                background: <?php echo esc_attr( $primary_color ); ?>;
                color: white;
                border: none;
                border-radius: 4px;
                font-size: 16px;
                font-weight: 600;
                cursor: pointer;
                transition: opacity 0.2s;
            }
            .btn:hover {
                opacity: 0.9;
            }
            .btn:disabled {
                background: #ccc;
                cursor: not-allowed;
            }
            .btn-secondary {
                background: #6c757d;
                margin-top: 10px;
            }
            .hidden {
                display: none;
            }
            .error {
                color: #dc3545;
                font-size: 14px;
                margin-top: 5px;
            }
            .success {
                color: #28a745;
                font-size: 14px;
                margin-top: 5px;
            }
            .step-indicator {
                display: flex;
                justify-content: space-between;
                margin-bottom: 30px;
            }
            .step {
                flex: 1;
                text-align: center;
                padding: 10px;
                background: #e9ecef;
                border-radius: 4px;
                margin: 0 5px;
                font-size: 14px;
                font-weight: 600;
                color: #6c757d;
            }
            .step.active {
                background: <?php echo esc_attr( $primary_color ); ?>;
                color: white;
            }
            .step.completed {
                background: #28a745;
                color: white;
            }
            .checkbox-group {
                display: flex;
                flex-wrap: wrap;
                gap: 10px;
            }
            /* Date chips. Thirty checkboxes stacked down a phone is a scroll
               nobody finishes, and the year repeated thirty times carries no
               information - the month heading says it once. */
            /* This container is .checkbox-group, which is display:flex. The month
               heading and the chip grid were becoming flex items side by side,
               which squeezed the grid to one chip wide. We lay out our own
               insides here, so turn the flex off. */
            #dates-checkboxes { display: block; }
            .date-month {
                margin: 0 0 6px;
                font-size: 13px;
                font-weight: 700;
                letter-spacing: .04em;
                text-transform: uppercase;
                color: #50575e;
            }
            .date-month:not(:first-child) { margin-top: 18px; }
            .date-grid {
                display: grid;
                grid-template-columns: repeat(auto-fill, minmax(64px, 1fr));
                gap: 8px;
            }
            .date-chip { position: relative; display: block; cursor: pointer; }
            .date-chip input {
                position: absolute;
                opacity: 0;
                width: 0;
                height: 0;
            }
            .date-chip .chip-face {
                display: block;
                text-align: center;
                padding: 9px 4px;
                border: 2px solid #dcdcde;
                border-radius: 10px;
                background: #fff;
                line-height: 1.15;
                transition: background .12s, border-color .12s, color .12s;
            }
            .date-chip .chip-dow {
                display: block;
                font-size: 11px;
                text-transform: uppercase;
                letter-spacing: .04em;
                color: #646970;
            }
            .date-chip .chip-day {
                display: block;
                font-size: 19px;
                font-weight: 700;
                color: #1d2327;
            }
            .date-chip .chip-name {
                display: block;
                font-size: 10px;
                color: #646970;
                margin-top: 2px;
                overflow: hidden;
                text-overflow: ellipsis;
                white-space: nowrap;
            }
            .date-chip input:checked + .chip-face {
                background: #2563eb;
                border-color: #2563eb;
            }
            .date-chip input:checked + .chip-face .chip-dow,
            .date-chip input:checked + .chip-face .chip-day,
            .date-chip input:checked + .chip-face .chip-name { color: #fff; }
            .date-chip input:focus-visible + .chip-face {
                outline: 2px solid #2563eb;
                outline-offset: 2px;
            }
            .date-tools {
                display: flex;
                justify-content: space-between;
                align-items: center;
                gap: 12px;
                margin-bottom: 12px;
                flex-wrap: wrap;
            }
            .date-tools button {
                background: none;
                border: none;
                color: #2563eb;
                font-size: 14px;
                cursor: pointer;
                padding: 4px 0;
                text-decoration: underline;
            }
            #dates-count { font-size: 14px; color: #50575e; font-weight: 600; }
            .checkbox-item {
                flex: 1 1 calc(50% - 10px);
                min-width: 150px;
            }
            .checkbox-item label {
                display: flex;
                align-items: center;
                padding: 12px;
                border: 2px solid #ddd;
                border-radius: 4px;
                cursor: pointer;
                transition: all 0.2s;
            }
            .checkbox-item input[type="checkbox"] {
                margin-right: 10px;
                width: 20px;
                height: 20px;
            }
            .checkbox-item label:hover {
                border-color: <?php echo esc_attr( $primary_color ); ?>;
            }
            .checkbox-item input[type="checkbox"]:checked + span {
                font-weight: 600;
            }
            .mini-reg {
                margin-top: 30px;
            }
            .mini-reg h3 {
                margin-bottom: 15px;
                color: #333;
            }
            .reg-table {
                width: 100%;
                border-collapse: collapse;
            }
            .reg-table th,
            .reg-table td {
                padding: 10px;
                text-align: left;
                border-bottom: 1px solid #ddd;
            }
            .reg-table th {
                background: #f8f9fa;
                font-weight: 600;
            }
            .help-text {
                font-size: 14px;
                color: #6c757d;
                margin-top: 5px;
            }
        </style>
    </head>
    <body>
        <div class="container">
            <div class="header">
                <?php if ( $header_image_url ) : ?>
                    <img src="<?php echo esc_url( $header_image_url ); ?>" alt="<?php echo esc_attr( $brand_name ); ?>">
                <?php endif; ?>
                <h1><?php echo esc_html( $brand_name ); ?></h1>
                <p>Sign Up to Sell</p>
            </div>

            <div class="card">
                <div class="step-indicator">
                    <div class="step active" id="step1-indicator">1</div>
                    <div class="step" id="step2-indicator">2</div>
                    <div class="step" id="step3-indicator">3</div>
                </div>

                <!-- Sign-up deadline: a heads-up while open, the reason once closed. -->
                <div id="signup-window-notice" class="hidden" role="status"
                     style="border-radius:8px;padding:12px 14px;margin-bottom:16px;font-size:15px;line-height:1.45;"></div>

                <!-- Legacy Mode Steps -->
                <!-- Legacy Step 1: Select/Create Team -->
                <div id="legacy-step1" class="step-content hidden">
                    <h2>Step 1: Select or Create Team</h2>
                    <div class="form-group">
                        <label for="legacy-team-search">Your Team</label>
                        <input type="text" id="legacy-team-search" placeholder="Start typing your team name..." autocomplete="new-password" autocorrect="off" spellcheck="false" autocapitalize="words">
                        <div id="legacy-team-results"></div>
                        <div class="help-text" id="legacy-team-hint">Start typing and pick your team from the list. If nobody has made your team yet, type the whole name and we'll create it - only one of you needs to.</div>
                    </div>
                    <button class="btn" id="legacy-step1-next">Next</button>
                    <div id="legacy-step1-error" class="error hidden"></div>
                </div>

                <!-- Legacy Step 2: Enter User Info -->
                <div id="legacy-step2" class="step-content hidden">
                    <h2>Step 2: Your Information</h2>
                    <div class="form-group">
                        <label for="legacy-user-name">Your Name (Required)</label>
                        <input type="text" id="legacy-user-name" placeholder="Enter your name..." autocomplete="new-password" autocorrect="off" spellcheck="false" autocapitalize="words" required>
                        <div class="help-text">Enter your full name</div>
                    </div>
                    <div class="form-group">
                        <label for="legacy-user-phone">Phone Number (Required)</label>
                        <input type="text" inputmode="tel" id="legacy-user-phone" placeholder="(860) 555-1234" autocomplete="new-password" autocorrect="off" spellcheck="false" required>
                        <div class="help-text">We'll use this to look up your existing registrations</div>
                    </div>
                    <button class="btn" id="legacy-step2-next">Next</button>
                    <button class="btn btn-secondary" id="legacy-step2-back">Back</button>
                    <div id="legacy-step2-error" class="error hidden"></div>
                </div>

                <!-- User Mode Steps -->
                <!-- User Step 1: Enter User Info -->
                <div id="user-step1" class="step-content hidden">
                    <h2>Step 1: Your Information</h2>
                    <div class="form-group">
                        <label for="user-user-name">Your Name (Required)</label>
                        <input type="text" id="user-user-name" placeholder="Start typing your name..." autocomplete="new-password" autocorrect="off" spellcheck="false" autocapitalize="words" required>
                        <div id="user-name-results"></div>
                        <div class="help-text">Select your name or enter a new one</div>
                    </div>
                    <div class="form-group">
                        <label for="user-user-phone">Phone Number (Required)</label>
                        <input type="text" inputmode="tel" id="user-user-phone" placeholder="(860) 555-1234" autocomplete="new-password" autocorrect="off" spellcheck="false" required>
                        <div class="help-text">We'll use this to look up your existing registrations</div>
                    </div>
                    <button class="btn" id="user-step1-next">Next</button>
                    <div id="user-step1-error" class="error hidden"></div>
                </div>

                <!-- User Step 2: Current Registrations & Team Selection -->
                <div id="user-step2" class="step-content hidden">
                    <h2>Step 2: Your Registrations</h2>
                    
                    <!-- Show current registrations -->
                    <div id="user-current-signups" class="current-signups">
                        <h3>Current Sign-ups</h3>
                        <div id="user-current-signups-list">Loading...</div>
                    </div>
                    
                    <hr style="margin: 20px 0; border: 1px solid #ddd;">
                    
                    <!-- Add another team/date -->
                    <div id="user-add-section">
                    <h3>Sign Up for Another Date</h3>
                    <div class="form-group">
                        <label for="user-team-search">Your Team</label>
                        <input type="text" id="user-team-search" placeholder="Start typing your team name..." autocomplete="new-password" autocorrect="off" spellcheck="false" autocapitalize="words">
                        <div id="user-team-results"></div>
                        <div class="help-text" id="user-team-hint">Start typing and pick your team from the list. If nobody has made your team yet, type the whole name and we'll create it - only one of you needs to.</div>
                    </div>
                    <button class="btn" id="user-step2-next">Next - Select Dates</button>
                    </div>
                    <button class="btn btn-secondary" id="user-step2-back">Back</button>
                    <div id="user-step2-error" class="error hidden"></div>
                </div>

                <!-- Shared Step 3: Select Dates -->
                <div id="step3" class="step-content hidden">
                    <h2>Step 3: Select Selling Dates</h2>
                    <div class="form-group">
                        <label>Which dates will you be selling?</label>
                        <div id="dates-checkboxes" class="checkbox-group">
                            <!-- Dynamically populated -->
                        </div>
                    </div>
                    <button class="btn" id="step3-submit">Complete Signup</button>
                    <button class="btn btn-secondary" id="step3-back">Back</button>
                    <div id="step3-error" class="error hidden"></div>
                    <div id="step3-success" class="success hidden"></div>
                </div>

                <!-- Mini Registration Page -->
                <div id="mini-reg" class="mini-reg hidden">
                    <h3>Your Current Registrations</h3>
                    <div id="reg-list"></div>
                    <button class="btn" id="add-another-team">Sign Up for Another Team</button>
                </div>
                
                <!-- Signup Details Modal -->
                <div id="signup-details-modal" class="modal hidden" style="position: fixed; top: 0; left: 0; right: 0; bottom: 0; background: rgba(0,0,0,0.5); display: none; align-items: center; justify-content: center; z-index: 1000;">
                    <div class="modal-content" style="background: white; border-radius: 8px; padding: 25px; max-width: 450px; width: 90%; max-height: 85vh; overflow-y: auto; position: relative; box-shadow: 0 4px 20px rgba(0,0,0,0.15);">
                        <button id="modal-close" style="position: absolute; top: 12px; right: 12px; background: none; border: none; font-size: 28px; cursor: pointer; color: #999; line-height: 1;">&times;</button>
                        <div id="modal-body"></div>
                    </div>
                </div>
            </div>

            <div class="footer">
                <?php if ( $admin_email ) : ?>
                    <a href="mailto:<?php echo esc_attr( $admin_email ); ?>?subject=Sign-up%20Issue" class="footer-email-btn">✉ Email Us</a>
                <?php endif; ?>
            </div>
        </div>

        <script>
            const apiBase = <?php echo wp_json_encode( rest_url( 'order-manager/v1' ) ); ?>;
            let currentStep = 1;
            let selectedTeam = null;
            let userData = null;
            let userSignups = []; // Store user's existing signups
            let signupMode = 'legacy'; // Will be set from API
            let adminEmail = ''; // Will be set from API

            // Load signup settings on page load
            async function loadSettings() {
                try {
                    const response = await fetch(apiBase + '/signup/settings');
                    const data = await response.json();
                    signupMode = data.mode || 'legacy';
                    adminEmail = data.admin_email || '';
                    applySignupWindow(data);
                    
                    // Update step indicators based on mode
                    if (signupMode === 'user') {
                        document.getElementById('step1-indicator').textContent = '1. Your Info';
                        document.getElementById('step2-indicator').textContent = '2. Team';
                        document.getElementById('step3-indicator').textContent = '3. Dates';
                    } else {
                        document.getElementById('step1-indicator').textContent = '1. Team';
                        document.getElementById('step2-indicator').textContent = '2. Your Info';
                        document.getElementById('step3-indicator').textContent = '3. Dates';
                    }
                    
                    showStep(1);
                } catch (error) {
                    console.error('Error loading settings:', error);
                    showStep(1);
                }
            }

            // Sign-ups close at a set time each season (Set Up Season). Before
            // then the page says when; after, kids can still look themselves up
            // to switch team or drop a day, but cannot add a new one. The
            // server refuses new sign-ups too - this is only what they see.
            function applySignupWindow(data) {
                const notice = document.getElementById('signup-window-notice');
                if (!notice) { return; }
                if (data.signups_open === false) {
                    notice.textContent = data.closed_message || 'Sign-ups for new days are closed.';
                    notice.style.background = '#fdecea';
                    notice.style.border = '1px solid #f5c2c0';
                    notice.style.color = '#7a1f1f';
                    notice.classList.remove('hidden');
                    const add = document.getElementById('user-add-section');
                    if (add) { add.classList.add('hidden'); }
                    if (data.mode !== 'user') {
                        // The team-first flow has no "my sign-ups" view, so there
                        // is nothing left to do on it once closed.
                        document.querySelectorAll('.step-content, .step-indicator').forEach(el => el.classList.add('hidden'));
                        window.subsalesSignupsClosed = true;
                    }
                } else if (data.close_label) {
                    notice.textContent = 'Sign-ups close ' + data.close_label + '. After that you can still switch teams or drop a day, but not add a new one.';
                    notice.style.background = '#fff8e1';
                    notice.style.border = '1px solid #f0d78c';
                    notice.style.color = '#5c4400';
                    notice.classList.remove('hidden');
                }
            }

            // Step navigation - now much simpler!
            function showStep(step) {
                if (window.subsalesSignupsClosed) { return; }
                document.querySelectorAll('.step-content').forEach(el => el.classList.add('hidden'));
                
                let stepDiv;
                if (signupMode === 'user') {
                    stepDiv = step === 3 ? 'step3' : `user-step${step}`;
                } else {
                    stepDiv = step === 3 ? 'step3' : `legacy-step${step}`;
                }
                
                document.getElementById(stepDiv).classList.remove('hidden');
                
                // Update step indicators
                document.querySelectorAll('.step').forEach((el, idx) => {
                    el.classList.remove('active', 'completed');
                    if (idx + 1 < step) el.classList.add('completed');
                    if (idx + 1 === step) el.classList.add('active');
                });
                
                currentStep = step;
            }

            // Setup autocomplete handlers for both modes
            // allowCreate: sign-up may stand up a team nobody has made yet.
            // Switching may not - the copy has to say so, or a kid types a
            // name, sees "we'll create it", and ends up alone on a new team.
            function setupOneBoxTeam(fieldId, resultsId, hintId, allowCreate) {
                const field = document.getElementById(fieldId);
                const results = document.getElementById(resultsId);
                const hint = document.getElementById(hintId);
                let timer = null;
                if (allowCreate === undefined) allowCreate = true;

                field.addEventListener('input', function() {
                    const query = field.value.trim();

                    // Typing again after picking means they are no longer on that
                    // team - drop the selection so Next re-resolves what they typed.
                    if (selectedTeam && selectedTeam.name !== query) {
                        selectedTeam = null;
                    }

                    clearTimeout(timer);
                    if (query.length < 2) {
                        results.innerHTML = '';
                        hint.textContent = allowCreate
                            ? "Start typing and pick your team from the list. If nobody has made your team yet, type the whole name and we'll create it - only one of you needs to."
                            : 'Start typing and pick your team from the list.';
                        return;
                    }

                    timer = setTimeout(async function() {
                        try {
                            const response = await fetch(apiBase + '/teams?search=' + encodeURIComponent(query));
                            const data = await response.json();

                            if (!data.length) {
                                results.innerHTML = '';
                                hint.textContent = allowCreate
                                    ? 'No team called "' + query + '" yet. Press Next and we\'ll create it. '
                                      + 'Only one person on your team needs to do this - everyone else picks it off the list afterwards.'
                                    : 'No team called "' + query + '" this season. Check the spelling - you can only move to a team that already exists.';
                                return;
                            }

                            hint.textContent = allowCreate
                                ? 'Pick your team from the list, or keep typing to make a new one.'
                                : 'Pick your team from the list.';
                            results.innerHTML = data.map(team =>
                                `<button class="btn btn-secondary" style="margin: 5px 0;" data-team-id="${team.id}" data-team-name="${team.name}">${team.name}</button>`
                            ).join('');

                            results.querySelectorAll('button').forEach(btn => {
                                btn.addEventListener('click', function() {
                                    selectedTeam = { id: this.dataset.teamId, name: this.dataset.teamName };
                                    field.value = selectedTeam.name;
                                    results.innerHTML = '';
                                    hint.textContent = (allowCreate ? 'Joining ' : 'Moving to ') + selectedTeam.name + '.';
                                });
                            });
                        } catch (error) {
                            console.error('Error searching teams:', error);
                        }
                    }, 200);
                });
            }

            function setupUserNameSearch(nameFieldId, resultsFieldId) {
                const field = document.getElementById(nameFieldId);
                if (!field) return;
                
                field.addEventListener('input', async function(e) {
                    const query = e.target.value.trim();
                    
                    if (query.length < 2) {
                        document.getElementById(resultsFieldId).innerHTML = '';
                        return;
                    }
                    
                    try {
                        const url = apiBase + '/users/search?name=' + encodeURIComponent(query);
                        const response = await fetch(url);
                        const data = await response.json();
                        
                        const resultsDiv = document.getElementById(resultsFieldId);
                        if (data.length === 0) {
                            resultsDiv.innerHTML = '<p class="help-text">No matches found. Continue to register as new user.</p>';
                        } else {
                            resultsDiv.innerHTML = data.map(user => 
                                `<button class="btn btn-secondary" style="margin: 5px 0;" data-user-id="${user.id}" data-user-name="${user.name}">${user.name}</button>`
                            ).join('');
                            
                            resultsDiv.querySelectorAll('button').forEach(btn => {
                                btn.addEventListener('click', function() {
                                    document.getElementById(nameFieldId).value = this.dataset.userName;
                                    userData = { 
                                        id: this.dataset.userId, 
                                        name: this.dataset.userName,
                                        existingUser: true 
                                    };
                                    document.getElementById(resultsFieldId).innerHTML = '';
                                });
                            });
                        }
                    } catch (error) {
                        console.error('Error searching users:', error);
                    }
                });
            }

            // Setup both modes
            setupOneBoxTeam('legacy-team-search', 'legacy-team-results', 'legacy-team-hint');
            // One box for the team, not two. A kid should not have to work out
            // whether their team counts as "search" or "create" - they type the
            // name, and picking it from the list or making it new is our problem.
            setupOneBoxTeam('user-team-search', 'user-team-results', 'user-team-hint');
            setupUserNameSearch('user-user-name', 'user-name-results');

            // ========== LEGACY MODE HANDLERS ==========
            
            // Legacy Step 1: Team Selection → Next
            document.getElementById('legacy-step1-next').addEventListener('click', async function() {
                const typed = document.getElementById('legacy-team-search').value.trim();
                const errorDiv = document.getElementById('legacy-step1-error');
                const nextBtn = this;

                errorDiv.classList.add('hidden');

                if (!selectedTeam && typed.length < 2) {
                    errorDiv.textContent = 'Please type your team name';
                    errorDiv.classList.remove('hidden');
                    return;
                }

                if (!selectedTeam || selectedTeam.name !== typed) {
                    nextBtn.disabled = true;
                    nextBtn.textContent = 'Checking...';
                    try {
                        const response = await fetch(apiBase + '/teams?search=' + encodeURIComponent(typed));
                        const data = await response.json();
                        const match = data.find(team => team.name.trim().toLowerCase() === typed.toLowerCase());
                        selectedTeam = match
                            ? { id: match.id, name: match.name }
                            : { id: null, name: typed, isNew: true };
                    } catch (error) {
                        console.error('Error resolving team:', error);
                        errorDiv.textContent = 'Could not check that team name. Please try again.';
                        errorDiv.classList.remove('hidden');
                        nextBtn.disabled = false;
                        nextBtn.textContent = 'Next';
                        return;
                    }
                    nextBtn.disabled = false;
                    nextBtn.textContent = 'Next';
                }

                showStep(2);
            });
            
            // Legacy Step 2: User Info → Next
            document.getElementById('legacy-step2-next').addEventListener('click', function() {
                const name = document.getElementById('legacy-user-name').value.trim();
                const phone = document.getElementById('legacy-user-phone').value.trim();
                const errorDiv = document.getElementById('legacy-step2-error');
                
                errorDiv.classList.add('hidden');
                
                if (!name) {
                    errorDiv.textContent = 'Please enter your name';
                    errorDiv.classList.remove('hidden');
                    return;
                }
                
                if (!phone) {
                    errorDiv.textContent = 'Please enter your phone number';
                    errorDiv.classList.remove('hidden');
                    return;
                }
                
                const phoneDigits = phone.replace(/\D/g, '');
                if (phoneDigits.length !== 10) {
                    errorDiv.textContent = 'Phone must be 10 digits';
                    errorDiv.classList.remove('hidden');
                    return;
                }
                
                userData = { name: name, phone: phoneDigits };
                loadCampaigns();
                showStep(3);
            });
            
            // Legacy Step 2: Back button
            document.getElementById('legacy-step2-back').addEventListener('click', () => showStep(1));
            
            // ========== USER MODE HANDLERS ==========
            
            // User Step 1: User Info → Next
            document.getElementById('user-step1-next').addEventListener('click', async function() {
                const name = document.getElementById('user-user-name').value.trim();
                const phone = document.getElementById('user-user-phone').value.trim();
                const errorDiv = document.getElementById('user-step1-error');
                const nextBtn = this;
                
                errorDiv.classList.add('hidden');
                
                if (!name) {
                    errorDiv.textContent = 'Please enter your name';
                    errorDiv.classList.remove('hidden');
                    return;
                }
                
                if (!phone) {
                    errorDiv.textContent = 'Please enter your phone number';
                    errorDiv.classList.remove('hidden');
                    return;
                }
                
                const phoneDigits = phone.replace(/\D/g, '');
                if (phoneDigits.length !== 10) {
                    errorDiv.textContent = 'Phone must be 10 digits';
                    errorDiv.classList.remove('hidden');
                    return;
                }
                
                // If user was selected from autocomplete, verify phone matches
                if (userData && userData.id) {
                    // Show loading state
                    nextBtn.disabled = true;
                    nextBtn.textContent = 'Verifying...';
                    
                    try {
                        const response = await fetch(apiBase + '/signup/verify-user', {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json' },
                            body: JSON.stringify({ user_id: userData.id, phone: phoneDigits })
                        });
                        
                        const data = await response.json();
                        
                        if (data.valid) {
                            userData = { id: userData.id, name: data.user.name, phone: phoneDigits };
                            errorDiv.classList.add('hidden');
                            await loadUserSignups(); // Load existing signups for verified user
                            showStep(2);
                        } else {
                            let errorMessage = data.message || 'Phone number does not match this user';
                            if (adminEmail) {
                                errorMessage += '. If you think this is an error, please <a href="mailto:' + adminEmail + '?subject=Sign-up%20Issue">Email Us</a>';
                            }
                            errorDiv.innerHTML = errorMessage;
                            errorDiv.classList.remove('hidden');
                        }
                    } catch (error) {
                        console.error('Error verifying user:', error);
                        errorDiv.textContent = 'Error verifying phone number. Please try again.';
                        errorDiv.classList.remove('hidden');
                    } finally {
                        nextBtn.disabled = false;
                        nextBtn.textContent = 'Next';
                    }
                } else {
                    // New user - just store and proceed
                    userData = { name: name, phone: phoneDigits };
                    await loadUserSignups(); // Load any existing signups
                    showStep(2);
                }
            });
            
            // Load user's existing signups
            async function loadUserSignups() {
                if (!userData || !userData.phone) {
                    console.log('loadUserSignups: No userData or phone');
                    userSignups = [];
                    return;
                }
                
                console.log('loadUserSignups: Fetching signups for phone:', userData.phone);
                
                try {
                    const response = await fetch(apiBase + '/my-signups', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json' },
                        body: JSON.stringify({ phone: userData.phone, name: userData.name || '' })
                    });
                    // Lets this page switch or drop this child's days for two hours.
                    if (response.headers.get('X-Signup-Token')) { window.subsalesSignupToken = response.headers.get('X-Signup-Token'); }
                    
                    if (!response.ok) {
                        console.error('loadUserSignups: Response not OK', response.status, response.statusText);
                        userSignups = [];
                        const listDiv = document.getElementById('user-current-signups-list');
                        if (listDiv) {
                            listDiv.innerHTML = '<p class="help-text">You have no current registrations.</p>';
                        }
                        return;
                    }
                    
                    const data = await response.json();
                    userSignups = data || [];
                    
                    console.log('loadUserSignups: Received', userSignups.length, 'signups:', userSignups);
                    
                    // Display in Step 2
                    const listDiv = document.getElementById('user-current-signups-list');
                    if (userSignups.length === 0) {
                        listDiv.innerHTML = '<p class="help-text">You have no current registrations.</p>';
                    } else {
                        // Fetch driver info for all signups
                        const signupsWithDrivers = await Promise.all(userSignups.map(async reg => {
                            try {
                                const rosterResponse = await fetch(apiBase + '/team-roster?team_id=' + reg.team_id + '&campaign_id=' + reg.campaign_id);
                                const roster = await rosterResponse.json();
                                return {
                                    ...reg,
                                    driver_name: roster.driver_name || '',
                                    driver_registered: !!roster.driver_registered
                                };
                            } catch (error) {
                                console.error('Error fetching driver for signup:', error);
                                return { ...reg, driver_name: '', driver_registered: false };
                            }
                        }));
                        
                        listDiv.innerHTML = `
                            <table class="reg-table">
                                <thead>
                                    <tr>
                                        <th>Team</th>
                                        <th>Date</th>
                                        <th>Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    ${signupsWithDrivers.map(reg => {
                                        const date = new Date(reg.campaign_date + 'T00:00:00');
                                        const formatted = date.toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' });
                                        const displayName = reg.campaign_name ? `${formatted} - ${reg.campaign_name}` : formatted;
                                        const driverText = reg.driver_registered
                                            ? `Driver: ${reg.driver_name}`
                                            : 'Driver missing';
                                        return `
                                            <tr>
                                                <td>${reg.team_name} <span style="font-size: 11px; color: #666;">(${driverText})</span></td>
                                                <td>${displayName}</td>
                                                <td><button class="btn-details-signup" data-signup='${JSON.stringify(reg).replace(/'/g, "&apos;")}' style="background: #007bff; color: white; border: none; padding: 5px 15px; border-radius: 3px; cursor: pointer; font-size: 12px;">Details</button></td>
                                            </tr>
                                        `;
                                    }).join('')}
                                </tbody>
                            </table>
                        `;
                        
                        // Add click handlers for details buttons
                        document.querySelectorAll('.btn-details-signup').forEach(btn => {
                            btn.addEventListener('click', async function() {
                                const reg = JSON.parse(this.getAttribute('data-signup'));
                                await showSignupDetails(reg);
                            });
                        });
                    }
                } catch (error) {
                    console.error('Error loading signups:', error);
                    userSignups = [];
                }
            }

            // Show signup details modal
            async function showSignupDetails(signup) {
                try {
                    // Fetch team roster and driver info
                    const response = await fetch(apiBase + '/team-roster?team_id=' + signup.team_id + '&campaign_id=' + signup.campaign_id);
                    const roster = await response.json();
                    
                    const date = new Date(signup.campaign_date + 'T00:00:00');
                    const formatted = date.toLocaleDateString('en-US', { weekday: 'long', month: 'long', day: 'numeric', year: 'numeric' });
                    const displayName = signup.campaign_name ? `${formatted} - ${signup.campaign_name}` : formatted;
                    
                    const currentDriver = roster.driver_name || '';
                    // Registered means a parent actually signed up to drive. The
                    // old box let anyone type a name, which then read as a driver.
                    const driverRegistered = !!roster.driver_registered;
                    const driverSignupUrl = roster.driver_signup_url || '/driver-signup/';
                    const driverUpdatedBy = roster.driver_updated_by || '';
                    const driverUpdatedAt = roster.driver_updated_at ? new Date(roster.driver_updated_at).toLocaleString() : '';
                    
                    let modalHTML = `
                        <h3 style="margin-top: 0; margin-bottom: 20px; padding-right: 30px;">${signup.team_name}</h3>
                        <p style="margin-bottom: 20px; color: #666;"><strong>Date:</strong> ${displayName}</p>
                        
                        <div style="background: #f8f9fa; padding: 15px; border-radius: 6px; margin-bottom: 15px;">
                            <h4 style="margin-top: 0; margin-bottom: 12px; font-size: 16px;">Team Members (${roster.members.length})</h4>
                            <ul style="margin: 0; padding-left: 20px; line-height: 1.8;">
                                ${roster.members.map(m => `<li>${m.name}${m.user_id == userData.id ? ' <strong>(You)</strong>' : ''}</li>`).join('')}
                            </ul>
                        </div>
                        
                        ${driverRegistered ? `
                        <div style="background: #e7f5ec; padding: 15px; border-radius: 6px; margin-bottom: 15px;">
                            <h4 style="margin-top: 0; margin-bottom: 6px; font-size: 16px; color: #116533;">Driver assigned</h4>
                            <p style="margin: 0; font-size: 15px; font-weight: 600; color: #0f5132;">${currentDriver}</p>
                        </div>
                        ` : `
                        <div style="background: #fff3cd; padding: 15px; border-radius: 6px; margin-bottom: 15px;">
                            <h4 style="margin-top: 0; margin-bottom: 6px; font-size: 16px; color: #856404;">Driver missing</h4>
                            <p style="margin: 0; font-size: 13px; color: #856404; line-height: 1.5;">
                                No parent has signed up to drive this team on this day.
                                Ask one to register at
                                <a href="${driverSignupUrl}" style="color: #856404; text-decoration: underline; font-weight: 600;">${driverSignupUrl}</a>
                                &mdash; they will need your name and phone number to find the team.
                            </p>
                        </div>
                        `}
                    `;
                    
                    // No "last updated by" line: it described edits to the note
                    // box, which is gone. Who is driving now comes from their own
                    // sign-up, not from whoever last typed in a field.
                    
                    modalHTML += `
                            <div id="driver-status" style="margin-top: 8px; font-size: 14px;"></div>
                        </div>`;
                    
                    modalHTML += `
                        <div style="background: #f8f9fa; padding: 15px; border-radius: 6px;">
                            <details>
                                <summary style="cursor: pointer; font-weight: 600; margin-bottom: 10px;">Advanced Actions</summary>
                                <div style="padding-top: 10px;">
                                    <button id="change-team" style="background: #ffc107; color: #000; border: none; padding: 8px 20px; border-radius: 4px; cursor: pointer; font-size: 14px; width: 100%; margin-bottom: 8px;">Switch to Different Team</button>
                                    <div id="team-switch" style="display: none; margin-bottom: 8px;">
                                        <input id="switch-team-name" type="text" autocomplete="off" placeholder="Start typing your team name" style="width: 100%; padding: 8px; font-size: 14px; border: 1px solid #ccc; border-radius: 4px; box-sizing: border-box;">
                                        <div id="switch-team-results"></div>
                                        <div id="switch-team-hint" style="font-size: 12px; color: #666; margin-top: 6px; line-height: 1.4;">Start typing and pick your team from the list.</div>
                                        <button id="switch-team-confirm" disabled style="background: #ffc107; color: #000; border: none; padding: 8px 20px; border-radius: 4px; cursor: pointer; font-size: 14px; width: 100%; margin-top: 8px; opacity: 0.5;">Move me to this team</button>
                                    </div>
                                    <button id="delete-signup" style="background: #dc3545; color: white; border: none; padding: 8px 20px; border-radius: 4px; cursor: pointer; font-size: 14px; width: 100%;">Remove This Registration</button>
                                    <div id="action-status" style="margin-top: 10px; font-size: 14px;"></div>
                                </div>
                            </details>
                        </div>
                        
                        <button id="close-modal-btn" style="background: #6c757d; color: white; border: none; padding: 12px; border-radius: 4px; cursor: pointer; font-size: 16px; width: 100%; margin-top: 20px;">Close</button>
                    `;
                    
                    document.getElementById('modal-body').innerHTML = modalHTML;
                    document.getElementById('signup-details-modal').style.display = 'flex';
                    
                    // Close button handlers
                    document.getElementById('modal-close').onclick = () => {
                        document.getElementById('signup-details-modal').style.display = 'none';
                    };
                    document.getElementById('close-modal-btn').onclick = () => {
                        document.getElementById('signup-details-modal').style.display = 'none';
                    };
                    
                    // Update driver button
                    // No driver handler here any more - the driver panel is a
                    // statement of who has signed up, not a field.

                    // Delete signup button
                    document.getElementById('delete-signup').addEventListener('click', async function() {
                        if (confirm('Are you sure you want to remove this registration?')) {
                            try {
                                const response = await fetch(apiBase + '/my-signups/' + signup.signup_id, {
                                    method: 'DELETE',
                                    headers: { 'X-Signup-Token': window.subsalesSignupToken || '' }
                                });
                                
                                if (response.ok) {
                                    const removed = await response.json().catch(() => ({}));
                                    const tookDriver = removed && removed.driver === 'removed';
                                    document.getElementById('action-status').innerHTML = '<span style="color: #28a745;">✓ Registration removed.' +
                                        (tookDriver ? ' Your driver is off this day too &mdash; tell your team they need a new one.' : '') + '</span>';
                                    setTimeout(() => {
                                        document.getElementById('signup-details-modal').style.display = 'none';
                                        loadUserSignups();
                                    }, tookDriver ? 4000 : 1500);
                                } else {
                                    const error = await response.json();
                                    document.getElementById('action-status').innerHTML = '<span style="color: #dc3545;">Error: ' + (error.message || 'Failed to remove') + '</span>';
                                }
                            } catch (error) {
                                document.getElementById('action-status').innerHTML = '<span style="color: #dc3545;">Error: ' + error.message + '</span>';
                            }
                        }
                    });
                    
                    // Change team button
                    // Switching used to be a prompt() whose text went straight to
                    // get_or_create_team(), so one typo made a second team with
                    // this kid alone on it and no warning. It now uses the same
                    // picker as the sign-up page - and unlike sign-up it will not
                    // create: you can only move to a team that already exists,
                    // because a team nobody has made yet is not one you are on.
                    const switchBox     = document.getElementById('team-switch');
                    const switchConfirm = document.getElementById('switch-team-confirm');

                    function setSwitchEnabled(on) {
                        switchConfirm.disabled = !on;
                        switchConfirm.style.opacity = on ? '1' : '0.5';
                    }

                    document.getElementById('change-team').addEventListener('click', function() {
                        const opening = switchBox.style.display === 'none';
                        switchBox.style.display = opening ? 'block' : 'none';
                        if (!opening) return;
                        selectedTeam = null;
                        setSwitchEnabled(false);
                        setupOneBoxTeam('switch-team-name', 'switch-team-results', 'switch-team-hint', false);
                        document.getElementById('switch-team-name').focus();
                    });

                    // setupOneBoxTeam only sets selectedTeam when a team is picked
                    // off the list, so polling it is what tells us a real team is
                    // chosen rather than half-typed.
                    document.getElementById('switch-team-name').addEventListener('input', function() {
                        setSwitchEnabled(false);
                    });
                    document.getElementById('switch-team-results').addEventListener('click', function() {
                        setTimeout(() => setSwitchEnabled(!!(selectedTeam && selectedTeam.id)), 0);
                    });

                    switchConfirm.addEventListener('click', async function() {
                        if (!selectedTeam || !selectedTeam.id) {
                            document.getElementById('switch-team-hint').textContent = 'Pick your team from the list first.';
                            return;
                        }
                        if (String(selectedTeam.id) === String(signup.team_id)) {
                            document.getElementById('switch-team-hint').textContent = 'That is the team you are already on.';
                            return;
                        }
                        setSwitchEnabled(false);
                        switchConfirm.textContent = 'Moving...';
                        try {
                            const response = await fetch(apiBase + '/my-signups/' + signup.signup_id, {
                                method: 'PUT',
                                headers: { 'Content-Type': 'application/json', 'X-Signup-Token': window.subsalesSignupToken || '' },
                                body: JSON.stringify({ team_id: parseInt(selectedTeam.id, 10) })
                            });
                            const data = await response.json();

                            if (response.ok) {
                                // Their driver goes with them unless the new team
                                // already has one. Say which - it decides whether
                                // anybody is driving this kid on the day.
                                let msg = '✓ Moved to ' + (data.team_name || selectedTeam.name) + '.';
                                if (data.driver === 'moved') msg += ' Your driver is coming with you.';
                                if (data.driver === 'unassigned') msg += ' That team already has a driver, so yours is not driving this day any more.';
                                const statusEl = document.getElementById('action-status');
                                statusEl.style.color = '#28a745';
                                statusEl.textContent = msg; // team names are typed by kids
                                selectedTeam = null;
                                setTimeout(() => {
                                    document.getElementById('signup-details-modal').style.display = 'none';
                                    loadUserSignups();
                                }, data.driver ? 4000 : 1500);
                            } else {
                                switchConfirm.textContent = 'Move me to this team';
                                setSwitchEnabled(true);
                                document.getElementById('action-status').innerHTML = '<span style="color: #dc3545;">' + (data.message || 'Could not change team.') + '</span>';
                            }
                        } catch (error) {
                            switchConfirm.textContent = 'Move me to this team';
                            setSwitchEnabled(true);
                            document.getElementById('action-status').innerHTML = '<span style="color: #dc3545;">Error: ' + error.message + '</span>';
                        }
                    });
                    
                } catch (error) {
                    console.error('Error loading signup details:', error);
                    alert('Failed to load signup details');
                }
            }

            // Update team driver
            // updateTeamDriver() removed with the field that called it. The
            // /team-driver route still exists for the admin Teams screen, which
            // has its own reason to record a name; the kids' page no longer
            // writes one, so nothing here can make a note look like a driver.
            
            // User Step 2: Team Selection → Next
            document.getElementById('user-step2-next').addEventListener('click', async function() {
                const typed = document.getElementById('user-team-search').value.trim();
                const errorDiv = document.getElementById('user-step2-error');
                const nextBtn = this;

                errorDiv.classList.add('hidden');

                if (!selectedTeam && typed.length < 2) {
                    errorDiv.textContent = 'Please type your team name';
                    errorDiv.classList.remove('hidden');
                    return;
                }

                // They typed rather than picked. Look the name up before creating
                // anything: typing an existing team's name should put them on that
                // team, not stand up a second one beside it. Duplicate teams split
                // a delivery run in half.
                if (!selectedTeam || selectedTeam.name !== typed) {
                    nextBtn.disabled = true;
                    nextBtn.textContent = 'Checking...';
                    try {
                        const response = await fetch(apiBase + '/teams?search=' + encodeURIComponent(typed));
                        const data = await response.json();
                        const match = data.find(team => team.name.trim().toLowerCase() === typed.toLowerCase());

                        if (match) {
                            selectedTeam = { id: match.id, name: match.name };
                        } else {
                            // Create it now rather than at Complete Signup. The rest
                            // of the team are signing up alongside this kid, and a
                            // team that does not exist yet is one they will type
                            // themselves - which is how you get two teams with the
                            // same name.
                            const made = await fetch(apiBase + '/teams', {
                                method: 'POST',
                                headers: { 'Content-Type': 'application/json' },
                                body: JSON.stringify({
                                    team_name: typed,
                                    user_id: userData && userData.id ? userData.id : 0,
                                    phone: userData ? userData.phone : ''
                                })
                            });
                            const madeData = await made.json();
                            selectedTeam = made.ok && madeData && madeData.id
                                ? { id: madeData.id, name: madeData.name }
                                : { id: null, name: typed, isNew: true };
                        }
                    } catch (error) {
                        console.error('Error resolving team:', error);
                        errorDiv.textContent = 'Could not check that team name. Please try again.';
                        errorDiv.classList.remove('hidden');
                        nextBtn.disabled = false;
                        nextBtn.textContent = 'Next - Select Dates';
                        return;
                    }
                    nextBtn.disabled = false;
                    nextBtn.textContent = 'Next - Select Dates';
                }

                loadCampaigns();
                showStep(3);
            });
            
            // User Step 2: Back button
            document.getElementById('user-step2-back').addEventListener('click', () => showStep(1));
            
            // ========== SHARED STEP 3 HANDLERS ==========
            
            // Step 3: Date Selection - Load campaigns
            async function loadCampaigns() {
                try {
                    const response = await fetch(apiBase + '/campaigns');
                    const campaigns = await response.json();
                    
                    // Get list of ALL dates user is already signed up for (any team)
                    const existingDates = userSignups.map(signup => signup.campaign_date);
                    
                    const checkboxesDiv = document.getElementById('dates-checkboxes');
                    if (!campaigns || campaigns.length === 0) {
                        checkboxesDiv.innerHTML = '<p class="help-text">No selling dates available yet. Check back soon!</p>';
                    } else {
                        const availableCampaigns = campaigns.filter(campaign => !existingDates.includes(campaign.date));
                        
                        if (availableCampaigns.length === 0) {
                            checkboxesDiv.innerHTML = '<p class="help-text">You are already signed up for all available dates!</p>';
                        } else {
                            // Grouped by month so the year is stated once instead
                            // of thirty times, and laid out as chips so a month of
                            // dates is a few rows rather than a page of scrolling.
                            const months = [];
                            availableCampaigns.forEach(campaign => {
                                const date = new Date(campaign.date + 'T00:00:00');
                                const key = date.toLocaleDateString('en-US', { month: 'long', year: 'numeric' });
                                let bucket = months.find(m => m.key === key);
                                if (!bucket) {
                                    bucket = { key: key, items: [] };
                                    months.push(bucket);
                                }
                                bucket.items.push({ campaign: campaign, date: date });
                            });

                            const esc = str => String(str).replace(/[&<>"']/g, ch => (
                                { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ch]
                            ));

                            let html = '';
                            if (availableCampaigns.length > 8) {
                                html += '<div class="date-tools">'
                                     +  '<span id="dates-count">No days picked yet</span>'
                                     +  '<span><button type="button" id="dates-all">Pick all</button>'
                                     +  ' &middot; <button type="button" id="dates-none">Clear</button></span>'
                                     +  '</div>';
                            } else {
                                html += '<div class="date-tools"><span id="dates-count">No days picked yet</span></div>';
                            }

                            months.forEach(month => {
                                html += '<p class="date-month">' + esc(month.key) + '</p><div class="date-grid">';
                                month.items.forEach(entry => {
                                    const dow = entry.date.toLocaleDateString('en-US', { weekday: 'short' });
                                    const day = entry.date.getDate();
                                    const full = entry.date.toLocaleDateString('en-US', { weekday: 'long', month: 'long', day: 'numeric' });
                                    html += '<label class="date-chip" title="' + esc(full) + '">'
                                         +  '<input type="checkbox" name="campaign" value="' + esc(entry.campaign.id) + '">'
                                         +  '<span class="chip-face">'
                                         +  '<span class="chip-dow">' + esc(dow) + '</span>'
                                         +  '<span class="chip-day">' + day + '</span>'
                                         +  (entry.campaign.name ? '<span class="chip-name">' + esc(entry.campaign.name) + '</span>' : '')
                                         +  '</span></label>';
                                });
                                html += '</div>';
                            });

                            checkboxesDiv.innerHTML = html;

                            const countEl = document.getElementById('dates-count');
                            const refreshCount = () => {
                                const n = checkboxesDiv.querySelectorAll('input:checked').length;
                                countEl.textContent = n === 0
                                    ? 'No days picked yet'
                                    : n + (n === 1 ? ' day picked' : ' days picked');
                            };
                            checkboxesDiv.addEventListener('change', refreshCount);
                            const allBtn = document.getElementById('dates-all');
                            const noneBtn = document.getElementById('dates-none');
                            if (allBtn) {
                                allBtn.addEventListener('click', () => {
                                    checkboxesDiv.querySelectorAll('input[name="campaign"]').forEach(cb => { cb.checked = true; });
                                    refreshCount();
                                });
                                noneBtn.addEventListener('click', () => {
                                    checkboxesDiv.querySelectorAll('input[name="campaign"]').forEach(cb => { cb.checked = false; });
                                    refreshCount();
                                });
                            }
                        }
                    }
                } catch (error) {
                    console.error('Error loading campaigns:', error);
                    document.getElementById('step3-error').textContent = 'Failed to load selling dates';
                    document.getElementById('step3-error').classList.remove('hidden');
                }
            }

            // Step 3: Submit signup
            document.getElementById('step3-submit').addEventListener('click', async function() {
                const selectedDates = Array.from(document.querySelectorAll('#dates-checkboxes input:checked')).map(cb => cb.value);
                
                if (selectedDates.length === 0) {
                    document.getElementById('step3-error').textContent = 'Please select at least one date';
                    document.getElementById('step3-error').classList.remove('hidden');
                    return;
                }
                
                // The endpoint takes a flat name/phone/team_name. It was being
                // sent nested {team, user} objects, which arrived as nothing at
                // all - hence "Name, phone, and at least one campaign are
                // required" on every completed signup.
                if (!userData || !userData.name || !userData.phone) {
                    document.getElementById('step3-error').textContent = 'We lost your name and number. Please go back to step 1.';
                    document.getElementById('step3-error').classList.remove('hidden');
                    return;
                }
                if (!selectedTeam || !selectedTeam.name) {
                    document.getElementById('step3-error').textContent = 'Please go back and choose your team.';
                    document.getElementById('step3-error').classList.remove('hidden');
                    return;
                }

                try {
                    const response = await fetch(apiBase + '/signup', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json' },
                        body: JSON.stringify({
                            name: userData.name,
                            phone: userData.phone,
                            team_name: selectedTeam.name,
                            campaign_ids: selectedDates
                        })
                    });
                    
                    const result = await response.json();
                    
                    if (response.ok) {
                        document.getElementById('step3-success').textContent = 'Signup complete!';
                        document.getElementById('step3-success').classList.remove('hidden');
                        document.getElementById('step3-error').classList.add('hidden');
                        
                        // Reload signups and return to step 2
                        setTimeout(async () => {
                            await loadUserSignups();
                            selectedTeam = null;
                            document.getElementById('user-team-search').value = '';
                            showStep(2);
                        }, 1500);
                    } else {
                        throw new Error(result.message || 'Signup failed');
                    }
                } catch (error) {
                    console.error('Error submitting signup:', error);
                    document.getElementById('step3-error').textContent = error.message;
                    document.getElementById('step3-error').classList.remove('hidden');
                }
            });

            // Step 3: Back button
            document.getElementById('step3-back').addEventListener('click', () => showStep(2));

            // ========== MINI REGISTRATION PAGE ==========
            
            async function loadUserRegistrations() {
                document.querySelectorAll('.step-content').forEach(el => el.classList.add('hidden'));
                document.getElementById('mini-reg').classList.remove('hidden');
                
                try {
                    const response = await fetch(apiBase + '/my-signups?phone=' + encodeURIComponent(userData.phone) + '&name=' + encodeURIComponent(userData.name || ''));
                    if (response.headers.get('X-Signup-Token')) { window.subsalesSignupToken = response.headers.get('X-Signup-Token'); }
                    const data = await response.json();
                    
                    const regList = document.getElementById('reg-list');
                    if (!data || data.length === 0) {
                        regList.innerHTML = '<p>No registrations found.</p>';
                    } else {
                        regList.innerHTML = `
                            <table class="reg-table">
                                <thead>
                                    <tr>
                                        <th>Team</th>
                                        <th>Date</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    ${data.map(reg => {
                                        const date = new Date(reg.campaign_date + 'T00:00:00');
                                        const formatted = date.toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' });
                                        const teamDisplay = reg.campaign_name ? `${reg.team_name} - ${reg.campaign_name}` : reg.team_name;
                                        return `
                                            <tr>
                                                <td>${teamDisplay}</td>
                                                <td>${formatted}</td>
                                            </tr>
                                        `;
                                    }).join('')}
                                </tbody>
                            </table>
                        `;
                    }
                } catch (error) {
                    console.error('Error loading registrations:', error);
                }
            }

            document.getElementById('add-another-team').addEventListener('click', function() {
                selectedTeam = null;
                // Clear appropriate fields based on mode
                if (signupMode === 'legacy') {
                    document.getElementById('legacy-team-search').value = '';
                } else {
                    document.getElementById('user-team-search').value = '';
                }
                document.getElementById('mini-reg').classList.add('hidden');
                showStep(1);
            });

            // Initialize on page load
            loadSettings();
        </script>
    </body>
    </html>
    <?php
}

// Ensure geocode cache table exists (lightweight, called on demand)
function order_sync_ensure_geocode_table() {
    global $wpdb;
    $table = $wpdb->prefix . 'order_sync_geocodes';
    $charset = $wpdb->get_charset_collate();
    $sql = "CREATE TABLE IF NOT EXISTS {$table} (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        address_hash varchar(64) NOT NULL,
        address_normalized text NOT NULL,
        address text DEFAULT NULL,
        lat double DEFAULT NULL,
        lng double DEFAULT NULL,
        status varchar(32) DEFAULT 'unknown',
        updated_at datetime DEFAULT NULL,
        created_at datetime DEFAULT NULL,
        PRIMARY KEY (id),
        UNIQUE KEY address_hash (address_hash(64))
    ) {$charset};";
    $wpdb->query( $sql );
}

function order_sync_normalize_address( $addr ) {
    if ( ! $addr ) return '';
    $s = trim( preg_replace('/\s+/', ' ', str_replace( array("\n","\r"), ' ', $addr ) ) );
    
    // Remove any text after "USA" (including trailing numbers/zips) for Google Maps compatibility
    if ( preg_match( '/\bUSA\b/i', $s ) ) {
        $s = preg_replace( '/\bUSA\b.*/i', 'USA', $s );
        $s = trim( $s );
    }
    
    $s = strtolower( $s );
    return $s;
}

function order_sync_geocode_address( $address ) {
    global $wpdb;
    $address_norm = order_sync_normalize_address( $address );
    $hash = md5( $address_norm );
    $table = $wpdb->prefix . 'order_sync_geocodes';

    // ensure table exists
    order_sync_ensure_geocode_table();

    // check cache
    $row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE address_hash = %s LIMIT 1", $hash ), ARRAY_A );
    if ( $row && ! empty( $row['lat'] ) && ! empty( $row['lng'] ) && isset( $row['status'] ) && $row['status'] === 'OK' ) {
        return array( 'lat' => floatval( $row['lat'] ), 'lng' => floatval( $row['lng'] ), 'cached' => true );
    }

    $api_key = get_option( 'order_sync_google_maps_api_key', '' );
    if ( empty( $api_key ) ) {
        // store unknown status and return null
        $now = current_time( 'mysql' );
        if ( $row ) {
            $wpdb->update( $table, array( 'address_normalized' => $address_norm, 'status' => 'no_key', 'updated_at' => $now ), array( 'id' => intval( $row['id'] ) ), array( '%s', '%s', '%s' ), array( '%d' ) );
        } else {
            $wpdb->insert( $table, array( 'address_hash' => $hash, 'address_normalized' => $address_norm, 'status' => 'no_key', 'updated_at' => $now ), array( '%s', '%s', '%s', '%s' ) );
        }
        return null;
    }

    $url = 'https://maps.googleapis.com/maps/api/geocode/json?address=' . rawurlencode( $address ) . '&key=' . rawurlencode( $api_key );
    $resp = wp_remote_get( $url, array( 'timeout' => 10 ) );
    if ( is_wp_error( $resp ) ) return null;
    $body = wp_remote_retrieve_body( $resp );
    $json = json_decode( $body, true );
    $now = current_time( 'mysql' );
    if ( ! is_array( $json ) || ! isset( $json['status'] ) ) {
        if ( $row ) {
            $wpdb->update( $table, array( 'address_normalized' => $address_norm, 'status' => 'error', 'updated_at' => $now ), array( 'id' => intval( $row['id'] ) ), array( '%s', '%s', '%s' ), array( '%d' ) );
        } else {
            $wpdb->insert( $table, array( 'address_hash' => $hash, 'address_normalized' => $address_norm, 'status' => 'error', 'updated_at' => $now ), array( '%s', '%s', '%s', '%s' ) );
        }
        return null;
    }
    if ( isset( $json['status'] ) && $json['status'] === 'OK' && ! empty( $json['results'][0]['geometry']['location'] ) ) {
        $loc = $json['results'][0]['geometry']['location'];
        $lat = floatval( $loc['lat'] );
        $lng = floatval( $loc['lng'] );
        if ( $row ) {
            $wpdb->update( $table, array( 'address_normalized' => $address_norm, 'lat' => $lat, 'lng' => $lng, 'status' => 'OK', 'updated_at' => $now ), array( 'id' => intval( $row['id'] ) ), array( '%s', '%f', '%f', '%s', '%s' ), array( '%d' ) );
        } else {
            $wpdb->insert( $table, array( 'address_hash' => $hash, 'address_normalized' => $address_norm, 'lat' => $lat, 'lng' => $lng, 'status' => 'OK', 'updated_at' => $now ), array( '%s', '%s', '%f', '%f', '%s', '%s' ) );
        }
        return array( 'lat' => $lat, 'lng' => $lng, 'cached' => false );
    } else {
        $status = isset( $json['status'] ) ? $json['status'] : 'error';
        if ( $row ) {
            $wpdb->update( $table, array( 'address_normalized' => $address_norm, 'status' => $status, 'updated_at' => $now ), array( 'id' => intval( $row['id'] ) ), array( '%s', '%s', '%s' ), array( '%d' ) );
        } else {
            $wpdb->insert( $table, array( 'address_hash' => $hash, 'address_normalized' => $address_norm, 'status' => $status, 'updated_at' => $now ), array( '%s', '%s', '%s', '%s' ) );
        }
        return null;
    }
}

// Address Extracts admin page

// Handle generate delivery export (admin POST)
add_action( 'admin_post_subsales_generate_delivery', 'order_sync_handle_generate_delivery' );
function order_sync_handle_generate_delivery() {
    if ( ! current_user_can( 'manage_options' ) ) wp_die( 'Insufficient permissions' );
    if ( ! isset( $_POST['_wpnonce'] ) || ! wp_verify_nonce( $_POST['_wpnonce'], 'subsales_generate_delivery' ) ) wp_die( 'Invalid nonce' );

    global $wpdb;
    $table = $wpdb->prefix . 'ss_orders';

    // Delivery date is optional; when omitted export ALL orders.
    $delivery_date = isset( $_POST['delivery_date'] ) ? sanitize_text_field( $_POST['delivery_date'] ) : '';
    $start_address = isset( $_POST['start_address'] ) ? sanitize_text_field( $_POST['start_address'] ) : '';
    update_option( 'order_sync_delivery_start_address', $start_address );
    $driver_count = isset( $_POST['driver_count'] ) ? max(1, intval( $_POST['driver_count'] )) : 2;
    if ( ! empty( $delivery_date ) ) {
        $start_dt = $delivery_date . ' 00:00:00';
        $end_dt = $delivery_date . ' 23:59:59';
        $rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE created_at >= %s AND created_at <= %s AND deleted = 0 ORDER BY id ASC", $start_dt, $end_dt ), ARRAY_A );
    } else {
        // No date supplied: export all orders
        $rows = $wpdb->get_results( "SELECT * FROM {$table} WHERE deleted = 0 ORDER BY id ASC", ARRAY_A );
    }

    $configured_products = order_sync_get_products_config();

    // Build orders list, group by normalized address
    $by_address = array();
    foreach ( $rows as $r ) {
        $od = json_decode( $r['order_data'], true );
        if ( ! is_array( $od ) ) $od = array();

        // build products_map like other code
        $products_map = array();
        foreach ( $configured_products as $pconf ) { $products_map[ $pconf['id'] ] = 0; }

        if ( isset( $od['products'] ) && is_array( $od['products'] ) ) {
            foreach ( $od['products'] as $pr ) {
                $qty = isset( $pr['qty'] ) ? intval( $pr['qty'] ) : 0;
                $pid = isset( $pr['id'] ) ? $pr['id'] : null;
                if ( $qty > 0 && $pid ) {
                    if ( ! isset( $products_map[ $pid ] ) ) $products_map[ $pid ] = 0;
                    $products_map[ $pid ] += $qty;
                }
            }
        } else {
            // fallback legacy fields
            foreach ( $configured_products as $p ) {
                $pid = $p['id'];
                $labels = array( $pid . 'Qty', $pid . '_qty', $pid );
                foreach ( $labels as $k ) {
                    if ( isset( $od[ $k ] ) ) {
                        $q = intval( $od[ $k ] );
                        if ( $q > 0 ) {
                            if ( ! isset( $products_map[ $pid ] ) ) $products_map[ $pid ] = 0;
                            $products_map[ $pid ] += $q;
                        }
                        break;
                    }
                }
            }
        }

        // skip donations / orders with no product quantities
        $total_qty = array_sum( array_values( $products_map ) );
        if ( $total_qty <= 0 ) continue;

        // extract fields
        $team_name = '';
        if ( ! empty( $r['team_id'] ) ) {
            $t = $wpdb->get_row( $wpdb->prepare( "SELECT name FROM {$wpdb->prefix}ss_teams WHERE id = %d", intval( $r['team_id'] ) ) );
            $team_name = $t ? $t->name : '';
        }
        // Get seller name - if not in order data, look up by user_id
        $seller = isset( $od['entered_by_name'] ) ? $od['entered_by_name'] : ( isset( $od['seller'] ) ? $od['seller'] : ( isset( $od['user'] ) ? $od['user'] : '' ) );
        if ( empty( $seller ) && ! empty( $r['user_id'] ) ) {
            $member = $wpdb->get_row( $wpdb->prepare( "SELECT name FROM {$wpdb->prefix}ss_team_members WHERE id = %d", intval( $r['user_id'] ) ) );
            $seller = $member ? $member->name : 'Unknown (ID: ' . $r['user_id'] . ')';
        }
        $customer = isset( $od['customerName'] ) ? $od['customerName'] : ( isset( $od['customer'] ) ? $od['customer'] : ( isset( $od['name'] ) ? $od['name'] : '' ) );
        $phone = isset( $od['cellNumber'] ) ? $od['cellNumber'] : ( isset( $od['cell'] ) ? $od['cell'] : ( isset( $od['phone'] ) ? $od['phone'] : '' ) );
        $address_raw = isset( $od['address'] ) ? $od['address'] : ( isset( $od['formatted_address'] ) ? $od['formatted_address'] : '' );
        $addr_norm = order_sync_normalize_address( $address_raw );
        if ( empty( $addr_norm ) ) continue; // skip if no address

        // products string
        $prod_strs = array();
        foreach ( $products_map as $pid => $q ) {
            if ( $q > 0 ) {
                // find product name
                $pname = $pid;
                foreach ( $configured_products as $pconf ) { if ( $pconf['id'] === $pid ) { $pname = $pconf['name']; break; } }
                $prod_strs[] = $pname . ' × ' . intval( $q );
            }
        }

        $entry = array(
            'order_id' => $r['order_id'],
            'team' => $team_name,
            'seller' => $seller,
            'address_raw' => $address_raw,
            'address_norm' => $addr_norm,
            'products_map' => $products_map,
            'products_str' => implode('; ', $prod_strs),
            'customer' => $customer,
            'phone' => $phone,
            'total_qty' => $total_qty,
        );

        // combine by normalized address
        if ( ! isset( $by_address[ $addr_norm ] ) ) {
            $by_address[ $addr_norm ] = array( 'address_raw' => $address_raw, 'orders' => array() );
        }
        $by_address[ $addr_norm ]['orders'][] = $entry;
    }

    // build flattened list of manifest rows: combine duplicate addresses into single row with aggregated product counts and order ids
    $manifest_rows = array();
    foreach ( $by_address as $addr_norm => $group ) {
        $combined_products = array();
        foreach ( $configured_products as $p ) { $combined_products[ $p['id'] ] = 0; }
        $order_ids = array();
        $team = '';
        $seller = '';
        $customer = '';
        $phone = '';
        foreach ( $group['orders'] as $o ) {
            $order_ids[] = $o['order_id'];
            foreach ( $o['products_map'] as $pid => $q ) { if ( ! isset( $combined_products[ $pid ] ) ) $combined_products[ $pid ] = 0; $combined_products[ $pid ] += intval( $q ); }
            // keep first non-empty team/seller/customer/phone as representative (driver manifest will include order ids)
            if ( empty( $team ) && ! empty( $o['team'] ) ) $team = $o['team'];
            if ( empty( $seller ) && ! empty( $o['seller'] ) ) $seller = $o['seller'];
            if ( empty( $customer ) && ! empty( $o['customer'] ) ) $customer = $o['customer'];
            if ( empty( $phone ) && ! empty( $o['phone'] ) ) $phone = $o['phone'];
        }
        // build products string
        $prod_list = array();
        foreach ( $combined_products as $pid => $q ) {
            if ( $q > 0 ) {
                $pname = $pid;
                foreach ( $configured_products as $pconf ) { if ( $pconf['id'] === $pid ) { $pname = $pconf['name']; break; } }
                $prod_list[] = $pname . ' × ' . intval( $q );
            }
        }

        $manifest_rows[] = array(
            'address_raw' => $group['address_raw'],
            'address_norm' => $addr_norm,
            'products_map' => $combined_products,
            'products_str' => implode('; ', $prod_list),
            'order_ids' => $order_ids,
            'team' => $team,
            'seller' => $seller,
            'customer' => $customer,
            'phone' => $phone,
        );
    }

    // Assign to drivers evenly by order count (user requested even distribution by orders).
    // Use a greedy assignment: sort manifest rows by descending order count and assign each row
    // to the driver that currently has the fewest assigned orders. This balances number of
    // orders per driver even when some addresses represent multiple orders.
    $drivers = array();
    $driver_counts = array();
    for ( $i = 1; $i <= $driver_count; $i++ ) { $drivers[ $i ] = array(); $driver_counts[ $i ] = 0; }

    // sort manifest rows by descending number of orders at that address
    usort( $manifest_rows, function( $a, $b ) {
        $ca = isset( $a['order_ids'] ) ? count( $a['order_ids'] ) : 0;
        $cb = isset( $b['order_ids'] ) ? count( $b['order_ids'] ) : 0;
        return $cb - $ca;
    } );

    foreach ( $manifest_rows as $mr ) {
        $count_here = isset( $mr['order_ids'] ) ? count( $mr['order_ids'] ) : 1;
        // find driver with minimum assigned orders
        $min_driver = null;
        $min_count = null;
        foreach ( $driver_counts as $dnum => $cnt ) {
            if ( $min_driver === null || $cnt < $min_count ) { $min_driver = $dnum; $min_count = $cnt; }
        }
        $drivers[ $min_driver ][] = $mr;
        $driver_counts[ $min_driver ] += $count_here;
    }

    // If no orders were found or no manifest rows after filtering, redirect back with a notice
    if ( empty( $rows ) ) {
        $msg = rawurlencode( 'No orders found for ' . $delivery_date );
        wp_safe_redirect( admin_url( 'admin.php?page=subsales-delivery&subsales_delivery_result=' . $msg ) );
        exit;
    }
    if ( empty( $manifest_rows ) ) {
        $msg = rawurlencode( 'No valid product orders found for ' . $delivery_date . '. Check products configuration and order data.' );
        wp_safe_redirect( admin_url( 'admin.php?page=subsales-delivery&subsales_delivery_result=' . $msg ) );
        exit;
    }

    // Stream CSV: single CSV with Driver column and per-product columns
    $filename = 'delivery_manifest_' . ( $delivery_date ? $delivery_date : 'all' ) . '_' . date('Ymd_His') . '.csv';
    header( 'Content-Type: text/csv; charset=utf-8' );
    header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
    $out = fopen( 'php://output', 'w' );
    // header row: Driver, Address, <product columns...>, Customer, Phone, Seller
    $headers = array( 'Driver', 'Address' );
    foreach ( $configured_products as $pcol ) { $headers[] = $pcol['name']; }
    $headers = array_merge( $headers, array( 'Customer Name', 'Phone', 'Seller' ) );
    fputcsv( $out, $headers );

    foreach ( $drivers as $dnum => $drows ) {
        foreach ( $drows as $r ) {
            $row = array();
            $row[] = $dnum;
            $row[] = $r['address_raw'];
            // product columns
            foreach ( $configured_products as $pcol ) {
                $pid = $pcol['id'];
                $row[] = isset( $r['products_map'][ $pid ] ) ? intval( $r['products_map'][ $pid ] ) : 0;
            }
            $row[] = $r['customer'];
            $row[] = $r['phone'];
            $row[] = $r['seller'];
            fputcsv( $out, $row );
        }
    }
    fclose( $out );
    exit;
}

// The campaigns calendar is no longer its own admin page - it is included by the
// Seasons page's "Sales Days" tab and by the season-setup wizard. Two dead
// wrappers that also included it were removed: campaigns-page.php binds its ~17
// jQuery handlers directly rather than by delegation, so any second include in
// the same request double-fires every AJAX call it makes.

// Delivery Distribution Breakdown page - shows how orders are distributed to members
function subsales_delivery_breakdown_page() {
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_die( __( 'You do not have sufficient permissions to access this page.' ) );
    }
    include SUBSALES_PLUGIN_PATH . 'admin/delivery-breakdown-page.php';
}

// System Logs page - view all logging activity with filters
/**
 * Address Coverage Report Page
 * Shows which orders have coordinates and which need geocoding
 * 
 * @since 2.4.19
 */
function subsales_address_coverage_page() {
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_die( __( 'You do not have sufficient permissions to access this page.' ) );
    }
    include SUBSALES_PLUGIN_PATH . 'admin/address-coverage-report.php';
}

/**
 * Address Validation Page
 */
/**
 * GPS Proximity Search Page
 */
function subsales_gps_proximity_page() {
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_die( __( 'You do not have sufficient permissions to access this page.' ) );
    }
    include SUBSALES_PLUGIN_PATH . 'admin/gps-proximity-report.php';
}

/**
 * Order Entry Distance Analysis Page
 * 
 * @since 2.4.65
 */
function subsales_order_entry_distance_page() {
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_die( __( 'You do not have sufficient permissions to access this page.' ) );
    }
    include SUBSALES_PLUGIN_PATH . 'admin/order-entry-distance-report.php';
}

/**
 * Turn debug logging on or off for one session or one seller.
 *
 * The heartbeat already carries the answer back to the device, so this takes
 * effect on that seller's next ping - within thirty seconds - without them
 * doing anything or being told.
 */
add_action( 'admin_post_subsales_debug_watch', 'subsales_handle_debug_watch' );
function subsales_handle_debug_watch() {
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_die( 'Insufficient permissions' );
    }
    check_admin_referer( 'subsales_debug_watch' );

    $op    = isset( $_POST['op'] ) ? sanitize_text_field( wp_unslash( $_POST['op'] ) ) : '';
    $type  = isset( $_POST['type'] ) && 'user' === $_POST['type'] ? 'user' : 'session';
    $id    = isset( $_POST['id'] ) ? sanitize_text_field( wp_unslash( $_POST['id'] ) ) : '';
    $label = isset( $_POST['label'] ) ? sanitize_text_field( wp_unslash( $_POST['label'] ) ) : '';

    if ( '' !== $id ) {
        if ( 'stop' === $op ) {
            Subsales_Database::stop_debug_watch( $type, $id );
            $notice = 'stopped';
        } else {
            // "All day" means the rest of today in the site's own timezone, not
            // a rolling 24 hours - an admin watching a sale day expects it to
            // stop when the day does.
            $until = ( 'user' === $type )
                ? strtotime( 'tomorrow midnight', current_time( 'timestamp' ) ) - current_time( 'timestamp' ) + time()
                : 0;
            Subsales_Database::start_debug_watch( $type, $id, $until, $label );
            $notice = ( 'user' === $type ) ? 'started_day' : 'started_session';
        }
    } else {
        $notice = 'error';
    }

    wp_safe_redirect( add_query_arg(
        array( 'page' => 'subsales-logs', 'watch' => $notice ),
        admin_url( 'admin.php' )
    ) );
    exit;
}

/**
 * The log list's WHERE clause, built in one place.
 *
 * Both the rendered page and the tail endpoint use this, so a filter can never
 * mean one thing on screen and another in the poll that updates it.
 *
 * @param array $args level, category, source, date_range, search, show_debug, follow_user
 * @return string
 */
function subsales_logs_where_sql( $args ) {
    global $wpdb;

    $args  = array_merge( array(
        'level' => 'all', 'category' => 'all', 'source' => 'all',
        'date_range' => 'today', 'search' => '', 'show_debug' => false, 'follow_user' => '',
    ), $args );
    $where = array( '1=1' );

    if ( 'all' !== $args['level'] ) {
        $where[] = $wpdb->prepare( 'log_level = %s', strtoupper( $args['level'] ) );
    }
    if ( 'all' !== $args['category'] ) {
        $where[] = $wpdb->prepare( 'category = %s', $args['category'] );
    }
    if ( 'all' !== $args['source'] ) {
        $where[] = $wpdb->prepare( 'source = %s', $args['source'] );
    }

    switch ( $args['date_range'] ) {
        case 'hour':
            $where[] = 'created_at >= DATE_SUB(NOW(), INTERVAL 1 HOUR)';
            break;
        case 'today':
            $where[] = 'DATE(created_at) = CURDATE()';
            break;
        case 'week':
            $where[] = 'created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)';
            break;
    }

    if ( empty( $args['show_debug'] ) ) {
        $where[] = 'is_debug = 0';
    }
    if ( '' !== $args['search'] ) {
        $where[] = $wpdb->prepare( 'message LIKE %s', '%' . $wpdb->esc_like( $args['search'] ) . '%' );
    }
    // Watching one seller is the usual reason to be on this screen at all.
    if ( '' !== $args['follow_user'] ) {
        $where[] = $wpdb->prepare( 'user_name = %s', $args['follow_user'] );
    }

    return implode( ' AND ', $where );
}

/**
 * Entries newer than the last one the page has shown.
 *
 * The page used to reload itself every five seconds, which threw away the
 * reader's scroll position, closed any open context, and refetched the whole
 * admin page to show a handful of new rows. This returns just the new ones.
 */
add_action( 'wp_ajax_subsales_tail_logs', 'subsales_ajax_tail_logs' );
function subsales_ajax_tail_logs() {
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_send_json_error( 'Insufficient permissions', 403 );
    }
    check_ajax_referer( 'subsales_tail_logs', 'nonce' );

    global $wpdb;
    $after_id = isset( $_POST['after_id'] ) ? intval( $_POST['after_id'] ) : 0;

    $where_sql = subsales_logs_where_sql( array(
        'level'       => isset( $_POST['level'] ) ? sanitize_text_field( wp_unslash( $_POST['level'] ) ) : 'all',
        'category'    => isset( $_POST['category'] ) ? sanitize_text_field( wp_unslash( $_POST['category'] ) ) : 'all',
        'source'      => isset( $_POST['source'] ) ? sanitize_text_field( wp_unslash( $_POST['source'] ) ) : 'all',
        'date_range'  => isset( $_POST['date_range'] ) ? sanitize_text_field( wp_unslash( $_POST['date_range'] ) ) : 'today',
        'search'      => isset( $_POST['search'] ) ? sanitize_text_field( wp_unslash( $_POST['search'] ) ) : '',
        'show_debug'  => ! empty( $_POST['show_debug'] ),
        'follow_user' => isset( $_POST['follow_user'] ) ? sanitize_text_field( wp_unslash( $_POST['follow_user'] ) ) : '',
    ) );

    // Capped: a burst while the tab was in the background should not return the
    // whole table, and anything past this is caught by the next poll.
    $rows = $wpdb->get_results( $wpdb->prepare(
        "SELECT id, created_at, log_level, category, source, user_name, message, context_json
         FROM {$wpdb->prefix}ss_logs
         WHERE {$where_sql} AND id > %d
         ORDER BY id DESC LIMIT 200",
        $after_id
    ), ARRAY_A );

    $out = array();
    foreach ( array_reverse( (array) $rows ) as $row ) {
        $out[] = array(
            'id'      => intval( $row['id'] ),
            'time'    => $row['created_at'],
            'level'   => $row['log_level'],
            'cat'     => $row['category'],
            'source'  => $row['source'],
            'user'    => $row['user_name'] ? $row['user_name'] : '-',
            'message' => $row['message'],
            'context' => $row['context_json'],
        );
    }

    wp_send_json_success( array( 'rows' => $out ) );
}

/**
 * Tab bar shared by the Logs page and its App Sessions tab.
 *
 * @param string $active 'logs' or 'sessions'.
 */
function subsales_logs_nav_tabs( $active ) {
    ?>
    <h2 class="nav-tab-wrapper">
        <a href="?page=subsales-logs" class="nav-tab <?php echo $active === 'sessions' ? 'nav-tab-active' : ''; ?>">App Sessions</a>
        <a href="?page=subsales-logs&amp;tab=logs" class="nav-tab <?php echo $active === 'logs' ? 'nav-tab-active' : ''; ?>">System Logs</a>
    </h2>
    <?php
}

/**
 * Logs Page - two tabs: System Logs (default) and App Sessions.
 *
 * Server-side branching (the Teams page pattern) rather than hash tabs: only the
 * active tab's PHP runs, so the two pages' `paged` params and auto-refresh timers
 * can never collide.
 */
function subsales_logs_page() {
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_die( __( 'You do not have sufficient permissions to access this page.' ) );
    }

    // App Sessions is where an admin starts: who is on the app right now, and
    // the controls for watching one of them. System Logs is where you go after.
    if ( ! isset( $_GET['tab'] ) || 'logs' !== $_GET['tab'] ) {
        subsales_pwa_sessions_page();
        return;
    }

    global $wpdb;
    $logs_table = $wpdb->prefix . 'ss_logs';
    
    // Handle debug mode toggle via AJAX (handled separately)
    $debug_enabled = get_option( 'subsales_debug_logging_enabled', false );
    $debug_started = get_option( 'subsales_debug_logging_started', 0 );
    $debug_remaining = 0;
    if ( $debug_enabled && $debug_started ) {
        $elapsed = time() - $debug_started;
        $debug_remaining = max( 0, ( 24 * 3600 ) - $elapsed );
    }
    
    // Get filter parameters
    $level_filter = isset( $_GET['level'] ) ? sanitize_text_field( $_GET['level'] ) : 'all';
    $category_filter = isset( $_GET['category'] ) ? sanitize_text_field( $_GET['category'] ) : 'all';
    $source_filter = isset( $_GET['source'] ) ? sanitize_text_field( $_GET['source'] ) : 'all';
    $date_filter = isset( $_GET['date_range'] ) ? sanitize_text_field( $_GET['date_range'] ) : 'today';
    $search_query = isset( $_GET['search'] ) ? sanitize_text_field( $_GET['search'] ) : '';
    
    // Show debug logs by default when debug mode is active, or when explicitly requested
    // User can uncheck the box to hide them
    $show_debug_default = $debug_enabled ? '1' : '0';
    $show_debug = isset( $_GET['show_debug'] ) ? ( $_GET['show_debug'] === '1' ) : ( $show_debug_default === '1' );
    
    $follow_user = isset( $_GET['follow_user'] ) ? sanitize_text_field( $_GET['follow_user'] ) : '';

    $where_sql = subsales_logs_where_sql( array(
        'level'       => $level_filter,
        'category'    => $category_filter,
        'source'      => $source_filter,
        'date_range'  => $date_filter,
        'search'      => $search_query,
        'show_debug'  => $show_debug,
        'follow_user' => $follow_user,
    ) );
    
    // Pagination
    $per_page = 500;
    // Prefixed so it can't collide with the App Sessions tab's own pager.
    $page = isset( $_GET['logs_paged'] ) ? max( 1, intval( $_GET['logs_paged'] ) ) : 1;
    $offset = ( $page - 1 ) * $per_page;
    
    // Get total count
    $total_count = $wpdb->get_var( "SELECT COUNT(*) FROM {$logs_table} WHERE {$where_sql}" );
    
    // Get logs
    $logs = $wpdb->get_results(
        "SELECT * FROM {$logs_table} 
         WHERE {$where_sql} 
         ORDER BY created_at DESC 
         LIMIT {$per_page} OFFSET {$offset}",
        ARRAY_A
    );
    
    $total_pages = ceil( $total_count / $per_page );
    
    ?>
    <div class="wrap subsales-logs-page">
        <h1>System Logs</h1>
        <?php subsales_logs_nav_tabs( 'logs' ); ?>
        <style>
          /* New rows arrive at the top and fade their highlight, so a long watch
             does not end up entirely yellow. */
          #logs-table-body tr.logs-new{ background:#fff8dc !important; transition:background 1.2s ease-out; }
        </style>

        <!-- Debug Diagnostics -->
        <?php if ( isset( $_GET['diagnostics'] ) && $_GET['diagnostics'] === '1' ): ?>
        <div class="notice notice-info" style="padding: 20px; margin: 20px 0;">
            <h2>🔍 Debug System Diagnostics</h2>
            
            <h3>Option Values:</h3>
            <table class="wp-list-table widefat" style="margin: 10px 0;">
                <tr>
                    <td><strong>subsales_debug_logging_enabled</strong></td>
                    <td><code><?php var_dump( get_option( 'subsales_debug_logging_enabled', 'NOT SET' ) ); ?></code></td>
                </tr>
                <tr>
                    <td><strong>subsales_debug_logging_started</strong></td>
                    <td><code><?php var_dump( get_option( 'subsales_debug_logging_started', 'NOT SET' ) ); ?></code></td>
                </tr>
                <tr>
                    <td><strong>Current Time</strong></td>
                    <td><code><?php echo time(); ?></code> (<?php echo date( 'Y-m-d H:i:s', time() ); ?>)</td>
                </tr>
                <tr>
                    <td><strong>Started Time</strong></td>
                    <td><code><?php echo $debug_started; ?></code> 
                        <?php if ( $debug_started ): ?>
                            (<?php echo date( 'Y-m-d H:i:s', $debug_started ); ?>)
                        <?php endif; ?>
                    </td>
                </tr>
                <tr>
                    <td><strong>Elapsed Seconds</strong></td>
                    <td><code><?php echo $debug_started ? ( time() - $debug_started ) : 'N/A'; ?></code></td>
                </tr>
                <tr>
                    <td><strong>Remaining Seconds</strong></td>
                    <td><code><?php echo $debug_remaining; ?></code></td>
                </tr>
            </table>
            
            <h3>Calculated Values:</h3>
            <pre><?php
                echo "debug_enabled: " . var_export( $debug_enabled, true ) . "\n";
                echo "debug_started: " . var_export( $debug_started, true ) . "\n";
                echo "debug_remaining: " . var_export( $debug_remaining, true ) . "\n";
                echo "24 hours in seconds: 86400\n";
                if ( $debug_started ) {
                    echo "Should expire at: " . date( 'Y-m-d H:i:s', $debug_started + 86400 ) . "\n";
                }
            ?></pre>
            
            <h3>Test Log Entry:</h3>
            <?php
                // Write a test log with DEBUG level
                $test_time = time();
                Subsales_Database::log( 'DEBUG', 'system', 'Diagnostics test log entry at ' . date('Y-m-d H:i:s', $test_time), array(
                    'test_id' => $test_time,
                    'debug_enabled' => $debug_enabled,
                    'debug_started' => $debug_started
                ), 'diagnostics' );
                echo '<p style="color: green;">✓ Test DEBUG log written at ' . date('Y-m-d H:i:s', $test_time) . '</p>';
            ?>
            
            <h3>Recent Logs from Database:</h3>
            <?php
                global $wpdb;
                $logs_table = $wpdb->prefix . 'ss_logs';
                $recent_logs = $wpdb->get_results( "SELECT * FROM {$logs_table} ORDER BY created_at DESC LIMIT 5", ARRAY_A );
                echo '<pre>';
                print_r( $recent_logs );
                echo '</pre>';
            ?>
            
            <p><a href="?page=subsales-logs" class="button">Back to Logs (without diagnostics)</a></p>
        </div>
        <?php endif; ?>
        
        <!-- Debug Mode Toggle -->
        <div class="subsales-debug-toggle" style="background: #fff; border-left: 4px solid <?php echo $debug_enabled ? '#ffc107' : '#ddd'; ?>; border: 1px solid #ddd; border-left: 4px solid <?php echo $debug_enabled ? '#ffc107' : '#ddd'; ?>; padding: 15px; margin: 20px 0; border-radius: 4px; box-shadow: 0 1px 3px rgba(0,0,0,0.1);">
            <div style="display: flex; justify-content: space-between; align-items: center;">
                <div>
                    <strong>Debug Logging:</strong> 
                    <span id="debug-status"><?php echo $debug_enabled ? 'ACTIVE' : 'Disabled'; ?></span>
                    <?php if ( $debug_enabled && $debug_remaining > 0 ): ?>
                        <span id="debug-timer" style="margin-left: 10px; font-family: monospace;">
                            (<?php echo gmdate( 'H:i:s', $debug_remaining ); ?> remaining)
                        </span>
                    <?php endif; ?>
                    <a href="?page=subsales-logs&diagnostics=1" class="button button-small" style="margin-left: 15px;">Run Diagnostics</a>
                </div>
                <button id="toggle-debug-btn" class="button button-<?php echo $debug_enabled ? 'secondary' : 'primary'; ?>">
                    <?php echo $debug_enabled ? 'Disable Debug Mode' : 'Enable Debug Mode'; ?>
                </button>
            </div>
            <?php if ( $debug_enabled ): ?>
                <p style="margin: 10px 0 0 0; font-size: 12px; color: #856404;">
                    ⚠️ Debug mode generates high volume logs. It will automatically disable after 24 hours.
                </p>
            <?php endif; ?>
        </div>
        
        <!-- Filters -->
        <form method="get" action="" style="background: #fff; padding: 15px; border: 1px solid #ddd; margin-bottom: 20px;">
            <input type="hidden" name="page" value="subsales-logs">
            <input type="hidden" name="tab" value="logs">

            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 10px; margin-bottom: 10px;">
                <div>
                    <label>Log Level:</label>
                    <select name="level">
                        <option value="all" <?php selected( $level_filter, 'all' ); ?>>All Levels</option>
                        <option value="debug" <?php selected( $level_filter, 'debug' ); ?>>DEBUG</option>
                        <option value="info" <?php selected( $level_filter, 'info' ); ?>>INFO</option>
                        <option value="warning" <?php selected( $level_filter, 'warning' ); ?>>WARNING</option>
                        <option value="error" <?php selected( $level_filter, 'error' ); ?>>ERROR</option>
                        <option value="critical" <?php selected( $level_filter, 'critical' ); ?>>CRITICAL</option>
                    </select>
                </div>
                
                <div>
                    <label>Category:</label>
                    <select name="category">
                        <option value="all" <?php selected( $category_filter, 'all' ); ?>>All Categories</option>
                        <option value="auth" <?php selected( $category_filter, 'auth' ); ?>>Authentication</option>
                        <option value="orders" <?php selected( $category_filter, 'orders' ); ?>>Orders</option>
                        <option value="sync" <?php selected( $category_filter, 'sync' ); ?>>Sync</option>
                        <option value="api" <?php selected( $category_filter, 'api' ); ?>>API</option>
                        <option value="zip" <?php selected( $category_filter, 'zip' ); ?>>ZIP Extracts</option>
                        <option value="system" <?php selected( $category_filter, 'system' ); ?>>System</option>
                    </select>
                </div>
                
                <div>
                    <label>Source:</label>
                    <select name="source">
                        <option value="all" <?php selected( $source_filter, 'all' ); ?>>All Sources</option>
                        <option value="admin" <?php selected( $source_filter, 'admin' ); ?>>Admin</option>
                        <option value="pwa" <?php selected( $source_filter, 'pwa' ); ?>>PWA</option>
                        <option value="api" <?php selected( $source_filter, 'api' ); ?>>API</option>
                        <option value="cron" <?php selected( $source_filter, 'cron' ); ?>>Cron</option>
                    </select>
                </div>
                
                <div>
                    <label>Time Range:</label>
                    <select name="date_range">
                        <option value="hour" <?php selected( $date_filter, 'hour' ); ?>>Last Hour</option>
                        <option value="today" <?php selected( $date_filter, 'today' ); ?>>Today</option>
                        <option value="week" <?php selected( $date_filter, 'week' ); ?>>Last 7 Days</option>
                    </select>
                </div>
                
                <div>
                    <?php
                    // Watching one seller is the usual reason to be on this
                    // screen, so make it a filter rather than something to scan
                    // for. Names come from who has actually logged something.
                    global $wpdb;
                    $log_users = $wpdb->get_col( "SELECT DISTINCT user_name FROM {$wpdb->prefix}ss_logs WHERE user_name <> '' ORDER BY user_name ASC" );
                    ?>
                    <label for="follow-user-select"><strong>Follow seller</strong></label><br>
                    <select id="follow-user-select" name="follow_user" style="min-width:170px">
                        <option value="">Everyone</option>
                        <?php foreach ( $log_users as $log_user ) : ?>
                            <option value="<?php echo esc_attr( $log_user ); ?>" <?php selected( $follow_user, $log_user ); ?>><?php echo esc_html( $log_user ); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div>
                    <label>
                        <input type="checkbox" id="show-debug-toggle" name="show_debug" value="1" <?php checked( $show_debug ); ?>>
                        Include DEBUG Logs
                    </label>
                    <?php if ( $debug_enabled ): ?>
                        <br><small style="color: #28a745;">✓ Debug mode active - DEBUG logs shown by default</small>
                    <?php else: ?>
                        <br><small style="color: #6c757d;">Debug mode off - check to view old DEBUG logs</small>
                    <?php endif; ?>
                </div>
            </div>
            
            <div style="display: flex; gap: 10px; align-items: flex-end;">
                <div style="flex: 1;">
                    <label>Search Message:</label>
                    <input type="text" name="search" value="<?php echo esc_attr( $search_query ); ?>" style="width: 100%;" placeholder="Search log messages...">
                </div>
                
                <button type="submit" class="button button-primary">Apply Filters</button>
                <a href="?page=subsales-logs" class="button">Reset</a>
                <button type="button" id="download-logs-btn" class="button">Download Current View</button>
                <label style="margin-left: 15px;">
                    <input type="checkbox" id="auto-refresh-toggle" checked> Auto-refresh (5s)
                </label>
            </div>
        </form>
        
        <!-- Logs Table -->
        <div class="logs-container">
            <p><strong><?php echo number_format( $total_count ); ?></strong> log entries found</p>
            
            <table class="wp-list-table widefat fixed striped" id="logs-table">
                <thead>
                    <tr>
                        <th style="width: 140px;">Time</th>
                        <th style="width: 80px;">Level</th>
                        <th style="width: 100px;">Category</th>
                        <th style="width: 80px;">Source</th>
                        <th style="width: 120px;">User</th>
                        <th>Message</th>
                        <th style="width: 60px;">Details</th>
                    </tr>
                </thead>
                <tbody id="logs-table-body">
                    <?php if ( empty( $logs ) ): ?>
                        <tr class="logs-empty"><td colspan="7" style="text-align: center; padding: 40px;">No logs found matching your filters.</td></tr>
                    <?php else: ?>
                        <?php foreach ( $logs as $log ): 
                            $level_class = 'log-level-' . strtolower( $log['log_level'] );
                            $has_context = ! empty( $log['context_json'] );
                        ?>
                            <tr class="<?php echo esc_attr( $level_class ); ?>" data-log-id="<?php echo intval( $log['id'] ); ?>">
                                <td><?php echo esc_html( $log['created_at'] ); ?></td>
                                <td><span class="log-badge log-badge-<?php echo esc_attr( strtolower( $log['log_level'] ) ); ?>"><?php echo esc_html( $log['log_level'] ); ?></span></td>
                                <td><?php echo esc_html( $log['category'] ); ?></td>
                                <td><?php echo esc_html( $log['source'] ); ?></td>
                                <td><?php echo $log['user_name'] ? esc_html( $log['user_name'] ) : '-'; ?></td>
                                <td><?php echo esc_html( $log['message'] ); ?></td>
                                <td>
                                    <?php if ( $has_context ): ?>
                                        <button class="button button-small view-context-btn" data-context="<?php echo esc_attr( $log['context_json'] ); ?>">View</button>
                                    <?php else: ?>
                                        -
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
            
            <!-- Pagination -->
            <?php if ( $total_pages > 1 ): ?>
                <div class="tablenav" style="margin-top: 20px;">
                    <div class="tablenav-pages">
                        <?php
                        $page_links = paginate_links( array(
                            'base' => add_query_arg( 'logs_paged', '%#%' ),
                            'format' => '',
                            'prev_text' => '&laquo; Previous',
                            'next_text' => 'Next &raquo;',
                            'total' => $total_pages,
                            'current' => $page
                        ) );
                        echo $page_links;
                        ?>
                    </div>
                </div>
            <?php endif; ?>
        </div>
        
        <!-- Context Modal -->
        <div id="context-modal" style="display: none; position: fixed; top: 0; left: 0; right: 0; bottom: 0; background: rgba(0,0,0,0.7); z-index: 100000; align-items: center; justify-content: center;">
            <div style="background: #fff; padding: 20px; border-radius: 4px; max-width: 800px; max-height: 80vh; overflow: auto;">
                <h2>Log Context Details</h2>
                <pre id="context-content" style="background: #f5f5f5; padding: 15px; border-radius: 4px; overflow-x: auto;"></pre>
                <button class="button" id="close-context-modal">Close</button>
            </div>
        </div>
    </div>
    
    <style>
        .log-badge {
            display: inline-block;
            padding: 3px 8px;
            border-radius: 3px;
            font-size: 11px;
            font-weight: bold;
            text-transform: uppercase;
        }
        .log-badge-debug { background: #6c757d; color: #fff; }
        .log-badge-info { background: #0d6efd; color: #fff; }
        .log-badge-warning { background: #ffc107; color: #000; }
        .log-badge-error { background: #dc3545; color: #fff; }
        .log-badge-critical { background: #6f2232; color: #fff; }
        
        .log-level-error td { background-color: #fff5f5; }
        .log-level-critical td { background-color: #ffe6e6; }
        .log-level-warning td { background-color: #fffbf0; }
    </style>
    
    <script>
    jQuery(document).ready(function($) {
        // Debug toggle
        $('#toggle-debug-btn').on('click', function() {
            const btn = $(this);
            btn.prop('disabled', true).text('Processing...');
            
            $.post(ajaxurl, {
                action: 'subsales_toggle_debug',
                nonce: '<?php echo wp_create_nonce( 'subsales_toggle_debug' ); ?>'
            }, function(response) {
                if (response.success) {
                    location.reload();
                } else {
                    alert('Error: ' + (response.data || 'Unknown error'));
                    btn.prop('disabled', false);
                }
            });
        });
        
        // View context modal.
        // Delegated, not bound to the buttons present at load: the live tail
        // prepends rows as they arrive, and those buttons had no handler, so
        // View did nothing on exactly the rows someone is watching for.
        $(document).on('click', '.view-context-btn', function() {
            let context = $(this).data('context');
            if (context === undefined || context === null || context === '') {
                context = $(this).attr('data-context') || '';
            }
            if (context === '' ) {
                $('#context-content').text('This entry has no extra detail recorded.');
                $('#context-modal').css('display', 'flex');
                return;
            }
            
            // If context is already an object (jQuery auto-parsed it), stringify it
            if (typeof context === 'object') {
                try {
                    const formatted = JSON.stringify(context, null, 2);
                    $('#context-content').text(formatted);
                } catch(e) {
                    $('#context-content').text(String(context));
                }
            } else if (typeof context === 'string') {
                // If it's a string, try to parse and format it
                try {
                    const formatted = JSON.stringify(JSON.parse(context), null, 2);
                    $('#context-content').text(formatted);
                } catch(e) {
                    $('#context-content').text(context);
                }
            } else {
                $('#context-content').text(String(context));
            }
            
            $('#context-modal').css('display', 'flex');
        });
        
        $('#close-context-modal, #context-modal').on('click', function(e) {
            if (e.target === this) {
                $('#context-modal').hide();
            }
        });
        
        // Download logs
        $('#download-logs-btn').on('click', function() {
            const params = new URLSearchParams(window.location.search);
            params.set('download', '1');
            window.location.href = '?' + params.toString();
        });
        
        // Auto-refresh
        let refreshInterval = null;
        let refreshCountdown = 5;
        
        // Newest id currently on screen; the tail asks for anything past it.
        function newestLogId() {
            let max = 0;
            $('#logs-table-body tr[data-log-id]').each(function(){
                const id = parseInt($(this).attr('data-log-id'), 10);
                if (id > max) max = id;
            });
            return max;
        }

        function currentFilters() {
            const p = new URLSearchParams(window.location.search);
            return {
                level:       p.get('level') || 'all',
                category:    p.get('category') || 'all',
                source:      p.get('source') || 'all',
                date_range:  p.get('date_range') || 'today',
                search:      p.get('search') || '',
                show_debug:  $('#show-debug-toggle').length ? ($('#show-debug-toggle').is(':checked') ? 1 : 0)
                                                            : (p.get('show_debug') === '1' ? 1 : 0),
                follow_user: p.get('follow_user') || ''
            };
        }

        function escapeCell(v) {
            return $('<div>').text(v == null ? '' : String(v)).html();
        }

        // Pull only what is new and put it on top, rather than rebuilding the
        // page - a reload every five seconds threw away the reader's scroll
        // position and closed whatever context they had open.
        function tailLogs() {
            const after = newestLogId();
            $.post(ajaxurl, $.extend({
                action: 'subsales_tail_logs',
                nonce: '<?php echo esc_js( wp_create_nonce( 'subsales_tail_logs' ) ); ?>',
                after_id: after
            }, currentFilters())).done(function(resp){
                if (!resp || !resp.success || !resp.data || !resp.data.rows.length) return;
                const $body = $('#logs-table-body');
                $body.find('tr.logs-empty').remove();
                resp.data.rows.forEach(function(r){
                    const ctx = r.context
                        ? '<button class="button button-small view-context-btn" data-context="' + escapeCell(r.context) + '">View</button>'
                        : '';
                    $('<tr class="log-level-' + escapeCell(String(r.level).toLowerCase()) + ' logs-new" data-log-id="' + r.id + '">' +
                        '<td>' + escapeCell(r.time) + '</td>' +
                        '<td><span class="log-badge log-badge-' + escapeCell(String(r.level).toLowerCase()) + '">' + escapeCell(r.level) + '</span></td>' +
                        '<td>' + escapeCell(r.cat) + '</td>' +
                        '<td>' + escapeCell(r.source) + '</td>' +
                        '<td>' + escapeCell(r.user) + '</td>' +
                        '<td>' + escapeCell(r.message) + '</td>' +
                        '<td>' + ctx + '</td>' +
                      '</tr>').prependTo($body);
                });
                // Fades on its own so a long watch does not end up all-yellow.
                setTimeout(function(){ $body.find('tr.logs-new').removeClass('logs-new'); }, 2500);
            }).fail(function(){
                // If the poll cannot run, fall back to what the page did before
                // rather than quietly going stale.
                location.reload();
            });
        }

        function startAutoRefresh() {
            if (refreshInterval) return;
            refreshInterval = setInterval(function() {
                if (refreshCountdown <= 0) {
                    tailLogs();
                    refreshCountdown = 5;
                } else {
                    refreshCountdown--;
                }
            }, 1000);
        }
        
        function stopAutoRefresh() {
            if (refreshInterval) {
                clearInterval(refreshInterval);
                refreshInterval = null;
                refreshCountdown = 5;
            }
        }
        
        $('#auto-refresh-toggle').on('change', function() {
            if ($(this).is(':checked')) {
                startAutoRefresh();
            } else {
                stopAutoRefresh();
            }
        });
        
        // Start auto-refresh by default
        if ($('#auto-refresh-toggle').is(':checked')) {
            startAutoRefresh();
        }
        
        // Update debug timer
        <?php if ( $debug_enabled && $debug_remaining > 0 ): ?>
        let remaining = <?php echo $debug_remaining; ?>;
        setInterval(function() {
            if (remaining > 0) {
                remaining--;
                const hours = Math.floor(remaining / 3600);
                const mins = Math.floor((remaining % 3600) / 60);
                const secs = remaining % 60;
                $('#debug-timer').text('(' + 
                    String(hours).padStart(2, '0') + ':' + 
                    String(mins).padStart(2, '0') + ':' + 
                    String(secs).padStart(2, '0') + ' remaining)');
            }
        }, 1000);
        <?php endif; ?>
    });
    </script>
    <?php
}

/**
 * PWA Sessions - the "App Sessions" tab of the Logs page (?page=subsales-logs&tab=sessions).
 * Shows active and historical PWA client sessions with real-time monitoring.
 * Rendered by subsales_logs_page(); no longer a menu callback of its own.
 */
function subsales_pwa_sessions_page() {
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_die( __( 'You do not have sufficient permissions to access this page.' ) );
    }

    // Get active sessions
    $active_sessions = Subsales_Database::get_active_pwa_sessions( 50 );
    $active_count = count( $active_sessions );

    // Get filter parameters
    $status_filter = isset( $_GET['status'] ) ? sanitize_text_field( $_GET['status'] ) : 'active';
    $team_filter = isset( $_GET['team_id'] ) ? intval( $_GET['team_id'] ) : null;
    
    // Get all sessions with pagination
    $per_page = 50;
    // Prefixed so it can't collide with the System Logs tab's own pager.
    $page = isset( $_GET['sessions_paged'] ) ? max( 1, intval( $_GET['sessions_paged'] ) ) : 1;
    $offset = ( $page - 1 ) * $per_page;
    
    // Get more sessions than needed since we'll filter by real-time status
    $fetch_limit = $status_filter === 'all' ? $per_page : $per_page * 3;
    
    $all_sessions = Subsales_Database::get_pwa_sessions( array(
        'status' => 'all', // Get all, we'll filter by real-time status below
        'team_id' => $team_filter,
        'limit' => $fetch_limit,
        'offset' => $offset
    ) );
    
    // Calculate real-time status and filter
    $sessions = array();
    $current_time = current_time( 'timestamp' );
    
    foreach ( $all_sessions as $session ) {
        $logout_time = $session['logout_at'] ? strtotime( $session['logout_at'] ) : null;
        $last_heartbeat = strtotime( $session['last_heartbeat'] );
        $minutes_since_heartbeat = ( $current_time - $last_heartbeat ) / 60;
        
        // Calculate real-time status
        if ( $session['status'] === 'ended' || $logout_time ) {
            $display_status = 'ended';
        } elseif ( $minutes_since_heartbeat <= 5 ) {
            $display_status = 'active';
        } else {
            $display_status = 'idle';
        }
        
        // Apply status filter
        if ( $status_filter === 'all' || $status_filter === $display_status ) {
            $session['_display_status'] = $display_status; // Store for display
            $sessions[] = $session;
            
            // Stop when we have enough
            if ( count( $sessions ) >= $per_page ) {
                break;
            }
        }
    }
    
    // Get available teams for filter
    global $wpdb;
    $teams_table = $wpdb->prefix . 'ss_teams';
    $teams = $wpdb->get_results( "SELECT id, name FROM {$teams_table} ORDER BY name", ARRAY_A );
    
    ?>
    <div class="wrap subsales-pwa-sessions-page">
        <h1>
            <span class="dashicons dashicons-smartphone" style="font-size: 32px; width: 32px; height: 32px;"></span>
            App Client Sessions
        </h1>
        <?php subsales_logs_nav_tabs( 'sessions' ); ?>

        <?php
        // Everything currently being logged, whether or not that person's
        // session is still in the ten rows below. A watch was invisible here
        // once they dropped off the list - and so was the Stop button.
        $active_watch = Subsales_Database::get_debug_watch();
        $watch_rows   = array();
        foreach ( array( 'users', 'sessions' ) as $bucket ) {
            foreach ( (array) $active_watch[ $bucket ] as $key => $entry ) {
                if ( 'users' === $bucket ) {
                    $seen = $wpdb->get_var( $wpdb->prepare(
                        "SELECT MAX(last_heartbeat) FROM {$wpdb->prefix}ss_pwa_sessions WHERE user_id = %d", intval( $key ) ) );
                } else {
                    $seen = $wpdb->get_var( $wpdb->prepare(
                        "SELECT last_heartbeat FROM {$wpdb->prefix}ss_pwa_sessions WHERE session_id = %s", $key ) );
                }
                $watch_rows[] = array(
                    'type'  => 'users' === $bucket ? 'user' : 'session',
                    'id'    => $key,
                    'label' => ! empty( $entry['label'] ) ? $entry['label'] : $key,
                    'at'    => intval( $entry['at'] ?? 0 ),
                    'until' => intval( $entry['until'] ?? 0 ),
                    // last_heartbeat is written with current_time('mysql'), so it
                    // is site-local; at/until are real Unix timestamps. Convert
                    // before comparing, or the two are four hours apart and the
                    // "has this reached them" answer is simply wrong.
                    'seen'  => $seen ? strtotime( get_gmt_from_date( $seen ) . ' UTC' ) : 0,
                );
            }
        }
        ?>
        <?php if ( $watch_rows ) : ?>
            <div class="subsales-watch-panel">
                <h2>Currently logging</h2>
                <table class="wp-list-table widefat striped">
                    <thead><tr><th>Who</th><th>Since</th><th>Until</th><th>Their app last checked in</th><th></th></tr></thead>
                    <tbody>
                    <?php foreach ( $watch_rows as $w ) :
                        $reached = $w['seen'] && $w['at'] && $w['seen'] >= $w['at'];
                        ?>
                        <tr>
                            <td><strong><?php echo esc_html( $w['label'] ); ?></strong> <small>(<?php echo esc_html( $w['type'] ); ?>)</small></td>
                            <td><?php echo $w['at'] ? esc_html( wp_date( 'M j, g:i a', $w['at'] ) ) : '&mdash;'; ?></td>
                            <td><?php echo $w['until'] ? esc_html( wp_date( 'M j, g:i a', $w['until'] ) ) : 'this session'; ?></td>
                            <td>
                                <?php if ( ! $w['seen'] ) : ?>
                                    <span class="subsales-watch-pending">never</span>
                                <?php else : ?>
                                    <?php echo esc_html( wp_date( 'M j, g:i a', $w['seen'] ) ); ?>
                                    <?php if ( ! $reached ) : ?>
                                        <br /><span class="subsales-watch-pending">Before you switched this on &mdash; nothing is being collected. Ask them to open the app.</span>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </td>
                            <td>
                                <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                                    <?php wp_nonce_field( 'subsales_debug_watch' ); ?>
                                    <input type="hidden" name="action" value="subsales_debug_watch" />
                                    <input type="hidden" name="op" value="stop" />
                                    <input type="hidden" name="type" value="<?php echo esc_attr( $w['type'] ); ?>" />
                                    <input type="hidden" name="id" value="<?php echo esc_attr( $w['id'] ); ?>" />
                                    <button type="submit" class="button button-small">Stop</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>

        <?php if ( isset( $_GET['watch'] ) ) :
            $watch_notices = array(
                'started_session' => array( 'success', 'Logging this session. It starts on their next heartbeat, within about 30 seconds.' ),
                'started_day'     => array( 'success', 'Logging this seller for the rest of today, on whatever device they use.' ),
                'stopped'         => array( 'success', 'Stopped logging. Their next heartbeat turns it off on the device.' ),
                'error'           => array( 'error',   'Nothing was changed - no session or seller was identified.' ),
            );
            $wn = isset( $watch_notices[ $_GET['watch'] ] ) ? $watch_notices[ $_GET['watch'] ] : null;
            if ( $wn ) : ?>
            <div class="notice notice-<?php echo esc_attr( $wn[0] ); ?> is-dismissible"><p><?php echo esc_html( $wn[1] ); ?></p></div>
        <?php endif; endif; ?>
        <style>
          .subsales-watch-panel{margin:16px 0 8px 0}
        .subsales-watch-panel h2{font-size:15px;margin:0 0 8px 0}
        .subsales-watch-pending{color:#8c4b00;font-size:11px;font-weight:600;display:inline-block;max-width:260px;line-height:1.35;margin-top:3px}
        .subsales-watch-on{ display:inline-block; margin-right:8px; color:#b26a00; font-weight:600; font-size:12px; }
        </style>

        <?php if ( isset( $_GET['debug'] ) && $_GET['debug'] === '1' ): ?>
        <div class="notice notice-info" style="padding: 15px; margin: 20px 0;">
            <h3>Database Debug Information</h3>
            <?php
            $table_name = $wpdb->prefix . 'subsales_pwa_sessions';
            
            // Show all sessions
            $all_sessions = $wpdb->get_results( "SELECT session_id, user_name, team_name, login_at, last_heartbeat, logout_at, status FROM {$table_name} ORDER BY last_heartbeat DESC LIMIT 10", ARRAY_A );
            echo '<h4>Last 10 Sessions (Raw from DB):</h4>';
            echo '<pre>' . print_r( $all_sessions, true ) . '</pre>';
            
            // Show the exact query being used
            $query = $wpdb->prepare(
                "SELECT * FROM {$table_name} 
                 WHERE logout_at IS NULL
                 AND last_heartbeat >= DATE_SUB(NOW(), INTERVAL 5 MINUTE)
                 ORDER BY last_heartbeat DESC
                 LIMIT %d",
                50
            );
            echo '<h4>Active Sessions Query:</h4>';
            echo '<pre>' . $query . '</pre>';
            
            // Show current server time
            $now = $wpdb->get_var( "SELECT NOW()" );
            echo '<h4>Database Server Time:</h4>';
            echo '<pre>' . $now . '</pre>';
            
            // Show 5 minutes ago
            $five_min_ago = $wpdb->get_var( "SELECT DATE_SUB(NOW(), INTERVAL 5 MINUTE)" );
            echo '<h4>5 Minutes Ago (cutoff time):</h4>';
            echo '<pre>' . $five_min_ago . '</pre>';
            ?>
        </div>
        <?php endif; ?>
        
        <!-- Active Sessions Summary -->
        <div class="pwa-sessions-summary" style="background: <?php echo $active_count > 0 ? '#d4edda' : '#fff3cd'; ?>; border-left: 4px solid <?php echo $active_count > 0 ? '#28a745' : '#ffc107'; ?>; padding: 15px; margin: 20px 0; border-radius: 4px;">
            <div class="pwa-summary-row">
                <div>
                    <h2 style="margin: 0 0 6px 0;">
                        <span class="dashicons dashicons-yes-alt" style="color: <?php echo $active_count > 0 ? '#28a745' : '#ffc107'; ?>;"></span>
                        <strong><?php echo $active_count; ?></strong> Active Session<?php echo $active_count === 1 ? '' : 's'; ?>
                    </h2>
                    <p style="margin: 0; font-size: 13px; color: #666;">
                        Sessions with heartbeat in the last 5 minutes. Auto-refreshes every 10 seconds.
                    </p>
                </div>
                <button id="refresh-sessions-btn" class="button button-primary">
                    <span class="dashicons dashicons-update"></span><span>Refresh Now</span>
                </button>
            </div>
            <style>
              /* A dashicon carries its own 20px line-height and sits on the text
                 baseline, so a button containing one grows taller than its label
                 and the glyph rides low. Laying the button out as a flex row
                 centres both against each other instead. */
              .pwa-summary-row{ display:flex; justify-content:space-between; align-items:center; gap:16px; flex-wrap:wrap; }
              .pwa-summary-row h2{ display:flex; align-items:center; gap:6px; line-height:1.2; }
              .pwa-summary-row h2 .dashicons{ line-height:1; height:auto; width:auto; font-size:22px; }
              #refresh-sessions-btn{ display:inline-flex; align-items:center; gap:6px; white-space:nowrap; }
              #refresh-sessions-btn .dashicons{ line-height:1; height:auto; width:auto; font-size:17px; }
            </style>
        </div>
        
        <!-- Filters -->
        <form method="get" action="" id="pwa-sessions-filters" style="background: #fff; padding: 15px; border: 1px solid #ddd; margin-bottom: 20px;">
            <input type="hidden" name="page" value="subsales-logs">
            <input type="hidden" name="tab" value="sessions">

            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 10px;">
                <div>
                    <label>Status:</label>
                    <select name="status">
                        <option value="all" <?php selected( $status_filter, 'all' ); ?>>All</option>
                        <option value="active" <?php selected( $status_filter, 'active' ); ?>>Active</option>
                        <option value="idle" <?php selected( $status_filter, 'idle' ); ?>>Idle</option>
                        <option value="ended" <?php selected( $status_filter, 'ended' ); ?>>Ended</option>
                    </select>
                </div>
                
                <div>
                    <label>Team:</label>
                    <select name="team_id">
                        <option value="">All Teams</option>
                        <?php foreach ( $teams as $team ): ?>
                        <option value="<?php echo intval( $team['id'] ); ?>" <?php selected( $team_filter, intval( $team['id'] ) ); ?>>
                            <?php echo esc_html( wp_unslash( $team['name'] ) ); ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div style="display: flex; gap: 10px; align-items: flex-end;">
                    <button type="submit" class="button button-primary">Apply Filters</button>
                    <a href="?page=subsales-logs&amp;tab=sessions" class="button">Reset</a>
                </div>
            </div>
        </form>
        
        <!-- Sessions History Table -->
        <h2>Session History</h2>
        <table class="wp-list-table widefat fixed striped">
            <thead>
                <tr>
                    <th>User / Team</th>
                    <th style="width: 130px;">Login</th>
                    <th style="width: 130px;">Last heartbeat</th>
                    <th style="width: 90px;">Duration</th>
                    <th style="width: 90px;">Status</th>
                    <th style="width: 110px;">IP</th>
                    <th style="width: 230px;">Debug logging</th>
                </tr>
            </thead>
            <tbody>
                <?php if ( empty( $sessions ) ): ?>
                    <tr><td colspan="7" style="text-align: center; padding: 40px;">No sessions found.</td></tr>
                <?php else: ?>
                    <?php foreach ( $sessions as $session ): 
                        $login_time = strtotime( $session['login_at'] );
                        $logout_time = $session['logout_at'] ? strtotime( $session['logout_at'] ) : null;
                        $current_time = current_time( 'timestamp' );
                        $duration = $logout_time ? ( $logout_time - $login_time ) : ( $current_time - $login_time );
                        
                        // Use pre-calculated display status if available
                        $display_status = isset( $session['_display_status'] ) ? $session['_display_status'] : 'ended';
                        
                        $status_colors = array(
                            'active' => '#28a745',
                            'idle' => '#ffc107',
                            'ended' => '#6c757d'
                        );
                        $status_color = isset( $status_colors[ $display_status ] ) ? $status_colors[ $display_status ] : '#ccc';
                    ?>
                    <?php
                        $sid          = $session['session_id'];
                        $member_id    = intval( $session['user_id'] );
                        $watch_now    = Subsales_Database::get_debug_watch();
                        $on_session   = isset( $watch_now['sessions'][ $sid ] );
                        $on_user      = $member_id && isset( $watch_now['users'][ (string) $member_id ] );
                        $watch_action = admin_url( 'admin-post.php' );
                    ?>
                    <tr>
                        <td>
                            <strong><?php echo esc_html( $session['user_name'] ?: '(Unknown)' ); ?></strong><br>
                            <small style="color: #666;"><?php echo esc_html( $session['team_name'] ?: 'No Team' ); ?></small>
                        </td>
                        <td><?php echo date( 'M j, g:i a', $login_time ); ?></td>
                        <td><?php echo date( 'M j, g:i a', strtotime( $session['last_heartbeat'] ) ); ?></td>
                        <td><?php echo gmdate( 'H:i:s', $duration ); ?></td>
                        <td>
                            <span style="display: inline-block; width: 10px; height: 10px; border-radius: 50%; background: <?php echo $status_color; ?>; margin-right: 5px;"></span>
                            <?php echo esc_html( ucfirst( $display_status ) ); ?>
                        </td>
                        <td><small><?php echo esc_html( $session['ip_address'] ); ?></small></td>
                        <td>
                            <?php
                            // A watch only reaches the device when its app next
                            // asks - startup, or a heartbeat every 30s. Turned on
                            // while their app is shut, it never arrives, and the
                            // row still said "logging" with nothing coming in.
                            $watch_entry = $on_user ? $watch_now['users'][ (string) $member_id ] : ( $on_session ? $watch_now['sessions'][ $sid ] : null );
                            $watch_at    = $watch_entry && ! empty( $watch_entry['at'] ) ? intval( $watch_entry['at'] ) : 0;
                            $last_beat   = strtotime( get_gmt_from_date( $session['last_heartbeat'] ) . ' UTC' );
                            $not_reached = $watch_at && $last_beat && $last_beat < $watch_at;
                            ?>
                            <?php if ( $on_session || $on_user ) : ?>
                                <span class="subsales-watch-on">&#9679; logging<?php echo $on_user ? ' (all day)' : ' (this session)'; ?></span>
                                <?php if ( $not_reached ) : ?>
                                    <br /><span class="subsales-watch-pending">Not on their device yet &mdash; their app has not checked in since you switched this on. Ask them to open it.</span><br />
                                <?php endif; ?>
                                <form method="post" action="<?php echo esc_url( $watch_action ); ?>" style="display:inline">
                                    <?php wp_nonce_field( 'subsales_debug_watch' ); ?>
                                    <input type="hidden" name="action" value="subsales_debug_watch" />
                                    <input type="hidden" name="op" value="stop" />
                                    <input type="hidden" name="type" value="<?php echo $on_user ? 'user' : 'session'; ?>" />
                                    <input type="hidden" name="id" value="<?php echo esc_attr( $on_user ? $member_id : $sid ); ?>" />
                                    <button type="submit" class="button button-small">Stop</button>
                                </form>
                            <?php else : ?>
                                <form method="post" action="<?php echo esc_url( $watch_action ); ?>" style="display:inline">
                                    <?php wp_nonce_field( 'subsales_debug_watch' ); ?>
                                    <input type="hidden" name="action" value="subsales_debug_watch" />
                                    <input type="hidden" name="op" value="start" />
                                    <input type="hidden" name="type" value="session" />
                                    <input type="hidden" name="id" value="<?php echo esc_attr( $sid ); ?>" />
                                    <input type="hidden" name="label" value="<?php echo esc_attr( $session['user_name'] ); ?>" />
                                    <button type="submit" class="button button-small">This session</button>
                                </form>
                                <?php if ( $member_id ) : ?>
                                <form method="post" action="<?php echo esc_url( $watch_action ); ?>" style="display:inline">
                                    <?php wp_nonce_field( 'subsales_debug_watch' ); ?>
                                    <input type="hidden" name="action" value="subsales_debug_watch" />
                                    <input type="hidden" name="op" value="start" />
                                    <input type="hidden" name="type" value="user" />
                                    <input type="hidden" name="id" value="<?php echo esc_attr( $member_id ); ?>" />
                                    <input type="hidden" name="label" value="<?php echo esc_attr( $session['user_name'] ); ?>" />
                                    <button type="submit" class="button button-small">All day</button>
                                </form>
                                <?php endif; ?>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
        
        <p style="margin-top: 20px; color: #666; font-style: italic;">
            💡 <strong>Tip:</strong> Sessions are automatically marked as "idle" after 5 minutes of no heartbeat. 
            Active sessions send a heartbeat every 30 seconds from the app.
        </p>
    </div>
    
    <style>
        .pwa-sessions-summary h2 .dashicons {
            vertical-align: middle;
            margin-right: 5px;
        }
        #refresh-sessions-btn .dashicons {
            vertical-align: middle;
            margin-right: 5px;
        }
    </style>
    
    <script>
    jQuery(document).ready(function($) {
        // Auto-refresh active sessions every 10 seconds
        let autoRefreshInterval = setInterval(function() {
            location.reload();
        }, 10000);
        
        // Manual refresh button
        $('#refresh-sessions-btn').on('click', function() {
            location.reload();
        });
        
        // Stop auto-refresh when user interacts with this tab's filters.
        // Scoped to the sessions filter form - an unscoped 'select, input' would
        // also catch anything else rendered on the page.
        $('#pwa-sessions-filters').find('select, input').on('focus', function() {
            clearInterval(autoRefreshInterval);
            console.log('Auto-refresh paused while editing filters');
        });
    });
    </script>
    <?php
}

// AJAX preview for delivery routes (admin only)
add_action( 'wp_ajax_subsales_delivery_preview', 'order_sync_ajax_delivery_preview' );
function order_sync_ajax_delivery_preview() {
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_send_json_error( 'Insufficient permissions' );
    }
    check_ajax_referer( 'subsales_delivery_preview', '_ajax_nonce' );

    global $wpdb;
    $orders_table = $wpdb->prefix . 'ss_orders';
    $driver_count = isset( $_POST['driver_count'] ) ? max(1, intval( $_POST['driver_count'] ) ) : 2;
    $start_address = isset( $_POST['start_address'] ) ? sanitize_text_field( wp_unslash( $_POST['start_address'] ) ) : '';

    // allow optional delivery_date filter (YYYY-MM-DD)
    $delivery_date = isset( $_POST['delivery_date'] ) ? sanitize_text_field( wp_unslash( $_POST['delivery_date'] ) ) : '';
    if ( $delivery_date && preg_match('/^\d{4}-\d{2}-\d{2}$/', $delivery_date) ) {
        $start_dt = $delivery_date . ' 00:00:00';
        $end_dt = $delivery_date . ' 23:59:59';
        $rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$orders_table} WHERE created_at >= %s AND created_at <= %s AND deleted = 0 ORDER BY id ASC", $start_dt, $end_dt ), ARRAY_A );
    } else {
        $rows = $wpdb->get_results( "SELECT * FROM {$orders_table} WHERE deleted = 0 ORDER BY id ASC", ARRAY_A );
    }
    if ( ! $rows ) {
        wp_send_json_error( 'No orders found' );
    }

    $configured_products = order_sync_get_products_config();

    // group by normalized address
    $by_address = array();
    foreach ( $rows as $r ) {
        $od = json_decode( $r['order_data'], true );
        if ( ! is_array( $od ) ) $od = array();

        $products_map = array();
        foreach ( $configured_products as $pconf ) { $products_map[ $pconf['id'] ] = 0; }

        if ( isset( $od['products'] ) && is_array( $od['products'] ) ) {
            foreach ( $od['products'] as $pr ) {
                $qty = isset( $pr['qty'] ) ? intval( $pr['qty'] ) : 0;
                $pid = isset( $pr['id'] ) ? $pr['id'] : null;
                if ( $qty > 0 && $pid ) {
                    if ( ! isset( $products_map[ $pid ] ) ) $products_map[ $pid ] = 0;
                    $products_map[ $pid ] += $qty;
                }
            }
        } else {
            foreach ( $configured_products as $p ) {
                $pid = $p['id'];
                $labels = array( $pid . 'Qty', $pid . '_qty', $pid );
                foreach ( $labels as $k ) {
                    if ( isset( $od[ $k ] ) ) {
                        $q = intval( $od[ $k ] );
                        if ( $q > 0 ) {
                            if ( ! isset( $products_map[ $pid ] ) ) $products_map[ $pid ] = 0;
                            $products_map[ $pid ] += $q;
                        }
                        break;
                    }
                }
            }
        }

        $total_qty = array_sum( array_values( $products_map ) );
        if ( $total_qty <= 0 ) continue;

        $address_raw = isset( $od['address'] ) ? $od['address'] : ( isset( $od['formatted_address'] ) ? $od['formatted_address'] : '' );
        $addr_norm = order_sync_normalize_address( $address_raw );
        if ( empty( $addr_norm ) ) continue;

        $team_name = '';
        if ( ! empty( $r['team_id'] ) ) {
            $t = $wpdb->get_row( $wpdb->prepare( "SELECT name FROM {$wpdb->prefix}ss_teams WHERE id = %d", intval( $r['team_id'] ) ) );
            $team_name = $t ? $t->name : '';
        }
        // Get seller name - if not in order data, look up by user_id
        $seller = isset( $od['entered_by_name'] ) ? $od['entered_by_name'] : ( isset( $od['seller'] ) ? $od['seller'] : ( isset( $od['user'] ) ? $od['user'] : '' ) );
        if ( empty( $seller ) && ! empty( $r['user_id'] ) ) {
            $member = $wpdb->get_row( $wpdb->prepare( "SELECT name FROM {$wpdb->prefix}ss_team_members WHERE id = %d", intval( $r['user_id'] ) ) );
            $seller = $member ? $member->name : 'Unknown (ID: ' . $r['user_id'] . ')';
        }
        $customer = isset( $od['customerName'] ) ? $od['customerName'] : ( isset( $od['customer'] ) ? $od['customer'] : ( isset( $od['name'] ) ? $od['name'] : '' ) );
        $phone = isset( $od['cellNumber'] ) ? $od['cellNumber'] : ( isset( $od['cell'] ) ? $od['cell'] : ( isset( $od['phone'] ) ? $od['phone'] : '' ) );

        $entry = array(
            'order_id' => $r['order_id'],
            'team' => $team_name,
            'seller' => $seller,
            'address_raw' => $address_raw,
            'address_norm' => $addr_norm,
            'products_map' => $products_map,
            'customer' => $customer,
            'phone' => $phone,
            'total_qty' => $total_qty,
        );

        if ( ! isset( $by_address[ $addr_norm ] ) ) {
            $by_address[ $addr_norm ] = array( 'address_raw' => $address_raw, 'orders' => array() );
        }
        $by_address[ $addr_norm ]['orders'][] = $entry;
    }

    if ( empty( $by_address ) ) wp_send_json_error( 'No valid product orders found' );

    // Build manifest rows aggregated per address
    $manifest_rows = array();
    foreach ( $by_address as $addr_norm => $group ) {
        $combined_products = array();
        foreach ( $configured_products as $p ) { $combined_products[ $p['id'] ] = 0; }
        $order_ids = array();
        $team = '';
        $seller = '';
        $customer = '';
        $phone = '';
        foreach ( $group['orders'] as $o ) {
            $order_ids[] = $o['order_id'];
            foreach ( $o['products_map'] as $pid => $q ) { if ( ! isset( $combined_products[ $pid ] ) ) $combined_products[ $pid ] = 0; $combined_products[ $pid ] += intval( $q ); }
            if ( empty( $team ) && ! empty( $o['team'] ) ) $team = $o['team'];
            if ( empty( $seller ) && ! empty( $o['seller'] ) ) $seller = $o['seller'];
            if ( empty( $customer ) && ! empty( $o['customer'] ) ) $customer = $o['customer'];
            if ( empty( $phone ) && ! empty( $o['phone'] ) ) $phone = $o['phone'];
        }

        $manifest_rows[] = array(
            'address_raw' => $group['address_raw'],
            'address_norm' => $addr_norm,
            'products_map' => $combined_products,
            'order_ids' => $order_ids,
            'team' => $team,
            'seller' => $seller,
            'customer' => $customer,
            'phone' => $phone,
        );
    }

    // Assign to drivers using same greedy algorithm
    $drivers = array(); $driver_counts = array();
    for ( $i = 1; $i <= $driver_count; $i++ ) { $drivers[ $i ] = array(); $driver_counts[ $i ] = 0; }
    usort( $manifest_rows, function( $a, $b ) {
        $ca = isset( $a['order_ids'] ) ? count( $a['order_ids'] ) : 0;
        $cb = isset( $b['order_ids'] ) ? count( $b['order_ids'] ) : 0;
        return $cb - $ca;
    } );
    foreach ( $manifest_rows as $mr ) {
        $count_here = isset( $mr['order_ids'] ) ? count( $mr['order_ids'] ) : 1;
        $min_driver = null; $min_count = null;
        foreach ( $driver_counts as $dnum => $cnt ) { if ( $min_driver === null || $cnt < $min_count ) { $min_driver = $dnum; $min_count = $cnt; } }
        $drivers[ $min_driver ][] = $mr;
        $driver_counts[ $min_driver ] += $count_here;
    }

    // Geocode addresses (use cache helper) and prepare payload
    $payload_drivers = array();
    $api_key = get_option( 'order_sync_google_maps_api_key', '' );
    foreach ( $drivers as $dnum => $rows_driver ) {
        $payload_drivers[ $dnum ] = array();
        foreach ( $rows_driver as $r ) {
            $geo = order_sync_geocode_address( $r['address_raw'] );
            $lat = $geo && isset( $geo['lat'] ) ? $geo['lat'] : null;
            $lng = $geo && isset( $geo['lng'] ) ? $geo['lng'] : null;
            $payload_drivers[ $dnum ][] = array_merge( $r, array( 'lat' => $lat, 'lng' => $lng ) );
        }
    }

    $result = array( 'drivers' => $payload_drivers, 'api_key' => $api_key, 'products' => $configured_products, 'start_address' => $start_address );
    wp_send_json_success( $result );
}
// Admin settings page
// Enqueue admin styles for the plugin dashboard (register at global scope)
add_action('admin_enqueue_scripts', 'subsales_enqueue_admin_assets');
function subsales_enqueue_admin_assets($hook){
    // Only load on our plugin pages (basic guard: check for our page slug in $_GET)
    $load = false;
    if ( isset($_GET['page']) && strpos($_GET['page'], 'subsales') === 0 ) $load = true;
    if ( ! $load ) return;
    
    // Enqueue jQuery for AJAX and DOM manipulation
    wp_enqueue_script('jquery');
    
    $css_path = plugin_dir_path(__FILE__) . 'assets/css/admin-dashboard.css';
    $css_url = plugin_dir_url( __FILE__ ) . 'assets/css/admin-dashboard.css';
    if ( file_exists( $css_path ) ) {
        wp_enqueue_style( 'subsales-admin-dashboard', $css_url, array('dashicons'), filemtime( $css_path ) );
    }
}

/**
 * DEPRECATED: Admin settings page (inline version)
 * 
 * This function is NO LONGER USED as of v2.2.1.153.
 * Settings page now rendered by: Subsales_Admin_Pages::render_settings_page()
 * Template file: admin/settings-page.php
 * 
 * @deprecated 2.2.1.153 Use Subsales_Admin_Pages::render_settings_page() instead
 */

// ========================================
// IMPORT/EXPORT FUNCTIONS FOR USERS & TEAMS
// ========================================

/**
 * Export users and teams to CSV
 */
function subsales_export_users_teams() {
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_die( 'Permission denied' );
    }
    
    global $wpdb;
    $teams_table = $wpdb->prefix . 'ss_teams';
    $members_table = $wpdb->prefix . 'ss_team_members';
    $user_teams_table = $wpdb->prefix . 'ss_user_teams';
    
    $export_type = isset( $_GET['export_type'] ) ? sanitize_text_field( $_GET['export_type'] ) : 'current';
    
    // Set headers for CSV download
    header( 'Content-Type: text/csv; charset=utf-8' );
    header( 'Content-Disposition: attachment; filename="subsales-users-teams-' . date( 'Y-m-d' ) . '.csv"' );
    header( 'Pragma: no-cache' );
    header( 'Expires: 0' );
    
    $output = fopen( 'php://output', 'w' );
    
    // Write header comments and instructions
    fwrite( $output, "# ===== SUBSALES USERS & TEAMS IMPORT/EXPORT FILE =====\n" );
    fwrite( $output, "# This file contains both team definitions and user assignments.\n" );
    fwrite( $output, "# Edit this file and re-import to update your data.\n" );
    fwrite( $output, "#\n" );
    fwrite( $output, "# IMPORTANT NOTES:\n" );
    fwrite( $output, "# - Import UPSERTS - nothing is ever deleted. Teams are always created\n" );
    fwrite( $output, "#   fresh for the current season (even reusing a name from a prior season);\n" );
    fwrite( $output, "#   members are matched by phone and reactivated if they were inactive.\n" );
    fwrite( $output, "# - Access code is optional - one is generated automatically for a new team;\n" );
    fwrite( $output, "#   any value here is ignored.\n" );
    fwrite( $output, "# - Phone numbers must be exactly 10 digits (leading 1 will be auto-stripped)\n" );
    fwrite( $output, "# - Teams in the USERS section must exist in the TEAMS section\n" );
    fwrite( $output, "# - Use 'active' or 'inactive' for status fields\n" );
    fwrite( $output, "# - Leave email blank to remove email from a user\n" );
    fwrite( $output, "#\n\n" );
    
    // ===== TEAMS SECTION =====
    fwrite( $output, "# ===== TEAMS SECTION =====\n" );
    fwrite( $output, "# Define all teams with their access codes and status\n" );
    fwrite( $output, "# Format: team_name, team_access_code, status\n" );
    
    if ( $export_type === 'template' ) {
        // Template with example data
        fwrite( $output, "# Example: Team Alpha, ALPHA123, active\n" );
        fputcsv( $output, array( 'team_name', 'team_access_code', 'status' ) );
        fputcsv( $output, array( 'Team Alpha', 'ALPHA123', 'active' ) );
        fputcsv( $output, array( 'Team Beta', 'BETA456', 'inactive' ) );
    } else {
        // Export current teams
        fputcsv( $output, array( 'team_name', 'team_access_code', 'status' ) );
        $teams = $wpdb->get_results( "SELECT name, access_code, status FROM {$teams_table} ORDER BY name ASC", ARRAY_A );
        foreach ( $teams as $team ) {
            fputcsv( $output, array(
                $team['name'],
                $team['access_code'],
                $team['status'] ?? 'active'
            ) );
        }
    }
    
    fwrite( $output, "\n" );
    
    // ===== USERS SECTION =====
    fwrite( $output, "# ===== USERS SECTION =====\n" );
    fwrite( $output, "# Assign users to teams\n" );
    fwrite( $output, "# Format: name, phone, email, status, team1, team2, ...\n" );
    fwrite( $output, "# - phone: Must be exactly 10 digits\n" );
    fwrite( $output, "# - email: Can be blank to remove email\n" );
    fwrite( $output, "# - status: 'active' or 'inactive'\n" );
    fwrite( $output, "# - teams: Each team in a separate column (quoted if team name contains commas)\n" );
    
    if ( $export_type === 'template' ) {
        // Template with example data
        fwrite( $output, "# Example: John Doe, 2035551234, john@example.com, active, \"Team Alpha\", \"Team Beta\"\n" );
        fputcsv( $output, array( 'name', 'phone', 'email', 'status', 'teams' ) );
        fputcsv( $output, array( 'John Doe', '2035551234', 'john@example.com', 'active', 'Team Alpha', 'Team Beta' ) );
        fputcsv( $output, array( 'Jane Smith', '2035555678', 'jane@example.com', 'active', 'Team Alpha' ) );
        fputcsv( $output, array( 'Bob Johnson', '2035559999', '', 'inactive', 'Team Beta' ) );
    } else {
        // Export current users with their teams
        fputcsv( $output, array( 'name', 'phone', 'email', 'status', 'teams' ) );
        
        $users = $wpdb->get_results( "SELECT DISTINCT id, name, phone, email, status FROM {$members_table} ORDER BY name ASC", ARRAY_A );
        
        foreach ( $users as $user ) {
            // Get all teams for this user
            $user_teams = $wpdb->get_results( $wpdb->prepare(
                "SELECT t.name 
                FROM {$user_teams_table} ut
                JOIN {$teams_table} t ON ut.team_id = t.id
                WHERE ut.user_id = %d
                ORDER BY t.name ASC",
                $user['id']
            ), ARRAY_A );
            
            $team_names = array_map( function( $t ) { return $t['name']; }, $user_teams );
            
            // Build row: name, phone, email, status, then each team as a separate column
            $row = array(
                $user['name'],
                $user['phone'],
                $user['email'] ?? '',
                $user['status'] ?? 'active'
            );
            // Add each team as a separate column (fputcsv will quote if needed)
            foreach ( $team_names as $team ) {
                $row[] = $team;
            }
            
            fputcsv( $output, $row );
        }
    }
    
    fclose( $output );
    exit;
}

/**
 * Process import file and generate preview
 */
/**
 * Write a seller sheet: one header row, one row per person.
 *
 * Deliberately a plain spreadsheet rather than the sectioned format the older
 * importer reads. It is meant to be mailed to the band director, edited, and
 * pasted back into Set Up Season - so it carries only what identifies a seller.
 * Team membership is not in here: that comes from who signs up for which team
 * on which sale day.
 */
function subsales_write_seller_csv( $rows ) {
    $out = fopen( 'php://output', 'w' );
    fputcsv( $out, array( 'name', 'phone', 'email' ) );
    if ( empty( $rows ) ) {
        fputcsv( $out, array( '', '', '' ) );
    }
    foreach ( $rows as $row ) {
        fputcsv( $out, $row );
    }
    fclose( $out );
}

/** Filename for a seller sheet, named after the org rather than hardcoded. */
function subsales_seller_filename( $suffix, $ext = 'xlsx' ) {
    $org = get_option( 'subsales_branding', 'Subsales' );
    return sanitize_file_name( str_replace( ' ', '-', strtolower( $org ) ) . '-sellers-' . $suffix . '.' . $ext );
}

/**
 * Send a seller sheet in whichever format was asked for.
 *
 * .xlsx by default: this goes to a band director who may have nothing set up to
 * open a .csv, and a phone number in a csv opened by the wrong program comes
 * back as 8.6E+09 or missing its leading zero. CSV stays available for anyone
 * who would rather have it.
 */
function subsales_send_seller_sheet( $rows, $suffix ) {
    $format = ( isset( $_GET['format'] ) && 'csv' === $_GET['format'] ) ? 'csv' : 'xlsx';

    if ( 'xlsx' === $format && Subsales_Sheet::xlsx_supported() ) {
        $data = Subsales_Sheet::write_xlsx( array( 'name', 'phone', 'email' ), $rows );
        if ( false !== $data ) {
            header( 'Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' );
            header( 'Content-Disposition: attachment; filename=' . subsales_seller_filename( $suffix, 'xlsx' ) );
            header( 'Content-Length: ' . strlen( $data ) );
            echo $data; // phpcs:ignore WordPress.Security.EscapeOutput -- binary xlsx
            exit;
        }
    }

    header( 'Content-Type: text/csv; charset=utf-8' );
    header( 'Content-Disposition: attachment; filename=' . subsales_seller_filename( $suffix, 'csv' ) );
    subsales_write_seller_csv( $rows );
    exit;
}

/** Blank seller sheet, for sending out before anyone is in the system. */
/**
 * Save the kid sign-up window for the current season: a scheduled closing
 * time, or a manual close / reopen that overrides it until cleared.
 */
add_action( 'admin_post_subsales_signup_window', 'subsales_handle_signup_window' );
function subsales_handle_signup_window() {
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_die( 'Insufficient permissions' );
    }
    check_admin_referer( 'subsales_signup_window' );

    $w  = Subsales_Season_Setup::signup_window();
    $op = isset( $_POST['op'] ) ? sanitize_key( wp_unslash( $_POST['op'] ) ) : '';

    if ( 'schedule' === $op ) {
        $raw = isset( $_POST['close_at'] ) ? sanitize_text_field( wp_unslash( $_POST['close_at'] ) ) : '';
        if ( ! empty( $_POST['clear'] ) ) {
            $w['close_at'] = '';
        } elseif ( preg_match( '/^(\d{4}-\d{2}-\d{2})T(\d{2}:\d{2})/', $raw, $m ) ) {
            $w['close_at'] = $m[1] . ' ' . $m[2];
        }
        // A new closing time is a new plan: let it govern again.
        $w['manual'] = '';
    } elseif ( 'close' === $op ) {
        $w['manual'] = 'closed';
    } elseif ( 'open' === $op ) {
        $w['manual'] = 'open';
    } elseif ( 'auto' === $op ) {
        $w['manual'] = '';
    }

    Subsales_Season_Setup::save_signup_window( $w['close_at'], $w['manual'] );
    wp_safe_redirect( admin_url( 'admin.php?page=subsales-settings#tab-season_setup' ) );
    exit;
}

add_action( 'admin_post_subsales_roster_template', 'subsales_download_roster_template' );
function subsales_download_roster_template() {
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_die( 'Insufficient permissions' );
    }
    check_admin_referer( 'subsales_roster_template' );

    subsales_send_seller_sheet( array(), 'blank' );
}

/**
 * The sellers already on file, as a sheet to send out and get back.
 *
 * Active sellers only - the point is a list to check over, and someone marked
 * as having left last year should not reappear on it.
 */
add_action( 'admin_post_subsales_roster_export', 'subsales_download_roster_export' );
function subsales_download_roster_export() {
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_die( 'Insufficient permissions' );
    }
    check_admin_referer( 'subsales_roster_export' );

    global $wpdb;
    // Sellers only - parents who have only ever driven are left out.
    $parents = Subsales_Season_Setup::parent_ids();
    $people = $wpdb->get_results(
        "SELECT name, phone, email FROM {$wpdb->prefix}ss_team_members
         WHERE status <> 'inactive'" . ( $parents ? ' AND id NOT IN (' . implode( ',', $parents ) . ')' : '' ) . " ORDER BY name ASC",
        ARRAY_A
    );

    $rows = array();
    foreach ( $people as $person ) {
        $rows[] = array( $person['name'], $person['phone'], $person['email'] );
    }

    subsales_send_seller_sheet( $rows, 'current' );
}

function subsales_process_import_preview( $file ) {
    if ( ! $file || $file['error'] !== UPLOAD_ERR_OK ) {
        return array( 'error' => 'File upload failed. Please try again.' );
    }
    
    if ( $file['type'] !== 'text/csv' && ! str_ends_with( $file['name'], '.csv' ) ) {
        return array( 'error' => 'Invalid file type. Please upload a CSV file.' );
    }
    
    $handle = fopen( $file['tmp_name'], 'r' );
    if ( ! $handle ) {
        return array( 'error' => 'Could not read file.' );
    }
    
    $teams = array();
    $users = array();
    $errors = array();
    $section = null; // 'teams' or 'users'
    $line_num = 0;
    $teams_header_found = false;
    $users_header_found = false;
    
    while ( ( $row = fgetcsv( $handle ) ) !== false ) {
        $line_num++;
        
        // Skip empty rows
        if ( empty( array_filter( $row ) ) ) continue;
        
        // Skip comment lines
        if ( isset( $row[0] ) && str_starts_with( trim( $row[0] ), '#' ) ) {
            // Check for section markers
            if ( stripos( $row[0], 'TEAMS SECTION' ) !== false ) {
                $section = 'teams';
            } elseif ( stripos( $row[0], 'USERS SECTION' ) !== false ) {
                $section = 'users';
            }
            continue;
        }
        
        // Check for headers
        if ( $section === 'teams' && ! $teams_header_found && isset( $row[0] ) && strtolower( trim( $row[0] ) ) === 'team_name' ) {
            $teams_header_found = true;
            continue;
        }
        if ( $section === 'users' && ! $users_header_found && isset( $row[0] ) && strtolower( trim( $row[0] ) ) === 'name' ) {
            $users_header_found = true;
            continue;
        }
        
        // Process team rows (header is optional for teams section)
        if ( $section === 'teams' ) {
            // Remove trailing empty fields from CSV (from trailing commas)
            $row = array_filter( $row, function( $val, $idx ) use ( $row ) {
                // Keep all non-empty fields
                if ( trim( $val ) !== '' ) return true;
                // Keep empty fields if they're not at the end
                for ( $i = $idx + 1; $i < count( $row ); $i++ ) {
                    if ( trim( $row[$i] ) !== '' ) return true;
                }
                return false;
            }, ARRAY_FILTER_USE_BOTH );
            $row = array_values( $row ); // Re-index
            
            if ( count( $row ) < 3 ) {
                $errors[] = "Line {$line_num}: Invalid team format (need: team_name, access_code, status)";
                continue;
            }
            
            // Smart parsing: status is last, access_code is second-to-last, everything else is team name
            // This handles team names with commas like "Me, Dom, and JJ"
            $status = trim( strtolower( $row[ count( $row ) - 1 ] ) );
            $access_code = trim( $row[ count( $row ) - 2 ] );
            
            // Team name is everything from start up to (but not including) the last 2 fields
            $team_name_parts = array_slice( $row, 0, count( $row ) - 2 );
            $team_name = trim( implode( ',', $team_name_parts ) );
            
            if ( empty( $team_name ) ) {
                $errors[] = "Line {$line_num}: Team name is required";
                continue;
            }
            // Access code is optional - every team import now always gets a
            // fresh, auto-generated code for the current season (see
            // subsales_process_import_confirm()), so a blank column here is
            // fine; any value supplied is simply ignored.
            if ( ! in_array( $status, array( 'active', 'inactive' ) ) ) {
                $errors[] = "Line {$line_num}: Invalid status '{$status}' for team '{$team_name}' (must be 'active' or 'inactive')";
                continue;
            }
            
            $teams[] = array(
                'name' => $team_name,
                'access_code' => $access_code,
                'status' => $status
            );
        }
        
        // Process user rows (header is optional for users section)
        if ( $section === 'users' ) {
            if ( count( $row ) < 5 ) {
                $errors[] = "Line {$line_num}: Invalid user format (need: name, phone, email, status, teams)";
                continue;
            }
            
            $name = trim( $row[0] );
            $phone = trim( $row[1] );
            $email = trim( $row[2] );
            $status = trim( strtolower( $row[3] ) );
            $user_teams = trim( $row[4] );
            
            // Validate name
            if ( empty( $name ) ) {
                $errors[] = "Line {$line_num}: User name is required";
                continue;
            }
            
            // Validate and normalize phone
            if ( empty( $phone ) ) {
                $errors[] = "Line {$line_num}: Phone number is required for user '{$name}'";
                continue;
            }
            
            // Strip non-digits
            $phone = preg_replace( '/[^0-9]/', '', $phone );
            
            // Strip leading 1
            if ( strlen( $phone ) === 11 && $phone[0] === '1' ) {
                $phone = substr( $phone, 1 );
            }
            
            // Validate 10 digits
            if ( strlen( $phone ) !== 10 ) {
                $errors[] = "Line {$line_num}: Phone number must be exactly 10 digits for user '{$name}' (got: {$phone})";
                continue;
            }
            
            // Validate status
            if ( ! in_array( $status, array( 'active', 'inactive' ) ) ) {
                $errors[] = "Line {$line_num}: Invalid status '{$status}' for user '{$name}' (must be 'active' or 'inactive')";
                continue;
            }
            
            // Parse teams - collect all columns from index 4 onwards
            // Each non-empty column is a team name (supports quoted team names with commas)
            $team_list = array();
            for ( $i = 4; $i < count( $row ); $i++ ) {
                $team_name = trim( $row[$i] );
                if ( ! empty( $team_name ) ) {
                    $team_list[] = $team_name;
                }
            }
            
            if ( ! empty( $team_list ) ) {
                // Validate that all teams exist in the teams section
                // Compare sanitized names to match how they'll be stored
                foreach ( $team_list as $team_name ) {
                    $sanitized_user_team = subsales_sanitize_team_name( $team_name );
                    $team_exists = false;
                    foreach ( $teams as $team ) {
                        $sanitized_team = subsales_sanitize_team_name( $team['name'] );
                        if ( $sanitized_team === $sanitized_user_team ) {
                            $team_exists = true;
                            break;
                        }
                    }
                    if ( ! $team_exists ) {
                        // Enhanced debug output
                        $available_teams = array_map( function( $t ) { 
                            return subsales_sanitize_team_name( $t['name'] ); 
                        }, $teams );
                        $errors[] = "Line {$line_num}: Team '{$team_name}' (sanitized: '{$sanitized_user_team}') not found for user '{$name}'. Available teams: " . implode( ', ', array_map( function($t) { return "'{$t}'"; }, $available_teams ) );
                    }
                }
            }
            
            $users[] = array(
                'name' => $name,
                'phone' => $phone,
                'email' => $email,
                'status' => $status,
                'teams' => $team_list
            );
        }
    }
    
    fclose( $handle );
    
    if ( empty( $teams ) && empty( $users ) ) {
        $errors[] = 'No valid data found in CSV file';
    }
    
    if ( ! empty( $errors ) ) {
        return array( 'error' => implode( '<br/>', $errors ) );
    }
    
    return array(
        'teams' => $teams,
        'users' => $users
    );
}

/**
 * Confirm and execute import
 */
function subsales_process_import_confirm( $import_data ) {
    global $wpdb;
    $teams_table = $wpdb->prefix . 'ss_teams';
    $members_table = $wpdb->prefix . 'ss_team_members';
    $user_teams_table = $wpdb->prefix . 'ss_user_teams';
    $season_id = Subsales_Database::current_season_id();

    // Start transaction
    $wpdb->query( 'START TRANSACTION' );

    try {
        // Teams: always fresh under the CURRENT season - a team name is
        // reusable season to season, but each season's row is a genuinely
        // new one (never a prior season's row reused). Re-running the same
        // CSV within the same season updates the existing row in place
        // rather than duplicating it. Nothing is ever deleted here.
        $team_id_map = array(); // Sanitized name -> id, for this season only
        foreach ( $import_data['teams'] as $team ) {
            $sanitized_name = subsales_sanitize_team_name( $team['name'] );

            $existing_id = $wpdb->get_var( $wpdb->prepare(
                "SELECT id FROM {$teams_table} WHERE name = %s AND season_id = %d",
                $sanitized_name, $season_id
            ) );

            if ( $existing_id ) {
                $wpdb->update( $teams_table,
                    array( 'status' => $team['status'] ),
                    array( 'id' => intval( $existing_id ) ),
                    array( '%s' ), array( '%d' )
                );
                $team_id_map[ $sanitized_name ] = intval( $existing_id );
            } else {
                // Access code is always auto-generated on creation, same as
                // get_or_create_team() - any code supplied in the CSV is
                // ignored, matching the "optional/auto-generated" decision.
                $access_code = strtoupper( substr( md5( $sanitized_name . $season_id . microtime() ), 0, 6 ) );
                $wpdb->insert(
                    $teams_table,
                    array(
                        'name'        => $sanitized_name,
                        'access_code' => $access_code,
                        'status'      => $team['status'],
                        'season_id'   => $season_id,
                    ),
                    array( '%s', '%s', '%s', '%d' )
                );
                $team_id_map[ $sanitized_name ] = intval( $wpdb->insert_id );
            }
        }

        // Members: matched/reactivated by phone - the persistent, cross-season
        // identity. Never deleted, never re-created if a row already exists
        // (a returning kid keeps their history intact and simply comes back
        // active).
        foreach ( $import_data['users'] as $user ) {
            $sanitized_name = subsales_sanitize_user_name( $user['name'] );

            $existing_member_id = $wpdb->get_var( $wpdb->prepare(
                "SELECT id FROM {$members_table} WHERE phone = %s",
                $user['phone']
            ) );

            if ( $existing_member_id ) {
                $user_id = intval( $existing_member_id );
                $wpdb->update( $members_table,
                    array(
                        'name'   => $sanitized_name,
                        'email'  => $user['email'],
                        'status' => $user['status'],
                    ),
                    array( 'id' => $user_id ),
                    array( '%s', '%s', '%s' ), array( '%d' )
                );
            } else {
                $wpdb->insert(
                    $members_table,
                    array(
                        'team_id' => 0, // Legacy field, not used in multi-team system
                        'name'    => $sanitized_name,
                        'phone'   => $user['phone'],
                        'email'   => $user['email'],
                        'status'  => $user['status'],
                    ),
                    array( '%d', '%s', '%s', '%s', '%s' )
                );
                $user_id = intval( $wpdb->insert_id );
            }

            // Team assignments: insert-if-missing for this season's teams -
            // a prior season's link is never touched or removed.
            foreach ( $user['teams'] as $team_name ) {
                $sanitized_team_name = subsales_sanitize_team_name( $team_name );
                if ( ! isset( $team_id_map[ $sanitized_team_name ] ) ) {
                    continue;
                }
                $team_id = $team_id_map[ $sanitized_team_name ];

                $already_linked = $wpdb->get_var( $wpdb->prepare(
                    "SELECT id FROM {$user_teams_table} WHERE user_id = %d AND team_id = %d",
                    $user_id, $team_id
                ) );
                if ( ! $already_linked ) {
                    $wpdb->insert(
                        $user_teams_table,
                        array( 'user_id' => $user_id, 'team_id' => $team_id ),
                        array( '%d', '%d' )
                    );
                }
            }
        }

        // Commit transaction
        $wpdb->query( 'COMMIT' );

        subsales_log( 'INFO', 'import', 'Users and teams imported successfully (upsert, no deletions)', array(
            'teams_count' => count( $import_data['teams'] ),
            'users_count' => count( $import_data['users'] ),
            'season_id'   => $season_id,
        ), 'admin' );

    } catch ( Exception $e ) {
        $wpdb->query( 'ROLLBACK' );
        subsales_log( 'ERROR', 'import', 'Import failed', array( 'error' => $e->getMessage() ), 'admin' );
        throw $e;
    }
}

/**
 * Import users and teams from CSV
 * Handles preview and actual import
 */
function subsales_import_users_teams() {
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_die( 'Permission denied' );
    }
    
    // This will be handled in the teams page
    // Redirect back to teams page
    wp_redirect( admin_url( 'admin.php?page=subsales-teams' ) );
    exit;
}

// Teams management admin page with tabbed interface
function ss_teams_page() {
    if ( ! current_user_can( 'manage_options' ) ) return;

    global $wpdb;
    $teams_table = $wpdb->prefix . 'ss_teams';
    $members_table = $wpdb->prefix . 'ss_team_members';
    $user_teams_table = $wpdb->prefix . 'ss_user_teams';

    // Determine active tab
    $active_tab = isset( $_GET['tab'] ) ? sanitize_text_field( $_GET['tab'] ) : 'users';
    
    // Handle import preview
    $import_preview = null;
    if ( isset( $_POST['subsales_import_action'] ) && $_POST['subsales_import_action'] === 'preview' ) {
        check_admin_referer( 'subsales_import_users_teams_preview' );
        $import_preview = subsales_process_import_preview( $_FILES['import_file'] ?? null );
    }
    
    // Handle actual import
    if ( isset( $_POST['subsales_import_action'] ) && $_POST['subsales_import_action'] === 'confirm' ) {
        check_admin_referer( 'subsales_import_users_teams_confirm' );
        $import_data = isset( $_POST['import_data'] ) ? json_decode( stripslashes( $_POST['import_data'] ), true ) : null;
        if ( $import_data ) {
            subsales_process_import_confirm( $import_data );
            echo '<div class="notice notice-success"><p><strong>Import completed successfully!</strong></p></div>';
        }
    }

    // Handle user/member creation
    if ( isset( $_POST['add_user'] ) ) {
        check_admin_referer( 'order_sync_add_user' );
        $name = subsales_sanitize_user_name( $_POST['user_name'] ?? '' );
        $email = sanitize_email( $_POST['user_email'] ?? '' );
        $phone = sanitize_text_field( $_POST['user_phone'] ?? '' );
        $status = isset( $_POST['user_active'] ) ? 'active' : 'inactive';
        
        if ( empty( $name ) ) {
            echo '<div class="notice notice-error"><p>User name is required.</p></div>';
        } elseif ( empty( $phone ) ) {
            echo '<div class="notice notice-error"><p>Phone number is required.</p></div>';
        } elseif ( ! preg_match( '/^[0-9]{10}$/', preg_replace( '/[^0-9]/', '', $phone ) ) ) {
            echo '<div class="notice notice-error"><p>Phone number must be 10 digits.</p></div>';
        } else {
            // Normalize phone to 10 digits only
            $phone = preg_replace( '/[^0-9]/', '', $phone );
            $email = $email ?: '';
            // Add user without team assignment initially
            $result = $wpdb->insert(
                $members_table,
                array(
                    'team_id' => 0,
                    'name' => $name,
                    'email' => $email,
                    'phone' => $phone,
                    'status' => $status
                ),
                array( '%d', '%s', '%s', '%s', '%s' )
            );
            
            if ( $result ) {
                echo '<div class="notice notice-success"><p>User created successfully.</p></div>';
            } else {
                echo '<div class="notice notice-error"><p>Failed to create user.</p></div>';
            }
        }
    }

    // Handle user update
    if ( isset( $_POST['edit_user'] ) ) {
        check_admin_referer( 'order_sync_edit_user' );
        $user_id = intval( $_POST['user_id'] ?? 0 );
        $name = subsales_sanitize_user_name( $_POST['user_name'] ?? '' );
        $email = sanitize_email( $_POST['user_email'] ?? '' );
        $phone = sanitize_text_field( $_POST['user_phone'] ?? '' );
        $status = isset( $_POST['user_active'] ) ? 'active' : 'inactive';
        
        if ( empty( $name ) ) {
            echo '<div class="notice notice-error"><p>User name is required.</p></div>';
        } elseif ( empty( $phone ) ) {
            echo '<div class="notice notice-error"><p>Phone number is required.</p></div>';
        } elseif ( ! preg_match( '/^[0-9]{10}$/', preg_replace( '/[^0-9]/', '', $phone ) ) ) {
            echo '<div class="notice notice-error"><p>Phone number must be 10 digits.</p></div>';
        } elseif ( $user_id && ! empty( $name ) ) {
            // Normalize phone to 10 digits only
            $phone = preg_replace( '/[^0-9]/', '', $phone );
            $updated = $wpdb->update(
                $members_table,
                array( 'name' => $name, 'email' => $email ?: '', 'phone' => $phone, 'status' => $status ),
                array( 'id' => $user_id ),
                array( '%s', '%s', '%s', '%s' ),
                array( '%d' )
            );
            
            if ( $updated !== false ) {
                echo '<div class="notice notice-success"><p>User updated successfully.</p></div>';
            } else {
                echo '<div class="notice notice-error"><p>Failed to update user.</p></div>';
            }
        }
    }

    // Handle selling-day edits from the Users tab. All three go through
    // Subsales_Signups / register_member_signups rather than writing to
    // ss_signups here, so an admin change does what the seller's own page
    // does - including taking a linked driver along, or off.
    $day_notice = '';
    if ( isset( $_POST['subsales_day_action'] ) ) {
        check_admin_referer( 'subsales_day_edit' );
        $day_user   = intval( $_POST['day_user_id'] ?? 0 );
        $day_signup = intval( $_POST['day_signup_id'] ?? 0 );
        $day_team   = intval( $_POST['day_team_id'] ?? 0 );
        $day_camp   = intval( $_POST['day_campaign_id'] ?? 0 );

        if ( $_POST['subsales_day_action'] === 'add' && $day_user && $day_team && $day_camp ) {
            $res = Subsales_Database::register_member_signups( array(
                'user_id'      => $day_user,
                'team_id'      => $day_team,
                'campaign_ids' => array( $day_camp ),
            ) );
            if ( is_wp_error( $res ) ) {
                $day_notice = '<div class="notice notice-error"><p>' . esc_html( $res->get_error_message() ) . '</p></div>';
            } elseif ( intval( $res['signups_created'] ) === 0 ) {
                $day_notice = '<div class="notice notice-warning"><p>Already signed up for that day.</p></div>';
            } else {
                $day_notice = '<div class="notice notice-success"><p>Day added.</p></div>';
            }
        } elseif ( $_POST['subsales_day_action'] === 'remove' && $day_signup ) {
            $res = Subsales_Signups::cancel_signup( $day_signup );
            $day_notice = '<div class="notice notice-success"><p>Day removed.'
                . ( ! empty( $res['driver'] ) ? ' Their driver was taken off that day too and emailed.' : '' )
                . '</p></div>';
        } elseif ( $_POST['subsales_day_action'] === 'move' && $day_signup && $day_team ) {
            $res = Subsales_Signups::change_team( $day_signup, $day_team );
            if ( is_wp_error( $res ) ) {
                $day_notice = '<div class="notice notice-error"><p>' . esc_html( $res->get_error_message() ) . '</p></div>';
            } else {
                $moved = $res['driver'] === 'moved' ? ' Their driver moved with them.'
                    : ( $res['driver'] === 'unassigned' ? ' That team already had a driver, so theirs was taken off the day.' : '' );
                $day_notice = '<div class="notice notice-success"><p>Moved to ' . esc_html( $res['team_name'] ) . '.' . $moved . '</p></div>';
            }
        }
    }

    // Handle team creation
    if ( isset( $_POST['add_team'] ) ) {
        check_admin_referer( 'order_sync_add_team' );
        $name = subsales_sanitize_team_name( $_POST['team_name'] ?? '' );
        $code = subsales_sanitize_team_code( $_POST['team_code'] ?? '' );
        $desc = sanitize_textarea_field( $_POST['team_description'] ?? '' );
        $status = isset( $_POST['team_active'] ) ? 'active' : 'inactive';
        if ( empty( $name ) || empty( $code ) ) {
            echo '<div class="notice notice-error"><p>Team name and access code are required.</p></div>';
        } else {
            $ok = order_sync_add_team( $name, $code, $desc, $status );
            if ( $ok ) echo '<div class="notice notice-success"><p>Team created.</p></div>';
            else echo '<div class="notice notice-error"><p>Failed to create team (duplicate name or code?).</p></div>';
        }
    }

    // Handle team update
    if ( isset( $_POST['edit_team'] ) ) {
        check_admin_referer( 'order_sync_edit_team' );
        $tid = intval( $_POST['team_id'] ?? 0 );
        $name = subsales_sanitize_team_name( $_POST['team_name'] ?? '' );
        $code = subsales_sanitize_team_code( $_POST['team_code'] ?? '' );
        $desc = sanitize_textarea_field( $_POST['team_description'] ?? '' );
        $status = isset( $_POST['team_active'] ) ? 'active' : 'inactive';
        if ( $tid && ( ! empty( $name ) && ! empty( $code ) ) ) {
            $updated = $wpdb->update( $teams_table, array( 'name' => $name, 'access_code' => $code, 'description' => $desc, 'status' => $status ), array( 'id' => $tid ), array( '%s', '%s', '%s', '%s' ), array( '%d' ) );
            if ( $updated !== false ) {
                echo '<div class="notice notice-success"><p>Team updated.</p></div>';
            } else {
                echo '<div class="notice notice-error"><p>Failed to update team.</p></div>';
            }
        }
    }

    // Handle AJAX team assignment
    if ( isset( $_POST['assign_user_to_team'] ) ) {
        check_admin_referer( 'order_sync_team_assignment' );
        $user_id = intval( $_POST['user_id'] ?? 0 );
        $team_id = intval( $_POST['team_id'] ?? 0 );
        
        if ( $user_id ) {
            $updated = $wpdb->update(
                $members_table,
                array( 'team_id' => $team_id ),
                array( 'id' => $user_id ),
                array( '%d' ),
                array( '%d' )
            );
            
            if ( $updated !== false ) {
                wp_send_json_success( array( 'message' => 'User assigned to team successfully' ) );
            } else {
                wp_send_json_error( array( 'message' => 'Failed to assign user to team' ) );
            }
        }
        wp_send_json_error( array( 'message' => 'Invalid user ID' ) );
    }

    // Get all users and teams (sort: active first, then by name)
    $all_users = $wpdb->get_results( "SELECT * FROM {$members_table} ORDER BY status DESC, name ASC", ARRAY_A );
    $teams = order_sync_get_teams();

    // What each person is doing THIS SEASON, derived from their active signups.
    // The members table's own `role` column is deprecated and deliberately not
    // read here: it was person-level and never reset between seasons, so a child
    // who drove once was labelled a driver forever. One query for the whole
    // list - never a query per row.
    $season_roles = array();
    $current_season_id = intval( Subsales_Database::current_season_id() );
    $signup_rows = $wpdb->get_results( $wpdb->prepare(
        "SELECT s.user_id, MAX(s.is_driver) AS drives, MIN(s.is_driver) AS sells
           FROM {$wpdb->prefix}ss_signups s
           JOIN {$wpdb->prefix}ss_teams t ON t.id = s.team_id
          WHERE t.season_id = %d AND s.status = 'active'
          GROUP BY s.user_id",
        $current_season_id
    ), ARRAY_A );
    foreach ( (array) $signup_rows as $signup_row ) {
        $drives = intval( $signup_row['drives'] ) === 1;   // has an is_driver=1 signup
        $sells  = intval( $signup_row['sells'] ) === 0;    // has an is_driver=0 signup
        $season_roles[ intval( $signup_row['user_id'] ) ] = $drives
            ? ( $sells ? 'Driver + seller' : 'Driver' )
            : 'Seller';
    }
    
    // Check if editing a user
    $editing_user = false;
    $edit_user = array( 'id' => 0, 'name' => '', 'email' => '', 'phone' => '', 'status' => 'active' );
    if ( isset( $_GET['edit_user'] ) ) {
        $uid = intval( $_GET['edit_user'] );
        if ( $uid ) {
            $row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$members_table} WHERE id = %d", $uid ), ARRAY_A );
            if ( $row ) {
                $editing_user = true;
                $edit_user = $row;
            }
        }
    }
    
    // Check if editing a team
    $editing_team = false;
    $edit_team = array( 'id' => 0, 'name' => '', 'access_code' => '', 'description' => '', 'status' => 'active' );
    if ( isset( $_GET['edit_team'] ) ) {
        $tid = intval( $_GET['edit_team'] );
        if ( $tid ) {
            $row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$teams_table} WHERE id = %d", $tid ), ARRAY_A );
            if ( $row ) {
                $editing_team = true;
                $edit_team = $row;
            }
        }
    }
    ?>
    <div class="wrap">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
            <h1 style="margin: 0;">User &amp; Team Management</h1>
            <div>
                <?php
                // These used to drive the older TEAMS/USERS importer, a second
                // import that disagreed with Set Up Season's. They now use the
                // season's own seller sheet and its import, so there is one
                // way in for kids. The older importer's code is left in place,
                // unlinked.
                ?>
                <a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=subsales_roster_template' ), 'subsales_roster_template' ) ); ?>" class="button" style="margin-right: 8px;">
                    📄 Download Template
                </a>
                <a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=subsales_roster_export' ), 'subsales_roster_export' ) ); ?>" class="button button-secondary" style="margin-right: 8px;">
                    📥 Export Current Data
                </a>
                <a href="<?php echo esc_url( admin_url( 'admin.php?page=subsales-settings&season_step=3#tab-season_setup' ) ); ?>" class="button button-primary">
                    📤 Import Data
                </a>
            </div>
        </div>
        
        <!-- Import Form (hidden by default) -->
        <div id="subsales-import-form" style="display: none; background: #f9f9f9; border: 1px solid #ddd; padding: 20px; margin-bottom: 20px; border-radius: 4px;">
            <h2 style="margin-top: 0;">Import Users & Teams</h2>
            <form method="post" action="<?php echo admin_url( 'admin.php?page=subsales-teams' ); ?>" enctype="multipart/form-data">
                <?php wp_nonce_field( 'subsales_import_users_teams_preview' ); ?>
                <input type="hidden" name="subsales_import_action" value="preview" />
                <p>
                    <label for="import_file"><strong>Select CSV File:</strong></label><br/>
                    <input type="file" name="import_file" id="import_file" accept=".csv" required />
                </p>
                <p>
                    <button type="submit" class="button button-primary">Preview Import</button>
                    <button type="button" class="button" onclick="document.getElementById('subsales-import-form').style.display='none';">Cancel</button>
                </p>
            </form>
        </div>
        
        <!-- Import Preview (shown when preview is generated) -->
        <?php if ( $import_preview ) : ?>
            <?php if ( isset( $import_preview['error'] ) ) : ?>
                <div class="notice notice-error" style="margin-bottom: 20px;">
                    <p><strong>Import Error:</strong></p>
                    <p><?php echo $import_preview['error']; ?></p>
                </div>
            <?php else : ?>
                <div style="background: #fff; border: 1px solid #ccd0d4; padding: 20px; margin-bottom: 20px; border-radius: 4px;">
                    <h2 style="margin-top: 0;">📋 Import Preview</h2>
                    <p><strong>Review the changes below before confirming the import.</strong></p>
                    <p><strong>This is safe to re-run:</strong> nothing is ever deleted. Teams below are created fresh for the current season; members are matched by phone and reactivated if needed. Existing history (orders, signups, prior seasons) is untouched.</p>
                    
                    <h3>Teams to Import (<?php echo count( $import_preview['teams'] ); ?>)</h3>
                    <table class="wp-list-table widefat fixed striped" style="margin-bottom: 20px;">
                        <thead>
                            <tr>
                                <th>Team Name</th>
                                <th>Access Code</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ( $import_preview['teams'] as $team ) : ?>
                                <tr>
                                    <td><?php echo esc_html( wp_unslash( $team['name'] ) ); ?></td>
                                    <td><?php echo esc_html( wp_unslash( $team['access_code'] ) ); ?></td>
                                    <td><?php echo esc_html( $team['status'] ); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    
                    <h3>Users to Import (<?php echo count( $import_preview['users'] ); ?>)</h3>
                    <table class="wp-list-table widefat fixed striped" style="margin-bottom: 20px;">
                        <thead>
                            <tr>
                                <th>Name</th>
                                <th>Phone</th>
                                <th>Email</th>
                                <th>Status</th>
                                <th>Teams</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ( $import_preview['users'] as $user ) : ?>
                                <tr>
                                    <td><?php echo esc_html( wp_unslash( $user['name'] ) ); ?></td>
                                    <td><?php echo esc_html( $user['phone'] ); ?></td>
                                    <td><?php echo esc_html( $user['email'] ); ?></td>
                                    <td><?php echo esc_html( $user['status'] ); ?></td>
                                    <td><?php echo esc_html( implode( ', ', $user['teams'] ) ); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    
                    <form method="post" action="<?php echo admin_url( 'admin.php?page=subsales-teams' ); ?>">
                        <?php wp_nonce_field( 'subsales_import_users_teams_confirm' ); ?>
                        <input type="hidden" name="subsales_import_action" value="confirm" />
                        <input type="hidden" name="import_data" value="<?php echo esc_attr( json_encode( $import_preview ) ); ?>" />
                        <p>
                            <button type="submit" class="button button-primary button-large" onclick="return confirm('Import this roster? Existing members/teams will be updated, new ones created - nothing is deleted.');">
                                ✅ Confirm Import
                            </button>
                            <a href="<?php echo admin_url( 'admin.php?page=subsales-teams' ); ?>" class="button button-large">Cancel</a>
                        </p>
                    </form>
                </div>
            <?php endif; ?>
        <?php endif; ?>
        
        <h2 class="nav-tab-wrapper">
            <a href="?page=subsales-teams&tab=users" class="nav-tab <?php echo $active_tab === 'users' ? 'nav-tab-active' : ''; ?>">Users</a>
            <a href="?page=subsales-teams&tab=teams" class="nav-tab <?php echo $active_tab === 'teams' ? 'nav-tab-active' : ''; ?>">Teams</a>
        </h2>

        <?php
        // Shared season data for both tabs.
        $ss_season_id   = Subsales_Database::current_season_id();
        $ss_teams       = Subsales_Database::get_teams( 'active' );
        $ss_campaigns   = Subsales_Database::get_campaigns( 'active', $ss_season_id );
        $ss_today       = current_time( 'Y-m-d' );

        // Every active signup once, then indexed three ways. Fetching per user
        // and per team instead meant a query for each of them on every load.
        $ss_all     = Subsales_Database::get_signups( array( 'status' => 'active' ) );
        $ss_drivers = array();   // team|campaign => driver name
        $ss_by_user = array();   // user_id      => rows
        $ss_by_team = array();   // team_id      => rows

        // get_signups() spans every season, so last season's days turned up in
        // a seller's list. Keep only this season's campaigns.
        $ss_season_campaigns = array();
        foreach ( $ss_campaigns as $ss_c ) { $ss_season_campaigns[ intval( $ss_c['id'] ) ] = true; }

        foreach ( $ss_all as $ss_row ) {
            if ( ! isset( $ss_season_campaigns[ intval( $ss_row['campaign_id'] ) ] ) ) { continue; }
            if ( ! empty( $ss_row['is_driver'] ) ) {
                $ss_drivers[ $ss_row['team_id'] . '|' . $ss_row['campaign_id'] ] = $ss_row['user_name'];
            }
            $ss_by_user[ intval( $ss_row['user_id'] ) ][] = $ss_row;
            $ss_by_team[ intval( $ss_row['team_id'] ) ][] = $ss_row;
        }

        $ss_day_label = function( $date ) {
            return $date ? date_i18n( 'D, M j', strtotime( $date ) ) : '—';
        };
        ?>
        <?php echo isset( $day_notice ) ? $day_notice : ''; ?>

        <?php if ( $active_tab === 'users' ) : ?>
            <!-- USERS TAB: one person at a time -->
            <?php
            $sel_user_id = isset( $_GET['user'] ) ? intval( $_GET['user'] ) : ( $editing_user ? intval( $edit_user['id'] ) : 0 );
            $sel_user    = null;
            if ( $sel_user_id ) {
                $sel_user = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$members_table} WHERE id = %d", $sel_user_id ), ARRAY_A );
            }
            $sel_days = $sel_user ? ( $ss_by_user[ $sel_user_id ] ?? array() ) : array();
            $sel_taken = array();
            foreach ( $sel_days as $d ) { $sel_taken[ intval( $d['campaign_id'] ) ] = true; }
            $adding_user = isset( $_GET['new_user'] );

            // A parent's rows are driver rows. They do not pick a team - they
            // follow their child - so the screen shows them a different table.
            $sel_is_driver = false;
            foreach ( $sel_days as $d ) { if ( ! empty( $d['is_driver'] ) ) { $sel_is_driver = true; break; } }

            // Active by default; inactive people are still reachable.
            $show_inactive = isset( $_GET['show'] ) && $_GET['show'] === 'all';
            $people = array();
            foreach ( $all_users as $u ) {
                if ( $show_inactive || ( $u['status'] ?? 'active' ) === 'active' || intval( $u['id'] ) === $sel_user_id ) {
                    $people[] = $u;
                }
            }
            $inactive_total = 0;
            foreach ( $all_users as $u ) { if ( ( $u['status'] ?? 'active' ) !== 'active' ) { $inactive_total++; } }
            ?>

            <div class="subsales-tab-content subsales-users-layout">

                <div class="subsales-panel subsales-people">
                    <div class="subsales-panel-head">
                        <label for="allUsersSearchBox">Find a person</label>
                        <input type="text" id="allUsersSearchBox" placeholder="Name, phone or email…" />
                        <div class="subsales-filter">
                            <a class="<?php echo $show_inactive ? '' : 'is-on'; ?>" href="?page=subsales-teams&amp;tab=users<?php echo $sel_user_id ? '&amp;user=' . $sel_user_id : ''; ?>">Active</a>
                            <a class="<?php echo $show_inactive ? 'is-on' : ''; ?>" href="?page=subsales-teams&amp;tab=users&amp;show=all<?php echo $sel_user_id ? '&amp;user=' . $sel_user_id : ''; ?>">All<?php echo $inactive_total ? ' (+' . $inactive_total . ' inactive)' : ''; ?></a>
                        </div>
                        <a href="?page=subsales-teams&amp;tab=users&amp;new_user=1" class="button button-primary" style="width: 100%; text-align: center;">+ Add New User</a>
                    </div>
                    <div id="allUsersTable">
                        <?php if ( empty( $people ) ) : ?>
                            <p style="padding: 14px; color: #646970;">No <?php echo $show_inactive ? '' : 'active '; ?>users<?php echo $show_inactive ? ' yet' : ' this season'; ?>.</p>
                        <?php else : ?>
                            <?php foreach ( $people as $user ) :
                                $uid       = intval( $user['id'] );
                                $u_active  = ( $user['status'] ?? 'active' ) === 'active';
                                $u_days    = $ss_by_user[ $uid ] ?? array();
                                $u_teams   = array();
                                foreach ( $u_days as $ud ) { $u_teams[ $ud['team_name'] ] = true; }
                                ?>
                                <a class="subsales-person<?php echo $uid === $sel_user_id ? ' is-selected' : ''; ?><?php echo $u_active ? '' : ' is-inactive'; ?>"
                                   href="?page=subsales-teams&amp;tab=users&amp;user=<?php echo $uid; ?>">
                                    <span class="subsales-person-name"><?php echo esc_html( wp_unslash( $user['name'] ) ); ?><?php echo $u_active ? '' : ' <em>— inactive</em>'; ?></span>
                                    <span class="subsales-person-meta">
                                        <?php echo esc_html( $user['phone'] ?: 'no phone' ); ?>
                                        <?php
                                        $u_driving = false;
                                        foreach ( $u_days as $ud ) { if ( ! empty( $ud['is_driver'] ) ) { $u_driving = true; break; } }
                                        ?>
                                        · <?php echo count( $u_days ) ? count( $u_days ) . ( $u_driving ? ' driving' : '' ) . ' day' . ( count( $u_days ) === 1 ? '' : 's' ) : 'no days yet'; ?>
                                        <?php if ( $u_teams ) : ?>· <?php echo esc_html( implode( ', ', array_keys( $u_teams ) ) ); ?><?php endif; ?>
                                    </span>
                                </a>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="subsales-panel subsales-person-detail">
                    <?php if ( ! $sel_user && ! $adding_user ) : ?>
                        <div class="subsales-empty">
                            <h2>Pick a person</h2>
                            <p>Choose someone on the left to see their details and the days they are selling, or add a new person.</p>
                        </div>
                    <?php else : ?>
                        <div class="subsales-panel-head subsales-detail-head">
                            <h2><?php echo $sel_user ? esc_html( wp_unslash( $sel_user['name'] ) ) : 'New user'; ?></h2>
                            <?php if ( $sel_user ) : ?>
                                <span class="subsales-pill <?php echo ( $sel_user['status'] ?? 'active' ) === 'active' ? 'is-on' : 'is-off'; ?>">
                                    <?php echo ( $sel_user['status'] ?? 'active' ) === 'active' ? 'Active' : 'Inactive'; ?>
                                </span>
                            <?php endif; ?>
                        </div>

                        <form method="post" action="?page=subsales-teams&amp;tab=users" class="subsales-detail-form">
                            <?php if ( $sel_user ) : wp_nonce_field( 'order_sync_edit_user' ); else : wp_nonce_field( 'order_sync_add_user' ); endif; ?>
                            <input type="hidden" name="user_id" value="<?php echo $sel_user ? intval( $sel_user['id'] ) : 0; ?>" />
                            <div class="subsales-field-row">
                                <div>
                                    <label for="user_name">Name</label>
                                    <input type="text" id="user_name" name="user_name" value="<?php echo $sel_user ? esc_attr( wp_unslash( $sel_user['name'] ) ) : ''; ?>" required />
                                </div>
                                <div>
                                    <label for="user_phone">Phone</label>
                                    <input type="text" id="user_phone" name="user_phone" value="<?php echo $sel_user ? esc_attr( $sel_user['phone'] ) : ''; ?>" required />
                                </div>
                                <div>
                                    <label for="user_email">Email</label>
                                    <input type="email" id="user_email" name="user_email" value="<?php echo $sel_user ? esc_attr( wp_unslash( $sel_user['email'] ) ) : ''; ?>" />
                                </div>
                            </div>
                            <p class="subsales-actions">
                                <label class="subsales-check"><input type="checkbox" name="user_active" value="1" <?php checked( ! $sel_user || ( $sel_user['status'] ?? 'active' ) === 'active' ); ?> /> Active this season</label>
                                <button type="submit" name="<?php echo $sel_user ? 'edit_user' : 'add_user'; ?>" class="button button-primary"><?php echo $sel_user ? 'Save details' : 'Create user'; ?></button>
                                <span class="subsales-hint">Phone is how they sign in on the app. Changing it changes their login.</span>
                            </p>
                        </form>

                        <?php if ( $sel_user ) : ?>
                            <div class="subsales-days">
                                <h3><?php echo $sel_is_driver ? 'Driving days' : 'Selling days'; ?> <span><?php echo count( $sel_days ); ?> this season</span></h3>

                                <table class="wp-list-table widefat striped subsales-day-table">
                                    <thead>
                                        <tr>
                                            <th style="width: 200px;">Date</th>
                                            <th>Team</th>
                                            <th style="width: 210px;"><?php echo $sel_is_driver ? 'Driving for' : ''; ?></th>
                                            <th style="width: 110px;"></th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php if ( empty( $sel_days ) ) : ?>
                                            <tr><td colspan="4" style="color: #646970;">Not signed up for any days yet.</td></tr>
                                        <?php endif; ?>
                                        <?php // A driver's row: no team control - they go where their child goes. ?>
                                        <?php if ( $sel_is_driver ) : ?>
                                            <?php foreach ( $sel_days as $d ) :
                                                $child = '';
                                                if ( ! empty( $d['driver_for_user_id'] ) ) {
                                                    $child = (string) $wpdb->get_var( $wpdb->prepare(
                                                        "SELECT name FROM {$members_table} WHERE id = %d", intval( $d['driver_for_user_id'] )
                                                    ) );
                                                }
                                                ?>
                                                <tr>
                                                    <td><strong><?php echo esc_html( $ss_day_label( $d['campaign_date'] ) ); ?></strong><?php if ( ! empty( $d['campaign_name'] ) ) : ?><br /><small><?php echo esc_html( $d['campaign_name'] ); ?></small><?php endif; ?></td>
                                                    <td><a href="?page=subsales-teams&amp;tab=teams&amp;team=<?php echo intval( $d['team_id'] ); ?>#team-<?php echo intval( $d['team_id'] ); ?>"><?php echo esc_html( $d['team_name'] ); ?></a></td>
                                                    <td><?php echo $child ? esc_html( $child ) : '<span class="subsales-hint">not linked to a child</span>'; ?></td>
                                                    <td>
                                                        <form method="post" action="?page=subsales-teams&amp;tab=users&amp;user=<?php echo $sel_user_id; ?>" onsubmit="return confirm('Take this parent off driving that day?');">
                                                            <?php wp_nonce_field( 'subsales_day_edit' ); ?>
                                                            <input type="hidden" name="subsales_day_action" value="remove" />
                                                            <input type="hidden" name="day_signup_id" value="<?php echo intval( $d['id'] ); ?>" />
                                                            <button type="submit" class="button-link subsales-remove">Remove</button>
                                                        </form>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        <?php else : ?>
                                        <?php foreach ( $sel_days as $d ) :
                                            $dkey   = $d['team_id'] . '|' . $d['campaign_id'];
                                            $driver = $ss_drivers[ $dkey ] ?? '';
                                            ?>
                                            <tr>
                                                <td><strong><?php echo esc_html( $ss_day_label( $d['campaign_date'] ) ); ?></strong><?php if ( ! empty( $d['campaign_name'] ) ) : ?><br /><small><?php echo esc_html( $d['campaign_name'] ); ?></small><?php endif; ?></td>
                                                <td>
                                                    <form method="post" action="?page=subsales-teams&amp;tab=users&amp;user=<?php echo $sel_user_id; ?>" class="subsales-inline">
                                                        <?php wp_nonce_field( 'subsales_day_edit' ); ?>
                                                        <input type="hidden" name="subsales_day_action" value="move" />
                                                        <input type="hidden" name="day_signup_id" value="<?php echo intval( $d['id'] ); ?>" />
                                                        <label class="screen-reader-text" for="team-<?php echo intval( $d['id'] ); ?>">Team for this day</label>
                                                        <select id="team-<?php echo intval( $d['id'] ); ?>" name="day_team_id" onchange="this.form.submit();">
                                                            <?php foreach ( $ss_teams as $t ) : ?>
                                                                <option value="<?php echo intval( $t['id'] ); ?>" <?php selected( intval( $t['id'] ), intval( $d['team_id'] ) ); ?>><?php echo esc_html( $t['name'] ); ?></option>
                                                            <?php endforeach; ?>
                                                        </select>
                                                        <noscript><button type="submit" class="button button-small">Move</button></noscript>
                                                    </form>
                                                    <a class="subsales-jump" href="?page=subsales-teams&amp;tab=teams&amp;team=<?php echo intval( $d['team_id'] ); ?>#team-<?php echo intval( $d['team_id'] ); ?>"
                                                       aria-label="Open <?php echo esc_attr( $d['team_name'] ); ?> on the Teams tab" title="Open <?php echo esc_attr( $d['team_name'] ); ?> on the Teams tab">
                                                        <span class="dashicons dashicons-external" aria-hidden="true"></span>
                                                    </a>
                                                </td>
                                                <td><?php if ( ! $driver ) : ?><span class="subsales-driver-off">No driver</span><?php endif; ?></td>
                                                <td>
                                                    <form method="post" action="?page=subsales-teams&amp;tab=users&amp;user=<?php echo $sel_user_id; ?>" onsubmit="return confirm('Remove this day? A driver who signed up through this seller comes off it too.');">
                                                        <?php wp_nonce_field( 'subsales_day_edit' ); ?>
                                                        <input type="hidden" name="subsales_day_action" value="remove" />
                                                        <input type="hidden" name="day_signup_id" value="<?php echo intval( $d['id'] ); ?>" />
                                                        <button type="submit" class="button-link subsales-remove">Remove</button>
                                                    </form>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                        <?php endif; ?>

                                        <?php if ( ! $sel_is_driver ) : ?>
                                        <tr class="subsales-add-row">
                                            <form method="post" action="?page=subsales-teams&amp;tab=users&amp;user=<?php echo $sel_user_id; ?>" id="subsales-add-day">
                                                <?php wp_nonce_field( 'subsales_day_edit' ); ?>
                                                <input type="hidden" name="subsales_day_action" value="add" />
                                                <input type="hidden" name="day_user_id" value="<?php echo $sel_user_id; ?>" />
                                            </form>
                                            <td>
                                                <label class="screen-reader-text" for="add_day_campaign">Add a date</label>
                                                <select id="add_day_campaign" name="day_campaign_id" form="subsales-add-day">
                                                    <?php foreach ( $ss_campaigns as $c ) : ?>
                                                        <?php if ( isset( $sel_taken[ intval( $c['id'] ) ] ) ) { continue; } ?>
                                                        <option value="<?php echo intval( $c['id'] ); ?>"><?php echo esc_html( $ss_day_label( $c['campaign_date'] ) ); ?><?php echo $c['campaign_date'] < $ss_today ? ' (past)' : ''; ?></option>
                                                    <?php endforeach; ?>
                                                </select>
                                            </td>
                                            <td>
                                                <label class="screen-reader-text" for="add_day_team">Team for that date</label>
                                                <select id="add_day_team" name="day_team_id" form="subsales-add-day">
                                                    <?php foreach ( $ss_teams as $t ) : ?>
                                                        <option value="<?php echo intval( $t['id'] ); ?>"><?php echo esc_html( $t['name'] ); ?></option>
                                                    <?php endforeach; ?>
                                                </select>
                                            </td>
                                            <td class="subsales-hint">Set by the driver's own sign-up</td>
                                            <td><button type="submit" class="button" form="subsales-add-day">Add</button></td>
                                        </tr>
                                        <?php endif; ?>
                                    </tbody>
                                </table>

                                <div class="subsales-note"<?php echo $sel_is_driver ? ' style="display:none"' : ''; ?>>
                                    <strong>Removing a day also removes their driver from it.</strong>
                                    A parent who signed up through this seller drives with them, so taking a day away here takes the parent off that day too and emails them — the same as when the seller does it themselves.
                                </div>
                            </div>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
            </div>

        <?php else : ?>
            <!-- TEAMS TAB: teams that exist, by date -->
            <?php
            $open_team = isset( $_GET['team'] ) ? intval( $_GET['team'] ) : ( $editing_team ? intval( $edit_team['id'] ) : 0 );

            // Each team's days, and the next one coming up, so teams with
            // nothing scheduled sink to the bottom.
            $team_rows = array();
            foreach ( $ss_teams as $t ) {
                $tid  = intval( $t['id'] );
                $days = array();
                foreach ( ( $ss_by_team[ $tid ] ?? array() ) as $r ) {
                    $cid = intval( $r['campaign_id'] );
                    if ( ! isset( $days[ $cid ] ) ) {
                        $days[ $cid ] = array( 'date' => $r['campaign_date'], 'name' => $r['campaign_name'], 'sellers' => array() );
                    }
                    if ( empty( $r['is_driver'] ) ) {
                        $days[ $cid ]['sellers'][] = $r['user_name'];
                    }
                }
                $next = '9999-99-99';
                foreach ( $days as $d ) {
                    if ( $d['date'] >= $ss_today && $d['date'] < $next ) { $next = $d['date']; }
                }
                $sellers = array();
                foreach ( $days as $d ) { foreach ( $d['sellers'] as $n ) { $sellers[ $n ] = true; } }
                $team_rows[] = array( 'team' => $t, 'days' => $days, 'next' => $next, 'sellers' => count( $sellers ) );
            }
            usort( $team_rows, function( $a, $b ) {
                if ( $a['next'] === $b['next'] ) { return strcasecmp( $a['team']['name'], $b['team']['name'] ); }
                return strcmp( $a['next'], $b['next'] );
            } );
            ?>

            <div class="subsales-tab-content">
                <div class="subsales-teams-bar">
                    <label class="screen-reader-text" for="teamSearchBox">Search teams</label>
                    <input type="text" id="teamSearchBox" placeholder="Search teams…" />
                    <span class="subsales-hint"><?php echo count( $team_rows ); ?> team<?php echo count( $team_rows ) === 1 ? '' : 's'; ?> this season · sorted by next selling day</span>
                    <a href="?page=subsales-teams&amp;tab=teams&amp;new_team=1" class="button button-primary">+ Add Team</a>
                </div>

                <?php if ( $editing_team || isset( $_GET['new_team'] ) ) : ?>
                    <div class="subsales-panel subsales-team-form">
                        <div class="subsales-panel-head"><h2><?php echo $editing_team ? 'Edit team' : 'Add team'; ?></h2></div>
                        <form method="post" action="?page=subsales-teams&amp;tab=teams" class="subsales-detail-form">
                            <?php if ( $editing_team ) : wp_nonce_field( 'order_sync_edit_team' ); else : wp_nonce_field( 'order_sync_add_team' ); endif; ?>
                            <input type="hidden" name="team_id" value="<?php echo $editing_team ? intval( $edit_team['id'] ) : 0; ?>" />
                            <div class="subsales-field-row">
                                <div>
                                    <label for="team_name">Team name</label>
                                    <input type="text" id="team_name" name="team_name" value="<?php echo $editing_team ? esc_attr( $edit_team['name'] ) : ''; ?>" required />
                                </div>
                                <div>
                                    <label for="team_code">Access code</label>
                                    <input type="text" id="team_code" name="team_code" value="<?php echo $editing_team ? esc_attr( $edit_team['access_code'] ) : ''; ?>" />
                                </div>
                                <div>
                                    <label for="team_description">Notes</label>
                                    <input type="text" id="team_description" name="team_description" value="<?php echo $editing_team && isset( $edit_team['description'] ) ? esc_attr( $edit_team['description'] ) : ''; ?>" />
                                </div>
                            </div>
                            <p class="subsales-actions">
                                <label class="subsales-check"><input type="checkbox" name="team_active" value="1" <?php checked( ! $editing_team || ( $edit_team['status'] ?? 'active' ) === 'active' ); ?> /> Active</label>
                                <button type="submit" name="<?php echo $editing_team ? 'edit_team' : 'add_team'; ?>" class="button button-primary"><?php echo $editing_team ? 'Save team' : 'Add team'; ?></button>
                                <a href="?page=subsales-teams&amp;tab=teams" class="button">Cancel</a>
                            </p>
                            <div class="subsales-note">
                                <strong>Who is on this team is not set here.</strong>
                                Membership is per selling day now — add or remove sellers on a team's days below, or from a person's own page.
                            </div>
                        </form>
                    </div>
                <?php endif; ?>

                <?php if ( empty( $team_rows ) ) : ?>
                    <p>No teams yet. A team is created from a seller's sign-up, or with Add Team above.</p>
                <?php endif; ?>

                <div id="teamsList">
                    <?php foreach ( $team_rows as $row ) :
                        $t    = $row['team'];
                        $tid  = intval( $t['id'] );
                        $open = $tid === $open_team;
                        $no_driver_days = 0;
                        foreach ( $row['days'] as $cid => $d ) {
                            if ( empty( $ss_drivers[ $tid . '|' . $cid ] ) ) { $no_driver_days++; }
                        }
                        ?>
                        <div id="team-<?php echo $tid; ?>" class="subsales-panel subsales-team<?php echo $open ? ' is-open' : ''; ?>" data-team-search="<?php echo esc_attr( strtolower( $t['name'] . ' ' . $t['access_code'] ) ); ?>">
                            <div class="subsales-panel-head subsales-team-head">
                                <h2><a href="?page=subsales-teams&amp;tab=teams&amp;team=<?php echo $open ? 0 : $tid; ?>"><?php echo esc_html( $t['name'] ); ?></a></h2>
                                <code><?php echo esc_html( $t['access_code'] ); ?></code>
                                <span class="subsales-hint">
                                    <?php echo count( $row['days'] ); ?> selling day<?php echo count( $row['days'] ) === 1 ? '' : 's'; ?>
                                    · <?php echo intval( $row['sellers'] ); ?> seller<?php echo intval( $row['sellers'] ) === 1 ? '' : 's'; ?>
                                    <?php if ( $no_driver_days ) : ?> · <span class="subsales-driver-off"><?php echo $no_driver_days; ?> day<?php echo $no_driver_days === 1 ? '' : 's'; ?> with no driver</span><?php endif; ?>
                                </span>
                                <a href="?page=subsales-teams&amp;tab=teams&amp;edit_team=<?php echo $tid; ?>" class="button">Edit team</a>
                            </div>

                            <?php if ( $open ) : ?>
                                <table class="wp-list-table widefat striped subsales-day-table">
                                    <thead>
                                        <tr>
                                            <th style="width: 200px;">Date</th>
                                            <th>Selling that day</th>
                                            <th style="width: 240px;">Driver</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php if ( empty( $row['days'] ) ) : ?>
                                            <tr><td colspan="3" style="color: #646970;">Nothing scheduled. Add a day from a person's page.</td></tr>
                                        <?php endif; ?>
                                        <?php
                                        $days = $row['days'];
                                        uasort( $days, function( $a, $b ) { return strcmp( $a['date'], $b['date'] ); } );
                                        foreach ( $days as $cid => $d ) :
                                            $driver = $ss_drivers[ $tid . '|' . $cid ] ?? '';
                                            ?>
                                            <tr>
                                                <td><strong><?php echo esc_html( $ss_day_label( $d['date'] ) ); ?></strong><?php if ( ! empty( $d['name'] ) ) : ?><br /><small><?php echo esc_html( $d['name'] ); ?></small><?php endif; ?></td>
                                                <td><?php echo $d['sellers'] ? esc_html( implode( ', ', $d['sellers'] ) ) : '<span style="color:#646970;">nobody yet</span>'; ?></td>
                                                <td><?php if ( $driver ) : ?><span class="subsales-driver-on"><?php echo esc_html( $driver ); ?></span><?php else : ?><span class="subsales-driver-off">Driver missing</span><?php endif; ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>
        
        <style>
        /* Users tab: people list beside one person's detail */
        .subsales-users-layout{display:grid;grid-template-columns:320px minmax(0,1fr);gap:18px;margin-top:18px;align-items:start}
        .subsales-panel{background:#fff;border:1px solid #c3c4c7;border-radius:4px}
        .subsales-panel-head{padding:14px 16px;border-bottom:1px solid #dcdcde;display:flex;align-items:center;gap:12px;flex-wrap:wrap}
        .subsales-panel-head h2{margin:0;font-size:17px}
        .subsales-people .subsales-panel-head{flex-direction:column;align-items:stretch;gap:8px}
        .subsales-people label{font-size:12px;font-weight:600;text-transform:uppercase;letter-spacing:.04em;color:#50575e}
        .subsales-people input[type=text]{width:100%}
        .subsales-person{display:block;padding:11px 14px;border-bottom:1px solid #f0f0f1;border-left:4px solid transparent;text-decoration:none;color:#1d2327}
        .subsales-person:hover{background:#f6f7f7}
        .subsales-person.is-selected{background:#f6f7f7;border-left-color:#2271b1}
        .subsales-person.is-inactive{opacity:.6}
        .subsales-person-name{display:block;font-weight:600;font-size:14px}
        .subsales-person-meta{display:block;font-size:12px;color:#50575e;margin-top:2px}
        .subsales-filter{display:flex;gap:6px}
        .subsales-filter a{flex:1 1 auto;text-align:center;font-size:12px;padding:5px 8px;border:1px solid #dcdcde;border-radius:3px;text-decoration:none;color:#50575e;background:#f6f7f7}
        .subsales-filter a.is-on{background:#2271b1;border-color:#2271b1;color:#fff;font-weight:600}
        .subsales-empty{padding:40px 24px;text-align:center;color:#50575e}
        .subsales-empty h2{margin:0 0 6px 0}
        .subsales-detail-head h2{flex-grow:1}
        .subsales-pill{font-size:12px;font-weight:600;border-radius:10px;padding:3px 10px}
        .subsales-pill.is-on{color:#0f5132;background:#e7f5ec;border:1px solid #b6e0c6}
        .subsales-pill.is-off{color:#50575e;background:#f0f0f1;border:1px solid #dcdcde}
        .subsales-detail-form{padding:18px 16px;border-bottom:1px solid #dcdcde}
        .subsales-field-row{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:14px}
        .subsales-field-row label{display:block;font-size:12px;font-weight:600;color:#50575e;margin-bottom:4px}
        .subsales-field-row input{width:100%}
        .subsales-actions{display:flex;align-items:center;gap:14px;flex-wrap:wrap;margin:14px 0 0 0}
        .subsales-check{font-size:13px}
        .subsales-hint{font-size:12px;color:#646970}
        .subsales-days{padding:18px 16px}
        .subsales-days h3{margin:0 0 10px 0;font-size:15px}
        .subsales-days h3 span{font-weight:400;color:#646970;font-size:13px;margin-left:8px}
        .subsales-day-table td{vertical-align:middle}
        .subsales-inline{display:inline}
        .subsales-add-row td{background:#f6f7f7}
        .subsales-remove{color:#b32d2e;text-decoration:none}
        .subsales-driver-on{color:#0f5132;font-weight:600}
        .subsales-driver-off{color:#8c4b00;font-weight:600}
        .subsales-note{margin-top:14px;background:#fcf9e8;border:1px solid #f0e2a1;border-radius:4px;padding:12px 14px;font-size:13px;color:#614700}
        /* Teams tab */
        .subsales-teams-bar{display:flex;align-items:center;gap:14px;margin:18px 0 14px 0;flex-wrap:wrap}
        .subsales-teams-bar input[type=text]{width:260px}
        .subsales-teams-bar .button-primary{margin-left:auto}
        .subsales-team{margin-bottom:12px}
        .subsales-team.is-open{border-left:4px solid #2271b1}
        .subsales-team:target{box-shadow:0 0 0 2px #2271b1}
        .subsales-jump{margin-left:8px;text-decoration:none;vertical-align:middle;color:#2271b1}
        .subsales-jump .dashicons{font-size:16px;width:16px;height:16px;line-height:1}
        .subsales-team-head h2{margin:0;font-size:17px;flex-grow:0}
        .subsales-team-head h2 a{text-decoration:none}
        .subsales-team-head .subsales-hint{flex-grow:1}
        .subsales-team-form{margin-bottom:16px}
        @media (max-width:1100px){
            .subsales-users-layout{grid-template-columns:1fr}
            .subsales-field-row{grid-template-columns:1fr}
        }
        .nav-tab-wrapper {
            border-bottom: 1px solid #ccc;
            margin: 20px 0 0 0;
            padding: 0;
        }
        .nav-tab {
            border: 1px solid #ccc;
            border-bottom: none;
            background: #f1f1f1;
            color: #555;
        }
        .nav-tab-active {
            background: #fff;
            border-bottom: 1px solid #fff;
            color: #000;
            margin-bottom: -1px;
        }
        .user-card {
            transition: all 0.2s ease;
        }
        .user-card:hover {
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
            transform: translateY(-1px);
        }
        .team-dropzone {
            transition: background 0.2s ease;
        }
        .status-active { color: #46b450; font-weight: bold; }
        .status-pending { color: #ffb900; font-weight: bold; }
        .status-inactive { color: #dc3232; font-weight: bold; }
        </style>
        
        <script>
        (function($) {
            $(document).ready(function() {
                // The people list is a list of links now, not table rows.
                $('#allUsersSearchBox').on('keyup', function() {
                    const q = $(this).val().toLowerCase();
                    $('#allUsersTable .subsales-person').each(function() {
                        $(this).toggle($(this).text().toLowerCase().indexOf(q) > -1);
                    });
                });

                $('#teamSearchBox').on('keyup', function() {
                    const q = $(this).val().toLowerCase();
                    $('#teamsList .subsales-team').each(function() {
                        $(this).toggle(($(this).data('team-search') || '').indexOf(q) > -1);
                    });
                });
            });
        })(jQuery);
        </script>
    </div>
    <?php
}

// AJAX handler for adding user to team (many-to-many)
add_action( 'wp_ajax_subsales_add_user_to_team', 'subsales_ajax_add_user_to_team' );
function subsales_ajax_add_user_to_team() {
    check_ajax_referer( 'subsales_team_assign', 'nonce' );
    
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_send_json_error( array( 'message' => 'Unauthorized' ) );
    }
    
    global $wpdb;
    $user_teams_table = $wpdb->prefix . 'ss_user_teams';
    
    $user_id = intval( $_POST['user_id'] ?? 0 );
    $team_id = intval( $_POST['team_id'] ?? 0 );
    
    if ( $user_id && $team_id ) {
        // Check if already assigned
        $exists = $wpdb->get_var( $wpdb->prepare(
            "SELECT id FROM {$user_teams_table} WHERE user_id = %d AND team_id = %d",
            $user_id,
            $team_id
        ));
        
        if ( $exists ) {
            wp_send_json_error( array( 'message' => 'User is already assigned to this team' ) );
        }
        
        $result = $wpdb->insert(
            $user_teams_table,
            array( 'user_id' => $user_id, 'team_id' => $team_id ),
            array( '%d', '%d' )
        );
        
        if ( $result ) {
            wp_send_json_success( array( 'message' => 'User added to team successfully' ) );
        } else {
            wp_send_json_error( array( 'message' => 'Database insert failed' ) );
        }
    }
    
    wp_send_json_error( array( 'message' => 'Invalid user or team ID' ) );
}

// AJAX handler for removing user from team
add_action( 'wp_ajax_subsales_remove_user_from_team', 'subsales_ajax_remove_user_from_team' );
function subsales_ajax_remove_user_from_team() {
    check_ajax_referer( 'subsales_team_assign', 'nonce' );
    
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_send_json_error( array( 'message' => 'Unauthorized' ) );
    }
    
    global $wpdb;
    $user_teams_table = $wpdb->prefix . 'ss_user_teams';
    
    $user_id = intval( $_POST['user_id'] ?? 0 );
    $team_id = intval( $_POST['team_id'] ?? 0 );
    
    if ( $user_id && $team_id ) {
        $deleted = $wpdb->delete(
            $user_teams_table,
            array( 'user_id' => $user_id, 'team_id' => $team_id ),
            array( '%d', '%d' )
        );
        
        if ( $deleted ) {
            wp_send_json_success( array( 'message' => 'User removed from team successfully' ) );
        } else {
            wp_send_json_error( array( 'message' => 'Database delete failed' ) );
        }
    }
    
    wp_send_json_error( array( 'message' => 'Invalid user or team ID' ) );
}

// ========================================
// Campaign AJAX Handlers
// ========================================

/**
 * Toggle campaign date (activate/deactivate)
 */
function subsales_ajax_toggle_campaign() {
    check_ajax_referer( 'subsales_campaign_nonce', 'nonce' );
    
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_send_json_error( array( 'message' => 'Unauthorized' ) );
    }
    
    $date = isset( $_POST['date'] ) ? sanitize_text_field( $_POST['date'] ) : '';
    $action = isset( $_POST['campaign_action'] ) ? sanitize_text_field( $_POST['campaign_action'] ) : '';
    
    if ( ! $date || ! $action ) {
        wp_send_json_error( array( 'message' => 'Missing parameters' ) );
    }
    
    // Validate date format
    if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
        wp_send_json_error( array( 'message' => 'Invalid date format' ) );
    }
    
    // Check if campaign exists
    $campaign = Subsales_Database::get_campaign_by_date( $date );
    
    if ( $action === 'activate' ) {
        if ( $campaign ) {
            // Update existing campaign to active
            $result = Subsales_Database::toggle_campaign_status( $campaign['id'], 'active' );
        } else {
            // Create new campaign
            $result = Subsales_Database::save_campaign( array(
                'campaign_date' => $date,
                'campaign_name' => '',
                'status' => 'active'
            ) );
        }
        
        if ( $result ) {
            subsales_log( 'INFO', 'campaigns', 'Campaign date activated: ' . $date, array(), 'admin' );
            wp_send_json_success( array( 'message' => 'Campaign activated' ) );
        } else {
            wp_send_json_error( array( 'message' => 'Failed to activate campaign' ) );
        }
    } elseif ( $action === 'deactivate' ) {
        if ( $campaign ) {
            $result = Subsales_Database::toggle_campaign_status( $campaign['id'], 'inactive' );
            
            if ( $result ) {
                subsales_log( 'INFO', 'campaigns', 'Campaign date deactivated: ' . $date, array(), 'admin' );
                wp_send_json_success( array( 'message' => 'Campaign deactivated' ) );
            } else {
                wp_send_json_error( array( 'message' => 'Failed to deactivate campaign' ) );
            }
        } else {
            wp_send_json_error( array( 'message' => 'Campaign not found' ) );
        }
    } else {
        wp_send_json_error( array( 'message' => 'Invalid action' ) );
    }
}

/**
 * Delete campaign date
 */
function subsales_ajax_delete_campaign() {
    check_ajax_referer( 'subsales_campaign_nonce', 'nonce' );
    
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_send_json_error( array( 'message' => 'Unauthorized' ) );
    }
    
    $campaign_id = isset( $_POST['campaign_id'] ) ? intval( $_POST['campaign_id'] ) : 0;
    
    if ( ! $campaign_id ) {
        wp_send_json_error( array( 'message' => 'Missing campaign ID' ) );
    }
    
    // true on success, otherwise the reason it was refused - show that verbatim
    // rather than guessing at "has signups", which was only ever one of three.
    $result = Subsales_Database::delete_campaign( $campaign_id );

    if ( true === $result ) {
        subsales_log( 'INFO', 'campaigns', 'Campaign deleted: ID ' . $campaign_id, array(), 'admin' );
        wp_send_json_success( array( 'message' => 'Campaign deleted' ) );
    } else {
        wp_send_json_error( array( 'message' => $result ) );
    }
}

/**
 * Get campaign signups for modal display
 */
function subsales_ajax_get_campaign_signups() {
    check_ajax_referer( 'subsales_campaign_nonce', 'nonce' );
    
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_send_json_error( array( 'message' => 'Unauthorized' ) );
    }
    
    $campaign_id = isset( $_POST['campaign_id'] ) ? intval( $_POST['campaign_id'] ) : 0;
    
    if ( ! $campaign_id ) {
        wp_send_json_error( array( 'message' => 'Missing campaign ID' ) );
    }
    
    $campaign = Subsales_Database::get_campaign( $campaign_id );
    
    if ( ! $campaign ) {
        wp_send_json_error( array( 'message' => 'Campaign not found' ) );
    }
    
    global $wpdb;
    
    // Get signups with member and team info
    $signups = Subsales_Database::get_signups( array(
        'campaign_id' => $campaign_id,
        'status' => 'active'
    ) );
    
    // Get all teams for the add signup dropdown
    $teams = Subsales_Database::get_teams( 'active' );
    
    // Get driver info for each team
    $team_campaigns_table = $wpdb->prefix . 'ss_team_campaigns';
    $driver_info = array();
    foreach ( $signups as $signup ) {
        $team_id = $signup['team_id'];
        if ( ! isset( $driver_info[ $team_id ] ) ) {
            $result = $wpdb->get_row( $wpdb->prepare(
                "SELECT driver_name, driver_updated_by, driver_updated_at 
                 FROM $team_campaigns_table 
                 WHERE team_id = %d AND campaign_id = %d",
                $team_id,
                $campaign_id
            ), ARRAY_A );
            $driver_info[ $team_id ] = $result ?: array( 'driver_name' => '', 'driver_updated_by' => '', 'driver_updated_at' => '' );
        }
    }
    
    // Group by team
    $team_signups = array();
    foreach ( $signups as $signup ) {
        $team_id = $signup['team_id'];
        if ( ! isset( $team_signups[ $team_id ] ) ) {
            $team_signups[ $team_id ] = array(
                'team_id' => $team_id,
                'team_name' => $signup['team_name'],
                'members' => array(),
                'driver_name' => isset( $driver_info[ $team_id ] ) ? $driver_info[ $team_id ]['driver_name'] : '',
                'driver_updated_by' => isset( $driver_info[ $team_id ] ) ? $driver_info[ $team_id ]['driver_updated_by'] : '',
                'driver_updated_at' => isset( $driver_info[ $team_id ] ) ? $driver_info[ $team_id ]['driver_updated_at'] : ''
            );
        }
        
        $team_signups[ $team_id ]['members'][] = array(
            'signup_id' => $signup['id'],
            'user_id' => $signup['user_id'],
            'name' => $signup['user_name'],
            'phone' => $signup['user_phone'],
            'email' => $signup['user_email']
        );
    }
    
    // Build HTML - Compact team list view
    $date_formatted = date( 'F j, Y', strtotime( $campaign['campaign_date'] ) );
    $html = '<div class="subsales-signups-modal-header">';
    $html .= '<h2>Signups for ' . esc_html( $date_formatted ) . '</h2>';
    $html .= '<button type="button" class="button button-primary" id="add-signup-btn">+ Add Signup</button>';
    $html .= '</div>';
    
    // Add signup form (hidden by default) - NOW WITH IMMEDIATE MEMBER ADDITION
    $html .= '<div id="add-signup-form" style="display: none; background: #f0f0f1; padding: 15px; border-radius: 4px; margin: 15px 0;">';
    $html .= '<h3 style="margin-top: 0;">Add New Signup</h3>';
    $html .= '<div style="margin-bottom: 10px;">';
    $html .= '<label style="display: block; font-weight: 600; margin-bottom: 5px;">Team:</label>';
    $html .= '<select id="new-signup-team" style="width: 100%; padding: 6px;">';
    $html .= '<option value="">Select a team...</option>';
    foreach ( $teams as $team ) {
        $html .= '<option value="' . esc_attr( $team['id'] ) . '">' . esc_html( $team['name'] ) . '</option>';
    }
    $html .= '</select>';
    $html .= '</div>';
    
    // Member selection - search with immediate add (like Edit flow)
    $html .= '<div id="member-selection-area">';
    $html .= '<div style="margin-bottom: 10px;">';
    $html .= '<label style="display: block; font-weight: 600; margin-bottom: 5px;">Add Member:</label>';
    $html .= '<input type="text" id="new-signup-search" placeholder="Search member by name or phone..." style="width: 100%; padding: 6px;">';
    $html .= '<div id="member-search-results" style="border: 1px solid #ddd; display: none; max-height: 200px; overflow-y: auto; background: white; margin-top: 2px;"></div>';
    $html .= '</div>';
    $html .= '</div>';
    
    // Added members list (initially hidden)
    $html .= '<div id="new-signup-members-list" style="display: none; margin-bottom: 15px;">';
    $html .= '<p style="font-weight: 600; margin-bottom: 8px;">Members:</p>';
    $html .= '<ul id="new-signup-members-ul" style="margin: 0; padding: 0; list-style: none;"></ul>';
    $html .= '</div>';
    
    $html .= '<div style="display: flex; gap: 10px;">';
    $html .= '<button type="button" class="button" id="cancel-signup-btn">Close</button>';
    $html .= '</div>';
    $html .= '</div>';
    
    if ( empty( $team_signups ) ) {
        $html .= '<p style="padding: 20px; text-align: center; color: #666;">No signups yet for this date. Click "Add Signup" to add one.</p>';
    } else {
        // Compact team list
        $html .= '<div class="subsales-signups-compact-list">';
        $html .= '<table class="wp-list-table widefat fixed striped">';
        $html .= '<thead><tr>';
        $html .= '<th style="width: 40%;">Team</th>';
        $html .= '<th style="width: 20%;">Members</th>';
        $html .= '<th style="width: 25%;">Driver</th>';
        $html .= '<th style="width: 15%;">Actions</th>';
        $html .= '</tr></thead><tbody>';
        
        foreach ( $team_signups as $team ) {
            $html .= '<tr class="team-compact-row" data-team-id="' . esc_attr( $team['team_id'] ) . '">';
            $html .= '<td><strong>' . esc_html( $team['team_name'] ) . '</strong></td>';
            $html .= '<td>' . count( $team['members'] ) . ' members</td>';
            $html .= '<td>';
            if ( $team['driver_name'] ) {
                $html .= '<span class="dashicons dashicons-yes" style="color: #46b450;"></span> ' . esc_html( $team['driver_name'] );
            } else {
                $html .= '<span style="color: #999;">—</span>';
            }
            $html .= '</td>';
            $html .= '<td><button type="button" class="button button-small edit-team-btn" data-team-id="' . esc_attr( $team['team_id'] ) . '">Edit</button></td>';
            $html .= '</tr>';
            
            // Hidden expandable detail row
            $html .= '<tr class="team-detail-row" data-team-id="' . esc_attr( $team['team_id'] ) . '" style="display: none;">';
            $html .= '<td colspan="4">';
            $html .= '<div class="team-detail-content">';
            
            // Driver section
            $html .= '<div class="driver-section" style="background: #fff3cd; padding: 12px; border-radius: 4px; margin-bottom: 12px;">';
            $html .= '<label style="display: block; font-weight: 600; margin-bottom: 5px;">Driver:</label>';
            $html .= '<div style="display: flex; gap: 10px; align-items: center;">';
            $html .= '<input type="text" class="driver-name-input" data-team-id="' . esc_attr( $team['team_id'] ) . '" value="' . esc_attr( $team['driver_name'] ) . '" placeholder="Enter driver name..." style="flex: 1; padding: 6px;">';
            $html .= '<button type="button" class="button button-small update-driver-btn" data-team-id="' . esc_attr( $team['team_id'] ) . '">Update</button>';
            $html .= '</div>';
            if ( $team['driver_updated_by'] ) {
                $updated_at = $team['driver_updated_at'] ? date( 'M j, Y g:i A', strtotime( $team['driver_updated_at'] ) ) : '';
                $html .= '<div style="font-size: 11px; color: #856404; margin-top: 5px;">';
                $html .= 'Last updated by ' . esc_html( $team['driver_updated_by'] );
                if ( $updated_at ) {
                    $html .= ' on ' . esc_html( $updated_at );
                }
                $html .= '</div>';
            }
            $html .= '</div>';
            
            // Members list
            $html .= '<div class="members-list">';
            $html .= '<div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px;">';
            $html .= '<p style="font-weight: 600; margin: 0;">Members:</p>';
            $html .= '<button type="button" class="button button-small add-member-to-team-btn" data-team-id="' . esc_attr( $team['team_id'] ) . '" data-team-name="' . esc_attr( $team['team_name'] ) . '">+ Add Member</button>';
            $html .= '</div>';
            
            // Add member mini-form (hidden)
            $html .= '<div class="add-member-form" data-team-id="' . esc_attr( $team['team_id'] ) . '" style="display: none; background: #f0f6ff; padding: 10px; border-radius: 4px; margin-bottom: 10px;">';
            $html .= '<input type="text" class="team-member-search" placeholder="Search member by name or phone..." style="width: 100%; padding: 6px; margin-bottom: 5px;">';
            $html .= '<div class="team-member-search-results" style="border: 1px solid #ddd; display: none; max-height: 150px; overflow-y: auto; background: white; margin-bottom: 5px;"></div>';
            $html .= '<button type="button" class="button button-small cancel-add-member-btn" data-team-id="' . esc_attr( $team['team_id'] ) . '">Cancel</button>';
            $html .= '</div>';
            
            $html .= '<ul style="margin: 0; padding: 0; list-style: none;">';
            foreach ( $team['members'] as $member ) {
                $html .= '<li style="padding: 8px; background: white; border-radius: 3px; margin-bottom: 5px; display: flex; justify-content: space-between; align-items: center;">';
                $html .= '<span>' . esc_html( $member['name'] );
                if ( $member['phone'] ) {
                    $html .= ' <span style="color: #666;">(' . esc_html( $member['phone'] ) . ')</span>';
                }
                $html .= '</span>';
                $html .= '<button type="button" class="button button-small button-link-delete remove-signup-btn" data-signup-id="' . esc_attr( $member['signup_id'] ) . '" data-member-name="' . esc_attr( $member['name'] ) . '">Remove</button>';
                $html .= '</li>';
            }
            $html .= '</ul>';
            $html .= '</div>';
            
            $html .= '<div style="margin-top: 10px; text-align: right;">';
            $html .= '<button type="button" class="button close-team-detail-btn" data-team-id="' . esc_attr( $team['team_id'] ) . '">Close</button>';
            $html .= '</div>';
            
            $html .= '</div></td></tr>';
        }
        
        $html .= '</tbody></table>';
        $html .= '</div>';
    }
    
    wp_send_json_success( array( 
        'html' => $html,
        'campaign_id' => $campaign_id
    ) );
}

/**
 * AJAX handler to add a new signup
 */
function subsales_ajax_add_signup() {
    check_ajax_referer( 'subsales_campaign_nonce', 'nonce' );
    
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_send_json_error( array( 'message' => 'Unauthorized' ) );
    }
    
    $campaign_id = isset( $_POST['campaign_id'] ) ? intval( $_POST['campaign_id'] ) : 0;
    $team_id = isset( $_POST['team_id'] ) ? intval( $_POST['team_id'] ) : 0;
    $user_id = isset( $_POST['user_id'] ) ? intval( $_POST['user_id'] ) : 0;
    
    if ( ! $campaign_id || ! $team_id || ! $user_id ) {
        wp_send_json_error( array( 'message' => 'Missing required fields' ) );
    }
    
    global $wpdb;
    $signups_table = $wpdb->prefix . 'ss_signups';
    
    // Check if user is already signed up for this campaign (on ANY team)
    $existing = $wpdb->get_row( $wpdb->prepare(
        "SELECT s.id, t.name as team_name 
         FROM $signups_table s
         LEFT JOIN {$wpdb->prefix}ss_teams t ON s.team_id = t.id
         WHERE s.user_id = %d AND s.campaign_id = %d AND s.status = 'active'",
        $user_id,
        $campaign_id
    ) );
    
    if ( $existing ) {
        wp_send_json_error( array( 
            'message' => 'This member is already signed up for this campaign date with team: ' . $existing->team_name 
        ) );
    }
    
    // Insert signup
    $result = $wpdb->insert(
        $signups_table,
        array(
            'user_id' => $user_id,
            'team_id' => $team_id,
            'campaign_id' => $campaign_id,
            'status' => 'active',
            'created_at' => current_time( 'mysql' )
        ),
        array( '%d', '%d', '%d', '%s', '%s' )
    );
    
    if ( $result === false ) {
        wp_send_json_error( array( 'message' => 'Failed to add signup' ) );
    }
    
    wp_send_json_success( array( 'message' => 'Signup added successfully' ) );
}

/**
 * AJAX handler to remove a signup
 */
function subsales_ajax_remove_signup() {
    check_ajax_referer( 'subsales_campaign_nonce', 'nonce' );
    
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_send_json_error( array( 'message' => 'Unauthorized' ) );
    }
    
    $signup_id = isset( $_POST['signup_id'] ) ? intval( $_POST['signup_id'] ) : 0;
    
    if ( ! $signup_id ) {
        wp_send_json_error( array( 'message' => 'Missing signup ID' ) );
    }
    
    global $wpdb;
    $signups_table = $wpdb->prefix . 'ss_signups';
    
    // Soft delete (set status to cancelled)
    $result = $wpdb->update(
        $signups_table,
        array( 'status' => 'cancelled' ),
        array( 'id' => $signup_id ),
        array( '%s' ),
        array( '%d' )
    );
    
    if ( $result === false ) {
        wp_send_json_error( array( 'message' => 'Failed to remove signup' ) );
    }
    
    wp_send_json_success( array( 'message' => 'Signup removed successfully' ) );
}

/**
 * AJAX handler to update team driver
 */
function subsales_ajax_update_team_driver() {
    check_ajax_referer( 'subsales_campaign_nonce', 'nonce' );
    
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_send_json_error( array( 'message' => 'Unauthorized' ) );
    }
    
    $campaign_id = isset( $_POST['campaign_id'] ) ? intval( $_POST['campaign_id'] ) : 0;
    $team_id = isset( $_POST['team_id'] ) ? intval( $_POST['team_id'] ) : 0;
    $driver_name = isset( $_POST['driver_name'] ) ? sanitize_text_field( $_POST['driver_name'] ) : '';
    
    if ( ! $campaign_id || ! $team_id ) {
        wp_send_json_error( array( 'message' => 'Missing required fields' ) );
    }
    
    global $wpdb;
    $team_campaigns_table = $wpdb->prefix . 'ss_team_campaigns';
    
    // Get current user info for tracking
    $current_user = wp_get_current_user();
    $updated_by = $current_user->display_name ?: $current_user->user_login;
    
    // Check if record exists
    $existing = $wpdb->get_var( $wpdb->prepare(
        "SELECT id FROM $team_campaigns_table WHERE team_id = %d AND campaign_id = %d",
        $team_id,
        $campaign_id
    ) );
    
    if ( $existing ) {
        // Update existing record
        $result = $wpdb->update(
            $team_campaigns_table,
            array(
                'driver_name' => $driver_name,
                'driver_updated_by' => $updated_by,
                'driver_updated_at' => current_time( 'mysql' )
            ),
            array( 'id' => $existing ),
            array( '%s', '%s', '%s' ),
            array( '%d' )
        );
    } else {
        // Insert new record
        $result = $wpdb->insert(
            $team_campaigns_table,
            array(
                'team_id' => $team_id,
                'campaign_id' => $campaign_id,
                'driver_name' => $driver_name,
                'driver_updated_by' => $updated_by,
                'driver_updated_at' => current_time( 'mysql' )
            ),
            array( '%d', '%d', '%s', '%s', '%s' )
        );
    }
    
    if ( $result === false ) {
        wp_send_json_error( array( 'message' => 'Failed to update driver' ) );
    }
    
    wp_send_json_success( array( 'message' => 'Driver updated successfully' ) );
}

/**
 * AJAX handler to search for members
 */
function subsales_ajax_search_members() {
    check_ajax_referer( 'subsales_campaign_nonce', 'nonce' );
    
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_send_json_error( array( 'message' => 'Unauthorized' ) );
    }
    
    $search = isset( $_POST['search'] ) ? sanitize_text_field( $_POST['search'] ) : '';
    
    subsales_log( 'DEBUG', 'signups', 'Member search called', array( 'search' => $search ) );
    
    if ( strlen( $search ) < 2 ) {
        wp_send_json_success( array( 'members' => array() ) );
    }
    
    global $wpdb;
    $members_table = $wpdb->prefix . 'ss_team_members';
    
    // Search by name or phone
    $search_like = '%' . $wpdb->esc_like( $search ) . '%';
    $members = $wpdb->get_results( $wpdb->prepare(
        "SELECT id, name, phone, email 
         FROM $members_table 
         WHERE (name LIKE %s OR phone LIKE %s)
         ORDER BY name
         LIMIT 20",
        $search_like,
        $search_like
    ), ARRAY_A );
    
    subsales_log( 'DEBUG', 'signups', 'Member search results', array( 'count' => count( $members ), 'search' => $search ) );
    
    wp_send_json_success( array( 'members' => $members ) );
}

/**
 * AJAX handler to quickly create a new user
 */
function subsales_ajax_create_user_quick() {
    check_ajax_referer( 'subsales_campaign_nonce', 'nonce' );
    
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_send_json_error( array( 'message' => 'Unauthorized' ) );
    }
    
    $name = isset( $_POST['name'] ) ? sanitize_text_field( $_POST['name'] ) : '';
    $phone = isset( $_POST['phone'] ) ? sanitize_text_field( $_POST['phone'] ) : '';
    $email = isset( $_POST['email'] ) ? sanitize_email( $_POST['email'] ) : '';
    
    if ( empty( $name ) ) {
        wp_send_json_error( array( 'message' => 'Name is required' ) );
    }
    
    if ( empty( $phone ) ) {
        wp_send_json_error( array( 'message' => 'Phone is required' ) );
    }
    
    // Clean phone - remove everything except digits
    $phone = preg_replace( '/[^0-9]/', '', $phone );
    
    if ( strlen( $phone ) != 10 ) {
        wp_send_json_error( array( 'message' => 'Phone must be 10 digits' ) );
    }
    
    global $wpdb;
    $members_table = $wpdb->prefix . 'ss_team_members';
    
    // Check if phone already exists
    $existing = $wpdb->get_var( $wpdb->prepare(
        "SELECT id FROM $members_table WHERE phone = %s AND deleted = 0",
        $phone
    ) );
    
    if ( $existing ) {
        wp_send_json_error( array( 'message' => 'A member with this phone number already exists' ) );
    }
    
    // Insert new member
    $result = $wpdb->insert(
        $members_table,
        array(
            'name' => $name,
            'phone' => $phone,
            'email' => $email,
            'created_at' => current_time( 'mysql' )
        ),
        array( '%s', '%s', '%s', '%s' )
    );
    
    if ( $result === false ) {
        wp_send_json_error( array( 'message' => 'Failed to create member' ) );
    }
    
    $new_user_id = $wpdb->insert_id;
    
    wp_send_json_success( array(
        'message' => 'Member created successfully',
        'user' => array(
            'id' => $new_user_id,
            'name' => $name,
            'phone' => $phone,
            'email' => $email
        )
    ) );
}

/**
 * AJAX handler to get campaign counts (team/member)
 */
function subsales_ajax_get_campaign_counts() {
    check_ajax_referer( 'subsales_campaign_nonce', 'nonce' );
    
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_send_json_error( array( 'message' => 'Unauthorized' ) );
    }
    
    $campaign_id = isset( $_POST['campaign_id'] ) ? intval( $_POST['campaign_id'] ) : 0;
    
    if ( ! $campaign_id ) {
        wp_send_json_error( array( 'message' => 'Missing campaign ID' ) );
    }
    
    $campaign = Subsales_Database::get_campaign( $campaign_id );
    
    if ( ! $campaign ) {
        wp_send_json_error( array( 'message' => 'Campaign not found' ) );
    }
    
    // Get signups
    $signups = Subsales_Database::get_signups( array(
        'campaign_id' => $campaign_id,
        'status' => 'active'
    ) );
    
    $member_count = count( $signups );
    $teams = array();
    foreach ( $signups as $signup ) {
        $teams[ $signup['team_id'] ] = true;
    }
    $team_count = count( $teams );
    
    wp_send_json_success( array(
        'team_count' => $team_count,
        'member_count' => $member_count,
        'campaign_date' => $campaign['campaign_date']
    ) );
}

// ============================================================
// SIGNUP / CAMPAIGN REST API HANDLERS
// NOTE: These have been moved to includes/class-signups.php
// The functions below are kept for backwards compatibility but
// the actual logic is now in Subsales_Signups class.
// ============================================================


/**
 * Search teams by name
 * GET /wp-json/order-manager/v1/teams?search=query
 */
function subsales_rest_search_teams( $request ) {
    global $wpdb;
    $table = $wpdb->prefix . 'ss_teams';
    
    $search = $request->get_param( 'search' );
    
    if ( empty( $search ) ) {
        // Return all active teams if no search query
        $teams = $wpdb->get_results( $wpdb->prepare(
            "SELECT id, name, status FROM {$table} WHERE status = %s ORDER BY name ASC LIMIT 50",
            'active'
        ), ARRAY_A );
    } else {
        // Search teams by name
        $teams = $wpdb->get_results( $wpdb->prepare(
            "SELECT id, name, status FROM {$table} WHERE status = %s AND name LIKE %s ORDER BY name ASC LIMIT 50",
            'active',
            '%' . $wpdb->esc_like( $search ) . '%'
        ), ARRAY_A );
    }
    
    if ( ! $teams ) {
        return rest_ensure_response( array() );
    }
    
    return rest_ensure_response( $teams );
}

/**
 * Verify user ID and phone number match
 * POST /wp-json/order-manager/v1/signup/verify-user
 * Body: {"user_id": 123, "phone": "8604187663"}
 */
/**
 * POST /teams - make the team exist the moment a kid names it.
 *
 * Teams used to be created only when a signup completed, so the first kid to
 * name one had to finish picking dates before anybody else could find it. Their
 * teammates, signing up alongside them, would see nothing and type the name
 * themselves - and end up on a second team with the same name.
 *
 * Anyone can reach this endpoint, same as the signup it belongs to, so it is
 * gated on the caller proving they are on the roster with the id and phone
 * step 1 already checked. Without that this is a public write.
 *
 * @param WP_REST_Request $request
 * @return WP_REST_Response|WP_Error
 * @since 3.37.0
 */
function subsales_rest_create_team( $request ) {
    // A new team is a new group to route; once sign-ups close, kids can only
    // move between teams that already exist.
    if ( ! Subsales_Season_Setup::signups_open() ) {
        return new WP_Error( 'signups_closed', Subsales_Season_Setup::signups_closed_message(), array( 'status' => 403 ) );
    }
    global $wpdb;

    $team_name = trim( (string) $request->get_param( 'team_name' ) );
    $user_id   = intval( $request->get_param( 'user_id' ) );
    $phone     = preg_replace( '/\D/', '', (string) $request->get_param( 'phone' ) );

    if ( strlen( $team_name ) < 2 ) {
        return new WP_Error( 'bad_name', 'A team name is required.', array( 'status' => 400 ) );
    }

    $member = $wpdb->get_row( $wpdb->prepare(
        "SELECT id FROM {$wpdb->prefix}ss_team_members WHERE id = %d AND phone = %s AND status = 'active'",
        $user_id,
        $phone
    ), ARRAY_A );

    if ( ! $member ) {
        return new WP_Error( 'not_a_seller', 'We could not match you to the seller list.', array( 'status' => 403 ) );
    }

    $team = Subsales_Database::get_or_create_team( $team_name );
    if ( ! $team || empty( $team['id'] ) ) {
        return new WP_Error( 'team_failed', 'Could not set up that team. Please try again.', array( 'status' => 500 ) );
    }

    return rest_ensure_response( array(
        'id'   => intval( $team['id'] ),
        'name' => $team['name'],
    ) );
}

function subsales_rest_verify_user( $request ) {
    global $wpdb;
    $table = $wpdb->prefix . 'ss_team_members';
    
    $user_id = $request->get_param( 'user_id' );
    $phone = $request->get_param( 'phone' );
    
    // Validate inputs
    if ( empty( $user_id ) || empty( $phone ) ) {
        return new WP_Error( 'missing_params', 'User ID and phone are required', array( 'status' => 400 ) );
    }
    
    // Strip non-digits from phone
    $phone = preg_replace( '/\D/', '', $phone );
    
    if ( strlen( $phone ) !== 10 ) {
        return new WP_Error( 'invalid_phone', 'Phone must be 10 digits', array( 'status' => 400 ) );
    }
    
    // Check if user ID and phone match in database
    $user = $wpdb->get_row( $wpdb->prepare(
        "SELECT id, name, phone FROM {$table} WHERE id = %d AND phone = %s",
        $user_id,
        $phone
    ), ARRAY_A );
    
    if ( ! $user ) {
        return rest_ensure_response( array(
            'valid' => false,
            'message' => 'Phone number does not match our records for this user'
        ) );
    }
    
    return rest_ensure_response( array(
        'valid' => true,
        'user' => array(
            'id' => $user['id'],
            'name' => $user['name']
            // Do NOT return phone for security
        )
    ) );
}

/**
 * Search users by name
 * GET /wp-json/order-manager/v1/users/search?name=query
 */
function subsales_rest_search_users( $request ) {
    // Accept both 'q' and 'name' parameters for backwards compatibility
    $search = $request->get_param( 'q' );
    if ( empty( $search ) ) {
        $search = $request->get_param( 'name' );
    }

    if ( empty( $search ) || strlen( $search ) < 2 ) {
        return rest_ensure_response( array() );
    }

    // Canonical name search (id + name only — no phone, PII protection for kids)
    return rest_ensure_response( Subsales_Database::search_members_by_name( $search, 20 ) );
}

/**
 * Get all active campaigns
 * GET /wp-json/order-manager/v1/campaigns
 */
function subsales_rest_get_campaigns( $request ) {
    global $wpdb;
    $table = $wpdb->prefix . 'ss_campaigns';
    
    // Check if table exists
    $table_exists = $wpdb->get_var( $wpdb->prepare( "SHOW TABLES LIKE %s", $table ) );
    if ( ! $table_exists ) {
        // Return empty array if table doesn't exist yet
        return rest_ensure_response( array() );
    }
    
    // Scope to the current season. Without this the seller app would list last
    // season's sale days alongside this season's for as long as they stayed
    // 'active' - the kids' own screen, so the most visible place to get it wrong.
    $season_id = Subsales_Database::current_season_id();

    if ( $season_id ) {
        $campaigns = $wpdb->get_results( $wpdb->prepare(
            "SELECT id, campaign_date as date, campaign_name as name, status
             FROM {$table} WHERE status = %s AND season_id = %d ORDER BY campaign_date ASC",
            'active',
            $season_id
        ), ARRAY_A );
    } else {
        $campaigns = $wpdb->get_results( $wpdb->prepare(
            "SELECT id, campaign_date as date, campaign_name as name, status FROM {$table} WHERE status = %s ORDER BY campaign_date ASC",
            'active'
        ), ARRAY_A );
    }
    
    // Check for database errors
    if ( $wpdb->last_error ) {
        return new WP_Error( 'database_error', 'Failed to load campaigns: ' . $wpdb->last_error, array( 'status' => 500 ) );
    }
    
    if ( ! $campaigns ) {
        return rest_ensure_response( array() );
    }
    
    return rest_ensure_response( $campaigns );
}

/**
 * Check if name exists in system
 * GET /wp-json/order-manager/v1/signup/check-name?name=John+Doe
 */
function subsales_rest_check_name( $request ) {
    global $wpdb;
    $table = $wpdb->prefix . 'ss_team_members';
    
    $name = sanitize_text_field( $request->get_param( 'name' ) );
    
    if ( empty( $name ) ) {
        return new WP_Error( 'missing_name', 'Name is required', array( 'status' => 400 ) );
    }
    
    $existing = $wpdb->get_row( $wpdb->prepare(
        "SELECT id, name, phone, email FROM {$table} WHERE name = %s LIMIT 1",
        $name
    ), ARRAY_A );
    
    if ( $existing ) {
        return rest_ensure_response( array(
            'exists' => true,
            'user' => $existing
        ) );
    }
    
    return rest_ensure_response( array( 'exists' => false ) );
}





