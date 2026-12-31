<?php
/** Offline transport faults; native server HIT coverage is in tests/external-cache. */
require __DIR__.'/../bootstrap-mock.php';
define('LSCWP_V','7.9.4');define('LITESPEED_ON',true);define('LITESPEED_SERVER_TYPE','LITESPEED_SERVER_OLS');
$_SERVER['LSWS_EDITION']='Openlitespeed fixture';
function do_action($hook,...$args){foreach(GML_Translate_Test_State::$actions[$hook]??[]as$cb)call_user_func_array($cb,$args);}
function has_action($hook){return $GLOBALS['cache_api']??true;}
function wp_remote_post($url,$args){return wp_safe_remote_post($url,$args);}
function wp_remote_get($url,$args){if(!empty($GLOBALS['cache_race']))GML_Cache_Proof::$version++;return wp_safe_remote_get($url,$args);}
class GML_Resource_Manifest_Store {public static function get_by_key($key){global$wpdb;if(!is_object($wpdb))$wpdb=new stdClass();$wpdb->last_error='';return null;}}
class GML_Resource_Identity{public static function resolve($key){return empty($GLOBALS['cache_retired']) ? new self() : null;}}
class GML_Sitemap{public static function owns_sitemaps(){return true;}public static function verify_public_xml($body){return $body==='signed-current-xml';}}
class GML_Page_Cache{public static function cluster_urls($resource){return ['https://example.com/page/','https://example.com/de/page/'];}}
class GML_Cache_Proof{
 // This transport double uses only bare HTML and JSON. The real MIME parser is exercised by Core and migration tests.
 public static function is_html_type($type){return $type==='text/html';}
 public static $error='';public static $version=1;
 public static function snapshot($r,$lang,$url){return ['version'=>self::$version];}
 public static function verify($html,$expected,$robots){return self::$error;}
 public static function safe_diagnostic($value){return $value;} // Sanitization is exercised against the real Core class separately.
}
class WP_Http{public static function make_absolute_url($url,$base){return strpos($url,'/')===0?'https://example.com'.$url:$url;}}
require __DIR__.'/../../includes/vendor/gml-translation-core/src/class-language-utils.php';
require __DIR__.'/../../includes/vendor/gml-translation-core/src/class-url-helper.php';
require __DIR__.'/../../includes/class-litespeed-cache-adapter.php';
GML_Translate_Test_State::$options=['gml_source_lang'=>'en','gml_languages'=>[['code'=>'de','enabled'=>true]]];
$c=['resource_id'=>8,'resource_key'=>'post:page:88','token'=>'token','urls'=>['https://example.com/page/','https://example.com/de/page/']];
$url='https://example.com/de/page/';$previous=['state'=>'requested','requested_at'=>time()-10];
function cache_response($code=200,$body='<!doctype html><html>normal page</html>',$headers=[]){return ['response'=>['code'=>$code],'body'=>$body,'headers'=>$headers+['content-type'=>'text/html']];}
function cache_consume_fixture($response,$previous,$url=null){
 global $c;GML_Translate_Test_State::$http_responses=[$response];
 return GML_LiteSpeed_Cache_Adapter::consume($url??'https://example.com/de/page/',$c,$previous);
}
$r=cache_consume_fixture(cache_response(200,'{"success":true,"data":{"state":"requested"}}'),[]);
gml_test_assert($r['state']==='requested' && empty($r['verified_at']),'accepted transport must remain requested');
$call=GML_Translate_Test_State::$http_requests[0];
gml_test_assert($call['url']===admin_url('admin-ajax.php') && isset($call['args']['headers']['X-GML-Cache-Signature']),'purge uses signed same-origin transport');
$r=cache_consume_fixture(cache_response(),$previous);
gml_test_assert($r['state']==='verified','public proof success can verify');
$call=end(GML_Translate_Test_State::$http_requests);
gml_test_assert($call['args']['user-agent']===GML_LiteSpeed_Cache_Adapter::PUBLIC_AGENT,'public probe identifies its read-only side effect without a bypass header');
gml_test_assert($call['url']===$url && $call['args']['cookies']===[] && $call['args']['headers']===[] && $call['args']['redirection']===0,'public verification uses original URL with no auth, cookie, bypass header or redirect');
foreach([403,429,500,503,302] as $code){
 $r=cache_consume_fixture(cache_response($code),$previous);
 gml_test_assert(($r['error']??'')==='public_http_'.$code,'HTTP '.$code.' is never verified');
}
$r=cache_consume_fixture(new WP_Error('timeout','Timeout'),$previous);gml_test_assert($r['error']==='public_fetch_failed','timeout retains work');
$r=cache_consume_fixture(cache_response(200,'<html>challenge-platform</html>'),$previous);gml_test_assert($r['error']==='public_challenge','challenge is not a successful page');
$r=cache_consume_fixture(cache_response(200,'normal HTML',['cf-mitigated'=>'challenge']),$previous);gml_test_assert($r['error']==='public_challenge','challenge header is rejected even without body signatures');
$r=cache_consume_fixture(cache_response(200,'{}',['content-type'=>'application/json']),$previous);gml_test_assert($r['error']==='public_not_html','non HTML response is not verified');
GML_Cache_Proof::$error='old_render_version';$r=cache_consume_fixture(cache_response(),$previous);gml_test_assert($r['error']==='old_render_version','old HTML proof is retained as failure');GML_Cache_Proof::$error='';
$GLOBALS['cache_race']=true;$r=cache_consume_fixture(cache_response(),$previous);gml_test_assert($r['error']==='version_changed_during_verification','mutation during HTTP verification rejects result');$GLOBALS['cache_race']=false;
$before=count(GML_Translate_Test_State::$http_requests);$r=GML_LiteSpeed_Cache_Adapter::consume('https://foreign.example/de/page/',$c,$previous);gml_test_assert($r['error']==='foreign_url' && count(GML_Translate_Test_State::$http_requests)===$before,'foreign URL never receives a request');
$r=cache_consume_fixture(cache_response(302,'',['location'=>'https://foreign.example/page/']),$previous,'https://example.com/old-page/');gml_test_assert(($r['state']??'')!=='verified','foreign historical redirect is never followed or verified');
$r=cache_consume_fixture(cache_response(301,'',['location'=>'https://example.com/page/']),$previous,'https://example.com/old-page/');gml_test_assert($r['scope']==='anonymous_redirect_to_cluster_member','retired URL may redirect only to a separately checked cluster member');
$r=cache_consume_fixture(cache_response(404,'<meta name="robots" content="noindex">'),$previous,'https://example.com/old-page/');gml_test_assert($r['scope']==='anonymous_removed_url','retired noindex 404 is verified as removed, not translated');
$r=cache_consume_fixture(cache_response(404,'<meta name="robots" content="noindex">'),$previous);gml_test_assert(($r['state']??'')!=='verified','current URL 404 remains pending');
$r=cache_consume_fixture(cache_response(404,'<meta name="robots" content="max-image-preview:large">'),$previous,'https://example.com/old-page/');gml_test_assert($r['scope']==='anonymous_removed_url','real retired 404 does not require an extra robots noindex tag');
$r=cache_consume_fixture(cache_response(404,'challenge-platform'),$previous,'https://example.com/old-page/');gml_test_assert($r['error']==='public_challenge','challenge remains rejected even with 404 status');
$GLOBALS['cache_api']=false;$before=count(GML_Translate_Test_State::$http_requests);$r=GML_LiteSpeed_Cache_Adapter::consume($url,$c,$previous);gml_test_assert($r['error']==='litespeed_api_or_cache_unavailable' && count(GML_Translate_Test_State::$http_requests)===$before,'missing API neither purges nor claims success');
$GLOBALS['cache_api']=true;$GLOBALS['cache_retired']=true;$xml='https://example.com/gml-sitemap-page.xml';$c['urls'][]=$xml;
$r=cache_consume_fixture(cache_response(200,'signed-current-xml',['content-type'=>'application/xml']),$previous,$xml);gml_test_assert(($r['scope']??'')==='anonymous_dynamic_sitemap','retired resource retains verification of its live owned sitemap');
$r=cache_consume_fixture(cache_response(200,'stale-xml',['content-type'=>'application/xml']),$previous,$xml);gml_test_assert(($r['error']??'')==='sitemap_version_unverified','retired resource never accepts stale sitemap XML');
$GLOBALS['cache_retired']=false;
$r=cache_consume_fixture(cache_response(301,'',['location'=>'https://example.com/destination/?secret=redacted']),$previous);
gml_test_assert($r['error']==='public_http_301'&&$r['diagnostic']['url_kind']==='current'&&$r['diagnostic']['path']==='/de/page/'&&$r['diagnostic']['redirect_path']==='/destination/','current redirect remains rejected with bounded paths and no query');
$r=cache_consume_fixture(cache_response(302,'',['location'=>'https://foreign.example/private/?secret=redacted']),$previous,'https://example.com/old-page/');
gml_test_assert($r['diagnostic']['url_kind']==='historical'&&$r['diagnostic']['redirect_kind']==='foreign'&&!isset($r['diagnostic']['redirect_path']),'foreign redirect diagnostics expose neither target host nor query');
$GLOBALS['probe_nocache']=0;add_action('litespeed_control_set_nocache',static function(){$GLOBALS['probe_nocache']++;});
$_SERVER['HTTP_USER_AGENT']=GML_LiteSpeed_Cache_Adapter::PUBLIC_AGENT;GML_LiteSpeed_Cache_Adapter::prevent_probe_storage();
gml_test_assert($GLOBALS['probe_nocache']===1,'cold public verification asks LiteSpeed not to store a discovery-free response');
$_SERVER['HTTP_USER_AGENT']='Mozilla/5.0 SyntheticVisitor';GML_LiteSpeed_Cache_Adapter::prevent_probe_storage();
gml_test_assert($GLOBALS['probe_nocache']===1,'ordinary visitors retain the existing cache/discovery behavior');
$GLOBALS['cache_api']=false;$_SERVER['HTTP_USER_AGENT']=GML_LiteSpeed_Cache_Adapter::PUBLIC_AGENT;GML_LiteSpeed_Cache_Adapter::prevent_probe_storage();
gml_test_assert($GLOBALS['probe_nocache']===1,'unavailable adapters do not issue cache API calls');
echo "OK LiteSpeed adapter fault regression (31 checks)\n";
