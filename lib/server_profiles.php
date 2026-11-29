<?php
/** Additive server associations; account credentials remain encrypted at rest. */
require_once __DIR__.'/manual_users.php';
require_once __DIR__.'/profile_images.php';
function profiles_schema():void {
 static $ready=false;if($ready)return;manual_schema();
 execute('CREATE TABLE IF NOT EXISTS server_profiles(server_id INTEGER PRIMARY KEY,avatar TEXT NOT NULL DEFAULT \'\',connection_type TEXT NOT NULL DEFAULT \'xtream\',checked_at INTEGER NOT NULL DEFAULT 0,available INTEGER NOT NULL DEFAULT 0,FOREIGN KEY(server_id) REFERENCES servers(id))');
 execute('CREATE TABLE IF NOT EXISTS user_servers(user_id INTEGER NOT NULL,server_id INTEGER NOT NULL,username TEXT NOT NULL,credentials TEXT NOT NULL,enabled INTEGER NOT NULL DEFAULT 1,created_at INTEGER NOT NULL,PRIMARY KEY(user_id,server_id),FOREIGN KEY(user_id) REFERENCES users(id),FOREIGN KEY(server_id) REFERENCES servers(id))');
 // A device can switch accounts. Its previous manual/trial registrations must
 // remain manageable in Users even after the device points at another account.
 execute('INSERT OR IGNORE INTO manual_access(user_id) SELECT DISTINCT x.user_id FROM user_servers x JOIN users u ON u.id=x.user_id');
 $ready=true;
}
function profile_store(int $user,int $server,string $username,string $password):void {
 profiles_schema();if($user<1||$server<1||$password==='')throw new InvalidArgumentException('Informe uma conta válida para o servidor.');
 $payload=trial_seal(['password'=>$password],'profile:'.$user.':'.$server);
 execute('INSERT INTO user_servers(user_id,server_id,username,credentials,enabled,created_at) VALUES(?,?,?,?,1,?) ON CONFLICT(user_id,server_id) DO UPDATE SET username=excluded.username,credentials=excluded.credentials,enabled=1',[$user,$server,$username,$payload,time()]);
 execute('INSERT OR IGNORE INTO manual_access(user_id) VALUES(?)',[$user]);
}
function profile_user(array $device):array {
 profiles_schema();$user=execute('SELECT u.* FROM users u LEFT JOIN manual_access m ON m.user_id=u.id WHERE u.id=? AND u.blocked=0 AND COALESCE(m.removed,0)=0',[$device['user_id']])->fetch();
 if(!$user){if(execute('SELECT 1 FROM manual_access WHERE user_id=? AND removed=1',[$device['user_id']])->fetchColumn())throw new RuntimeException('Acesso removido pelo painel. Entre com outra conta.');throw new RuntimeException('Conta desativada. Fale com o suporte.');}
 return $user;
}
function profile_list(array $device):array {
 $user=profile_user($device);
 $rows=execute('SELECT s.id,s.name,s.url,s.active,COALESCE(grant_row.credentials,\'\') revision_secret,COALESCE(grant_row.username,\'\') revision_user,COALESCE(p.avatar,\'\') avatar,COALESCE(p.connection_type,\'xtream\') connection_type,COALESCE(p.checked_at,0) checked_at,COALESCE(p.available,0) checked_available FROM servers s LEFT JOIN server_profiles p ON p.server_id=s.id LEFT JOIN user_servers grant_row ON grant_row.server_id=s.id AND grant_row.user_id=? LEFT JOIN server_visibility v ON v.server_id=s.id WHERE COALESCE(v.archived,0)=0 AND (s.id=? OR s.id IN(SELECT server_id FROM user_servers WHERE user_id=? AND enabled=1)) AND NOT EXISTS(SELECT 1 FROM user_servers disabled WHERE disabled.user_id=? AND disabled.server_id=s.id AND disabled.enabled=0) ORDER BY s.priority,s.id',[$user['id'],$user['server_id'],$user['id'],$user['id']])->fetchAll();
 foreach($rows as &$row){$row['avatar']=panel_local_asset_url($row['avatar']);$row['revision']=hash('sha256',$row['url'].'|'.$row['revision_user'].'|'.$row['revision_secret']);unset($row['revision_user'],$row['revision_secret']);$row['available']=(bool)$row['active'];$row['selected']=(int)$row['id']===(int)$user['server_id'];$row['connection_status']=$row['checked_at']?($row['checked_available']?'online':'offline'):'unknown';unset($row['active'],$row['checked_available']);}unset($row);return $rows;
}
function profile_access(array $device,int $server):array {
 $user=profile_user($device);$row=execute('SELECT s.id,s.name,s.url,x.username,x.credentials FROM user_servers x JOIN servers s ON s.id=x.server_id LEFT JOIN server_visibility v ON v.server_id=s.id WHERE x.user_id=? AND x.server_id=? AND x.enabled=1 AND s.active=1 AND COALESCE(v.archived,0)=0',[$user['id'],$server])->fetch();
 if(!$row)throw new RuntimeException('Servidor não autorizado para esta conta.');
 $secret=trial_open($row['credentials'],'profile:'.$user['id'].':'.$server);
 $row['revision']=hash('sha256',$row['url'].'|'.$row['username'].'|'.$row['credentials']);unset($row['credentials']);$row['password']=$secret['password'];audit('server_profile_selected',(string)$user['id'].':'.$server);return $row;
}
function profile_metadata(int $server,array $input):void {
 profiles_schema();$avatar=profile_avatar_value((string)($input['avatar']??''));
 execute('INSERT INTO server_profiles(server_id,avatar) VALUES(?,?) ON CONFLICT(server_id) DO UPDATE SET avatar=excluded.avatar',[$server,$avatar]);
}
function profile_probe(int $id):bool {
 $server=execute('SELECT url FROM servers WHERE id=?',[$id])->fetch();if(!$server)throw new InvalidArgumentException('Servidor não encontrado.');
 $ch=curl_init(rtrim($server['url'],'/').'/player_api.php');curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_CONNECTTIMEOUT=>3,CURLOPT_TIMEOUT=>6,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2]);$raw=curl_exec($ch);$status=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE);curl_close($ch);
 $online=is_string($raw)&&$status===200&&is_array(json_decode($raw,true));
 execute('INSERT INTO server_profiles(server_id,checked_at,available) VALUES(?,?,?) ON CONFLICT(server_id) DO UPDATE SET checked_at=excluded.checked_at,available=excluded.available',[$id,time(),$online?1:0]);return $online;
}

/** Local record ownership only; never queries or authenticates with the content provider. */
function profile_password_matches(int $user,int $server,string $username,string $password):bool {
 if($user<1||$password==='')return false;
 $row=execute('SELECT username,credentials FROM user_servers WHERE user_id=? AND server_id=? AND enabled=1',[$user,$server])->fetch();
 if(!$row||!hash_equals((string)$row['username'],$username))return false;
 try{$secret=trial_open($row['credentials'],'profile:'.$user.':'.$server);return hash_equals((string)($secret['password']??''),$password);}catch(Throwable $e){return false;}
}
