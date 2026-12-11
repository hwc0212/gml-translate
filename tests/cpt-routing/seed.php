<?php
if(getenv('GML_DATABASE_TESTS')!=='1')exit(2);
require getenv('GML_TEST_WP_ROOT').'/wp-load.php';
if(DB_NAME!=='gml_regression_cpt_20261127'||$wpdb->prefix!=='test_')exit(2);
wp_set_current_user(1);
$f=[];
foreach(['front'=>'Synthetic home','blog'=>'Synthetic engineering blog','quote'=>'Synthetic inquiry'] as $key=>$title)$f[$key]=wp_insert_post(['post_type'=>'page','post_status'=>'publish','post_title'=>$title,'post_name'=>$key,'post_content'=>'<p>Public '.$key.' content.</p>']);
update_option('show_on_front','page');update_option('page_on_front',$f['front']);update_option('page_for_posts',$f['blog']);
for($n=1;$n<=4;$n++)$f['posts'][]=wp_insert_post(['post_type'=>'post','post_status'=>'publish','post_title'=>'Synthetic blog article '.$n,'post_name'=>'article-'.$n,'post_content'=>'<p>Distinct blog text '.$n.'.</p>']);
$term=wp_insert_term('Synthetic equipment','product_cat',['slug'=>'equipment']);$cat=is_wp_error($term)?$term->get_error_data('term_exists'):$term['term_id'];
foreach(['draft-a'=>'draft','draft-b'=>'draft','draft-c'=>'draft','private'=>'private','pending'=>'pending','trash'=>'trash','published'=>'publish'] as $slug=>$status){
 $p=new WC_Product_Simple();$p->set_name('Synthetic '.$slug.' product');$p->set_slug('test-'.$slug);$p->set_status($status);$p->set_regular_price('123.45');$p->set_description('<p>'.($status==='publish'?'Published':'SECRET').' synthetic '.$slug.' details.</p>');$p->set_category_ids([$cat]);$f['products'][$slug]=$p->save();
}
for($n=1;$n<=5;$n++){$p=new WC_Product_Simple();$p->set_name('Public equipment '.$n);$p->set_status('publish');$p->set_regular_price('234.56');$p->set_category_ids([$cat]);$f['published'][]=$p->save();}
$f['device_draft']=wp_insert_post(['post_type'=>'fixture_device','post_status'=>'draft','post_name'=>'draft-device','post_title'=>'Synthetic draft device','post_content'=>'SECRET device draft.']);
$f['device_published']=wp_insert_post(['post_type'=>'fixture_device','post_status'=>'publish','post_name'=>'live-device','post_title'=>'Synthetic live device','post_content'=>'<p>Public device content.</p>']);
$f['hidden']=wp_insert_post(['post_type'=>'fixture_hidden','post_status'=>'publish','post_name'=>'hidden-device','post_title'=>'SECRET hidden device']);
$sector=wp_insert_term('Industrial','fixture_sector',['slug'=>'industrial']);$sector=is_wp_error($sector)?$sector->get_error_data('term_exists'):$sector['term_id'];wp_set_object_terms($f['device_published'],[$sector],'fixture_sector');
$menu=wp_create_nav_menu('Synthetic navigation');foreach(['front','blog','quote'] as $item)wp_update_nav_menu_item($menu,0,['menu-item-object'=>'page','menu-item-object-id'=>$f[$item],'menu-item-type'=>'post_type','menu-item-status'=>'publish']);
set_theme_mod('nav_menu_locations',['primary'=>$menu]);
flush_rewrite_rules(false);update_option('gml_cpt_fixture',$f);
echo wp_json_encode(['fixture'=>$f,'versions'=>['wp'=>get_bloginfo('version'),'woo'=>WC_VERSION,'seo'=>SEOPRESS_VERSION,'gml'=>GML_VERSION]])."\n";
