<?php
if(!defined('ABSPATH')||DB_NAME!=='gml_regression_cache_20261127')exit;
add_action('after_setup_theme',static function(){add_theme_support('title-tag');});
add_filter('pre_wp_mail','__return_false',PHP_INT_MAX);
add_action('wp_footer',static function(){
 if(($_GET['cache_fixture_info']??'')==='1')echo '<pre>'.esc_html(json_encode(['lsc'=>defined('LSCWP_V')?LSCWP_V:null,'on'=>defined('LITESPEED_ON')?LITESPEED_ON:null,'type'=>defined('LITESPEED_SERVER_TYPE')?LITESPEED_SERVER_TYPE:null,'allowed'=>defined('LITESPEED_ALLOWED'),'x_lscache'=>$_SERVER['X-LSCACHE']??null,'adapter'=>GML_LiteSpeed_Cache_Adapter::available()])).'</pre>';
});

add_action('wp_body_open',static function(){
 if(get_option('gml_cache_fixture_probe_text',false))echo '<p>'.esc_html__('Cache probe gettext fixture','cache-fixture').'</p>';
});

add_filter('pre_schedule_event',static function($pre,$event){
 if($event->hook==='gml_process_queue' && get_option('gml_cache_fixture_probe_text',false)){
  $trace=array_map(static function($r){return ['class'=>$r['class']??'','function'=>$r['function']??'','file'=>basename($r['file']??''),'line'=>$r['line']??0];},debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS));
  file_put_contents('/tmp/gml-cache-schedule-trace.json',wp_json_encode(['ua'=>$_SERVER['HTTP_USER_AGENT']??'','action'=>sanitize_key($_REQUEST['action']??''),'trace'=>$trace]));
 }
 return $pre;
},10,2);
