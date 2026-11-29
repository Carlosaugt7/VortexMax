<?php
require dirname(__DIR__).'/lib/bootstrap.php';
require ROOT.'/lib/server_profiles.php';profiles_schema();
rate_limit('account_status',40,60);device_auth();$data=post_json();
$accounts=$data['accounts']??[];
if(!is_array($accounts)||count($accounts)>50)json_response('Lista de contas inválida.',false,422);
$removed=[];
foreach($accounts as $account){
 if(!is_array($account))continue;
 $key=(string)($account['account_key']??'');$username=(string)($account['username']??'');$server=(int)($account['server_id']??0);
 if(!preg_match('/^[a-f0-9]{64}$/D',$key)||$username===''||strlen($username)>120)continue;
 // Inactive/expired accounts stay selectable. Legacy trials that never had a
 // panel record are orphaned too. Newly added, not-yet-registered choices are
 // kept locally until their first selection and are not submitted here.
 $known=execute('SELECT 1 FROM users WHERE username=? AND server_id=? UNION ALL SELECT 1 FROM user_servers WHERE username=? AND server_id=? LIMIT 1',[$username,$server,$username,$server])->fetchColumn();
 if(!$server||!execute('SELECT 1 FROM servers WHERE id=?',[$server])->fetchColumn()||manual_login_removed($username,$server)||!$known)$removed[]=$key;
}
json_response(['removed'=>$removed]);
