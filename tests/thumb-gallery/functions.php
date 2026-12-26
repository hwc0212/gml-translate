<?php
if(!defined('ABSPATH')||DB_NAME!=='gml_regression_thumb_20261207')exit;
add_action('after_setup_theme',static function(){add_theme_support('title-tag');add_theme_support('woocommerce');foreach(['zoom','lightbox','slider'] as $f)add_theme_support('wc-product-gallery-'.$f);});
add_filter('pre_wp_mail','__return_false',PHP_INT_MAX);add_filter('woocommerce_allow_tracking','__return_false');
add_filter('woocommerce_single_product_carousel_options',static function($opts){$opts['animationSpeed']=100;$opts['slideshow']=false;return $opts;});
// Only normal existing GML cache/readiness tasks can run in this lab.
add_filter('pre_get_ready_cron_jobs',static function($pre){if(!wp_doing_cron())return $pre;$out=[];foreach(_get_cron_array() as $t=>$hooks)if($t<=microtime(true))foreach([GML_Resource_Cache_Worker::HOOK,GML_Resource_Cache_Worker::CONTINUE_HOOK,GML_Resource_Readiness::REBUILD_HOOK] as $hook)if(isset($hooks[$hook]))$out[$t][$hook]=$hooks[$hook];return $out;});
// Fixture-only passive observation of the existing transient read. A cached LS
// response may replay this header; only an LS MISS establishes a fresh PHP read.
add_action('template_redirect',static function(){
 if(is_admin()||is_user_logged_in()||!class_exists('GML_Page_Cache'))return;
 $lang=GML_URL_Helper::detect_language(GML_URL_Helper::strip_home_path($_SERVER['REQUEST_URI']??'/'),['en','es','de','ru'])?:'en';
 if($lang==='en')return;
 $key=GML_Page_Cache::key($lang);
 add_filter('pre_transient_'.$key,static function($v){
  $unsafe=[];foreach(headers_list() as $h)if(preg_match('/^set-cookie\s*:/i',$h)||preg_match('/^cache-control\s*:.*(?:private|no-store|no-cache)/i',$h))$unsafe[]=strtok($h,':');
  header('X-GML-Lab-Guard: unsafe_headers='.implode(',',$unsafe));header('X-GML-Lab-Cache: miss');return $v;
 });
 add_filter('transient_'.$key,static function($v){header('X-GML-Lab-Cache: '.($v===false?'miss':'hit'));return $v;});
},0);


// This deliberately minimal test theme owns its complete document template.

add_theme_support('woocommerce');
add_action('template_redirect',static function(){
 header('X-GML-Lab-Theme: gallery-layout-v3');
 if(function_exists('is_product')&&is_product()){include get_stylesheet_directory().'/index.php';exit;}
},20);


add_filter('gml_resource_cache_can_store',static function($allowed){header('X-GML-Lab-Store: '.($allowed?'allowed':'blocked'));return $allowed;},PHP_INT_MAX);
