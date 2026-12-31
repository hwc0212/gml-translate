<?php
if(!defined('ABSPATH')||DB_NAME!=='gml_regression_notice_20261201')exit;
add_action('after_setup_theme',static function(){add_theme_support('title-tag');add_theme_support('woocommerce');});
add_filter('pre_wp_mail','__return_false',PHP_INT_MAX);
add_action('wp_ajax_gml_notice_test',static function(){
 if(!current_user_can('manage_options'))wp_send_json_error([],403);check_ajax_referer('gml_notice_test');
 \LiteSpeed\Admin_Display::note('Synthetic unrelated warning remains visible.');
 \LiteSpeed\Admin_Display::error('Synthetic unrelated error remains visible.');
 do_action('litespeed_purge_url',home_url('/unrelated-manual/'));
 wp_send_json_success();
});
