<?php
/** One explicit, private, same-response inspection. Never cache maintenance. */
if ( ! defined( 'ABSPATH' ) ) exit;
final class GML_Cache_Proof_Capture {
    const LOCK = 'gml_cache_proof_capture_lock';
    private static $key = '';
    private static $captured = false;
    private static $receipt = '';
    private static $entered = false;
    private static $completed = false;
    private static $page_hit = false;
    public static function register_hooks() {
        self::$key = self::$receipt = '';
        self::$captured = self::$entered = self::$completed = self::$page_hit = false;
        $id = $_SERVER['HTTP_X_GML_PROOF_CAPTURE'] ?? '';
        if ( ! is_string( $id ) || ! preg_match( '/^[a-f0-9]{64}$/D', $id ) || ! GML_LiteSpeed_Cache_Adapter::is_public_probe() ) return;
        // No public header or HTML changes. A receiver can only update a live, pre-existing private receipt.
        if ( ! empty( $_SERVER['HTTP_COOKIE'] ) || ! empty( $_SERVER['HTTP_AUTHORIZATION'] ) ) return;
        self::$key = 'gml_proof_capture_' . $id;
        self::$receipt = 'gml_proof_receipt_' . $id;
        add_action( 'gml_cache_proof_seal_started', [ __CLASS__, 'entered' ] );
        add_action( 'gml_resource_page_cache_hit', [ __CLASS__, 'page_hit' ] );
        add_action( 'gml_cache_proof_sealed', [ __CLASS__, 'sealed' ], 10, 4 );
        add_filter( 'litespeed_buffer_before', [ __CLASS__, 'stage' ], PHP_INT_MAX );
        add_filter( 'litespeed_buffer_after', [ __CLASS__, 'stage' ], PHP_INT_MAX );
    }
    public static function entered() { self::$entered = true; }
    public static function page_hit() { self::$page_hit = true; self::note( 'page_cache_hit' ); }

