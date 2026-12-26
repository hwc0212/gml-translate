<?php
if(getenv('GML_DATABASE_TESTS')!=='1')exit(2);
define('WP_INSTALLING',true);
require getenv('GML_TEST_WP_ROOT').'/wp-load.php';
if(DB_NAME!=='gml_regression_notice_20261201'||$wpdb->prefix!=='test_')exit(2);
add_filter('pre_wp_mail','__return_false',PHP_INT_MAX);
if(!is_blog_installed()){require_once ABSPATH.'wp-admin/includes/upgrade.php';wp_install('GML isolated notice fixture','fixture-admin','fixture@example.invalid',1,'',wp_generate_password(40));}
wp_installing(false);
require_once ABSPATH.'wp-admin/includes/plugin.php';
foreach(['woocommerce/woocommerce.php','wp-seopress/seopress.php','gml-translate/gml-translate.php','litespeed-cache/litespeed-cache.php'] as $file){$r=activate_plugin($file);if(is_wp_error($r))throw new RuntimeException($r->get_error_message());}
update_option('blog_public',1);update_option('permalink_structure','/%postname%/');update_option('gml_source_lang','en');
update_option('gml_languages',array_map(static function($l){return ['code'=>$l,'enabled'=>true,'paused'=>false];},['de','es','ru']));
update_option('gml_multilingual_enabled',true);update_option('gml_ai_translation_enabled',false);update_option('gml_translation_paused',true);update_option('woocommerce_coming_soon','no');update_option('woocommerce_store_pages_only','no');
update_option('seopress_titles_option_name',['seopress_titles_tax_titles'=>['product_tag'=>['noindex'=>'1']]]);
$theme=ABSPATH.'wp-content/themes/notice-fixture';if(!is_dir($theme))mkdir($theme);file_put_contents($theme.'/style.css',"/* Theme Name: Notice fixture */\n");
copy(__DIR__.'/theme.php',$theme.'/index.php');copy(__DIR__.'/theme.php',$theme.'/woocommerce.php');copy(__DIR__.'/functions.php',$theme.'/functions.php');switch_theme('notice-fixture');
echo json_encode(['version'=>GML_VERSION,'active'=>get_option('active_plugins')])."\n";
