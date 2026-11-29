<?php
require dirname(__DIR__).'/lib/bootstrap.php';
require ROOT.'/lib/device_alias.php';device_alias_schema();$d=post_json();rate_limit('identity',60,60);
$key=(string)($d['stable_key']??'');$id=(string)($d['device_id']??'');$friendly=(string)($d['friendly_device_id']??'');
if(!preg_match('/^[a-f0-9]{64}$/D',$key)||!preg_match('/^[a-zA-Z0-9-]{16,80}$/D',$id)||!preg_match('/^[A-Z0-9]{7}$/D',$friendly))json_response('Identificação inválida.',false,422);
execute('CREATE TABLE IF NOT EXISTS stable_devices(stable_key TEXT PRIMARY KEY,device_id TEXT NOT NULL UNIQUE,friendly_id TEXT NOT NULL)');
$known=execute('SELECT device_id,friendly_id AS friendly_device_id FROM stable_devices WHERE stable_key=?',[$key])->fetch();
// Only public identifiers are returned here, never tokens or account credentials.
if($known)json_response($known);
if($id!==$key){$device=device_auth();if($device['device_id']!==$id)json_response('Identificação não autorizada.',false,403);}
$bound=device_alias($id);if($bound!=='')$friendly=$bound;
execute('INSERT OR IGNORE INTO stable_devices(stable_key,device_id,friendly_id) VALUES(?,?,?)',[$key,$id,$friendly]);
json_response(execute('SELECT device_id,friendly_id AS friendly_device_id FROM stable_devices WHERE stable_key=?',[$key])->fetch());
