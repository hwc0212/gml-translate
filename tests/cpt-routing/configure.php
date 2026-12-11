<?php
if(getenv('GML_DATABASE_TESTS')!=='1')exit(2);
define('WP_INSTALLING',true);
require getenv('GML_TEST_WP_ROOT').'/wp-load.php';
if(DB_NAME!=='gml_regression_cpt_20261127'||$wpdb->prefix!=='test_')exit(2);
require_once ABSPATH.'wp-admin/includes/upgrade.php';require_once ABSPATH.'wp-admin/includes/plugin.php';
add_filter('pre_wp_mail','__return_false',PHP_INT_MAX);
add_filter('pre_http_request',static function(){return new WP_Error('cpt_fixture_network_blocked');},PHP_INT_MAX);
if(!is_blog_installed())wp_install('CPT route fixture','fixture-admin','admin@example.test',true,'',wp_generate_password(36));
$theme=ABSPATH.'wp-content/themes/cpt-fixture';if(!is_dir($theme))mkdir($theme);
file_put_contents($theme.'/style.css',"/* Theme Name: CPT route fixture */\nbody{max-width:1000px;margin:24px auto;padding:16px;font:16px/1.6 sans-serif}nav a{margin-right:12px}article{border-bottom:1px solid #ddd;padding:16px 0}@media(max-width:600px){nav a{display:block}} *{box-sizing:border-box}img{max-width:100%;height:auto}h1,h2,a{overflow-wrap:anywhere}nav{display:flex;flex-wrap:wrap}\n");
copy(__DIR__.'/functions.php',$theme.'/functions.php');copy(__DIR__.'/theme.php',$theme.'/index.php');
foreach(['header.php','footer.php','sidebar.php'] as $file)copy(__DIR__.'/'.$file,$theme.'/'.$file);
foreach(['woocommerce/woocommerce.php','wp-seopress/seopress.php','gml-translate/gml-translate.php'] as $file){$r=activate_plugin($file);if(is_wp_error($r))throw new RuntimeException($r->get_error_message());}
switch_theme('cpt-fixture');
update_option('blog_public',1);update_option('permalink_structure','/%postname%/');update_option('posts_per_page',2);
update_option('gml_source_lang','en');update_option('gml_languages',array_map(static function($l){return ['code'=>$l,'enabled'=>true,'paused'=>false];},['es','de','ru']));
update_option('gml_multilingual_enabled',true);update_option('gml_ai_translation_enabled',false);update_option('gml_translation_paused',true);
update_option('gml_switcher_is_dropdown',false);update_option('gml_switcher_show_flags',false);update_option('gml_switcher_show_names',false);
update_option('seopress_toggle_options',['titles'=>'1','social'=>'0','xml_sitemap'=>'0']);
update_option('seopress_titles_option_name',['seopress_titles_paged_noindex'=>'1','seopress_titles_paged_rel'=>'1']);
echo "OK configured isolated CPT fixture\n";
