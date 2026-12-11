<?php
if(getenv('GML_DATABASE_TESTS')!=='1')exit(2);
require getenv('GML_TEST_WP_ROOT').'/wp-load.php';
if(DB_NAME!=='gml_regression_source_native'||$wpdb->prefix!=='test_')exit(2);
wp_set_current_user(1);$op=$argv[1]??'stats';
if($op==='configure'){
 require_once ABSPATH.'wp-admin/includes/plugin.php';
 $ok=activate_plugin('gml-translate/gml-translate.php');if(is_wp_error($ok))throw new RuntimeException($ok->get_error_message());
 GML_Translate::get_instance()->init_components();GML_Installer::activate();
 update_option('blog_public',1);update_option('gml_source_lang','en');update_option('gml_languages',[['code'=>'de','enabled'=>true],['code'=>'fr','enabled'=>true]]);update_option('gml_multilingual_enabled',true);update_option('gml_ai_translation_enabled',false);update_option('gml_translation_paused',true);update_option('permalink_structure','/%postname%/');
 $theme=ABSPATH.'wp-content/themes/source-fixture';if(!is_dir($theme))mkdir($theme);
 file_put_contents($theme.'/style.css',"/* Theme Name: Inventory source test */\n");
 file_put_contents($theme.'/functions.php',"<?php add_action('after_setup_theme',static function(){add_theme_support('title-tag');});add_filter('pre_wp_mail','__return_false',PHP_INT_MAX);\n");
 file_put_contents($theme.'/index.php','<?php if(!defined("ABSPATH"))exit;?><!doctype html><html <?php language_attributes(); ?>><head><meta charset="UTF-8"><?php wp_head(); ?><meta name="description" content="Synthetic inventory source acceptance"></head><body><?php wp_body_open();?><main><?php while(have_posts()):the_post();?><h1><?php the_title();?></h1><?php the_content();endwhile;?></main><?php wp_footer();?></body></html>');switch_theme('source-fixture');
 $missing='New manual source detail.';$lost='Legacy original deliberately absent from metadata.';
 $ids=[];foreach(['native-source'=>['Inventory source fixture','<p>Confirmed synthetic motor detail.</p><p>'.$missing.'</p>'],'shared-source'=>['Shared source fixture','<p>'.$missing.'</p>'],'legacy-source'=>['Legacy source fixture','<p>'.$lost.'</p>']] as $slug=>$data){$ids[$slug]=wp_insert_post(['post_type'=>'page','post_status'=>'publish','post_title'=>$data[0],'post_name'=>$slug,'post_content'=>$data[1]]);}
 flush_rewrite_rules(false);$parser=new GML_HTML_Parser();$renderer=new GML_Authoritative_Renderer();
 foreach($ids as $slug=>$id){
  $r=GML_Resource_Identity::for_post($id);$html=$renderer->render($r,true);if(is_wp_error($html))throw new RuntimeException($html->get_error_message());
  $nodes=$parser->parse($html)['nodes'];foreach($nodes as $node)if(!in_array($node['text'],[$missing,$lost],true))foreach(['de','fr'] as $lang)$wpdb->replace($wpdb->prefix.'gml_index',['source_hash'=>$node['hash'],'source_text'=>$node['text'],'source_lang'=>'en','target_lang'=>$lang,'translated_text'=>strtoupper($lang).' '.$node['text'],'context_type'=>$node['context_type'],'status'=>'manual','created_at'=>current_time('mysql'),'updated_at'=>current_time('mysql')]);
  $saved=GML_Resource_Manifest_Store::save_complete($r,$nodes);if($saved!==true)throw new RuntimeException('source fixture manifest failed');
 }
 $legacy=GML_Resource_Manifest_Store::get_by_key('post:page:'.$ids['legacy-source']);$wpdb->update(GML_Resource_Manifest_Store::relation_table(),['source_text'=>null],['resource_id'=>$legacy->id,'source_hash'=>md5($lost)]);
 update_option(GML_Resource_Backfill::OPTION,['status'=>'complete','phase'=>'complete']);delete_option(GML_Resource_Manifest_Manager::DIRTY_OPTION);
 $main=GML_Resource_Manifest_Store::get_by_key('post:page:'.$ids['native-source']);
 $fixture=['ids'=>$ids,'resource_id'=>(int)$main->id,'resource_key'=>$main->resource_key,'missing_hash'=>md5($missing),'legacy_key'=>$legacy->resource_key,'legacy_hash'=>md5($lost),'protected_hash'=>md5('Confirmed synthetic motor detail.')];update_option('gml_source_fixture',$fixture);
 echo json_encode($fixture)."\n";
}elseif($op==='auth'){
 $sessions=[];foreach(['admin'=>1,'subscriber'=>wp_insert_user(['user_login'=>'source-reader-'.wp_rand(),'user_pass'=>wp_generate_password(32),'role'=>'subscriber'])] as $role=>$id){$expires=time()+900;$token=WP_Session_Tokens::get_instance($id)->create($expires);$sessions[$role]=[['name'=>LOGGED_IN_COOKIE,'value'=>wp_generate_auth_cookie($id,$expires,'logged_in',$token),'domain'=>'gml-source.test','path'=>'/'],['name'=>AUTH_COOKIE,'value'=>wp_generate_auth_cookie($id,$expires,'auth',$token),'domain'=>'gml-source.test','path'=>'/']];}
 file_put_contents('/tmp/source-browser-auth.json',wp_json_encode(['sessions'=>$sessions,'fixture'=>get_option('gml_source_fixture')]));echo "private synthetic sessions prepared\n";
}elseif($op==='recalc'){
 echo json_encode(['written'=>GML_Resource_Readiness::run_rebuild_batch()])."\n";
}elseif($op==='reset-manual'){
 $f=get_option('gml_source_fixture');$row=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}gml_index WHERE source_hash=%s AND source_lang='en' AND target_lang='de'",$f['missing_hash']),ARRAY_A);
 if(!$row || $row['translated_text']!=='Neue manuell bestätigte Angabe.' || !GML_Translation_Memory::delete_by_id($row['id'],GML_Translation_Memory::edit_token($row)))throw new RuntimeException('synthetic manual reset refused');
 echo "reset one synthetic manual fixture only\n";
}elseif($op==='stats'){
 $f=get_option('gml_source_fixture');$r=GML_Resource_Identity::for_post($f['ids']['native-source']);$row=$wpdb->get_row($wpdb->prepare("SELECT translated_text,status FROM {$wpdb->prefix}gml_index WHERE source_hash=%s AND target_lang='de'",$f['missing_hash']),ARRAY_A);
 echo json_encode(['fixture'=>$f,'manual'=>$row,'queue'=>(int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}gml_queue"),'policy'=>GML_Public_Eligibility::get_status($r,'de'),'protected'=>$wpdb->get_var($wpdb->prepare("SELECT translated_text FROM {$wpdb->prefix}gml_index WHERE source_hash=%s AND target_lang='de'",$f['protected_hash'])),'cache_outbox'=>GML_Page_Cache::pending_clusters(20),'version'=>GML_VERSION,'db_version'=>get_option('gml_db_version')])."\n";
}elseif($op==='revoke'){
 foreach(get_users() as $u)WP_Session_Tokens::get_instance($u->ID)->destroy_all();echo "revoked synthetic sessions\n";
}
