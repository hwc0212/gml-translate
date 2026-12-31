<?php
require '/work/gml-translation-core/tests/database/manual-publish/common.php';
require '/work/gml-translation-core/tests/database/manual-publish/setup.php';
if ( GML_VERSION !== '2.11.2-rc.23-local.3' ) throw new RuntimeException( 'Need the actual old package.' );
$key = GML_Resource_Identity::for_post( $id )->get_key();
$wpdb->insert( $q, [ 'source_hash' => md5( OLD_SOURCE ), 'source_text' => OLD_SOURCE, 'source_lang' => 'en', 'target_lang' => 'de', 'context_type' => 'text', 'status' => 'pending', 'priority' => 1000, 'attempts' => 0, 'created_at' => current_time( 'mysql' ) ] ); $qid = (int) $wpdb->insert_id;
if ( GML_Manual_Translation::pending_id() !== 0 ) throw new RuntimeException( 'Expected warm missing job.' );
$preview = GML_Manual_Publish::preview( [ $key ], NEW_SOURCE, [ 'fr' => FRENCH_MANUAL ], 'text', 'full_page' );
$env = getenv(); $env['GML_TEST_NO_ACTIVATE'] = '1'; $pipes = [];
$process = proc_open( [ PHP_BINARY, '/work/gml-translation-core/tests/database/manual-publish/review.php', 'child-request', (string) $qid ], [ 1 => [ 'file', '/barriers/local3-child.out', 'w' ], 2 => [ 'file', '/barriers/local3-child.err', 'w' ] ], $pipes, null, $env );
if ( ! is_resource( $process ) || proc_close( $process ) !== 0 || json_decode( file_get_contents( '/barriers/child.json' ), true )['error'] !== null ) throw new RuntimeException( 'Native child request failed.' );
$saved = GML_Manual_Publish::prepare( [ $key ], NEW_SOURCE, [ 'fr' => FRENCH_MANUAL ], 'text', $preview['token'], 'full_page' );
if ( is_wp_error( $saved ) ) throw new RuntimeException( 'Old race did not reproduce.' );
$state = GML_Manual_Publish::state(); $job = GML_Manual_Translation::job();
if ( $job['state'] !== 'accepted' || ! is_array( $state ) ) throw new RuntimeException( 'Expected actual conflicting old state.' );
file_put_contents( '/evidence/local3-before.json', json_encode( [ 'guard' => $state, 'job' => $job, 'id' => $id, 'control' => $control, 'qid' => $qid, 'body' => get_post_field( 'post_content', $id ), 'tm' => $wpdb->get_results( "SELECT * FROM $tm ORDER BY id", ARRAY_A ), 'flags' => flags_storage_path(), 'queue' => $wpdb->get_results( "SELECT * FROM $q ORDER BY id", ARRAY_A ) ] ) );
echo json_encode( [ 'old_package' => GML_VERSION, 'native_racing_job_accepted' => true, 'guard_created_before_source_publication' => true, 'provider_http' => $GLOBALS['gml_test_http_calls'] ] ) . "\n";
