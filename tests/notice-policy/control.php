<?php
if(getenv('GML_DATABASE_TESTS')!=='1')exit(2);
$op=$argv[1]??'stats';if($op==='worker')define('DOING_CRON',true);if(in_array($op,['submit','verify','worker','positive-verify'],true)){$_SERVER['SERVER_SOFTWARE']='LiteSpeed';$_SERVER['LSWS_EDITION']='Openlitespeed';$_SERVER['X-LSCACHE']='on';}
require getenv('GML_TEST_WP_ROOT').'/wp-load.php';
if(DB_NAME!=='gml_regression_notice_20261201'||$wpdb->prefix!=='test_')exit(2);wp_set_current_user(1);
if($op==='seed'){
 $ids=[];foreach(['notice-a','notice-b'] as $slug){$t=wp_insert_term('Synthetic '.$slug,'product_tag',['slug'=>$slug]);if(is_wp_error($t))throw new RuntimeException($t->get_error_message());$ids[]=(int)$t['term_id'];}
 $product=new WC_Product_Simple();$product->set_name('Synthetic catalog item');$product->set_regular_price('127.45');$product->set_status('publish');$pid=$product->save();update_option('gml_notice_fixture_product',$pid);wp_set_object_terms($pid,$ids,'product_tag');
 update_option('gml_notice_fixture_terms',$ids);flush_rewrite_rules(false);
 foreach($ids as $id){$r=GML_Resource_Identity::for_term($id,'product_tag');$html=(new GML_Authoritative_Renderer())->render($r);if(is_wp_error($html))throw new RuntimeException($html->get_error_message());$nodes=(new GML_HTML_Parser())->parse($html)['nodes'];
  foreach($nodes as $n)foreach(['de','es','ru'] as $lang)$wpdb->replace($wpdb->prefix.'gml_index',['source_hash'=>$n['hash'],'source_text'=>$n['text'],'source_lang'=>'en','target_lang'=>$lang,'translated_text'=>strtoupper($lang).' '.$n['text'],'context_type'=>$n['context_type'],'status'=>'manual']);
  if(GML_Resource_Manifest_Store::save_complete($r,$nodes)!==true)throw new RuntimeException('save failed');
 }
 echo json_encode(['terms'=>$ids])."\n";
}elseif($op==='submit'){
 if(($argv[2]??'')==='fault')add_filter('pre_http_request',static function($pre,$args,$url){return (($args['body']['action']??'')==='gml_cache_dispatch' && strpos($args['body']['url']??'','/ru/')!==false)?new WP_Error('synthetic_submission_failure','synthetic only'):$pre;},10,3);
 $responses=[];foreach(GML_Page_Cache::pending_clusters(10) as $c){foreach($c['urls'] as $url){$responses[]=['url'=>$url,'result'=>GML_LiteSpeed_Cache_Adapter::consume($url,$c,[])];if(count($responses)>=5)break 2;}}
 echo json_encode(['responses'=>$responses])."\n";
}elseif($op==='edit'){
 $hash=md5('Synthetic notice and indexing fixture.');$row=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}gml_index WHERE source_hash=%s AND target_lang='de'",$hash),ARRAY_A);if(!$row)throw new RuntimeException('fixture text missing');
 $before=hash('sha256',wp_json_encode($wpdb->get_results($wpdb->prepare("SELECT * FROM {$wpdb->prefix}gml_index WHERE id<>%d ORDER BY id",$row['id']),ARRAY_A)));
 $saved=GML_Translation_Memory::update_by_id($row['id'],($argv[2]??'')==='reset'?'DE Synthetic notice and indexing fixture.':'DE Revised synthetic cached text.','manual');
 foreach(get_option('gml_notice_fixture_terms') as $id){$r=GML_Resource_Identity::for_term($id,'product_tag');$m=GML_Resource_Manifest_Store::get_by_key($r->get_key());GML_Resource_Readiness::recalculate_resources([(int)$m->id]);}
 $after=hash('sha256',wp_json_encode($wpdb->get_results($wpdb->prepare("SELECT * FROM {$wpdb->prefix}gml_index WHERE id<>%d ORDER BY id",$row['id']),ARRAY_A)));
 echo json_encode(['saved'=>$saved,'other_tm_unchanged'=>$before===$after])."\n";
}elseif($op==='worker'){
 GML_Resource_Cache_Worker::run();echo json_encode(['summary'=>get_option('gml_cache_request_notice',[]),'status'=>get_option('gml_resource_cache_worker_status',[])])."\n";
}elseif($op==='positive-prepare'){
 $id=get_option('gml_notice_positive_page');if(!$id){$id=wp_insert_post(['post_type'=>'page','post_status'=>'publish','post_name'=>'notice-positive','post_title'=>'Synthetic indexable cache sample']);update_option('gml_notice_positive_page',$id);}
 $r=GML_Resource_Identity::for_post($id);$html=(new GML_Authoritative_Renderer())->render($r);if(is_wp_error($html))throw new RuntimeException($html->get_error_message());$nodes=(new GML_HTML_Parser())->parse($html)['nodes'];
 foreach($nodes as $n)foreach(['de','es','ru'] as $lang)if(!$wpdb->get_var($wpdb->prepare("SELECT id FROM {$wpdb->prefix}gml_index WHERE source_hash=%s AND target_lang=%s",$n['hash'],$lang)))$wpdb->insert($wpdb->prefix.'gml_index',['source_hash'=>$n['hash'],'source_text'=>$n['text'],'source_lang'=>'en','target_lang'=>$lang,'translated_text'=>strtoupper($lang).' '.$n['text'],'context_type'=>$n['context_type'],'status'=>'manual']);
 $saved=GML_Resource_Manifest_Store::save_complete($r,$nodes);echo json_encode(['saved'=>$saved,'id'=>$id,'key'=>$r->get_key()])."\n";
}elseif($op==='positive-verify'){
 $id=get_option('gml_notice_positive_page');$r=GML_Resource_Identity::for_post($id);$c=null;foreach(GML_Page_Cache::pending_clusters(100) as $row)if($row['resource_key']===$r->get_key())$c=$row;if(!$c)throw new RuntimeException('positive fixture outbox missing');
 $url=$r->get_source_url();$requested=GML_LiteSpeed_Cache_Adapter::consume($url,$c,[]);$verified=GML_LiteSpeed_Cache_Adapter::consume($url,$c,['state'=>'requested','requested_at'=>time()-10]);echo json_encode(['requested'=>$requested,'verified'=>$verified,'url'=>$url])."\n";
}elseif($op==='verify'){
 $c=GML_Page_Cache::pending_clusters(10)[0];$r=GML_LiteSpeed_Cache_Adapter::consume($c['urls'][0],$c,['state'=>'requested','requested_at'=>time()-10]);echo json_encode($r)."\n";
}elseif($op==='policy-tests'){
 $ids=get_option('gml_notice_fixture_terms');$key=GML_Resource_Identity::for_term($ids[0],'product_tag');$other=GML_Resource_Identity::for_term($ids[1],'product_tag');$original=get_option('seopress_titles_option_name');$toggle=get_option('seopress_toggle');$checks=[];
 $test=static function($ok,$label)use(&$checks){$checks[]=['pass'=>(bool)$ok,'label'=>$label];if(!$ok)throw new RuntimeException($label);};
 $read=static function($r){return GML_Public_Eligibility::get_cluster($r);};
 try{
  $c=$read($key);$test(!$c['resource_indexable'],'taxonomy inherited noindex is effective without a term meta override');
  foreach(['de','es','ru'] as $lang)$test($c['languages'][$lang]['source_indexable']===false && $c['languages'][$lang]['reason']==='resource_noindex','source policy is consistent for '.$lang);
  update_option('seopress_titles_option_name',['seopress_titles_tax_titles'=>['product_cat'=>['noindex'=>'1']]]);$test($read($key)['resource_indexable'],'another taxonomy noindex does not leak into this tag');
  update_term_meta($ids[0],'_seopress_robots_index','yes');$test(!$read($key)['resource_indexable']&&$read($other)['resource_indexable'],'term override still applies only to that term');delete_term_meta($ids[0],'_seopress_robots_index');
  update_option('seopress_titles_option_name',['seopress_titles_noindex'=>'1']);$test(!$read($key)['resource_indexable']&&!$read($other)['resource_indexable'],'SEOPress global noindex applies without meta writes');
  update_option('seopress_titles_option_name',$original);$t=$toggle;$t['toggle-titles']='0';update_option('seopress_toggle',$t);$test($read($key)['resource_indexable'],'disabled SEOPress titles module does not apply stale inherited options');update_option('seopress_toggle',$toggle);
  $id=wp_insert_post(['post_type'=>'product','post_title'=>'Temporary isolated policy product','post_status'=>'publish']);$post=GML_Resource_Identity::for_post($id);$archive=GML_Resource_Identity::for_archive('product');
  update_option('seopress_titles_option_name',['seopress_titles_single_titles'=>['product'=>['noindex'=>'1']]]);$test(!$read($post)['resource_indexable'] && $read($key)['resource_indexable'],'inherited single product policy stays scoped to its post type');
  $old_post=$GLOBALS['post']??null;try{$GLOBALS['post']=get_post($id);$test($read(GML_Resource_Identity::front_page())['resource_indexable'],'default blog home cannot inherit singular policy from the ambient product query');}finally{$GLOBALS['post']=$old_post;}
  update_option('seopress_titles_option_name',['seopress_titles_archive_titles'=>['product'=>['noindex'=>'1']]]);$test(!$read($archive)['resource_indexable']&&$read($post)['resource_indexable'],'product archive policy stays separate from singular product');wp_delete_post($id,true);
 }finally{update_option('seopress_titles_option_name',$original);update_option('seopress_toggle',$toggle);delete_term_meta($ids[0],'_seopress_robots_index');}
 echo json_encode(['checks'=>$checks])."\n";
}elseif($op==='auth'){
 $expires=time()+900;$token=WP_Session_Tokens::get_instance(1)->create($expires);$cookies=[];foreach([LOGGED_IN_COOKIE=>'logged_in',AUTH_COOKIE=>'auth'] as $name=>$scheme)$cookies[]=['name'=>$name,'value'=>wp_generate_auth_cookie(1,$expires,$scheme,$token),'domain'=>'gml-notice.test','path'=>'/'];
 foreach($cookies as $cookie)if($cookie['name']===LOGGED_IN_COOKIE)$_COOKIE[LOGGED_IN_COOKIE]=$cookie['value'];
 file_put_contents('/tmp/gml-notice-auth.json',wp_json_encode(['cookies'=>$cookies,'nonce'=>wp_create_nonce('gml_notice_test'),'terms'=>get_option('gml_notice_fixture_terms')]));echo "private sessions prepared\n";
}elseif($op==='revoke'){WP_Session_Tokens::get_instance(1)->destroy_all();echo "sessions revoked\n";
}elseif($op==='clear-messages'){\LiteSpeed\Admin_Display::delete_option('messages');delete_option('gml_cache_request_notice');echo "synthetic notification observations cleared\n";
}else{
 $messages=\LiteSpeed\Admin_Display::get_option('messages',[]);if(!is_array($messages))$messages=[];
 $policy=[];foreach(get_option('gml_notice_fixture_terms',[]) as $id)$policy[$id]=GML_Public_Eligibility::get_cluster(GML_Resource_Identity::for_term($id,'product_tag'));
 echo json_encode(['version'=>GML_VERSION,'policy'=>$policy,'term_meta'=>array_map(static function($id){return get_term_meta($id,'_seopress_robots_index',true);},get_option('gml_notice_fixture_terms',[])),'seopress_titles'=>get_option('seopress_titles_option_name'),'messages'=>$messages,'summary'=>get_option('gml_cache_request_notice',[]),'tm_digest'=>hash('sha256',wp_json_encode($wpdb->get_results("SELECT * FROM {$wpdb->prefix}gml_index ORDER BY id",ARRAY_A))),'queue_count'=>(int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}gml_queue"),'paused'=>get_option('gml_translation_paused')])."\n";
}
