<?php
declare(strict_types=1);

/** Trials reference the same server identity, name and artwork used by app profiles. */
function trial_configured_server():?array {
 server_visibility_schema();$s=settings();$id=(int)($s['trial_server_id']??0);
 $where=$id>0?'s.id=?':'s.url=?';$value=$id>0?$id:(string)($s['trial_dns']??'');
 $row=execute('SELECT s.* FROM servers s LEFT JOIN server_visibility v ON v.server_id=s.id WHERE '.$where.' AND s.active=1 AND COALESCE(v.archived,0)=0 AND COALESCE(v.internal,0)=0',[$value])->fetch();
 return $row?:null;
}
function trial_save_config(array $input):void {
 require_once __DIR__.'/customization.php';
 $sigma=trial_parse_url((string)($input['trial_sigma_url']??''),true);
 $id=(int)($input['trial_server_id']??0);server_visibility_schema();
 $server=execute('SELECT s.* FROM servers s LEFT JOIN server_visibility v ON v.server_id=s.id WHERE s.id=? AND s.active=1 AND COALESCE(v.archived,0)=0 AND COALESCE(v.internal,0)=0',[$id])->fetch();
 if($sigma===''||!$server)throw new InvalidArgumentException('Informe o chatbot e selecione uma DNS ativa cadastrada em Servidores / DNS.');
 db()->beginTransaction();try{setting_put('trial_sigma_url',$sigma);setting_put('trial_server_id',(string)$id);setting_put('trial_dns',$server['url']);audit('trial_config_updated');db()->commit();}catch(Throwable $e){if(db()->inTransaction())db()->rollBack();throw $e;}
}
function trial_server_field(array $settings):void {
 $selected=trial_configured_server();$selectedId=(int)($selected['id']??0);
 echo '<label>DNS do teste<select name="trial_server_id" required><option value="">Selecione uma DNS cadastrada</option>';
 foreach(execute('SELECT s.id,s.name FROM servers s LEFT JOIN server_visibility v ON v.server_id=s.id WHERE s.active=1 AND COALESCE(v.archived,0)=0 AND COALESCE(v.internal,0)=0 ORDER BY s.name,s.id')->fetchAll() as $server){echo '<option value="'.(int)$server['id'].'" '.((int)$server['id']===$selectedId?'selected':'').'>'.h($server['name']).'</option>';}
 echo '</select></label><p class="muted">O teste usa o nome e a imagem dessa DNS no aplicativo. Cadastre ou altere a imagem em Servidores / DNS.</p>';
}

function trial_schema():void {
 static $ready=false;if($ready)return;
 execute('CREATE TABLE IF NOT EXISTS free_trial_delivery (friendly_id TEXT PRIMARY KEY, payload TEXT NOT NULL)');
 execute('CREATE TABLE IF NOT EXISTS free_trials (friendly_id TEXT PRIMARY KEY, device_id TEXT NOT NULL, username TEXT NOT NULL DEFAULT \'\', dns TEXT NOT NULL DEFAULT \'\', status TEXT NOT NULL DEFAULT \'pending\', expires_at INTEGER NOT NULL DEFAULT 0, created_at INTEGER NOT NULL, updated_at INTEGER NOT NULL, request_count INTEGER NOT NULL DEFAULT 1)');
 execute('CREATE TABLE IF NOT EXISTS free_trials_removed (id INTEGER PRIMARY KEY AUTOINCREMENT, friendly_id TEXT NOT NULL, snapshot TEXT NOT NULL, removed_at INTEGER NOT NULL)');
 $columns=array_column(execute('PRAGMA table_info(free_trials)')->fetchAll(),'name');
 if(!in_array('user_id',$columns,true))execute('ALTER TABLE free_trials ADD COLUMN user_id INTEGER');
 execute("UPDATE free_trials SET user_id=(SELECT u.id FROM users u JOIN servers s ON s.id=u.server_id WHERE u.username=free_trials.username AND s.url=free_trials.dns LIMIT 1) WHERE user_id IS NULL AND username<>''");
 $ready=true;
}

