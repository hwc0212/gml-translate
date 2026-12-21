<?php
/** One explicit, private, same-response inspection. Never cache maintenance. */
if ( ! defined( 'ABSPATH' ) ) exit;
final class GML_Cache_Proof_Capture {
    const LOCK = 'gml_cache_proof_capture_lock';
    private static $key = '';
    private static $captured = false;
    public static function register_hooks() {
        $id = $_SERVER['HTTP_X_GML_PROOF_CAPTURE'] ?? '';
        if ( ! is_string( $id ) || ! preg_match( '/^[a-f0-9]{64}$/D', $id ) || ! GML_LiteSpeed_Cache_Adapter::is_public_probe() ) return;
        // This opaque, short-lived header authorizes private capture only; it cannot authorize a page or proof.
        if ( ! empty( $_SERVER['HTTP_COOKIE'] ) || ! empty( $_SERVER['HTTP_AUTHORIZATION'] ) ) return;
        self::$key = 'gml_proof_capture_' . $id;
        add_action( 'gml_cache_proof_sealed', [ __CLASS__, 'sealed' ], 10, 4 );
        add_filter( 'litespeed_buffer_before', [ __CLASS__, 'stage' ], PHP_INT_MAX );
        add_filter( 'litespeed_buffer_after', [ __CLASS__, 'stage' ], PHP_INT_MAX );
    }
    private static function fresh_record( $key ) {
        // A separate public PHP request writes this record. Never reuse the initiator's cached plan.
        if ( wp_using_ext_object_cache() ) return wp_cache_get( $key, 'transient', true );
        global $wpdb;
        $raw = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name=%s", '_transient_' . $key ) );
        return $wpdb->last_error === '' && is_string( $raw ) ? maybe_unserialize( $raw ) : false;
    }
    private static function record() {
        $record = self::$key ? self::fresh_record( self::$key ) : false;
        return is_array( $record ) && ( $record['expires'] ?? 0 ) > time() ? $record : null;
    }
    public static function sealed( $html, $sealed, $snapshot, $token ) {
        try { self::capture_sealed( $html, $sealed, $snapshot, $token ); } catch ( Throwable $unused ) { /* Inspection cannot break public output. */ }
    }
    private static function capture_sealed( $html, $sealed, $snapshot, $token ) {
        if ( is_user_logged_in() || is_admin() || wp_doing_ajax() ) return;
        $record = self::record();
        if ( ! $record || isset( $record['input'] ) || $record['expected'] !== $snapshot ) return;
        $lock = GML_Atomic_Option_Lock::acquire( self::$key . '_claim', 20 );
        if ( ! $lock ) return;
        try {
            $record = self::record();
            if ( ! $record || isset( $record['input'] ) || $record['expected'] !== $snapshot ) return;
            $input = GML_Cache_Proof_Inspection::read( $html, ! empty( $snapshot['indexable'] ) );
            if ( is_wp_error( $input ) ) { $record['capture_error'] = $input->get_error_code(); }
            else {
                $record['input'] = $input;
                $record['proof_sha256'] = hash( 'sha256', $token );
                $after = GML_Cache_Proof_Inspection::read( $sealed, ! empty( $snapshot['indexable'] ) );
                $record['stages'] = [ [ 'stage' => 'seal_input', 'input' => GML_Cache_Proof_Inspection::summary( $input ), 'first_difference' => null ] ];
                if ( ! is_wp_error( $after ) ) $record['stages'][] = self::stage_record( 'seal_marker_output', $input, $after );
            }
            // Private and non-autoloaded. Failures leave ordinary output and verification untouched.
            self::$captured = set_transient( self::$key, $record, max( 1, $record['expires'] - time() ) );
        } finally { GML_Atomic_Option_Lock::release( self::$key . '_claim', $lock ); }
    }
    private static function stage_record( $stage, $input, $observed ) {
        return [ 'stage' => $stage, 'input' => GML_Cache_Proof_Inspection::summary( $observed ),
            'first_difference' => GML_Cache_Proof_Inspection::difference( $input, $observed ) ];
    }
    public static function stage( $html ) {
        try { return self::capture_stage( $html ); } catch ( Throwable $unused ) { return $html; }
    }
    private static function capture_stage( $html ) {
        if ( ! self::$captured ) return $html;
        $record = self::record();
        if ( ! $record || ! isset( $record['input'] ) || count( $record['stages'] ) >= 4 ) return $html;
        $observed = GML_Cache_Proof_Inspection::read( $html, ! empty( $record['expected']['indexable'] ) );
        if ( ! is_wp_error( $observed ) ) {
            $record['stages'][] = self::stage_record( current_filter(), $record['input'], $observed );
            set_transient( self::$key, $record, max( 1, $record['expires'] - time() ) );
        }
        return $html;
    }
    /** Returns a report, not a verified state. No redirects, purges, queue work or retries. */
    public static function run( GML_Resource_Identity $resource, $lang ) {
        global $wpdb;
        if ( (string) $wpdb->get_var( 'SELECT @@in_transaction' ) !== '0' ) return new WP_Error( 'capture_transaction_open' );
        if ( ! GML_LiteSpeed_Cache_Adapter::available() ) return new WP_Error( 'adapter_unavailable' );
        if ( ! $resource->is_eligible() || ! in_array( $lang, GML_Language_Utils::configured_codes( true, true ), true ) ) return new WP_Error( 'invalid_resource_or_language' );
        $url = GML_URL_Helper::get_language_url( $resource->get_source_url(), $lang, get_option( 'gml_source_lang', 'en' ), get_option( 'gml_languages', [] ) );
        if ( GML_URL_Helper::internal_absolute_path( $url ) === null ) return new WP_Error( 'foreign_url' );
        $expected = GML_Cache_Proof::snapshot( $resource, $lang, $url );
        if ( ! $expected ) return new WP_Error( 'snapshot_unavailable' );
        $owner = GML_Atomic_Option_Lock::acquire( self::LOCK, 30 );
        if ( ! $owner ) return new WP_Error( 'capture_busy' );
        $id = bin2hex( random_bytes( 32 ) ); $key = 'gml_proof_capture_' . $id;
        try {
            if ( ! set_transient( $key, [ 'expected' => $expected, 'expires' => time() + 20 ], 20 ) ) return new WP_Error( 'capture_storage_unavailable' );
            $response = wp_remote_get( $url, [ 'timeout' => 10, 'redirection' => 0, 'cookies' => [],
                'user-agent' => GML_LiteSpeed_Cache_Adapter::PUBLIC_AGENT, 'headers' => [ 'X-GML-Proof-Capture' => $id ], 'limit_response_size' => 2097153 ] );
            if ( is_wp_error( $response ) ) return new WP_Error( 'capture_fetch_failed' );
            if ( wp_remote_retrieve_response_code( $response ) !== 200 || stripos( wp_remote_retrieve_header( $response, 'content-type' ), 'text/html' ) === false ) return new WP_Error( 'capture_requires_current_html_200', 'Select the current destination resource for a redirect. This tool never follows or approves a migration.' );
            $record = self::fresh_record( $key );
            if ( is_array( $record ) && ! empty( $record['capture_error'] ) ) return new WP_Error( 'capture_input_unavailable', 'The signing input exceeded the private inspection limits.' );
            if ( ! is_array( $record ) || ! isset( $record['input'] ) || $record['expires'] <= time() ) return new WP_Error( 'capture_pair_unavailable', 'No paired seal input: cache HIT, no seal, storage failure or expiry. No second request was made.' );
            $html = wp_remote_retrieve_body( $response ); $diagnostic = [];
            $error = GML_Cache_Proof::verify( $html, $expected, wp_remote_retrieve_header( $response, 'x-robots-tag' ), $diagnostic );
            if ( ! in_array( $error, [ '', 'render_fields_changed', 'wrong_language', 'wrong_canonical_or_title', 'robots_policy_mismatch' ], true ) ) return new WP_Error( 'capture_proof_not_valid', $error );
            // Verify has already authenticated exactly one token and the original snapshot.
            $dom = new DOMDocument(); $old = libxml_use_internal_errors( true );
            $dom->loadHTML( '<?xml encoding="UTF-8">' . $html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING ); libxml_clear_errors(); libxml_use_internal_errors( $old );
            $token = ''; foreach ( $dom->getElementsByTagName( 'meta' ) as $meta ) if ( strtolower( $meta->getAttribute( 'name' ) ) === GML_Cache_Proof::META ) $token = $meta->getAttribute( 'content' );
            if ( ! hash_equals( $record['proof_sha256'], hash( 'sha256', $token ) ) ) return new WP_Error( 'capture_different_response', 'Readback proof does not belong to the captured seal call.' );
            if ( GML_Cache_Proof::snapshot( $resource, $lang, $url ) !== $expected ) return new WP_Error( 'capture_version_changed' );
            $observed = GML_Cache_Proof_Inspection::read( $html, ! empty( $expected['indexable'] ) );
            if ( is_wp_error( $observed ) ) return $observed;
            $record['stages'][] = self::stage_record( 'anonymous_readback', $record['input'], $observed );
            return [ 'schema' => 1, 'paired' => true, 'resource' => $resource->get_key(), 'language' => $lang,
                'proof_sha256' => $record['proof_sha256'], 'verification_error' => $error, 'diagnostic' => GML_Cache_Proof::safe_diagnostic( $diagnostic ),
                'stages' => $record['stages'], 'note' => 'Inspection only. No resource acknowledgement, queue retry or purge. First difference compares exact normalizer fragments, not raw HTML bytes. Missing stages were not observed. LiteSpeed hooks are observation points, not a claim that all later output filters finished.' ];
        } finally {
            delete_transient( $key );
            // WordPress leaves a timeout row when the value INSERT itself failed.
            delete_option( '_transient_timeout_' . $key ); delete_option( $key . '_claim' );
            GML_Atomic_Option_Lock::release( self::LOCK, $owner );
        }
    }
}
