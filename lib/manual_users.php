<?php
/** Device login sources are distinct; M3U activations never appear in Users. */
function manual_schema():void {
 static $ready=false;if($ready)return;
 require_once __DIR__.'/remote_activation.php';remote_activation_schema();
 require_once __DIR__.'/trials.php';trial_schema();
 $needsBackfill=!execute("SELECT 1 FROM sqlite_master WHERE type='table' AND name='device_access'")->fetchColumn();
 execute("CREATE TABLE IF NOT EXISTS device_access(device_id TEXT PRIMARY KEY,kind TEXT NOT NULL)");
 execute("CREATE TABLE IF NOT EXISTS manual_access(user_id INTEGER PRIMARY KEY,removed INTEGER NOT NULL DEFAULT 0,password_payload TEXT NOT NULL DEFAULT '')");
 execute("CREATE TABLE IF NOT EXISTS manual_revoked(username TEXT NOT NULL,server_id INTEGER NOT NULL,PRIMARY KEY(username,server_id))");
 if($needsBackfill)execute("INSERT OR IGNORE INTO device_access(device_id,kind) SELECT d.device_id,CASE WHEN EXISTS(SELECT 1 FROM remote_claims r WHERE r.device_id=d.device_id) THEN 'm3u' WHEN EXISTS(SELECT 1 FROM free_trials t WHERE t.device_id=d.device_id) THEN 'trial' ELSE 'manual' END FROM devices d");
 $ready=true;
}
function login_source(string $device,string $username='',string $server=''):string {
 $remote=execute('SELECT a.m3u_url FROM remote_claims r JOIN remote_activations a ON a.friendly_id=r.friendly_id WHERE r.device_id=? AND a.active=1',[$device])->fetchColumn();
 if($remote){$parts=parse_url($remote);$values=[];parse_str($parts['query']??'',$values);if(($values['username']??'')===$username&&rtrim(remote_m3u_origin($remote).preg_replace('~/get\.php$~','',$parts['path']??''),'/')===rtrim($server,'/'))return 'm3u';}
 if(execute('SELECT 1 FROM free_trials WHERE device_id=? AND username=?',[$device,$username])->fetchColumn())return 'trial';
 return 'manual';
}
/** Deletion takes precedence over blocking, including an account issued as a trial. */
function manual_login_removed(string $username,int $server):bool {
 return (bool)execute('SELECT 1 FROM manual_revoked WHERE username=? AND server_id=? UNION ALL SELECT 1 FROM users u JOIN manual_access m ON m.user_id=u.id WHERE u.username=? AND u.server_id=? AND m.removed=1 LIMIT 1',[$username,$server,$username,$server])->fetchColumn();
}
function manual_visible_sql():string {
 return "NOT EXISTS(SELECT 1 FROM manual_access m WHERE m.user_id=u.id AND m.removed=1) AND (EXISTS(SELECT 1 FROM manual_access m WHERE m.user_id=u.id AND m.removed=0) OR EXISTS(SELECT 1 FROM devices d JOIN device_access a ON a.device_id=d.device_id WHERE d.user_id=u.id AND a.kind IN ('manual','trial')) OR EXISTS(SELECT 1 FROM free_trials t WHERE t.user_id=u.id))";
}
function manual_user(int $id):array {
 $r=execute('SELECT u.* FROM users u WHERE u.id=? AND '.manual_visible_sql(),[$id])->fetch();
 if(!$r)throw new InvalidArgumentException('Usuário não encontrado.');
 if(function_exists('can_manage_client')&&!can_manage_client($id))throw new InvalidArgumentException('Sem permissão para acessar este cliente.');
 return $r;
}
function manual_save(int $id,array $input):void {
 $old=manual_user($id);$username=trim((string)($input['username']??''));$name=trim((string)($input['display_name']??''));$server=(int)($input['server_id']??0);$pass=(string)($input['password']??'');
 if($username===''||strlen($username)>120||mb_strlen($name)>120||strlen($pass)>200)throw new InvalidArgumentException('Confira o usuário, nome e senha.');
 if(!execute('SELECT id FROM servers WHERE id=? AND active=1',[$server])->fetchColumn())throw new InvalidArgumentException('Selecione um servidor ativo.');
 if($username!==$old['username']&&$pass==='')throw new InvalidArgumentException('Ao mudar o usuário, informe a senha correspondente no provedor.');
 $payload=$pass!==''?trial_seal(['password'=>$pass],'manual:'.$id):null;
 $planName=trim((string)($input['plan_name']??'Mensal'));
 $price=max(0.0,(float)str_replace(',','.',(string)($input['monthly_price']??'0')));
 $whatsapp=preg_replace('/\D+/','',(string)($input['whatsapp']??''));
 $autoBlock=isset($input['auto_block'])?1:0;
 $expInput=trim((string)($input['expires_date']??''));
 $expiresAt=$expInput!==''?(int)strtotime($expInput.' 23:59:59'):0;
 db()->beginTransaction();try{
  if($old['username']!==$username||(int)$old['server_id']!==$server)execute('INSERT OR IGNORE INTO manual_revoked(username,server_id) VALUES(?,?)',[$old['username'],$old['server_id']]);
  execute('UPDATE users SET username=?,display_name=?,server_id=?,blocked=? WHERE id=?',[$username,$name,$server,isset($input['blocked'])?1:0,$id]);
  execute('DELETE FROM manual_revoked WHERE username=? AND server_id=?',[$username,$server]);
  execute('INSERT OR IGNORE INTO manual_access(user_id) VALUES(?)',[$id]);
  if($payload!==null)execute('UPDATE manual_access SET password_payload=? WHERE user_id=?',[$payload,$id]);
  if(function_exists('profile_store')&&$pass!=='')profile_store($id,$server,$username,$pass);
  if(function_exists('reseller_schema')){
   reseller_schema();
   $bill=execute('SELECT user_id FROM client_billing WHERE user_id=?',[$id])->fetchColumn();
   if($bill){
    execute('UPDATE client_billing SET plan_name=?,monthly_price=?,whatsapp=?,expires_at=?,auto_block=?,updated_at=? WHERE user_id=?',[$planName?:'Mensal',$price,$whatsapp,$expiresAt,$autoBlock,time(),$id]);
   }else{
    $rid=function_exists('auth_reseller_id')?auth_reseller_id():null;
    execute('INSERT INTO client_billing(user_id,reseller_id,plan_name,monthly_price,whatsapp,expires_at,auto_block,updated_at) VALUES(?,?,?,?,?,?,?,?)',[$id,$rid,$planName?:'Mensal',$price,$whatsapp,$expiresAt,$autoBlock,time()]);
   }
  }
  audit('manual_user_saved',(string)$id);db()->commit();
 }catch(Throwable $e){if(db()->inTransaction())db()->rollBack();throw $e;}
}
function manual_remove(int $id):void {
 $old=manual_user($id);require_once __DIR__.'/server_profiles.php';profiles_schema();db()->beginTransaction();try{
  execute('INSERT OR IGNORE INTO manual_access(user_id) VALUES(?)',[$id]);
  execute("UPDATE manual_access SET removed=1,password_payload='' WHERE user_id=?",[$id]);
  execute('UPDATE users SET blocked=1 WHERE id=?',[$id]);
  if($old['server_id']!==null)execute('INSERT OR IGNORE INTO manual_revoked(username,server_id) VALUES(?,?)',[$old['username'],$old['server_id']]);
  execute('DELETE FROM user_servers WHERE user_id=?',[$id]);
  execute('DELETE FROM free_trial_delivery WHERE friendly_id IN(SELECT friendly_id FROM free_trials WHERE user_id=?)',[$id]);
  audit('manual_user_deleted',(string)$id);db()->commit();
 }catch(Throwable $e){if(db()->inTransaction())db()->rollBack();throw $e;}
}
function manual_assignment(array $device):array {
 $row=execute('SELECT u.username,u.blocked,s.id,s.url,s.active,m.password_payload,m.removed FROM users u LEFT JOIN servers s ON s.id=u.server_id LEFT JOIN manual_access m ON m.user_id=u.id WHERE u.id=?',[$device['user_id']])->fetch();
 if(!$row||!$row['id'])throw new RuntimeException('Servidor removido. Fale com o suporte.');
 if($row['removed'])throw new RuntimeException('Acesso removido pelo painel. Entre com outra conta.');
 if($row['blocked']||!$row['active'])throw new RuntimeException('Acesso desativado. Fale com o suporte.');
 $data=['username'=>$row['username'],'server'=>$row['url'],'server_id'=>$row['id']];
 if(!empty($row['password_payload']))$data['password']=trial_open($row['password_payload'],'manual:'.$device['user_id'])['password'];
 return $data;
}
