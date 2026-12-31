<?php
/**
 * Plugin Name: GML Translate
 * Plugin URI: https://huwencai.com/gml-translate
 * Description: AI multilingual translation for WordPress with stable language URLs, editable translations, glossary, queue controls, hreflang, and sitemap integration.
 * Version: 2.11.2-rc.23-local.29
 * Author: huwencai.com
 * Author URI: https://huwencai.com
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: gml-translate
 * Domain Path: /languages
 * Requires at least: 6.0
 * Requires PHP: 7.4
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

// WordPress activation can include this file after the embedded host is loaded.
if ( defined( 'GML_TRANSLATION_HOST' ) && GML_TRANSLATION_HOST !== 'standalone' ) {
    register_activation_hook( __FILE__, static function() {
        wp_die(
            esc_html__( 'GML SEO is already providing multilingual translation. Use its Translation page, or deactivate GML SEO before activating GML Translate. Existing translation data has not been deleted.', 'gml-translate' ),
            esc_html__( 'Translation activation blocked', 'gml-translate' ),
            [ 'back_link' => true, 'response' => 409 ]
        );
    } );
    return;
}

// Define plugin constants
define('GML_VERSION', '2.11.2-rc.23-local.29');
define('GML_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('GML_PLUGIN_URL', plugin_dir_url(__FILE__));
define('GML_PLUGIN_FILE', __FILE__);
if ( ! defined( 'GML_TRANSLATION_HOST' ) ) {
    define( 'GML_TRANSLATION_HOST', 'standalone' );
}

/**
 * Main GML plugin class
 */
class GML_Translate {
    
    /**
     * Single instance
     */
    private static $instance = null;
    
    /**
     * Get instance
     */
    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    /**
     * Constructor
     */
    private function __construct() {
        $this->load_dependencies();
        $this->init_hooks();
    }
    
    /**
     * Load dependencies
     */
    private function load_dependencies() {
        // Autoloader
        require_once GML_PLUGIN_DIR . 'includes/class-autoloader.php';
        GML_Autoloader::register();
    }
    
    /**
     * Initialize hooks
     */
    private function init_hooks() {
        // Activation/Deactivation
        register_activation_hook(__FILE__, [$this, 'activate']);
        register_deactivation_hook(__FILE__, [$this, 'deactivate']);
        
        // Load text domain
        add_action('plugins_loaded', [$this, 'load_textdomain']);
        
        // Initialize components
        add_action('plugins_loaded', [$this, 'init_components'], 20);
        add_action('admin_init', [$this, 'maybe_flush_rewrite_rules']);
    }
    
    /**
     * Plugin activation
     */
    public function activate() {
        // Create database tables
        require_once GML_PLUGIN_DIR . 'includes/vendor/gml-translation-core/src/class-installer.php';
        $result = GML_Installer::activate();
        if ( is_wp_error( $result ) ) {
            wp_die( esc_html( $result->get_error_message() ), '', [ 'back_link' => true ] );
        }
        
        // Activation can run after init, so register before persisting routes.
        GML_Translation_Rewrite::register();
        flush_rewrite_rules();
    }
    
    /**
     * Plugin deactivation
     */
    public function deactivate() {
        GML_Installer::deactivate();
        
        // Flush rewrite rules
        flush_rewrite_rules();
    }
    
    /**
     * Load text domain
     */
    public function load_textdomain() {
        load_plugin_textdomain(
            'gml-translate',
            false,
            dirname(plugin_basename(__FILE__)) . '/languages'
        );
    }
    
