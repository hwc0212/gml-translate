<?php
/** Read-only diagnostics with a separate, explicitly confirmed cache-only retry. */
if ( ! defined( 'ABSPATH' ) ) exit;
final class GML_External_Cache_Admin {
    public function __construct() { add_action( 'admin_post_gml_cache_capture', [ $this, 'capture' ] ); add_action( 'admin_post_gml_cache_retry', [ $this, 'retry' ] ); add_action( 'admin_notices', [ __CLASS__, 'request_notice' ] ); }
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
    public function capture() {
        if ( ! current_user_can( 'manage_options' ) ) wp_die( 'Permission denied.', '', [ 'response' => 403 ] );
        check_admin_referer( 'gml_cache_capture' );
        if ( ( $_POST['capture_text'] ?? '' ) !== '1' ) wp_die( 'Confirm private body-fragment inspection first.', '', [ 'response' => 400 ] );
        $key = sanitize_text_field( wp_unslash( $_POST['resource'] ?? '' ) );
        $lang = sanitize_key( $_POST['language'] ?? '' );
        $resource = GML_Resource_Identity::resolve( $key );
        $result = $resource ? GML_Cache_Proof_Capture::run( $resource, $lang ) : new WP_Error( 'invalid_resource' );
        if ( is_wp_error( $result ) ) {
            $data = $result->get_error_data();
            $result = [ 'paired' => false, 'code' => $result->get_error_code(), 'message' => $result->get_error_message() ];
            if ( isset( $data['capture'] ) ) {
                $result['resource'] = $key;
                $result['language'] = $lang;
                $result['diagnostic'] = $data['capture'];
            }
        }
        nocache_headers();
        header( 'Content-Type: application/json; charset=UTF-8' );
        header( 'X-Content-Type-Options: nosniff' );
        header( 'Content-Disposition: attachment; filename="gml-body-inspection.json"' );
        echo wp_json_encode( $result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
        exit;
    }
    private static function capture_form() {
        echo '<details><summary>' . esc_html__( 'Inspect one response: first body-fragment difference', 'gml-translate' ) . '</summary>';
        echo '<p>' . esc_html__( 'Explicit diagnostic read, not cache maintenance. Reads one current resource/language URL without login cookies or redirects. Unpaired reports identify explicit cache HIT signals, seal progress, storage errors or expiry when observed. An inconclusive result stays unknown. No purge or second request is made. Private fragments expire after 20 seconds and are removed on normal completion; abnormal termination can leave expired storage for WordPress cleanup. The download contains public page text near the first difference; review and redact it before sharing. Captured HTML, form attributes and credentials are not added to public proof or normal logs. Queue state is not changed.', 'gml-translate' ) . '</p>';
        echo '<form action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" method="post"><input type="hidden" name="action" value="gml_cache_capture">';
        wp_nonce_field( 'gml_cache_capture' );
        echo '<label>' . esc_html__( 'Current resource key', 'gml-translate' ) . ' <input name="resource" required placeholder="post:page:123"></label> ';
        echo '<label>' . esc_html__( 'Language', 'gml-translate' ) . ' <select name="language">';
        foreach ( GML_Language_Utils::configured_codes( true, true ) as $lang ) echo '<option value="' . esc_attr( $lang ) . '">' . esc_html( $lang ) . '</option>';
        echo '</select></label><p><label><input type="checkbox" name="capture_text" value="1" required> ' . esc_html__( 'Allow one private, short-lived capture of public body fragments and download its report.', 'gml-translate' ) . '</label></p>';
        submit_button( __( 'Capture and download inspection', 'gml-translate' ), 'secondary', 'submit', false );
        echo '</form></details>';
    }
    public function retry() {
        if ( ! current_user_can( 'manage_options' ) ) wp_die( esc_html__( 'Permission denied.', 'gml-translate' ), '', [ 'response' => 403 ] );
        check_admin_referer( 'gml_cache_retry' );
        if ( ( $_POST['cache_effects'] ?? '' ) !== '1' || absint( $_POST['resource_id'] ?? 0 ) < 1 ) wp_die( 'Cache-effect confirmation and resource ID required.', '', [ 'response' => 400 ] );
        if ( ! GML_Resource_Cache_Worker::retry( absint( $_POST['resource_id'] ) ) ) wp_die( 'Worker busy or retry could not be scheduled.', '', [ 'response' => 409 ] );
        wp_safe_redirect( admin_url( 'admin.php?page=gml-translate&tab=pages' ) ); exit;
    }
    private static function output_diagnostics( array $error ) {
        $labels = [
            'dictionary_read' => __( 'Translation memory could not be read. Check database availability. Missing translations have not been inferred from the failed query.', 'gml-translate' ),
            'html_limit' => __( 'Input HTML exceeded 1 MiB (1,048,576 bytes). Compare the uncompressed template and the signed-in toolbar.', 'gml-translate' ),
            'memory_limit' => __( 'Insufficient PHP memory for safe translation. Check available memory during rendering.', 'gml-translate' ),
            'inventory_version' => __( 'The inventory version check did not pass. Check the database upgrade status.', 'gml-translate' ),
            'render_error' => __( 'HTML processing stopped unexpectedly. Check the server log for the same request.', 'gml-translate' ),
            'publication_policy' => __( 'Public eligibility could not be confirmed. Check inventory, review and readiness for the same version.', 'gml-translate' ),
        ];
        $reason = $error['diagnostic']['output_reason'] ?? '';
        $known = is_string( $reason ) && isset( $labels[$reason] );
        echo '<details class="gml-output-diagnostics" style="margin:12px 0;padding:12px 16px;background:#fff;border:1px solid #c3c4c7;border-left:4px solid #2271b1"' . ( $known ? ' open' : '' ) . '>';
        echo '<summary><strong>' . esc_html__( 'Output protection', 'gml-translate' ) . '</strong></summary>';
        if ( $known ) {
            echo '<p>' . esc_html__( 'Last error response reported', 'gml-translate' ) . ' <code>' . esc_html( $reason ) . '</code> &mdash; ' . esc_html( $labels[$reason] ) . '</p>';
        } else {
            echo '<p>' . esc_html__( 'No output reason was recorded for the last error. This does not confirm a healthy response.', 'gml-translate' ) . '</p>';
        }
        echo '<p>' . esc_html__( 'SEO readiness describes the saved version. A response can still be protected. Compare its time and language with the saved version. A cached response may show an earlier result.', 'gml-translate' ) . '</p>';
        echo '<p>' . esc_html__( 'Look for output_reason in resource evidence or a single-response report, or data-gml-output-reason on the robots meta tag. This hint cannot verify a response.', 'gml-translate' ) . '</p>';
        echo '<table class="widefat striped"><tbody>';
        foreach ( $labels as $code => $description ) {
            echo '<tr><th scope="row"><code>' . esc_html( $code ) . '</code></th><td>' . esc_html( $description ) . '</td></tr>';
        }
        echo '</tbody></table></details>';
    }

    public static function render() {
        if ( ! current_user_can( 'manage_options' ) ) return;
        $diagnostic = GML_Resource_Cache_Worker::diagnostics();
        $diagnostic['litespeed_available'] = GML_LiteSpeed_Cache_Adapter::available();
        echo '<details><summary>' . esc_html__( 'External cache: requests and public verification', 'gml-translate' ) . '</summary>';
        echo '<p>' . esc_html__( 'Requested means submitted to the adapter. Verified covers the normal anonymous URL response only; private cache and every CDN edge are not confirmed. Retry may purge public resource tags and current/historical URLs. After six failures, automatic retries stop until an explicit retry or a new resource version. It does not start AI translation.', 'gml-translate' ) . '</p>';
        $date = static function( $time ) { return $time ? wp_date( 'Y-m-d H:i:s T', (int) $time ) : __( 'Not recorded', 'gml-translate' ); };
        $last = (array) $diagnostic['last_run'];
        $registration = $diagnostic['css_registration'] ?? [];
        if ( $registration ) {
            echo '<p><strong>' . esc_html__( 'CSS cache registration', 'gml-translate' ) . '</strong> ';
            if ( $registration['state'] === 'pending' ) {
                echo esc_html( sprintf( __( 'Pending registration. Failed attempts: %1$d. Next eligible retry: %2$s. The resource count below excludes this pending registration.', 'gml-translate' ), $registration['attempts'], $date( $registration['next_due'] ) ) );
            } else {
                echo esc_html__( 'Registration status could not be read.', 'gml-translate' );
            }
            echo '</p>';
        }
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
        self::output_diagnostics( $error );
        self::capture_form();
        if ( ! $diagnostic['pending_count'] ) { echo '</details>'; return; }
        echo '<form action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" method="post"><input type="hidden" name="action" value="gml_cache_retry">';
        wp_nonce_field( 'gml_cache_retry' );
        echo '<label>' . esc_html__( 'Pending resource ID', 'gml-translate' ) . ' <input name="resource_id" type="number" min="1" required></label> ';
        echo '<label><input type="checkbox" name="cache_effects" value="1" required> ' . esc_html__( 'Allow public resource-tag and current/historical URL purges and public checks for this resource.', 'gml-translate' ) . '</label> ';
        submit_button( __( 'Retry cache maintenance', 'gml-translate' ), 'secondary', 'submit', false );
        echo '</form></details>';
    }
}