function trial_parse_url(string $value,bool $sigma):string {
 $value=rtrim(trim($value),'/');
 if($value==='')return '';
 if(strlen($value)>2048||!filter_var($value,FILTER_VALIDATE_URL))throw new InvalidArgumentException('Informe uma URL válida.');
 $parts=parse_url($value);
 if(!$parts||!in_array(strtolower($parts['scheme']??''),$sigma?['https']:['http','https'],true)||empty($parts['host'])||isset($parts['user'])||isset($parts['pass'])||isset($parts['fragment']))throw new InvalidArgumentException('URL de teste inválida.');
 if($sigma&&isset($parts['query']))throw new InvalidArgumentException('A URL do chatbot não deve conter parâmetros.');
 if(!$sigma&&(isset($parts['query'])||!empty($parts['path'])))throw new InvalidArgumentException('A DNS deve conter apenas domínio e porta.');
 return $value;
}

function trial_flatten(array $input,array &$out):void {
 foreach($input as $key=>$value){if(is_array($value))trial_flatten($value,$out);elseif(is_scalar($value))$out[strtolower((string)$key)]=$value;}
}

function trial_provider_reply(string $raw):array {
 $json=json_decode($raw,true);
 if(!is_array($json)&&preg_match('/\{[\s\S]*\}/',$raw,$m))$json=json_decode($m[0],true);
 if(!is_array($json))throw new RuntimeException('O chatbot não retornou JSON válido.');
 $values=[];trial_flatten($json,$values);
 $username=trim((string)($values['username']??$values['login']??''));
 $password=(string)($values['password']??$values['pass']??'');
 $status=strtolower(trim((string)($values['status']??$values['state']??'active')));
 if($username===''||$password==='')throw new RuntimeException('O chatbot não enviou usuário e senha.');
 if(in_array($status,['inactive','disabled','expired','blocked','cancelled','canceled','banned','off'],true))throw new RuntimeException('O teste foi criado inativo ou bloqueado.');
 $expires=0;
 foreach(['exp_date','expdate','expires_at','expiry','expiration','valid_until','end_date'] as $key){if(!empty($values[$key])){$expires=trial_expiry_timestamp($values[$key]);if($expires>0)break;}}
 return ['username'=>$username,'password'=>$password,'expires_at'=>$expires];
}

function trial_expiry_timestamp($value):int {
 $raw=trim((string)$value);
 if($raw==='')return 0;
 $stamp=is_numeric($raw)?(int)$raw:(int)(strtotime($raw)?:0);
 if($stamp>20000000000)$stamp=(int)($stamp/1000);
 return $stamp>0?$stamp:0;
}

function trial_lookup_expiration(string $dns,string $username,string $password):int {
 // The app reports provider expiry after native authentication; never log in from hosting.
 return 0;
}

function trial_sync_expirations():void {
 $trials=execute("SELECT friendly_id,device_id,username FROM free_trials WHERE expires_at=0 AND username<>''")->fetchAll();
 foreach($trials as $trial){
  $expiration=execute('SELECT u.expiration FROM users u JOIN devices d ON d.user_id=u.id WHERE d.device_id=? AND u.username=? ORDER BY u.last_seen DESC LIMIT 1',[$trial['device_id'],$trial['username']])->fetchColumn();
  if($expiration===false)$expiration=execute('SELECT expiration FROM users WHERE username=? ORDER BY last_seen DESC LIMIT 1',[$trial['username']])->fetchColumn();
  $stamp=trial_expiry_timestamp($expiration===false?'':$expiration);
  if($stamp>0)execute('UPDATE free_trials SET expires_at=?,updated_at=? WHERE friendly_id=?',[$stamp,time(),$trial['friendly_id']]);
 }
}