    /**
     * Initialize components
     */
    public function init_components() {
        // Reading protection or changing its scope must not start unrelated maintenance.
        if ( is_admin() && ! wp_doing_ajax() && ( $GLOBALS['pagenow'] ?? '' ) === 'admin.php'
            && ( $_GET['page'] ?? '' ) === 'gml-translate' && ( $_GET['tab'] ?? '' ) === 'manual'
            && ! array_diff( array_keys( $_GET ), [ 'page', 'tab', 'manual_mode', 'manual_remaining', 'manual_batch' ] )
            && ( ( ( $_SERVER['REQUEST_METHOD'] ?? '' ) === 'GET' && ! $_POST )
                || ( ( $_SERVER['REQUEST_METHOD'] ?? '' ) === 'POST'
                    && in_array( $_POST['manual_action'] ?? '', [ 'resource_preview', 'resource_prepare', 'finish', 'hold_preview', 'hold_confirm' ], true ) ) ) ) {
            remove_action( 'admin_init', [ $this, 'maybe_flush_rewrite_rules' ] );
            new GML_Admin_Settings();
            return;
        }
        // The signed cache transport only delivers one pending purge request.
        // It must not initialize AI, discovery, recovery or installer workflows.
        if ( wp_doing_ajax() && ( $_POST['action'] ?? '' ) === 'gml_cache_dispatch' ) {
            GML_LiteSpeed_Cache_Adapter::register_hooks();
            return;
        }
        // Explicit inventory maintenance must not repair/start unrelated GML
        // schedules during either the AJAX bootstrap or its signed source render.
        $inventory_ajax = wp_doing_ajax()
            && ( $_POST['action'] ?? '' ) === 'gml_page_workflow'
            && ( $_POST['operation'] ?? '' ) === 'inventory';
        $inventory_render = ( $_GET['gml_crawl'] ?? '' ) === '1'
            && ( $_SERVER['HTTP_X_GML_INVENTORY_ONLY'] ?? '' ) === '1'
            && GML_Content_Crawler::is_internal_request();
        if ( $inventory_ajax || $inventory_render ) {
            if ( $inventory_ajax ) new GML_Page_Workflow_Admin();
            return; // The handler still enforces the normal capability and nonce.
        }
        // Only a permitted admin request may perform bounded database setup.
        GML_Installer::register_hooks();
        GML_LiteSpeed_Cache_Adapter::register_hooks();
        GML_Resource_Cache_Worker::register_hooks();
        add_action('gml_page_demand_cleanup',['GML_Page_Demand','cleanup']);
        // Resource discovery is provider-free. Publication remains separately
        // derived from machine readiness plus exact-snapshot Human Review.
        if ( class_exists( 'GML_Resource_Manifest_Manager' ) ) {
            GML_Resource_Manifest_Manager::register_hooks();
        }

        // Cron context: only background workers are needed. The crawler remains
        // registered while multilingual output is enabled so incremental source
        // changes can be discovered even when a full crawl is not running.
        // Skip all frontend components (Output Buffer, SEO Router, SEO Hreflang,
        // Language Switcher) to avoid unnecessary work and reduce the surface area
        // that triggers third-party plugin hooks (e.g. Elementor Pro Notes module).
        if ( defined( 'DOING_CRON' ) && DOING_CRON ) {
            // Register only the read-only indexability filter used by cache
            // verification; never run frontend route enforcement in Cron.
            add_filter( 'gml_translation_resources_indexable', [ new GML_Publication_Gate( null, false ), 'filter_indexability_bulk' ], 10, 3 );
            if ( GML_Translation_State::work_enabled() || (GML_Translation_State::ai_available() && GML_Manual_Translation::pending_id()) ) {
                new GML_Queue_Processor();
            }
            if ( GML_Translation_State::multilingual_enabled() ) {
                new GML_Content_Crawler();
            }
            return;
        }

        // Always initialize admin (if in admin)
        if (is_admin()) {
            new GML_External_Cache_Admin();
            new GML_Admin_Settings();
            new GML_Translation_Editor();
            new GML_Page_Workflow_Admin();
        }

        // Keep generation-based invalidation active while multilingual output
        // is disabled so stale Redis/transient HTML cannot return on re-enable.
        new GML_Page_Cache();
        new GML_Page_Demand_Tracker();

        // Multilingual routing and existing translations do not depend on AI.
        if ( ! GML_Translation_State::multilingual_enabled() ) {
            if (is_admin()) {
                add_filter( 'gml_translation_resources_indexable', [ new GML_Publication_Gate( null, false ), 'filter_indexability_bulk' ], 10, 3 );
                add_action('admin_notices', [$this, 'admin_notice_configure']);
            }
            return;
        }

        // This is a lightweight save/cron listener. Saving source content only
        // records a dirty object; discovery happens asynchronously and never
        // starts AI work or resumes a paused translation queue.
        new GML_Content_Crawler();

        // Nav menu switcher — needed in admin (meta box) and frontend (rendering)
        new GML_Nav_Menu_Switcher();
        
        // Initialize output buffer (hybrid interceptor)
        new GML_Output_Buffer();
        
        // Initialize gettext filter (runtime i18n string translation)
        // Must be initialized BEFORE template loading so header/footer/sidebar
        // strings are translated at PHP output time, not just in the output buffer.
        new GML_Gettext_Filter();
        
        // Initialize SEO router
        new GML_SEO_Router();

        // Translation Core supplies language relationships; the standalone
        // adapter owns the minimum multilingual SEO markup.
        $translation_provider = new GML_Translation_Provider();
        new GML_Publication_Gate( $translation_provider );
        new GML_SEO_Hreflang( $translation_provider );
        
        // Initialize language switcher
        new GML_Language_Switcher();

        // Browser preference hooks only apply to frontend template redirects.
        // A missing optional detector must not abort AJAX, the sitemap or workers.
        if ( ! wp_doing_ajax() ) {
            if ( is_admin() ) {
                add_action( 'admin_notices', [ $this, 'admin_notice_language_detector' ] );
            } elseif ( get_option( 'gml_auto_detect_language', false ) && $this->language_detector_available() ) {
                new GML_Language_Detector();
            }
        }

        // Initialize multilingual sitemap
        new GML_Sitemap( $translation_provider );

        // AI workers are optional. Existing translations remain available when
        // credentials are removed, quota is exhausted, or AI is switched off.
        if ( GML_Translation_State::work_enabled() && ! GML_LiteSpeed_Cache_Adapter::is_public_probe() ) {
            new GML_Queue_Processor();
        }
    }
    
