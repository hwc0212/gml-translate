<?php
/** Read-only diagnostics with a separate, explicitly confirmed cache-only retry. */
if ( ! defined( 'ABSPATH' ) ) exit;
final class GML_External_Cache_Admin {
    public function __construct() { add_action( 'admin_post_gml_cache_retry', [ $this, 'retry' ] ); add_action( 'admin_notices', [ __CLASS__, 'request_notice' ] ); }
    public static function request_notice() {
        if ( ! current_user_can( 'manage_options' ) || ( $_GET['page'] ?? '' ) !== 'gml-translate' ) return;
        $notice = get_option( 'gml_cache_request_notice', [] );
        if ( ! is_array( $notice ) || empty( $notice['details'] ) ) return;
        echo '<div class="notice ' . ( empty( $notice['failed'] ) ? 'notice-info' : 'notice-warning' ) . ' gml-cache-request-summary"><p>';
        echo esc_html( sprintf( __( 'Latest GML cache request batch: %1$d URL requests submitted; %2$d submissions failed.', 'gml-translate' ), (int) $notice['requested'], (int) $notice['failed'] ) );
        echo ' ' . esc_html( wp_date( 'Y-m-d H:i:s T', (int) $notice['time'] ) ) . '</p><details><summary>' . esc_html__( 'View details', 'gml-translate' ) . '</summary>';
        echo '<p>' . esc_html__( 'This is the latest worker request, not the whole backlog. At most 20 URL details are shown; totals include all submissions. Submission is not public-cache verification. Other plugins’ notices, warnings and errors remain separate. URL query strings are omitted here.', 'gml-translate' ) . '</p><ul>';
        foreach ( array_slice( (array) $notice['details'], 0, 20 ) as $item ) echo '<li><code>' . esc_html( $item['path'] ?? '' ) . '</code> — ' . esc_html( empty( $item['error'] ) ? __( 'Request submitted', 'gml-translate' ) : $item['error'] ) . '</li>';
        echo '</ul></details></div>';
    }
    public function retry() {
        if ( ! current_user_can( 'manage_options' ) ) wp_die( esc_html__( 'Permission denied.', 'gml-translate' ), '', [ 'response' => 403 ] );
        check_admin_referer( 'gml_cache_retry' );
        if ( ( $_POST['cache_effects'] ?? '' ) !== '1' || absint( $_POST['resource_id'] ?? 0 ) < 1 ) wp_die( 'Cache-effect confirmation and resource ID required.', '', [ 'response' => 400 ] );
        if ( ! GML_Resource_Cache_Worker::retry( absint( $_POST['resource_id'] ) ) ) wp_die( 'Worker busy or retry could not be scheduled.', '', [ 'response' => 409 ] );
        wp_safe_redirect( admin_url( 'admin.php?page=gml-translate&tab=pages' ) ); exit;
    }
    public static function render() {
        if ( ! current_user_can( 'manage_options' ) ) return;
        $diagnostic = GML_Resource_Cache_Worker::diagnostics();
        $diagnostic['litespeed_available'] = GML_LiteSpeed_Cache_Adapter::available();
        echo '<details><summary>' . esc_html__( 'External cache: requests and public verification', 'gml-translate' ) . '</summary>';
        echo '<p>' . esc_html__( 'Requested means submitted to the adapter. Verified covers the normal anonymous URL response only; private cache and every CDN edge are not confirmed. Retry may purge public resource tags and current/historical URLs. After six failures, automatic retries stop until an explicit retry or a new resource version. It does not start AI translation.', 'gml-translate' ) . '</p>';
        $date = static function( $time ) { return $time ? wp_date( 'Y-m-d H:i:s T', (int) $time ) : __( 'Not recorded', 'gml-translate' ); };
        $last = (array) $diagnostic['last_run'];
        echo '<dl><dt>' . esc_html__( 'Providers', 'gml-translate' ) . '</dt><dd>' . esc_html( $diagnostic['providers'] ? implode( ', ', $diagnostic['providers'] ) : __( 'Unconfigured / unsupported cache engine or API', 'gml-translate' ) ) . '</dd>';
        echo '<dt>' . esc_html__( 'Resources pending', 'gml-translate' ) . '</dt><dd>' . esc_html( $diagnostic['pending_count'] ) . '</dd>';
        echo '<dt>' . esc_html__( 'Oldest recorded pending version', 'gml-translate' ) . '</dt><dd>' . esc_html( $date( $diagnostic['oldest_pending_at'] ) ) . '</dd>';
        if ( $diagnostic['legacy_pending_without_timestamp'] ) echo '<dd>' . esc_html( sprintf( __( '%d legacy resources have no recorded queue time.', 'gml-translate' ), $diagnostic['legacy_pending_without_timestamp'] ) ) . '</dd>';
        echo '<dt>' . esc_html__( 'Last worker run / state', 'gml-translate' ) . '</dt><dd>' . esc_html( $date( $last['time'] ?? 0 ) . ' / ' . ( $last['state'] ?? 'uninitialized' ) ) . '</dd>';
        echo '<dt>' . esc_html__( 'Next scheduled continuation / hourly recovery', 'gml-translate' ) . '</dt><dd>' . esc_html( $date( $diagnostic['next_run'] ) . ' / ' . $date( $diagnostic['recovery'] ) ) . '</dd>';
        $observation = (array) ( $last['last_result'] ?? [] );
        echo '<dt>' . esc_html__( 'Last URL observation (may be historical)', 'gml-translate' ) . '</dt><dd>' . esc_html( $date( $observation['verified_at'] ?? $observation['requested_at'] ?? 0 ) . ' / ' . ( $observation['state'] ?? 'uninitialized' ) ) . '</dd>';
        $error = (array) ( $last['last_error'] ?? [] );
        echo '<dt>' . esc_html__( 'Last error observation (may be historical)', 'gml-translate' ) . '</dt><dd>' . esc_html( $error ? $date( $error['time'] ?? 0 ) . ' / ' . ( $error['error'] ?? '' ) : __( 'None recorded', 'gml-translate' ) ) . '</dd></dl>';
        echo '<p>' . esc_html__( 'Verification differences name the changed fields and SHA-256 digests only. Rendered/observed times are recorded when available; no page text is stored. A historical error does not describe every pending URL.', 'gml-translate' ) . '</p>';
        echo '<details><summary>' . esc_html__( 'Resource evidence (up to 20 pending resources)', 'gml-translate' ) . '</summary><pre style="max-height:24em;overflow:auto;white-space:pre-wrap">' . esc_html( wp_json_encode( $diagnostic, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) ) . '</pre></details>';
        if ( ! $diagnostic['pending_count'] ) { echo '</details>'; return; }
        echo '<form action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" method="post"><input type="hidden" name="action" value="gml_cache_retry">';
        wp_nonce_field( 'gml_cache_retry' );
        echo '<label>' . esc_html__( 'Pending resource ID', 'gml-translate' ) . ' <input name="resource_id" type="number" min="1" required></label> ';
        echo '<label><input type="checkbox" name="cache_effects" value="1" required> ' . esc_html__( 'Allow public resource-tag and current/historical URL purges and public checks for this resource.', 'gml-translate' ) . '</label> ';
        submit_button( __( 'Retry cache maintenance', 'gml-translate' ), 'secondary', 'submit', false );
        echo '</form></details>';
    }
}
