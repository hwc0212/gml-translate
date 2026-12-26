<?php
if(getenv('GML_DATABASE_TESTS')!=='1')exit(2);
require getenv('GML_TEST_WP_ROOT').'/wp-load.php';
if(DB_NAME!=='gml_regression_cpt_20261127'||$wpdb->prefix!=='test_')exit(2);
$mode=$argv[1]??'';
if($mode==='cache-on'){update_option('cpt_fixture_cache_probe',true);echo "OK isolated preference-cookie hook held for cache probe\n";exit;}
if($mode==='cache-off'){delete_option('cpt_fixture_cache_probe');echo "OK normal cookie hook restored\n";exit;}
if($mode==='reset-valid-fixture-html'){
 foreach(['en','es','de','ru'] as $lang)foreach(['/product/test-published/','/blog/','/product-category/equipment/page/2/'] as $base){
  $path=($lang==='en'?'':'/'.$lang).$base;delete_transient(GML_Page_Cache::key($lang,$path));
 }
 echo "OK only valid fixture HTML keys reset after test-theme stylesheet change\n";exit;
}
if($mode==='finish-fixture'){
 if(!get_option('cpt_no_query_id'))update_option('cpt_no_query_id',wp_insert_post(['post_type'=>'fixture_no_query','post_status'=>'publish','post_name'=>'hidden-explicit','post_title'=>'SECRET nonpublic CPT','post_content'=>'SECRET nonpublic type detail.']));
 flush_rewrite_rules(false);echo "OK explicit isolated fixture registration refresh\n";exit;
}
if($mode==='snapshot'){
 $hashes=[];
 foreach(['posts','postmeta','gml_index','gml_queue','gml_resource_manifests','gml_resource_strings','gml_resource_readiness'] as $table){
  $columns=$wpdb->get_col("SHOW COLUMNS FROM {$wpdb->prefix}$table");$sort=in_array('id',$columns,true)?'id':(in_array('ID',$columns,true)?'ID':$columns[0]);
  $rows=$wpdb->get_results("SELECT * FROM {$wpdb->prefix}$table ORDER BY `$sort`",ARRAY_A);$hashes[$table]=hash('sha256',serialize($rows));
 }
 $options=[];foreach(['rewrite_rules','gml_page_cache_generation','gml_languages','gml_translation_paused','gml_ai_translation_enabled','gml_page_ready_percent'] as $key)$options[$key]=get_option($key);
 echo wp_json_encode(['hashes'=>$hashes,'options'=>$options])."\n";exit;
}
throw new RuntimeException('Unknown isolated control');
