<?php
/** Test theme instrumentation; never packaged or loaded by a production site. */
if(getenv('GML_DATABASE_TESTS')!=='1'||DB_NAME!=='gml_regression_cpt_20261127')exit;
add_filter('pre_wp_mail','__return_false',PHP_INT_MAX);
add_filter('pre_http_request',static function($pre,$args,$url){return parse_url($url,PHP_URL_HOST)==='gml-cpt.test'?$pre:new WP_Error('cpt_external_network_blocked');},PHP_INT_MAX,3);
add_filter('action_scheduler_allow_async_request_runner','__return_false',PHP_INT_MAX);
add_action('after_setup_theme',static function(){add_theme_support('woocommerce');});
add_action('init',static function(){
 register_post_type('fixture_device',['public'=>true,'query_var'=>'device','has_archive'=>'devices','rewrite'=>['slug'=>'device'],'supports'=>['title','editor']]);
 register_post_type('fixture_hidden',['public'=>false,'publicly_queryable'=>false,'query_var'=>'hidden_device','rewrite'=>['slug'=>'hidden-device']]);
 register_post_type('fixture_no_query',['public'=>false,'publicly_queryable'=>false,'query_var'=>false,'rewrite'=>['slug'=>'no-query-device']]);
 register_taxonomy('fixture_sector','fixture_device',['public'=>true,'query_var'=>'sector','rewrite'=>['slug'=>'sector']]);
},1);
add_filter('loop_shop_per_page',static function(){return 2;},99);
add_action('request',static function($vars){
 $path=$vars['gml_path']??'';
 $GLOBALS['cpt_trace']=['uri'=>preg_replace('/preview_nonce=[^&]+/','preview_nonce=REDACTED',$_SERVER['REQUEST_URI']??''),'user'=>(int)get_current_user_id(),'before'=>$vars,'source_url_to_postid'=>$path!==''?url_to_postid(home_url('/'.trim($path,'/').'/')):null,'rewrite_candidates'=>[]];
 if($path!=='')foreach((array)$GLOBALS['wp_rewrite']->wp_rewrite_rules() as $pattern=>$query){
  if(strpos($query,'gml_lang=')!==false)continue;
  if(preg_match('#^'.$pattern.'#',trim($path,'/'),$matches)||preg_match('#^'.$pattern.'#',urldecode(trim($path,'/')),$matches)){
   $GLOBALS['cpt_trace']['rewrite_candidates'][]=['pattern'=>$pattern,'query'=>$query,'captures'=>$matches];
   if(count($GLOBALS['cpt_trace']['rewrite_candidates'])>=5)break;
  }
 }
 return $vars;
},9);
add_filter('request',static function($vars){$GLOBALS['cpt_trace']['after_gml']=$vars;return $vars;},11);
add_filter('request',static function($vars){$GLOBALS['cpt_trace']['after_all_request_filters']=$vars;return $vars;},PHP_INT_MAX);
add_action('wp',static function(){
 global $wp_query;
 $public=GML_Resource_Identity::current_public();$r=$public;
 $GLOBALS['cpt_trace']+=['flags'=>['home'=>is_home(),'front'=>is_front_page(),'singular'=>is_singular(),'archive'=>is_archive(),'tax'=>is_tax(),'404'=>is_404(),'feed'=>is_feed(),'preview'=>is_preview()],'query_vars'=>$wp_query->query_vars,'ids'=>array_map(static function($p){return (int)$p->ID;},$wp_query->posts),'resource'=>$r?$r->get_key():null,'public_resource'=>$public?$public->get_key():null,'queried_id'=>get_queried_object_id()];
 $lang=GML_URL_Helper::detect_language($_SERVER['REQUEST_URI']??'/',['es','de','ru']);
 if($lang){
  $key=GML_Page_Cache::key($lang);$GLOBALS['cpt_trace']['cache_key']=$key;$GLOBALS['cpt_trace']['cache_present_before_output']=get_transient($key)!==false;
  add_filter('transient_'.$key,static function($value){$GLOBALS['cpt_trace']['core_cache_reads'][]=$value!==false;return $value;});
  add_filter('pre_set_transient_'.$key,static function($value){$GLOBALS['cpt_trace']['core_cache_writes']=($GLOBALS['cpt_trace']['core_cache_writes']??0)+1;return $value;});
 }
},PHP_INT_MAX);
register_shutdown_function(static function(){
 if(PHP_SAPI==='cli')return;
 $dir=ABSPATH.'cpt-evidence';if(!is_dir($dir))mkdir($dir);
 $data=$GLOBALS['cpt_trace']??[];$data['status']=http_response_code();$data['headers']=headers_list();$data['at_utc']=gmdate('c');
 file_put_contents($dir.'/requests.jsonl',wp_json_encode($data)."\n",FILE_APPEND|LOCK_EX);
});

// Explicit test-only control to exercise GML storage without its preference cookie.
add_action('wp_loaded',static function(){
 if(!get_option('cpt_fixture_cache_probe',false))return;
 global $wp_filter;
 foreach(($wp_filter['template_redirect']->callbacks[0]??[]) as $entry){
  $cb=$entry['function'];
  if(is_array($cb)&&$cb[0] instanceof GML_Language_Detector && $cb[1]==='set_language_cookie')remove_action('template_redirect',$cb,0);
 }
});

add_action('wp_enqueue_scripts',static function(){wp_enqueue_style('cpt-fixture',get_stylesheet_uri(),[],'fixture-2');});