function trial_call_sigma(string $url,string $friendly):array {
 if(!function_exists('curl_init'))throw new RuntimeException('cURL não está disponível no servidor.');
 $ch=curl_init($url);
 curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>http_build_query(['mac'=>$friendly]),CURLOPT_HTTPHEADER=>['Accept: application/json, text/plain, */*'],CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_FOLLOWLOCATION=>true,CURLOPT_CONNECTTIMEOUT=>8,CURLOPT_TIMEOUT=>25,CURLOPT_MAXREDIRS=>2]);
 $raw=curl_exec($ch);$code=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE);curl_close($ch);
 if(!is_string($raw)||$raw==='')throw new RuntimeException('O chatbot não respondeu.');
 if($code<200||$code>=300)throw new RuntimeException('O chatbot respondeu HTTP '.$code.'.');
 if(strlen($raw)>65536)throw new RuntimeException('Resposta do chatbot muito grande.');
 return trial_provider_reply($raw);
}

function trial_m3u_url(string $dns,string $username,string $password):string {
 return rtrim($dns,'/').'/get.php?username='.rawurlencode($username).'&password='.rawurlencode($password).'&type=m3u_plus&output=mpegts';
}

/** Private encrypted delivery permits a retry without issuing another provider account. */
function trial_delivery_key():string {
 panel_private_dir();
 $file=ROOT.'/private/trial-delivery.key';
 $handle=@fopen($file,'c+b');
 if(!$handle||!flock($handle,LOCK_EX))throw new RuntimeException('Armazenamento do teste indisponível.');
 try {
  $key=stream_get_contents($handle);
  if($key===''){$key=random_bytes(32);if(fwrite($handle,$key)!==32)throw new RuntimeException('Falha ao salvar chave. Verifique a permissão de private.');fflush($handle);@chmod($file,0600);}
  if(strlen($key)!==32)throw new RuntimeException('Chave inválida.');
  return $key;
 }finally{flock($handle,LOCK_UN);fclose($handle);}
}
function trial_seal(array $data,string $friendly):string {
 $iv=random_bytes(12);$tag='';
 $encrypted=openssl_encrypt(json_encode($data,JSON_THROW_ON_ERROR),'aes-256-gcm',trial_delivery_key(),OPENSSL_RAW_DATA,$iv,$tag,$friendly);
 if($encrypted===false)throw new RuntimeException('Falha ao salvar teste.');
 return base64_encode($iv.$tag.$encrypted);
}
function trial_open(string $payload,string $friendly):array {
 $bytes=base64_decode($payload,true);
 if($bytes===false||strlen($bytes)<29)throw new RuntimeException('Teste indisponível.');
 $plain=openssl_decrypt(substr($bytes,28),'aes-256-gcm',trial_delivery_key(),OPENSSL_RAW_DATA,substr($bytes,0,12),substr($bytes,12,16),$friendly);
 if($plain===false)throw new RuntimeException('Teste indisponível.');
 return json_decode($plain,true,512,JSON_THROW_ON_ERROR);
}
function trial_repeat(array $old,string $device):array {
 if(!hash_equals((string)$old['device_id'],$device))throw new RuntimeException('Não foi possível validar este aparelho. Fale com o suporte.');
 if($old['status']==='pending')throw new RuntimeException('Seu teste está sendo preparado. Aguarde um momento e tente novamente.');
 if($old['status']==='error')throw new RuntimeException('A geração do teste não foi concluída. Fale com o suporte para conferir a solicitação e liberar uma nova tentativa.');
 if(!empty($old['user_id']))return trial_user_delivery((int)$old['user_id']);
 if($old['status']!=='active'||($old['expires_at']>0&&$old['expires_at']<=time()))throw new RuntimeException('Seu teste já foi utilizado. Fale com o suporte para continuar assistindo.');
 $payload=execute('SELECT payload FROM free_trial_delivery WHERE friendly_id=?',[$old['friendly_id']])->fetchColumn();
 if(!$payload)throw new RuntimeException('Seu teste já foi utilizado. Fale com o suporte para continuar assistindo.');
 $data=trial_open($payload,$old['friendly_id']);
 $selected=trial_configured_server();$configured=(string)($selected['url']??'');
 if($configured!==''&&$configured!==$old['dns']){
  $dns=trial_parse_url($configured,false);$parts=parse_url($data['m3u_url']);$credentials=[];parse_str($parts['query']??'',$credentials);
  if(empty($credentials['username'])||empty($credentials['password']))throw new RuntimeException('Não foi possível recuperar seu teste. Fale com o suporte.');
  $data['m3u_url']=trial_m3u_url($dns,$credentials['username'],$credentials['password']);
  execute('UPDATE free_trial_delivery SET payload=? WHERE friendly_id=?',[trial_seal($data,$old['friendly_id']),$old['friendly_id']]);
  execute('UPDATE free_trials SET dns=?,updated_at=? WHERE friendly_id=?',[$dns,time(),$old['friendly_id']]);
 }
 trial_register_user($old['friendly_id'],$data);
 return $data;
}

