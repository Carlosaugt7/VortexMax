<?php
declare(strict_types=1);
ini_set('display_errors','0');
date_default_timezone_set('America/Sao_Paulo');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header("Content-Security-Policy: default-src 'self'; img-src 'self' https: data: blob:; style-src 'self'; script-src 'self'; frame-ancestors 'none'; base-uri 'self'; form-action 'self'");
define('ROOT',dirname(__DIR__));
require_once __DIR__.'/environment.php';
panel_require_environment();
panel_check_post_size();
set_exception_handler(function(Throwable $e):void {
    error_log('VORTEX TV panel: '.get_class($e).' - '.$e->getMessage());
    http_response_code($e instanceof PanelStorageException?503:500);
    if($e instanceof PanelStorageException){header('Content-Type: text/plain; charset=utf-8');echo $e->getMessage();return;}
    if(strpos($_SERVER['SCRIPT_NAME']??'','/api/')!==false){header('Content-Type: application/json');echo json_encode(['success'=>false,'error'=>'Serviço indisponível. Tente novamente.']);}
    else echo 'Não foi possível concluir a operação. Verifique a configuração do painel.';
});
function db():PDO {
 static $pdo;
 if($pdo)return $pdo;
 panel_private_dir();
 $config=is_file(ROOT.'/private/database.php')?require ROOT.'/private/database.php':[];
 $dsn=$config['dsn']??'sqlite:'.ROOT.'/private/maxplay.sqlite';
 if(strpos($dsn,'sqlite:')!==0)throw new RuntimeException('Este painel requer SQLite; habilite pdo_sqlite.');
 $pdo=new PDO($dsn,$config['user']??null,$config['password']??null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
 if($pdo->getAttribute(PDO::ATTR_DRIVER_NAME)==='sqlite'){$pdo->exec('PRAGMA busy_timeout=5000');$pdo->exec('PRAGMA journal_mode=WAL');$pdo->exec('PRAGMA foreign_keys=ON');}
 return $pdo;
}
function execute(string $sql,array $params=[]):PDOStatement{$s=db()->prepare($sql);$s->execute($params);return $s;}
function h($s):string{return htmlspecialchars((string)$s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function json_response($data,bool $success=true,int $status=200):void{http_response_code($status);header('Content-Type: application/json; charset=utf-8');header('Cache-Control: no-store');echo json_encode($success?['success'=>true,'data'=>$data]:['success'=>false,'error'=>$data],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);exit;}
require_once __DIR__.'/branding.php';
require_once __DIR__.'/sports.php';
require_once __DIR__.'/connection.php';
require_once __DIR__.'/server_visibility.php';
// A freshly extracted package opens the installer instead of querying absent tables.
if(PHP_SAPI!=='cli'&&!is_file(ROOT.'/private/installed.lock')&&!is_file(ROOT.'/private/maxplay.sqlite')&&!is_file(ROOT.'/private/database.php')&&!in_array(basename($_SERVER['SCRIPT_NAME']??''),['setup.php','check.php'],true)){
 if(strpos($_SERVER['SCRIPT_NAME']??'','/api/')!==false)json_response('Instale o painel em setup.php antes de conectar o aplicativo.',false,503);
 header('Location: '.panel_path('/setup.php'));exit;
}
if(strpos($_SERVER['SCRIPT_NAME']??'', '/api/')!==false && isset($_SERVER['HTTP_X_APP_CONNECTION']) && !connection_validate((string)$_SERVER['HTTP_X_APP_CONNECTION']))json_response('Token de conexão inválido. Baixe connection.json no painel.',false,403);
function settings():array{$result=[];foreach(execute('SELECT name,value FROM settings')->fetchAll() as $r)$result[$r['name']]=$r['value'];return sports_config(fusion_brand_settings($result));}
function audit(string $event,string $subject=''):void{execute('INSERT INTO logs(event,subject,created_at) VALUES(?,?,?)',[$event,mb_substr($subject,0,120),time()]);}
function rate_limit(string $kind,int $max,int $window):void {
 $key=hash('sha256',$kind.'|'.($_SERVER['REMOTE_ADDR']??'local'));$now=time();
 // Reserve the SQLite writer before reading. Deferred read-to-write upgrades
 // can fail immediately under concurrent app requests despite busy_timeout.
 $pdo=db();$pdo->exec('BEGIN IMMEDIATE');$transaction=true;
 try{$row=execute('SELECT hits,expires FROM rate_limits WHERE rate_key=?',[$key])->fetch();if(!$row||$row['expires']<$now){execute('DELETE FROM rate_limits WHERE rate_key=?',[$key]);execute('INSERT INTO rate_limits(rate_key,hits,expires) VALUES(?,1,?)',[$key,$now+$window]);}else{if($row['hits']>=$max){$pdo->exec('COMMIT');$transaction=false;header('Retry-After: '.$window);json_response('Muitas tentativas. Aguarde para tentar novamente.',false,429);}execute('UPDATE rate_limits SET hits=hits+1 WHERE rate_key=?',[$key]);}execute('DELETE FROM rate_limits WHERE expires<?',[$now-86400]);$pdo->exec('COMMIT');$transaction=false;}catch(Throwable $e){if($transaction)$pdo->exec('ROLLBACK');throw $e;}
}
function start_session():void{if(session_status()===PHP_SESSION_NONE){session_name('eppi_admin_'.substr(hash('sha256',ROOT.'|'.panel_base_path()),0,12));$sessionDir=panel_sessions_dir();if(@session_save_path($sessionDir)===false||session_save_path()!==$sessionDir)throw new RuntimeException('Não foi possível configurar as sessões locais. Verifique a permissão de private/sessions.');session_set_cookie_params(['httponly'=>true,'secure'=>panel_https(),'samesite'=>'Strict','path'=>panel_path('/')]);ini_set('session.use_strict_mode','1');if(!session_start())throw new RuntimeException('Não foi possível iniciar a sessão. Verifique a permissão de private/sessions.');}if(!isset($_SESSION['csrf']))$_SESSION['csrf']=bin2hex(random_bytes(32));}
function csrf_field():string{return '<input type="hidden" name="csrf" value="'.h($_SESSION['csrf']).'">';}
function csrf():void{if(!hash_equals($_SESSION['csrf']??'',(string)($_POST['csrf']??''))){http_response_code(403);exit('Sessão inválida. Recarregue a página.');}}
// Rejecting an admin request must preserve the independent public activation session and CSRF.
function admin():void{
 start_session();
 $role=(string)($_SESSION['auth_role']??'admin');
 $expired=time()-($_SESSION['last_seen']??0)>3600;
 if($role==='admin'){
  if(empty($_SESSION['admin_id'])||$expired){unset($_SESSION['admin_id'],$_SESSION['reseller_id'],$_SESSION['auth_role'],$_SESSION['auth_stamp'],$_SESSION['last_seen']);header('Location: '.panel_path('/login.php'));exit;}
  $row=execute('SELECT password_hash FROM admins WHERE id=?',[(int)$_SESSION['admin_id']])->fetch();
 }else{
  require_once ROOT.'/lib/resellers.php';reseller_schema();
  if(empty($_SESSION['reseller_id'])||$expired){unset($_SESSION['admin_id'],$_SESSION['reseller_id'],$_SESSION['auth_role'],$_SESSION['auth_stamp'],$_SESSION['last_seen']);header('Location: '.panel_path('/login.php'));exit;}
  $row=execute('SELECT password_hash,active,role FROM resellers WHERE id=?',[(int)$_SESSION['reseller_id']])->fetch();
  if($row&&!$row['active'])$row=false;
  if($row)$_SESSION['auth_role']=(string)$row['role'];
 }
 if(!$row||(isset($_SESSION['auth_stamp'])&&!hash_equals($_SESSION['auth_stamp'],hash('sha256',$row['password_hash'])))){unset($_SESSION['admin_id'],$_SESSION['reseller_id'],$_SESSION['auth_role'],$_SESSION['auth_stamp'],$_SESSION['last_seen']);header('Location: '.panel_path('/login.php'));exit;}
 $_SESSION['auth_stamp']=hash('sha256',$row['password_hash']);$_SESSION['last_seen']=time();
}
function post_json():array{if($_SERVER['REQUEST_METHOD']!=='POST')json_response('Método não permitido.',false,405);if((int)($_SERVER['CONTENT_LENGTH']??0)>16384)json_response('Requisição muito grande.',false,413);$data=json_decode(file_get_contents('php://input',false,null,0,16385),true);if(!is_array($data))json_response('JSON inválido.',false,400);return $data;}
function normalize_server(string $url):string{$p=parse_url(trim($url));if(!$p||!in_array(strtolower($p['scheme']??''),['http','https'],true)||empty($p['host'])||isset($p['user'])||isset($p['pass'])||isset($p['query'])||isset($p['fragment']))throw new InvalidArgumentException('URL inválida. Use http://dominio:porta ou https://dominio.');$scheme=strtolower($p['scheme']);$port=$p['port']??null;if(($scheme==='http'&&$port===80)||($scheme==='https'&&$port===443))$port=null;return $scheme.'://'.strtolower($p['host']).($port?':'.$port:'').rtrim($p['path']??'','/');}
function device_auth():array{$auth=$_SERVER['HTTP_AUTHORIZATION']??$_SERVER['REDIRECT_HTTP_AUTHORIZATION']??'';if(!preg_match('/^Bearer ([a-f0-9]{64})$/',$auth,$m))json_response('Autorização necessária.',false,401);$r=execute('SELECT * FROM devices WHERE token_hash=?',[hash('sha256',$m[1])])->fetch();if(!$r||$r['blocked'])json_response('Dispositivo não autorizado.',false,403);return $r;}
function field(string $label,string $name,$value='',string $type='text'):void{echo '<label>'.h($label).'<input type="'.h($type).'" name="'.h($name).'" value="'.h($value).'" '.($type==='password'?'autocomplete="new-password"':'').' maxlength="2000"></label>';}
function page_start(string $title):void {
 require_once ROOT.'/lib/customization.php';
 require_once ROOT.'/lib/resellers.php';
 if(auth_is_admin()){
  $nav=['users'=>'Clientes','finance'=>'Financeiro','resellers'=>'Revendas','servers'=>'Servidores / DNS','activations'=>'Ativações M3U','trials'=>'Teste automático','appearance'=>'Aparência','sports'=>'Futebol','support'=>'Suporte','connection'=>'Conexão do app','backup'=>'Backup e Logs'];
  $roleTag='ADMINISTRAÇÃO';
  $badge='';
 }elseif(auth_is_master()){
  $me=auth_current_reseller();
  $nav=['users'=>'Clientes','finance'=>'Financeiro','resellers'=>'Sub-revendas','activations'=>'Ativações M3U'];
  $roleTag='REVENDA MASTER · '.(int)($me['credits']??0).' CRÉDITOS';
  $badge='<span class="badge">'.(int)($me['credits']??0).' créditos</span>';
 }else{
  $me=auth_current_reseller();
  $nav=['users'=>'Clientes','finance'=>'Financeiro','activations'=>'Ativações M3U'];
  $roleTag='REVENDA · '.(int)($me['credits']??0).' CRÉDITOS';
  $badge='<span class="badge">'.(int)($me['credits']??0).' créditos</span>';
 }
 echo '<!doctype html><html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>'.h($title).' · VORTEX TV</title><link rel="icon" type="image/png" href="'.h(panel_path('/assets/vortex-logo.png?v=vortex-20261124')).'"><link rel="stylesheet" href="'.h(panel_path('/assets/admin.css?v=vortex-20261124')).'"></head><body><aside><a class="brand" href="'.h(panel_path('/')).'"><img src="'.h(panel_brand_logo()).'" alt="VORTEX TV"></a><p class="eyebrow">SEU APLICATIVO</p><nav>';
 foreach($nav as $key=>$name)echo '<a class="'.(($_GET['page']??'users')===$key?'active':'').'" href="'.h(panel_path('/?page='.$key)).'">'.nav_icon($key).'<span>'.h($name).'</span>'.'</a>';
 echo '</nav><form action="'.h(panel_path('/logout.php')).'" method="post">'.csrf_field().'<button class="quiet">Sair com segurança</button></form><p class="muted">VORTEX TV · Canais, filmes e séries</p></aside><main><header><div><p class="eyebrow">VORTEX TV / '.h($roleTag).'</p><h1>'.h($title).'</h1></div><div>'.$badge.' <a class="button quiet" href="'.h(panel_path('/?page=profile')).'">Minha conta</a></div></header>';
 if(isset($_SESSION['notice'])){echo '<div class="notice">'.h($_SESSION['notice']).'</div>';unset($_SESSION['notice']);}
}
function page_end():void{echo '<footer>SEU CONTEÚDO, <strong>SUA EXPERIÊNCIA</strong></footer></main><script src="'.h(panel_path('/assets/admin.js?v=accounts-20261114')).'" defer></script></body></html>';}
