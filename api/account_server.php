<?php
require dirname(__DIR__).'/lib/bootstrap.php';
require ROOT.'/lib/manual_users.php';manual_schema();rate_limit('account_server',120,60);$device=device_auth();
if(execute('SELECT kind FROM device_access WHERE device_id=?',[$device['device_id']])->fetchColumn()==='m3u')json_response('Use a ativação por lista.',false,409);
try{json_response(manual_assignment($device));}catch(RuntimeException $e){json_response($e->getMessage(),false,403);}
