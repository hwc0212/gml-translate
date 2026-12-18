<?php
/** Built-in exact-URL LiteSpeed integration, with separate public verification. */
if ( ! defined( 'ABSPATH' ) ) exit;
final class GML_LiteSpeed_Cache_Adapter {
    private static $request_notice = null;
    const PUBLIC_AGENT = 'Mozilla/5.0 (compatible; GMLPublicCacheCheck/1.0)';
    public static function is_public_probe() {
        // Identification only, never authentication or a cache/SEO bypass.
        return strpos( $_SERVER['HTTP_USER_AGENT'] ?? '', 'GMLPublicCacheCheck/1.0' ) !== false;
    }
    public static function available() {
        return defined( 'LSCWP_V' ) && defined( 'LITESPEED_ON' ) && LITESPEED_ON
            && defined( 'LITESPEED_SERVER_TYPE' ) && in_array( LITESPEED_SERVER_TYPE, [ 'LITESPEED_SERVER_OLS', 'LITESPEED_SERVER_ENT' ], true )
            && ( ( $_SERVER['SERVER_SOFTWARE'] ?? '' ) === 'LiteSpeed' || strpos( $_SERVER['LSWS_EDITION'] ?? '', 'Openlitespeed' ) === 0 )
            && false !== has_action( 'litespeed_purge_url' )
            && false !== has_action( 'litespeed_tag_add' ) && false !== has_action( 'litespeed_purge' );
    }
    public static function register_hooks() {
        if ( self::is_public_probe() ) add_filter( 'gml_translation_frontend_enqueue', '__return_false' );
        add_filter( 'gml_resource_cluster_cache_adapters', [ __CLASS__, 'adapters' ] );
        add_action( 'wp_ajax_nopriv_gml_cache_dispatch', [ __CLASS__, 'dispatch' ] );
        add_action( 'wp_ajax_gml_cache_dispatch', [ __CLASS__, 'dispatch' ] );
        add_action( 'wp', [ __CLASS__, 'prevent_probe_storage' ], 0 );
        add_action( 'wp', [ __CLASS__, 'tag_public_response' ], 20 );
        if ( self::available() ) {
            GML_Cache_Proof::register_hooks();
            add_filter( 'gml_resource_cluster_extra_urls', [ __CLASS__, 'index_urls' ], 10, 2 );
        }
    }
    /** Decide before LiteSpeed finalizes headers. Existing HITs remain ordinary reads. */
    public static function prevent_probe_storage() {
        if ( self::is_public_probe() && self::available() ) {
            do_action( 'litespeed_control_set_nocache', 'GML read-only cache verification' );
        }
    }
    public static function index_urls( $urls, $resource ) {
        if ( ! GML_Sitemap::owns_sitemaps() || ! $resource ) return $urls;
        $type = $resource->get_type() === 'term' ? 'tax-' . $resource->get_taxonomy()
            : ( $resource->get_object_id() ? get_post_type( $resource->get_object_id() ) : ( $resource->get_type() === 'archive' ? $resource->get_variant() : 'post' ) );
        $urls[] = home_url( '/gml-sitemap.xml' );
        if ( $type ) $urls[] = home_url( '/gml-sitemap-' . sanitize_key( $type ) . '.xml' );
        return array_values( array_unique( $urls ) );
    }
    private static function owned_index_url( $url ) {
        $path = GML_URL_Helper::strip_home_path( wp_parse_url( $url, PHP_URL_PATH ) );
        return preg_match( '~^/gml-sitemap(?:-[a-z0-9_-]+)?\.xml$~D', $path ) && GML_Sitemap::owns_sitemaps();
    }
    private static function resource_tags( $key, $resource ) {
        $tags = [ 'gml_r_' . substr( hash( 'sha256', $key ), 0, 24 ) ];
        // Home-role aliases share the same source URL tag; slug changes still
        // retain the stable resource-key tag. No visitor URL registry or writes.
        if ( $resource ) $tags[] = 'gml_u_' . substr( $resource->get_source_url_hash(), 0, 24 );
        return $tags;
    }
    public static function tag_public_response() {
        if ( ! self::available() || is_admin() || wp_doing_ajax() || wp_doing_cron() || is_user_logged_in() ) return;
        if ( preg_match( '~\.xml(?:[?]|$)~i', $_SERVER['REQUEST_URI'] ?? '' ) ) return;
        $resource = GML_Resource_Identity::current_public();
        if ( ! $resource || ! $resource->is_eligible() ) return;
        if ( function_exists( 'post_password_required' ) && post_password_required() ) return;
        do_action( 'litespeed_tag_add', self::resource_tags( $resource->get_key(), $resource ) );
    }
    private static function signature( array $request ) {
        return hash_hmac( 'sha256', wp_json_encode( $request ), wp_salt( 'auth' ) );
    }
    /** Server-authenticated transport only; never an acknowledgement or a queue. */
    public static function dispatch() {
        global $wpdb;
        $request = [
            'resource_id' => absint( $_POST['resource_id'] ?? 0 ),
            'token' => ( is_string( $_POST['token'] ?? null ) ? wp_unslash( $_POST['token'] ) : '' ),
            'url' => ( is_string( $_POST['url'] ?? null ) ? wp_unslash( $_POST['url'] ) : '' ),
            'time' => absint( $_POST['time'] ?? 0 ),
        ];
        $signature = (string) ( $_SERVER['HTTP_X_GML_CACHE_SIGNATURE'] ?? '' );
        if ( abs( time() - $request['time'] ) > 60 || ! hash_equals( self::signature( $request ), $signature ) ) wp_send_json_error( [ 'error' => 'authentication' ], 403 );
        if ( ! self::available() || (string) $wpdb->get_var( 'SELECT @@in_transaction' ) !== '0' ) wp_send_json_error( [ 'error' => 'cache_unavailable' ], 503 );
        $name = GML_Page_Cache::CLUSTER_PREFIX . $request['resource_id'];
        if ( ! wp_is_uuid( $request['token'] ) || ! GML_Page_Cache::token_matches( $name, $request['token'] ) ) wp_send_json_error( [ 'error' => 'token_changed' ], 409 );
        // Validate against durable metadata without granting user capabilities.
        $table = GML_Resource_Manifest_Store::manifest_table();
        $manifest = $wpdb->get_row( $wpdb->prepare( "SELECT resource_key FROM $table WHERE id=%d", $request['resource_id'] ) );
        $resource = $manifest ? GML_Resource_Identity::resolve( $manifest->resource_key ) : null;
        $history = json_decode( (string) $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name=%s", GML_Page_Cache::URL_PREFIX . $request['resource_id'] ) ), true );
        $urls = array_merge( is_array( $history ) ? $history : [], $resource ? GML_Page_Cache::cluster_urls( $resource ) : [] );
        if ( GML_URL_Helper::internal_absolute_path( $request['url'] ) === null || ! in_array( $request['url'], $urls, true ) ) wp_send_json_error( [ 'error' => 'url_outside_cluster' ], 403 );
        nocache_headers();
        // Newly cached functional variants also carry these public resource
        // tags. Older untagged/unrecorded variants need separate first-rollout
        // validation; verification below still claims only the observed URLs.
        do_action( 'litespeed_purge', self::resource_tags( $manifest->resource_key, $resource ) );
        if ( ! self::purge_url_quietly( $request['url'] ) ) wp_send_json_error( [ 'error' => 'purge_rejected' ], 503 );
        wp_send_json_success( [ 'state' => 'requested' ] );
    }
    /** Silence only the native success message for this exact GML call. */
    private static function purge_url_quietly( $url ) {
        if ( ! defined( 'LSCWP_V' ) || version_compare( LSCWP_V, '7.9.4', '<' )
            || ! class_exists( 'LiteSpeed\API' ) || ! class_exists( 'LiteSpeed\Purge' )
            || ! method_exists( 'LiteSpeed\Purge', 'purge_url' )
            || ( new ReflectionMethod( 'LiteSpeed\Purge', 'purge_url' ) )->getNumberOfParameters() < 3 ) {
            do_action( 'litespeed_purge_url', $url ); // Older APIs retain their notices.
            return true;
        }
        $native = [ \LiteSpeed\API::cls(), 'purge_url' ];
        $priority = has_action( 'litespeed_purge_url', $native );
        if ( $priority === false ) { do_action( 'litespeed_purge_url', $url ); return true; }
        $accepted = false;
        $quiet = static function( $value ) use ( $url, $native, &$accepted ) {
            if ( $value !== $url ) { call_user_func( $native, $value ); return; }
            $accepted = \LiteSpeed\Purge::cls()->purge_url( $value, false, true );
        };
        remove_action( 'litespeed_purge_url', $native, $priority );
        add_action( 'litespeed_purge_url', $quiet, $priority );
        try { do_action( 'litespeed_purge_url', $url ); }
        finally {
            remove_action( 'litespeed_purge_url', $quiet, $priority );
            add_action( 'litespeed_purge_url', $native, $priority );
        }
        return $accepted === true;
    }
    /** One bounded observation per PHP worker request, never a work queue. */
    private static function record_submission( $url, $error = '' ) {
        if ( self::$request_notice === null ) self::$request_notice = [ 'time' => time(), 'requested' => 0, 'failed' => 0, 'details' => [] ];
        self::$request_notice[$error === '' ? 'requested' : 'failed']++;
        if ( count( self::$request_notice['details'] ) < 20 ) self::$request_notice['details'][] = [ 'path' => (string) wp_parse_url( $url, PHP_URL_PATH ), 'error' => $error ];
        update_option( 'gml_cache_request_notice', self::$request_notice, false );
    }
    public static function adapters( $adapters ) {
        if ( is_array( $adapters ) && self::available() ) $adapters['litespeed'] = [ __CLASS__, 'consume' ];
        return $adapters;
    }
    /** Paths only: never query strings, fragments, foreign hosts or response bodies. */
    private static function public_context( $url, array $current_urls, $response ) {
        $out = [ 'url_kind' => in_array( $url, $current_urls, true ) ? 'current' : 'historical', 'http_status' => (int) wp_remote_retrieve_response_code( $response ) ];
        $path = wp_parse_url( $url, PHP_URL_PATH );
        if ( is_string( $path ) && strlen( $path ) <= 240 ) $out['path'] = $path;
        $location = wp_remote_retrieve_header( $response, 'location' );
        if ( is_string( $location ) && $location !== '' ) {
            $target = WP_Http::make_absolute_url( $location, $url );
            $local = GML_URL_Helper::internal_absolute_path( $target ) !== null;
            $out['redirect_kind'] = $local ? 'local' : 'foreign';
            $path = $local ? wp_parse_url( $target, PHP_URL_PATH ) : null;
            if ( is_string( $path ) && strlen( $path ) <= 240 ) $out['redirect_path'] = $path;
        }
        return GML_Cache_Proof::safe_diagnostic( $out );
    }
    public static function consume( $url, array $cluster, array $previous = [] ) {
        if ( ! self::available() ) return [ 'error' => 'litespeed_api_or_cache_unavailable' ];
        if ( GML_URL_Helper::internal_absolute_path( $url ) === null ) return [ 'error' => 'foreign_url' ];
        if ( ( $previous['state'] ?? '' ) !== 'requested' || ! empty( $previous['error'] ) ) {
            // wp-cron.php finishes its HTTP response before running callbacks.
            // Deliver the API action in its own signed, uncacheable HTTP cycle.
            $endpoint = admin_url( 'admin-ajax.php' );
            if ( GML_URL_Helper::internal_absolute_path( $endpoint ) === null ) return [ 'error' => 'dispatch_origin' ];
            $request = [ 'resource_id' => (int) $cluster['resource_id'], 'token' => $cluster['token'], 'url' => $url, 'time' => time() ];
            $response = wp_remote_post( $endpoint, [
                'timeout' => min( 3, max( 1, (float) ( $cluster['timeout'] ?? 3 ) ) ), 'redirection' => 0, 'cookies' => [],
                'headers' => [ 'X-GML-Cache-Signature' => self::signature( $request ) ],
                'body' => [ 'action' => 'gml_cache_dispatch' ] + $request, 'limit_response_size' => 4096,
            ] );
            $result = is_wp_error( $response ) ? null : json_decode( wp_remote_retrieve_body( $response ), true );
            if ( ! $result || empty( $result['success'] ) || ( $result['data']['state'] ?? '' ) !== 'requested' || wp_remote_retrieve_response_code( $response ) !== 200 ) {
                self::record_submission( $url, 'purge_delivery_failed' );
                return [ 'error' => 'purge_delivery_failed' ];
            }
            self::record_submission( $url );
            // Void/API true/action hooks only prove submission. The HTTP cycle
            // must finish delivering LS purge headers before public verification.
            return [ 'state' => 'requested', 'requested_at' => time(), 'next_due' => time() + 5, 'scope' => 'anonymous_public_url_only' ];
        }
        $resource = GML_Resource_Identity::resolve( $cluster['resource_key'] );
        $current_urls = $resource ? GML_Page_Cache::cluster_urls( $resource ) : [];
        $languages = GML_Language_Utils::configured_codes( true, true );
        $source = get_option( 'gml_source_lang', 'en' );
        $lang = GML_URL_Helper::detect_language( GML_URL_Helper::strip_home_path( wp_parse_url( $url, PHP_URL_PATH ) ), $languages ) ?: $source;
        $index = self::owned_index_url( $url );
        $expected = $resource && ! $index ? GML_Cache_Proof::snapshot( $resource, $lang, $url ) : null;
        $response = wp_remote_get( $url, [
            'timeout' => min( 3, max( 1, (float) ( $cluster['timeout'] ?? 3 ) ) ), 'redirection' => 0,
            // Same public URL, route, content, SEO and cache rules. Only the
            // render's optional enqueue side effect is disabled in this probe.
            'user-agent' => self::PUBLIC_AGENT,
            'cookies' => [], 'headers' => [], 'limit_response_size' => 2097153,
        ] );
        if ( is_wp_error( $response ) ) return [ 'error' => 'public_fetch_failed' ];
        $code = wp_remote_retrieve_response_code( $response );
        $body = wp_remote_retrieve_body( $response );
        if ( wp_remote_retrieve_header( $response, 'cf-mitigated' ) !== '' || preg_match( '/(?:cf-chl-|challenge-platform)/i', $body ) ) return [ 'error' => 'public_challenge' ];
        // Retired local URLs may be gone or redirect to a separately verified
        // current member. Current target fallbacks never count as successful.
        if ( $code !== 200 ) {
            $retired = ! in_array( $url, $current_urls, true );
            // WordPress native 404 does not always add a robots meta noindex.
            // The real not-found status proves removal, not translation/index
            // readiness. Challenges were rejected above; current URLs fail.
            if ( in_array( $code, [ 404, 410 ], true ) && $retired ) {
                return [ 'state' => 'verified', 'requested_at' => $previous['requested_at'], 'verified_at' => time(), 'scope' => 'anonymous_removed_url' ];
            }
            if ( $retired && in_array( $code, [ 301, 302, 307, 308 ], true ) ) {
                $location = WP_Http::make_absolute_url( wp_remote_retrieve_header( $response, 'location' ), $url );
                if ( GML_URL_Helper::internal_absolute_path( $location ) !== null && in_array( $location, $current_urls, true ) && in_array( $location, $cluster['urls'], true ) ) {
                    return [ 'state' => 'verified', 'requested_at' => $previous['requested_at'], 'verified_at' => time(), 'scope' => 'anonymous_redirect_to_cluster_member' ];
                }
            }
            return [ 'error' => 'public_http_' . $code, 'diagnostic' => self::public_context( $url, $current_urls, $response ) ];
        }
        if ( $index ) {
            // A retired/deleted resource no longer resolves to current HTML URLs.
            // Its recorded owned sitemap is still live and must reflect the removal.
            if ( ! GML_Sitemap::verify_public_xml( $body ) ) return [ 'error' => 'sitemap_version_unverified' ];
            return [ 'state' => 'verified', 'requested_at' => $previous['requested_at'], 'verified_at' => time(), 'scope' => 'anonymous_dynamic_sitemap' ];
        }
        if ( ! $expected || ! in_array( $url, $current_urls, true ) ) return [ 'error' => 'historical_url_unverified' ];
        if ( stripos( wp_remote_retrieve_header( $response, 'content-type' ), 'text/html' ) === false ) return [ 'error' => 'public_not_html' ];
        $diagnostic = [];
        $error = GML_Cache_Proof::verify( $body, $expected, wp_remote_retrieve_header( $response, 'x-robots-tag' ), $diagnostic );
        // A mutation while the public request was in flight invalidates its proof.
        if ( ! $error && GML_Cache_Proof::snapshot( $resource, $lang, $url ) !== $expected ) $error = 'version_changed_during_verification';
        if ( $error ) return [ 'error' => $error, 'diagnostic' => array_merge( self::public_context( $url, $current_urls, $response ), $diagnostic ?? [] ) ];
        return [ 'state' => 'verified', 'requested_at' => $previous['requested_at'], 'verified_at' => time(), 'scope' => 'anonymous_public_url_only' ];
    }
}
