<?php
namespace LiteSpeed {
 class API { public static function cls(){static $i;return $i?:$i=new self();} public function purge_url($url){Purge::cls()->purge_url($url);} }
 class Purge { public static $calls=[],$throw=false,$accept=true; public static function cls(){static $i;return $i?:$i=new self();} public function purge_url($url,$two=false,$quiet=false){self::$calls[]=[$url,$two,$quiet];if(self::$throw)throw new \RuntimeException('synthetic purge failure');return self::$accept;} }
}
namespace {
 require __DIR__.'/../bootstrap-mock.php';
 define('LSCWP_V',($argv[1]??'')==='legacy'?'7.8.0':'7.9.4');
 function has_action($hook,$callback=null){foreach(GML_Translate_Test_State::$actions[$hook]??[] as $c)if($callback===null||$callback===$c)return 10;return false;}
 function do_action($hook,...$args){foreach(GML_Translate_Test_State::$actions[$hook]??[] as $c)call_user_func_array($c,$args);}
 require __DIR__.'/../../includes/class-litespeed-cache-adapter.php';
 $native=[\LiteSpeed\API::cls(),'purge_url'];add_action('litespeed_purge_url',$native);
 $url='https://example.com/de/catalog/';$observed=[];
 add_action('litespeed_purge_url',static function($v)use(&$observed){$observed[]=$v;});
 $call=new \ReflectionMethod('GML_LiteSpeed_Cache_Adapter','purge_url_quietly');$call->setAccessible(true);
 if(($argv[1]??'')==='legacy'){
  gml_test_assert($call->invoke(null,$url)===true,'older API retains its existing action contract');
  gml_test_assert(\LiteSpeed\Purge::$calls===[[$url,false,false]],'older API never receives the new quiet-return contract');
  gml_test_assert(has_action('litespeed_purge_url',$native)!==false,'older API native listener remains attached');
  echo "OK legacy quiet API fallback (3 checks)\n";return;
 }
 gml_test_assert($call->invoke(null,$url)===true,'native accepted purge remains accepted');
 gml_test_assert(\LiteSpeed\Purge::$calls===[[$url,false,true]],'only GML success notice uses the per-call quiet flag');
 gml_test_assert($observed===[$url],'other purge listeners still receive the GML URL');
 gml_test_assert(has_action('litespeed_purge_url',$native)!==false,'native listener is restored');
 do_action('litespeed_purge_url','https://example.com/manual/');
 gml_test_assert(end(\LiteSpeed\Purge::$calls)===['https://example.com/manual/',false,false],'unrelated manual purges retain native notices');
 \LiteSpeed\Purge::$accept=false;gml_test_assert($call->invoke(null,$url)===false,'native rejected submission is not reported as submitted');\LiteSpeed\Purge::$accept=true;
 \LiteSpeed\Purge::$throw=true;try{$call->invoke(null,$url);throw new \RuntimeException('missing synthetic exception');}catch(\RuntimeException $e){gml_test_assert($e->getMessage()==='synthetic purge failure','native exceptions are preserved');}\LiteSpeed\Purge::$throw=false;
 gml_test_assert(has_action('litespeed_purge_url',$native)!==false,'exception cleanup restores native listener');
 $nested=false;add_action('litespeed_purge_url',static function($v)use($url,&$nested){if($v===$url&&!$nested){$nested=true;do_action('litespeed_purge_url','https://example.com/nested/');}});
 $call->invoke(null,$url);gml_test_assert(in_array(['https://example.com/nested/',false,false],\LiteSpeed\Purge::$calls,true),'nested unrelated purge retains native notice behavior');
 remove_action('litespeed_purge_url',$native);$n=count($observed);gml_test_assert($call->invoke(null,$url)===true&&count($observed)>$n,'custom API fallback preserves other listeners without suppressing globally');
 $record=new \ReflectionMethod('GML_LiteSpeed_Cache_Adapter','record_submission');$record->setAccessible(true);
 $record->invoke(null,$url.'?secret=excluded');$record->invoke(null,$url,'purge_delivery_failed');
 $n=get_option('gml_cache_request_notice');gml_test_assert($n['requested']===1&&$n['failed']===1,'batch counts submissions separately from delivery failures');
 gml_test_assert($n['details'][0]['path']==='/de/catalog/','notice stores no URL query or fragment');
 for($i=0;$i<30;$i++)$record->invoke(null,$url);
 gml_test_assert(count(get_option('gml_cache_request_notice')['details'])===20,'batch detail is bounded to the worker budget');
 $record->invoke(null,$url,'synthetic_late_failure');
 gml_test_assert(get_option('gml_cache_request_notice')['requested']===31 && get_option('gml_cache_request_notice')['failed']===2,'detail bound does not discard submission totals or hide later errors');
 echo "OK cache request notice guards (14 checks)\n";
}