    private static function fresh_record( $key ) {
        // Read across requests. An external cache miss alone does not establish an I/O error.
        global $wpdb;
        try {
            if ( wp_using_ext_object_cache() ) return wp_cache_get( $key, 'transient', true );
            $raw = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name=%s", '_transient_' . $key ) );
            if ( $wpdb->last_error !== '' ) return new WP_Error( 'capture_storage_read_failed' );
            return is_string( $raw ) ? maybe_unserialize( $raw ) : false;
        } catch ( Throwable $unused ) { return new WP_Error( 'capture_storage_read_failed' ); }
    }
    private static function store( $key, $data ) {
        $ttl = $data['expires'] - time();
        if ( $ttl <= 0 ) return false;
        // A failed large UPDATE must not log SQL containing private fragment windows.
        global $wpdb;
        $suppress = $wpdb->suppress_errors( true );
        try { return set_transient( $key, $data, $ttl ); }
        catch ( Throwable $unused ) { return false; }
        finally { $wpdb->suppress_errors( $suppress ); }
    }
    // Small independent receipt survives failures writing a large trace. No text, URL or token.
    private static function note( $event ) {
        if ( ! self::$receipt ) return;
        try {
            if ( is_user_logged_in() || is_admin() || wp_doing_ajax() ) return;
            $row = self::fresh_record( self::$receipt );
            if ( ! is_array( $row ) || ( $row['state'] ?? '' ) !== 'waiting' || ( $row['expires'] ?? 0 ) <= time() ) return;
            self::store( self::$receipt, [ 'state' => $event, 'expires' => $row['expires'] ] );
        } catch ( Throwable $unused ) { /* Lost telemetry must never change the public response. */ }
    }
    private static function record() {
        if ( ! self::$key ) return null;
        $record = self::fresh_record( self::$key );
        if ( is_wp_error( $record ) ) { self::note( 'input_read_failed' ); return null; }
        if ( ! is_array( $record ) || ! isset( $record['expires'], $record['expected'] ) ) { self::note( 'plan_missing' ); return null; }
        if ( $record['expires'] <= time() ) { self::note( 'expired' ); return null; }
        return $record;
    }
    public static function sealed( $html, $sealed, $snapshot, $token ) {
        self::$completed = true;
        try { self::capture_sealed( $html, $sealed, $snapshot, $token ); }
        catch ( Throwable $unused ) { self::note( 'inspection_exception' ); }
    }
    private static function capture_sealed( $html, $sealed, $snapshot, $token ) {
        if ( is_user_logged_in() || is_admin() || wp_doing_ajax() ) return;
        $record = self::record();
        if ( ! $record || isset( $record['input'] ) ) return;
        if ( $record['expected'] !== $snapshot ) { self::note( 'snapshot_mismatch' ); return; }
        $lock = GML_Atomic_Option_Lock::acquire( self::$key . '_claim', 20 );
        if ( ! $lock ) { self::note( 'claim_unavailable' ); return; }
        try {
            $record = self::record();
            if ( ! $record || isset( $record['input'] ) || $record['expected'] !== $snapshot ) return;
            $input = GML_Cache_Proof_Inspection::read( $html, ! empty( $snapshot['indexable'] ) );
            if ( is_wp_error( $input ) ) { self::note( 'input_unavailable' ); return; }
            $record['input'] = $input;
            $record['proof_sha256'] = hash( 'sha256', $token );
            $after = GML_Cache_Proof_Inspection::read( $sealed, ! empty( $snapshot['indexable'] ) );
            $record['stages'] = [ [ 'stage' => 'seal_input', 'input' => GML_Cache_Proof_Inspection::summary( $input ), 'first_difference' => null ] ];
            if ( ! is_wp_error( $after ) ) self::append_stage( $record, 'seal_marker_output', $after );
            self::$captured = self::store( self::$key, $record );
            self::note( self::$captured ? 'input_saved' : ( $record['expires'] <= time() ? 'expired' : 'input_write_failed' ) );
        } finally { GML_Atomic_Option_Lock::release( self::$key . '_claim', $lock ); }
    }
    /** Keep at most one extra bounded transient trace. Never persist HTML. */
    private static function append_stage( array &$record, $stage, array $observed ) {
        $last = end( $record['stages'] );
        $base = $record['input'];
        $current = GML_Cache_Proof_Inspection::summary( $observed );
        $same_base = $base['fields']['body_digest'] === $last['input']['body_digest'];
        $previous = $same_base ? $base : ( $record['previous'] ?? null );
        $diff = GML_Cache_Proof_Inspection::difference( $base, $observed );
        $adjacent = $previous ? ( $same_base ? $diff : GML_Cache_Proof_Inspection::difference( $previous, $observed ) ) : null;
        $record['stages'][] = [
            'stage' => $stage, 'input' => $current, 'first_difference' => $diff,
            'previous_stage' => $last['stage'],
            'previous_comparison' => ! $previous ? 'unavailable' : ( $adjacent ? 'different' : 'same' ),
            'previous_difference' => $adjacent,
        ];
        unset( $record['previous'] );
        if ( $stage !== 'anonymous_readback' && $current['body_digest'] !== $base['fields']['body_digest']
            && strlen( serialize( $record ) ) + strlen( serialize( $observed['trace'] ) ) <= 3145728 ) {
            $record['previous'] = [ 'trace' => $observed['trace'] ];
        }
    }
    public static function stage( $html ) {
        try { return self::capture_stage( $html ); } catch ( Throwable $unused ) { return $html; }
    }
    private static function capture_stage( $html ) {
        if ( ! self::$captured ) {
            if ( ! self::$completed && ! self::$page_hit && current_filter() === 'litespeed_buffer_after' ) {
                self::note( self::$entered ? 'seal_incomplete' : 'seal_not_run' );
            }
            return $html;
        }
        $record = self::record();
        if ( ! $record || ! isset( $record['input'] ) || count( $record['stages'] ) >= 4 ) return $html;
        $observed = GML_Cache_Proof_Inspection::read( $html, ! empty( $record['expected']['indexable'] ) );
        if ( ! is_wp_error( $observed ) ) {
            self::append_stage( $record, current_filter(), $observed );
            self::store( self::$key, $record );
        }
        return $html;
    }
    private static function cache_signals( $response ) {
        $signals = [];
        foreach ( [ 'x-litespeed-cache', 'cf-cache-status', 'x-cache' ] as $name ) {
            $raw = wp_remote_retrieve_header( $response, $name );
            if ( ! is_string( $raw ) || $raw === '' ) continue;
            $value = strtolower( trim( $raw ) );
            $signals[$name] = in_array( $value, [ 'hit', 'miss', 'bypass', 'dynamic', 'expired', 'stale', 'revalidated' ], true ) ? $value : 'other';
        }
        return $signals;
    }
    private static function unpaired( $code, $message, $step, $signals = [] ) {
        return new WP_Error( $code, $message, [ 'capture' => [ 'step' => $step, 'cache_signals' => $signals ] ] );
    }
    private static function missing_pair( $record, $receipt, $expires, $signals ) {
        if ( $expires <= time() || ( is_array( $record ) && isset( $record['expires'] ) && $record['expires'] <= time() ) ) {
            return self::unpaired( 'capture_expired', 'The private capture deadline passed before readback.', 'readback', $signals );
        }
        if ( is_wp_error( $record ) || is_wp_error( $receipt ) ) {
            return self::unpaired( 'capture_storage_read_failed', 'The private capture store could not be read.', is_wp_error( $record ) ? 'record_read' : 'receipt_read', $signals );
        }
        $state = is_array( $receipt ) && ( $receipt['expires'] ?? 0 ) === $expires && is_string( $receipt['state'] ?? null ) ? $receipt['state'] : '';
        $errors = [
            'page_cache_hit' => [ 'capture_cache_hit', 'GML returned its cached translated page.' ],
            'seal_not_run' => [ 'capture_seal_not_run', 'LiteSpeed reached the final buffer observation without entering the GML seal method.' ],
            'seal_incomplete' => [ 'capture_seal_incomplete', 'GML entered seal but no completed seal was observed by the final buffer hook.' ],
            'input_read_failed' => [ 'capture_storage_read_failed', 'The rendering request could not read the private capture plan.' ],
            'input_write_failed' => [ 'capture_storage_write_failed', 'The private signing input could not be saved.' ],
            'input_saved' => [ 'capture_record_missing', 'The signing input was reported saved but is unavailable on readback.' ],
            'plan_missing' => [ 'capture_record_missing', 'The private capture plan was unavailable to the rendering request.' ],
            'expired' => [ 'capture_expired', 'The rendering request observed an expired private capture.' ],
            'snapshot_mismatch' => [ 'capture_snapshot_mismatch', 'The rendering snapshot differed from the requested snapshot.' ],
            'claim_unavailable' => [ 'capture_claim_unavailable', 'The private capture claim was unavailable. Contention and a lock storage error cannot be distinguished.' ],
            'input_unavailable' => [ 'capture_input_unavailable', 'The signing input could not be inspected within the private limits.' ],
            'inspection_exception' => [ 'capture_inspection_failed', 'The private inspection did not complete.' ],
        ];
        if ( isset( $errors[$state] ) ) return self::unpaired( $errors[$state][0], $errors[$state][1], $state, $signals );
        if ( ! is_array( $record ) || ! isset( $record['expected'] ) || ( $record['expires'] ?? null ) !== $expires || $state !== 'waiting' ) {
            return self::unpaired( 'capture_record_missing', 'A required private record was missing or invalid before the deadline. Storage loss is possible.', 'readback', $signals );
        }
        if ( in_array( 'hit', $signals, true ) ) {
            return self::unpaired( 'capture_cache_hit', 'A response header reported a cache HIT. No signing input was paired.', 'response_header', $signals );
        }
        return self::unpaired( 'capture_pair_unavailable', 'No paired input or conclusive receiver evidence. A cache hit, stripped request header, skipped rendering or lost receipt cannot be distinguished.', 'unconfirmed', $signals );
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
        $receipt = 'gml_proof_receipt_' . $id;
        $expires = time() + 20;
        try {
            if ( ! self::store( $key, [ 'expected' => $expected, 'expires' => $expires ] ) ) return self::unpaired( 'capture_storage_unavailable', 'The private plan could not be saved. No request was sent.', 'plan_write' );
            if ( ! self::store( $receipt, [ 'state' => 'waiting', 'expires' => $expires ] ) ) return self::unpaired( 'capture_storage_unavailable', 'The private receipt could not be saved. No request was sent.', 'receipt_write' );
            $response = wp_remote_get( $url, [ 'timeout' => 10, 'redirection' => 0, 'cookies' => [],
                'user-agent' => GML_LiteSpeed_Cache_Adapter::PUBLIC_AGENT, 'headers' => [ 'X-GML-Proof-Capture' => $id ], 'limit_response_size' => 2097153 ] );
            if ( is_wp_error( $response ) ) return new WP_Error( 'capture_fetch_failed' );
            if ( wp_remote_retrieve_response_code( $response ) !== 200 || ! GML_Cache_Proof::is_html_type( wp_remote_retrieve_header( $response, 'content-type' ) ) ) return new WP_Error( 'capture_requires_current_html_200', 'Select the current destination resource for a redirect. This tool never follows or approves a migration.' );
            $record = self::fresh_record( $key );
            $signals = self::cache_signals( $response );
            if ( ! is_array( $record ) || ! isset( $record['input'] ) || $expires <= time() || ( $record['expires'] ?? null ) !== $expires ) {
                $failure = self::missing_pair( $record, self::fresh_record( $receipt ), $expires, $signals );
                $reason = GML_Cache_Proof::unpaired_output_reason( wp_remote_retrieve_body( $response ) );
                if ( $reason !== '' ) {
                    $data = $failure->get_error_data();
                    $data['capture']['output_reason'] = $reason;
                    $failure->add_data( $data );
                }
                return $failure;
            }
            if ( ( $record['expected'] ?? null ) !== $expected || ! is_string( $record['proof_sha256'] ?? null )
                || ! is_array( $record['stages'] ?? null ) || ! isset( $record['input']['trace']['parts'], $record['input']['trace']['paths'] ) ) {
                return self::unpaired( 'capture_record_invalid', 'The private input record is inconsistent.', 'readback', $signals );
            }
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
            self::append_stage( $record, 'anonymous_readback', $observed );
            if ( $expires <= time() ) return self::unpaired( 'capture_expired', 'The private capture deadline passed during inspection.', 'inspection', $signals );
            return [ 'schema' => 1, 'paired' => true, 'resource' => $resource->get_key(), 'language' => $lang,
                'proof_sha256' => $record['proof_sha256'], 'verification_error' => $error, 'diagnostic' => GML_Cache_Proof::safe_diagnostic( $diagnostic ),
                'stages' => $record['stages'], 'note' => 'Inspection only. No resource acknowledgement, queue retry or purge. First difference compares exact normalizer fragments, not raw HTML bytes. previous_difference compares the last observed stage to this one. The signed side in that comparison is the earlier stage. Missing stages were not observed. LiteSpeed hooks are observation points, not a claim that all later output filters finished.' ];
        } finally {
            foreach ( [ $key, $receipt ] as $private ) {
                try {
                    // A failed INSERT may leave only a timeout. Never orphan a value if deletion failed.
                    if ( ! delete_transient( $private ) && ! wp_using_ext_object_cache() && self::fresh_record( $private ) === false ) {
                        delete_option( '_transient_timeout_' . $private );
                    }
                } catch ( Throwable $unused ) { /* Retain logical expiry if the store is offline. */ }
            }
            delete_option( $key . '_claim' );
            GML_Atomic_Option_Lock::release( self::LOCK, $owner );
        }
    }
}
