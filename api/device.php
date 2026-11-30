<?php

require dirname(__DIR__).'/lib/bootstrap.php';$d=post_json();rate_limit('device',60,60);

require dirname(__DIR__).'/lib/device_alias.php';

require ROOT.'/lib/server_profiles.php';profiles_schema();
require_once ROOT.'/lib/resellers.php';reseller_sync_expirations();

$friendly=(string)($d['friendly_device_id']??'');if($friendly!==''&&!preg_match('/^[A-Z0-9]{7}$/D',$friendly))json_response('ID amigável inválido.',false,422);

$id=(string)($d['device_id']??'');$username=trim((string)($d['username']??''));

if(!preg_match('/^[a-zA-Z0-9-]{16,80}$/',$id)||$username===''||strlen($username)>120)json_response('Dados de dispositivo inválidos.',false,422);

try{$url=normalize_server((string)($d['server']??''));}catch(InvalidArgumentException $e){json_response('Servidor inválido.',false,422);}

$server=execute('SELECT id FROM servers WHERE url=? AND active=1',[$url])->fetch();if(!$server)json_response('Servidor não autorizado.',false,403);

$device=execute('SELECT * FROM devices WHERE device_id=?',[$id])->fetch();if($device&&$device['blocked'])json_response('Dispositivo bloqueado.',false,403);

// Provider credentials and expiry are validated by the native app.

// The panel only checks ownership of its own device/profile records.

$password=(string)($d['password']??'');

if($password===''||strlen($password)>200)json_response('Dados de acesso incompletos.',false,422);

$recover=false;$valid=false;

if($device&&$device['token_hash']!==''){

 $auth=$_SERVER['HTTP_AUTHORIZATION']??$_SERVER['REDIRECT_HTTP_AUTHORIZATION']??'';

 $valid=preg_match('/^Bearer ([a-f0-9]{64})$/',$auth,$match)&&hash_equals($device['token_hash'],hash('sha256',$match[1]));

 if(!$valid){

  $recover=true;

 }

}

$kind=login_source($id,$username,$url);

if($kind!=='m3u'&&manual_login_removed($username,(int)$server['id']))json_response('Acesso removido pelo painel. Entre com outra conta.',false,403);

$user=$kind==='m3u'?false:execute('SELECT * FROM users WHERE username=? AND server_id=?',[$username,$server['id']])->fetch();if($user&&$user['blocked'])json_response('Usuário bloqueado no aplicativo.',false,403);

// A different device/account cannot claim an existing user's stored server grants.

// A reinstall or a copied panel can retain this public device ID with an old token.
// Recover the account supplied now, rather than requiring the previous account's password.
if($user&&(!$valid||(int)$device['user_id']!==(int)$user['id'])&&!profile_password_matches((int)$user['id'],(int)$server['id'],$username,$password))json_response('Os dados não correspondem ao vínculo salvo no painel. Atualize o acesso com o suporte.',false,403);

// Profile credentials are encrypted; provider authentication stays inside the app.

$status=substr((string)($d['status']??''),0,30);$expiration=preg_match('/^[0-9]{1,12}$/',(string)($d['expiration']??''))?(string)$d['expiration']:'';$now=time();

device_alias_schema();

db()->beginTransaction();

try{save_device_alias($id,$friendly);}catch(InvalidArgumentException $e){db()->rollBack();json_response($e->getMessage(),false,409);}

if($kind==='m3u'){$uid=null;}elseif(!$user){execute('INSERT INTO users(username,server_id,status,expiration,first_seen,last_seen) VALUES(?,?,?,?,?,?)',[$username,$server['id'],$status,$expiration,$now,$now]);$uid=db()->lastInsertId();}else{$uid=$user['id'];execute('UPDATE users SET status=?,expiration=?,last_seen=? WHERE id=?',[$status,$expiration,$now,$uid]);}

$model=substr((string)($d['model']??''),0,150);$version=substr((string)($d['app_version']??''),0,30);$token='';

// An unauthenticated re-registration must not inherit another account's parental PIN.
$pin=$device['pin_hash']??'';
if($device&&!$valid&&(int)$device['user_id']!==(int)$uid){
 $pin='';
 execute("UPDATE devices SET pin_hash='' WHERE id=?",[$device['id']]);
}

if(!$device){$token=bin2hex(random_bytes(32));execute('INSERT INTO devices(device_id,user_id,model,app_version,first_seen,last_seen,token_hash) VALUES(?,?,?,?,?,?,?)',[$id,$uid,$model,$version,$now,$now,hash('sha256',$token)]);}else{execute('UPDATE devices SET user_id=?,model=?,app_version=?,last_seen=? WHERE id=?',[$uid,$model,$version,$now,$device['id']]);

 // User deletion retains the device but clears its token. Re-registration must issue a replacement.

 if($device['token_hash']===''||$recover){$token=bin2hex(random_bytes(32));execute('UPDATE devices SET token_hash=? WHERE id=?',[hash('sha256',$token),$device['id']]);}

}

execute('INSERT OR REPLACE INTO device_access(device_id,kind) VALUES(?,?)',[$id,$kind]);

if($uid)profile_store((int)$uid,(int)$server['id'],$username,(string)($d['password']??''));

audit('device_login',$id);db()->commit();json_response(['registered'=>true,'friendly_device_id'=>device_alias($id),'token'=>$token,'pin_hash'=>$pin]);

