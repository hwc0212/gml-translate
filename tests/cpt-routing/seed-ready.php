<?php
if(getenv('GML_DATABASE_TESTS')!=='1')exit(2);
require getenv('GML_TEST_WP_ROOT').'/wp-load.php';
if(DB_NAME!=='gml_regression_cpt_20261127'||$wpdb->prefix!=='test_')exit(2);
wp_set_current_user(1);$f=get_option('gml_cpt_fixture');
$resources=[GML_Resource_Identity::front_page(),GML_Resource_Identity::posts_page(),GML_Resource_Identity::for_post($f['quote']),GML_Resource_Identity::for_post($f['products']['published']),GML_Resource_Identity::for_post($f['device_published']),GML_Resource_Identity::for_archive('fixture_device')];
foreach(get_terms(['taxonomy'=>'product_cat','hide_empty'=>false]) as $term)$resources[]=GML_Resource_Identity::for_term($term);
$parser=new GML_HTML_Parser();$renderer=new GML_Authoritative_Renderer();$ids=[];
foreach($resources as $r){
 if(!$r||!$r->is_eligible())continue;
 $html=$renderer->render($r);if(is_wp_error($html))throw new RuntimeException($r->get_key().':'.$html->get_error_message());
 $parsed=$parser->parse($html);
 foreach($parsed['nodes'] as $n)foreach(['de','es','ru'] as $l)$wpdb->replace($wpdb->prefix.'gml_index',['source_hash'=>$n['hash'],'source_text'=>$n['text'],'source_lang'=>'en','target_lang'=>$l,'translated_text'=>strtoupper($l).' '.$n['text'],'context_type'=>$n['context_type'],'status'=>'manual']);
 $saved=GML_Resource_Manifest_Store::save_complete($r,$parsed['nodes']);if($saved!==true)throw new RuntimeException('manifest save failed');
 $m=GML_Resource_Manifest_Store::get_by_key($r->get_key());$ids[]=$m->id;
}
GML_Resource_Readiness::recalculate_resources($ids);
echo wp_json_encode(['seeded_resources'=>$ids,'status'=>GML_Public_Eligibility::get_status(GML_Resource_Identity::posts_page(),'de')])."\n";
