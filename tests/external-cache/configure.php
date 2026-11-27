<?php
if ( getenv('GML_DATABASE_TESTS') !== '1' ) exit(2);

require getenv('GML_TEST_WP_ROOT').'/wp-load.php';
if(DB_NAME!=='gml_regression_cache_20261127'||$wpdb->prefix!=='test_')exit(2);
require_once ABSPATH.'wp-admin/includes/plugin.php';
add_filter('pre_wp_mail','__return_false',PHP_INT_MAX);
foreach(['gml-translate/gml-translate.php','litespeed-cache/litespeed-cache.php'] as $file) {
 $r=activate_plugin($file);if(is_wp_error($r))throw new RuntimeException($r->get_error_message());
}
update_option('blog_public',1); update_option('permalink_structure','/%postname%/');
update_option('gml_source_lang','en');
update_option('gml_languages',array_map(static function($l){return ['code'=>$l,'enabled'=>true,'paused'=>false];},['de','fr']));
update_option('gml_multilingual_enabled',true);update_option('gml_ai_translation_enabled',false);update_option('gml_translation_paused',true);
$theme=ABSPATH.'wp-content/themes/cache-fixture';
if(!is_dir($theme))mkdir($theme);
file_put_contents($theme.'/style.css',"/* Theme Name: External cache fixture */\n");
copy(__DIR__.'/theme.php',$theme.'/index.php');copy(__DIR__.'/functions.php',$theme.'/functions.php');
switch_theme('cache-fixture');
$ids=[];
foreach(['fixture-one','fixture-two'] as $slug) {
 $p=get_page_by_path($slug);$ids[]=$p?$p->ID:wp_insert_post(['post_title'=>'Fixture motor','post_name'=>$slug,'post_type'=>'page','post_status'=>'publish','post_content'=>'<p>Technical motor description</p>']);
}
update_option('gml_cache_fixture_ids',$ids);
flush_rewrite_rules(false);
echo json_encode(['ids'=>$ids,'active'=>get_option('active_plugins'),'version'=>GML_VERSION])."\n";
