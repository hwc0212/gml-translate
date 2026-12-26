<?php
require '/work/gml-translation-core/tests/database/manual-publish/common.php';
$before = json_decode( file_get_contents( '/evidence/local3-before.json' ), true );
$tm = $wpdb->prefix . 'gml_index'; $q = $wpdb->prefix . 'gml_queue';
if ( GML_VERSION !== '2.11.2-rc.23-local.4' || GML_Manual_Publish::state() !== $before['guard'] || GML_Manual_Translation::job() !== $before['job'] || get_post_field( 'post_content', $before['id'] ) !== $before['body'] || $wpdb->get_results( "SELECT * FROM $tm ORDER BY id", ARRAY_A ) !== $before['tm'] || flags_storage_path() !== $before['flags'] || $wpdb->get_results( "SELECT * FROM $q ORDER BY id", ARRAY_A ) !== $before['queue'] ) throw new RuntimeException( 'Upgrade changed protected business state.' );
$review = GML_Manual_Publish::review(); $blocked = GML_Manual_Publish::finish( $review['token'] );
if ( ! is_wp_error( $blocked ) || $blocked->get_error_code() !== 'gml_manual_busy' ) throw new RuntimeException( 'Accepted work was not respected.' );
( new Path_Worker() )->process_batch(); $job = GML_Manual_Translation::job();
if ( $job['state'] !== 'failed' || $job['error'] !== 'manual_publish_protected' || $GLOBALS['calls'] !== [] || GML_Manual_Publish::state() !== $before['guard'] || $wpdb->get_results( "SELECT * FROM $q ORDER BY id", ARRAY_A ) !== $before['queue'] ) throw new RuntimeException( 'Old overlap did not recover locally and preserve its queue/guard.' );
frontend_path( $before['control'], [ 'fr' ] ); ( new Path_Worker() )->process_batch();
if ( count( $GLOBALS['calls'] ) !== 1 || array_intersect( $GLOBALS['calls'][0]['hashes'], GML_Manual_Publish::protected_hashes( $before['guard'] ) ) ) throw new RuntimeException( 'Unrelated work did not progress independently.' );
$review = GML_Manual_Publish::review(); $cron = _get_cron_array();
if ( GML_Manual_Publish::finish( $review['token'] ) !== true || _get_cron_array() !== $cron ) throw new RuntimeException( 'Safe unused cancellation failed or scheduled work.' );
$GLOBALS['calls'] = []; ( new Path_Worker() )->process_batch();
if ( $GLOBALS['calls'] !== [] || tm_path( md5( NEW_SOURCE ) )['translated_text'] !== FRENCH_MANUAL || flags_storage_path() !== $before['flags'] || $GLOBALS['gml_test_http_calls'] !== 0 ) throw new RuntimeException( 'Late callback changed human text or spent on old work.' );
echo json_encode( [ 'upgrade_from_actual_local3_preserved_all_data' => true, 'active_full_page_guard_unchanged' => true, 'accepted_job_rejected_locally_by_existing_worker' => true, 'queue_attempts_priority_preserved' => true, 'unrelated_mock_control_progressed' => true, 'native_finish_safe' => true, 'late_callback_provider_calls' => 0, 'real_http' => 0 ] ) . "\n";
