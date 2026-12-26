<?php
/** Late rewrite results must preserve native CPT identity, not fall into is_home. */
require_once __DIR__.'/../bootstrap-mock.php';
function url_to_postid($url){return $GLOBALS['cpt_source_id']??0;}
function get_post_type($id){return $id===10?'page':($id===50?'hidden':'product');}
function get_post_type_object($type){return $GLOBALS['cpt_types'][$type]??(object)['query_var'=>false,'publicly_queryable'=>true];}
function get_page_by_path($path){return in_array($path,['blog','front'],true)?(object)['ID'=>$path==='front'?10:12]:null;}
function get_post_types($args=[],$output='names'){$types=$GLOBALS['cpt_types'];if(isset($args['publicly_queryable']))$types=array_filter($types,static function($v)use($args){return $v->publicly_queryable===$args['publicly_queryable'];});return $output==='objects'?$types:array_keys($types);}
function is_post_type_viewable($object){return $object->publicly_queryable;}
class WP_MatchesMapRegex {
 public static function apply($query,$matches){return preg_replace_callback('/\$matches\[(\d+)\]/',static function($m)use($matches){return urlencode($matches[(int)$m[1]]??'');},$query);}
}
class CPT_Rewrite_Fixture {public $rules=[];public function wp_rewrite_rules(){return $this->rules;}}
$GLOBALS['wp_rewrite']=new CPT_Rewrite_Fixture();
$GLOBALS['wp']=(object)['public_query_vars'=>['product','device_alias','post_type','name','pagename','paged','feed','category_name','year','monthnum','s','taxonomy','term']];
$GLOBALS['cpt_types']=['product'=>(object)['query_var'=>'product','publicly_queryable'=>true],'fixture_device'=>(object)['query_var'=>'device_alias','publicly_queryable'=>true],'hidden'=>(object)['query_var'=>'secret_alias','publicly_queryable'=>false]];
GML_Translate_Test_State::$options=['gml_multilingual_enabled'=>true,'gml_source_lang'=>'en','gml_languages'=>[['code'=>'de','enabled'=>true]],'show_on_front'=>'posts'];
require_once __DIR__.'/../../includes/class-seo-router.php';
$router=new GML_SEO_Router();$count=0;
function cpt_check($ok,$message){global $count;$count++;if(!$ok)throw new RuntimeException($message);}
$cases=[
 ['product/([^/]+)/?$','index.php?product=$matches[1]','product/draft-a',['product'=>'draft-a','post_type'=>'product','name'=>'draft-a']],
 ['device/([^/]+)/?$','index.php?device_alias=$matches[1]','device/private-device',['device_alias'=>'private-device','post_type'=>'fixture_device','name'=>'private-device']],
 ['hidden/([^/]+)/?$','index.php?secret_alias=$matches[1]','hidden/private',['error'=>'404']],
 ['blocked/([^/]+)/?$','index.php?post_type=hidden&name=$matches[1]','blocked/private',['error'=>'404']],
 ['private/([^/]+)/?$','index.php?post_status=private&private_token=$matches[1]','private/anything',['error'=>'404']],
 ['category/([^/]+)/page/(\d+)/?$','index.php?category_name=$matches[1]&paged=$matches[2]','category/equipment/page/2',['category_name'=>'equipment','paged'=>'2']],
 ['category/([^/]+)/feed/?$','index.php?category_name=$matches[1]&feed=rss2','category/equipment/feed',['category_name'=>'equipment','feed'=>'rss2']],
 ['(\d{4})/(\d{2})/?$','index.php?year=$matches[1]&monthnum=$matches[2]','2026/11',['year'=>'2026','monthnum'=>'11']],
 ['blog/?$','index.php?pagename=blog','blog',['pagename'=>'blog']],
 ['nested/([^/]+)/([^/]+)/?$','index.php?device_alias=$matches[1]/$matches[2]','nested/parent/child',['device_alias'=>'parent/child','post_type'=>'fixture_device','name'=>'parent/child']],
];
foreach($cases as [$pattern,$query,$path,$expected]){
 $GLOBALS['wp_rewrite']->rules=[$pattern=>$query];
 $actual=$router->filter_request(['gml_lang'=>'de','gml_path'=>$path]);cpt_check($actual===$expected,'native rewrite query differs: '.$path);
 cpt_check(!isset($actual['gml_lang'])&&!isset($actual['gml_path']),'language plumbing does not leak');
 cpt_check(!isset($actual['post_status']),'late rewrite cannot inject a private post status');
}
$GLOBALS['wp_rewrite']->rules=['product/([^/]+)/?$'=>'index.php?product=$matches[1]'];
$actual=$router->filter_request(['gml_lang'=>'de','gml_path'=>'product/encoded%26post_status%3Dprivate']);
cpt_check(($actual['name']??'')==='encoded%26post_status%3Dprivate'&&!isset($actual['post_status']),'capture expansion cannot inject extra query vars');
$actual=$router->filter_request(['gml_lang'=>'de','gml_path'=>'product/draft','preview'=>'true','preview_id'=>'77','s'=>'search']);
cpt_check(($actual['preview']??'')==='true'&&($actual['preview_id']??'')==='77'&&$actual['s']==='search','existing parsed preview/public query vars survive');
cpt_check($router->filter_request(['gml_lang'=>'de'])===[],'real language home stays home');
cpt_check($router->filter_request(['gml_lang'=>'fr','gml_path'=>'product/draft'])===['gml_lang'=>'fr','gml_path'=>'product/draft'],'unconfigured language is untouched');
cpt_check($router->filter_request(['name'=>'source','post_type'=>'post'])===['name'=>'source','post_type'=>'post'],'source query is untouched');
$GLOBALS['wp_rewrite']->rules=[];
cpt_check($router->filter_request(['gml_lang'=>'de','gml_path'=>'unknown/path'])===['pagename'=>'unknown/path'],'unmatched nonhome path remains an explicit page query');
$GLOBALS['cpt_source_id']=10;GML_Translate_Test_State::$options['page_on_front']=10;
$GLOBALS['wp_rewrite']->rules=['hidden/([^/]+)/?$'=>'index.php?secret_alias=$matches[1]'];
cpt_check($router->filter_request(['gml_lang'=>'de','gml_path'=>'hidden/private'])===['error'=>'404'],'nonpublic alias cannot borrow the static front-page identity');
cpt_check($router->filter_request(['gml_lang'=>'de','gml_path'=>'front'])===['page_id'=>10],'the front page real slug remains valid');
$GLOBALS['cpt_source_id']=50;
cpt_check($router->filter_request(['gml_lang'=>'de','gml_path'=>'blocked/private'])===['error'=>'404'],'url_to_postid cannot bypass post-type viewability');
echo "OK CPT rewrite fallback ($count checks)\n";