/** Register a generated account immediately, before the app authenticates with its provider. */
function trial_register_user(string $friendly,array $delivery):int {
 require_once __DIR__.'/server_profiles.php';profiles_schema();
 $parts=parse_url($delivery['m3u_url']);$credentials=[];parse_str($parts['query']??'',$credentials);
 $username=(string)($credentials['username']??'');$password=(string)($credentials['password']??'');
 $dns=normalize_server(($parts['scheme']??'').'://'.($parts['host']??'').(isset($parts['port'])?':'.$parts['port']:''));
 $server=(int)execute('SELECT id FROM servers WHERE url=? AND active=1',[$dns])->fetchColumn();
 if(!$server||$username===''||$password==='')throw new RuntimeException('Servidor do teste indisponível.');
 if(manual_login_removed($username,$server))throw new RuntimeException('Acesso removido pelo painel. Entre com outra conta.');
 $user=execute('SELECT * FROM users WHERE username=? AND server_id=?',[$username,$server])->fetch();
 if($user){
  if($user['blocked'])throw new RuntimeException('Acesso desativado. Fale com o suporte.');
  if(!profile_password_matches((int)$user['id'],$server,$username,$password))throw new RuntimeException('O teste não corresponde ao vínculo salvo.');
  $id=(int)$user['id'];
 }else{
  execute('INSERT INTO users(username,server_id,status,expiration,first_seen,last_seen) VALUES(?,?,?,?,?,?)',[$username,$server,'Teste gerado',(string)($delivery['expires_at']??0),time(),time()]);
  $id=(int)db()->lastInsertId();profile_store($id,$server,$username,$password);
 }
 execute('INSERT OR IGNORE INTO manual_access(user_id) VALUES(?)',[$id]);
 execute('UPDATE free_trials SET user_id=? WHERE friendly_id=?',[$id,$friendly]);
 return $id;
}
/** Never re-deliver old credentials after an administrator edits or removes a trial. */
function trial_user_delivery(int $id):array {
 require_once __DIR__.'/server_profiles.php';profiles_schema();
 $assignment=manual_assignment(['user_id'=>$id]);
 $access=profile_access(['user_id'=>$id],(int)$assignment['server_id']);
 $expiration=trial_expiry_timestamp(execute('SELECT expiration FROM users WHERE id=?',[$id])->fetchColumn());
 if($expiration>0&&$expiration<=time())throw new RuntimeException('Seu teste já foi utilizado. Fale com o suporte para continuar assistindo.');
 return ['m3u_url'=>trial_m3u_url($access['url'],$access['username'],$access['password']),'username'=>$access['username'],'expires_at'=>$expiration];
}
