<?php
require dirname(__DIR__).'/lib/bootstrap.php';
require ROOT.'/lib/device_alias.php';
require ROOT.'/lib/remote_activation.php';
$d=post_json();rate_limit('activation',120,60);remote_activation_schema();device_alias_schema();
try{$friendly=remote_id((string)($d['friendly_device_id']??''));}catch(InvalidArgumentException $e){json_response($e->getMessage(),false,422);}
$device=(string)($d['device_id']??'');
if(!preg_match('/^[a-zA-Z0-9-]{16,80}$/D',$device))json_response('Dispositivo inválido.',false,422);
$blocked=execute('SELECT blocked FROM devices WHERE device_id=?',[$device])->fetchColumn();if($blocked)json_response('Seu acesso está indisponível. Fale com o suporte.',false,403);
$record=execute('SELECT * FROM remote_activations WHERE friendly_id=?',[$friendly])->fetch();
$claim=execute('SELECT * FROM remote_claims WHERE friendly_id=?',[$friendly])->fetch();
$token=(string)($d['token']??'');
if($claim){
    if(!hash_equals($claim['device_id'],$device)||!preg_match('/^[a-f0-9]{64}$/D',$token)||!hash_equals($claim['token_hash'],hash('sha256',$token)))json_response('ID vinculado a outro dispositivo.',false,403);
}elseif($record&&$record['active']){
    $bound=device_alias($device);
    if($bound!==''&&$bound!==$friendly)json_response('ID do dispositivo não confere.',false,403);
    $other=execute('SELECT device_id FROM device_aliases WHERE friendly_id=?',[$friendly])->fetchColumn();
    if($other!==false&&!hash_equals((string)$other,$device))json_response('ID vinculado a outro dispositivo.',false,403);
    $token=preg_match('/^[a-f0-9]{64}$/D',$token)?$token:bin2hex(random_bytes(32));
    db()->beginTransaction();
    try{save_device_alias($device,$friendly);execute('INSERT INTO remote_claims(friendly_id,device_id,token_hash,created_at) VALUES(?,?,?,?)',[$friendly,$device,hash('sha256',$token),time()]);db()->commit();}catch(Throwable $e){if(db()->inTransaction())db()->rollBack();json_response('Não foi possível vincular o dispositivo.',false,409);}
}
if(!$record||!$record['active'])json_response(['active'=>false,'revision'=>(int)($record['revision']??0)]);
json_response(['active'=>true,'revision'=>(int)$record['revision'],'m3u_url'=>$record['m3u_url'],'token'=>$token]);
