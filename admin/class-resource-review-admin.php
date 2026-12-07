<?php
/** Phase 2C resource review controller and views. */
if ( ! defined( 'ABSPATH' ) ) exit;

final class GML_Resource_Review_Admin {
    const PAGE_SIZE = 25;
    const STRING_PAGE_SIZE = 50;

    public function __construct() {
        add_action( 'admin_init', [ $this, 'handle_request' ] );
    }

    public function handle_request() {
        $page = sanitize_key( wp_unslash( $_GET['page'] ?? '' ) );
        $tab = sanitize_key( wp_unslash( $_GET['tab'] ?? '' ) );
        if ( ! is_admin() || $page !== 'gml-translate' || $tab !== 'review' ) return;
        if ( strtoupper( (string) ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) !== 'POST' ) return;
        if ( ! isset( $_POST['gml_resource_review_action'] ) ) return;
        if ( ! current_user_can( 'manage_options' ) ) wp_die( esc_html__( 'Sorry, you are not allowed to review translations.', 'gml-translate' ) );
        check_admin_referer( 'gml_resource_review_action', 'gml_resource_review_nonce' );

        $action = sanitize_key( wp_unslash( $_POST['gml_resource_review_action'] ) );
        $resource_key = sanitize_text_field( wp_unslash( $_POST['gml_resource_key'] ?? '' ) );
        $lang = sanitize_key( wp_unslash( $_POST['gml_target_lang'] ?? '' ) );
        $note = sanitize_textarea_field( wp_unslash( $_POST['gml_review_note'] ?? '' ) );
        $expected = [
            'manifest_fingerprint' => sanitize_text_field( wp_unslash( $_POST['gml_expected_manifest_fingerprint'] ?? '' ) ),
            'manifest_generation' => (int) ( $_POST['gml_expected_manifest_generation'] ?? 0 ),
            'global_generation' => (int) ( $_POST['gml_expected_global_generation'] ?? 0 ),
            'translation_generation' => (int) ( $_POST['gml_expected_translation_generation'] ?? 0 ),
            'translation_fingerprint' => sanitize_text_field( wp_unslash( $_POST['gml_expected_translation_fingerprint'] ?? '' ) ),
            'machine_status' => sanitize_key( wp_unslash( $_POST['gml_expected_machine_status'] ?? '' ) ),
            'review_revision' => (int) ( $_POST['gml_expected_review_revision'] ?? 0 ),
        ];
        if ( ! class_exists( 'GML_Resource_Approval' ) || ! GML_Resource_Approval::tables_ready() ) {
            $result = new WP_Error( 'gml_review_schema', __( 'The review database schema is unavailable.', 'gml-translate' ) );
        } elseif ( $action === 'save_inventory' ) {
            $result = ( $_POST['gml_shared_confirmation'] ?? '' ) === '1'
                ? GML_Manual_Translation::save_inventory( $resource_key, sanitize_key( $_POST['gml_source_hash'] ?? '' ), $lang, sanitize_text_field( wp_unslash( $_POST['gml_inventory_snapshot'] ?? '' ) ), wp_unslash( $_POST['gml_manual_text'] ?? '' ) )
                : new WP_Error( 'gml_inventory_confirmation', 'Confirm the shared translation and cache effects first.' );
        } elseif ( $action === 'approve' && empty( $_POST['gml_review_confirm'] ) ) {
            $result = new WP_Error( 'gml_review_confirmation', __( 'Confirm that you reviewed the current translation snapshot.', 'gml-translate' ) );
        } elseif ( $action === 'approve' ) {
            $result = GML_Resource_Approval::approve( $resource_key, $lang, get_current_user_id(), $note, $expected );
        } elseif ( $action === 'reject' ) {
            $result = GML_Resource_Approval::reject( $resource_key, $lang, get_current_user_id(), $note, $expected );
        } else {
            $result = new WP_Error( 'gml_review_action', __( 'Unknown review action.', 'gml-translate' ) );
        }

        $query = [
            'page' => 'gml-translate', 'tab' => 'review', 'resource' => $resource_key, 'lang' => $lang,
        ];
        if ( is_wp_error( $result ) ) $query['review_error'] = $result->get_error_code();
        else $query['review_notice'] = $action === 'save_inventory' ? 'manual_saved' : ( $action === 'reject' ? 'rejected' : 'approved' );
        wp_safe_redirect( add_query_arg( $query, admin_url( 'admin.php' ) ) );
        exit;
    }

