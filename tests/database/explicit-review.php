<?php
/** Run against a disposable WP database and the unpacked product, never against a live site. */
if ( PHP_SAPI !== 'cli' || getenv( 'GML_DATABASE_TESTS' ) !== '1' ) exit( 2 );
require getenv( 'GML_TEST_CORE_DIR' ) . '/tests/database/bootstrap.php';
require_once ABSPATH . 'wp-admin/includes/template.php';
wp_set_current_user( 1 );
gml_db_assert( true === GML_Installer::activate(), 'review fixture installed' );
foreach ( [ 'gml_translation_paused'=>1, 'gml_ai_translation_enabled'=>1, 'gml_multilingual_enabled'=>1,
    'gml_source_lang'=>'en', 'gml_languages'=>[ [ 'code'=>'fr', 'enabled'=>true ] ], 'gml_translation_engine'=>'gemini' ] as $key=>$value ) {
    update_option( $key, $value, false );
}
GML_Gemini_API::save_api_key( 'synthetic-only', 'gemini' );
$ui = new GML_Page_Workflow_Admin();
$text = 'Select a replacement filter.';
$hash = md5( $text );
$page = GML_Resource_Identity::from_parts( 'post', 4108, '', 'page', home_url( '/fixture/' ), 'r1' );
gml_db_assert( GML_Resource_Manifest_Store::save_complete( $page, [ [ 'hash'=>$hash, 'text'=>$text, 'context_type'=>'text' ] ] ), 'inventory' );
$table = $wpdb->prefix . 'gml_queue';
$fields = [ 'source_lang'=>'en','source_hash'=>$hash,'source_text'=>$text,'target_lang'=>'fr','context_type'=>'text' ];
gml_db_assert( 1 === $wpdb->insert( $table, $fields + [ 'status'=>'failed','created_at'=>current_time( 'mysql' ),'error_message'=>'[candidate_ready] Review required.' ] ), 'queue item' );
$id = (int) $wpdb->insert_id;
gml_db_assert( GML_Translation_Memory::upsert( $fields + [ 'status'=>'manual','translated_text'=>'Choisissez un filtre de rechange.' ] ), 'manual text' );
$token = GML_Manual_Translation::token( GML_Manual_Translation::snapshot( $id ) );
$option = 'gml_translation_candidate_' . $id;
define( 'DOING_AJAX', true );
class GML_Review_Response extends RuntimeException {}
add_filter( 'wp_die_ajax_handler', static function() {
    return static function(){ throw new GML_Review_Response(); };
} );
$call = static function( $operation, $extra = [] ) use ( $id, $token, $ui ) {
    $_POST = $_REQUEST = $extra + [ 'operation'=>$operation, 'nonce'=>wp_create_nonce( 'gml_page_workflow' ), 'id'=>$id, 'snapshot'=>$token ];
    ob_start();
    try { $ui->action(); }
    catch ( GML_Review_Response $e ) { return json_decode( ob_get_clean(), true ); }
    throw new RuntimeException( 'No JSON response' );
};
$view = static function() use ( $ui ) {
    $_GET = [ 'page'=>'gml-translate','tab'=>'failures' ];
    ob_start();
    $ui->render( 'failures' );
    return ob_get_clean();
};
$reply = $call( 'ai' );
gml_db_assert( $reply['success'], 'explicit request accepted' );
$rid = $reply['data']['request_id'] ?? 'legacy';
$args = [ 'request_id'=>$rid ];
$defer = $call( 'defer' );
$defer_ok = ! $defer['success'] && $wpdb->get_var( "SELECT status FROM $table WHERE id=$id" ) === 'pending';
echo "OBS active_defer_blocked=" . (int) $defer_ok . "\n";
$waiting = $call( 'status', $args );
$proposal = 'Sélectionnez un filtre de remplacement.';
$mock = new class extends GML_Queue_Processor {
    const RUN_BATCHES = 1;
    protected function create_api() {
        return new class {
            public function translate_batch( $texts, $source, $target, $context ) {
                GML_Translation_Budget::reserve_worker_request( 100, 1024 );
                return [ 'Sélectionnez un filtre de remplacement.' ];
            }
        };
    }
};
gml_db_assert( $defer_ok && $waiting['success'] && $waiting['data']['state']==='accepted' && $waiting['data']['request_id']===$rid, 'defer preserves live explicit work and matching poll' );
$mock->process_batch();
$ok = $call( 'status', $args );
gml_db_assert( $ok['success'] && $ok['data']['state']==='candidate' && $ok['data']['candidate']===$proposal, 'poll returns proposal for its owner' );
foreach ( [ [], [ 'request_id'=>'older' ], [ 'id'=>99999 ]+$args, [ 'snapshot'=>'other' ]+$args ] as $old ) {
    $mismatch = $call( 'status', $old );
    gml_db_assert( ! $mismatch['success'] && ! isset( $mismatch['data']['candidate'] ), 'wrong request identity withheld' );
}
$html = $view();
gml_db_assert( strpos( $html, 'gml-use-proposal' ) !== false && strpos( $html, $proposal ) !== false, 'current candidate available for explicit review' );
if ( ( $argv[1] ?? '' ) === 'fixture' ) {
    $ui->assets();
    $script = wp_scripts()->get_data( 'gml-page-workflow', 'data' );
    $script = preg_replace( '/"nonce":"[^"]*"/', '"nonce":"mock"', $script );
    $script = preg_replace( '/"url":"[^"]*"/', '"url":"offline"', $script );
    $html = preg_replace( '/<details class="gml-workflow-proposal">.*?<\/details>/s', '', $html );
    echo 'FIXTURE ' . base64_encode( wp_json_encode( [ 'html'=>$html, 'i18n'=>$script, 'candidate'=>$proposal ] ) ) . "\n";
}
$original = get_option( $option );
update_option( $option, [ 'request_id'=>'later' ] + $original, false );
gml_db_assert( ! $call( 'status', $args )['success'], 'same row with a replacement proposal cannot replay' );
update_option( $option, $original, false );
gml_db_assert( $call( 'save', [ 'translation'=>'Filtre de rechange validé.' ] )['success'], 'manual save succeeds' );
gml_db_assert( ! get_option( $option ) && ! $call( 'status', $args )['success'], 'completed job cannot replay after manual save' );
update_option( $option, $original, false );
$wpdb->update( $table, [ 'status'=>'failed','error_message'=>'[candidate_ready] Stale fixture.' ], [ 'id'=>$id ] );
$stale = $view();
gml_db_assert( strpos( $stale, 'Filtre de rechange validé.' ) !== false && strpos( $stale, $proposal ) === false
    && ! $call( 'status', $args )['success'], 'stale candidate hidden on reload and poll' );
gml_db_assert( ! $call( 'save', [ 'translation'=>'Stale input' ] )['success'], 'stale manual save refused' );
wp_set_current_user( 0 );
gml_db_assert( ! $call( 'status', $args )['success'], 'no anonymous access' );
gml_db_assert( ! $GLOBALS['gml_test_http_calls'], 'offline review' );
