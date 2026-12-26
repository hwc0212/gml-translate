<?php
if(getenv('GML_DATABASE_TESTS')!=='1')exit(2);define('WP_INSTALLING',true);require getenv('GML_TEST_WP_ROOT').'/wp-load.php';
if(DB_NAME!=='gml_regression_thumb_20261207'||$wpdb->prefix!=='test_')exit(2);
add_filter('pre_wp_mail','__return_false',PHP_INT_MAX);if(!is_blog_installed()){require_once ABSPATH.'wp-admin/includes/upgrade.php';wp_install('Gallery accessibility fixture','fixture-admin','fixture@example.invalid',1,'',wp_generate_password(40));}wp_installing(false);require_once ABSPATH.'wp-admin/includes/plugin.php';
update_option('woocommerce_allow_tracking','no');
foreach(['woocommerce/woocommerce.php','gml-translate/gml-translate.php','litespeed-cache/litespeed-cache.php'] as $file){$r=activate_plugin($file);if(is_wp_error($r))throw new RuntimeException($r->get_error_message());}
// Newly activated WooCommerce registers public types on the next request.
echo "Synthetic WordPress, WooCommerce and LS plugins activated; no mail\n";