    private function language_detector_available() {
        $file = GML_PLUGIN_DIR . 'includes/class-language-detector.php';
        if ( ! is_file( $file ) || ! is_readable( $file ) ) {
            return false;
        }

        try {
            return class_exists( 'GML_Language_Detector' );
        } catch ( Error $error ) {
            // The file can be replaced between the filesystem check and autoload.
            return false;
        }
    }

    public function admin_notice_language_detector() {
        if ( ! current_user_can( 'activate_plugins' ) || $this->language_detector_available() ) {
            return;
        }

        echo '<div class="notice notice-error"><p>' . esc_html__(
            'GML Translate could not load includes/class-language-detector.php. Automatic browser language detection is unavailable. Check file permissions or reinstall the complete plugin package.',
            'gml-translate'
        ) . '</p></div>';
    }

    /**
     * Check if plugin is configured
     */
    private function is_configured() {
        return GML_Translation_State::ai_available();
    }

    public function maybe_flush_rewrite_rules() {
        if ( wp_doing_ajax() && ( $_POST['action'] ?? '' ) === 'gml_page_workflow'
            && ( $_POST['operation'] ?? '' ) === 'inventory' ) return;
        GML_Translation_Rewrite::maybe_repair();
    }
    
    /**
     * Admin notice for configuration
     */
    public function admin_notice_configure() {
        ?>
        <div class="notice notice-warning">
            <p>
                <strong><?php _e('GML Translate:', 'gml-translate'); ?></strong>
                <?php _e('Enable the multilingual site after choosing your languages. An AI API key is only required to generate new translations.', 'gml-translate'); ?>
                <a href="<?php echo admin_url('admin.php?page=gml-translate'); ?>">
                    <?php _e('Configure Now', 'gml-translate'); ?>
                </a>
            </p>
        </div>
        <?php
    }
}

/**
 * Initialize plugin
 */
function gml_translate() {
    return GML_Translate::get_instance();
}

// Start the plugin
gml_translate();
