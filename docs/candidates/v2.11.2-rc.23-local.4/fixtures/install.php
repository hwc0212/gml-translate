<?php
// Disposable container owns its WordPress files; never a production configuration change.
if(!defined('FS_METHOD'))define('FS_METHOD','direct');
require getenv('GML_TEST_WP_ROOT').'/wp-load.php';
if(strpos(DB_NAME,'gml_regression')!==0||$wpdb->prefix!=='test_')exit('Unsafe DB');
wp_set_current_user(1);require_once ABSPATH.'wp-admin/includes/file.php';require_once ABSPATH.'wp-admin/includes/plugin.php';require_once ABSPATH.'wp-admin/includes/class-wp-upgrader.php';
$phase=$argv[1]??'candidate';$package='/artifacts/'.($phase==='old'?'gml-translate-2.11.2-rc.22.zip':($phase==='local2'?'gml-translate-2.11.2-rc.23-local.2.zip':($phase==='local3'?'gml-translate-2.11.2-rc.23-local.3.zip':'gml-translate-2.11.2-rc.23-local.4.zip')));
$upgrader=new Plugin_Upgrader(new Automatic_Upgrader_Skin());ob_start();$r=$upgrader->install($package,['overwrite_package'=>true,'clear_update_cache'=>false]);$messages=ob_get_clean();if($r!==true)throw new RuntimeException('Native install failed: '.(is_wp_error($r)?$r->get_error_message():json_encode($upgrader->skin->get_errors()->get_error_messages()).$messages));
$activated=activate_plugin('gml-translate/gml-translate.php');if(is_wp_error($activated))throw new RuntimeException($activated->get_error_message());
$data=get_plugin_data(WP_PLUGIN_DIR.'/gml-translate/gml-translate.php',false,false);echo json_encode(['native_plugin_upgrader'=>true,'phase'=>$phase,'header_version'=>$data['Version'],'active'=>is_plugin_active('gml-translate/gml-translate.php')])."\n";
