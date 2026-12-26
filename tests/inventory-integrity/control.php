<?php
/** Test-only CLI helper, excluded from the installation ZIP. */
if(getenv('GML_DATABASE_TESTS')!=='1'||PHP_SAPI!=='cli')exit(2);
require getenv('GML_TEST_WP_ROOT').'/wp-load.php';
if(DB_NAME!=='gml_regression_integrity_native'||$wpdb->prefix!=='test_')exit(2);
wp_set_current_user(1);$op=$argv[1]??'stats';
if($op==='configure'){
 require_once ABSPATH.'wp-admin/includes/plugin.php';
 update_option('blog_public',1);update_option('permalink_structure','/%postname%/');$wp_rewrite->init();
 update_option('gml_source_lang','en');update_option('gml_languages',array_map(static function($c){return ['code'=>$c,'enabled'=>true];},['de','es','ru']));update_option('gml_multilingual_enabled',true);update_option('gml_ai_translation_enabled',false);update_option('gml_translation_paused',true);
 foreach(['woocommerce/woocommerce.php','wp-seopress/seopress.php','gml-translate/gml-translate.php'] as $plugin){$ok=activate_plugin($plugin);if(is_wp_error($ok))throw new RuntimeException($ok->get_error_message());}
 update_option('woocommerce_coming_soon','no');update_option('woocommerce_store_pages_only','no');
 WC_Install::create_tables();WC_Post_Types::register_taxonomies();WC_Post_Types::register_post_types();WC()->init();GML_Translate::get_instance()->init_components();GML_Installer::activate();
 $theme=ABSPATH.'wp-content/themes/integrity-fixture';mkdir($theme);
 file_put_contents($theme.'/style.css',"/* Theme Name: Inventory integrity fixture */\n");
 file_put_contents($theme.'/functions.php',"<?php add_action('after_setup_theme',static function(){add_theme_support('title-tag');add_theme_support('woocommerce');});add_filter('pre_wp_mail','__return_false',PHP_INT_MAX);\n");
 file_put_contents($theme.'/fixture.svg','<svg xmlns="http://www.w3.org/2000/svg" width="160" height="100"><rect width="160" height="100" fill="#164b70"/><rect x="45" y="25" width="70" height="50" fill="#e8eff3"/></svg>');
 file_put_contents($theme.'/index.php', <<<'THEME'
<?php if(!defined('ABSPATH'))exit;?><!doctype html><html <?php language_attributes();?>><head><meta charset="UTF-8"><?php wp_head();?></head><body><?php wp_body_open();?><main><?php $term=get_queried_object(); if($term instanceof WP_Term):?><h1><?php echo esc_html($term->name);?></h1><?php for($i=0;$i<50;$i++)echo '<p>Confirmed synthetic archive detail '.$i.'.</p>';?><p><?php echo esc_html('Distinct synthetic archive source '.get_term_meta($term->term_id,'fixture_number',true).'.');?></p><article class="fixture-product-card"><a href="<?php echo esc_url(get_permalink(get_option('fixture_product_id')));?>"><img src="<?php echo esc_url(get_stylesheet_directory_uri().'/fixture.svg');?>" alt="Synthetic module"><h2>Synthetic integrity module</h2></a></article><?php else: while(have_posts()):the_post();the_content();endwhile; endif;?></main><?php wp_footer();?></body></html>
THEME
 );file_put_contents($theme.'/woocommerce.php',"<?php require __DIR__.'/index.php';");switch_theme('integrity-fixture');
 $product=new WC_Product_Simple();$product->set_name('Synthetic integrity module');$product->set_slug('synthetic-integrity-module');$product->set_status('publish');$product->set_regular_price('123.45');$pid=$product->save();update_option('fixture_product_id',$pid);
 $fixtures=[];$ids=[];foreach(range(1,36) as $i){$v=wp_insert_term('Synthetic archive '.$i,'product_tag',['slug'=>'integrity-tag-'.$i,'description'=>'']);if(is_wp_error($v))throw new RuntimeException($v->get_error_message());$id=$v['term_id'];$ids[]=$id;update_term_meta($id,'_seopress_robots_index','yes');update_term_meta($id,'fixture_number',$i);$fixtures[]=['term'=>$id,'key'=>'term:product_tag:'.$id,'source'=>'Distinct synthetic archive source '.$i.'.'];}wp_set_object_terms($pid,$ids,'product_tag');flush_rewrite_rules(false);
 $renderer=new GML_Authoritative_Renderer();$parser=new GML_HTML_Parser();$missing=array_column($fixtures,'source');
 foreach($fixtures as &$f){$r=GML_Resource_Identity::resolve($f['key']);$body=$renderer->render($r,true);if(is_wp_error($body))throw new RuntimeException($body->get_error_message());$nodes=$parser->parse($body)['nodes'];if(!in_array($f['source'],array_column($nodes,'text'),true))throw new RuntimeException('fixture original absent from authoritative render');
  foreach($nodes as $n)if(!in_array($n['text'],$missing,true))foreach(['de','es','ru'] as $l)$wpdb->replace($wpdb->prefix.'gml_index',['source_hash'=>$n['hash'],'source_text'=>$n['text'],'source_lang'=>'en','target_lang'=>$l,'translated_text'=>strtoupper($l).' '.$n['text'],'context_type'=>$n['context_type'],'status'=>'manual']);
  if(GML_Resource_Manifest_Store::save_complete($r,$nodes)!==true)throw new RuntimeException('manifest fixture failed');$m=GML_Resource_Manifest_Store::get_by_key($r->get_key());$f['resource']=(int)$m->id;$f['url']=$r->get_source_url();$f['hash']=md5($f['source']);$wpdb->update(GML_Resource_Manifest_Store::relation_table(),['source_text'=>null],['resource_id'=>$m->id,'source_hash'=>$f['hash']]);
 }unset($f);
 foreach(range(0,5) as $n)$wpdb->insert($wpdb->prefix.'gml_queue',['source_hash'=>md5('Old unrelated record '.$n),'source_text'=>'Old unrelated record '.$n,'source_lang'=>'en','target_lang'=>['de','es','ru'][$n%3],'context_type'=>'text','status'=>'failed','attempts'=>3,'error_message'=>'[network_error] synthetic historical failure']);
 delete_option(GML_Resource_Manifest_Manager::DIRTY_OPTION);update_option(GML_Resource_Backfill::OPTION,['status'=>'complete','phase'=>'complete']);GML_Translation_Readiness::clear_cache();update_option('gml_integrity_fixture',$fixtures);echo json_encode(['terms'=>count($fixtures),'sample'=>end($fixtures)])."\n";
}elseif($op==='reseed-rendered-fixtures'){
 update_option('woocommerce_coming_soon','no');update_option('woocommerce_store_pages_only','no');
 $all=get_option('gml_integrity_fixture');if(count($all)!==36)throw new RuntimeException('fixture count mismatch');
 $theme=ABSPATH.'wp-content/themes/integrity-fixture';file_put_contents($theme.'/functions.php',"<?php add_action('after_setup_theme',static function(){add_theme_support('title-tag');add_theme_support('woocommerce');});add_filter('pre_wp_mail','__return_false',PHP_INT_MAX);\n");file_put_contents($theme.'/woocommerce.php',"<?php require __DIR__.'/index.php';");
 $renderer=new GML_Authoritative_Renderer();$parser=new GML_HTML_Parser();$missing=array_column($all,'source');
 foreach($all as &$f){$r=GML_Resource_Identity::resolve($f['key']);$body=$renderer->render($r,true);if(is_wp_error($body))throw new RuntimeException($body->get_error_message());$nodes=$parser->parse($body)['nodes'];if(!in_array($f['source'],array_column($nodes,'text'),true))throw new RuntimeException('fixture original absent from authoritative render');
  foreach($nodes as $n)if(!in_array($n['text'],$missing,true))foreach(['de','es','ru'] as $l)$wpdb->replace($wpdb->prefix.'gml_index',['source_hash'=>$n['hash'],'source_text'=>$n['text'],'source_lang'=>'en','target_lang'=>$l,'translated_text'=>strtoupper($l).' '.$n['text'],'context_type'=>$n['context_type'],'status'=>'manual']);
  if(GML_Resource_Manifest_Store::save_complete($r,$nodes)!==true)throw new RuntimeException('fixture reset failed');$m=GML_Resource_Manifest_Store::get_by_key($r->get_key());$f['resource']=(int)$m->id;$wpdb->update(GML_Resource_Manifest_Store::relation_table(),['source_text'=>null],['resource_id'=>$m->id,'source_hash'=>$f['hash']]);
 }unset($f);update_option('gml_integrity_fixture',$all);delete_option(GML_Resource_Manifest_Manager::DIRTY_OPTION);update_option(GML_Resource_Backfill::OPTION,['status'=>'complete','phase'=>'complete']);GML_Translation_Readiness::clear_cache();echo "verified and re-seeded 36 synthetic authoritative templates only\n";
}elseif($op==='reset-sample'){
 $all=get_option('gml_integrity_fixture');$f=end($all);$row=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}gml_index WHERE source_hash=%s AND target_lang='de'",$f['hash']),ARRAY_A);
 if(!$row||$row['translated_text']!=='Manuell geprüfte synthetische Archivangabe.'||!GML_Translation_Memory::delete_by_id($row['id'],GML_Translation_Memory::edit_token($row)))throw new RuntimeException('synthetic reset refused');
 $wpdb->update(GML_Resource_Manifest_Store::relation_table(),['source_text'=>null],['resource_id'=>$f['resource'],'source_hash'=>$f['hash']]);GML_Resource_Readiness::run_rebuild_batch();echo "reset only the newly created synthetic sample translation and its legacy metadata fixture\n";
}elseif($op==='auth'){
 $sessions=[];foreach(['admin'=>1,'subscriber'=>wp_insert_user(['user_login'=>'integrity-reader-'.wp_rand(),'user_pass'=>wp_generate_password(32),'role'=>'subscriber'])] as $role=>$id){$expires=time()+1200;$token=WP_Session_Tokens::get_instance($id)->create($expires);$sessions[$role]=[['name'=>LOGGED_IN_COOKIE,'value'=>wp_generate_auth_cookie($id,$expires,'logged_in',$token),'domain'=>'gml-integrity.test','path'=>'/'],['name'=>AUTH_COOKIE,'value'=>wp_generate_auth_cookie($id,$expires,'auth',$token),'domain'=>'gml-integrity.test','path'=>'/']];}
 $all=get_option('gml_integrity_fixture');file_put_contents('/tmp/integrity-browser-auth.json',wp_json_encode(['sessions'=>$sessions,'fixture'=>end($all)]));echo "prepared private synthetic sessions\n";
}elseif($op==='recalc'){
 echo json_encode(['written'=>GML_Resource_Readiness::run_rebuild_batch()])."\n";
}elseif($op==='stats'){
 $all=get_option('gml_integrity_fixture');$f=end($all);$policy=[];foreach(['de','es','ru'] as $l)$policy[$l]=GML_Public_Eligibility::get_status($f['key'],$l);
 echo json_encode(['version'=>GML_VERSION,'schema'=>get_option('gml_db_version'),'sample'=>$f,'policy'=>$policy,'corpus_complete'=>GML_Translation_Readiness::current_corpus_is_complete(),'dirty'=>get_option(GML_Resource_Manifest_Manager::DIRTY_OPTION),'backfill'=>GML_Resource_Backfill::state(),'source_counts'=>GML_Resource_Manifest_Store::inventory_source_statistics(),'all_noindex'=>array_map(static function($v){return get_term_meta($v['term'],'_seopress_robots_index',true);},$all),'queue_rows'=>$wpdb->get_results("SELECT id,status,source_hash,error_message FROM {$wpdb->prefix}gml_queue ORDER BY id",ARRAY_A),'tm_digest_except_sample'=>hash('sha256',wp_json_encode($wpdb->get_results($wpdb->prepare("SELECT * FROM {$wpdb->prefix}gml_index WHERE source_hash<>%s ORDER BY id",$f['hash']),ARRAY_A))),'manual'=>$wpdb->get_results($wpdb->prepare("SELECT source_hash,target_lang,translated_text,status FROM {$wpdb->prefix}gml_index WHERE source_hash=%s",$f['hash']),ARRAY_A),'seopress_version'=>defined('SEOPRESS_VERSION')?SEOPRESS_VERSION:null])."\n";
}elseif($op==='revoke'){
 foreach(get_users() as $u)WP_Session_Tokens::get_instance($u->ID)->destroy_all();echo "revoked synthetic sessions\n";
}
