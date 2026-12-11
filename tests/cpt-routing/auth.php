<?php
if(getenv('GML_DATABASE_TESTS')!=='1')exit(2);
require getenv('GML_TEST_WP_ROOT').'/wp-load.php';
if(DB_NAME!=='gml_regression_cpt_20261127')exit(2);
$f=get_option('gml_cpt_fixture');$users=get_users(['role'=>'subscriber','number'=>1]);
$subscriber=$users?$users[0]->ID:wp_insert_user(['user_login'=>'synthetic-reader','user_pass'=>wp_generate_password(32),'role'=>'subscriber']);$result=[];
foreach(['admin'=>1,'subscriber'=>$subscriber] as $role=>$id){
 wp_set_current_user($id);$expires=time()+3600;$token=WP_Session_Tokens::get_instance($id)->create($expires);
 $logged=wp_generate_auth_cookie($id,$expires,'logged_in',$token);$_COOKIE[LOGGED_IN_COOKIE]=$logged;
 $result[$role]=['cookies'=>LOGGED_IN_COOKIE.'='.$logged.'; '.AUTH_COOKIE.'='.wp_generate_auth_cookie($id,$expires,'auth',$token),'path'=>add_query_arg(['preview_id'=>$f['products']['draft-a'],'preview_nonce'=>wp_create_nonce('post_preview_'.$f['products']['draft-a']),'preview'=>'true'],'/de/product/test-draft-a/')];
}
file_put_contents(ABSPATH.'cpt-evidence/auth.json',wp_json_encode($result));echo "OK synthetic preview sessions prepared\n";
