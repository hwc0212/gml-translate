<?php
if(getenv('GML_DATABASE_TESTS')!=='1')exit(2);
$op=$argv[1]??'status';
if($op==='worker'){define('DOING_CRON',true);$_SERVER['SERVER_SOFTWARE']='LiteSpeed';$_SERVER['LSWS_EDITION']='Openlitespeed';$_SERVER['X-LSCACHE']='on';}
require getenv('GML_TEST_WP_ROOT').'/wp-load.php';
if(DB_NAME!=='gml_regression_reliability_20261203'||$wpdb->prefix!=='test_')exit(2);
$ids=get_option('gml_svg_fixture_pages',[]);wp_set_current_user(1);
if($op==='seed'){
 foreach($ids as $role=>$id){$r=$role==='home'?GML_Resource_Identity::front_page():GML_Resource_Identity::for_post($id);$html=(new GML_Authoritative_Renderer())->render($r);if(is_wp_error($html))throw new RuntimeException($html->get_error_message());$nodes=(new GML_HTML_Parser())->parse($html)['nodes'];
  foreach($nodes as $n)foreach(['de','fr','es','it','ru'] as $lang)if(!$wpdb->get_var($wpdb->prepare("SELECT id FROM {$wpdb->prefix}gml_index WHERE source_hash=%s AND target_lang=%s",$n['hash'],$lang)))$wpdb->insert($wpdb->prefix.'gml_index',['source_hash'=>$n['hash'],'source_text'=>$n['text'],'source_lang'=>'en','target_lang'=>$lang,'translated_text'=>strtoupper($lang).' '.$n['text'],'context_type'=>$n['context_type'],'status'=>'manual']);
  if(GML_Resource_Manifest_Store::save_complete($r,$nodes)!==true)throw new RuntimeException('manifest save failed');
 }
 echo "synthetic inventory and manual translations seeded\n";
}elseif($op==='due'){
 // Deterministic queue-upgrade phase only; natural save phase never calls this.
 wp_clear_scheduled_hook(GML_Resource_Cache_Worker::CONTINUE_HOOK);wp_schedule_single_event(time()-2,GML_Resource_Cache_Worker::CONTINUE_HOOK);
 foreach(GML_Page_Cache::pending_clusters(100) as $plan){$c=GML_Resource_Cache_Worker::cursor($plan['resource_id']);if($c){$c['next_due']=0;update_option(GML_Resource_Cache_Worker::CURSOR_PREFIX.$plan['resource_id'],$c,false);}}
 echo "existing cache hook due in isolated timing fixture\n";
}elseif($op==='terminal'){
 $r=GML_Resource_Identity::for_post($ids['contact']);$m=GML_Resource_Manifest_Store::get_by_key($r->get_key());$c=GML_Resource_Cache_Worker::cursor($m->id);if(!$c)throw new RuntimeException('old cursor required');$c['state']='failed';$c['next_due']=null;foreach($c['providers'] as &$row){$row['state']='failed';$row['attempts']=6;$row['next_due']=null;}unset($row);update_option(GML_Resource_Cache_Worker::CURSOR_PREFIX.$m->id,$c,false);echo "one old terminal state simulated in test data only\n";
}elseif($op==='edit'){
 $row=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}gml_index WHERE source_hash=%s AND target_lang='de'",md5('Synthetic home cache body.')),ARRAY_A);if(!$row)throw new RuntimeException('missing fixture translation');
 $digest=static function()use($wpdb,$row){return hash('sha256',wp_json_encode($wpdb->get_results($wpdb->prepare("SELECT * FROM {$wpdb->prefix}gml_index WHERE id<>%d ORDER BY id",$row['id']),ARRAY_A)));};$before=$digest();$saved=GML_Translation_Memory::update_by_id($row['id'],($argv[2]??'')==='reset'?'DE Synthetic home cache body.':'DE Revised synthetic home body.','manual');
 echo json_encode(['saved'=>$saved,'other_tm_unchanged'=>$before===$digest(),'wake'=>wp_next_scheduled(GML_Resource_Cache_Worker::CONTINUE_HOOK),'now'=>time()])."\n";
}elseif($op==='template'){
 set_theme_mod('gml_synthetic_style',true);
 echo json_encode(['global'=>GML_Resource_Manifest_Manager::global_generation(),'wake'=>wp_next_scheduled(GML_Resource_Cache_Worker::CONTINUE_HOOK),'backfill'=>GML_Resource_Backfill::state()])."\n";
}elseif($op==='worker'){
 GML_Resource_Cache_Worker::run();echo json_encode(get_option('gml_resource_cache_worker_status'))."\n";
}elseif($op==='busy'){
 echo (get_option(GML_Resource_Cache_Worker::LOCK,'')||get_transient('doing_cron'))?'busy':'idle';
}elseif($op==='auth'){
 $token=WP_Session_Tokens::get_instance(1)->create(time()+900);$cookies=[];foreach([LOGGED_IN_COOKIE=>'logged_in',AUTH_COOKIE=>'auth'] as $name=>$scheme)$cookies[]=['name'=>$name,'value'=>wp_generate_auth_cookie(1,time()+900,$scheme,$token),'domain'=>'gml-reliability.test','path'=>'/'];file_put_contents('/tmp/gml-reliability-auth.json',wp_json_encode($cookies));echo "private fixture session prepared\n";
}elseif($op==='revoke'){WP_Session_Tokens::get_instance(1)->destroy_all();echo "fixture sessions revoked\n";
}else{
 $resources=[];foreach($ids as $role=>$id){$r=$role==='home'?GML_Resource_Identity::front_page():GML_Resource_Identity::for_post($id);$m=GML_Resource_Manifest_Store::get_by_key($r->get_key());$resources[$role]=['key'=>$r->get_key(),'id'=>$m?(int)$m->id:0,'cluster'=>GML_Public_Eligibility::get_cluster($r)];}
 echo json_encode(['version'=>GML_VERSION,'resources'=>$resources,'cache'=>GML_Resource_Cache_Worker::diagnostics(),'tm_digest'=>hash('sha256',wp_json_encode($wpdb->get_results("SELECT * FROM {$wpdb->prefix}gml_index ORDER BY id",ARRAY_A))),'queue_count'=>(int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}gml_queue"),'paused'=>(bool)get_option('gml_translation_paused'),'ai_enabled'=>GML_Translation_State::ai_translation_enabled(),'next_cache'=>wp_next_scheduled(GML_Resource_Cache_Worker::CONTINUE_HOOK),'schema'=>get_option('gml_db_version')])."\n";
}
