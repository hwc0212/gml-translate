<?php
if(!defined('ABSPATH')||DB_NAME!=='gml_regression_reliability_20261203')exit;
add_action('after_setup_theme',static function(){add_theme_support('title-tag');});
add_filter('pre_wp_mail','__return_false',PHP_INT_MAX);
function svg_proof_fixture_icons(){
 $svg='<svg class="fixture-symbols" xmlns="http://www.w3.org/2000/svg" aria-label="Fixture icons"><defs>';
 foreach(['mail','close','arrow','phone','bars'] as $icon)$svg.='<symbol id="icon-'.$icon.'"><title>Icon '.$icon.'</title><path d="M0 0L2 2"/></symbol>';
 return $svg.'</defs><use href="#icon-mail"/></svg>';
}
// Keep native wp-cron focused on the existing cache/readiness hooks in this disposable lab.
add_filter('pre_get_ready_cron_jobs',static function($pre){
 if(!wp_doing_cron())return $pre;
 $ready=[];foreach(_get_cron_array() as $time=>$hooks)if($time<=microtime(true))foreach([GML_Resource_Cache_Worker::HOOK,GML_Resource_Cache_Worker::CONTINUE_HOOK,GML_Resource_Readiness::REBUILD_HOOK,GML_Resource_Manifest_Manager::DIRTY_HOOK,GML_Resource_Backfill::HOOK] as $hook)if(isset($hooks[$hook]))$ready[$time][$hook]=$hooks[$hook];
 return $ready;
});