    public function render() {
        if ( ! current_user_can( 'manage_options' ) ) return;
        $this->render_notice();
        if ( ! class_exists( 'GML_Resource_Approval' ) || ! GML_Resource_Approval::tables_ready() ) {
            echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'The review database schema is not ready. Reload this administration page after the database upgrade completes.', 'gml-translate' ) . '</p></div>';
            return;
        }
        $health = GML_Resource_Approval::transaction_health();
        if ( ! $health['ready'] ) {
            $tables = implode( ', ', array_keys( $health['unsupported'] ) );
            echo '<div class="notice notice-error inline"><p>'
                . esc_html__( 'Human Review is unavailable because one or more required database tables are missing or are not using InnoDB. Ask the database administrator to inspect these tables:', 'gml-translate' )
                . ' <code>' . esc_html( $tables ) . '</code></p></div>';
        }

        $resource = sanitize_text_field( wp_unslash( $_GET['resource'] ?? '' ) );
        $lang = sanitize_key( wp_unslash( $_GET['lang'] ?? '' ) );
        if ( $resource !== '' && $lang !== '' ) $this->render_detail( $resource, $lang );
        else $this->render_list();
    }

    private function render_notice() {
        $notice = sanitize_key( wp_unslash( $_GET['review_notice'] ?? '' ) );
        if ( $notice === 'approved' ) echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'The current translation snapshot was approved.', 'gml-translate' ) . '</p></div>';
        elseif ( $notice === 'rejected' ) echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'The current translation snapshot was rejected and the reason was recorded.', 'gml-translate' ) . '</p></div>';

        if ( $notice === 'manual_saved' ) echo '<div class="notice notice-success"><p>' . esc_html__( 'Manual translation saved. Current readiness will be evaluated; no AI task was created.', 'gml-translate' ) . '</p></div>';

        $error = sanitize_key( wp_unslash( $_GET['review_error'] ?? '' ) );
        $messages = [
            'gml_review_confirmation' => __( 'Confirm that you reviewed the current translation snapshot.', 'gml-translate' ),
            'gml_review_note' => __( 'Add a reason before rejecting this translation.', 'gml-translate' ),
            'gml_review_machine' => __( 'Resolve the current page items before review.', 'gml-translate' ),
            'gml_review_language' => __( 'Only configured local target languages can be reviewed.', 'gml-translate' ),
            'gml_review_schema' => __( 'The review database schema is unavailable.', 'gml-translate' ),
            'gml_review_snapshot' => __( 'The submitted Review snapshot was incomplete. Refresh the page and review it again.', 'gml-translate' ),
            'gml_review_conflict' => __( 'This resource or its Review decision changed after the page was loaded. Refresh and review the current snapshot before deciding.', 'gml-translate' ),
            'gml_review_storage_engine' => __( 'Human Review requires all participating database tables to use InnoDB.', 'gml-translate' ),
            'gml_review_transaction' => __( 'The review transaction could not complete. No success was recorded.', 'gml-translate' ),
            'gml_review_write' => __( 'The review decision could not be saved. No partial decision was kept.', 'gml-translate' ),
            'gml_inventory_confirmation' => __( 'Confirm the shared translation and cache effects first.', 'gml-translate' ),
            'gml_inventory_conflict' => __( 'Source or translation changed. Existing translations were kept. Refresh and review the current item.', 'gml-translate' ),
            'gml_inventory_text' => __( 'Invalid translation or source exceeds the existing Translation Memory text limit.', 'gml-translate' ),
            'gml_review_action' => __( 'Unknown review action.', 'gml-translate' ),
        ];
        if ( isset( $messages[ $error ] ) ) echo '<div class="notice notice-error"><p>' . esc_html( $messages[ $error ] ) . '</p></div>';
    }

    private function render_inventory_editor( array $summary ) {
        $hash = sanitize_key( $_GET['edit_hash'] ?? '' );
        if ( ! preg_match('/^[a-f0-9]{32}$/D', $hash) ) return;
        $snapshot = GML_Manual_Translation::inventory_snapshot( $summary['resource_key'], $hash, $summary['target_lang'] );
        echo '<section id="gml-inventory-manual"><h3>' . esc_html__( 'Manual translation from current inventory', 'gml-translate' ) . '</h3>';
        echo '<p>' . esc_html__( 'Source hash (identifier only):', 'gml-translate' ) . ' <code>' . esc_html( $hash ) . '</code></p>';
        if ( ! $snapshot || ! empty( $snapshot['tm'] ) ) {
            echo '<p>' . esc_html__( 'The current source is unavailable, a related snapshot changed, or a translation already exists. Refresh and review; no replacement is permitted here.', 'gml-translate' ) . '</p></section>';
            return;
        }
        if ( strlen( $snapshot['queue']['source_text'] ) > 65535 ) { echo '<p>' . esc_html__( 'The original text exceeds the existing Translation Memory limit. No text will be truncated or saved here.', 'gml-translate' ) . '</p></section>'; return; }
        echo '<p>' . esc_html__( 'This saves a real shared manual translation. It does not create an AI queue entry or approve the page.', 'gml-translate' ) . '</p><pre style="white-space:pre-wrap;overflow-wrap:anywhere">' . esc_html( $snapshot['queue']['source_text'] ) . '</pre><p>' . esc_html__( 'Affected resource snapshots:', 'gml-translate' ) . '</p><ul>';
        foreach ( $snapshot['resources'] as $ref ) echo '<li><code>' . esc_html( $ref['resource_key'] ) . '</code></li>';
        echo '</ul><form method="post">';
        wp_nonce_field( 'gml_resource_review_action', 'gml_resource_review_nonce' );
        foreach ( [ 'gml_resource_review_action'=>'save_inventory', 'gml_resource_key'=>$summary['resource_key'], 'gml_target_lang'=>$summary['target_lang'], 'gml_source_hash'=>$hash, 'gml_inventory_snapshot'=>GML_Manual_Translation::token( $snapshot ) ] as $name=>$value ) echo '<input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '">';
        echo '<label>' . esc_html__( 'Translation', 'gml-translate' ) . '<textarea class="large-text" name="gml_manual_text" rows="4" required maxlength="100000"></textarea></label><p><label><input type="checkbox" name="gml_shared_confirmation" value="1" required> ' . esc_html__( 'I confirm this shared translation may update the listed resources and their cache outbox. Existing translations will not be overwritten.', 'gml-translate' ) . '</label></p><button class="button button-primary">' . esc_html__( 'Save manual translation', 'gml-translate' ) . '</button></form></section>';
    }

    private function render_list() {
        $page = max( 1, (int) ( $_GET['review_page'] ?? 1 ) );
        $language = sanitize_key( wp_unslash( $_GET['review_lang'] ?? '' ) );
        $state = sanitize_key( wp_unslash( $_GET['review_state'] ?? '' ) );
        $languages = GML_Resource_Approval::get_reviewable_languages();
        if ( ! in_array( $language, $languages, true ) ) $language = '';
        if ( ! in_array( $state, GML_Resource_Approval::review_states(), true ) ) $state = '';
        $args = [ 'page' => $page, 'per_page' => self::PAGE_SIZE, 'review_state' => $state ];
        if ( $language !== '' ) $args['languages'] = [ $language ];
        $result = GML_Resource_Approval::list_resources( $args );
        $resources = [];
        foreach ( $result['rows'] as $row ) {
            $identity = GML_Resource_Identity::resolve( $row['resource_key'] );
            if ( $identity instanceof GML_Resource_Identity ) $resources[] = $identity;
        }
        $public_clusters = class_exists( 'GML_Public_Eligibility' )
            ? GML_Public_Eligibility::get_clusters_bulk( $resources, [ 'entrypoint' => 'review_list' ] )
            : [];
        ?>
        <div class="notice notice-info inline"><p>
            <?php esc_html_e( 'An approved current snapshot becomes public only while every publication check still passes. Source edits, translation changes, missing routes, noindex settings, or disabled languages revoke public eligibility automatically.', 'gml-translate' ); ?>
        </p></div>
        <div class="gml-review-heading">
            <div>
                <h2><?php esc_html_e( 'Human Review', 'gml-translate' ); ?></h2>
                <p><?php esc_html_e( 'Review one translated or explicitly source-resolved page and language at a time. Snapshot changes make the old decision stale.', 'gml-translate' ); ?></p>
            </div>
            <span><?php printf( esc_html__( '%s resource-language snapshots', 'gml-translate' ), esc_html( number_format_i18n( $result['total'] ) ) ); ?></span>
        </div>
        <form method="get" class="gml-review-filters">
            <input type="hidden" name="page" value="gml-translate">
            <input type="hidden" name="tab" value="review">
            <label><?php esc_html_e( 'Target language', 'gml-translate' ); ?>
                <select name="review_lang"><option value=""><?php esc_html_e( 'All local languages', 'gml-translate' ); ?></option>
                    <?php foreach ( $languages as $code ): ?><option value="<?php echo esc_attr( $code ); ?>" <?php selected( $language, $code ); ?>><?php echo esc_html( strtoupper( $code ) ); ?></option><?php endforeach; ?>
                </select>
            </label>
            <label><?php esc_html_e( 'Review state', 'gml-translate' ); ?>
                <select name="review_state"><option value=""><?php esc_html_e( 'All states', 'gml-translate' ); ?></option>
                    <?php foreach ( GML_Resource_Approval::review_states() as $review_state ): ?><option value="<?php echo esc_attr( $review_state ); ?>" <?php selected( $state, $review_state ); ?>><?php echo esc_html( ucwords( str_replace( '_', ' ', $review_state ) ) ); ?></option><?php endforeach; ?>
                </select>
            </label>
            <button class="button"><?php esc_html_e( 'Filter', 'gml-translate' ); ?></button>
        </form>
        <div class="gml-review-table">
            <table class="widefat striped">
                <thead><tr>
                    <th><?php esc_html_e( 'Resource', 'gml-translate' ); ?></th>
                    <th><?php esc_html_e( 'Language', 'gml-translate' ); ?></th>
                    <th><?php esc_html_e( 'Machine Readiness', 'gml-translate' ); ?></th>
                    <th><?php esc_html_e( 'Human Review', 'gml-translate' ); ?></th>
                    <th><?php esc_html_e( 'Public State', 'gml-translate' ); ?></th>
                    <th><?php esc_html_e( 'Coverage', 'gml-translate' ); ?></th>
                    <th><?php esc_html_e( 'Action', 'gml-translate' ); ?></th>
                </tr></thead>
                <tbody>
                <?php if ( ! $result['rows'] ): ?>
                    <tr><td colspan="7"><?php esc_html_e( 'No current resource manifests are available for local target languages yet.', 'gml-translate' ); ?></td></tr>
                <?php else: foreach ( $result['rows'] as $row ): ?>
                    <?php $public = $public_clusters[ $row['resource_key'] ]['languages'][ $row['target_lang'] ] ?? []; ?>
                    <tr>
                        <td><strong><?php echo esc_html( $row['resource_key'] ); ?></strong><br><small><?php echo esc_html( $row['resource_type'] ); ?></small></td>
                        <td><?php echo esc_html( strtoupper( $row['target_lang'] ) ); ?></td>
                        <td><?php $this->status_badge( $row['machine_status'] ); ?></td>
                        <td><?php $this->status_badge( $row['review_status'] ); ?></td>
                        <td><?php $this->status_badge( ! empty( $public['public_eligible'] ) ? 'public' : 'private' ); ?><br><small><?php echo esc_html( $public['reason'] ?? 'unavailable' ); ?></small></td>
                        <td><?php echo esc_html( number_format_i18n( $row['translated_count'] ) . ' / ' . number_format_i18n( $row['required_count'] ) ); ?></td>
                        <td><a class="button" href="<?php echo esc_url( $this->detail_url( $row['resource_key'], $row['target_lang'] ) ); ?>"><?php esc_html_e( 'Review', 'gml-translate' ); ?></a></td>
                    </tr>
                <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
        <?php $this->pagination( $result['page'], $result['pages'], [ 'review_lang' => $language, 'review_state' => $state ] ); ?>
        <?php
    }

    private function render_detail( $resource, $lang ) {
        $string_page = max( 1, (int) ( $_GET['string_page'] ?? 1 ) );
        $payload = GML_Resource_Approval::get_review_payload( $resource, $lang, $string_page, self::STRING_PAGE_SIZE );
        if ( is_wp_error( $payload ) ) {
            $message = $payload->get_error_code() === 'gml_review_missing_manifest'
                ? __( 'The current resource manifest is unavailable.', 'gml-translate' )
                : $payload->get_error_message();
            echo '<div class="notice notice-error inline"><p>' . esc_html( $message ) . '</p></div>';
            return;
        }
        $summary = $payload['summary'];
        $public = class_exists( 'GML_Public_Eligibility' )
            ? GML_Public_Eligibility::get_status( $summary['resource_key'], $summary['target_lang'], [ 'entrypoint' => 'review_detail' ] )
            : [];
        $inventory_diagnostics = class_exists( 'GML_Resource_Manifest_Manager' )
            && method_exists( 'GML_Resource_Manifest_Manager', 'diagnostics' )
            ? GML_Resource_Manifest_Manager::diagnostics( $summary['resource_key'] ) : [];
        $inventory_diagnostics['machine_reasons'] = $summary['machine_reasons'] ?? [];
        $health = GML_Resource_Approval::transaction_health();
        $reviewable = $summary;
        $reviewable['decision'] = 'unreviewed';
        $policies = GML_Page_Readiness_Policy::evaluate_bulk([$summary['resource_key']=>[$lang=>$reviewable]]);
        $policy = $policies[$summary['resource_key']][$lang];
        $can_decide = $health['ready'] && ($summary['machine_status'] === 'complete' || (!empty($policy['ready']) && !empty($policy['keep_source_count'])));
        if(!empty($public['snapshot_matches']) && ($public['review_status']??'')==='approved') $summary['review_status']='approved';
        ?>
        <p><a href="<?php echo esc_url( admin_url( 'admin.php?page=gml-translate&tab=review' ) ); ?>">&larr; <?php esc_html_e( 'Back to review queue', 'gml-translate' ); ?></a></p>
        <details class="gml-inventory-diagnostics">
            <summary><?php esc_html_e( 'Inventory and readiness diagnostics', 'gml-translate' ); ?></summary>
            <p><?php esc_html_e( 'Resource pending shows whether this resource is waiting in the incremental queue. It clears when a worker claims the resource. Check the manifest and machine reasons for snapshot validity.', 'gml-translate' ); ?></p>
            <pre><?php echo esc_html( wp_json_encode( $inventory_diagnostics, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) ); ?></pre>
        </details>
        <div class="gml-review-detail-header">
            <div>
                <h2><?php echo esc_html( $summary['label'] ); ?></h2>
                <code><?php echo esc_html( $summary['resource_key'] ); ?></code>
            </div>
            <div class="gml-review-status-pair">
                <span><?php esc_html_e( 'Machine', 'gml-translate' ); ?>: <?php $this->status_badge( $summary['machine_status'] ); ?></span>
                <span><?php esc_html_e( 'Review', 'gml-translate' ); ?>: <?php $this->status_badge( $summary['review_status'] ); ?></span>
                <span><?php esc_html_e( 'Public', 'gml-translate' ); ?>: <?php $this->status_badge( ! empty( $public['public_eligible'] ) ? 'public' : 'private' ); ?></span>
            </div>
        </div>
        <div class="notice notice-info inline"><p><?php echo esc_html( sprintf( __( 'Approval is bound to this exact snapshot. Current publication reason: %s. Eligible content can remain accessible while its language page is marked noindex.', 'gml-translate' ), $public['reason'] ?? 'unavailable' ) ); ?></p></div>
        <p><strong><?php esc_html_e( 'Readiness detail:', 'gml-translate' ); ?></strong> <?php echo esc_html( GML_Page_Workflow_Admin::reason_label( $public['reason'] ?? 'unknown', $public['page_readiness'] ?? [] ) ); ?></p>
        <?php if(class_exists('GML_Page_Workflow_Admin')) GML_Page_Workflow_Admin::render_status_diagnostics($public); ?>
        <dl class="gml-review-metadata">
            <div><dt><?php esc_html_e( 'Target language', 'gml-translate' ); ?></dt><dd><?php echo esc_html( strtoupper( $summary['target_lang'] ) ); ?></dd></div>
            <div><dt><?php esc_html_e( 'Coverage', 'gml-translate' ); ?></dt><dd><?php echo esc_html( number_format_i18n( $summary['translated_count'] ) . ' / ' . number_format_i18n( $summary['required_count'] ) ); ?></dd></div>
            <div><dt><?php esc_html_e( 'Critical missing', 'gml-translate' ); ?></dt><dd><?php echo esc_html( number_format_i18n( $summary['critical_missing_count'] ) ); ?></dd></div>
            <div><dt><?php esc_html_e( 'Manifest generation', 'gml-translate' ); ?></dt><dd><?php echo esc_html( number_format_i18n( $summary['manifest_generation'] ) ); ?></dd></div>
            <div><dt><?php esc_html_e( 'Global generation', 'gml-translate' ); ?></dt><dd><?php echo esc_html( number_format_i18n( $summary['global_generation'] ) ); ?></dd></div>
            <div><dt><?php esc_html_e( 'Translation generation', 'gml-translate' ); ?></dt><dd><?php echo esc_html( number_format_i18n( $summary['translation_generation'] ) ); ?></dd></div>
            <div><dt><?php esc_html_e( 'Manifest fingerprint', 'gml-translate' ); ?></dt><dd><code><?php echo esc_html( substr( $summary['manifest_fingerprint'], 0, 12 ) ); ?></code></dd></div>
            <div><dt><?php esc_html_e( 'Translation fingerprint', 'gml-translate' ); ?></dt><dd><code><?php echo esc_html( substr( $summary['translation_fingerprint'], 0, 12 ) ); ?></code></dd></div>
            <div><dt><?php esc_html_e( 'Review revision', 'gml-translate' ); ?></dt><dd><?php echo esc_html( number_format_i18n( $summary['review_revision'] ) ); ?></dd></div>
        </dl>
        <p class="gml-review-links">
            <?php if ( $summary['source_url'] ): ?><a class="button" target="_blank" rel="noopener noreferrer" href="<?php echo esc_url( $summary['source_url'] ); ?>"><?php esc_html_e( 'Open source page', 'gml-translate' ); ?></a><?php endif; ?>
            <?php if ( $summary['translated_url'] ): ?><a class="button" target="_blank" rel="noopener noreferrer" href="<?php echo esc_url( $summary['translated_url'] ); ?>"><?php esc_html_e( 'Open translated page', 'gml-translate' ); ?></a><?php endif; ?>
        </p>
        <?php $this->render_inventory_editor( $summary ); ?>
        <div class="gml-review-table">
            <table class="widefat striped">
                <thead><tr>
                    <th><?php esc_html_e( 'Context', 'gml-translate' ); ?></th>
                    <th><?php esc_html_e( 'Source Text', 'gml-translate' ); ?></th>
                    <th><?php esc_html_e( 'Translation', 'gml-translate' ); ?></th>
                    <th><?php esc_html_e( 'Status', 'gml-translate' ); ?></th>
                </tr></thead>
                <tbody>
                <?php foreach ( $payload['strings'] as $string ): ?>
                    <tr>
                        <td><?php echo esc_html( $string->context_type ); ?><?php if ( $string->critical ): ?><br><strong><?php esc_html_e( 'Critical', 'gml-translate' ); ?></strong><?php endif; ?></td>
                        <td><?php if ( $string->source_text !== '' ): ?>
                            <?php echo esc_html( $string->source_text ); ?>
                            <?php if ( $string->translated_text === null ): ?><p><a class="button" href="<?php echo esc_url( add_query_arg( [ 'page'=>'gml-translate','tab'=>'review','resource'=>$summary['resource_key'],'lang'=>$summary['target_lang'],'edit_hash'=>$string->source_hash ], admin_url( 'admin.php' ) ) . '#gml-inventory-manual' ); ?>"><?php esc_html_e( 'Enter manual translation', 'gml-translate' ); ?></a></p><?php endif; ?>
                        <?php else: ?><strong><?php esc_html_e( 'Source unavailable — authoritative inventory refresh required.', 'gml-translate' ); ?></strong><br><code><?php echo esc_html( $string->source_hash ); ?></code><?php endif; ?></td>
                        <td><?php echo $string->translated_text !== null && $string->translated_text !== '' ? esc_html( $string->translated_text ) : '<em>' . esc_html__( 'Missing', 'gml-translate' ) . '</em>'; ?></td>
                        <td><?php echo esc_html( $string->translation_status ?: __( 'Missing', 'gml-translate' ) ); ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php $this->pagination( $payload['page'], $payload['pages'], [ 'resource' => $summary['resource_key'], 'lang' => $summary['target_lang'] ], 'string_page' ); ?>

        <div class="gml-review-decision">
            <h3><?php esc_html_e( 'Record Review Decision', 'gml-translate' ); ?></h3>
            <?php if ( ! $can_decide ): ?><p class="notice notice-warning inline"><?php esc_html_e( 'Resolve the current page items before review.', 'gml-translate' ); ?></p><?php endif; ?>
            <div class="gml-review-decision-grid">
                <form method="post">
                    <?php wp_nonce_field( 'gml_resource_review_action', 'gml_resource_review_nonce' ); ?>
                    <input type="hidden" name="gml_resource_key" value="<?php echo esc_attr( $summary['resource_key'] ); ?>">
                    <input type="hidden" name="gml_target_lang" value="<?php echo esc_attr( $summary['target_lang'] ); ?>">
                    <?php $this->snapshot_fields( $summary ); ?>
                    <label><input type="checkbox" name="gml_review_confirm" value="1" required <?php disabled( ! $can_decide ); ?>> <?php esc_html_e( 'I reviewed this current source and translation snapshot.', 'gml-translate' ); ?></label>
                    <p><label><?php esc_html_e( 'Approval note (optional)', 'gml-translate' ); ?><br><textarea name="gml_review_note" rows="3" maxlength="4000"></textarea></label></p>
                    <button class="button button-primary" name="gml_resource_review_action" value="approve" <?php disabled( ! $can_decide ); ?>><?php esc_html_e( 'Approve Current Snapshot', 'gml-translate' ); ?></button>
                </form>
                <form method="post">
                    <?php wp_nonce_field( 'gml_resource_review_action', 'gml_resource_review_nonce' ); ?>
                    <input type="hidden" name="gml_resource_key" value="<?php echo esc_attr( $summary['resource_key'] ); ?>">
                    <input type="hidden" name="gml_target_lang" value="<?php echo esc_attr( $summary['target_lang'] ); ?>">
                    <?php $this->snapshot_fields( $summary ); ?>
                    <label><?php esc_html_e( 'Rejection reason', 'gml-translate' ); ?><br><textarea name="gml_review_note" rows="3" maxlength="4000" required <?php disabled( ! $can_decide ); ?>></textarea></label>
                    <p><button class="button" name="gml_resource_review_action" value="reject" <?php disabled( ! $can_decide ); ?>><?php esc_html_e( 'Reject Current Snapshot', 'gml-translate' ); ?></button></p>
                </form>
            </div>
        </div>

        <h3><?php esc_html_e( 'Review History', 'gml-translate' ); ?></h3>
        <table class="widefat striped gml-review-audit"><thead><tr>
            <th><?php esc_html_e( 'Decision', 'gml-translate' ); ?></th><th><?php esc_html_e( 'Reviewer', 'gml-translate' ); ?></th>
            <th><?php esc_html_e( 'Recorded at', 'gml-translate' ); ?></th><th><?php esc_html_e( 'Note', 'gml-translate' ); ?></th>
        </tr></thead><tbody>
        <?php if ( ! $payload['audit'] ): ?><tr><td colspan="4"><?php esc_html_e( 'No review decisions have been recorded.', 'gml-translate' ); ?></td></tr>
        <?php else: foreach ( $payload['audit'] as $event ): ?><tr>
            <td><?php $this->status_badge( $event->decision ); ?></td>
            <td><?php echo esc_html( sprintf( __( 'User #%d', 'gml-translate' ), $event->actor_user_id ) ); ?></td>
            <td><?php echo esc_html( $event->created_at ); ?></td><td><?php echo esc_html( $event->review_note ); ?></td>
        </tr><?php endforeach; endif; ?>
        </tbody></table>
        <?php
    }

    private function snapshot_fields( array $summary ) {
        $snapshot = GML_Resource_Approval::expected_snapshot( $summary );
        foreach ( $snapshot as $key => $value ) {
            echo '<input type="hidden" name="gml_expected_' . esc_attr( $key ) . '" value="' . esc_attr( (string) $value ) . '">';
        }
    }

    private function status_badge( $status ) {
        $status = sanitize_key( $status );
        $labels = [
            'complete' => __( 'Complete', 'gml-translate' ), 'incomplete' => __( 'Incomplete', 'gml-translate' ),
            'approved' => __( 'Approved', 'gml-translate' ), 'rejected' => __( 'Rejected', 'gml-translate' ),
            'unreviewed' => __( 'Unreviewed', 'gml-translate' ), 'stale' => __( 'Stale', 'gml-translate' ),
            'public' => __( 'Public', 'gml-translate' ), 'private' => __( 'Private', 'gml-translate' ),
            'blocked' => __( 'Blocked', 'gml-translate' ), 'unknown' => __( 'Unknown', 'gml-translate' ),
            'render_error' => __( 'Render Error', 'gml-translate' ), 'rebuilding' => __( 'Rebuilding', 'gml-translate' ),
        ];
        echo '<span class="gml-review-badge gml-review-badge-' . esc_attr( $status ) . '">' . esc_html( $labels[ $status ] ?? ucwords( str_replace( '_', ' ', $status ) ) ) . '</span>';
    }

    private function detail_url( $resource, $lang ) {
        return add_query_arg( [ 'page' => 'gml-translate', 'tab' => 'review', 'resource' => $resource, 'lang' => $lang ], admin_url( 'admin.php' ) );
    }

    private function pagination( $current, $total, array $extra, $page_key = 'review_page' ) {
        if ( $total < 2 ) return;
        $base_args = array_merge( [ 'page' => 'gml-translate', 'tab' => 'review', $page_key => 999999999 ], $extra );
        $base = str_replace( '999999999', '%#%', add_query_arg( $base_args, admin_url( 'admin.php' ) ) );
        $links = paginate_links( [
            'base' => $base,
            'format' => '', 'current' => $current, 'total' => $total, 'type' => 'list',
        ] );
        if ( $links ) echo '<nav class="gml-review-pagination" aria-label="' . esc_attr__( 'Review pages', 'gml-translate' ) . '">' . wp_kses_post( $links ) . '</nav>';
    }
}
