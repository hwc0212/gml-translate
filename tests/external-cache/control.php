<?php
if(getenv('GML_DATABASE_TESTS')!=='1')exit(2);
if(in_array($argv[1]??'',['probe-status','probe-finish'],true))$_SERVER['HTTP_USER_AGENT']='Mozilla/5.0 (compatible; GMLPublicCacheCheck/1.0)';
if(($argv[1]??'')==='consume'){$_SERVER['SERVER_SOFTWARE']='LiteSpeed';$_SERVER['LSWS_EDITION']='Openlitespeed';$_SERVER['X-LSCACHE']='on';}
require getenv('GML_TEST_WP_ROOT').'/wp-load.php';
if(DB_NAME!=='gml_regression_cache_20261127'||$wpdb->prefix!=='test_')exit(2);
wp_set_current_user(1);
$op=$argv[1]??'status';$ids=get_option('gml_cache_fixture_ids',[]);
if($op==='seed'){
 $parser=new GML_HTML_Parser();$renderer=new GML_Authoritative_Renderer();$resources=[];
 foreach($ids as $id){
  $r=GML_Resource_Identity::for_post($id);$html=$renderer->render($r);
  if(is_wp_error($html))throw new RuntimeException($html->get_error_message());
  $parsed=$parser->parse($html);
  foreach($parsed['nodes'] as $n)foreach(['de','fr'] as $lang){
   $wpdb->replace($wpdb->prefix.'gml_index',['source_hash'=>$n['hash'],'source_text'=>$n['text'],'source_lang'=>'en','target_lang'=>$lang,'translated_text'=>strtoupper($lang).' '.$n['text'],'context_type'=>$n['context_type'],'status'=>'manual']);
  }
  $saved=GML_Resource_Manifest_Store::save_complete($r,$parsed['nodes']);if($saved!==true)throw new RuntimeException('manifest failed');
  $resources[]=$r->get_key();
 }
 echo json_encode(['seeded'=>$resources,'policy'=>GML_Public_Eligibility::get_status(GML_Resource_Identity::for_post($ids[0]),'de')])."\n";
}elseif($op==='edit'){
 $hash=md5('Technical motor description');$text=$argv[2]??'DE Updated motor details';
 $row=$wpdb->get_row($wpdb->prepare("SELECT id FROM {$wpdb->prefix}gml_index WHERE source_hash=%s AND source_lang='en' AND target_lang='de'",$hash));
 $result=$row?GML_Translation_Memory::update_by_id($row->id,$text,'manual'):false;
 echo json_encode(['edit_result'=>$result,'wake'=>wp_next_scheduled(GML_Resource_Cache_Worker::CONTINUE_HOOK),'pending'=>GML_Page_Cache::pending_clusters()])."\n";
}elseif($op==='review'){
 $r=GML_Resource_Identity::for_post($ids[0]);$status=GML_Resource_Approval::get_status($r,'de');$expected=GML_Resource_Approval::expected_snapshot($status);
 $result=($argv[2]??'')==='reject'?GML_Resource_Approval::reject($r,'de',1,'Synthetic quality decision',$expected):GML_Resource_Approval::approve($r,'de',1,'Synthetic restored approval',$expected);
 if(is_wp_error($result))throw new RuntimeException($result->get_error_message());
 echo json_encode(['decision'=>$argv[2],'saved'=>$result,'status'=>GML_Public_Eligibility::get_status($r,'de')])."\n";
}elseif($op==='missing'){
 $hash=md5('Technical motor description');
 $row=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}gml_index WHERE source_hash=%s AND target_lang='de'",$hash),ARRAY_A);
 if($row){update_option('gml_cache_fixture_restore',$row);$result=GML_Translation_Memory::delete_by_id($row['id'],GML_Translation_Memory::edit_token($row));}else{$result=false;}
 echo json_encode(['removed'=>$result])."\n";
}elseif($op==='restore'){
 $row=get_option('gml_cache_fixture_restore');unset($row['id']);echo json_encode(['restored'=>GML_Translation_Memory::upsert($row)])."\n";
}elseif($op==='source-index'){
 update_option('blog_public',($argv[2]??'')==='off'?0:1);
 foreach($ids as $id){$r=GML_Resource_Identity::for_post($id);$result=(new GML_Resource_Manifest_Discovery())->discover($r);if(is_wp_error($result))throw new RuntimeException($result->get_error_message());}
 echo json_encode(['source_public'=>get_option('blog_public')])."\n";
}elseif($op==='legacy-edit'){
 $row=$wpdb->get_row($wpdb->prepare("SELECT id FROM {$wpdb->prefix}gml_index WHERE source_hash=%s AND source_lang='en' AND target_lang='de'",md5('Technical motor description')));
 $saved=GML_Translation_Memory::update_by_id($row->id,'DE Legacy host update','manual');
 $written=GML_Resource_Readiness::recalculate_resources(array_map('intval',$wpdb->get_col('SELECT id FROM '.GML_Resource_Manifest_Store::manifest_table())));
 echo json_encode(['version'=>GML_VERSION,'saved'=>$saved,'readiness_rows'=>$written])."\n";
}elseif($op==='recalc'){
 echo json_encode(['written'=>GML_Resource_Readiness::run_rebuild_batch()])."\n";
}elseif($op==='due'){
 // Dispatch through native wp-cron.php so LS purge headers reach the real server.
 foreach(_get_cron_array() as $when=>$hooks)foreach($hooks as $hook=>$events)foreach($events as $event)wp_unschedule_event($when,$hook,$event['args']);
 wp_schedule_single_event(time()-2,GML_Resource_Cache_Worker::CONTINUE_HOOK);
 // Time travel is confined to derived fixture retry state, never product logic.
 foreach(GML_Page_Cache::pending_clusters(100) as $c){$cursor=GML_Resource_Cache_Worker::cursor($c['resource_id']);if($cursor){$cursor['next_due']=0;update_option(GML_Resource_Cache_Worker::CURSOR_PREFIX.$c['resource_id'],$cursor,false);}}
 echo "scheduled native cache-only Cron fixture\n";
}elseif($op==='probe-create'){
 if(GML_Translation_State::ai_available())throw new RuntimeException('Fixture creation must happen before enabling synthetic AI');
 wp_clear_scheduled_hook(GML_Queue_Processor::CRON_HOOK);wp_clear_scheduled_hook(GML_Queue_Processor::CONTINUE_HOOK);
 if(is_file('/tmp/gml-cache-schedule-trace.json'))unlink('/tmp/gml-cache-schedule-trace.json');
 $post=wp_insert_post(['post_title'=>'Public probe untranslated fixture','post_name'=>'public-probe-miss','post_type'=>'page','post_status'=>'publish','post_content'=>'<p>Probe untranslated content</p>']);update_option('gml_cache_fixture_probe_id',$post);
 echo json_encode(['created'=>$post,'ai_available'=>GML_Translation_State::ai_available()])."\n";
}elseif($op==='probe-config'){
 $old=[];foreach(['gml_ai_translation_enabled','gml_translation_engine','gml_api_key_encrypted','gml_translation_paused'] as $key)$old[$key]=get_option($key);
 update_option('gml_cache_fixture_probe_options',$old);update_option('gml_ai_translation_enabled',true);update_option('gml_translation_engine','gemini');update_option('gml_api_key_encrypted','AIzaCacheOnlySyntheticFixture');update_option('gml_translation_paused',false);update_option('gml_cache_fixture_probe_text',true);
 if(!get_option('gml_cache_fixture_probe_id'))throw new RuntimeException('Create synthetic fixture first');
 echo json_encode(['ai_available'=>GML_Translation_State::ai_available(),'queue'=>(int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}gml_queue"),'next_ai'=>wp_next_scheduled(GML_Queue_Processor::CRON_HOOK)])."\n";
}elseif($op==='probe-status'){
 echo json_encode(['ai_available'=>GML_Translation_State::ai_available(),'queue'=>(int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}gml_queue"),'next_ai'=>wp_next_scheduled(GML_Queue_Processor::CRON_HOOK)])."\n";
}elseif($op==='probe-finish'){
 foreach(get_option('gml_cache_fixture_probe_options',[]) as $key=>$value)update_option($key,$value);
 delete_option('gml_cache_fixture_probe_text');$id=get_option('gml_cache_fixture_probe_id');if($id && get_post_field('post_name',$id)==='public-probe-miss')wp_delete_post($id,true);
 echo "restored synthetic provider settings\n";
}elseif($op==='rename'){
 wp_update_post(['ID'=>$ids[0],'post_name'=>$argv[2]??'fixture-one-new']);
 $r=GML_Resource_Identity::for_post($ids[0]);$saved=(new GML_Resource_Manifest_Discovery())->discover($r);
 if(is_wp_error($saved))throw new RuntimeException($saved->get_error_message());
 echo json_encode(['url'=>$r->get_source_url(),'saved'=>$saved])."\n";
}elseif($op==='languages'){
 $codes=($argv[2]??'')==='remove-fr'?['de']:['de','fr'];
 update_option('gml_languages',array_map(static function($l){return ['code'=>$l,'enabled'=>true,'paused'=>false];},$codes));
 $table=GML_Resource_Manifest_Store::manifest_table();
 GML_Resource_Readiness::recalculate_resources(array_map('intval',$wpdb->get_col("SELECT id FROM $table")));
 echo json_encode(['languages'=>$codes])."\n";
}elseif($op==='visibility'){
 wp_update_post(['ID'=>$ids[1],'post_status'=>($argv[2]??'')==='draft'?'draft':'publish']);
 $key='post:page:'.$ids[1];
 if(($argv[2]??'')==='draft')$saved=GML_Resource_Manifest_Store::exclude_retired_key($key);
 else $saved=(new GML_Resource_Manifest_Discovery())->discover($key);
 if(is_wp_error($saved))throw new RuntimeException($saved->get_error_message());
 echo json_encode(['saved'=>$saved])."\n";
}elseif($op==='auth'){
 $sessions=[];foreach(['admin'=>1,'subscriber'=>(wp_insert_user(['user_login'=>'cache-reader-'.wp_rand(),'user_pass'=>wp_generate_password(32),'role'=>'subscriber']))] as $role=>$id){
  $expires=time()+900;$token=WP_Session_Tokens::get_instance($id)->create($expires);
  $sessions[$role]=[['name'=>LOGGED_IN_COOKIE,'value'=>wp_generate_auth_cookie($id,$expires,'logged_in',$token),'domain'=>'gml-cache.test','path'=>'/'],['name'=>AUTH_COOKIE,'value'=>wp_generate_auth_cookie($id,$expires,'auth',$token),'domain'=>'gml-cache.test','path'=>'/']];
 }
 file_put_contents('/tmp/gml-cache-browser-auth.json',wp_json_encode($sessions));echo "synthetic sessions prepared privately\n";
}elseif($op==='consume'){
 $c=GML_Page_Cache::pending_clusters(1)[0];$previous=['state'=>'requested','requested_at'=>time()];
 try{echo json_encode(GML_LiteSpeed_Cache_Adapter::consume($c['urls'][0],$c,$previous))."\n";}catch(Throwable $e){echo get_class($e).': '.$e->getMessage().' in '.$e->getFile().':'.$e->getLine()."\n";}
}else{
 echo json_encode(['diagnostics'=>GML_Resource_Cache_Worker::diagnostics(),'tm_hash'=>hash('sha256',wp_json_encode($wpdb->get_results("SELECT source_hash,target_lang,translated_text,status FROM {$wpdb->prefix}gml_index ORDER BY source_hash,target_lang",ARRAY_A))),'queue'=>(int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}gml_queue"),'lsc_options'=>get_option('litespeed.conf',[])])."\n";
}
