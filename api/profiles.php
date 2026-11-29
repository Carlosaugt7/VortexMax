<?php
require dirname(__DIR__).'/lib/bootstrap.php';
require ROOT.'/lib/server_profiles.php';
server_visibility_schema();profiles_schema();rate_limit('profiles',40,60);$device=device_auth();
try {
 if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
  $data=post_json();json_response(profile_access($device,(int)($data['server_id']??0)));
 }
 json_response(profile_list($device));
}catch(RuntimeException $e){json_response($e->getMessage(),false,403);}
