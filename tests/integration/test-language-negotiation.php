<?php
/** Browser negotiation must leave non-navigation requests and service URLs alone. */
require __DIR__ . '/../bootstrap-mock.php';
if ( ! defined( 'DAY_IN_SECONDS' ) ) define( 'DAY_IN_SECONDS', 86400 );
function rest_url() { return home_url( empty( $GLOBALS['plain_rest'] ) ? '/wp-json/' : '/?rest_route=/' ); }
function wp_doing_ajax() { return false; }
function is_ssl() { return true; }
function is_front_page() { return true; }
function wp_redirect( $url, $status = 302 ) { throw new RuntimeException( $url, $status ); }
require __DIR__ . '/../../includes/vendor/gml-translation-core/src/class-url-helper.php';
require __DIR__ . '/../../includes/vendor/gml-translation-core/src/class-language-utils.php';
require __DIR__ . '/../../includes/class-language-detector.php';
require __DIR__ . '/../../includes/class-seo-router.php';

GML_Translate_Test_State::reset();
update_option( 'gml_source_lang', 'en' );
update_option( 'gml_languages', [ [ 'code'=>'fr' ], [ 'code'=>'de' ], [ 'code'=>'es', 'enabled'=>false ] ] );
update_option( 'gml_auto_detect_language', true );
$detector = new GML_Language_Detector();
$errors = [];
$check = static function( $ok, $description ) use ( &$errors ) {
    if ( ! $ok ) $errors[] = $description;
};
foreach ( [
    'en-US,en;q=0.9,fr;q=0.6' => 'en',
    'fr;q=0' => null,
    'fr;q=1.5,de;q=0.4' => 'de',
    'de;q=0.9,fr;q=0.7,de;q=0.2' => 'de',
    'es,fr-CA;q=0.8' => 'fr',
    'fra,de;q=0.5' => 'de',
    'fr-CA,fr;q=0,de;q=0.4' => 'de',
    'de;q=0.2,fr;q=0.4' => 'fr',
] as $header => $expected ) {
    $_SERVER['HTTP_ACCEPT_LANGUAGE'] = $header;
    $check( $expected === $detector->detect_browser_language(), 'language priority ' . $header );
}
$_SERVER['HTTP_ACCEPT_LANGUAGE'] = 'fr';
$_SERVER['HTTP_USER_AGENT'] = 'FixtureBrowser';
foreach ( [ '', '/shop' ] as $base ) {
    GML_Translate_Test_State::$home_url = 'https://example.com' . $base;
    foreach ( [ [ 'GET','/',true ], [ 'GET','',$base !== '' ], [ 'GET','//',false ], [ 'GET','///',false ],
        [ 'POST','/',false ], [ 'GET','/?s=fixtures',false ],
        [ 'GET','/?p=41',false ], [ 'GET','/?wc-ajax=get_refreshed_fragments',false ],
        [ 'GET','/?utm_source=fixture',false ], [ 'GET','/article/',false ] ] as $case ) {
        list( $method, $path, $redirect ) = $case;
        $_SERVER['REQUEST_METHOD'] = $method;
        $_SERVER['REQUEST_URI'] = $base . $path;
        $location = '';
        try { $detector->maybe_redirect(); }
        catch ( RuntimeException $e ) { if ( $e->getCode() !== 302 ) throw $e; $location = $e->getMessage(); }
        $check( $location === ( $redirect ? home_url( '/fr/' ) : '' ), $method . ' ' . $base . $path );
    }
}
$_SERVER['REQUEST_URI'] = '/shop/fr/catalog/';
$router = new GML_SEO_Router();
foreach ( [ '/other/', '/shop/wp-login.php?redirect_to=home', '/shop/wp-cron.php', '/shop/wp-json?context=view',
    '/shop/details/?wc-ajax=checkout', '/shop/?rest_route=%2Fwp%2Fv2', '/shop/?action=logout',
    '/shop//wp-json/v1', 'https://example.com/shop//de/contact/', '/shop/%2fwp-json/v1', '/shop/path%5Cfile/',
    '/shop/?action%5B%5D=submit', '/shop/?rest+route=/wp', '/shop/?rest.route=/wp', '/shop/?feed%00x=rss',
    '/shop/feeds/feed/', '/shop/media/spec.avif?size=2', '/shop/file.pdf#page=3',
    '/shop/sitemap_index.xml', '/shop/robots.txt', '/shop/app.js.map', '/shop/status.json', '/shop/wp-sitemap.xml?test=1',
    '/shop/de?item=1', '/shop/de#guide', '/shop/%64e/manual/', '/shop/fr/', '/shop/en/',
    'https://elsewhere.test/other/', 'https://example.com/outside/' ] as $path ) {
    $check( $router->preserve_lang_in_redirect( $path ) === $path, 'preserve ' . $path );
}
foreach ( [ '/shop/article/?a=2#news', 'https://example.com/shop/checkout/?step=2',
    '/shop/article/?action_type=info&ref=https://example.com/page%2F1#part//2' ] as $path ) {
    $check( $router->preserve_lang_in_redirect( $path ) === str_replace( '/shop/', '/shop/fr/', $path ), 'local ' . $path );
}
$GLOBALS['plain_rest'] = true;
$check( $router->preserve_lang_in_redirect( '/shop/article/' ) === '/shop/fr/article/', 'plain REST route must not exclude all subdirectory links' );
gml_test_assert( ! $errors, 'language negotiation and redirect failures: ' . implode( ', ', $errors ) );
echo "OK language negotiation and redirect boundaries\n";
