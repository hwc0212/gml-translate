<?php
/** Only the detector is real. Keep the rest of plugins_loaded independent of WordPress. */
require_once __DIR__ . '/../bootstrap-mock.php';

if ( ! defined( 'DAY_IN_SECONDS' ) ) define( 'DAY_IN_SECONDS', 86400 );
function wp_doing_ajax() { return ! empty( $GLOBALS['detector_ajax'] ); }
function current_user_can( $cap ) { return 'activate_plugins' === $cap && ! empty( $GLOBALS['detector_admin'] ); }
function esc_html__( $text, $domain ) { return htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' ); }
class Detector_Test_Component {
    public static function register_hooks() {}
}
foreach ( [
    'GML_Installer', 'GML_LiteSpeed_Cache_Adapter', 'GML_Resource_Cache_Worker',
    'GML_Resource_Manifest_Manager', 'GML_Page_Cache', 'GML_Page_Demand_Tracker',
    'GML_Content_Crawler', 'GML_Nav_Menu_Switcher', 'GML_Output_Buffer',
    'GML_Gettext_Filter', 'GML_SEO_Router', 'GML_Translation_Provider',
    'GML_Publication_Gate', 'GML_SEO_Hreflang', 'GML_Language_Switcher',
] as $component ) {
    class_alias( Detector_Test_Component::class, $component );
}
class GML_Sitemap {
    public static $calls = 0;
    public function __construct() { self::$calls++; }
}
require_once __DIR__ . '/../../gml-translate.php';
update_option( 'gml_multilingual_enabled', true );
update_option( 'gml_ai_translation_enabled', false );
update_option( 'gml_auto_detect_language', true );

$attempts = 0;
$fail = static function ( $name ) use ( &$attempts ) {
    if ( 'GML_Language_Detector' === $name ) {
        $attempts++;
        throw new Error( 'Simulated detector replacement during autoload' );
    }
};
spl_autoload_register( $fail, true, true );
$plugin = gml_translate();
$GLOBALS['detector_ajax'] = true;
$plugin->init_components();
gml_test_assert( 0 === $attempts && 1 === GML_Sitemap::$calls, 'normal AJAX skips frontend detector only' );
$GLOBALS['detector_ajax'] = false;
update_option( 'gml_auto_detect_language', false );
$plugin->init_components();
gml_test_assert( 0 === $attempts && 2 === GML_Sitemap::$calls, 'disabled detection does not load detector' );
update_option( 'gml_auto_detect_language', true );
$plugin->init_components();
gml_test_assert( 1 === $attempts && 3 === GML_Sitemap::$calls, 'failure leaves subsequent components running' );
ob_start();
$plugin->admin_notice_language_detector();
gml_test_assert( '' === ob_get_clean() && 1 === $attempts, 'no file diagnostics for unprivileged users' );
$GLOBALS['detector_admin'] = true;
ob_start();
$plugin->admin_notice_language_detector();
gml_test_assert( false !== strpos( ob_get_clean(), 'class-language-detector.php' ), 'administrator sees repair notice' );
spl_autoload_unregister( $fail );
$plugin->init_components();
gml_test_assert( 2 === count( GML_Translate_Test_State::$actions['template_redirect'] ?? [] ), 'intact detector registers both hooks' );
ob_start();
$plugin->admin_notice_language_detector();
gml_test_assert( '' === ob_get_clean(), 'warning clears without changing settings' );
echo "OK test-language-detector-bootstrap\n";
