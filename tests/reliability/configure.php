<?php
if(getenv('GML_DATABASE_TESTS')!=='1')exit(2);
define('WP_INSTALLING',true);require getenv('GML_TEST_WP_ROOT').'/wp-load.php';
if(DB_NAME!=='gml_regression_reliability_20261203'||$wpdb->prefix!=='test_')exit(2);
add_filter('pre_wp_mail','__return_false',PHP_INT_MAX);
if(!is_blog_installed()){require_once ABSPATH.'wp-admin/includes/upgrade.php';wp_install('SVG integrity fixture','fixture-admin','fixture@example.invalid',1,'',wp_generate_password(40));}
wp_installing(false);require_once ABSPATH.'wp-admin/includes/plugin.php';
foreach(get_posts(['post_type'=>'any','post_status'=>'any','numberposts'=>-1]) as $p)wp_delete_post($p->ID,true);
foreach(['gml-translate/gml-translate.php','litespeed-cache/litespeed-cache.php'] as $file){$r=activate_plugin($file);if(is_wp_error($r))throw new RuntimeException($r->get_error_message());}
update_option('blog_public',1);update_option('permalink_structure','/%postname%/');update_option('gml_source_lang','en');update_option('gml_languages',array_map(static function($l){return ['code'=>$l,'enabled'=>true,'paused'=>false];},['de','fr','es','it','ru']));
update_option('gml_multilingual_enabled',true);update_option('gml_ai_translation_enabled',false);update_option('gml_translation_paused',true);
$theme=ABSPATH.'wp-content/themes/reliability-fixture';if(!is_dir($theme))mkdir($theme);file_put_contents($theme.'/style.css',"/* Theme Name: SVG proof fixture */\n");copy(__DIR__.'/theme.php',$theme.'/index.php');copy(__DIR__.'/functions.php',$theme.'/functions.php');switch_theme('reliability-fixture');
$ids=[];foreach(['home','contact'] as $slug)$ids[$slug]=wp_insert_post(['post_title'=>'Synthetic '.$slug,'post_name'=>$slug,'post_type'=>'page','post_status'=>'publish','post_content'=>'<p>Synthetic '.$slug.' cache body.</p>']);
update_option('show_on_front','page');update_option('page_on_front',$ids['home']);update_option('gml_svg_fixture_pages',$ids);flush_rewrite_rules(false);
// Prime lazy WordPress theme settings before the next, separate seed process.
$warm=wp_remote_get(home_url('/'),['timeout'=>10,'redirection'=>0,'cookies'=>[]]);if(is_wp_error($warm)||wp_remote_retrieve_response_code($warm)!==200)throw new RuntimeException('Fixture theme warmup failed');
echo json_encode(['version'=>GML_VERSION,'pages'=>$ids])."\n";
